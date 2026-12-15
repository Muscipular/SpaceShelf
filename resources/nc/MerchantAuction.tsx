import { useState } from 'react'
import { Link } from 'react-router'
import { duration, t } from './api'
import { Empty } from './components'
import { Payment, payment, paymentLines, type PaymentDraft } from './merchant-ui'
import { big, halfNumber, label, merchantPost, number, serverDate, useDraft, type PanelProps } from './merchant-state'
import s from './app.module.css'

export function Auction(props: PanelProps & { history: number; setHistory: (value: number) => void; selectSource: (id: number) => void }) {
  const { data, busy, planet, now, review, context, history, setHistory, selectSource } = props
  const state = data.auction!, round = state.round, a = (key: string) => label(data, 'auction', key)
  const [draft, setDraft] = useDraft<PaymentDraft>(context, {})
  const total = payment(draft, state.sources, data.dictionary.weights)
  const needed = round ? big(round.minimum) - big(round.mine) : 0n
  const after = big(round?.mine ?? '0') + total.points
  const missing = needed > total.points ? needed - total.points : 0n
  return <>
    <section className={s.panel}>
      <div className={s.sectionTitle}><strong>{a(state.phase)}</strong><span className={s.small}>{serverDate(now)} · {state.timezone_label}</span></div>
      {round && <div className={s.merchantLot}><img src={round.item.image} alt="" width="72" height="72" /><div><h2>{round.item.name} <span className={s.small}>{a('owned')} {number(round.owned)}</span></h2><p>{round.item.effect}</p>
        <p>{state.phase === 'open' ? round.minutes <= 5 ? a('soon') : a('minutes').replace(':minutes', String(round.minutes)) : a(state.phase)}</p></div></div>}
      {state.phase === 'sold' && round?.leading && <Link to={'/merchant?planet=' + planet + '&tab=inventory'}>{label(data, 'auction', 'inventory')}</Link>}
      {state.phase === 'waiting' && <p>{a('waiting')} {serverDate(state.next)} · {duration(state.next - now)}</p>}
      {round && <><div className={s.merchantFacts}>{[['opening', round.opening], ['highest', round.seq ? round.highest : '0'], ['count', round.seq], ['mine', round.mine]].map(([key, value]) => <span key={key}>{a(String(key))} <strong>{number(value)}</strong></span>)}
        <span>{a('leader')} <strong>{round.leader ?? '—'}</strong></span></div>
        <p className={round.leading ? s.muted : s.small}>{round.leading ? a('leading') : big(round.mine) > 0n ? a('outbid') : ''}</p>
      </>}
    </section>
    {round && state.phase === 'open' && <section className={s.panel}><h2>{a('bid')}</h2>
      <Payment data={data} sources={state.sources} draft={draft} setDraft={setDraft} neededHalf={needed * 2n} busy={busy || data.vacation} planet={planet} selectSource={selectSource} />
      <div className={s.merchantFacts}>{[['minimum', big(round.minimum)], ['needed', needed], ['draft', total.points], ['after', after], ['missing', missing]].map(([key, value]) => <span key={String(key)}>{a(String(key))} <strong>{number(value)}</strong></span>)}</div>
      <button className={s.primary} disabled={busy || data.vacation || !total.valid || !total.rows.length || after < big(round.minimum)} onClick={() => review({
        kind: 'auction', endpoint: 'bids/' + round.id, body: { request_id: crypto.randomUUID(), expected_seq: round.seq, sources: total.rows },
        title: a('bid'), lines: [round.item.name, ...paymentLines(total, state.sources, data), a('after') + ' ' + number(after), a('warning')], draft: context,
      })}>{a('bid')}</button>
    </section>}
    <section className={s.panel}><div className={s.sectionTitle}><h2>{a('history')}</h2><button disabled={busy} onClick={() => setHistory(history === 3 ? 10 : 3)}>{a(history === 3 ? 'more' : 'less')}</button></div>
      {state.history.map((item, index) => <div key={index} className={s.linkRow}><span>{item.name}<small className={s.small}>{serverDate(item.at)} · {item.winner ?? a(item.status)}</small></span><strong>{number(item.price)}</strong></div>)}
      {!state.history.length && <Empty>{a('no_history')}</Empty>}
    </section>
  </>
}

