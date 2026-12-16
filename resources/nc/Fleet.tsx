import { useContext, useEffect, useId, useMemo, useRef, useState } from 'react'
import { MoveDeadline } from './PlanetManagement'
import { Link, useLocation, useNavigate } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, formatNumber as n, request, t } from './api'
import { Empty, Modal, useToast, Loading, PendingLabel } from './components'
import { nextRefreshDelay } from './state'
import { fleetEstimate, parseResourceAmount, type Destination, type FleetConfig, type FleetInput, type FleetMovements, type FleetPreview, type FleetShip, type FleetSlots, type FleetTarget, type Movement } from './fleet-state'
import s from './app.module.css'
import FleetTemplates, { TemplateChoices } from './FleetTemplates'
import { cargoKeys as resources, useResourceStash, validCargo } from './resource-stash'
import StashList from './StashList'

const endpoint = '/nc/api/fleet/'
const key = ['nc', boot.user?.id, 'fleet', boot.locale]
const polling = () => document.hidden ? false as const : 30000
const clock = (time: number) => new Intl.DateTimeFormat(boot.locale, { month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(time * 1000)
const targetType = (type: number) => t(type === 3 ? 'moon' : type === 2 ? 'fleetDebris' : type === 4 ? 'fleetDeepSpace' : 'planet')
const coords = (target: { galaxy: number; system: number; position: number }) => [target.galaxy, target.system, target.position].join(':')
const read = async <T,>(path: string, signal: AbortSignal) => (await request<{ data: T }>(endpoint + path, { signal })).data
const post = async <T,>(path: string, body: unknown, signal?: AbortSignal) => (await request<{ data: T }>(endpoint + path, { method: 'POST', body: JSON.stringify(body), signal })).data

function Choices({ label, value, options, disabled, compact = false, onChange }: {
  label: string; value: number; options: { value: number; label: string; disabled?: boolean; title?: string }[]
  disabled?: boolean; compact?: boolean; onChange: (value: number) => void
}) {
  const name = useId()
  return <fieldset className={s.choiceField} disabled={disabled}>
    <legend>{label}</legend>
    <div className={compact ? s.speedChoices : s.choices}>
      {options.map(option => <label className={s.choice} key={option.value} title={option.title}>
        <input type="radio" name={name} value={option.value} checked={value === option.value} disabled={option.disabled} onChange={() => onChange(option.value)} />
        <span>{option.label}</span>
      </label>)}
    </div>
  </fieldset>
}

function CargoMeter({ used, capacity }: { used: number | null; capacity: number }) {
  // 燃料由独立燃料容量承担；货舱占用与服务端的三种携带资源求和保持一致。
  const percent = used === null ? null : capacity > 0 ? used / capacity * 100 : used === 0 ? 0 : null
  const over = used !== null && used > capacity
  const label = percent === null ? '—' : new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 1 }).format(percent) + '%'
  return <div className={s.cargoMeter + (over ? ' ' + s.cargoOver : '')}>
    <div className={s.cargoHeading}><span>{t('cargoUsage')}</span><strong>{label}</strong></div>
    <progress max="100" value={Math.min(100, Math.max(0, percent ?? (over ? 100 : 0)))} aria-label={t('cargoUsage')} aria-valuetext={label} />
    <div className={s.cargoHeading}><small>{used === null ? '—' : n(used)} / {n(capacity)}</small>{over && <small>{t('fleetCargoExceeded')}</small>}</div>
  </div>
}

function Slots({ value }: { value?: FleetSlots }) {
  return <div className={s.fleetSlots}>{(['fleet', 'expedition'] as const).map(kind => <span key={kind}>{t(kind === 'fleet' ? 'fleetSlots' : 'fleetExpeditionSlots')} <strong>{value?.[kind].used ?? '—'} / {value?.[kind].max ?? '—'}</strong></span>)}</div>
}
function Failure({ error }: { error: Error | null }) {
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [error])
  return error && <p className={s.error} role="alert">{error.message}{error instanceof ApiError && error.status === 419 && <button onClick={() => location.reload()}>{t('reload')}</button>}</p>
}

