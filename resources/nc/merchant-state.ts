import { useEffect, useState } from 'react'
import { boot, request, t } from './api'
import { parseResourceAmount } from './fleet-state'
import { clearPending, readPending, writePending } from './fleet-templates'

export const merchantTabs = ['market', 'auction', 'scrap', 'import', 'inventory'] as const
export type MerchantTab = typeof merchantTabs[number]
export const resources = ['metal', 'crystal', 'deuterium'] as const
export type Resource = typeof resources[number]
export type Amounts = Record<Resource, number>
export interface Body { id: number; name: string; coordinates: string; moon: boolean }
export interface Item { key: string; version: number; name: string; effect: string; image: string; type: string; tier: string; value: number; quantity?: number }
export interface Source { id: number; type: number; label: string; metal: string; crystal: string; deuterium: string }
export interface AuctionState {
  phase: string; now: number; next: number; timezone_label: string; vacation: boolean; sources: Source[]
  round: null | { id: number; seq: number; item: Item; opening: string; highest: string; minimum: string; mine: string; leader: string | null; leading: boolean; owned: number; minutes: number }
  history: { at: number; name: string; status: string; price: string; winner: string | null }[]
}
export interface ImportState {
  now: number; day: string; next: number; phase: string; dm: string; honor: string; vacation: boolean; sources: Source[]
  buy: boolean; claim: boolean; reroll: boolean; previous: { day: string; name: string } | null
  offer?: { id: number; revision: number; tier: string; quality: string; price: string; fee: string; remaining: number; item?: Item; owned?: number }
}
export interface MerchantData {
  receivedAt?: number; now: number; csrf: string; dm: string; vacation: boolean; bodies: Body[]
  dictionary: { auction: Record<string, string>; import: Record<string, string>; market: Record<string, string>; callCost: number; baseRates: Amounts; weights: Record<string, number>; prices: Record<string, number>; fees: Record<string, number>; maxRerolls: number }
  body?: { id: number; name: string; coordinates: string }
  resources?: Record<Resource, { amount: number; capacity: number; free: number }>
  market?: { revision: number; payload: null | { type: Resource; trade_rates: { receive: Partial<Record<Resource, { rate: number }>> } } }
  scrap?: { revision: number; payload: { offer_percentage: number; bargain_count: number }; cost: number }
  items?: { id: number; name: string; machine: string; group: string; amount: number; cost: Amounts }[]
  auction?: AuctionState; import?: ImportState; inventory?: Item[]
  effects?: { planet_id: number; ends_at: number; item: Item }[]
}
export interface TradePlan {
  revision: number; fingerprint: string; cost?: number; replaces?: boolean; given?: number; give_resource?: Resource
  received?: Partial<Amounts>; returned?: Amounts; items?: Record<string, number>; adjusted?: boolean; percent?: number
  warnings?: { itemId: number; itemName: string; requestedAmount: number; adjustedAmount: number; message: string }[]
}
export interface Quote { plan: TradePlan; expiresAt: number; token: string | null }
export interface Operation {
  kind: 'market' | 'auction' | 'import' | 'item'; endpoint: string; body: Record<string, unknown>
  title: string; lines: string[]; context: string; version: string; draft?: string; expiresAt?: number
}
export interface PanelProps {
  data: MerchantData; planet: number; now: number; busy: boolean; context: string; version: string
  review: (operation: Omit<Operation, 'context' | 'version'>) => void
  prepare: (action: string, args: Record<string, unknown>, title: string, lines?: string[], draft?: string) => Promise<Quote | null>
  refresh: () => Promise<unknown>; showError: (message: string) => void
}
export const merchantRead = async <T,>(path: string, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/merchant/' + path, { signal })).data
export const merchantPost = async <T,>(path: string, body: unknown) => request<{ data: T; message: string | null }>('/nc/api/merchant/' + path, { method: 'POST', body: JSON.stringify(body) })
export const big = (value: string | number | bigint) => typeof value === 'bigint' ? value : BigInt(value)
export const number = (value: string | number | bigint) => new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 0 }).format(typeof value === 'string' ? BigInt(value) : value)
export const halfNumber = (value: bigint) => number(value / 2n) + (value % 2n ? (new Intl.NumberFormat(boot.locale).formatToParts(1.5).find(part => part.type === 'decimal')?.value ?? '.') + '5' : '')
export const amount = (value: string) => parseResourceAmount(value)
export const label = (data: MerchantData, section: 'auction' | 'import' | 'market', key: string) => data.dictionary[section][key] ?? t(key)
export const serverDate = (value: number) => new Intl.DateTimeFormat(boot.locale, { timeZone: 'Asia/Shanghai', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' }).format(value * 1000)
export function useDraft<T>(name: string, initial: T): [T, (value: T | ((previous: T) => T)) => void] {
  const [value, setValue] = useState<T>(() => readPending<T>('merchant-draft-' + name) ?? initial)
  useEffect(() => { try { writePending('merchant-draft-' + name, value) } catch { /* 不影响当前内存草稿。 */ } }, [name, value])
  return [value, setValue]
}
export const clearDraft = (name: string) => clearPending('merchant-draft-' + name)
export function receiptVersion(data: MerchantData, tab: MerchantTab, planet: number): string {
  if (tab === 'auction') return 'auction:' + (data.auction?.round?.id ?? 0) + ':' + (data.auction?.round?.seq ?? 0) + ':' + data.auction?.phase
  if (tab === 'import') return 'import:' + data.import?.day + ':' + (data.import?.offer?.id ?? 0) + ':' + (data.import?.offer?.revision ?? 0)
  if (tab === 'inventory') return 'inventory'
  return tab + ':' + planet + ':' + (tab === 'scrap' ? data.scrap?.revision : data.market?.revision)
}
