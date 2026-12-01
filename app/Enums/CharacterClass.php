<?php

namespace OGame\Enums;

enum CharacterClass: int
{
    case COLLECTOR = 1;
    case GENERAL = 2;
    case DISCOVERER = 3;

    public const MINE_MULTIPLIER = 1.25;
    public const ENERGY_MULTIPLIER = 1.10;
    public const TRANSPORT_SPEED = 2.0;
    public const TRANSPORT_CAPACITY = 1.25;
    public const CRAWLER_MULTIPLIER = 1.5;
    public const CRAWLER_OVERLOAD = 150;
    public const COMBAT_SPEED = 2.0;
    public const RECYCLER_SPEED = 2.0;
    public const FUEL_MULTIPLIER = 0.5;
    public const SALVAGE_CAPACITY = 1.20;
    public const COMBAT_LEVELS = 2;
    public const FLEET_SLOTS = 2;
    public const MOON_FIELDS = 5;
    public const RESEARCH_TIME = 0.75;
    public const PLANET_SIZE = 1.10;
    public const EXPEDITION_SLOTS = 2;
    public const ENEMY_CHANCE = 0.5;
    public const PHALANX_RANGE = 1.20;
    public const INACTIVE_LOOT = 0.75;

    /**
     * Get the display name of the character class.
     */
    public function getName(): string
    {
        return match($this) {
            self::COLLECTOR => 'Collector',
            self::GENERAL => 'General',
            self::DISCOVERER => 'Discoverer',
        };
    }

    /**
     * Get the machine name (CSS class) of the character class.
     */
    public function getMachineName(): string
    {
        return match($this) {
            self::COLLECTOR => 'miner',
            self::GENERAL => 'warrior',
            self::DISCOVERER => 'explorer',
        };
    }

    /**
     * Get the class-specific ship ID.
     */
    public function getClassShipId(): int
    {
        return match($this) {
            self::COLLECTOR => 217, // Crawler
            self::GENERAL => 218, // Reaper
            self::DISCOVERER => 219, // Pathfinder
        };
    }

    /**
     * Get the class-specific ship name.
     */
    public function getClassShipName(): string
    {
        return __('t_resources.'.$this->shipKey().'.title');
    }

    private function shipKey(): string
    {
        return match ($this) {
            self::COLLECTOR => 'crawler',
            self::GENERAL => 'reaper',
            self::DISCOVERER => 'pathfinder',
        };
    }

    /**
     * Get the cost to change to this class (in Dark Matter).
     */
    public function getChangeCost(): int
    {
        return 500000;
    }

    /**
     * Get all character class bonuses as an array.
     *
     * @return array<int, string>
     */
    public function getBonuses(): array
    {
        $percent = static fn (float $factor): int => (int) round(abs($factor - 1) * 100);
        $bonuses = match ($this) {
            self::COLLECTOR => [
                'mines' => ['n' => $percent(self::MINE_MULTIPLIER)],
                'energy' => ['n' => $percent(self::ENERGY_MULTIPLIER)],
                'transport_speed' => ['n' => $percent(self::TRANSPORT_SPEED)],
                'transport_capacity' => ['n' => $percent(self::TRANSPORT_CAPACITY)],
                'crawler_bonus' => ['n' => $percent(self::CRAWLER_MULTIPLIER), 'ship' => $this->getClassShipName()],
                'overload' => ['n' => self::CRAWLER_OVERLOAD, 'ship' => $this->getClassShipName()],
            ],
            self::GENERAL => [
                'combat_speed' => ['n' => $percent(self::COMBAT_SPEED)],
                'recycler_speed' => ['n' => $percent(self::RECYCLER_SPEED), 'ship' => __('t_resources.recycler.title')],
                'fuel' => ['n' => $percent(self::FUEL_MULTIPLIER)],
                'salvage_capacity' => ['n' => $percent(self::SALVAGE_CAPACITY), 'first' => __('t_resources.recycler.title'), 'second' => __('t_resources.pathfinder.title')],
                'manoeuvre' => ['fighter' => __('t_resources.light_fighter.title'), 'target' => __('t_resources.deathstar.title')],
                'wreckage' => [],
                'combat_levels' => ['n' => self::COMBAT_LEVELS],
                'fleet_slots' => ['n' => self::FLEET_SLOTS],
                'moon_fields' => ['n' => self::MOON_FIELDS],
                'speed_settings' => [],
            ],
            self::DISCOVERER => [
                'research_time' => ['n' => $percent(self::RESEARCH_TIME)],
                'expedition_yield' => [],
                'planet_size' => ['n' => $percent(self::PLANET_SIZE)],
                'debris' => [],
                'expedition_slots' => ['n' => self::EXPEDITION_SLOTS],
                'encounters' => ['n' => $percent(self::ENEMY_CHANCE)],
                'scan' => ['n' => $percent(self::PHALANX_RANGE), 'facility' => __('t_resources.sensor_phalanx.title')],
                'loot' => ['n' => (int) round(self::INACTIVE_LOOT * 100)],
            ],
        };
        $lines = [];
        foreach ($bonuses as $key => $values) {
            $lines[] = __('t_class.bonuses.'.$key, $values);
        }
        return $lines;
    }

    /**
     * Get the ship description for this class.
     */
    public function getShipDescription(): string
    {
        return __('t_resources.'.$this->shipKey().'.description_long');
    }
}
