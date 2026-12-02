import { useQuery } from '@tanstack/react-query'
import { api } from '../../../shared/api/client'
import type { IconName } from '../../../shared/ui/Icon'

export interface AlertItem {
  key: string
  icon: IconName
  tone: 'red' | 'orange' | 'amber' | 'blue' | 'green'
  title: string
  subtitle: string | null
  link: string | null
}

/** Alertes de la structure (pièces, dépenses à valider…), rafraîchies toutes les 2 minutes. */
export function useAlerts() {
  return useQuery({
    queryKey: ['/alerts'],
    queryFn: async () => (await api.get<{ data: AlertItem[] }>('/alerts')).data.data,
    refetchInterval: 120_000,
    staleTime: 30_000,
  })
}
