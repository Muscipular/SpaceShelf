<?php

return [
    'wreck_field' => '残骸场',
    'wreck_field_formed' => '在座标 {coordinates} 形成了残骸场',
    'wreck_field_expired' => '残骸场已到期',
    'wreck_field_burned' => '残骸场已烧毁',

    'formation_conditions' => '当至少损失 {min_resources} 资源且至少 {min_percentage}% 的防守舰队被摧毁时，就会形成残骸场。',
    'resources_lost' => '损失资源：{amount}',
    'fleet_percentage' => '舰队摧毁：{percentage}%',

    'repair_time' => '修复时间',
    'repair_progress' => '修复进度',
    'repair_completed' => '修复完成',
    'repairs_underway' => '修复进行中',
    'repair_duration_min' => '最短修复时间：{minutes} 分钟',
    'repair_duration_max' => '最长修复时间：{hours} 小时',
    'repair_speed_bonus' => '宇宙港等级 {level} 提供 {bonus}% 修复速度加成',

    'ships_in_wreck_field' => '残骸场中的船只',
    'ship_type' => '船只类型',
    'quantity' => '数量',
    'repairable' => '可修复',
    'total_ships' => '船只总数：{count}',

    'start_repairs' => '开始修复',
    'complete_repairs' => '完成修复',
    'burn_wreck_field' => '烧毁残骸场',
    'cancel_repairs' => '取消修复',

    'repair_started' => '修复已开始。完成时间：{time}',
    'repairs_completed' => '所有修复已完成。船只准备部署。',
    'wreck_field_burned_success' => '残骸场已成功烧毁。',
    'cannot_repair' => '此残骸场无法修复。',
    'cannot_burn' => '修复进行中无法烧毁此残骸场。',

    'wreck_field_icon' => 'WF',
    'wreck_field_tooltip' => '残骸场（剩余 {time_remaining}）',
    'click_to_repair' => '点击前往宇宙港进行修复',
    'no_wreck_field' => '无残骸场',

    'space_dock_required' => '需要宇宙港等级 1 才能修复残骸场。',
    'space_dock_level' => '宇宙港等级：{level}',
    'upgrade_space_dock' => '升级宇宙港以修复更多船只',
    'repair_capacity_reached' => '已达最大修复容量。升级宇宙港以增加容量。',

    'wreck_field_section' => '残骸场信息',
    'ships_available_for_repair' => '可修复的船只：{count}',
    'wreck_field_resources' => '残骸场约有价值 {value} 资源的船只。',

    'settings_title' => '残骸场设置',
    'enabled_description' => '残骸场允许通过宇宙港建筑回收被摧毁的船只。当摧毁满足特定条件时，可以修复船只。',
    'percentage_setting' => '残骸场中的摧毁船只：',
    'min_resources_setting' => '残骸场的最低摧毁资源：',
    'min_fleet_percentage_setting' => '最低舰队摧毁百分比：',
    'lifetime_setting' => '残骸场持续时间（小时）：',
    'repair_max_time_setting' => '最长修复时间（小时）：',
    'repair_min_time_setting' => '最短修复时间（分钟）：',

    'error_no_wreck_field' => '在此位置未找到残骸场。',
    'error_not_owner' => '您不拥有此残骸场。',
    'error_already_repairing' => '修复正在进行中。',
    'error_no_ships' => '没有可修复的船只。',
    'error_space_dock_required' => '需要宇宙港等级 1 才能修复残骸场。',
    'error_cannot_collect_late_added' => '在进行修复期间添加的船只无法手动收集。您必须等待所有修复自动完成。',
    'warning_auto_return' => '修复后的船只将在修复完成后 {hours} 小时自动返回服役。',

    'time_remaining' => '剩余 {hours}小时 {minutes}分钟',
    'expires_soon' => '即将到期',
    'repair_time_remaining' => '修复完成：{time}',

    'status_active' => '启用',
    'status_repairing' => '修复中',
    'status_completed' => '已完成',
    'status_burned' => '已烧毁',
    'status_expired' => '已到期',

    'repairs_started' => '修复已成功开始',
    'all_ships_deployed' => '所有船只已重新投入服役',
    'no_ships_ready' => '没有船只准备好收集',
    'repairs_not_started' => '修复尚未开始',
];
