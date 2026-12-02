import type { ReactNode } from 'react'
import { Icon, type IconName } from '../../../shared/ui/Icon'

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

/** Documents générés en partie 5 : affichés comme dans la maquette, sans action pour l'instant. */
export function DocButtons({ docs }: { docs: [string, string][] }) {
  return (
    <div className="doclist">
      {docs.map(([title, sub]) => (
        <button key={title} type="button" className="docbtn" disabled title="Arrive avec la partie 5 (Documents)">
          <span className="ic"><Icon name="doc" /></span>
          <span><b>{title}</b><span>{sub}</span></span>
        </button>
      ))}
      <p className="muted tiny">La génération des documents arrive avec la partie 5, une fois les modèles mis au point avec le client.</p>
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
