<?php

namespace OGame\Services\Nc;

use Illuminate\Database\Eloquent\Builder;
use OGame\Factories\GameMessageFactory;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\User;
use Throwable;

class MessageState
{
    private array $types;

    public function __construct(private MessageReports $reports)
    {
        $this->types = GameMessageFactory::getAllGameMessages();
    }

    public function categories(): array
    {
        $groups = [];
        foreach ($this->types as $key => $type) {
            $groups[$type->getTab()][$type->getSubtab()][] = $key;
        }
        return $groups;
    }

    private function title(string $key, bool $sub = false): string
    {
        $lookup = $sub ? ['espionage' => 'subtab_espionage', 'combat_reports' => 'subtab_combat', 'expeditions' => 'subtab_expeditions', 'transport' => 'subtab_transport', 'other' => 'subtab_other', 'messages' => 'subtab_messages', 'information' => 'subtab_information']
            : ['fleets' => 'tab_fleets', 'communication' => 'tab_communication', 'economy' => 'tab_economy', 'universe' => 'tab_universe', 'system' => 'tab_system'];
        return isset($lookup[$key]) ? __('t_ingame.messages.' . $lookup[$key]) : __('nc.' . ($key === 'alliance' ? 'alliance' : 'messageCategory_' . $key));
    }

    public function metadata(User $user): array
    {
        $counts = Message::where('user_id', $user->id)->selectRaw('`key`, COUNT(*) as total, SUM(CASE WHEN viewed = 0 THEN 1 ELSE 0 END) as unread')->groupBy('key')->get()->keyBy('key');
        $categories = [];
        foreach ($this->categories() as $category => $subcategories) {
            $subs = [];
            foreach ($subcategories as $sub => $keys) {
                $subs[] = ['key' => $sub, 'title' => $this->title($sub, true),
                    'total' => array_sum(array_map(fn ($key) => (int)($counts->get($key)?->total ?? 0), $keys)),
                    'unread' => array_sum(array_map(fn ($key) => (int)($counts->get($key)?->unread ?? 0), $keys))];
            }
            $categories[] = ['key' => $category, 'title' => $this->title($category), 'subcategories' => $subs,
                'total' => array_sum(array_column($subs, 'total')), 'unread' => array_sum(array_column($subs, 'unread'))];
        }
        $unknown = $counts->except(array_keys($this->types));
        if ($unknown->isNotEmpty()) $categories[] = ['key' => 'other', 'title' => __('nc.messageOther'), 'subcategories' => [], 'total' => (int)$unknown->sum('total'), 'unread' => (int)$unknown->sum('unread')];
        return ['total' => (int)$counts->sum('total'), 'unread' => (int)$counts->sum('unread'), 'categories' => $categories, 'perPage' => max(5, min(50, (int)($user->messages_per_page ?: 10)))];
    }

    public function query(User $user, array $filter): Builder
    {
        $query = Message::where('user_id', $user->id);
        $category = $filter['category'] ?? 'all';
        $sub = $filter['sub'] ?? '';
        $groups = $this->categories();
        if ($category === 'other') {
            $query->whereNotIn('key', array_keys($this->types));
        } elseif ($category !== 'all') {
            abort_unless(isset($groups[$category]), 422, __('nc.unavailable'));
            abort_unless($sub === '' || isset($groups[$category][$sub]), 422, __('nc.unavailable'));
            $keys = $sub !== '' ? $groups[$category][$sub] : array_merge(...array_values($groups[$category]));
            $query->whereIn('key', $keys);
        }
        if (!empty($filter['unread'])) $query->where('viewed', 0);
        return $query;
    }

    private function game(Message $message): ?GameMessage
    {
        if (!isset($this->types[$message->key])) return null;
        $safe = clone $message;
        $safe->params = MessageContent::params($message->params ?? []);
        return GameMessageFactory::createGameMessage($safe);
    }

