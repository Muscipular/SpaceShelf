import { createContext, useRef, useState } from 'react'
import { Link } from 'react-router'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, formatNumber as n, request, t } from './api'
import { Modal, useToast } from './components'
import type { Snapshot } from './types'
import s from './app.module.css'

const l = boot.planetLabels
export const MoveDeadline = createContext<number | undefined>(undefined)
export type PlanetDialog = 'manage' | 'cancel' | { galaxy: number; system: number; position: number }
const clock = (seconds: number) => new Date(seconds * 1000).toLocaleString(boot.locale)
const validName = (text: string) => /^[a-zA-Z0-9][a-zA-Z0-9 _-]{0,18}[a-zA-Z0-9]$/.test(text)
  && !/[-_ ]{2}/.test(text) && (text.match(/[-_ ]/g)?.length ?? 0) <= 3

interface Props { data: Snapshot; now: number; disabled: boolean }
export function PlanetHeading({ data, now, disabled, open, galaxyPage }: Props & { open: (dialog: PlanetDialog) => void; galaxyPage?: boolean }) {
  const { planet, management: { move, readyAt, blockers } } = data
  const [galaxy, system] = (move?.target ?? planet.coordinates).split(':')
  const url = `/galaxy?planet=${planet.id}&galaxy=${galaxy}&system=${system}`
  return <>
    {!galaxyPage && <div className={s.sectionTitle}>
      <div className={s.planetTools}>
        <h2>{planet.name}</h2>
        {!planet.moon && !move && (!readyAt || readyAt <= now) && !data.vacation && <Link to={url}>{l.relocate}</Link>}
        <button className={s.quiet} disabled={disabled} onClick={() => open('manage')}>{l.abandon_rename}</button>
      </div>
      <span className={s.badge}>{t('fields')} {data.fields.used} / {data.fields.max}</span>
    </div>}
    {move && <div className={s.moveLine}>
      <strong>{l.relocate}</strong><Link to={url}>[{move.target}]</Link>
      <strong className={blockers.length ? s.moveBlocked : s.moveReady}>{now < move.end ? duration(move.end - now) : t('fleetSettling')}</strong>
      <time>{clock(move.end)}</time>
      <button className={s.quiet} disabled={disabled || now >= move.end} onClick={() => open('cancel')}>{l.cancel}</button>
      {!!blockers.length && <span className={s.moveBlocked}>{l.blockers_title}{blockers.join(' · ')}</span>}
    </div>}
    {readyAt !== null && readyAt > now && <p className={s.small}>{l.cooldown_title} · {duration(readyAt - now)} · {clock(readyAt)}</p>}
  </>
}

