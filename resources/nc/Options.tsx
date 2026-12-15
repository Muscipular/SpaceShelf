import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, boot, duration, request, t } from './api'
import { Modal, useToast, Loading } from './components'
import s from './app.module.css'

type Value = string | number | boolean | null
type Values = Record<string, Value>
export interface OptionsData {
  serverTime: number; csrf: string; username: string; email: string; locale: string
  planets: { id: number; name: string; coordinates: string; moon: boolean }[]
  renameAt: number | null; canRename: boolean; preferences: Values; labels: Record<string, string>
  choices: Record<string, { value: number; label: string }[]>
  vacation: { active: boolean; until: number | null; allowed: boolean; reason: string | null }
}
const key = ['nc', boot.user?.id, boot.locale, 'options']
export function useOptions() {
  return useQuery({ queryKey: key, queryFn: async ({ signal }) => {
    const result = (await request<{ data: OptionsData }>('/nc/api/options', { signal })).data
    boot.csrf = result.csrf
    return result
  }, staleTime: 30000, refetchInterval: () => document.hidden ? false : 30000,
  retry: (count, error) => !(error instanceof ApiError && error.status >= 400) && count < 1 })
}
const tabs = ['account', 'general', 'display', 'vacation'] as const
type Tab = typeof tabs[number]
const groups: Record<string, string[]> = {
  general: ['espionage_probes_amount', 'auctioneerNotifications'],
  legacyGeneral: ['disable_chat_bar', 'disable_outlaw_warning'],
  display: ['settings_sort', 'settings_order', 'msgResultsPerPage', 'showActivityMinutes', 'preserveSystemOnPlanetChange'],
  legacyDisplay: ['eventsShow'],
}
const languages: Record<string, string> = { en: 'English', it: 'Italiano', nl: 'Nederlands', fr: 'Français', 'zh-CN': '简体中文', 'zh-TW': '繁體中文' }
const date = (value: number | null) => value === null ? '—' : new Date(value * 1000).toLocaleString(boot.locale)

