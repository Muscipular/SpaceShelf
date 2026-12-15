import { useMemo, useState, type ReactNode } from 'react'
import { boot, formatNumber as n, t } from './api'
import { Empty, Modal } from './components'
import { directRequirementsMet, technologyTree, type TechnologyNode } from './technology-state'
import type { BuildingContext, TechnologyKind, TechnologyObject } from './types'
import s from './app.module.css'
import ResearchComparison from './ResearchComparison'
import BuildingComparison from './BuildingComparison'
import InformationTabs from './InformationTabs'
import UnitInformation from './UnitInformation'
import RapidfireInformation from './RapidfireInformation'

const groups: [TechnologyKind, string][] = [['building', 'resources'], ['station', 'facilities'], ['research', 'research'], ['ship', 'shipyard'], ['defense', 'defense']]

function Branch({ node, select, busy }: { node: TechnologyNode; select: (id: number) => void; busy: boolean }) {
  const { object, required, children } = node
  const met = required === null || object.level >= required
  return <li className={met ? s.techBranchMet : s.techBranchMissing}>
    <button className={`${s.techNode} ${required === null ? s.techRoot : met ? s.techMet : s.techMissing}`} disabled={busy} onClick={() => select(object.id)}>
      <strong>{object.title}</strong>
      <span>{required === null ? t(object.unit ? 'quantity' : 'level') + ' ' + n(object.level)
        : t('level') + ' ' + n(object.level) + ' / ' + n(required) + ' · ' + t(met ? 'techLevelMet' : 'techLevelMissing')}</span>
      {!object.planetAllowed && <small>{t('techPlanetUnavailable')}</small>}
    </button>
    {children.length > 0 && <ul>{children.map((child, index) => <Branch key={child.object.id + ':' + index} node={child} select={select} busy={busy} />)}</ul>}
  </li>
}

export default function TechnologyTree({ planet, buildingContext, objects, selectedId, select, close, detail, original, back, busy, notification }: {
  planet: number; buildingContext?: BuildingContext; objects: Record<number, TechnologyObject>; selectedId: number; select: (id: number) => void; close: () => void
  detail: (object: TechnologyObject) => void; original: (destination: string) => string; back?: () => void; busy: boolean; notification?: ReactNode
}) {
  const [search, setSearch] = useState('')
  const [group, setGroup] = useState<TechnologyKind | 'all'>('all')
  const [pickerOpen, setPickerOpen] = useState(false)
  const selected = objects[selectedId]
  const graph = useMemo(() => {
    try { return technologyTree(objects, selectedId) } catch { return null }
  }, [objects, selectedId])
  const available = Object.values(objects).filter(object => (group === 'all' || object.kind === group)
    && object.title.toLocaleLowerCase(boot.locale).includes(search.trim().toLocaleLowerCase(boot.locale)))
  const unlocks = Object.values(objects).filter(object => object.requirements.some(item => item.id === selectedId))
  const canOpenDetail = selected?.planetAllowed
  const hasLevels = !!selected && !!(selected.astrophysics || selected.plasma || selected.buildingInfo && buildingContext)
  const comparisons = (mode: 'effects' | 'levels') => <>
    <ResearchComparison object={selected} mode={mode} />
    <BuildingComparison object={{ ...selected, target: selected.level + 1 }} mode={mode} context={buildingContext} percentage={buildingContext?.percentages?.[selected.id] ?? 1} />
  </>
  return <Modal title={t('techtree') + (selected ? ' · ' + selected.title : '')} className={s.technologyModal} onClose={close} busy={busy} notification={notification}>
    <div className={s.techToolbar}>
      {back && <button className={s.quiet} disabled={busy} onClick={back}>← {t('back')}</button>}
      <button disabled={busy} aria-expanded={pickerOpen} aria-controls="tech-picker" onClick={() => setPickerOpen(!pickerOpen)}>{t('techChoose')}</button>
      {canOpenDetail && <button disabled={busy} onClick={() => detail(selected)}>{t('techOpenDetail')}</button>}
    </div>
    {pickerOpen && <section className={s.techPicker} id="tech-picker">
      <input type="search" aria-label={t('searchObjects')} placeholder={t('searchObjects')} value={search} onChange={event => setSearch(event.target.value)} />
      <div className={s.techGroups} role="group" aria-label={t('filterObjects')}>
        {([['all', 'allObjects'], ...groups] as const).map(([value, label]) => <button key={value} aria-pressed={group === value} className={group === value ? s.techSelected : ''} onClick={() => setGroup(value)}>{t(label)}</button>)}
      </div>
      <div className={s.techChoices}>
        {available.map(object => <button disabled={busy} key={object.id} aria-pressed={selectedId === object.id} className={selectedId === object.id ? s.techSelected : ''} onClick={() => { select(object.id); setPickerOpen(false) }}>{object.title}</button>)}
        {!available.length && <Empty>{t('noMatchingObjects')}</Empty>}
      </div>
    </section>}
    {!selected || !graph ? <p role="alert" className={s.warning}>{t('changed')}</p> : <>
      <details className={s.descriptionDisclosure}><summary>{t('objectDescription')}</summary><p className={s.objectDescription}>{selected.descriptionLong || selected.description}</p></details>

      <InformationTabs key={selected.id} requirements={<>
      <div className={s.techStatus}>
        <span>{t(directRequirementsMet(selected, objects) ? 'techDirectMet' : 'techDirectMissing')}</span>
        {!selected.planetAllowed && <span className={s.warning}>{t('techPlanetUnavailable')}</span>}
        {!selected.classAllowed && <span className={s.warning}>{t('classRequired')}</span>}
      </div>
      <div className={s.techLayout}>
        <section><h3>{t('requirementsTitle')}</h3>
          <div className={s.techScroll} role="region" aria-label={t('techtree')} tabIndex={0}>
            <ul className={s.techTree}><Branch node={graph} select={select} busy={busy} /></ul>
          </div>
          {!graph.children.length && <Empty>{t('techNoRequirements')}</Empty>}
        </section>
        <section><h3>{t('techUnlocks')}</h3>
          {!unlocks.length && <Empty>{t('techNoUnlocks')}</Empty>}
          <div className={s.techUnlocks}>{unlocks.map(object => <button key={object.id} disabled={busy} onClick={() => select(object.id)}>
            <strong>{object.title}</strong>
            <span>{t('techRequiredLevel')} {object.requirements.find(item => item.id === selectedId)!.level}</span>
            <small>{t(directRequirementsMet(object, objects) ? 'techDirectMet' : 'techDirectMissing')}</small>
          </button>)}</div>
        </section>
      </div>
      </>} effects={selected.unit ? <UnitInformation planet={planet} objectId={selected.id} objects={objects} select={select} busy={busy} /> : hasLevels ? comparisons('effects') : undefined}
        levels={hasLevels ? comparisons('levels') : undefined}
        rapidfire={selected.unit ? <RapidfireInformation objectId={selected.id} objects={objects} select={select} busy={busy} /> : undefined} />
      {selected.unit && !canOpenDetail && selected.planetAllowed && <a className={s.textLink} href={original(selected.kind === 'defense' ? 'defense' : 'shipyard')}>{t('original')} · {t(selected.kind === 'defense' ? 'defense' : 'shipyard')} ↗</a>}
    </>}
  </Modal>
}
