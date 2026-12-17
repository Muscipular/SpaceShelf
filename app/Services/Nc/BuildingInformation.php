<?php

namespace OGame\Services\Nc;

use OGame\Enums\AllianceClass;
use OGame\GameObjects\Models\Fields\GameObjectProduction;
use OGame\Services\CharacterClassService;
use OGame\Services\PlayerService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;

class BuildingInformation
{
    /** 与 BuildingObjects 的公式对应；只下发数据，不下发可执行表达式。 */
    public static function definition(int $id): ?array
    {
        $formula = fn (float $coefficient, float $growth = 1.1) => ['coefficient' => $coefficient, 'growth' => $growth];
        $production = match ($id) {
            1 => ['metal' => $formula(30), 'energy' => $formula(-10)],
            2 => ['crystal' => $formula(20), 'energy' => $formula(-10)],
            3 => ['deuterium' => $formula(10) + ['temperature' => true], 'energy' => $formula(-20)],
            4 => ['energy' => $formula(20)],
            12 => ['deuterium' => $formula(-10), 'energy' => $formula(30, 1.05) + ['energyResearch' => true]],
            default => null,
        };
        if ($production !== null) {
            return ['production' => $production];
        }
        $resource = [22 => 'metal', 23 => 'crystal', 24 => 'deuterium'][$id] ?? null;
        return $resource ? ['storage' => ['resource' => $resource, 'base' => 5000, 'factor' => 2.5, 'exponent' => 20, 'divisor' => 33]] : null;
    }

    /** 当前修正快照。等级对比沿用原版技术信息页：保持当前产量设置，忽略缺电衰减。 */
    public static function context(PlayerService $player): array
    {
        $planet = $player->planets->current();
        $class = app(CharacterClassService::class);
        $user = $player->getUser();
        $maxCrawlers = ($planet->getObjectLevel('metal_mine') + $planet->getObjectLevel('crystal_mine')
            + $planet->getObjectLevel('deuterium_synthesizer')) * 8;
        $crawlerBonus = min($planet->getObjectAmount('crawler'), $maxCrawlers) * GameObjectProduction::CRAWLER_BASE_BONUS
            * ($planet->getBuildingPercent('crawler') / 10) * $class->getCrawlerBonusMultiplier($user);
        return [
            'percentages' => array_combine([1, 2, 3, 4, 12], array_map(
                fn ($id) => $planet->getBuildingPercent(ObjectService::getObjectById($id)->machine_name) / 10, [1, 2, 3, 4, 12],
            )),
            'economySpeed' => app(SettingsService::class)->economySpeed(),
            'temperature' => $planet->getPlanetTempAvg(),
            'energyResearch' => $player->getResearchLevel('energy_technology'),
            'plasma' => $player->getResearchLevel('plasma_technology'),
            'positionBonus' => $planet->getProductionForPositionBonuses($planet->getPlanetCoordinates()->position),
            'engineer' => $player->hasEngineer(), 'geologist' => $player->hasGeologist(),
            'staff' => $player->hasCommandingStaff(),
            'mineBonus' => $class->getMineProductionBonus($user),
            'energyBonus' => $class->getEnergyProductionBonus($user),
            'trader' => $planet->getAllianceClass() === AllianceClass::TRADER,
            'crawlerBonus' => $crawlerBonus,
            'itemPercent' => array_combine(['metal', 'crystal', 'deuterium'], array_map(
                fn ($resource) => $planet->itemProductionPercent($resource), ['metal', 'crystal', 'deuterium']
            )),
        ];
    }
}
