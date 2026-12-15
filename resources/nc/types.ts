export interface Planet { id: number; name: string; coordinates: string; moon: boolean }
export type Price = Record<'metal' | 'crystal' | 'deuterium' | 'energy', number>
export type QueueKind = 'building' | 'research' | 'unit'
export interface QueueItem {
  id: number; objectId: number; title: string; planetId: number; planetName: string; coordinates: string; active: boolean
  endsAt: number | null; nextUnitAt: number | null; total: number; level: number | null
  amount: number | null; secondsPerUnit: number | null; downgrade: boolean; halved: boolean; cost: number | null
}
export interface AstrophysicsDefinition { colonyDivisor: number; expeditionExponent: number }
export interface EngineStage { id: number; level: number; baseSpeed: number | null }
export interface EngineDefinition { base: EngineStage; upgrades: EngineStage[] }
export interface Rapidfire { id: number; amount: number }
export type ObjectPricing = Pick<ObjectDefinition, 'unit' | 'basePrice' | 'factor' | 'roundNearest100'>
export interface GameObject extends ObjectPricing {
  rapidfire?: Rapidfire[]
  unitCategory?: 'combat' | 'civil' | 'defense' | 'missile' | null
  engine?: EngineDefinition | null
  astrophysics?: AstrophysicsDefinition | null
  plasma?: Record<'metal' | 'crystal' | 'deuterium', number> | null
  id: number; name: string; title: string; description: string; descriptionLong?: string | null
  group: 'resources' | 'facilities' | 'research'; level: number
  blockedReason?: string | null; energyAvailable?: number
  kind?: TechnologyKind; queuedAmount?: number; unitLimit?: number | null
  buildingInfo?: BuildingDefinition | null; consumesField?: boolean
  target: number; price: Price; duration: number; reason: string | null; maxAmount: number
  requirements: { id: number; title: string; level: number; current: number; group?: GameObject['group']; kind?: TechnologyKind; viewable?: boolean }[]
  downgrade: { target: number; price: Price; duration: number; reason: string | null; quote: string; blockedReason?: string | null } | null
  missiles: { used: number; max: number } | null
}
export interface Fleet {
  id: number; sender_player_name: string; destination_name: string; destination_type: number
  hold_duration: number; can_extend: boolean; deut_cost_per_hour: number; costs: number[]
  ships: Record<string, { title: string; amount: number }>
}
export interface Snapshot {
  management: {
    revision: string; home: boolean; canAbandon: boolean; moonName: string | null
    move: { id: number; target: string; end: number } | null
    cost: number; duration: number; cooldown: number; readyAt: number | null; blockers: string[]
  }
  productionInformation?: { basic: Price; rows: Record<number, Price>; breakdown?: { basic: Price; rows: Record<number, Price>; bonuses: { key: string; title: string; production: Price; fixed: Price }[] }; factor: number; energyProduction: number; energyConsumption: number; activeCrawlers: number; maxCrawlers: number }
  energyProduction?: number
  receivedAt?: number
  buildingInformation?: BuildingContext
  unitCapacity?: UnitCapacity
  technology?: Record<number, TechnologyObject>
  serverTime: number; userId: number; locale: string; csrf: string; planet: Planet; planets: Planet[]; vacation: boolean
  fields: { used: number; max: number }
  resources: Record<string, { amount: number; rate: number; capacity: number | null }>
  queues: Record<QueueKind, QueueItem[]>
  fleet: { hostile: number; neutral: number; friendly: number; eventTime: number; eventText: string }
  objects: GameObject[]
  production: { id: number; title: string; value: number; max: number }[]
  facilities?: FacilityState
  depot: Fleet[] | null
  jump: { readyAt: number; defaultTarget: number | null; targets: (Planet & { readyAt: number })[]; ships: { id: number; title: string; amount: number }[] } | null
}
export interface Boot {
  planetLabels: Record<string, string>
  csrf: string; locale: string; locales: string[]; messages: Record<string, string>
  user: { id: number; name: string } | null; planets: Planet[]; initialPlanet: number | null
}
export interface Wreck {
  id: number; revision: string; status: 'active' | 'blocked' | 'repairing' | 'completed'
  expires: number; start: number | null; end: number | null; late: boolean
  ships: { name: string; count: number }[]
}
export interface FacilityState {
  dock?: { level: number; fields: Wreck[]; labels: Record<string, string> }
  missiles?: { ipm: string; abm: string; ipmError: string; abmError: string }
  scanner?: {
    galaxy: number; system: number; systems: number; positions: number; level: number; range: number
    cost: number; required: string; use: string; outOfRange: string; insufficient: string
  }
}
export interface Scan {
  target: string; time: number
  rows: { mission: string; returning: boolean; arrival: number; direction: string; from: string; to: string; count: number; speed: number }[]
}
export interface Action {
  facility?: boolean; onResult?: (data: { scan?: Scan }) => void
  name: string; body: Record<string, unknown>; title: string; detail?: string; target?: string
  price?: Price; darkMatter?: number; confirm?: boolean
}
declare global { interface Window { __NC__: Boot } }

