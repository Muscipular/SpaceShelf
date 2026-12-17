<?php

namespace OGame\Services\Nc;

use Illuminate\Support\Facades\DB;
use OGame\Models\BuddyRequest;
use OGame\Models\User;
use OGame\Services\BuddyService;

final class BuddyState
{
    public function __construct(private BuddyService $service) {}

    public function snapshot(int $uid, string $q, int $target): array
    {
        $friends = $this->service->getBuddies($uid)->map(fn ($r) => $r->sender_user_id === $uid ? $r->receiver : $r->sender)->filter();
        $ignored = $this->service->getIgnoredPlayers($uid)->pluck('ignoredUser')->filter();
        $received = $this->service->getReceivedRequests($uid);
        $sent = $this->service->getSentRequests($uid);
        $ids = $friends->pluck('id');
        $first = DB::table('planets')->whereIn('user_id', $ids)->where('destroyed', 0)
            ->where('planet_type', 1)->groupBy('user_id')->selectRaw('MIN(id)');
        $planets = DB::table('planets')->whereIn('id', $first)->get(['user_id','galaxy','system','planet'])->keyBy('user_id');
        $people = User::whereIn('id', $ids)->with(['alliance:id,alliance_tag', 'highscore:player_id,general,general_rank'])->get()->keyBy('id');
        $basic = fn ($user) => ['id' => (int)$user->id, 'name' => $user->username];
        $items = $ids->filter(fn ($id) => isset($people[$id]))->map(function ($id) use ($people, $planets, $basic) {
            $person = $people[$id];
            $planet = $planets->get($id);
            return $basic($person) + ['online' => $person->isOnline(), 'rank' => (int)$person->highscore?->general_rank,
                'points' => (int)$person->highscore?->general,
                'alliance' => $person->alliance ? ['id' => $person->alliance->id, 'tag' => $person->alliance->alliance_tag] : null,
                'coords' => $planet ? [$planet->galaxy, $planet->system, $planet->planet] : null];
        })->values();
        $requests = fn ($rows, $side) => $rows->filter(fn ($r) => $r->{$side})->map(fn ($r) =>
            $basic($r->{$side}) + ['request' => $r->id, 'message' => $r->message, 'unread' => $side === 'sender' && !$r->viewed])->values();
        $matches = collect();
        if ($target || $q !== '') {
            $query = User::where('id', '!=', $uid)->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'admin'));
            if ($target) {
                $query->whereKey($target);
            } else {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
                $query->whereRaw("username LIKE ? ESCAPE '!'", [$pattern]);
            }
            $matches = $query->orderBy('username')->limit(20)->get()->map($basic);
        }
        return ['friends' => $items, 'ignored' => $ignored->map($basic)->values(), 'matches' => $matches,
            'received' => $requests($received, 'sender'), 'sent' => $requests($sent, 'receiver')];
    }

    public function viewed(int $uid, array $ids): void
    {
        BuddyRequest::where('receiver_user_id', $uid)->where('status', BuddyRequest::STATUS_PENDING)
            ->whereIn('id', $ids)->where('viewed', false)->update(['viewed' => true]);
    }

    public function change(int $uid, string $action, int $other, int $request, ?string $message): string
    {
        abort_if($other === $uid, 422, __('t_buddies.error.invalid_action'));
        return DB::transaction(function () use ($uid, $action, $other, $request, $message) {
            // 双向申请按同一顺序加锁，避免并发创建或重复处理。
            $pair = User::whereIn('id', [$uid, $other])->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless($pair->count() === 2, 404, __('t_buddies.error.user_not_found'));
            if (in_array($action, ['accept', 'reject', 'withdraw'], true)) {
                $outgoing = $action === 'withdraw';
                $row = BuddyRequest::whereKey($request)->where('sender_user_id', $outgoing ? $uid : $other)
                    ->where('receiver_user_id', $outgoing ? $other : $uid)->lockForUpdate()->first();
                abort_unless($row?->isPending(), 409, __('t_buddies.error.already_processed'));
            }
            try {
                [$ok, $key] = match ($action) {
                    'send' => [$this->service->sendRequest($uid, $other, $message), 'request_sent'],
                    'accept' => [$this->service->acceptRequest($request, $uid), 'request_accepted'],
                    'reject' => [$this->service->rejectRequest($request, $uid), 'request_rejected'],
                    'withdraw' => [$this->service->cancelRequest($request, $uid), 'request_cancelled'],
                    'remove' => [$this->service->deleteBuddy($other, $uid), 'buddy_deleted'],
                    'ignore' => [$this->service->ignorePlayer($uid, $other), 'player_ignored'],
                    'unignore' => [$this->service->unignorePlayer($uid, $other), 'player_unignored'],
                };
            } catch (\Exception $e) {
                if ($e::class !== \Exception::class || !in_array($e->getMessage(), __('t_buddies.error'), true)) {
                    throw $e;
                }
                abort(409, $e->getMessage());
            }
            abort_unless($ok, 409, __('nc.changed'));
            return __('t_buddies.success.'.$key);
        }, 3);
    }
}
