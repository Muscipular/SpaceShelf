<?php

namespace OGame\Http\Controllers\Nc;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use OGame\Http\Controllers\Controller;
use OGame\Models\Alliance;
use OGame\Models\AllianceApplication;
use OGame\Models\AllianceInvitation;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\AllianceService;
use OGame\Services\AllianceSystemService;
use OGame\Services\Nc\AllianceState;
use OGame\Services\SettingsService;

class AllianceController extends Controller
{
    public function __construct(private AllianceService $service, private AllianceState $state)
    {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->state->snapshot($request->user())]);
    }

    public function access(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->state->access($request->user())]);
    }

    public function info(Request $request, int $id): JsonResponse
    {
        $ally = Alliance::findOrFail($id);
        $data = $this->state->info($ally);
        if (!$request->user()->alliance_id && $ally->is_open) {
            $data['application'] = $ally->application_text;
        }
        return response()->json(['data' => $data]);
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:100', 'page' => 'sometimes|integer|min:1|max:100000']);
        $pattern = '%' . strtr(trim((string)$request->query('q')), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $rows = Alliance::with('highscore')->withCount('members')
            ->whereRaw("alliance_name LIKE ? ESCAPE '!' OR alliance_tag LIKE ? ESCAPE '!'", [$pattern, $pattern])
            ->orderBy('alliance_name')->orderBy('id')->paginate(20);
        return response()->json(['data' => [
            'items' => array_map(fn ($ally) => $this->state->summary($ally), $rows->items()),
            'page' => $rows->currentPage(), 'pages' => $rows->lastPage(),
        ]]);
    }

    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    public function changeClass(Request $request, AllianceClassService $classes): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate([
            'request_id' => 'required|uuid', 'action' => 'required|in:free,buy,use,buy_use',
            'class_id' => 'required|integer|between:1,3', 'alliance_id' => 'required|integer|min:1',
            'revision' => 'required|integer|min:0', 'price' => 'required|integer|min:0', 'balance' => 'required|integer|min:0',
        ]);
        abort_unless((int)$data['price'] === AllianceClassService::PRICE, 409, __('nc.changed'));
        foreach (['class_id','alliance_id','revision'] as $key) $data[$key] = (int)$data[$key];
        $uid = $request->user()->id;
        $result = DB::transaction(function () use ($classes, $uid, $data) {
            Alliance::whereKey($data['alliance_id'])->lockForUpdate()->firstOrFail();
            $user = User::whereKey($uid)->lockForUpdate()->firstOrFail();
            if ((int)$user->dark_matter !== (int)$data['balance']) {
                // 已成交的请求仍交给原服务核对请求号并返回回执。
                abort_unless(DB::table('alliance_class_operations')->where('user_id', $uid)
                    ->where('request_id', $data['request_id'])->exists(), 409, __('nc.changed'));
            }
            return $classes->operate($uid, $data);
        }, 3);
        return response()->json(['data' => $result, 'message' => __('alliance_class.' . $data['action'])]);
    }

    public function system(Request $request, AllianceSystemService $systems, SettingsService $settings): JsonResponse
    {
        $this->csrf($request);
        $input = $request->validate([
            'request_id' => 'required|uuid', 'action' => 'required|in:espionage,phalanx',
            'galaxy' => 'required|integer|min:1|max:' . $settings->numberOfGalaxies(),
            'system' => 'required|integer|between:1,499', 'planet_id' => 'required|integer|min:1',
        ]);
        foreach (['galaxy','system','planet_id'] as $key) $input[$key] = (int)$input[$key];
        return response()->json(['data' => $systems->execute($request->user()->id, $input)]);
    }

    public function action(Request $request): JsonResponse
    {
        $this->csrf($request);
        $request->validate(['action' => 'required|string', 'revision' => 'required|string|size:64',
            'alliance' => 'required|integer|min:0', 'id' => 'sometimes|integer|min:1']);
        try {
            $message = DB::transaction(function () use ($request) {
                $aid = $request->integer('alliance');
                $ally = $aid ? Alliance::whereKey($aid)->lockForUpdate()->firstOrFail() : null;
                $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $own = $user->alliance_id ? $ally : null;
                abort_if(($user->alliance_id && $user->alliance_id !== $aid)
                    || !hash_equals($this->state->revision($user, $own), $request->input('revision')), 409, __('nc.changed'));
                if (!$own) return $this->outside($request, $user, $ally);
                return $this->inside($request, $user, $own);
            });
        } catch (Exception $error) {
            if ($error::class !== Exception::class) throw $error;
            abort(422, __($error->getMessage()));
        }
        return response()->json(['message' => $message]);
    }

    private function outside(Request $request, User $user, ?Alliance $ally): string
    {
        $uid = $user->id;
        $action = $request->input('action');
        if ($action === 'create') {
            $data = $request->validate(['tag' => 'required|string|min:3|max:8', 'name' => 'required|string|min:3|max:30']);
            $this->service->createAlliance($uid, $data['tag'], $data['name']);
            return __('t_ingame.alliance.msg_created');
        }
        abort_unless($ally, 409, __('nc.changed'));
        if ($action === 'apply') {
            $request->validate(['text' => 'nullable|string|max:2000']);
            $this->service->applyToAlliance($uid, $ally->id, $request->input('text'));
            return __('t_ingame.alliance.msg_applied');
        }
        abort_unless(in_array($action, ['join', 'decline'], true), 409, __('nc.changed'));
        $invitation = AllianceInvitation::whereKey($request->integer('id'))->where('alliance_id', $ally->id)
            ->where('user_id', $uid)->lockForUpdate()->first();
        abort_unless($invitation?->isPending(), 409, __('nc.changed'));
        $this->service->respondToInvitation($invitation->id, $uid, $action === 'join');
        return __('t_ingame.alliance.msg_invite_' . ($action === 'join' ? 'accepted' : 'declined'));
    }

    private function inside(Request $request, User $user, Alliance $ally): string
    {
        $uid = $user->id;
        $aid = $ally->id;
        $id = $request->integer('id');
        $me = $this->service->getAllianceMember($aid, $uid);
        abort_unless($me, 409, __('nc.changed'));
        $action = $request->input('action');
        switch ($action) {
            case 'invite':
                abort_unless($me->hasPermission('invite_users'), 403, __('nc.unavailable'));
                $request->validate(['name' => 'required|string|max:255']);
                $target = User::where('username', $request->input('name'))->lockForUpdate()->first();
                abort_unless($target, 422, __('t_ingame.alliance.msg_invite_player_not_found'));
                $this->service->inviteToAlliance($uid, $aid, $target->id);
                return __('t_ingame.alliance.msg_invite_sent', ['username' => $target->username]);
            case 'accept':
            case 'reject':
                abort_unless($me->hasPermission('see_applications') && $me->hasPermission('edit_applications'), 403, __('nc.unavailable'));
                $app = AllianceApplication::whereKey($id)->where('alliance_id', $aid)->lockForUpdate()->first();
                abort_unless($app?->isPending(), 409, __('nc.changed'));
                $applicant = User::whereKey($app->user_id)->lockForUpdate()->firstOrFail();
                if ($action === 'accept') {
                    abort_if($applicant->alliance_id || $applicant->alliance_left_at?->copy()->addDays(app(SettingsService::class)->allianceCooldownDays())->isFuture(), 409, __('nc.changed'));
                    $this->service->acceptApplication($id, $uid);
                    return __('t_ingame.alliance.msg_accepted');
                }
                $this->service->rejectApplication($id, $uid);
                return __('t_ingame.alliance.msg_rejected');
            case 'leave':
                $this->service->leaveAlliance($uid);
                return __('t_ingame.alliance.msg_left');
            case 'disband':
                $this->service->disbandAlliance($aid, $uid);
                return __('t_ingame.alliance.msg_disbanded');
            case 'transfer':
                $this->service->passOnAlliance($aid, $id, $uid);
                return __('t_ingame.alliance.msg_passed_on');
            case 'kick':
                abort_if($id === $uid || !$me->hasPermission('see_members'), 403, __('nc.unavailable'));
                $this->service->kickMember($aid, $id, $uid);
                return __('t_ingame.alliance.msg_kicked');
            case 'assign':
                abort_unless($me->hasPermission('see_members'), 403, __('nc.unavailable'));
                $request->validate(['rank' => 'present|nullable|integer|min:1']);
                if ($request->integer('rank')) {
                    $assigned = $ally->ranks()->whereKey($request->integer('rank'))->firstOrFail();
                    foreach ($assigned->permissions ?? [] as $right) abort_unless($me->hasPermission($right), 403, __('nc.unavailable'));
                }
                $this->service->assignRank($aid, $id, $request->integer('rank') ?: null, $uid);
                return __('t_ingame.alliance.msg_rank_assigned');
            case 'deleteRank':
                $this->service->deleteRank($aid, $id, $uid);
                return __('t_ingame.alliance.delete_rank');
            case 'rank':
                abort_unless($me->hasPermission('manage_ally'), 403, __('nc.unavailable'));
                $request->validate(['rights' => 'present|array', 'rights.*' => ['string', 'distinct', Rule::in(array_keys(AllianceState::RIGHTS))]]);
                $rights = array_values($request->input('rights'));
                if ($id) {
                    $rank = $ally->ranks()->whereKey($id)->lockForUpdate()->firstOrFail();
                    foreach (array_diff($rights, $rank->permissions ?? []) as $right) {
                        abort_unless($me->hasPermission($right), 403, __('nc.unavailable'));
                    }
                    $rank->permissions = $rights;
                    $rank->save();
                    return __('t_ingame.alliance.msg_rank_perms_updated');
                }
                $request->validate(['name' => 'required|string|max:30']);
                foreach ($rights as $right) abort_unless($me->hasPermission($right), 403, __('nc.unavailable'));
                $this->service->createRank($aid, $request->input('name'), $rights, $uid);
                return __('t_ingame.alliance.msg_rank_created');
            case 'texts':
                $d = $request->validate(array_fill_keys(['internal','external','application'], 'present|nullable|string|max:50000'));
                $this->service->updateTexts($aid, $uid, $d['internal'], $d['external'], $d['application']);
                return __('t_ingame.alliance.msg_texts_updated');
            case 'settings':
                $d = $request->validate([
                    'logo_url' => 'present|nullable|url:http,https|max:255', 'homepage' => 'present|nullable|url:http,https|max:255',
                    'open' => 'required|boolean', 'founder_rank_name' => 'required|string|max:30', 'newcomer_rank_name' => 'required|string|max:30',
                ]);
                $d['logo_url'] ??= '';
                $d['homepage'] ??= '';
                $this->service->updateSettings($aid, $uid, $d);
                return __('t_ingame.alliance.msg_settings_updated');
            case 'rename':
                $d = $request->validate(['tag' => 'required|string|min:3|max:8', 'name' => 'required|string|min:3|max:30']);
                abort_unless($me->hasPermission('manage_ally'), 403, __('nc.unavailable'));
                if ($d['tag'] !== $ally->alliance_tag) $this->service->updateTag($aid, $uid, $d['tag']);
                if ($d['name'] !== $ally->alliance_name) $this->service->updateName($aid, $uid, $d['name']);
                return __('t_ingame.alliance.msg_tag_name_updated');
            case 'broadcast':
                $d = $request->validate(['text' => 'required|string|max:2000', 'recipients' => 'required|array|min:1',
                    'recipients.*' => 'integer|distinct', 'count' => 'required|integer|min:1']);
                $ids = array_map('intval', $d['recipients']);
                $members = $ally->members()->where('user_id', '!=', $uid);
                if ($ids !== [-1]) {
                    abort_unless($ally->ranks()->whereIn('id', $ids)->count() === count($ids), 422, __('nc.changed'));
                    $members->whereIn('rank_id', $ids);
                }
                abort_unless($members->count() === (int)$d['count'], 409, __('nc.changed'));
                $this->service->sendBroadcastMessage($aid, $uid, $d['text'], $ids);
                return __('t_ingame.alliance.msg_broadcast_sent');
            default:
                abort(422, __('t_ingame.alliance.msg_invalid_action'));
        }
    }
}
