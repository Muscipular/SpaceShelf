import { useEffect, useRef, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, formatNumber as n, request, t } from './api'
import { Modal, useToast, Loading } from './components'
import s from './app.module.css'

interface Officer { id: string; name: string; effect: string; weeklyCost: number; expiresAt: number }
interface Roster {
  balance: number; weekSeconds: number; maxWeeks: number; officers: Officer[]
  staffEffect: string; serverTime: number; receivedAt: number
}
interface Hire { officer: string; weeks: number; cost: number; balance: number; expiresAt: number; renew: boolean }

const key = ['nc', boot.user?.id, boot.locale, 'premium']
const date = new Intl.DateTimeFormat(boot.locale, { dateStyle: 'medium', timeStyle: 'medium' })
const stamp = (seconds: number) => seconds ? date.format(seconds * 1000) : '—'

async function roster(path: string, options: RequestInit) {
  const result = await request<{ data: Omit<Roster, 'receivedAt'> }>('/nc/api/premium' + path, options)
  return { ...result.data, receivedAt: Date.now() }
}

export default function Premium({ tick, disabled }: { tick: number; disabled: boolean }) {
  const client = useQueryClient()
  const { toast, showToast, clearToast } = useToast()
  const [inputs, setInputs] = useState<Record<string, string>>({})
  const [order, setOrder] = useState<Hire | null>(null)
  const [uncertain, setUncertain] = useState<Hire | null>(null)
  const submitting = useRef(false)
  const query = useQuery({
    queryKey: key, queryFn: ({ signal }) => roster('', { signal }), retry: false, staleTime: 0,
    refetchInterval: 30000, refetchIntervalInBackground: false,
  })
  const data = query.data
  const now = data ? data.serverTime + Math.floor(Math.max(0, tick - data.receivedAt) / 1000) : 0
  const expired = data?.officers.some(item => item.expiresAt > data.serverTime && item.expiresAt <= now)
  useEffect(() => {
    if (expired) void client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
  }, [client, expired])

  const hire = useMutation({
    mutationKey: ['nc-write', boot.user!.id, 'premium'], retry: false,
    mutationFn: (body: Hire) => roster('/hire', { method: 'POST', body: JSON.stringify(body) }),
    onSuccess: async (fresh, body) => {
      await client.cancelQueries({ queryKey: key })
      client.setQueryData(key, fresh)
      setOrder(null)
      setUncertain(null)
      const item = fresh.officers.find(row => row.id === body.officer)!
      showToast([item.name, t(body.renew ? 'officerRenewed' : 'officerHired'), stamp(item.expiresAt)].join(' · '))
    },
    onError: (error, body) => {
      setOrder(null)
      const unknown = !(error instanceof ApiError) || error.status < 400 || error.status >= 500 || error.status === 408
      if (unknown) setUncertain(body)
      showToast(unknown ? t('officerUncertain') : error.message, 'error', error instanceof ApiError && error.status === 419)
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
  const error = query.error ?? hire.error
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [error])

  if (!data && !query.error) return <Loading rows={6} />
  const failure = query.error && <p role="alert" className={s.error}>{query.error.message} <button onClick={() => void query.refetch()}>{t('refresh')}</button></p>
  if (!data) return failure
  const busy = disabled || hire.isPending || query.isError
  const missing = data.officers.filter(item => item.expiresAt <= now)
  const staffUntil = Math.min(...data.officers.map(item => item.expiresAt))
  const current = data.officers.find(item => item.id === order?.officer)
  const changed = order && (!current || current.expiresAt !== order.expiresAt || (current.expiresAt > now) !== order.renew
    || current.weeklyCost * order.weeks !== order.cost || data.balance !== order.balance || order.weeks > data.maxWeeks)
  const estimate = (expiry: number, weeks: number) => stamp(Math.max(now, expiry) + data.weekSeconds * weeks)
  function confirm() {
    if (submitting.current || !order || changed || busy || !navigator.onLine) return
    submitting.current = true
    hire.mutate(order)
  }
  return <>
    <section className={s.panel}>
      <div className={s.officerSummary}>
        <strong>{t('darkmatter')} {n(data.balance)}</strong>
        <span>{t('officerActive')} {data.officers.length - missing.length} / {data.officers.length}</span>
        <button className={s.quiet} disabled={query.isFetching || hire.isPending} onClick={() => void query.refetch()}>{t('refresh')}</button>
      </div>
      <div className={s.officerStaff}>
        <strong className={missing.length ? s.muted : s.officerActive}>{t('officerStaff')}</strong>
        <span className={missing.length ? s.muted : ''}>{data.staffEffect}</span>
        {missing.length ? <span>{t('officerMissing')} · {missing.map(item => item.name).join(' / ')}</span>
          : <time className={s.officerActive}>{duration(staffUntil - now)} · {stamp(staffUntil)}</time>}
      </div>
      {failure}
      {uncertain && <p className={s.warning} role="alert">
        {data.officers.find(row => row.id === uncertain.officer)?.name} · {n(uncertain.cost)} {t('darkmatter')} · {t('officerUncertain')}
        <button className={s.quiet} onClick={() => setUncertain(null)} aria-label={t('close')}>×</button>
      </p>}
      {data.officers.map(item => {
        const raw = inputs[item.id] ?? '1'
        const weeks = Number(raw)
        const valid = /^\d+$/.test(raw) && Number.isInteger(weeks) && weeks >= 1 && weeks <= data.maxWeeks
        const renew = item.expiresAt > now
        const cost = weeks * item.weeklyCost
        const after = data.balance - cost
        const change = (value: string) => setInputs(previous => ({ ...previous, [item.id]: value }))
        return <article key={item.id} className={s.officerRow}>
          <div className={s.officerInfo}>
            <div className={s.officerTitle}>
              <h2>{item.name}</h2>
              <span className={renew ? s.officerActive : s.muted}>{renew ? t('officerActive') + ' · ' + duration(item.expiresAt - now) : t(item.expiresAt ? 'officerExpired' : 'officerIdle')}</span>
              {!!item.expiresAt && <time className={s.muted}>{t('officerUntil')} {stamp(item.expiresAt)}</time>}
            </div>
            <div>{item.effect}</div>
          </div>
          <div className={s.officerPurchase}>
            <div className={s.officerControls}>
              <span>{t('officerWeekly')} {n(item.weeklyCost)}</span>
              <div role="group" aria-label={item.name + ' · ' + t('officerWeeks')}>
                {[1, 4, 13].filter(value => value <= data.maxWeeks).map(value => <button key={value} aria-pressed={weeks === value} onClick={() => change(String(value))}>{value}</button>)}
              </div>
              <label><input type="number" inputMode="numeric" min={1} max={data.maxWeeks} step={1} value={raw} aria-invalid={!valid}
                aria-label={item.name + ' · ' + t('officerWeeks')} onChange={e => change(e.currentTarget.value)} /> {t('officerWeeks')}</label>
              <button disabled={busy || !valid || after < 0} onClick={() => {
                clearToast()
                setOrder({ officer: item.id, weeks, cost, balance: data.balance, expiresAt: item.expiresAt, renew })
              }}>{t(renew ? 'officerRenew' : 'officerHire')}{valid && ' · ' + n(cost)}</button>
            </div>
            <div className={s.officerPreview}>
              {valid ? <>
                <span className={after < 0 ? s.warning : ''}>{t(after < 0 ? 'officerShort' : 'officerAfter')} {n(Math.abs(after))}</span>
                <span>{t('officerEstimate')} {estimate(item.expiresAt, weeks)}</span>
              </> : <span className={s.warning}>{t('officerRange')} (1–{data.maxWeeks})</span>}
            </div>
          </div>
        </article>
      })}
    </section>
    {order && <Modal title={t(order.renew ? 'officerRenew' : 'officerHire') + ' · ' + current?.name} onClose={() => setOrder(null)} busy={hire.isPending}>
      <dl className={s.officerBill}>
        <dt>{t('officerWeeks')}</dt><dd>{order.weeks}</dd>
        <dt>{t('totalCost')}</dt><dd>{n(order.cost)} {t('darkmatter')}</dd>
        <dt>{t('officerAfter')}</dt><dd>{n(order.balance - order.cost)}</dd>
        <dt>{t('officerUntil')}</dt><dd>{stamp(order.expiresAt)}</dd>
        <dt>{t('officerEstimate')}</dt><dd>{estimate(order.expiresAt, order.weeks)}</dd>
      </dl>
      {changed && <p className={s.warning} role="alert">{t('changed')}</p>}
      {query.error && <p className={s.error}>{query.error.message}</p>}
      <div className={s.buttonRow}>
        <button disabled={hire.isPending} onClick={() => setOrder(null)}>{t('cancel')}</button>
        <button disabled={busy || !!changed} onClick={confirm}>{t('confirm')}</button>
      </div>
    </Modal>}
    {toast}
  </>
}
