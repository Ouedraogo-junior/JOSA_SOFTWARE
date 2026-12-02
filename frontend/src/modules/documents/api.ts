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
  scope: 'lot' | 'staff' | null
  saved: (number | null)[]
}

export interface MarketDocs {
  documents: DocCatalogEntry[]
  lots: { id: number; name: string }[]
  staff: { id: number; full_name: string; position: string | null }[]
  technical_pieces: string[]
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
  header_url: string | null
  footer_url: string | null
  signature_url: string | null
  stamp_url: string | null
}

export function useBranding() {
  return useQuery({ queryKey: ['/structure'], queryFn: async () => (await api.get<Branding>('/structure')).data, staleTime: 60_000 })
}

export function useMarketDocs(id: number | string) {
  return useQuery({ queryKey: ['/markets', 'docs', String(id)], queryFn: async () => (await api.get<MarketDocs>(`/markets/${id}/documents`)).data })
}

export function useFieldCatalog() {
  return useQuery({
    queryKey: ['/document-templates', 'catalog'],
    queryFn: async () => (await api.get<FieldCatalog>('/document-templates/catalog')).data,
    staleTime: Infinity,
  })
}

/** Lien vers l'aperçu d'un document d'un marché. */
export const docUrl = (marketId: number, type: string, params: Record<string, string | number | undefined> = {}) => {
  const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== undefined && v !== '').map(([k, v]) => [k, String(v)]))
  return `/marches/public/${marketId}/document/${type}${q.toString() ? `?${q}` : ''}`
}
