import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { endpoint, refresh, type Access } from './alliance-state'
import { ApiError, boot, duration, request, t } from './api'
import { Modal, useToast } from './components'
import s from './app.module.css'

type Result = { sent: number; results: { position: number; type: number; success: boolean; message?: string }[]; content_html?: string }
interface Props { access: Access; planet: number; galaxy: number; system: number; now: number; disabled: boolean }

// 原版扫描回执只含表格。只取文本、坐标和到达时间，不挂载服务端 HTML。
function movements(html: string) {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  return Array.from(doc.querySelectorAll('tr[data-arrival]'), row => ({
    arrival: Number(row.getAttribute('data-arrival')),
    cells: Array.from(row.querySelectorAll('td')).slice(1).map(cell => cell.textContent?.trim() ?? ''),
  }))
}

export default function AllianceSystem({ access, planet, galaxy, system, disabled, now }: Props) {
  const client = useQueryClient()
  const { toast, showToast } = useToast()
  const [confirm, setConfirm] = useState(false)
  const [result, setResult] = useState<Result | null>(null)
  const submitting = useRef(false)
  const spy = access.system === 'espionage'
  const a = access.text
  const operation = useMutation({
    mutationKey: ['nc-write', boot.user!.id, 'alliance-system'],
    mutationFn: () => request<{ data: Result }>(endpoint + '/system', { method: 'POST',
      body: JSON.stringify({ planet_id: planet, galaxy, system, action: access.system, request_id: crypto.randomUUID() }) }),
    onSuccess: ({ data }) => {
      setResult(data)
      showToast(spy ? a.sent.replace(':count', String(data.sent)) : access.label)
    },
    onError: err => showToast(err instanceof ApiError && !err.status && spy ? t('fleetCheckResult') : err.message, 'error'),
    onSettled: async () => { submitting.current = false; setConfirm(false); await refresh(client) },
  })
  const title = access.label + ' [' + galaxy + ':' + system + ']'
  const rows = result?.content_html ? movements(result.content_html) : []
  return <>
    <button type="button" disabled={disabled || operation.isPending} onClick={() => setConfirm(true)}>{access.label}</button>
    {confirm && !result && <Modal title={title} busy={operation.isPending} onClose={() => setConfirm(false)}>
      <p>{a[spy ? 'confirm_spy' : 'confirm_scan']}</p>
      <div className={s.buttonRow}>
        <button type="button" disabled={operation.isPending} onClick={() => setConfirm(false)}>{t('cancel')}</button>
        <button type="button" disabled={disabled || operation.isPending} onClick={() => {
          if (submitting.current) return
          submitting.current = true
          operation.mutate()
        }}>{t('confirm')}</button>
      </div>
    </Modal>}
    {result && <Modal title={title} notification={toast} onClose={() => setResult(null)} className={s.messageModal}>
      {spy ? <>
        <strong>{a.sent.replace(':count', String(result.sent))}</strong>
        {result.results.map(row => <p key={row.position + '-' + row.type}>
          [{galaxy}:{system}:{row.position}] {t(row.type === 3 ? 'moon' : 'planet')} · {row.success ? a.success : row.message || a.skipped}
        </p>)}
      </> : !rows.length ? <p>{a.no_movements}</p> : <div className={s.allyScroll}><table>
        <thead><tr>{['remaining','mission','origin','destination','ships'].map(k => <th key={k}>{a[k]}</th>)}</tr></thead>
        <tbody>{rows.map((row, i) => <tr key={i}><td>{duration(row.arrival - now)}</td>{row.cells.map((cell, j) => {
          const coord = cell.match(/\[(\d+):(\d+):\d+\]/)
          return <td key={j}>{coord ? <Link onClick={() => setResult(null)} to={'/galaxy?planet=' + planet + '&galaxy=' + coord[1] + '&system=' + coord[2]}>{cell}</Link> : cell}</td>
        })}</tr>)}</tbody>
      </table></div>}
    </Modal>}
    {!result && toast}
  </>
}
