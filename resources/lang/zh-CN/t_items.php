<?php

$labels = [
    'Researchers' => __('t_ingame.alliance.class_researchers', [], 'zh-CN'),
    'Traders' => __('t_ingame.alliance.class_traders', [], 'zh-CN'),
    'Warriors' => __('t_ingame.alliance.class_warriors', [], 'zh-CN'),
    'Discoverer' => __('Discoverer', [], 'zh-CN'),
    'Collector' => __('Collector', [], 'zh-CN'),
    'General' => __('General', [], 'zh-CN'),
    'Complete Resource Package' => '全资源包',
    'Crystal Package' => __('Crystal', [], 'zh-CN').'资源包',
    'Deuterium Package' => __('Deuterium', [], 'zh-CN').'资源包',
    'Metal Package' => __('Metal', [], 'zh-CN').'资源包',
];

$tiers = [
    'Bronze' => __('t_ingame.shop.tier_bronze', [], 'zh-CN'),
    'Silver' => __('t_ingame.shop.tier_silver', [], 'zh-CN'),
    'Gold' => __('t_ingame.shop.tier_gold', [], 'zh-CN'),
    'Platinum' => '铂金',
];

foreach ($tiers as $tier => $title) {
    foreach (['DETROID', 'KRAKEN', 'NEWTRON'] as $robot) {
        $name = $title.' '.__($robot, [], 'zh-CN');
        $labels[$robot.' '.$tier] = $name;
        if ($robot !== 'DETROID') {
            $labels[$robot.' '.$tier.' (Lifeforms)'] = $name.'（生命体）';
        }
    }

    foreach (['Crystal', 'Deuterium', 'Metal'] as $resource) {
        $labels[$tier.' '.$resource.' Booster'] = $title.' '.__('auction.booster', [
            'resource' => __($resource, [], 'zh-CN'),
        ], 'zh-CN');
    }

    $labels['Energy Booster '.$tier] = $title.' 能量增产器';
    $labels[$tier.' Expedition Slots'] = $title.' 远征栏位扩充';
    $labels[$tier.' Fleet Slots'] = $title.' 舰队栏位扩充';
    $labels[$tier.' Moon Fields'] = $title.' 月球土地扩充';
    $labels[$tier.' Planet Fields'] = $title.' 星球土地扩充';
    $labels[$tier.' M.O.O.N.S.'] = $title.' '.__('M.O.O.N.S.', [], 'zh-CN');
}

return ['editor' => $labels];
