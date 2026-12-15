import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, formatNumber as n, request, t } from './api'
import { Empty, Modal, useToast, Loading } from './components'
import { key, endpoint, read, refresh, type AllianceData, type Info, type Member, type Rank, type Summary } from './alliance-state'
import s from './app.module.css'

type Body = Record<string, unknown> & { action: string }
type Order = { body: Body; title: string; detail: string; revision: string; classes?: boolean; done?: () => void }
type Submit = (body: Body, title?: string, detail?: string, done?: () => void) => void
type Context = { data: AllianceData; planet: number; now: number; busy: boolean; submit: Submit }
const date = (stamp: number) => stamp ? new Date(stamp * 1000).toLocaleString(boot.locale) : '—'
const titleOf = (row: Pick<Summary, 'name' | 'tag'>) => '[' + row.tag + '] ' + row.name
const http = (value: string | null) => value && /^https?:\/\//i.test(value) ? value : undefined
function form(event: FormEvent<HTMLFormElement>) {
  event.preventDefault()
  return Object.fromEntries(new FormData(event.currentTarget))
}

export default function Alliance({ planet, tick, disabled }: { planet: number; tick: number; disabled: boolean }) {
  const [params, setParams] = useSearchParams()
  const client = useQueryClient()
  const { toast, showToast, clearToast } = useToast()
  const [order, setOrder] = useState<Order | null>(null)
  const sending = useRef(false)
  const state = useQuery({ queryKey: key, queryFn: async ({ signal }) => ({
    ...await read<AllianceData>('', signal), received: Date.now(),
  }), staleTime: 0, gcTime: 0, retry: false, refetchInterval: 30000 })
  const data = state.data
  const mine = data?.mine
  const now = data ? data.serverTime + Math.max(0, Math.floor((tick - data.received) / 1000)) : 0
  const id = params.get('id')
  const current = params.get('tab')
  const write = useMutation({
    mutationKey: ['nc-write', boot.user!.id, 'alliance'], retry: false,
    mutationFn: (item: Order) => request<{ message: string }>(endpoint + (item.classes ? '/class' : '/action'), {
      method: 'POST', body: JSON.stringify(item.body),
    }),
    onSuccess: (response, item) => {
      setOrder(null)
      showToast(response.message)
      item.done?.()
      if (['create','join','leave','disband','decline','apply','accept','reject','transfer','kick'].includes(item.body.action)) {
        client.removeQueries({ queryKey: ['nc', boot.user!.id, boot.locale, 'chat'], type: 'inactive' })
      }
      if (['create','join','leave','disband'].includes(item.body.action) && location.pathname === '/nc/alliance') {
        setParams({ planet: String(planet) }, { replace: true })
      }
    },
    onError: (error, item) => {
      setOrder(null)
      const uncertain = !(error instanceof ApiError) || !error.status || error.status >= 500
      showToast(uncertain && item.body.action === 'broadcast' ? t('chatCheckResult') : error.message, 'error', error instanceof ApiError && error.status === 419)
    },
    onSettled: async () => { sending.current = false; await refresh(client) },
  })
  const error = state.error ?? write.error
  useEffect(() => {
    if (error instanceof ApiError && error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [error])
  useEffect(() => { setOrder(null) }, [current, id, planet])
  if (state.error) return <p role="alert" className={s.error}>{state.error.message} <button onClick={() => void state.refetch()}>{t('refresh')}</button></p>
  if (!data) return <Loading />
  const busy = disabled || write.isPending
  const a = data.text
  const has = (right: string) => data.rights.includes(right)
  const tabs = mine ? ['overview', ...(['manage_ally','delete_ally','invite_users','kick_user'].some(has) ? ['management'] : []),
    ...(has('send_circular_msg') ? ['communication'] : []), ...(has('see_applications') ? ['applications'] : []), 'classes'] : ['search', 'create']
  const tab = current && tabs.includes(current) ? current : tabs[0]
  function send(item: Order) {
    if (busy || sending.current || !navigator.onLine || item.revision !== data?.revision) return
    sending.current = true
    write.mutate(item)
  }
  const submit: Submit = (values, title = '', detail = '', done) => {
    if (busy || sending.current) return
    clearToast()
    const classes = !!values.class_id
    const body = classes ? { ...values, request_id: crypto.randomUUID() } : { alliance: mine?.id ?? 0, revision: data.revision, ...values }
    const item = { body, title, detail, done, revision: data.revision, classes }
    if (title) setOrder(item)
    else send(item)
  }
  const ctx = { data, planet, now, busy, submit }
  const stale = order && (data.revision !== order.revision || (order.classes &&
    (data.classes?.revision !== order.body.revision || data.classes.balance !== order.body.balance || data.classes.price !== order.body.price)))
  return <>
    <section className={s.panel}>
      <div className={s.allyBar}>
        <div className={s.tabs}>{tabs.map(name => <button type="button" key={name} className={!id && tab === name ? s.selectedTab : ''}
          onClick={() => setParams({ planet: String(planet), tab: name })}>{a['tab_' + name]}{name === 'applications' && !!data.applications.length && ' (' + data.applications.length + ')'}</button>)}</div>
        {mine && <Link to={'/chat?channel=alliance&planet=' + planet}>{t('chatAlliance')} →</Link>}
        <button className={s.quiet} disabled={state.isFetching || busy} onClick={() => void client.invalidateQueries({ queryKey: key })}>{t('refresh')}</button>
      </div>
      {!mine && now < data.canJoinAt && <p className={s.warning}>{date(data.canJoinAt)} · {duration(data.canJoinAt - now)}</p>}
      {id ? <PublicInfo key={id} {...ctx} id={id} /> :
        <div key={data.revision + ':' + tab}>
          {!mine && <Outside {...ctx} tab={tab} />}
          {mine && tab === 'overview' && <>
            <Profile {...ctx} info={mine} />
            <div className={s.allyBar}>
              <span>{a.your_rank} <strong>{mine.myRank}</strong></span>
              {!data.founder && <button disabled={busy} onClick={() => submit({ action: 'leave' }, a.confirm_leave,
                [titleOf(mine), a.leave_consequences, data.days === 3 ? a.leave_wait_warning : data.days + t('dayShort')].join('\n'))}>{a.leave_btn}</button>}
            </div>
            {mine.internal && <div className={s.allyText}><strong>{a.internal_area}</strong><p>{mine.internal}</p></div>}
            {has('see_members') && <Members {...ctx} />}
          </>}
          {mine && tab === 'management' && <Management {...ctx} />}
          {mine && tab === 'communication' && <Broadcast {...ctx} />}
          {mine && tab === 'applications' && <>
            {!data.applications.length && <Empty>{a.no_applications}</Empty>}
            {data.applications.map(row => <article className={s.allyText} key={row.id}>
              <div className={s.allyBar}><strong>{row.name}</strong><time>{date(row.created)}</time>
                <Link to={'/chat?channel=direct&playerId=' + row.user + '&planet=' + planet}>{a.write_msg_tooltip}</Link>
                {has('edit_applications') && <>
                  <button disabled={busy} onClick={() => submit({ action: 'accept', id: row.id }, a.accept_btn, row.name)}>{a.accept_btn}</button>
                  <button disabled={busy} onClick={() => submit({ action: 'reject', id: row.id }, a.confirm_deny, row.name)}>{a.deny_btn}</button>
                </>}
              </div><p>{row.message}</p>
            </article>)}
          </>}
          {mine && tab === 'classes' && <Classes {...ctx} />}
        </div>}
    </section>
    {order && <Modal title={order.title} onClose={() => setOrder(null)} busy={write.isPending}>
      <p className={s.allyDetail}>{order.detail}</p>
      {stale && <p className={s.warning}>{t('changed')}</p>}
      <div className={s.buttonRow}><button disabled={write.isPending} onClick={() => setOrder(null)}>{t('cancel')}</button>
        <button disabled={busy || !!stale} onClick={() => send(order)}>{t('confirm')}</button></div>
    </Modal>}
    {toast}
  </>
}

function Profile({ data, info, planet }: Context & { info: Info }) {
  const a = data.text
  return <>
    <div className={s.allyBar}>
      {http(info.logo) && <img className={s.allyLogo} alt={a.logo} referrerPolicy="no-referrer" src={http(info.logo)} />}
      <strong>{titleOf(info)}</strong><span>{a.member} {n(info.count)}</span>
      <span>{a.created} {date(info.created)}</span><span>{a.tab_classes} · {info.profession ?? data.labels.unselected}</span>
      <Link to={'/highscore?category=alliances&type=0&planet=' + planet + '&target=' + info.id}>{a.highscore} {info.rank ? '#' + n(info.rank) : '—'} · {n(info.points)}</Link>
      {http(info.homepage) && <a target="_blank" rel="noopener noreferrer" href={http(info.homepage)}>{a.homepage} ↗</a>}
    </div>
    {info.external && <div className={s.allyText}><strong>{a.external_area}</strong><p>{info.external}</p></div>}
    {info.bot && <p>{a.bot_alliance_note}</p>}
  </>
}

function PublicInfo(ctx: Context & { id: string }) {
  const { id, data, now, busy, submit } = ctx
  const [params] = useSearchParams()
  const back = new URLSearchParams(params)
  back.delete('id')
  const info = useQuery({ queryKey: [...key, 'info', id, data.revision], queryFn: ({ signal }) => read<Info>('/info/' + encodeURIComponent(id), signal), retry: false, gcTime: 0 })
  const row = info.data
  const a = data.text
  return <>
    <div className={s.allyBar}><Link to={'/alliance?' + back}>‹ {t('back')}</Link><strong>{a.info_title}</strong></div>
    {info.error ? <p className={s.error}>{a.msg_not_found}</p> : !row ? <Loading /> : <>
      <Profile {...ctx} info={row} />
      {!data.mine && (data.pending.some(item => item.id === row.id) ? <p>{a.tab_apply} · {t('queued')}</p> :
        !row.open ? <p>{a.msg_closed}</p> : <form className={s.allyForm} onSubmit={event => {
          submit({ action: 'apply', alliance: row.id, ...form(event) }, a.apply_confirm, titleOf(row))
        }}>
          <label>{a.application_text}<textarea name="text" maxLength={2000} defaultValue={row.application ?? ''} /></label>
          <button disabled={busy || data.canJoinAt > now}>{a.send_application_btn}</button>
        </form>)}
    </>}
  </>
}

function Outside({ data, planet, busy, submit, tab, now }: Context & { tab: string }) {
  const [params, setParams] = useSearchParams()
  const a = data.text
  const q = params.get('q') ?? ''
  const page = params.get('page') ?? '1'
  const results = useQuery({
    queryKey: [...key, 'search', q, page], enabled: tab === 'search', retry: false,
    queryFn: ({ signal }) => read<{ items: Summary[]; page: number; pages: number }>('/search?' + new URLSearchParams({ q, page }), signal),
  })
  const link = (id: number) => '/alliance?' + new URLSearchParams({ planet: String(planet), tab: 'search', q, page, id: String(id) })
  function search(value: string, index: number) {
    setParams({ planet: String(planet), tab: 'search', q: value, page: String(index) })
  }
  const waiting = data.canJoinAt > now
  const rows = results.data
  return <>
    {!!data.invitations.length && <div className={s.allyText}>
      <strong>{a.invites_title}</strong>
      {data.invitations.map(inv => <div className={s.allyBar} key={inv.id}>
        <Link to={link(inv.alliance)}>{inv.title}</Link>
        <button disabled={busy || waiting} onClick={() => submit({ action: 'join', alliance: inv.alliance, id: inv.id }, a.accept_btn, inv.title)}>{a.accept_btn}</button>
        <button disabled={busy} onClick={() => submit({ action: 'decline', alliance: inv.alliance, id: inv.id }, a.deny_btn, inv.title)}>{a.deny_btn}</button>
      </div>)}
    </div>}
    {!!data.pending.length && <div className={s.allyBar}>{a.tab_apply} · {t('queued')}
      {data.pending.map(item => <Link key={item.id} to={link(item.id)}>{titleOf(item)}</Link>)}</div>}
    {tab === 'create' ? <form className={s.allyForm} onSubmit={event => {
      const fields = form(event)
      submit({ action: 'create', ...fields }, a.create_btn, '[' + fields.tag + '] ' + fields.name)
    }}>
      <label>{a.loca_ally_tag_label}<input name="tag" minLength={3} maxLength={8} required /></label>
      <label>{a.loca_ally_name_label}<input name="name" minLength={3} maxLength={30} required /></label>
      <button disabled={busy || waiting}>{a.create_btn}</button>
    </form> : <>
      <form className={s.allyBar} onSubmit={event => search(String(form(event).q).trim(), 1)}>
        <input name="q" key={q} defaultValue={q} maxLength={100} placeholder={t('highscoreSearchAlliance')} aria-label={a.tab_search} />
        <button>{t('highscoreSearch')}</button>
      </form>
      {results.error && <p className={s.error}>{results.error.message}</p>}
      {results.isPending && <Loading />}
      {rows && <>
        {!rows.items.length && <Empty>{t('highscoreNoResults')}</Empty>}
        {rows.items.map(row => <div key={row.id} className={s.allyRow}>
          <Link to={link(row.id)}>{titleOf(row)}</Link>
          <span>{row.rank ? '#' + n(row.rank) : t('highscoreUnranked')} · {n(row.points)}</span>
          <span>{a.member} {n(row.count)}</span><span>{row.profession ?? data.labels.unselected}</span>
          {row.open ? <Link to={link(row.id)}>{data.pending.some(r => r.id === row.id) ? t('queued') : a.apply_title}</Link> : <span>{a.msg_closed}</span>}
        </div>)}
        <div className={s.allyBar}>
          <button disabled={rows.page <= 1} onClick={() => search(q, rows.page - 1)}>‹</button>{rows.page} / {rows.pages}
          <button disabled={rows.page >= rows.pages} onClick={() => search(q, rows.page + 1)}>›</button>
        </div>
      </>}
    </>}
  </>
}

function Members({ data, planet, submit, busy }: Context) {
  const a = data.text
  const [sort, setSort] = useState({ field: 'joined', reverse: false })
  const has = (right: string) => data.rights.includes(right)
  const headers = { name: a.col_name, title: a.col_rank, score: t('galaxyRank'), home: a.col_coords, joined: a.col_joined,
    ...(has('see_member_online_status') ? { online: a.col_online } : {}) }
  function value(row: Member) {
    return String(row[sort.field as keyof Member] ?? '—')
  }
  const rows = [...data.members].sort((left, right) => value(left).localeCompare(value(right), boot.locale, { numeric: true }) * (sort.reverse ? -1 : 1))
  return <div className={s.allyScroll}><table>
    <caption>{a.member_list} · {rows.length}</caption>
    <thead><tr>{Object.entries(headers).map(([field, title]) => <th key={field}><button className={s.quiet}
      onClick={() => setSort({ field, reverse: field === sort.field && !sort.reverse })}>
      {title}{field === sort.field && (sort.reverse ? ' ↓' : ' ↑')}</button></th>)}<th>{a.col_function}</th></tr></thead>
    <tbody>{rows.map(row => <tr key={row.id}><td>{row.name}</td>
      <td>{row.founder || !has('manage_ally') ? row.title : <select aria-label={a.assign_rank_btn + ' · ' + row.name} value={row.rank ?? ''} disabled={busy}
        onChange={e => submit({ action: 'assign', id: row.id, rank: Number(e.target.value) || null }, a.assign_rank_btn, row.name + ' → ' + e.target.selectedOptions[0].text)}>
        <option value="">{data.mine!.newcomerTitle}</option>
        {data.ranks.map(rank => <option key={rank.id} value={rank.id}>{rank.name}</option>)}
      </select>}</td>
      <td><Link to={'/highscore?planet=' + planet + '&target=' + row.id}>{row.score ? n(row.score) : '—'}</Link></td>
      <td>{row.home && <Link to={'/galaxy?planet=' + planet + '&galaxy=' + row.home[0] + '&system=' + row.home[1]}>[{row.home.join(':')}]</Link>}</td>
      <td>{date(row.joined)}</td>
      {has('see_member_online_status') && <td className={row.online ? s.officerActive : s.muted}>{t(row.online ? 'chatOnline' : 'chatOffline')}</td>}
      <td>{row.id !== boot.user!.id && <div className={s.allyBar}>
        <Link to={'/chat?channel=direct&planet=' + planet + '&playerId=' + row.id}>{a.write_msg_tooltip}</Link>
        {!row.founder && has('kick_user') && <button disabled={busy} onClick={() => submit({ action: 'kick', id: row.id }, a.kick_tooltip, a.confirm_kick.replace(':username', () => row.name))}>{a.kick_tooltip}</button>}
      </div>}</td>
    </tr>)}</tbody>
  </table></div>
}

function RankForm({ data, rank, submit, busy }: Context & { rank?: Rank }) {
  const a = data.text
  const [rights, setRights] = useState(rank?.rights ?? [])
  const [name, setName] = useState(rank?.name ?? '')
  return <form className={s.allyText} onSubmit={event => {
    event.preventDefault()
    submit({ action: 'rank', id: rank?.id, name, rights }, a.configure_privileges, name + '\n' + rights.map(key => data.permissions[key]).join(' · '))
  }}>
    <div className={s.allyBar}>
      {rank ? <strong>{name} · {a.member} {rank.count}{rank.id === data.ranks[data.ranks.length - 1]?.id && ' · ' + data.mine!.newcomerTitle}</strong>
        : <input aria-label={a.col_rank_name} placeholder={a.col_rank_name} maxLength={30} required value={name} onChange={e => setName(e.target.value)} />}
      <button disabled={busy || !name.trim()}>{rank ? a.save_btn : a.create_rank_btn}</button>
      {rank && <button type="button" disabled={busy || rank.count > 0} onClick={() => submit({ action: 'deleteRank', id: rank.id }, a.delete_rank, name)}>{a.delete_rank}</button>}
    </div>
    <div className={s.allyBar}>{Object.entries(data.permissions).map(([right, label]) => <label key={right}>
      <input type="checkbox" disabled={!data.rights.includes(right)} checked={rights.includes(right)} onChange={e => setRights(e.target.checked ? [...rights, right] : rights.filter(p => p !== right))} /> {label}
    </label>)}</div>
  </form>
}

function Management(ctx: Context) {
  const { data, busy, submit } = ctx
  const [params] = useSearchParams()
  const a = data.text
  const mine = data.mine!
  const has = (right: string) => data.rights.includes(right)
  const successors = data.members.filter(member => member.successor)
  return <>
    {has('invite_users') && <form className={s.allyBar} onSubmit={event => {
      const node = event.currentTarget
      const fields = form(event)
      submit({ action: 'invite', ...fields }, a.invite_btn, String(fields.name), () => node.reset())
    }}>
      <input key={params.get('invite')} name="name" maxLength={255} defaultValue={params.get('invite') ?? ''} required placeholder={a.invite_placeholder} aria-label={a.invite_placeholder} />
      <button disabled={busy}>{a.invite_btn}</button>
    </form>}
    {has('see_members') && (has('manage_ally') || has('kick_user')) && <Members {...ctx} />}
    {has('manage_ally') && <>
      <details className={s.allySection}><summary>{a.configure_privileges}</summary>
        {data.ranks.map(rank => <RankForm key={rank.id} rank={rank} {...ctx} />)}
        <RankForm {...ctx} />
      </details>
      <details className={s.allySection}><summary>{a.manage_texts}</summary>
        <form className={s.allyForm} onSubmit={event => submit({ action: 'texts', ...form(event) })}>
          {(['internal','external','application'] as const).map(field => <label key={field}>{a[field + '_text']}
            <textarea name={field} maxLength={50000} defaultValue={mine[field] ?? ''} /></label>)}
          <button disabled={busy}>{a.save_btn}</button>
        </form>
      </details>
      <details className={s.allySection}><summary>{a.options}</summary>
        <form className={s.allyForm} onSubmit={event => {
          const fields = form(event)
          submit({ action: 'settings', ...fields, open: fields.open === 'on' })
        }}>
          <label>{a.homepage}<input name="homepage" type="url" maxLength={255} defaultValue={mine.homepage ?? ''} /></label>
          <label>{a.alliance_logo_label}<input name="logo_url" type="url" maxLength={255} defaultValue={mine.logo ?? ''} /></label>
          <label>{a.rename_founder}<input name="founder_rank_name" maxLength={30} required defaultValue={mine.founderTitle} /></label>
          <label>{a.rename_newcomer}<input name="newcomer_rank_name" maxLength={30} required defaultValue={mine.newcomerTitle} /></label>
          <div><label><input type="checkbox" name="open" defaultChecked={mine.open} /> {a.applications_field} · {a.status_open}</label></div>
          <button disabled={busy}>{a.save_btn}</button>
        </form>
      </details>
      <details className={s.allySection}><summary>{a.change_tag_name}</summary>
        <form className={s.allyForm} onSubmit={event => {
          const fields = form(event)
          submit({ action: 'rename', ...fields }, a.change_tag_name, titleOf(mine) + ' → [' + fields.tag + '] ' + fields.name)
        }}>
          <label>{a.new_tag}<input name="tag" minLength={3} maxLength={8} required defaultValue={mine.tag} /></label>
          <label>{a.new_name}<input name="name" minLength={3} maxLength={30} required defaultValue={mine.name} /></label>
          <button disabled={busy}>{a.save_btn}</button>
        </form>
      </details>
    </>}
    {(data.founder || has('delete_ally')) && <details className={s.allySection}><summary>{a.delete_pass_on}</summary>
      {data.founder && (!successors.length ? <p>{a.loca_no_transfer_error}</p> : <form className={s.allyBar} onSubmit={event => {
        const id = Number(form(event).id)
        submit({ action: 'transfer', id }, a.confirm_pass_on, titleOf(mine) + ' → ' + successors.find(row => row.id === id)?.name)
      }}>
        <label>{a.loca_change_founder}<select name="id" required>{successors.map(member => <option key={member.id} value={member.id}>{member.name}</option>)}</select></label>
        <button disabled={busy}>{a.handover}</button>
      </form>)}
      {has('delete_ally') && <button disabled={busy} onClick={() => submit({ action: 'disband' }, a.confirm_disband, titleOf(mine) + ' · ' + a.member + ' ' + mine.count)}>{a.delete_btn}</button>}
    </details>}
  </>
}

function Broadcast({ data, busy, submit }: Context) {
  const a = data.text
  const [all, setAll] = useState(true)
  const [ids, setIds] = useState<number[]>([])
  const [text, setText] = useState('')
  const ranks = data.ranks.filter(rank => ids.includes(rank.id))
  const count = all ? data.mine!.count - 1 : ranks.reduce((total, rank) => total + rank.others, 0)
  const limit = 2000 - Array.from(text).length
  return <form className={s.allyForm} onSubmit={event => {
    event.preventDefault()
    const to = all ? a.all_players : ranks.map(rank => rank.name).join(' / ')
    submit({ action: 'broadcast', recipients: all ? [-1] : ids, count, text }, a.send_btn, to + ' · ' + count + '\n' + text, () => setText(''))
  }}>
    <div className={s.allyBar}><strong>{a.addressee} · {count}</strong>
      <label><input type="radio" name="all" checked={all} onChange={() => setAll(true)} /> {a.all_players}</label>
      <label><input type="radio" name="all" checked={!all} onChange={() => setAll(false)} /> {a.only_rank}</label>
    </div>
    {!all && <div className={s.allyBar}>{data.ranks.map(rank => <label key={rank.id}>
      <input type="checkbox" checked={ids.includes(rank.id)} onChange={event => setIds(event.target.checked ? [...ids, rank.id] : ids.filter(id => id !== rank.id))} />
      {rank.name} · {rank.others}
    </label>)}</div>}
    <textarea required aria-label={a.tab_communication} value={text} onChange={event => setText(event.target.value)} />
    <div className={s.allyBar}><button disabled={busy || !text.trim() || count < 1 || limit < 0}>{a.send_btn}</button>
      <span className={limit < 0 ? s.warning : s.muted}>{limit < 0 ? a.msg_too_long : a.chars_remaining + ' ' + limit}</span></div>
  </form>
}

function Classes({ data, now, busy, submit }: Context) {
  const c = data.classes
  const a = data.labels
  const cooldown = c.cooldown_until - now
  const wait = (c.free_at ?? 0) - now
  return <>
    <div className={s.allyBar}>
      <strong>{a.current.replace(':name', data.choices.find(item => item.id === c.class_id)?.name ?? a.unselected)}</strong>
      <span>{t('darkmatter')} {n(c.balance)}</span>
      {!c.can_manage && <span>{a.readonly}</span>}
      {wait > 0 && <span>{a.free_at.replace(':time', duration(wait))}</span>}
      {cooldown > 0 && <span>{a.available_at.replace(':time', duration(cooldown))}</span>}
    </div>
    <div className={s.classGrid}>
      {data.choices.map(choice => {
        const active = choice.id === c.class_id
        const stock = c.items[choice.id] ?? 0
        return <article key={choice.id} className={s.classCard} data-current={active}>
          <div className={s.classTitle}><h2>{choice.name}</h2>{active && <strong className={s.officerActive}>{a.active}</strong>}</div>
          <ul>{choice.bonuses.map(text => <li key={text}>{text}</li>)}</ul>
          <div className={s.allyClassActions}>
            <span>{a.stock.replace(':count', n(stock))}</span>
            {c.can_manage && ['free','use','buy_use','buy'].map(action => {
              const pay = action.startsWith('buy')
              const blocked = (action !== 'buy' && (active || cooldown > 0)) || (pay && c.balance < c.price)
                || (action === 'free' && (!c.free_at || wait > 0)) || (action === 'use' && !stock)
              const prompt = (pay ? a.confirm_pay : a.confirm_use).replace(':price', n(c.price)).replace(':name', choice.name)
              return <button key={action} disabled={blocked || busy || c.vacation}
                onClick={() => submit({ action, class_id: choice.id, revision: c.revision, alliance_id: c.alliance_id, price: c.price, balance: c.balance }, a[action],
                  titleOf(data.mine!) + '\n' + prompt + (pay ? '\n' + t('officerAfter') + ' ' + n(c.balance - c.price) : ''))}>
                {a[action]}{pay && ' · ' + n(c.price) + ' ' + t('darkmatter')}
              </button>
            })}
          </div>
        </article>
      })}
    </div>
  </>
}
