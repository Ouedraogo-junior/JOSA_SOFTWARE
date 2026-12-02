import type { ResourceConfig } from '../../shared/ui/resource/ResourcePage'
import { fcfa, frDate } from '../../shared/lib/format'
import { StatusBadge } from './StatusBadge'

type Row = Record<string, unknown> & { id: number }
const s = (v: unknown) => (v === null || v === undefined || v === '' ? '' : String(v))

export const staff: ResourceConfig = {
  endpoint: '/staff',
  title: 'Personnel',
  description: 'Repris dans le tableau du personnel et les CV de l’offre technique.',
  newLabel: 'Nouveau membre',
  singular: 'le membre du personnel',
  searchPlaceholder: 'Rechercher par nom, poste…',
  emptyText: 'Aucun membre du personnel enregistré.',
  itemTitle: (i) => s(i.full_name),
  itemSubtitle: (i) => [i.position, i.years_experience !== null && i.years_experience !== undefined ? `${i.years_experience} ans d'expérience` : null]
    .filter(Boolean).join(' · '),
  itemAside: (i) => (i.cv ? <span className="badge">CV</span> : null),
  columns: [
    { label: 'Nom et prénoms', render: (i) => <b>{s(i.full_name)}</b> },
    { label: 'Poste', render: (i) => s(i.position) },
    { label: 'Qualification', render: (i) => s(i.qualification) },
    { label: 'Expérience', align: 'right', render: (i) => (i.years_experience !== null && i.years_experience !== undefined ? `${i.years_experience} ans` : '—') },
    { label: 'CV', render: (i) => (i.cv ? <span className="badge">Joint</span> : '—') },
  ],
  defaults: { active: true },
  fields: [
    { name: 'full_name', label: 'Nom et prénoms', required: true, wide: true, placeholder: 'NOM Prénoms' },
    { name: 'position', label: 'Poste' },
    { name: 'qualification', label: 'Qualification', placeholder: 'Diplôme ou spécialité' },
    { name: 'years_experience', label: "Années d'expérience", type: 'number', inputMode: 'numeric' },
    { name: 'hired_at', label: "Date d'embauche", type: 'date' },
    { name: 'birth_date', label: 'Date de naissance', type: 'date' },
    { name: 'birth_place', label: 'Lieu de naissance' },
    { name: 'career', label: 'Parcours professionnel', type: 'textarea', wide: true },
    { name: 'cv_file_id', label: 'CV', type: 'file', fileRelation: 'cv', wide: true },
  ],
}

export const litigations: ResourceConfig = {
  endpoint: '/litigations',
  title: 'Litiges',
  description: 'Déclarés dans les renseignements sur la qualification.',
  newLabel: 'Nouveau litige',
  singular: 'le litige',
  emptyText: 'Aucun litige enregistré.',
  itemTitle: (i) => s(i.opponent),
  itemSubtitle: (i) => s(i.cause),
  itemAside: (i) => (
    <>
      {i.amount ? <b>{fcfa(i.amount as number)}</b> : null}
      <span className={`badge ${i.closed ? 'badge-grey' : 'badge-amber'}`}>{i.closed ? 'Clos' : 'En cours'}</span>
    </>
  ),
  columns: [
    { label: 'Partie adverse', render: (i) => <b>{s(i.opponent)}</b> },
    { label: 'Cause', render: (i) => s(i.cause) },
    { label: 'Début', render: (i) => frDate(i.started_on as string) },
    { label: 'Montant', align: 'right', render: (i) => fcfa(i.amount as number | null) },
    { label: 'État', render: (i) => <span className={`badge ${i.closed ? 'badge-grey' : 'badge-amber'}`}>{i.closed ? 'Clos' : 'En cours'}</span> },
  ],
  defaults: { closed: false },
  fields: [
    { name: 'opponent', label: 'Partie adverse', required: true, wide: true },
    { name: 'cause', label: 'Cause du litige', type: 'textarea', wide: true },
    { name: 'amount', label: 'Montant en jeu', type: 'money' },
    { name: 'started_on', label: 'Date de début', type: 'date' },
    { name: 'closed', label: 'Litige clos', type: 'checkbox', wide: true },
  ],
}

const EXPENSE_STATE: Record<string, string> = { pending: 'à valider', approved: 'approuvée', paid: 'payée', rejected: 'rejetée' }

function pieceCost(i: Row) {
  const e = i.expense as { amount: number; status: string } | null
  if (!e) return '—'
  return (
    <span className="cost-cell">
      {fcfa(e.amount)}
      <span className="muted tiny">Dépense {EXPENSE_STATE[e.status] ?? e.status}</span>
    </span>
  )
}

export const pieces: ResourceConfig = {
  endpoint: '/company-admin-pieces',
  title: 'Historique des pièces',
  newLabel: 'Ajouter une pièce',
  singular: 'la pièce',
  searchPlaceholder: 'Rechercher une référence…',
  emptyText: 'Aucune pièce enregistrée.',
  // Le coût crée une dépense, et la pièce change les alertes de la cloche.
  invalidates: ['/expenses', '/alerts'],
  itemTitle: (i) => s((i.type as Row | null)?.name),
  itemSubtitle: (i) => `Obtenue le ${frDate(i.issued_at as string)}${i.expires_at ? ` · expire le ${frDate(i.expires_at as string)}` : ''}`,
  itemAside: (i) => <StatusBadge status={i.status as string} />,
  columns: [
    { label: 'Pièce', render: (i) => <b>{s((i.type as Row | null)?.code)}</b> },
    { label: 'Intitulé', render: (i) => s((i.type as Row | null)?.name) },
    { label: 'Référence', render: (i) => s(i.reference) },
    { label: 'Obtenue le', render: (i) => frDate(i.issued_at as string) },
    { label: 'Expire le', render: (i) => frDate(i.expires_at as string) },
    { label: 'État', render: (i) => <StatusBadge status={i.status as string} /> },
    { label: 'Fichier', render: (i) => (i.file ? <span className="badge">Joint</span> : '—') },
    { label: 'Coût', align: 'right', render: (i) => pieceCost(i) },
  ],
  // Le coût n'est pas gardé sur la pièce : il devient une demande de dépense « Pièces administratives ».
  toForm: (i) => ({ ...i, cost: (i.expense as Row | null)?.amount ?? null }),
  fields: [
    { name: 'admin_piece_type_id', label: 'Pièce', type: 'select', required: true, wide: true,
      optionsFrom: { endpoint: '/admin-piece-types', label: (r) => `${r.code} — ${r.name}` } },
    { name: 'issued_at', label: "Date d'obtention", type: 'date', required: true },
    { name: 'expires_at', label: "Date d'expiration", type: 'date',
      hint: 'Laissez vide : calculée avec la durée de validité de la pièce.' },
    { name: 'reference', label: 'Référence' },
    { name: 'cost', label: 'Coût payé', type: 'money',
      hint: 'Crée une demande de dépense à valider par l’administrateur.' },
    { name: 'file_id', label: 'Pièce scannée', type: 'file', fileRelation: 'file', wide: true },
    { name: 'notes', label: 'Remarques', type: 'textarea', wide: true },
  ],
}
