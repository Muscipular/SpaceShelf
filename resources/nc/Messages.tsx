import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, request, t } from './api'
import { Empty, Modal, useToast, Loading } from './components'
import { messageKey, messageRead, useMessageMetadata, type MessageDetail, type MessageList } from './message-state'
import MessageReport, { MessageBody, MessageBrief, restoreMessagePosition, SimulatorLink } from './MessageReport'
import s from './app.module.css'

export function MessageBadge() {
  const query = useMessageMetadata()
  return query.data?.unread ? <b className={s.messageBadge} aria-label={t('messageUnread') + ' ' + n(query.data.unread)}>{n(query.data.unread)}</b> : null
}
const clock = (time: number | null) => time === null ? '—' : new Date(time * 1000).toLocaleString(boot.locale)
interface Change { action: 'read' | 'unread' | 'delete'; ids: number[]; automatic?: boolean }

export default function Messages({ planet, disabled }: { planet: number; disabled: boolean }) {
  const [params, setParams] = useSearchParams()
  const client = useQueryClient()
  const metadata = useMessageMetadata()
  const category = params.get('category') ?? 'all', sub = params.get('sub') ?? '', unread = params.get('unread') === '1'
  const page = params.get('mpage') ?? '1'
  const filter = new URLSearchParams({ category, sub, unread: unread ? '1' : '0', page }).toString()
  const requestedMessage = params.get('message')
  const messageId = requestedMessage === null ? null : Number(requestedMessage)
  const validMessage = messageId !== null && Number.isSafeInteger(messageId) && messageId > 0
  const [selected, setSelected] = useState<number[]>([])
  const [confirmation, setConfirmation] = useState<{ ids: number[]; subject?: string } | null>(null)
  const readGuard = useRef<{ id: number | null; handled: boolean }>({ id: null, handled: false })
  if (readGuard.current.id !== messageId) readGuard.current = { id: messageId, handled: false }
  const submitting = useRef(false)
  const { toast, showToast } = useToast()
  const query = useQuery({ queryKey: [...messageKey, 'list', filter], queryFn: ({ signal }) => messageRead<MessageList>('?' + filter, signal), refetchInterval: () => document.hidden ? false : 30000 })
  const detail = useQuery({ queryKey: [...messageKey, 'detail', messageId, filter], queryFn: ({ signal }) => messageRead<MessageDetail>('/' + messageId + '?' + filter, signal), enabled: validMessage, retry: false })
  function update(patch: Record<string, string | null>) {
    setParams(previous => { const next = new URLSearchParams(previous); for (const [key, value] of Object.entries(patch)) { if (value === null) next.delete(key); else next.set(key, value) } return next })
  }
  function close() { update({ message: null }) }
  async function changed() {
    await client.invalidateQueries({ queryKey: messageKey })
    if ('BroadcastChannel' in window) { const channel = new BroadcastChannel('spaceshelf-nc'); channel.postMessage({ user: boot.user!.id, changed: true }); channel.close() }
  }
  const mutation = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (change: Change) => request('/nc/api/messages/actions', { method: 'POST', body: JSON.stringify({ action: change.action, ids: change.ids }) }),
    onSuccess: async (_, change) => {
      if (!change.automatic) setSelected([])
      setConfirmation(null)
      if (change.action === 'delete' && messageId && change.ids.includes(messageId)) {
        close(); await client.cancelQueries({ queryKey: [...messageKey, 'detail', messageId] }); client.removeQueries({ queryKey: [...messageKey, 'detail', messageId] })
      }
      if (!change.automatic) showToast(t(change.action === 'delete' ? 'messageDeleted' : change.action === 'read' ? 'messageMarkedRead' : 'messageMarkedUnread'))
      await changed()
    },
    onError: async error => {
      showToast(error instanceof ApiError && (error.status === 0 || error.status >= 500) ? t('messageCheckResult') : error.message, 'error')
      await changed()
    },
    onSettled: () => { submitting.current = false },
  })
  function act(change: Change) {
    if (submitting.current || disabled || !change.ids.length) return
    if (messageId && change.ids.includes(messageId)) readGuard.current.handled = true
    submitting.current = true; mutation.mutate(change)
  }
  useEffect(() => { setSelected([]) }, [filter])
  useEffect(() => { if (query.data) setSelected(previous => previous.filter(id => query.data!.items.some(item => item.id === id))) }, [query.data])
  useEffect(() => {
    if (!disabled && !mutation.isPending && detail.isSuccess && detail.data?.id === messageId && detail.data.unread && !readGuard.current.handled) act({ action: 'read', ids: [messageId!], automatic: true })
  }, [messageId, detail.data, detail.isSuccess, disabled, mutation.isPending])
  const busy = disabled || mutation.isPending
  const list = query.data
  useEffect(() => { if (list) restoreMessagePosition() }, [list])
  const allSelected = !!list?.items.length && list.items.every(item => selected.includes(item.id))
  const currentCategory = metadata.data?.categories.find(item => item.key === category)
  const inaccessible = detail.error instanceof ApiError && [401, 403, 404].includes(detail.error.status)
  const current = !inaccessible && detail.data?.id === messageId ? detail.data : undefined
  const detailError = detail.error
  const accessError = query.error ?? detailError ?? metadata.error
  useEffect(() => { if (accessError instanceof ApiError && accessError.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search)) }, [accessError])
  return <>
    <section className={s.panel}>
      {metadata.isPending ? <Loading variant="toolbar" rows={category === 'all' ? 1 : 2} /> :
        <div className={s.messageCategories} role="group" aria-label={t('messageCategories')}>
        <button type="button" className={category === 'all' ? s.selectedTab : ''} onClick={() => update({ category: null, sub: null, mpage: null, message: null })}>{t('allObjects')} {metadata.data && <span>{n(metadata.data.unread)}</span>}</button>
        {metadata.data?.categories.map(item => <button type="button" key={item.key} className={category === item.key ? s.selectedTab : ''} onClick={() => update({ category: item.key, sub: null, mpage: null, message: null })}>{item.title}<span>{item.unread > 0 ? n(item.unread) : ''}</span></button>)}
        </div>}
      {(currentCategory?.subcategories.length ?? 0) > 1 && <div className={s.messageCategories} role="group" aria-label={t('messageSubcategories')}>
        <button type="button" className={!sub ? s.selectedTab : ''} onClick={() => update({ sub: null, mpage: null, message: null })}>{t('allObjects')}</button>
        {currentCategory!.subcategories.map(item => <button type="button" className={sub === item.key ? s.selectedTab : ''} key={item.key} onClick={() => update({ sub: item.key, mpage: null, message: null })}>{item.title}<span>{item.unread > 0 ? n(item.unread) : ''}</span></button>)}
      </div>}
      <div className={s.messageToolbar}>
        <label className={s.check}><input type="checkbox" checked={unread} onChange={event => update({ unread: event.target.checked ? '1' : null, mpage: null, message: null })} />{t('messageOnlyUnread')}</label>
        <button type="button" disabled={query.isFetching || metadata.isFetching} onClick={() => { void query.refetch(); void metadata.refetch() }}>{t('refresh')}</button>
        <button type="button" disabled={busy || !selected.length} onClick={() => act({ action: 'read', ids: [...selected] })}>{t('messageMarkRead')}</button>
        <button type="button" disabled={busy || !selected.length} onClick={() => act({ action: 'unread', ids: [...selected] })}>{t('messageMarkUnread')}</button>
        <button type="button" disabled={busy || !selected.length} onClick={() => setConfirmation({ ids: [...selected] })}>{t('messageDeleteSelected')} {selected.length > 0 && n(selected.length)}</button>
      </div>
      {(query.error || metadata.error) && <p className={s.error} role="alert">{(query.error ?? metadata.error)?.message}</p>}
      {query.isPending && <Loading />}
      {list && <>
        {!!list.items.length && <label className={s.check}><input type="checkbox" checked={allSelected} disabled={busy} onChange={event => setSelected(event.target.checked ? list.items.map(item => item.id) : [])} />{t('messageSelectPage')}</label>}
        {!list.items.length && <Empty>{t('messageEmpty')}</Empty>}
        <div>{list.items.map(item => <article className={s.messageItem} key={item.id}>
          <div className={s.messageRow}>
          <input type="checkbox" aria-label={t('messageSelect') + ' ' + item.subject} checked={selected.includes(item.id)} disabled={busy} onChange={event => setSelected(previous => event.target.checked ? [...previous, item.id] : previous.filter(id => id !== item.id))} />
          <button type="button" className={s.messageOpen} onClick={() => update({ message: String(item.id) })}>
            <span className={s.messageSubject}><span className={s.messageUnreadDot} aria-label={item.unread ? t('messageUnread') : undefined}>{item.unread && '●'}</span><strong>{item.subject}</strong></span>
            <span className={s.messageSender}>{item.from}</span><time className={s.messageDate}>{clock(item.createdAt)}</time>
          </button>
          <button type="button" className={s.quiet} disabled={busy} aria-label={t('messageDelete') + ' ' + item.subject} onClick={() => setConfirmation({ ids: [item.id], subject: item.subject })}>{t('messageDelete')}</button>
          </div>
          {item.brief && <MessageBrief brief={item.brief} planet={planet} />}
          {!!item.brief?.groups.length && <div className={s.messageBriefActions}><button type="button" onClick={() => update({ message: String(item.id) })}>{t('messageReport')} ›</button>{item.brief.canSimulate && <SimulatorLink planet={planet} message={item.id} />}</div>}
        </article>)}</div>
        <div className={s.messagePager}><button type="button" disabled={list.page <= 1 || query.isFetching} onClick={() => update({ mpage: String(list.page - 1) })}>‹ {t('messagePreviousPage')}</button><span>{list.page} / {list.pages} · {t('messageTotal')} {n(list.total)}</span><button type="button" disabled={list.page >= list.pages || query.isFetching} onClick={() => update({ mpage: String(list.page + 1) })}>{t('messageNextPage')} ›</button></div>
      </>}
    </section>
    {messageId !== null && !confirmation && <Modal title={current?.subject ?? t('messages')} onClose={close} busy={mutation.isPending} notification={toast} className={s.messageModal}>
      {!validMessage && <p className={s.error}>{t('notFound')}</p>}
      {validMessage && detail.isPending && <Loading variant="table" rows={6} />}
      {detailError && <p className={s.error} role="alert">{detailError.message}</p>}
      {current && <>
        <div className={s.messageToolbar}><span>{current.from} · {clock(current.createdAt)}</span><button disabled={busy || !current.previousId} onClick={() => update({ message: String(current.previousId) })}>‹ {t('messagePrevious')}</button><button disabled={busy || !current.nextId} onClick={() => update({ message: String(current.nextId) })}>{t('messageNext')} ›</button></div>
        {current.allianceTab && <Link to={'/alliance?planet=' + planet + '&tab=' + current.allianceTab}>{t('alliance')} →</Link>}
        {current.incomplete && <p className={s.warning}>{t('messageIncomplete')}</p>}
        {!!current.body.length && <div className={s.messageBody}><MessageBody nodes={current.body} planet={planet} /></div>}
        {current.report && <MessageReport key={current.id} message={current.id} report={current.report} planet={planet} disabled={busy} />}
        <div className={s.messageToolbar}><button disabled={busy} onClick={() => act({ action: current.unread ? 'read' : 'unread', ids: [current.id] })}>{t(current.unread ? 'messageMarkRead' : 'messageMarkUnread')}</button><button disabled={busy} onClick={() => setConfirmation({ ids: [current.id], subject: current.subject })}>{t('messageDelete')}</button></div>
      </>}
    </Modal>}
    {confirmation && <Modal title={t('messageDeleteConfirm')} onClose={() => setConfirmation(null)} busy={mutation.isPending} notification={toast}>
      <p>{confirmation.subject ?? t('messageSelectedCount') + ' ' + n(confirmation.ids.length)}</p>
      <div className={s.buttonRow}><button disabled={mutation.isPending} onClick={() => setConfirmation(null)}>{t('cancel')}</button><button className={s.danger} disabled={busy} onClick={() => act({ action: 'delete', ids: confirmation.ids })}>{t('confirm')}</button></div>
    </Modal>}
    {messageId === null && !confirmation && toast}
  </>
}
