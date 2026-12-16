import { useEffect, useLayoutEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { Navigate, NavLink, useLocation, useNavigate, useSearchParams } from 'react-router'
import { useIsMutating, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, formatNumber as n, getState, request, safeReturn, t } from './api'
import { Costs, Empty, Loading, Modal, PendingLabel, Queue, useToast } from './components'
import { liveResources, localObject, storageState, nextRefreshDelay } from './state'
import type { Action, GameObject, Snapshot } from './types'
import s from './app.module.css'
import Fleet from './Fleet'
import Simulator from './Simulator'
import Facilities from './Facilities'
import Galaxy from './Galaxy'
import { MoveDeadline, PlanetHeading, PlanetModal, type PlanetDialog } from './PlanetManagement'
import Messages, { MessageBadge } from './Messages'
import Highscore from './Highscore'
import Production from './Production'
import Options, { useOptions } from './Options'
import Merchant from './Merchant'
import Premium from './Premium'
import Alliance from './Alliance'
import CharacterClass from './CharacterClass'
import Chat, { ChatBadge } from './Chat'
import { useBadges } from './Community'
import Buddies from './Buddies'
import Shop from './Shop'
import Rewards from './Rewards'
import BuildingComparison from './BuildingComparison'
import ResearchComparison from './ResearchComparison'
import InformationTabs from './InformationTabs'
import UnitInformation from './UnitInformation'
import RapidfireInformation from './RapidfireInformation'
import { usesLastField } from './building-state'
import { parseResourceAmount } from './fleet-state'
import { cargoKeys, requiredCargo, stashLevels, useResourceStash, validCargo, type StashItem, type StashLevels } from './resource-stash'
import StashList, { stashPlanLabel } from './StashList'
import TechnologyTree from './TechnologyTree'

const languageNames: Record<string, string> = { en: 'English', it: 'Italiano', nl: 'Nederlands', fr: 'Français', 'zh-CN': '简体中文', 'zh-TW': '繁體中文' }

function resourceColor(amount: number, capacity: number | null) {
  // 使用实时数量判断，满仓优先于 85% 预警，运输造成的超仓同样标红。
  if (capacity !== null && amount >= capacity) return s.resourceFull
  if (capacity !== null && amount >= capacity * 0.85 || amount < 0) return s.warning
  return ''
}

function Languages() {
  return <label className={s.field}>{t('language')}<select value={boot.locale} onChange={e => { location.assign('/lang/' + e.target.value) }}>
    {boot.locales.map(locale => <option key={locale} value={locale}>{languageNames[locale]}</option>)}
  </select></label>
}

function Login() {
  const { toast, showToast, clearToast } = useToast()
  const [busy, setBusy] = useState(false)
  const [expired, setExpired] = useState(false)
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setBusy(true); clearToast()
    const form = new FormData(event.currentTarget)
    try {
      await request('/login', { method: 'POST', body: JSON.stringify({ email: form.get('email'), password: form.get('password'), remember: form.get('remember') === 'on' }) })
      location.assign(safeReturn())
    } catch (e) { showToast(e instanceof Error ? e.message : t('failed'), 'error'); setExpired(e instanceof ApiError && e.status === 419); setBusy(false) }
  }
  return <main className={s.login}>
    <div className={s.brand}>S<span>SpaceShelf</span></div>
    <section className={s.panel}>
      <h1>{t('login')}</h1>
      <form onSubmit={submit}>
        <label className={s.field}>{t('email')}<input type="email" name="email" autoComplete="username" required disabled={busy} /></label>
        <label className={s.field}>{t('password')}<input type="password" name="password" autoComplete="current-password" required disabled={busy} /></label>
        <label className={s.check}><input type="checkbox" name="remember" />{t('remember')}</label>
        {expired && <button type="button" onClick={() => location.reload()}>{t('reload')}</button>}
        <button className={s.primary} type="submit" disabled={busy || expired}><PendingLabel pending={busy} label="login" /></button>
      </form>
      <a className={s.textLink} href={'/nc/legacy/register?return=' + encodeURIComponent('/nc')}>{t('register')}</a>
    </section>
    <Languages />
    {toast}
  </main>
}

