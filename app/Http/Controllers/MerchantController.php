<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Models\Resources;
use OGame\Services\DarkMatterService;
use OGame\Services\MerchantService;
use OGame\Services\MerchantTradingService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

class MerchantController extends OGameController
{
    /**
     * Shows the merchant index page
     *
     * @param PlayerService $player
     * @return View
     */
    public function index(PlayerService $player): View
    {
        $this->setBodyId('traderOverview');

        $darkMatter = $player->getUser()->dark_matter;
        $merchantCost = MerchantService::DARK_MATTER_COST;

        return view('ingame.merchant.index', [
            'darkMatter' => $darkMatter,
            'merchantCost' => $merchantCost,
        ]);
    }

    /**
     * Show the resource market selection page
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function resourceMarket(Request $request, PlayerService $player): View
    {
        $this->setBodyId('traderOverview');

        $darkMatter = $player->getUser()->dark_matter;
        $merchantCost = MerchantService::DARK_MATTER_COST;

        // Check if a merchant is already active for this user (check cache for persistence)
        $activeMerchant = app(MerchantTradingService::class)->state($player->getId(), 'market')['payload'];

        return view('ingame.merchant.resource-market', [
            'darkMatter' => $darkMatter,
            'merchantCost' => $merchantCost,
            'activeMerchant' => $activeMerchant,
        ]);
    }

    /**
     * Show the resource market page for a specific merchant type
     *
     * @param Request $request
     * @param PlayerService $player
     * @param string $type
     * @return View
     */
    public function showMarket(Request $request, PlayerService $player, string $type): View
    {
        // Validate merchant type
        if (!in_array($type, ['metal', 'crystal', 'deuterium'])) {
            abort(404);
        }

        $planet = $player->planets->current();

        // Check if a merchant is already active for this user (planet-agnostic, check cache for persistence)
        $activeMerchant = app(MerchantTradingService::class)->state($player->getId(), 'market')['payload'];

        // Check if this is an overlay request
        $isOverlay = $request->has('overlay') || $request->ajax();

        if ($isOverlay) {
            // Return the overlay view with no layout
            return view('ingame.merchant.overlay', [
                'merchantType' => $type,
                'planet' => $planet,
                'activeMerchant' => $activeMerchant,
            ]);
        }

        // Regular page view
        $this->setBodyId('traderOverview');
        return view('ingame.merchant.market', [
            'merchantType' => $type,
            'planet' => $planet,
            'activeMerchant' => $activeMerchant,
        ]);
    }

