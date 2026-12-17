<?php

namespace OGame\Services\Nc;

use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Services\ObjectService;

class Catalog
{
    private static array $localized = [];

    public static function data(): array
    {
        $locale = app()->getLocale();
        if (isset(self::$localized[$locale])) {
            return self::$localized[$locale];
        }
        $objects = [];
        $combatIds = array_column(ObjectService::getMilitaryShipObjects(), 'id');
        $driveNames = ['combustion_drive', 'impulse_drive', 'hyperspace_drive'];
        foreach (ObjectService::getObjects() as $object) {
            $unit = in_array($object->type, [GameObjectType::Ship, GameObjectType::Defense], true);
            $requirements = [];
            foreach ($object->requirements as $requirement) {
                $required = ObjectService::getObjectByMachineName($requirement->object_machine_name);
                $requirements[] = ['id' => $required->id, 'level' => $requirement->level];
            }
            $engine = null;
            if ($object->type === GameObjectType::Ship && $object->properties->speed->rawValue > 0) {
                $base = null;
                foreach ($object->requirements as $requirement) {
                    if (in_array($requirement->object_machine_name, $driveNames, true)) {
                        $base = ['id' => ObjectService::getResearchObjectByMachineName($requirement->object_machine_name)->id,
                            'level' => $requirement->level, 'baseSpeed' => $object->properties->speed->rawValue];
                    }
                }
                if ($base !== null) {
                    // 顺序与 SpeedPropertyService 一致：达到多个换装门槛时，最后一项优先。
                    $engine = ['base' => $base, 'upgrades' => array_map(fn ($upgrade) => [
                        'id' => ObjectService::getResearchObjectByMachineName($upgrade->object_machine_name)->id,
                        'level' => $upgrade->level, 'baseSpeed' => $upgrade->base_speed,
                    ], $object->properties->speed_upgrade ?? [])];
                }
            }
            $objects[$object->id] = [
                'id' => $object->id, 'name' => $object->machine_name, 'title' => $object->title,
                'description' => strip_tags($object->description),
                // 完整说明仍取自原版词条；转换为纯文本并保留段落，不在客户端执行 HTML。
                'descriptionLong' => trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:p|div|li)>~i', "\n", $object->description_long) ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'group' => $object->type === GameObjectType::Research ? 'research'
                    : (in_array($object->id, ClientState::RESOURCE_IDS, true) ? 'resources' : 'facilities'),
                'kind' => $object->type->value,
                'unitCategory' => $object->type === GameObjectType::Ship ? (in_array($object->id, $combatIds, true) ? 'combat' : 'civil')
                    : ($object->type === GameObjectType::Defense ? (in_array($object->id, [502, 503], true) ? 'missile' : 'defense') : null),
                'engine' => $engine,
                // 对应 ResearchObjects 的四舍五入殖民数量与向下取整远征数量，客户端按等级展示。
                'astrophysics' => $object->id === 124 ? ['colonyDivisor' => 2, 'expeditionExponent' => 0.5] : null,
                'plasma' => $object->id === 122 ? ['metal' => 100, 'crystal' => 66, 'deuterium' => 33] : null,
                'unitRules' => $unit ? ['maxOwned' => in_array($object->id, [407, 408], true) ? 1 : null,
                    'siloSlots' => $object->id === 503 ? 2 : ($object->id === 502 ? 1 : 0)] : null,
                'unit' => $unit, 'basePrice' => ClientState::price($object->price->resources),
                'factor' => $object->price->factor, 'roundNearest100' => $object->price->roundNearest100,
                'integrity' => $unit ? $object->properties->structural_integrity->rawValue : 0,
                'rapidfire' => $unit ? array_map(fn ($entry) => [
                    'id' => ObjectService::getUnitObjectByMachineName($entry->object_machine_name)->id,
                    'amount' => $entry->amount,
                ], $object->rapidfire ?? []) : [],
                'requirements' => $requirements,
                'productionEnergy' => in_array($object->machine_name, ['terraformer', 'space_dock'], true),
                'buildingInfo' => BuildingInformation::definition($object->id),
                'consumesField' => !$unit && $object->type !== GameObjectType::Research && $object->consumesPlanetField,
                'planetTypes' => array_map(fn ($type) => $type->value, $object->valid_planet_types),
            ];
        }
        $data = ['locale' => $locale, 'objects' => $objects];
        $data['version'] = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return self::$localized[$locale] = $data;
    }
}
