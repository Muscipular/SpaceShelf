import type { CalculationContext, Catalog, CompactSnapshot, GameObject, ObjectDefinition, ObjectPricing, Price, Snapshot } from './types'

/** 本地数值仅用于显示；保留运输造成的超仓资源，避免校准时凭空丢失。 */
export function resourceAmount(value: { amount: number; rate: number; capacity: number | null }, elapsed: number): number {
  if (value.capacity === null) return value.amount
  const growth = value.rate * Math.max(0, elapsed)
  return value.rate >= 0
    ? Math.min(Math.max(value.capacity, value.amount), value.amount + growth)
    : Math.max(0, value.amount + growth)
}

/** 已经到期但尚未结算的事件等下一轮常规校准，避免循环触发快速轮询。 */
export function nextRefreshDelay(deadlines: (number | null)[], serverTime: number, ageMs: number): number | null {
  const next = deadlines.filter((time): time is number => time !== null && time > serverTime).sort((a, b) => a - b)[0]
  if (next === undefined) return null
  return Math.max(100, (next - serverTime) * 1000 - Math.max(0, ageMs) + 250)
}

/** 单位逐个完成只更新显示，整批完成才校准，避免一秒一艘时触发请求风暴。 */
export function remainingUnits(item: { amount: number | null; active: boolean; nextUnitAt: number | null; secondsPerUnit: number | null }, now: number): number {
  const amount = item.amount ?? 0
  if (!item.active || item.nextUnitAt === null || now < item.nextUnitAt) return amount
  return Math.max(0, amount - 1 - Math.floor((now - item.nextUnitAt) / Math.max(1, item.secondsPerUnit ?? 1)))
}

export function nextUnitSeconds(item: { amount: number | null; active: boolean; nextUnitAt: number | null; secondsPerUnit: number | null }, now: number): number | null {
  if (!item.active || item.nextUnitAt === null || remainingUnits(item, now) <= 0) return null
  if (item.nextUnitAt > now) return item.nextUnitAt - now
  const perUnit = Math.max(1, item.secondsPerUnit ?? 1)
  return perUnit - (now - item.nextUnitAt) % perUnit
}

const priceKeys = ['metal', 'crystal', 'deuterium', 'energy'] as const

/** 取整顺序与 ObjectService 一致，百位取整只用于金属、水晶、重氢。 */
export function objectPrice(definition: ObjectPricing, level: number): Price {
  const result = {} as Price
  for (const key of priceKeys) {
    let value = definition.unit ? definition.basePrice[key]
      : level <= 0 ? 0 : Math.floor(definition.basePrice[key] * definition.factor ** (level - 1))
    if (!definition.unit && definition.roundNearest100 && key !== 'energy') value = Math.round(value / 100) * 100
    result[key] = value
  }
  return result
}

export function objectDuration(definition: ObjectDefinition, level: number, context: CalculationContext, researchLab = 0): number {
  const price = objectPrice(definition, level)
  let seconds: number
  if (definition.group === 'research') {
    seconds = Math.trunc((price.metal + price.crystal) / (1000 * (1 + researchLab) * context.researchSpeed) * 3600)
    if (context.researchMultiplier !== 1) seconds = Math.trunc(seconds * context.researchMultiplier)
    if (context.technocrat) seconds = Math.trunc(seconds * 0.75)
  } else if (definition.unit) {
    seconds = Math.trunc(definition.integrity / (2500 * (1 + context.shipyard) * context.economySpeed * 2 ** context.nanites) * 3600)
  } else {
    const levelFactor = definition.name === 'nano_factory' ? 1 : Math.max(4 - level / 2, 1)
    seconds = Math.trunc((price.metal + price.crystal) / (2500 * levelFactor * (1 + context.robotics) * context.economySpeed * 2 ** context.nanites) * 3600)
  }
  return Math.max(1, seconds)
}

