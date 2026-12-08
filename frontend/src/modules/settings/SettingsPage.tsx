import { Navigate, NavLink, useParams } from 'react-router-dom'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { AdminPiecesPage } from '../administrative/AdminPiecesPage'
import { TemplatesTab } from '../documents/TemplatesTab'
import { litigations, staff } from '../administrative/configs'
import { AlertsTab } from './AlertsTab'
import { pieceTypes, users } from './configs'
import { SupportAccessCard } from './SupportAccessCard'
import { ListsTab } from './ListsTab'
import { RatesTab } from './RatesTab'
import { StructureTab } from './StructureTab'
import './settings.css'

/**
 * Onglets de la maquette (Entreprise, Taux, Listes, Alertes, Modèles de documents, Personnel, Utilisateurs),
 * plus « Pièces administratives » ajouté par le cahier des charges v0.2, placé à côté de Personnel.
 */
const TABS = [
  { key: 'entreprise', label: 'Entreprise' },
  { key: 'taux', label: 'Taux' },
  { key: 'listes', label: 'Listes' },
  { key: 'alertes', label: 'Alertes' },
  { key: 'modeles', label: 'Modèles de documents' },
  { key: 'personnel', label: 'Personnel' },
  { key: 'pieces', label: 'Pièces administratives' },
  { key: 'utilisateurs', label: 'Utilisateurs' },
]

/** Paramètres de la structure (administrateur). L'onglet est dans l'adresse : /parametres/listes. */
export function SettingsPage() {
  const { onglet } = useParams()
  if (onglet && !TABS.some((t) => t.key === onglet)) return <Navigate to="/parametres" replace />
  const tab = onglet ?? 'entreprise'

  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Paramètres</h1>
          <p className="muted">Réglages et listes utilisés dans tout le logiciel, propres à cette structure.</p>
        </div>
      </div>

      <div className="tabs" role="tablist">
        {TABS.map((t) => (
          <NavLink key={t.key} to={`/parametres/${t.key}`} replace role="tab" className="tab"
            aria-selected={tab === t.key}>
            {t.label}
          </NavLink>
        ))}
      </div>

      {tab === 'entreprise' && (
        <div className="settings-stack">
          <StructureTab />
          <div className="card settings-embedded">
            <ResourcePage key="litigations" config={litigations} embedded />
          </div>
        </div>
      )}
      {tab === 'taux' && <RatesTab />}
      {tab === 'listes' && <ListsTab />}
      {tab === 'alertes' && <AlertsTab />}
      {tab === 'modeles' && <TemplatesTab />}
      {tab === 'personnel' && <ResourcePage key="staff" config={staff} embedded />}
      {tab === 'pieces' && (
        <div className="settings-stack">
          <AdminPiecesPage embedded />
          <ResourcePage key="piece-types" config={pieceTypes} embedded />
        </div>
      )}
      {tab === 'utilisateurs' && (
        <>
          <ResourcePage key="users" config={users} embedded />
          <SupportAccessCard />
        </>
      )}
    </div>
  )
}
