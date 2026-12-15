import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { duration, formatNumber as n, t } from './api'
import { Loading, PendingLabel } from './components'
import { communityKey, useAction, useCommunity } from './Community'
import s from './app.module.css'

interface Award {
  id: string; title: string; message: string; state: string; unlock: number | null
  kind: string | null; seconds: number; times: [number, number][]; days: number
  benefit: { label: string; amount: number }[]
}

export default function Rewards({ planet, target, tick, disabled }: { planet: number; target: string; tick: number; disabled: boolean }) {
  const client = useQueryClient()
  const query = useCommunity<{ serverTime: number; rows: Award[] }>('rewards?planet_id=' + planet)
  const claim = useAction<{ planet_id: number; reward: string }>('rewards/claim')
  const data = query.data
  const now = data ? data.serverTime + Math.max(0, Math.floor((tick - query.dataUpdatedAt) / 1000)) : 0
  const due = data?.rows.some(row => row.state === 'not_reached' && row.unlock && row.unlock <= now
    || row.times.length > 0 && row.times.every(([, end]) => end <= now))
  useEffect(() => {
    if (due) void client.invalidateQueries({ queryKey: communityKey })
  }, [due, client])
  if (!data) return query.failure ?? <Loading rows={7} />
  return <>
    {query.failure}
    {['new', 'not_reached', 'collected'].map(group => {
      const rows = data.rows.filter(row => row.state === group)
      return rows.length > 0 && <section key={group} className={s.panel}>
        <div className={s.sectionTitle}><h2>{t('reward_' + group)}</h2><span className={s.badge}>{rows.length}</span></div>
        {rows.map(row => {
          const left = row.times.reduce((sum, [start, end]) => sum + Math.max(0, end - Math.max(now, start)), 0)
          const reduction = group === 'new' ? Math.min(row.seconds, left) : row.seconds
          return <article key={row.id} className={s.communityRow}>
            <details className={s.grow}>
              <summary><strong>{row.title}</strong></summary>
              <p className={s.communityText}>{row.message}</p>
            </details>
            <div>
              {row.benefit.map(item => <span key={item.label}>{item.label} +{n(item.amount)}{row.days ? t('dayShort') : ''}</span>)}
              {row.kind && <span>{t(row.kind + 'Queue')} {reduction ? '−' + duration(reduction) : t('queueEmpty')}</span>}
              {group === 'new' && <small className={s.small}>{row.kind === 'research' || row.days ? t('optionTab_account') : target}</small>}
            </div>
            {group === 'new' ? <button className={s.primary} disabled={disabled || query.isError || claim.pending || !!row.kind && !reduction}
              onClick={() => claim.submit({ reward: row.id, planet_id: planet })}>
              <PendingLabel pending={claim.pending && claim.body?.reward === row.id} label="rewardClaim" />
            </button> : <span className={s.muted}>{group === 'collected' ? t('rewardCollected') : row.unlock ? duration(row.unlock - now) : t('rewardLocked')}</span>}
          </article>
        })}
      </section>
    })}
    {claim.toast}
  </>
}
