<?php

namespace OGame\Services\Nc;

use Illuminate\Http\Request;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\WreckField;
use OGame\Services\ObjectService;
use OGame\Services\PhalanxService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\WreckFieldService;

class FacilityActions
{
    public const ACTIONS = ['wreck-start', 'wreck-collect', 'wreck-burn', 'destroy-missiles', 'phalanx'];

    public function __construct(private PlayerService $player)
    {
    }

    public static function rules(string $action): array
    {
        return match ($action) {
            'phalanx' => [
                'galaxy' => 'required|integer|min:1',
                'system' => 'required|integer|between:1,' . UniverseConstants::MAX_SYSTEM_COUNT,
                'position' => 'required|integer|between:1,' . UniverseConstants::MAX_PLANET_POSITION,
                'cost' => 'required|integer|min:0',
            ],
            'destroy-missiles' => [
                'ipm' => 'required|integer|min:0', 'abm' => 'required|integer|min:0',
                'stock_ipm' => 'required|integer|min:0', 'stock_abm' => 'required|integer|min:0',
            ],
            default => ['field_id' => 'required|integer|min:1', 'revision' => 'required|string|size:64'],
        };
    }

    private function wrecks(): WreckFieldService
    {
        return new WreckFieldService($this->player, app(SettingsService::class));
    }

    private function revision(WreckField $field): string
    {
        // 不包含随时间变化的倒计时。新加入的船只、部分领取或状态变化都会使旧确认失效。
        return hash('sha256', json_encode([$field->id, $field->status, $field->ship_data,
            $field->expires_at->timestamp, $field->repair_started_at?->timestamp,
            $field->repair_completed_at?->timestamp], JSON_THROW_ON_ERROR));
    }

    public function snapshot(): array
    {
        $planet = $this->player->planets->current();
        if ($planet->isMoon()) {
            $level = $planet->getObjectLevel('sensor_phalanx');
            $service = app(PhalanxService::class);
            $origin = $planet->getPlanetCoordinates();
            return ['scanner' => [
                'galaxy' => $origin->galaxy, 'system' => $origin->system, 'level' => $level,
                'systems' => UniverseConstants::MAX_SYSTEM_COUNT, 'positions' => UniverseConstants::MAX_PLANET_POSITION,
                'range' => $level ? $service->calculatePhalanxRange($level, $this->player->getId()) : 0,
                'required' => __('alliance_class.moon_required'),
                'cost' => $service->getScanCost(), 'use' => __('t_ingame.galaxy.use_phalanx'),
                'outOfRange' => __('alliance_class.out_of_range'), 'insufficient' => __('t_ingame.galaxy.phalanx_no_deut'),
            ]];
        }

        $level = $planet->getObjectLevel('space_dock');
        $service = $this->wrecks();
        $fields = [];
        foreach ($level ? $service->getAllWreckFieldsForCurrentPlanet($planet) : [] as $batch) {
            $field = $batch['wreck_field'];
            $ships = [];
            foreach ($batch['ship_data'] as $ship) {
                $ships[] = ['name' => ObjectService::getUnitObjectByMachineName($ship['machine_name'])->title,
                    'count' => (int)$ship['quantity']];
            }
            $fields[] = [
                'id' => $field->id, 'revision' => $this->revision($field), 'status' => $field->status,
                'expires' => $field->expires_at->timestamp, 'start' => $field->repair_started_at?->timestamp,
                'end' => $field->repair_completed_at?->timestamp, 'ships' => $ships,
                'late' => $service->hasLateAddedShips($field->getShipData()),
            ];
        }

        return [
            'dock' => ['level' => $level, 'fields' => $fields, 'labels' => [
                'active' => __('wreck_field.repairable'), 'blocked' => __('nc.queued'),
                'repairing' => __('wreck_field.status_repairing'), 'completed' => __('wreck_field.status_completed'),
                'empty' => __('wreck_field.no_wreck_field'), 'required' => __('wreck_field.space_dock_required'),
                'start' => __('wreck_field.start_repairs'), 'collect' => __('t_facilities.space_dock.deploy_ships'),
                'burn' => __('wreck_field.burn_wreck_field'), 'confirm' => __('t_ingame.facilities_page.burn_confirm'),
                'late' => __('wreck_field.error_cannot_collect_late_added'),
                'expiry' => __('wreck_field.wreck_field_tooltip'), 'progress' => __('wreck_field.repair_progress'),
            ]],
            'missiles' => ['ipm' => ObjectService::getUnitObjectById(503)->title,
                'abm' => ObjectService::getUnitObjectById(502)->title,
                'ipmError' => __('t_ingame.facilities_destroy.not_enough_ipm'),
                'abmError' => __('t_ingame.facilities_destroy.not_enough_abm')],
        ];
    }

    public function execute(Request $request, string $action): array
    {
        return match ($action) {
            'phalanx' => $this->scan($request),
            'destroy-missiles' => $this->destroy($request),
            default => $this->repair($request, $action),
        };
    }

