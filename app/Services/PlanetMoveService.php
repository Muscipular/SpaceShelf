<?php

namespace OGame\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use OGame\Enums\DarkMatterTransactionType;
use OGame\GameConstants\UniverseConstants;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMessages\PlanetRelocationSuccess;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\PlanetMove;
use OGame\Models\User;
use RuntimeException;

class PlanetMoveService
{
    public const COOLDOWN = 86400;

    // 空位没有可锁的星球行。先串行处理同一坐标，再按经营和派遣接口的顺序锁账号、天体、预约。
    public function withPlanet(int $userId, int $id, callable $action, ?Coordinate $target = null, bool $settling = false): mixed
    {
        $write = fn () => DB::transaction(function () use ($userId, $id, $action, $settling) {
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if (!$user || !Planet::where('user_id', $userId)->where('destroyed', 0)
                ->orderBy('id')->lockForUpdate()->get(['id'])->contains('id', $id)) {
                if ($settling) return false;
                abort(404, __('nc.planetUnavailable'));
            }
            $player = new PlayerService($userId);
            $player->setRequestPlanetId($id);
            if (!$settling && $player->isInVacationMode()) {
                throw ValidationException::withMessages(['planet' => __('nc.vacation')]);
            }
            return $action($player, $player->planets->current());
        }, 3);
        if (!$target) return $write();
        return Cache::lock('planet-move:'.$target->asString(), 90)->block(5, $write);
    }

    private function targetValid(Coordinate $target, SettingsService $settings): bool
    {
        return $target->galaxy >= 1 && $target->galaxy <= $settings->numberOfGalaxies()
            && $target->system >= 1 && $target->system <= UniverseConstants::MAX_SYSTEM_COUNT
            && $target->position >= 1 && $target->position < UniverseConstants::EXPEDITION_POSITION;
    }

    public function isReserved(Coordinate $target): bool
    {
        return PlanetMove::where('target_galaxy', $target->galaxy)->where('target_system', $target->system)
            ->where('target_position', $target->position)->where('canceled', false)->where('processed', false)->exists();
    }

    private function occupied(Coordinate $target): bool
    {
        return Planet::where('galaxy', $target->galaxy)->where('system', $target->system)
            ->where('planet', $target->position)->whereIn('planet_type', [1, 3])->lockForUpdate()->first(['id']) !== null;
    }

    public function blockers(PlanetService $planet): array
    {
        return $this->getBlockingReasons($planet, app(BuildingQueueService::class), app(ResearchQueueService::class),
            app(UnitQueueService::class), app(FleetMissionService::class));
    }

    /** 调用方已通过 withPlanet 锁定来源和目标。 */
    public function reserve(PlanetService $planet, Coordinate $target): PlanetMove
    {
        $settings = app(SettingsService::class);
        $cost = (int)$settings->get('planet_relocation_cost', 240000);
        $error = match (true) {
            !$planet->isPlanet(), !$this->targetValid($target, $settings), $cost < 0,
            (int)$settings->get('planet_relocation_duration', 86400) < 0 => __('nc.unavailable'),
            $this->getActiveMoveForPlanet($planet) !== null => __('nc.changed'),
            $this->getCooldownSecondsForPlanet($planet) > 0 => __('t_ingame.planet_move.cooldown_title'),
            $this->occupied($target) => __('nc.changed'),
            $this->isReserved($target) => __('t_ingame.fleet.planet_already_reserved'),
            !app(DarkMatterService::class)->canAfford($planet->getPlayer()->getUser(), $cost) => __('nc.officerInsufficient'),
            default => null,
        };
        if ($error !== null) throw ValidationException::withMessages(['target' => $error]);
        $reasons = $this->blockers($planet);
        if ($reasons) throw ValidationException::withMessages(['planet' => __('t_ingame.planet_move.blockers_title').' '.implode(' · ', $reasons)]);
        return $this->scheduleMoveForPlanet($planet, $target, $settings);
    }

    public function cancelReservation(PlanetService $planet, int $id): void
    {
        $move = PlanetMove::whereKey($id)->where('planet_id', $planet->getPlanetId())
            ->where('processed', false)->where('canceled', false)->lockForUpdate()->first();
        if (!$move || $move->time_arrive <= time()) throw ValidationException::withMessages(['move' => __('nc.changed')]);
        $this->cancelMove($move);
    }

    /**
     * Get the cooldown seconds remaining before a planet can be relocated again.
     * A 24-hour cooldown applies after a move is processed or cancelled.
     */
    public function getCooldownSecondsForPlanet(PlanetService $planet): int
    {
        $lastMove = PlanetMove::where('planet_id', $planet->getPlanetId())
            ->where(function ($query) {
                $query->where('canceled', true)->orWhere('processed', true);
            })
            ->orderByDesc('updated_at')
            ->first();

        if ($lastMove === null) {
            return 0;
        }

        $updatedAt = $lastMove->updated_at;
        $updatedTimestamp = $updatedAt !== null ? (int) $updatedAt->timestamp : 0;

        return (int) max(0, ($updatedTimestamp + self::COOLDOWN) - (int) Date::now()->timestamp);
    }

