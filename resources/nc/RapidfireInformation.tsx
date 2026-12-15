import { boot, formatNumber as n, t } from './api'
import type { TechnologyObject } from './types'
import s from './app.module.css'

export default function RapidfireInformation({ objectId, objects, select, busy }: {
  objectId: number; objects: Record<number, TechnologyObject>; select: (id: number) => void; busy: boolean
}) {
  const decimal = new Intl.NumberFormat(boot.locale, { maximumFractionDigits: 2 })
  const against = (objects[objectId]?.rapidfire ?? []).filter(item => item.amount > 1 && objects[item.id])
  const from = Object.values(objects).flatMap(object => (object.rapidfire ?? []).filter(item => item.id === objectId && item.amount > 1).map(item => ({ id: object.id, amount: item.amount })))
  return <section>
    {([['unitRapidAgainst', against], ['unitRapidFrom', from]] as const).map(([label, list]) => <section className={s.unitRapidfire} key={label}>
      <h3>{t(label)}</h3>
      {!list.length ? <p className={s.muted}>{t('unitNoRapidfire')}</p> : <div className={s.tableScroll} role="region" tabIndex={0} aria-label={t(label)}>
        <table className={s.infoTable}>
          <thead><tr><th scope="col">{t('unitTarget')}</th><th scope="col">{t('unitRapidAmount')}</th><th scope="col">{t('unitRapidChance')}</th></tr></thead>
          <tbody>{list.map(item => <tr key={item.id}><th scope="row"><button className={s.requirementLink} disabled={busy} onClick={() => select(item.id)}>{objects[item.id].title}</button></th><td>{n(item.amount)}</td>
            {/* 与 GameObjectRapidfire 一致：先将单发停止概率向下取两位，再取补数。 */}
            <td>{decimal.format(100 - Math.floor((100 / item.amount) * 100) / 100)}%</td></tr>)}</tbody>
        </table>
      </div>}
    </section>)}
  </section>
}
