import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../shared/api/client'
import type { StoredFile } from '../../shared/api/resources'

export type StepKey =
  | 'achat' | 'caution' | 'financiere' | 'technique' | 'soumission' | 'administratif' | 'resultat'
  | 'contrat' | 'enregistrement' | 'financement' | 'execution' | 'paiement'

/** Pièce du dossier de paiement (étape 12) : jointe ici, ou reprise d'une étape précédente. */
export interface PaymentPiece {
  key: string
  label: string
  attachment_id: number | null
  file: StoredFile | null
  source: 'joint' | 'auto' | null
  source_label: string | null
}

export interface StepState {
  key: StepKey
  number: number
  title: string
  state: 'done' | 'current' | 'todo' | 'upcoming'
  blocking: boolean
  admin: boolean
  locked_for_me: boolean
  open: boolean
  available: boolean
  part: number | null
}

export interface MarketSummary {
  id: number
  title: string
  notice_reference: string | null
  authority: { id: number; name: string; acronym: string | null; city: string | null } | null
  procedure_type: { id: number; name: string } | null
  status: string
  status_label: string
  current_step: StepKey
  current_step_number: number
  current_step_title: string
  deposit_deadline: string | null
  deposit_days_left: number | null
  submitted: boolean
  amounts_mode: 'HTVA' | 'TTC'
  lots_count: number
  offer_amount: number
  budget: number | null
  execution_end: string | null
  execution_days_left: number | null
}

export interface Totals {
  ht: number
  vat_rate: number
  vat: number
  ttc: number
  offer: number
}

export interface MarketItem {
  id?: number
  product_id: number | null
  designation: string
  origin: string | null
  unit: string | null
  quantity: number
  unit_price: number
  delivery_time: string | null
  delivery_earliest: string | null
  delivery_latest: string | null
  delivery_place: string | null
  requested_spec: string | null
  proposed_spec: string | null
  total_ht?: number
  awarded_quantity?: number | null
  awarded_unit_price?: number | null
  awarded_total?: number
  delivered_quantity?: number
}

export interface MarketLot {
  id: number
  position: number
  name: string
  result: 'retenu' | 'non_retenu' | null
  items: MarketItem[]
  totals: Totals
  awarded_totals: Totals
}

export interface MarketBond {
  id: number
  bank_id: number | null
  bank: { id: number; name: string } | null
  amount: number | null
  deposit_deadline: string | null
  validity: string | null
  salutation_id: number | null
  status: 'draft' | 'pending' | 'granted' | 'refused'
  specs_file_id: number | null
  template_file_id: number | null
  notice_file_id: number | null
  file_id: number | null
  specs_file: StoredFile | null
  template_file: StoredFile | null
  notice_file: StoredFile | null
  file: StoredFile | null
  expires_on: string | null
  fees: number | null
}

export interface MarketDetail extends MarketSummary {
  contracting_authority_id: number
  procedure_type_id: number | null
  notice_date: string | null
  review: string | null
  funding_source: string | null
  file_price: number | null
  bond_amount: number | null
  execution_days: number | null
  additives: string
  discount: string
  completed_steps: StepKey[]
  purchased_on: string | null
  purchase_amount: number | null
  purchase_file_id: number | null
  purchase_file: StoredFile | null
  technical_pieces: string[]
  technical_catalog: { key: string; label: string }[]
  lots: MarketLot[]
  totals: Totals
  bond: MarketBond | null
  files: { id: number; step: string; label: string | null; file: StoredFile }[]
  steps: StepState[]
  can_delete: boolean
  submitted_at: string | null
  submission_place: string | null
  receipt_file_id: number | null
  receipt_file: StoredFile | null
  dispatch_file_id: number | null
  dispatch_file: StoredFile | null
  pieces_deadline: string | null
  dispatch_recipient: string | null
  dispatch_recipient_default: string
  dispatch_salutation_id: number | null
  payment_dossier: PaymentPiece[]
  bids: Bid[]
  admin_pieces: {
    type: { id: number; code: string; name: string }
    company_status: 'valide' | 'expire_bientot' | 'expiree' | 'manquante' | 'sans_expiration'
    file: StoredFile | null
    included: boolean
    copies: number
    market_file_id: number | null
    market_file: StoredFile | null
    provided_at: string | null
  }[]
  competitor_history: Record<string, { markets: number; average_gap: number | null }>
  awarded_totals: Totals
  result_remarks: string | null
  appeal_arguments: string | null
  appeal_date: string | null
  appeal_status: 'en_cours' | 'accepte' | 'rejete' | null
  appeal_file_id: number | null
  appeal_file: StoredFile | null
  proforma_number: string | null
  proforma_date: string | null
  contract_received_on: string | null
  contract_sent_on: string | null
  contract_returned_on: string | null
  service_order_on: string | null
  contract_file_id: number | null
  contract_file: StoredFile | null
  service_order_file_id: number | null
  service_order_file: StoredFile | null
  registration_on: string | null
  registration: {
    base: 'HTVA' | 'TTC'
    amount: number
    rate: number
    fees: number
    duty: number
    total: number
    validated_at: string | null
    validated_by: string | null
  }
  funding_origin: FundingOrigin | null
  funding_origins: Record<FundingOrigin, string>
  funding_bank_id: number | null
  funding_bank: { id: number; name: string } | null
  funding_amount: number | null
  funding_on: string | null
  funding_file_id: number | null
  funding_file: StoredFile | null
  funding_rate: number | null
  funding_months: number | null
  funding_fees: number | null
  funding_repayment_on: string | null
  funding_interest: number
  execution_type: 'locale' | 'exterieure'
  execution_external: ExecutionExternal
  technical_reception_on: string | null
  reception_on: string | null
  reception_pv_on: string | null
  reception_pv_file_id: number | null
  reception_pv_file: StoredFile | null
  deliveries: Delivery[]
  invoice_number: string | null
  invoice_date: string | null
  delay_days: number
  settlement: Settlement
  receipts: Receipt[]
  margin: { receipts: number; expenses: number; margin: number } | null
  auto_expenses: Record<string, { id: number; amount: number; status: 'pending' | 'approved' | 'paid' | 'rejected' }>
  closed_at: string | null
}

