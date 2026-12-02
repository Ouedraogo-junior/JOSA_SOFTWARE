import { Link } from 'react-router-dom'
import { useList } from '../../shared/api/resources'
import { frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { useSession } from '../core/auth/session'
import { STATUS_TONE, type MarketSummary } from '../markets/api'
import { docUrl } from './api'
import './document.css'

/** Centre de documents : les documents de chaque marché en un clic, et l'accès aux modèles. */
export function DocumentsHome() {
  const { structure } = useSession()
  const list = useList<MarketSummary>('/markets', { per_page: 100 })
  const markets = list.data?.data ?? []

  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Documents</h1>
          <p className="muted">Lettres et bordereaux générés avec l'en-tête de la structure, prêts à imprimer.</p>
        </div>
        {structure?.role === 'admin' && (
          <Link to="/parametres/modeles" className="btn"><Icon name="edit" /> Modèles de lettres</Link>
        )}
      </div>

      {list.isLoading ? <div className="resource-loading"><div className="spinner" /></div> : markets.length === 0 ? (
        <div className="empty card"><p>Aucun marché : les documents se génèrent à partir d'un marché.</p></div>
      ) : (
        <ul className="docs-home">
          {markets.map((m) => (
            <li key={m.id} className="card docs-home-card">
              <div className="row-main">
                <Link to={`/marches/public/${m.id}/documents`} className="strong">{m.title}</Link>
                <span className="muted small">
                  <b>{m.authority?.acronym ?? m.authority?.name}</b> · {m.notice_reference ?? '—'} · dépôt {frDate(m.deposit_deadline)}
                </span>
              </div>
              <div className="docs-home-links">
                <span className={`badge badge-dot ${STATUS_TONE[m.status] ?? ''}`}>{m.status_label}</span>
                <Link className="btn btn-sm" to={docUrl(m.id, 'caution')}>Demande de caution</Link>
                <Link className="btn btn-sm" to={docUrl(m.id, 'offre_financiere')}>Offre financière</Link>
                <Link className="btn btn-sm" to={docUrl(m.id, 'offre_technique')}>Offre technique</Link>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
