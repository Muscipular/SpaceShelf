import AllianceSystem from './AllianceSystem'
import { useAllianceAccess, inviteLink } from './alliance-state'
import { useEffect, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, request, t } from './api'
import { Empty, Loading } from './components'
import { BuddyLink } from './Community'
import s from './app.module.css'
import QuickExpedition from './QuickExpedition'

interface Mission { id: number; title: string }
interface Body {
  id: number; type: number; name: string; destroyed: boolean; diameter: number | null
  activity: { level: 15 | 60 | null; minutes: number | null }
  resources: Record<string, number> | null; recyclers: number | null; missions: Mission[]
}
interface Row {
  position: number; reserved: boolean; bodies: Body[]; missions: Mission[]
  player: { id: number; name: string; rank: number | null; own: boolean; flags: string[]; alliance: { id: number; name: string; tag: string } | null } | null
}
interface GalaxyData {
  serverTime: number; galaxy: number; system: number; bounds: { galaxy: number; system: number }; rows: Row[]
  expedition: { position: number; type: number; mission: Mission }
}
const positive = (text: string) => /^\d+$/.test(text) && Number.isSafeInteger(Number(text)) && Number(text) > 0

export default function Galaxy({ planet, origin, now, disabled, vacation, relocate }: {
  now: number; planet: number; origin: string; disabled: boolean; vacation: boolean
  relocate?: (target: { galaxy: number; system: number; position: number }) => void
}) {
  const [params, setParams] = useSearchParams()
  const access = useAllianceAccess()
  const originParts = origin.match(/(\d+):(\d+):(\d+)/)
  const galaxy = params.get('galaxy') ?? originParts?.[1] ?? ''
  const system = params.get('system') ?? originParts?.[2] ?? ''
  const [coordinates, setCoordinates] = useState({ galaxy, system })
  useEffect(() => setCoordinates({ galaxy, system }), [galaxy, system])
  const [search, setSearch] = useState('')
  const [filter, setFilter] = useState('all')
  const query = useQuery({
    queryKey: ['nc', boot.user!.id, boot.locale, 'galaxy', planet, galaxy, system],
    queryFn: async ({ signal }) => (await request<{ data: GalaxyData }>('/nc/api/galaxy?' + new URLSearchParams({ planet_id: String(planet), galaxy, system }), { signal })).data,
    enabled: !vacation,
    refetchInterval: () => document.hidden ? false : 30000,
    refetchIntervalInBackground: false,
    retry: (count, error) => !(error instanceof ApiError && error.status >= 400) && count < 1,
  })
  useEffect(() => {
    if (query.error instanceof ApiError && query.error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [query.error])
  const data = vacation || query.error instanceof ApiError && [401, 403, 404].includes(query.error.status) ? undefined : query.data
  const stale = query.isError || !!data && Date.now() - query.dataUpdatedAt > 60000
  const blocked = disabled || stale || !data
  const valid = positive(galaxy) && positive(system)
  function locate(g: string, sys: string) {
    setCoordinates({ galaxy: g, system: sys })
    setParams({ planet: String(planet), galaxy: g, system: sys })
  }
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    locate(String(form.get('galaxy')), String(form.get('system')))
  }
  function coordinateStep(key: 'galaxy' | 'system', delta: number) {
    const value = Number(coordinates[key]) + delta
    const inBounds = !!data && (['galaxy', 'system'] as const).every(axis => positive(coordinates[axis]) && Number(coordinates[axis]) <= data.bounds[axis])
    return <button type="button" aria-label={t(delta < 0 ? 'galaxyPrevious' : 'galaxyNext') + ' · ' + t(key === 'galaxy' ? 'fleetGalaxy' : 'fleetSystem')}
      disabled={disabled || !inBounds || value < 1 || value > data!.bounds[key]}
      onClick={() => locate(key === 'galaxy' ? String(value) : coordinates.galaxy, key === 'system' ? String(value) : coordinates.system)}>{delta < 0 ? '‹' : '›'}</button>
  }
  function task(position: number, type: number, mission: Mission) {
    const url = '/fleet/dispatch?' + new URLSearchParams({ planet: String(planet), galaxy, system, position: String(position), type: String(type), mission: String(mission.id), from_galaxy: galaxy, from_system: system })
    return blocked ? <span key={mission.id} className={s.galaxyTask + ' ' + s.muted}>{mission.title}</span>
      : <Link key={mission.id} className={s.galaxyTask} to={url}>{mission.title}</Link>
  }
  function bodyCell(body: Body | undefined, position: number) {
    if (!body) return <span className={s.muted}>—</span>
    return <>
      <div className={s.galaxyBodyInfo}>
      {body.type !== 2 && <strong>{body.name}</strong>}
      {body.destroyed && <span className={s.galaxyStatus}>{t('galaxyDestroyed')}</span>}
      {body.activity.level && <span className={s.galaxyActivity} title={t(body.activity.level === 15 ? 'galaxyActive' : 'galaxyRecent')}>
        {body.activity.minutes !== null ? body.activity.minutes + ' ' + t('galaxyMinutes') : body.activity.level === 15 ? t('galaxyLatestActivity') : '◐'}
      </span>}
      {body.diameter !== null && <small>{n(body.diameter)} km</small>}
      {body.resources && <div className={s.galaxyResources}>{Object.entries(body.resources).map(([name, amount]) => <small key={name}>{t(name)} <b>{n(amount)}</b></small>)}</div>}
      {body.recyclers !== null && position !== 16 && <small>{t('galaxyRecyclers')} {n(body.recyclers)}</small>}
      </div>
      {!!body.missions.length && !body.destroyed && <div className={s.galaxyActions} aria-label={t('fleetDispatch')}>{body.missions.map(mission => task(position, body.type, mission))}</div>}
    </>
  }
  const needle = search.trim().toLocaleLowerCase(boot.locale)
  // 远征位置始终存在；只合并后台实际可见的残骸，不推断隐藏残骸。
  const positions: Row[] = data ? [
    ...data.rows.filter(row => row.position !== data.expedition.position),
    data.rows.find(row => row.position === data.expedition.position) ?? { position: data.expedition.position, reserved: false, bodies: [], missions: [], player: null },
  ] : []
  const rows = positions.filter(row => {
    const text = [row.position === data?.expedition.position ? data.expedition.mission.title + ' ' + t('fleetDeepSpace') : '', ...row.bodies.map(body => body.name), row.player?.name ?? '', row.player?.alliance?.tag ?? '', row.player?.alliance?.name ?? ''].join(' ').toLocaleLowerCase(boot.locale)
    const empty = row.position <= 15 && !row.bodies.some(body => body.type === 1) && !row.reserved
    return text.includes(needle) && (filter === 'all' || filter === 'empty' && empty || filter === 'debris' && row.bodies.some(body => body.type === 2) || filter === 'own' && row.player?.own)
  })
  const occupied = data?.rows.filter(row => row.position <= 15 && row.bodies.some(body => body.type === 1 && !body.destroyed)).length ?? 0
  const empty = data?.rows.filter(row => row.position <= 15 && !row.reserved && !row.bodies.some(body => body.type === 1)).length ?? 0
  return <>
    <section className={s.panel}>
      <form className={s.galaxyCoordinates} onSubmit={submit}>
        {(['galaxy', 'system'] as const).map(key => <div key={key} className={s.galaxyCoordinateGroup}>
          <label htmlFor={'galaxy-coordinate-' + key}>{t(key === 'galaxy' ? 'fleetGalaxy' : 'fleetSystem')}</label>
          {coordinateStep(key, -1)}
          <input id={'galaxy-coordinate-' + key} name={key} type="number" min="1" max={data?.bounds[key]} step="1" required disabled={disabled} value={coordinates[key]}
            onChange={event => setCoordinates(previous => ({ ...previous, [key]: event.target.value }))} />
          {coordinateStep(key, 1)}
        </div>)}
        <div className={s.galaxyCoordinateActions}>
          <button type="submit" disabled={disabled}>{t('galaxyGo')}</button>
          <button type="button" disabled={disabled || !originParts} onClick={() => locate(originParts![1], originParts![2])}>{t('galaxyHome')}</button>
          <button type="button" disabled={disabled || query.isFetching || vacation} onClick={() => void query.refetch()}>{t('refresh')}</button>
          {access?.system && !data && !vacation && <button type="button" disabled>{access.label}</button>}
          {data && access?.system && <AllianceSystem key={[planet, galaxy, system, access.system].join(':')} access={access} planet={planet} galaxy={data.galaxy} system={data.system} now={now} disabled={blocked || query.isFetching} />}
        </div>
      </form>
    </section>
    {query.error && <p className={s.error} role="alert">{query.error.message}</p>}
    {stale && data && <p className={s.warning}>{t('stale')}</p>}
    {query.isPending && !vacation && <Loading rows={8} />}
    {data && <section className={s.panel} aria-busy={query.isFetching}>
      <div className={s.sectionTitle}><strong>[{data.galaxy}:{data.system}]</strong><span className={s.small}>{t('galaxyOccupied')} {occupied} / 15 · {t('galaxyEmpty')} {empty}</span></div>
      <div className={s.objectTools}>
        <input type="search" disabled={disabled} aria-label={t('galaxySearch')} placeholder={t('galaxySearch')} value={search} onChange={e => setSearch(e.target.value)} />
        <div className={s.tabs} role="group" aria-label={t('filterObjects')}>{[['all', 'allObjects'], ['empty', 'galaxyEmpty'], ['debris', 'fleetDebris'], ['own', 'galaxyOwn']].map(([value, label]) => <button key={value} disabled={disabled} className={filter === value ? s.selectedTab : ''} onClick={() => setFilter(value)}>{t(label)}</button>)}</div>
      </div>
      <div className={s.galaxyPositions}>{rows.map(row => <article className={s.galaxyPosition} key={row.position} aria-label={t('fleetPosition') + ' ' + [data.galaxy, data.system, row.position].join(':')}>
        <div className={s.galaxySlot} title={[data.galaxy, data.system, row.position].join(':')}># {row.position}</div>
        <div className={s.galaxyPositionContent}>
          <header className={s.galaxyPlayer}>
            <div className={s.galaxyPlayerInfo}>{row.position === data.expedition.position
              ? <>{task(data.expedition.position, data.expedition.type, data.expedition.mission)}<QuickExpedition key={[planet, data.galaxy, data.system].join(':')} planet={planet} galaxy={data.galaxy} system={data.system} now={now} disabled={blocked} /></>
              : row.player ? <>
              <strong>{row.player.name}</strong>{!row.player.own && <Link to={'/chat?' + new URLSearchParams({ planet: String(planet), channel: 'direct', playerId: String(row.player.id) })}>{t('chatDirect')}</Link>}{!row.player.own && <BuddyLink id={row.player.id} />}
              {row.player.rank !== null && <Link to={'/highscore?' + new URLSearchParams({ planet: String(planet), category: 'players', type: '0', target: String(row.player.id) })}>{t('galaxyRank')} {n(row.player.rank)}</Link>}
              {row.player.alliance && <Link to={'/alliance?planet=' + planet + '&id=' + row.player.alliance.id} title={row.player.alliance.name}>[{row.player.alliance.tag}]</Link>}
              {!row.player.own && !row.player.alliance && access?.invite && <Link to={inviteLink(planet, row.player.name)}>{access.invite}</Link>}
              {row.player.own && <span className={s.galaxyStatus}>{t('galaxyOwn')}</span>}
              {row.player.flags.map(flag => <span className={s.galaxyStatus} key={flag}>{t('galaxy_' + flag)}</span>)}
            </> : <span className={s.muted}>{t('galaxyPlayer')} · —</span>}</div>
          </header>
          {(row.position === data.expedition.position ? row.bodies.some(body => body.type === 2) ? [2] : [] : [1, 3, 2]).map(type => {
            const body = row.bodies.find(item => item.type === type)
            if (!body && type !== 1) return null
            return <div className={s.galaxyBody} key={type}>
              <span className={s.galaxyBodyLabel}>{t(type === 1 ? 'planet' : type === 3 ? 'moon' : 'fleetDebris')}</span>
              {body ? bodyCell(body, row.position) : <>
                <span className={s.muted}>{type === 1 ? t(row.position === 16 ? 'fleetDeepSpace' : row.reserved ? 'galaxyReserved' : 'galaxyEmpty') : '—'}</span>
                {type === 1 && row.position <= 15 && !row.reserved && <div className={s.galaxyActions}>
                  {row.missions.map(mission => task(row.position, 1, mission))}
                  {relocate && !row.bodies.some(item => item.type === 3) && <button className={s.moveAction} disabled={blocked || query.isFetching}
                    onClick={() => relocate({ galaxy: data.galaxy, system: data.system, position: row.position })}>{boot.planetLabels.relocate_action}</button>}
                </div>}
              </>}
            </div>
          })}
        </div>
      </article>)}</div>
      {!rows.length && <Empty>{t('noMatchingObjects')}</Empty>}
      <p className={s.small}>{t('galaxySnapshot')} · {new Date(data.serverTime * 1000).toLocaleTimeString(boot.locale)}</p>
    </section>}
  </>
}
