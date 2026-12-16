import { useState } from 'react'
import { formatNumber as n, t } from './api'
import { Empty, Modal, useToast } from './components'
import { cargoKeys, type Cargo, type StashPlan, type useResourceStash } from './resource-stash'
import s from './app.module.css'

export function stashPlanLabel(plan: StashPlan) {
  if ('quantity' in plan) return `${t('quantity')} ${n(plan.quantity)}`
  const end = plan.levels && plan.levels > 1 ? `–${n(plan.level + plan.levels - 1)}` : ''
  return `${t('level')} ${n(plan.level)}${end}`
}

function Amounts({ cargo }: { cargo: Cargo }) {
  return <dl className={s.stashAmounts}>{cargoKeys.map(key =>
    <div key={key}><dt>{t(key)}</dt><dd>{n(cargo[key])}</dd></div>
  )}</dl>
}

export default function StashList({ stash, name, disabled }: {
  stash: ReturnType<typeof useResourceStash>; name: string; disabled: boolean
}) {
  const [open, setOpen] = useState(false)
  const { toast, showToast, clearToast } = useToast()
  const { items, total, save } = stash
  function remove(index?: number) {
    if (!save(index === undefined ? [] : items.filter((_, i) => i !== index))) showToast(t('stashFailed'), 'error')
    else showToast(t(index === undefined ? 'stashCleared' : 'stashRemoved'))
  }
  return <>
    <button type="button" onClick={() => setOpen(true)} disabled={disabled}>{t('stashView')} ({items.length})</button>
    {open && <Modal title={`${t('stashList')} · ${name}`} notification={toast} onClose={() => { clearToast(); setOpen(false) }}>
      {!items.length ? <Empty>{t('stashEmpty')}</Empty> : <>
        <div className={s.stashRow}>
          <div className={s.stashHeading}>
            <strong>{t('productionTotal')}</strong>
            <button type="button" className={s.quiet} disabled={disabled} onClick={() => remove()}>{t('stashClear')}</button>
          </div>
          <Amounts cargo={total} />
        </div>
        {items.map((item, index) => <div className={s.stashRow} key={index}>
          <div className={s.stashHeading}>
            <span><strong>{item.title} {stashPlanLabel(item)}</strong> · {t(item.mode === 'all' ? 'stashAll' : 'stashMissing')}</span>
            <button type="button" className={s.quiet} disabled={disabled} onClick={() => remove(index)}>{t('stashRemove')}</button>
          </div>
          <Amounts cargo={item.cargo} />
        </div>)}
      </>}
    </Modal>}
  </>
}
