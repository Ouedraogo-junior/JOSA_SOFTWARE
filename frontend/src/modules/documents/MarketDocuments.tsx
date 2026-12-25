import { Link } from 'react-router-dom'
import { Icon } from '../../shared/ui/Icon'
import type { MarketDetail } from '../markets/api'
import { AnnexesButton } from './AnnexesButton'
import { docSearch, useMarketDocs, type DocCatalogEntry, type MarketDocs } from './api'
import './document.css'

const STEP_LABEL: Record<string, string> = { caution: 'Étape 2', financiere: 'Étape 3', technique: 'Étape 4', administratif: 'Étape 6', resultat: 'Étape 7', execution: 'Étape 11' }

/** Onglet Documents d'un marché : offres complètes, puis chaque pièce par étape. */
export function MarketDocuments({ market: m }: { market: MarketDetail }) {
  const docs = useMarketDocs(m.id)
  if (!docs.data) return <div className="resource-loading"><div className="spinner" /></div>

  const all = docs.data.documents
  const bundles = all.filter((d) => d.kind === 'bundle')
  const byStep = ['caution', 'financiere', 'technique', 'administratif', 'resultat', 'execution']
    .map((step) => [step, all.filter((d) => d.step === step && d.kind !== 'bundle').flatMap((d) => entries(d, docs.data!))] as const)
    .filter(([, list]) => list.length > 0)

  return (
    <div className="docs-tab">
      <section className="card step-card">
        <div className="card-h"><h3>Offres complètes</h3></div>
        <div className="card-b doc-bundles">
          {bundles.map((d) => (
            <Link key={d.type} to={{ search: docSearch(d.type) }} className="docbtn">
              <span className="ic"><Icon name="doc" /></span>
              <span><b>{d.title}</b><span>{d.type === 'offre_financiere' ? 'Lettre de soumission et bordereaux, par lot' : `${m.technical_pieces.length} pièce(s) cochée(s) à l'étape 4`}</span></span>
            </Link>
          ))}
          <AnnexesButton market={m} />
          <p className="muted tiny">Chaque document s'ouvre dans une fenêtre : « Imprimer / PDF » puis « Enregistrer au format PDF », ou « Télécharger (Word) ».</p>
        </div>
      </section>

      {byStep.map(([step, list]) => (
        <section key={step} className="card step-card">
          <div className="card-h"><h3>{STEP_LABEL[step]}</h3></div>
          <ul className="models-list">
            {list.map((e) => (
              <li key={e.key}>
                <Icon name={e.kind === 'letter' ? 'edit' : 'doc'} />
                <b><Link to={{ search: e.search }}>{e.title}</Link></b>
                {e.own ? <span className="badge badge-blue">Votre fichier</span> : e.saved && <span className="badge badge-blue">Modifiée</span>}
                <span className="badge badge-grey">{e.kind === 'letter' ? 'Lettre' : 'Tableau'}</span>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  )
}

/** Un lien par lot pour les documents par lot, un par livraison pour les bordereaux de livraison. */
function entries(d: DocCatalogEntry, data: MarketDocs) {
  const lots = data.lots
  if (d.scope === 'delivery') {
    return data.deliveries.map((x) => ({
      key: `${d.type}-${x.id}`, title: `${d.title} ${x.number}`, kind: d.kind, search: docSearch(d.type, { delivery: x.id }), saved: false, own: false,
    }))
  }
  if (d.type === 'proforma' || d.type === 'facture') {
    const number = d.type === 'proforma' ? data.proforma_number : data.invoice_number
    return number ? [{ key: d.type, title: `${d.title} ${number}`, kind: d.kind, search: docSearch(d.type), saved: false, own: false }] : []
  }
  if (d.scope === 'lot' && lots.length > 1) {
    return lots.map((l) => ({
      key: `${d.type}-${l.id}`, title: `${d.title} — ${l.name.split(':')[0]}`, kind: d.kind,
      search: docSearch(d.type, { lot: l.id }), saved: d.saved.includes(l.id), own: !!d.own_file?.includes(l.id),
    }))
  }
  return [{ key: d.type, title: d.title, kind: d.kind, search: docSearch(d.type, d.scope === 'lot' ? { lot: lots[0]?.id } : {}), saved: d.saved.length > 0, own: (d.own_file?.length ?? 0) > 0 }]
}
