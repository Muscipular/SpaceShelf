<?php

namespace OGame\Services\Nc;

use OGame\Enums\CharacterClass;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\User;
use OGame\Services\ObjectService;

class MessageReports
{
    private array $titles = [];

    public function __construct()
    {
        foreach (array_merge(ObjectService::getBuildingObjects(), ObjectService::getStationObjects(), ObjectService::getResearchObjects(), ObjectService::getUnitObjects()) as $object) {
            $this->titles[$object->machine_name] = $object->title;
        }
    }

    public static function target(EspionageReport|BattleReport $report): ?array
    {
        if (!$report->planet_galaxy || !$report->planet_system || !$report->planet_position) {
            return null;
        }
        return ['galaxy' => (int)$report->planet_galaxy, 'system' => (int)$report->planet_system,
            'position' => (int)$report->planet_position, 'type' => (int)$report->planet_type];
    }

    private function number(mixed $value): int|float|null
    {
        return is_numeric($value) && is_finite((float)$value) ? $value + 0 : null;
    }

    private function scalar(mixed $value): string|int|float|bool|null
    {
        return is_scalar($value) ? $value : null;
    }

    private function values(string $title, array $values): array
    {
        return ['title' => $title, 'values' => array_map(fn ($label, $value) => ['label' => $label, 'value' => $this->scalar($value)], array_keys($values), array_values($values))];
    }

    private function resources(string $title, mixed $data, string $prefix = ''): array
    {
        $data = is_array($data) ? $data : [];
        $values = [];
        foreach (['metal', 'crystal', 'deuterium'] as $key) {
            $values[__('nc.' . $key)] = $this->number($data[$prefix . $key] ?? null);
        }
        if (array_key_exists('energy', $data) && $prefix === '') {
            $values[__('nc.energy')] = $this->number($data['energy']);
        }
        return $this->values($title, $values);
    }

    private function units(string $title, mixed $data, mixed $lost = null, string $quantity = 'quantity', mixed $roundLost = null): array
    {
        if (!is_array($data)) {
            return ['title' => $title, 'missing' => true];
        }
        $rows = [];
        $keys = array_unique(array_merge(array_keys($data), is_array($lost) ? array_keys($lost) : [], is_array($roundLost) ? array_keys($roundLost) : []));
        foreach ($keys as $key) {
            $row = [$this->titles[$key] ?? (string)$key, $this->number($data[$key] ?? 0)];
            if (is_array($lost)) $row[] = $this->number($lost[$key] ?? 0);
            if (is_array($roundLost)) $row[] = $this->number($roundLost[$key] ?? 0);
            $rows[] = $row;
        }
        return ['title' => $title, 'columns' => array_merge([__('nc.reportObject'), __('nc.' . $quantity)], is_array($lost) ? [__('nc.reportLosses')] : [], is_array($roundLost) ? [__('nc.reportRoundLosses')] : []), 'rows' => $rows];
    }

    private function briefTotal(string $label, mixed $data, ?array $keys = null): array
    {
        // 返回基础数量，由前端求和；旧报告缺少字段时保留未知，不补成零。
        $parts = !is_array($data) ? [null] : array_map(fn ($value) => $this->number($value),
            $keys === null ? array_values($data) : array_map(fn ($key) => $data[$key] ?? null, $keys));
        return ['label' => $label, 'value' => null, 'parts' => $parts];
    }

    public function espionageBrief(EspionageReport $report): array
    {
        $info = is_array($report->player_info) ? $report->player_info : [];
        $class = isset($info['player_class']) ? ((int)$info['player_class'] === 0 ? __('t_ingame.layout.class_none') : CharacterClass::tryFrom((int)$info['player_class'])?->getName()) : null;
        $resources = $this->resources('', $report->resources)['values'];
        // 原版简报仅列三种可运输资源，完整详情保留能量等字段。
        $resources = array_slice($resources, 0, 3);
        $resources[] = $this->briefTotal(__('nc.resources'), $report->resources, ['metal', 'crystal', 'deuterium']);
        return [
            $this->values('', [__('nc.reportPlayer') => $info['player_name'] ?? null, __('nc.characterclass') => $class])['values'],
            $resources,
            $this->values('', [__('nc.reportCounter') => $report->counter_espionage_chance === null ? null : $report->counter_espionage_chance . '%'])['values'],
        ];
    }

