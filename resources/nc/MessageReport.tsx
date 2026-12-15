import { createElement, Fragment, useId, useState } from 'react'
import { Link } from 'react-router'
import { boot, t } from './api'
import type { MessageBriefData, MessageNode, Report, ReportValue } from './message-state'
import s from './app.module.css'

const tags = new Set(['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'div', 'span'])
export function MessageBody({ nodes, planet }: { nodes: MessageNode[]; planet: number }) {
  return <>{nodes.map((node, index) => {
    if (node.text !== undefined) return <Fragment key={index}>{node.text}</Fragment>
    if (node.tag === 'a' && node.target) return <Link key={index} to={'/galaxy?' + new URLSearchParams({ planet: String(planet), galaxy: String(node.target.galaxy), system: String(node.target.system) })}><MessageBody nodes={node.children ?? []} planet={planet} /></Link>
    if (!node.tag || !tags.has(node.tag)) return <MessageBody key={index} nodes={node.children ?? []} planet={planet} />
    if (node.tag === 'br') return <br key={index} />
    return createElement(node.tag, { key: index, ...(['td', 'th'].includes(node.tag) ? { colSpan: node.colspan } : {}) }, <MessageBody nodes={node.children ?? []} planet={planet} />)
  })}</>
}
const value = (item: ReportValue) => item === null ? '—' : typeof item === 'boolean' ? t(item ? 'messageYes' : 'messageNo') : typeof item === 'number' ? new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 }).format(item) : item

export function MessageBrief({ brief, planet }: { brief: MessageBriefData; planet: number }) {
  // 部分字段缺失时不以零代替；已知空集合（没有修复防御）合计为零。
  const total = (parts: (number | null)[]) => parts.every(part => part !== null && Number.isFinite(part)) ? parts.reduce<number>((sum, part) => sum + part!, 0) : null
  return <div className={s.messageBrief}>
    {brief.incomplete && <p className={s.muted}>{t('messageIncomplete')}</p>}
    {!!brief.body.length && <div className={s.messageBody}><MessageBody nodes={brief.body} planet={planet} /></div>}
    {brief.groups.map((group, index) => <dl className={s.messageFacts} key={index}>{group.map((entry, i) => <div key={i}><dt>{entry.label}</dt><dd>{value(entry.parts ? total(entry.parts) : entry.value)}</dd></div>)}</dl>)}
  </div>
}

let messagePosition: { url: string; y: number } | null = null
export function restoreMessagePosition() {
  if (messagePosition?.url === location.href) window.scrollTo(0, messagePosition.y)
  messagePosition = null
}

export function SimulatorLink({ planet, message }: { planet: number; message: number }) {
  return <Link to={'/simulator?planet=' + planet + '&message=' + message} state={{ fromMessages: true }}
    onClick={() => { messagePosition = { url: location.href, y: window.scrollY } }}>{t('simulator')}</Link>
}

export default function MessageReport({ report, planet, disabled, message }: { message: number; report: Report; planet: number; disabled: boolean }) {
  const [tab, setTab] = useState('summary')
  const id = useId()
  const active = report.tabs.find(item => item.id === tab) ?? report.tabs[0]
  const target = report.target
  const planetReady = Number.isSafeInteger(planet) && planet > 0
  const ordinary = target && [1, 3].includes(target.type) && target.position <= 15
  function dispatch(mission: number, type: number) {
    return '/fleet/dispatch?' + new URLSearchParams({ planet: String(planet), galaxy: String(target!.galaxy), system: String(target!.system), position: String(target!.position), type: String(type), mission: String(mission), from_galaxy: String(target!.galaxy), from_system: String(target!.system) })
  }
  return <>
    {target && <div className={s.messageReportActions}>
      <Link to={'/galaxy?' + new URLSearchParams({ planet: String(planet), galaxy: String(target.galaxy), system: String(target.system) })}>[{target.galaxy}:{target.system}:{target.position}] · {t('galaxy')}</Link>
      {report.kind === 'espionage' && <SimulatorLink planet={planet} message={message} />}
      {!disabled && planetReady && report.kind !== 'missile' && <>
        {ordinary && <><Link to={dispatch(1, target.type)}>{t('messageAttack')}</Link><Link to={dispatch(6, target.type)}>{t('messageSpy')}</Link></>}
        <Link to={dispatch(8, 2)}>{t('messageRecycle')}</Link>
      </>}
    </div>}
    {report.tabs.length > 1 && <div className={s.tabs} role="tablist" aria-label={t('messageReport')}>
      {report.tabs.map((item, index) => <button type="button" key={item.id} role="tab" id={id + item.id} aria-selected={active.id === item.id} aria-controls={id + '-panel'} tabIndex={active.id === item.id ? 0 : -1} className={active.id === item.id ? s.selectedTab : ''} onClick={() => setTab(item.id)}
        onKeyDown={event => {
          const next = event.key === 'ArrowRight' ? (index + 1) % report.tabs.length : event.key === 'ArrowLeft' ? (index + report.tabs.length - 1) % report.tabs.length : event.key === 'Home' ? 0 : event.key === 'End' ? report.tabs.length - 1 : null
          if (next === null) return
          event.preventDefault(); setTab(report.tabs[next].id); document.getElementById(id + report.tabs[next].id)?.focus()
        }}>{item.title}</button>)}
    </div>}
    <div id={id + '-panel'} role={report.tabs.length > 1 ? 'tabpanel' : undefined} aria-labelledby={report.tabs.length > 1 ? id + active.id : undefined}>
      {!active.sections.length && <p className={s.muted}>{t('messageEmptySection')}</p>}
      {active.sections.map((section, index) => <section className={s.messageReportSection} key={index}>
        <h3>{section.title}</h3>
        {section.missing && <p className={s.muted}>{t(report.kind === 'espionage' ? 'reportUnscanned' : 'reportMissing')}</p>}
        {section.values && <dl className={s.messageFacts}>{section.values.map((entry, i) => <div key={i}><dt>{entry.label}</dt><dd>{value(entry.value)}</dd></div>)}</dl>}
        {section.columns && (section.rows?.length ? <div className={s.messageTableScroll}><table className={s.messageTable}><thead><tr>{section.columns.map((column, i) => <th key={i} scope="col">{column}</th>)}</tr></thead><tbody>{section.rows.map((row, i) => <tr key={i}>{row.map((cell, j) => j === 0 ? <th scope="row" key={j}>{value(cell)}</th> : <td key={j}>{value(cell)}</td>)}</tr>)}</tbody></table></div> : <p className={s.muted}>{t('messageEmptySection')}</p>)}
      </section>)}
    </div>
  </>
}
