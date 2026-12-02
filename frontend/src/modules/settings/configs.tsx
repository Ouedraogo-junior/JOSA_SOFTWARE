import type { ResourceConfig } from '../../shared/ui/resource/ResourcePage'
import { fcfa } from '../../shared/lib/format'
import { authorities, clients, competitors } from '../catalog/configs'

type Row = Record<string, unknown> & { id: number }
const s = (v: unknown) => (v === null || v === undefined || v === '' ? '' : String(v))
const state = (i: Row) => (i.active === false ? <span className="badge badge-grey">Inactif</span> : <span className="badge badge-green">Actif</span>)

/** Liste simple nom + actif (banques, unités, types de procédure). */
function simpleList(endpoint: string, title: string, singular: string, newLabel: string, description: string): ResourceConfig {
  return {
    endpoint, title, singular, newLabel, description,
    emptyText: 'Liste vide.',
    itemTitle: (i) => s(i.name),
    itemAside: state,
    columns: [
      { label: 'Nom', render: (i) => <b>{s(i.name)}</b> },
      { label: 'État', render: state },
    ],
    defaults: { active: true },
    fields: [
      { name: 'name', label: 'Nom', required: true, wide: true },
      { name: 'active', label: 'Actif (proposé dans les formulaires)', type: 'checkbox', wide: true },
    ],
  }
}

export const lists: { key: string; label: string; config: ResourceConfig }[] = [
  { key: 'banks', label: 'Banques', config: simpleList('/banks', 'Banques', 'la banque', 'Nouvelle banque', 'Proposées pour les cautions et le financement.') },
  {
    key: 'expenses', label: 'Catégories de dépenses', config: {
      ...simpleList('/expense-categories', 'Catégories de dépenses', 'la catégorie', 'Nouvelle catégorie',
        'Les catégories « de base » sont utilisées par le logiciel (dépenses automatiques, rapports) : elles se renomment mais ne se suppriment pas.'),
      itemAside: (i) => (i.is_system ? <span className="badge">De base</span> : state(i)),
      columns: [
        { label: 'Nom', render: (i) => <b>{s(i.name)}</b> },
        { label: 'Utilisation', render: (i) => (i.is_system ? <span className="badge">De base</span> : 'Ajoutée') },
        { label: 'État', render: state },
      ],
      canDelete: (i) => !i.is_system,
    },
  },
  { key: 'salutations', label: "Formules d'appel des lettres", config: simpleList('/salutations', "Formules d'appel des lettres", 'la formule', 'Nouvelle formule', '« Monsieur le Directeur », « Camarade Directeur »…') },
  { key: 'procedures', label: 'Types de procédure', config: simpleList('/procedure-types', 'Types de procédure', 'le type de procédure', 'Nouveau type', 'Déterminent le modèle de lettre de soumission.') },
  { key: 'units', label: 'Unités et conditionnements', config: simpleList('/units', 'Unités et conditionnements', "l'unité", 'Nouvelle unité', 'Unités proposées pour les produits.') },
  { key: 'authorities', label: 'Autorités contractantes', config: authorities },
  { key: 'clients', label: 'Clients', config: clients },
  { key: 'competitors', label: 'Concurrents', config: competitors },
]

