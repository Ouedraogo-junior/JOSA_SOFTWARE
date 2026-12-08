import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../../shared/api/client'

export interface PlatformStructure {
  id: number
  name: string
  acronym: string | null
  legal_form: string | null
  rccm: string | null
  ifu: string | null
  city: string | null
  phone: string | null
  email: string | null
  address: string | null
  brand_color: string | null
  accent_color: string | null
  logo_url: string | null
  active: boolean
  created_at: string | null
  users: number
  markets: number
  orders: number
  expenses: number
  last_activity: string | null
  admins: { id: number; name: string; username: string | null }[]
  support_open: boolean
}

export interface PlatformUser {
  id: number
  name: string
  username: string | null
  email: string | null
  phone: string | null
  active: boolean
  is_platform_admin: boolean
  must_change_password: boolean
  last_login_at: string | null
  structures: { id: number; name: string; role: 'admin' | 'agent' }[]
}

export interface SupportEntry {
  id: number
  user: string
  structure?: string
  reason: string
  started_at: string
  ended_at: string | null
  open: boolean
}

export const usePlatformStructures = () =>
  useQuery({ queryKey: ['/admin', 'structures'], queryFn: async () => (await api.get<{ data: PlatformStructure[] }>('/admin/structures')).data.data })

export const usePlatformUsers = (q: string) =>
  useQuery({ queryKey: ['/admin', 'users', q], queryFn: async () => (await api.get<{ data: PlatformUser[] }>('/admin/users', { params: { q: q || undefined } })).data.data })

export const useSupportLog = () =>
  useQuery({ queryKey: ['/admin', 'support'], queryFn: async () => (await api.get<{ data: SupportEntry[] }>('/admin/support')).data.data })

/** Écriture dans l'espace Superadmin : tout l'espace se rafraîchit. */
export function usePlatformWrite() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ method, url, data }: { method: 'post' | 'put' | 'delete'; url: string; data?: unknown }) =>
      (await api.request({ method, url: `/admin${url}`, data })).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['/admin'] }),
  })
}

/** « 12/12/2026 à 09:40 » */
export const dateTime = (iso: string | null) => (iso ? new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }).replace(' ', ' à ') : '—')
