import { useQuery, type QueryClient } from '@tanstack/react-query'
import { boot, request } from './api'

export type Labels = Record<string, string>
export interface Access { invite: string | null; system: 'espionage' | 'phalanx' | null; label: string; text: Labels }
export interface Summary { id: number; tag: string; name: string; count: number; open: boolean; rank: number | null; points: number; profession: string | null }
export interface Info extends Summary {
  created: number; logo: string | null; homepage: string | null; external: string | null; bot: boolean; application?: string | null
}
export interface Mine extends Info { internal: string | null; founderTitle: string; newcomerTitle: string; myRank: string }
export interface Member {
  id: number; name: string; title: string; rank: number | null; founder: boolean; successor: boolean; joined: number
  score: number | null; home: number[] | null; online: boolean | null
}
export interface Rank { id: number; name: string; count: number; others: number; rights: string[] }
export interface AllianceData {
  text: Labels; labels: Labels; serverTime: number; days: number; canJoinAt: number; revision: string
  mine: Mine | null; founder: boolean; members: Member[]; rights: string[]; permissions: Labels; ranks: Rank[]
  pending: { id: number; name: string; tag: string }[]; invitations: { id: number; alliance: number; title: string }[]
  applications: { id: number; name: string; user: number; created: number; message: string | null }[]
  choices: { id: number; name: string; bonuses: string[] }[]
  classes: { class_id: number | null; alliance_id: number; revision: number; free_at: number | null; cooldown_until: number
    balance: number; items: Record<number, number>; price: number; can_manage: boolean; vacation: boolean }
}

export const key = ['nc', boot.user?.id, boot.locale, 'alliance']
export const endpoint = '/nc/api/alliance'
export const read = async <T,>(path: string, signal: AbortSignal) => (await request<{ data: T }>(endpoint + path, { signal })).data
export function useAllianceAccess() {
  const query = useQuery({ queryKey: [...key, 'access'], queryFn: ({ signal }) => read<Access>('/access', signal), refetchInterval: 30000 })
  return query.error ? null : query.data
}
export const inviteLink = (planet: number, name: string) => '/alliance?' + new URLSearchParams({ planet: String(planet), tab: 'management', invite: name })

export async function refresh(client: QueryClient) {
  if ('BroadcastChannel' in window) {
    const channel = new BroadcastChannel('spaceshelf-nc')
    channel.postMessage({ user: boot.user!.id, changed: true })
    channel.close()
  }
  await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
}
