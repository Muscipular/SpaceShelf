import { useEffect, useRef } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { ApiError, boot, request, t } from './api'
import { useToast } from './components'
import s from './app.module.css'

export const communityKey = ['nc', boot.user?.id, boot.locale, 'community']
export function useCommunity<T>(path: string, enabled = true) {
  const query = useQuery({
    queryKey: [...communityKey, path], enabled, retry: false, staleTime: 1000, refetchInterval: 30000,
    queryFn: async ({ signal }) => (await request<{ data: T }>('/nc/api/' + path, { signal })).data,
  })
  useEffect(() => {
    if (query.error instanceof ApiError && query.error.status === 401) login()
  }, [query.error])
  const failure = query.error && <p role="alert" className={s.error}>{query.error.message} <button onClick={() => void query.refetch()}>{t('refresh')}</button></p>
  return { ...query, failure }
}

function login() {
  location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
}

export function useAction<T>(path: string, success?: () => void, failed?: (unknown: boolean) => void) {
  const client = useQueryClient()
  const lock = useRef(false)
  const notice = useToast()
  const mutation = useMutation({
    mutationKey: ['nc-write', boot.user!.id, path], retry: false, networkMode: 'always',
    mutationFn: (body: T) => request<{ message: string }>('/nc/api/' + path, { method: 'POST', body: JSON.stringify(body) }),
    onSuccess: result => {
      success?.()
      notice.showToast(result.message)
    },
    onError: error => {
      if (error instanceof ApiError && error.status === 401) login()
      const unknown = !(error instanceof ApiError) || error.status < 400 || error.status === 408 || error.status >= 500
      failed?.(unknown)
      notice.showToast(error.message, 'error', error instanceof ApiError && error.status === 419)
    },
    onSettled: async () => {
      if ('BroadcastChannel' in window) {
        const channel = new BroadcastChannel('spaceshelf-nc')
        channel.postMessage({ user: boot.user!.id, changed: true })
        channel.close()
      }
      try { await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] }) }
      finally { lock.current = false }
    },
  })
  function submit(body: T) {
    if (lock.current || !navigator.onLine) return
    lock.current = true
    mutation.mutate(body)
  }
  return { ...notice, submit, pending: mutation.isPending, body: mutation.variables }
}

export function useBadges(planet: number) {
  const { data } = useCommunity<{ available: number; unread: number }>('rewards?summary=1&planet_id=' + planet, Number.isSafeInteger(planet) && planet > 0)
  return { rewards: data?.available ?? 0, buddies: data?.unread ?? 0 }
}

export function BuddyLink({ id }: { id: number }) {
  const [params] = useSearchParams()
  const planet = params.get('planet') ?? boot.initialPlanet
  return <Link to={'/buddies?planet=' + planet + '&playerId=' + id}>{t('buddy_add')}</Link>
}
