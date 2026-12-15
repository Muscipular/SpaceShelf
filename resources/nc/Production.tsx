import { useEffect, useState } from 'react'
import { boot, formatNumber as n, t } from './api'
import type { Action, Price, Snapshot } from './types'
import s from './app.module.css'

const keys = ['metal', 'crystal', 'deuterium', 'energy'] as const
const number = (value: number) => new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 }).format(value)

export default function Production({ data, disabled, act }: { data: Snapshot; disabled: boolean; act: (action: Action, onSuccess?: () => void) => void }) {
  const [values, setValues] = useState<Record<number, number> | null>(null)
  const [period, setPeriod] = useState(1)
  useEffect(() => {
    if (!values) return
    const invalid = data.production.filter(item => values[item.id] > item.max)
    if (invalid.length) {
      const next = { ...values }
      for (const item of invalid) delete next[item.id]
      setValues(next)
    }
  }, [data.production, values])
  const changed = Object.fromEntries(data.production.flatMap(item => {
    const value = values?.[item.id]
    return value !== undefined && value <= item.max && value !== item.value ? [[item.id, value]] : []
  }))
  const dirty = Object.keys(changed).length > 0
  const info = data.productionInformation
  const cells = (production: Price | undefined, factor = 1, fixed?: Price) => keys.map(key => {
    // 服务端给出当前开工比例下的基础数值；前端应用缺电影响和时段，能量及耗氘不缩放。
    const raw = production?.[key]
    const value = raw === undefined ? null : key === 'energy' ? raw + (fixed?.energy ?? 0) : (raw * (raw > 0 ? factor : 1) + (fixed?.[key] ?? 0)) * period
    return <td className={value !== null && value < 0 ? s.warning : ''} key={key}>{value === null ? '—' : number(value)}</td>
  })
  const total: Price = { metal: data.resources.metal.rate * 3600, crystal: data.resources.crystal.rate * 3600, deuterium: data.resources.deuterium.rate * 3600, energy: data.resources.energy.amount }
  return <section className={s.panel}>
    <div className={s.productionToolbar}><strong>{t('productionCurrent')}</strong><div className={s.tabs} role="group" aria-label={t('production')}>
      {[1, 24].map(value => <button type="button" key={value} className={period === value ? s.selectedTab : ''} onClick={() => setPeriod(value)}>{t(value === 1 ? 'perHour' : 'perDay')}</button>)}
    </div>{dirty && <span className={s.warning}>{t('productionUnsaved')}</span>}</div>
    {info && <div className={s.productionSummary}>
      <span>{t('productionFactor')} <strong className={info.factor < 1 ? s.warning : ''}>{number(info.factor * 100)}%</strong></span>
      <span>{t('productionEnergySupply')} <strong>{n(info.energyProduction)}</strong></span><span>{t('productionEnergyDemand')} <strong>{n(info.energyConsumption)}</strong></span>
    </div>}
    <div className={s.productionTableScroll}><table className={s.productionTable}>
      <thead><tr><th scope="col">{t('reportObject')}</th><th scope="col">{t('productionSetting')}</th>{keys.map(key => <th scope="col" key={key}>{t(key)}{key !== 'energy' && <small>{t(period === 1 ? 'perHour' : 'perDay')}</small>}</th>)}</tr></thead>
      <tbody>
        <tr><th scope="row">{t('productionBasic')}</th><td>—</td>{cells(info?.breakdown?.basic ?? info?.basic)}</tr>
        {data.production.map(item => {
          const object = data.technology?.[item.id]
          return <tr key={item.id}><th scope="row">{item.title}{object && <small>{t(object.unit ? 'quantity' : 'level')} {n(object.level)}</small>}</th>
            <td><select aria-label={item.title + ' · ' + t('productionSetting')} value={changed[item.id] ?? item.value} disabled={disabled} onChange={event => setValues(previous => ({ ...previous, [item.id]: Number(event.target.value) }))}>
              {Array.from({ length: item.max + 1 }, (_, value) => <option value={value} key={value}>{value * 10}%</option>)}
            </select></td>{cells(info?.breakdown?.rows[item.id] ?? info?.rows[item.id], info?.factor ?? 1)}</tr>
        })}
        {info?.breakdown && <>
          <tr className={s.productionBonusHeading}><th colSpan={6} scope="colgroup">{t('productionBonuses')}</th></tr>
          {info.breakdown.bonuses.map(bonus => <tr key={bonus.key}><th scope="row">{bonus.title}</th><td>—</td>{cells(bonus.production, info.factor, bonus.fixed)}</tr>)}
        </>}
      </tbody><tfoot><tr><th scope="row">{t('productionTotal')}</th><td>—</td>{cells(total)}</tr></tfoot>
    </table></div>
    {info && data.production.some(item => item.id === 217) && <p className={s.small}>{t('productionCrawlers')} {n(info.activeCrawlers)} / {n(info.maxCrawlers)}</p>}
    <div className={s.productionToolbar}><button disabled={disabled || !dirty} onClick={() => {
      const submitted = values
      act({ name: 'production', body: { values: changed }, title: t('production') }, () => setValues(current => current === submitted ? null : current))
    }}>{t('save')}</button><button type="button" disabled={disabled || !dirty} onClick={() => setValues(null)}>{t('productionReset')}</button></div>
  </section>
}