export default function Fleet({ planet, now, dispatch, disabled }: { planet: number; now: number; dispatch: boolean; disabled: boolean }) {
  const client = useQueryClient()
  const route = useLocation()
  const templates = route.pathname === '/fleet/templates'
  async function changed() {
    await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    if ('BroadcastChannel' in window) {
      const channel = new BroadcastChannel('spaceshelf-nc')
      channel.postMessage({ user: boot.user!.id, changed: true }); channel.close()
    }
  }
  return <>
    <nav className={s.fleetTabs}>
      <Link className={!dispatch && !templates ? s.selectedTab : ''} to={'/fleet?planet=' + planet}>{t('fleetMovements')}</Link>
      <Link className={dispatch ? s.selectedTab : ''} to={dispatch ? route.pathname + route.search : '/fleet/dispatch?planet=' + planet}>{t('fleetDispatch')}</Link>
      <Link className={templates ? s.selectedTab : ''} to={'/fleet/templates?planet=' + planet}>{t('standardFleets')}</Link>
    </nav>
    {templates ? <FleetTemplates key={planet} planet={planet} disabled={disabled} changed={changed} /> : dispatch ? <Dispatch key={planet} planet={planet} now={now} disabled={disabled} changed={changed} />
      : <Movements key={planet} planet={planet} now={now} disabled={disabled} changed={changed} />}
    <a className={s.textLink} href={'/nc/legacy/fleet?' + new URLSearchParams({ planet: String(planet), return: '/nc/fleet' + (dispatch ? '/dispatch' : '') + '?planet=' + planet })}>{t('fleetLegacy')} ↗</a>
  </>
}

function JourneyTimes({ item, now }: { item: Movement; now: number }) {
  const journey = item.journey
  if (!journey) return <div className={s.movementTimer}><strong>{item.nextAt > now ? duration(item.nextAt - now) : t('fleetSettling')}</strong><small>{clock(item.nextAt)}</small></div>
  const estimatedReturn = journey.returnExpected && journey.departureAt !== null && journey.arrivalAt !== null
    ? (journey.holdingUntil ?? journey.arrivalAt) + Math.max(0, journey.arrivalAt - journey.departureAt) : null
  const returnAt = journey.returnAt ?? estimatedReturn
  function stage(label: string, at: number | null, done: boolean) {
    return <span className={s.journeyStage}><span>{t(label)}</span>{at === null ? <span>—</span> : <>
      <strong className={done ? s.muted : ''}>{done ? t('fleetStageDone') : at > now ? duration(at - now) : t('fleetSettling')}</strong>
      <span aria-hidden="true">/</span><time dateTime={new Date(at * 1000).toISOString()}>{clock(at)}</time>
    </>}</span>
  }
  return <div className={s.movementTimeline} aria-label={t('fleetJourney')}>
    <span className={s.journeyStage}>{t('fleetDepartureAt')} {journey.departureAt === null ? '—' : <time dateTime={new Date(journey.departureAt * 1000).toISOString()}>{clock(journey.departureAt)}</time>}</span>
    {stage('fleetArrivalAt', journey.arrivalAt, journey.arrivalDone)}
    {journey.holdingUntil !== null && stage('fleetHoldEnd', journey.holdingUntil, journey.holdingDone)}
    {journey.recallAt !== null && <span className={s.journeyStage}>{t('fleetRecallAt')} <time dateTime={new Date(journey.recallAt * 1000).toISOString()}>{clock(journey.recallAt)}</time></span>}
    {returnAt !== null && stage(journey.returnAt === null ? 'fleetEstimatedReturn' : 'fleetReturnAt', returnAt, false)}
  </div>
}

