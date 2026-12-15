import type { Catalog, CompactSnapshot, Snapshot } from './types'
import { hydrateSnapshot } from './state'

export const boot = window.__NC__
export const t = (key: string) => boot.messages[key] ?? key

export class ApiError extends Error {
  status: number
  constructor(message: string, status: number) { super(message); this.status = status }
}

export async function request<T>(url: string, options: RequestInit = {}): Promise<T> {
  const controller = new AbortController()
  const abort = () => controller.abort()
  options.signal?.addEventListener('abort', abort, { once: true })
  if (options.signal?.aborted) abort()
  const timeout = window.setTimeout(abort, 30000)
  try {
    const response = await fetch(url, {
      ...options, credentials: 'same-origin', signal: controller.signal,
      headers: {
        Accept: 'application/json', 'Content-Type': 'application/json',
        'X-CSRF-TOKEN': boot.csrf, 'X-Requested-With': 'XMLHttpRequest',
        ...(boot.user ? { 'X-NC-User': String(boot.user.id) } : {}), 'X-NC-Locale': boot.locale,
        ...options.headers,
      },
    })
    const data = await response.json().catch(() => null)
    if (!response.ok) {
      if (data?.code === 'session_changed') location.replace('/nc')
      if (data?.code === 'locale_changed') location.reload()
      const errors = data?.errors ? Object.values(data.errors).flat() : []
      throw new ApiError(String(errors[0] ?? data?.message ?? t('failed')), response.status)
    }
    if (data === null && response.status !== 204) throw new ApiError(t('failed'), response.status)
    return data as T
  } catch (error) {
    if (error instanceof ApiError) throw error
    if (options.signal?.aborted) throw error
    throw new ApiError(t('networkError'), 0)
  } finally {
    clearTimeout(timeout)
    options.signal?.removeEventListener('abort', abort)
  }
}

const catalogs = new Map<string, Promise<Catalog>>()
async function getCatalog(version: string): Promise<Catalog> {
  const key = [boot.user?.id, boot.locale, version].join(':')
  let pending = catalogs.get(key)
  if (!pending) {
    pending = request<{ data: Catalog }>('/nc/api/catalog').then(result => {
      if (result.data.locale !== boot.locale) throw new ApiError(t('changed'), 409)
      return result.data
    }).catch(error => { catalogs.delete(key); throw error })
    // 只缓存字典，不缓存玩家资源、权限或动态状态。
    if (catalogs.size >= 4) catalogs.delete(catalogs.keys().next().value!)
    catalogs.set(key, pending)
  }
  return pending
}

export async function getState(planet: number, page: string, signal: AbortSignal, retryCatalog = true): Promise<Snapshot> {
  const result = await request<{ data: CompactSnapshot }>(
    '/nc/api/state?' + new URLSearchParams({ planet_id: String(planet), page, format: '2' }), { signal },
  )
  const receivedAt = Date.now()
  if (boot.user && (result.data.userId !== boot.user.id || result.data.locale !== boot.locale)) {
    location.reload()
    throw new ApiError(t('changed'), 409)
  }
  boot.csrf = result.data.csrf
  const catalog = await getCatalog(result.data.catalogVersion)
  if (signal.aborted) throw new DOMException('Aborted', 'AbortError')
  if (catalog.version !== result.data.catalogVersion) {
    catalogs.clear()
    if (retryCatalog) return getState(planet, page, signal, false)
    throw new ApiError(t('changed'), 409)
  }
  try { return hydrateSnapshot(result.data, catalog, receivedAt) }
  catch { catalogs.clear(); throw new ApiError(t('changed'), 409) }
}

export function safeReturn(): string {
  const value = new URLSearchParams(location.search).get('return')
  if (!value) return '/nc'
  try {
    const url = new URL(value, location.origin)
    if (url.origin !== location.origin || !['/nc', '/nc/', '/nc/buildings', '/nc/research', '/nc/shipyard', '/nc/defense', '/nc/galaxy', '/nc/messages', '/nc/highscore', '/nc/alliance', '/nc/options', '/nc/merchant', '/nc/premium', '/nc/characterclass', '/nc/chat', '/nc/rewards', '/nc/shop', '/nc/buddies', '/nc/more', '/nc/fleet', '/nc/fleet/dispatch', '/nc/fleet/templates', '/nc/simulator'].includes(url.pathname)) return '/nc'
    return url.pathname + url.search
  } catch { return '/nc' }
}

export const formatNumber = (n: number) => new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 0 }).format(Math.floor(n))
export function duration(seconds: number): string {
  const s = Math.max(0, Math.ceil(seconds))
  const d = Math.floor(s / 86400)
  return (d ? d + t('dayShort') + ' ' : '') + [Math.floor(s / 3600) % 24, Math.floor(s / 60) % 60, s % 60].map(x => String(x).padStart(2, '0')).join(':')
}
