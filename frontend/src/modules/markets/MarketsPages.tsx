import { useSearchParams } from 'react-router-dom'
import { ComingSoon } from '../../shared/ui/ComingSoon'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { clients } from '../catalog/configs'

export function PublicMarketsPage() {
  const [params] = useSearchParams()
  const q = params.get('q')
  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Marchés publics</h1>
          <p className="muted">Du dossier d'appel d'offres jusqu'au paiement, en 11 étapes.</p>
        </div>
      </div>
      <ComingSoon icon="folder" title="Le suivi des marchés publics arrive dans la prochaine partie">
        {q ? <>La recherche « {q} » portera sur les marchés dès leur ajout. </> : null}
        Création d'un marché, achat du dossier, caution de soumission et offre financière seront les premières étapes livrées.
      </ComingSoon>
    </div>
  )
}

const PRIVATE_TABS = [
  { key: 'commandes', label: 'Commandes' },
  { key: 'clients', label: 'Clients' },
]

export function PrivateMarketsPage() {
  const [params, setParams] = useSearchParams()
  const tab = params.get('onglet') === 'clients' ? 'clients' : 'commandes'
  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Marchés privés</h1>
          <p className="muted">Commandes des cliniques, pharmacies et entreprises.</p>
        </div>
      </div>
      <div className="tabs" role="tablist">
        {PRIVATE_TABS.map((t) => (
          <button key={t.key} role="tab" className="tab" aria-selected={tab === t.key}
            onClick={() => setParams(t.key === 'commandes' ? {} : { onglet: t.key }, { replace: true })}>
            {t.label}
          </button>
        ))}
      </div>
      {tab === 'clients' ? (
        <ResourcePage key="clients" config={clients} embedded />
      ) : (
        <ComingSoon icon="cart" title="Les commandes privées arrivent avec la partie 9">
          Proforma, bon de commande, livraison, facture et encaissements. Vous pouvez déjà enregistrer vos clients
          dans l'onglet « Clients ».
        </ComingSoon>
      )}
    </div>
  )
}

export function DocumentsPage() {
  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Documents</h1>
          <p className="muted">Lettres, bordereaux, proformas, factures et bordereaux de livraison.</p>
        </div>
      </div>
      <ComingSoon icon="doc" title="Le centre de documents arrive avec la partie 5">
        Les modèles seront mis au point avec le client, puis générés avec l'en-tête de la structure active.
      </ComingSoon>
    </div>
  )
}
