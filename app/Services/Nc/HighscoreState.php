<?php

namespace OGame\Services\Nc;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use OGame\Enums\HighscoreTypeEnum;
use OGame\GameObjects\CivilShipObjects;
use OGame\GameObjects\MilitaryShipObjects;
use OGame\Models\AllianceHighscore;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\ScoreHistoryService;
use OGame\Services\SettingsService;

class HighscoreState
{
    private const PER_PAGE = 100;

    public function __construct(private SettingsService $settings)
    {
    }

    public function types(string $category): array
    {
        $labels = ['general' => 'points', 'economy' => 'economy', 'research' => 'research', 'military' => 'military',
            'military_built' => 'military_built', 'military_destroyed' => 'military_destroyed', 'military_lost' => 'military_lost', 'honor' => 'honour_points'];
        return array_values(array_map(fn ($type) => ['id' => $type->value, 'title' => __('t_ingame.highscore.' . $labels[$type->name])],
            array_filter(HighscoreTypeEnum::cases(), fn ($type) => $category === 'players' || $type->value <= 3)));
    }

    private function base(string $category, HighscoreTypeEnum $type): Builder
    {
        if ($category === 'alliances') {
            return AllianceHighscore::query()->validRanks()->whereHas('alliance')->where($type->name . '_rank', '>', 0);
        }
        // 列表、计数、搜索、定位与具名历史共用可见范围，避免从旁路露出隐藏账号。
        $query = Highscore::query()->validRanks()->where($type->name . '_rank', '>', 0)
            ->whereHas('player', function ($player) {
                $player->where('username', '!=', 'Legor')->whereHas('tech')
                    ->whereDoesntHave('bot', fn ($bot) => $bot->where('hide_from_highscore', true));
                if (!$this->settings->highscoreAdminVisible()) {
                    $player->whereDoesntHave('roles', fn ($role) => $role->where('name', 'admin'));
                }
            });
        return $query->whereExists(fn ($planet) => $planet->selectRaw('1')->from('planets')
            ->whereColumn('planets.user_id', 'highscores.player_id')->where('destroyed', 0)->where('planet_type', 1));
    }

    private function pageOf(Builder $base, mixed $row, string $rank): int
    {
        if (!$row) return 1;
        // 正式名次可能因隐藏账号产生空缺，因此按相同排序下的可见行位置定位。
        $before = (clone $base)->where(fn ($query) => $query->where($rank, '<', $row->{$rank})
            ->orWhere(fn ($same) => $same->where($rank, $row->{$rank})->where('id', '<', $row->id)))->count();
        return intdiv($before, self::PER_PAGE) + 1;
    }

    public function listing(User $user, array $filter): array
    {
        $category = $filter['category'] ?? 'players';
        $type = HighscoreTypeEnum::from((int)($filter['type'] ?? 0));
        $rank = $type->name . '_rank'; $key = $category === 'players' ? 'player_id' : 'alliance_id';
        $base = $this->base($category, $type);
        $ownId = $category === 'players' ? (int)$user->id : ($user->alliance_id ? (int)$user->alliance_id : null);
        $own = $ownId ? (clone $base)->where($key, $ownId)->first(['id', $key, $rank]) : null;
        $search = trim($filter['q'] ?? '');
        $query = clone $base;
        if ($search !== '') {
            // LIKE 的通配符作为普通搜索字符处理，不让用户输入改变搜索含义。
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            if ($category === 'players') $query->whereHas('player', fn ($player) => $player->whereRaw("username LIKE ? ESCAPE '!'", [$pattern]));
            else $query->whereHas('alliance', fn ($alliance) => $alliance->where(fn ($names) => $names
                ->whereRaw("alliance_name LIKE ? ESCAPE '!'", [$pattern])->orWhereRaw("alliance_tag LIKE ? ESCAPE '!'", [$pattern])));
        }
        $targetId = isset($filter['target']) ? (int)$filter['target'] : ((!empty($filter['own']) || (!isset($filter['page']) && $search === '')) ? $ownId : null);
        $target = $targetId ? (clone $query)->where($key, $targetId)->first(['id', $key, $rank]) : null;
        $total = (clone $query)->count(); $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($pages, $target ? $this->pageOf($query, $target, $rank) : max(1, (int)($filter['page'] ?? 1)));
        $query->orderBy($rank)->orderBy('id');
        if ($category === 'players') {
            $query->with(['player:id,username,alliance_id', 'player.alliance:id,alliance_name,alliance_tag', 'player.roles:id,name']);
        } else {
            $query->with(['alliance' => fn ($alliance) => $alliance->select(['id', 'alliance_name', 'alliance_tag'])->withCount('members')]);
        }
        $rows = $query->forPage($page, self::PER_PAGE)->get();
        $ids = $rows->pluck($key)->all();
        $planets = collect(); $ships = [];
        if ($category === 'players' && $ids) {
            $firstPlanets = DB::table('planets')->whereIn('user_id', $ids)->where('destroyed', 0)->where('planet_type', 1)->groupBy('user_id')->selectRaw('MIN(id)');
            $planets = DB::table('planets')->whereIn('id', $firstPlanets)->get(['user_id', 'galaxy', 'system', 'planet'])->keyBy('user_id');
            if ($type === HighscoreTypeEnum::military) $ships = $this->shipCounts($ids);
        }
        $items = $rows->map(function ($row) use ($category, $type, $rank, $key, $planets, $ships) {
            $item = ['id' => (int)$row->{$key}, 'rank' => (int)$row->{$rank}, 'points' => (int)$row->{$type->name}];
            if ($category === 'alliances') {
                return $item + ['name' => $row->alliance->alliance_name, 'tag' => $row->alliance->alliance_tag,
                    'members' => (int)$row->alliance->members_count];
            }
            $player = $row->player; $planet = $planets->get($row->player_id);
            return $item + ['name' => $player->username, 'honor' => (int)$row->honor, 'admin' => $player->roles->contains('name', 'admin'),
                'alliance' => $player->alliance ? ['id' => (int)$player->alliance->id, 'tag' => $player->alliance->alliance_tag, 'name' => $player->alliance->alliance_name] : null,
                'coordinates' => $planet ? ['galaxy' => (int)$planet->galaxy, 'system' => (int)$planet->system, 'position' => (int)$planet->planet] : null,
                'ships' => $type === HighscoreTypeEnum::military ? ($ships[$row->player_id] ?? 0) : null];
        });
        return ['category' => $category, 'type' => $type->value, 'types' => $this->types($category), 'items' => $items,
            'page' => $page, 'pages' => $pages, 'perPage' => self::PER_PAGE, 'total' => $total,
            'ownId' => $ownId, 'ownRank' => $own ? (int)$own->{$rank} : null,
            'focusId' => $target ? (int)$target->{$key} : null, 'targetMissing' => isset($filter['target']) && !$target];
    }

