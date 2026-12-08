import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import type { ExecutionExternal } from '../api'

/** Rubriques de l'exécution extérieure (étape 10, commandes privées) ; « code » : catégorie de la dépense créée pour le coût. */
export const EXTERNAL: { key: keyof ExecutionExternal; title: string; code?: string; fields: FieldDef[] }[] = [
  { key: 'supplier', title: 'Proposition des fournitures', code: 'marchandises', fields: [
    { name: 'supplier.name', label: 'Fournisseur', placeholder: 'Ex. Supermax Healthcare' },
    { name: 'supplier.country', label: 'Pays' },
    { name: 'supplier.proforma', label: 'Proforma du fournisseur', placeholder: 'Référence' },
    { name: 'supplier.lead_time', label: 'Délai de fabrication', placeholder: 'Ex. 3 semaines' },
    { name: 'supplier.currency_amount', label: 'Prix en devise', type: 'number' },
    { name: 'supplier.currency', label: 'Devise', suggestions: ['USD', 'EUR', 'CNY', 'GBP', 'INR'] },
    { name: 'supplier.amount', label: 'Prix (FCFA)', type: 'money', hint: 'Devient une dépense « Achat de marchandises » à valider.' },
  ] },
  { key: 'transport', title: 'Conditions de transport', code: 'transport', fields: [
    { name: 'transport.mode', label: 'Mode', suggestions: ['Avion', 'Bateau', 'Route', 'Bateau puis route'] },
    { name: 'transport.forwarder', label: 'Transitaire' },
    { name: 'transport.shipped_on', label: "Date d'expédition", type: 'date' },
    { name: 'transport.eta', label: 'Arrivée prévue', type: 'date' },
    { name: 'transport.amount', label: 'Coût (FCFA)', type: 'money' },
  ] },
  { key: 'customs', title: 'Conditions douanières', code: 'douane', fields: [
    { name: 'customs.declarant', label: 'Déclarant' },
    { name: 'customs.cleared_on', label: 'Date de dédouanement', type: 'date' },
    { name: 'customs.documents', label: 'Documents', placeholder: 'DAU, BL maritime…' },
    { name: 'customs.amount', label: 'Droits et taxes (FCFA)', type: 'money' },
  ] },
  { key: 'delivery', title: 'Conditions de livraison', fields: [
    { name: 'delivery.place', label: 'Lieu de livraison' },
    { name: 'delivery.arrived_on', label: "Date d'arrivée réelle", type: 'date' },
    { name: 'delivery.condition', label: 'État de la marchandise', placeholder: 'Bon état' },
  ] },
]

export const flattenExternal = (ext: ExecutionExternal | null | undefined): Values => Object.fromEntries(
  Object.entries(ext ?? {}).flatMap(([k, o]) => Object.entries(o ?? {}).map(([f, v]) => [`${k}.${f}`, v])),
)

export const nestExternal = (flat: Values) => {
  const out: Record<string, Record<string, unknown>> = {}
  for (const [k, v] of Object.entries(flat)) {
    const [section, field] = k.split('.')
    out[section] = { ...out[section], [field]: v === '' ? null : v }
  }
  return out
}
