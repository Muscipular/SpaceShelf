<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use OGame\Models\Planet\Coordinate;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;

class PlanetMoveController extends OGameController
{
    public function overlay(): View
    {
        return view('ingame.notes.overlay');
    }

    public function move(Request $request, PlayerService $player, PlanetMoveService $moves): JsonResponse
    {
        try {
            $request->validate(array_fill_keys(['galaxy', 'system', 'position'], ['required', 'integer', 'min:1']));
            $target = new Coordinate($request->integer('galaxy'), $request->integer('system'), $request->integer('position'));
            $moves->withPlanet($player->getId(), $player->getCurrentPlanetId(),
                fn ($owner, $planet) => $moves->reserve($planet, $target), $target);
            return response()->json(['error' => '']);
        } catch (ValidationException $error) {
            return response()->json(['error' => $error->getMessage()]);
        }
    }

    public function cancel(Request $request, PlayerService $player, PlanetMoveService $moves): JsonResponse
    {
        if (!hash_equals($request->session()->token(), (string)$request->input('_token'))) {
            return response()->json(['error' => 'Invalid token.']);
        }
        $active = $moves->getActiveMoveForPlanet($player->planets->current());
        if (!$active) return response()->json(['error' => 'No active planet relocation found.']);
        try {
            $moves->withPlanet($player->getId(), $active->planet_id,
                fn ($owner, $planet) => $moves->cancelReservation($planet, $active->id));
            return response()->json(['error' => '']);
        } catch (ValidationException $error) {
            return response()->json(['error' => $error->getMessage()]);
        }
    }
}