    private function summary(Message $message, ?EspionageReport $spy = null, ?BattleReport $battle = null, ?string $senderName = null): array
    {
        $type = $this->types[$message->key] ?? null;
        $title = MessageContent::text($message->subject ?? '');
        $sender = $senderName ?? __('nc.messageSystem');
        try {
            $game = $this->game($message);
            if ($game) {
                $sender = MessageContent::text($game->getFrom());
                if (in_array($message->key, ['espionage_report', 'battle_report'], true)) {
                    $target = $spy ?? $battle;
                    $title = __('nc.' . ($spy ? 'messageSpyReport' : ($message->key === 'battle_report' ? 'messageBattleReport' : 'messageSpyReport')));
                    if ($target) $title .= ' [' . $target->planet_galaxy . ':' . $target->planet_system . ':' . $target->planet_position . ']';
                } elseif (in_array($message->key, ['missile_attack_report', 'missile_defense_report'], true)) {
                    $title = __('nc.' . ($message->key === 'missile_attack_report' ? 'messageMissileAttack' : 'messageMissileDefense'));
                } else {
                    $title = MessageContent::text($game->getSubject());
                }
            }
        } catch (Throwable) {
            // 单条旧消息缺参数或关联对象被删除，不能阻断整个列表。
        }
        if ($title === '' || str_starts_with($title, 't_messages.')) $title = __('nc.messageOther') . ' #' . $message->id;
        if (str_starts_with($sender, 't_messages.')) $sender = __('nc.messageSystem');
        return ['id' => $message->id, 'subject' => $title, 'from' => $sender, 'createdAt' => $message->created_at?->timestamp,
            'allianceTab' => match ($message->key) {
                'alliance_invite_received' => 'search', 'alliance_application_received' => 'applications', default => null,
            },
            'unread' => !(bool)$message->viewed, 'category' => $type?->getTab() ?? 'other', 'sub' => $type?->getSubtab() ?? ''];
    }