    public function battleBrief(BattleReport $report, array $names): array
    {
        $side = function (mixed $data, string $label) use ($names): array {
            $data = is_array($data) ? $data : [];
            $name = $this->scalar($data['player_name'] ?? ($data['fleets'][0]['player_name'] ?? ($names[$data['player_id'] ?? 0] ?? null)));
            return ['label' => __('nc.' . $label) . ($name === null ? '' : ' (' . $name . ')') . ' · ' . __('nc.reportLosses'),
                'value' => $this->number($data['resource_loss'] ?? null)];
        };
        $attacker = [
            $side($report->attacker, 'reportAttacker'),
            $this->briefTotal(__('nc.reportLoot'), $report->loot, ['metal', 'crystal', 'deuterium']),
            ['label' => __('nc.reportLootRatio'), 'value' => isset($report->loot['percentage']) ? $report->loot['percentage'] . '%' : null],
            $this->briefTotal(__('nc.fleetDebris'), $report->debris, ['metal', 'crystal', 'deuterium']),
        ];
        $defender = [$side($report->defender, 'reportDefender'), $this->briefTotal(__('nc.reportRepaired'), $report->repaired_defenses)];
        if (isset($report->general['moon_existed']) && !$report->general['moon_existed']) {
            $defender[] = ['label' => __('nc.reportMoonChance'), 'value' => isset($report->general['moon_chance']) ? $report->general['moon_chance'] . '%' : null];
        }
        return [$attacker, $defender];
    }

    public function espionage(EspionageReport $report): array
    {
        $info = $report->player_info ?? [];
        $class = array_key_exists('player_class', $info) ? ((int)$info['player_class'] === 0 ? __('t_ingame.layout.class_none') : CharacterClass::tryFrom((int)$info['player_class'])?->getName()) : null;
        $sections = [
            $this->values(__('nc.reportTarget'), [__('nc.reportPlayer') => $info['player_name'] ?? null, __('nc.characterclass') => $class,
                __('nc.reportCounter') => $report->counter_espionage_chance === null ? null : $report->counter_espionage_chance . '%']),
            $this->resources(__('nc.resources'), $report->resources),
            $this->resources(__('nc.fleetDebris'), $report->debris),
            $this->units(__('nc.fleetShips'), $report->ships),
            $this->units(__('nc.defense'), $report->defense),
            $this->units(__('nc.buildings'), $report->buildings, null, 'level'),
            $this->units(__('nc.research'), $report->research, null, 'level'),
        ];
        return ['kind' => 'espionage', 'target' => self::target($report), 'tabs' => [['id' => 'summary', 'title' => __('nc.reportSummary'), 'sections' => $sections]]];
    }

    public function missile(array $params, bool $attacking): array
    {
        $stats = [];
        foreach (['origin_planet_name' => 'fleetFrom', 'origin_planet_coords' => 'messageOriginCoordinates', 'target_planet_name' => 'fleetTo', 'target_coords' => 'messageTargetCoordinates', 'planet_name' => 'planet', 'planet_coords' => 'messageTargetCoordinates', 'attacker_name' => 'reportAttacker', 'missiles_sent' => 'reportMissilesSent', 'missiles_incoming' => 'reportMissilesIncoming', 'missiles_intercepted' => 'reportMissilesIntercepted', 'missiles_hit' => 'reportMissilesHit', 'defenses_destroyed' => 'reportDefensesDestroyed'] as $key => $label) {
            if (array_key_exists($key, $params)) $stats[__('nc.' . $label)] = $this->scalar($params[$key]);
        }
        $raw = $params['defenses_data'] ?? null;
        $defenses = is_string($raw) ? json_decode($raw, true) : $raw;
        $section = ['title' => __('nc.defense'), 'missing' => !is_array($defenses)];
        if (is_array($defenses)) {
            $section = ['title' => __('nc.defense'), 'columns' => [__('nc.reportObject'), __('nc.reportRemaining'), __('nc.reportLosses')], 'rows' => []];
            foreach ($defenses as $entry) {
                if (is_array($entry)) $section['rows'][] = [$this->scalar($entry['name'] ?? null), $this->number($entry['after'] ?? null), $this->number($entry['destroyed'] ?? null)];
            }
        }
        $coordinates = $params[$attacking ? 'target_coords' : 'planet_coords'] ?? '';
        $target = null;
        if (is_string($coordinates) && preg_match('/^\[?(\d+):(\d+):(\d+)\]?$/', $coordinates, $match)) {
            $target = ['galaxy' => (int)$match[1], 'system' => (int)$match[2], 'position' => (int)$match[3], 'type' => (int)($params['target_type'] ?? 0)];
        }
        return ['kind' => 'missile', 'target' => $target, 'tabs' => [['id' => 'summary', 'title' => __('nc.reportSummary'), 'sections' => [$this->values(__('nc.reportResult'), $stats), $section]]]];
    }

