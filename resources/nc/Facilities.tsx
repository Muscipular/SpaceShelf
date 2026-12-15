import { useState } from 'react'
import { boot, duration, formatNumber as n, t } from './api'
import type { Action, FacilityState, Scan, Snapshot, UnitCapacity, Wreck } from './types'
import s from './app.module.css'

type Controls = { act: (action: Action) => void; disabled: boolean }
const clock = (time: number) => new Date(time * 1000).toLocaleString(boot.locale, { hour12: false })

function progress(field: Wreck, now: number) {
  if (field.status === 'completed') return 100
  if (!field.start || !field.end) return 0
  if (field.end <= field.start) return now >= field.end ? 100 : 0
  return Math.max(0, Math.min(100, Math.floor((Math.floor(now) - field.start) / (field.end - field.start) * 100)))
}

function Dock({ dock, now, act, disabled }: Controls & { dock: NonNullable<FacilityState['dock']>; now: number }) {
  const { labels, fields } = dock
  const busy = fields.some(field => field.status === 'repairing')
  return <section className={s.panel}>
    <div className={s.sectionTitle}><h2>{t('wreck')}</h2><span>{t('level')} {dock.level}</span></div>
    {!fields.length && <span className={s.muted}>{dock.level ? labels.empty : labels.required}</span>}
    {fields.map((field, index) => {
      const percent = progress(field, now)
      const ships = field.ships.map(ship => ship.name + ' × ' + n(ship.count)).join(' · ')
      const ready = field.ships.reduce((sum, ship) => sum + Math.floor(ship.count * (percent / 100)), 0)
      const locked = disabled || now >= field.expires
      function submit(operation: 'start' | 'collect' | 'burn') {
        act({ name: 'wreck-' + operation, facility: true, title: labels[operation],
          body: { field_id: field.id, revision: field.revision }, confirm: operation === 'burn',
          detail: '#' + (index + 1) + ' · ' + ships + '\n' + labels.confirm })
      }
      return <div className={s.fleetCard} key={field.id}>
        <div className={s.facilityLine}>
          <strong>#{index + 1} · {labels[field.status]}</strong>
          <span className={s.small}>{labels.expiry.replace('{time_remaining}', duration(field.expires - now))}</span>
        </div>
        <p>{ships}</p>
        {field.status === 'active' && <div className={s.facilityLine}>
          <button className={s.primary} disabled={locked || busy} onClick={() => submit('start')}>{labels.start}</button>
          <button className={s.danger} disabled={locked || busy} onClick={() => submit('burn')}>{labels.burn}</button>
        </div>}
        {(field.status === 'repairing' || field.status === 'completed') && <div className={s.facilityLine}>
          <span>{labels.progress} {percent}%</span>
          {field.end && <time title={clock(field.end)}>{duration(field.end - now)}</time>}
          {field.late ? <span className={s.warning}>{labels.late}</span> :
            <button disabled={locked || !ready} onClick={() => submit('collect')}>{labels.collect} · {n(ready)}</button>}
        </div>}
      </div>
    })}
  </section>
}

function Silo({ capacity, labels, act, disabled }: Controls & { capacity: UnitCapacity; labels: NonNullable<FacilityState['missiles']> }) {
  const { silo, queued } = capacity
  const [amounts, setAmounts] = useState({ ipm: '', abm: '' })
  const stock = { ipm: silo.interplanetary, abm: silo.interceptor }
  const used = (stock.ipm + (queued[503] ?? 0)) * 2 + stock.abm + (queued[502] ?? 0)
  const kinds = ['ipm', 'abm'] as const
  const invalid = kinds.find(key => !/^\d*$/.test(amounts[key]) || Number(amounts[key]) > stock[key])
  const selected = kinds.filter(key => Number(amounts[key]) > 0)
  return <section className={s.panel}>
    <div className={s.sectionTitle}><h2>{t('destroyMissiles')}</h2>
      <span>{t('missileCapacity')} {n(used)} / {n(silo.capacity)}</span>
    </div>
    {kinds.map(key => <div className={s.facilityLine} key={key}>
      <label className={s.grow} htmlFor={'destroy-' + key}>{labels[key]} · {n(stock[key])}</label>
      <input id={'destroy-' + key} inputMode="numeric" value={amounts[key]} placeholder="0" aria-invalid={invalid === key}
        disabled={disabled || !stock[key] && !amounts[key]} onChange={event => setAmounts({ ...amounts, [key]: event.target.value })} />
      <button className={s.quiet} disabled={disabled} onClick={() => setAmounts({ ...amounts, [key]: String(stock[key]) })}>{t('fleetMax')}</button>
    </div>)}
    {invalid && <p className={s.warning}>{/^\d+$/.test(amounts[invalid]) ? labels[invalid === 'ipm' ? 'ipmError' : 'abmError'] : t('unavailable')}</p>}
    <button className={s.danger} disabled={disabled || !selected.length || !!invalid || !silo.capacity}
      onClick={() => act({ name: 'destroy-missiles', title: t('destroyMissiles'), facility: true, confirm: true,
        detail: selected.map(key => labels[key] + ' × ' + n(Number(amounts[key]))).join(' · '),
        body: { ipm: Number(amounts.ipm), abm: Number(amounts.abm), stock_ipm: stock.ipm, stock_abm: stock.abm },
        onResult: () => setAmounts({ ipm: '', abm: '' }) })}>{t('destroyMissiles')}</button>
  </section>
}

