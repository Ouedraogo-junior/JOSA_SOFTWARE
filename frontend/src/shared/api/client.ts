import axios, { AxiosError } from 'axios'

const STRUCTURE_KEY = 'sm.structureId'

/** Structure active, mémorisée sur l'appareil et envoyée à chaque requête. */
export const structureStore = {
  get(): number | null {
    try {
      const v = localStorage.getItem(STRUCTURE_KEY)
      return v ? Number(v) : null
    } catch {
      return null
    }
  },
  set(id: number | null) {
    try {
      if (id === null) localStorage.removeItem(STRUCTURE_KEY)
      else localStorage.setItem(STRUCTURE_KEY, String(id))
    } catch {
      /* stockage indisponible (navigation privée) : on continue sans */
    }
  },
}

export const api = axios.create({
  baseURL: '/api',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})

api.interceptors.request.use((config) => {
  const id = structureStore.get()
  if (id) config.headers.set('X-Structure-Id', String(id))
  return config
})

/** Récupère le cookie CSRF de Sanctum avant une connexion. */
export function fetchCsrfCookie() {
  return axios.get('/sanctum/csrf-cookie', { withCredentials: true })
}

/** Message lisible pour l'utilisateur à partir d'une erreur d'API. */
export function errorMessage(error: unknown): string {
  if (error instanceof AxiosError) {
    if (!error.response) return 'Connexion impossible. Vérifiez votre accès à Internet.'
    const data = error.response.data as { message?: string; errors?: Record<string, string[]> }
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined
    return first ?? data?.message ?? 'Une erreur est survenue.'
  }
  return 'Une erreur est survenue.'
}