    private function side(string $title, mixed $side): array
    {
        if (!is_array($side)) return [['title' => $title, 'missing' => true]];
        $name = $side['player_name'] ?? ($side['fleets'][0]['player_name'] ?? null);
        $sections = [$this->values($title, [__('nc.reportPlayer') => $name, __('nc.characterclass') => $side['character_class'] ?? null,
            $this->titles['weapon_technology'] ?? __('nc.reportWeapons') => $this->number($side['weapon_technology'] ?? null),
            $this->titles['shielding_technology'] ?? __('nc.reportShields') => $this->number($side['shielding_technology'] ?? null),
            $this->titles['armor_technology'] ?? __('nc.reportArmor') => $this->number($side['armor_technology'] ?? null)]),
            $this->units($title . ' · ' . __('nc.reportInitial'), $side['units'] ?? null)];
        foreach ($side['fleets'] ?? [] as $index => $fleet) {
            if (!is_array($fleet)) continue;
            $sections[] = $this->units($title . ' #' . ($index + 1) . ' · ' . ($fleet['player_name'] ?? __('nc.reportUnknown')) . ' [' . ($fleet['coords'] ?? '—') . ']', $fleet['units'] ?? null, $fleet['lost'] ?? null);
        }
        return $sections;
    }

    public function battle(BattleReport $report, int $viewer): array
    {
        $attacker = $report->attacker ?? [];
        $defender = $report->defender ?? [];
        // 新记录优先使用参战快照名称；老记录仅回退玩家名称，不读取当前兵力或科技。
        $names = User::whereIn('id', array_filter([$attacker['player_id'] ?? null, $defender['player_id'] ?? null]))->pluck('username', 'id');
        if (!isset($attacker['player_name']) && !isset($attacker['fleets'][0]['player_name'])) $attacker['player_name'] = $names->get($attacker['player_id'] ?? 0);
        if (!isset($defender['player_name']) && !isset($defender['fleets'][0]['player_name'])) $defender['player_name'] = $names->get($defender['player_id'] ?? 0);
        $general = $report->general ?? [];
        $rounds = $report->rounds;
        $winner = null;
        if ($rounds === []) $winner = __('nc.reportAttacker');
        elseif (is_array($rounds) && $rounds) {
            $last = $rounds[array_key_last($rounds)];
            if (is_array($last['attacker_ships'] ?? null) && is_array($last['defender_ships'] ?? null)) {
                $a = array_sum($last['attacker_ships']); $d = array_sum($last['defender_ships']);
                $winner = $a > 0 ? ($d > 0 ? __('nc.reportDraw') : __('nc.reportAttacker')) : __('nc.reportDefender');
            }
        }
        $summary = [
            $this->values(__('nc.reportResult'), [__('nc.reportWinner') => $winner,
                __('nc.reportAttacker') . ' · ' . __('nc.reportLosses') => $this->number($attacker['resource_loss'] ?? null),
                __('nc.reportDefender') . ' · ' . __('nc.reportLosses') => $this->number($defender['resource_loss'] ?? null),
                __('nc.reportLootRatio') => isset($report->loot['percentage']) ? $report->loot['percentage'] . '%' : null]),
            $this->resources(__('nc.reportLoot'), $report->loot), $this->resources(__('nc.fleetDebris'), $report->debris),
        ];
        if (is_array($report->debris)) {
            foreach (['collected_' => 'reportCollected', 'attacker_collected_' => 'reportAttackerCollected', 'defender_collected_' => 'reportDefenderCollected'] as $prefix => $label) {
                if (array_key_exists($prefix . 'metal', $report->debris)) $summary[] = $this->resources(__('nc.' . $label), $report->debris, $prefix);
            }
        }
        $summary[] = $this->units(__('nc.reportRepaired'), $report->repaired_defenses);
        // 与原版相同，残骸场明细只显示收件人所属一方，不能透出另一方可修复舰船。
        $viewerAttacker = $viewer === (int)($attacker['player_id'] ?? 0);
        $wreck = $viewerAttacker ? ($general['attacker_wreckage'] ?? null) : $report->wreckage;
        if (is_array($wreck)) $summary[] = $this->units(__('nc.reportWreckage'), $wreck);
        $facts = [];
        foreach (['moon_existed' => 'reportMoonExisted', 'moon_chance' => 'reportMoonChance', 'moon_created' => 'reportMoonCreated', 'hamill_manoeuvre_triggered' => 'reportManoeuvre', 'expedition_battle' => 'reportExpeditionBattle'] as $key => $label) {
            if (array_key_exists($key, $general)) $facts[__('nc.' . $label)] = $key === 'moon_chance' ? $general[$key] . '%' : $general[$key];
        }
        if ($facts) $summary[] = $this->values(__('nc.reportEvents'), $facts);
        $retreat = $general['tactical_retreat'] ?? null;
        if (is_array($retreat)) {
            $facts = [];
            foreach (['ratio' => 'reportRetreatRatio', 'attacker_points' => 'reportAttackerPoints', 'defender_points' => 'reportDefenderPoints', 'defender_fled' => 'reportDefenderFled', 'attacker_also_retreated' => 'reportAttackerFled', 'deuterium_cost' => 'fleetFuel'] as $key => $label) {
                if (array_key_exists($key, $retreat)) $facts[__('nc.' . $label)] = $retreat[$key];
            }
            $summary[] = $this->values(__('nc.reportRetreat'), $facts);
        }
        $roundSections = [];
        if ($rounds === null) $roundSections[] = ['title' => __('nc.reportRounds'), 'missing' => true];
        foreach ($rounds ?? [] as $index => $round) {
            if (!is_array($round)) { $roundSections[] = ['title' => __('nc.reportRound') . ' ' . ($index + 1), 'missing' => true]; continue; }
            $stats = [];
            foreach (['attacker' => 'reportAttacker', 'defender' => 'reportDefender'] as $side => $label) {
                foreach (['hits_' => 'reportHits', 'full_strength_' => 'reportStrength', 'absorbed_damage_' => 'reportAbsorbed'] as $key => $metric) {
                    $stats[__('nc.' . $label) . ' · ' . __('nc.' . $metric)] = $this->number($round[$key . $side] ?? null);
                }
            }
            $roundSections[] = $this->values(__('nc.reportRound') . ' ' . ($index + 1), $stats);
            foreach (['attacker' => 'reportAttacker', 'defender' => 'reportDefender'] as $side => $label) {
                $roundSections[] = $this->units(__('nc.' . $label), $round[$side . '_ships'] ?? null, $round[$side . '_losses'] ?? null, 'reportRemaining', $round[$side . '_losses_in_this_round'] ?? null);
            }
        }
        return ['kind' => 'battle', 'target' => self::target($report), 'tabs' => [
            ['id' => 'summary', 'title' => __('nc.reportSummary'), 'sections' => $summary],
            ['id' => 'fleets', 'title' => __('nc.reportParticipants'), 'sections' => array_merge($this->side(__('nc.reportAttacker'), $attacker), $this->side(__('nc.reportDefender'), $defender))],
            ['id' => 'rounds', 'title' => __('nc.reportRounds'), 'sections' => $roundSections],
        ]];
    }
}