    /**
     * Call a merchant (planet-agnostic, user-level)
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function callMerchant(Request $request, PlayerService $player): JsonResponse
    {
        $input = $request->validate(['type' => 'required|in:metal,crystal,deuterium', 'request_id' => 'sometimes|uuid']);
        return response()->json(app(MerchantTradingService::class)->execute($player->getId(), 'call', ['type' => $input['type']],
            $input['request_id'] ?? (string)\Illuminate\Support\Str::uuid()));
    }

    /**
     * Execute a trade with the merchant
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function executeTrade(Request $request, PlayerService $player): JsonResponse
    {
        $giveResource = $request->input('give_resource');
        $receiveResources = $request->input('receive_resources', []);
        // Remove commas and spaces from input before converting to int
        $giveAmount = (int)str_replace([',', ' '], '', $request->input('give_amount'));

        // Sanitize receive_resources: ensure all amounts are positive integers
        if (!is_array($receiveResources)) {
            $receiveResources = [];
        }
        $sanitizedReceiveResources = [];
        foreach ($receiveResources as $resource => $amount) {
            $sanitizedAmount = (int)str_replace([',', ' '], '', (string)$amount);
            if ($sanitizedAmount > 0) {
                $sanitizedReceiveResources[(string)$resource] = $sanitizedAmount;
            }
        }

        // Backward compatibility: convert legacy single receive_resource + give_amount format
        // Old format: receive_resource='crystal', give_amount=3000  → get floor(3000 * rate) crystal
        if (empty($sanitizedReceiveResources) && $request->has('receive_resource')) {
            $singleResource = (string)$request->input('receive_resource');
            $validLegacyResources = ['metal', 'crystal', 'deuterium'];
            if (in_array($singleResource, $validLegacyResources)) {
                $activeMerchant = app(MerchantTradingService::class)->state($player->getId(), 'market')['payload'];
                if ($activeMerchant && isset($activeMerchant['trade_rates']['receive'][$singleResource])) {
                    $receiveRate = (float)$activeMerchant['trade_rates']['receive'][$singleResource]['rate'];
                    $giveRate = MerchantService::getBaseRate((string)$giveResource);
                    $receiveAmount = (int)floor($giveAmount * ($receiveRate / $giveRate));
                    if ($receiveAmount > 0) {
                        $sanitizedReceiveResources[$singleResource] = $receiveAmount;
                    }
                }
            }
        }

        try {
            // Get current planet (resources will be deducted from current planet)
            $planet = $player->planets->current();

            // Execute the trade
            $request->validate(['request_id' => 'sometimes|uuid']);
            $result = app(MerchantTradingService::class)->execute($player->getId(), 'trade', [
                'planet_id' => $planet->getPlanetId(), 'give_resource' => $giveResource,
                'receive_resources' => $sanitizedReceiveResources, 'give_amount' => $giveAmount,
            ], $request->input('request_id') ?? (string)\Illuminate\Support\Str::uuid());

            if ($result['success']) {
                // Remove the active merchant from cache (one-time trade only)
                // 共用服务已在同一事务内消耗商人状态。
            }

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Dismiss the current merchant without trading
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function dismissMerchant(Request $request, PlayerService $player): JsonResponse
    {
        $request->validate(['request_id' => 'sometimes|uuid']);
        return response()->json(app(MerchantTradingService::class)->execute($player->getId(), 'dismiss', [],
            $request->input('request_id') ?? (string)\Illuminate\Support\Str::uuid()));
    }

    /**
     * Show the scrap merchant page
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function scrap(Request $request, PlayerService $player): View
    {
        $this->setBodyId('traderOverview');

        $planet = $player->planets->current();
        $user = $player->getUser();

        // Get scrap merchant cache data (planet-specific, persists until trade is executed)
        $scrapSession = app(MerchantTradingService::class)->state($player->getId(), 'scrap', $planet->getPlanetId())['payload'];

        // Calculate bargain cost (increases by 2000 each time: 4000, 6000, 8000, etc.)
        $bargainCost = 2000 + ($scrapSession['bargain_count'] * 2000);

        // Get all ships and defense from planet with their costs
        $objectService = resolve(ObjectService::class);

        // Build ships array
        $ships = [];
        $shipObjects = $objectService::getShipObjects();
        foreach ($shipObjects as $shipObject) {
            $amount = $planet->getObjectAmount($shipObject->machine_name);
            $ships[$shipObject->id] = [
                'name' => $shipObject->title,
                'amount' => $amount,
                'cost' => [
                    'metal' => $shipObject->price->resources->metal->get(),
                    'crystal' => $shipObject->price->resources->crystal->get(),
                    'deuterium' => $shipObject->price->resources->deuterium->get(),
                ],
            ];
        }

        // Sort ships to match the scrapyard display order (military first, then civil, with Reaper after Solar Satellite)
        $scrapShipOrder = [204, 205, 206, 207, 215, 211, 213, 214, 202, 203, 208, 209, 210, 212, 218, 217, 219];
        uksort($ships, function ($a, $b) use ($scrapShipOrder) {
            $posA = array_search($a, $scrapShipOrder);
            $posB = array_search($b, $scrapShipOrder);
            $posA = $posA !== false ? $posA : 999;
            $posB = $posB !== false ? $posB : 999;
            return $posA - $posB;
        });

        // Build defense array
        $defense = [];
        $defenseObjects = $objectService::getDefenseObjects();
        foreach ($defenseObjects as $defenseObject) {
            $amount = $planet->getObjectAmount($defenseObject->machine_name);
            $defense[$defenseObject->id] = [
                'name' => $defenseObject->title,
                'amount' => $amount,
                'cost' => [
                    'metal' => $defenseObject->price->resources->metal->get(),
                    'crystal' => $defenseObject->price->resources->crystal->get(),
                    'deuterium' => $defenseObject->price->resources->deuterium->get(),
                ],
            ];
        }

        // TODO: Future-proofing for premium ships (Reaper: 218, Pathfinder: 219)
        // These might require special handling or restrictions in the scrap merchant
        // Uncomment and implement when premium ship scrap rules are defined:
        /*
        // Remove or mark Reaper and Pathfinder if they shouldn't be scrappable
        if (isset($ships[218])) {
            // Option 1: Remove from scrap list entirely
            // unset($ships[218]);

            // Option 2: Mark as non-scrappable but show them
            // $ships[218]['scrappable'] = false;
        }

        if (isset($ships[219])) {
            // Option 1: Remove from scrap list entirely
            // unset($ships[219]);

            // Option 2: Mark as non-scrappable but show them
            // $ships[219]['scrappable'] = false;
        }
        */

