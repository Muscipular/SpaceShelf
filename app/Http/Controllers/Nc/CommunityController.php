<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Enums\StarterAidReward;
use OGame\Http\Controllers\Controller;
use OGame\Models\Planet;
use OGame\Services\BuddyService;
use OGame\Services\Nc\BuddyState;
use OGame\Services\Nc\RewardState;
use OGame\Services\Nc\ShopService;

class CommunityController extends Controller
{
    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    public function rewards(Request $request, RewardState $state): JsonResponse
    {
        $request->validate(['planet_id' => 'required|integer|min:1', 'summary' => 'sometimes|boolean']);
        $uid = $request->user()->id;
        $pid = $request->integer('planet_id');
        abort_unless(Planet::whereKey($pid)->where('user_id', $uid)->where('destroyed', 0)->exists(), 404, __('nc.planetUnavailable'));
        $data = $state->snapshot($uid, $pid, $request->boolean('summary'));
        if ($request->boolean('summary')) {
            $data['unread'] = app(BuddyService::class)->getUnreadRequestsCount($uid);
        }
        return response()->json(['data' => $data]);
    }

    public function claim(Request $request, RewardState $state): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['planet_id' => 'required|integer|min:1', 'reward' => 'required|string']);
        $reward = StarterAidReward::tryFrom($data['reward']);
        abort_unless($reward, 422, __('t_rewards.claim_failed'));
        $state->claim($request->user()->id, (int)$data['planet_id'], $reward);
        return response()->json(['message' => __('t_rewards.claimed_success')]);
    }

    public function shop(Request $request, ShopService $shop): JsonResponse
    {
        return response()->json(['data' => $shop->snapshot($request->user())]);
    }

    public function buy(Request $request, ShopService $shop): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['request_id' => 'required|uuid', 'key' => 'required|string|size:40',
            'version' => 'required|integer|min:1', 'price' => 'required|integer|min:1',
            'quantity' => 'required|integer|min:1|max:'.ShopService::LIMIT]);
        return response()->json($shop->buy($request->user()->id, $data));
    }

    public function buddies(Request $request, BuddyState $state): JsonResponse
    {
        $request->validate(['q' => 'sometimes|string|min:2|max:80', 'playerId' => 'sometimes|integer|min:1']);
        return response()->json(['data' => $state->snapshot($request->user()->id, trim((string)$request->query('q', '')), $request->integer('playerId'))]);
    }

    public function viewed(Request $request, BuddyState $state): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['ids' => 'required|array|list|max:100', 'ids.*' => 'integer|min:1|distinct']);
        $state->viewed($request->user()->id, $data['ids']);
        return response()->json(['ok' => true]);
    }

    public function change(Request $request, BuddyState $state): JsonResponse
    {
        $this->csrf($request);
        $data = $request->validate(['action' => 'required|in:send,accept,reject,withdraw,remove,ignore,unignore',
            'playerId' => 'required|integer|min:1', 'request' => 'required_if:action,accept,reject,withdraw|integer|min:1',
            'message' => 'nullable|string|max:5000']);
        return response()->json(['message' => $state->change($request->user()->id, $data['action'],
            (int)$data['playerId'], $request->integer('request'), $data['message'] ?? null)]);
    }
}
