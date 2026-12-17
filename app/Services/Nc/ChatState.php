<?php

namespace OGame\Services\Nc;

use Illuminate\Database\Eloquent\Builder;
use OGame\Models\ChatMessage;
use OGame\Models\User;
use OGame\Services\BuddyService;
use OGame\Services\ChatService;

class ChatState
{
    public function __construct(private ChatService $chat, private BuddyService $buddies) {}

    public function summary(User $user): array
    {
        return ['unread' => $this->chat->getTotalUnreadMessageCount((int)$user->id),
            'alliance' => $user->alliance_id ? ['id' => (int)$user->alliance_id, 'name' => $user->alliance?->alliance_name ?? ''] : null,
            'limits' => ['public' => 200, 'direct' => 2000, 'alliance' => 2000, 'cooldown' => 3]];
    }

    public function contacts(User $user): array
    {
        $uid = (int)$user->id;
        $buddyIds = $this->buddies->getBuddies($uid)->map(fn ($row) =>
            (int)$row->sender_user_id === $uid ? (int)$row->receiver_user_id : (int)$row->sender_user_id)->all();
        $allianceIds = $user->alliance_id ? User::where('alliance_id', $user->alliance_id)->where('id', '!=', $uid)->pluck('id')->all() : [];
        // 在数据库中按双方会话取最新消息，不将账号的全部历史加载到 PHP。
        $lastIds = ChatMessage::whereNull('alliance_id')->whereNull('channel')->whereNotNull('recipient_id')
            ->where(fn ($q) => $q->where('sender_id', $uid)->orWhere('recipient_id', $uid))
            ->selectRaw('MAX(id) AS id')->groupByRaw('CASE WHEN sender_id = ? THEN recipient_id ELSE sender_id END', [$uid])->pluck('id');
        $latest = ChatMessage::whereIn('id', $lastIds)->orderByDesc('id')->get();
        $recent = [];
        foreach ($latest as $message) {
            $partner = (int)$message->sender_id === $uid ? (int)$message->recipient_id : (int)$message->sender_id;
            if ($partner) $recent[$partner] = $message;
        }
        $people = User::whereIn('id', array_unique(array_merge($buddyIds, $allianceIds, array_keys($recent))))->get()->keyBy('id');
        $unread = $this->chat->getUnreadCounts($uid);
        $ids = array_unique(array_merge(array_keys($recent), $buddyIds, $allianceIds));
        $items = [];
        foreach ($ids as $id) {
            $person = $people->get($id);
            if (!$person) continue;
            $buddy = in_array($id, $buddyIds, true);
            $ally = in_array($id, $allianceIds);
            $last = $recent[$id] ?? null;
            $items[] = ['id' => (int)$id, 'name' => $person->username, 'buddy' => $buddy, 'ally' => $ally,
                'online' => $buddy || $ally ? $person->isOnline() : null,
                'unread' => (int)($unread[$id] ?? 0), 'recent' => $last !== null,
                'preview' => $last ? mb_substr($last->message, 0, 120, 'UTF-8') : '',
                'time' => $last?->created_at?->timestamp];
        }
        return ['items' => $items];
    }

    public function context(User $user, array $input): array
    {
        $channel = $input['channel'];
        $target = (int)($input['target'] ?? 0);
        if ($channel === 'alliance') {
            abort_unless($target && (int)$user->alliance_id === $target, 403, __('nc.chatDenied'));
            return ['channel' => $channel, 'target' => $target, 'name' => $user->alliance?->alliance_name ?? '', 'online' => null, 'canSend' => true];
        }
        if ($channel === 'direct') {
            abort_if(!$target || $target === (int)$user->id, 422, __('nc.chatInvalid'));
            $partner = User::find($target);
            abort_unless($partner, 404, __('nc.notFound'));
            $visible = $this->buddies->areBuddies((int)$user->id, $target) || ($user->alliance_id && (int)$user->alliance_id === (int)$partner->alliance_id);
            return ['channel' => $channel, 'target' => $target, 'name' => $partner->username,
                'online' => $visible ? $partner->isOnline() : null,
                'canSend' => $this->chat->canMessagePlayer((int)$user->id, $target)];
        }
        abort_if($target !== 0, 422, __('nc.chatInvalid'));
        return ['channel' => $channel, 'target' => 0, 'name' => __('nc.chatPublic'), 'online' => null, 'canSend' => true];
    }

    public function query(User $user, array $context): Builder
    {
        $q = ChatMessage::query();
        if ($context['channel'] === 'public') return $q->where('channel', 'public')->where('created_at', '>=', now()->subDays(3));
        if ($context['channel'] === 'alliance') return $q->where('alliance_id', $context['target'])->whereNull('recipient_id')->whereNull('channel');
        $uid = (int)$user->id;
        $target = $context['target'];
        return $q->whereNull('channel')->whereNull('alliance_id')->where(fn ($q) =>
            $q->where(fn ($q) => $q->where('sender_id', $uid)->where('recipient_id', $target))
                ->orWhere(fn ($q) => $q->where('sender_id', $target)->where('recipient_id', $uid)));
    }

    public function format(ChatMessage $message, int $uid): array
    {
        $reply = $message->visibleReply();
        return ['id' => (int)$message->id, 'senderId' => $message->sender_id ? (int)$message->sender_id : null,
            'sender' => $message->sender?->username ?? $message->sender_name ?? __('nc.chatUnknownPlayer'),
            'system' => $message->sender_id === null, 'own' => (int)$message->sender_id === $uid,
            'text' => $message->message, 'time' => $message->created_at?->timestamp,
            'unread' => (int)$message->recipient_id === $uid && $message->read_at === null,
            'reply' => $reply ? ['id' => (int)$reply->id, 'sender' => $reply->sender?->username ?? __('nc.chatUnknownPlayer'), 'text' => $reply->message] : null,
            'replyUnavailable' => $message->reply_to_id !== null && !$reply];
    }

    public function history(User $user, array $input): array
    {
        $context = $this->context($user, $input);
        $query = $this->query($user, $context)->with(['sender', 'replyTo.sender']);
        $after = isset($input['after']);
        if ($after) $query->where('id', '>', $input['after']);
        if (isset($input['before'])) $query->where('id', '<', $input['before']);
        $rows = $query->orderBy('id', $after ? 'asc' : 'desc')->limit(51)->get();
        $more = $rows->count() > 50;
        $rows = $rows->take(50);
        if (!$after) $rows = $rows->reverse();
        $last = $context['channel'] === 'public' ? ChatMessage::where('channel', 'public')->where('sender_id', $user->id)->latest('id')->first() : null;
        return ['context' => $context, 'items' => $rows->map(fn ($row) => $this->format($row, (int)$user->id))->values()->all(),
            'more' => $more, 'serverTime' => now()->timestamp, 'nextSendAt' => $last?->created_at ? $last->created_at->timestamp + 3 : 0];
    }
}
