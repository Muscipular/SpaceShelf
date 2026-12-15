import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, request, safeReturn, t } from './api'
import { Modal, useToast, Loading } from './components'
import type { Planet } from './types'
import s from './app.module.css'

interface Choice { id: number; name: string; ship: string; shipId: number; bonuses: string[]; overload: boolean }
interface State {
  revision: string; current: number | null; firstFree: boolean; cost: number; balance: number; blocked: boolean
  classes: Choice[]; overloads: { id: number; name: string; coordinates: string; percent: number }[]
}
interface Order { state: State; target: Choice | null }
interface Props {
  planet: number; planets: Planet[]; disabled: boolean
  showToast: ReturnType<typeof useToast>['showToast']
}

const key = ['nc', boot.user?.id, boot.locale, 'characterclass']
const endpoint = '/nc/api/characterclass'
const price = (state: State) => state.cost ? n(state.cost) + ' ' + t('darkmatter') : t(state.firstFree ? 'classFirst' : 'classFree')
const current = (state: State) => state.classes.find(row => row.id === state.current)?.name ?? t('classNone')
function confirmation({ state, target }: Order) {
  const key = target ? (state.cost ? 'classConfirmBuy' : 'classConfirmFree') : (state.cost ? 'classConfirmStop' : 'classConfirmStopFree')
  return t(key).replace(':name', target?.name ?? '').replace(':price', n(state.cost))
}

