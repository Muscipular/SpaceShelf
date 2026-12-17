<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\UnitQueue;
use OGame\ViewModels\Queue\UnitQueueListViewModel;
use OGame\ViewModels\Queue\UnitQueueViewModel;
use RuntimeException;

/**
 * Class UnitQueueService.
 *
 * UnitQueueService object.
 *
 * @package OGame\Services
 */
class UnitQueueService
{
    /**
     * The queue model where this class should get its data from.
     *
     * @var UnitQueue
     */
    private UnitQueue $model;

    /**
     * UnitQueueService constructor.
     */
    public function __construct()
    {
        $this->model = new UnitQueue();
    }

    /**
     * Retrieve current unit build queue for a planet.
     *
     * @param PlanetService $planet
     * @return UnitQueueListViewModel
     * @throws Exception
     */
    public function retrieveQueue(PlanetService $planet): UnitQueueListViewModel
    {
        // Fetch queue items from model
        $queue_items = $this->model->where([
            ['planet_id', $planet->getPlanetId()],
            ['processed', 0],
        ])
            ->orderBy('time_start', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // Convert to ViewModel array
        $list = array();
        foreach ($queue_items as $item) {
            $object = ObjectService::getObjectById($item['object_id']);

            $time_countdown = $item->time_end - (int)Date::now()->timestamp;
            if ($time_countdown < 0) {
                $time_countdown = 0;
            }

            // Calculate when next unit will be processed and given.
            $time_per_unit = ($item->time_end - $item->time_start) / $item->object_amount;

            // Get timestamp where a unit has been presented lastly.
            $last_update = $item->time_progress;
            if ($last_update < $item->time_start) {
                $last_update = $item->time_start;
            }
            $last_update_diff = (int)Date::now()->timestamp - $last_update;
            $time_countdown_next_single = $time_per_unit - $last_update_diff;

            $viewModel = new UnitQueueViewModel(
                $item['id'],
                $object,
                $time_countdown,
                $item['time_end'] - $item['time_start'],
                $item['object_amount'],
                $item['object_amount'] - $item['object_amount_progress'],
                $time_countdown_next_single,
                $time_per_unit,
                (bool)$item['dm_halved'],
            );

            $list[] = $viewModel;
        }

        // Create QueueListViewModel
        return new UnitQueueListViewModel($list);
    }

    /**
     * Retrieve current unit build queue for a planet.
     *
     * @param int $planet_id
     * @return Collection<int, UnitQueue>
     */
    public function retrieveBuilding(int $planet_id): Collection
    {
        // Fetch queue items from model
        return $this->model->where([
            ['planet_id', $planet_id],
            ['time_start', '<=', Date::now()->timestamp],
            ['processed', 0],
        ])
            ->orderBy('time_start', 'asc')
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Get the amount of already existing queue items for a particular
     * building.
     *
     * @param PlanetService $planet
     * @param int $building_id
     * @return int
     */
    public function activeBuildingQueueItemCount(PlanetService $planet, int $building_id): int
    {
        // Fetch queue items from model
        return $this->model->where([
            ['planet_id', $planet->getPlanetId()],
            ['object_id', $building_id],
            ['processed', 0],
        ])
            ->count();
    }

    public function isBuildingShipsOrDefense(int $planet_id): bool
    {
        $shipObjectIds = Cache::rememberForever('ship-and-defense-object-ids', function () {
            return array_column([...ObjectService::getShipObjects(),...ObjectService::getDefenseObjects()], 'id');
        });

        return (bool)$this->model
            ->where([
                ['planet_id', $planet_id],
                ['processed', 0],
            ])
            ->whereIn('object_id', $shipObjectIds)
            ->count();
    }

    /**
     * Add a building to the building queue for the current planet.
     *
     * @param PlanetService $planet
     * @param int $object_id
     * @param int $requested_build_amount
     *
     * @return UnitQueue|null
     * @throws Exception
     */
    public function add(PlanetService $planet, int $object_id, int $requested_build_amount, bool $strict = false): ?UnitQueue
    {
        // 原版与新客户端共用星球锁，容量检查与入队必须原子执行。
        return DB::transaction(function () use ($planet, $object_id, $requested_build_amount, $strict) {
            $ownerId = $planet->getPlayer()?->getId();
            User::whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $lockedPlanet = Planet::whereKey($planet->getPlanetId())->where('user_id', $ownerId)->lockForUpdate()->firstOrFail();
            // 使用锁定行，避免外层事务已有读快照时重新读回旧库存。
            $planet->setPlanet($lockedPlanet);
            return $this->addLocked($planet, $object_id, $requested_build_amount, $strict);
        });
    }

    private function addLocked(PlanetService $planet, int $object_id, int $requested_build_amount, bool $strict): ?UnitQueue
    {
        // @TODO: add checks that current logged in user is owner of planet
        // and is able to add this object to the building queue.

        // Only allow positive numbers.
        if ($requested_build_amount < 1) {
            return null;
        }

        $object = ObjectService::getObjectById($object_id);

        // Only ships and defense units can be added to the unit queue.
        if ($object->type !== GameObjectType::Ship && $object->type !== GameObjectType::Defense) {
            throw new Exception('Only ships and defense units can be added to the unit queue.');
        }

        // Check if user satisifes requirements to build this object.
        $requirements_met = ObjectService::objectRequirementsMet($object->machine_name, $planet);

        // Check if user satisifes character class requirements to build this object.
        $character_class_met = ObjectService::objectCharacterClassMet($object->machine_name, $planet);
        if (!$character_class_met) {
            // If character class requirements are not met, stop here.
            return null;
        }

        // Sanity check: check if the planet has enough resources to build
        // the amount requested. If not, then adjust the ordered amount.
        // E.g. if a player orders 100 units but can only afford 60 units,
        // 60 units will be added to the queue and resources will be deducted.
        $max_build_amount = ObjectService::getObjectMaxBuildAmount($object->machine_name, $planet, $requirements_met, true);
        if ($requested_build_amount > $max_build_amount) {
            if ($strict) {
                throw new Exception(__('nc.changed'));
            }
            $requested_build_amount = $max_build_amount;
        }

        if ($requested_build_amount < 1) {
            // If the requested amount is less than 1, then we can't build
            // anything. So we stop here.
            return null;
        }

        // Get price per unit
        $price_per_unit = ObjectService::getObjectPrice($object->machine_name, $planet);
        $total_price = $price_per_unit->multiply($requested_build_amount);

        // @TODO: add abstraction and unittest to see if multiplication
        // of resource prices works correctly in unit build orders.

        // Calculate build time per unit
        // should be different from buildings.
        $build_time_unit = $planet->getUnitConstructionTime($object->machine_name);
        $build_time_total = $build_time_unit * $requested_build_amount;

        // Time this order will start
        $time_start = (int)Date::now()->timestamp;

        // If there are other orders already in the queue, use the highest
        // time_end as the start time of this order.
        $last_time_end = (int)UnitQueue::where('planet_id', $planet->getPlanetId())->where('processed', 0)
            ->orderBy('time_end', 'desc')->lockForUpdate()->value('time_end');
        if ($last_time_end) {
            $time_start = $last_time_end;
        }

        if ($strict && ($requested_build_amount > 2147483647 || $time_start + $build_time_total > 2147483647)) {
            throw new Exception(__('nc.unitOrderTooLarge'));
        }

        $queue = new $this->model();
        $queue->planet_id = $planet->getPlanetId();
        $queue->object_id = $object_id;
        $queue->object_amount = $requested_build_amount;
        $queue->time_duration = $build_time_total;
        $queue->time_start = $time_start;
        $queue->time_end = $queue->time_start + $queue->time_duration;
        $queue->metal = $total_price->metal->get();
        $queue->crystal = $total_price->crystal->get();
        $queue->deuterium = $total_price->deuterium->get();

        // Deduct resources
        try {
            $planet->deductResources($total_price);
        } catch (RuntimeException $e) {
            if ($strict) {
                throw $e;
            }
            // Insufficient resources (atomic check failed) so we don't create the queue item.
            return null;
        }

        // Save the new queue item which will automatically start it.
        $queue->saveOrFail();
        return $queue;
    }

    /**
     * Retrieve the end time of any items that are already in the queue.
     *
     * If there are no items in the queue, FALSE will be returned.
     *
     * @param PlanetService $planet
     * @return int
     */
    public function retrieveQueueTimeEnd(PlanetService $planet): int
    {
        // Fetch queue items from model
        $queue_item = $this->model->where([
            ['planet_id', $planet->getPlanetId()],
            ['processed', 0],
        ])
            ->orderBy('time_end', 'desc')
            ->first();

        if ($queue_item) {
            return $queue_item->time_end;
        }

        return 0;
    }

    /**
     * Get a queue item by ID and planet ID.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @return UnitQueue|null The queue item or null if not found
     */
    public function getQueueItemById(int $queueItemId, int $planetId): UnitQueue|null
    {
        return $this->model->where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->where('processed', 0)
            ->first();
    }

    /**
     * Update the time_end field of a queue item.
     *
     * @param int $queueItemId The queue item ID
     * @param int $planetId The planet ID
     * @param int $newTimeEnd The new time_end value (Unix timestamp)
     * @return void
     */
    public function updateTimeEnd(int $queueItemId, int $planetId, int $newTimeEnd): void
    {
        $this->model->where('id', $queueItemId)
            ->where('planet_id', $planetId)
            ->update(['time_end' => $newTimeEnd]);
    }
}
