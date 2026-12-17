<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Http\Controllers\Controller;
use OGame\Services\Auction\AuctionInventory;
use OGame\Services\Auction\AuctionService;
use OGame\Services\ImportExport\ImportExportService;
use OGame\Services\MerchantTradingService;
use OGame\Services\Nc\MerchantState;
use OGame\Services\PlayerService;

class MerchantController extends Controller
{
    public function state(Request $request, MerchantState $state): JsonResponse
    {
        $input = $request->validate(['tab' => 'required|in:market,auction,scrap,import,inventory',
            'planet_id' => 'sometimes|integer|min:0', 'source_ids' => 'sometimes|array|list|max:100',
            'source_ids.*' => 'integer|min:1|distinct', 'history_limit' => 'sometimes|integer|in:3,10']);
        return $this->json($state->snapshot(new PlayerService($request->user()->id), $input['tab'],
            (int)($input['planet_id'] ?? 0), array_map('intval', $input['source_ids'] ?? []), (int)($input['history_limit'] ?? 3)));
    }

    public function preview(Request $request, MerchantTradingService $trading): JsonResponse
    {
        $this->csrf($request);
        $input = $request->validate(['action' => 'required|in:call,dismiss,trade,scrap-bargain,scrap-trade', 'args' => 'present|array']);
        $args = $this->args($input['action'], $input['args']);
        return $this->json($trading->quote(new PlayerService($request->user()->id), $input['action'], $args));
    }

    public function action(string $action, Request $request, MerchantTradingService $trading): JsonResponse
    {
        $this->csrf($request);
        $input = $request->validate(['request_id' => 'required|uuid', 'token' => 'required|string|max:16000', 'args' => 'present|array']);
        $result = $trading->execute($request->user()->id, $action, $this->args($action, $input['args']), $input['request_id'], $input['token']);
        return $this->json($result, $result['message']);
    }

    private function args(string $action, array $args): array
    {
        $rules = match ($action) {
            'call' => ['type' => 'required|in:metal,crystal,deuterium'],
            'dismiss' => [],
            'trade' => ['planet_id' => 'required|integer|min:1', 'give_resource' => 'required|in:metal,crystal,deuterium',
                'give_amount' => 'required|integer|between:0,9007199254740991', 'receive_resources' => 'required|array:metal,crystal,deuterium|min:1|max:2',
                'receive_resources.*' => 'required|integer|between:0,9007199254740991'],
            'scrap-bargain' => ['planet_id' => 'required|integer|min:1'],
            'scrap-trade' => ['planet_id' => 'required|integer|min:1', 'items' => 'required|array|min:1|max:64',
                'items.*' => 'required|integer|between:0,9007199254740991'],
            default => abort(404),
        };
        $input = validator($args, $rules)->validate();
        if (isset($input['planet_id'])) $input['planet_id'] = (int)$input['planet_id'];
        return $input;
    }

    public function bid(int $round, Request $request, AuctionService $auction): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['request_id' => 'required|uuid', 'expected_seq' => 'required|integer|min:0',
            'sources' => 'required|array|list|min:1|max:100', 'sources.*' => 'array:planet_id,metal,crystal,deuterium',
            'sources.*.planet_id' => 'required|integer|min:1|distinct',
            'sources.*.metal' => ['required', 'regex:/^\d{1,16}$/D'], 'sources.*.crystal' => ['required', 'regex:/^\d{1,16}$/D'],
            'sources.*.deuterium' => ['required', 'regex:/^\d{1,16}$/D']]);
        return $this->json($auction->bid(new PlayerService($request->user()->id), $round, $data), __('auction.received'));
    }

    public function today(Request $request, ImportExportService $service): JsonResponse
    {
        $this->csrf($request);$service->today($request->user()->id);
        return $this->json(['ready' => true]);
    }

    public function import(int $offer, string $action, Request $request, ImportExportService $service): JsonResponse
    {
        $this->csrf($request);
        $rules = ['request_id' => 'required|uuid', 'expected_revision' => 'required|integer|between:0,4'];
        if ($action === 'buy') $rules += [
            'honor' => ['required', 'regex:/^\d{1,16}$/D'], 'sources' => 'present|array|list|max:100',
            'sources.*' => 'array:planet_id,metal,crystal,deuterium', 'sources.*.planet_id' => 'required|integer|min:1|distinct',
            'sources.*.metal' => ['required', 'regex:/^\d{1,16}$/D'], 'sources.*.crystal' => ['required', 'regex:/^\d{1,16}$/D'],
            'sources.*.deuterium' => ['required', 'regex:/^\d{1,16}$/D']];
        return $this->json($service->execute(new PlayerService($request->user()->id), $offer, $action, $request->validate($rules)), __('nc.merchantDone'));
    }

    public function itemPreview(Request $request, AuctionInventory $inventory): JsonResponse
    {
        $data = $request->validate(['item_key' => 'required|string|size:40', 'item_version' => 'required|integer|in:1', 'planet_id' => 'required|integer|min:0']);
        return $this->json($inventory->preview($request->user()->id, $data['item_key'], (int)$data['item_version'], (int)$data['planet_id']));
    }

    public function useItem(Request $request, AuctionInventory $inventory): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['request_id' => 'required|uuid', 'item_key' => 'required|string|size:40',
            'item_version' => 'required|integer|in:1', 'planet_id' => 'required|integer|min:0', 'token' => 'required|string|max:32']);
        return $this->json($inventory->consume(new PlayerService($request->user()->id), $data), __('auction.applied'));
    }

    public function receipt(string $kind, string $requestId, Request $request): JsonResponse
    {
        $service = match ($kind) {
            'market' => app(MerchantTradingService::class), 'auction' => app(AuctionService::class),
            'import' => app(ImportExportService::class), 'item' => app(AuctionInventory::class),
            default => abort(404),
        };
        $result = $service->receipt($request->user()->id, $requestId);
        return $this->json(['found' => $result !== null, 'result' => $result]);
    }

    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    private function json(array $data, ?string $message = null): JsonResponse
    {
        return response()->json(['data' => $data, 'message' => $message]);
    }
}
