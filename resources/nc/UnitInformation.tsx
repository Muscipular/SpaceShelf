import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ApiError, boot, formatNumber as n, request, t } from './api'
import { Loading } from './components'
import type { TechnologyObject } from './types'
import s from './app.module.css'

interface Property { key: string; base: number; value: number; bonuses: { type: string; value: number; percentage: number }[] }
interface Properties { objectId: number; serverTime: number; properties: Property[] }

export default function UnitInformation({ planet, objectId, objects, select, busy }: {
  planet: number; objectId: number; objects: Record<number, TechnologyObject>; select: (id: number) => void; busy: boolean
}) {
  const query = useQuery({
    queryKey: ['nc', boot.user!.id, boot.locale, 'unit-properties', planet, objectId],
    queryFn: async ({ signal }) => {
      const result = (await request<{ data: Properties }>('/nc/api/unit-properties?' + new URLSearchParams({ planet_id: String(planet), object_id: String(objectId) }), { signal })).data
      if (result.objectId !== objectId) throw new ApiError(t('changed'), 409)
      return result
    },
    refetchInterval: () => document.hidden ? false : 30000, refetchIntervalInBackground: false,
    retry: (count, error) => !(error instanceof ApiError && error.status >= 400) && count < 1,
  })
  useEffect(() => {
    if (query.error instanceof ApiError && query.error.status === 401) location.replace('/nc/login?return=' + encodeURIComponent(location.pathname + location.search))
  }, [query.error])
  const data = query.error instanceof ApiError && [401, 403, 404].includes(query.error.status) ? undefined : query.data
  const stale = query.isError || !!data && Date.now() - query.dataUpdatedAt > 60000
  const decimal = new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 })
  const signed = (value: number) => (value > 0 ? '+' : '') + decimal.format(value)
  const engine = objects[objectId]?.engine
  const stages = engine ? [engine.base, ...engine.upgrades] : []
  const activeStage = stages.reduce((active, stage, index) => index > 0 && (objects[stage.id]?.level ?? 0) >= stage.level ? index : active, 0)
  return <section>
    {query.error && <p className={s.error} role="alert">{query.error.message} <button disabled={query.isFetching} onClick={() => void query.refetch()}>{t('refresh')}</button></p>}
    {stale && data && <p className={s.warning}>{t('stale')}</p>}
    {query.isPending && <Loading rows={5} variant="table" />}
    {data && <>
      <div className={s.tableScroll} role="region" tabIndex={0} aria-label={t('unitTechnicalData')}>
        <table className={s.infoTable}>
          <thead><tr><th scope="col">{t('unitTechnicalData')}</th><th scope="col">{t('unitBase')}</th><th scope="col">{t('unitCurrent')}</th><th scope="col">{t('difference')}</th></tr></thead>
          <tbody>{data.properties.map(property => <tr key={property.key}><th scope="row">{t('unit_' + property.key)}</th><td>{n(property.base)}</td><td>{n(property.value)}</td><td>{signed(property.value - property.base)}</td></tr>)}</tbody>
        </table>
      </div>
      {data.properties.some(property => property.key === 'speed') && <p className={s.small}>{t('unitTravelNote')}</p>}
      {data.properties.some(property => property.bonuses.some(bonus => bonus.value !== 0)) && <details className={s.details}>
        <summary>{t('unitBonuses')}</summary>
        {data.properties.filter(property => property.bonuses.some(bonus => bonus.value !== 0)).map(property => <div className={s.unitBonus} key={property.key}>
          <strong>{t('unit_' + property.key)}</strong>
          {property.bonuses.filter(bonus => bonus.value !== 0).map((bonus, index) => <div className={s.settingRow} key={index}><span>{t('unitBonus_' + bonus.type)} · {signed(bonus.percentage)}%</span><span>{signed(bonus.value)}</span></div>)}
        </div>)}
      </details>}
    </>}
    {!!stages.length && <details className={s.details}>
      <summary>{t('unitEngine')} · {objects[stages[activeStage].id]?.title}</summary>
      <div className={s.tableScroll} role="region" tabIndex={0} aria-label={t('unitEngine')}>
        <table className={s.infoTable}>
          <thead><tr><th scope="col">{t('unitEngine')}</th><th scope="col">{t('currentLevel')} / {t('techRequiredLevel')}</th><th scope="col">{t('unitBaseSpeed')}</th><th scope="col">{t('unitEngineStatus')}</th></tr></thead>
          <tbody>{stages.map((stage, index) => {
            const current = objects[stage.id]?.level ?? 0
            return <tr key={index} className={index === activeStage && current >= stage.level ? s.highlightRow : ''}>
              <th scope="row"><button className={s.requirementLink} disabled={busy} onClick={() => select(stage.id)}>{objects[stage.id]?.title}</button></th>
              <td className={current < stage.level ? s.warning : ''}>{n(current)} / {n(stage.level)}</td>
              <td>{stage.baseSpeed === null ? t('unitKeepBase') : n(stage.baseSpeed)}</td>
              <td>{t(current < stage.level ? 'techLevelMissing' : index === activeStage ? 'unitEngineActive' : 'techLevelMet')}</td>
            </tr>
          })}</tbody>
        </table>
      </div>
    </details>}
  </section>
}
