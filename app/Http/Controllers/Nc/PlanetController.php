<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use OGame\Http\Controllers\Controller;
use OGame\Models\Planet\Coordinate;
use OGame\Services\DirectiveService;
use OGame\Services\Nc\PlanetManagement;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;

class PlanetController extends Controller
{
    public function action(Request $request, string $action, PlanetMoveService $moves): JsonResponse
    {
        abort_unless(hash_equals($request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
        $request->validate(['planet_id' => 'required|integer|min:1', 'revision' => 'required|string|size:64'] + match ($action) {
            'rename' => ['name' => 'required|string|max:20'],
            'verify' => ['password' => 'required|string|max:1024'],
            'abandon' => ['proof' => 'required|string|size:64'],
            'reserve' => array_fill_keys(['galaxy', 'system', 'position'], 'required|integer|min:1'),
            'cancel' => ['move_id' => 'required|integer|min:1'],
        });
        $target = $action === 'reserve'
            ? new Coordinate($request->integer('galaxy'), $request->integer('system'), $request->integer('position')) : null;
        return $moves->withPlanet($request->user()->id, $request->integer('planet_id'), function (PlayerService $player, PlanetService $body) use ($request, $action, $moves, $target) {
            $state = PlanetManagement::snapshot($player);
            abort_unless(hash_equals($state['revision'], $request->input('revision')), 409, __('nc.changed'));
            if ($action === 'reserve') {
                $moves->reserve($body, $target);
                return response()->json(['message' => __('t_ingame.galaxy.relocate_success')]);
            }
            if ($action === 'cancel') {
                $moves->cancelReservation($body, $request->integer('move_id'));
                return response()->json(['message' => __('t_ingame.planet_move.cancel_success')]);
            }
            $type = $body->isMoon() ? 'moon' : 'planet';
            if ($action === 'rename') {
                $name = $request->input('name');
                abort_unless($body->isValidPlanetName($name), 422, __("t_ingame.planet_abandon.msg_invalid_{$type}_name"));
                if ($name !== $body->getPlanetName()) {
                    $body->setPlanetName($name);
                    app(DirectiveService::class)->recordActivity($player->getId(), DirectiveService::ACTIVITY_PLANET_RENAMED);
                }
                return response()->json(['message' => __("t_ingame.planet_abandon.msg_{$type}_renamed")]);
            }
            abort_unless($state['canAbandon'], 422, __('nc.unavailable'));
            // 一次性凭据只对当前会话、密码版本和这次确认的天体快照有效。
            $binding = hash('sha256', $request->session()->getId().$player->getUser()->password.$state['revision']);
            if ($action === 'verify') {
                abort_unless(Hash::check($request->input('password'), $player->getUser()->password), 422, __('t_ingame.planet_abandon.msg_wrong_password'));
                $proof = bin2hex(random_bytes(32));
                Cache::put('nc:abandon:'.$proof, $binding, 120);
                return response()->json(['proof' => $proof, 'question' => __('t_ingame.planet_abandon.msg_confirm_deletion', [
                    'type' => __("t_ingame.planet_abandon.type_$type"), 'name' => $body->getPlanetName(),
                    'coordinates' => $body->getPlanetCoordinates()->asString(),
                ])]);
            }
            abort_unless(Cache::pull('nc:abandon:'.$request->input('proof')) === $binding, 409, __('nc.changed'));
            try {
                $body->abandonPlanet();
            } catch (\RuntimeException $e) {
                if ($e->getMessage() !== 'Cannot abandon planet with active fleet missions.') throw $e;
                throw ValidationException::withMessages(['planet' => __('nc.fleetMovements').' · '.__('nc.unavailable')]);
            }
            $remaining = (new PlayerService($player->getId()))->planets;
            $next = $remaining->getPlanetByCoordinates($body->getPlanetCoordinates()) ?? $remaining->first();
            abort_unless($next, 409, __('nc.changed'));
            return response()->json(['next' => $next->getPlanetId(), 'message' => __('t_ingame.planet_abandon.msg_abandoned', [
                'type' => __("t_ingame.planet_abandon.msg_type_$type"),
            ])]);
        }, $target);
    }
}
