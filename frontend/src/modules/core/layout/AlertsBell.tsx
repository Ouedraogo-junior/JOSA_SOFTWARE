import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Icon } from '../../../shared/ui/Icon'
import { useAlerts } from './alerts'

/** Cloche de la barre du haut, comme dans la maquette. */
export function AlertsBell() {
  const alerts = useAlerts()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)
  const list = alerts.data ?? []

  useEffect(() => {
    if (!open) return
    const close = (e: MouseEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === 'Escape' : !ref.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('mousedown', close)
      document.removeEventListener('keydown', close)
    }
  }, [open])

  return (
    <div className="bell" ref={ref}>
      <button className="iconbtn" onClick={() => setOpen((o) => !o)} title="Alertes"
        aria-label={list.length ? `Alertes (${list.length})` : 'Alertes'} aria-expanded={open}>
        <Icon name="bell" />
        {list.length > 0 && <span className="dot">{list.length > 99 ? '99+' : list.length}</span>}
      </button>
      {open && (
        <div className="popover bell-popover" role="dialog" aria-label="Alertes">
          <div className="bell-head">
            <b>Alertes</b>
            <span className="muted small">{list.length ? `${list.length} à traiter` : 'Rien à signaler'}</span>
          </div>
          {list.length === 0 ? (
            <p className="muted small bell-empty">Aucune alerte pour le moment.</p>
          ) : (
            <ul className="bell-list">
              {list.map((a) => (
                <li key={a.key}>
                  <button onClick={() => {
                    setOpen(false)
                    if (a.link) navigate(a.link)
                  }}>
                    <span className={`bell-ic tone-${a.tone}`}><Icon name={a.icon} /></span>
                    <span className="bell-text">
                      <b>{a.title}</b>
                      {a.subtitle && <span>{a.subtitle}</span>}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}
