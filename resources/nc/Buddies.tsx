import { useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Link, useSearchParams } from 'react-router'
import { formatNumber as n, request, t } from './api'
import { Empty, Loading, Modal, PendingLabel } from './components'
import { communityKey, useAction, useCommunity } from './Community'
import s from './app.module.css'

interface Person { id: number; name: string }
interface Friend extends Person {
  online: boolean; rank: number; points: number; coords: number[] | null; alliance: { id: number; tag: string } | null
}
interface Invite extends Person { request: number; message: string | null; unread: boolean }
interface Directory { friends: Friend[]; ignored: Person[]; received: Invite[]; sent: Invite[]; matches: Person[] }
type Action = 'send' | 'accept' | 'reject' | 'withdraw' | 'remove' | 'ignore' | 'unignore'
type Dialog = { action: 'send' | 'remove' | 'ignore'; person: Person }

function Received({ rows }: { rows: Invite[] }) {
  const client = useQueryClient()
  const ids = rows.filter(row => row.unread).map(row => row.request).join(',')
  useEffect(() => {
    if (!ids) return
    const seen = new Set<number>()
    let timer: number | undefined
    const send = () => {
      if (document.hidden || !seen.size) return
      const batch = [...seen].slice(0, 100)
      batch.forEach(id => seen.delete(id))
      void request('/nc/api/buddies/viewed', { method: 'POST', body: JSON.stringify({ ids: batch }) })
        .then(() => client.invalidateQueries({ queryKey: communityKey })).catch(() => {})
    }
    const observer = new IntersectionObserver(entries => {
      for (const entry of entries) if (entry.isIntersecting && !document.hidden) seen.add(Number(entry.target.getAttribute('data-invite')))
      window.clearTimeout(timer)
      timer = window.setTimeout(send, 200)
    })
    const observe = () => {
      observer.disconnect()
      if (!document.hidden) document.querySelectorAll('[data-invite]').forEach(element => observer.observe(element))
    }
    observe()
    document.addEventListener('visibilitychange', observe)
    return () => { observer.disconnect(); window.clearTimeout(timer); document.removeEventListener('visibilitychange', observe) }
  }, [client, ids])
  return null
}

