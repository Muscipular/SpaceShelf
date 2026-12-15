export interface FleetSlots { fleet: { used: number; max: number }; expedition: { used: number; max: number } }
export interface FleetShip { id: number; title: string; amount: number; speed: number; cargo: number; fuelCapacity: number; fuel: number }
export interface Destination { id: number; name: string; galaxy: number; system: number; position: number; type: number }
export interface FleetConfig {
  serverTime: number; defaultProbes: number; slots: FleetSlots; ships: FleetShip[]; origin: Destination; destinations: Destination[]
  resources: Record<'metal' | 'crystal' | 'deuterium', number>; speeds: number[]; missionSpeeds: Record<number, number>
  fuelSpeed: number; fuelMultiplier: number; maxHolding: number; maxExpedition: number
  bounds: { galaxy: number; system: number; position: number }; vacation: boolean; hasAdmiral: boolean
}
export interface FleetInput {
  planet_id: number; ships: Record<number, number>; galaxy: number; system: number; position: number; type: number
  mission: number; speed: number; hours: number; metal: number; crystal: number; deuterium: number
}
export interface FleetTarget {
  distance: number; fuelFactor: number; flightFactors: Record<number, number>
  missions: { id: number; title: string; available: boolean; reason: string | null }[]
}
export interface FleetQuote { fuel: number; cargo: number; fuelCapacity: number; duration: number }
export interface FleetPreview extends FleetQuote { token: string; expiresAt: number }
export interface Movement {
  id: number; own: boolean; mission: string; status: 'friendly' | 'neutral' | 'hostile'; phase: string
  from: { id: number | null; name: string; coordinates: string; type: number }; to: Movement['from']
  journey?: { departureAt: number | null; arrivalAt: number | null; holdingUntil: number | null; recallAt: number | null
    returnAt: number | null; returnExpected: boolean; arrivalDone: boolean; holdingDone: boolean }
  nextAt: number; departedAt: number; canRecall: boolean; count: number | null
  ships: { id: number; title: string; amount: number | null }[]; cargo: Record<string, number> | null
}
export interface FleetMovements { serverTime: number; slots: FleetSlots; movements: Movement[] }

/** 与 FleetMissionService 相同的正数取整及顺序；实际派遣仍由服务端重算并验证。 */
export function fleetEstimate(config: FleetConfig, target: FleetTarget, input: FleetInput): FleetQuote | null {
  const ships = config.ships.filter(ship => input.ships[ship.id] > 0)
  if (!ships.length || !target.flightFactors[input.mission] || input.speed <= 0) return null
  const flightTime = (factor: number, universeSpeed: number) => Math.max(1, Math.round(
    (35000 / input.speed * Math.sqrt(target.distance * 10 / Math.min(...ships.map(ship => ship.speed * factor))) + 10) / universeSpeed,
  ))
  const duration = flightTime(target.flightFactors[input.mission], config.missionSpeeds[input.mission])
  const fuelDuration = flightTime(target.fuelFactor, config.fuelSpeed)
  const speedValue = Math.max(0.5, fuelDuration * config.fuelSpeed - 10)
  let consumption = 0, holding = 0, cargo = 0, fuelCapacity = 0
  for (const ship of ships) {
    const amount = input.ships[ship.id]
    const speed = 35000 / speedValue * Math.sqrt(target.distance * 10 / (ship.speed * target.fuelFactor))
    consumption += Math.max(ship.fuel * amount * target.distance / 35000 * (speed / 10 + 1) ** 2, 1)
    holding += ship.fuel * amount * input.hours
    cargo += ship.cargo * amount
    fuelCapacity += ship.fuelCapacity * amount
  }
  const fuel = Math.trunc((Math.round(consumption) + (input.hours > 0 ? Math.max(Math.floor(holding / 10), 1) : 0)) * config.fuelMultiplier)
  return { duration, fuel, cargo: Math.trunc(cargo), fuelCapacity: Math.trunc(fuelCapacity) }
}

/** 缩写先按十进制整数换算，避免浮点乘法导致 1.001k 被误判成小数。 */
export function parseResourceAmount(value: string): number | null {
  const text = value.trim()
  if (!text) return 0
  if (text.length > 64) return null
  const match = /^(\d+(?:\.\d*)?|\.\d+)\s*([kmbg万亿]?)$/i.exec(text)
  if (!match) return null
  const [whole, fraction = ''] = match[1].split('.')
  const scales: Record<string, bigint> = { '': 1n, k: 1000n, m: 1000000n, b: 1000000000n, g: 1000000000n, 万: 10000n, 亿: 100000000n }
  const numerator = BigInt((whole || '0') + fraction) * scales[match[2].toLowerCase()]
  const denominator = 10n ** BigInt(fraction.length)
  if (numerator % denominator !== 0n) return null
  const amount = numerator / denominator
  return amount <= BigInt(Number.MAX_SAFE_INTEGER) ? Number(amount) : null
}
