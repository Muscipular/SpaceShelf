<?php

use OGame\GameObjects\Models\Fields\GameObjectProduction;

$objects = [
    'metal_mine' => [
        'title'            => __('Metal Mine', [], 'zh-CN'),
        'description'      => '开采:metal，为建筑、舰船和防御设施提供原料。升级可提高产量，也会增加能耗。',
        'description_long' => ':metal是建立帝国的基础资源。在更深处的矿井可以生产更多可用的:metal，用于建造建筑、船只、防御系统和研究。随着矿井钻探越深，需要更多能量以达到最大产量。由于:metal是所有资源中最丰富的，因此在交易中被认为价值最低。',
    ],

    'crystal_mine' => [
        'title'            => __('Crystal Mine', [], 'zh-CN'),
        'description'      => '开采:crystal，用于制造电子元件和特殊合金。矿井越深，产量越高。',
        'description_long' => ':crystal_mine供应主要用于生产电子电路和形成某些合金化合物的资源。开采:crystal消耗的能量是开采:metal的 1.5 倍，这使得:crystal更有价值。几乎所有船只和建筑都需要:crystal。然而，建造太空船所需的大多数:crystal非常稀有，且像:metal一样只能在一定深度找到。因此，在更深的地层建造矿井将增加:crystal产量。',
    ],

    'deuterium_synthesizer' => [
        'title'            => __('Deuterium Synthesizer', [], 'zh-CN'),
        'description'      => '从海水中分离:deuterium，为舰队航行、扫描和研究提供燃料。',
        'description_long' => ':deuterium是氢的一种稳定同位素。在殖民地的海洋中，平均每 6,500 个氢原子才有一个是:deuterium。合成器从海水中分离:deuterium，升级后每小时可以处理更多海水。舰队航行、:sensor_phalanx扫描和部分研究都需要消耗:deuterium。',
    ],

    'solar_plant' => [
        'title'            => __('Solar Plant', [], 'zh-CN'),
        'description'      => '将阳光转化为能量，为星球上的矿井和合成器供电。',
        'description_long' => '巨大的太阳能电池阵列用于为矿井和:deuterium_synthesizer发电。随着:solar_plant升级，覆盖星球的光伏电池表面积增加，从而通过星球的电网产生更高的能量输出。',
    ],

    'fusion_plant' => [
        'title'            => __('Fusion Reactor', [], 'zh-CN'),
        'description'      => '消耗:deuterium，持续为星球供能。提高:energy_technology等级可以增加发电量。',
        'description_long' => '在:fusion_plant中，氢原子核在巨大的温度和压力下融合成氦原子核，释放出巨大的能量。每消耗一克:deuterium，可以产生高达 41.32*10^-13 焦耳的能量；1 克即可产生 172 MWh 的能量。

更大的反应堆综合体消耗更多:deuterium，每小时可以产生更多能量。研究:energy_technology可以提高能量效果。

:fusion_plant的能量产量计算方式如下：
30 * [:fusion_plant等级] * (1.05 + [:energy_technology等级] * 0.01) ^ [:fusion_plant等级]',
    ],

    'metal_store' => [
        'title'            => __('Metal Storage', [], 'zh-CN'),
        'description'      => '储存矿井产出的:metal。扩建可提高星球的:metal储量上限。',
        'description_long' => '这个巨大的存储设施用于存储:metal_mine石。每次升级都会增加可存储的:metal_mine石量。如果存储空间已满，将不再开采:metal。

:metal_store可保护矿井日产量的一定百分比（最多 10%）。',
    ],

    'crystal_store' => [
        'title'            => __('Crystal Storage', [], 'zh-CN'),
        'description'      => '储存开采出的:crystal。仓库装满后，:crystal_mine会停止生产。',
        'description_long' => '未加工的:crystal将暂时存储在这些巨大的存储大厅中。每次升级都会增加可存储的:crystal量。如果:crystal存储空间已满，将不再开采:crystal。

:crystal_store可保护矿井日产量的一定百分比（最多 10%）。',
    ],

    'deuterium_store' => [
        'title'            => __('Deuterium Tank', [], 'zh-CN'),
        'description'      => '存放合成器提取的:deuterium。扩建储槽可以储备更多燃料。',
        'description_long' => ':deuterium_store用于存储新合成的:deuterium。一旦由合成器处理完成，就会被输送到此存储槽以供后续使用。每次升级存储槽，总存储容量都会增加。一旦达到容量，将不再合成:deuterium。

:deuterium_store可保护合成器日产量的一定百分比（最多 10%）。',
    ],

    'robot_factory' => [
        'title'            => __('Robotics Factory', [], 'zh-CN'),
        'description'      => '生产协助施工的机器人。工厂等级越高，星球上的建筑施工越快。',
        'description_long' => ':robot_factory的主要目标是生产最先进的建筑机器人。每次升级:robot_factory都会生产更快的机器人，用于减少建造建筑所需的时间。',
    ],

    'shipyard' => [
        'title'            => __('Shipyard', [], 'zh-CN'),
        'description'      => '建造舰船和星球防御设施。',
        'description_long' => '行星:shipyard负责建造太空船和防御机制。随着:shipyard升级，它可以以更高的速度生产更多种类的载具。如果星球上有:nano_factory，船只的建造速度将大幅提升。',
    ],

    'research_lab' => [
        'title'            => __('Research Lab', [], 'zh-CN'),
        'description'      => '开展科研并解锁新技术。升级实验室可进行更高阶的研究。',
        'description_long' => ':research_lab是任何帝国的重要组成部分，是发现新技术和改进旧技术的地方。随着:research_lab等级的提升，研究新技术的速度会增加，同时也会解锁更多新技术。为了尽快进行研究，研究科学家会立即被派往殖民地开始工作和开发。这样，关于新技术的知识就能轻松地在整个帝国中传播。',
    ],

    'alliance_depot' => [
        'title'            => __('Alliance Depot', [], 'zh-CN'),
        'description'      => '向在本星球轨道驻防的友方舰队补给燃料。',
        'description_long' => ':alliance_depot为轨道上协助防守的友好舰队提供燃料。:alliance_depot每升级一级，每小时可以将特殊需求的:deuterium发送给轨道上的舰队。',
    ],

    'missile_silo' => [
        'title'            => __('Missile Silo', [], 'zh-CN'),
        'description'      => '储存:anti_ballistic_missile和:interplanetary_missile。扩建发射井可容纳更多导弹。',
        'description_long' => ':missile_silo用于建造、存储和发射:interplanetary_missile和:anti_ballistic_missile。发射井每升一级，可以存储五枚:interplanetary_missile或十枚:anti_ballistic_missile。一枚:interplanetary_missile占用与两枚:anti_ballistic_missile相同的空间。同一发射井允许同时存储:interplanetary_missile和:anti_ballistic_missile。',
    ],

    'nano_factory' => [
        'title'            => __('Nanite Factory', [], 'zh-CN'),
        'description'      => '让微型机器人参与生产，缩短建筑、舰船和防御设施的建造时间。',
        'description_long' => '纳米机械，也称为纳米机器人，是一种机械或机电设备，其尺寸以纳米（百万分之一毫米，或 10^-9 米）为单位测量。纳米机械的微观尺寸转化为更高的运作速度。这座工厂生产的纳米机器人是机器人技术的终极演化。一旦建成，每次升级都会显着减少建筑、船只和防御结构的生产时间。',
    ],

    'terraformer' => [
        'title'            => __('Terraformer', [], 'zh-CN'),
        'description'      => '开辟新的建设空间，让星球容纳更多建筑。',
        'description_long' => '随着星球上的建筑越来越多，殖民地的生存空间也变得越来越有限。传统的方法如高层建筑和地下建筑已逐渐不足。一小群高能物理学家和纳米工程师最终找到了解决方案：地形改造。
利用大量的能量，:terraformer可以使整片土地甚至大陆变得适宜居住。这座建筑容纳了专门为此目的而创造的纳米机器人的生产线，确保了整个地面的品质一致。

每个:terraformer等级允许开垦 5 块土地。每升一级，:terraformer本身占用一块土地。每两级:terraformer，您将获得 1 块奖励土地。

一旦建成，:terraformer无法拆除。',
    ],

    'space_dock' => [
        'title'            => __('Space Dock', [], 'zh-CN'),
        'description'      => '修复战后留下的舰船残骸，使部分损失的舰船重新服役。',
        'description_long' => ':space_dock提供修复在战斗中被摧毁并留下残骸的船只的可能性。修复时间最长为 12 小时，但至少需要 30 分钟才能让船只重新投入服役。

必须在残骸形成后 3 天内开始修复。修复完成后，必须手动将修复后的船只重新投入服役。如果未这样做，各种类型的船只将在 3 天后自动返回服役。

只有当超过 150,000 单位的物资被摧毁，且包括参与战斗的己方船只价值至少占舰队总价值的 5% 时，才会出现残骸。

由于:space_dock在轨道上漂浮，因此不需要占用星球土地。',
    ],

    'lunar_base' => [
        'title'            => __('Lunar Base', [], 'zh-CN'),
        'description'      => '在没有大气层的月球上建立生存设施，为后续建设腾出空间。',
        'description_long' => '月球没有大气层，因此在建立定居点之前必须先建造:lunar_base。这将提供氧气、供暖和重力。每建造一级，生物圈内将提供更大的生活和开发区域。每级允许三个其他建筑的土地。每升一级，:lunar_base本身占用一块土地。
一旦建成，:lunar_base无法拆除。',
    ],

    'sensor_phalanx' => [
        'title'            => __('Sensor Phalanx', [], 'zh-CN'),
        'description'      => '扫描其他星球附近的舰队活动。阵列等级越高，扫描范围越广。',
        'description_long' => '利用高解析度感测器，:sensor_phalanx首先扫描遥远世界的光谱、气体组成和辐射发射，并将数据传输到超级计算机进行处理。一旦获得信息，超级计算机会将光谱、气体组成和辐射发射的变化与已知的各种船只运动引起的光谱变化基线图进行比较。然后，结果数据将显示感测器范围内任何舰队的活动。为了防止超级计算机在此过程中过热，使用 5k 处理过的:deuterium进行冷却。
要使用阵列，请在银河系视图中点击感测器范围内的任何星球。',
    ],

    'jump_gate' => [
        'title'            => __('Jump Gate', [], 'zh-CN'),
        'description'      => '让舰队在两座:jump_gate之间瞬间移动。舰船可以通过，货舱中的资源无法随行。',
        'description_long' => ':jump_gate是一个巨大的收发器系统，能够即时将即使是最庞大的舰队发送到宇宙中任何地方的接收门，不耗费时间。利用类似虫洞的技术来实现跳跃，不需要:deuterium。每次跳跃之间需要几分钟的充能时间以进行恢复。通过:jump_gate运送资源也是不可能的。每升一级，:jump_gate的冷却时间可以减少。',
    ],

    'energy_technology' => [
        'title'            => __('Energy Technology', [], 'zh-CN'),
        'description'      => '研究如何产生和利用能量，为新技术奠定基础，并提高:fusion_plant的发电量。',
        'description_long' => '随着各个研究领域的进展，人们发现当前的能量分配技术不足以开始某些专门的研究。每次升级:energy_technology，都可以进行新的研究，从而解锁更先进的船只和防御系统的开发。',
    ],

    'laser_technology' => [
        'title'            => __('Laser Technology', [], 'zh-CN'),
        'description'      => '研究如何集中和控制光束，为雷射装备及后续科技奠定基础。',
        'description_long' => '雷射（通过受激辐射发射进行光放大）产生强烈的、能量丰富的相干光发射。这些设备可以用于各个领域，从光学计算机到:heavy_laser武器，能够轻松切割:armor_technology。:laser_technology为其他:weapon_technology的研究提供了重要基础。',
    ],

    'ion_technology' => [
        'title'            => __('Ion Technology', [], 'zh-CN'),
        'description'      => '解锁离子装备。每升一级，建筑拆除费用降低 4%。',
        'description_long' => '离子可以被浓缩和加速成致命的光束。这些光束可以造成巨大的伤害。我们的科学家还开发了一种技术，可以明显降低建筑和系统的拆除成本。每个研究等级，拆除成本将下降 4%。',
    ],

    'hyperspace_technology' => [
        'title'            => __('Hyperspace Technology', [], 'zh-CN'),
        'description'      => '研究高维空间，为更高效的舰船引擎奠定基础。',
        'description_long' => '理论上，超空间旅行的概念依赖于一个独立且相邻的维度的存在。启动时，:hyperspace_drive将太空船转移到这个其他维度，在那里它可以在大大少于「正常」空间所需的时间内覆盖巨大的距离。一旦到达超空间中对应于其在真实空间中目的地的点，它就会重新出现。
一旦研究了足够等级的:hyperspace_technology，:hyperspace_drive就不再只是一个理论。对该驱动器的每次改进都会将您的船只的载荷能力提高基础值的 5%。',
    ],

    'plasma_technology' => [
        'title'            => __('Plasma Technology', [], 'zh-CN'),
        'description'      => '解锁电浆装备。每升一级，:metal、:crystal和:deuterium产量分别提高 1%、0.66% 和 0.33%。',
        'description_long' => ':ion_technology的进一步发展，不是加速离子，而是加速高能电浆，撞击物体时可以造成毁灭性的伤害。我们的科学家还找到了一种利用这项技术显着改善:metal和:crystal开采的方法。

:metal产量增加 1%，:crystal产量增加 0.66%，:deuterium产量增加 0.33%（每级电浆科技）。',
    ],

    'combustion_drive' => [
        'title'            => __('Combustion Drive', [], 'zh-CN'),
        'description'      => '每升一级，采用:combustion_drive的舰船增加相当于基础航速 10% 的速度。',
        'description_long' => ':combustion_drive是最古老的技术，但仍在被使用。使用:combustion_drive时，废气由船上携带的推进剂形成，并在使用前预先存储。在封闭的燃烧室中，压力在各个方向上都相等，不会发生加速。如果在燃烧室底部提供一个开口，则该侧的压力不再被抵消。剩余的压力在开口对侧产生一个合成推力，通过将废气以极高的速度向后喷射来推动船只前进。

每开发一级:combustion_drive，小型和大型货运船、:light_fighter、:recycler和:espionage_probe的速度提高 10%。',
    ],

    'impulse_drive' => [
        'title'            => __('Impulse Drive', [], 'zh-CN'),
        'description'      => '每升一级，采用:impulse_drive的舰船增加相当于基础航速 20% 的速度。',
        'description_long' => ':impulse_drive基于反冲原理，其中受激辐射发射主要是从核心融合中作为废物产生的，以获得能量。此外，可以注入其他质量。每开发一级:impulse_drive，:bomber、:cruiser、:heavy_fighter和:colony_ship的速度提高基础值的 20%。此外，一旦:impulse_drive研究达到 5 级，:small_cargo将配备:impulse_drive。一旦:impulse_drive研究达到 17 级，:recycler将改装:impulse_drive。

:interplanetary_missile的射程也会随着每个等级增加。',
    ],

    'hyperspace_drive' => [
        'title'            => __('Hyperspace Drive', [], 'zh-CN'),
        'description'      => '通过改变舰船周围的空间实现远航。每升一级，配备该引擎的舰船增加相当于基础航速 30% 的速度。',
        'description_long' => '在船只的附近，空间被扭曲，以便可以非常快速地覆盖长距离。:hyperspace_drive开发得越高，空间扭曲的性质就越强，因此配备它的船只（:battlecruiser、:battle_ship、:destroyer、:deathstar、:pathfinder和:reaper）的速度每级提高 30%。此外，一旦研究达到 8 级，:bomber将配备:hyperspace_drive。一旦:hyperspace_drive研究达到 15 级，:recycler将改装:hyperspace_drive。',
    ],

    'espionage_technology' => [
        'title'            => __('Espionage Technology', [], 'zh-CN'),
        'description'      => '侦察其他星球和月球。你的技术与目标的差距会影响能获取的情报。',
        'description_long' => ':espionage_technology首先是感测器技术的进步。此技术越先进，用户接收到的关于其环境活动的信息就越多。
您自己的间谍等级与对方的间谍等级之间的差异对于探测器至关重要。您自己的:espionage_technology越先进，报告可以收集的信息就越多，您的间谍活动被发现的机会就越小。您在一个任务中发送的探测器越多，它们可以从目标星球收集的详细信息就越多。但同时，这也会增加被发现的机会。
:espionage_technology还提高了定位外国舰队的机会。间谍等级对此至关重要。从 2 级开始，除了正常的攻击通知外，还会显示攻击船只的准确总数。从 4 级开始，显示攻击船只的类型和总数，从 8 级开始，显示不同船只类型的准确数量。
这项技术对于即将到来的攻击至关重要，因为它会告知您目标舰队是否有防御可用。因此，应该尽早研究这项技术。',
    ],

    'computer_technology' => [
        'title'            => __('Computer Technology', [], 'zh-CN'),
        'description'      => '提高同时指挥舰队的能力。每升一级，可同时派出的舰队增加一支。',
        'description_long' => '一旦舰队被发送到任何任务中，它们主要由位于出发星球上的一系列计算机控制。这些庞大的计算机计算准确的到达时间，根据需要进行航向修正，计算轨迹，并调节飞行速度。
每研究一级，飞行计算机都会升级，允许启动额外的一个舰队栏位。在整个帝国的建设过程中，应不断发展:computer_technology。',
    ],

    'astrophysics' => [
        'title'            => __('Astrophysics', [], 'zh-CN'),
        'description'      => '让舰队能够执行远征，并逐步解锁新的殖民名额。',
        'description_long' => ':astrophysics领域的进一步发现使得可以建造能够安装在越来越多的船只上的实验室。这使得深入未开发太空区域的长途远征成为可能。此外，这些进步还可以用于进一步殖民宇宙。每两级此技术，可以多使用一个星球。',
    ],

    'intergalactic_research_network' => [
        'title'            => __('Intergalactic Research Network', [], 'zh-CN'),
        'description'      => '连接不同星球的:research_lab，让它们共同承担研究项目。',
        'description_long' => '这是您的深空网络，用于将研究成果传达给您的殖民地。利用 IRN，可以通过连接最高等级的:research_lab（等于开发的 IRN 等级）来实现更快的研究时间。
为了正常运作，每个殖民地必须能够独立进行研究。',
    ],

    'graviton_technology' => [
        'title'            => __('Graviton Technology', [], 'zh-CN'),
        'description'      => '研究人工引力场，为建造:deathstar奠定基础。',
        'description_long' => '重力子是一种无质量、无货物的基本粒子。它决定引力。通过发射浓缩的重力子载荷，可以构建人工重力场。就像黑洞一样，它将质量吸入自身。因此，它可以摧毁船只甚至整个月球。要产生足够数量的重力子，需要大量的能量。重力子研究是建造毁灭性的:deathstar所必需的。',
    ],

    'weapon_technology' => [
        'title'            => __('Weapon Technology', [], 'zh-CN'),
        'description'      => '每升一级，舰船和防御设施的攻击力增加基础值的 10%。',
        'description_long' => ':weapon_technology是一项关键的研究技术，对您在敌对帝国中的生存至关重要。每研究一级:weapon_technology，船只上的武器系统和您的防御机制都变得越来越高效。每级将武器的基础强度提高基础值的 10%。',
    ],

    'shielding_technology' => [
        'title'            => __('Shield Technology', [], 'zh-CN'),
        'description'      => '每升一级，舰船和防御设施的护盾强度增加基础值的 10%。',
        'description_long' => '随着磁层发生器的发明，科学家们了解到，可以产生一种人造护盾，不仅可以保护太空船中的船员免受深太空恶劣的太阳辐射环境的影响，还可以在攻击期间提供保护，抵御敌人的火力。一旦科学家最终完善了这项技术，所有船只和防御系统上都安装了磁层发生器。

随着技术进步到每个等级，磁层发生器都会升级，为护盾基础值提供额外的 10% 强度。',
    ],

    'armor_technology' => [
        'title'            => __('Armour Technology', [], 'zh-CN'),
        'description'      => '改进装甲材料。每升一级，舰船和防御设施的装甲强度增加基础值的 10%。',
        'description_long' => '深太空的环境是恶劣的。执行各种任务的飞行员和船员不仅面临强烈的太阳辐射，还面临被太空碎片击中或在攻击中被敌人火力摧毁的可能性。随着一种轻质耐用的铝锂钛碳化物合金的发现，这为船员提供了一定程度的保护。每开发一级:armor_technology，就会生产出更高质量的合金，从而将装甲强度提高 10%。',
    ],

    'small_cargo' => [
        'title'            => __('Small Cargo', [], 'zh-CN'),
        'description'      => '轻便灵活的运输舰，可在星球之间快速运送资源。',
        'description_long' => '运输船的大小与战斗机差不多，但它们放弃了高性能驱动器和机载武器，以换取货运能力的提升。因此，运输船只有在有战斗准备的船只陪同时才能投入战斗。

一旦:impulse_drive研究达到 5 级，:small_cargo将以更高的基础速度行驶，并配备:impulse_drive。',
    ],

    'large_cargo' => [
        'title'            => __('Large Cargo', [], 'zh-CN'),
        'description'      => '为大宗运输设计，一次航行就能运送远多于:small_cargo的资源。',
        'description_long' => '随着时间的推移，对殖民地的袭击导致捕获的资源量越来越大。结果，为了弥补较大的捕获量，大量的:small_cargo被派出。人们很快意识到，需要一种新型船只来最大化袭击中捕获的资源，同时又要具有成本效益。经过大量开发，:large_cargo诞生了。

为了最大化可以存储在货舱中的资源，这艘船几乎没有武器或装甲。得益于其安装的高度发达的:combustion_drive，它是最经济的行星间资源供应者，也是对敌对世界进行袭击的最有效工具。',
    ],

    'colony_ship' => [
        'title'            => __('Colony Ship', [], 'zh-CN'),
        'description'      => '带领殖民者前往空置轨位，建立新的殖民地。',
        'description_long' => '在 20 世纪，人类决定前往星辰。首先是登陆月球。之后，建造了一个空间站。火星很快就被人类殖民了。人们很快认识到，我们的发展取决于殖民其他世界。世界各地的科学家和工程师聚集在一起，共同开发人类有史以来最伟大的成就。:colony_ship诞生了。

这艘船用于准备新发现的星球进行殖民。一旦它到达目的地，该船会立即转变为习惯性生活空间，以协助在新世界进行殖民和开采。最大行星数量由此由:astrophysics研究的进展决定。每两级天体技术允许额外殖民一个星球。',
    ],

    'recycler' => [
        'title'            => __('Recycler', [], 'zh-CN'),
        'description'      => '前往废墟回收资源，再将打捞所得运回己方星球。',
        'description_long' => '太空战斗的规模越来越大。成千上万的船只被摧毁，它们残骸的资源似乎永远地消失在残骸场中。普通的货运船无法靠近这些区域，以免遭受重大损坏。
:shielding_technology的最新发展有效地解决了这个问题。一种类似于运输船的新船类被创造出来：:recycler。它们的努力有助于收集那些被认为已经损失的资源，然后将其回收。由于新的护盾，残骸不再构成任何实际危险。

一旦:impulse_drive研究达到 17 级，:recycler将改装:impulse_drive。一旦:hyperspace_drive研究达到 15 级，:recycler将改装:hyperspace_drive。',
    ],

    'espionage_probe' => [
        'title'            => __('Espionage Probe', [], 'zh-CN'),
        'description'      => '小型无人侦察器，可飞往目标星球或月球并传回情报。',
        'description_long' => ':espionage_probe是小型、灵活的无人机，可以提供有关舰队和星球的数据。配备了特殊设计的引擎，它们可以在几分钟内覆盖巨大的距离。一旦进入目标星球周围的轨道，它们会迅速收集数据并通过您的深空网络发送报告进行评估。但情报收集方面存在风险。在报告传回您的网络的过程中，信号可能被目标检测到，探测器可能被摧毁。',
    ],

    'solar_satellite' => [
        'title'            => __('Solar Satellite', [], 'zh-CN'),
        'description'      => '在高空轨道收集阳光，向地面输送能量。发电量取决于所在星球的温度。',
        'description_long' => '科学家发现了一种方法，可以使用专门设计的地球同步轨道卫星将电能传输到殖民地。:solar_satellite收集太阳能，并使用先进的:laser_technology将其传输到地面站。:solar_satellite的效率取决于其接收的太阳辐射强度。原则上，靠近太阳的轨道上的能量产生大于远离太阳的星球轨道上的能量产生。
由于其良好的性价比，:solar_satellite可以解决许多能量问题。但要注意：:solar_satellite在战斗中很容易被摧毁。',
    ],

    'crawler' => [
        'title'            => __('Crawler', [], 'zh-CN'),
        'description'      => '在矿区协助开采。在标准负荷下，每台可让:metal、:crystal和:deuterium的产量各提高 :crawler_rate%。',
        'description_long' => ':crawler在矿区开沟作业，为矿井和合成器增产。它体型庞大却很灵活，装甲较薄。在标准负荷下，每台可让:metal、:crystal和:deuterium的产量各提高 :crawler_rate%。:collector还能进一步提高单车效率。可投入使用的车辆数取决于这颗星球上三座矿井的等级总和。',
    ],

    'pathfinder' => [
        'title'            => __('Pathfinder', [], 'zh-CN'),
        'description'      => ':discoverer的专属远征舰。航速快、货舱大，可前往未知星区勘探并打捞远征废墟。',
        'description_long' => ':pathfinder是:discoverer的专属舰船。它速度快、货舱大，适合深入未知星区。船上的扫描设备能发现容易被忽略的资源，货舱则用来装运从远征废墟中打捞的物资。',
    ],

    'light_fighter' => [
        'title'            => __('Light Fighter', [], 'zh-CN'),
        'description'      => '早期舰队常用的轻型护航舰。单舰防护薄弱，编队出击时更具威胁。',
        'description_long' => '这是所有皇帝将建造的第一艘战斗船。:light_fighter是一种灵活的船只，但单独作战时很脆弱。大规模时，它们可以对任何帝国构成巨大威胁。它们是第一批伴随小型和大型货运船前往防御较弱的敌对星球的船只。',
    ],

    'heavy_fighter' => [
        'title'            => __('Heavy Fighter', [], 'zh-CN'),
        'description'      => '比:light_fighter拥有更厚的装甲和更强的火力。',
        'description_long' => '在开发:heavy_fighter的过程中，研究人员达到了一个传统驱动器无法再提供足够性能的阶段。为了最佳化地移动船只，首次使用了:impulse_drive。这增加了成本，但也开辟了新的可能性。通过使用这种驱动器，有更多的能量留给武器和护盾；此外，这种新型战斗机系列使用了高质量材料。凭藉这些变化，:heavy_fighter代表了船舶技术的新时代，是:cruiser技术的基础。

:heavy_fighter比:light_fighter稍大，具有更厚的船体，提供更多保护，以及更强的武器。',
    ],

    'cruiser' => [
        'title'            => __('Cruiser', [], 'zh-CN'),
        'description'      => '速度快，装甲接近:heavy_fighter的三倍，火力超过其两倍。',
        'description_long' => '随着:heavy_laser和:ion_cannon的发展，轻型和:heavy_fighter遭遇了惊人的高失败率，并且每次袭击都在增加。尽管进行了许多修改，武器强度和装甲变化，但无法快速提高以有效应对这些新的防御措施。因此，决定建造一种新型船只，结合更多的装甲和更强的火力。经过多年的研究和开发，:cruiser诞生了。

:cruiser的装甲几乎是:heavy_fighter的三倍，拥有任何现有战斗船只两倍以上的火力。它们的速度也远远超过了任何以往制造的太空船。近一个世纪以来，:cruiser统治了宇宙。然而，随着:gauss_cannon和:plasma_turret的发展，它们的主导地位结束了。它们至今仍被用于对抗战斗机群，但已不像以前那样占主导地位。',
    ],

    'battle_ship' => [
        'title'            => __('Battleship', [], 'zh-CN'),
        'description'      => '凭借重火力、高航速和宽敞的货舱，担任舰队主力。',
        'description_long' => '当:cruiser在面对越来越多的防御结构时逐渐失去优势，并且任务中船只损失达到不可接受的水平时，决定建造一艘能够尽可能减少损失来面对同样类型的防御结构的船只。经过广泛的开发，:battle_ship诞生了。:battle_ship专为承受最大规模的战斗而设计，具有大型货舱、重型加农炮和:hyperspace_drive的高速。一旦开发完成，它最终被证明是每个掠夺性皇帝舰队的中坚力量。',
    ],

    'battlecruiser' => [
        'title'            => __('Battlecruiser', [], 'zh-CN'),
        'description'      => '擅长拦截敌方舰队，是针对舰船作战的专用舰型。',
        'description_long' => '这艘船是有史以来开发的最先进的战斗船只之一，在摧毁攻击舰队方面尤其致命。凭藉其机载改进的雷射加农炮和先进的:hyperspace_drive，:battlecruiser在任何攻击中都是一支不可忽视的严肃力量。由于船只的设计及其大型武器系统，货舱不得不被削减，但这通过降低燃料消耗得到了补偿。',
    ],

    'bomber' => [
        'title'            => __('Bomber', [], 'zh-CN'),
        'description'      => '专为攻击星球上的防御设施而设计。',
        'description_long' => '几个世纪以来，随着防御系统开始变得越来越大、越来越精密，舰队开始以惊人的速度被摧毁。人们决定需要一种新型船只来突破防御，以确保最大效果。经过多年的研究和开发，:bomber被创造出来。

使用雷射导引瞄准设备和电浆炸弹，:bomber搜寻并摧毁它能找到的任何防御机制。一旦:hyperspace_drive开发到 8 级，:bomber将改装:hyperspace_drive，并能够以更高的速度飞行。',
    ],

    'destroyer' => [
        'title'            => __('Destroyer', [], 'zh-CN'),
        'description'      => '重型主力舰，以强大的火力为舰队提供支援。',
        'description_long' => ':destroyer是多年工作和开发的成果。随着:deathstar的发展，人们决定需要一种新型船只来防御如此大规模的武器。得益于其改进的寻标感测器、多联装:ion_cannon、:gauss_cannon和:plasma_turret，:destroyer成为有史以来最令人恐惧的船只之一。

由于:destroyer非常大，其机动性受到严重限制，这使其更像一个战斗空间站而不是一艘战斗船只。机动性的缺乏由其纯粹的火力来弥补，但建造和运作也需要大量的:deuterium。',
    ],

    'deathstar' => [
        'title'            => __('Deathstar', [], 'zh-CN'),
        'description'      => '体型巨大的终极战舰，能够摧毁整支舰队，甚至威胁月球。',
        'description_long' => ':deathstar是有史以来创造的最强大的船只。这艘月球大小的船是唯一可以用肉眼在地面上看到的船。当您发现它时，不幸的是，为时已晚。

配备了巨大的重力子加农炮，这是宇宙中有史以来创造的最先进的武器系统，这艘巨大的船只不仅有能力摧毁整个舰队和防御，而且还有能力摧毁整个月球。只有最先进的帝国才有能力建造这种庞然大物。',
    ],

    'reaper' => [
        'title'            => __('Reaper', [], 'zh-CN'),
        'description'      => ':general的专属战舰。能在常规战斗结束后立即回收部分废墟。',
        'description_long' => ':reaper是:general的专属舰船，兼具重型战舰的火力与装甲，又保有可观的航速和货舱容量。常规战斗结束时，它可以当场回收部分废墟。远征中与海盗或外星舰队交战时，这项回收能力不生效。',
    ],

    'rocket_launcher' => [
        'title'            => __('Rocket Launcher', [], 'zh-CN'),
        'description'      => '造价低廉，是星球早期常用的防御设施。',
        'description_long' => '您的第一道基本防线。这些是简单的地面发射设施，向攻击的敌方目标发射常规弹头导弹。由于它们建造便宜且不需要研究，它们非常适合防御掠夺，但在防御大规模攻击时效果不佳。一旦您开始建造更高级的防御武器系统，:rocket_launcher就变成了简单的炮灰，让您更具破坏性的武器能够在更长的时间内造成更大的伤害。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'light_laser' => [
        'title'            => __('Light Laser', [], 'zh-CN'),
        'description'      => '以集中的光束拦截来袭舰船，补充星球的基础防御。',
        'description_long' => '随着技术的发展和更先进的船只被创造出来，人们决定需要更强的防线来应对攻击。随着:laser_technology的进步，一种旨在提供下一级防御的新武器被设计出来。:light_laser是简单的地面武器，利用特殊的目标瞄准系统来跟踪敌人，并发射旨在切割目标船体的高强度雷射。为了保持成本效益，它们配备了改进的护盾系统，然而结构完整性与:rocket_launcher相同。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'heavy_laser' => [
        'title'            => __('Heavy Laser', [], 'zh-CN'),
        'description'      => ':light_laser的强化型号，能对来袭舰船造成更大伤害。',
        'description_long' => ':heavy_laser是:light_laser的实用改进版本。比:light_laser更平衡，具有改进的合金成分，它利用更强、更密集的光束，甚至更好的机载目标瞄准系统。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'gauss_cannon' => [
        'title'            => __('Gauss Cannon', [], 'zh-CN'),
        'description'      => '重型防御设施，能够威胁装甲厚重的舰船。',
        'description_long' => '长期以来，弹射武器在现代热核和:energy_technology以及:hyperspace_drive和改进装甲的发展之后被认为是过时的。直到曾经使其过时的精确:energy_technology帮助它重新获得了既定的地位。
:gauss_cannon是粒子加速器的一个大型版本。极其沉重的导弹在巨大的电磁力作用下被加速，具有使导弹周围的尘埃在天空中燃烧的初速。这种武器在发射时威力如此之大，以至于会产生音爆。现代装甲和护盾几乎无法承受这种力量，目标通常会被导弹的力量完全穿透。一旦防御结构受损过重，它们就会关闭。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'ion_cannon' => [
        'title'            => __('Ion Cannon', [], 'zh-CN'),
        'description'      => '用离子束削弱来袭舰船的护盾。',
        'description_long' => ':ion_cannon是一种发射离子束（带正电或负电的粒子）的武器。:ion_cannon实际上是一种粒子加农炮；只是使用的粒子是离子化的。由于它们的电荷，它们也有可能利用一种称为电磁脉冲（EMP 效应）的现象来禁用电子设备以及任何其他具有电力或类似电源的设备。由于加农炮高度改进的护盾系统，这种加农炮为您更大、更具破坏性的防御武器提供了改进的保护。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'plasma_turret' => [
        'title'            => __('Plasma Turret', [], 'zh-CN'),
        'description'      => '火力强大的重型炮塔，能对大型舰船造成严重损伤。',
        'description_long' => '有史以来开发的最先进的防御武器系统之一，:plasma_turret使用大型核反应堆燃料电池为电磁加速器提供动力，该加速器发射电浆脉冲或环面。在运行期间，:plasma_turret首先锁定目标并开始发射过程。在炮塔的核心中，通过过热和压缩气体，剥离其离子，从而产生一个电浆球。一旦气体被过热、压缩并产生电浆球，它就会被装入电磁加速器中，后者被通电。一旦完全通电，加速器被启动，导致电浆球以极高的速度射向预定目标。从目标的角度来看，接近的蓝色电浆球令人印象深刻，但一旦击中，它会造成瞬间毁灭。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'small_shield_dome' => [
        'title'            => __('Small Shield Dome', [], 'zh-CN'),
        'description'      => '在星球周围形成护盾，吸收来袭舰队的火力。',
        'description_long' => '殖民新世界带来了一种新的危险：太空碎片。一个大型小行星可以轻易地消灭世界和所有居民。:shielding_technology的进步为科学家提供了一种方法来开发一种不仅可以保护整个星球免受太空碎片侵害的护盾，而且正如后来发现的，还可以抵御敌人的攻击。通过在星球周围产生一个大型电磁场，通常会摧毁星球的太空碎片被偏转，来自敌对帝国的攻击也被挫败。第一批产生器很大，护盾提供了中等程度的保护，但后来发现小型护盾无法提供足够的保护来抵御大规模攻击。:small_shield_dome是更强大、更先进的行星护盾系统的序曲。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'large_shield_dome' => [
        'title'            => __('Large Shield Dome', [], 'zh-CN'),
        'description'      => '比:small_shield_dome能吸收更多火力，为星球提供更强的保护。',
        'description_long' => ':large_shield_dome是行星护盾发展的下一步，是多年改进:small_shield_dome的成果。它旨在通过提供更高能量的电磁场来承受更大规模的敌人火力攻击，大型产生器在崩溃前提供更长的保护时间。

战斗后，最多有 70% 的机率可以将失败的防御设施恢复使用。',
    ],

    'anti_ballistic_missile' => [
        'title'            => __('Anti-Ballistic Missiles', [], 'zh-CN'),
        'description'      => '自动拦截来袭的:interplanetary_missile。',
        'description_long' => ':anti_ballistic_missile（ABM）是您在星球或月球上受到:interplanetary_missile（IPM）攻击时的唯一防线。当检测到 IPM 发射时，这些导弹会自动武装，在其飞行计算机中处理发射代码，瞄准来袭的 IPM，并发射进行拦截。在飞行过程中，目标 IPM 被持续跟踪，并进行航向修正，直到 ABM 到达目标并摧毁攻击的 IPM。每枚 ABM 摧毁一枚来袭的 IPM。',
    ],

    'interplanetary_missile' => [
        'title'            => __('Interplanetary Missiles', [], 'zh-CN'),
        'description'      => '从己方星球发射，攻击射程内敌方星球的防御设施。',
        'description_long' => ':interplanetary_missile（IPM）是您用来摧毁目标防御的进攻性武器。使用最先进的跟踪技术，每枚导弹针对一定数量的防御进行摧毁。装有反物质炸弹，它们释放的破坏力如此之大，以至于被摧毁的护盾和防御无法修复。应对这些导弹的唯一方法是使用 ABM。',
    ],

    'kraken' => [
        'title'       => __('KRAKEN', [], 'zh-CN'),
        'description' => '将当前建筑的建造时间缩短 <b>:duration</b>。',
    ],

    'detroid' => [
        'title'       => __('DETROID', [], 'zh-CN'),
        'description' => '将当前造船厂队列的生产时间缩短 <b>:duration</b>。',
    ],

    'newtron' => [
        'title'       => __('NEWTRON', [], 'zh-CN'),
        'description' => '将当前研究的时间缩短 <b>:duration</b>。',
    ],
];

$names = [':crawler_rate' => (string) (GameObjectProduction::CRAWLER_BASE_BONUS * 100)];
foreach ($objects as $key => $object) {
    $names[':'.$key] = $object['title'];
}
foreach (['Collector', 'General', 'Discoverer', 'Metal', 'Crystal', 'Deuterium'] as $name) {
    $names[':'.strtolower($name)] = __($name, [], 'zh-CN');
}
foreach ($objects as $key => $object) {
    foreach (['description', 'description_long'] as $field) {
        if (isset($object[$field])) {
            $objects[$key][$field] = strtr($object[$field], $names);
        }
    }
}
return $objects;
