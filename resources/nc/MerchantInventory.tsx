import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { boot, duration, t } from './api'
import { Empty } from './components'
import { label, merchantRead, number, resources, serverDate, type Item, type PanelProps } from './merchant-state'
import s from './app.module.css'

interface UsePreview { token: string; usable: boolean; seconds?: number; current_end?: number | null; ends_at?: number }
function ItemUse({ item, data, busy, planet, review }: PanelProps & { item: Item }) {
  const research = item.type === 'newtron', booster = resources.includes(item.type as typeof resources[number])
  const targets = data.bodies.filter(body => !booster || !body.moon)
  const [target, setTarget] = useState(research ? 0 : targets.some(body => body.id === planet) ? planet : targets[0]?.id ?? 0)
  const query = useQuery({
    queryKey: ['nc', boot.user!.id, boot.locale, 'merchant-item', item.key, target],
    queryFn: ({ signal }) => merchantRead<UsePreview>('items/preview?' + new URLSearchParams({ item_key: item.key, item_version: String(item.version), planet_id: String(target) }), signal),
    enabled: research || target > 0, retry: false, refetchInterval: () => document.hidden ? false : 30000,
  })
  const preview = query.data
  const a = (key: string) => label(data, 'auction', key)
  return <div className={s.optionsSection}>
    <strong>{item.name} · {item.effect}</strong>
    {research ? <p>{a('research')}</p> : <label className={s.settingRow}><span>{a('target')}</span><select value={target} disabled={busy} onChange={event => setTarget(Number(event.target.value))}>{targets.map(body => <option key={body.id} value={body.id}>{body.name} {body.coordinates}{body.moon ? ' · ' + t('moon') : ''}</option>)}</select></label>}
    {preview?.seconds !== undefined && <p>{t('merchantActualReduction')} {duration(preview.seconds)}</p>}
    {preview?.ends_at && <p>{a('expires')} {serverDate(preview.ends_at)}</p>}
    {preview && !preview.usable && <p className={s.warning}>{t(booster ? 'merchantEffectConflict' : 'merchantNoQueue')}</p>}
    {query.error && <p className={s.error}>{query.error.message}</p>}
    <button className={s.primary} disabled={busy || data.vacation || !preview?.usable || query.isFetching || query.isError} onClick={() => review({
      kind: 'item', endpoint: 'items/use', title: a('use'), body: { request_id: crypto.randomUUID(), item_key: item.key, item_version: item.version, planet_id: target, token: preview!.token },
      lines: [item.name + ' ×1', research ? a('research') : targets.find(body => body.id === target)!.name + ' ' + targets.find(body => body.id === target)!.coordinates,
        preview!.seconds !== undefined ? t('merchantActualReduction') + ' ' + duration(preview!.seconds) : a('expires') + ' ' + serverDate(preview!.ends_at!), t('merchantConsumeItem')],
    })}>{a('use')}</button>
  </div>
}
export default function Inventory(props: PanelProps) {
  const { data, busy, now } = props, items = data.inventory ?? [], effects = data.effects ?? []
  const [filter, setFilter] = useState('all'), [selected, setSelected] = useState<string | null>(null)
  const chosen = items.find(item => item.key === selected)
  const matches = (item: Item) => filter === 'all' || filter === 'booster' ? filter === 'all' || resources.includes(item.type as typeof resources[number]) : item.type === filter
  return <>
    <section className={s.panel}><div className={s.tabs}>{[['all', 'allObjects'], ['booster', 'merchantBoosters'], ['kraken', 'buildings'], ['newtron', 'research'], ['detroid', 'merchantUnitQueue']].map(([key, text]) => <button disabled={busy} key={key} className={filter === key ? s.selectedTab : ''} onClick={() => setFilter(key)}>{t(text)}</button>)}</div>
      {items.filter(matches).map(item => <div className={s.merchantItem} key={item.key}><img src={item.image} alt="" width="48" height="48" /><div className={s.grow}><strong>{item.name} ×{number(item.quantity ?? 0)}</strong><p className={s.small}>{item.effect}</p></div><button disabled={busy || data.vacation} onClick={() => setSelected(selected === item.key ? null : item.key)}>{label(data, 'auction', 'use')}</button></div>)}
      {!items.filter(matches).length && <Empty>{label(data, 'auction', 'empty')}</Empty>}
      {chosen && <ItemUse {...props} item={chosen} key={chosen.key} />}
    </section>
    <section className={s.panel}><h2>{t('merchantActiveEffects')}</h2>
      {data.bodies.flatMap(body => effects.filter(effect => effect.planet_id === body.id).map(effect => <div className={s.linkRow} key={body.id + ':' + effect.item.key}><span><strong>{body.name} {body.coordinates}</strong><small className={s.small}>{effect.item.name} · +{effect.item.value}%</small></span><span>{duration(effect.ends_at - now)}<small className={s.small}>{serverDate(effect.ends_at)}</small></span></div>))}
      {!effects.length && <Empty>{t('merchantNoEffects')}</Empty>}
    </section>
  </>
}
