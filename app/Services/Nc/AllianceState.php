<?php

namespace OGame\Services\Nc;

use OGame\Enums\AllianceClass;
use OGame\Models\Alliance;
use OGame\Models\AllianceApplication;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRank;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\AllianceService;
use OGame\Services\SettingsService;

class AllianceState
{
    public const RIGHTS = [
        'see_applications' => 'see_applications', 'edit_applications' => 'edit_applications',
        'see_members' => 'see_members', 'kick_user' => 'kick_user', 'see_member_online_status' => 'see_online',
        'send_circular_msg' => 'send_circular', 'delete_ally' => 'disband', 'manage_ally' => 'manage',
        'right_hand' => 'right_hand', 'manage_classes' => 'manage_classes', 'invite_users' => 'invite',
    ];

    public function __construct(private AllianceService $service, private AllianceClassService $classes, private SettingsService $settings)
    {
    }

    public function access(User $user): array
    {
        $member = $user->alliance_id ? $this->service->getAllianceMember($user->alliance_id, $user->id) : null;
        $class = $member?->alliance?->alliance_class;
        $system = match ($class) {
            AllianceClass::WARRIOR->value => 'espionage',
            AllianceClass::RESEARCHER->value => 'phalanx',
            default => null,
        };
        return [
            'invite' => $member?->hasPermission(AllianceRank::PERMISSION_INVITE_USERS) ? __('t_ingame.alliance.perm_invite') : null,
            'system' => $system, 'label' => $system ? __('t_ingame.galaxy.system_' . $system) : null,
            'text' => __('alliance_class'),
        ];
    }

    public function summary(Alliance $ally): array
    {
        return [
            'id' => $ally->id, 'name' => $ally->alliance_name, 'tag' => $ally->alliance_tag,
            'open' => $ally->is_open, 'count' => $ally->members_count ?? $ally->members()->count(),
            'points' => (int)($ally->highscore?->general ?? 0), 'rank' => $ally->highscore?->general_rank,
            'profession' => $ally->alliance_class ? AllianceClass::from($ally->alliance_class)->label() : null,
        ];
    }

    public function info(Alliance $ally): array
    {
        return $this->summary($ally) + [
            'created' => $ally->created_at?->timestamp, 'logo' => $ally->logo_url, 'homepage' => $ally->homepage_url,
            'external' => $ally->external_text, 'bot' => $this->service->isBotAlliance($ally),
        ];
    }

