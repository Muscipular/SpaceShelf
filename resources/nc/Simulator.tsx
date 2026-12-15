import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate, useSearchParams } from 'react-router'
import { boot, formatNumber as n, request, t } from './api'
import { Loading, useToast } from './components'
import { simulateLocally } from './simulator-pool'
import { amount, draft, groups, keys, labels, minerals, numbers, parseSide,
  type Config, type Counts, type Draft, type Fields, type Group, type Report, type Result, type Side, type Summary } from './simulator-state'
import s from './app.module.css'
import css from './simulator.module.css'

const sides: Side[] = ['attacker', 'defender']
const sideTitle = (side: Side) => t(side === 'attacker' ? 'reportAttacker' : 'reportDefender')
const target = (report: Summary) => `[${report.coordinates}] ${t(report.type === 3 ? 'moon' : 'planet')} · ${report.player} · ${report.time ? new Date(report.time * 1000).toLocaleString(boot.locale) : '—'}`
const total = (counts: Counts) => Object.values(counts).reduce((sum, a) => sum + a, 0)
const endpoint = '/nc/api/simulator'
const stock = (report?: Report): Fields => Object.fromEntries(minerals.map(key => [key, String(report?.resources?.[key] ?? '')]))

function Input({ label, value, change, tech = false, available, bonus }: {
  label: string; value: string; change: (value: string) => void; tech?: boolean; available?: number; bonus?: number
}) {
  const parsed = amount(value, tech)
  const excess = available !== undefined && parsed !== null ? parsed - available : 0
  return <div className={css.field}>
    <input type="text" inputMode={tech ? 'numeric' : 'text'} aria-label={label} value={value} maxLength={64}
      placeholder="—" aria-invalid={parsed === null && !!value} onFocus={e => e.currentTarget.select()}
      onChange={e => change(e.target.value)} onBlur={() => { if (parsed !== null && String(parsed) !== value) change(String(parsed)) }} />
    {excess > 0 && <small className={s.warning}>{t('simExcess')} {n(excess)}</small>}
    {bonus !== undefined && <small>+{bonus} = {parsed === null ? '—' : parsed + bonus}</small>}
  </div>
}

function Results({ result, config, drafts, report, missing }: {
  result: Result; config: Config; drafts: Record<Side, Draft>; report?: Report; missing: Group[]
}) {
  const format = new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 })
  const average = (value: number) => format.format(value / result.runs)
  const outcomes = [['simAttackWin', result.attacker], ['reportDraw', result.draw], ['simDefenseWin', result.defender]] as const
  const resources = [
    [sideTitle('attacker') + ' · ' + t('reportLosses'), result.attackerResourceLoss],
    [sideTitle('defender') + ' · ' + t('reportLosses'), result.defenderResourceLoss],
    [t('fleetDebris'), result.debris], [t('reportLoot') + ` (${result.lootPercentage}%)`, result.loot],
  ] as const
  return <section aria-live="polite" className={`${s.panel} ${css.results}`}>
    <div className={s.sectionTitle}><h2>{t('simRuns')} {result.runs}</h2><span>{t('simAverage')} · {t('reportRound')} {average(result.rounds)}</span></div>
    <div className={css.odds}>{outcomes.map(([title, count]) => <div key={title}>
      <span>{t(title)} · {count}</span><strong>{average(count * 100)}%</strong>
    </div>)}</div>
    <div className={css.ratio}>{outcomes.map(([title, count]) => <span key={title} style={{ flex: count }} />)}</div>
    {report && <div className={css.source}>{t('simAssumed')} · {[
      ...missing.map(group => t(labels[group])), ...(report.classId == null ? [t('characterclass')] : []),
      t('unitBonus_alliance') + ' +' + drafts.defender.bonus,
    ].join(' · ')}</div>}
    <div className={css.scroll}><table>
      <thead><tr><th>{t('simAverage')}</th>{minerals.map(key => <th key={key}>{t(key)}</th>)}</tr></thead>
      <tbody>{resources.map(([title, values]) => values && <tr key={title}><th>{title}</th>
        {minerals.map(key => <td key={key}>{average(values[key])}</td>)}</tr>)}</tbody>
    </table></div>
    {result.moonChance !== null && <div>{t('reportMoonChance')} {average(result.moonChance)}%</div>}
    {sides.map(side => {
      const units = numbers(drafts[side].units)!
      const lost = side === 'attacker' ? result.attackerUnitsLost : result.defenderUnitsLost
      if (!total(units)) return null
      return <div key={side} className={css.scroll}><table>
        <thead><tr><th>{sideTitle(side)} · {t('simAverage')}</th><th>{t('reportLosses')}</th><th>{t('reportRemaining')}</th></tr></thead>
        <tbody>{config.units.filter(item => units[item.key] > 0).map(({ key, title }) => <tr key={key}>
          <th>{title}</th><td>{average(lost[key] ?? 0)}</td><td>{average(units[key] * result.runs - (lost[key] ?? 0))}</td>
        </tr>)}</tbody>
      </table></div>
    })}
  </section>
}

