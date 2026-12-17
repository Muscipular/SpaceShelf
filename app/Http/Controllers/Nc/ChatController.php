<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OGame\Http\Controllers\Controller;
use OGame\Services\ChatService;
use OGame\Services\Nc\ChatState;

class ChatController extends Controller
{
    private function input(Request $request): array
    {
        return $request->validate([
            'channel' => ['required', 'in:public,alliance,direct'],
            'target' => ['sometimes', 'integer', 'min:0'],
            'before' => ['sometimes', 'integer', 'min:1', 'prohibits:after'],
            'after' => ['sometimes', 'integer', 'min:1', 'prohibits:before'],
        ]);
    }

    private function csrf(Request $request): void
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
    }

    public function summary(Request $request, ChatState $state): JsonResponse
    {
        return response()->json(['data' => $state->summary($request->user())]);
    }

    public function contacts(Request $request, ChatState $state): JsonResponse
    {
        return response()->json(['data' => $state->contacts($request->user())]);
    }

    public function history(Request $request, ChatState $state): JsonResponse
    {
        return response()->json(['data' => $state->history($request->user(), $this->input($request))]);
    }

    public function send(Request $request, ChatState $state, ChatService $chat): JsonResponse
    {
        $this->csrf($request);
        $input = $this->input($request);
        $values = $request->validate(['text' => ['required', 'string', 'max:2000'], 'replyId' => ['nullable', 'integer', 'min:1']]);
        $context = $state->context($request->user(), $input);
        $message = $chat->sendValidated((int)$request->user()->id, $context['channel'], $context['target'] ?: null, $values['text'], isset($values['replyId']) ? (int)$values['replyId'] : null);
        return response()->json(['data' => $state->format($message, (int)$request->user()->id)]);
    }

    public function read(Request $request, ChatState $state): JsonResponse
    {
        $this->csrf($request);
        $input = $this->input($request);
        abort_unless($input['channel'] === 'direct', 422, __('nc.chatInvalid'));
        $values = $request->validate(['through' => ['required', 'integer', 'min:1'], 'ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        $context = $state->context($request->user(), $input);
        $state->query($request->user(), $context)->where('recipient_id', $request->user()->id)
            ->whereIn('id', $values['ids'])->where('id', '<=', $values['through'])->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['data' => ['through' => (int)$values['through']]]);
    }
}
