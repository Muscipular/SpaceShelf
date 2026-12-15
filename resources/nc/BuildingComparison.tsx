import { formatNumber as n, t } from './api'
import { buildingValues } from './building-state'
import type { BuildingContext, GameObject, Price } from './types'
import s from './app.module.css'

export default function BuildingComparison({ object, context, percentage, mode = 'effects' }: { mode?: 'effects' | 'levels'; object: Pick<GameObject, 'buildingInfo' | 'level' | 'target'>; context?: BuildingContext; percentage: number }) {
  const rule = object.buildingInfo
  if (!rule || !context) return null
  const current = buildingValues(rule, object.level, context, percentage)
  const target = buildingValues(rule, object.target, context, percentage)
  const keys = Object.keys(current) as (keyof Price)[]
  const signed = (value: number) => (value > 0 ? '+' : '') + n(value)
  const label = (key: keyof Price) => t(key) + (rule.storage ? ' · ' + t('capacity') : key === 'energy' ? '' : ' · ' + t('perHour'))
  const first = Math.max(0, object.level - 2)
  const levels = [...new Set([object.level, object.target, ...Array.from({ length: 15 }, (_, index) => first + index)])].sort((a, b) => a - b)
  return <section className={s.buildingComparison}>
    <h3>{t(rule.storage ? 'storageComparison' : 'ratedProduction')} {!rule.storage && <span className={s.muted}>· {n(percentage * 100)}%</span>}</h3>
    {mode === 'effects' ? <div className={s.tableScroll} tabIndex={0} role="region" aria-label={t('buildingComparison')}>
      <table className={s.infoTable}>
        <thead><tr><th scope="col">{t('buildingComparison')}</th><th scope="col">{t('currentLevel')} {object.level}</th><th scope="col">{t('targetLevel')} {object.target}</th><th scope="col">{t('difference')}</th></tr></thead>
        <tbody>{keys.map(key => <tr key={key}><th scope="row">{label(key)}</th><td>{n(current[key]!)}</td><td>{n(target[key]!)}</td><td>{signed(target[key]! - current[key]!)}</td></tr>)}</tbody>
      </table>
    </div> : <>
      <div className={s.tableScroll} tabIndex={0} role="region" aria-label={t('levelComparison')}>
        <table className={s.infoTable}>
          <thead><tr><th scope="col">{t('level')}</th>{keys.map(key => <th scope="col" key={key}>{label(key)}</th>)}</tr></thead>
          <tbody>{levels.map(level => {
            const values = buildingValues(rule, level, context, percentage)
            return <tr key={level} className={level === object.level || level === object.target ? s.highlightRow : ''}><th scope="row">{level}{level === object.level ? ' · ' + t('currentLevel') : level === object.target ? ' · ' + t('targetLevel') : ''}</th>{keys.map(key => <td key={key}>{n(values[key]!)}</td>)}</tr>
          })}</tbody>
        </table>
      </div>
    </>}
  </section>
}
