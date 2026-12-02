import { Icon } from '../../shared/ui/Icon'

/** Modèles annoncés dans la maquette ; ils seront mis au point avec le client (partie 5 : Documents). */
const MODELS = [
  ['Lettre de soumission — Demande de prix', 'Lettre de soumission'],
  ["Lettre de soumission — Appel d'offres ouvert", 'Lettre de soumission'],
  ['Demande de caution', 'Lettre'],
  ['Bordereaux des prix (3 modèles)', 'Bordereau'],
  ['Facture proforma / facture', 'Facture'],
  ['Bordereau de livraison', 'Bordereau'],
]

export function ModelsTab() {
  return (
    <div className="card">
      <div className="card-h">
        <h3>Bibliothèque de modèles</h3>
        <span className="badge badge-amber">Partie 5</span>
      </div>
      <ul className="models-list">
        {MODELS.map(([name, type]) => (
          <li key={name}>
            <Icon name="doc" />
            <b>{name}</b>
            <span className="badge badge-grey">{type}</span>
          </li>
        ))}
      </ul>
      <div className="note note-info models-note">
        <Icon name="info" />
        <div>
          Les modèles seront réalisés avec le client, puis générés avec l'en-tête, la signature et le cachet de la
          structure active. Le bordereau d'envoi reste préparé par la secrétaire et joint au dossier.
        </div>
      </div>
    </div>
  )
}
