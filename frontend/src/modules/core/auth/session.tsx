import { createContext, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AxiosError } from 'axios'
import { api, fetchCsrfCookie, structureStore } from '../../../shared/api/client'
import type { Session, StructureSummary } from '../types'

interface SessionContextValue {
  session: Session | null
  loading: boolean
  structure: StructureSummary | null
  selectStructure: (id: number) => void
  login: (input: { login: string; password: string; remember: boolean }) => Promise<void>
  logout: () => Promise<void>
  refresh: () => Promise<unknown>
}

const SessionContext = createContext<SessionContextValue | null>(null)

async function fetchSession(): Promise<Session | null> {
  try {
    const { data } = await api.get<Session>('/me')
    return data
  } catch (e) {
    if (e instanceof AxiosError && e.response?.status === 401) return null
    throw e
  }
}

/** Applique les couleurs de la structure active à toute l'interface. */
function applyBranding(s: StructureSummary | null) {
  const root = document.documentElement.style
  if (s?.brand_color) root.setProperty('--brand', s.brand_color)
  else root.removeProperty('--brand')
  if (s?.accent_color) root.setProperty('--accent', s.accent_color)
  else root.removeProperty('--accent')
}

export function SessionProvider({ children }: { children: ReactNode }) {
  const qc = useQueryClient()
  const [structureId, setStructureId] = useState<number | null>(structureStore.get())

  const query = useQuery({ queryKey: ['session'], queryFn: fetchSession, staleTime: 5 * 60_000 })
  const session = query.data ?? null

  // Structure active : celle mémorisée si l'utilisateur y a encore accès,
  // sinon la seule disponible.
  const structure = useMemo(() => {
    if (!session) return null
    const found = session.structures.find((s) => s.id === structureId)
    if (found) return found
    return session.structures.length === 1 ? session.structures[0] : null
  }, [session, structureId])

  useEffect(() => {
    if (structure && structure.id !== structureStore.get()) structureStore.set(structure.id)
    applyBranding(structure)
  }, [structure])

  const loginMutation = useMutation({
    mutationFn: async (input: { login: string; password: string; remember: boolean }) => {
      await fetchCsrfCookie()
      const { data } = await api.post<Session>('/login', input)
      return data
    },
    onSuccess: (data) => qc.setQueryData(['session'], data),
  })

  const value: SessionContextValue = {
    session,
    loading: query.isLoading,
    structure,
    selectStructure: (id) => {
      structureStore.set(id)
      setStructureId(id)
      // Les données d'une structure ne doivent jamais rester affichées pour une autre.
      qc.removeQueries({ predicate: (q) => q.queryKey[0] !== 'session' })
    },
    login: async (input) => {
      await loginMutation.mutateAsync(input)
    },
    refresh: () => qc.invalidateQueries({ queryKey: ['session'] }),
    logout: async () => {
      await api.post('/logout').catch(() => undefined)
      structureStore.set(null)
      setStructureId(null)
      qc.clear()
      qc.setQueryData(['session'], null)
    },
  }

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>
}

export function useSession() {
  const ctx = useContext(SessionContext)
  if (!ctx) throw new Error('useSession doit être utilisé dans SessionProvider')
  return ctx
}
