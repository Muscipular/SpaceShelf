<?php

namespace OGame\Services;

use OGame\Models\UnitQueue;

class UnitCapacityService
{
    public function snapshot(PlanetService $planet, bool $lock = false): array
    {
        $queued = [];
        $queueEndsAt = 0;
        $query = UnitQueue::where('planet_id', $planet->getPlanetId())->where('processed', 0)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        foreach ($query->get(['object_id', 'object_amount', 'object_amount_progress', 'time_end']) as $item) {
            $queueEndsAt = max($queueEndsAt, (int)$item->time_end);
            $queued[$item->object_id] = ($queued[$item->object_id] ?? 0) + max(0, $item->object_amount - $item->object_amount_progress);
        }
        return [
            'queued' => $queued,
            'silo' => [
                'capacity' => $planet->getObjectLevel('missile_silo') * 10,
                'interplanetary' => $planet->getObjectAmount('interplanetary_missile'),
                'interceptor' => $planet->getObjectAmount('anti_ballistic_missile'),
            ],
            'queueEndsAt' => $queueEndsAt,
            'orderUntil' => 2147483647,
        ];
    }

    /** 已交付单位只计入库存，避免在未结束的批次中重复占用容量。 */
    public function limit(int $id, int $owned, array $state): ?int
    {
        if (in_array($id, [407, 408], true)) {
            return max(0, 1 - $owned - ($state['queued'][$id] ?? 0));
        }
        if (in_array($id, [502, 503], true)) {
            $used = ($state['silo']['interplanetary'] + ($state['queued'][503] ?? 0)) * 2
                + $state['silo']['interceptor'] + ($state['queued'][502] ?? 0);
            return max(0, intdiv($state['silo']['capacity'] - $used, $id === 503 ? 2 : 1));
        }
        return null;
    }
}
