import { Link } from 'react-router-dom'
import { Icon } from '../../shared/ui/Icon'
import type { MarketDetail } from '../markets/api'
import { AnnexesButton } from './AnnexesButton'
import { docSearch, useMarketDocs, type DocCatalogEntry } from './api'
import './document.css'

const STEP_LABEL: Record<string, string> = { caution: 'Étape 2', financiere: 'Étape 3', technique: 'Étape 4', resultat: 'Étape 6' }

/** Onglet Documents d'un marché : offres complètes, puis chaque pièce par étape. */
export function MarketDocuments({ market: m }: { market: MarketDetail }) {
  const docs = useMarketDocs(m.id)
  if (!docs.data) return <div className="resource-loading"><div className="spinner" /></div>

  const all = docs.data.documents
  const bundles = all.filter((d) => d.kind === 'bundle')
  const byStep = ['caution', 'financiere', 'technique', 'resultat'].map((step) => [step, all.filter((d) => d.step === step && d.kind !== 'bundle')] as const)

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
            {list.flatMap((d) => entries(d, docs.data!.lots)).map((e) => (
              <li key={e.key}>
                <Icon name={e.kind === 'letter' ? 'edit' : 'doc'} />
                <b><Link to={{ search: e.search }}>{e.title}</Link></b>
                {e.saved && <span className="badge badge-blue">Modifiée</span>}
                <span className="badge badge-grey">{e.kind === 'letter' ? 'Lettre' : 'Tableau'}</span>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  )
}

/** Un lien par lot pour les documents par lot. */
function entries(d: DocCatalogEntry, lots: { id: number; name: string }[]) {
  if (d.scope === 'lot' && lots.length > 1) {
    return lots.map((l) => ({
      key: `${d.type}-${l.id}`, title: `${d.title} — ${l.name.split(':')[0]}`, kind: d.kind,
      search: docSearch(d.type, { lot: l.id }), saved: d.saved.includes(l.id),
    }))
  }
  return [{ key: d.type, title: d.title, kind: d.kind, search: docSearch(d.type, d.scope === 'lot' ? { lot: lots[0]?.id } : {}), saved: d.saved.length > 0 }]
}
