import { useEffect, useRef, type ReactNode } from 'react'
import { Icon } from './Icon'
import './ui.css'

interface SheetProps {
  title: string
  onClose: () => void
  children: ReactNode
  footer?: ReactNode
  /** Fenêtre large sur ordinateur (tableaux). */
  wide?: boolean
}

/**
 * Panneau de formulaire : glisse du bas sur téléphone (plein écran),
 * s'affiche en fenêtre centrée sur ordinateur. Échap ou le fond le ferment.
 */
export function Sheet({ title, onClose, children, footer, wide }: SheetProps) {
  const panel = useRef<HTMLDivElement>(null)
  const close = useRef(onClose)
  useEffect(() => {
    close.current = onClose
  })

  // Une seule fois à l'ouverture : focus sur le premier champ, Échap pour fermer.
  useEffect(() => {
    const previous = document.activeElement as HTMLElement | null
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close.current()
    document.addEventListener('keydown', onKey)
    document.body.classList.add('no-scroll')
    panel.current?.querySelector<HTMLElement>('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true })
    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.classList.remove('no-scroll')
      previous?.focus?.()
    }
  }, [])

  return (
    <div className="sheet-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`sheet${wide ? ' sheet-wide' : ''}`} role="dialog" aria-modal="true" aria-label={title} ref={panel}>
        <header className="sheet-head">
          <h2>{title}</h2>
          <button type="button" className="btn btn-ghost icon-btn" onClick={onClose} aria-label="Fermer">
            <Icon name="close" />
          </button>
        </header>
        <div className="sheet-body">{children}</div>
        {footer && <footer className="sheet-foot">{footer}</footer>}
      </div>
    </div>
  )
}
