import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { api } from '../../../shared/api/client'
import { frDate, todayIso } from '../../../shared/lib/format'
import { Icon, type IconName } from '../../../shared/ui/Icon'
import { STATUS_TONE } from '../../markets/api'
import { ORDER_TONE, type OrderStatus } from '../../orders/api'
import { useSession } from '../auth/session'
import { useAlerts } from '../layout/alerts'
import './home.css'

interface DashboardData {
  period: { key: string; label: string; from: string | null; to: string }
  periods: { key: string; label: string }[]
  sections: {
    markets: {
      preparation: number; submitted: number; awaiting_result: number; in_execution: number; in_payment: number; late: number
      won: number; lost: number; success_rate: number | null; unpaid_invoices: number; pending_registrations: number; pending_receipts: number
      current: { id: number; acronym: string; title: string; step_number: number; step_title: string; progress: number; status: string; status_label: string
        flag: { tone: string; text: string } | null }[]
    }
    orders: {
      in_progress: number; to_deliver: number; unpaid_invoices: number; paid_in_period: number; orders_in_period: number; pending_receipts: number
      recent: { id: number; client: string; order_type: 'locale' | 'exterieure'; ordered_on: string; status: OrderStatus; status_label: string }[]
    }
    expenses: { pending: number; approved_unpaid: number }
  }
}

/**
 * Tableau de bord (maquette, cahier des charges section 8) : état de l'activité sans montants,
 * actions rapides, marchés en cours, alertes et commandes privées.
 */