function Movements({ planet, now, disabled, changed }: { planet: number; now: number; disabled: boolean; changed: () => Promise<void> }) {
  const [filter, setFilter] = useState('all')
  const [selected, setSelected] = useState<Movement | null>(null)
  const { toast, showToast } = useToast()
  const query = useQuery({ queryKey: [...key, planet, 'movements'], queryFn: ({ signal }) => read<FleetMovements>('movements?planet_id=' + planet, signal), refetchInterval: polling })
  const mutation = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (id: number) => post('recall', { planet_id: planet, fleet_id: id }),
    onSuccess: async () => { setSelected(null); showToast(t('fleetRecalled')); await changed() },
    onError: async (error) => { setSelected(null); showToast(error.message, 'error', error instanceof ApiError && error.status === 419); await changed() },
  })
  useEffect(() => {
    if (!query.data || document.hidden) return
    const delay = nextRefreshDelay(query.data.movements.map(item => item.nextAt), query.data.serverTime, Date.now() - query.dataUpdatedAt)
    if (delay === null) return
    const timer = setTimeout(() => { if (!document.hidden) void query.refetch() }, delay)
    return () => clearTimeout(timer)
  }, [query.data, query.dataUpdatedAt])
  const movements = query.data?.movements.filter(item => filter === 'all' || (filter === 'current' && [item.from.id, item.to.id].includes(planet)) || (filter === 'own' && item.own) || (filter === 'hostile' && item.status === 'hostile')) ?? []
  return <>
    <div className={s.movementToolbar}>
      <Slots value={query.data?.slots} />
      <div className={s.movementControls}>
        <select aria-label={t('fleetFilter')} value={filter} onChange={e => setFilter(e.target.value)}>
          {[['all', 'fleetAll'], ['current', 'fleetCurrent'], ['own', 'fleetOwn'], ['hostile', 'hostile']].map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
        </select>
        <button disabled={query.isFetching || mutation.isPending} onClick={() => { void query.refetch() }}>{t('refresh')}</button>
      </div>
    </div>
    <Failure error={query.error} />
    {query.isPending && <Loading />}
    {query.data && !movements.length && <Empty>{t('fleetEmpty')}</Empty>}
    {movements.length > 0 && <div className={s.movementList}>{movements.map(item => <article className={s.movementRow} key={item.id}>
      <header className={s.movementHeading}>
        <h2 className={item.status === 'hostile' ? s.warning : ''}>{item.mission}</h2>
        <div className={s.movementRoute}>{[item.from, item.to].map((target, index) => <span className={s.movementTarget} key={index}>
          {index === 1 && <span aria-hidden="true">⇒</span>}
          {target.name && target.name !== target.coordinates && <strong>{target.name}</strong>}
          <small>[{targetType(target.type)}]</small><span className={s.movementCoordinates}>({target.coordinates})</span>
        </span>)}</div>
        <span className={s.badge}>{t(item.phase)}</span>
        {item.canRecall && <button disabled={disabled || mutation.isPending || item.nextAt <= now && item.phase !== 'fleetHolding'} onClick={() => setSelected(item)}>{t('fleetRecall')}</button>}
        <JourneyTimes item={item} now={now} />
        {(item.ships.length > 0 || item.cargo !== null || item.count !== null) && <div className={s.movementDetails} role="group" aria-label={t('fleetDetails')}>
          <div className={s.movementContents}>
            {item.count !== null && <span>{t('fleetShips')} <strong>{n(item.count)}</strong></span>}
            {item.ships.map(ship => <span key={ship.id}>{ship.title}{ship.amount !== null && <> <strong>{n(ship.amount)}</strong></>}</span>)}
          </div>
          {item.cargo && <div className={s.movementContents}>{resources.map(name => <span key={name}>{t(name)} <strong>{n(item.cargo![name])}</strong></span>)}</div>}
        </div>}
      </header>
    </article>)}</div>}
    {!selected && toast}
    {selected && <Modal title={t('fleetRecall')} notification={toast} busy={mutation.isPending} onClose={() => setSelected(null)}>
      <p>{selected.mission}</p><p>{selected.from.coordinates} → {selected.to.coordinates}</p>
      <div className={s.buttonRow}><button disabled={mutation.isPending} onClick={() => setSelected(null)}>{t('back')}</button><button className={s.primary} disabled={disabled || mutation.isPending} onClick={() => mutation.mutate(selected.id)}><PendingLabel pending={mutation.isPending} label="confirm" busyLabel="submitting" /></button></div>
    </Modal>}
  </>
}

function Dispatch({ planet, now, disabled, changed }: { planet: number; now: number; disabled: boolean; changed: () => Promise<void> }) {
  const config = useQuery({ queryKey: [...key, planet, 'dispatch'], queryFn: ({ signal }) => read<FleetConfig>('dispatch?planet_id=' + planet, signal), refetchInterval: polling })
  return <><Failure error={config.error} />{config.data ? <DispatchForm config={config.data} planet={planet} now={now} disabled={disabled || config.isError} changed={changed} /> : config.isPending && <Loading />}</>
}

// 目标只在进入表单时读取，URL 后续变化不能覆盖已预览或正在发送的内容。
function dispatchPreset(search: string, config: FleetConfig) {
  const params = new URLSearchParams(search)
  const keys = ['galaxy', 'system', 'position', 'type', 'mission'] as const
  if (!keys.some(key => params.has(key))) return { value: null, invalid: false }
  if (!keys.every(key => params.getAll(key).length === 1 && /^\d+$/.test(params.get(key)!))) return { value: null, invalid: true }
  const value = { galaxy: Number(params.get('galaxy')), system: Number(params.get('system')), position: Number(params.get('position')), type: Number(params.get('type')), mission: Number(params.get('mission')) }
  const coordsValid = (['galaxy', 'system', 'position'] as const).every(key => Number.isSafeInteger(value[key]) && value[key] >= 1 && value[key] <= config.bounds[key])
  const compatible = value.mission === 15 ? value.type === 4 && value.position === 16
    : value.mission === 8 ? value.type === 2
    : value.mission === 7 ? value.type === 1 && value.position <= 15
    : value.mission === 9 ? value.type === 3 && value.position <= 15
    : [1, 3, 4, 5, 6].includes(value.mission) && [1, 3].includes(value.type) && value.position <= 15
  return { value: coordsValid && compatible ? value : null, invalid: !coordsValid || !compatible }
}

