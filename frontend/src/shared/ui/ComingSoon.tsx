import type { ReactNode } from 'react'
import { Icon, type IconName } from './Icon'

/** Encart d'une partie pas encore livrée (le menu reste celui de la maquette). */
export function ComingSoon({ icon, title, children }: { icon: IconName; title: string; children: ReactNode }) {
  return (
    <div className="card coming-soon">
      <span className="coming-soon-ic"><Icon name={icon} /></span>
      <h2>{title}</h2>
      <p className="muted">{children}</p>
    </div>
  )
}
