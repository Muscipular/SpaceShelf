<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;

class MerchantTradingService
{
    public const RESOURCES = ['metal', 'crystal', 'deuterium'];
    public const MAX = 9007199254740991;

    public function state(int $uid, string $kind, int $pid = 0): array
    {
        $row = DB::table('merchant_states')->where(['user_id' => $uid, 'kind' => $kind, 'body_id' => $pid])->first();
        $payload = $row ? ($row->payload === null ? null : json_decode($row->payload, true, flags: JSON_THROW_ON_ERROR))
            : cache()->get($kind === 'market' ? 'active_merchant_'.$uid : 'scrap_merchant_'.$pid);
        if ($kind === 'scrap' && $payload === null) $payload = ['offer_percentage' => 35, 'bargain_count' => 0];
        return ['revision' => (int)($row->revision ?? 0), 'payload' => $payload];
    }

    private function saveState(int $uid, string $kind, int $pid, array $old, ?array $payload): void
    {
        DB::table('merchant_states')->updateOrInsert(['user_id' => $uid, 'kind' => $kind, 'body_id' => $pid],
            ['revision' => $old['revision'] + 1, 'payload' => $payload === null ? null : json_encode($payload, JSON_THROW_ON_ERROR)]);
        // 保留旧缓存供部署前在途读请求使用；新代码只以存在的数据库状态为准，不再写缓存。
    }

