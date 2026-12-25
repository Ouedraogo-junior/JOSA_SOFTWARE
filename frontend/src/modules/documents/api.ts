import { useQuery } from '@tanstack/react-query'
import { api } from '../../shared/api/client'

export interface LetterData {
  body: string
  values: Record<string, string | null>
  saved: boolean
  template_id: number | null
}

export interface DocSection {
  type: string
  title: string
  kind: 'letter' | 'table'
  sign: boolean
  lot_id: number | null
  staff_id: number | null
  html: string
  letter?: LetterData
  /** Fichier fourni par l'utilisateur à la place du document généré. */
  file?: { id: number; url: string; mime: string; original_name: string; size: number }
}

export interface DocTemplate {
  id: number
  name: string
  type?: string
  type_label?: string
  procedure_type_id: number | null
  procedure_type?: { id: number; name: string } | null
  is_default: boolean
  body: string
  can_edit?: boolean
}

export interface DocResponse {
  type: string
  title: string
  market: { id: number; title: string }
  sections: DocSection[]
  templates: DocTemplate[]
  sign: { company: string; title: string; name: string | null; place: string; date: string }
}

export interface DocCatalogEntry {
  type: string
  title: string
  step: string
  kind: 'letter' | 'table' | 'bundle'
  scope: 'lot' | 'staff' | 'delivery' | null
  saved: (number | null)[]
  replaceable?: boolean
  own_file?: (number | null)[]
}

export interface MarketDocs {
  documents: DocCatalogEntry[]
  lots: { id: number; name: string }[]
  staff: { id: number; full_name: string; position: string | null }[]
  technical_pieces: string[]
  deliveries: { id: number; number: string; delivered_on: string }[]
  invoice_number: string | null
  proforma_number: string | null
}

export interface FieldCatalog {
  types: { key: string; label: string }[]
  fields: { group: string; fields: { key: string; label: string }[] }[]
}

/** Image et identité de la structure pour le papier à en-tête. */
export interface Branding {
  name: string
  acronym: string | null
  rccm: string | null
  ifu: string | null
  bank_account: string | null
  address: string | null
  city: string | null
  phone: string | null
  email: string | null
  brand_color: string | null
  accent_color?: string | null
  logo_url?: string | null
  legal_form?: string | null
  letterhead_mode?: 'generated' | 'image'
  letterhead_template?: 'classique' | 'bandeau' | 'centre'
  letterhead_tagline?: string | null
  header_url: string | null
  footer_url: string | null
  signature_url: string | null
  stamp_url: string | null
}

export function useBranding() {
  return useQuery({ queryKey: ['/structure'], queryFn: async () => (await api.get<Branding>('/structure')).data, staleTime: 60_000 })
}

export function useMarketDocs(id: number | string) {
  return useDocsList(`/markets/${id}`)
}

/** Documents d'un marché (« /markets/5 ») ou d'une commande privée (« /orders/3 »). */
export function useDocsList(base: string) {
  const [root, id] = base.split('/').filter(Boolean)
  return useQuery({ queryKey: [`/${root}`, 'docs', id], queryFn: async () => (await api.get<MarketDocs>(`${base}/documents`)).data })
}

export function useFieldCatalog() {
  return useQuery({
    queryKey: ['/document-templates', 'catalog'],
    queryFn: async () => (await api.get<FieldCatalog>('/document-templates/catalog')).data,
    staleTime: Infinity,
  })
}

/** Paramètres d'adresse qui ouvrent la fenêtre d'un document : « ?doc=bpf&lot=3 ». */
export const docSearch = (type: string, params: Record<string, string | number | undefined> = {}) => {
  const q = new URLSearchParams([['doc', type], ...Object.entries(params)
    .filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)] as [string, string])])
  return `?${q}`
}

/** Lien vers un document depuis l'extérieur du marché : onglet Documents + fenêtre ouverte. */
export const docUrl = (marketId: number, type: string, params: Record<string, string | number | undefined> = {}) =>
  `/marches/public/${marketId}/documents${docSearch(type, params)}`

/** Paramètres de la fenêtre, retirés à sa fermeture. */
export const DOC_PARAMS = ['doc', 'lot', 'staff', 'delivery', 'date']