/** 字典版本已校验；缺失条目须报错，不能让价格或名称静默错位。 */
export function hydrateSnapshot(packet: CompactSnapshot, catalog: Catalog, receivedAt: number): Snapshot {
  const definition = (id: number) => {
    const value = catalog.objects[id]
    if (!value) throw new Error('Catalog entry missing: ' + id)
    return value
  }
  return {
    ...packet, receivedAt,
    energyProduction: packet.calculation.energyProduction,
    technology: packet.technology ? Object.fromEntries(Object.entries(packet.technology).map(([id, state]) => {
      const entry = definition(Number(id))
      if (!entry.kind || entry.requirements.some(required => !packet.technology?.[required.id])) throw new Error('Technology snapshot incomplete')
      return [id, { ...entry, ...state, kind: entry.kind }]
    })) : undefined,
    objects: packet.objects.map(item => {
      const entry = definition(item.id)
      const duration = objectDuration(entry, item.target, packet.calculation, item.researchLab)
      const capacity = packet.unitCapacity
      const queuedAmount = capacity?.queued[item.id] ?? 0
      let unitLimit: number | null = null
      if (entry.unit && capacity) {
        const used = (capacity.silo.interplanetary + (capacity.queued[503] ?? 0)) * 2 + capacity.silo.interceptor + (capacity.queued[502] ?? 0)
        const rule = entry.unitRules
        const countLimit = rule?.maxOwned !== null && rule?.maxOwned !== undefined ? rule.maxOwned - item.level - queuedAmount
          : rule?.siloSlots ? Math.floor((capacity.silo.capacity - used) / rule.siloSlots) : 2147483647
        const timeLimit = Math.floor((capacity.orderUntil - Math.max(packet.serverTime, capacity.queueEndsAt)) / duration)
        unitLimit = Math.max(0, Math.min(countLimit, timeLimit, 2147483647))
      }
      return {
        ...entry, ...item, queuedAmount, unitLimit, blockedReason: item.reason,
        price: objectPrice(entry, item.target), duration,
        maxAmount: entry.unit ? 0 : 1, energyAvailable: entry.productionEnergy ? packet.calculation.energyProduction : packet.resources.energy.amount,
        requirements: entry.requirements.map(required => ({
          ...required, title: definition(required.id).title,
          group: definition(required.id).group, kind: definition(required.id).kind,
          viewable: !definition(required.id).planetTypes?.length || definition(required.id).planetTypes!.includes(packet.planet.moon ? 3 : 1),
          current: item.requirements.find(value => value.id === required.id)?.current ?? 0,
        })),
        downgrade: item.downgrade ? { ...item.downgrade, blockedReason: item.downgrade.reason,
          duration: objectDuration(entry, item.downgrade.target + 1, packet.calculation) } : null,
      }
    }),
    production: packet.production.map(item => ({ ...item, title: definition(item.id).title })),
    queues: Object.fromEntries(Object.entries(packet.queues).map(([kind, items]) => [
      kind, items.map(item => ({ ...item, title: definition(item.objectId).title })),
    ])) as Snapshot['queues'],
  }
}

export function liveResources(snapshot: Snapshot, now: number): Record<string, number> {
  return Object.fromEntries(Object.entries(snapshot.resources).map(([name, value]) => [name, resourceAmount(value, now - snapshot.serverTime)]))
}

export function missingAmount(required: number, available = 0): number {
  return Math.max(0, Math.ceil(required - Math.ceil(available)))
}

export function canAfford(price: Price, resources: Record<string, number>): boolean {
  return priceKeys.every(key => price[key] <= 0 || price[key] <= Math.ceil(resources[key] ?? 0))
}

export function localObject(object: GameObject, resources: Record<string, number>): GameObject {
  const available: Record<string, number> = { ...resources, energy: object.energyAvailable ?? resources.energy }
  const limits = priceKeys.filter(key => object.price[key] > 0).map(key => Math.floor(Math.max(0, available[key] ?? 0) / object.price[key]))
  const maxAmount = object.unit ? object.blockedReason ? 0 : Math.max(0, Math.min(object.unitLimit ?? Number.MAX_SAFE_INTEGER, ...(limits.length ? limits : [0]))) : 1
  const reason = object.blockedReason ?? (object.unit && object.unitLimit === 0 ? 'unitLimitReached' : null) ?? (canAfford(object.price, available) && maxAmount > 0 ? null : 'resourcesLow')
  return {
    ...object, reason, maxAmount,
    downgrade: object.downgrade ? { ...object.downgrade,
      reason: object.downgrade.blockedReason ?? (canAfford(object.downgrade.price, resources) ? null : 'resourcesLow'),
    } : null,
  }
}

export function storageState(value: Snapshot['resources'][string], amount: number): { ratio: number; label: string | null; seconds: number | null } {
  const capacity = value.capacity ?? 0
  const ratio = capacity > 0 ? Math.min(1, Math.max(0, amount / capacity)) : 0
  if (value.rate < 0) return { ratio, label: amount <= 0 ? 'storageEmpty' : 'storageEmptyIn', seconds: amount > 0 ? amount / -value.rate : null }
  if (capacity > 0 && amount >= capacity) return { ratio, label: amount > capacity ? 'storageOverflow' : 'storageFull', seconds: null }
  return { ratio, label: value.rate > 0 && capacity > 0 ? 'storageFullIn' : null, seconds: value.rate > 0 && capacity > 0 ? (capacity - amount) / value.rate : null }
}