export default function Simulator({ planet, disabled }: { planet: number; disabled: boolean }) {
  const [params] = useSearchParams()
  const initial = params.get('message')
  const route = useLocation()
  const navigate = useNavigate()
  const { toast, showToast } = useToast()
  const [config, setConfig] = useState<Config>()
  const [own, setOwn] = useState<Draft>()
  const [enemy, setEnemy] = useState<Draft>()
  const [report, setReport] = useState<Report>()
  const [query, setQuery] = useState('')
  const [type, setType] = useState(0)
  const [resources, setResources] = useState<Fields>(stock)
  const [moonless, setMoonless] = useState(false)
  const [runs, setRuns] = useState(10)
  const [result, setResult] = useState<Result>()
  const [loading, setLoading] = useState(true)
  const [reading, setReading] = useState(false)
  const [running, setRunning] = useState(false)
  const [done, setDone] = useState(0)
  const [source, setSource] = useState<number>()
  const [failedReport, setFailedReport] = useState<number>()
  const ownRequest = useRef<AbortController | null>(null)
  const reportRequest = useRef<AbortController | null>(null)
  const simulation = useRef<AbortController | null>(null)
  const configured = !!config

  function invalidate() {
    simulation.current?.abort()
    simulation.current = null
    setRunning(false)
    setResult(undefined)
  }
  async function refresh(part: 'all' | 'ships' | 'research') {
    ownRequest.current?.abort()
    const controller = new AbortController()
    ownRequest.current = controller
    setLoading(true)
    invalidate()
    try {
      const data = await request<Config>(endpoint + '?planet_id=' + planet, { signal: controller.signal })
      if (controller.signal.aborted) return
      setConfig(data)
      setSource(planet)
      const fresh = draft(data, 'attacker')
      setOwn(previous => !previous || part === 'all' ? fresh : part === 'ships'
        ? { ...previous, units: fresh.units } : { ...fresh, units: previous.units })
      setEnemy(previous => previous ?? draft(data, 'defender'))
    } catch (error) {
      if (!controller.signal.aborted) showToast((error as Error).message, 'error')
    } finally {
      if (!controller.signal.aborted) setLoading(false)
    }
  }
  async function loadReport(id: number) {
    if (!config) return
    reportRequest.current?.abort()
    const controller = new AbortController()
    reportRequest.current = controller
    invalidate()
    setReading(true)
    setFailedReport(undefined)
    try {
      const next = id ? await request<Report>(endpoint + '/reports/' + id, { signal: controller.signal }) : undefined
      if (controller.signal.aborted) return
      setReport(next)
      setEnemy(draft(config, 'defender', next))
      setResources(stock(next))
      setMoonless(false)
    } catch (error) {
      if (!controller.signal.aborted) {
        setFailedReport(id)
        showToast((error as Error).message, 'error')
      }
    } finally {
      if (!controller.signal.aborted) setReading(false)
    }
  }
  useEffect(() => {
    window.scrollTo(0, 0)
    return () => { reportRequest.current?.abort(); simulation.current?.abort() }
  }, [])
  useEffect(() => {
    void refresh('all')
    return () => { ownRequest.current?.abort(); simulation.current?.abort() }
  }, [planet])
  useEffect(() => {
    if (configured && initial) void loadReport(Number(initial))
  }, [configured, initial])

  if (!config || !own || !enemy || source !== planet) return <>
    {toast}
    {loading ? <Loading variant="table" rows={12} /> : <button onClick={() => void refresh('all')}>{t('refresh')}</button>}
  </>
  const data = config
  const drafts = { attacker: own, defender: enemy }
  const attacker = parseSide(own), defender = parseSide(enemy)
  const supplied = numbers(resources)
  const count = attacker && defender ? total(attacker.units) + total(defender.units) : 0
  const limit = data.runs.find(option => option.count === runs)!.limit
  const busy = disabled || loading || reading
  const missing = groups.filter(group => report && report[group] == null)
  const empty = (group: Group) => keys(data, group, 'defender').filter(key => !(group === 'research' ? enemy.research : enemy.units)[key])
  const invalid = missing.some(group => empty(group).length) ? 'reportUnscanned'
    : !attacker || !defender || Object.values(resources).some(value => value && amount(value) === null) ? 'simInvalid'
    : !total(attacker.units) ? 'selectShips' : count > limit ? 'simLimit' : ''
  function edit(side: Side, patch: Partial<Draft>) {
    invalidate()
    const update = side === 'attacker' ? setOwn : setEnemy
    update(previous => previous && { ...previous, ...patch })
  }
  function fill(group: Group) {
    const field = group === 'research' ? 'research' : 'units'
    edit('defender', { [field]: { ...drafts.defender[field], ...Object.fromEntries(empty(group).map(name => [name, '0'])) } })
  }
  function cell(side: Side, key: string, title: string, tech: boolean) {
    const item = drafts[side]
    const field = tech ? 'research' : 'units'
    const bonus = tech && key !== 'hyperspace_technology' && key !== 'laser_technology'
      ? (data.classes.find(entry => entry.id === item.classId)?.bonus ?? 0) + item.bonus : undefined
    return <Input key={side} label={sideTitle(side) + ' ' + title} tech={tech} value={item[field][key]} bonus={bonus}
      available={!tech && side === 'attacker' ? data.own.ships[key] : undefined}
      change={value => edit(side, { [field]: { ...item[field], [key]: value } })} />
  }
  async function simulate() {
    if (simulation.current || loading || reading || invalid || !attacker || !defender) return
    const controller = new AbortController()
    simulation.current = controller
    setDone(0)
    setRunning(true)
    setResult(undefined)
    try {
      const result = await simulateLocally({ units: data.units, rules: data.rules, classes: data.classes,
        attacker, defender, resources: supplied, moonless }, runs, count, controller.signal, setDone)
      if (!controller.signal.aborted) setResult(result)
    } catch {
      if (!controller.signal.aborted) showToast(t('simLocalError'), 'error')
    } finally {
      if (!controller.signal.aborted) { simulation.current = null; setRunning(false) }
    }
  }
  const reports = data.reports.filter(item => (!type || item.type === type) && item.coordinates.includes(query.trim().replace(/[\[\]]/g, '')))
  if (report && !reports.some(item => item.id === report.id)) reports.unshift(report)
  return <div className={css.sim}>
    {toast}
    <section className={s.panel}>
      <div className={css.bar}>
        {route.state?.fromMessages && <button onClick={() => navigate(-1)}>‹ {t('messages')}</button>}
        <button disabled={busy} onClick={() => void refresh('ships')}>{t('simShips')}</button>
        <button disabled={busy} onClick={() => void refresh('research')}>{t('simTech')}</button>
        <input className={css.coords} placeholder="1:2:3" aria-label={t('messageTargetCoordinates')} value={query} onChange={e => setQuery(e.target.value)} />
        <select value={type} aria-label={t('reportTarget')} onChange={e => setType(Number(e.target.value))}>
          <option value={0}>{t('allObjects')}</option><option value={1}>{t('planet')}</option><option value={3}>{t('moon')}</option>
        </select>
        <select className={css.reports} aria-label={t('messageSpyReport')} value={report?.id ?? 0} onChange={e => void loadReport(Number(e.target.value))}>
          <option value={0}>{t('simManual')}</option>
          {reports.map(row => <option key={row.id} value={row.id}>{target(row)}</option>)}
        </select>
        <button disabled={!report || busy} onClick={() => void loadReport(report!.id)}>{t('simReport')}</button>
      </div>
      {report && <div className={css.source}>{target(report)}</div>}
      {failedReport && <div className={css.bar}><span className={s.warning}>{t('messageIncomplete')}</span>
        <button onClick={() => void loadReport(failedReport)}>{t('refresh')}</button>
        <button onClick={() => setFailedReport(undefined)}>{t('close')}</button></div>}
    </section>
    <div className={css.layout} inert={reading || loading} aria-busy={reading || loading}>
      <section className={s.panel}>
        <div className={css.row}><strong>{t('reportObject')}</strong>{sides.map(side => <strong key={side}>{sideTitle(side)}</strong>)}</div>
        <div className={css.row}><span>{t('characterclass')}</span>{sides.map(side =>
          <select key={side} aria-label={sideTitle(side) + ' ' + t('characterclass')} value={drafts[side].classId}
            onChange={e => edit(side, { classId: Number(e.target.value) })}>
            {data.classes.map(entry => <option key={entry.id} value={entry.id}>{entry.title}{entry.bonus > 0 && ` +${entry.bonus}`}</option>)}
          </select>)}</div>
        <div className={css.row}><span>{t('unitBonus_alliance')}</span>{sides.map(side =>
          <label key={side} className={s.check}><input type="checkbox" aria-label={sideTitle(side) + ' ' + t('unitBonus_alliance')}
            checked={!!drafts[side].bonus} onChange={e => edit(side, { bonus: Number(e.target.checked) })} /> +1</label>)}</div>
        {groups.map(group => <div key={group}>
          <div className={css.group}>
            <strong>{t(labels[group])}</strong>
            {group === 'ships' && <button onClick={() => edit('attacker', { units: Object.fromEntries(Object.keys(own.units).map(key => [key, '0'])) })}>{t('fleetClear')} · {sideTitle('attacker')}</button>}
            {missing.includes(group) && <span className={s.warning}>{t('reportUnscanned')}</span>}
            {missing.includes(group) && empty(group).length > 0 && <button onClick={() => fill(group)}>{t('simZero')}</button>}
          </div>
          {group === 'research' ? data.tech.map(item => <div key={item.key} className={css.row}>
            <span>{item.title}</span>{sides.map(side => cell(side, item.key, item.title, true))}
          </div>) : data.units.filter(item => item.group === group).map(item => <div key={item.key} className={css.row}>
            <span>{item.title}</span>{item.fly ? cell('attacker', item.key, item.title, false) : <span className={s.muted}>—</span>}
            {cell('defender', item.key, item.title, false)}
          </div>)}
        </div>)}
      </section>
      <div className={css.output}>
        <section className={s.panel}>
          <div className={css.resources}>{minerals.map(key => <label key={key}>{t(key)}
            <Input label={t(key)} value={resources[key]} change={value => { invalidate(); setResources({ ...resources, [key]: value }) }} />
          </label>)}</div>
          {report?.type !== 3 && <label className={s.check}><input type="checkbox" checked={moonless} onChange={e => { invalidate(); setMoonless(e.target.checked) }} />{t('simMoonless')}</label>}
          <div className={css.bar}>
            <span>{t('simRuns')}</span>
            {data.runs.map(option => <button key={option.count} aria-pressed={runs === option.count}
              onClick={() => { if (runs !== option.count) { invalidate(); setRuns(option.count) } }}>{option.count}</button>)}
            <button className={css.run} disabled={!running && (loading || reading || !!invalid || !!failedReport)}
              onClick={() => running ? invalidate() : void simulate()}>
              {running ? `${done} / ${runs} · ${t('cancel')}` : reading || loading ? t('loading') : t('simRun')}
            </button>
          </div>
          {invalid && <div className={s.warning}>{t(invalid)}{count > limit && ` (${n(count)} / ${n(limit)})`}</div>}
        </section>
        {result && <Results result={result} config={data} drafts={drafts} report={report} missing={missing} />}
      </div>
    </div>
  </div>
}
