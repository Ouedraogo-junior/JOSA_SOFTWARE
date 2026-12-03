import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { Icon, type IconName } from '../../../shared/ui/Icon'
import { docSearch } from '../../documents/api'

/** Carte latérale de la maquette (titre + contenu). */
export function SideCard({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="card step-card">
      <div className="card-h"><h3>{title}</h3></div>
      <div className="card-b">{children}</div>
    </section>
  )
}

/** Panneau d'une étape fermée : réservée à l'administrateur, pas encore atteinte, ou à venir. */
export function LockPane({ icon, title, children, action }: { icon: IconName; title: string; children: ReactNode; action?: ReactNode }) {
  return (
    <div className="card lockpane">
      <div className="lockpane-ic"><Icon name={icon} /></div>
      <h3>{title}</h3>
      <p className="muted">{children}</p>
      {action}
    </div>
  )
}

/** Boutons du bas d'une étape, comme dans la maquette. */
export function StepFoot({ done, busy, onSave, extra }: {
  done: boolean
  busy: boolean
  onSave: (complete: boolean) => void
  extra?: ReactNode
}) {
  return (
    <div className="step-foot">
      {extra}
      {done ? (
        <button type="button" className="btn" disabled={busy} onClick={() => onSave(false)}>
          <Icon name="check" /> Enregistrer les modifications
        </button>
      ) : (
        <>
          <button type="button" className="btn" disabled={busy} onClick={() => onSave(false)}>Enregistrer</button>
          <button type="button" className="btn btn-primary" disabled={busy} onClick={() => onSave(true)}>
            Enregistrer et passer à l'étape suivante <Icon name="arrowRight" />
          </button>
        </>
      )}
    </div>
  )
}

/** Badge d'état d'une étape dans l'en-tête de sa carte. */
export function StepBadge({ done, label, tone }: { done: boolean; label?: string; tone?: string }) {
  if (label) return <span className={`badge badge-dot ${tone ?? 'badge-grey'}`}>{label}</span>
  return done
    ? <span className="badge badge-dot badge-green">Terminée</span>
    : <span className="badge badge-dot badge-grey">À faire</span>
}

/** Documents de l'étape (maquette « docbtn ») : ouvrent l'aperçu prêt à imprimer. */
export function DocButtons({ marketId, docs }: { marketId: number; docs: [string, string, string, Record<string, number | undefined>?][] }) {
  return (
    <div className="doclist">
      {docs.map(([title, sub, type, params]) => (
        <Link key={`${type}-${title}`} to={{ search: docSearch(type, params) }} className="docbtn" data-market={marketId}>
          <span className="ic"><Icon name="doc" /></span>
          <span><b>{title}</b><span>{sub}</span></span>
        </Link>
      ))}
    </div>
  )
}

/** Compte à rebours de la maquette (jours restants + date). */
export function Countdown({ days, date, label }: { days: number | null; date: string; label: string }) {
  if (days === null) return <p className="muted small">Date non renseignée.</p>
  return (
    <div className={`count-down${days < 0 ? ' late' : ''}`}>
      <div>
        <b>{Math.abs(days)}</b>
        <span>{days < 0 ? 'jours dépassés' : 'jours restants'}</span>
      </div>
      <div className="alt">
        <b>{date}</b>
        <span>{label}</span>
      </div>
    </div>
  )
}