    /**
     * Get the active (pending) move for a planet, if any.
     */
    public function getActiveMoveForPlanet(PlanetService $planet): PlanetMove|null
    {
        return PlanetMove::where('planet_id', $planet->getPlanetId())
            ->where('canceled', false)
            ->where('processed', false)
            ->first();
    }

    /**
     * Schedule a planet move with a 24-hour countdown.
     */
    private function scheduleMoveForPlanet(PlanetService $planet, Coordinate $target, SettingsService $settingsService): PlanetMove
    {
        $duration = (int) $settingsService->get('planet_relocation_duration', 86400);

        return PlanetMove::create([
            'planet_id' => $planet->getPlanetId(),
            'target_galaxy' => $target->galaxy,
            'target_system' => $target->system,
            'target_position' => $target->position,
            'time_start' => time(),
            'time_arrive' => time() + $duration,
            'canceled' => false,
            'processed' => false,
        ]);
    }

    /**
     * Cancel an active planet move.
     */
    private function cancelMove(PlanetMove $move): void
    {
        $move->canceled = true;
        $move->save();
    }

    /**
     * Process a due move: re-validate conditions, deduct DM, move planet.
     * Returns true if the move was executed, false if canceled.
     */
    public function processMove(
        PlanetMove $move,
        PlanetServiceFactory $planetServiceFactory,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService,
        BuildingQueueService $buildingQueueService,
        ResearchQueueService $researchQueueService,
        UnitQueueService $unitQueueService,
        FleetMissionService $fleetMissionService,
    ): bool {
        $targetCoordinate = new Coordinate($move->target_galaxy, $move->target_system, $move->target_position);

        $owner = Planet::whereKey($move->planet_id)->value('user_id');
        if (!$owner) return false;
        return $this->withPlanet((int)$owner, $move->planet_id, function (PlayerService $player, PlanetService $planet) use (
            $move, $targetCoordinate, $planetServiceFactory, $darkMatterService, $settingsService,
            $buildingQueueService, $researchQueueService, $unitQueueService, $fleetMissionService
        ) {
            $pending = PlanetMove::whereKey($move->id)->where('planet_id', $planet->getPlanetId())
                ->where('canceled', false)->where('processed', false)->where('time_arrive', '<=', time())->lockForUpdate()->first();
            if (!$pending || !$targetCoordinate->equals(new Coordinate($pending->target_galaxy, $pending->target_system, $pending->target_position))) {
                return false;
            }
            if (!$planet->isPlanet() || !$this->targetValid($targetCoordinate, $settingsService) || $player->isInVacationMode()) {
                $this->cancelMove($pending);
                return false;
            }
            return $this->settle($pending, $planet, $targetCoordinate, $planetServiceFactory, $darkMatterService, $settingsService,
                $buildingQueueService, $researchQueueService, $unitQueueService, $fleetMissionService);
        }, $targetCoordinate, true);
    }