export type TechnologyKind = 'building' | 'station' | 'research' | 'ship' | 'defense'
export interface ObjectDefinition {
  rapidfire?: Rapidfire[]
  unitCategory?: 'combat' | 'civil' | 'defense' | 'missile' | null
  engine?: EngineDefinition | null
  astrophysics?: AstrophysicsDefinition | null
  plasma?: Record<'metal' | 'crystal' | 'deuterium', number> | null
  kind?: TechnologyKind
  unitRules?: { maxOwned: number | null; siloSlots: number } | null
  id: number; name: string; title: string; description: string; descriptionLong?: string | null; group: GameObject['group']; unit: boolean
  buildingInfo?: BuildingDefinition | null; consumesField?: boolean; planetTypes?: number[]
  basePrice: Price; factor: number; roundNearest100: boolean; integrity: number; productionEnergy: boolean
  requirements: { id: number; level: number }[]
}
export interface Catalog { version: string; locale: string; objects: Record<number, ObjectDefinition> }
export interface CalculationContext {
  robotics: number; nanites: number; shipyard: number; economySpeed: number; researchSpeed: number
  researchMultiplier: number; technocrat: boolean; energyProduction: number
}
export interface CompactObject {
  id: number; level: number; target: number; reason: string | null; researchLab: number
  requirements: { id: number; current: number }[]; missiles: GameObject['missiles']
  downgrade: Omit<NonNullable<GameObject['downgrade']>, 'duration'> | null
}
export interface CompactSnapshot extends Omit<Snapshot, 'objects' | 'queues' | 'production' | 'technology'> {
  technology?: Record<number, TechnologyState>
  format: 2; catalogVersion: string; calculation: CalculationContext
  objects: CompactObject[]; queues: Record<QueueKind, Omit<QueueItem, 'title'>[]>
  production: Omit<Snapshot['production'][number], 'title'>[]
}

export interface BuildingDefinition {
  production?: Partial<Record<keyof Price, { coefficient: number; growth: number; temperature?: boolean; energyResearch?: boolean }>>
  storage?: { resource: keyof Price; base: number; factor: number; exponent: number; divisor: number }
}
export interface BuildingContext {
  percentages?: Record<number, number>
  economySpeed: number; temperature: number; energyResearch: number; plasma: number
  positionBonus: Record<string, number>; engineer: boolean; geologist: boolean; staff: boolean
  mineBonus: number; energyBonus: number; trader: boolean; crawlerBonus: number; itemPercent: Record<string, number>
}

export interface TechnologyState { level: number; planetAllowed: boolean; classAllowed: boolean }
export interface TechnologyObject extends ObjectDefinition, TechnologyState { kind: TechnologyKind }

export interface UnitCapacity {
  queued: Record<number, number>
  silo: { capacity: number; interplanetary: number; interceptor: number }
  queueEndsAt: number; orderUntil: number
}
