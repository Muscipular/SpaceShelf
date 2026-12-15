import { useSyncExternalStore } from 'react'
import { missingAmount } from './state'
import type { Price } from './types'

export const cargoKeys = ['metal', 'crystal', 'deuterium'] as const
export type Cargo = Pick<Price, (typeof cargoKeys)[number]>
type Stash = { title: string; level: number; mode: 'all' | 'missing'; cargo: Cargo }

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

export function saveStash(user: number, planet: number, value: Stash | null): boolean {
  try {
    const key = stashKey(user, planet)
    if (value === null) localStorage.removeItem(key)
    else if (validCargo(value.cargo)) localStorage.setItem(key, JSON.stringify(value))
    else return false
    window.dispatchEvent(new Event('nc-stash-change'))
    return true
  } catch { return false }
}

function subscribe(notify: () => void) {
  window.addEventListener('storage', notify)
  window.addEventListener('nc-stash-change', notify)
  return () => {
    window.removeEventListener('storage', notify)
    window.removeEventListener('nc-stash-change', notify)
  }
}

export function useResourceStash(user: number, planet?: number): Stash | null {
  const raw = useSyncExternalStore(subscribe, () => {
    try { return planet === undefined ? null : localStorage.getItem(stashKey(user, planet)) }
    catch { return null }
  })
  if (!raw) return null
  try {
    const value: Stash = JSON.parse(raw)
    if (!value?.cargo || !validCargo(value.cargo) || typeof value.title !== 'string' || !Number.isSafeInteger(value.level)
      || (value.mode !== 'all' && value.mode !== 'missing')) return null
    // 只允许三种资源进入派遣表单，忽略本地记录中的其他字段。
    const { metal, crystal, deuterium } = value.cargo
    return { title: value.title, level: value.level, mode: value.mode, cargo: { metal, crystal, deuterium } }
  } catch { return null }
}
