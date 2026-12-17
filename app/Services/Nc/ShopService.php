<?php

namespace OGame\Services\Nc;

use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Models\User;
use OGame\Services\Auction\AuctionCatalog;
use OGame\Services\Auction\AuctionRobots;
use OGame\Services\DarkMatterService;

final class ShopService
{
    public const LIMIT = 99;
    private const VERSION = 1;

    public function snapshot(User $user): array
    {
        $held = DB::table('player_items')->where('user_id', $user->id)->where('item_version', self::VERSION)
            ->pluck('quantity', 'item_key');
        $items = [];
        foreach (AuctionRobots::items() as $row) {
            $key = $row['ref'];
            $items[] = AuctionCatalog::display($key, self::VERSION) + [
                'price' => $row['price'], 'owned' => (int)($held[$key] ?? 0),
                'description' => strip_tags(__('t_resources.'.$row['name_key'].'.description', ['duration' => __($row['duration'])])),
            ];
        }
        return ['items' => $items, 'balance' => (int)$user->dark_matter,
            'limit' => self::LIMIT, 'vacation' => (bool)$user->vacation_mode];
    }

    public function buy(int $uid, array $input): array
    {
        $key = $input['key'];
        $quantity = (int)$input['quantity'];
        $price = (int)$input['price'];
        $version = (int)$input['version'];
        $request = $input['request_id'];
        $hash = hash('sha256', json_encode(['shop', $key, $version, $price, $quantity], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($uid, $key, $quantity, $price, $version, $request, $hash) {
            $user = User::whereKey($uid)->lockForUpdate()->firstOrFail();
            // 道具使用和购买共用请求号空间。重试时优先返回原收据，绝不再次扣款。
            $prior = DB::table('item_movements')->where(['user_id' => $uid, 'request_id' => $request])->lockForUpdate()->first();
            if ($prior) {
                abort_unless($prior->kind === 'shop' && hash_equals($prior->payload_hash, $hash), 409, __('nc.changed'));
                return json_decode($prior->result, true, flags: JSON_THROW_ON_ERROR);
            }
            abort_if($user->vacation_mode, 403, __('auction.vacation'));
            $product = array_column(AuctionRobots::items(), null, 'ref')[$key] ?? null;
            abort_unless($product && $version === self::VERSION && $price === $product['price']
                && $quantity >= 1 && $quantity <= self::LIMIT, 409, __('nc.changed'));
            $cost = $product['price'] * $quantity;
            abort_if($user->dark_matter < $cost, 422, __('Not enough Dark Matter'));
            $name = AuctionCatalog::display($key, $version)['name'];
            $tx = app(DarkMatterService::class)->debit($user, $cost, DarkMatterTransactionType::SHOP->value,
                __('nc.shop').' · '.$name.' × '.$quantity);
            $holding = ['user_id' => $uid, 'item_key' => $key, 'item_version' => $version];
            DB::table('player_items')->insertOrIgnore($holding + ['quantity' => 0]);
            abort_unless(DB::table('player_items')->where($holding)->increment('quantity', $quantity) === 1, 409, __('nc.changed'));
            $result = ['transaction' => $tx, 'cost' => $cost, 'quantity' => $quantity, 'key' => $key, 'price' => $price,
                'message' => __('auction.inventory').' · '.$name.' +'.$quantity.' · '.__('Dark Matter').' −'.$cost];
            DB::table('item_movements')->insert($holding + ['kind' => 'shop', 'quantity_delta' => $quantity,
                'request_id' => $request, 'payload_hash' => $hash, 'result' => json_encode($result, JSON_THROW_ON_ERROR)]);
            return $result;
        }, 3);
    }
}