type ResourceStash = ReturnType<typeof useResourceStash>

function StashTransport({ destination, ships, disabled, choose }: {
  destination: Destination; ships: FleetShip[]; disabled: boolean
  choose: (stash: ResourceStash, shipId: number, count: number) => void
}) {
  const stash = useResourceStash(boot.user!.id, destination.id)
  const { metal, crystal, deuterium } = stash.total
  const total = metal + crystal + deuterium
  if (!validCargo(stash.total) || !Number.isSafeInteger(total)) return null
  return <div className={s.stashTransport}>
    <div className={s.grow}>
      <strong>{destination.name} [{coords(destination)}] · {targetType(destination.type)}</strong>
      <div className={s.templateContents}>{resources.map(key => <span key={key}>{t(key)} <strong>{n(stash.total[key])}</strong></span>)}</div>
    </div>
    <StashList stash={stash} name={destination.name} disabled={disabled} />
    <div className={s.stashGroup}>
      {ships.filter(ship => (ship.id === 202 || ship.id === 203) && ship.cargo > 0).map(ship => {
        // 使用出发天体的实际单舰容量，燃料由独立油舱承担。
        const count = Math.ceil(total / ship.cargo)
        const shortage = count - ship.amount
        return <button type="button" key={ship.id} disabled={disabled || shortage > 0} onClick={() => choose(stash, ship.id, count)}>
          {ship.title} × {n(count)}
          {shortage > 0 && <small className={s.warning}> · {t('resourceMissing')} {n(shortage)}</small>}
        </button>
      })}
    </div>
  </div>
}