export default function Options({ planet, onBusy }: { planet: number; onBusy: (busy: boolean) => void }) {
  const [params, setParams] = useSearchParams()
  const tab: Tab = tabs.includes(params.get('tab') as Tab) ? params.get('tab') as Tab : 'account'
  const query = useOptions()
  const data = query.data
  const client = useQueryClient()
  const [draft, setDraft] = useState<Values>({})
  const [name, setName] = useState<string | null>(null)
  // 密码只留在当前表单的组件内存；不用 mutation variables、查询缓存或持久化草稿。
  const [password, setPassword] = useState({ db_password: '', newpass1: '', newpass2: '' })
  const passwordDirty = Object.values(password).some(Boolean)
  const [busy, setBusy] = useState(false)
  const submitting = useRef(false)
  const leaving = useRef(false)
  const [unknown, setUnknown] = useState(false)
  const [tick, setTick] = useState(Date.now())
  const { toast, showToast } = useToast()
  const [confirmation, setConfirmation] = useState<{ kind: 'vacation'; target: boolean } | { kind: 'leave'; destination: string } | { kind: 'tab'; target: Tab } | null>(null)
  const dirty = Object.keys(draft).length > 0 || name !== null && name !== data?.username || passwordDirty
  const now = data ? data.serverTime + Math.max(0, tick - query.dataUpdatedAt) / 1000 : tick / 1000
  const clearPassword = () => setPassword({ db_password: '', newpass1: '', newpass2: '' })
  useEffect(() => { clearPassword() }, [tab])
  useEffect(() => { const timer = window.setInterval(() => setTick(Date.now()), 1000); return () => clearInterval(timer) }, [])
  useEffect(() => {
    if (query.error instanceof ApiError && query.error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [query.error])
  useEffect(() => {
    const unload = (event: BeforeUnloadEvent) => { if (!leaving.current && (dirty || busy)) { event.preventDefault(); event.returnValue = '' } }
    const click = (event: MouseEvent) => {
      if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
      const anchor = (event.target as Element).closest?.('a[href]') as HTMLAnchorElement | null
      if (!anchor || anchor.target === '_blank' || anchor.href === location.href) return
      if (busy || dirty) { event.preventDefault(); event.stopPropagation(); if (!busy) setConfirmation({ kind: 'leave', destination: anchor.href }) }
    }
    window.addEventListener('beforeunload', unload); document.addEventListener('click', click, true)
    return () => { window.removeEventListener('beforeunload', unload); document.removeEventListener('click', click, true) }
  }, [dirty, busy])
  function broadcast(logout = false) {
    if (!('BroadcastChannel' in window)) return
    const channel = new BroadcastChannel('spaceshelf-nc'); channel.postMessage({ user: boot.user!.id, changed: true, logout }); channel.close()
  }
  async function save(endpoint: string, body: Values, fields: string[] = []) {
    if (submitting.current || unknown) return
    submitting.current = true; setBusy(true); onBusy(true)
    try {
      const result = await request<{ message: string }>('/nc/api/options/' + endpoint, { method: 'POST', body: JSON.stringify(body) })
      if (endpoint === 'password') clearPassword()
      if (endpoint === 'username') setName(null)
      setDraft(previous => Object.fromEntries(Object.entries(previous).filter(([field]) => !fields.includes(field))))
      setConfirmation(null); showToast(result.message); broadcast()
      await client.invalidateQueries({ queryKey: ['nc', boot.user!.id] })
    } catch (error) {
      showToast(error instanceof Error ? error.message : t('failed'), 'error', error instanceof ApiError && error.status === 419)
      if (error instanceof ApiError && (error.status === 0 || error.status >= 500)) {
        setUnknown(true); setConfirmation(null)
        // 网络失败可能已写入，先读回，不自动重放写请求。密码结果无法靠读取核实。
        await query.refetch()
      }
    } finally { submitting.current = false; setBusy(false); onBusy(false) }
  }
  function change(field: string, value: Value) {
    setDraft(previous => { const next = { ...previous, [field]: value }; if (value === data?.preferences[field]) delete next[field]; return next })
  }
  function fields(group: string) {
    return <>{groups[group].map(field => {
      const value = Object.prototype.hasOwnProperty.call(draft, field) ? draft[field] : data!.preferences[field]
      const choices = data!.choices[field]
      return <label className={s.settingRow} key={field}><span>{data!.labels[field]}</span>{choices
        ? <select value={String(value)} disabled={busy} onChange={event => change(field, Number(event.target.value))}>{choices.map(item => <option key={item.value} value={item.value}>{item.label}</option>)}</select>
        : typeof data!.preferences[field] === 'boolean'
          ? <input type="checkbox" checked={!!value} disabled={busy} onChange={event => change(field, event.target.checked)} />
          : <input type="text" inputMode="numeric" pattern="[0-9]{1,4}" placeholder={t('optionDefaultProbes')} value={value === null ? '' : String(value)} disabled={busy} onChange={event => change(field, event.target.value === '' ? null : /^\d+$/.test(event.target.value) ? Number(event.target.value) : event.target.value)} />}</label>
    })}</>
  }
  function groupForm(group: string, title?: string) {
    const changes = Object.fromEntries(groups[group].filter(field => Object.prototype.hasOwnProperty.call(draft, field) && draft[field] !== data!.preferences[field]).map(field => [field, draft[field]]))
    return <form className={s.optionsSection} onSubmit={event => { event.preventDefault(); void save('preferences', changes, Object.keys(changes)) }}>
      {title && <h2>{title}</h2>}{fields(group)}<button type="submit" className={s.primary} disabled={busy || unknown || !Object.keys(changes).length}>{t('optionSave')}</button>
    </form>
  }
  function goTab(target: Tab) { setParams(previous => { const next = new URLSearchParams(previous); next.set('tab', target); return next }); setConfirmation(null) }
  function discard() { setDraft({}); setName(null); clearPassword() }
  function leave(destination: string) { leaving.current = true; discard(); setConfirmation(null); location.assign(destination) }
  if (!data) return <>{query.error ? <p className={s.error}>{query.error.message}<button onClick={() => void query.refetch()}>{t('refresh')}</button></p> : <Loading />}</>
  return <>
    <div className={s.tabs} role="tablist" aria-label={t('options')}>{tabs.map(item => <button key={item} role="tab" aria-selected={tab === item} disabled={busy} className={tab === item ? s.selectedTab : ''} onClick={() => { if (tab !== item) dirty ? setConfirmation({ kind: 'tab', target: item }) : goTab(item) }}>{t('optionTab_' + item)}</button>)}</div>
    {query.error && <p className={s.error}>{query.error.message}</p>}
    {unknown && <p className={s.warning}>{t('optionUnknown')} <button disabled={busy || query.isFetching} onClick={async () => { const result = await query.refetch(); if (result.isSuccess) { discard(); setUnknown(false) } }}>{t('optionReconcile')}</button></p>}
    <section className={`${s.panel} ${s.optionsPanel}`} role="tabpanel">
      {tab === 'account' && <>
        <div className={s.settingRow}><span>{t('email')}</span><strong>{data.email}</strong></div>
        <form className={s.optionsSection} onSubmit={event => { event.preventDefault(); void save('username', { new_username_username: name }) }}>
          <label className={s.settingRow}><span>{t('optionName')}</span><input autoComplete="username" maxLength={20} value={name ?? data.username} disabled={busy || !data.canRename} onChange={event => setName(event.target.value)} /></label>
          {!data.canRename && <p className={s.small}>{t('optionRenameAt')} {date(data.renameAt)}</p>}
          <button className={s.primary} disabled={busy || unknown || !data.canRename || name === null || name === data.username || !name.trim()}>{t('optionSave')}</button>
        </form>
        <form className={s.optionsSection} onSubmit={event => { event.preventDefault(); void save('password', password) }}>
          <h2>{t('optionPassword')}</h2>
          {(['db_password', 'newpass1', 'newpass2'] as const).map(field => <label className={s.settingRow} key={field}><span>{t('option_' + field)}</span><input type="password" autoComplete={field === 'db_password' ? 'current-password' : 'new-password'} required value={password[field]} disabled={busy} onChange={event => setPassword(previous => ({ ...previous, [field]: event.target.value }))} /></label>)}
          <button className={s.primary} disabled={busy || unknown || !password.db_password || !password.newpass1 || !password.newpass2}>{t('optionSave')}</button>
        </form>
        <div className={s.optionsSection}>
          <label className={s.settingRow}><span>{t('language')}</span><select value={boot.locale} disabled={busy} onChange={event => { const destination = '/lang/' + event.target.value; dirty ? setConfirmation({ kind: 'leave', destination }) : location.assign(destination) }}>{boot.locales.map(locale => <option key={locale} value={locale}>{languages[locale]}</option>)}</select></label>
          <a className={s.linkRow} href={'/nc/legacy/overview?' + new URLSearchParams({ planet: String(planet), return: '/nc/options?planet=' + planet + '&tab=account' })}>
            <span>{t('original')}</span><span aria-hidden="true">↗</span>
          </a>
          <button className={s.danger} disabled={busy} onClick={async () => {
            if (submitting.current) return
            submitting.current = true; setBusy(true); onBusy(true)
            try { await request('/logout', { method: 'POST', body: '{}' }); leaving.current = true; clearPassword(); broadcast(true); client.clear(); location.assign('/nc/login') }
            catch (error) { showToast(error instanceof Error ? error.message : t('failed'), 'error') }
            finally { submitting.current = false; setBusy(false); onBusy(false) }
          }}>{t('logout')}</button>
        </div>
      </>}
      {tab === 'general' && <>{groupForm('general')}{groupForm('legacyGeneral', t('optionLegacy'))}</>}
      {tab === 'display' && <>{groupForm('display')}{groupForm('legacyDisplay', t('optionLegacy'))}</>}
      {tab === 'vacation' && <div className={s.optionsSection}>
        <p>{t(data.vacation.active ? 'optionVacationActive' : 'optionVacationInactive')}</p>
        {data.vacation.active && <p>{t('optionVacationUntil')} {date(data.vacation.until)}{data.vacation.until !== null && data.vacation.until > now && <> · {duration(data.vacation.until - now)}</>}</p>}
        {data.vacation.reason && <p className={s.warning}>{data.vacation.reason}</p>}
        <button className={s.danger} disabled={busy || unknown || !data.vacation.allowed} onClick={() => setConfirmation({ kind: 'vacation', target: !data.vacation.active })}>{t(data.vacation.active ? 'optionVacationOff' : 'optionVacationOn')}</button>
        <p className={s.small}>{t('optionProductionRestore')} <Link to={'/buildings?planet=' + planet + '&group=production'}>{t('production')}</Link></p>
      </div>}
    </section>
    {!confirmation && toast}
    {confirmation && <Modal title={t(confirmation.kind === 'vacation' ? confirmation.target ? 'optionVacationOn' : 'optionVacationOff' : 'optionUnsaved')} busy={busy} notification={toast} onClose={() => setConfirmation(null)}>
      <p>{t(confirmation.kind === 'vacation' ? confirmation.target ? 'optionVacationConfirm' : 'optionProductionRestore' : confirmation.kind === 'tab' ? 'optionKeepHint' : 'optionDiscardHint')}</p>
      <div className={s.buttonRow}>
        <button disabled={busy} onClick={() => setConfirmation(null)}>{t('cancel')}</button>
        {confirmation.kind === 'vacation' ? <button className={s.danger} disabled={busy || unknown} onClick={() => void save('vacation', { vacation_mode: confirmation.target })}>{t('confirm')}</button>
          : confirmation.kind === 'tab' ? <><button onClick={() => { clearPassword(); goTab(confirmation.target) }}>{t('optionKeep')}</button><button className={s.danger} onClick={() => { discard(); goTab(confirmation.target) }}>{t('optionDiscard')}</button></>
          : <button className={s.danger} onClick={() => leave(confirmation.destination)}>{t('optionDiscard')}</button>}
      </div>
    </Modal>}
  </>
}