        // Get storage capacity
        $storageCapacity = [
            'metal' => (int)floor($planet->metalStorage()->get()),
            'crystal' => (int)floor($planet->crystalStorage()->get()),
            'deuterium' => (int)floor($planet->deuteriumStorage()->get()),
        ];

        $currentResources = [
            'metal' => (int)floor($planet->metal()->get()),
            'crystal' => (int)floor($planet->crystal()->get()),
            'deuterium' => (int)floor($planet->deuterium()->get()),
        ];

        return view('ingame.merchant.scrap', [
            'offerPercentage' => $scrapSession['offer_percentage'],
            'bargainCount' => $scrapSession['bargain_count'],
            'bargainCost' => $bargainCost,
            'darkMatter' => $user->dark_matter,
            'ships' => $ships,
            'defense' => $defense,
            'storageCapacity' => $storageCapacity,
            'currentResources' => $currentResources,
        ]);
    }

    /**
     * Bargain with scrap merchant to increase offer percentage
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function scrapBargain(Request $request, PlayerService $player): JsonResponse
    {
        $request->validate(['request_id' => 'sometimes|uuid']);
        return response()->json(app(MerchantTradingService::class)->execute($player->getId(), 'scrap-bargain',
            ['planet_id' => $player->planets->current()->getPlanetId()],
            $request->input('request_id') ?? (string)\Illuminate\Support\Str::uuid()));
    }

    /**
     * Execute scrap trade
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function scrapExecute(Request $request, PlayerService $player): JsonResponse
    {
        if ($request->has('confirmed')) $request->merge(['confirmed' => $request->boolean('confirmed')]);
        $raw = $request->input('items');
        if (is_array($raw)) $request->merge(['items' => array_map(fn ($value) => is_string($value) ? str_replace([',', ' '], '', $value) : $value, $raw)]);
        $input = $request->validate(['items' => 'required|array|min:1|max:64', 'items.*' => 'required|integer|min:0|max:9007199254740991',
            'confirmed' => 'sometimes|boolean', 'request_id' => 'sometimes|uuid']);
        $body = $player->planets->current();
        $service = app(MerchantTradingService::class);
        $state = $service->state($player->getId(), 'scrap', $body->getPlanetId());
        $plan = $service->scrapPlan($body, $state['payload']['offer_percentage'], $input['items']);
        if ($plan['adjusted']) return response()->json(['success' => false, 'needsConfirmation' => true,
            'warnings' => $plan['warnings'], 'adjustedItems' => $plan['items']], 400);
        if (empty($input['confirmed'])) return response()->json(['success' => true, 'validated' => true]);
        return response()->json($service->execute($player->getId(), 'scrap-trade',
            ['planet_id' => $body->getPlanetId(), 'items' => $input['items']],
            $input['request_id'] ?? (string)\Illuminate\Support\Str::uuid()));
    }
}