function ObjectDetail({ object, data, resources, disabled, pending, act, close, openRequirement, openTree, back, notification, showToast }: { object: GameObject; data: Snapshot; resources: Record<string, number>; disabled: boolean; pending: boolean; act: (action: Action) => void; close: () => void; openRequirement: (requirement: GameObject['requirements'][number]) => void; openTree: (id: number) => void; back?: () => void; notification?: ReactNode; showToast: ReturnType<typeof useToast>['showToast'] }) {
  const [amountText, setAmountText] = useState('1')
  const amount = parseResourceAmount(amountText)
  // 暂存可按计划数量备料，当前可生产数量只限制实际生产。
  const validAmount = amount !== null && amount > 0
    && Object.values(object.price).every(price => Number.isSafeInteger(price * amount))
  const valid = validAmount && amount <= object.maxAmount
  const normalizeAmount = () => { if (amount !== null) setAmountText(String(amount)) }
  const [levels, setLevels] = useState<StashLevels>(1)
  const plan = object.unit ? { quantity: amount ?? 0 } : { level: object.target, levels }
  const { all, missing } = requiredCargo(object, plan, resources, data.resources)
  const stash = useResourceStash(data.userId, data.planet.id)
  const [mode, setMode] = useState<StashItem['mode']>('all')
  const cargo = mode === 'all' ? all : missing
  const canStash = !pending && (!object.unit || validAmount) && validCargo(all) && validCargo(cargo)
  function saveResources(append: boolean) {
    if (!canStash) return
    const item = { id: crypto.randomUUID(), title: object.title, ...plan, mode, cargo }
    const saved = stash.save(append ? [...stash.items, item] : [item])
    if (saved) showToast(`${data.planet.name} · ${t('stashSaved')} · ${t(mode === 'all' ? 'stashAll' : 'stashMissing')}`)
    else showToast(t('stashFailed'), 'error')
  }
  const hasLevels = !!(object.astrophysics || object.plasma || object.buildingInfo && data.buildingInformation)
  const comparisons = (mode: 'effects' | 'levels') => <>
    <ResearchComparison object={object} mode={mode} />
    <BuildingComparison object={object} mode={mode} context={data.buildingInformation} percentage={data.buildingInformation?.percentages?.[object.id] ?? (data.production.find(item => item.id === object.id)?.value ?? 10) / 10} />
  </>
  return <Modal className={s.detailModal} title={<>{object.title}<span className={s.detailLevel}>{t(object.unit ? 'quantity' : 'level')} {n(object.level)}{!object.unit && <> → {n(object.target)}</>}</span></>} onClose={close} busy={pending} notification={notification}>
    {back && <button className={s.quiet} disabled={pending} onClick={back}>← {t('back')}</button>}
    <details className={s.descriptionDisclosure}><summary>{t('objectDescription')}</summary><p className={s.objectDescription}>{object.descriptionLong || object.description}</p></details>
    {object.unit && <p className={s.small}>{t('totalCost')}</p>}
    <Costs price={object.price} factor={object.unit ? amount ?? 0 : 1} available={{ ...resources, energy: object.energyAvailable ?? resources.energy }} />
    {object.unit && <>
      <p className={s.small}>{t('unitPrice')} · {Object.entries(object.price).filter(([, value]) => value > 0).map(([key, value]) => t(key) + ' ' + n(value)).join(' · ')}</p>
      <p className={s.small}>{t('unitTime')} · {duration(object.duration)} · {t('queued')} {n(object.queuedAmount ?? 0)}</p>
      <label className={s.field}><span className={s.quantityLabel}><span>{t('quantity')}</span><small>{t('buildableAmount')} {n(object.maxAmount)}</small></span><span className={s.quantityRow}><input type="text" inputMode="text" value={amountText} disabled={pending} aria-invalid={!validAmount} onChange={e => setAmountText(e.target.value)} onBlur={normalizeAmount} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); normalizeAmount() } }} /><button type="button" disabled={object.maxAmount < 1 || pending} onClick={() => setAmountText(String(object.maxAmount))}>{t('fleetMax')}</button></span>{!validAmount && <small className={s.warning}>{t('resourceAmountInvalid')}</small>}</label>
    </>}
    <div className={s.resourceStash}>
      {validCargo(object.price) && <>
        {!object.unit && <div className={s.stashGroup} role="group" aria-label={t('stashLevels')}>
          <span>{t('stashLevels')}</span>
          {stashLevels.map(value => <label key={value} className={s.choice}>
            <input type="radio" name="stashLevels" checked={levels === value} disabled={pending} onChange={() => setLevels(value)} />
            <span>{value}</span>
          </label>)}
        </div>}
        <div className={s.stashGroup} role="group" aria-label={t('resourceStash')}>
          {(['all', 'missing'] as const).map(value => <label key={value} className={s.choice}>
            <input type="radio" name="stashMode" checked={mode === value} disabled={pending || value === 'missing' && !validCargo(missing)} onChange={() => setMode(value)} />
            <span>{t(value === 'all' ? 'stashAll' : 'stashMissing')}</span>
          </label>)}
        </div>
        {(!object.unit || validAmount) && (levels > 1 || mode === 'missing') && <div className={s.stashPreview}>
          <strong>{stashPlanLabel(plan)}</strong>
          {validCargo(all) ? cargoKeys.map(key => <span key={key}>{t(key)} {n(cargo[key])}</span>) : <span className={s.warning}>{t('resourceAmountInvalid')}</span>}
        </div>}
        <div className={s.stashGroup}>
          <button type="button" disabled={!canStash} onClick={() => saveResources(true)}>{t('stashAdd')}</button>
          <button type="button" disabled={!canStash} onClick={() => saveResources(false)}>{t('stashReplace')}</button>
        </div>
      </>}
      <StashList stash={stash} name={data.planet.name} disabled={pending} />
    </div>
    <p className={s.small}>{t('duration')} · {duration(object.duration * (object.unit ? amount ?? 0 : 1))}</p>
    {usesLastField(object, data.fields) && <p className={s.warning}>{t('lastFieldWarning')}</p>}
    {object.reason && <p className={s.warning}>{t(object.reason)}</p>}
    <button className={s.primary} disabled={disabled || !!object.reason || (object.unit && !valid)} onClick={() => act({
      name: object.unit ? 'produce-units' : object.group === 'research' ? 'research' : 'upgrade',
      body: { object_id: object.id, amount }, title: object.title,
    })}>{t(object.unit ? 'produce' : object.group === 'research' ? 'startResearch' : 'upgrade')}</button>
    <InformationTabs action={<button type="button" disabled={pending || !data.technology} onClick={() => openTree(object.id)}>{t('techtree')}</button>} requirements={<div className={s.requirements}>
      {object.requirements.map(r => <div key={r.id}>{r.viewable && r.group ? <button className={s.requirementLink} disabled={pending} onClick={() => openRequirement(r)}>{r.title} <span aria-hidden="true">›</span></button> : <span>{r.title}</span>}<span className={r.current < r.level ? s.warning : s.muted}>{r.current} / {r.level}</span></div>)}
      {!object.requirements.length && <Empty>{t('techNoRequirements')}</Empty>}
    </div>} effects={object.unit && data.technology ? <UnitInformation planet={data.planet.id} objectId={object.id} objects={data.technology} select={openTree} busy={pending} /> : hasLevels ? comparisons('effects') : undefined}
      levels={hasLevels ? comparisons('levels') : undefined}
      rapidfire={object.unit && data.technology ? <RapidfireInformation objectId={object.id} objects={data.technology} select={openTree} busy={pending} /> : undefined} />
    {object.missiles && <p className={s.small}>{t('capacity')} · {object.missiles.used} / {object.missiles.max}</p>}
    {object.downgrade && <details className={s.details}><summary>{t('downgrade')}</summary>
      <Costs price={object.downgrade.price} available={resources} />
      <p>{t('level')} {object.downgrade.target} · {duration(object.downgrade.duration)}</p>
      {object.downgrade.reason && <p className={s.warning}>{t(object.downgrade.reason)}</p>}
      <button className={s.danger} disabled={disabled || !!object.downgrade.reason} onClick={() => act({
        name: 'downgrade', body: { object_id: object.id, quote: object.downgrade!.quote }, title: t('downgrade'),
        detail: object.title + ' → ' + t('level') + ' ' + object.downgrade!.target,
        price: object.downgrade!.price, confirm: true,
      })}>{t('downgrade')}</button>
    </details>}
  </Modal>
}

