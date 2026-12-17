<?php

namespace OGame\Services\Nc;

use OGame\Models\FleetTemplate;
use OGame\Services\ObjectService;

class FleetTemplates
{
    public const LIMIT = 10;
    public const MAX_AMOUNT = 9007199254740991;

    public static function shipDictionary(): array
    {
        return array_values(array_map(fn ($ship) => [
            'id' => $ship->id, 'title' => $ship->title,
            'movable' => in_array($ship->machine_name, FleetState::SHIPS, true),
        ], ObjectService::getShipObjects()));
    }

    public static function version(FleetTemplate $template): string
    {
        return hash('sha256', json_encode([$template->id, $template->name, $template->ships], JSON_THROW_ON_ERROR));
    }

    public static function view(FleetTemplate $template): array
    {
        return ['id' => $template->id, 'name' => $template->name, 'ships' => $template->ships,
            'version' => self::version($template)];
    }

    public static function owned(int $user, int $id, string $version, bool $lock = false): FleetTemplate
    {
        $query = FleetTemplate::where('user_id', $user)->whereKey($id);
        if ($lock) {
            $query->lockForUpdate();
        }
        $template = $query->firstOrFail();
        abort_unless(hash_equals(self::version($template), $version), 409, __('nc.changed'));
        return $template;
    }

    public static function ships(array $ships): array
    {
        $allowed = array_column(array_filter(self::shipDictionary(), fn ($ship) => $ship['movable']), 'id');
        $result = [];
        $total = 0;
        foreach ($ships as $id => $amount) {
            // 旧模板中的零数量卫星不影响派遣；其它非法值必须显式修正，禁止截断或跳过。
            abort_unless((is_int($amount) || is_string($amount) && ctype_digit($amount))
                && $amount >= 0 && $amount <= self::MAX_AMOUNT, 422, __('nc.templateInvalid'));
            if ((int)$amount === 0) {
                continue;
            }
            abort_unless(ctype_digit((string)$id) && in_array((int)$id, $allowed, true), 422, __('nc.templateInvalid'));
            $result[(int)$id] = (int)$amount;
            $total += (int)$amount;
            abort_if($total > self::MAX_AMOUNT, 422, __('nc.templateInvalid'));
        }
        abort_unless($result, 422, __('nc.selectShips'));
        ksort($result);
        return $result;
    }
}