    private function settle(
        PlanetMove $move, PlanetService $planet, Coordinate $targetCoordinate, PlanetServiceFactory $planetServiceFactory,
        DarkMatterService $darkMatterService, SettingsService $settingsService, BuildingQueueService $buildingQueueService,
        ResearchQueueService $researchQueueService, UnitQueueService $unitQueueService, FleetMissionService $fleetMissionService,
    ): bool {
        // If someone colonized the target, delete the move record (no cooldown penalty).
        if ($this->occupied($targetCoordinate)) {
            $move->delete();
            return false;
        }

        if ($this->getBlockingReasons($planet, $buildingQueueService, $researchQueueService, $unitQueueService, $fleetMissionService)) {
            $this->cancelMove($move);
            return false;
        }

        // Re-validate DM affordability.
        $planetPlayer = $planet->getPlayer();
        if ($planetPlayer === null) {
            $this->cancelMove($move);
            return false;
        }
        $user = $planetPlayer->getUser();
        $cost = (int) $settingsService->get('planet_relocation_cost', 240000);
        if ($cost < 0 || !$darkMatterService->canAfford($user, $cost)) {
            $this->cancelMove($move);
            return false;
        }

        // Deduct DM.
        $darkMatterService->debit($user, $cost, DarkMatterTransactionType::PLANET_RELOCATION->value, 'Planet relocation to ' . $targetCoordinate->asString());

        // Save old coordinates before updating.
        $planetModel = Planet::findOrFail($move->planet_id);
        $oldCoordinate = new Coordinate($planetModel->galaxy, $planetModel->system, $planetModel->planet);
        $moon = $planetPlayer->planets->getMoonByCoordinates($oldCoordinate);

        // Move planet coordinates and recalculate temperature.
        $planetModel->galaxy = $move->target_galaxy;
        $planetModel->system = $move->target_system;
        $planetModel->planet = $move->target_position;

        $planetData = $planetServiceFactory->planetData($move->target_position, false);
        $planetModel->temp_max = rand($planetData['temperature'][0], $planetData['temperature'][1]);
        $planetModel->temp_min = $planetModel->temp_max - 40;
        $planetModel->save();

        // If the planet has a moon, move it too.
        if ($moon) {
            $moonModel = Planet::find($moon->getPlanetId());
            if ($moonModel === null) {
                throw new RuntimeException('Moon model not found for relocated planet.');
            }
            $moonModel->galaxy = $move->target_galaxy;
            $moonModel->system = $move->target_system;
            $moonModel->planet = $move->target_position;

            $avgTemp = (int) (($planetData['temperature'][0] + $planetData['temperature'][1]) / 2);
            $moonModel->temp_max = $avgTemp;
            $moonModel->temp_min = $avgTemp - 40;
            $moonModel->save();

            // Deactivate the jump gate on the relocated moon for 24 hours.
            if ($moon->getObjectLevel('jump_gate') > 0) {
                $moon->setJumpGateCooldown((int) Date::now()->timestamp + 86400);
            }

            // Collect flyable ships from moon and create deployment fleet to transfer them.
            $allMoonShipUnits = $moon->getShipUnits();
            $moonShipUnits = new UnitCollection();
            foreach ($allMoonShipUnits->units as $unit) {
                if (!in_array($unit->unitObject->machine_name, ['solar_satellite', 'crawler'], true)) {
                    $moonShipUnits->addUnit($unit->unitObject, $unit->amount);
                }
            }
            if ($moonShipUnits->getAmount() > 0) {
                $this->createShipTransferMission($moon, $oldCoordinate, $targetCoordinate, $moonShipUnits, $fleetMissionService, $settingsService);
            }
        }

        // Collect flyable ships from planet and create deployment fleet to transfer them.
        // Filter out non-flyable units (solar satellites, crawlers) that cannot be part of fleet missions.
        $allShipUnits = $planet->getShipUnits();
        $shipUnits = new UnitCollection();
        foreach ($allShipUnits->units as $unit) {
            if (!in_array($unit->unitObject->machine_name, ['solar_satellite', 'crawler'], true)) {
                $shipUnits->addUnit($unit->unitObject, $unit->amount);
            }
        }
        if ($shipUnits->getAmount() > 0) {
            $this->createShipTransferMission($planet, $oldCoordinate, $targetCoordinate, $shipUnits, $fleetMissionService, $settingsService);
        }

        // Detach foreign fleet missions targeting the old coordinates.
        // These missions will find planet_id_to = null on arrival and return home.
        $planetIds = [$move->planet_id];
        if ($moon) {
            $planetIds[] = $moon->getPlanetId();
        }
        FleetMission::whereIn('planet_id_to', $planetIds)
            ->where('user_id', '!=', $planetPlayer->getId())
            ->where('processed', 0)
            ->update(['planet_id_to' => null]);

        $move->processed = true;
        $move->save();
        foreach (array_filter([$planet, $moon]) as $body) {
            $planetServiceFactory->forgetPlanetCache($body->getPlanetId(), $oldCoordinate->asString(), $body->getPlanetType());
        }

        // Send success message to the player.
        $messageService = resolve(MessageService::class);
        $messageService->sendSystemMessageToPlayer($planetPlayer, PlanetRelocationSuccess::class, [
            'planet_name' => $planet->getPlanetName(),
            'old_coordinates' => $oldCoordinate->asString(),
            'new_coordinates' => $targetCoordinate->asString(),
        ]);

        return true;
    }

