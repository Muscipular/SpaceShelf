import { useId, useRef, useState, type ReactNode } from 'react'
import { t } from './api'
import s from './app.module.css'

export default function InformationTabs({ requirements, effects, levels, rapidfire, action }: { requirements: ReactNode; effects?: ReactNode; levels?: ReactNode; rapidfire?: ReactNode; action?: ReactNode }) {
  const id = useId()
  const buttons = useRef<(HTMLButtonElement | null)[]>([])
  const tabs = [
    { key: 'requirements', label: 'requirementsTitle', content: requirements },
    ...(effects ? [{ key: 'effects', label: 'effectComparison', content: effects }] : []),
    ...(levels ? [{ key: 'levels', label: 'levelComparison', content: levels }] : []),
    ...(rapidfire ? [{ key: 'rapidfire', label: 'unitRapidfire', content: rapidfire }] : []),
  ]
  const [selected, setSelected] = useState(effects ? 'effects' : 'requirements')
  const active = tabs.find(tab => tab.key === selected) ?? tabs[0]
  return <section className={s.informationTabs}>
    <div className={s.informationTabBar}>
      <div className={s.tabs} role="tablist" aria-label={t('unitTechnicalData')}>
        {tabs.map((tab, index) => <button key={tab.key} ref={node => { buttons.current[index] = node }} type="button" role="tab"
          id={id + '-' + tab.key} aria-controls={id + '-panel'} aria-selected={active.key === tab.key} tabIndex={active.key === tab.key ? 0 : -1}
          className={active.key === tab.key ? s.selectedTab : ''} onClick={() => setSelected(tab.key)} onKeyDown={event => {
            let next = index
            if (event.key === 'ArrowRight') next = (index + 1) % tabs.length
            else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length
            else if (event.key === 'Home') next = 0
            else if (event.key === 'End') next = tabs.length - 1
            else return
            event.preventDefault(); setSelected(tabs[next].key); buttons.current[next]?.focus()
          }}>{t(tab.label)}</button>)}
      </div>
      {action}
    </div>
    <div role="tabpanel" id={id + '-panel'} aria-labelledby={id + '-' + active.key} tabIndex={0}>{active.content}</div>
  </section>
}
