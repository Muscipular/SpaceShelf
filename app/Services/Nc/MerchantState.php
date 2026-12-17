<?php

namespace OGame\Services\Nc;

use Illuminate\Support\Facades\DB;
use OGame\Services\Auction\AuctionCatalog;
use OGame\Services\Auction\AuctionInventory;
use OGame\Services\Auction\AuctionService;
use OGame\Services\ImportExport\ImportExportService;
use OGame\Services\ImportExport\OfferRules;
use OGame\Services\MerchantService;
use OGame\Services\MerchantTradingService;
use OGame\Services\PlayerService;

class MerchantState
{
    public function snapshot(PlayerService $player, string $tab, int $pid, array $sources = [], int $history = 3): array
    {
        $trading = app(MerchantTradingService::class);
        $bodies = array_map(fn ($body) => ['id' => $body->getPlanetId(), 'name' => $body->getPlanetName(),
            'coordinates' => $body->getPlanetCoordinates()->asString(), 'moon' => $body->isMoon()], $player->planets->sidebarBodies());
        if ($pid > 0 && $player->planets->planetExistsAndOwnedByPlayer($pid)) $player->setRequestPlanetId($pid);
        $result = ['now' => now()->timestamp, 'csrf' => csrf_token(), 'dm' => (string)$player->getUser()->dark_matter,
            'vacation' => $player->isInVacationMode(), 'bodies' => array_values($bodies),
            'dictionary' => ['auction' => __('auction'), 'import' => __('import_export'),
                'market' => collect(__('t_merchant'))->filter(fn ($value) => is_string($value))->all(),
                'callCost' => MerchantService::DARK_MATTER_COST, 'baseRates' => ['metal' => 300, 'crystal' => 200, 'deuterium' => 100],
                'weights' => ['metal' => 2, 'crystal' => 3, 'deuterium' => 6, 'honor' => 200],
                'prices' => OfferRules::PRICE, 'fees' => OfferRules::FEE, 'maxRerolls' => OfferRules::MAX_REROLLS]];
        if (in_array($tab, ['market', 'scrap'], true)) {
            $body = $trading->body($player, $pid);
            $result['resources'] = $trading->resources($body);
            $result['body'] = ['id' => $pid, 'name' => $body->getPlanetName(), 'coordinates' => $body->getPlanetCoordinates()->asString()];
            $result['market'] = $trading->state($player->getId(), 'market');
            if ($tab === 'scrap') {
                $result['scrap'] = $trading->state($player->getId(), 'scrap', $pid);
                $result['scrap']['cost'] = 2000 + $result['scrap']['payload']['bargain_count'] * 2000;
                $result['items'] = array_values($trading->scrapItems($body));
            }
        } elseif ($tab === 'auction') {
            $result['auction'] = app(AuctionService::class)->state($player, $history, $sources);
        } elseif ($tab === 'import') {
            $result['import'] = app(ImportExportService::class)->state($player, $sources);
        } else {
            $result['inventory'] = app(AuctionInventory::class)->holdings($player->getId());
            $result['effects'] = DB::table('planet_item_effects as e')->join('planets as p', 'p.id', '=', 'e.planet_id')
                ->where('p.user_id', $player->getId())->where('p.destroyed', 0)->where('e.ends_at', '>', now()->timestamp)
                ->get(['e.*'])->map(fn ($effect) => ['planet_id' => (int)$effect->planet_id,
                    'ends_at' => (int)$effect->ends_at, 'item' => AuctionCatalog::display($effect->item_key, $effect->item_version)])->all();
        }
        return $result;
    }
}