function SpecialFacilities({ data, now, disabled, act }: { data: Snapshot; now: number; disabled: boolean; act: (a: Action) => void }) {
  const [hours, setHours] = useState<Record<number, number>>({})
  const [target, setTarget] = useState<number | null>(data.jump?.defaultTarget ?? null)
  const [ships, setShips] = useState<Record<number, number>>({})
  const chosen = data.jump?.targets.find(moon => moon.id === target)
  const validShips = data.jump?.ships.some(ship => (ships[ship.id] ?? 0) > 0)
    && data.jump.ships.every(ship => Number.isSafeInteger(ships[ship.id] ?? 0) && (ships[ship.id] ?? 0) >= 0 && (ships[ship.id] ?? 0) <= ship.amount)
  return <>
    {data.depot !== null && <section className={s.panel}><h2>{t('depot')}</h2>
      {!data.depot.length && <Empty>{t('noHoldingFleets')}</Empty>}
      {data.depot.map(fleet => {
        const h = hours[fleet.id] ?? 1
        const cost = fleet.costs[h - 1] ?? 0
        return <div className={s.fleetCard} key={fleet.id}>
          <strong>{fleet.sender_player_name}</strong><p className={s.small}>{fleet.destination_name} · {duration(data.serverTime + fleet.hold_duration - now)}</p>
          <p className={s.small}>{Object.values(fleet.ships).map(ship => ship.title + ' × ' + n(ship.amount)).join(' · ')}</p>
          <label className={s.field}>{t('extensionHours')}<input type="number" min="1" max="32" value={h} disabled={disabled} onChange={e => setHours({ ...hours, [fleet.id]: Number(e.target.value) })} /></label>
          <p>{t('deuterium')} · {n(cost || 0)}</p>
          <button disabled={disabled || !fleet.can_extend || !Number.isInteger(h) || h < 1 || h > 32 || cost > data.resources.deuterium.amount} onClick={() => act({
            name: 'supply', body: { fleet_id: fleet.id, hours: h, max_cost: cost }, title: t('supply'),
            detail: fleet.sender_player_name + ' · ' + fleet.destination_name + ' · ' + h + ' ' + t('hours'),
            price: { metal: 0, crystal: 0, deuterium: cost, energy: 0 }, confirm: true,
          })}>{t('supply')}</button>
        </div>
      })}
    </section>}
    {data.jump && <section className={s.panel}><h2>{t('jumpGate')}</h2>
      <p className={data.jump.readyAt > now ? s.warning : s.muted}>{data.jump.readyAt > now ? t('cooldown') + ' · ' + duration(data.jump.readyAt - now) : t('ready')}</p>
      {!data.jump.targets.length && <Empty>{t('noTargets')}</Empty>}
      <label className={s.field}>{t('targetMoon')}<select value={target ?? ''} onChange={e => setTarget(e.target.value ? Number(e.target.value) : null)} disabled={disabled}>
        <option value="">{t('selectTarget')}</option>
        {data.jump.targets.map(moon => <option value={moon.id} key={moon.id}>{moon.name} {moon.coordinates}{moon.readyAt > now ? ' · ' + duration(moon.readyAt - now) : ''}</option>)}
      </select></label>
      <button className={s.quiet} disabled={disabled} onClick={() => act({ name: 'jump-default', body: { target }, title: t('defaultTarget') })}>{t('defaultTarget')}</button>
      {!data.jump.ships.length && <Empty>{t('noShips')}</Empty>}
      {data.jump.ships.map(ship => <label className={s.settingRow} key={ship.id}>
        <span>{ship.title}<small className={s.small}>{t('available')} {n(ship.amount)}</small></span>
        <input aria-label={ship.title} type="number" min="0" max={ship.amount} value={ships[ship.id] ?? 0} disabled={disabled} onChange={e => setShips({ ...ships, [ship.id]: Number(e.target.value) })} />
      </label>)}
      <button className={s.primary} disabled={disabled || !chosen || chosen.readyAt > now || data.jump.readyAt > now || !validShips} onClick={() => act({
        name: 'jump', body: { target, ships }, title: t('jump'),
        detail: chosen!.name + ' ' + chosen!.coordinates + '\n' + data.jump!.ships.filter(ship => (ships[ship.id] ?? 0) > 0).map(ship => ship.title + ' × ' + n(ships[ship.id])).join('\n'),
        confirm: true,
      })}>{t('jump')}</button>
    </section>}
  </>
}

