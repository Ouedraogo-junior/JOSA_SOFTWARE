import { Navigate, useNavigate } from 'react-router-dom'
import { Icon } from '../../../shared/ui/Icon'
import { useSession } from '../auth/session'
import './structure.css'

const ROLE_LABEL = { admin: 'Administrateur', agent: 'Agent' } as const

/** Choix de la structure quand l'utilisateur en a plusieurs. */
export function StructurePickerPage() {
  const { session, selectStructure, logout } = useSession()
  const navigate = useNavigate()

  if (!session) return <Navigate to="/connexion" replace />

  return (
    <div className="picker">
      <h1>Choisir une structure</h1>
      <p className="muted">Vous travaillez pour plusieurs structures. Leurs données restent séparées.</p>

      {session.structures.length === 0 && session.user.is_platform_admin ? null : session.structures.length === 0 ? (
        <div className="alert alert-info">
          Votre compte n'est rattaché à aucune structure. Contactez l'administrateur.
        </div>
      ) : (
        <ul className="picker-list">
          {session.structures.map((s) => (
            <li key={s.id}>
              <button
                className="picker-item card"
                onClick={() => {
                  selectStructure(s.id)
                  navigate('/', { replace: true })
                }}
              >
                <span className="picker-logo" style={{ background: s.brand_color ?? 'var(--brand)' }}>
                  {s.logo_url ? <img src={s.logo_url} alt="" /> : <Icon name="building" />}
                </span>
                <span className="picker-text">
                  <b>{s.name}</b>
                  <span className="muted small">{s.support ? 'Accès du support FasoDev' : ROLE_LABEL[s.role]}</span>
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}

      {session.user.is_platform_admin && (
        <button className="btn" onClick={() => navigate('/admin')}><Icon name="shield" /> Administration de la plateforme</button>
      )}
      <button className="btn btn-ghost" onClick={() => logout()}>
        <Icon name="logout" /> Se déconnecter
      </button>
    </div>
  )
}
