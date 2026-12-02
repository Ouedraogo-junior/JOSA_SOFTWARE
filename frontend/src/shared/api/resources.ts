import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from './client'

/** Réponse paginée des listes de l'API (ResourceController). */
export interface ListResponse<T> {
  data: T[]
  meta: { total?: number; page?: number; last_page?: number; can_write: boolean }
}

export interface Identified {
  id: number
}

/** Liste d'une ressource, par ex. useList('/products', { q: 'savon' }). */
export function useList<T>(endpoint: string, params: Record<string, string | number | boolean | undefined> = {}) {
  return useQuery({
    queryKey: [endpoint, 'list', params],
    queryFn: async () => (await api.get<ListResponse<T>>(endpoint, { params })).data,
    placeholderData: keepPreviousData,
  })
}

/** Toutes les entrées actives d'une liste courte (menus déroulants). */
export function useOptions<T>(endpoint: string, enabled = true) {
  return useQuery({
    queryKey: [endpoint, 'options'],
    queryFn: async () => (await api.get<ListResponse<T>>(endpoint, { params: { per_page: 500, active_only: 1 } })).data.data,
    staleTime: 5 * 60_000,
    enabled,
  })
}

/**
 * Création ou modification selon la présence d'un id.
 * $also : autres listes à rafraîchir (ex. une pièce avec un coût crée une dépense et change les alertes).
 */
export function useSave<T extends Identified>(endpoint: string, also: string[] = []) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, values }: { id?: number; values: Record<string, unknown> }) =>
      id
        ? (await api.put<T>(`${endpoint}/${id}`, values)).data
        : (await api.post<T>(endpoint, values)).data,
    onSuccess: () => [endpoint, ...also].forEach((key) => qc.invalidateQueries({ queryKey: [key] })),
  })
}

export function useRemove(endpoint: string, also: string[] = []) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async (id: number) => (await api.delete(`${endpoint}/${id}`)).data,
    onSuccess: () => [endpoint, ...also].forEach((key) => qc.invalidateQueries({ queryKey: [key] })),
  })
}

export interface StoredFile {
  id: number
  original_name: string
  mime: string | null
  size: number
  url: string
}

/** Téléversement d'un fichier joint ; renvoie son identifiant. */
export async function uploadFile(file: File): Promise<StoredFile> {
  const form = new FormData()
  form.append('file', file)
  return (await api.post<StoredFile>('/files', form)).data
}

/** Erreurs de validation champ par champ (réponse 422 de Laravel). */
export function fieldErrors(error: unknown): Record<string, string> {
  const data = (error as { response?: { status?: number; data?: { errors?: Record<string, string[]> } } })?.response
  if (data?.status !== 422 || !data.data?.errors) return {}
  return Object.fromEntries(Object.entries(data.data.errors).map(([k, v]) => [k, v[0]]))
}
