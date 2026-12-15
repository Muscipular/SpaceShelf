import { useId, useState, type PointerEvent } from 'react'
import { boot, formatNumber as n, t } from './api'
import { Empty } from './components'
import s from './app.module.css'

export interface Timeline { dates: string[]; series: { id: number; name: string; values: (number | null)[] }[] }
const colors = ['#a5e4c4', '#83bfff', '#ffbf81', '#d9a4ff', '#f48ba6', '#e4dd86', '#64d7d7', '#f0a8da', '#c0cefa', '#a2ca77', '#e79b64', '#ad9ae8', '#75b5b2', '#d7b4a1', '#dce3e9']
const day = (date: string) => new Date(date + 'T00:00:00Z').getTime()
const label = (date: string) => new Date(date + 'T00:00:00Z').toLocaleDateString(boot.locale, { timeZone: 'UTC' })
const short = (value: number) => new Intl.NumberFormat(boot.locale, { notation: 'compact', maximumFractionDigits: 1 }).format(value)

export default function HighscoreChart({ title, dates, series }: Timeline & { title: string }) {
  const chartId = useId()
  const [hidden, setHidden] = useState<number[]>([])
  const [selected, setSelected] = useState<string | null>(null)
  const selectedIndex = selected === null ? dates.length - 1 : Math.max(0, dates.indexOf(selected))
  const visible = series.map((item, index) => ({ ...item, color: colors[index % colors.length] })).filter(item => !hidden.includes(item.id))
  const values = visible.flatMap(item => item.values.filter((value): value is number => value !== null && Number.isFinite(value)))
  if (!dates.length || !series.length) return <section><h3>{title}</h3><Empty>{t('highscoreNoHistory')}</Empty></section>
  const min = values.reduce((low, value) => Math.min(low, value), 0), max = values.reduce((high, value) => Math.max(high, value), 0)
  const extent = max - min || 1
  const start = day(dates[0]), end = day(dates[dates.length - 1])
  const x = (index: number) => start === end ? 322 : 64 + (day(dates[index]) - start) / (end - start) * 516
  const y = (value: number) => 190 - (value - min) / extent * 166
  const path = (points: (number | null)[]) => {
    let continuous = false
    return points.map((value, index) => {
      if (value === null || !Number.isFinite(value)) { continuous = false; return '' }
      // 没有采集记录的日期也作为断点，避免连线暗示已知的变化轨迹。
      const join = continuous && day(dates[index]) - day(dates[index - 1]) <= 86400000
      continuous = true
      return (join ? 'L' : 'M') + x(index) + ',' + y(value)
    }).join(' ')
  }
  function inspect(event: PointerEvent<SVGSVGElement>) {
    const rect = event.currentTarget.getBoundingClientRect()
    const position = (event.clientX - rect.left) / rect.width * 600
    let nearest = 0
    for (let i = 1; i < dates.length; i++) if (Math.abs(x(i) - position) < Math.abs(x(nearest) - position)) nearest = i
    setSelected(dates[nearest])
  }
  return <section className={s.highscoreChart}>
    <h3 id={chartId}>{title}</h3>
    {values.length ? <svg viewBox="0 0 600 220" role="img" aria-labelledby={chartId} onPointerMove={inspect}>
      <title>{title}</title>
      {[0, 0.5, 1].map(fraction => <g key={fraction}><line x1="64" x2="580" y1={y(min + extent * fraction)} y2={y(min + extent * fraction)} className={s.highscoreGrid} /><text x="58" y={y(min + extent * fraction) + 4} textAnchor="end">{short(min + extent * fraction)}</text></g>)}
      <text x="64" y="212">{label(dates[0])}</text>{dates.length > 1 && <text x="580" y="212" textAnchor="end">{label(dates[dates.length - 1])}</text>}
      {visible.map(item => <g key={item.id}><path d={path(item.values)} fill="none" stroke={item.color} strokeWidth="2" />{item.values.map((value, index) => value !== null && Number.isFinite(value) ? <circle key={index} cx={x(index)} cy={y(value)} r={index === selectedIndex ? 4 : 2} fill={item.color} /> : null)}</g>)}
      <line x1={x(selectedIndex)} x2={x(selectedIndex)} y1="20" y2="190" className={s.highscoreGuide} />
    </svg> : <Empty>{t('highscoreNoSeries')}</Empty>}
    <div className={s.highscoreChartDate}><label htmlFor={chartId + '-date'}>{t('highscoreDate')} · {label(dates[selectedIndex])}</label><input id={chartId + '-date'} type="range" min="0" max={dates.length - 1} value={selectedIndex} disabled={dates.length === 1} onChange={event => setSelected(dates[Number(event.target.value)])} /></div>
    <div className={s.highscoreLegend}>{series.map((item, index) => <button type="button" key={item.id} aria-pressed={!hidden.includes(item.id)} onClick={() => setHidden(previous => previous.includes(item.id) ? previous.filter(id => id !== item.id) : [...previous, item.id])}>
      <span className={s.highscoreSwatch} style={{ backgroundColor: colors[index % colors.length] }} aria-hidden="true" /><span>{item.name}</span><strong>{item.values[selectedIndex] === null || item.values[selectedIndex] === undefined ? '—' : n(item.values[selectedIndex]!)}</strong>
    </button>)}</div>
  </section>
}
