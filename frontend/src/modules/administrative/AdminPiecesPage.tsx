import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import { frDate, relativeDays } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { useSession } from '../core/auth/session'
import { pieces } from './configs'
import { StatusBadge } from './StatusBadge'
import './administrative.css'

interface OverviewRow {
  type: { id: number; code: string; name: string; validity_days: number | null; default_cost: number | null }
  piece: { id: number; issued_at: string; expires_at: string | null; file: { url: string } | null } | null
  status: string
  days_left: number | null
}

/** Situation des pièces exigées au dépôt, puis l'historique complet. */
export function AdminPiecesPage({ embedded = false }: { embedded?: boolean }) {
  const { structure } = useSession()
  const isAdmin = structure?.role === 'admin'
  const [createWith, setCreateWith] = useState<Record<string, unknown> | null>(null)
  const overview = useQuery({
    queryKey: ['/company-admin-pieces', 'overview'],
    queryFn: async () => (await api.get<OverviewRow[]>('/company-admin-pieces/overview')).data,
  })

  const problems = (overview.data ?? []).filter((r) => ['expiree', 'manquante', 'expire_bientot'].includes(r.status)).length

  return (
    <div className="pieces">
      <div className="resource-head">
        <div>
          {embedded ? <h2>Pièces administratives</h2> : <h1>Pièces administratives</h1>}
          <p className="muted">
            {overview.data
              ? problems
                ? `${problems} pièce${problems > 1 ? 's' : ''} à renouveler ou à obtenir.`
                : 'Toutes les pièces sont valides.'
              : 'Situation des pièces exigées au dépôt des offres.'}
          </p>
        </div>
      </div>

      {overview.isError && <div className="alert alert-error">{errorMessage(overview.error)}</div>}

      <ul className="piece-grid">
        {(overview.data ?? []).map((row) => (
          <li key={row.type.id} className={`piece-card card piece-${row.status}`}>
            <div className="piece-top">
              <span className="piece-code">{row.type.code}</span>
              <StatusBadge status={row.status} />
            </div>
            <p className="piece-name">{row.type.name}</p>
            <p className="muted small piece-dates">
              {row.piece
                ? row.piece.expires_at
                  ? `Expire le ${frDate(row.piece.expires_at)} (${relativeDays(row.days_left)})`
                  : `Obtenue le ${frDate(row.piece.issued_at)}`
                : 'Aucune pièce enregistrée'}
            </p>
            <div className="piece-actions">
              {row.piece?.file && (
                <a className="btn btn-ghost" href={row.piece.file.url} target="_blank" rel="noopener">
                  <Icon name="paperclip" /> Voir
                </a>
              )}
              {isAdmin && (
                <button className="btn" onClick={() => setCreateWith({ admin_piece_type_id: row.type.id, cost: row.type.default_cost })}>
                  <Icon name="plus" /> {row.piece ? 'Renouveler' : 'Ajouter'}
                </button>
              )}
            </div>
          </li>
        ))}
      </ul>

      <ResourcePage config={pieces} embedded createWith={createWith} />
    </div>
  )
}
