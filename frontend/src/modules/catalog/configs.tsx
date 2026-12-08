import type { ResourceConfig } from '../../shared/ui/resource/ResourcePage'
import { api } from '../../shared/api/client'
import { fcfa } from '../../shared/lib/format'

type Row = Record<string, unknown> & { id: number }
const s = (v: unknown) => (v === null || v === undefined || v === '' ? '' : String(v))
const inactive = (i: Row) => (i.active === false ? <span className="badge badge-grey">Inactif</span> : null)

export const CATEGORIES = [
  'Équipement médical', 'Instrument médical', 'Mobilier médical', 'Consommable médico-chirurgical',
  'Produit chimique', "Produit d'hygiène", 'Mobilier et matériel de bureau', 'Alimentaire', 'Autre',
]

const UNITS = ['Unité', 'Boîte', 'Carton', 'Paquet', 'Flacon', 'Bidon', 'Litre', 'Kilogramme', 'Rame', 'Lot', 'Forfait']
const COUNTRIES = ['Burkina Faso', 'Chine', 'Inde', 'France', 'Allemagne', 'Turquie', 'Japon', 'Malaisie', 'Ghana', "Côte d'Ivoire"]

export const products: ResourceConfig = {
  endpoint: '/products',
  title: 'Catalogue de produits',
  description: 'Décrits une fois et réutilisés dans les marchés et les commandes.',
  newLabel: 'Nouveau produit',
  singular: 'le produit',
  searchPlaceholder: 'Rechercher un produit, une catégorie…',
  emptyText: 'Aucun produit dans le catalogue.',
  itemTitle: (i) => s(i.designation),
  itemSubtitle: (i) => [i.brand ? `Marque ${i.brand}` : null, i.category, i.packaging || i.unit].filter(Boolean).join(' · '),
  itemAside: (i) => (
    <>
      <b>{i.reference_price ? fcfa(i.reference_price as number) : '—'}</b>
      {inactive(i)}
    </>
  ),
  columns: [
    { label: 'Désignation', render: (i) => <b>{s(i.designation)}</b> },
    { label: 'Marque', render: (i) => s(i.brand) || <span className="muted">—</span> },
    { label: 'Catégorie', render: (i) => s(i.category) },
    { label: 'Conditionnement', render: (i) => s(i.packaging || i.unit) },
    { label: 'Origine', render: (i) => s(i.origin_country) },
    { label: 'Prix de référence HT', align: 'right', render: (i) => fcfa(i.reference_price as number | null) },
    { label: 'Spécifications proposées', render: (i) => <span className="muted small clamp-2">{s(i.proposed_spec) || '—'}</span> },
    { label: '', render: inactive },
  ],
  // Puces de catégories, comme dans la maquette.
  chips: {
    param: 'category',
    allLabel: 'Toutes',
    queryKey: 'categories',
    load: async () => (await api.get<{ used: { name: string; products: number }[] }>('/products/categories')).data.used
      .map((c) => ({ value: c.name, label: c.name })),
  },
  defaults: { origin_country: 'Burkina Faso', unit: 'Unité', active: true },
  fields: [
    { name: 'designation', label: 'Désignation', required: true, wide: true },
    { name: 'brand', label: 'Marque', placeholder: 'Ex. JOSA (marque propre) ou celle du fabricant',
      hint: 'Facultatif : imprimée après la désignation sur la proforma, le bordereau et la facture.' },
    { name: 'category', label: 'Catégorie', suggestions: CATEGORIES },
    { name: 'reference_price', label: 'Prix unitaire de référence (HTVA)', type: 'money' },
    { name: 'unit', label: 'Unité de vente', suggestions: UNITS },
    { name: 'packaging', label: 'Conditionnement', placeholder: 'Ex. carton de 12, bidon de 5 L' },
    { name: 'origin_country', label: "Pays d'origine", suggestions: COUNTRIES },
    { name: 'usual_supplier', label: 'Fournisseur habituel', hint: 'Pour les achats à l’extérieur (facultatif).' },
    { name: 'proposed_spec', label: 'Spécifications techniques proposées', type: 'textarea', wide: true,
      hint: 'Reprises dans l’offre technique.' },
    { name: 'active', label: 'Produit actif (proposé dans les marchés)', type: 'checkbox', wide: true },
  ],
}