/** Pièces exigées au dépôt (onglet Pièces administratives). */
export const pieceTypes: ResourceConfig = {
  endpoint: '/admin-piece-types',
  title: 'Pièces administratives exigées',
  description: 'Liste de départ à confirmer : durées de validité et coûts sont des valeurs provisoires.',
  newLabel: 'Nouvelle pièce',
  singular: 'la pièce',
  emptyText: 'Aucune pièce définie.',
  invalidates: ['/company-admin-pieces', '/alerts'],
  itemTitle: (i) => `${s(i.code)} — ${s(i.name)}`,
  itemSubtitle: (i) => `${i.validity_days ? `Valable ${i.validity_days} jours` : 'Sans expiration'} · ${fcfa(i.default_cost as number)}`,
  itemAside: state,
  columns: [
    { label: 'Ordre', align: 'right', render: (i) => s(i.position) },
    { label: 'Code', render: (i) => <b>{s(i.code)}</b> },
    { label: 'Intitulé', render: (i) => s(i.name) },
    { label: 'Validité', render: (i) => (i.validity_days ? `${i.validity_days} jours` : 'Sans expiration') },
    { label: 'Coût habituel', align: 'right', render: (i) => fcfa(i.default_cost as number) },
    { label: 'État', render: state },
  ],
  defaults: { active: true },
  fields: [
    { name: 'code', label: 'Code', required: true, placeholder: 'Ex. ASF' },
    { name: 'position', label: "Ordre d'affichage", type: 'number' },
    { name: 'name', label: 'Intitulé', required: true, wide: true },
    { name: 'validity_days', label: 'Durée de validité (jours)', type: 'number', hint: 'Vide : la pièce n’expire pas.' },
    { name: 'default_cost', label: 'Coût habituel', type: 'money', hint: 'Proposé comme dépense lors du suivi.' },
    { name: 'active', label: 'Exigée au dépôt', type: 'checkbox', wide: true },
  ],
}

export const users: ResourceConfig = {
  endpoint: '/users',
  title: 'Utilisateurs',
  description: 'Chacun se connecte avec son pseudo (ou son e-mail s’il en a un).',
  newLabel: 'Nouvel utilisateur',
  singular: "l'utilisateur",
  searchPlaceholder: 'Rechercher par nom ou pseudo…',
  emptyText: 'Aucun utilisateur.',
  deleteLabel: "Retirer l'accès",
  canDelete: (i) => !i.is_me,
  itemTitle: (i) => <>{s(i.name)}{i.is_me ? <span className="muted"> (vous)</span> : null}</>,
  itemSubtitle: (i) => `@${s(i.username)}${i.phone ? ` · ${s(i.phone)}` : ''}`,
  itemAside: (i) => <span className={`badge ${i.role === 'admin' ? 'badge-accent' : ''}`}>{i.role === 'admin' ? 'Administrateur' : 'Agent'}</span>,
  columns: [
    { label: 'Nom', render: (i) => <b>{s(i.name)}{i.is_me ? ' (vous)' : ''}</b> },
    { label: 'Pseudo', render: (i) => s(i.username) },
    { label: 'E-mail', render: (i) => s(i.email) || '—' },
    { label: 'Téléphone', render: (i) => s(i.phone) || '—' },
    { label: 'Rôle', render: (i) => <span className={`badge ${i.role === 'admin' ? 'badge-accent' : ''}`}>{i.role === 'admin' ? 'Administrateur' : 'Agent'}</span> },
  ],
  defaults: { role: 'agent' },
  toForm: (i) => ({ ...i, password: '' }),
  fromForm: (v, item) => {
    const out: Record<string, unknown> = { ...v, email: v.email || null }
    if (item && !v.password) delete out.password
    return out
  },
  fields: [
    { name: 'name', label: 'Nom complet', required: true, wide: true },
    { name: 'username', label: 'Pseudo', required: true, autoComplete: 'off',
      hint: 'Sert à se connecter. Lettres sans accent, chiffres, point ou tiret, sans espace.' },
    { name: 'role', label: 'Rôle', type: 'select', required: true,
      options: [{ value: 'agent', label: 'Agent' }, { value: 'admin', label: 'Administrateur' }] },
    { name: 'password', label: 'Mot de passe', type: 'password', autoComplete: 'new-password',
      hint: 'Au moins 6 caractères. En modification, laissez vide pour le garder.' },
    { name: 'phone', label: 'Téléphone', type: 'tel', inputMode: 'tel' },
    { name: 'email', label: 'Adresse e-mail (facultative)', type: 'email', inputMode: 'email', wide: true },
  ],
}
