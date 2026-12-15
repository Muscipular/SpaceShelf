import { minerals, type Counts, type Result, type Side, type Simulation } from './simulator-state'

type Unit = Simulation['units'][number]
type Survivors = Record<number, { amount: number }>
type Summary = [number, Survivors, Survivors] | null
interface Engine {
  memory: WebAssembly.Memory
  buffer(size: number): number
  simulate(low: number, high: number): number
}

const encoder = new TextEncoder()
const decoder = new TextDecoder()
const resources = () => ({ metal: 0, crystal: 0, deuterium: 0 })
const boost = (base: number, percentage: number) => base + Math.floor(base * percentage / 100)

function fleet(input: Simulation, side: Side) {
  const player = input[side]
  const tech = player.research
  const bonus = input.classes.find(item => item.id === player.classId)!.bonus + player.bonus
  const units = input.units.filter(unit => player.units[unit.key] > 0).map(unit => {
    const laser = ['light_laser', 'heavy_laser'].includes(unit.key) ? tech.laser_technology : 0
    return [unit.id, {
      unit_id: unit.id, amount: player.units[unit.key], rapidfire: unit.rapidfire,
      attack_power: boost(unit.attack, 10 * (tech.weapon_technology + bonus + laser)),
      shield_points: boost(unit.shield, 10 * (tech.shielding_technology + bonus)),
      hull_plating: Math.floor(boost(unit.structure, 10 * (tech.armor_technology + bonus)) / 10),
    }] as const
  })
  return { fleet_mission_id: side === 'attacker' ? 1 : 0, owner_id: side === 'attacker' ? 1 : 2, units: Object.fromEntries(units) }
}

// 与 LootService 一致，先按出发货舱均分，再按金属、晶体、重氢顺序受幸存货舱限制。
function cargoShares(stock: Counts, percentage: number, capacity: number) {
  const available = minerals.map(key => stock[key] * (percentage / 100))
  const share = available.map(value => Math.min(value, Math.floor(capacity / 3)))
  for (let pass = 0; pass < 3; pass++) {
    const remaining = capacity - (share[0] + share[1] + share[2])
    const open = available.filter((value, index) => value > share[index]).length
    if (!open || remaining <= 0) break
    available.forEach((value, index) => { share[index] = Math.min(value, share[index] + remaining / open) })
  }
  return share.map(Math.floor)
}

function repaired(unit: Unit, lost: number, rate: number) {
  if (!lost || !rate || unit.group !== 'defense') return 0
  let count = rate === 100 ? lost : 0
  if (rate < 100) for (let i = 0; i < lost; i++) if (Math.random() * 100 < rate) count++
  return ['small_shield_dome', 'large_shield_dome'].includes(unit.key) ? Math.min(1, count) : count
}

export function prepare(module: WebAssembly.Instance, input: Simulation) {
  const wasm = module.exports as unknown as Engine
  const { attacker, defender, rules } = input
  const profession = input.classes.find(item => item.id === attacker.classId)!
  const attack = fleet(input, 'attacker')
  const defense = fleet(input, 'defender')
  const encode = () => encoder.encode(JSON.stringify({ attacker_fleets: [attack], defender_fleets: [defense] }))
  const base = encode()
  let special: Uint8Array | undefined
  const star = input.units.find(unit => unit.key === 'deathstar')
  if (star && profession.hamill > 0 && attacker.units.light_fighter && defender.units.deathstar) {
    const target = defense.units[star.id]
    if (target.amount === 1) delete defense.units[star.id]
    else defense.units[star.id] = { ...target, amount: target.amount - 1 }
    special = encode()
  }
  const cargo: Counts = {}
  let capacity = 0
  for (const unit of input.units) {
    if (!attacker.units[unit.key]) continue
    const bonus = [202, 203].includes(unit.id) ? profession.transporter : [209, 219].includes(unit.id) ? profession.recycler : 0
    cargo[unit.key] = boost(unit.cargo, attacker.research.hyperspace_technology * 5) + Math.floor(unit.cargo * bonus / 100)
    capacity += cargo[unit.key] * attacker.units[unit.key]
  }
  const shares = input.resources && cargoShares(input.resources, profession.loot, capacity)
  return (runs: number): Result => {
    const result: Result = { runs, attacker: 0, defender: 0, draw: 0, rounds: 0, moonChance: input.moonless ? 0 : null,
      lootPercentage: profession.loot, loot: shares ? resources() : null, debris: resources(),
      attackerUnitsLost: {}, defenderUnitsLost: {}, attackerResourceLoss: resources(), defenderResourceLoss: resources() }
    const seeds = crypto.getRandomValues(new Uint32Array(2 * runs))
    for (let i = 0; i < runs; i++) {
      const hamill = special && Math.random() * profession.hamill < 1
      const bytes = hamill ? special! : base
      const pointer = wasm.buffer(bytes.length)
      new Uint8Array(wasm.memory.buffer, pointer, bytes.length).set(bytes)
      const size = wasm.simulate(seeds[i * 2], seeds[i * 2 + 1])
      if (!size) throw new Error('WASM')
      const summary: Summary = JSON.parse(decoder.decode(new Uint8Array(wasm.memory.buffer, wasm.buffer(0), size)))
      result.rounds += summary?.[0] ?? 0
      let attackers = 0, defenders = 0, free = 0, debris = 0
      for (const unit of input.units) {
        const { key, id } = unit
        const a = attacker.units[key] ?? 0, d = defender.units[key] ?? 0
        if (!a && !d) continue
        const leftA = summary ? summary[1][id]?.amount ?? 0 : a
        const leftD = summary ? summary[2][id]?.amount ?? 0 : d - (hamill && unit === star ? 1 : 0)
        attackers += leftA
        defenders += leftD
        free += leftA * (cargo[key] ?? 0)
        const lossA = a - leftA, lossD = d - leftD
        result.attackerUnitsLost[key] = (result.attackerUnitsLost[key] ?? 0) + lossA
        result.defenderUnitsLost[key] = (result.defenderUnitsLost[key] ?? 0) + lossD
        const destroyed = lossA + lossD - repaired(unit, lossD, rules.repair)
        for (const resource of minerals) {
          const cost = unit.price[resource]
          result.attackerResourceLoss[resource] += lossA * cost
          result.defenderResourceLoss[resource] += lossD * cost
          if (resource === 'deuterium' && !rules.deuterium) continue
          const amount = Math.floor(cost * destroyed * (rules[unit.group] / 100))
          result.debris[resource] += amount
          debris += amount
        }
      }
      result[!attackers ? 'defender' : !defenders ? 'attacker' : 'draw']++
      if (result.moonChance !== null) result.moonChance += Math.min(rules.maxMoon, Math.floor(debris / 100000))
      if (!defenders && result.loot && shares) {
        for (const [index, key] of minerals.entries()) {
          const amount = Math.min(free, shares[index])
          result.loot[key] += amount
          free -= amount
        }
      }
    }
    return result
  }
}
