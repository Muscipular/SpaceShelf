import { useMemo, useSyncExternalStore } from 'react'
import { missingAmount, objectPrice } from './state'
import type { GameObject, Price, Snapshot } from './types'

export const cargoKeys = ['metal', 'crystal', 'deuterium'] as const
export type Cargo = Pick<Price, (typeof cargoKeys)[number]>
export const stashLevels = [1, 2, 3] as const
export type StashLevels = (typeof stashLevels)[number]
export type StashPlan = { level: number; levels?: StashLevels } | { quantity: number }
export type StashItem = StashPlan & { id?: string; title: string; mode: 'all' | 'missing'; cargo: Cargo }

export function requiredCargo(object: GameObject, plan: StashPlan, available: Record<string, number>, resources: Snapshot['resources']) {
  const { metal, crystal, deuterium } = object.price
  const all = { metal, crystal, deuterium }
  if ('quantity' in plan) {
    for (const key of cargoKeys) all[key] *= plan.quantity
  } else {
    // 目标已跳过队列中的等级。逐级取整后再合计，整批需求只抵扣一次库存和产量。
    for (let offset = 1; offset < (plan.levels ?? 1); offset++) {
      const price = objectPrice(object, plan.level + offset)
      for (const key of cargoKeys) all[key] += price[key]
    }
  }
  const missing = { ...all }
  for (const key of cargoKeys) {
    const amount = available[key]
    // 只抵扣接下来五分钟能实际入库的完整单位，满仓、超仓或负产量时不抵扣。
    const { rate, capacity } = resources[key]
    const space = capacity === null ? 0 : capacity - amount
    const growth = Math.max(0, Math.floor(Math.min(space, rate * 5 * 60)))
    missing[key] = Math.max(0, missingAmount(all[key], amount) - growth)
  }
  return { all, missing }
}

export function validCargo(cargo: Cargo): boolean {
  return cargoKeys.every(key => Number.isSafeInteger(cargo[key]) && cargo[key] >= 0) && cargoKeys.some(key => cargo[key] > 0)
}

function stashKey(user: number, planet: number) {
  return `nc-resource-stash:${user}:${planet}`
}

function totalCargo(items: StashItem[]): Cargo {
  const total = { metal: 0, crystal: 0, deuterium: 0 }
  for (const item of items) {
    for (const key of cargoKeys) total[key] += item.cargo[key]
  }
  return total
}

function readItems(raw: string | null): StashItem[] {
  if (!raw) return []
  try {
    const parsed = JSON.parse(raw)
    // 兼容旧版单条暂存，下次编辑时统一写成清单。
    const items: StashItem[] = Array.isArray(parsed) ? parsed : [parsed]
    if (!items.every(item => item?.cargo && validCargo(item.cargo) && typeof item.title === 'string'
      && ('quantity' in item ? Number.isSafeInteger(item.quantity) && item.quantity > 0
        : Number.isSafeInteger(item.level) && (item.levels === undefined || stashLevels.includes(item.levels)))
      && (item.mode === 'all' || item.mode === 'missing'))) return []
    return items
  } catch { return [] }
}

function subscribe(notify: () => void) {
  window.addEventListener('storage', notify)
  window.addEventListener('nc-stash-change', notify)
  return () => {
    window.removeEventListener('storage', notify)
    window.removeEventListener('nc-stash-change', notify)
  }
}

export function useResourceStash(user: number, planet?: number) {
  const key = planet === undefined ? null : stashKey(user, planet)
  const raw = useSyncExternalStore(subscribe, () => {
    try { return key ? localStorage.getItem(key) : null }
    catch { return null }
  })
  const items = useMemo(() => readItems(raw), [raw])
  const total = useMemo(() => totalCargo(items), [items])
  function save(next: StashItem[], expected = raw) {
    try {
      // 其他标签页可能刚修改了清单，避免按过期的行号删除或覆盖。
      if (!key || localStorage.getItem(key) !== expected) return false
      if (!next.length) localStorage.removeItem(key)
      else {
        if (!next.every(item => validCargo(item.cargo)) || !validCargo(totalCargo(next))) return false
        localStorage.setItem(key, JSON.stringify(next))
      }
      window.dispatchEvent(new Event('nc-stash-change'))
      return true
    } catch { return false }
  }
  // 加载时保留此闭包，派遣成功后只删除当时加载的记录。旧记录没有 id，按原内容识别。
  function clearLoaded() {
    if (!key || !items.length) return false
    try {
      const current = localStorage.getItem(key)
      if (!current) return true
      if (current === raw) return save([])
      const identity = (item: StashItem) => item.id ?? JSON.stringify(item)
      const loaded = new Set(items.map(identity))
      const latest = readItems(current)
      const remaining = latest.filter(item => !loaded.has(identity(item)))
      return remaining.length === latest.length || save(remaining, current)
    } catch { return false }
  }
  return { items, total, save, clearLoaded }
}
