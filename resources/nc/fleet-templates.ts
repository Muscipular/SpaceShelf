import { useQuery } from '@tanstack/react-query'
import { boot, request, t } from './api'

export interface FleetTemplate { id: number; name: string; ships: Record<string, unknown>; version: string }
export interface TemplateData { templates: FleetTemplate[]; ships: { id: number; title: string; movable: boolean }[]; limit: number }
export const templateKey = ['nc', boot.user?.id, boot.locale, 'fleet-templates']
export const fleetRead = async <T,>(path: string, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/fleet/' + path, { signal })).data
export const fleetPost = async <T,>(path: string, body: unknown, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/fleet/' + path, { method: 'POST', body: JSON.stringify(body), signal })).data
export function useTemplates(planet: number) {
  return useQuery({ queryKey: [...templateKey, planet], queryFn: ({ signal }) => fleetRead<TemplateData>('templates?planet_id=' + planet, signal), refetchInterval: () => document.hidden ? false : 30000 })
}

export function templateSelection(template: FleetTemplate, dictionary: TemplateData['ships']) {
  const ships: Record<number, number> = {}
  const errors: string[] = []
  let total = 0
  for (const [id, raw] of Object.entries(template.ships)) {
    const ship = dictionary.find(ship => String(ship.id) === id)
    const amount = typeof raw === 'number' || typeof raw === 'string' && /^\d+$/.test(raw) ? Number(raw) : NaN
    if (amount === 0) continue
    if (!Number.isSafeInteger(amount) || amount < 0 || !ship?.movable) {
      errors.push((ship?.title ?? '#' + id) + ' · ' + t('templateInvalid')); continue
    }
    ships[Number(id)] = amount; total += amount
  }
  if (!Number.isSafeInteger(total)) errors.push(t('templateInvalid'))
  if (!Object.keys(ships).length && !errors.length) errors.push(t('selectShips'))
  return { ships, errors }
}

// 结果未知时保留同一请求，页面切换或刷新不能使客户端重新生成发送令牌。
export function pendingKey(kind: string) { return 'nc:' + kind + ':' + boot.user?.id }
export function readPending<T>(kind: string): T | null {
  try { return JSON.parse(sessionStorage.getItem(pendingKey(kind)) ?? 'null') as T | null } catch { return null }
}
export function writePending(kind: string, value: unknown) { sessionStorage.setItem(pendingKey(kind), JSON.stringify(value)) }
export function clearPending(kind: string) { sessionStorage.removeItem(pendingKey(kind)) }