type Operation = 'rename' | 'verify' | 'abandon' | 'reserve' | 'cancel'
type Result = { message: string; next?: number } | { proof: string; question: string }
export function PlanetModal({ data, now, disabled, dialog, close, complete }: Props & {
  dialog: PlanetDialog; close: () => void; complete: (message: string, next?: number) => void
}) {
  const { planet, management: m } = data
  const client = useQueryClient()
  const { toast, showToast } = useToast()
  const [name, setName] = useState(planet.name)
  const [proof, setProof] = useState<{ proof: string; question: string } | null>(null)
  const password = useRef<HTMLInputElement>(null)
  const sending = useRef(false)
  const [revision] = useState(m.revision)
  const stale = revision !== m.revision
  const target = typeof dialog === 'object' ? [dialog.galaxy, dialog.system, dialog.position].join(':') : m.move?.target
  const type = planet.moon ? 'moon' : 'planet'
  const abandon = planet.moon ? l.abandon_moon : m.home ? l.abandon_home_planet : l.abandon_colony
  const title = dialog === 'manage' ? l.abandon_rename_modal.replace(':planet_name', planet.name) : l.resettle_title
  const insufficient = data.resources.darkmatter.amount < m.cost
  const write = useMutation({
    mutationKey: ['nc-write', boot.user!.id], retry: false, gcTime: 0,
    mutationFn: (action: Operation) => {
      // 密码只从当前表单读取，不进入 React 状态或 mutation 参数。
      const fields = action === 'verify' ? { password: password.current?.value } : action === 'abandon' ? { proof: proof?.proof }
        : action === 'rename' ? { name } : action === 'cancel' ? { move_id: m.move?.id } : dialog
      const body = JSON.stringify({ planet_id: planet.id, revision, ...(typeof fields === 'object' ? fields : {}) })
      if (password.current) password.current.value = ''
      return request<Result>('/nc/api/planet/' + action, { method: 'POST', body })
    },
    onSuccess(result) {
      if ('proof' in result) { setProof(result); return }
      complete(result.message, result.next)
    },
    async onError(error) {
      setProof(null)
      showToast(error.message, 'error', error instanceof ApiError && error.status === 419)
      await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    },
    onSettled() { sending.current = false },
  })
  const blocked = disabled || stale || write.isPending
  function submit(action: Operation) {
    if (blocked || sending.current) return
    sending.current = true
    write.mutate(action)
  }
  return <Modal title={title} onClose={close} busy={write.isPending} notification={toast}>
    <strong>{planet.name} · {t(type)} [{planet.coordinates}]{dialog !== 'manage' && target && ` → [${target}]`}</strong>
    {stale ? <p className={s.warning}>{t('changed')}</p> : dialog === 'manage' ? <>
      {!proof && <>
        <form className={s.planetForm} onSubmit={event => { event.preventDefault(); if (validName(name) && name !== planet.name) submit('rename') }}>
          <input aria-label={l[`new_${type}_name`]} disabled={write.isPending} maxLength={20} value={name} onChange={event => setName(event.target.value)} />
          <button type="submit" disabled={blocked || !validName(name) || name === planet.name}>{l.rename_btn}</button>
        </form>
        {name !== planet.name && !validName(name) && <p className={s.warning}>{l[`msg_invalid_${type}_name`]}</p>}
        <details><summary>{l.tooltip_rules_title}</summary><p className={s.confirmDetail}>{l[`tooltip_rename_${type}`]}</p></details>
      </>}
      <details className={s.abandon} open={proof ? true : undefined} onToggle={event => {
        if (!event.currentTarget.open) { setProof(null); if (password.current) password.current.value = '' }
      }}>
        <summary>{abandon}</summary>
        {!m.canAbandon ? <p>{t('unavailable')}</p> : <>
          {m.home && <p>{l.home_planet_warning}</p>}
          <p>{l[`items_lost_${type}`]}</p>
          {m.moonName && <p className={s.moveBlocked}>{l.abandon_moon} · {m.moonName} [{planet.coordinates}]</p>}
          {m.move && <p className={s.moveBlocked}>{l.cancel} · {l.relocate} → [{m.move.target}]</p>}
          {proof ? <>
            <p className={s.warning}>{proof.question}</p>
            <div className={s.buttonRow}><button disabled={write.isPending} onClick={close}>{l.msg_no}</button>
              <button className={s.danger} disabled={blocked} onClick={() => submit('abandon')}>{l.msg_yes}</button></div>
          </> : <form onSubmit={event => { event.preventDefault(); submit('verify') }}>
            <label htmlFor="planet-password">{l.confirm_password.replace(':type', t(type)).replace(':coordinates', planet.coordinates)}</label>
            <div className={s.planetForm}><input id="planet-password" ref={password} type="password" autoComplete="current-password" disabled={write.isPending} required />
              <button className={s.danger} disabled={blocked} type="submit">{l.confirm_btn}</button></div>
          </form>}
        </>}
      </details>
    </> : <>
      {dialog === 'cancel' ? <><p>{l.cancel_confirm}</p><p>{l.cooldown_title} · {duration(m.cooldown)}</p></> : <>
        {m.moonName && <p>{t('moon')} · {m.moonName}</p>}
        <p>{l.relocate_question.replace(':cost', n(m.cost))}</p>
        <p className={insufficient ? s.warning : ''}>{t('darkmatter')} {n(data.resources.darkmatter.amount)} · {t('totalCost')} {n(m.cost)}</p>
        <p>{t('duration')} {duration(m.duration)} · {t('fleetArrival')} {clock(now + m.duration)}</p>
        {insufficient && <p className={s.warning}>{t('officerInsufficient')}</p>}
      </>}
      <div className={s.buttonRow}><button disabled={write.isPending} onClick={close}>{t('back')}</button>
        <button className={dialog === 'cancel' ? s.danger : s.primary}
          disabled={blocked || (dialog === 'cancel' ? !m.move || now >= m.move.end : insufficient || !!m.move || (m.readyAt ?? 0) > now)}
          onClick={() => submit(dialog === 'cancel' ? 'cancel' : 'reserve')}>{l.confirm_btn}</button></div>
    </>}
  </Modal>
}
