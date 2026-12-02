import { useNavigate } from 'react-router-dom'
import { frDate, todayIso } from '../../../shared/lib/format'
import { Icon, type IconName } from '../../../shared/ui/Icon'
import { useExpenseSummary } from '../../expenses/api'
import { useSession } from '../auth/session'
import { useAlerts } from '../layout/alerts'
import './home.css'

/**
 * Tableau de bord, version provisoire : en-tête, actions rapides et alertes de la maquette.
 * Les indicateurs des marchés (en préparation, soumis, gagnés, taux de réussite) arrivent en partie 10.
 */
export function HomePage() {
  const { session, structure } = useSession()
  const navigate = useNavigate()
  const isAdmin = structure?.role === 'admin'
  const alerts = useAlerts()
  const summary = useExpenseSummary()
  const pending = summary.data?.statuses.pending.count ?? 0
  const firstName = session?.user.name.split(' ')[0]

  const actions: { icon: IconName; label: string; to: string; extra?: string }[] = [
    { icon: 'folder', label: 'Nouveau marché public', to: '/marches/public?nouveau=1' },
    { icon: 'cart', label: 'Nouvelle commande privée', to: '/prives' },
    { icon: 'wallet', label: 'Nouvelle dépense', to: '/depenses?nouvelle=1' },
    { icon: 'doc', label: 'Générer un document', to: '/documents' },
    isAdmin
      ? { icon: 'check', label: 'Valider les demandes', to: '/depenses/validation', extra: pending ? `${pending} en attente` : undefined }
      : { icon: 'check', label: 'Mes demandes de dépenses', to: '/depenses?filtre=miennes' },
    { icon: 'search', label: 'Rechercher un marché', to: '/marches/public' },
  ]

  return (
    <div className="home">
      <div className="resource-head">
        <div>
          <h1>Bonjour, {firstName}</h1>
          <p className="muted">Voici l'état de l'activité de {structure?.acronym ?? structure?.name} au {frDate(todayIso())}.</p>
        </div>
      </div>

      <div className="home-grid">
        <section className="card home-panel">
          <div className="card-h"><h3>Actions rapides</h3></div>
          <div className="quick-actions">
            {actions.map((a) => (
              <button key={a.label} onClick={() => navigate(a.to)}>
                <span className="qa-ic"><Icon name={a.icon} /></span>
                <b>{a.label}</b>
                {a.extra && <span className="badge badge-dot badge-accent">{a.extra}</span>}
              </button>
            ))}
          </div>
        </section>

        <section className="card home-panel">
          <div className="card-h">
            <h3>Alertes</h3>
            <span className="muted small">{alerts.data ? (alerts.data.length ? `${alerts.data.length} à traiter` : 'Rien à signaler') : ''}</span>
          </div>
          {alerts.data?.length ? (
            <ul className="home-alerts">
              {alerts.data.map((a) => (
                <li key={a.key}>
                  <button onClick={() => a.link && navigate(a.link)}>
                    <span className={`bell-ic tone-${a.tone}`}><Icon name={a.icon} /></span>
                    <span className="bell-text">
                      <b>{a.title}</b>
                      {a.subtitle && <span>{a.subtitle}</span>}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <p className="muted small home-empty">{alerts.isLoading ? 'Chargement…' : 'Aucune alerte pour le moment.'}</p>
          )}
        </section>
      </div>
    </div>
  )
}
