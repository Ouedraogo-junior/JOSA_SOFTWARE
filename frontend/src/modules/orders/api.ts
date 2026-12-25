import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../shared/api/client'
import type { StoredFile } from '../../shared/api/resources'
import type { ExecutionExternal } from '../markets/api'
import type { DeliveryRecord } from '../markets/components/Deliveries'
import type { ReceiptRecord } from '../markets/components/Receipts'

export type OrderStatus = 'brouillon' | 'devis' | 'commandee' | 'livree' | 'facturee' | 'payee' | 'annulee'

export interface OrderSummary {
  id: number
  client: { id: number; name: string; contact_name: string | null } | null
  order_type: 'locale' | 'exterieure'
  ordered_on: string
  status: OrderStatus
  status_label: string
  products: string[]
  amounts_mode: 'HTVA' | 'TTC'
  total: number
  proforma_number: string | null
  invoice_number: string | null
  remaining: number
}

export interface OrderLine {
  id?: number
  product_id: number | null
  designation: string
  brand: string | null
  unit: string | null
  delivery_time: string | null
  quantity: number | string
  unit_price: number
  total?: number
  delivered_quantity?: number
}

export interface OrderAmounts {
  subtotal: number
  discount: number
  discount_rate: number
  ht: number
  vat_rate: number
  vat: number
  total: number
}

export interface OrderDetail extends OrderSummary {
  client: { id: number; type: string; name: string; contact_name: string | null; phone: string | null; email: string | null; address: string | null; ifu: string | null; rccm: string | null }
  client_id: number
  client_reference: string | null
  discount_type: 'percent' | 'amount' | null
  discount_value: number | null
  notes: string | null
  external: ExecutionExternal
  lines: OrderLine[]
  amounts: OrderAmounts
  lines_locked: boolean
  proforma_date: string | null
  confirmed_on: string | null
  confirmation_file_id: number | null
  confirmation_file: StoredFile | null
  deliveries: DeliveryRecord[]
  fully_delivered: boolean
  invoice_date: string | null
  settlement: { total: number; received: number; pending: number; remaining: number }
  receipts: ReceiptRecord[]
  margin: { receipts: number; expenses: number; margin: number } | null
  auto_expenses: Record<string, { id: number; amount: number; status: 'pending' | 'approved' | 'paid' | 'rejected' }>
  cancelled_at: string | null
  cancel_reason: string | null
  can_delete: boolean
  is_admin: boolean
}

/** Couleurs des statuts (maquette : brouillon gris, commandée bleu, livrée violet, facturée ambre, payée vert). */
export const ORDER_TONE: Record<OrderStatus, string> = {
  brouillon: 'badge-grey',
  devis: 'badge-grey',
  commandee: 'badge-blue',
  livree: 'badge-violet',
  facturee: 'badge-amber',
  payee: 'badge-green',
  annulee: 'badge-red',
}

export const orderKey = (id: number | string) => ['/orders', 'detail', String(id)]

export function useOrder(id: string | undefined) {
  return useQuery({ queryKey: orderKey(id ?? ''), queryFn: async () => (await api.get<OrderDetail>(`/orders/${id}`)).data, enabled: !!id })
}

export function useOrderStatuses() {
  return useQuery({
    queryKey: ['/orders', 'statuses'],
    queryFn: async () => (await api.get<{ key: OrderStatus; label: string; count: number }[]>('/orders/statuses')).data,
  })
}

/** Écritures d'une commande : la fiche renvoyée remplace le cache ; liste, dépenses, documents et cloche se rafraîchissent. */
export function useOrderWrite(id: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ method, url, data }: { method: 'post' | 'put' | 'delete'; url: string; data?: unknown }) =>
      (await api.request<OrderDetail & { delivery_id?: number }>({ method, url: `/orders/${id}${url}`, data })).data,
    onSuccess: (order) => {
      qc.setQueryData(orderKey(id), order)
      qc.invalidateQueries({ queryKey: ['/orders'], predicate: (q) => q.queryKey[1] !== 'detail' })
      qc.invalidateQueries({ queryKey: ['/expenses'] })
      qc.invalidateQueries({ queryKey: ['/alerts'] })
    },
  })
}

/** Calcul de la commande (comme le serveur) pour l'affichage en direct pendant la saisie. */
export function computeAmounts(lines: OrderLine[], discountType: string | null, discountValue: number, mode: 'HTVA' | 'TTC', vatRate: number) {
  const subtotal = lines.reduce((s, l) => s + Math.round((Number(l.quantity) || 0) * (l.unit_price || 0)), 0)
  const discount = discountType === 'percent' ? Math.round((subtotal * Math.min(100, discountValue)) / 100)
    : discountType === 'amount' ? Math.min(subtotal, Math.round(discountValue)) : 0
  const ht = subtotal - discount
  const vat = mode === 'TTC' ? Math.round((ht * vatRate) / 100) : 0
  return { subtotal, discount, discountRate: subtotal ? Math.round((discount / subtotal) * 10000) / 100 : 0, ht, vat, total: ht + vat }
}