export default function CharacterClass({ planet, planets, disabled, showToast }: Props) {
  const client = useQueryClient()
  const navigate = useNavigate()
  const route = useLocation()
  const returning = new URLSearchParams(route.search).has('return')
  const [order, setOrder] = useState<Order | null>(null)
  const [uncertain, setUncertain] = useState(false)
  const submitting = useRef(false)
  const query = useQuery({
    queryKey: key, queryFn: async ({ signal }) => (await request<{ data: State }>(endpoint, { signal })).data,
    retry: false, staleTime: 0, refetchInterval: 30000,
  })
  const data = query.data
  function finish() {
    const url = new URL(safeReturn(), location.origin)
    if (url.pathname === '/nc/characterclass') url.pathname = '/nc'
    url.searchParams.set('planet', String(planet))
    navigate((url.pathname.slice(3) || '/') + url.search, { replace: true })
  }
  const change = useMutation({
    mutationKey: ['nc-write', boot.user!.id, 'characterclass'], retry: false,
    mutationFn: async ({ state, target }: Order) => (await request<{ data: State }>(endpoint + (target ? '/select' : '/deselect'), {
      method: 'POST', body: JSON.stringify({ revision: state.revision, classId: target?.id }),
    })).data,
    onSuccess: async (fresh, { target }) => {
      await client.cancelQueries({ queryKey: key })
      client.setQueryData(key, fresh)
      setOrder(null)
      showToast(t(target ? 'classActivated' : 'classStopped'))
      if (returning && location.pathname === '/nc/characterclass') finish()
    },
    onError: error => {
      setOrder(null)
      const unknown = !(error instanceof ApiError) || error.status < 400 || error.status >= 500 || error.status === 408
      setUncertain(unknown)
      showToast(unknown ? t('classUncertain') : error.message, 'error', error instanceof ApiError && error.status === 419)
    },
    onSettled: async () => {
      submitting.current = false
      if ('BroadcastChannel' in window) {
        const channel = new BroadcastChannel('spaceshelf-nc')
        channel.postMessage({ user: boot.user!.id, changed: true })
        channel.close()
      }
      await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    },
  })
  const error = query.error ?? change.error
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [error])
  const failure = query.error && <p role="alert" className={s.error}>{query.error.message} <button onClick={() => void query.refetch()}>{t('refresh')}</button></p>
  if (!data) return failure || <Loading rows={3} variant="cards" />
  const busy = disabled || change.isPending || query.isError || data.blocked || uncertain
  const short = data.cost - data.balance
  const changed = order && order.state.revision !== data.revision
  const cost = order?.target ? order.state.cost : 0
  const body = planets.find(item => item.id === planet)
  const parent = body?.moon ? planets.find(item => !item.moon && item.coordinates === body.coordinates) : undefined
  const sequence = new Map(planets.map((item, index) => [item.id, index]))
  const loads = order && !order.target?.overload ? [...order.state.overloads].sort((a, b) =>
    (sequence.get(a.id) ?? Infinity) - (sequence.get(b.id) ?? Infinity)) : []
  function confirm() {
    if (submitting.current || !order || changed || busy || !navigator.onLine) return
    submitting.current = true
    change.mutate(order)
  }
  return <section className={s.panel}>
    <div className={s.classBar}>
      <span>{t('classCurrent')} <strong className={s.officerActive}>{current(data)}</strong></span>
      <span>{t('darkmatter')} <strong>{n(data.balance)}</strong></span>
      <span>{t('classPrice')} <strong>{price(data)}</strong></span>
      {short > 0 && <span className={s.warning}>{t('officerShort')} {n(short)}</span>}
      {returning && <button disabled={change.isPending} onClick={finish}>{t('classLater')}</button>}
      <button className={s.quiet} disabled={query.isFetching || change.isPending} onClick={() => void query.refetch()}>{t('refresh')}</button>
    </div>
    {failure}
    {data.blocked && <p className={s.warning}>{t('classBlocked')} <Link to={'/fleet?planet=' + planet}>{t('fleetMovements')} →</Link></p>}
    {uncertain && <p className={s.warning} role="alert">{t('classUncertain')} <button disabled={query.isFetching || query.isError} onClick={() => setUncertain(false)}>{t('close')}</button></p>}
    <div className={s.classGrid}>
      {data.classes.map(item => {
        const yard = item.shipId === 217 && parent ? parent.id : planet
        const active = item.id === data.current
        const target = active ? null : item
        return <article key={item.id} className={s.classCard} data-current={active}>
          <div className={s.classTitle}><h2>{item.name}</h2>{active && <strong className={s.officerActive}>{t('classCurrent')}</strong>}</div>
          <div>{t('classShip')} <Link to={'/shipyard?planet=' + yard + '&object=' + item.shipId}
            state={{ ncDetailParent: route.pathname + route.search, ncDetailPlanet: yard }}>{item.ship}{yard !== planet && ' · ' + parent?.name} →</Link></div>
          <ul>{item.bonuses.map(line => <li key={line}>{line}</li>)}</ul>
          <button disabled={busy || (!active && short > 0)} className={active ? s.quiet : s.primary}
            onClick={() => setOrder({ state: data, target })}>{active ? t('classDeactivate') : data.cost ? t('classBuy') + ' ' + price(data) : t('classChooseFree')}</button>
        </article>
      })}
    </div>
    {order && <Modal title={t(order.target ? 'classSelect' : 'classStop')} onClose={() => setOrder(null)} busy={change.isPending}>
      <p>{confirmation(order)}</p>
      <strong>{current(order.state)} → {order.target?.name ?? t('classNone')}</strong>
      <dl className={s.officerBill}>
        <dt>{t('totalCost')}</dt><dd>{n(cost)} {t('darkmatter')}</dd>
        <dt>{t('officerAfter')}</dt><dd>{n(order.state.balance - cost)}</dd>
      </dl>
      {!!loads.length && <>
        <strong className={s.warning}>{t('classLoads')}</strong>
        <ul className={s.classLoads}>{loads.map(row => <li key={row.id}>{row.name} {row.coordinates} · {row.percent}% → 100%</li>)}</ul>
      </>}
      {changed && <p className={s.warning} role="alert">{t('changed')}</p>}
      {query.error && <p className={s.error}>{query.error.message}</p>}
      <div className={s.buttonRow}>
        <button disabled={change.isPending} onClick={() => setOrder(null)}>{t('cancel')}</button>
        <button disabled={busy || !!changed} onClick={confirm}>{t(order.target ? 'confirm' : 'classDeactivate')}</button>
      </div>
    </Modal>}
  </section>
}
