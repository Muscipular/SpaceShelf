<?php

namespace OGame\Http\Controllers\Nc;

use Closure;
use Exception;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OGame\GameConstants\UniverseConstants;
use OGame\Http\Controllers\Controller;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\FleetTemplate;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\Nc\FleetState;
use OGame\Services\Nc\FleetTemplates;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class FleetController extends Controller
{
    public function movements(FleetState $state): JsonResponse
    {
        return response()->json(['data' => $state->movements()]);
    }

    public function configuration(FleetState $state): JsonResponse
    {
        return response()->json(['data' => $state->configuration()]);
    }

    public function target(Request $request, FleetState $state): JsonResponse
    {
        $this->csrf($request);
        $input = $this->input($request);
        return $this->business(fn () => response()->json(['data' => $state->target($input)]));
    }

    public function preview(Request $request, FleetState $state): JsonResponse
    {
        $this->csrf($request);
        $input = $this->input($request);
        return $this->business(function () use ($request, $state, $input) {
            $quote = $state->quote($input);
            $expires = Date::now()->timestamp + 240;
            $token = Crypt::encryptString(json_encode([
                'user' => $request->user()->id, 'input' => $this->fingerprint($input), 'quote' => $quote,
                'expires' => $expires, 'nonce' => (string)Str::uuid(),
            ], JSON_THROW_ON_ERROR));
            return response()->json(['data' => $quote + ['token' => $token, 'expiresAt' => $expires]]);
        });
    }

    private function proof(Request $request): array
    {
        $this->csrf($request);
        $request->validate(['token' => ['required', 'string', 'max:8192']]);
        try {
            $proof = json_decode(Crypt::decryptString($request->string('token')->toString()), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $e) {
            abort(409, __('nc.changed'));
        }
        abort_unless(is_array($proof) && ($proof['user'] ?? null) === $request->user()->id, 409, __('nc.changed'));
        return $proof;
    }

    public function send(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $proof = $this->proof($request);
        // 快捷远征令牌不能绕过专用入口的军官及模板检查。
        abort_if(isset($proof['kind']), 409, __('nc.changed'));
        abort_unless(hash_equals($proof['input'] ?? '', $this->fingerprint($input)), 409, __('nc.changed'));
        return $this->execute($request, $input, $proof);
    }

    public function quickPreview(Request $request, PlayerService $player, FleetState $state): JsonResponse
    {
        $this->csrf($request);
        $values = $request->validate([
            'template_id' => ['required', 'integer', 'min:1'], 'version' => ['required', 'string', 'size:64'],
            'galaxy' => ['required', 'integer', 'between:1,' . app(SettingsService::class)->numberOfGalaxies()],
            'system' => ['required', 'integer', 'between:1,' . UniverseConstants::MAX_SYSTEM_COUNT],
        ]);
        return $this->business(function () use ($request, $player, $state, $values) {
            abort_unless($player->hasAdmiral(), 403, __('nc.admiralRequired'));
            $template = FleetTemplates::owned($player->getId(), (int)$values['template_id'], $values['version']);
            $input = [
                'planet_id' => $request->integer('planet_id'), 'galaxy' => (int)$values['galaxy'], 'system' => (int)$values['system'],
                'position' => UniverseConstants::EXPEDITION_POSITION, 'type' => PlanetType::DeepSpace->value,
                'mission' => 15, 'ships' => FleetTemplates::ships($template->ships), 'speed' => 10.0, 'hours' => 1,
                'metal' => 0, 'crystal' => 0, 'deuterium' => 0,
            ];
            $quote = $state->quote($input);
            $expires = Date::now()->timestamp + 120;
            $token = Crypt::encryptString(json_encode([
                'kind' => 'quick-expedition', 'user' => $player->getId(), 'input' => $input, 'quote' => $quote,
                'templateId' => $template->id, 'templateVersion' => FleetTemplates::version($template),
                'expires' => $expires, 'nonce' => (string)Str::uuid(),
            ], JSON_THROW_ON_ERROR));
            return response()->json(['data' => $quote + ['token' => $token, 'expiresAt' => $expires, 'target' => $state->target($input)]]);
        });
    }

    private function quickProof(Request $request): array
    {
        $proof = $this->proof($request);
        abort_unless(($proof['kind'] ?? null) === 'quick-expedition'
            && ($proof['input']['planet_id'] ?? null) === $request->integer('planet_id'), 409, __('nc.changed'));
        return $proof;
    }

    public function quickSend(Request $request): JsonResponse
    {
        $proof = $this->quickProof($request);
        return $this->execute($request, $proof['input'], $proof);
    }

    public function quickReceipt(Request $request): JsonResponse
    {
        $proof = $this->quickProof($request);
        // 与发送共用锁，不能在已过期但尚未写入 pending 的窗口释放客户端防重状态。
        return $this->business(fn () => Cache::lock('nc:fleet:write:' . $request->user()->id, 90)->block(5, function () use ($request, $proof) {
            $receipt = Cache::get('nc:fleet:receipt:' . $request->user()->id . ':' . $proof['nonce']);
            return response()->json(['data' => $receipt ?? ['state' => $proof['expires'] < Date::now()->timestamp ? 'expired' : 'absent']]);
        }));
    }

    private function execute(Request $request, array $input, array $proof): JsonResponse
    {
        $key = 'nc:fleet:receipt:' . $request->user()->id . ':' . $proof['nonce'];
        return $this->business(fn () => Cache::lock('nc:fleet:write:' . $request->user()->id, 90)->block(5, function () use ($request, $input, $proof, $key) {
            $receipt = Cache::get($key);
            if (($receipt['state'] ?? null) === 'done') {
                return response()->json(['data' => $receipt['data'], 'message' => __('nc.fleetSent')]);
            }
            abort_if($receipt !== null, 409, __('nc.fleetCheckResult'));
            abort_if($proof['expires'] < Date::now()->timestamp, 409, __('nc.changed'));
            // 未完成标记先落缓存；进程异常或响应中断时拒绝重复派遣，不能把未知结果当作未执行。
            abort_unless(Cache::add($key, ['state' => 'pending'], 86400), 409, __('nc.fleetCheckResult'));
            $result = DB::transaction(function () use ($request, $input, $proof) {
                $player = $this->lockedPlayer($request);
                if (($proof['kind'] ?? null) === 'quick-expedition') {
                    abort_unless($player->hasAdmiral(), 403, __('nc.admiralRequired'));
                    $template = FleetTemplates::owned($player->getId(), $proof['templateId'], $proof['templateVersion'], true);
                    abort_unless(FleetTemplates::ships($template->ships) === $input['ships'], 409, __('nc.changed'));
                }
                $state = new FleetState($player);
                $quote = $state->quote($input);
                abort_unless($quote == $proof['quote'], 409, __('nc.changed'));
                $mission = app(FleetMissionService::class)->createNewFromPlanet(
                    $player->planets->current(), new Coordinate($input['galaxy'], $input['system'], $input['position']),
                    PlanetType::from($input['type']), $input['mission'], $state->units($input['ships']),
                    new Resources($input['metal'], $input['crystal'], $input['deuterium'], 0),
                    $input['speed'], $input['hours'],
                );
                return ['id' => $mission->id];
            });
            Cache::put($key, ['state' => 'done', 'data' => $result], 86400);
            return response()->json(['data' => $result, 'message' => __('nc.fleetSent')]);
        }));
    }

    public function templates(PlayerService $player): JsonResponse
    {
        return response()->json(['data' => [
            'templates' => FleetTemplate::where('user_id', $player->getId())->orderBy('id')->get()->map(FleetTemplates::view(...)),
            'ships' => FleetTemplates::shipDictionary(), 'limit' => FleetTemplates::LIMIT,
        ]]);
    }

    public function saveTemplate(Request $request): JsonResponse
    {
        $this->csrf($request);
        $values = $request->validate([
            'operation_id' => ['required', 'uuid'], 'requested_at' => ['required', 'integer', 'min:1'], 'id' => ['required', 'integer', 'min:0'],
            'version' => ['nullable', 'string', 'size:64'], 'name' => ['required', 'string', 'max:255'],
            'ships' => ['required', 'array', 'min:1', 'max:17'],
        ]);
        $values['name'] = trim($values['name']);
        abort_if($values['name'] === '', 422, __('nc.templateNameRequired'));
        $values['ships'] = FleetTemplates::ships($values['ships']);
        return $this->templateWrite($request, $values, function () use ($request, $values) {
            if ((int)$values['id'] > 0) {
                $template = FleetTemplates::owned($request->user()->id, (int)$values['id'], $values['version'] ?? '', true);
                $template->update(['name' => $values['name'], 'ships' => $values['ships']]);
            } else {
                abort_if(FleetTemplate::where('user_id', $request->user()->id)->count() >= FleetTemplates::LIMIT, 422, __('nc.templateLimit'));
                $template = FleetTemplate::create(['user_id' => $request->user()->id, 'name' => $values['name'], 'ships' => $values['ships']]);
            }
            return FleetTemplates::view($template);
        });
    }

    public function deleteTemplate(Request $request): JsonResponse
    {
        $this->csrf($request);
        $values = $request->validate([
            'operation_id' => ['required', 'uuid'], 'requested_at' => ['required', 'integer', 'min:1'], 'id' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'string', 'size:64'],
        ]);
        return $this->templateWrite($request, $values, function () use ($request, $values) {
            $template = FleetTemplates::owned($request->user()->id, (int)$values['id'], $values['version'], true);
            $template->delete();
            return ['id' => (int)$values['id']];
        });
    }

    private function templateWrite(Request $request, array $values, Closure $action): JsonResponse
    {
        $key = 'nc:template:receipt:' . $request->user()->id . ':' . $values['operation_id'];
        $hash = hash('sha256', $request->path() . json_encode($values, JSON_THROW_ON_ERROR));
        return $this->business(fn () => Cache::lock('nc:template:write:' . $request->user()->id, 90)->block(5, function () use ($request, $key, $hash, $action, $values) {
            $receipt = Cache::get($key);
            if ($receipt !== null) {
                abort_unless(($receipt['hash'] ?? null) === $hash && ($receipt['state'] ?? null) === 'done', 409, __('nc.templateCheckResult'));
                return response()->json(['data' => $receipt['data']]);
            }
            abort_unless($values['requested_at'] >= Date::now()->timestamp - 900 && $values['requested_at'] <= Date::now()->timestamp + 60, 409, __('nc.changed'));
            Cache::put($key, ['state' => 'pending', 'hash' => $hash], 86400);
            $data = DB::transaction(function () use ($request, $action) {
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                return $action();
            });
            Cache::put($key, ['state' => 'done', 'hash' => $hash, 'data' => $data], 86400);
            return response()->json(['data' => $data]);
        }));
    }

    public function recall(Request $request): JsonResponse
    {
        $this->csrf($request);
        $request->validate(['fleet_id' => ['required', 'integer', 'min:1']]);
        return $this->business(fn () => Cache::lock('nc:fleet:write:' . $request->user()->id, 90)->block(5, fn () => DB::transaction(function () use ($request) {
            $player = $this->lockedPlayer($request);
            $mission = FleetMission::whereKey($request->integer('fleet_id'))->where('user_id', $player->getId())->lockForUpdate()->firstOrFail();
            abort_unless((new FleetState($player))->canRecall($mission), 409, __('nc.changed'));
            app(FleetMissionService::class)->cancelMission($mission);
            abort_unless($mission->fresh()->canceled, 409, __('nc.changed'));
            return response()->json(['data' => ['id' => $mission->id], 'message' => __('nc.fleetRecalled')]);
        })));
    }

    private function lockedPlayer(Request $request): PlayerService
    {
        User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
        Planet::whereKey($request->integer('planet_id'))->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
        $player = new PlayerService($request->user()->id);
        $player->setRequestPlanetId($request->integer('planet_id'));
        app()->instance(PlayerService::class, $player);
        return $player;
    }

    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    private function input(Request $request): array
    {
        $input = $request->validate([
            'planet_id' => ['required', 'integer', 'min:1'],
            'galaxy' => ['required', 'integer', 'between:1,' . app(SettingsService::class)->numberOfGalaxies()],
            'system' => ['required', 'integer', 'between:1,' . UniverseConstants::MAX_SYSTEM_COUNT],
            'position' => ['required', 'integer', 'between:1,' . UniverseConstants::EXPEDITION_POSITION],
            'type' => ['required', 'integer', 'in:1,2,3,4'],
            'ships' => ['required', 'array', 'min:1', 'max:15'],
            'ships.*' => ['required', 'integer', 'min:0', 'max:9007199254740991'],
            'mission' => ['required', 'integer', 'in:0,1,3,4,5,6,7,8,9,15'],
            'speed' => ['required', 'numeric', 'between:0.5,10'],
            'hours' => ['required', 'integer', 'between:0,100000'],
            'metal' => ['required', 'integer', 'between:0,9007199254740991'],
            'crystal' => ['required', 'integer', 'between:0,9007199254740991'],
            'deuterium' => ['required', 'integer', 'between:0,9007199254740991'],
        ]);
        foreach ($input as $key => $value) {
            if ($key !== 'ships') {
                $input[$key] = $key === 'speed' ? (float)$value : (int)$value;
            }
        }
        $input['ships'] = array_map('intval', $input['ships']);
        ksort($input['ships']);
        return $input;
    }

    private function fingerprint(array $input): string
    {
        ksort($input);
        return hash('sha256', json_encode($input, JSON_THROW_ON_ERROR));
    }

    private function business(Closure $callback): JsonResponse
    {
        try {
            return $callback();
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            abort(409, __('nc.fleetCheckResult'));
        } catch (Exception $e) {
            if ($e::class !== Exception::class) {
                throw $e;
            }
            throw ValidationException::withMessages(['fleet' => [__($e->getMessage())]]);
        }
    }
}
