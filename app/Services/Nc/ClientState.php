<?php

namespace OGame\Services\Nc;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Http\Controllers\AllianceDepotController;
use OGame\Http\Controllers\FleetEventsController;
use OGame\Http\Controllers\JumpGateController;
use OGame\Models\Resources;
use OGame\Services\AllianceDepotService;
use OGame\Services\BuildingQueueService;
use OGame\Services\CharacterClassService;
use OGame\Services\HalvingService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;

class ClientState
{
    private ?array $unitCapacity = null;

    private function capacity(): array
    {
        return $this->unitCapacity ??= app(\OGame\Services\UnitCapacityService::class)->snapshot($this->player->planets->current());
    }

    public const RESOURCE_IDS = [1, 2, 3, 4, 12, 212, 217, 22, 23, 24];
    public const FACILITY_IDS = [14, 21, 31, 34, 44, 15, 33, 36, 41, 42, 43];
    public const RESEARCH_IDS = [113, 120, 121, 114, 122, 115, 117, 118, 106, 108, 124, 123, 199, 109, 110, 111];
    public const PRODUCTION_IDS = [1, 2, 3, 4, 12, 212, 217];

    public function __construct(private PlayerService $player)
    {
    }

    /** @return array<string, mixed> */
    public function snapshot(Request $request): array
    {
        $planet = $this->player->planets->current();
        $page = $request->query('page', 'overview');
        $compact = $request->integer('format') === 2;
        $buildingQueue = app(BuildingQueueService::class)->retrieveQueue($planet);
        $researchQueue = app(ResearchQueueService::class)->retrieveQueue($planet);
        $unitQueue = app(UnitQueueService::class)->retrieveQueue($planet);
        $result = [
            'serverTime' => Date::now()->timestamp,
            'userId' => $this->player->getId(),
            'locale' => app()->getLocale(),
            'planet' => $this->planet($planet),
            'management' => PlanetManagement::snapshot($this->player),
            'planets' => array_values(array_map($this->planet(...), $this->player->planets->sidebarBodies())),
            'vacation' => $this->player->isInVacationMode(),
            'resources' => $this->resources($planet),
            'fields' => ['used' => $planet->getBuildingCount(), 'max' => $planet->getPlanetFieldMax()],
            'queues' => [
                'building' => $this->queue($buildingQueue->queue, 'building'),
                'research' => $this->queue($researchQueue->queue, 'research'),
                'unit' => $this->queue($unitQueue->queue, 'unit'),
            ],
            'fleet' => app(FleetEventsController::class)->fetchEventBox($this->player, app(\OGame\Services\FleetMissionService::class))->getData(true),
            'objects' => [],
            'production' => [],
            'depot' => null,
            'jump' => null,
            'csrf' => csrf_token(),
            'unitCapacity' => $this->capacity(),
        ];

        if (in_array($page, ['buildings', 'research', 'shipyard', 'defense'], true)) {
            $result['buildingInformation'] = BuildingInformation::context($this->player);
            // 全量等级快照用于前端依赖关系展示；不把排队目标当成已完成等级。
            $result['technology'] = [];
            foreach (ObjectService::getObjects() as $entry) {
                $isUnit = in_array($entry->type, [GameObjectType::Ship, GameObjectType::Defense], true);
                $result['technology'][$entry->id] = [
                    'level' => $entry->type === GameObjectType::Research ? $this->player->getResearchLevel($entry->machine_name)
                        : ($isUnit ? $planet->getObjectAmount($entry->machine_name) : $planet->getObjectLevel($entry->machine_name)),
                    'planetAllowed' => ObjectService::objectValidPlanetType($entry->machine_name, $planet),
                    'classAllowed' => ObjectService::objectCharacterClassMet($entry->machine_name, $planet),
                ];
            }
            $ids = match ($page) {
                'research' => self::RESEARCH_IDS,
                'shipyard' => array_column(ObjectService::getShipObjects(), 'id'),
                'defense' => array_column(ObjectService::getDefenseObjects(), 'id'),
                default => array_merge(self::RESOURCE_IDS, self::FACILITY_IDS),
            };
            foreach ($ids as $id) {
                $object = ObjectService::getObjectById($id);
                if (!ObjectService::objectValidPlanetType($object->machine_name, $planet)) {
                    continue;
                }
                $result['objects'][] = $this->object($id, $compact);
            }
        }
        if ($page === 'buildings') {
            $result['facilities'] = (new FacilityActions($this->player))->snapshot();
            $result['productionInformation'] = ProductionInformation::snapshot($this->player);
            foreach (self::PRODUCTION_IDS as $id) {
                $object = ObjectService::getObjectById($id);
                if (!ObjectService::objectValidPlanetType($object->machine_name, $planet)) {
                    continue;
                }
                $result['production'][] = [
                    'id' => $id, 'title' => $object->title,
                    'value' => $planet->getBuildingPercent($object->machine_name),
                    'max' => $id === 217 ? (int)(app(CharacterClassService::class)->getMaxCrawlerOverload($this->player->getUser()) / 10) : 10,
                ];
            }
            if ($planet->isPlanet() && $planet->getObjectLevel('alliance_depot') > 0) {
                $data = app(AllianceDepotController::class)->data($request, $this->player);
                $fleets = $data['holding_fleets'] ?? [];
                $missions = \OGame\Models\FleetMission::whereIn('id', array_column($fleets, 'id'))->get()->keyBy('id');
                $result['depot'] = array_values(array_map(function ($fleet) use ($missions, $planet) {
                    $mission = $missions->get($fleet['id']);
                    $fleet['costs'] = [];
                    for ($hours = 1; $hours <= 32; $hours++) {
                        // 按最终小时数计算并取整，不能用「每小时向上取整」乘小时数。
                        $fleet['costs'][] = $mission ? app(AllianceDepotService::class)->calculateSupplyRocketCost($mission, $hours) : 0;
                    }
                    $fleet['can_extend'] = $fleet['can_extend'] && $mission !== null
                        && $mission->planet_id_to === $planet->getPlanetId();
                    return $fleet;
                }, $fleets));
            }
            if ($planet->isMoon() && $planet->getObjectLevel('jump_gate') > 0) {
                $result['jump'] = $this->jump();
            }
        }

        if ($compact) {
            $settings = app(\OGame\Services\SettingsService::class);
            $economy = $settings->economySpeed();
            $result['format'] = 2;
            $result['catalogVersion'] = Catalog::data()['version'];
            $result['calculation'] = [
                'robotics' => $planet->getObjectLevel('robot_factory'),
                'nanites' => $planet->getObjectLevel('nano_factory'),
                'shipyard' => $planet->getObjectLevel('shipyard'),
                'economySpeed' => $economy == 0 ? 1 : $economy,
                'researchSpeed' => $economy * $settings->researchSpeed() ?: 1,
                'researchMultiplier' => app(CharacterClassService::class)->getResearchTimeMultiplier($this->player->getUser()),
                'technocrat' => $this->player->hasTechnocrat(),
                'energyProduction' => $planet->energyProduction()->get(),
            ];
            foreach ($result['queues'] as &$queue) {
                foreach ($queue as &$item) {
                    unset($item['title']);
                }
                unset($item);
            }
            unset($queue);
            foreach ($result['production'] as &$item) {
                unset($item['title']);
            }
            unset($item);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function planet(PlanetService $planet): array
    {
        return [
            'id' => $planet->getPlanetId(), 'name' => $planet->getPlanetName(),
            'coordinates' => $planet->getPlanetCoordinates()->asString(), 'moon' => $planet->isMoon(),
        ];
    }

    /** @return array<string, mixed> */
    private function resources(PlanetService $planet): array
    {
        $result = [];
        foreach (['metal', 'crystal', 'deuterium'] as $name) {
            $method = 'get' . ucfirst($name) . 'ProductionPerSecond';
            $storage = $name . 'Storage';
            $result[$name] = [
                'amount' => $planet->$name()->get(), 'rate' => $planet->$method(),
                'capacity' => $planet->$storage()->get(),
            ];
        }
        $result['energy'] = ['amount' => $planet->energy()->get(), 'rate' => 0, 'capacity' => null];
        $result['darkmatter'] = ['amount' => $this->player->getDarkMatter(), 'rate' => 0, 'capacity' => null];

        return $result;
    }

    /** @return array<string, float> */
    public static function price(Resources $price): array
    {
        return [
            'metal' => $price->metal->get(), 'crystal' => $price->crystal->get(),
            'deuterium' => $price->deuterium->get(), 'energy' => $price->energy->get(),
        ];
    }

    /** @return array<string, mixed> */
    public function object(int $id, bool $compact = false): array
    {
        abort_unless(in_array($id, array_merge(self::RESOURCE_IDS, self::FACILITY_IDS, self::RESEARCH_IDS, array_column(ObjectService::getShipObjects(), 'id'), array_column(ObjectService::getDefenseObjects(), 'id')), true), 404);
        $planet = $this->player->planets->current();
        $object = ObjectService::getObjectById($id);
        $name = $object->machine_name;
        $research = $object->type === GameObjectType::Research;
        $unit = in_array($object->type, [GameObjectType::Ship, GameObjectType::Defense], true);
        $current = $research ? $this->player->getResearchLevel($name) : ($unit ? $planet->getObjectAmount($name) : $planet->getObjectLevel($name));
        $queue = $research ? app(ResearchQueueService::class)->retrieveQueue($planet) : app(BuildingQueueService::class)->retrieveQueue($planet);
        $afterQueue = $current;
        if ($research) {
            // 研究队列的展示排序不等于执行顺序，目标等级与入队服务的计数规则保持一致。
            $afterQueue += app(ResearchQueueService::class)->activeResearchQueueItemCount($this->player, $id);
        } else {
            foreach ($queue->queue as $item) {
                if ($item->object->id === $id) {
                    $afterQueue = $item->level_target;
                }
            }
        }
        $unitLimit = $unit ? app(\OGame\Services\UnitCapacityService::class)->limit($id, $current, $this->capacity()) : null;
        $next = $unit ? 1 : $afterQueue + 1;
        $price = $compact ? null : ObjectService::getObjectRawPrice($name, $unit ? 0 : $next);
        $requirementsMet = $unit ? ObjectService::objectRequirementsMet($name, $planet) : ObjectService::objectRequirementsMetWithQueue($name, $next, $planet);
        $reason = null;
        if ($this->player->isInVacationMode()) {
            $reason = 'vacation';
        } elseif (!ObjectService::objectValidPlanetType($name, $planet)) {
            $reason = 'unavailable';
        } elseif (!$requirementsMet) {
            $reason = 'requirements';
        } elseif (!ObjectService::objectCharacterClassMet($name, $planet)) {
            $reason = 'classRequired';
        } elseif (!$unit && $queue->isQueueFull()) {
            $reason = 'queueFull';
        } elseif (!$unit && !$research && $object->consumesPlanetField && $planet->getBuildingCount() >= $planet->getPlanetFieldMax()) {
            $reason = 'fieldsFull';
        } elseif ($name === 'research_lab' && $this->player->isResearching()) {
            $reason = 'busyResearch';
        } elseif (in_array($name, ['shipyard', 'nano_factory'], true) && $this->player->isBuildingShipsOrDefense()) {
            $reason = 'busyShipyard';
        } elseif ($research && $this->player->isBuildingObject('research_lab')) {
            $reason = 'busyLab';
        } elseif ($unit && ($planet->isBuildingObject('shipyard') || $planet->isBuildingObject('nano_factory'))) {
            $reason = 'busyShipyard';
        } elseif ($unit && $unitLimit === 0) {
            $reason = 'unitLimitReached';
        } elseif (!$compact && !$planet->hasResources($price, in_array($name, ['terraformer', 'space_dock'], true))) {
            $reason = 'resourcesLow';
        }
        $requirements = [];
        foreach ($object->requirements as $requirement) {
            $required = ObjectService::getObjectByMachineName($requirement->object_machine_name);
            $level = $required->type === GameObjectType::Research
                ? $this->player->getResearchLevel($required->machine_name) : $planet->getObjectLevel($required->machine_name);
            $requirements[] = $compact ? ['id' => $required->id, 'current' => $level]
                : ['id' => $required->id, 'title' => $required->title, 'level' => $requirement->level, 'current' => $level];
        }
        $duration = $compact ? null : ($research ? $planet->getTechnologyResearchTime($name, $next)
            : ($unit ? $planet->getUnitConstructionTime($name) : $planet->getBuildingConstructionTime($name, $next)));
        $downgrade = null;
        if (!$research && !$unit && $afterQueue > 0 && $object->canBeTornDown) {
            $cost = ObjectService::getObjectDowngradePrice($name, $planet, $afterQueue);
            $downgradeReason = null;
            if ($this->player->isInVacationMode()) {
                $downgradeReason = 'vacation';
            } elseif ($queue->isQueueFull()) {
                $downgradeReason = 'queueFull';
            } elseif (!ObjectService::canDowngradeBuilding($name, $planet)) {
                $downgradeReason = 'unavailable';
            } elseif ($name === 'research_lab' && $this->player->isResearching()) {
                $downgradeReason = 'busyResearch';
            } elseif (in_array($name, ['shipyard', 'nano_factory'], true) && $this->player->isBuildingShipsOrDefense()) {
                $downgradeReason = 'busyShipyard';
            } elseif ($name === 'missile_silo' && ($planet->getObjectAmount('interplanetary_missile') + $planet->getObjectAmount('anti_ballistic_missile')) > 0) {
                $downgradeReason = 'missilesPresent';
            } elseif (!$compact && !$planet->hasResources($cost)) {
                $downgradeReason = 'resourcesLow';
            }
            $downgrade = [
                'target' => $afterQueue - 1, 'price' => self::price($cost),
                'duration' => $compact ? null : $planet->getBuildingDowngradeTime($name, $afterQueue),
                'reason' => $downgradeReason,
                'quote' => hash('sha256', json_encode([$planet->getPlanetId(), $id, $afterQueue, self::price($cost)], JSON_THROW_ON_ERROR)),
            ];
        }

        $result = [
            'id' => $id, 'name' => $name, 'title' => $object->title,
            'description' => strip_tags($object->description),
            'group' => $research ? 'research' : (in_array($id, self::RESOURCE_IDS, true) ? 'resources' : 'facilities'),
            'unit' => $unit, 'kind' => $object->type->value, 'level' => $current, 'target' => $next,
            'queuedAmount' => $unit ? ($this->capacity()['queued'][$id] ?? 0) : 0,
            'unitLimit' => $unitLimit,
            'price' => $price ? self::price($price) : null, 'duration' => $duration, 'reason' => $reason,
            'requirements' => $requirements, 'downgrade' => $downgrade,
            'maxAmount' => $unit && !$compact ? ObjectService::getObjectMaxBuildAmount($name, $planet, $requirementsMet && ObjectService::objectCharacterClassMet($name, $planet)) : 1,
            'missiles' => $id === 44 ? [
                'used' => ($planet->getObjectAmount('interplanetary_missile') + ($this->capacity()['queued'][503] ?? 0)) * 2
                    + $planet->getObjectAmount('anti_ballistic_missile') + ($this->capacity()['queued'][502] ?? 0),
                'max' => $current * 10,
            ] : null,
        ];
        if ($compact) {
            unset($result['name'], $result['title'], $result['description'], $result['group'], $result['unit'],
                $result['price'], $result['duration'], $result['maxAmount']);
            $result['researchLab'] = $research ? $planet->getResearchNetworkLabLevel($name) : 0;
            if ($result['downgrade'] !== null) {
                unset($result['downgrade']['duration']);
            }
        }
        return $result;
    }

    /** @param array<object> $items @return array<array<string, mixed>> */
    private function queue(array $items, string $kind): array
    {
        $now = Date::now()->timestamp;
        $result = [];
        if ($kind === 'research') {
            usort($items, fn ($a, $b) => ((int)$b->building <=> (int)$a->building) ?: ($a->id <=> $b->id));
        }
        foreach ($items as $index => $item) {
            $active = $kind === 'unit' ? $index === 0 : $item->building;
            $cost = null;
            if ($active && $item->time_countdown > 0) {
                $cost = app(HalvingService::class)->calculateHalvingCost($item->time_countdown, $kind);
            }
            $result[] = [
                'id' => $item->id, 'objectId' => $item->object->id, 'title' => $item->object->title,
                'planetId' => $kind === 'research' ? $item->planet->getPlanetId() : $this->player->getCurrentPlanetId(),
                'planetName' => $kind === 'research' ? $item->planet->getPlanetName() : $this->player->planets->current()->getPlanetName(),
                'coordinates' => $kind === 'research' ? $item->planet->getPlanetCoordinates()->asString() : $this->player->planets->current()->getPlanetCoordinates()->asString(),
                'active' => $active, 'endsAt' => $active ? $now + $item->time_countdown : null,
                'nextUnitAt' => $kind === 'unit' && $active ? $now + $item->time_countdown_object_next : null,
                'total' => $item->time_total,
                'secondsPerUnit' => $kind === 'unit' ? max(1, $item->time_countdown_per_object) : null,
                'level' => $kind === 'unit' ? null : $item->level_target,
                'amount' => $kind === 'unit' ? $item->object_amount_remaining : null,
                'downgrade' => $item->is_downgrade ?? false,
                'halved' => $item->dm_halved ?? false,
                'cost' => $cost,
            ];
        }
        return $result;
    }

    /** @return array<string, mixed> */
    private function jump(): array
    {
        $data = app(JumpGateController::class)->data(request(), $this->player);
        // 目标月球沿用顶部天体列表中所属星球的排序；不改变资格、冷却或默认目标。
        $bodyOrder = array_flip(array_map(fn ($body) => $body->getPlanetId(), $this->player->planets->sidebarBodies()));
        $targets = $data['target_moons'];
        usort($targets, fn ($left, $right) =>
            ($bodyOrder[$left['moon']->getPlanetId()] ?? PHP_INT_MAX) <=> ($bodyOrder[$right['moon']->getPlanetId()] ?? PHP_INT_MAX)
        );
        return [
            'readyAt' => Date::now()->timestamp + $data['cooldown_remaining'],
            'defaultTarget' => $data['default_target']?->getPlanetId(),
            'targets' => array_map(fn ($target) => $this->planet($target['moon']) + [
                'readyAt' => Date::now()->timestamp + $target['cooldown_remaining'],
            ], $targets),
            'ships' => array_values(array_map(fn ($ship) => [
                'id' => $ship['id'], 'title' => $ship['title'], 'amount' => $ship['amount'],
            ], array_filter($data['available_ships'], fn ($ship) => $ship['amount'] > 0))),
        ];
    }
}
