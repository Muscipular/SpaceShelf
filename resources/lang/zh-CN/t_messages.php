<?php

return [
    'welcome_message' => [
        'from' => 'SpaceShelf',
        'subject' => '欢迎来到 SpaceShelf！',
        'body' => '皇帝 :player，您好！

恭喜您开始了辉煌的职业生涯。我将在此引导您完成最初的几个步骤。

在左侧，您可以看到允许您监督和管理您的银河帝国的选单。

您已经看到了总览。资源和设施允许您建造建筑物来帮助您扩张帝国。首先建造一个太阳能发电厂来为您的矿井收集能量。

然后扩建您的金属矿和晶体矿以生产重要资源。或者，您也可以自行四处看看。我相信您很快就会感到得心应手。

您可以在这里找到更多帮助、提示和策略：

Discord 聊天：Discord 服务器
论坛：SpaceShelf 论坛
支持：游戏支持

您只能在论坛中找到当前公告和游戏变更。

现在您已为未来做好准备。祝您好运！

此消息将在 7 天后删除。',
    ],

    'return_of_fleet_with_resources' => [
        'from' => '舰队指挥部',
        'subject' => '舰队返回',
        'body' => '您的舰队正在从 :from 返回 :to，并运送了货物：

金属：:metal
晶体：:crystal
重氢：:deuterium',
    ],

    'return_of_fleet' => [
        'from' => '舰队指挥部',
        'subject' => '舰队返回',
        'body' => '您的舰队正在从 :from 返回 :to。

舰队没有运送货物。',
    ],

    'fleet_deployment_with_resources' => [
        'from' => '舰队指挥部',
        'subject' => '舰队返回',
        'body' => '您的一支来自 :from 的舰队已到达 :to 并运送了货物：

金属：:metal
晶体：:crystal
重氢：:deuterium',
    ],

    'fleet_deployment' => [
        'from' => '舰队指挥部',
        'subject' => '舰队返回',
        'body' => '您的一支来自 :from 的舰队已到达 :to。舰队没有运送货物。',
    ],

    'transport_arrived' => [
        'from' => '舰队指挥部',
        'subject' => '到达星球',
        'body' => '您来自 :from 的舰队到达 :to 并运送了货物：
金属：:metal 晶体：:crystal 重氢：:deuterium',
    ],

    'transport_received' => [
        'from' => '舰队指挥部',
        'subject' => '来袭舰队',
        'body' => '一支来自 :from 的来袭舰队已到达您的星球 :to 并运送了货物：
金属：:metal 晶体：:crystal 重氢：:deuterium',
    ],

    'acs_defend_arrival_host' => [
        'from' => '太空监控',
        'subject' => '舰队正在停靠',
        'body' => '一支舰队已到达 :to。',
    ],

    'acs_defend_arrival_sender' => [
        'from' => '舰队指挥部',
        'subject' => '舰队正在停靠',
        'body' => '一支舰队已到达 :to。',
    ],

    'colony_established' => [
        'from' => '舰队指挥部',
        'subject' => '殖民报告',
        'body' => '舰队已到达指定座标 :coordinates，在那里发现了一个新星球，并立即开始开发。',
    ],

    'colony_establish_fail_astrophysics' => [
        'from' => '殖民者',
        'subject' => '殖民报告',
        'body' => '舰队已到达指定座标 :coordinates，并确认该星球适合殖民。然而在开始开发后不久，殖民者意识到他们的天体物理学知识不足以完成新星球的殖民。',
    ],

    'espionage_report' => [
        'from' => '舰队指挥部',
        'subject' => '来自 :planet 的间谍报告',
    ],

    'espionage_detected' => [
        'from' => '舰队指挥部',
        'subject' => '来自星球 :planet 的间谍报告',
        'body' => '在您的星球附近发现了一支来自星球 :planet（:attacker_name）的外国舰队
:defender
反间谍机率：:chance%',
    ],

    'battle_report' => [
        'from' => '舰队指挥部',
        'subject' => '战斗报告 :planet',
    ],

    'fleet_lost_contact' => [
        'from' => '舰队指挥部',
        'subject' => '与攻击舰队的联系已中断。:coordinates',
        'body' => '（这意味着它在第一回合被摧毁了。）',
    ],

    'debris_field_harvest' => [
        'from' => __('Fleet', [], 'zh-CN'),
        'subject' => '来自 :coordinates DF 的收获报告',
        'body' => '您的 :ship_name（:ship_amount 艘船）总存储容量为 :storage_capacity。在目标 :to 太空中漂浮着 :metal 金属、:crystal 晶体和 :deuterium 重氢。您收获了 :harvested_metal 金属、:harvested_crystal 晶体和 :harvested_deuterium 重氢。',
    ],

    'expedition_resources_captured' => ':resource_type :resource_amount 已被捕获。',
    'expedition_dark_matter_captured' => '（:dark_matter_amount 暗物质）',
    'expedition_units_captured' => '以下船只现在是舰队的一部分：',

    'expedition_unexplored_statement' => '来自通讯官日志的记录：似乎宇宙的这一部分尚未被探索。',

    'expedition_failed' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '由于旗舰中央计算机故障，远征任务不得不中止。不幸的是，由于计算机故障，舰队空手而归。',
            '2' => '您的远征几乎陷入了中子星的引力场，需要一些时间才能脱离。因此消耗了大量重氢，远征舰队不得不无功而返。',
            '3' => '由于不明原因，远征跳跃完全失败。它几乎降落在一颗太阳的中心。幸运的是，它落在了一个已知系统中，但返回跳跃将花费比预期更长的时间。',
            '4' => '旗舰反应堆核心的故障几乎摧毁了整个远征舰队。幸运的是，技术人员非常能干，避免了最坏的情况。修理花费了相当长的时间，迫使远征队在未完成目标的情况下返回。',
            '5' => '一个由纯能量构成的生物登上了船，并使所有远征队员陷入了一种奇怪的恍惚状态，导致他们只能凝视着计算机萤幕上催眠般的图案。当大多数人最终从这种催眠般的状态中醒来时，远征任务因重氢严重不足而不得不中止。',
            '6' => '新的导航模组仍然有缺陷。远征跳跃不仅把他们带到了错误的方向，而且还用尽了所有的重氢燃料。幸运的是，舰队的跳跃使他们接近了出发星球的一个月球。有点失望的远征队现在没有动力返回。回程将比预期更长。',
            '7' => '您的远征队了解到了太空的广阔空虚。那里甚至没有一颗小行星、辐射或粒子可以使这次远征变得有趣。',
            '8' => '好吧，我们现在知道那些红色的 5 级异常不仅对船只的导航系统产生混乱影响，还会在船员中产生大量的幻觉。远征没有带回任何东西。',
            '9' => '您的远征队拍摄了一颗超新星的华丽照片。虽然没有从远征中获取任何新东西，但至少有很好的机会在下一期 OGame 杂志的「宇宙最佳图片」比赛中获胜。',
            '10' => '您的远征舰队跟随奇怪的信号一段时间。最后他们注意到这些信号是由一个古老的探测器发送的，这个探测器是在几代人之前发射的，旨在向外星物种致意。该探测器被保存下来，您家乡星球的一些博物馆已经表达了兴趣。',
            '11' => '尽管对这个星区进行了最初非常有希望的扫描，但我们不幸地空手而归。',
            '12' => '除了一些来自一个未知沼泽星球的古怪小宠物外，这次远征没有从旅程中带回任何激动人心的东西。',
            '13' => '远征的旗舰在没有任何警告的情况下跳入舰队时与一艘外国船只相撞。外国船只爆炸了，旗舰受损严重。在这种情况下远征无法继续，因此舰队将在进行必要的修理后开始返回。',
            '14' => '我们的远征队发现了一个在亿万年前被遗弃的奇怪殖民地。登陆后，我们的船员开始因一种外星病毒而发高烧。据了解，这种病毒消灭了该星球上的整个文明。我们的远征队正在回家治疗生病的船员。不幸的是，我们不得不中止任务，空手而归。',
            '15' => '在离开我们的家乡系统后不久，一种奇怪的计算机病毒攻击了导航系统。这导致远征舰队在原地打转。不用说，这次远征并不成功。',
        ],
    ],

    'expedition_gain_resources' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '在一个孤立的小行星上，我们发现了一些容易获取的资源场，并成功进行了收获。',
            '2' => '您的远征队发现了一颗小行星，从中收获了一些资源。',
            '3' => '您的远征队发现了一个古老的、满载货物但被遗弃的货运船队。部分资源被抢救了出来。',
            '4' => '您的远征舰队报告发现了一艘巨大的外星飞船残骸。他们无法从其技术中学习，但他们能够将飞船分解成主要部件，并从中制造出一些有用的资源。',
            '5' => '在一颗拥有自己大气层的小型月球上，您的远征队发现了一些巨大的原材料存储库。地面上的船员正试图装载并运送这批自然宝藏。',
            '6' => '一个未知星球周围的矿物带蕴含着无数的资源。远征船只正在返回，它们的货舱满载！',
            '7' => '远征队发现了一处古战场的飞船残骸，并回收了一些仍可利用的部件。',
            '8' => '我们遇到一支急需食物和药品的民用船队。他们用大量资源换走了补给。',
            '9' => '远征队发现一颗大气剧毒的放射性小行星。多次扫描确认这里资源丰富，我们派出无人机，尽可能多地采集了资源。',
        ],
    ],

    'expedition_gain_dark_matter' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '远征队跟随一些奇怪的信号来到一颗小行星。在小行星的核心中发现了少量的暗物质。小行星被带走，探险者们正试图提取暗物质。',
            '2' => '远征队成功捕获并存储了一些暗物质。',
            '3' => '我们在一艘小船的架子上遇到了一个奇怪的外星人，他给了我们一箱暗物质，以换取一些简单的数学计算。',
            '4' => '我们发现了一艘外星飞船的残骸。我们在货舱的架子上发现了一个装有一些暗物质的小容器！',
            '5' => '我们的远征队与一个特殊种族进行了第一次接触。看起来一个由纯能量构成的生物，自称 Legorian，飞过了远征船只，然后决定帮助我们这个欠发达的物种。一个装有暗物质的箱子在舰桥上物质化了！',
            '6' => '我们的远征队接管了一艘幽灵船，它运载着少量的暗物质。我们没有找到任何关于船上原始船员发生了什么的线索，但我们的技术人员成功抢救了暗物质。',
            '7' => '我们的远征队完成了一个独特的实验。他们成功地从一颗垂死的恒星中收获了暗物质。',
            '8' => '我们的远征队定位到一个生锈的太空站，它似乎已经在太空中不受控制地漂浮了很长时间。太空站本身完全没用，然而，我们发现反应堆中存储了一些暗物质。我们的技术人员正试图尽可能多地抢救。',
            '9' => '远征队观察到一个奇观：暗物质正在舰船护盾的储能装置内聚集。技术人员正趁这一现象持续时尽力收集。',
            '10' => '超空间突然发生扭曲，远征队借机收集了大量暗物质！',
        ],
    ],

    'expedition_gain_ships' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '我们的远征队发现了一个在一系列战争中几乎被摧毁的星球。轨道上有不同的船只在漂浮。技术人员正试图修复其中的一些。也许我们也会获得关于这里发生了什么的信息。',
            '2' => '我们发现了一个废弃的海盗站。机库里有一些旧船只。我们的技术人员正在确认其中是否还有一些有用。',
            '3' => '您的远征队偶然发现了一个在亿万年前被遗弃的殖民地的造船厂。在造船厂的机库中，他们发现了一些可以打捞的船只。技术人员正试图让其中一些重新飞翔。',
            '4' => '我们发现了先前远征队的残骸！我们的技术人员将尝试让一些船只重新工作。',
            '5' => '我们的远征队偶然发现了一个古老的自动造船厂。一些船只仍在生产阶段，我们的技术人员目前正试图重新启动造船厂的能量产生器。',
            '6' => '我们发现了一支舰队的残骸。技术人员直接前往几乎完好的船只，试图让它们重新工作。',
            '7' => '我们发现了一个已灭绝文明的星球。我们可以看到一个巨大的完好太空站在轨道上。您的一些技术人员和飞行员前往地表寻找一些仍可使用的船只。',
            '8' => '我们发现了一片巨大的飞船墓地。随队的技术人员成功修复了其中几艘飞船。',
        ],
    ],

    'expedition_gain_item' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '一支逃跑的舰队留下了一件物品，目的是分散我们的注意力以帮助他们逃脱。',
        ],
    ],

    'expedition_failed_and_speedup' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '您的远征队在探索的星区没有报告任何异常。但是舰队在返回时遇到了太阳风。这导致回程加速。您的远征队提前返回家园。',
            '2' => '新任大胆的指挥官成功穿越了一个不稳定的虫洞以缩短回程！然而，远征本身并没有带来任何新东西。',
            '3' => '引擎能量线圈的意外回授加速了远征队的返回，它比预期更早返回家园。初步报告显示他们没有什么激动人心的事情可报告。',
        ],
    ],

    'expedition_failed_and_delay' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '您的远征队进入了充满粒子风暴的星区。这使能量储备过载，大多数船只的主系统崩溃。您的机械师能够避免最坏的情况，但远征队将严重延迟返回。',
            '2' => '您的导航员在计算中犯了一个严重错误，导致远征跳跃计算错误。舰队不仅完全错过了目标，而且回程将花费比原计划多得多的时间。',
            '3' => '一颗红巨星的太阳风破坏了远征队的跳跃，计算返回跳跃将花费相当多的时间。那个星区的恒星之间除了空虚的太空之外什么都没有。舰队将比预期更晚返回。',
        ],
    ],

    'expedition_battle' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '一些原始野蛮人用甚至不能被称为太空船的飞船攻击我们。如果情况变得严重，我们将被迫反击。',
            '2' => '我们需要与一些海盗战斗，幸运的是，只有少数几个。',
            '3' => '我们截获了一些来自醉酒海盗的无线电传输。看来我们很快就会受到攻击。',
            '4' => '我们的远征队遭到一组小型未知船只的攻击！',
            '5' => '一些非常绝望的太空海盗试图捕获我们的远征舰队。',
            '6' => '一些外形奇特的船只未经警告就攻击了远征舰队！',
            '7' => '您的远征舰队与一个未知物种进行了不友好的第一次接触。',
        ],
    ],

    'expedition_battle_pirates' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '一些原始野蛮人用甚至不能被称为太空船的飞船攻击我们。如果情况变得严重，我们将被迫反击。',
            '2' => '我们需要与一些海盗战斗，幸运的是，只有少数几个。',
            '3' => '我们截获了一些来自醉酒海盗的无线电传输。看来我们很快就会受到攻击。',
            '4' => '我们的远征队遭到一组太空海盗的攻击！',
            '5' => '一些非常绝望的太空海盗试图捕获我们的远征舰队。',
            '6' => '海盗未经警告就伏击了远征舰队！',
            '7' => '一支杂牌太空海盗舰队拦截了我们，要求进贡。',
        ],
    ],

    'expedition_battle_aliens' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '我们收到了来自未知船只的奇怪信号。结果发现它们是敌对的！',
            '2' => '一支外星巡逻队发现了我们的远征舰队并立即发起攻击！',
            '3' => '您的远征舰队与一个未知物种进行了不友好的第一次接触。',
            '4' => '一些外形奇特的船只未经警告就攻击了远征舰队！',
            '5' => '一支外星战舰舰队从超空间出现并与我们交战！',
            '6' => '我们遇到了一个技术先进的外星物种，它们并不和平。',
            '7' => '我们的感测器在外星飞船攻击之前检测到了未知的能量特徵！',
        ],
    ],

    'expedition_loss_of_fleet' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '主舰的核心熔毁导致连锁反应，在一场壮观的爆炸中摧毁了整个远征舰队。',
        ],
    ],

    'expedition_merchant_found' => [
        'from' => '舰队指挥部',
        'subject' => '远征结果',
        'body' => [
            '1' => '您的远征舰队与一个友好的外星种族建立了联系。他们宣布将派一名代表带着货物前往您的世界进行交易。',
            '2' => '一艘神秘的商船接近了您的远征队。该商人提出访问您的星球并提供特殊的贸易服务。',
            '3' => '远征队遇到了一个星际商人车队。其中一位商人已同意访问您的家乡世界以提供贸易机会。',
        ],
    ],

    'buddy_request_received' => [
        'from' => '好友系统',
        'subject' => '好友请求',
        'body' => '您收到了一个来自 :sender_name 的新好友请求。<span style="display:none;">:buddy_request_id</span>',
    ],

    'buddy_request_accepted' => [
        'from' => '好友系统',
        'subject' => '好友请求已接受',
        'body' => '玩家 :accepter_name 已将您加入好友清单。',
    ],

    'buddy_removed' => [
        'from' => '好友系统',
        'subject' => '您已从好友清单中被删除',
        'body' => '玩家 :remover_name 已将您从好友清单中移除。',
    ],

    'missile_attack_report' => [
        'from' => '舰队指挥部',
        'subject' => '对 :target_coords 的导弹攻击',
        'body' => '您来自 :origin_planet_name :origin_planet_coords (ID: :origin_planet_id) 的星际导弹已到达 :target_planet_name :target_coords (ID: :target_planet_id, 类型: :target_type) 的目标。

发射的导弹：:missiles_sent
拦截的导弹：:missiles_intercepted
命中的导弹：:missiles_hit

摧毁的防御：:defenses_destroyed',
    ],

    'missile_defense_report' => [
        'from' => '防御指挥部',
        'subject' => '对 :planet_coords 的导弹攻击',
        'body' => '您的星球 :planet_name 在 :planet_coords (ID: :planet_id) 遭到了来自 :attacker_name 的星际导弹攻击！

来袭导弹：:missiles_incoming
拦截的导弹：:missiles_intercepted
命中的导弹：:missiles_hit

摧毁的防御：:defenses_destroyed',
    ],

    'alliance_broadcast' => [
        'from' => ':sender_name',
        'subject' => '[:alliance_tag] 来自 :sender_name 的联盟广播',
        'body' => ':message',
    ],

    'alliance_application_received' => [
        'from' => '联盟管理',
        'subject' => '新的联盟申请',
        'body' => '玩家 :applicant_name 已申请加入您的联盟。

申请消息：
:application_message',
    ],

    'war_declared' => [
        'from' => '外交事务',
        'subject' => '宣战通知',
        'body' => ':declarer_name 已向 :target_name 宣战。

交战状态持续至 :war_end。在此之前，双方均可攻击对方。',
    ],
    'starter_aid' => [
        'from' => '系统消息',
        'subject' => '新手援助',
        'body' => ':text',
    ],
    'alliance_application_accepted' => [
        'from' => '联盟管理处',
        'subject' => '入盟申请已获批准',
        'body' => '你的申请已获批准。你现在是 :alliance_name [[:alliance_tag]] 的成员。',
    ],
    'alliance_application_rejected' => [
        'from' => '联盟管理处',
        'subject' => '入盟申请被拒绝',
        'body' => ':alliance_name [[:alliance_tag]] 拒绝了你的入盟申请。',
    ],
    'alliance_invite_received' => [
        'from' => '联盟管理处',
        'subject' => '联盟邀请',
        'body' => ':inviter_name 邀请你加入 :alliance_name。

请前往联盟页面接受或拒绝邀请。',
    ],
    'alliance_invite_responded' => [
        'from' => '联盟管理处',
        'subject' => '联盟邀请回执',
        'body' => ':player_name 对你的联盟邀请作出了回复（:response）。',
    ],
    'planet_relocation_success' => [
        'from' => '殖民地管理',
        'subject' => ':planet_name 的搬迁已成功',
        'body' => '星球 :planet_name 已成功从座标 [coordinates]:old_coordinates[/coordinates] 搬迁至 [coordinates]:new_coordinates[/coordinates]。',
    ],

    'fleet_union_invite' => [
        'from' => '舰队指挥部',
        'subject' => '联盟战斗邀请',
        'body' => ':sender_name 邀请您参与任务 :union_name，目标是 :target_player 位于 [:target_coords]，舰队已定时于 :arrival_time 到达。

注意：由于加入的舰队，到达时间可能会改变。每个新舰队最多可以延长此时间 30%，否则将不允许加入。

注意：所有参与者的总实力与防守者总实力的比较将决定这是否是一场光荣的战斗。',
    ],

    'Shipyard is being upgraded.' => '造船厂正在升级中。',
    'Nanite Factory is being upgraded.' => '奈米机器人工厂正在升级中。',

    'moon_destruction_success' => [
        'from' => '舰队指挥部',
        'subject' => '月球 :moon_name [:moon_coords] 已被摧毁！',
        'body' => '在摧毁机率为 :destruction_chance 且死星损失机率为 :loss_chance 的情况下，您的舰队已成功摧毁了 :moon_coords 的月球 :moon_name。',
    ],

    'moon_destruction_failure' => [
        'from' => '舰队指挥部',
        'subject' => '在 :moon_coords 的月球摧毁失败',
        'body' => '在摧毁机率为 :destruction_chance 且死星损失机率为 :loss_chance 的情况下，您的舰队未能摧毁 :moon_coords 的月球 :moon_name。舰队正在返回。',
    ],

    'moon_destruction_catastrophic' => [
        'from' => '舰队指挥部',
        'subject' => '在 :moon_coords 的月球摧毁中遭遇灾难性损失',
        'body' => '在摧毁机率为 :destruction_chance 且死星损失机率为 :loss_chance 的情况下，您的舰队未能摧毁 :moon_coords 的月球 :moon_name。此外，所有死星都在此尝试中损失了。没有残骸。',
    ],

    'moon_destruction_mission_failed' => [
        'from' => '舰队指挥部',
        'subject' => '在 :coordinates 的月球摧毁任务失败',
        'body' => '您的舰队已到达 :coordinates，但在目标位置未发现月球。舰队正在返回。',
    ],

    'moon_destruction_repelled' => [
        'from' => '太空监控',
        'subject' => '对月球 :moon_name [:moon_coords] 的摧毁企图已被击退',
        'body' => ':attacker_name 在摧毁机率为 :destruction_chance 且死星损失机率为 :loss_chance 的情况下攻击了您在 :moon_coords 的月球 :moon_name。您的月球在攻击中幸存！',
    ],

    'moon_destroyed' => [
        'from' => '太空监控',
        'subject' => '月球 :moon_name [:moon_coords] 已被摧毁！',
        'body' => '您在 :moon_coords 的月球 :moon_name 已被属于 :attacker_name 的死星舰队摧毁！',
    ],

    'wreck_field_repair_completed' => [
        'from' => '系统消息',
        'subject' => '修复完成',
        'body' => '您在星球 :planet 的修复请求已完成。
:ship_count 艘船已重新投入服役。',
    ],
];