    private function repair(Request $request, string $action): array
    {
        $planet = $this->player->planets->current();
        $level = $planet->getObjectLevel('space_dock');
        abort_unless($planet->isPlanet() && $level > 0, 409, __('wreck_field.space_dock_required'));
        $service = $this->wrecks();
        $coords = $planet->getPlanetCoordinates();
        abort_unless($service->loadForCoordinates($coords, $request->integer('field_id')), 409, __('nc.changed'));
        $field = $service->getWreckField();
        abort_unless($field && !$field->isExpired() && hash_equals($this->revision($field), $request->input('revision')),
            409, __('nc.changed'));

        if ($action === 'wreck-collect') {
            abort_unless(in_array($field->status, ['repairing', 'completed'], true), 409, __('nc.changed'));
            abort_if($service->hasLateAddedShips($field->getShipData()), 409, __('wreck_field.error_cannot_collect_late_added'));
            $result = $service->collectRepairedShipsAtomic($coords, $planet->getPlanetId(), $field->id);
            abort_unless($result['success'] && count($result['collected_ships']), 409, $result['message']);
            return ['message' => $result['message']];
        }

        abort_unless($field->status === 'active' && !$service->hasRepairingWreckFieldAt($coords, $this->player->getId()), 409, __('nc.changed'));
        if ($action === 'wreck-burn') {
            $service->burnWreckField();
            return ['message' => __('wreck_field.wreck_field_burned_success')];
        }
        $service->startRepairs($level);
        return ['message' => __('wreck_field.repairs_started')];
    }

    private function destroy(Request $request): array
    {
        $planet = $this->player->planets->current();
        abort_unless($planet->isPlanet() && $planet->getObjectLevel('missile_silo') > 0, 409, __('nc.changed'));
        $ipm = $request->integer('ipm');
        $abm = $request->integer('abm');
        abort_unless($ipm || $abm, 422, __('t_ingame.facilities_destroy.enter_minimum'));
        foreach (['ipm' => 'interplanetary_missile', 'abm' => 'anti_ballistic_missile'] as $key => $name) {
            $stock = $planet->getObjectAmount($name);
            abort_unless($request->integer('stock_' . $key) === $stock, 409, __('nc.changed'));
            abort_if($request->integer($key) > $stock, 422, __('t_ingame.facilities_destroy.not_enough_' . $key));
        }
        if ($ipm) {
            $planet->removeUnit('interplanetary_missile', $ipm);
        }
        if ($abm) {
            $planet->removeUnit('anti_ballistic_missile', $abm);
        }
        return ['message' => __('t_ingame.facilities_destroy.destroyed_success')];
    }

    private function scan(Request $request): array
    {
        $moon = $this->player->planets->current();
        $scanner = app(PhalanxService::class);
        $level = $moon->getObjectLevel('sensor_phalanx');
        abort_unless($moon->isMoon() && $level > 0, 422, __('alliance_class.moon_required'));
        $cost = $scanner->getScanCost();
        abort_unless($request->integer('cost') === $cost, 409, __('nc.changed'));
        $origin = $moon->getPlanetCoordinates();
        $coords = new Coordinate($request->integer('galaxy'), $request->integer('system'), $request->integer('position'));
        $user = $this->player->getId();
        abort_unless($scanner->canScanTarget($origin->galaxy, $origin->system, $level, $coords, $user),
            422, __('alliance_class.out_of_range'));
        abort_unless($scanner->hasEnoughDeuterium($moon->deuterium()->get()), 422, __('t_ingame.galaxy.phalanx_no_deut'));
        $target = app(PlanetServiceFactory::class)->makePlanetForCoordinate($coords, false);
        $owner = $target?->getPlayer();
        abort_unless($target && $target->isPlanet() && $owner && !$owner->isAdmin() && $owner->getId() !== $user,
            422, __('t_ingame.fleet.no_target'));

        $point = static fn (array $p) => $p['planet_name'] . ' [' . $p['galaxy'] . ':' . $p['system'] . ':' . $p['position'] . ']';
        $rows = [];
        foreach ($scanner->scanPlanetFleets($target->getPlanetId(), $user) as $row) {
            $rows[] = [
                'mission' => $row['mission_type_name'],
                'returning' => $row['is_return_trip'], 'arrival' => $row['display_time'],
                'direction' => match ($row['fleet_direction']) {
                    'Own fleet' => __('nc.fleetOwn'), 'Enemy fleet' => __('t_ingame.fleet.enemy_fleet'),
                    default => __('t_ingame.fleet.friendly_fleet'),
                },
                'from' => $point($row['origin']), 'to' => $point($row['destination']),
                'count' => $row['ship_count'], 'speed' => $row['fleet_speed'],
            ];
        }
        usort($rows, fn ($a, $b) => $a['arrival'] <=> $b['arrival']);
        abort_unless($moon->deductResourcesAtomic(new Resources(0, 0, $cost, 0)), 409, __('t_ingame.galaxy.phalanx_no_deut'));
        return ['message' => __('nc.phalanx') . ' · ' . __('nc.deuterium') . ' −' . number_format($cost),
            'scan' => ['target' => $target->getPlanetName() . ' [' . $coords->asString() . '] · ' . $owner->getUsername(),
                'time' => now()->timestamp, 'rows' => $rows]];
    }
}
