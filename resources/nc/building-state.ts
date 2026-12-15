import type { BuildingContext, BuildingDefinition, GameObject, Price } from './types'

/** 原版技术信息口径：当前设置与当前修正，缺电因子固定为 1，不预测其它建筑升级。 */
export function buildingValues(definition: BuildingDefinition, level: number, context: BuildingContext, percentage: number): Partial<Price> {
  if (definition.storage) {
    const rule = definition.storage
    const capacity = rule.base * Math.floor(rule.factor * Math.exp(rule.exponent * level / rule.divisor))
    return { [rule.resource]: Math.floor(capacity * (context.trader ? 1.1 : 1)) }
  }
  const result: Partial<Price> = {}
  for (const key of ['metal', 'crystal', 'deuterium', 'energy'] as const) {
    const rule = definition.production?.[key]
    if (!rule) continue
    const growth = rule.growth + (rule.energyResearch ? context.energyResearch * 0.01 : 0)
    let mine = rule.coefficient * level * growth ** level
    if (rule.temperature) mine *= 1.44 - 0.004 * context.temperature
    // 重氢先乘宇宙速度再乘开工比例；其它矿产遵循原函数的相反顺序。
    mine = key === 'deuterium' ? mine * context.economySpeed * percentage
      : key === 'energy' ? mine * percentage : mine * percentage * context.economySpeed
    const slot = key === 'energy' ? 0 : Math.floor(mine * ((context.positionBonus[key] ?? 1) - 1))
    const base = mine + slot
    const positive = mine > 0
    let total = mine
    if (positive && key !== 'energy') total += Math.floor(base * ({ metal: 0.01, crystal: 0.0066, deuterium: 0.0033 }[key]) * context.plasma)
    total += slot
    if (positive) {
      if (key === 'energy' && context.engineer) total += Math.floor(mine * 0.1)
      if (key !== 'energy' && context.geologist) total += Math.floor(base * 0.1)
      const classBonus = key === 'energy' ? context.energyBonus : context.mineBonus
      if (classBonus > 1) total += Math.floor((key === 'energy' ? mine : base) * (classBonus - 1))
      if (context.trader) total += Math.floor(base * 0.05)
      if (key !== 'energy') total += Math.floor(base * context.crawlerBonus)
      if (context.staff) total += Math.floor((key === 'energy' ? mine : base) * 0.02)
      if (key !== 'energy') total += Math.floor(base * (context.itemPercent[key] ?? 0) / 100)
    }
    result[key] = key === 'energy' ? Math.floor(total) : Math.ceil(total)
  }
  return result
}

export function usesLastField(object: GameObject, fields: { used: number; max: number }): boolean {
  return !!object.consumesField && !object.unit && object.group !== 'research'
    && ![33, 41].includes(object.id) && fields.used + 1 >= fields.max
}
