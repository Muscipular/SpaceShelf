import { useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { formatNumber as n, t } from './api'
import { Loading, Modal, PendingLabel } from './components'
import { useAction, useCommunity } from './Community'
import { clearPending, readPending, writePending } from './fleet-templates'
import s from './app.module.css'

interface Product { key: string; version: number; name: string; type: string; price: number; owned: number; image: string; description: string }
interface Order { request_id: string; key: string; version: number; quantity: number; price: number }
interface Catalog { balance: number; limit: number; vacation: boolean; items: Product[] }
const groups = [['all', 'allObjects'], ['kraken', 'buildings'], ['newtron', 'research'], ['detroid', 'shipyard']]

export default function Shop({ planet, disabled }: { planet: number; disabled: boolean }) {
  const [params, setParams] = useSearchParams()
  const tab = groups.find(([key]) => key === params.get('tab'))?.[0] ?? 'all'
  const query = useCommunity<Catalog>('shop')
  const [selected, select] = useState<Product | null>(null)
  const [count, setCount] = useState('1')
  const [uncertain, setUncertain] = useState(() => readPending<Order>('shop'))
  const clear = () => {
    setUncertain(null)
    select(null)
    try { clearPending('shop') } catch { /* 收据已由服务器保存。 */ }
  }
  const buy = useAction<Order>('shop/buy', clear, unknown => {
    if (!unknown) clear()
    else { select(null); setUncertain(readPending<Order>('shop')) }
  })
  const data = query.data
  if (!data) return query.failure ?? <Loading variant="cards" rows={6} />
  const quantity = Number(count)
  const valid = Number.isInteger(quantity) && quantity >= 1 && quantity <= data.limit
  const total = (selected?.price ?? 0) * quantity
  const busy = disabled || query.isError || buy.pending
  const current = data.items.find(item => item.key === selected?.key)
  const changed = current?.price !== selected?.price || current?.version !== selected?.version
  const blocked = busy || changed || !valid || total > data.balance || data.vacation || !!uncertain
  function confirm() {
    if (!selected || blocked || !navigator.onLine) return
    const previous = readPending<Order>('shop')
    if (previous) { select(null); setUncertain(previous); return }
    try {
      const order = { request_id: crypto.randomUUID(), key: selected.key, version: selected.version, quantity, price: selected.price }
      writePending('shop', order)
      buy.submit(order)
    } catch { buy.showToast(t('failed'), 'error') }
  }
  return <section className={s.panel}>
    <div className={s.sectionTitle}>
      <h2>{t('darkmatter')} · {n(data.balance)}</h2>
      <Link to={'/merchant?planet=' + planet + '&tab=inventory'}>{t('merchantTab_inventory')} →</Link>
    </div>
    <div className={s.tabs}>{groups.map(([key, label]) => <button key={key} className={tab === key ? s.selectedTab : ''}
      onClick={() => setParams(previous => { const next = new URLSearchParams(previous); next.set('tab', key); return next })}>
      {t(label)} ({data.items.filter(row => key === 'all' || row.type === key).length})
    </button>)}</div>
    {query.failure}
    {data.vacation && <p className={s.warning}>{t('shopVacation')}</p>}
    {uncertain && <div className={s.communityRow}>
      <strong className={s.warning}>{t('merchantUnknown')}</strong>
      <span>{data.items.find(item => item.key === uncertain.key)?.name} × {n(uncertain.quantity)} · {n(uncertain.price * uncertain.quantity)} {t('darkmatter')}</span>
      <button disabled={busy} onClick={() => buy.submit(uncertain)}><PendingLabel label="merchantRetryOriginal" pending={buy.pending} /></button>
    </div>}
    <div className={s.shopGrid}>{data.items.filter(row => tab === 'all' || row.type === tab).map(row =>
      <article key={row.key} className={s.shopItem}>
        <img src={row.image} width="54" height="54" alt="" />
        <div><strong>{row.name}</strong><small className={s.small}>{row.description}</small></div>
        <div className={s.shopFooter}><span>{t('shopOwned')} {n(row.owned)}</span>
          <button disabled={busy || data.vacation || !!uncertain} onClick={() => { buy.clearToast(); select(row); setCount('1') }}>
            {t('shopBuy')} · {n(row.price)} {t('darkmatter')}
          </button>
        </div>
      </article>)}</div>
    {selected ? <Modal title={selected.name} busy={buy.pending} notification={buy.toast} onClose={() => select(null)}>
      <p>{selected.description}</p>
      <label className={s.field}>{t('quantity')}<input type="number" inputMode="numeric" min={1} max={data.limit} step={1}
        value={count} disabled={buy.pending} onChange={event => setCount(event.target.value)} /></label>
      <dl className={s.costs}>
        <div><dt>{t('unitPrice')}</dt><dd>{n(selected.price)}</dd></div>
        <div><dt>{t('totalCost')}</dt><dd>{valid ? n(total) : '—'}</dd></div>
        <div><dt>{t('darkmatter')}</dt><dd>{n(data.balance)} → {valid && data.balance >= total ? n(data.balance - total) : '—'}</dd></div>
      </dl>
      {changed ? <p className={s.warning}>{t('changed')}</p> : valid && total > data.balance && <p className={s.warning}>{t('shopLow')}</p>}
      <div className={s.buttonRow}><button disabled={buy.pending} onClick={() => select(null)}>{t('cancel')}</button>
        <button className={s.primary} disabled={blocked} onClick={confirm}><PendingLabel pending={buy.pending} label="confirm" /></button></div>
    </Modal> : buy.toast}
  </section>
}
