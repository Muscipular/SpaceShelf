import { useAllianceAccess, inviteLink } from './alliance-state'
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, request, t } from './api'
import { Empty, Loading } from './components'
import HighscoreChart, { type Timeline } from './HighscoreChart'
import { BuddyLink } from './Community'
import s from './app.module.css'

interface Entry {
  id: number; rank: number; points: number; name: string; tag?: string; members?: number
  honor?: number; admin?: boolean; ships?: number | null
  alliance?: { id: number; tag: string; name: string } | null
  coordinates?: { galaxy: number; system: number; position: number } | null
}
interface Ranking {
  category: string; type: number; types: { id: number; title: string }[]; items: Entry[]
  page: number; pages: number; perPage: number; total: number; ownId: number | null; ownRank: number | null
  focusId: number | null; targetMissing: boolean
}
interface History extends Timeline {
  latestDate: string | null
  ships: { dates: string[]; built: number[]; destroyed: number[]; total_built: number; total_destroyed: number }
}
const read = async <T,>(path: string, signal?: AbortSignal) => (await request<{ data: T }>('/nc/api/highscore' + path, { signal })).data
const key = ['nc', boot.user?.id, boot.locale, 'highscore']
const retry = (count: number, error: Error) => !(error instanceof ApiError && error.status >= 400) && count < 1

