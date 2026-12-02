import { useSearchParams } from 'react-router-dom'
import { ComingSoon } from '../../shared/ui/ComingSoon'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { clients } from '../catalog/configs'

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
