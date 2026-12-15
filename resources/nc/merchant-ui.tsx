import { useEffect, useState } from 'react'
import { t } from './api'
import { amount, big, label, number, resources, type MerchantData, type Resource, type Source } from './merchant-state'
import s from './app.module.css'

export function AmountInput({ value, onChange, disabled, max, name }: { value: string; onChange: (value: string) => void; disabled: boolean; max?: number; name: string }) {
  const parsed = amount(value)
  return <span className={s.resourceEntry}><input type="text" inputMode="text" autoComplete="off" aria-label={name} aria-invalid={parsed === null || max !== undefined && parsed > max}
    value={value} disabled={disabled} onChange={event => onChange(event.target.value)} onBlur={() => { if (parsed !== null) onChange(String(parsed)) }} />
    {parsed === null && <small className={s.warning}>{t('resourceAmountInvalid')}</small>}{parsed !== null && max !== undefined && parsed > max && <small className={s.warning}>{t('resourcesLow')}</small>}</span>
}
export type PaymentDraft = Record<string, Record<Resource, string>>
export function payment(draft: PaymentDraft, sources: Source[], weights: Record<string, number>, honor = '0', honorBalance = '0') {
  let half = 0n, smallest: bigint | null = null, valid = true
  const rows: { planet_id: number; metal: string; crystal: string; deuterium: string }[] = []
  for (const [id, row] of Object.entries(draft)) {
    const source = sources.find(item => item.id === Number(id))
    const values = Object.fromEntries(resources.map(key => [key, amount(row[key] ?? '0')])) as Record<Resource, number | null>
    if (resources.some(key => values[key] === null)) valid = false
    if (!resources.some(key => (values[key] ?? 0) > 0)) continue
    for (const key of resources) {
      const value = values[key] ?? 0, weight = big(weights[key])
      if (!source || big(value) > big(source[key])) valid = false
      half += big(value) * weight
      if (value > 0) smallest = smallest === null || weight < smallest ? weight : smallest
    }
    rows.push({ planet_id: Number(id), metal: String(values.metal ?? 0), crystal: String(values.crystal ?? 0), deuterium: String(values.deuterium ?? 0) })
  }
  const honorValue = amount(honor)
  if (honorValue === null || big(honorValue) > (big(honorBalance) > 0n ? big(honorBalance) : 0n) || big(honorBalance) < 0n && (honorValue ?? 0) > 0) valid = false
  if ((honorValue ?? 0) > 0) { half += big(honorValue!) * big(weights.honor); smallest = smallest === null ? big(weights.honor) : smallest }
  return { half, points: half / 2n, smallest: smallest ?? 1n, valid, rows, honor: String(honorValue ?? 0) }
}
export function paymentLines(rows: ReturnType<typeof payment>, sources: Source[], data: MerchantData): string[] {
  const lines = rows.rows.map(row => (sources.find(source => source.id === row.planet_id)?.label ?? String(row.planet_id)) + ' · ' + resources.filter(key => big(row[key]) > 0n).map(key => t(key) + ' ' + number(row[key])).join(' / '))
  if (big(rows.honor) > 0n) lines.push(label(data, 'import', 'honor') + ' ' + number(rows.honor))
  return lines
}
export function Payment({ data, sources, draft, setDraft, neededHalf, busy, planet, honor, setHonor, honorBalance = '0', selectSource }: {
  data: MerchantData; sources: Source[]; draft: PaymentDraft; setDraft: (draft: PaymentDraft) => void; neededHalf: bigint; busy: boolean; planet: number
  honor?: string; setHonor?: (value: string) => void; honorBalance?: string; selectSource: (id: number) => void
}) {
  const [sourceId, setSourceId] = useState(sources.some(source => source.id === planet) ? planet : sources[0]?.id ?? 0)
  const source = sources.find(item => item.id === sourceId)
  useEffect(() => { if (sourceId) selectSource(sourceId) }, [sourceId, selectSource])
  const current = draft[sourceId] ?? { metal: '0', crystal: '0', deuterium: '0' }
  const totals = payment(draft, sources, data.dictionary.weights, honor, honorBalance)
  function update(key: Resource, value: string) { setDraft({ ...draft, [sourceId]: { ...current, [key]: value } }) }
  function fill(key: Resource | 'honor') {
    const previous = key === 'honor' ? amount(honor ?? '0') : amount(current[key])
    const weight = big(data.dictionary.weights[key]), remaining = neededHalf - totals.half
    const extra = remaining > 0n ? (remaining + weight - 1n) / weight : 0n
    const available = key === 'honor' ? big(honorBalance) : big(source?.[key] ?? '0')
    const desired = big(previous ?? 0) + extra
    const value = (desired < available ? desired : available) > 0n ? (desired < available ? desired : available) : 0n
    if (key === 'honor') setHonor?.(String(value)); else update(key, String(value))
  }
  return <div className={s.merchantPayment}>
    <label className={s.settingRow}><span>{label(data, 'auction', 'source')}</span><select value={sourceId} disabled={busy} onChange={event => setSourceId(Number(event.target.value))}>{sources.map(item => <option key={item.id} value={item.id}>{item.label}</option>)}</select></label>
    {source && resources.map(key => <div className={s.merchantResourceRow} key={key}><span>{t(key)} ×{data.dictionary.weights[key] / 2}<small className={s.small}>{label(data, 'auction', 'balance')} {number(source[key])}</small></span>
      <AmountInput name={t(key)} value={current[key]} disabled={busy} max={Number(source[key])} onChange={value => update(key, value)} />
      <button disabled={busy} onClick={() => update(key, String(source[key]))}>{label(data, 'auction', 'maximum')}</button><button disabled={busy} onClick={() => fill(key)}>{label(data, 'auction', 'fill')}</button></div>)}
    {honor !== undefined && setHonor && <div className={s.merchantResourceRow}><span>{label(data, 'import', 'honor')} ×{data.dictionary.weights.honor / 2}<small className={s.small}>{number(honorBalance)}</small></span><AmountInput name={label(data, 'import', 'honor')} value={honor} max={Math.max(0, Number(honorBalance))} onChange={setHonor} disabled={busy} /><button disabled={busy} onClick={() => fill('honor')}>{label(data, 'auction', 'fill')}</button></div>}
    {paymentLines(totals, sources, data).map((line, i) => <div className={s.linkRow} key={i}><span className={s.small}>{line}</span><button disabled={busy} aria-label={t('close')} onClick={() => {
      const row = totals.rows[i]
      if (row) { const next = { ...draft }; delete next[row.planet_id]; setDraft(next) }
      else setHonor?.('0')
    }}>×</button></div>)}
    {!totals.valid && <p className={s.warning}>{t('resourcesLow')}</p>}
    <button disabled={busy} onClick={() => { setDraft({}); setHonor?.('0') }}>{label(data, 'auction', 'clear')}</button>
  </div>
}
