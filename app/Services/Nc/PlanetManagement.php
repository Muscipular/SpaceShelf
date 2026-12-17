<?php

namespace OGame\Services\Nc;

use OGame\Services\PlanetMoveService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;

class PlanetManagement
{
    public static function labels(): array
    {
        $labels = [];
        foreach ([
            'overview' => ['abandon_rename', 'abandon_rename_modal'],
            'buildings' => ['planet_move_warning'],
            'planet_move' => ['relocate', 'cancel_confirm', 'cooldown_title', 'blockers_title', 'resettle_title', 'cancel'],
            'galaxy' => ['relocate_action', 'relocate_question'],
            'planet_abandon' => ['rename_btn', 'new_moon_name', 'new_planet_name', 'tooltip_rules_title',
                'tooltip_rename_planet', 'tooltip_rename_moon', 'msg_invalid_planet_name', 'msg_invalid_moon_name',
                'abandon_home_planet', 'abandon_moon', 'abandon_colony', 'home_planet_warning', 'items_lost_moon',
                'items_lost_planet', 'confirm_password', 'confirm_btn', 'msg_yes', 'msg_no'],
        ] as $section => $keys) {
            foreach ($keys as $key) {
                $text = __("t_ingame.$section.$key");
                $labels[$key] = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", $text)), ENT_QUOTES, 'UTF-8');
            }
        }
        return $labels;
    }

    public static function snapshot(PlayerService $player): array
    {
        $body = $player->planets->current();
        $moves = app(PlanetMoveService::class);
        $settings = app(SettingsService::class);
        $moon = $body->isPlanet() ? $player->planets->getMoonByCoordinates($body->getPlanetCoordinates()) : null;
        $active = $body->isPlanet() ? $moves->getActiveMoveForPlanet($body) : null;
        $cost = (int)$settings->get('planet_relocation_cost', 240000);
        $duration = (int)$settings->get('planet_relocation_duration', 86400);
        $home = $body->getPlanetId() === $player->planets->first()?->getPlanetId();
        $move = $active ? [
            'id' => $active->id, 'target' => implode(':', [$active->target_galaxy, $active->target_system, $active->target_position]),
            'end' => $active->time_arrive,
        ] : null;
        $revision = hash('sha256', json_encode([
            $player->getId(), $body->getPlanetId(), $body->getPlanetName(), $body->getPlanetCoordinates()->asString(),
            $body->isMoon(), $home, $moon?->getPlanetId(), $moon?->getPlanetName(), $move, $cost, $duration,
        ], JSON_THROW_ON_ERROR));
        $cooldown = !$active && $body->isPlanet() ? $moves->getCooldownSecondsForPlanet($body) : 0;
        $blockers = $active ? $moves->blockers($body) : [];
        if ($active && $player->getUser()->dark_matter < $cost) $blockers[] = __('nc.officerInsufficient');
        return [
            'revision' => $revision, 'home' => $home, 'canAbandon' => $body->isMoon() || $player->planets->planetCount() > 1,
            'moonName' => $moon?->getPlanetName(), 'move' => $move, 'cost' => $cost, 'duration' => $duration,
            'cooldown' => PlanetMoveService::COOLDOWN, 'readyAt' => $cooldown ? time() + $cooldown : null, 'blockers' => $blockers,
        ];
    }
}
