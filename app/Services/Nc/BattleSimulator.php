<?php

namespace OGame\Services\Nc;

use OGame\Enums\CharacterClass;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\ObjectService;
use OGame\Services\SettingsService;

class BattleSimulator
{
    public const TECH = ['weapon_technology', 'shielding_technology', 'armor_technology', 'hyperspace_technology', 'laser_technology'];
    private const RESOURCES = ['metal', 'crystal', 'deuterium'];

    public function __construct(private SettingsService $settings, private CharacterClassService $classes)
    {
    }

    private function units(): array
    {
        $units = [];
        foreach (FleetState::SHIPS as $name) {
            $units[$name] = 'ships';
        }
        foreach (ObjectService::getShipObjects() as $ship) {
            $units[$ship->machine_name] = 'ships';
        }
        foreach (ObjectService::getDefenseObjects() as $defense) {
            if (!in_array($defense->machine_name, ['anti_ballistic_missile', 'interplanetary_missile'], true)) {
                $units[$defense->machine_name] = 'defense';
            }
        }
        return $units;
    }

    // 模拟器只下发静态规则和单位字典，不接收玩家编辑后的编队。
    public function catalog(): array
    {
        $units = [];
        foreach ($this->units() as $name => $group) {
            $unit = ObjectService::getUnitObjectByMachineName($name);
            $properties = $unit->properties;
            $rapidfire = [];
            foreach ($unit->rapidfire as $target) {
                $rapidfire[ObjectService::getUnitObjectByMachineName($target->object_machine_name)->id] = $target->amount;
            }
            $price = [];
            foreach (self::RESOURCES as $key) {
                $price[$key] = $unit->price->resources->{$key}->get();
            }
            $units[] = [
                'key' => $name, 'id' => $unit->id, 'title' => $unit->title, 'group' => $group,
                'fly' => in_array($name, FleetState::SHIPS, true), 'price' => $price, 'rapidfire' => (object)$rapidfire,
                'attack' => $properties->attack->rawValue, 'shield' => $properties->shield->rawValue,
                'structure' => $properties->structural_integrity->rawValue, 'cargo' => $properties->capacity->rawValue ?? 0,
            ];
        }
        $classes = [];
        foreach ([0, ...array_column(CharacterClass::cases(), 'value')] as $id) {
            $user = new User();
            $user->character_class = $id;
            $classes[] = [
                'id' => $id, 'title' => CharacterClass::tryFrom($id)?->getName() ?? __('nc.classNone'),
                'bonus' => $this->classes->getAdditionalCombatResearchLevels($user),
                'loot' => (int)($this->classes->getInactiveLootPercentage($user) * 100),
                'transporter' => (int)(($this->classes->getTransporterCargoBonus($user) - 1) * 100),
                'recycler' => (int)(($this->classes->getRecyclerPathfinderCargoBonus($user) - 1) * 100),
                'hamill' => $this->classes->isGeneral($user) ? $this->settings->hamillManoeuvreChance() : 0,
            ];
        }
        return [
            'units' => $units, 'classes' => $classes,
            'tech' => array_map(fn ($key) => ['key' => $key, 'title' => ObjectService::getResearchObjectByMachineName($key)->title], self::TECH),
            'rules' => [
                'repair' => $this->settings->defenseRepairRate(), 'maxMoon' => $this->settings->maximumMoonChance(),
                'ships' => $this->settings->debrisFieldFromShips(), 'defense' => $this->settings->debrisFieldFromDefense(),
                'deuterium' => $this->settings->debrisFieldDeuteriumOn(),
            ],
            'runs' => [['count' => 10, 'limit' => 300000], ['count' => 50, 'limit' => 120000], ['count' => 300, 'limit' => 20000]],
        ];
    }
}
