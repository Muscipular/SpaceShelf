import { useContext, useEffect, useRef, useState } from 'react'
import { MoveDeadline } from './PlanetManagement'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, t } from './api'
import { useToast } from './components'
import type { FleetConfig, FleetPreview } from './fleet-state'
import { clearPending, fleetPost, fleetRead, readPending, templateSelection, useTemplates, writePending } from './fleet-templates'
import s from './app.module.css'

interface Pending { planet_id: number; token: string; name: string; galaxy: number; system: number }
const prefix = ['nc', boot.user?.id, boot.locale, 'quick-expedition']

export default function QuickExpedition({ planet, galaxy, system, now, disabled }: { planet: number; galaxy: number; system: number; now: number; disabled: boolean }) {
  const client = useQueryClient()
  const moveAt = useContext(MoveDeadline)
  const templates = useTemplates(planet)
  const config = useQuery({ queryKey: ['nc', boot.user!.id, 'fleet', boot.locale, planet, 'dispatch'], queryFn: ({ signal }) => fleetRead<FleetConfig>('dispatch?planet_id=' + planet, signal), refetchInterval: () => document.hidden ? false : 30000 })
  const [selected, setSelected] = useState<number | null>(null)
  const [attempt, setAttempt] = useState(() => crypto.randomUUID())
  const [pending, setPending] = useState<Pending | null>(() => readPending<Pending>('quick-expedition'))
  const [receiptState, setReceiptState] = useState('')
  const sending = useRef(false)
  const checking = useRef(false)
  const [refreshingPreview, setRefreshingPreview] = useState(false)
  const mounted = useRef(true)
  useEffect(() => { mounted.current = true; return () => { mounted.current = false } }, [])
  const { toast, showToast, clearToast } = useToast()
  const template = templates.data?.templates.find(item => item.id === selected)
  const context = useRef('')
  context.current = [planet, galaxy, system, template?.id, template?.version].join(':')
  const selection = template && templates.data ? templateSelection(template, templates.data.ships) : null
  const shortage = Object.entries(selection?.ships ?? {}).flatMap(([id, amount]) => {
    const ship = config.data?.ships.find(ship => ship.id === Number(id))
    return config.data && amount > (ship?.amount ?? 0) ? [(ship?.title ?? '#' + id) + ' · ' + t('resourceMissing') + ' ' + n(amount - (ship?.amount ?? 0))] : []
  })
  const reason = !config.data ? '' : !config.data.hasAdmiral ? t('admiralRequired') : config.data.vacation ? t('vacation')
    : config.data.slots.fleet.used >= config.data.slots.fleet.max || config.data.slots.expedition.used >= config.data.slots.expedition.max ? t('fleetSlotsFull') : ''
  const fresh = !!config.data && Date.now() - config.dataUpdatedAt < 60000 && Date.now() - templates.dataUpdatedAt < 60000
  const available = fresh && !!template && !!selection && !selection.errors.length && !shortage.length && !reason && !!config.data && !templates.isError && !config.isError
  const preview = useQuery({
    queryKey: [...prefix, planet, galaxy, system, template?.id, template?.version, config.dataUpdatedAt, attempt],
    queryFn: ({ signal }) => fleetPost<FleetPreview>('quick-expedition/preview', { planet_id: planet, galaxy, system, template_id: template!.id, version: template!.version }, signal),
    enabled: available && !pending, retry: false, staleTime: 60000, refetchOnWindowFocus: false, refetchOnReconnect: false,
  })
  async function changed() {
    await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    if ('BroadcastChannel' in window) { const channel = new BroadcastChannel('spaceshelf-nc'); channel.postMessage({ user: boot.user!.id, changed: true }); channel.close() }
  }
  async function completed() {
    clearPending('quick-expedition'); setPending(null); setReceiptState(''); setAttempt(crypto.randomUUID())
    showToast(t('fleetSent')); await changed()
  }
  const send = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (operation: Pending) => fleetPost<{ id: number }>('quick-expedition/send', { planet_id: operation.planet_id, token: operation.token }),
    onSuccess: completed,
    onError: async error => {
      const unknown = error instanceof ApiError && (error.status === 0 || error.status >= 500 || error.message === t('fleetCheckResult'))
      if (!unknown) { clearPending('quick-expedition'); setPending(null); setAttempt(crypto.randomUUID()) }
      showToast(unknown ? t('fleetCheckResult') : error.message, 'error'); await changed()
    },
    onSettled: () => { sending.current = false },
  })
  const receipt = useMutation({
    mutationFn: (operation: Pending) => fleetPost<{ state: string }>('quick-expedition/receipt', { planet_id: operation.planet_id, token: operation.token }),
    onSuccess: async (result, operation) => {
      setReceiptState(result.state)
      if (result.state === 'done') await completed()
      else if (result.state === 'expired') { clearPending('quick-expedition'); setPending(null); setAttempt(crypto.randomUUID()); showToast(t('changed'), 'error') }
      else showToast(result.state === 'absent' && operation.planet_id === planet && operation.galaxy === galaxy && operation.system === system ? t('quickRetry') : t('fleetCheckResult') + ' · ' + operation.name + ' [' + operation.galaxy + ':' + operation.system + ':16]', 'error')
    },
    onError: error => showToast(error.message, 'error'),
  })
  function submit(operation: Pending) {
    if (sending.current) return
    try { writePending('quick-expedition', operation) } catch { showToast(t('failed'), 'error'); return }
    sending.current = true; setPending(operation); setReceiptState(''); send.mutate(operation)
  }
  const busy = disabled || send.isPending || receipt.isPending || refreshingPreview
  const readError = templates.error ?? config.error ?? preview.error
  const errorMessage = readError?.message
  useEffect(() => { if (errorMessage) showToast(errorMessage, 'error') }, [errorMessage, showToast])
  async function quickSend() {
    if (busy || sending.current || checking.current) return
    if (pending) {
      if (receiptState === 'absent' && pending.planet_id === planet && pending.galaxy === galaxy && pending.system === system) submit(pending)
      else receipt.mutate(pending)
      return
    }
    if (readError) {
      showToast(readError.message, 'error')
      if (templates.isError) void templates.refetch()
      if (config.isError) void config.refetch()
      if (preview.isError && available) void preview.refetch()
      return
    }
    if (!template) { showToast(t(templates.data?.templates.length ? 'templateChoose' : 'templateEmpty'), 'error'); return }
    const problem = reason || selection?.errors.join(' · ') || shortage.join(' · ')
    if (problem) { showToast(problem, 'error'); return }
    if (!fresh) { showToast(t('stale'), 'error'); void templates.refetch(); void config.refetch(); return }
    let quote = preview.data
    if (!quote || quote.expiresAt <= now) {
      const signature = context.current
      checking.current = true; setRefreshingPreview(true)
      try {
        const result = await preview.refetch()
        if (!mounted.current || context.current !== signature) return
        if (result.error || !result.data) { showToast(result.error?.message ?? t('failed'), 'error'); return }
        quote = result.data
      } finally { checking.current = false; if (mounted.current) setRefreshingPreview(false) }
    }
    if (moveAt && now + quote.duration * 2 + 3600 >= moveAt && !window.confirm(boot.planetLabels.planet_move_warning)) return
    submit({ planet_id: planet, token: quote.token, name: template.name, galaxy, system })
  }
  return <div className={s.quickExpedition}>
    <select aria-label={t('fleetTemplate')} value={pending ? 'pending' : selected ?? ''} disabled={busy || !!pending || templates.isPending}
      onChange={event => { setSelected(event.target.value ? Number(event.target.value) : null); clearToast() }}>
      <option value="">{t('fleetTemplate')}</option>
      {pending && <option value="pending">{pending.name}</option>}
      {templates.data?.templates.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
    </select>
    <button type="button" disabled={busy || !pending && (templates.isPending || config.isPending || preview.isFetching)} aria-busy={send.isPending || receipt.isPending || preview.isFetching} onClick={quickSend}>{t('quickExpedition')}</button>
    {toast}
  </div>
}
