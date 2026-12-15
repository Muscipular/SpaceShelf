import { useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, t } from './api'
import { Empty, Modal, useToast, Loading } from './components'
import { parseResourceAmount } from './fleet-state'
import { clearPending, fleetPost, readPending, templateSelection, useTemplates, writePending, type FleetTemplate, type TemplateData } from './fleet-templates'
import s from './app.module.css'

export function TemplateChoices({ planet, disabled, choose }: { planet: number; disabled: boolean; choose: (ships: Record<number, number>) => void }) {
  const query = useTemplates(planet)
  return <div className={s.templatePicker}>
    <div className={s.templateHeading}><strong>{t('standardFleets')}</strong><Link to={'/fleet/templates?planet=' + planet}>{t('templateManage')}</Link></div>
    {query.error && <p className={s.error}>{query.error.message}</p>}
    {query.isPending && <Loading rows={1} variant="toolbar" />}
    {query.data && !query.data.templates.length && <span className={s.small}>{t('templateEmpty')}</span>}
    <div className={s.templateChoices}>{query.data?.templates.map(template => {
      const value = templateSelection(template, query.data!.ships)
      return <button key={template.id} type="button" disabled={disabled || query.isError || !!value.errors.length}
        title={value.errors.join(' · ')} onClick={() => choose(value.ships)}>{template.name}</button>
    })}</div>
    {query.data?.templates.flatMap(template => templateSelection(template, query.data!.ships).errors.map((error, index) => <small className={s.warning} key={template.id + ':' + index}>{template.name} · {error}</small>))}
  </div>
}

interface Draft { id: number; version?: string; name: string; ships: Record<string, string> }
interface Operation { action: 'save' | 'delete'; payload: { planet_id: number; operation_id: string; requested_at: number; id: number; version?: string; name?: string; ships?: Record<number, number> } }