export type FundingOrigin = 'fonds_propres' | 'prefinancement' | 'pret' | 'autre'

/** Rubriques de l'exécution extérieure (cahier des charges, étape 10). */
export interface ExecutionExternal {
  supplier?: { name?: string; country?: string; proforma?: string; currency?: string; currency_amount?: number; amount?: number; lead_time?: string }
  transport?: { mode?: string; forwarder?: string; amount?: number; shipped_on?: string; eta?: string }
  customs?: { declarant?: string; amount?: number; cleared_on?: string; documents?: string }
  delivery?: { place?: string; arrived_on?: string; condition?: string }
}

export interface Delivery {
  id: number
  number: string
  delivered_on: string
  place: string | null
  receiver: string | null
  signed_file_id: number | null
  signed_file: StoredFile | null
  lines: { item_id: number; quantity: number }[]
}

export interface Settlement {
  base: number
  retention_rate: number
  retention: number
  delay_days: number
  penalty_per_day: number
  penalty_cap: number
  penalty_proposed: number
  penalty: number
  penalty_overridden: boolean
  withheld_taxes: number
  net: number
  received: number
  pending: number
  remaining: number
  retention_due_on: string | null
  retention_received: number
  retention_remaining: number
}

export interface Receipt {
  id: number
  kind: 'paiement' | 'retenue'
  amount: number
  mode: string
  reference: string | null
  file_id: number | null
  file: StoredFile | null
  received_on: string
  validated_at: string | null
  validated_by: string | null
}

export const EXPENSE_STATE: Record<string, { label: string; tone: string }> = {
  pending: { label: 'Dépense à valider', tone: 'badge-amber' },
  approved: { label: 'Dépense validée', tone: 'badge-green' },
  paid: { label: 'Dépense payée', tone: 'badge-green' },
  rejected: { label: 'Dépense rejetée', tone: 'badge-red' },
}

export interface Bid {
  id?: number
  market_lot_id: number
  is_self: boolean
  amount_read: number | null
  amount_corrected: number | null
  observations: string | null
  competitor: { id: number; name: string } | null
}

export const STATUS_TONE: Record<string, string> = {
  preparation: 'badge-grey',
  soumis: 'badge-blue',
  resultat_attendu: 'badge-amber',
  gagne: 'badge-violet',
  en_execution: 'badge-accent',
  paiement: 'badge-amber',
  perdu: 'badge-red',
  en_recours: 'badge-red',
  cloture: 'badge-green',
}

export const BOND_STATUS: Record<MarketBond['status'], { label: string; tone: string }> = {
  draft: { label: 'À faire', tone: 'badge-grey' },
  pending: { label: 'En attente de la banque', tone: 'badge-amber' },
  granted: { label: 'Caution accordée', tone: 'badge-green' },
  refused: { label: 'Refusée', tone: 'badge-red' },
}

export const marketKey = (id: number | string) => ['/markets', 'detail', String(id)]

export function useMarket(id: string | undefined) {
  return useQuery({
    queryKey: marketKey(id ?? ''),
    queryFn: async () => (await api.get<MarketDetail>(`/markets/${id}`)).data,
    enabled: !!id,
  })
}

export function useMarketStatuses() {
  return useQuery({
    queryKey: ['/markets', 'statuses'],
    queryFn: async () => (await api.get<{ key: string; label: string; count: number }[]>('/markets/statuses')).data,
  })
}

/**
 * Toutes les écritures d'une fiche renvoient la fiche complète : on la remplace dans le cache,
 * et on rafraîchit la liste, les dépenses (dépenses automatiques) et la cloche.
 */
export function useMarketWrite(id: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ method, url, data }: { method: 'post' | 'put' | 'delete'; url: string; data?: unknown }) =>
      (await api.request<MarketDetail>({ method, url: `/markets/${id}${url}`, data })).data,
    onSuccess: (market) => {
      qc.setQueryData(marketKey(id), market)
      qc.invalidateQueries({ queryKey: ['/markets'], predicate: (q) => q.queryKey[1] !== 'detail' })
      qc.invalidateQueries({ queryKey: ['/expenses'] })
      qc.invalidateQueries({ queryKey: ['/alerts'] })
    },
  })
}