export function HomePage() {
  const { session, structure } = useSession()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const isAdmin = structure?.role === 'admin'
  const period = params.get('periode') ?? 'annee'
  const dash = useQuery({
    queryKey: ['/dashboard', period],
    queryFn: async () => (await api.get<DashboardData>('/dashboard', { params: { period } })).data,
  })
  const alerts = useAlerts()
  const d = dash.data?.sections
  const m = d?.markets
  const o = d?.orders
  const firstName = session?.user.name.split(' ')[0]
  const validations = d ? d.expenses.pending + (isAdmin ? m!.pending_registrations + m!.pending_receipts + o!.pending_receipts : 0) : 0
  const unpaid = d ? m!.unpaid_invoices + o!.unpaid_invoices : 0

  const actions: { icon: IconName; label: string; to: string; extra?: string }[] = [
    { icon: 'folder', label: 'Nouveau marché public', to: '/marches/public?nouveau=1' },
    { icon: 'cart', label: 'Nouvelle commande privée', to: '/prives?nouveau=1' },
    { icon: 'wallet', label: 'Nouvelle dépense', to: '/depenses?nouvelle=1' },
    { icon: 'doc', label: 'Générer un document', to: '/documents' },
    isAdmin
      ? { icon: 'check', label: 'Valider les demandes', to: '/depenses/validation', extra: validations ? `${validations} en attente` : undefined }
      : { icon: 'check', label: 'Mes demandes de dépenses', to: '/depenses?filtre=miennes', extra: d?.expenses.pending ? `${d.expenses.pending} en attente` : undefined },
    { icon: 'search', label: 'Rechercher un marché', to: '/marches/public' },
  ]

  const kpi = (icon: IconName, tone: string, label: string, value: string | number, sub: React.ReactNode, to: string) => (
    <Link to={to} className="card kpi kpi-link">
      <span className={`kpi-ic tone-${tone}`}><Icon name={icon} /></span>
      <div>
        <div className="kpi-lab">{label}</div>
        <b>{dash.isLoading ? '…' : value}</b>
        <span>{sub}</span>
      </div>
    </Link>
  )

  return (
    <div className="home">
      <div className="resource-head">
        <div>
          <h1>Bonjour, {firstName}</h1>
          <p className="muted">Voici l'état de l'activité de {structure?.acronym ?? structure?.name} au {frDate(todayIso())}.</p>
        </div>
        <div className="home-head-actions">
          <label className="period">
            <Icon name="clock" />
            <select value={period} aria-label="Période des indicateurs" onChange={(e) => setParams(e.target.value === 'annee' ? {} : { periode: e.target.value }, { replace: true })}>
              {(dash.data?.periods ?? [{ key: 'annee', label: 'Cette année' }]).map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}
            </select>
          </label>
          <button className="btn btn-primary resource-add" onClick={() => navigate('/marches/public?nouveau=1')}><Icon name="plus" /> <span>Nouveau marché public</span></button>
        </div>
      </div>

      <div className="kpis kpis-4">
        {kpi('folder', 'blue', 'En préparation', m?.preparation ?? 0, 'dossiers en cours de montage', '/marches/public?statut=preparation')}
        {kpi('send', 'amber', 'Soumis', (m?.submitted ?? 0) + (m?.awaiting_result ?? 0),
          m ? `${m.submitted} déposé(s) · ${m.awaiting_result} résultat(s) attendu(s)` : 'en attente de résultat', '/marches/public?statut=soumis,resultat_attendu,en_recours')}
        {kpi('truck', 'orange', 'Gagnés en cours', (m?.in_execution ?? 0) + (m?.in_payment ?? 0),
          m?.late ? <span className="text-bad">dont {m.late} en retard d'exécution</span> : `${m?.in_payment ?? 0} en paiement · aucun retard`, '/marches/public?statut=gagne,en_execution,paiement')}
        {kpi('flag', 'green', 'Taux de réussite', m?.success_rate === null || m?.success_rate === undefined ? '—' : `${m.success_rate} %`,
          m ? `${m.won} gagné(s) · ${m.lost} perdu(s) · ${dash.data!.period.label.toLowerCase()}` : '', '/marches/public')}
      </div>

      <div className="home-follow">
        <Link to={isAdmin ? '/depenses/validation' : '/depenses?filtre=miennes'} className={`follow${validations ? ' is-on' : ''}`}>
          <Icon name="check" /><b>{validations}</b><span>{isAdmin ? 'validation(s) en attente' : 'demande(s) en attente'}</span>
        </Link>
        <Link to="/marches/public?statut=paiement" className={`follow${unpaid ? ' is-on' : ''}`}>
          <Icon name="wallet" /><b>{unpaid}</b><span>facture(s) en attente de paiement</span>
        </Link>
        <Link to="/prives" className="follow">
          <Icon name="cart" /><b>{o?.in_progress ?? 0}</b><span>commande(s) privée(s) en cours{o?.to_deliver ? ` · ${o.to_deliver} à livrer` : ''}</span>
        </Link>
      </div>

      <div className="home-grid">
        <div className="home-col">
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
              <h3>Marchés en cours</h3>
              <Link to="/marches/public" className="small">Voir tout <Icon name="arrowRight" className="icon icon-sm" /></Link>
            </div>
            {m?.current.length ? (
              <ul className="home-markets">
                {m.current.map((x) => (
                  <li key={x.id}>
                    <Link to={`/marches/public/${x.id}`}>
                      <span className="hm-main">
                        <b>{x.acronym}</b>
                        <span className="hm-title">{x.title}</span>
                      </span>
                      <span className="hm-step">
                        <span className="small">{x.step_number}. {x.step_title}</span>
                        <span className="progress"><i style={{ width: `${x.progress}%` }} /></span>
                      </span>
                      <span className="hm-status">
                        <span className={`badge badge-dot ${STATUS_TONE[x.status] ?? ''}`}>{x.status_label}</span>
                        {x.flag && <span className={`hm-flag flag-${x.flag.tone}`}>{x.flag.text}</span>}
                      </span>
                    </Link>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="muted small home-empty">{dash.isLoading ? 'Chargement…' : 'Aucun marché en cours.'}</p>
            )}
          </section>
        </div>

        <div className="home-col">
          <section className="card home-panel">
            <div className="card-h">
              <h3>Alertes</h3>
              <span className="muted small">{alerts.data ? (alerts.data.length ? `${alerts.data.length} à traiter` : 'Rien à signaler') : ''}</span>
            </div>
            {alerts.data?.length ? (
              <ul className="home-alerts">
                {alerts.data.slice(0, 8).map((a) => (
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
            {(alerts.data?.length ?? 0) > 8 && <p className="tiny muted home-more">Et {alerts.data!.length - 8} autre(s) dans la cloche.</p>}
          </section>

          <section className="card home-panel">
            <div className="card-h">
              <h3>Commandes privées</h3>
              <Link to="/prives" className="small">Voir</Link>
            </div>
            {o?.recent.length ? (
              <ul className="home-alerts">
                {o.recent.map((c) => (
                  <li key={c.id}>
                    <button onClick={() => navigate(`/prives/${c.id}`)}>
                      <span className="bell-ic tone-blue"><Icon name="cart" /></span>
                      <span className="bell-text grow">
                        <b>{c.client}</b>
                        <span>{c.order_type === 'locale' ? 'Locale' : 'Extérieure'} · {frDate(c.ordered_on)}</span>
                      </span>
                      <span className={`badge badge-dot ${ORDER_TONE[c.status]}`}>{c.status_label}</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="muted small home-empty">{dash.isLoading ? 'Chargement…' : 'Aucune commande pour le moment.'}</p>
            )}
            {o && <p className="tiny muted home-more">{o.orders_in_period} commande(s) {dash.data!.period.label.toLowerCase()}, dont {o.paid_in_period} payée(s).</p>}
          </section>
        </div>
      </div>
    </div>
  )
}
