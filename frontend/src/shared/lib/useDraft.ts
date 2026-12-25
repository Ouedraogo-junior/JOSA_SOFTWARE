import { useEffect, useRef, useState } from 'react'
import { structureStore } from '../api/client'

/**
 * Brouillon automatique : tant qu'une saisie n'est pas enregistrée, elle est gardée dans le navigateur
 * (retour en arrière, page fermée, coupure de connexion). En revenant, on propose de la reprendre.
 * Le brouillon est propre à la structure et à l'écran (« key »), et effacé dès que la saisie est enregistrée.
 */
export interface Draft<T> {
  value: T
  savedAt: number
}

const PREFIX = 'sm.draft.'
const fullKey = (key: string) => `${PREFIX}${structureStore.get() ?? 0}.${key}`

export function readDraft<T>(key: string): Draft<T> | null {
  try {
    const raw = localStorage.getItem(fullKey(key))
    return raw ? (JSON.parse(raw) as Draft<T>) : null
  } catch {
    return null
  }
}

export function clearDraft(key: string) {
  try {
    localStorage.removeItem(fullKey(key))
  } catch { /* stockage indisponible */ }
}

export function writeDraft<T>(key: string, value: T) {
  try {
    localStorage.setItem(fullKey(key), JSON.stringify({ value, savedAt: Date.now() }))
  } catch { /* plein ou indisponible : on n'empêche pas la saisie */ }
}

/**
 * @param key   écran concerné, par exemple « market.12.financiere » ; null pour ne rien garder
 * @param value saisie en cours
 * @param dirty vrai tant que la saisie diffère de ce qui est enregistré
 */
export function useDraft<T>(key: string | null, value: T, dirty: boolean) {
  // Brouillon retrouvé à l'ouverture de l'écran (lu une seule fois).
  const [found, setFound] = useState<Draft<T> | null>(() => (key ? readDraft<T>(key) : null))
  const latest = useRef(value)
  useEffect(() => { latest.current = value })
  // Saisie abandonnée volontairement (« Annuler ») ou enregistrée : rien à garder en quittant l'écran.
  const done = useRef(false)

  useEffect(() => {
    if (!key) return
    if (dirty) done.current = false
    if (!dirty) {
      // Rien à garder… sauf un brouillon pas encore repris ni écarté.
      if (!found) clearDraft(key)
      return
    }
    const t = window.setTimeout(() => { if (!done.current) writeDraft(key, latest.current) }, 500)
    return () => window.clearTimeout(t)
  }, [key, value, dirty, found])

  // Page fermée ou rechargée pendant l'attente : on écrit tout de suite, et le navigateur demande confirmation.
  useEffect(() => {
    if (!key || !dirty) return
    const onLeave = (e: BeforeUnloadEvent) => {
      writeDraft(key, latest.current)
      e.preventDefault()
      e.returnValue = ''
    }
    const onHide = () => { if (document.visibilityState === 'hidden') writeDraft(key, latest.current) }
    window.addEventListener('beforeunload', onLeave)
    document.addEventListener('visibilitychange', onHide)
    return () => {
      window.removeEventListener('beforeunload', onLeave)
      document.removeEventListener('visibilitychange', onHide)
      // L'écran se ferme (retour en arrière dans l'application) : la saisie est gardée.
      if (!done.current) writeDraft(key, latest.current)
    }
  }, [key, dirty])

  return {
    /** Brouillon trouvé en arrivant, à proposer. */
    found,
    /** Le brouillon proposé a été repris : il sera remplacé par la saisie en cours. */
    restored: () => setFound(null),
    /** Le brouillon proposé est écarté. */
    discard: () => { if (key) clearDraft(key); setFound(null) },
    /** Saisie enregistrée, ou abandonnée avec « Annuler » : plus de brouillon. */
    clear: () => { done.current = true; if (key) clearDraft(key); setFound(null) },
  }
}

/** « il y a 5 min », « hier à 14:32 »… pour le bandeau de reprise. */
export function draftAge(at: number) {
  const min = Math.round((Date.now() - at) / 60000)
  if (min < 1) return "à l'instant"
  if (min < 60) return `il y a ${min} min`
  const d = new Date(at)
  const time = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
  const today = new Date().toDateString() === d.toDateString()
  return today ? `aujourd'hui à ${time}` : `le ${d.toLocaleDateString('fr-FR')} à ${time}`
}