    public function listing(User $user, array $filter): array
    {
        $perPage = max(5, min(50, (int)($user->messages_per_page ?: 10)));
        $query = $this->query($user, $filter);
        $total = (clone $query)->count();
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($pages, max(1, (int)($filter['page'] ?? 1)));
        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $perPage)->get();
        $senders = User::whereIn('id', $rows->pluck('sender_user_id')->filter())->pluck('username', 'id');
        // 简报批量加载报告快照，不读取完整战斗回合或目标当前数据。
        $spies = EspionageReport::whereIn('id', $rows->pluck('espionage_report_id')->filter())->get(['id', 'planet_galaxy', 'planet_system', 'planet_position', 'player_info', 'resources', 'counter_espionage_chance'])->keyBy('id');
        $battles = BattleReport::whereIn('id', $rows->pluck('battle_report_id')->filter())->get(['id', 'planet_galaxy', 'planet_system', 'planet_position', 'attacker', 'defender', 'loot', 'debris', 'repaired_defenses', 'general'])->keyBy('id');
        $playerIds = $battles->flatMap(fn ($report) => [$report->attacker['player_id'] ?? null, $report->defender['player_id'] ?? null])->filter()->unique();
        $names = User::whereIn('id', $playerIds)->pluck('username', 'id')->all();
        return ['items' => $rows->map(function ($row) use ($spies, $battles, $senders, $names) {
            $spy = $spies->get($row->espionage_report_id); $battle = $battles->get($row->battle_report_id);
            return $this->summary($row, $spy, $battle, $senders->get($row->sender_user_id)) + ['brief' => $this->brief($row, $spy, $battle, $names)];
        }),
            'page' => $page, 'pages' => $pages, 'total' => $total, 'perPage' => $perPage];
    }

    private function brief(Message $message, ?EspionageReport $spy, ?BattleReport $battle, array $names): array
    {
        $result = ['body' => [], 'groups' => [], 'incomplete' => false, 'canSimulate' => $message->key === 'espionage_report' && $spy !== null];
        try {
            if ($message->key === 'espionage_report') {
                $result['groups'] = $spy ? $this->reports->espionageBrief($spy) : [];
                $result['incomplete'] = !$spy;
            } elseif ($message->key === 'battle_report') {
                $result['groups'] = $battle ? $this->reports->battleBrief($battle, $names) : [];
                $result['incomplete'] = !$battle;
            } elseif (in_array($message->key, ['missile_attack_report', 'missile_defense_report'], true)) {
                $report = $this->reports->missile($message->params ?? [], $message->key === 'missile_attack_report');
                $result['groups'] = [$report['tabs'][0]['sections'][0]['values']];
            } else {
                // 普通消息沿用原版列表正文；报告详情仍按需读取。
                $html = $this->game($message)?->getBody();
                if ($html === null || str_starts_with($html, 't_messages.')) {
                    $result['incomplete'] = true; $result['body'] = $this->fallback($message);
                } else $result['body'] = MessageContent::blocks($html);
            }
        } catch (Throwable) {
            $result['incomplete'] = true; $result['body'] = $this->fallback($message);
        }
        return $result;
    }

    private function fallback(Message $message): array
    {
        $text = $message->body ?? '';
        // 旧 HTML 转纯文本时同时吃掉标签后的源码换行，保留一次真实分段。
        if ($text !== '') return MessageContent::plain(MessageContent::text(preg_replace('/(?:<br\s*\/?\s*>|<\/(?:p|div|li)>)[\t ]*(?:\r\n|\r|\n)?/i', "\n", $text) ?? $text));
        $blocks = [];
        foreach ($message->params ?? [] as $key => $value) {
            $blocks[] = ['tag' => 'p', 'children' => MessageContent::plain($key . ': ' . (is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)))];
        }
        return $blocks;
    }

    public function detail(User $user, int $id, array $filter): array
    {
        $message = Message::where('user_id', $user->id)->findOrFail($id);
        $spy = $message->espionage_report_id ? EspionageReport::find($message->espionage_report_id) : null;
        $battle = $message->battle_report_id ? BattleReport::find($message->battle_report_id) : null;
        $result = $this->summary($message, $spy, $battle, $message->sender_user_id ? User::whereKey($message->sender_user_id)->value('username') : null);
        $result['body'] = []; $result['report'] = null; $result['incomplete'] = false;
        try {
            if ($message->key === 'espionage_report') {
                $result['report'] = $spy ? $this->reports->espionage($spy) : null;
                $result['incomplete'] = !$spy;
            } elseif ($message->key === 'battle_report') {
                $result['report'] = $battle ? $this->reports->battle($battle, $user->id) : null;
                $result['incomplete'] = !$battle;
            } elseif (in_array($message->key, ['missile_attack_report', 'missile_defense_report'], true)) {
                $result['report'] = $this->reports->missile($message->params ?? [], $message->key === 'missile_attack_report');
            } else {
                $game = $this->game($message);
                $html = $game?->getBodyFull();
                if ($html === null || str_starts_with($html, 't_messages.')) {
                    $result['incomplete'] = true; $result['body'] = $this->fallback($message);
                } else $result['body'] = MessageContent::blocks($html);
            }
        } catch (Throwable) {
            $result['incomplete'] = true; $result['body'] = $this->fallback($message);
        }
        // 用创建时间与 ID 作锚点；详情标记已读后仍可在未读筛选内继续导航。
        $base = $this->query($user, $filter);
        $neighbor = function (bool $newer) use ($base, $message) {
            $query = clone $base;
            $operator = $newer ? '>' : '<';
            $direction = $newer ? 'asc' : 'desc';
            $query->where(function ($query) use ($message, $operator) {
                if ($message->created_at === null) $query->where('id', $operator, $message->id);
                else $query->where('created_at', $operator, $message->created_at)->orWhere(fn ($same) => $same->where('created_at', $message->created_at)->where('id', $operator, $message->id));
            });
            return $query->orderBy('created_at', $direction)->orderBy('id', $direction)->value('id');
        };
        $result['previousId'] = $neighbor(true); $result['nextId'] = $neighbor(false);
        return $result;
    }
}
