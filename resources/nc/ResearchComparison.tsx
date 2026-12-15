import { boot, formatNumber as n, t } from './api'
import type { AstrophysicsDefinition } from './types'
import s from './app.module.css'

type Metric = { key: string; label: string; value: (level: number) => number; percent?: boolean }

export default function ResearchComparison({ object, mode = 'effects' }: {
  mode?: 'effects' | 'levels'
  object: { id: number; level: number; astrophysics?: AstrophysicsDefinition | null; plasma?: Record<'metal' | 'crystal' | 'deuterium', number> | null }
}) {
  const astro = object.id === 124 ? object.astrophysics : null
  const plasma = object.id === 122 ? object.plasma : null
  // 殖民地不含母星，远征为研究基础栏位；电浆加成为百分比基点，避免整数格式化吞掉小数。
  const metrics: Metric[] = astro ? [
    { key: 'colonies', label: 'astroColonies', value: level => Math.round(level / astro.colonyDivisor) },
    { key: 'expeditions', label: 'astroExpeditions', value: level => Math.floor(level ** astro.expeditionExponent) },
  ] : plasma ? (['metal', 'crystal', 'deuterium'] as const).map(key => ({ key, label: key, percent: true, value: (level: number) => level * plasma[key] / 100 })) : []
  if (!metrics.length) return null
  const nextLevel = object.level + 1
  const first = Math.max(0, object.level - 2)
  const levels = Array.from({ length: 15 }, (_, index) => first + index)
  const decimal = new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 })
  const format = (value: number, metric: Metric) => metric.percent ? decimal.format(Math.round(value * 100) / 100) + '%' : n(value)
  return <section className={s.buildingComparison}>
    <h3>{t(plasma ? 'plasmaComparison' : 'researchComparison')}</h3>
    {mode === 'effects' ? <div className={s.tableScroll} role="region" aria-label={t('researchComparison')} tabIndex={0}>
      <table className={s.infoTable}>
        <thead><tr><th scope="col">{t('researchEffect')}</th><th scope="col">{t('currentLevel')} {n(object.level)}</th><th scope="col">{t('nextLevel')} {n(nextLevel)}</th><th scope="col">{t('difference')}</th></tr></thead>
        <tbody>{metrics.map(metric => {
          const current = metric.value(object.level), next = metric.value(nextLevel)
          return <tr key={metric.key}><th scope="row">{t(metric.label)}</th><td>{format(current, metric)}</td><td>{format(next, metric)}</td><td>{next > current ? '+' : ''}{format(next - current, metric)}</td></tr>
        })}</tbody>
      </table>
    </div> : <>
      <div className={s.tableScroll} role="region" aria-label={t('levelComparison')} tabIndex={0}>
        <table className={s.infoTable}>
          <thead><tr><th scope="col">{t('level')}</th>{metrics.map(metric => <th scope="col" key={metric.key}>{t(metric.label)}</th>)}</tr></thead>
          <tbody>{levels.map(level => <tr key={level} className={level === object.level || level === nextLevel ? s.highlightRow : ''}>
            <th scope="row">{n(level)}{level === object.level ? ' · ' + t('currentLevel') : level === nextLevel ? ' · ' + t('nextLevel') : ''}</th>
            {metrics.map(metric => <td key={metric.key}>{format(metric.value(level), metric)}</td>)}
          </tr>)}</tbody>
        </table>
      </div>
      {astro && <ul className={s.small}>{['astroPosition3', 'astroPosition2', 'astroPosition1'].map(key => <li key={key}>{t(key)}</li>)}</ul>}
    </>}
  </section>
}
