import { parseResourceAmount } from './fleet-state'

export type Counts = Record<string, number>
export type Fields = Record<string, string>
export type Side = 'attacker' | 'defender'
export type Group = 'ships' | 'defense' | 'research'
export const minerals = ['metal', 'crystal', 'deuterium'] as const
export const groups: Group[] = ['research', 'ships', 'defense']
export const labels = { ships: 'fleetShips', defense: 'defense', research: 'research' }
export interface Summary { id: number; player: string; time: number | null; type: number; coordinates: string }
export interface Report extends Summary {
  classId: number | null; research: Counts | null; ships: Counts | null; defense: Counts | null; resources: Counts | null
}
export interface Config {
  units: { key: string; id: number; title: string; group: 'ships' | 'defense'; fly: boolean
    attack: number; shield: number; structure: number; cargo: number; price: Counts; rapidfire: Counts }[]
  tech: { key: string; title: string }[]
  classes: { id: number; title: string; bonus: number; loot: number; transporter: number; recycler: number; hamill: number }[]
  rules: { repair: number; maxMoon: number; ships: number; defense: number; deuterium: boolean }
  runs: { count: number; limit: number }[]
  reports: Summary[]
  own: { classId: number; bonus: number; ships: Counts; research: Counts }
}
export interface Draft {
  units: Fields; research: Fields; bonus: number; classId: number
}
export interface Result {
  runs: number; rounds: number; attacker: number; defender: number; draw: number
  attackerUnitsLost: Counts; defenderUnitsLost: Counts
  attackerResourceLoss: Counts; defenderResourceLoss: Counts; debris: Counts
  loot: Counts | null; lootPercentage: number; moonChance: number | null
}
export type Simulation = Pick<Config, 'units' | 'rules' | 'classes'> & {
  attacker: NonNullable<ReturnType<typeof parseSide>>
  defender: NonNullable<ReturnType<typeof parseSide>>
  resources: Counts | null; moonless: boolean
}

export function mergeResults(sum: Result, batch: Result) {
  for (const key of ['runs', 'rounds', 'attacker', 'defender', 'draw'] as const) sum[key] += batch[key]
  if (sum.moonChance !== null && batch.moonChance !== null) sum.moonChance += batch.moonChance
  for (const key of ['attackerUnitsLost', 'defenderUnitsLost', 'attackerResourceLoss', 'defenderResourceLoss', 'debris', 'loot'] as const) {
    const counts = sum[key]
    if (counts) for (const [name, value] of Object.entries(batch[key] ?? {})) counts[name] = (counts[name] ?? 0) + value
  }
}

export function keys(config: Config, group: Group, side: Side) {
  if (group === 'research') return config.tech.map(item => item.key)
  return config.units.filter(item => item.group === group && (side === 'defender' || item.fly)).map(item => item.key)
}

export function draft(config: Config, side: Side, report?: Report): Draft {
  const source = side === 'attacker' ? config.own : report
  function fields(group: Group): Fields {
    const values = group === 'defense' ? report?.defense : source?.[group]
    // 报告按组记录探测结果。已探测组中省略的单位或科技表示零。
    return Object.fromEntries(keys(config, group, side).map(key => [key, report && values == null ? '' : String(values?.[key] ?? 0)]))
  }
  return { units: { ...fields('ships'), ...fields('defense') }, research: fields('research'),
    classId: source?.classId ?? 0, bonus: side === 'attacker' ? config.own.bonus : 0 }
}

export function amount(value: string, tech = false): number | null {
  if (!value?.trim()) return null
  if (tech) return /^\d+$/.test(value) && Number(value) <= 100 ? Number(value) : null
  return parseResourceAmount(value)
}

export function numbers(fields: Fields, tech = false): Counts | null {
  const result: Counts = {}
  for (const [key, value] of Object.entries(fields)) {
    const parsed = amount(value, tech)
    if (parsed === null) return null
    result[key] = parsed
  }
  return result
}

export function parseSide(side: Draft) {
  const units = numbers(side.units)
  const research = numbers(side.research, true)
  return units && research ? { ...side, units, research } : null
}