function DispatchForm({ config, planet, now, disabled, changed }: { config: FleetConfig; planet: number; now: number; disabled: boolean; changed: () => Promise<void> }) {
  const moveAt = useContext(MoveDeadline)
  const navigate = useNavigate()
  const route = useLocation()
  const [initialSearch] = useState(route.search)
  const [preset] = useState(() => dispatchPreset(initialSearch, config))
  const source = new URLSearchParams(initialSearch)
  const galaxyReturn = '/galaxy?' + new URLSearchParams({ planet: String(planet), ...(source.has('from_galaxy') && source.has('from_system') ? { galaxy: source.get('from_galaxy')!, system: source.get('from_system')! } : {}) })
  const changedLink = route.search !== initialSearch
  const [step, setStep] = useState(0)
  const [input, setInput] = useState<FleetInput>({ planet_id: planet, ships: preset.value?.mission === 6 ? { 210: config.defaultProbes } : {}, galaxy: config.origin.galaxy, system: config.origin.system, position: config.origin.position, type: config.origin.type, mission: 0, speed: 10, hours: preset.value && [5, 15].includes(preset.value.mission) ? 1 : 0, metal: 0, crystal: 0, deuterium: 0, ...preset.value })
  const [confirmed, setConfirmed] = useState<{ input: FleetInput; quote: FleetPreview; title: string; clearLoaded?: () => boolean } | null>(null)
  const [unknown, setUnknown] = useState(false)
  const [shipDrafts, setShipDrafts] = useState<Record<number, string>>({})
  const [resourceDrafts, setResourceDrafts] = useState<Record<(typeof resources)[number], string>>({ metal: '0', crystal: '0', deuterium: '0' })
  const [loaded, setLoaded] = useState<{ destinationId: number; clearLoaded: () => boolean } | null>(null)
  const destination = config.destinations.find(item => item.id !== planet && item.type === input.type
    && item.galaxy === input.galaxy && item.system === input.system && item.position === input.position)
  const destinationId = destination?.id
  const stash = useResourceStash(boot.user!.id, step === 1 ? destinationId : undefined)
  const sending = useRef(false)
  const revision = useRef(0)
  const { toast, showToast, clearToast } = useToast()
  const validShips = Object.values(shipDrafts).every(text => parseResourceAmount(text) !== null)
    && config.ships.some(ship => input.ships[ship.id] > 0)
    && Object.entries(input.ships).every(([id, amount]) => Number.isSafeInteger(amount) && amount >= 0 && amount <= (config.ships.find(ship => ship.id === Number(id))?.amount ?? 0))
  const validTarget = (['galaxy', 'system', 'position'] as const).every(key => Number.isSafeInteger(input[key]) && input[key] >= 1 && input[key] <= config.bounds[key])
  const targetSignature = JSON.stringify([input.galaxy, input.system, input.position, input.type, input.ships])
  const [settledTarget, setSettledTarget] = useState(targetSignature)
  useEffect(() => {
    const timer = setTimeout(() => setSettledTarget(targetSignature), 350)
    return () => clearTimeout(timer)
  }, [targetSignature])
  const targetSettled = targetSignature === settledTarget
  const target = useQuery({
    queryKey: [...key, planet, 'target', input.galaxy, input.system, input.position, input.type, input.ships],
    queryFn: ({ signal }) => post<FleetTarget>('target', input, signal),
    enabled: step === 1 && !preset.invalid && !changedLink && validShips && validTarget && targetSettled,
    staleTime: 30000, retry: false,
  })
  const estimate = useMemo(() => target.data ? fleetEstimate(config, target.data, input) : null, [config, target.data, input])
  const mission = target.data?.missions.find(item => item.id === input.mission)
  const totalCargo = input.metal + input.crystal + input.deuterium
  const resourceSyntaxValid = resources.every(name => parseResourceAmount(resourceDrafts[name]) !== null)
  const cargoCapacity = Math.trunc(config.ships.reduce((total, ship) => total + ship.cargo * (input.ships[ship.id] ?? 0), 0))
  const resourceValid = resourceSyntaxValid && resources.every(name => Number.isSafeInteger(input[name]) && input[name] >= 0 && input[name] <= config.resources[name])
  const hoursValid = Number.isSafeInteger(input.hours) && (input.mission === 15 ? input.hours >= 1 && input.hours <= config.maxExpedition : input.mission === 5 ? input.hours >= 0 && input.hours <= config.maxHolding : input.hours === 0)
  const blocked = disabled || config.vacation || preset.invalid || changedLink
  const preview = useMutation({
    mutationFn: async (draft: FleetInput) => ({ draft, version: revision.current, quote: await post<FleetPreview>('preview', draft) }),
    onSuccess: result => {
      if (result.version !== revision.current) return
      setConfirmed({ input: result.draft, quote: result.quote, title: mission?.title ?? '', clearLoaded: loaded?.clearLoaded }); setStep(2)
    },
    onError: error => { showToast(error.message, 'error', error instanceof ApiError && error.status === 419) },
  })
  const send = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (value: NonNullable<typeof confirmed>) => post<{ id: number }>('send', { ...value.input, token: value.quote.token }),
    onSuccess: async (_, sent) => {
      if (sent.clearLoaded && !sent.clearLoaded()) showToast(`${t('fleetSent')} · ${t('stashFailed')}`, 'error')
      else showToast(t('fleetSent'))
      setConfirmed(null); setStep(0)
      setLoaded(null)
      setShipDrafts({})
      setInput(previous => ({ ...previous, ships: {}, metal: 0, crystal: 0, deuterium: 0, mission: 0, hours: 0 }))
      setResourceDrafts({ metal: '0', crystal: '0', deuterium: '0' })
      await changed()
    },
    onError: async error => {
      const uncertain = error instanceof ApiError && (error.status === 0 || error.status >= 500)
      setUnknown(uncertain)
      showToast(uncertain ? t('fleetCheckResult') : error.message, 'error', error instanceof ApiError && error.status === 419)
      if (!uncertain) { setConfirmed(null); setStep(1) }
      await changed()
    },
    onSettled: () => { sending.current = false },
  })
  function update(patch: Partial<FleetInput>) {
    revision.current++
    setInput(previous => ({ ...previous, ...patch })); setConfirmed(null)
  }
  function chooseShips(ships: FleetInput['ships']) {
    setShipDrafts({})
    update({ ships })
  }
  function editShip(id: number, text: string) {
    setShipDrafts(previous => ({ ...previous, [id]: text }))
    update({ ships: { ...input.ships, [id]: parseResourceAmount(text) ?? 0 } })
  }
  function loadCargo(source: ResourceStash, targetId: number, patch: Partial<FleetInput> = {}) {
    if (!validCargo(source.total)) return
    const { metal, crystal, deuterium } = source.total
    setLoaded({ destinationId: targetId, clearLoaded: source.clearLoaded })
    setResourceDrafts({ metal: String(metal), crystal: String(crystal), deuterium: String(deuterium) })
    update({ ...patch, metal, crystal, deuterium })
  }
  function chooseTransport(body: Destination, source: ResourceStash, shipId: number, count: number) {
    const { galaxy, system, position, type } = body
    setShipDrafts({})
    loadCargo(source, body.id, { galaxy, system, position, type, ships: { [shipId]: count }, mission: 3, hours: 0 })
    clearToast()
    setStep(1)
  }
  // 暂存货物跟随目标天体。只手填的货物沿用原来的切换行为。
  const changedDestination = loaded !== null && loaded.destinationId !== destinationId
  useEffect(() => {
    if (!changedDestination || send.isPending || unknown) return
    revision.current++
    setConfirmed(null)
    setStep(previous => Math.min(previous, 1))
    setLoaded(null)
    setResourceDrafts({ metal: '0', crystal: '0', deuterium: '0' })
    setInput(previous => ({ ...previous, metal: 0, crystal: 0, deuterium: 0 }))
  }, [changedDestination, send.isPending, unknown])
  useEffect(() => {
    if (config.speeds.includes(input.speed) || !config.speeds.length) return
    revision.current++
    setConfirmed(null)
    setStep(previous => Math.min(previous, 1))
    setInput(previous => ({ ...previous, speed: config.speeds[0] }))
    showToast(t('changed'), 'error')
  }, [config.speeds, input.speed, showToast])
  const busy = preview.isPending || send.isPending
  const ready = !blocked && !busy && validShips && validTarget && targetSettled && mission?.available && !target.isFetching && !target.isError && estimate && resourceValid && hoursValid && config.speeds.includes(input.speed) && totalCargo <= estimate.cargo && estimate.fuel <= estimate.fuelCapacity && input.deuterium + estimate.fuel <= config.resources.deuterium
  if (preset.invalid) return <section className={s.panel}><p className={s.error} role="alert">{t('galaxyInvalidTarget')}</p><Link to={galaxyReturn}>{t('galaxyBack')}</Link></section>
  return <>
    {(preset.value || source.has('from_galaxy') || changedLink) && <div className={s.galaxyNavigation}>
      <span>{t('fleetTargetCargo')} · [{coords(input)}] · {targetType(input.type)}</span>
      <button disabled={busy || unknown} onClick={() => navigate(galaxyReturn)}>{t('galaxyBack')}</button>
    </div>}
    {changedLink && <p className={s.warning} role="alert">{t('galaxyChangedTarget')}</p>}
    <Slots value={config.slots} />
    <ol className={s.fleetSteps}>{['fleetSelectShips', 'fleetTargetCargo', 'confirm'].map((label, index) => <li className={index === step ? s.activeStep : ''} key={label}>{index + 1}. {t(label)}</li>)}</ol>
    {step === 0 && <section className={s.panel}>
      <h2>{t('fleetSelectShips')}</h2>
      <div className={s.stashTransports}>
        <h3>{t('stashList')}</h3>
        {config.destinations.filter(body => body.id !== planet).map(body =>
          <StashTransport key={body.id} destination={body} ships={config.ships} disabled={busy || blocked}
            choose={(source, shipId, count) => chooseTransport(body, source, shipId, count)} />)}
      </div>
      <TemplateChoices planet={planet} disabled={busy || blocked} choose={chooseShips} />
      {config.ships.filter(ship => ship.amount > 0 || input.ships[ship.id] > 0 || shipDrafts[ship.id] !== undefined).map(ship => {
        const text = shipDrafts[ship.id] ?? String(input.ships[ship.id] ?? 0)
        const parsed = parseResourceAmount(text)
        const normalize = () => {
          if (parsed !== null) setShipDrafts(previous => ({ ...previous, [ship.id]: String(parsed) }))
        }
        return <div className={s.fleetShipRow} key={ship.id}>
          <span>{ship.title}<small className={s.small}>{t('available')} {n(ship.amount)}</small>
            {parsed === null ? <small className={s.warning}>{t('resourceAmountInvalid')}</small>
              : parsed > ship.amount ? <small className={s.warning}>{t('resourceMissing')} {n(parsed - ship.amount)}</small>
                : /[kmbg万亿]/i.test(text) && <small className={s.small}>= {n(parsed)}</small>}
          </span>
          <input type="text" inputMode="text" aria-label={ship.title} autoComplete="off" autoCapitalize="none" spellCheck={false}
            maxLength={64} placeholder="1.5k / 2m" value={text} disabled={busy} aria-invalid={parsed === null || parsed > ship.amount}
            onChange={e => editShip(ship.id, e.target.value)} onBlur={normalize}
            onKeyDown={e => { if (e.key === 'Enter' && !e.nativeEvent.isComposing) { e.preventDefault(); normalize() } }} />
          <button type="button" className={s.quiet} disabled={busy} onClick={() => editShip(ship.id, String(ship.amount))}>{t('fleetMax')}</button>
        </div>
      })}
      {!config.ships.some(ship => ship.amount > 0) && <Empty>{t('noShips')}</Empty>}
      <div className={s.buttonRow}><button onClick={() => chooseShips({})}>{t('fleetClear')}</button><button className={s.primary} disabled={!validShips || blocked || busy} onClick={() => { clearToast(); setStep(1) }}>{t('fleetNext')}</button></div>
    </section>}
    {step === 1 && <section className={s.panel}>
      <h2>{t('fleetTargetCargo')}</h2>
      <label className={s.field}>{t('fleetOwnTarget')}<select value={destinationId ?? ''} disabled={busy} onChange={e => {
        const destination = config.destinations.find(item => item.id === Number(e.target.value))
        if (destination) update({ galaxy: destination.galaxy, system: destination.system, position: destination.position, type: destination.type, mission: 0, hours: 0 })
      }}><option value="">{t('selectTarget')}</option>{config.destinations.filter(item => item.id !== planet).map(item => <option value={item.id} key={item.id}>{item.name} [{coords(item)}] · {targetType(item.type)}</option>)}</select></label>
      <div className={s.fleetCoordinates}>{(['galaxy', 'system', 'position'] as const).map(key => <label className={s.field} key={key}>{t('fleet' + key[0].toUpperCase() + key.slice(1))}<input type="number" min="1" max={config.bounds[key]} value={input[key]} disabled={busy} onChange={e => update({ [key]: Number(e.target.value), mission: 0, hours: 0 })} /></label>)}</div>
      <Choices label={t('fleetTargetType')} value={input.type} disabled={busy} options={[1, 3, 2, 4].map(type => ({ value: type, label: targetType(type) }))} onChange={type => update({ type, mission: 0, hours: 0 })} />
      <Failure error={target.error} />
      <Choices label={t('fleetMission')} value={input.mission} disabled={!target.data || !targetSettled || target.isFetching || busy}
        options={target.data?.missions.map(item => ({ value: item.id, label: item.title, disabled: !item.available, title: item.reason ?? undefined })) ?? []}
        onChange={mission => update({ mission, hours: [5, 15].includes(mission) ? 1 : 0 })} />
      {mission && !mission.available && <p className={s.warning}>{mission.reason}</p>}
      {target.data && !target.data.missions.some(item => item.available) && <p className={s.warning}>{target.data.missions.find(item => item.reason && item.reason !== t('unavailable'))?.reason ?? t('unavailable')}</p>}
      <Choices label={t('fleetSpeed')} value={input.speed} disabled={busy} compact options={config.speeds.map(speed => ({ value: speed, label: speed * 10 + '%' }))} onChange={speed => update({ speed })} />
      {[5, 15].includes(input.mission) && <label className={s.field}>{t('fleetHoldHours')}<input type="number" min={input.mission === 15 ? 1 : 0} max={input.mission === 15 ? config.maxExpedition : config.maxHolding} value={input.hours} disabled={busy} onChange={e => update({ hours: Number(e.target.value) })} /></label>}
      <div className={s.resourceStash}>
        <h3>{t('fleetCargo')}</h3>
        {destination && <>
          <button type="button" disabled={busy || !validCargo(stash.total)} onClick={() => loadCargo(stash, destination.id)}>{t('stashLoad')}</button>
          <StashList key={destination.id} stash={stash} name={destination.name} disabled={busy} />
        </>}
      </div>
      {resources.map(name => {
        const parsed = parseResourceAmount(resourceDrafts[name])
        const excessive = parsed !== null && parsed > config.resources[name]
        const normalize = () => { if (parsed !== null) setResourceDrafts(previous => ({ ...previous, [name]: String(parsed) })) }
        return <label className={s.settingRow} key={name}><span>{t(name)}<small className={s.small}>{t('available')} {n(config.resources[name])}</small></span>
          <span className={s.resourceEntry}><input type="text" inputMode="text" autoComplete="off" autoCapitalize="none" spellCheck={false} maxLength={64} placeholder="0 / 1.5k / 2m"
            value={resourceDrafts[name]} disabled={busy} aria-invalid={parsed === null || excessive}
            onChange={e => { const value = e.target.value; setResourceDrafts(previous => ({ ...previous, [name]: value })); update({ [name]: parseResourceAmount(value) ?? 0 }) }}
            onBlur={normalize} onKeyDown={e => { if (e.key === 'Enter' && !e.nativeEvent.isComposing) { e.preventDefault(); normalize() } }} />
            {parsed === null ? <small className={s.warning}>{t('resourceAmountInvalid')}</small>
              : excessive ? <small className={s.warning}>{t('resourcesLow')}</small>
                : /[kmbg万亿]/i.test(resourceDrafts[name]) && <small className={s.small}>= {n(parsed)}</small>}
          </span>
        </label>
      })}
      <CargoMeter used={resourceSyntaxValid ? totalCargo : null} capacity={cargoCapacity} />
      {estimate && <div className={s.fleetEstimate}>
        <div><span>{t('fleetFuel')}</span><strong className={input.deuterium + estimate.fuel > config.resources.deuterium || estimate.fuel > estimate.fuelCapacity ? s.warning : ''}>{n(estimate.fuel)}</strong></div>
        <div><span>{t('duration')}</span><strong>{duration(estimate.duration)}</strong></div>
        <div><span>{t('fleetArrival')}</span><strong>{clock(now + estimate.duration)}</strong></div>
        <div><span>{t('fleetDistance')}</span><strong>{n(target.data!.distance)}</strong></div>
      </div>}
      {!validShips && <p className={s.warning}>{t('changed')}</p>}
      <div className={s.buttonRow}><button disabled={busy} onClick={() => { revision.current++; setStep(0) }}>{t('back')}</button><button className={s.primary} disabled={!ready} onClick={() => preview.mutate({ ...input, ships: { ...input.ships } })}><PendingLabel pending={preview.isPending} label="fleetReview" busyLabel="loading" /></button></div>
    </section>}
    {step === 2 && confirmed && <section className={s.panel}>
      <h2>{confirmed.title}</h2>
      <div className={s.fleetRoute}><div><span className={s.small}>{t('fleetFrom')}</span><strong>{config.origin.name}</strong><p>{coords(config.origin)}</p></div><div><span className={s.small}>{t('fleetTo')} · {targetType(confirmed.input.type)}</span><strong>{coords(confirmed.input)}</strong></div></div>
      {config.ships.filter(ship => confirmed.input.ships[ship.id] > 0).map(ship => <div className={s.settingRow} key={ship.id}><span>{ship.title}</span><strong>{n(confirmed.input.ships[ship.id])}</strong></div>)}
      <div className={s.fleetEstimate}>{resources.map(name => <div key={name}><span>{t(name)}</span><strong>{n(confirmed.input[name])}</strong></div>)}
        <div><span>{t('fleetFuel')}</span><strong>{n(confirmed.quote.fuel)}</strong></div><div><span>{t('duration')}</span><strong>{duration(confirmed.quote.duration)}</strong></div><div><span>{t('fleetSpeed')}</span><strong>{confirmed.input.speed * 10}%</strong></div>
        {confirmed.input.hours > 0 && <div><span>{t('fleetHoldHours')}</span><strong>{confirmed.input.hours}</strong></div>}
      </div>
      <CargoMeter used={confirmed.input.metal + confirmed.input.crystal + confirmed.input.deuterium} capacity={confirmed.quote.cargo} />
      {confirmed.quote.expiresAt <= now && <p className={s.warning}>{t('changed')}</p>}
      {moveAt && now + confirmed.quote.duration * (confirmed.input.mission === 4 ? 1 : 2) + confirmed.input.hours * 3600 >= moveAt &&
        <p className={s.warning}>{boot.planetLabels.planet_move_warning}</p>}
      {unknown && <p className={s.warning}>{t('fleetCheckResult')}</p>}
      <div className={s.buttonRow}><button disabled={send.isPending} onClick={() => unknown ? navigate('/fleet?planet=' + planet) : (setConfirmed(null), setStep(1))}>{t(unknown ? 'fleetMovements' : 'back')}</button>
        <button className={s.primary} disabled={blocked || busy || unknown || confirmed.quote.expiresAt <= now} onClick={() => { if (!sending.current) { sending.current = true; send.mutate(confirmed) } }}><PendingLabel pending={send.isPending} label="fleetSend" busyLabel="submitting" /></button></div>
    </section>}
    {toast}
  </>
}