    public function revision(User $user, ?Alliance $ally): string
    {
        // 只绑定确认时影响操作的数据，不因玩家在线时间、积分变化让编辑失效。
        $values = [$user->id, $user->alliance_id, $user->alliance_left_at?->timestamp];
        if ($ally) {
            $values[] = $ally->getAttributes();
            $values[] = $ally->ranks()->orderBy('id')->get(['id', 'rank_name', 'permissions']);
            $values[] = $ally->members()->orderBy('id')->get(['id', 'user_id', 'rank_id']);
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function snapshot(User $user): array
    {
        $ally = $user->alliance_id ? Alliance::findOrFail($user->alliance_id) : null;
        $days = $this->settings->allianceCooldownDays();
        $text = trans('t_ingame.alliance');
        $data = [
            'serverTime' => now()->timestamp, 'days' => $days,
            'canJoinAt' => $user->alliance_left_at?->copy()->addDays($days)->timestamp ?? 0,
            'revision' => $this->revision($user, $ally),
            'text' => array_replace(trans('t_ingame.alliance', [], 'en'), is_array($text) ? $text : []),
            'labels' => __('alliance_class'), 'rights' => [], 'mine' => null,
            'invitations' => [], 'pending' => [], 'members' => [], 'ranks' => [], 'applications' => [],
        ];
        if (!$ally) {
            $data['pending'] = AllianceApplication::where('user_id', $user->id)->where('status', AllianceApplication::STATUS_PENDING)
                ->whereHas('alliance')->with('alliance')->get()->map(fn ($row) => [
                    'id' => $row->alliance_id, 'name' => $row->alliance->alliance_name, 'tag' => $row->alliance->alliance_tag,
                ])->all();
            $data['invitations'] = $this->service->getPendingInvitationsForUser($user->id)->filter(fn ($row) => $row->alliance)
                ->map(fn ($row) => ['id' => $row->id, 'alliance' => $row->alliance_id, 'title' => __('t_ingame.alliance.invite_received_from', [
                    'inviter' => $row->invitedBy?->username ?? '—', 'alliance' => $row->alliance->alliance_name, 'tag' => $row->alliance->alliance_tag,
                ])])->values()->all();
            return $data;
        }

        $me = $this->service->getAllianceMember($ally->id, $user->id);
        abort_unless($me, 403, __('nc.changed'));
        $can = fn (string $permission) => $me->hasPermission($permission);
        $data['rights'] = array_values(array_filter(array_keys(self::RIGHTS), $can));
        $data['founder'] = $me->isFounder();
        $data['mine'] = $this->info($ally) + [
            'internal' => $ally->internal_text, 'founderTitle' => $ally->founder_rank_name,
            'newcomerTitle' => $ally->newcomer_rank_name, 'myRank' => $this->title($ally, $me),
        ];
        if ($can('manage_ally')) {
            $data['mine']['application'] = $ally->application_text;
            $data['permissions'] = array_map(fn ($key) => __('t_ingame.alliance.perm_' . $key), self::RIGHTS);
        }
        if ($can('manage_ally') || $can('send_circular_msg')) {
            $data['ranks'] = $ally->ranks()->orderBy('sort_order')->withCount('members')->get()->map(fn ($rank) => [
                'id' => $rank->id, 'name' => $rank->rank_name, 'count' => $rank->members_count,
                'others' => $rank->members_count - (int)($me->rank_id === $rank->id),
                'rights' => $can('manage_ally') ? $rank->permissions ?? [] : [],
            ])->all();
        }
        if ($can('see_members')) {
            $members = $this->service->getAllianceMembers($ally->id);
            $homes = Planet::whereIn('user_id', $members->pluck('user_id'))->where('destroyed', 0)
                ->where('planet_type', 1)->orderBy('id')->get(['user_id','galaxy','system','planet'])->unique('user_id')->keyBy('user_id');
            foreach ($members as $member) {
                $home = $homes->get($member->user_id);
                $data['members'][] = [
                    'id' => $member->user_id, 'name' => $member->user->username, 'title' => $this->title($ally, $member),
                    'rank' => $member->rank_id, 'founder' => $member->user_id === $ally->founder_user_id,
                    'successor' => $me->isFounder() && $member->user_id !== $user->id && $member->rank?->hasPermission('right_hand'),
                    'joined' => $member->joined_at?->timestamp, 'score' => $member->user->highscore?->general_rank,
                    'home' => $home ? [$home->galaxy, $home->system, $home->planet] : null,
                    'online' => $can('see_member_online_status') ? $member->user->isOnline() : null,
                ];
            }
        }
        if ($can('see_applications')) {
            $data['applications'] = $this->service->getPendingApplications($ally->id)->map(fn ($row) => [
                'id' => $row->id, 'name' => $row->user->username, 'user' => $row->user_id,
                'created' => $row->created_at?->timestamp, 'message' => $row->application_message,
            ])->all();
        }
        $data['classes'] = $this->classes->state($user);
        foreach (AllianceClass::cases() as $class) {
            [$prefix, $count] = match ($class) {
                AllianceClass::WARRIOR => ['warrior', 4], AllianceClass::TRADER => ['trader', 5], AllianceClass::RESEARCHER => ['researcher', 3],
            };
            $data['choices'][] = ['id' => $class->value, 'name' => $class->label(), 'bonuses' =>
                array_map(fn ($i) => __('t_ingame.alliance.' . $prefix . '_bonus_' . $i), range(1, $count))];
        }
        return $data;
    }

    private function title(Alliance $ally, AllianceMember $member): string
    {
        return $ally->founder_user_id === $member->user_id ? $ally->founder_rank_name
            : ($member->rank?->rank_name ?? $ally->newcomer_rank_name);
    }
}
