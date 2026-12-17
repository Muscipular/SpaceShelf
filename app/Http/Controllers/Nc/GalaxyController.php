<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameConstants\UniverseConstants;
use OGame\Http\Controllers\Controller;
use OGame\Http\Controllers\GalaxyController as LegacyGalaxy;
use OGame\Services\FleetMissionService;
use OGame\Services\Nc\FleetState;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class GalaxyController extends Controller
{
    public function index(Request $request, PlayerService $player, SettingsService $settings, PlanetServiceFactory $planets, PhalanxService $phalanx): JsonResponse
    {
        $bounds = ['galaxy' => $settings->numberOfGalaxies(), 'system' => UniverseConstants::MAX_SYSTEM_COUNT];
        $input = $request->validate([
            'galaxy' => ['required', 'integer', 'between:1,' . $bounds['galaxy']],
            'system' => ['required', 'integer', 'between:1,' . $bounds['system']],
        ]);
        abort_if($player->isInVacationMode(), 403, __('t_ingame.galaxy.vacation_error'));
        $galaxy = (int)$input['galaxy'];
        $system = (int)$input['system'];
        // 只复用原版读取逻辑；不调用扫描、派舰、迁移等动作接口。
        $source = app(LegacyGalaxy::class)->getGalaxyArray($galaxy, $system, $player, $planets, $phalanx);
        $reserved = app(PlanetMoveService::class)->getActiveMovesForSystem($galaxy, $system)
            ->pluck('target_position')->map(fn ($position) => (int)$position)->all();
        $rows = [];
        foreach ($source as $row) {
            $position = (int)$row['position'];
            $bodies = $row['planets'] ?? [];
            // 原版 16 号残骸为单对象，其余位置为数组；不自行补出不可见残骸。
            if (isset($bodies['planetType'])) {
                $bodies = [$bodies];
            }
            $objects = [];
            foreach ($bodies as $body) {
                $type = (int)$body['planetType'];
                if (!in_array($type, [1, 2, 3], true)) {
                    continue;
                }
                $activity = $body['activity'] ?? [];
                $objects[] = [
                    'id' => (int)($body['planetId'] ?? 0), 'type' => $type,
                    'name' => $type === 2 ? __('nc.fleetDebris') : (string)$body['planetName'],
                    'destroyed' => (bool)($body['isDestroyed'] ?? false),
                    'activity' => [
                        'level' => in_array($activity['showActivity'] ?? false, [15, 60], true) ? $activity['showActivity'] : null,
                        'minutes' => !empty($activity['showMinutes']) && ($activity['showActivity'] ?? null) === 60
                            ? (int)$activity['idleTime'] : null,
                    ],
                    'diameter' => isset($body['size']) ? (int)$body['size'] : null,
                    'resources' => $type === 2 ? [
                        'metal' => (float)($body['resources']['metal']['amount'] ?? 0),
                        'crystal' => (float)($body['resources']['crystal']['amount'] ?? 0),
                        'deuterium' => (float)($body['resources']['deuterium']['amount'] ?? 0),
                    ] : null,
                    'recyclers' => $type === 2 ? (int)($body['requiredShips'] ?? 0) : null,
                    'missions' => $this->missions($body['availableMissions'] ?? []),
                ];
            }
            $owner = $row['player'] ?? [];
            $hasOwner = count(array_filter($objects, fn ($body) => $body['type'] === 1 && !$body['destroyed'])) > 0;
            $publicPlayer = null;
            if ($hasOwner && isset($owner['isAdmin'])) {
                $flags = [];
                foreach (['isAdmin', 'isInactive', 'isLongInactive', 'isNewbie', 'isStrong', 'isOnVacation', 'isAllianceMember', 'isBanned'] as $flag) {
                    if (!empty($owner[$flag])) {
                        $flags[] = $flag;
                    }
                }
                $publicPlayer = [
                    'id' => (int)$owner['playerId'], 'name' => strip_tags((string)$owner['playerName']),
                    'rank' => isset($owner['actions']['highscore']['rank']) ? (int)$owner['actions']['highscore']['rank'] : null,
                    'alliance' => isset($owner['allianceId']) ? [
                        'id' => (int)$owner['allianceId'], 'tag' => (string)$owner['allianceTag'], 'name' => (string)$owner['allianceName'],
                    ] : null,
                    'own' => (int)$owner['playerId'] === $player->getId(), 'flags' => $flags,
                ];
            }
            $isReserved = in_array($position, $reserved, true);
            $rows[] = [
                'position' => $position, 'reserved' => $isReserved, 'bodies' => $objects, 'player' => $publicPlayer,
                'missions' => $isReserved ? [] : $this->missions($row['availableMissions'] ?? []),
            ];
        }
        return response()->json(['data' => [
            'serverTime' => Date::now()->timestamp, 'galaxy' => $galaxy, 'system' => $system,
            'bounds' => $bounds, 'rows' => $rows,
            'expedition' => ['position' => UniverseConstants::EXPEDITION_POSITION, 'type' => 4,
                'mission' => ['id' => 15, 'title' => app(FleetMissionService::class)->missionTypeToLabel(15)]],
        ]]);
    }

    private function missions(array $missions): array
    {
        $result = [];
        foreach ($missions as $mission) {
            $id = (int)$mission['missionType'];
            // 殖民保留派遣准备入口；原版禁用链接不等于空位不存在此任务，实际资格仍由派遣流程校验。
            if (!in_array($id, FleetState::MISSIONS, true) || ($id !== 7 && ($mission['link'] ?? null) === '#')) {
                continue;
            }
            $result[] = ['id' => $id, 'title' => app(FleetMissionService::class)->missionTypeToLabel($id)];
        }
        return $result;
    }
}