    private function shipCounts(array $ids): array
    {
        // 与原版相同的舰种与计数范围，只做聚合查询，不实例化其他玩家的业务服务。
        $columns = array_map(fn ($ship) => $ship->machine_name, array_merge(MilitaryShipObjects::get(), CivilShipObjects::get()));
        $queries = [DB::table('planets')->where('destroyed', 0)->whereIn('planet_type', [1, 3]), DB::table('fleet_missions')->where('processed', false)];
        $counts = [];
        foreach ($queries as $index => $query) {
            // 无法飞行的单位只存在于天体表；原版读取舰队中缺少的属性时也按零处理。
            $present = $index === 0 ? $columns : array_diff($columns, ['solar_satellite', 'crawler']);
            $sum = implode(' + ', array_map(fn ($column) => 'COALESCE(`' . $column . '`, 0)', $present));
            foreach ($query->whereIn('user_id', $ids)->groupBy('user_id')->selectRaw('user_id, SUM(' . $sum . ') AS total')->get() as $row) {
                $counts[$row->user_id] = ($counts[$row->user_id] ?? 0) + (int)$row->total;
            }
        }
        return $counts;
    }

    public function timeline(array $filter): array
    {
        $category = $filter['category'] ?? 'players'; $type = HighscoreTypeEnum::from((int)($filter['type'] ?? 0));
        $players = $category === 'players'; $table = $players ? 'score_histories' : 'alliance_score_histories';
        $key = $players ? 'player_id' : 'alliance_id'; $subjects = $players ? 'users' : 'alliances'; $name = $players ? 'username' : 'alliance_name';
        $visible = $this->base($category, $type)->select($key);
        $history = DB::table($table)->whereIn($table . '.' . $key, $visible);
        $latest = (clone $history)->max('date');
        $dates = []; $series = [];
        if ($latest !== null) {
            // 只提取当前分类最新快照中的前 15 个可见对象，不把隐藏对象交给前端过滤。
            $top = (clone $history)->join($subjects, $subjects . '.id', '=', $table . '.' . $key)->where('date', $latest)
                ->orderByDesc($table . '.' . $type->name)->orderBy($table . '.' . $key)->limit(15)->get([$subjects . '.id', $subjects . '.' . $name]);
            $snapshots = (clone $history)->whereIn($table . '.' . $key, $top->pluck('id'))->orderBy('date')->get([$key, 'date', $type->name]);
            // 保留已采集日期的空值；缺少某天的数据不会自动补成零。
            $dates = (clone $history)->distinct()->orderBy('date')->pluck('date')->all();
            $grouped = $snapshots->groupBy($key);
            foreach ($top as $subject) {
                $byDate = ($grouped->get($subject->id) ?? collect())->keyBy('date');
                $series[] = ['id' => (int)$subject->id, 'name' => $subject->{$name},
                    'values' => array_map(fn ($date) => $byDate->has($date) ? (int)$byDate->get($date)->{$type->name} : null, $dates)];
            }
        }
        // 全服累计船只统计是已有公开聚合口径，不包含个人身份或舰队明细。
        $ships = app(ScoreHistoryService::class)->shipTimeline();
        return ['dates' => $dates, 'series' => $series, 'latestDate' => $latest, 'ships' => $ships];
    }
}