function Game() {
  const [params, setParams] = useSearchParams()
  const route = useLocation()
  const navigate = useNavigate()
  const client = useQueryClient()
  const options = useOptions()
  const [optionsBusy, setOptionsBusy] = useState(false)
  const [merchantBusy, setMerchantBusy] = useState(false)
  const page = route.pathname.startsWith('/fleet') ? 'fleet' : route.pathname.slice(1) || 'overview'
  const unitPage = page === 'shipyard' || page === 'defense'
  const objectPage = page === 'buildings' || page === 'research' || unitPage
  const productionTab = page === 'buildings' && params.get('group') === 'production'
  const planet = params.has('planet') ? Number(params.get('planet')) : boot.initialPlanet ?? 0
  const badges = useBadges(planet)
  const validPlanet = Number.isSafeInteger(planet) && planet > 0
  const requestedObject = Number(params.get('object'))
  const detailId = Number.isSafeInteger(requestedObject) && requestedObject > 0 ? requestedObject : null
  const requestedTree = Number(params.get('tree'))
  const treeId = objectPage && Number.isSafeInteger(requestedTree) && requestedTree > 0 ? requestedTree : null
  function openTree(id: number) {
    if (treeId === id) return
    setParams(previous => { const next = new URLSearchParams(previous); next.set('tree', String(id)); return next },
      { state: { ...route.state, ncTreeParent: treeId, ncTreePlanet: planet, ncTreeDepth: treeId ? (route.state?.ncTreeDepth ? route.state.ncTreeDepth + 1 : undefined) : 1 } })
  }
  function closeTree() {
    // 关闭整个树时返回打开位置；节点间前进后退不破坏原详情的返回链。
    if (Number.isSafeInteger(route.state?.ncTreeDepth) && route.state.ncTreeDepth > 0 && route.state.ncTreePlanet === planet) { navigate(-route.state.ncTreeDepth); return }
    setParams(previous => { const next = new URLSearchParams(previous); next.delete('tree'); return next }, { replace: true, state: route.state })
  }
  function setDetailId(id: number | null) {
    setParams(previous => { const next = new URLSearchParams(previous); if (id === null) next.delete('object'); else next.set('object', String(id)); return next }, { replace: true })
  }
  function openRequirement(required: GameObject['requirements'][number]) {
    if (!required.viewable || !required.group) return
    const next = new URLSearchParams({ planet: String(planet), object: String(required.id) })
    const destination = required.kind === 'ship' ? '/shipyard' : required.kind === 'defense' ? '/defense' : required.group === 'research' ? '/research' : '/buildings'
    if (destination === '/buildings') next.set('group', required.group)
    navigate(destination + '?' + next,
      { state: { ncDetailParent: route.pathname + route.search, ncDetailPlanet: planet } })
  }
  const [confirmation, setConfirmation] = useState<Action | null>(null)
  const [dialog, setDialog] = useState<PlanetDialog | null>(null)
  const nextNotice = useRef<string | null>(null)
  useEffect(() => setDialog(null), [route.key])
  const { toast, showToast, clearToast } = useToast()
  const [online, setOnline] = useState(navigator.onLine)
  const [tick, setTick] = useState(Date.now())
  const [objectSearch, setObjectSearch] = useState('')
  const [objectFilter, setObjectFilter] = useState('all')
  const [objectSort, setObjectSort] = useState('default')
  const [unitViews, setUnitViews] = useState<Record<string, { category: string; filter: string }>>({})
  const unitView = unitViews[page] ?? { category: 'all', filter: 'all' }
  const activeObjectFilter = unitPage ? unitView.filter : objectFilter
  const [productionPeriod, setProductionPeriod] = useState(3600)
  const channel = useRef<BroadcastChannel | null>(null)
  // 共用概览快照的模块使用相同查询键，切换模块时保留同一天体的页头。
  const statePage = objectPage || page === 'fleet' ? page : 'overview'
  const query = useQuery({
    queryKey: ['nc', boot.user!.id, boot.locale, planet, statePage],
    queryFn: ({ signal }) => getState(planet, statePage, signal),
    enabled: validPlanet && page !== 'options',
    retry: (count, error) => !(error instanceof ApiError && error.status >= 400) && count < 1,
    refetchInterval: () => document.hidden ? false : 30000,
    refetchIntervalInBackground: false,
  })
  const data = page === 'options' ? undefined : query.data
  const currentPlanet = useRef(planet)
  currentPlanet.current = planet
  const previousMove = useRef<{ id: number; planet: number } | null>(null)
  useEffect(() => {
    if (!data) return
    const move = data.management.move
    const previous = previousMove.current
    previousMove.current = move ? { id: move.id, planet } : null
    if (previous?.planet === planet && previous.id !== move?.id) {
      void client.invalidateQueries({ queryKey: ['nc', boot.user!.id], predicate: q => q.queryKey[3] !== planet || q.queryKey[4] !== statePage })
    }
  }, [data, planet, statePage, client])
  const writeCount = useIsMutating({ mutationKey: ['nc-write', boot.user!.id] }) + (optionsBusy || merchantBusy ? 1 : 0)
  const submitting = useRef(false)
  const mutation = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    onSettled: () => { submitting.current = false },
    mutationFn: (a: Action) => request<{ message: string; data: { scan?: import('./types').Scan } }>('/nc/api/actions/' + a.name, {
      method: 'POST', body: JSON.stringify(a.body),
    }),
    onSuccess: async (result, action) => {
      if (action.body.planet_id === currentPlanet.current) {
        action.onResult?.(result.data)
        setConfirmation(null); setDetailId(null); showToast(result.message)
      }
      await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
      channel.current?.postMessage({ user: boot.user!.id, changed: true })
    },
    onError: async (error, action) => {
      if (action.body.planet_id === currentPlanet.current) {
        showToast(error.message, 'error', error instanceof ApiError && error.status === 419)
      }
      if (action.facility || (error instanceof ApiError && (error.status === 0 || error.status >= 500 || error.status === 409))) {
        setConfirmation(null); setDetailId(null)
      }
      await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    },
  })
  const now = data ? data.serverTime + Math.max(0, tick - (data.receivedAt ?? query.dataUpdatedAt)) / 1000 : tick / 1000
  const resources = data ? liveResources(data, now) : {}
  const objectStates = data?.objects.map(object => localObject(object, resources)) ?? []
  const disabled = writeCount > 0 || !!data?.vacation || query.isError || query.isFetching || !online
  const error = mutation.error ?? query.error

  useEffect(() => {
    if (!params.has('planet') && boot.initialPlanet) {
      setParams(previous => { const next = new URLSearchParams(previous); next.set('planet', String(boot.initialPlanet)); return next }, { replace: true })
    }
  }, [params, setParams])
  useEffect(() => {
    setConfirmation(null); mutation.reset()
    if (nextNotice.current) { showToast(nextNotice.current); nextNotice.current = null }
    else clearToast()
    // 星球切换只改变本页 URL，不广播选中状态。
  }, [planet])
  useEffect(() => {
    let interval: number | undefined
    const visibility = () => {
      clearInterval(interval)
      if (!document.hidden) { setTick(Date.now()); interval = window.setInterval(() => setTick(Date.now()), 1000) }
    }
    const connection = () => setOnline(navigator.onLine)
    visibility()
    document.addEventListener('visibilitychange', visibility)
    window.addEventListener('online', connection); window.addEventListener('offline', connection)
    return () => { clearInterval(interval); document.removeEventListener('visibilitychange', visibility); window.removeEventListener('online', connection); window.removeEventListener('offline', connection) }
  }, [])
  useEffect(() => {
    if (!('BroadcastChannel' in window)) return
    const current = new BroadcastChannel('spaceshelf-nc')
    channel.current = current
    current.onmessage = event => {
      if (event.data?.user !== boot.user!.id) return
      if (event.data?.logout) { client.clear(); location.reload(); return }
      if (event.data?.removed?.includes(currentPlanet.current)) {
        navigate('/?planet=' + event.data.next, { replace: true })
      }
      void client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    }
    return () => { current.close(); channel.current = null }
  }, [client])
  useEffect(() => {
    if (!data || document.hidden) return
    const deadlines = Object.values(data.queues).flat().map(item => item.endsAt)
    deadlines.push(data.management.move?.end ?? null, data.management.readyAt)
    if (data.fleet.eventTime > 0) deadlines.push(data.serverTime + data.fleet.eventTime)
    for (const field of data.facilities?.dock?.fields ?? []) deadlines.push(field.expires, field.end)
    if (data.jump) deadlines.push(data.jump.readyAt, ...data.jump.targets.map(m => m.readyAt))
    const delay = nextRefreshDelay(deadlines, data.serverTime, Date.now() - (data.receivedAt ?? query.dataUpdatedAt))
    if (delay === null) return
    const timeout = setTimeout(() => { if (!document.hidden) void query.refetch() }, delay)
    return () => clearTimeout(timeout)
  }, [data, query.dataUpdatedAt])
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) {
      client.clear()
      location.replace('/nc/login?return=' + encodeURIComponent('/nc' + route.pathname + route.search))
    }
  }, [error, client, route.pathname, route.search])

  function planetChanged(message: string, next?: number) {
    setDialog(null)
    const removed = next ? planets.filter(item => item.id === planet || (!current?.moon && item.coordinates === current?.coordinates)).map(item => item.id) : []
    if (next) {
      boot.planets = planets.filter(item => !removed.includes(item.id))
      boot.initialPlanet = next
      if (currentPlanet.current === planet) {
        nextNotice.current = message
        navigate('/?planet=' + next, { replace: true })
      }
      client.removeQueries({ predicate: q => !q.isActive() && q.queryKey[0] === 'nc' && q.queryKey[1] === boot.user!.id })
    } else showToast(message)
    channel.current?.postMessage({ user: boot.user!.id, removed, next })
    void client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
  }
  function submitAction(action: Action, onSuccess?: () => void) {
    if (submitting.current) return
    submitting.current = true
    mutation.mutate(action, { onSuccess })
  }
  function act(action: Action, onSuccess?: () => void) {
    if (disabled || submitting.current) return
    mutation.reset(); clearToast()
    const object = action.name === 'upgrade' ? objectStates.find(item => item.id === action.body.object_id) : undefined
    const warn = !!object && !!data && usesLastField(object, data.fields)
    const needsReceipt = action.facility || ['produce-units', 'halve-unit', 'complete-unit'].includes(action.name)
    const bound = { ...action, body: { ...action.body, planet_id: planet, ...(needsReceipt ? { request_id: crypto.randomUUID(), issued_at: Math.floor(now) } : {}) },
      ...(warn ? { confirm: true, detail: object.title + ' → ' + t('level') + ' ' + object.target + '\n' + t('lastFieldWarning'), price: object.price } : {}) }
    const move = data?.management.move
    if (move && ['upgrade', 'downgrade', 'produce-units', 'research'].includes(action.name)) {
      const entry = objectStates.find(item => item.id === action.body.object_id)
      const kind = action.name === 'research' ? 'research' : action.name === 'produce-units' ? 'unit' : 'building'
      const queue = data.queues[kind]
      const seconds = action.name === 'downgrade' ? entry?.downgrade?.duration : entry?.duration
      const finish = Math.max(now, ...queue.map(item => item.endsAt ?? move.end)) + (seconds ?? 0) * (kind === 'unit' ? Number(action.body.amount) : 1)
      if (finish >= move.end) {
        bound.confirm = true
        bound.detail = [bound.detail, boot.planetLabels.planet_move_warning].filter(Boolean).join('\n')
      }
    }
    if (bound.confirm) setConfirmation(bound)
    else submitAction(bound, onSuccess)
  }
  function legacy(destination: string) {
    return '/nc/legacy/' + destination + '?' + new URLSearchParams({ planet: String(planet), return: '/nc' + route.pathname + route.search })
  }
  const search = '?planet=' + planet
  const objects = objectStates.filter(object => unitPage || page === 'research' || object.group === (params.get('group') === 'facilities' ? 'facilities' : 'resources'))
    .filter(object => object.title.toLocaleLowerCase(boot.locale).includes(objectSearch.trim().toLocaleLowerCase(boot.locale)))
    .filter(object => !unitPage || unitView.category === 'all' || object.unitCategory === unitView.category)
    .filter(object => activeObjectFilter === 'all' || (activeObjectFilter === 'available' ? !object.reason : activeObjectFilter === 'owned' ? object.level > 0 : activeObjectFilter === 'queued' ? (object.queuedAmount ?? 0) > 0 : !!object.reason))
    .sort((a, b) => objectSort === 'name' ? a.title.localeCompare(b.title, boot.locale) : objectSort === 'duration' ? a.duration - b.duration : objectSort === 'level' ? a.level - b.level : 0)
  const selected = objectStates.find(object => object.id === detailId)
  const planets = data?.planets ?? options.data?.planets ?? boot.planets
  const current = data?.planet ?? planets.find(item => item.id === planet)
  // 设置页不触发游戏结算，只有同天体已有概览缓存时才显示其资源。
  const headerData = data ?? (page === 'options' && query.data?.planet.id === planet ? query.data : undefined)
  const headerResources = headerData && headerData !== data
    ? liveResources(headerData, headerData.serverTime + Math.max(0, tick - (headerData.receivedAt ?? query.dataUpdatedAt)) / 1000)
    : resources
  const navigation = useRef<HTMLElement>(null)
  useLayoutEffect(() => {
    const nav = navigation.current
    if (!nav) return
    // 只移动底栏，避免 scrollIntoView 同时改变页面滚动位置。
    const reveal = () => {
      const link = nav.querySelector<HTMLElement>('[aria-current="page"]')
      if (!link || nav.scrollWidth <= nav.clientWidth) return
      const bounds = nav.getBoundingClientRect()
      const item = link.getBoundingClientRect()
      if (item.left < bounds.left || item.right > bounds.right) {
        nav.scrollLeft += item.left - bounds.left + (item.width - bounds.width) / 2
      }
    }
    reveal()
    const observer = new ResizeObserver(reveal)
    observer.observe(nav)
    return () => observer.disconnect()
  }, [page])

  return <div className={s.app}>
    <aside className={s.sidebar}>
      <div className={s.brand}>S<span>SpaceShelf</span></div>
      <nav ref={navigation} aria-label={t('navigation')} className={s.navigation}>
        {[['/', 'overview', '◈'], ['/buildings', 'buildings', '▦'], ['/research', 'research', '◇'], ['/shipyard', 'shipyard', '⚒'], ['/defense', 'defense', '⬡'], ['/fleet', 'fleet', '➤'], ['/simulator', 'simulator', '⚔'], ['/galaxy', 'galaxy', '◎'], ['/messages', 'messages', '✉'], ['/chat', 'chat', '☷'], ['/buddies', 'buddies', '♧'], ['/highscore', 'highscore', '≡'], ['/alliance', 'alliance', '⚑'], ['/rewards', 'rewards', '✦'], ['/shop', 'shop', '▣'], ['/merchant', 'merchant', '⇄'], ['/premium', 'premium', '★'], ['/characterclass', 'characterclass', '◈'], ['/options', 'options', '⚙']].map(([path, label, icon]) =>
          <NavLink end={path === '/'} key={path} to={path + search} className={({ isActive }) => [isActive && s.active, ['messages', 'chat', 'rewards', 'buddies'].includes(label) && s.withBadge].filter(Boolean).join(' ')}>
            <span aria-hidden="true">{icon}</span><span>{t(label)}{label === 'messages' && <MessageBadge />}{label === 'chat' && <ChatBadge active={page === 'chat'} />}{(label === 'rewards' || label === 'buddies') && badges[label] > 0 && <b className={s.messageBadge}>{badges[label]}</b>}</span>
          </NavLink>)}
      </nav>
      <div className={s.sidebarFooter}>{options.data?.username ?? boot.user!.name}</div>
    </aside>
    <div className={s.workspace}>
      <header className={s.header}>
        <div className={s.planetSelect}>
          <label className={s.srOnly} htmlFor="planet-select">{t('planet')}</label>
          <select id="planet-select" value={planet} disabled={writeCount > 0 || page === 'galaxy' && !options.data} onChange={e => {
            const next = new URLSearchParams(params); next.set('planet', e.target.value); next.delete('object'); next.delete('tree');
            if (page === 'galaxy') {
              if (options.data?.preferences.preserveSystemOnPlanetChange) {
                const coordinates = data?.planet.coordinates.match(/(\d+):(\d+):(\d+)/)
                if (!next.has('galaxy') && coordinates) next.set('galaxy', coordinates[1])
                if (!next.has('system') && coordinates) next.set('system', coordinates[2])
              } else { next.delete('galaxy'); next.delete('system') }
            }
            setParams(next)
          }}>
            {!planets.some(p => p.id === planet) && <option value={planet}>{t('planetUnavailable')}</option>}
            {planets.map(p => <option key={p.id} value={p.id}>{p.moon ? '☾ ' : ''}{p.name} {p.coordinates}</option>)}
          </select>
          <button className={s.iconButton} disabled={query.isFetching || mutation.isPending} aria-label={t('refresh')} onClick={() => { mutation.reset(); void query.refetch() }}>↻</button>
        </div>
        <div className={s.resourceBar} aria-busy={query.isLoading}>
          {['metal', 'crystal', 'deuterium', 'energy', 'darkmatter'].map(key => {
            const value = headerData?.resources[key]
            const amount = headerResources[key]
            const total = key === 'energy' ? headerData?.energyProduction : value?.capacity
            return <div key={key} title={value?.capacity == null ? t(key) : t('capacity') + ' ' + n(value.capacity) + ' · ' + t('perHour') + ' ' + n(value.rate * 3600)}>
              <span>{t(key)}</span>
              <strong className={s.resourceAmounts + ' ' + (value ? resourceColor(amount, value.capacity) : '')}>
                <span>{value ? n(amount) : '—'}</span>
                {key !== 'darkmatter' && <span>/ {total == null ? '—' : n(total)}</span>}
              </strong>
            </div>
          })}
        </div>
      </header>
      <main className={s.main} id="nc-content">
        <div className={s.pageHeading}><div><p className={s.eyebrow}>{current?.coordinates ?? 'SpaceShelf'}</p><h1>{t(page === 'overview' ? 'overview' : page)}</h1></div>
          {current && <span className={s.small}>{current.moon ? t('moon') : t('planet')} · {current.name}</span>}
        </div>
        <div aria-live="polite">
          {(!online || query.isError) && <p className={s.warning}>{t('stale')}</p>}
          {query.error && <p className={s.error} role="alert">{query.error.message}{query.error instanceof ApiError && query.error.status === 419 && <button onClick={() => location.reload()}>{t('reload')}</button>}</p>}
          {data?.vacation && <p className={s.warning}>{t('vacation')}</p>}
        </div>
        {!validPlanet && <p className={s.error}>{t('planetUnavailable')}</p>}
        {query.isPending && validPlanet && (objectPage || page === 'overview' || page === 'galaxy' || page === 'fleet') &&
          <section className={s.panel}><Loading variant={page === 'overview' ? 'cards' : 'list'} rows={page === 'overview' ? 3 : 6} /></section>}
        {page === 'simulator' && validPlanet && <Simulator planet={planet} disabled={!online || writeCount > 0} />}
        {page === 'messages' && <Messages planet={planet} disabled={writeCount > 0 || !online} />}
        {page === 'highscore' && <Highscore planet={planet} />}
        {page === 'options' && <Options planet={planet} onBusy={setOptionsBusy} />}
        {page === 'chat' && <Chat />}
        {page === 'buddies' && <Buddies planet={planet} disabled={!online || writeCount > 0} />}
        {page === 'shop' && <Shop planet={planet} disabled={!online || writeCount > 0} />}
        {page === 'rewards' && validPlanet && <Rewards key={planet} planet={planet} tick={tick} disabled={!data || disabled}
          target={data ? data.planet.name + ' [' + data.planet.coordinates + ']' : '—'} />}
        {page === 'alliance' && <Alliance planet={planet} tick={tick} disabled={!online || writeCount > 0} />}
        {page === 'characterclass' && <CharacterClass planet={planet} planets={planets} disabled={!online || writeCount > 0} showToast={showToast} />}
        {page === 'premium' && <Premium tick={tick} disabled={!online || writeCount > 0} />}
        {page === 'merchant' && <Merchant planet={planet} onBusy={setMerchantBusy} />}
        {data && <>
          {(page === 'overview' || data.fleet.hostile > 0) && <a className={data.fleet.hostile > 0 ? s.hostile : s.fleetSummary} href={'/nc/fleet' + search}>
            <strong>{t(data.fleet.hostile > 0 ? 'hostileWarning' : 'fleet')}</strong>
            <span>{t('friendly')} {data.fleet.friendly} · {t('neutral')} {data.fleet.neutral} · {t('hostile')} {data.fleet.hostile}</span>
            {data.fleet.eventTime > 0 && <small>{data.fleet.eventText} · {duration(data.serverTime + data.fleet.eventTime - now)}</small>}
          </a>}
          <MoveDeadline.Provider value={data.management.move?.end}>
          {page === 'galaxy' && <PlanetHeading galaxyPage data={data} now={now} disabled={disabled} open={setDialog} />}
          {page === 'galaxy' && <Galaxy key={planet} planet={planet} now={now} origin={data.planet.coordinates} disabled={disabled} vacation={data.vacation}
            relocate={!data.planet.moon && !data.management.move && (data.management.readyAt ?? 0) <= now ? setDialog : undefined} />}
          {page === 'fleet' && <Fleet key={planet} planet={planet} now={now} dispatch={route.pathname === '/fleet/dispatch'} disabled={disabled} />}
          </MoveDeadline.Provider>
          {page === 'overview' && <>
            <section className={s.panel}><PlanetHeading data={data} now={now} disabled={disabled} open={setDialog} />
              <div className={s.periodSwitch} role="group" aria-label={t('production')}>
                {[3600, 86400].map(period => <button className={productionPeriod === period ? s.selectedTab : s.quiet} key={period} onClick={() => setProductionPeriod(period)}>{t(period === 3600 ? 'perHour' : 'perDay')}</button>)}
              </div>
              <div className={s.productionGrid}>{['metal', 'crystal', 'deuterium'].map(key => {
                const storage = storageState(data.resources[key], resources[key])
                return <div key={key}><span>{t(key)}</span><strong>{n(data.resources[key].rate * productionPeriod)}</strong>
                  <small className={resourceColor(resources[key], data.resources[key].capacity)}>{n(resources[key])} / {n(data.resources[key].capacity ?? 0)}</small>
                  <progress max="1" value={storage.ratio} aria-label={t(key) + ' · ' + t('capacity')} />
                  {storage.label && <small>{t(storage.label)}{storage.seconds !== null ? ' · ' + duration(storage.seconds) : ''}</small>}
                </div>
              })}</div>
              <button className={s.quiet} onClick={() => navigate('/buildings' + search)}>{t('manageBuildings')} →</button>
            </section>
            <div className={s.columns}>{(['building', 'research', 'unit'] as const).map(kind => <Queue key={kind} kind={kind} items={data.queues[kind]} now={now} act={act} disabled={disabled} />)}</div>
          </>}
          {objectPage && <>
            {unitPage && <div className={s.fleetTabs}>
              {['shipyard', 'defense'].map(destination => <NavLink key={destination} to={'/' + destination + search} className={({ isActive }) => isActive ? s.selectedTab : ''}>{t(destination)}</NavLink>)}
            </div>}
            {page === 'defense' && data.unitCapacity && <p className={s.fieldSummary}>{t('missileCapacity')} <strong>{n((data.unitCapacity.silo.interplanetary + (data.unitCapacity.queued[503] ?? 0)) * 2 + data.unitCapacity.silo.interceptor + (data.unitCapacity.queued[502] ?? 0))} / {n(data.unitCapacity.silo.capacity)}</strong></p>}
            {page === 'buildings' && <p className={s.fieldSummary}>{t('fields')} <strong className={data.fields.used >= data.fields.max ? s.warning : ''}>{data.fields.used} / {data.fields.max}</strong></p>}
            {page === 'buildings' && <div className={s.tabs} role="group" aria-label={t('buildings')}>
              {['resources', 'facilities', 'production'].map(group => <button key={group} className={(params.get('group') ?? 'resources') === group ? s.selectedTab : ''} onClick={() => {
                const next = new URLSearchParams(params); next.set('group', group); next.delete('object'); next.delete('tree'); setParams(next)
              }}>{t(group)}</button>)}
            </div>}
            {productionTab ? <Production key={planet} data={data} disabled={disabled} act={act} /> : <div className={s.contentColumns}><div>
              <section className={s.panel}>
                <div className={s.objectTools}>
                  <input type="search" aria-label={t('searchObjects')} placeholder={t('searchObjects')} value={objectSearch} onChange={e => setObjectSearch(e.target.value)} />
                  <select aria-label={t('filterObjects')} value={activeObjectFilter} onChange={e => unitPage ? setUnitViews(previous => ({ ...previous, [page]: { ...unitView, filter: e.target.value } })) : setObjectFilter(e.target.value)}>
                    {[['all', 'allObjects'], ['available', 'availableObjects'], ['locked', 'unavailable'], ...(unitPage ? [['owned', 'unitOwned'], ['queued', 'queued']] : [])].map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                  </select>
                  <select aria-label={t('sortObjects')} value={objectSort} onChange={e => setObjectSort(e.target.value)}>
                    {[['default', 'defaultOrder'], ['name', 'nameOrder'], ['level', unitPage ? 'quantity' : 'level'], ['duration', 'duration']].map(([value, label]) => <option key={value} value={value}>{t(label)}</option>)}
                  </select>
                </div>
                {unitPage && <div className={s.tabs} role="group" aria-label={t('unitCategory')}>
                  {[['all', 'allObjects'], ...(page === 'shipyard' ? [['combat', 'unitCombat'], ['civil', 'unitCivil']] : [['defense', 'unitDefenses'], ['missile', 'unitMissiles']])].map(([value, label]) => <button key={value} className={unitView.category === value ? s.selectedTab : ''}
                    onClick={() => setUnitViews(previous => ({ ...previous, [page]: { ...unitView, category: value } }))}>{t(label)}</button>)}
                </div>}
                {objects.map(object => <button key={object.id} className={s.objectRow} onClick={() => setDetailId(object.id)}>
                  <span className={s.objectMark}>{object.unit ? '×' : object.level}</span>
                  <span className={s.grow}><strong>{object.title}</strong><span className={s.detailLevel}>{t(object.unit ? 'quantity' : 'level')} {n(object.level)}{!object.unit && <> → {n(object.target)}</>}</span>
                    {page === 'research' && object.description && <small className={s.researchSummary}>{object.description}</small>}
                    {object.unit && (object.queuedAmount ?? 0) > 0 && <small>{t('queued')} {n(object.queuedAmount!)}</small>}
                    {object.reason && <small className={s.muted}>{t(object.reason)}</small>}
                  </span><span className={s.small}>{duration(object.duration)} <span aria-hidden="true">›</span></span>
                </button>)}
                {!objects.length && <Empty>{t('noMatchingObjects')}</Empty>}
              </section>
              {page === 'buildings' && params.get('group') === 'facilities' && <>
                <SpecialFacilities key={planet} data={data} now={now} disabled={disabled} act={act} />
                <Facilities key={'facilities-' + planet} data={data} now={now} disabled={disabled} act={act} deuterium={resources.deuterium} />
              </>}
            </div><div>
              <Queue kind={unitPage ? 'unit' : page === 'research' ? 'research' : 'building'} items={data.queues[unitPage ? 'unit' : page === 'research' ? 'research' : 'building']} now={now} act={act} disabled={disabled} />
              {page === 'buildings' && <Queue kind="unit" items={data.queues.unit} now={now} act={act} disabled={disabled} />}
              <button className={s.quiet} disabled={!data.technology || writeCount > 0} onClick={() => openTree(objects.find(object => object.requirements.length > 0)?.id ?? objects[0]?.id ?? 113)}>{t('techtree')} →</button>
            </div></div>}
          </>}
        </>}
      </main>
    </div>
    {!selected && !confirmation && !treeId && !dialog && toast}
    {dialog && data && <PlanetModal key={planet} data={data} now={now} disabled={disabled} dialog={dialog} close={() => setDialog(null)} complete={planetChanged} />}
    {selected && data && !treeId && <ObjectDetail data={data} openRequirement={openRequirement} openTree={openTree} back={route.state?.ncDetailParent && route.state.ncDetailPlanet === planet ? () => navigate(-1) : undefined} resources={resources} notification={!confirmation ? toast : null} showToast={showToast} key={selected.id} object={selected} disabled={disabled} pending={writeCount > 0} act={act} close={() => setDetailId(null)} />}
    {treeId && data?.technology && <TechnologyTree planet={planet} buildingContext={data.buildingInformation} key={planet + ':' + treeId} objects={data.technology} selectedId={treeId}
      select={openTree} close={closeTree} original={legacy} busy={writeCount > 0} notification={toast}
      back={route.state?.ncTreeParent && route.state.ncTreePlanet === planet ? () => navigate(-1) : undefined}
      detail={object => openRequirement({ id: object.id, title: object.title, level: object.level, current: object.level, group: object.group, kind: object.kind, viewable: object.planetAllowed })} />}
    {confirmation && <Modal notification={toast} title={confirmation.title} onClose={() => { setConfirmation(null); mutation.reset() }} busy={mutation.isPending}>
      <p className={s.confirmDetail}>{confirmation.target ?? (data?.planet.name + ' ' + data?.planet.coordinates)}</p>
      <p className={s.confirmDetail}>{confirmation.detail}</p>
      {confirmation.price && <Costs price={confirmation.price} available={resources} />}
      {confirmation.darkMatter !== undefined && <p>{t('maximumCost')} · {t('darkmatter')} <strong>{n(confirmation.darkMatter)}</strong></p>}
      <div className={s.buttonRow}><button disabled={mutation.isPending} onClick={() => { setConfirmation(null); mutation.reset() }}>{t('back')}</button>
        <button className={s.primary} disabled={disabled} onClick={() => { if (confirmation.body.planet_id === planet) submitAction(confirmation) }}><PendingLabel pending={mutation.isPending} label="confirm" /></button></div>
    </Modal>}
  </div>
}

export default function App() {
  const { pathname, search } = useLocation()
  if (!boot.user) return <Login />
  if (pathname === '/more') return <Navigate replace to={{ pathname: '/', search }} />
  return <Game />
}
