<?php

namespace OGame\Http\Controllers\Nc;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OGame\Http\Controllers\AllianceDepotController;
use OGame\Http\Controllers\Controller;
use OGame\Http\Controllers\JumpGateController;
use OGame\Models\BuildingQueue;
use OGame\Models\Planet;
use OGame\Models\ResearchQueue;
use OGame\Models\User;
use OGame\Services\AllianceDepotService;
use OGame\Services\BuildingQueueService;
use OGame\Services\CharacterClassService;
use OGame\Services\HalvingService;
use OGame\Services\JumpGateService;
use OGame\Services\Nc\ClientState;
use OGame\Services\Nc\FacilityActions;
use OGame\Services\Nc\UnitActions;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\ResearchQueueService;
use OGame\Services\UnitQueueService;

class ApiController extends Controller
{
    public function catalog(): JsonResponse
    {
        return response()->json(['data' => \OGame\Services\Nc\Catalog::data()]);
    }

    public function unitProperties(Request $request, PlayerService $player): JsonResponse
    {
        $input = $request->validate(['object_id' => ['required', 'integer', 'in:' . implode(',', array_column(ObjectService::getUnitObjects(), 'id'))]]);
        $object = ObjectService::getUnitObjectById((int)$input['object_id']);
        $keys = ['structural_integrity', 'shield', 'attack'];
        if ($object->type === \OGame\GameObjects\Models\Enums\GameObjectType::Ship) {
            $keys = array_merge($keys, ['capacity', 'fuel_capacity', 'speed', 'fuel']);
        }
        $properties = [];
        foreach ($keys as $key) {
            // 复用游戏属性服务的研究、职业、联盟和引擎换装规则，不复制另一套战斗/航速算法。
            $details = $object->properties->{$key}->calculate($player);
            $bonuses = [];
            foreach ($details->breakdown['bonuses'] ?? [] as $bonus) {
                $bonuses[] = [
                    'type' => match ($bonus['type']) {
                        'Research bonus' => 'research', 'Character class bonus' => 'character',
                        'Alliance class bonus' => 'alliance', default => 'other',
                    },
                    'value' => (float)$bonus['value'], 'percentage' => (float)$bonus['percentage'],
                ];
            }
            $properties[] = ['key' => $key, 'base' => $details->rawValue, 'value' => $details->totalValue, 'bonuses' => $bonuses];
        }
        return response()->json(['data' => ['objectId' => $object->id, 'serverTime' => \Illuminate\Support\Facades\Date::now()->timestamp, 'properties' => $properties]]);
    }