export default function Highscore({ planet }: { planet: number }) {
  const [params, setParams] = useSearchParams()
  const category = params.get('category') ?? 'players', type = params.get('type') ?? '0'
  const search = params.get('q') ?? '', isAlliance = category === 'alliances', military = Number(type) >= 3
  const filter = new URLSearchParams({ category, type })
  for (const name of ['q', 'page', 'target', 'own']) if (params.has(name)) filter.set(name, params.get(name)!)
  const queryString = filter.toString()
  const [draft, setDraft] = useState(search)
  const [jump, setJump] = useState('1')
  const [expanded, setExpanded] = useState(false)
  const focusRow = useRef<HTMLTableRowElement | null>(null)
  useEffect(() => setDraft(search), [search])
  const query = useQuery({ queryKey: [...key, 'list', queryString], queryFn: ({ signal }) => read<Ranking>('?' + queryString, signal), retry,
    refetchInterval: () => document.hidden ? false : 30000, refetchIntervalInBackground: false })
  const history = useQuery({ queryKey: [...key, 'timeline', category, type], queryFn: ({ signal }) => read<History>('/timeline?' + new URLSearchParams({ category, type }), signal), retry,
    enabled: expanded && query.isSuccess, staleTime: 60000, refetchInterval: () => expanded && !document.hidden ? 60000 : false, refetchIntervalInBackground: false })
  const denied = (error: Error | null) => error instanceof ApiError && [401, 403, 409, 422].includes(error.status)
  const data = denied(query.error) ? undefined : query.data
  const timeline = denied(history.error) || denied(query.error) ? undefined : history.data
  const authError = query.error ?? history.error
  useEffect(() => { if (authError instanceof ApiError && authError.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search)) }, [authError])
  useEffect(() => { if (data) setJump(String(data.page)) }, [data?.page, queryString])
  const explicitFocus = params.has('target') || params.get('own') === '1'
  useEffect(() => { if (explicitFocus && data?.focusId) focusRow.current?.scrollIntoView({ block: 'center' }) }, [queryString, data?.focusId, explicitFocus])
  function update(patch: Record<string, string | null>) {
    setParams(previous => { const next = new URLSearchParams(previous); for (const [name, value] of Object.entries(patch)) { if (value === null) next.delete(name); else next.set(name, value) } return next })
  }
  function reset() { update({ category: 'players', type: '0', q: null, page: null, target: null, own: null }) }
  function selectType(id: number) { update({ type: String(id), page: null }) }
  function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); update({ q: draft.trim() || null, page: '1', target: null, own: null }) }
  function page(value: number) { update({ page: String(value), target: null, own: null }) }
  function galaxyLink(coordinates: NonNullable<Entry['coordinates']>) { return '/galaxy?' + new URLSearchParams({ planet: String(planet), galaxy: String(coordinates.galaxy), system: String(coordinates.system) }) }
  const access = useAllianceAccess()
  const allianceLink = (id: number) => '/alliance?planet=' + planet + '&id=' + id
  const validPage = /^\d+$/.test(jump) && Number.isSafeInteger(Number(jump)) && Number(jump) >= 1 && Number(jump) <= (data?.pages ?? 1)
  // 只保留当前榜单的分类字典。翻页时不展示上一页的排名和操作。
  const [catalog, setCatalog] = useState<Pick<Ranking, 'category' | 'types'>>()
  useEffect(() => {
    if (data) setCatalog({ category, types: data.types })
  }, [category, data])
  const types = data?.types ?? (catalog?.category === category ? catalog.types : [])
  return <>
    <section className={s.panel}>
      <div className={s.tabs} role="group" aria-label={t('highscore')}>
        {[['players', 'highscorePlayers'], ['alliances', 'highscoreAlliances']].map(([value, label]) => <button type="button" key={value} className={category === value ? s.selectedTab : ''} onClick={() => update({ category: value, type: Number(type) > 3 || !Number.isInteger(Number(type)) ? '0' : type, page: null, q: null, target: null, own: null })}>{t(label)}</button>)}
      </div>
      {!types.length && query.isPending && <Loading rows={!isAlliance && military ? 2 : 1} variant="toolbar" />}
      {!!types.length && <div className={s.tabs + ' ' + s.rankingTabs} role="group" aria-label={t('highscoreCategory')}>
        {types.filter(item => item.id <= 3).map(item => <button type="button" key={item.id} className={Number(type) === item.id || item.id === 3 && military ? s.selectedTab : ''} onClick={() => selectType(item.id)}>{item.title}</button>)}
      </div>}
      {!isAlliance && military && !!types.length && <div className={s.tabs + ' ' + s.rankingTabs} role="group" aria-label={t('highscoreMilitaryCategory')}>
        {[3, 5, 6, 4, 7].map(id => <button type="button" key={id} className={Number(type) === id ? s.selectedTab : ''} onClick={() => selectType(id)}>{id === 3 ? t('highscoreActive') : types.find(item => item.id === id)?.title}</button>)}
      </div>}
      <div className={s.highscoreToolbar}>
        <form className={s.highscoreSearch} onSubmit={submit}><input type="search" aria-label={t(isAlliance ? 'highscoreSearchAlliance' : 'highscoreSearchPlayer')} placeholder={t(isAlliance ? 'highscoreSearchAlliance' : 'highscoreSearchPlayer')} value={draft} maxLength={80} onChange={event => setDraft(event.target.value)} /><button type="submit">{t('highscoreSearch')}</button></form>
        <button type="button" onClick={() => update({ q: null, page: null, target: null, own: '1' })}>{t(isAlliance ? 'highscoreOwnAlliance' : 'highscoreOwn')}</button>
        <button type="button" disabled={query.isFetching || expanded && history.isFetching} onClick={() => { void query.refetch(); if (expanded) void history.refetch() }}>{t('refresh')}</button>
        {(search || query.error) && <button type="button" onClick={reset}>{t('highscoreReset')}</button>}
      </div>
      {query.error && <p className={s.error} role="alert">{query.error.message}</p>}
      {query.isPending && <Loading rows={9} variant="table" />}
      {data && <>
        <div className={s.highscoreSummary}><span>{t('messageTotal')} {n(data.total)}</span><span>{data.ownRank === null ? t(isAlliance && data.ownId === null ? 'highscoreNoAlliance' : 'highscoreUnranked') : t(isAlliance ? 'highscoreOwnAlliance' : 'highscoreOwn') + ' · ' + n(data.ownRank)}</span></div>
        {data.targetMissing && <p className={s.warning}>{t('highscoreTargetMissing')}</p>}
        {!data.items.length ? <Empty>{t(search ? 'highscoreNoResults' : 'highscoreEmpty')}</Empty> : <div className={s.highscoreTableScroll}><table className={s.highscoreTable}>
          <thead><tr><th scope="col">{t('galaxyRank')}</th><th scope="col">{t(isAlliance ? 'alliance' : 'galaxyPlayer')}</th>{isAlliance ? <th scope="col">{t('highscoreMembers')}</th> : <th scope="col">{types.find(item => item.id === 7)?.title}</th>}<th scope="col">{types.find(item => item.id === Number(type))?.title}</th>{isAlliance && <th scope="col">{t('highscoreAverage')}</th>}{!isAlliance && Number(type) === 3 && <th scope="col">{t('highscoreShips')}</th>}</tr></thead>
          <tbody>{data.items.map(item => <tr key={item.id} ref={item.id === data.focusId ? focusRow : undefined} className={item.id === data.focusId ? s.highscoreFocus : item.id === data.ownId ? s.highscoreOwn : ''}>
            <td>{n(item.rank)}</td>
            <th scope="row"><div className={s.highscoreName}>
              {isAlliance ? <><Link to={allianceLink(item.id)}>{item.name} [{item.tag}]</Link></> : <>
                {item.alliance && <Link title={item.alliance.name} to={allianceLink(item.alliance.id)}>[{item.alliance.tag}]</Link>}
                {item.coordinates ? <Link to={galaxyLink(item.coordinates)}>{item.name}</Link> : <span>{item.name}</span>}
                {item.id !== boot.user?.id && <Link to={'/chat?' + new URLSearchParams({ planet: String(planet), channel: 'direct', playerId: String(item.id) })}>{t('chatDirect')}</Link>}{!item.admin && item.id !== boot.user?.id && <BuddyLink id={item.id} />}
                {!item.alliance && item.id !== boot.user?.id && access?.invite && <Link to={inviteLink(planet, item.name)}>{access.invite}</Link>}
                {item.admin && <span className={s.muted}>{t('highscoreAdmin')}</span>}
                {item.coordinates && <Link className={s.muted} to={galaxyLink(item.coordinates)}>[{item.coordinates.galaxy}:{item.coordinates.system}:{item.coordinates.position}]</Link>}
              </>}
            </div></th>
            <td>{n(isAlliance ? item.members ?? 0 : item.honor ?? 0)}</td><td>{n(item.points)}</td>
            {isAlliance && <td>{n(item.members ? item.points / item.members : 0)}</td>}
            {!isAlliance && Number(type) === 3 && <td>{item.ships === null || item.ships === undefined ? '—' : n(item.ships)}</td>}
          </tr>)}</tbody>
        </table></div>}
        <div className={s.highscorePager}>
          <button type="button" disabled={data.page <= 1 || query.isFetching} onClick={() => page(1)}>«</button><button type="button" disabled={data.page <= 1 || query.isFetching} onClick={() => page(data.page - 1)}>‹ {t('messagePreviousPage')}</button>
          <form onSubmit={event => { event.preventDefault(); if (validPage) page(Number(jump)) }}><input type="number" min={1} max={data.pages} aria-label={t('highscorePage')} value={jump} onChange={event => setJump(event.target.value)} /><span>/ {n(data.pages)}</span><button disabled={!validPage || query.isFetching}>{t('highscoreGo')}</button></form>
          <button type="button" disabled={data.page >= data.pages || query.isFetching} onClick={() => page(data.page + 1)}>{t('messageNextPage')} ›</button><button type="button" disabled={data.page >= data.pages || query.isFetching} onClick={() => page(data.pages)}>»</button>
        </div>
      </>}
    </section>
    <details className={s.panel} open={expanded} onToggle={event => setExpanded(event.currentTarget.open)}><summary>{t('highscoreHistory')}</summary>
      {expanded && <>
        {history.isPending && <Loading rows={9} variant="table" />}
        {history.error && <p className={s.error} role="alert">{history.error.message}<button type="button" onClick={() => { void history.refetch() }}>{t('refresh')}</button></p>}
        {timeline && <div className={s.highscoreCharts}>
          <HighscoreChart key={category + type} title={(types.find(item => item.id === Number(type))?.title ?? '') + ' · ' + t('highscoreTop15')} dates={timeline.dates} series={timeline.series} />
          <div><div className={s.highscoreSummary}><span>{t('highscoreBuilt')} <strong>{n(timeline.ships.total_built)}</strong></span><span>{t('highscoreDestroyed')} <strong>{n(timeline.ships.total_destroyed)}</strong></span></div>
            <HighscoreChart title={t('highscoreShipHistory')} dates={timeline.ships.dates} series={[{ id: 1, name: t('highscoreBuilt'), values: timeline.ships.built }, { id: 2, name: t('highscoreDestroyed'), values: timeline.ships.destroyed }]} />
          </div>
        </div>}
      </>}
    </details>
  </>
}
