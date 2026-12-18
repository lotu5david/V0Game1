<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * Player-facing name overlay for a new-economy universe.
 *
 * Official translation packs stay classic. This overlay is applied only when
 * UniverseRuleset::hasNewEconomy() is true, so classic universes keep the
 * original copy. Locked resource names (ops 2026-12-07): 金属、晶体、重氢、硅尘、电能、星徽.
 * 903 is 重氢. Never write the typo 氖雾 (U+6C16). Database column stays deuterium.
 *
 * Building display names for the three mines: 金属矿, 晶体矿, 重氢精炼厂
 * (plus 硅尘萃取厂, 光伏阵列, 聚变堆, 资源仓库, 科研枢纽, 资源地堡, 物质分离).
 */
final class NewEconomyLanguageOverlay
{
    public const DEUT_SYLLABLE = "\u{6C18}"; // historical 氘 syllable; player name is 重氢

    /**
     * @return array<int, string>
     */
    public static function techNames(): array
    {
        $r = UniverseRuleset::for(1);

        return [
            1 => '金属矿',
            2 => '晶体矿',
            3 => '重氢精炼厂',
            4 => '光伏阵列',
            5 => '硅尘萃取厂',
            12 => '聚变堆',
            22 => '资源仓库',
            31 => '科研枢纽',
            36 => '资源地堡',
            38 => '轨道船坞',
            39 => '护盾发生器',
            SCIENCE_NETWORK => '科学网络',
            GOVERNMENT_CENTER => '政府中心',
            COMMAND_CENTER => '指挥中心',
            PLANETARY_SHIPYARD => '行星船坞',
            21 => '船坞',
            135 => '物质分离',

            106 => '间谍',
            108 => '光子计算',
            109 => '武器研究',
            110 => '能量护盾',
            111 => '装甲完整性',
            113 => '能量研究',
            114 => '亚空间引擎',
            115 => '引擎工程',
            117 => '引擎工程',
            118 => '亚空间引擎',
            123 => '星际火箭',
            124 => '能量武器',
            131 => '物理武器',
            132 => '能量密度',
            133 => '舰队战术',
            134 => '裂隙导航',
            136 => '无人机系统',
            137 => '物质压缩',
            138 => '采矿效率',
            139 => '神经网络',
            140 => '装配工学',
            141 => '武器理论',
            142 => '舰体结构',
            143 => '装甲工艺',
            144 => '推进工学',
            145 => '能量屏障',
            146 => '殖民扩张',
            147 => '地质稳定',
            148 => '漏洞协议',
            149 => '政府网络',
            150 => '能量银行',
            151 => '戴森环',
            152 => '机器人工程',

            RESOURCE_METAL => $r->playerName(RESOURCE_METAL),
            RESOURCE_CRYSTAL => $r->playerName(RESOURCE_CRYSTAL),
            RESOURCE_DEUT => $r->playerName(RESOURCE_DEUT),
            RESOURCE_SILICA => $r->playerName(RESOURCE_SILICA),
            RESOURCE_ENERGY => $r->playerName(RESOURCE_ENERGY),
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function shortDescriptions(): array
    {
        return [
            1 => '开采金属。产量随等级提升，并受电能比约束。',
            2 => '开采晶体。产量随等级提升，并受电能比约束。',
            3 => '精炼重氢。产量随等级提升，并受电能比约束，不受行星温度项影响。',
            4 => '把日光转为电能，供矿场运转。',
            5 => '萃取硅尘。需科研枢纽 1 级、物质分离 1 级、资源仓库 2 级后才能升级。',
            12 => '聚变发电，持续消耗重氢。重氢为 0 时关闭。燃料消耗不乘产量速度。',
            22 => '四矿共用的资源仓库。总容量按份额分配给金属、晶体、重氢、硅尘。',
            31 => '进行研究的前置建筑。需 1 级才能点研究。',
            36 => '保护部分库存不被舰队掠夺。地堡额度内的资源不可被带走。',
            38 => '在轨道上部署和升级舰船装配设施，可加快舰船与防御单位建造。',
            39 => '为行星提供护盾保护，并提升防御设施承受连续攻击的能力。',
            SCIENCE_NETWORK => '每级使全帝国研究时间缩短 5%。',
            GOVERNMENT_CENTER => '生产账户货币星徽。',
            COMMAND_CENTER => '增加金属收入；每 3 级增加一个舰队指挥位。',
            PLANETARY_SHIPYARD => '指挥中心设施升级的前置建筑；需达到 4 级。普通舰船建造由船坞负责。',
            135 => '物质分离。硅尘萃取厂的前置研究之一。',

            106 => '提升反间谍侦测与情报能力；间谍等级决定可见敌方舰队、建筑、研究和防御信息。',
            108 => '提升网络、战斗计算和高级装配系统的效率。',
            109 => '提高武器系统基础强度，解锁高阶武器研究和舰载武器。',
            110 => '提高护盾强度与能量护盾系统效果。',
            111 => '提高舰船与防御单位的装甲抗性。',
            113 => '提升能量相关科技前置，解锁聚变和高能建筑。',
            114 => '提升亚空间航行能力并解锁高阶引擎。',
            115 => '提高化学引擎速度与基础引擎效率。',
            117 => '提高脉冲引擎速度，解锁中程舰队航行能力。',
            118 => '提高亚空间引擎速度，解锁远程舰队航行能力。',
            123 => '提升殖民能力，可根据等级扩展可殖民星球数量。',
            124 => '提高离子、激光和能量武器伤害。',
            131 => '提高等离子与物理武器伤害。',
            132 => '提高能量密度并降低部分高能系统成本与损耗。',
            133 => '提高舰队战术、编队协同与作战效率。',
            134 => '解锁裂隙航行、虫洞及远距离跃迁相关功能。',
            136 => '解锁无人机维修、重复作业和生产加速。',
            137 => '提高资源压缩效率，可降低存储与装载需求。',
            138 => '提高金属、晶体、重氢和硅尘矿场产量。',
            140 => '提高装配工程能力，每级增加一个装配自定义设计槽位。',
            141 => '提高武器系统理论，解锁和强化舰船与防御武器部件。',
            142 => '提高舰体结构强度，增加舰船和防御单位的结构完整性。',
            143 => '提高装甲工艺水平，解锁更强装甲部件并提升装甲效果。',
            144 => '提高推进工学水平，解锁更高级引擎部件并提升航行能力。',
            145 => '提高能量屏障理论，解锁和强化舰船与防御护盾部件。',
            146 => '提高殖民扩张能力；1级可解锁殖民舰。',
            147 => '提升星球地质稳定性，为大型设施和地面防御提供支持。',
            148 => '降低敌方针对本方舰队的漏洞利用效果，并提升反侦察能力。',
            149 => '解锁和强化政府网络、指挥官和星球管理功能。',
            152 => '每级使所有星球建筑时间缩短 5%。',
            150 => '建立能量银行，提升电能储存、输出平衡和峰值效率。',
            151 => '解锁戴森环目标、建设阶段和最终轨道系统。',

            RESOURCE_METAL => '基础结构材料，用于矿场、船体和大部分建筑。',
            RESOURCE_CRYSTAL => '精密与科研材料，用于研究、光伏和武器部件。',
            RESOURCE_DEUT => '燃料与聚变，用于航行和聚变堆。',
            RESOURCE_SILICA => '第四矿，用于装配与高科技。中期解锁。',
            RESOURCE_ENERGY => '产能约束。不能挂单、不能运输、不能存进仓库份额。',
        ];
    }

    /**
     * Phrase replacements applied to remaining player-facing strings.
     * Longer phrases first. Does not invent new mechanics.
     *
     * @return array<string, string>
     */
    public static function phrases(): array
    {
        return [
            // Keep non-mine new-economy building names.
            '地面船坞' => '船坞',
            '造船厂' => '船坞',
            '核聚变电站' => '聚变堆',
            'Fusion Power Plant' => '聚变堆',
            '太阳能电站' => '光伏阵列',
            'Solar Power Plant' => '光伏阵列',
            '重氢罐' => '资源仓库',
            'Deuterium Storage' => '资源仓库',
            '晶体仓库' => '资源仓库',
            'Crystal Storage' => '资源仓库',
            '金属仓库' => '资源仓库',
            'Metal Storage' => '资源仓库',
            '研究实验室' => '科研枢纽',
            'Research Lab' => '科研枢纽',
            'Assembly Engineering' => '装配工学',
            'Chassis Integrity' => '装甲完整性',
            'Drone System' => '无人机系统',
            'Dyson Ring' => '戴森环',
            'Energy Bank' => '能量银行',
            'Energy Density' => '能量密度',
            'Energy Grid' => '能量网格',
            'Energy Research' => '能量研究',
            'Energy Shield' => '能量护盾',
            'Energy Weapon' => '能量武器',
            'Engine Engineering' => '引擎工程',
            'Espionage' => '间谍',
            'Fleet Tactics' => '舰队战术',
            'Government Network' => '政府网络',
            'Hull Plating' => '舰体结构',
            'Intergalactic Rocketry' => '星际火箭',
            'LYRA Autonomy' => 'LYRA 自律',
            'Matter Compression' => '物质压缩',
            'Mining Efficiency' => '采矿效率',
            'Neural Networks' => '神经网络',
            'Photonic Computing' => '光子计算',
            'Physical Weapon' => '物理武器',
            'Retrofit' => '武器理论',
            'Rift Navigation' => '裂隙导航',
            'Robot Engineering' => '装甲工艺',
            'Robotic Acceleration' => '推进工学',
            'Ship Skeleton' => '能量屏障',
            'Subspace Drives' => '亚空间引擎',
            'Tactical Modules' => '殖民扩张',
            'Tectonic Stabilization' => '地质稳定',
            'Vulnerability Protocols' => '漏洞协议',
            'Weapon Research' => '武器研究',

            'Research Laboratory' => '科研枢纽',
            // Previous locked names → ops names (longer first).
            '玄铁矿场' => '金属矿',
            '晶砂矿场' => '晶体矿',
            '氘雾冷凝塔' => '重氢精炼厂',
            'Deuterium Refinery' => '重氢精炼厂',
            'Deuterium Synthesizer' => '重氢精炼厂',
            'Metal Mine' => '金属矿',
            'Crystal Mine' => '晶体矿',
            '玄铁' => '金属',
            '晶砂' => '晶体',
            '晶沙' => '晶体',
            '氘雾' => '重氢',
            '氖雾' => '重氢', // typo form of the old 903 name
            'Deuterium' => '重氢',
            'deuterium' => '重氢',
            'Crystal' => '晶体',
            'crystal' => '晶体',
            'Metal' => '金属',
            'metal' => '金属',
            // Classic 能量 → 电能. Do NOT rewrite 金属/晶体/重氢 away from ops names.
            'Dark Matter' => '（已关闭）',
            'Darkmatter' => '（已关闭）',
            'dark matter' => '（已关闭）',
            '暗物质' => '（已关闭）',
            'Energy' => '电能',
            'energy' => '电能',
            '能量' => '电能',
        ];
    }

    /**
     * Known standalone label keys that must show locked names even when the
     * phrase walk is skipped (admin / stats / battle / inventory labels).
     *
     * @return list<string>
     */
    public static function labelKeys(): array
    {
        return [
            'vt_res_901', 'vt_res_902', 'vt_res_903',
            'map_content_metal', 'map_content_crystal',
            'rl_stat_metal', 'rl_stat_crystal', 'rl_stat_deuterium', 'rl_stat_energy', 'rl_stat_fusion',
            'kbmetal', 'kbmetal_real', 'kbcrystal', 'kbcrystal_real',
            'raided_metal', 'raided_crystal', 'raided_deuterium',
            'recycled_metal', 'recycled_crystal',
            'stolen_metal', 'stolen_crystal', 'stolen_deuterium',
            'pl_dermetal', 'pl_dercrystal',
            'fl_fuel_consumption', 'fl_not_enough_deuterium',
            'gl_no_deuterium_to_view_galaxy', 'px_no_deuterium',
            'depot_deuterium_stock',
            'lm_command_goals',
            'lm_market_center',
            'lm_assembly',
        ];
    }

    /**
     * Extra keys written into the pack (not replacements of existing ones).
     *
     * @return array<string, string>
     */
    public static function extraKeys(): array
    {
        $soft = UniverseRuleset::for(1)->softCurrencyPlayerName();

        return [
            'lm_command_goals' => '指挥',
            'lm_market_center' => '交易中心',
            'lm_assembly' => '装配',
            'lm_fleet_dispatch' => '舰队调动',
            'lm_reports' => '报告',
            'lm_bio_lab' => '生物实验室',
            'lm_government' => '政府中心',
            'lm_commander_academy' => '指挥中心',
            'feature_government_title' => '政府中心',
            'feature_commander_title' => '指挥中心',
            'feature_commander_status' => '指挥中心状态',
            'feature_commander_rating' => '指挥中心评级',
            'feature_commander_infrastructure' => '指挥中心设施',
            'feature_commander_upgrade_rules' => '建造或升级指挥中心设施需满足：政府中心 3 级、指挥中心建筑 3 级和行星船坞 4 级。1 级费用为 2,500 金属、15,000 晶体和 2,000 重氢，耗时 3 小时；此后每级费用翻倍，耗时乘以 1.92。',
            'feature_commander_no_academy' => '此星球尚未建造指挥中心设施。',
            'feature_commander_infrastructure_missing' => '当前建筑目录缺少政府中心、指挥中心或行星船坞映射。',
            'feature_commander_build_academy' => '在此星球建造或升级指挥中心设施',
            'feature_commander_msg_academy_required' => '请先在本页建造指挥中心设施，再刷新候选人。',
            'feature_commander_msg_infrastructure_integration_required' => '无法建造指挥中心设施：建筑目录缺少政府中心、指挥中心或行星船坞映射。',
            'feature_commander_msg_insufficient_resources' => '指挥中心设施升级资源不足。',
            'feature_commander_msg_prerequisites' => '建造指挥中心设施需要政府中心 3 级、指挥中心建筑 3 级和行星船坞 4 级。',
            'feature_commander_msg_build_in_progress' => '指挥中心设施升级已在进行中。',
            'feature_commander_build_before_refresh' => '请先在本页建造指挥中心设施，再刷新候选人。',
            'feature_commander_no_candidates' => '暂无候选人。请先在本页建造指挥中心设施，再刷新。',
            'lm_overview' => '概览',
            'lm_buildings' => '基建',
            'lm_shipshard' => '船坞',
            'res_name_904' => '硅尘',
            'vt_res_904' => '硅尘',
            'gl_resource904' => '硅尘',
            'lm_messages' => '收件箱',
            'lm_galaxy' => '银河',
            'ui_nav_planet' => '星球',
            'ui_nav_network' => '网络',
            'ui_nav_comms' => '通讯',
            'ui_nav_coming_soon' => '即将开放',
            'ui_production' => '生产',
            'soft_currency' => $soft,
            'tech_soft_currency' => $soft,
            'page_command_goals' => '指挥',
            'gl_planet_abandoned' => '弃置',
            'sys_colo_abandoned' => '目标坐标处于弃置冷却，暂时无法殖民：%s',
            // resource-bar tooltips (glass tile header)
            'ui_res_hourly' => '每小时产量',
            'ui_res_storage' => '仓储',
            'ui_energy_total' => '总电能',
            'ui_energy_used' => '已用电能',
            'ui_nav_ranking' => '排行榜',
            'ui_nav_bookmarks' => '书签',
            'ui_speed_production' => '产量倍速',
            'ui_speed_research' => '研究倍速',
            'ui_speed_building' => '建造倍速',
            'ui_speed_fleet' => '舰队倍速',
        ];
    }

    /**
     * Replacement tutorial copy for the new-economy path. States the rules
     * directly; does not compare an external game; does not ask the player
     * to recruit officers or spend a closed currency.
     *
     * @return array{tutorial_title: array<string, string>, tutorial_text: array<string, string>}
     */
    public static function tutorialCopy(): array
    {
        return [
            'tutorial_title' => [
                'step1' => '先把矿场转起来',
            ],
            'tutorial_text' => [
                'step1' => '你的目标：尽可能多地获得积分。每花费 1,000 资源当量就能获得 1 积分，最好的来源是你自己的矿场。<br><br>'
                    . '先建一座光伏阵列，再升级金属矿和晶体矿。每颗星球另有行星辐射 +20 电能，避免开局没电。电能不足时，四矿实际产量会再乘电能比。<br><br>'
                    . '四矿共用一座资源仓库，按份额分配容量。账号级软通货是星徽，不能存进仓库，也不能被舰队直接掠夺。<br><br>'
                    . '在建筑菜单中升级这些建筑。点击建筑名称可以查看下一级效果。',
                'step3' => '掠夺其他玩家的星球是另一种获取资源的方式——你也可能被掠夺。所以，建造你的第一批防御吧！<br><br>'
                    . '哪怕是少量防御，也能在夜里保护你的产出。进攻者必须先突破防御才能掠夺，且只能带走地堡以外的库存。<br><br>'
                    . '在船坞的防御标签页中建造防御设施。你需要船坞，并且可能消耗重氢作为燃料。',
            ],
        ];
    }

    public static function shouldApply(int $universe): bool
    {
        return UniverseRuleset::for($universe)->hasNewEconomy();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function apply(array $data, int $universe = 1): array
    {
        if (!self::shouldApply($universe)) {
            return $data;
        }

        $names = self::techNames();
        foreach (['tech', 'shortNames'] as $section) {
            if (!isset($data[$section]) || !is_array($data[$section])) {
                $data[$section] = [];
            }
            foreach ($names as $id => $name) {
                $data[$section][$id] = $name;
                $data[$section][(string) $id] = $name;
            }
        }
        $desc = self::shortDescriptions();
        foreach (['shortDescription', 'longDescription'] as $section) {
            if (!isset($data[$section]) || !is_array($data[$section])) {
                $data[$section] = [];
            }
            foreach ($desc as $id => $text) {
                $data[$section][$id] = $text;
                $data[$section][(string) $id] = $text;
            }
        }

        $tutorial = self::tutorialCopy();
        foreach ($tutorial as $section => $rows) {
            if (!isset($data[$section]) || !is_array($data[$section])) {
                $data[$section] = [];
            }
            foreach ($rows as $key => $text) {
                $data[$section][$key] = $text;
            }
        }

        foreach (self::extraKeys() as $key => $value) {
            $data[$key] = $value;
        }

        $data = self::walk($data);

        // 921 is the closed currency; never rename it to 星徽.
        if (isset($data['tech']) && is_array($data['tech'])) {
            $data['tech'][921] = '（已关闭）';
            $data['tech']['921'] = '（已关闭）';
        }
        if (isset($data['shortNames']) && is_array($data['shortNames'])) {
            $data['shortNames'][921] = '（已关闭）';
            $data['shortNames']['921'] = '（已关闭）';
        }

        return $data;
    }

    /**
     * Apply overlay to a live Language object once the universe is known.
     */
    public static function applyTo(object $language, int $universe): void
    {
        if (!self::shouldApply($universe) || !method_exists($language, 'addData')) {
            return;
        }
        $container = [];
        if ($language instanceof \ArrayAccess) {
            foreach (['tech', 'shortNames', 'shortDescription', 'longDescription', 'tutorial_title', 'tutorial_text', 'Achievement_names', 'Achievement_text'] as $key) {
                if (isset($language[$key])) {
                    $container[$key] = $language[$key];
                }
            }
        }
        $overlaid = self::apply($container, $universe);
        $language->addData($overlaid);
        foreach (self::extraKeys() as $key => $value) {
            $language[$key] = $value;
        }
    }

    /**
     * @param mixed $node
     * @return mixed
     */
    private static function walk(mixed $node): mixed
    {
        if (is_string($node)) {
            return self::rewrite($node);
        }
        if (!is_array($node)) {
            return $node;
        }
        $out = [];
        foreach ($node as $k => $v) {
            $out[$k] = self::walk($v);
        }

        return $out;
    }

    public static function rewrite(string $text): string
    {
        // Do not rewrite internal column names inside already-overlaid short tokens
        // when the whole string is a locked name.
        if ($text === '重氢' || $text === '金属' || $text === '晶体' || $text === '硅尘' || $text === '电能' || $text === '星徽') {
            return $text;
        }
        foreach (self::phrases() as $from => $to) {
            $text = str_replace($from, $to, $text);
        }
        // Guard: the old typo syllable must never survive this overlay.
        $text = str_replace("\u{6C16}" . '雾', '重氢', $text);
        $text = str_replace("\u{6C18}" . '雾', '重氢', $text);

        return $text;
    }
}
