<?php

namespace OGame\Services\Nc;

use Illuminate\Support\Facades\DB;
use OGame\Enums\StarterAidReward;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\PlayerService;
use OGame\Services\StarterAidService;

final class RewardState
{
    public function __construct(private StarterAidService $aid) {}

    // 只返回时间区间，倒计时和当前实际可缩短的秒数由前端计算。
    private function queue(int $uid, int $pid, string $kind): array
    {
        $query = DB::table($kind.'_queues')->where('processed', 0)->where('time_end', '>', now()->timestamp);
        if ($kind === 'research') {
            $query->whereIn('planet_id', DB::table('planets')->select('id')->where('user_id', $uid));
        } else {
            $query->where('planet_id', $pid);
        }
        if ($kind !== 'unit') {
            $query->where('building', 1)->where('canceled', 0);
        }
        return $query->get(['time_start', 'time_end'])->map(fn ($r) => [(int)$r->time_start, (int)$r->time_end])->all();
    }

    public function snapshot(int $uid, int $pid, bool $summary = false): array
    {
        $player = new PlayerService($uid);
        $groups = $this->aid->getGroupedRewards($player);
        $available = 0;
        $rows = [];
        foreach ($groups as $state => $rewards) {
            foreach ($rewards as $reward) {
                $kind = $reward->getQueueReductionType();
                $times = $state === 'new' && $kind ? $this->queue($uid, $pid, $kind) : [];
                if ($state === 'new' && (!$kind || $times)) {
                    $available++;
                }
                if ($summary) {
                    continue;
                }
                $resources = $reward->getResourceGrant();
                $unit = $reward->getUnitGrant();
                $benefit = [];
                foreach (['metal', 'crystal', 'deuterium'] as $res) {
                    if ($resources && $resources->{$res}->get() > 0) {
                        $benefit[] = ['label' => __('nc.'.$res), 'amount' => (int)$resources->{$res}->get()];
                    }
                }
                if ($unit) {
                    $benefit[] = ['label' => __('t_resources.'.$unit['machine_name'].'.title'), 'amount' => $unit['amount']];
                }
                $days = $reward->getOfficerGrantDays();
                if ($days) {
                    $benefit[] = ['label' => __('t_ingame.resource_settings.commanding_staff'), 'amount' => $days];
                }
                $rows[] = [
                    'id' => $reward->value, 'state' => $state, 'kind' => $kind, 'times' => $times,
                    'unlock' => $player->getUser()->created_at?->copy()->addDays($reward->getDispatchDay() - 1)->timestamp,
                    'title' => __('t_rewards.rewards.'.$reward->value.'.title'),
                    'message' => $this->aid->getRewardMessage($reward, $player->getUsername(false)),
                    'benefit' => $benefit, 'days' => $days, 'seconds' => $reward->getQueueReductionSeconds(),
                ];
            }
        }
        return ['rows' => $rows, 'available' => $available, 'serverTime' => now()->timestamp];
    }

    public function claim(int $uid, int $pid, StarterAidReward $reward): void
    {
        DB::transaction(function () use ($uid, $pid, $reward) {
            $user = User::whereKey($uid)->lockForUpdate()->firstOrFail();
            abort_if($user->vacation_mode, 403, __('auction.vacation'));
            abort_unless(Planet::whereKey($pid)->where('user_id', $uid)->where('destroyed', 0)->lockForUpdate()->first(),
                404, __('nc.planetUnavailable'));
            $player = new PlayerService($uid);
            $player->setRequestPlanetId($pid);
            abort_unless($this->aid->claim($player, $reward, true), 409, __('t_rewards.claim_failed'));
        });
    }
}
