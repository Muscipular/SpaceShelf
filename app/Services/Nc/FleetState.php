<?php

namespace OGame\Services\Nc;

use Illuminate\Support\Facades\Date;
use OGame\Enums\FleetIntelLevel;
use OGame\Factories\GameMissionFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Services\CharacterClassService;
use OGame\Services\FleetMissionService;
use OGame\Services\IncomingFleetIntelService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class FleetState
{
    public const MISSIONS = [1, 3, 4, 5, 6, 7, 8, 9, 15];
    public const SHIPS = ['light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'bomber', 'destroyer', 'deathstar', 'reaper', 'pathfinder', 'small_cargo', 'large_cargo', 'colony_ship', 'recycler', 'espionage_probe'];

    public function __construct(private PlayerService $player)
    {
    }

    public function slots(): array
    {
        return [
            'fleet' => ['used' => $this->player->getFleetSlotsInUse(), 'max' => $this->player->getFleetSlotsMax()],
            'expedition' => ['used' => $this->player->getExpeditionSlotsInUse(), 'max' => $this->player->getExpeditionSlotsMax()],
        ];
    }

    public function configuration(): array
    {
        $planet = $this->player->planets->current();
        $settings = app(SettingsService::class);
        $classes = app(CharacterClassService::class);
        $ships = [];
        foreach (self::SHIPS as $name) {
            $object = ObjectService::getUnitObjectByMachineName($name);
            $ships[] = [
                'id' => $object->id, 'title' => $object->title, 'amount' => $planet->getObjectAmount($name),
                'speed' => $object->properties->speed->calculate($this->player)->totalValue,
                'cargo' => $object->properties->capacity->calculate($this->player)->totalValue,
                'fuelCapacity' => $object->properties->fuel_capacity->calculate($this->player)->totalValue,
                'fuel' => $object->properties->fuel->rawValue,
            ];
        }
        $speeds = [];
        for ($speed = $classes->hasDetailedFleetSpeedSettings($this->player->getUser()) ? 0.5 : 1; $speed <= 10; $speed += 0.5) {
            $speeds[] = $speed;
        }
        $missionSpeeds = [];
        foreach (self::MISSIONS as $id) {
            $mission = GameMissionFactory::getMissionById($id, []);
            $missionSpeeds[$id] = match ($mission->getFleetSpeedType()->name) {
                'war' => $settings->fleetSpeedWar(),
                'holding' => $settings->fleetSpeedHolding(),
                default => $settings->fleetSpeedPeaceful(),
            };
        }
        return [
            'serverTime' => Date::now()->timestamp, 'slots' => $this->slots(), 'ships' => $ships,
            'origin' => $this->destination($planet),
            'defaultProbes' => $this->player->getEspionageProbesAmount() ?? 1,
            'destinations' => array_values(array_map($this->destination(...), $this->player->planets->sidebarBodies())),
            'resources' => ['metal' => $planet->metal()->get(), 'crystal' => $planet->crystal()->get(), 'deuterium' => $planet->deuterium()->get()],
            'speeds' => $speeds, 'missionSpeeds' => $missionSpeeds,
            'fuelSpeed' => $settings->fleetSpeed(),
            'fuelMultiplier' => $classes->getDeuteriumConsumptionMultiplier($this->player->getUser()),
            'maxHolding' => 32, 'maxExpedition' => $this->player->getResearchLevel('astrophysics'),
            'bounds' => ['galaxy' => $settings->numberOfGalaxies(), 'system' => UniverseConstants::MAX_SYSTEM_COUNT, 'position' => UniverseConstants::EXPEDITION_POSITION],
            'vacation' => $this->player->isInVacationMode(), 'hasAdmiral' => $this->player->hasAdmiral(),
        ];
    }

    private function destination($planet): array
    {
        $coordinate = $planet->getPlanetCoordinates();
        return [
            'id' => $planet->getPlanetId(), 'name' => $planet->getPlanetName(),
            'galaxy' => $coordinate->galaxy, 'system' => $coordinate->system, 'position' => $coordinate->position,
            'type' => $planet->getPlanetType()->value,
        ];
    }

    public function units(array $ships): UnitCollection
    {
        $allowed = [];
        foreach (self::SHIPS as $name) {
            $object = ObjectService::getUnitObjectByMachineName($name);
            $allowed[$object->id] = $object;
        }
        $units = new UnitCollection();
        $count = 0;
        foreach ($ships as $id => $amount) {
            abort_unless(ctype_digit((string)$id) && isset($allowed[$id]), 422, __('nc.unavailable'));
            if ($amount > 0) {
                $units->addUnit($allowed[$id], (int)$amount);
                $count += $amount;
            }
        }
        abort_unless($count > 0, 422, __('nc.selectShips'));
        return $units;
    }

    public function target(array $input): array
    {
        $planet = $this->player->planets->current();
        $coordinate = new Coordinate($input['galaxy'], $input['system'], $input['position']);
        $type = PlanetType::from($input['type']);
        $units = $this->units($input['ships']);
        $service = app(FleetMissionService::class);
        $missions = [];
        $factors = [];
        foreach (self::MISSIONS as $id) {
            $mission = GameMissionFactory::getMissionById($id, []);
            $possible = $mission->isMissionPossible($planet, $coordinate, $type, $units);
            $missions[] = ['id' => $id, 'title' => $service->missionTypeToLabel($id), 'available' => $possible->possible, 'reason' => $possible->possible ? null : ($possible->error ?: __('nc.unavailable'))];
            $factors[$id] = $service->allianceFlightFactor($planet, $coordinate, $id, $type);
        }
        return [
            'distance' => $service->calculateFleetMissionDistance($planet, $coordinate),
            'fuelFactor' => $service->allianceFlightFactor($planet, $coordinate, null, $type),
            'flightFactors' => $factors, 'missions' => $missions,
        ];
    }

    public function quote(array $input): array
    {
        $planet = $this->player->planets->current();
        $coordinate = new Coordinate($input['galaxy'], $input['system'], $input['position']);
        $type = PlanetType::from($input['type']);
        $units = $this->units($input['ships']);
        abort_unless($planet->hasUnits($units), 409, __('nc.changed'));
        $config = $this->configuration();
        abort_unless(in_array((float)$input['speed'], array_map('floatval', $config['speeds']), true), 422, __('nc.unavailable'));
        $id = $input['mission'];
        abort_unless(in_array($id, self::MISSIONS, true), 422, __('nc.unavailable'));
        $hours = $input['hours'];
        abort_unless(match ($id) {
            15 => $hours >= 1 && $hours <= $config['maxExpedition'],
            5 => $hours >= 0 && $hours <= $config['maxHolding'],
            default => $hours === 0,
        }, 422, __('nc.unavailable'));
        $service = app(FleetMissionService::class);
        $mission = GameMissionFactory::getMissionById($id, []);
        $fuel = $service->calculateConsumption($planet, $units, $coordinate, $hours, $input['speed'], $type);
        $resources = new Resources($input['metal'], $input['crystal'], $input['deuterium'] + $fuel, 0);
        // 校验复用实际派遣入口，预览不调用 start、不扣资源。
        $mission->startMissionSanityChecks($planet, $coordinate, $type, $units, $resources);
        $cargo = $units->getTotalCargoCapacity($this->player);
        $fuelCapacity = $units->getTotalFuelCapacity($this->player);
        abort_if($fuel > $fuelCapacity, 422, __('nc.fleetFuelCapacity'));
        abort_if($input['metal'] + $input['crystal'] + $input['deuterium'] > $cargo, 422, __('nc.fleetCargoExceeded'));
        return [
            'fuel' => $fuel, 'cargo' => $cargo, 'fuelCapacity' => $fuelCapacity,
            'duration' => $service->calculateFleetMissionDuration($planet, $coordinate, $units, $mission, $input['speed'], $type),
        ];
    }

    public function canRecall(FleetMission $row): bool
    {
        $now = Date::now()->timestamp;
        return $row->user_id === $this->player->getId() && !$row->parent_id && !$row->canceled
            && $row->mission_type !== 10 && $row->time_arrival > $now
            && !($row->mission_type === 4 && $row->planet_id_from === $row->planet_id_to)
            && (!$row->processed || ($row->mission_type === 5 && $row->time_holding > 0 && $row->time_arrival - $row->time_holding <= $now));
    }

    private function journey(FleetMission $row, ?FleetMission $parent, bool $own, int $now, FleetMissionService $service): array
    {
        $returning = (bool)$row->parent_id;
        $original = $returning ? ($own ? $parent : null) : $row;
        $recalled = $original && (bool)$original->canceled;
        $departure = $original ? (int)$original->time_departure : null;
        $holding = $original && !$recalled ? (int)($original->time_holding ?? 0) : 0;
        // 召回会覆盖原到达及驻留数据，无法恢复的历史时间必须保持未知。
        $arrival = $original && !$recalled
            ? (int)$original->time_arrival - ($original->mission_type === 5 ? $holding : 0) : null;
        $holdEnd = $holding > 0 && $arrival !== null ? $arrival + $holding : null;
        return [
            'departureAt' => $departure, 'arrivalAt' => $arrival, 'holdingUntil' => $holdEnd,
            'recallAt' => $recalled ? (int)$row->time_departure : null,
            'returnAt' => $returning ? (int)$row->time_arrival : null,
            'returnExpected' => !$returning && $own && $service->missionHasReturnMission($row->mission_type),
            'arrivalDone' => $arrival !== null && ($returning || $holding > 0 && $arrival <= $now),
            'holdingDone' => $holdEnd !== null && $returning,
        ];
    }

    public function movements(): array
    {
        $service = app(FleetMissionService::class);
        $rows = $service->getActiveFleetMissionsForCurrentPlayer();
        $now = Date::now()->timestamp;
        // 仅关联己方返航任务，不能借父任务扩大他人舰队情报。
        $parentIds = $rows->where('user_id', $this->player->getId())->pluck('parent_id')->filter()->unique();
        $parents = FleetMission::where('user_id', $this->player->getId())->whereIn('id', $parentIds)->get()->keyBy('id');
        $ids = $rows->pluck('planet_id_from')->merge($rows->pluck('planet_id_to'))->filter()->unique();
        $names = Planet::whereIn('id', $ids)->pluck('name', 'id');
        $movements = [];
        foreach ($rows as $row) {
            $own = $row->user_id === $this->player->getId();
            $intel = app(IncomingFleetIntelService::class)->getIntel($this->player, $row->user_id ?? 0);
            $returning = (bool)$row->parent_id;
            $holding = $returning ? 0 : (int)($row->time_holding ?? 0);
            $arrival = $row->time_arrival - (!$returning && $row->mission_type === 5 ? $holding : 0);
            $holdEnd = $arrival + $holding;
            $atTarget = !$returning && $holding > 0 && $arrival <= $now;
            $next = $atTarget ? $holdEnd : $arrival;
            $from = ['id' => $row->planet_id_from, 'name' => $names[$row->planet_id_from] ?? '', 'coordinates' => $row->galaxy_from . ':' . $row->system_from . ':' . $row->position_from, 'type' => $row->type_from];
            $to = ['id' => $row->planet_id_to, 'name' => $names[$row->planet_id_to] ?? '', 'coordinates' => $row->galaxy_to . ':' . $row->system_to . ':' . $row->position_to, 'type' => $row->type_to];
            $ships = [];
            if ($intel->level->value >= FleetIntelLevel::ShipTypes->value) {
                foreach ($service->getFleetUnits($row)->units as $unit) {
                    if ($unit->amount > 0) {
                        $ships[] = ['id' => $unit->unitObject->id, 'title' => $unit->unitObject->title,
                            'amount' => $intel->level === FleetIntelLevel::ShipCounts ? $unit->amount : null];
                    }
                }
            }
            $movements[] = [
                'id' => $row->id, 'own' => $own, 'mission' => $service->missionTypeToLabel($row->mission_type),
                'status' => $own ? 'friendly' : (in_array($row->mission_type, [1, 2, 6, 7, 9, 10], true) ? 'hostile' : 'neutral'),
                'phase' => $returning ? 'fleetReturning' : ($atTarget ? 'fleetHolding' : 'fleetOutbound'),
                'from' => $returning ? $to : $from, 'to' => $returning ? $from : $to,
                'nextAt' => $next, 'departedAt' => $row->time_departure, 'canRecall' => $this->canRecall($row),
                'journey' => $this->journey($row, $own ? $parents->get($row->parent_id) : null, $own, $now, $service),
                'ships' => $ships, 'count' => $intel->level->value >= FleetIntelLevel::UnitCount->value ? $service->getFleetUnitCount($row) : null,
                'cargo' => $intel->showCargo ? ClientState::price($service->getResources($row)) : null,
            ];
        }
        usort($movements, fn ($a, $b) => $a['nextAt'] <=> $b['nextAt']);
        return ['serverTime' => $now, 'slots' => $this->slots(), 'movements' => $movements];
    }
}
