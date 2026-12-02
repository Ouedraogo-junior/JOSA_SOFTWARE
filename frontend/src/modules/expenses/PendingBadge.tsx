import { useSession } from '../core/auth/session'
import { useExpenseSummary } from './api'

/** Pastille du menu : nombre de demandes à valider (administrateur, comme dans la maquette). */
export function PendingBadge() {
  const { structure } = useSession()
  const isAdmin = structure?.role === 'admin'
  const summary = useExpenseSummary(isAdmin)
  const n = summary.data?.statuses.pending.count ?? 0
  return isAdmin && n > 0 ? <i className="nav-count" aria-label={`${n} à valider`}>{n}</i> : null
}
