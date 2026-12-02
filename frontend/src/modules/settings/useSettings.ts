import { useQuery } from '@tanstack/react-query'
import { api } from '../../shared/api/client'

export type Settings = Record<string, Record<string, unknown>>

/** Paramètres de la structure active (taux, numérotation, documents, alertes). */
export function useSettings() {
  return useQuery({ queryKey: ['/settings'], queryFn: async () => (await api.get<Settings>('/settings')).data })
}
