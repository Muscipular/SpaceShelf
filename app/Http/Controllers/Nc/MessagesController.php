<?php

namespace OGame\Http\Controllers\Nc;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OGame\Http\Controllers\Controller;
use OGame\Models\Message;
use OGame\Services\Nc\MessageState;

class MessagesController extends Controller
{
    public function metadata(Request $request, MessageState $state): JsonResponse
    {
        return response()->json(['data' => $state->metadata($request->user())]);
    }

    private function filter(Request $request): array
    {
        return $request->validate(['category' => ['sometimes', 'string', 'max:40'], 'sub' => ['sometimes', 'nullable', 'string', 'max:40'],
            'unread' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'between:1,1000000']]);
    }

    public function index(Request $request, MessageState $state): JsonResponse
    {
        return response()->json(['data' => $state->listing($request->user(), $this->filter($request))]);
    }

    public function show(Request $request, int $message, MessageState $state): JsonResponse
    {
        return response()->json(['data' => $state->detail($request->user(), $message, $this->filter($request))]);
    }

    public function action(Request $request): JsonResponse
    {
        abort_unless(hash_equals((string)$request->session()->token(), (string)$request->header('X-CSRF-TOKEN')), 419, __('nc.sessionExpired'));
        $values = $request->validate(['action' => ['required', 'in:read,unread,delete'], 'ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        DB::transaction(function () use ($request, $values) {
            // 缺失消息允许幂等重试；存在但不属于本人则整批拒绝，不执行部分更新。
            $rows = Message::whereIn('id', $values['ids'])->lockForUpdate()->get(['id', 'user_id']);
            abort_if($rows->contains(fn ($row) => (int)$row->user_id !== (int)$request->user()->id), 404, __('nc.notFound'));
            $query = Message::where('user_id', $request->user()->id)->whereIn('id', $values['ids']);
            if ($values['action'] === 'delete') $query->delete();
            else $query->update(['viewed' => $values['action'] === 'read' ? 1 : 0]);
        });
        return response()->json(['data' => ['ids' => array_map('intval', $values['ids']), 'action' => $values['action']]]);
    }
}