    /**
     * Create a deployment fleet mission to transfer ships from old to new coordinates.
     */
    private function createShipTransferMission(
        PlanetService $planet,
        Coordinate $oldCoordinate,
        Coordinate $newCoordinate,
        UnitCollection $shipUnits,
        FleetMissionService $fleetMissionService,
        SettingsService $settingsService,
    ): void {
        $planetPlayer = $planet->getPlayer();
        if ($planetPlayer === null) {
            throw new RuntimeException('Planet has no owner for ship transfer mission.');
        }

        // Calculate flight duration using a simple distance formula.
        $distance = $this->calculateCoordinateDistance($oldCoordinate, $newCoordinate);
        $slowestSpeed = $shipUnits->getSlowestUnitSpeed($planetPlayer);
        $fleetSpeed = $settingsService->fleetSpeedPeaceful();
        $duration = (int) max(round((35000 / 10 * sqrt($distance * 10 / $slowestSpeed) + 10) / $fleetSpeed), 1);

        $now = (int) Date::now()->timestamp;

        // Create the fleet mission record directly (bypasses GameMission::start()).
        $mission = new FleetMission();
        $mission->user_id = $planetPlayer->getId();
        $mission->planet_id_from = $planet->getPlanetId();
        $mission->planet_id_to = $planet->getPlanetId();
        $mission->galaxy_from = $oldCoordinate->galaxy;
        $mission->system_from = $oldCoordinate->system;
        $mission->position_from = $oldCoordinate->position;
        $mission->type_from = $planet->getPlanetType()->value;
        $mission->galaxy_to = $newCoordinate->galaxy;
        $mission->system_to = $newCoordinate->system;
        $mission->position_to = $newCoordinate->position;
        $mission->type_to = $planet->getPlanetType()->value;
        $mission->mission_type = 4; // Deployment
        $mission->time_departure = $now;
        $mission->time_arrival = $now + $duration;
        $mission->metal = 0;
        $mission->crystal = 0;
        $mission->deuterium = 0;
        $mission->deuterium_consumption = 0;
        $mission->processed = 0;
        $mission->canceled = 0;

        // Populate ship columns from the unit collection.
        foreach ($shipUnits->units as $unit) {
            $mission->{$unit->unitObject->machine_name} = $unit->amount;
        }

        $mission->save();

        // Remove ships from the planet.
        $planet->removeUnits($shipUnits, true);
    }

    /**
     * Get a list of reasons that would currently block a pending move from executing.
     * Returns an empty array if nothing is blocking.
     *
     * @return string[]
     */
    public function getBlockingReasons(
        PlanetService $planet,
        BuildingQueueService $buildingQueueService,
        ResearchQueueService $researchQueueService,
        UnitQueueService $unitQueueService,
        FleetMissionService $fleetMissionService,
    ): array {
        $reasons = [];

        $buildingQueue = $buildingQueueService->retrieveQueueItems($planet);
        if ($buildingQueue->isNotEmpty()) {
            $reasons[] = __('nc.buildingQueue');
        }

        $researchQueue = $researchQueueService->retrieveQueueForPlanet($planet);
        if (count($researchQueue->queue) > 0) {
            $reasons[] = __('nc.researchQueue');
        }

        $unitQueue = $unitQueueService->retrieveQueue($planet);
        if (count($unitQueue->queue) > 0) {
            $reasons[] = __('nc.unitQueue');
        }

        $activeMissions = $fleetMissionService->getActiveMissionsByPlanetIds([$planet->getPlanetId()]);
        if ($activeMissions->isNotEmpty()) {
            $reasons[] = __('nc.fleetMovements');
        }

        return $reasons;
    }

    /**
     * Get all active moves targeting positions in a given galaxy+system.
     *
     * @return Collection<int, PlanetMove>
     */
    public function getActiveMovesForSystem(int $galaxy, int $system): Collection
    {
        return PlanetMove::where('target_galaxy', $galaxy)
            ->where('target_system', $system)
            ->where('canceled', false)
            ->where('processed', false)
            ->get();
    }

    /**
     * Process all due moves (time_arrive <= now, not canceled, not processed).
     */
    public function processDueMoves(
        PlanetServiceFactory $planetServiceFactory,
        DarkMatterService $darkMatterService,
        SettingsService $settingsService,
        BuildingQueueService $buildingQueueService,
        ResearchQueueService $researchQueueService,
        UnitQueueService $unitQueueService,
        FleetMissionService $fleetMissionService,
    ): array {
        $changed = [];
        $dueMoves = PlanetMove::where('time_arrive', '<=', time())
            ->where('canceled', false)
            ->where('processed', false)
            ->get();

        foreach ($dueMoves as $move) {
            if ($this->processMove(
                $move,
                $planetServiceFactory,
                $darkMatterService,
                $settingsService,
                $buildingQueueService,
                $researchQueueService,
                $unitQueueService,
                $fleetMissionService,
            )) $changed[] = $move->planet_id;
        }
        return $changed;
    }

    /**
     * Calculate a simple distance between two coordinates for ship transfer duration.
     */
    private function calculateCoordinateDistance(Coordinate $from, Coordinate $to): int
    {
        $diffGalaxy = abs($from->galaxy - $to->galaxy);
        $diffSystem = abs($from->system - $to->system);
        $diffPlanet = abs($from->position - $to->position);

        if ($diffGalaxy != 0) {
            return $diffGalaxy * 20000;
        }

        if ($diffSystem != 0) {
            return $diffSystem * 5 * 19 + 2700;
        }

        if ($diffPlanet != 0) {
            return $diffPlanet * 5 + 1000;
        }

        return 5;
    }
}
