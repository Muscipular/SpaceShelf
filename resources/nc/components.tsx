import { useCallback, useEffect, useId, useRef, useState, type ReactNode } from 'react'
import { duration, formatNumber as n, t } from './api'
import type { Price, QueueItem, QueueKind, Action } from './types'
import { remainingUnits, nextUnitSeconds } from './state'
import s from './app.module.css'

export function useToast() {
  const [notice, setNotice] = useState<{ message: string; kind: 'success' | 'error'; reload: boolean } | null>(null)
  const clearToast = useCallback(() => setNotice(null), [])
  const showToast = useCallback((message: string, kind: 'success' | 'error' = 'success', reload = false) => {
    setNotice({ message, kind, reload })
  }, [])
  useEffect(() => {
    if (!notice) return
    const timer = window.setTimeout(clearToast, 10000)
    return () => window.clearTimeout(timer)
  }, [notice, clearToast])
  const toast = notice && <div className={`${s.toast} ${notice.kind === 'error' ? s.toastError : s.toastSuccess}`}>
    <span className={s.toastIcon} aria-hidden="true">{notice.kind === 'error' ? '!' : '✓'}</span>
    <div className={s.grow}>
      <div role={notice.kind === 'error' ? 'alert' : 'status'}>{notice.message}</div>
      {notice.reload && <button type="button" className={s.toastReload} onClick={() => location.reload()}>{t('reload')}</button>}
    </div>
    <button type="button" className={s.toastClose} aria-label={t('close')} onClick={clearToast}>×</button>
  </div>
  return { toast, showToast, clearToast }
}

export function Modal({ title, onClose, children, busy = false, notification, className }: { title: ReactNode; onClose: () => void; children: ReactNode; busy?: boolean; notification?: ReactNode; className?: string }) {
  const ref = useRef<HTMLDialogElement>(null)
  const id = useId()
  useEffect(() => {
    const dialog = ref.current!
    const previous = document.activeElement as HTMLElement | null
    dialog.showModal()
    return () => { dialog.close(); previous?.focus() }
  }, [])
  return <dialog ref={ref} className={[s.modal, className].filter(Boolean).join(' ')} aria-labelledby={id}
    onCancel={e => { e.preventDefault(); if (!busy) onClose() }}
    onClick={e => { if (e.target === e.currentTarget && !busy) onClose() }}>
    <div className={s.modalInner}>
      <header className={s.modalHeader}><h2 id={id}>{title}</h2><button className={s.iconButton} aria-label={t('close')} disabled={busy} onClick={onClose}>×</button></header>
      {children}
    </div>
    {/* 原生模态框位于顶层，通知放在框内以保持可见和可操作。 */}
    {notification}
  </dialog>
}

export function Costs({ price, factor = 1, available }: { price: Price; factor?: number; available?: Record<string, number> }) {
  return <dl className={s.costs}>{Object.entries(price).filter(([, value]) => value > 0).map(([key, value]) =>
    <div key={key}><dt>{t(key)}</dt><dd className={available && value * factor > Math.ceil(available[key] ?? 0) ? s.warning : ''}>{n(value * factor)}</dd>
      {available && value * factor > Math.ceil(available[key] ?? 0) && <small className={s.warning}>{t('resourceMissing')} {n(Math.ceil(value * factor - Math.ceil(available[key] ?? 0)))}</small>}</div>)}</dl>
}

export function PendingLabel({ pending, label, busyLabel = 'submitting' }: { pending: boolean; label: string; busyLabel?: string }) {
  // 两种状态的文案共用一个网格单元，仅读出当前状态。
  return <span className={s.pendingLabel}>
    <span aria-hidden={pending}>{t(label)}</span>
    <span aria-hidden={!pending}>{t(busyLabel)}</span>
  </span>
}

export function Loading({ rows = 5, variant = 'list' }: { rows?: number; variant?: 'list' | 'table' | 'toolbar' | 'cards' }) {
  return <div className={s.loading} data-layout={variant} role="status">
    <span className={s.srOnly}>{t('loading')}</span>
    {Array.from({ length: rows }, (_, index) => <div key={index} aria-hidden="true"><i /><i /><i /></div>)}
  </div>
}

export function Empty({ children }: { children: ReactNode }) {
  return <p className={s.empty}>{children}</p>
}

export function Queue({ kind, items, now, act, disabled }: { kind: QueueKind; items: QueueItem[]; now: number; act: (action: Action) => void; disabled: boolean }) {
  return <section className={s.panel}>
    <div className={s.sectionTitle}><h2>{t(kind + 'Queue')}</h2><span className={s.badge}>{items.length}</span></div>
    {kind === 'unit' && items.length > 0 && <p className={s.small}>{t('remainingTotal')} {n(items.reduce((sum, item) => sum + remainingUnits(item, now), 0))}</p>}
    {!items.length && <Empty>{t('queueEmpty')}</Empty>}
    {items.map(item => <div className={s.queueRow} key={item.id}>
      <div className={s.grow}>
        <strong>{item.title}</strong> <span className={s.muted}>{item.amount === null ? t('level') + ' ' + item.level : '× ' + n(remainingUnits(item, now))}</span>
        {item.downgrade && <span className={s.badge}>{t('downgrade')}</span>}
        {kind === 'research' && <small className={s.small}>{item.planetName} {item.coordinates}</small>}
        <div className={s.small}>{item.active && item.endsAt ? <time>{item.endsAt > now ? duration(item.endsAt - now) : t('fleetSettling')}</time> : t('queued')}</div>
        {kind === 'unit' && nextUnitSeconds(item, now) !== null && <div className={s.small}>{t('nextUnit')} · {duration(nextUnitSeconds(item, now)!)}</div>}
        {item.active && item.endsAt && <progress max={Math.max(item.total, 1)} value={Math.min(Math.max(item.total, 1), Math.max(0, item.total - (item.endsAt - now)))} />}
      </div>
      {(kind !== 'unit' || item.active) && <div className={s.queueActions}>
        {item.active && item.cost !== null && <button disabled={disabled} onClick={() => act({
          name: kind === 'research' ? 'halve-research' : item.halved ? 'complete-' + kind : 'halve-' + kind,
          body: { queue_id: item.id, max_cost: item.cost }, title: t(item.halved && kind !== 'research' ? 'complete' : 'accelerate'),
          detail: item.title + (kind === 'unit' ? ' × ' + n(remainingUnits(item, now)) : ''), target: item.planetName + ' ' + item.coordinates, darkMatter: item.cost!, confirm: true,
        })}>{t(item.halved && kind !== 'research' ? 'complete' : 'accelerate')}</button>}
        {kind !== 'unit' && <button className={s.quiet} disabled={disabled} onClick={() => act({
          name: 'cancel-' + kind, body: { queue_id: item.id }, title: t('cancelOrder'),
          detail: item.title + ' · ' + t('level') + ' ' + item.level, target: item.planetName + ' ' + item.coordinates, confirm: true,
        })}>{t('cancel')}</button>}
      </div>}
    </div>)}
  </section>
}
