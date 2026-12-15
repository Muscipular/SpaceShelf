import { useState } from 'react'
import { t } from './api'
import { Empty } from './components'
import { AmountInput } from './merchant-ui'
import { amount, big, label, number, resources, useDraft, type PanelProps, type Quote, type Resource } from './merchant-state'
import s from './app.module.css'

function Balances({ data }: Pick<PanelProps, 'data'>) {
  return <div className={s.merchantBalances}>{resources.map(key => {
    const row = data.resources![key]
    return <span key={key}>{t(key)} <strong className={row.amount >= row.capacity ? s.resourceFull : row.amount >= row.capacity * .85 ? s.warning : ''}>{number(row.amount)} / {number(row.capacity)}</strong></span>
  })}</div>
}
export function Market({ data, busy, prepare, context }: PanelProps) {
  const market = data.market!, stock = data.resources!, m = (key: string) => label(data, 'market', key)
  const [type, setType] = useState<Resource>(market.payload?.type ?? 'metal')
  const give = market.payload?.type ?? type
  const [draft, setDraft] = useDraft(context, { budget: String(Math.min(stock[give].amount, Number.MAX_SAFE_INTEGER)), metal: '0', crystal: '0', deuterium: '0' })
  const receives = resources.filter(key => key !== give)
  const valid = amount(draft.budget) !== null && receives.every(key => amount(draft[key]) !== null)
  const preview = Object.fromEntries(receives.map(key => [key, Math.min(amount(draft[key]) ?? 0, stock[key].free)])) as Record<Resource, number>
  const rates = market.payload?.trade_rates.receive
  const cost = (key: Resource, value: bigint) => {
    const rate = big(Math.round((rates?.[key]?.rate ?? 1) * 100)), base = big(data.dictionary.baseRates[give])
    return (value * base + rate - 1n) / rate
  }
  const lines = receives.filter(key => preview[key] > 0).map(key => ({ key, value: big(preview[key]) }))
  const budget = big(Math.min(amount(draft.budget) ?? 0, stock[give].amount))
  let total = lines.reduce((sum, line) => sum + cost(line.key, line.value), 0n)
  if (total > budget && budget > 0n) {
    lines.forEach(line => { const value = line.value * budget / total; line.value = value > 0n ? value : 1n })
    total = lines.reduce((sum, line) => sum + cost(line.key, line.value), 0n)
    while (total > budget && lines.length) {
      const line = lines[lines.length - 1], before = cost(line.key, line.value)
      line.value--
      total += cost(line.key, line.value) - before
      if (line.value <= 0n) lines.pop()
    }
  }
  return <section className={s.panel}>
    <div className={s.sectionTitle}><strong>{m('resource_market')}</strong><span>{t('darkMatter')} {number(data.dm)}</span></div>
    <Balances data={data} />
    <div className={s.tabs}>{resources.map(key => <button disabled={busy} key={key} className={type === key ? s.selectedTab : ''} onClick={() => setType(key)}>{t(key)}</button>)}</div>
    <div className={s.buttonRow}><button disabled={busy || big(data.dm) < big(data.dictionary.callCost)} onClick={() => void prepare('call', { type }, m('call_merchant'), [t(type)])}>{m(market.payload ? 'get_new_exchange_rate' : 'call_merchant')} · {number(data.dictionary.callCost)} {t('darkMatter')}</button>
      {market.payload && <button disabled={busy} className={s.danger} onClick={() => void prepare('dismiss', {}, m('dismiss_merchant'), [t('merchantDismissWarning')])}>{m('dismiss_merchant')}</button>}</div>
    {!market.payload ? <Empty>{m('no_merchant_available')}</Empty> : <>
      <h2>{m('being_sold')} · {t(give)}</h2>
      <p className={s.small}>{receives.map(key => t(give) + ' ' + data.dictionary.baseRates[give] / 100 + ' → ' + t(key) + ' ' + rates![key]!.rate).join(' · ')}</p>
      <div className={s.merchantResourceRow}><span>{t('merchantBudget')}</span><AmountInput name={t('merchantBudget')} value={draft.budget} onChange={value => setDraft({ ...draft, budget: value })} disabled={busy} max={stock[give].amount} /><button disabled={busy} onClick={() => setDraft({ ...draft, budget: String(Math.min(stock[give].amount, Number.MAX_SAFE_INTEGER)) })}>{t('fleetMax')}</button></div>
      {receives.map(key => <div key={key} className={s.merchantResourceRow}><span>{t(key)}<small className={s.small}>{m('free_storage_capacity')} {number(stock[key].free)}</small></span><AmountInput name={t(key)} value={draft[key]} onChange={value => setDraft({ ...draft, [key]: value })} disabled={busy} max={stock[key].free} /><button disabled={busy} onClick={() => setDraft({ ...draft, [key]: String(Math.min(stock[key].free, Number.MAX_SAFE_INTEGER)) })}>{t('fleetMax')}</button></div>)}
      <p className={s.small}>{t('merchantEstimate')} · {t(give)} −{number(budget > 0n ? total : 0n)} · {lines.map(line => t(line.key) + ' +' + number(budget > 0n ? line.value : 0n)).join(' / ')}</p>
      <div className={s.buttonRow}><button disabled={busy} onClick={() => setDraft({ ...draft, metal: '0', crystal: '0', deuterium: '0' })}>{t('fleetClear')}</button>
        <button className={s.primary} disabled={busy || !valid || budget <= 0n || !receives.some(key => (amount(draft[key]) ?? 0) > 0)} onClick={() => void prepare('trade', { planet_id: data.body!.id, give_resource: give, give_amount: String(amount(draft.budget)), receive_resources: Object.fromEntries(receives.map(key => [key, String(amount(draft[key]))])) }, m('trade_resources'), [data.body!.name + ' ' + data.body!.coordinates], context)}>{m('trade_resources')}</button></div>
    </>}
  </section>
}
export function Scrap({ data, busy, prepare, context }: PanelProps) {
  const [group, setGroup] = useState('ships'), [draft, setDraft] = useDraft<Record<string, string>>(context, {})
  const [adjustment, setAdjustment] = useState<Quote | null>(null)
  const m = (key: string) => label(data, 'market', key), items = data.items!, percent = data.scrap!.payload.offer_percentage
  const values = Object.fromEntries(Object.entries(draft).map(([id, value]) => [id, amount(value)]))
  const selected = items.filter(item => (values[item.id] ?? 0) > 0)
  const valid = Object.entries(values).every(([id, value]) => value !== null && value <= (items.find(item => item.id === Number(id))?.amount ?? 0))
  const returned = Object.fromEntries(resources.map(key => [key, selected.reduce((sum, item) => sum + big(item.cost[key]) * big(values[item.id]!), 0n) * big(percent) / 100n])) as Record<Resource, bigint>
  const tooMuch = resources.some(key => returned[key] > big(data.resources![key].free))
  function update(id: number, value: string) { setAdjustment(null); setDraft({ ...draft, [id]: value }) }
  return <section className={s.panel}>
    <div className={s.sectionTitle}><strong>{m('offer')} {percent}%</strong><span>{t('darkMatter')} {number(data.dm)}</span></div>
    <Balances data={data} />
    <button disabled={busy || percent >= 75 || big(data.dm) < big(data.scrap!.cost)} onClick={() => void prepare('scrap-bargain', { planet_id: data.body!.id }, m('bargain'), [t('merchantBargainWarning')])}>{m('bargain')} · {number(data.scrap!.cost)} {t('darkMatter')}</button>
    <div className={s.tabs}>{['ships', 'defense'].map(key => <button disabled={busy} key={key} className={group === key ? s.selectedTab : ''} onClick={() => setGroup(key)}>{m(key === 'ships' ? 'ships' : 'defensive_structures')}</button>)}</div>
    {items.filter(item => item.group === group && (item.amount > 0 || (values[item.id] ?? 0) > 0)).map(item => <div className={s.merchantResourceRow} key={item.id}><span>{item.name} <strong>×{number(item.amount)}</strong></span><AmountInput name={item.name} value={draft[item.id] ?? '0'} onChange={value => update(item.id, value)} disabled={busy} max={item.amount} /><button disabled={busy} onClick={() => update(item.id, String(item.amount))}>{t('fleetMax')}</button></div>)}
    {!items.some(item => item.group === group && item.amount > 0) && <Empty>{t('noShips')}</Empty>}
    <p className={tooMuch ? s.warning : s.small}>{t('merchantEstimate')} · {resources.map(key => t(key) + ' +' + number(returned[key])).join(' / ')}</p>
    {adjustment?.plan.adjusted && <div className={s.warning}>{adjustment.plan.warnings!.map(item => <p key={item.itemId}>{item.message}</p>)}<button disabled={busy} onClick={() => { setDraft(Object.fromEntries(Object.entries(adjustment.plan.items!).map(([id, value]) => [id, String(value)]))); setAdjustment(null) }}>{t('merchantApplyAdjustment')}</button></div>}
    <div className={s.buttonRow}><button disabled={busy} onClick={() => { setDraft({}); setAdjustment(null) }}>{t('fleetClear')}</button><button className={s.danger} disabled={busy || !selected.length || !valid} onClick={async () => {
      const quote = await prepare('scrap-trade', { planet_id: data.body!.id, items: Object.fromEntries(selected.map(item => [item.id, String(values[item.id])])) }, m('scrap'), [data.body!.name + ' ' + data.body!.coordinates, ...selected.map(item => item.name + ' ×' + number(values[item.id]!))], context)
      setAdjustment(quote?.plan.adjusted ? quote : null)
    }}>{m('scrap')}</button></div>
  </section>
}
