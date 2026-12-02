import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../shared/api/client'
import type { StoredFile } from '../../shared/api/resources'

export type ExpenseStatus = 'pending' | 'approved' | 'paid' | 'rejected'

export interface Expense {
  id: number
  expense_category_id: number
  category: { id: number; name: string; code: string | null }
  subject_type: string | null
  subject_id: number | null
  subject_label: string | null
  spent_on: string
  label: string
  beneficiary: string | null
  amount: number
  status: ExpenseStatus
  is_auto: boolean
  file_id: number | null
  file: StoredFile | null
  requester: { id: number; name: string } | null
  validator: { id: number; name: string } | null
  validated_at: string | null
  rejection_reason: string | null
  paid_on: string | null
  payment_method: string | null
  payment_reference: string | null
  payment_file: StoredFile | null
  payer: { id: number; name: string } | null
  created_at: string
  can_edit: boolean
  can_delete: boolean
  is_mine: boolean
}

export interface ExpenseSummary {
  statuses: Record<ExpenseStatus, { count: number; amount: number }>
  total_count: number
  last_30_days: number
  linked_percent: number
  mine_count: number
}

/** Libellés et couleurs des états, repris de la maquette. */
export const STATUS: Record<ExpenseStatus, { label: string; tone: string }> = {
  pending: { label: 'En attente', tone: 'badge-amber' },
  approved: { label: 'Approuvée', tone: 'badge-blue' },
  paid: { label: 'Payée', tone: 'badge-green' },
  rejected: { label: 'Rejetée', tone: 'badge-red' },
}

export const PAYMENT_METHODS = [
  { value: 'especes', label: 'Espèces' },
  { value: 'cheque', label: 'Chèque' },
  { value: 'virement', label: 'Virement' },
  { value: 'mobile_money', label: 'Mobile money' },
  { value: 'debit_compte', label: 'Débit du compte' },
]

export const paymentLabel = (v: string | null) => PAYMENT_METHODS.find((m) => m.value === v)?.label ?? v ?? '—'

export function useExpenseSummary(enabled = true) {
  return useQuery({
    queryKey: ['/expenses', 'summary'],
    queryFn: async () => (await api.get<ExpenseSummary>('/expenses/summary')).data,
    staleTime: 30_000,
    refetchInterval: 120_000,
    enabled,
  })
}

export function useExpenseSubjects() {
  return useQuery({
    queryKey: ['/expenses', 'subjects'],
    queryFn: async () => (await api.get<{ data: { type: string; id: number; label: string }[] }>('/expenses/subjects')).data.data,
    staleTime: 60_000,
  })
}

/** Approuver, rejeter, payer : rafraîchit la liste, les chiffres et la cloche. */
export function useExpenseAction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, action, values }: { id: number; action: 'approve' | 'reject' | 'pay'; values?: Record<string, unknown> }) =>
      (await api.post<Expense>(`/expenses/${id}/${action}`, values ?? {})).data,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['/expenses'] })
      qc.invalidateQueries({ queryKey: ['/alerts'] })
    },
  })
}
