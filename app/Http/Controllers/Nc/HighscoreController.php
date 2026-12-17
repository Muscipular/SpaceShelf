<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Http\Controllers\Controller;
use OGame\Services\Nc\HighscoreState;

class HighscoreController extends Controller
{
    private function filter(Request $request): array
    {
        $filter = $request->validate([
            'category' => ['sometimes', 'in:players,alliances'], 'type' => ['sometimes', 'integer', 'between:0,7'],
            'q' => ['sometimes', 'nullable', 'string', 'max:80'], 'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'target' => ['sometimes', 'integer', 'min:1', 'max:' . PHP_INT_MAX], 'own' => ['sometimes', 'boolean'],
        ]);
        abort_if(($filter['category'] ?? 'players') === 'alliances' && (int)($filter['type'] ?? 0) > 3, 422, __('nc.unavailable'));
        abort_if(isset($filter['target']) && !empty($filter['own']), 422, __('nc.unavailable'));
        return $filter;
    }

    public function index(Request $request, HighscoreState $state): JsonResponse
    {
        return response()->json(['data' => $state->listing($request->user(), $this->filter($request))]);
    }

    public function timeline(Request $request, HighscoreState $state): JsonResponse
    {
        return response()->json(['data' => $state->timeline($this->filter($request))]);
    }
}
