<?php

return [
    'space_dock' => [
        'name' => __('Space Dock', [], 'zh-CN'),
        'description' => '可在宇宙港中修复残骸。',
        'description_long' => '宇宙港提供修复在战斗中被摧毁并留下残骸的船只的可能性。修复时间最长为 12 小时，但至少需要 30 分钟才能让船只重新投入服役。

由于宇宙港在轨道上漂浮，因此不需要占用星球土地。',
        'requirements' => '需要造船厂等级 2',
        'field_consumption' => '不消耗星球土地（在轨道上漂浮）',

        'wreck_field_section' => '残骸场',
        'no_wreck_field' => '此位置无可用残骸场。',
        'wreck_field_info' => '存在可修复船只的残骸场。',
        'ships_available' => '可修复的船只：{count}',
        'repair_capacity' => '基于宇宙港等级 {level} 的修复容量',

        'start_repair' => '开始修复残骸场',
        'repair_in_progress' => '修复进行中',
        'repair_completed' => '修复完成',
        'deploy_ships' => '部署已修复的船只',
        'burn_wreck_field' => '烧毁残骸场',

        'repair_time' => '预计修复时间：{time}',
        'repair_progress' => '修复进度：{progress}%',
        'completion_time' => '完成时间：{time}',
        'auto_deploy_warning' => '修复完成后 {hours} 小时，船只将会自动部署（若未手动部署）。',

        'level_effects' => [
            'repair_speed' => '修复速度提升 {bonus}%',
            'capacity_increase' => '最大可修复船只数量增加',
        ],

        'status' => [
            'no_dock' => '需要宇宙港才能修复残骸场',
            'level_too_low' => '需要宇宙港等级 1 才能修复残骸场',
            'no_wreck_field' => '无可用残骸场',
            'repairing' => '正在修复残骸场',
            'ready_to_deploy' => '修复完成，船只准备部署',
        ],
    ],

    'actions' => [
        'build' => '建造',
        'upgrade' => '升级至等级 {level}',
        'downgrade' => '降级至等级 {level}',
        'demolish' => '拆除',
        'cancel' => '取消',
    ],

    'requirements' => [
        'met' => '已满足需求',
        'not_met' => '未满足需求',
        'research' => '研究：{requirement}',
        'building' => '建筑：{requirement} 等级 {level}',
    ],

    'cost' => [
        'metal' => '金属：{amount}',
        'crystal' => '晶体：{amount}',
        'deuterium' => '重氢：{amount}',
        'energy' => '能量：{amount}',
        'dark_matter' => '暗物质：{amount}',
        'total' => '总成本：{amount}',
    ],

    'construction_time' => '建造时间：{time}',
    'upgrade_time' => '升级时间：{time}',
];