    public function receipt(int $uid, string $requestId): ?array
    {
        $value = DB::table('merchant_actions')->where(['user_id' => $uid, 'request_id' => $requestId])->value('result');
        return $value === null ? null : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    public function body(PlayerService $player, int $pid, bool $write = false): PlanetService
    {
        abort_unless($player->planets->planetExistsAndOwnedByPlayer($pid), 404, __('nc.planetUnavailable'));
        $player->setRequestPlanetId($pid);
        $body = $player->planets->current();
        if ($write) $body->update();
        else $body->updateResources(false);
        return $body;
    }

    public function resources(PlanetService $body): array
    {
        $result = [];
        foreach (self::RESOURCES as $key) $result[$key] = [
            'amount' => (int)floor($body->{$key}()->get()), 'capacity' => (int)floor($body->{$key.'Storage'}()->get()),
            'free' => max(0, (int)floor($body->{$key.'Storage'}()->get() - $body->{$key}()->get())),
        ];
        return $result;
    }

    public function scrapItems(PlanetService $body): array
    {
        $result = [];
        foreach (['ships' => ObjectService::getShipObjects(), 'defense' => ObjectService::getDefenseObjects()] as $group => $objects) {
            foreach ($objects as $object) {
                $cost = [];
                foreach (self::RESOURCES as $key) $cost[$key] = (int)$object->price->resources->{$key}->get();
                $result[$object->id] = ['id' => $object->id, 'name' => $object->title, 'machine' => $object->machine_name,
                    'group' => $group, 'amount' => $body->getObjectAmount($object->machine_name), 'cost' => $cost];
            }
        }
        return $result;
    }

    public function quote(PlayerService $player, string $action, array $args): array
    {
        $plan = $this->plan($player, $action, $args);
        $expires = now()->timestamp + 90;
        return ['plan' => $plan, 'expiresAt' => $expires, 'token' => !empty($plan['adjusted']) ? null :
            Crypt::encryptString(json_encode(['uid' => $player->getId(), 'action' => $action, 'args' => $args,
                'plan' => $plan, 'expires' => $expires], JSON_THROW_ON_ERROR))];
    }

    private function plan(PlayerService $player, string $action, array $args, bool $write = false): array
    {
        $uid = $player->getId();
        $kind = str_starts_with($action, 'scrap-') ? 'scrap' : 'market';
        $pid = $kind === 'scrap' ? (int)($args['planet_id'] ?? 0) : 0;
        $state = $this->state($uid, $kind, $pid);
        $base = ['revision' => $state['revision'], 'fingerprint' => hash('sha256', json_encode($state['payload'], JSON_THROW_ON_ERROR))];
        $body = in_array($action, ['trade', 'scrap-bargain', 'scrap-trade'], true)
            ? $this->body($player, (int)($args['planet_id'] ?? 0), $write) : null;
        if ($action === 'call') {
            abort_unless(in_array($args['type'] ?? null, self::RESOURCES, true), 422, __('auction.invalid'));
            return $base + ['cost' => MerchantService::DARK_MATTER_COST, 'type' => $args['type'], 'replaces' => $state['payload'] !== null];
        }
        if ($action === 'dismiss') {
            abort_unless($state['payload'], 409, __('t_merchant.error.trade.no_active_merchant'));
            return $base;
        }
        if ($action === 'scrap-bargain') {
            abort_if($state['payload']['offer_percentage'] >= 75, 422, __('t_merchant.error.scrap.offer_at_maximum'));
            return $base + ['cost' => 2000 + (int)$state['payload']['bargain_count'] * 2000,
                'percent' => (int)$state['payload']['offer_percentage']];
        }
        if ($action === 'trade') return $base + $this->tradePlan($body, $state['payload'], $args);
        if ($action === 'scrap-trade') return $base + $this->scrapPlan($body, (int)$state['payload']['offer_percentage'], $args['items'] ?? []);
        abort(422, __('auction.invalid'));
    }

    private function quantity(mixed $value): int
    {
        abort_unless(is_int($value) || is_string($value), 422, __('auction.invalid'));
        abort_unless(preg_match('/\A[0-9]{1,16}\z/', (string)$value) && (int)$value <= self::MAX, 422, __('auction.invalid'));
        return (int)$value;
    }

    private function tradePlan(PlanetService $body, ?array $merchant, array $args): array
    {
        abort_unless($merchant && $merchant['type'] === ($args['give_resource'] ?? null), 409, __('t_merchant.error.trade.no_active_merchant'));
        $receive = $args['receive_resources'] ?? [];
        abort_unless(is_array($receive) && count($receive) > 0 && count($receive) <= 2, 422, __('auction.invalid'));
        $resources = $this->resources($body);
        $give = $merchant['type'];
        $budget = min($this->quantity($args['give_amount'] ?? 0), $resources[$give]['amount']);
        $giveRate = (int)(MerchantService::getBaseRate($give) * 100);
        $plan = [];
        // 固定资源顺序使预算分配不依赖客户端键顺序。
        foreach (self::RESOURCES as $key) {
            if (!array_key_exists($key, $receive)) continue;
            abort_unless(isset($merchant['trade_rates']['receive'][$key]), 422, __('auction.invalid'));
            $amount = min($this->quantity($receive[$key]), $resources[$key]['free']);
            if ($amount <= 0) continue;
            $rate = (int)round($merchant['trade_rates']['receive'][$key]['rate'] * 100);
            $cost = intdiv($amount * $giveRate + $rate - 1, $rate);
            $plan[$key] = ['receive' => $amount, 'give_cost' => $cost, 'rate' => $rate];
        }
        abort_if(array_diff(array_keys($receive), self::RESOURCES), 422, __('auction.invalid'));
        abort_unless($plan && $budget > 0, 422, __('t_merchant.error.trade.storage_full', ['resource' => __('t_merchant.'.$give)]));
        $total = array_sum(array_column($plan, 'give_cost'));
        if ($total > $budget) {
            foreach ($plan as &$row) {
                $row['receive'] = max(1, $this->scaled($row['receive'], $budget, $total));
                $row['give_cost'] = intdiv($row['receive'] * $giveRate + $row['rate'] - 1, $row['rate']);
            }
            unset($row);
            $total = array_sum(array_column($plan, 'give_cost'));
            while ($total > $budget && $plan) {
                $key = array_key_last($plan);$old = $plan[$key]['give_cost'];
                if (--$plan[$key]['receive'] <= 0) { unset($plan[$key]);$total -= $old;continue; }
                $plan[$key]['give_cost'] = intdiv($plan[$key]['receive'] * $giveRate + $plan[$key]['rate'] - 1, $plan[$key]['rate']);
                $total += $plan[$key]['give_cost'] - $old;
            }
        }
        abort_unless($plan, 422, __('nc.resourcesLow'));
        return ['given' => $total, 'give_resource' => $give,
            'received' => array_map(fn ($row) => $row['receive'], $plan)];
    }

    /** 整数计算数量乘预算比例，避免大整数相乘溢出或浮点丢失个位。 */
    private function scaled(int $amount, int $budget, int $total): int
    {
        $quotient = 0;$remainder = 0;
        foreach (str_split(decbin($amount)) as $bit) {
            $quotient *= 2;$remainder = $remainder * 2 + ($bit === '1' ? $budget : 0);
            $quotient += intdiv($remainder, $total);$remainder %= $total;
        }
        return $quotient;
    }

    public function scrapPlan(PlanetService $body, int $percent, array $input): array
    {
        $catalog = $this->scrapItems($body);
        $resources = $this->resources($body);
        $basis = array_fill_keys(self::RESOURCES, 0);$items = [];$warnings = [];
        ksort($input, SORT_NUMERIC);
        foreach ($input as $id => $value) {
            $amount = $this->quantity($value);
            if (!$amount) continue;
            abort_unless(isset($catalog[$id]), 422, __('auction.invalid'));
            $item = $catalog[$id];
            abort_if($amount > $item['amount'], 422, __('t_merchant.error.scrap.not_enough_item', ['item' => $item['name']]));
            foreach (self::RESOURCES as $key) {
                abort_if($item['cost'][$key] > 0 && $amount > intdiv(self::MAX - $basis[$key], $item['cost'][$key]), 422, __('auction.invalid'));
            }
            // 按最终总成本取整，用二分求能入仓的整数数量，避免单件取整造成少算。
            $low = 0;$high = $amount;
            while ($low < $high) {
                $mid = $low + intdiv($high - $low + 1, 2);$fits = true;
                foreach (self::RESOURCES as $key) {
                    if (intdiv(($basis[$key] + $item['cost'][$key] * $mid) * $percent, 100) > $resources[$key]['free']) $fits = false;
                }
                if ($fits) $low = $mid; else $high = $mid - 1;
            }
            $items[$id] = $low;
            if ($low !== $amount) $warnings[] = ['itemId' => $id, 'itemName' => $item['name'], 'requestedAmount' => $amount, 'adjustedAmount' => $low,
                'message' => __('t_merchant.error.scrap.storage_insufficient', ['item' => $item['name'], 'amount' => $low])];
            foreach (self::RESOURCES as $key) $basis[$key] += $item['cost'][$key] * $low;
        }
        abort_unless($items, 422, __('t_merchant.error.scrap.no_items_selected'));
        return ['items' => $items, 'percent' => $percent, 'returned' => array_map(fn ($sum) => intdiv($sum * $percent, 100), $basis),
            'adjusted' => count($warnings) > 0, 'warnings' => $warnings];
    }

    public function execute(int $uid, string $action, array $args, string $requestId, ?string $token = null): array
    {
        $hash = hash('sha256', json_encode([$action, $args, $token], JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($uid, $action, $args, $requestId, $token, $hash) {
            $user = User::whereKey($uid)->lockForUpdate()->firstOrFail();
            $prior = DB::table('merchant_actions')->where(['user_id' => $uid, 'request_id' => $requestId])->first();
            if ($prior) {
                abort_unless(hash_equals($prior->payload_hash, $hash), 409, __('nc.changed'));
                return json_decode($prior->result, true, flags: JSON_THROW_ON_ERROR);
            }
            $pid = (int)($args['planet_id'] ?? 0);
            if ($pid) Planet::whereKey($pid)->where('user_id', $uid)->where('destroyed', 0)->lockForUpdate()->firstOrFail();
            $player = new PlayerService($uid);
            $plan = $this->plan($player, $action, $args, true);
            if ($token !== null) {
                try { $quote = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR); }
                catch (\Throwable $error) { abort(409, __('nc.changed')); }
                abort_unless($quote['uid'] === $uid && $quote['action'] === $action && $quote['args'] === $args
                    && $quote['expires'] >= now()->timestamp && $quote['plan'] === $plan, 409, __('nc.changed'));
            }
            abort_if(!empty($plan['adjusted']), 409, __('nc.changed'));
            $kind = str_starts_with($action, 'scrap-') ? 'scrap' : 'market';
            $statePid = $kind === 'scrap' ? $pid : 0;
            $state = $this->state($uid, $kind, $statePid);
            $payload = $state['payload'];
            $result = ['success' => true, 'message' => __('nc.merchantDone')];
            if (isset($plan['cost'])) {
                abort_if($user->dark_matter < $plan['cost'], 422, __('import_export.low_dm'));
                app(DarkMatterService::class)->debit($user, $plan['cost'], $action === 'call' ? 'merchant_call' : 'scrap_bargain', 'Merchant '.$action);
                $result['cost'] = $plan['cost'];
            }
            if ($action === 'call') {
                $payload = ['type' => $args['type'], 'trade_rates' => MerchantService::generateTradeRates($args['type']), 'called_at' => now()->timestamp];
                $result['tradeRates'] = $payload['trade_rates'];
                $result['message'] = __('t_merchant.success.merchant_called');
            } elseif ($action === 'dismiss') {
                $payload = null;$result['message'] = __('t_merchant.success.merchant_dismissed');
            } elseif ($action === 'scrap-bargain') {
                $payload['offer_percentage'] = min(75, $payload['offer_percentage'] + random_int(5, 14));
                $payload['bargain_count']++;
                $result += ['newPercentage' => $payload['offer_percentage'], 'bargainCount' => $payload['bargain_count'],
                    'newCost' => 2000 + $payload['bargain_count'] * 2000, 'darkMatter' => $user->fresh()->dark_matter];
            } else {
                $body = $player->planets->getById($pid);
                if ($action === 'trade') {
                    $deduct = array_fill_keys(self::RESOURCES, 0);$deduct[$plan['give_resource']] = $plan['given'];
                    abort_unless($body->deductResourcesAtomic(new Resources(...array_values($deduct))), 422, __('nc.resourcesLow'));
                    $credit = array_replace(array_fill_keys(self::RESOURCES, 0), $plan['received']);
                    $result += ['given' => $plan['given'], 'received' => $plan['received']];
                    $result['message'] = __('t_merchant.success.trade_completed');$payload = null;
                } else {
                    $catalog = $this->scrapItems($body);
                    foreach ($plan['items'] as $id => $amount) if ($amount > 0) $body->removeUnit($catalog[$id]['machine'], $amount);
                    $credit = $plan['returned'];$result['returned'] = $credit;
                    $payload = ['offer_percentage' => 35, 'bargain_count' => 0];
                }
                $body->addResourcesAtomic(new Resources(...array_values($credit)));
            }
            $this->saveState($uid, $kind, $statePid, $state, $payload);
            DB::table('merchant_actions')->insert(['user_id' => $uid, 'request_id' => $requestId, 'action' => $action,
                'payload_hash' => $hash, 'result' => json_encode($result, JSON_THROW_ON_ERROR)]);
            return $result;
        }, 3);
    }

    public function expedition(PlayerService $player): array
    {
        return DB::transaction(function () use ($player) {
            $uid = $player->getId();User::whereKey($uid)->lockForUpdate()->firstOrFail();
            $state = $this->state($uid, 'market');$merchant = $state['payload'];$called = !$merchant;$improved = false;
            $type = $merchant['type'] ?? self::RESOURCES[random_int(0, 2)];
            $rates = MerchantService::generateTradeRates($type);
            if (!$merchant) $merchant = ['type' => $type, 'trade_rates' => $rates, 'called_at' => now()->timestamp];
            else foreach ($rates['receive'] as $key => $rate) {
                if ($rate['rate'] > $merchant['trade_rates']['receive'][$key]['rate']) {
                    $merchant['trade_rates']['receive'][$key] = $rate;$improved = true;
                }
            }
            if ($called || $improved) $this->saveState($uid, 'market', 0, $state, $merchant);
            return ['improved' => $improved, 'merchant_type' => $type, 'called_new' => $called];
        }, 3);
    }
}
