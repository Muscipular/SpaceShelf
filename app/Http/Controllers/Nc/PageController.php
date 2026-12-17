<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use OGame\Http\Controllers\Controller;
use OGame\Http\Middleware\Locale;
use OGame\Services\PlayerService;
use OGame\Support\NcNavigation;

class PageController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if ($user && $user->isBanned()) {
            \Illuminate\Support\Facades\Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $user = null;
        }
        if (!$user && !$request->is('nc/login')) {
            return redirect('/nc/login?' . http_build_query(['return' => NcNavigation::safeReturn($request->getRequestUri())]));
        }
        if ($user && $request->is('nc/login')) {
            return redirect(NcNavigation::safeReturn($request->query('return')));
        }
        if ($user && !$user->isBanned() && $user->first_login && !$user->character_class_free_used) {
            $user->first_login = false;
            $user->save();
            $return = $request->is('nc/characterclass') ? '/nc' : NcNavigation::safeReturn($request->getRequestUri());
            $params = ['return' => $return];
            if ($request->integer('planet') > 0) {
                $params['planet'] = $request->integer('planet');
            }
            return redirect('/nc/characterclass?' . http_build_query($params));
        }
        $player = $user && !$user->isBanned() ? new PlayerService($user->id) : null;
        $planets = $player ? array_map(fn ($planet) => [
            'id' => $planet->getPlanetId(),
            'name' => $planet->getPlanetName(),
            'coordinates' => $planet->getPlanetCoordinates()->asString(),
            'moon' => $planet->isMoon(),
        ], $player->planets->sidebarBodies()) : [];
        $boot = [
            'csrf' => csrf_token(),
            'locale' => app()->getLocale(),
            'locales' => Locale::SUPPORTED_LOCALES,
            'messages' => __('nc'),
            'planetLabels' => $player ? \OGame\Services\Nc\PlanetManagement::labels() : [],
            'user' => $player ? ['id' => $user->id, 'name' => $user->username] : null,
            'planets' => array_values($planets),
            'initialPlanet' => $player?->getCurrentPlanetId(),
        ];
        return response()->view('nc.index', ['boot' => $boot])->header('Cache-Control', 'no-store, private');
    }

    public function legacy(Request $request, string $destination): RedirectResponse
    {
        $destinations = [
            'register' => ['login', []],
            'overview' => ['overview.index', []],
            'resources' => ['resources.index', []],
            'facilities' => ['facilities.index', []],
            'research' => ['research.index', []],
            'shipyard' => ['shipyard.index', []],
            'defense' => ['defense.index', []],
            'fleet' => ['fleet.index', []],
            'movement' => ['fleet.movement', []],
            'galaxy' => ['galaxy.index', []],
            'messages' => ['messages.index', []],
            'alliance' => ['alliance.index', []],
            'alliance-info' => ['alliance.info', []],
            'merchant' => ['merchant.index', []],
            'premium' => ['premium.index', []],
            'characterclass' => ['characterclass.index', []],
            'options' => ['options.index', []],
            'highscore' => ['highscore.index', []],
            'rewards' => ['rewards.index', []],
            'buddies' => ['buddies.index', []],
            'chat' => ['chat.index', []],
            'shop' => ['shop.index', []],
            'wreck' => ['facilities.index', ['openTech' => 36]],
            'rockets' => ['facilities.index', ['openTech' => 44, 'nc_open' => 'rockets']],
            'phalanx' => ['galaxy.index', []],
            'techtree' => ['research.index', ['nc_open' => 'techtree']],
            'move' => ['overview.index', []],
        ];
        abort_unless(isset($destinations[$destination]), 404);
        $request->session()->put('nc_return', NcNavigation::safeReturn($request->query('return')));
        [$route, $parameters] = $destinations[$destination];
        $parameters['nc_return'] = $request->session()->get('nc_return');
        if ($request->user() && $request->filled('planet')) {
            $request->validate(['planet' => ['integer', 'min:1']]);
            $player = new PlayerService($request->user()->id);
            abort_unless($player->planets->planetExistsAndOwnedByPlayer($request->integer('planet')), 404);
            $parameters['cp'] = $request->integer('planet');
        }
        if ($destination === 'alliance-info') {
            $request->validate(['alliance' => ['required', 'integer', 'min:1']]);
            $parameters['alliance_id'] = $request->integer('alliance');
        }
        if (in_array($destination, ['galaxy', 'phalanx'], true)) {
            $request->validate([
                'galaxy' => ['sometimes', 'integer', 'between:1,' . app(\OGame\Services\SettingsService::class)->numberOfGalaxies()],
                'system' => ['sometimes', 'integer', 'between:1,' . \OGame\GameConstants\UniverseConstants::MAX_SYSTEM_COUNT],
            ]);
            foreach (['galaxy', 'system'] as $key) {
                if ($request->has($key)) {
                    $parameters[$key] = $request->integer($key);
                }
            }
        }
        return redirect()->route($route, $parameters);
    }
}
