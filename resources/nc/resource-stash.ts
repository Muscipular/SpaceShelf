import { useMemo, useSyncExternalStore } from 'react'
import { missingAmount } from './state'
import type { Price } from './types'

export const cargoKeys = ['metal', 'crystal', 'deuterium'] as const
export type Cargo = Pick<Price, (typeof cargoKeys)[number]>
export type StashItem = { title: string; level: number; mode: 'all' | 'missing'; cargo: Cargo }

export function requiredCargo(price: Price, available?: Record<string, number>): Cargo {
  const amount = (key: keyof Cargo) => available ? missingAmount(price[key], available[key]) : price[key]
  return { metal: amount('metal'), crystal: amount('crystal'), deuterium: amount('deuterium') }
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
      && Number.isSafeInteger(item.level) && (item.mode === 'all' || item.mode === 'missing'))) return []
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
  function save(next: StashItem[]) {
    try {
      // 其他标签页可能刚修改了清单，避免按过期的行号删除或覆盖。
      if (!key || localStorage.getItem(key) !== raw) return false
      if (!next.length) localStorage.removeItem(key)
      else {
        if (!next.every(item => validCargo(item.cargo)) || !validCargo(totalCargo(next))) return false
        localStorage.setItem(key, JSON.stringify(next))
      }
      window.dispatchEvent(new Event('nc-stash-change'))
      return true
    } catch { return false }
  }
  return { items, total, save }
}
