import { useCallback, useEffect, useRef, useState } from 'react'
import { useSearchParams } from 'react-router'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, t } from './api'
import { Modal, useToast, Loading } from './components'
import { clearPending, readPending, writePending } from './fleet-templates'
import { clearDraft, merchantTabs, merchantRead, merchantPost, number, receiptVersion, type MerchantData, type MerchantTab, type Operation, type PanelProps, type Quote } from './merchant-state'
import { Market, Scrap } from './MerchantMarket'
import { Auction, ImportExport } from './MerchantAuction'
import Inventory from './MerchantInventory'
import s from './app.module.css'

export default function Merchant({ planet, onBusy }: { planet: number; onBusy: (value: boolean) => void }) {
  const [params, setParams] = useSearchParams()
  const tab: MerchantTab = merchantTabs.includes(params.get('tab') as MerchantTab) ? params.get('tab') as MerchantTab : 'market'
  const [history, setHistory] = useState(3)
  const [sourceIds, setSourceIds] = useState<number[]>([])
  const selectSource = useCallback((id: number) => setSourceIds(previous => previous.includes(id) ? previous : [...previous, id].sort((a, b) => a - b)), [])
  const client = useQueryClient()
  const query = useQuery({
    queryKey: ['nc', boot.user!.id, boot.locale, 'merchant', tab, planet, history, sourceIds],
    queryFn: ({ signal }) => {
      const search = new URLSearchParams({ tab, planet_id: String(Math.max(0, planet || 0)), history_limit: String(history) })
      sourceIds.forEach(id => search.append('source_ids[]', String(id)))
      return merchantRead<MerchantData>('state?' + search, signal).then(result => { boot.csrf = result.csrf; return { ...result, receivedAt: Date.now() } })
    },
    placeholderData: (previous, prior) => prior?.queryKey[4] === tab && prior?.queryKey[5] === planet ? previous : undefined,
    refetchInterval: () => document.hidden ? false : tab === 'auction' ? 5000 : 30000,
    retry: (count, error) => !(error instanceof ApiError && error.status >= 400) && count < 1,
  })
  const data = query.data
  const [tick, setTick] = useState(Date.now())
  const [visible, setVisible] = useState(!document.hidden)
  const [serial, setSerial] = useState(0)
  const [confirmation, setConfirmation] = useState<Operation | null>(null)
  const [pending, setPending] = useState<Operation | null>(() => readPending<Operation>('merchant-operation'))
  const [absent, setAbsent] = useState(false)
  const sending = useRef(false)
  const { toast, showToast } = useToast()
  const context = tab === 'auction' ? 'auction:' + (data?.auction?.round?.id ?? 0)
    : tab === 'import' ? 'import:' + (data?.import?.day ?? '') : tab === 'inventory' ? 'inventory' : tab + ':' + planet
  const version = data ? receiptVersion(data, tab, planet) : ''
  const periods = useRef<Record<string, string>>({})
  useEffect(() => {
    if (!data || !['auction', 'import'].includes(tab)) return
    const previous = periods.current[tab]
    if (previous && previous !== context) clearDraft(previous)
    periods.current[tab] = context
  }, [data, tab, context])
  const latest = useRef({ context, version }); latest.current = { context, version }
  const now = data ? data.now + Math.max(0, tick - (data.receivedAt ?? query.dataUpdatedAt)) / 1000 : tick / 1000
  useEffect(() => {
    const timer = window.setInterval(() => setTick(Date.now()), 1000)
    const visibility = () => { setVisible(!document.hidden); if (!document.hidden) void query.refetch() }
    document.addEventListener('visibilitychange', visibility)
    return () => { clearInterval(timer); document.removeEventListener('visibilitychange', visibility) }
  }, [tab, planet])
  useEffect(() => {
    if (!query.error) return
    showToast(query.error.message, 'error')
    if (query.error instanceof ApiError && query.error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [query.error, showToast])
  async function changed() {
    await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    if ('BroadcastChannel' in window) { const channel = new BroadcastChannel('spaceshelf-nc'); channel.postMessage({ user: boot.user!.id, changed: true }); channel.close() }
  }
  async function complete(operation: Operation, message?: string | null) {
    clearPending('merchant-operation'); setPending(null); setAbsent(false); setConfirmation(null)
    if (operation.draft) clearDraft(operation.draft)
    setSerial(value => value + 1); showToast(message || t('merchantDone')); await changed()
  }
  const send = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (operation: Operation) => merchantPost(operation.endpoint, operation.body),
    onSuccess: (result, operation) => complete(operation, result.message),
    onError: async error => {
      const unknown = error instanceof ApiError && (error.status === 0 || error.status >= 500)
      if (!unknown) { clearPending('merchant-operation'); setPending(null); setConfirmation(null) }
      showToast(unknown ? t('merchantUnknown') : error.message, 'error', error instanceof ApiError && error.status === 419)
      await changed()
    },
    onSettled: () => { sending.current = false },
  })
  const check = useMutation({
    mutationFn: (operation: Operation) => merchantRead<{ found: boolean }>('receipts/' + operation.kind + '/' + operation.body.request_id),
    onSuccess: async (result, operation) => { if (result.found) await complete(operation); else setAbsent(true) },
    onError: error => showToast(error.message, 'error'),
  })
  const preview = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (input: { action: string; args: Record<string, unknown> }) => merchantPost<Quote>('preview', input),
  })
  const busy = send.isPending || check.isPending || preview.isPending
  useEffect(() => { onBusy(busy || !!confirmation); return () => onBusy(false) }, [busy, confirmation, onBusy])
  const blocked = busy || !!pending || !visible || query.isError || !navigator.onLine
  function review(operation: Omit<Operation, 'context' | 'version'>) {
    if (blocked) return
    setConfirmation({ ...operation, context, version })
  }
  async function prepare(action: string, args: Record<string, unknown>, title: string, lines: string[] = [], draft?: string) {
    if (blocked) return null
    const before = latest.current
    try {
      const { data: quote } = await preview.mutateAsync({ action, args })
      if (before.context !== latest.current.context || before.version !== latest.current.version) { showToast(t('changed'), 'error'); return null }
      if (quote.token) {
        const summary = [...lines]
        if (quote.plan.cost !== undefined) summary.push(t('darkMatter') + ' −' + number(quote.plan.cost))
        if (quote.plan.replaces) summary.push(t('merchantReplaceWarning'))
        if (quote.plan.given !== undefined) summary.push(t(quote.plan.give_resource!) + ' −' + number(quote.plan.given))
        if (quote.plan.received || quote.plan.returned) Object.entries(quote.plan.received ?? quote.plan.returned!).forEach(([key, value]) => summary.push(t(key) + ' +' + number(value)))
        if (action === 'trade') summary.push(t('merchantConsumed'))
        if (action === 'scrap-trade') summary.push(t('merchantScrapWarning'))
        setConfirmation({ kind: 'market', endpoint: 'actions/' + action, body: { args, token: quote.token, request_id: crypto.randomUUID() },
          title, lines: summary, context: before.context, version: before.version, expiresAt: quote.expiresAt, draft })
      }
      return quote
    } catch (error) { showToast(error instanceof Error ? error.message : t('failed'), 'error'); return null }
  }
  function submit(operation: Operation) {
    if (sending.current) return
    try { writePending('merchant-operation', operation) } catch { showToast(t('failed'), 'error'); return }
    sending.current = true; setPending(operation); setAbsent(false); send.mutate(operation)
  }
  const expired = !!confirmation && (confirmation.context !== context || confirmation.version !== version || !!confirmation.expiresAt && confirmation.expiresAt <= now)
  const props: PanelProps | null = data ? { data, planet, now, busy: blocked, context, version, review, prepare, refresh: query.refetch, showError: message => showToast(message, 'error') } : null
  return <>
    <div className={s.tabs} role="tablist" aria-label={t('merchant')}>{merchantTabs.map(value => <button role="tab" aria-selected={tab === value} key={value} disabled={busy} className={tab === value ? s.selectedTab : ''} onClick={() => { setConfirmation(null); setParams(previous => { const next = new URLSearchParams(previous); next.set('tab', value); return next }) }}>{t('merchantTab_' + value)}</button>)}</div>
    {pending && <section className={s.panel}><strong>{t('merchantUnknown')} · {pending.title}</strong>
      {pending.lines.map((line, index) => <p className={s.small} key={index}>{line}</p>)}
      <div className={s.buttonRow}><button disabled={busy} onClick={() => check.mutate(pending)}>{t('merchantCheck')}</button>{absent && <button disabled={busy} onClick={() => submit(pending)}>{t('merchantRetryOriginal')}</button>}</div>
    </section>}
    {query.isPending && <Loading />}
    {query.error && <p className={s.error}>{query.error.message} <button onClick={() => void query.refetch()}>{t('refresh')}</button></p>}
    {data?.vacation && <p className={s.warning}>{t('vacation')}</p>}
    {props && <div className={s.merchantContent} key={context + ':' + serial}>
      {tab === 'market' && <Market {...props} />}
      {tab === 'scrap' && <Scrap {...props} />}
      {tab === 'auction' && <Auction {...props} history={history} setHistory={setHistory} selectSource={selectSource} />}
      {tab === 'import' && <ImportExport {...props} selectSource={selectSource} />}
      {tab === 'inventory' && <Inventory {...props} />}
    </div>}
    {!confirmation && toast}
    {confirmation && <Modal title={confirmation.title} onClose={() => setConfirmation(null)} busy={busy} notification={toast}>
      {confirmation.lines.map((line, index) => <p key={index}>{line}</p>)}
      {expired && <p className={s.warning}>{t('changed')}</p>}
      <div className={s.buttonRow}><button disabled={busy} onClick={() => setConfirmation(null)}>{t('back')}</button><button className={s.primary} disabled={busy || !!pending || expired || !visible || query.isError} onClick={() => submit(confirmation)}>{t('confirm')}</button></div>
    </Modal>}
  </>
}