    public function state(Request $request, ClientState $state): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'in:overview,buildings,research,shipyard,defense,more,fleet'], 'format' => ['sometimes', 'integer', 'in:1,2']]);
        return response()->json(['data' => $state->snapshot($request)]);
    }

    public function action(Request $request, string $action): JsonResponse
    {
        // 与现有经营端点一样显式验证，测试环境跳过框架 CSRF 时也不会放行。
        $token = (string)($request->header('X-CSRF-TOKEN') ?? $request->input('_token'));
        abort_unless(hash_equals($request->session()->token(), $token), 419, __('nc.sessionExpired'));
        abort_unless(in_array($action, [
            ...FacilityActions::ACTIONS,
            'upgrade', 'downgrade', 'research', 'produce', 'produce-units', 'halve-unit', 'complete-unit', 'cancel-building', 'cancel-research',
            'halve-building', 'complete-building', 'halve-research', 'production', 'supply', 'jump', 'jump-default',
        ], true), 404);

        try {
            // 新客户端的并发写入按账号串行；既有服务仍负责各自的事务和游戏规则。
            $execute = fn () => DB::transaction(function () use ($request, $action) {
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $planetIds = [$request->integer('planet_id')];
                if (in_array($action, ['jump', 'jump-default'], true)) {
                    $request->validate(['target' => ['nullable', 'integer', 'min:1']]);
                    if ($request->filled('target')) {
                        $planetIds[] = $request->integer('target');
                    }
                }
                Planet::whereIn('id', $planetIds)->where('user_id', $request->user()->id)
                    ->orderBy('id')->lockForUpdate()->get();
                // 在锁内重新读取，避免复用中间件结算之前加载的资源数量。
                $player = new PlayerService($request->user()->id);
                abort_unless($player->planets->planetExistsAndOwnedByPlayer($request->integer('planet_id')), 404, __('nc.planetUnavailable'));
                $player->setRequestPlanetId($request->integer('planet_id'));
                app()->instance(PlayerService::class, $player);
                if ($player->isInVacationMode()) {
                    throw ValidationException::withMessages(['action' => [__('nc.vacation')]]);
                }
                return $this->execute($request, $action, $player);
            });
            if (in_array($action, FacilityActions::ACTIONS, true)) {
                $result = app(UnitActions::class)->record($request, $action, FacilityActions::rules($action), $execute);
                return response()->json(['data' => $result, 'message' => $result['message']]);
            }
            $result = in_array($action, ['produce-units', 'halve-unit', 'complete-unit'], true)
                ? app(UnitActions::class)->once($request, $action, $execute) : $execute();

            return response()->json(['data' => $result, 'message' => __('nc.saved')]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Exception $e) {
            // 既有业务服务通过普通 Exception 返回游戏限制；系统/数据库异常交给全局处理。
            if ($e::class !== Exception::class && $e::class !== \RuntimeException::class) {
                throw $e;
            }
            throw ValidationException::withMessages(['action' => [__($e->getMessage())]]);
        }
    }

    /** @return array<string, mixed> */
    private function execute(Request $request, string $action, PlayerService $player): array
    {
        $planet = $player->planets->current();
        if (in_array($action, FacilityActions::ACTIONS, true)) {
            return (new FacilityActions($player))->execute($request, $action);
        }
        $state = new ClientState($player);
        if (in_array($action, ['upgrade', 'downgrade', 'research', 'produce', 'produce-units'], true)) {
            $request->validate(['object_id' => ['required', 'integer']]);
            $id = $request->integer('object_id');
            $object = $state->object($id);
            $expected = $action === 'research' ? 'research' : (in_array($action, ['produce', 'produce-units'], true) ? 'unit' : 'building');
            abort_unless(match ($expected) {
                'research' => $object['group'] === 'research',
                'unit' => $action === 'produce-units' ? $object['unit'] : in_array($id, [212, 217], true),
                default => !$object['unit'] && $object['group'] !== 'research',
            }, 422, __('nc.unavailable'));
            if ($action === 'downgrade') {
                $downgrade = $object['downgrade'];
                abort_unless($downgrade !== null, 422, __('nc.unavailable'));
                $request->validate(['quote' => ['required', 'string']]);
                abort_unless(hash_equals($downgrade['quote'], $request->string('quote')->toString()), 409, __('nc.changed'));
                $this->requireAvailable($downgrade['reason']);
                app(BuildingQueueService::class)->addDowngrade($planet, $id);
            } else {
                $this->requireAvailable($object['reason']);
                if (in_array($action, ['produce', 'produce-units'], true)) {
                    $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:' . $object['maxAmount']]]);
                    $item = app(UnitQueueService::class)->add($planet, $id, $request->integer('amount'), true);
                    abort_unless($item !== null && $item->object_amount === $request->integer('amount'), 409, __('nc.changed'));
                    return ['id' => $item->id, 'amount' => $item->object_amount];
                } elseif ($action === 'research') {
                    app(ResearchQueueService::class)->add($player, $planet, $id);
                } else {
                    app(BuildingQueueService::class)->add($planet, $id);
                }
            }
            return [];
        }

        if (str_starts_with($action, 'cancel-')) {
            $request->validate(['queue_id' => ['required', 'integer', 'min:1']]);
            if ($action === 'cancel-building') {
                $item = BuildingQueue::whereKey($request->integer('queue_id'))->where('planet_id', $planet->getPlanetId())
                    ->where('processed', 0)->where('canceled', 0)->firstOrFail();
                app(BuildingQueueService::class)->cancel($planet, $item->id, $item->object_id);
            } else {
                $item = ResearchQueue::whereKey($request->integer('queue_id'))->whereIn('planet_id', $player->planets->allIds())
                    ->where('processed', 0)->where('canceled', 0)->firstOrFail();
                app(ResearchQueueService::class)->cancel($player, $item->id, $item->object_id);
            }
            return [];
        }

        if (in_array($action, ['halve-unit', 'complete-unit'], true)) {
            $request->validate(['queue_id' => ['required', 'integer', 'min:1'], 'max_cost' => ['required', 'integer', 'min:0']]);
            $item = \OGame\Models\UnitQueue::where('planet_id', $planet->getPlanetId())->where('processed', 0)
                ->orderBy('time_start')->orderBy('id')->lockForUpdate()->first();
            $now = \Illuminate\Support\Facades\Date::now()->timestamp;
            abort_unless($item && $item->id === $request->integer('queue_id')
                && $item->time_start <= $now && $item->time_end > $now
                && (bool)$item->dm_halved === ($action === 'complete-unit'), 409, __('nc.changed'));
            $service = app(HalvingService::class);
            $cost = $service->getHalvingCostForBuildingOrUnit($item->id, 'unit', $planet);
            abort_if($cost > $request->integer('max_cost'), 409, __('nc.changed'));
            return $action === 'halve-unit' ? $service->halveUnit($player->getUser(), $item->id, $planet)
                : $service->completeUnit($player->getUser(), $item->id, $planet);
        }

        if (in_array($action, ['halve-building', 'complete-building', 'halve-research'], true)) {
            $request->validate(['queue_id' => ['required', 'integer', 'min:1'], 'max_cost' => ['required', 'integer', 'min:0']]);
            $service = app(HalvingService::class);
            $id = $request->integer('queue_id');
            $cost = $action === 'halve-research'
                ? $service->getHalvingCostForResearch($id, $player)
                : $service->getHalvingCostForBuildingOrUnit($id, 'building', $planet);
            abort_if($cost > $request->integer('max_cost'), 409, __('nc.changed'));
            return match ($action) {
                'halve-building' => $service->halveBuilding($player->getUser(), $id, $planet),
                'complete-building' => $service->completeBuilding($player->getUser(), $id, $planet),
                default => $service->halveResearch($player->getUser(), $id, $player),
            };
        }

        if ($action === 'production') {
            $request->validate(['values' => ['required', 'array', 'min:1'], 'values.*' => ['required', 'integer', 'min:0', 'max:15']]);
            foreach ($request->input('values') as $id => $value) {
                abort_unless(ctype_digit((string)$id) && in_array((int)$id, ClientState::PRODUCTION_IDS, true), 422, __('nc.unavailable'));
                $object = ObjectService::getObjectById((int)$id);
                abort_unless(ObjectService::objectValidPlanetType($object->machine_name, $planet), 422, __('nc.unavailable'));
                $maximum = (int)$id === 217 ? app(CharacterClassService::class)->getMaxCrawlerOverload($player->getUser()) / 10 : 10;
                abort_if($value > $maximum, 422, __('nc.unavailable'));
                abort_unless($planet->setBuildingPercent((int)$id, (int)$value), 422, __('nc.unavailable'));
            }
            return [];
        }

        if ($action === 'supply') {
            $request->validate([
                'fleet_id' => ['required', 'integer', 'min:1'],
                'hours' => ['required', 'integer', 'between:1,32'],
                'max_cost' => ['required', 'integer', 'min:0'],
            ]);
            $mission = \OGame\Models\FleetMission::whereKey($request->integer('fleet_id'))
                ->where('planet_id_to', $planet->getPlanetId())->lockForUpdate()->firstOrFail();
            $cost = app(AllianceDepotService::class)->calculateSupplyRocketCost($mission, $request->integer('hours'));
            abort_if($cost > $request->integer('max_cost'), 409, __('nc.changed'));
            $request->merge(['fleet_mission_id' => $mission->id, 'extension_hours' => $request->integer('hours')]);
            return $this->existingResponse(app(AllianceDepotController::class)->sendSupplyRocket($request, $player));
        }

        $service = app(JumpGateService::class);
        if ($action === 'jump-default') {
            $request->merge(['targetMoonId' => $request->input('target')]);
            return $this->existingResponse(app(JumpGateController::class)->setDefaultTarget($request, $player));
        }
        $request->validate([
            'target' => ['required', 'integer', 'min:1', 'different:planet_id'],
            'ships' => ['required', 'array', 'min:1'],
            'ships.*' => ['required', 'integer', 'min:0'],
        ]);
        // 不使用原版的静默截断数量行为；确认面板中的数量必须与执行一致。
        $allowed = [];
        $any = false;
        foreach ($service->getTransferableShips() as $name) {
            $object = ObjectService::getObjectByMachineName($name);
            $allowed[] = (string)$object->id;
            $amount = (int)($request->input('ships')[$object->id] ?? 0);
            abort_if($amount > $planet->getObjectAmount($name), 409, __('nc.changed'));
            $request->merge(['ship_' . $object->id => $amount]);
            $any = $any || $amount > 0;
        }
        foreach (array_keys($request->input('ships')) as $id) {
            abort_unless(in_array((string)$id, $allowed, true), 422, __('nc.unavailable'));
        }
        abort_unless($any, 422, __('nc.selectShips'));
        $request->merge(['targetMoonId' => $request->integer('target')]);
        return $this->existingResponse(app(JumpGateController::class)->executeJump($request, $player));
    }

    private function requireAvailable(?string $reason): void
    {
        if ($reason !== null) {
            throw ValidationException::withMessages(['action' => [__('nc.' . $reason)]]);
        }
    }

    /** @return array<string, mixed> */
    private function existingResponse(JsonResponse $response): array
    {
        $data = $response->getData(true);
        if (($data['success'] ?? false) !== true) {
            throw ValidationException::withMessages(['action' => [$data['error'] ?? $data['message'] ?? __('nc.failed')]]);
        }
        // 原版重定向不能带新客户端离开当前视图。
        unset($data['redirect']);
        return $data;
    }
}
