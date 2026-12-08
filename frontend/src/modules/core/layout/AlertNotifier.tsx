import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { browserNotify, loadPrefs, playSound, unlockAudioOnGesture, type NotifyPrefs } from '../../../shared/lib/notify'
import { useSession } from '../auth/session'
import { useAlerts, type AlertItem } from './alerts'

/**
 * Son et notification à l'arrivée d'une nouvelle alerte (cloche).
 * Une alerte déjà signalée ne sonne plus ; une alerte « compteur » (dépenses en attente) resonne quand le nombre augmente.
 * À la toute première visite, les alertes existantes sont notées comme vues, sans bruit.
 */
const fingerprint = (a: AlertItem) => (a.key.endsWith('.pending') ? `${a.key}|${a.title}` : a.key)
const urgent = (a: AlertItem) => a.tone === 'red' || a.tone === 'orange' || a.tone === 'blue'

export function AlertNotifier() {
  const { session, structure } = useSession()
  const navigate = useNavigate()
  const alerts = useAlerts()
  const userId = session?.user.id ?? 0
  const [prefs, setPrefs] = useState<NotifyPrefs>(() => loadPrefs(userId))
  const unlocked = useRef(false)

  useEffect(() => {
    if (!unlocked.current) {
      unlockAudioOnGesture()
      unlocked.current = true
    }
    const reload = () => setPrefs(loadPrefs(userId))
    window.addEventListener('sm-notify-prefs', reload)
    return () => window.removeEventListener('sm-notify-prefs', reload)
  }, [userId])

  useEffect(() => {
    if (!alerts.data || !structure) return
    const key = `sm.seen.${userId}.${structure.id}`
    let seen: string[] | null = null
    try {
      seen = JSON.parse(localStorage.getItem(key) ?? 'null')
    } catch {
      seen = null
    }
    const current = alerts.data.map(fingerprint)
    const fresh = seen === null ? [] : alerts.data.filter((a) => !seen!.includes(fingerprint(a)))
    try {
      localStorage.setItem(key, JSON.stringify(current))
    } catch {
      /* rien */
    }
    const relevant = fresh.filter((a) => prefs.scope === 'all' || urgent(a))
    if (relevant.length === 0) return

    if (prefs.sound) playSound(prefs.soundName, prefs.volume)
    if (prefs.browser && document.visibilityState === 'hidden') {
      const first = relevant[0]
      browserNotify(
        relevant.length > 1 ? `${relevant.length} nouvelles alertes — ${structure.acronym ?? structure.name}` : first.title,
        relevant.length > 1 ? relevant.map((a) => a.title).slice(0, 3).join('\n') : first.subtitle ?? '',
        () => first.link && navigate(first.link),
      )
    }
  }, [alerts.data, structure, userId, prefs, navigate])

  return null
}
