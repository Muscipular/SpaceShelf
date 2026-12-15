import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useIsMutating, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, request, t } from './api'
import { Empty, useToast, Loading, PendingLabel } from './components'
import { chatKey, chatRead, mergeMessages, useChatSummary, type Channel, type ChatHistory, type ChatMessage, type Contact } from './chat-state'
import { BuddyLink } from './Community'
import s from './app.module.css'

export function ChatBadge({ active }: { active: boolean }) {
  const query = useChatSummary(active)
  return query.data?.unread ? <b className={s.messageBadge} aria-label={t('messageUnread')}>{query.data.unread}</b> : null
}
const time = (value: number | null) => value === null ? '—' : new Date(value * 1000).toLocaleString(boot.locale)
const onlineLabel = (online: boolean | null) => online === null ? '' : t(online ? 'chatOnline' : 'chatOffline')
function authError(error: Error) {
  if (error instanceof ApiError && error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
}

export default function Chat() {
  const [params, setParams] = useSearchParams()
  const summary = useChatSummary(true)
  const channel = params.get('channel') ?? (params.has('playerId') ? 'direct' : 'public')
  const valid = ['public', 'alliance', 'direct'].includes(channel)
  const requestedTarget = params.get('playerId')
  const target = channel === 'direct' ? Number(requestedTarget) : channel === 'alliance' ? summary.data?.alliance?.id ?? 0 : 0
  const validTarget = channel !== 'direct' || requestedTarget !== null && Number.isSafeInteger(target) && target > 0 && target !== boot.user?.id
  const contacts = useQuery({ queryKey: [...chatKey, 'contacts'], queryFn: ({ signal }) => chatRead<{ items: Contact[] }>('contacts', signal),
    enabled: channel === 'direct', retry: false, refetchInterval: () => document.hidden ? false : 5000 })
  const [filter, setFilter] = useState('all')
  const [search, setSearch] = useState('')
  const [showList, setShowList] = useState(!requestedTarget)
  function select(next: string, player?: number) {
    setParams(previous => { const value = new URLSearchParams(previous); value.set('channel', next); value.delete('playerId'); if (player) value.set('playerId', String(player)); return value })
    setShowList(next === 'direct' && !player)
  }
  useEffect(() => { if (requestedTarget) setShowList(false) }, [requestedTarget])
  useEffect(() => { if (summary.error) authError(summary.error); if (contacts.error) authError(contacts.error) }, [summary.error, contacts.error])
  const unavailable = summary.error instanceof ApiError && [401, 403].includes(summary.error.status)
  const list = contacts.data?.items.filter(item => (filter === 'all' || filter === 'recent' && item.recent || filter === 'buddy' && item.buddy || filter === 'ally' && item.ally)
    && item.name.toLocaleLowerCase(boot.locale).includes(search.toLocaleLowerCase(boot.locale))) ?? []
  return <section className={s.panel}>
    <div className={s.tabs} role="group" aria-label={t('chat')}>
      {(['public', 'alliance', 'direct'] as const).map(value => <button key={value} className={channel === value ? s.selectedTab : ''} onClick={() => select(value)}>{t('chat' + value[0].toUpperCase() + value.slice(1))}</button>)}
    </div>
    {summary.error && <p className={s.error}>{summary.error.message}</p>}
    {!valid && <Empty>{t('chatInvalid')}</Empty>}
    {valid && !unavailable && <div className={channel === 'direct' ? s.chatColumns : undefined}>
      {channel === 'direct' && <aside className={[s.chatContacts, showList ? '' : s.chatMobileHidden].join(' ')}>
        <input type="search" value={search} onChange={e => setSearch(e.target.value)} placeholder={t('chatSearch')} aria-label={t('chatSearch')} />
        <div className={s.chatFilters}>{[['all', 'allObjects'], ['recent', 'chatRecent'], ['buddy', 'buddies'], ['ally', 'chatMembers']].map(([value, label]) => <button className={filter === value ? s.selectedTab : s.quiet} key={value} onClick={() => setFilter(value)}>{t(label)}</button>)}</div>
        {contacts.isPending && <Loading rows={3} />}
        {contacts.error && <p className={s.error}>{contacts.error.message}</p>}
        {!contacts.isPending && !list.length && <Empty>{t('chatNoContacts')}</Empty>}
        {list.map(person => <button key={person.id} className={[s.chatContact, person.id === target ? s.chatContactActive : ''].join(' ')} onClick={() => select('direct', person.id)}>
          <span><strong>{person.name}</strong> {person.unread > 0 && <b className={s.messageBadge}>{person.unread}</b>} <small>{onlineLabel(person.online)}</small></span>
          {person.preview && <span className={s.chatPreview}>{person.preview}</span>}
          {person.time !== null && <time>{time(person.time)}</time>}
        </button>)}
      </aside>}
      <div className={channel === 'direct' && showList ? s.chatMobileHidden : s.chatMain}>
        {channel === 'direct' && <button className={s.chatMobileBack} onClick={() => setShowList(true)}>‹ {t('chatContacts')}</button>}
        {channel === 'alliance' && !summary.data && !summary.error && <Loading rows={3} />}
        {channel === 'alliance' && summary.data && !target && <Empty>{t('chatNoAlliance')}</Empty>}
        {channel === 'direct' && !requestedTarget && <Empty>{t('chatSelect')}</Empty>}
        {!validTarget && requestedTarget && <Empty>{t('chatInvalid')}</Empty>}
        {summary.data && validTarget && (channel === 'public' || target > 0) && <ChatThread key={channel + ':' + target} channel={channel as Channel} target={target} isBuddy={!!contacts.data?.items.some(row => row.id === target && row.buddy)} limit={summary.data.limits[channel as Channel]} select={select} />}
      </div>
    </div>}
  </section>
}

function ChatThread({ channel, target, limit, select, isBuddy }: { isBuddy: boolean; channel: Channel; target: number; limit: number; select: (channel: string, player?: number) => void }) {
  const client = useQueryClient()
  const sendKey = ['nc-write', boot.user!.id, 'chat']
  const activeSends = useIsMutating({ mutationKey: sendKey })
  const dispatch = useMutation({
    mutationKey: sendKey,
    mutationFn: (payload: { channel: Channel; target: number; text: string; replyId: number | null }) =>
      request<{ data: ChatMessage }>('/nc/api/chat/send', { method: 'POST', body: JSON.stringify(payload) }),
  })
  const storageKey = ['nc-chat-draft', boot.user!.id, channel, target].join(':')
  const loadDraft = () => { try { return sessionStorage.getItem(storageKey) ?? '' } catch { return '' } }
  const [draft, setDraft] = useState(loadDraft)
  const draftRef = useRef(draft)
  const [reply, setReply] = useState<ChatMessage | null>(null)
  const [items, setItems] = useState<ChatMessage[]>([])
  const [info, setInfo] = useState<ChatHistory | null>(null)
  const [error, setError] = useState<Error | null>(null)
  const [ready, setReady] = useState(false)
  const [older, setOlder] = useState(false)
  const [loadingOlder, setLoadingOlder] = useState(false)
  const [sending, setSending] = useState(false)
  const [unknown, setUnknown] = useState(false)
  const [inView, setInView] = useState(false)
  const [atBottom, setAtBottom] = useState(true)
  const [tick, setTick] = useState(Date.now())
  const [visible, setVisible] = useState(!document.hidden)
  const list = useRef<HTMLDivElement>(null)
  const follow = useRef(true)
  const restore = useRef<{ height: number; top: number } | null>(null)
  const newest = useRef(0)
  const first = useRef(0)
  const mounted = useRef(true)
  const pendingSend = useRef(false)
  const polling = useRef(false)
  const pollNow = useRef<() => Promise<void>>(async () => {})
  const readRetryAt = useRef(0)
  const reading = useRef(false)
  const lifetime = useRef(new AbortController())
  const { toast, showToast } = useToast()
  const base = new URLSearchParams({ channel, target: String(target) })
  const count = Array.from(draft).length
  const infoReceived = useRef(Date.now())
  const cooldown = Math.max(0, Math.ceil(((info?.nextSendAt ?? 0) - (info?.serverTime ?? 0)) - (tick - (infoReceived.current ?? tick)) / 1000))
  // 服务端时间只用于冷却换算，不受本机时钟偏差影响。
  function updateDraft(value: string) {
    draftRef.current = value; setDraft(value)
    try { if (value) sessionStorage.setItem(storageKey, value); else sessionStorage.removeItem(storageKey) } catch { /* 存储不可用时仍保留内存草稿。 */ }
  }
  const denied = error instanceof ApiError && [401, 403, 404, 422].includes(error.status)
  function receive(packet: ChatHistory) {
    infoReceived.current = Date.now(); setInfo(packet)
    setItems(previous => mergeMessages(previous, packet.items).filter(item => channel !== 'public' || item.time !== null && item.time >= packet.serverTime - 3 * 86400))
  }
  useEffect(() => {
    mounted.current = true
    const controller = new AbortController(); lifetime.current = controller
    async function poll() {
      if (polling.current || document.hidden || !navigator.onLine || controller.signal.aborted) return
      polling.current = true
      try {
        let again: boolean
        do {
          const params = new URLSearchParams(base)
          if (newest.current) params.set('after', String(newest.current))
          const initial = newest.current === 0
          const packet = await chatRead<ChatHistory>('history?' + params, controller.signal)
          if (controller.signal.aborted) return
          receive(packet); setError(null); setReady(true)
          if (initial) { setOlder(packet.more); first.current = packet.items[0]?.id ?? 0 }
          if (packet.items.length) newest.current = packet.items[packet.items.length - 1].id
          again = !initial && packet.more && packet.items.length > 0
        } while (again && !document.hidden)
      } catch (failure) {
        if (!controller.signal.aborted) {
          const err = failure as Error; setError(err); authError(err)
          if (err instanceof ApiError && [401, 403, 404].includes(err.status)) { setItems([]); setReply(null); setInfo(null) }
        }
      } finally { polling.current = false }
    }
    pollNow.current = poll
    const wake = () => { setVisible(!document.hidden); if (!document.hidden) void poll() }
    const timer = window.setInterval(() => { if (!document.hidden) { setTick(Date.now()); void poll() } }, 5000)
    const clock = window.setInterval(() => { if (!document.hidden) setTick(Date.now()) }, 1000)
    document.addEventListener('visibilitychange', wake); window.addEventListener('online', wake); window.addEventListener('focus', wake)
    void poll()
    return () => {
      mounted.current = false; controller.abort(); window.clearInterval(timer); window.clearInterval(clock)
      document.removeEventListener('visibilitychange', wake); window.removeEventListener('online', wake); window.removeEventListener('focus', wake)
    }
  }, [])
  useEffect(() => {
    const observer = new IntersectionObserver(entries => setInView(entries.some(entry => entry.isIntersecting)))
    if (list.current) observer.observe(list.current)
    return () => observer.disconnect()
  }, [])
  useLayoutEffect(() => {
    const element = list.current
    if (!element) return
    if (restore.current) { element.scrollTop = restore.current.top + element.scrollHeight - restore.current.height; restore.current = null }
    else if (follow.current) element.scrollTop = element.scrollHeight
  }, [items])
  async function refreshCounts() {
    await Promise.all([client.invalidateQueries({ queryKey: [...chatKey, 'summary'] }), client.invalidateQueries({ queryKey: [...chatKey, 'contacts'] })])
  }
  useEffect(() => {
    if (channel !== 'direct' || !visible || !inView || !ready || !items.length || reading.current || denied || Date.now() < readRetryAt.current) return
    const viewport = list.current?.getBoundingClientRect()
    if (!viewport) return
    const unread = new Set(items.filter(item => item.unread).map(item => item.id))
    const ids = Array.from(list.current!.querySelectorAll<HTMLElement>('[data-chat-id]')).filter(element => {
      const rect = element.getBoundingClientRect()
      return unread.has(Number(element.dataset.chatId)) && rect.bottom > Math.max(0, viewport.top) && rect.top < Math.min(window.innerHeight, viewport.bottom)
    }).map(element => Number(element.dataset.chatId)).slice(0, 50)
    if (!ids.length) return
    const through = Math.max(...ids)
    reading.current = true
    void request('/nc/api/chat/read', { method: 'POST', signal: lifetime.current.signal, body: JSON.stringify({ channel, target, through, ids }) })
      .then(() => { if (mounted.current) { setItems(previous => previous.map(item => ids.includes(item.id) ? { ...item, unread: false } : item)); void refreshCounts() } })
      .catch(failure => { if (mounted.current) { readRetryAt.current = Date.now() + 5000; setError(failure as Error) } })
      .finally(() => { reading.current = false })
  }, [items, atBottom, visible, inView, ready, denied, tick])
  async function more() {
    if (loadingOlder || !first.current) return
    setLoadingOlder(true)
    try {
      const params = new URLSearchParams(base); params.set('before', String(first.current))
      const packet = await chatRead<ChatHistory>('history?' + params, lifetime.current.signal)
      if (!mounted.current) return
      const element = list.current
      if (element) restore.current = { height: element.scrollHeight, top: element.scrollTop }
      first.current = packet.items[0]?.id ?? first.current
      setItems(previous => mergeMessages(previous, packet.items)); setOlder(packet.more)
    } catch (failure) { if (mounted.current) { showToast((failure as Error).message, 'error'); authError(failure as Error) } }
    finally { if (mounted.current) setLoadingOlder(false) }
  }
  async function send() {
    if (pendingSend.current || activeSends > 0 || !draft.trim() || count > limit || !navigator.onLine || cooldown > 0 || denied || !info?.context.canSend) return
    const text = draftRef.current, quote = reply
    pendingSend.current = true; setSending(true)
    try {
      const result = await dispatch.mutateAsync({ channel, target, text, replyId: quote?.id ?? null })
      if (draftRef.current === text) {
        try { if (sessionStorage.getItem(storageKey) === text) sessionStorage.removeItem(storageKey) } catch { /* 不影响发送结果。 */ }
        if (mounted.current) updateDraft('')
      }
      if (mounted.current) {
        follow.current = true; setAtBottom(true); setItems(previous => mergeMessages(previous, [result.data]))
        setReply(previous => previous?.id === quote?.id ? null : previous); setUnknown(false)
        if (channel === 'public') { infoReceived.current = Date.now(); setInfo(previous => previous ? { ...previous, serverTime: result.data.time ?? previous.serverTime, nextSendAt: (result.data.time ?? previous.serverTime) + 3 } : previous) }
        showToast(t('chatSent')); void pollNow.current()
      }
      void refreshCounts()
    } catch (failure) {
      if (mounted.current) {
        const err = failure as Error
        const uncertain = err instanceof ApiError && (err.status === 0 || err.status >= 500)
        setUnknown(uncertain); showToast(uncertain ? t('chatCheckResult') : err.message, 'error', err instanceof ApiError && err.status === 419)
        authError(err); void pollNow.current()
      }
    } finally { pendingSend.current = false; if (mounted.current) setSending(false) }
  }
  const day = (value: number | null) => value === null ? '' : new Date(value * 1000).toLocaleDateString(boot.locale)
  return <div className={s.chatThread}>
    <div className={s.sectionTitle}><h2>{info?.context.name ?? t('chat')}</h2><span>{info && onlineLabel(info.context.online)}</span>{channel === 'direct' && info && !isBuddy && <BuddyLink id={target} />}<button onClick={() => { void pollNow.current(); void refreshCounts() }}>{t('refresh')}</button></div>
    {error && <p className={s.error}>{error.message}{error instanceof ApiError && error.status === 419 && <button onClick={() => location.reload()}>{t('reload')}</button>}</p>}
    {!navigator.onLine && <p className={s.warning}>{t('networkError')}</p>}
    <div className={s.chatLog} ref={list} role="log" aria-label={t('chatHistory')} aria-live="off" onScroll={() => { const el = list.current!; follow.current = el.scrollHeight - el.scrollTop - el.clientHeight < 32; setAtBottom(follow.current); setTick(Date.now()) }}>
      {older && <button className={s.chatLoadMore} disabled={loadingOlder} onClick={() => void more()}><PendingLabel pending={loadingOlder} label="chatOlder" busyLabel="loading" /></button>}
      {!ready && !error && <Loading rows={3} />}
      {ready && !items.length && !denied && <Empty>{t('chatEmpty')}</Empty>}
      {!denied && items.map((item, index) => <div key={item.id}>
        {(index === 0 || day(item.time) !== day(items[index - 1].time)) && <div className={s.chatDate}>{day(item.time)}</div>}
        <article data-chat-id={item.id} className={[s.chatMessage, item.own ? s.chatOwn : '', item.system ? s.chatSystem : ''].join(' ')}>
          <header><strong>{item.senderId && !item.own ? <button className={s.quiet} onClick={() => select('direct', item.senderId!)}>{item.sender}</button> : item.sender}</strong><time>{time(item.time)}</time>
            {channel !== 'public' && <button className={s.quiet} onClick={() => setReply(item)}>{t('chatReply')}</button>}</header>
          {item.reply && <blockquote><strong>{item.reply.sender}</strong><div>{item.reply.text}</div></blockquote>}
          {item.replyUnavailable && <blockquote>{t('chatReplyUnavailable')}</blockquote>}
          <div className={s.chatText}>{item.text}</div>
        </article>
      </div>)}
    </div>
    {!atBottom && <button className={s.chatLoadMore} onClick={() => { follow.current = true; setAtBottom(true); if (list.current) list.current.scrollTop = list.current.scrollHeight }}>{t('chatNewMessages')} ↓</button>}
    {reply && <div className={s.chatReplyDraft}><span>{t('chatReply')} {reply.sender} · {reply.text}</span><button onClick={() => setReply(null)} aria-label={t('cancel')}>×</button></div>}
    {unknown && <p className={s.warning}>{t('chatCheckResult')}</p>}
    {info && !info.context.canSend && <p className={s.warning}>{t('chatIgnored')}</p>}
    <textarea className={s.chatInput} aria-label={t('chatInput')} placeholder={t('chatInput')} rows={3} value={draft} onChange={e => updateDraft(e.target.value)}
      onKeyDown={e => { if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing && e.nativeEvent.keyCode !== 229) { e.preventDefault(); void send() } }} />
    <div className={s.chatSendRow}><span className={count > limit ? s.error : s.muted}>{count} / {limit}</span><button disabled={sending || activeSends > 0 || denied || !ready || !info?.context.canSend || !draft.trim() || count > limit || cooldown > 0 || !navigator.onLine} onClick={() => void send()}>{t(sending ? 'chatSending' : 'chatSend')}{cooldown > 0 && ' · ' + cooldown + 's'}</button></div>
    {toast}
  </div>
}