function Scanner({ scanner, deuterium, now, act, disabled }: Controls & {
  scanner: NonNullable<FacilityState['scanner']>; deuterium: number; now: number
}) {
  const [system, setSystem] = useState(String(scanner.system))
  const [position, setPosition] = useState('')
  const [scan, setScan] = useState<Scan>()
  const { galaxy, systems, positions, cost, range, level } = scanner
  const valid = (value: string, max: number) => /^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= max
  const distance = Math.abs(Number(system) - scanner.system)
  const inRange = Math.min(distance, systems - distance) <= range
  const coordinates = '[' + galaxy + ':' + Number(system) + ':' + Number(position) + ']'
  const warning = !level ? scanner.required : deuterium < cost ? scanner.insufficient :
    system && (!valid(system, systems) || !inRange) ? scanner.outOfRange : ''
  const price = t('deuterium') + ' −' + n(cost)
  return <section className={s.panel}>
    <div className={s.sectionTitle}><h2>{t('phalanx')}</h2><span>{t('level')} {level}</span></div>
    {level > 0 && <>
      <p className={s.small}>{t('fleetSystem')} {scanner.system} ± {range} · {price}</p>
      <div className={s.facilityLine}>
        <span>{t('fleetGalaxy')} {galaxy}</span>
        <label>{t('fleetSystem')} <input inputMode="numeric" value={system} onChange={e => setSystem(e.target.value)} /></label>
        <label>{t('fleetPosition')} <input inputMode="numeric" placeholder={'1–' + positions} value={position}
          aria-invalid={!!position && !valid(position, positions)} onChange={e => setPosition(e.target.value)} /></label>
        <button className={s.primary} disabled={disabled || !!warning || !valid(system, systems) || !valid(position, positions)}
          onClick={() => act({ name: 'phalanx', facility: true, title: scanner.use, confirm: true,
            detail: t('planet') + ' ' + coordinates + ' · ' + price,
            body: { galaxy, system: Number(system), position: Number(position), cost }, onResult: result => setScan(result.scan) })}>
          {scanner.use}
        </button>
      </div>
    </>}
    {warning && <span className={s.warning}>{warning}</span>}
    {scan && <>
      <div className={s.facilityLine}><strong>{scan.target}</strong><time>{clock(scan.time)}</time></div>
      {!scan.rows.length && <span className={s.muted}>{t('fleetEmpty')}</span>}
      {scan.rows.map((row, index) => <div key={index} className={s.fleetCard}>
        <div className={s.facilityLine}>
          <strong>{row.mission}{row.returning && ' · ' + t('fleetReturning')}</strong>
          <span>{row.from} → {row.to}</span>
          <strong>{duration(row.arrival - now)}</strong><time>{clock(row.arrival)}</time>
        </div>
        <span className={s.small}>{row.direction} · {t('fleetShips')} {n(row.count)} · {t('fleetSpeed')} {n(row.speed)}</span>
      </div>)}
    </>}
  </section>
}

export default function Facilities({ data, now, deuterium, ...controls }: Controls & {
  data: Snapshot; now: number; deuterium: number
}) {
  const state = data.facilities
  if (!state) return null
  return <>
    {state.dock && <Dock dock={state.dock} now={now} {...controls} />}
    {state.missiles && data.unitCapacity && <Silo capacity={data.unitCapacity} labels={state.missiles} {...controls} />}
    {state.scanner && <Scanner scanner={state.scanner} deuterium={deuterium} now={now} {...controls} />}
  </>
}