export default function FleetTemplates({ planet, disabled, changed }: { planet: number; disabled: boolean; changed: () => Promise<void> }) {
  const query = useTemplates(planet)
  const [draft, setDraft] = useState<Draft | null>(null)
  const [remove, setRemove] = useState<FleetTemplate | null>(null)
  const [pending, setPending] = useState<Operation | null>(() => readPending<Operation>('template-operation'))
  const [operationId, setOperationId] = useState(() => crypto.randomUUID())
  const sending = useRef(false)
  const { toast, showToast } = useToast()
  const mutation = useMutation({
    mutationKey: ['nc-write', boot.user!.id],
    mutationFn: (operation: Operation) => fleetPost('templates/' + operation.action, operation.payload),
    onSuccess: async (_, operation) => {
      clearPending('template-operation'); setPending(null); setDraft(null); setRemove(null)
      showToast(t(operation.action === 'save' ? 'templateSaved' : 'templateDeleted')); await changed()
    },
    onError: async error => {
      const uncertain = error instanceof ApiError && (error.status === 0 || error.status >= 500 || error.message === t('templateCheckResult') || error.message === t('fleetCheckResult'))
      if (!uncertain) { clearPending('template-operation'); setPending(null); setOperationId(crypto.randomUUID()) }
      showToast(uncertain ? t('templateCheckResult') : error.message, 'error'); await query.refetch()
    },
    onSettled: () => { sending.current = false },
  })
  function submit(operation: Operation) {
    if (sending.current) return
    try { writePending('template-operation', operation) } catch { showToast(t('failed'), 'error'); return }
    sending.current = true; setPending(operation); mutation.mutate(operation)
  }
  function edit(template?: FleetTemplate) {
    setOperationId(crypto.randomUUID())
    setDraft({ id: template?.id ?? 0, version: template?.version, name: template?.name ?? '', ships: Object.fromEntries(Object.entries(template?.ships ?? {}).map(([id, amount]) => [id, String(amount)])) })
  }
  const parsed = Object.fromEntries(Object.entries(draft?.ships ?? {}).map(([id, text]) => [id, parseResourceAmount(text)]))
  const values = Object.fromEntries(Object.entries(parsed).filter(([, amount]) => amount !== null && amount > 0)) as Record<number, number>
  const selection = query.data ? templateSelection({ id: 0, name: '', version: '', ships: values }, query.data.ships) : null
  const valid = !!draft?.name.trim() && Object.values(parsed).every(value => value !== null) && !!selection && !selection.errors.length
  const busy = disabled || mutation.isPending || !!pending
  return <>
    <section className={s.panel}>
      <div className={s.templateHeading}><strong>{t('standardFleets')} {query.data && <small>{query.data.templates.length} / {query.data.limit}</small>}</strong>
        <div className={s.buttonRow}><button disabled={busy || !query.data || query.isError || query.data.templates.length >= query.data.limit} onClick={() => edit()}>{t('templateNew')}</button><button disabled={mutation.isPending || query.isFetching} onClick={() => void query.refetch()}>{t('refresh')}</button></div>
      </div>
      {query.error && <p className={s.error}>{query.error.message}</p>}
      {query.isPending && <Loading />}
      {query.data && !query.data.templates.length && <Empty>{t('templateEmpty')}</Empty>}
      {query.data?.templates.map(template => <div className={s.templateRow} key={template.id}>
        <div className={s.grow}><strong>{template.name}</strong><TemplateSummary template={template} data={query.data!} />
          {templateSelection(template, query.data!.ships).errors.map((error, index) => <small className={s.warning} key={index}>{error}</small>)}
        </div>
        <button disabled={busy || query.isError} onClick={() => edit(template)}>{t('templateEdit')}</button>
        <button disabled={busy || query.isError} onClick={() => { setOperationId(crypto.randomUUID()); setRemove(template) }}>{t('templateDelete')}</button>
      </div>)}
    </section>
    {pending && !mutation.isPending && <div className={s.panel}><p className={s.warning}>{t('templateCheckResult')}</p><button disabled={disabled} onClick={() => submit(pending)}>{t('templateRetry')}</button></div>}
    {draft && query.data && <Modal title={t(draft.id ? 'templateEdit' : 'templateNew')} onClose={() => setDraft(null)} busy={mutation.isPending} notification={toast}>
      <label className={s.field}>{t('templateName')}<input maxLength={255} value={draft.name} disabled={busy} onChange={e => setDraft({ ...draft, name: e.target.value })} /></label>
      {[...query.data.ships.filter(ship => ship.movable), ...Object.keys(draft.ships).filter(id => !query.data!.ships.some(ship => String(ship.id) === id && ship.movable) && draft.ships[id] !== '0').map(id => ({ id, title: query.data!.ships.find(ship => String(ship.id) === id)?.title ?? '#' + id, movable: false }))].map(ship => <label className={s.templateShip} key={ship.id}>
        <span>{ship.title}{!ship.movable && <small className={s.warning}>{t('templateInvalid')}</small>}</span>
        <input type="text" inputMode="text" value={draft.ships[ship.id] ?? '0'} disabled={busy} aria-invalid={parsed[ship.id] === null}
          onChange={e => setDraft({ ...draft, ships: { ...draft.ships, [ship.id]: e.target.value } })}
          onBlur={() => { const value = parseResourceAmount(draft.ships[ship.id] ?? '0'); if (value !== null) setDraft({ ...draft, ships: { ...draft.ships, [ship.id]: String(value) } }) }} />
      </label>)}
      {!Object.values(parsed).every(value => value !== null) && <p className={s.warning}>{t('resourceAmountInvalid')}</p>}
      {!!selection?.errors.length && <p className={s.warning}>{selection.errors.join(' · ')}</p>}
      <button className={s.primary} disabled={busy || !valid} onClick={() => submit({ action: 'save', payload: { planet_id: planet, operation_id: operationId, requested_at: Math.floor(Date.now() / 1000), id: draft.id, version: draft.version, name: draft.name.trim(), ships: values } })}>{t('save')}</button>
      {pending && !mutation.isPending && <button disabled={disabled} onClick={() => submit(pending)}>{t('templateRetry')}</button>}
    </Modal>}
    {remove && <Modal title={t('templateDelete')} onClose={() => setRemove(null)} busy={mutation.isPending} notification={toast}>
      <p>{remove.name}</p><div className={s.buttonRow}><button disabled={mutation.isPending} onClick={() => setRemove(null)}>{t('cancel')}</button><button className={s.danger} disabled={busy} onClick={() => submit({ action: 'delete', payload: { planet_id: planet, operation_id: operationId, requested_at: Math.floor(Date.now() / 1000), id: remove.id, version: remove.version } })}>{t('confirm')}</button></div>
      {pending && !mutation.isPending && <button disabled={disabled} onClick={() => submit(pending)}>{t('templateRetry')}</button>}
    </Modal>}
    {!draft && !remove && toast}
  </>
}

export function TemplateSummary({ template, data }: { template: FleetTemplate; data: TemplateData }) {
  return <div className={s.templateContents}>{Object.entries(template.ships).filter(([, amount]) => amount !== 0 && amount !== '0').map(([id, amount]) => <span key={id}>{data.ships.find(ship => String(ship.id) === id)?.title ?? '#' + id} <strong>{typeof amount === 'number' && Number.isSafeInteger(amount) ? n(amount) : String(amount)}</strong></span>)}</div>
}
