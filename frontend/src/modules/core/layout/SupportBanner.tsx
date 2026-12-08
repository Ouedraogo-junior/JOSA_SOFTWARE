import { useNavigate } from 'react-router-dom'
import { api } from '../../../shared/api/client'
import { Icon } from '../../../shared/ui/Icon'
import { useSession } from '../auth/session'
import '../../platform/platform.css'

/** Mode support FasoDev : rappel permanent, sortie en un clic (l'accès est fermé). */
export function SupportBanner() {
  const { structure, refresh } = useSession()
  const navigate = useNavigate()
  if (!structure?.support) return null
  const until = structure.support_until ? new Date(structure.support_until).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : null

  return (
    <div className="support-banner" role="status">
      <span><Icon name="shield" className="icon icon-sm" /> <b>Mode support FasoDev</b> — vous agissez dans {structure.acronym ?? structure.name} comme administrateur{until ? `, jusqu'à ${until}` : ''}. Cet accès est visible par la structure.</span>
      <button className="btn btn-sm" onClick={async () => {
        await api.delete(`/admin/structures/${structure.id}/support`).catch(() => undefined)
        await refresh()
        navigate('/admin', { replace: true })
      }}>Quitter le mode support</button>
    </div>
  )
}