export default function Buddies({ planet, disabled }: { planet: number; disabled: boolean }) {
  const [params, setParams] = useSearchParams()
  const tab = ['requests', 'ignored'].includes(params.get('tab') ?? '') ? params.get('tab')! : 'friends'
  const q = params.get('q') ?? ''
  const target = Number(params.get('playerId'))
  const [search, setSearch] = useState(q)
  const [dialog, setDialog] = useState<Dialog | null>(null)
  const [message, setMessage] = useState('')
  const opened = useRef(0)
  const query = useCommunity<Directory>('buddies' + (target ? '?playerId=' + target : q ? '?q=' + encodeURIComponent(q) : ''))
  const data = query.data
  const close = () => { setDialog(null); setMessage('') }
  const change = useAction<{ action: Action; playerId: number; message?: string; request?: number }>('buddies/action', close)
  const busy = disabled || change.pending || query.isError
  const friend = (id: number) => data?.friends.some(row => row.id === id)
  const ignored = (id: number) => data?.ignored.some(row => row.id === id)
  const canInvite = (id: number) => !friend(id) && !ignored(id) && !data?.sent.some(row => row.id === id) && !data?.received.some(row => row.id === id)
  useEffect(() => { setSearch(q); close(); opened.current = 0 }, [q, target, tab])
  const recipient = data?.matches.find(row => row.id === target)
  const ready = !!recipient && canInvite(target)
  useEffect(() => {
    if (recipient && ready && opened.current !== target) {
      opened.current = target
      setDialog({ person: recipient, action: 'send' })
    }
  }, [target, recipient, ready])
  function navigate(next: string, term = '') {
    const url = new URLSearchParams({ planet: String(planet), tab: next })
    if (term) url.set('q', term)
    setParams(url)
  }
  function chat(person: Person) {
    return <Link to={'/chat?planet=' + planet + '&channel=direct&playerId=' + person.id} title={t('chatDirect')}>{t('buddy_message')}</Link>
  }
  function ignore(person: Person) {
    return ignored(person.id)
      ? <button disabled={busy} onClick={() => change.submit({ action: 'unignore', playerId: person.id })}>{t('buddy_unignore')}</button>
      : <button disabled={busy} onClick={() => setDialog({ action: 'ignore', person })}>{t('buddy_ignore')}</button>
  }
  function invites(key: 'received' | 'sent', items: Invite[]) {
    return <>
      <div className={s.sectionTitle}><h2>{t('buddy_' + key)}</h2><span className={s.badge}>{items.length}</span></div>
      {!items.length && <Empty>{t(key === 'received' ? 'buddy_noReceived' : 'buddy_noSent')}</Empty>}
      {items.map(row => <article className={s.communityRow} key={row.request} data-invite={row.unread ? row.request : undefined}>
        <div className={s.grow}><strong>{row.name}</strong> {row.unread && <span className={s.badge}>{t('buddy_new')}</span>}
          {row.message && <div className={s.communityText}>{row.message}</div>}
        </div>
        {chat(row)}
        {(key === 'received' ? ['accept', 'reject'] as const : ['withdraw'] as const).map(action =>
          <button key={action} className={action === 'accept' ? s.primary : ''} disabled={busy}
            onClick={() => change.submit({ action, playerId: row.id, request: row.request })}>{t('buddy_' + action)}</button>)}
        {key === 'received' && ignore(row)}
      </article>)}
    </>
  }
  return <section className={s.panel}>
    <div className={s.tabs}>
      {['friends', 'requests', 'ignored'].map(key =>
        <button key={key} className={tab === key ? s.selectedTab : ''} onClick={() => { setSearch(''); navigate(key) }}>{t('buddy_' + key)}
          {key === 'requests' && !!data?.received.length && ' (' + data.received.length + ')'}</button>)}
    </div>
    <form className={s.buddySearch} onSubmit={e => {
      e.preventDefault()
      if (Array.from(search.trim()).length < 2) { change.showToast(t('buddySearchShort'), 'error'); return }
      navigate('friends', search.trim())
    }}>
      <input type="search" placeholder={t('highscoreSearchPlayer')} aria-label={t('highscoreSearchPlayer')} maxLength={80}
        value={search} onChange={e => setSearch(e.target.value)} />
      <button>{t('highscoreSearch')}</button>
      {(q || target > 0) && <button type="button" onClick={() => navigate('friends')}>{t('cancel')}</button>}
    </form>
    {query.failure}
    {!data && !query.error && <Loading rows={5} />}
    {data && (q || target > 0) && <>
      {!data.matches.length && <Empty>{t('buddy_empty')}</Empty>}
      {data.matches.map(person => <article key={person.id} className={s.communityRow}>
        <strong className={s.grow}>{person.name}</strong>{chat(person)}
        {canInvite(person.id) && <button className={s.primary} disabled={busy} onClick={() => setDialog({ person, action: 'send' })}>{t('buddy_add')}</button>}
        {friend(person.id) && <span>{t('buddy_friends')}</span>}
        {(['received', 'sent'] as const).map(key => data[key].some(row => row.id === person.id) &&
          <button key={key} onClick={() => navigate('requests')}>{t('buddy_' + key)}</button>)}
        {ignore(person)}
      </article>)}
    </>}
    {data && tab === 'friends' && <>
      <div className={s.sectionTitle}><h2>{t('buddy_friends')}</h2><span>{t('chatOnline')} {data.friends.filter(row => row.online).length} / {data.friends.length}</span></div>
      {!data.friends.length && <Empty>{t('buddy_empty')}</Empty>}
      {data.friends.map(row => <article className={s.communityRow} key={row.id}>
        <div className={s.grow}>
          <strong>{row.name}</strong> <span className={row.online ? s.buddyOnline : s.muted}>{t(row.online ? 'chatOnline' : 'chatOffline')}</span>
          {row.alliance && <Link to={'/alliance?planet=' + planet + '&id=' + row.alliance.id}> [{row.alliance.tag}]</Link>}
          <div>{t('buddy_points')} {n(row.points)} · <Link to={'/highscore?planet=' + planet + '&target=' + row.id}>{t('buddy_rank')} {row.rank || '—'}</Link>
            {row.coords && <Link to={'/galaxy?planet=' + planet + '&galaxy=' + row.coords[0] + '&system=' + row.coords[1]}> [{row.coords.join(':')}]</Link>}
          </div>
        </div>
        {chat(row)}{ignore(row)}
        <button className={s.danger} disabled={busy} onClick={() => setDialog({ person: row, action: 'remove' })}>{t('buddy_remove')}</button>
      </article>)}
    </>}
    {data && tab === 'requests' && <>
      {invites('received', data.received)}{invites('sent', data.sent)}<Received rows={data.received} />
    </>}
    {data && tab === 'ignored' && <>
      {!data.ignored.length && <Empty>{t('buddy_noIgnored')}</Empty>}
      {data.ignored.map(person => <article key={person.id} className={s.communityRow}><strong className={s.grow}>{person.name}</strong>{ignore(person)}</article>)}
    </>}
    {dialog ? <Modal title={t(dialog.action === 'send' ? 'buddy_request' : 'buddy_' + dialog.action) + ' · ' + dialog.person.name}
      onClose={close} busy={change.pending} notification={change.toast}>
      {dialog.action === 'send' ? <label className={s.field}>{t('buddy_message')}
        <textarea className={s.chatInput} rows={4} value={message} onChange={event => setMessage(event.target.value)} maxLength={5000} />
      </label> : <p>{t('buddy_' + dialog.action + 'Confirm')} {dialog.person.name}?</p>}
      <div className={s.buttonRow}><button disabled={change.pending} onClick={close}>{t('cancel')}</button>
        <button className={s.primary} disabled={busy || dialog.action === 'send' && !canInvite(dialog.person.id)}
          onClick={() => change.submit({ action: dialog.action, playerId: dialog.person.id, message: message.trim() })}>
          <PendingLabel pending={change.pending} label={dialog.action === 'send' ? 'buddy_send' : 'confirm'} />
        </button></div>
    </Modal> : change.toast}
  </section>
}