export const authorities: ResourceConfig = {
  endpoint: '/authorities',
  title: 'Autorités contractantes',
  description: 'Administrations et organismes qui lancent les marchés publics.',
  newLabel: 'Nouvelle autorité',
  singular: "l'autorité",
  searchPlaceholder: 'Rechercher par nom, sigle, ville…',
  emptyText: 'Aucune autorité enregistrée.',
  itemTitle: (i) => s(i.name),
  itemSubtitle: (i) => [i.acronym, i.city].filter(Boolean).join(' · '),
  itemAside: inactive,
  columns: [
    { label: 'Nom', render: (i) => <b>{s(i.name)}</b> },
    { label: 'Sigle', render: (i) => s(i.acronym) },
    { label: 'Ville', render: (i) => s(i.city) },
    { label: 'Téléphone', render: (i) => s(i.phone) },
    { label: '', render: inactive },
  ],
  defaults: { active: true },
  fields: [
    { name: 'name', label: 'Nom', required: true, wide: true, placeholder: 'Ex. Centre Hospitalier Régional de Dori' },
    { name: 'acronym', label: 'Sigle', placeholder: 'Ex. CHR-DR' },
    { name: 'city', label: 'Ville' },
    { name: 'address', label: 'Adresse', wide: true },
    { name: 'phone', label: 'Téléphone', type: 'tel', inputMode: 'tel' },
    { name: 'active', label: 'Active', type: 'checkbox' },
  ],
}

const isCompany = (v: Record<string, unknown>) => v.type !== 'particulier'

export const clients: ResourceConfig = {
  endpoint: '/clients',
  title: 'Clients',
  description: 'Clients des marchés privés. IFU et RCCM obligatoires pour une entreprise.',
  newLabel: 'Nouveau client',
  singular: 'le client',
  searchPlaceholder: 'Rechercher par nom, téléphone, IFU…',
  emptyText: 'Aucun client enregistré.',
  itemTitle: (i) => s(i.name),
  itemSubtitle: (i) => (i.type === 'particulier' ? ['Particulier', i.phone] : [`IFU ${s(i.ifu)}`, i.phone]).filter(Boolean).join(' · '),
  itemAside: inactive,
  columns: [
    { label: 'Nom', render: (i) => <b>{s(i.name)}</b> },
    { label: 'Type', render: (i) => (i.type === 'particulier' ? 'Particulier' : 'Entreprise') },
    { label: 'IFU', render: (i) => s(i.ifu) },
    { label: 'RCCM', render: (i) => s(i.rccm) },
    { label: 'Téléphone', render: (i) => s(i.phone) },
    { label: '', render: inactive },
  ],
  defaults: { type: 'entreprise', active: true },
  fields: [
    { name: 'type', label: 'Type de client', type: 'select', required: true,
      options: [{ value: 'entreprise', label: 'Entreprise ou établissement' }, { value: 'particulier', label: 'Particulier' }] },
    { name: 'name', label: 'Nom ou raison sociale', required: true },
    { name: 'ifu', label: 'IFU', required: true, showIf: isCompany },
    { name: 'rccm', label: 'RCCM', required: true, showIf: isCompany },
    { name: 'contact_name', label: 'Personne à contacter' },
    { name: 'phone', label: 'Téléphone', type: 'tel', inputMode: 'tel' },
    { name: 'email', label: 'Adresse e-mail', type: 'email', inputMode: 'email' },
    { name: 'address', label: 'Adresse' },
    { name: 'active', label: 'Actif', type: 'checkbox', wide: true },
  ],
  fromForm: (v) => (v.type === 'particulier' ? { ...v, ifu: v.ifu || null, rccm: v.rccm || null } : v),
}

export const competitors: ResourceConfig = {
  endpoint: '/competitors',
  title: 'Concurrents',
  description: 'Entreprises rencontrées aux ouvertures de plis. Servira à l’analyse des offres.',
  newLabel: 'Nouveau concurrent',
  singular: 'le concurrent',
  emptyText: 'Aucun concurrent enregistré.',
  itemTitle: (i) => s(i.name),
  itemAside: inactive,
  columns: [
    { label: 'Nom', render: (i) => <b>{s(i.name)}</b> },
    { label: '', render: inactive },
  ],
  defaults: { active: true },
  fields: [
    { name: 'name', label: 'Nom', required: true, wide: true },
    { name: 'active', label: 'Actif', type: 'checkbox', wide: true },
  ],
}
