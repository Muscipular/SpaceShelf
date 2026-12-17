<?php

namespace OGame\Services\Nc;

use OGame\Services\ObjectService;
use OGame\Services\PlayerService;

class ProductionInformation
{
    public static function snapshot(PlayerService $player): array
    {
        $planet = $player->planets->current();
        $basic = ClientState::price($planet->getPlanetBasicIncome());
        $rows = []; $crawler = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $labels = [
            'planet_slot' => __('nc.productionPositionBonus'),
            'plasma_technology' => __('t_resources.plasma_technology.title'),
            'geologist' => __('t_ingame.resource_settings.geologist'),
            'engineer' => __('t_ingame.resource_settings.engineer'),
            'commanding_staff' => __('t_ingame.resource_settings.commanding_staff'),
            'character_class' => __('t_ingame.resource_settings.character_class'),
            'alliance_class' => __('nc.productionAllianceBonus'),
            'items' => __('t_ingame.resource_settings.items'),
        ];
        $parts = [];
        foreach (ObjectService::getGameObjectsWithProduction() as $object) {
            // 与生产结算相同，先取得不含缺电衰减的完整修正产量并按原顺序取整。
            $index = $planet->getObjectProductionIndex($object, 0, true);
            foreach ($labels as $key => $_) $parts[$object->id][$key] = ClientState::price($index->{$key});
            $values = ClientState::price($index->total);
            foreach ($values as $resource => &$value) $value = $resource === 'energy' ? floor($value) : ceil($value);
            unset($value);
            // 履带车加成独立列到其设置行，矿场中扣除该部分，避免展示时重复计数。
            foreach (['metal', 'crystal', 'deuterium'] as $resource) {
                $bonus = $index->crawler->{$resource}->get();
                $crawler[$resource] += $bonus;
                $values[$resource] -= $bonus;
            }
            if ($object->id === 1) $crawler['energy'] = $object->production->getCrawlerEnergyConsumption();
            $rows[$object->id] = $values;
        }
        $rows[217] = $crawler;
        // 聚变炉停机条件沿用 PlanetService，耗氘不随缺电因子缩减。
        if (isset($rows[12]) && $planet->deuterium()->get() == 0
            && abs($rows[12]['deuterium']) > $basic['deuterium'] + array_sum(array_column($rows, 'deuterium'))) {
            $rows[12]['energy'] = 0;
            foreach ($labels as $key => $_) $parts[12][$key]['energy'] = 0;
        }
        // 保留旧 rows 供已有标签页使用；新明细从项目中逐项扣除加成，取整余量留在基础项目。
        $baseRows = $rows; $bonuses = [];
        $zero = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        foreach ($labels as $key => $title) {
            $production = $zero; $fixed = $zero;
            foreach ($parts as $id => $values) {
                foreach ($zero as $resource => $_) {
                    $amount = $values[$key][$resource];
                    // 联盟修正也可能增加聚变耗氘；与矿场增产分开，防止合并后被缺电因子缩减。
                    if ($resource !== 'energy' && $amount < 0) $fixed[$resource] += $amount;
                    else $production[$resource] += $amount;
                    $baseRows[$id][$resource] -= $amount;
                }
            }
            $bonuses[$key] = ['key' => $key, 'title' => $title, 'production' => $production, 'fixed' => $fixed];
        }
        // 基础收入的位置加成同样拆出，但它不受缺电因子影响，与矿场加成分别传递。
        $baseIncome = $basic;
        $position = $planet->getProductionForPositionBonuses($planet->getPlanetCoordinates()->position);
        foreach (['metal', 'crystal', 'deuterium'] as $resource) {
            $baseIncome[$resource] = $basic[$resource] / $position[$resource];
            $bonuses['planet_slot']['fixed'][$resource] += $basic[$resource] - $baseIncome[$resource];
        }
        $maximum = ($planet->getObjectLevel('metal_mine') + $planet->getObjectLevel('crystal_mine') + $planet->getObjectLevel('deuterium_synthesizer')) * 8;
        return ['basic' => $basic, 'rows' => $rows, 'breakdown' => ['basic' => $baseIncome, 'rows' => $baseRows, 'bonuses' => array_values($bonuses)], 'factor' => $planet->getResourceProductionFactor() / 100,
            'energyProduction' => $planet->energyProduction()->get(), 'energyConsumption' => $planet->energyConsumption()->get(),
            'activeCrawlers' => min($planet->getObjectAmount('crawler'), $maximum), 'maxCrawlers' => $maximum];
    }
}