export function ImportExport({ data, busy, planet, now, review, refresh, showError, context, selectSource }: PanelProps & { selectSource: (id: number) => void }) {
  const state = data.import!, offer = state.offer, i = (key: string) => label(data, 'import', key)
  const [draft, setDraft] = useDraft<{ sources: PaymentDraft; honor: string }>(context, { sources: {}, honor: '0' })
  const [creating, setCreating] = useState(false)
  const total = payment(draft.sources, state.sources, data.dictionary.weights, draft.honor, state.honor)
  const price = big(offer?.price ?? '0'), target = price * 2n
  const valid = total.valid && total.half >= target && total.half - target < total.smallest && now < state.next
  return <>
    <section className={s.panel}>
      <div className={s.sectionTitle}><strong>{i(state.phase)}</strong><span>{i('next')} {serverDate(state.next)} · {duration(state.next - now)}</span></div>
      {offer && <><h2>{offer.quality} · {i('price')} {number(offer.price)} {i('points')}</h2>
        {offer.item && <div className={s.merchantLot}><img src={offer.item.image} alt="" width="72" height="72" /><div><strong>{offer.item.name} ×1</strong><p>{offer.item.effect}</p><small>{label(data, 'auction', 'owned')} {number(offer.owned ?? 0)}</small></div></div>}</>}
      {state.phase === 'claimed' && <Link to={'/merchant?planet=' + planet + '&tab=inventory'}>{label(data, 'auction', 'inventory')}</Link>}
      {state.previous && <p className={s.small}>{i('previous')} · {state.previous.day} · {state.previous.name}</p>}
      {state.phase === 'needs_offer' && <button className={s.primary} disabled={busy || creating} onClick={async () => {
        setCreating(true)
        try { await merchantPost('import/today', {}); await refresh() } catch (error) { showError(error instanceof Error ? error.message : t('failed')) } finally { setCreating(false) }
      }}>{t('merchantToday')}</button>}
    </section>
    {offer && state.phase === 'offered' && <section className={s.panel}><h2>{i('buy')}</h2>
      <Payment data={data} sources={state.sources} draft={draft.sources} setDraft={sources => setDraft({ ...draft, sources })} honor={draft.honor} setHonor={honor => setDraft({ ...draft, honor })} honorBalance={state.honor} neededHalf={target} busy={busy || !state.buy} planet={planet} selectSource={selectSource} />
      <p>{i('draft')} {halfNumber(total.half)} / {number(price)} {i('points')}</p>
      {total.half < target && <p className={s.warning}>{i('missing')} {number((target - total.half + 1n) / 2n)}</p>}
      {total.half - target >= total.smallest && <p className={s.warning}>{i('amount')}</p>}
      <button className={s.primary} disabled={busy || !state.buy || !valid} onClick={() => review({
        kind: 'import', endpoint: 'import/' + offer.id + '/buy', title: i('buy'), draft: context,
        body: { request_id: crypto.randomUUID(), expected_revision: offer.revision, sources: total.rows, honor: total.honor },
        lines: [offer.quality + ' · ' + number(offer.price) + ' ' + i('points'), ...paymentLines(total, state.sources, data)],
      })}>{i('buy')}</button>
    </section>}
    {offer?.item && state.phase === 'opened' && <section className={s.panel}>
      <p>{t('darkMatter')} {number(state.dm)} · {i('remaining')} {offer.remaining}</p>
      <div className={s.buttonRow}>
        <button disabled={busy || !state.reroll || now >= state.next} onClick={() => review({
          kind: 'import', endpoint: 'import/' + offer.id + '/reroll', title: i('reroll'),
          body: { request_id: crypto.randomUUID(), expected_revision: offer.revision },
          lines: [i('replace') + ' · ' + offer.item!.name, t('darkMatter') + ' −' + number(offer.fee), i('remaining') + ' ' + (offer.remaining - 1)],
        })}>{i('reroll')} · {number(offer.fee)} {t('darkMatter')}</button>
        <button className={s.primary} disabled={busy || !state.claim} onClick={() => review({
          kind: 'import', endpoint: 'import/' + offer.id + '/claim', title: i('claim'),
          body: { request_id: crypto.randomUUID(), expected_revision: offer.revision }, lines: [offer.item!.name + ' ×1'],
        })}>{i('claim')}</button>
      </div>
    </section>}
  </>
}
