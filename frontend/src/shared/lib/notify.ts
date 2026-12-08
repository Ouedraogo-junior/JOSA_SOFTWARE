/**
 * Notifications des nouvelles alertes : son (synthétisé, aucun fichier à charger) et notification du navigateur.
 * Les navigateurs ne jouent un son qu'après une première interaction avec la page : le son est « déverrouillé »
 * au premier clic ou à la première touche.
 */
export type SoundName = 'carillon' | 'bip' | 'doux'

export interface NotifyPrefs {
  sound: boolean
  soundName: SoundName
  volume: number
  /** Notification du navigateur quand l'application est en arrière-plan. */
  browser: boolean
  /** « urgent » : alertes rouges/orange et validations à faire ; « all » : toutes. */
  scope: 'all' | 'urgent'
}

export const DEFAULT_PREFS: NotifyPrefs = { sound: true, soundName: 'carillon', volume: 0.6, browser: false, scope: 'all' }

const prefsKey = (userId: number) => `sm.notify.${userId}`

export function loadPrefs(userId: number): NotifyPrefs {
  try {
    return { ...DEFAULT_PREFS, ...JSON.parse(localStorage.getItem(prefsKey(userId)) ?? '{}') }
  } catch {
    return DEFAULT_PREFS
  }
}

export function savePrefs(userId: number, prefs: NotifyPrefs) {
  try {
    localStorage.setItem(prefsKey(userId), JSON.stringify(prefs))
  } catch {
    /* stockage indisponible : réglage pour cette visite seulement */
  }
  window.dispatchEvent(new Event('sm-notify-prefs'))
}

let ctx: AudioContext | null = null
/** Son demandé avant que le navigateur l'autorise : joué au premier geste de l'utilisateur. */
let pending: (() => void) | null = null

function audio(): AudioContext | null {
  const AC = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
  if (!AC) return null
  ctx ??= new AC()
  return ctx
}

/** À appeler une fois : le premier geste de l'utilisateur autorise le son pour la suite. */
export function unlockAudioOnGesture() {
  const unlock = () => {
    const c = audio()
    if (!c) return
    const done = () => {
      window.removeEventListener('pointerdown', unlock)
      window.removeEventListener('keydown', unlock)
      const play = pending
      pending = null
      play?.()
    }
    if (c.state === 'running') done()
    else c.resume().then(() => c.state === 'running' && done()).catch(() => undefined)
  }
  window.addEventListener('pointerdown', unlock)
  window.addEventListener('keydown', unlock)
}

const NOTES: Record<SoundName, [number, number, number][]> = {
  // [fréquence Hz, début s, durée s]
  carillon: [[880, 0, 0.35], [1318.5, 0.16, 0.5]],
  bip: [[1046.5, 0, 0.12], [1046.5, 0.18, 0.12]],
  doux: [[523.25, 0, 0.45], [659.25, 0.2, 0.6]],
}

export function playSound(name: SoundName, volume: number): boolean {
  const c = audio()
  if (!c) return false
  if (c.state !== 'running') {
    pending = () => playSound(name, volume)
    return false
  }
  const t0 = c.currentTime + 0.02
  for (const [freq, start, dur] of NOTES[name]) {
    const osc = c.createOscillator()
    const gain = c.createGain()
    osc.type = name === 'bip' ? 'square' : 'sine'
    osc.frequency.value = freq
    gain.gain.setValueAtTime(0.0001, t0 + start)
    gain.gain.exponentialRampToValueAtTime(Math.max(0.001, volume * (name === 'bip' ? 0.12 : 0.35)), t0 + start + 0.02)
    gain.gain.exponentialRampToValueAtTime(0.0001, t0 + start + dur)
    osc.connect(gain).connect(c.destination)
    osc.start(t0 + start)
    osc.stop(t0 + start + dur + 0.05)
  }
  return true
}

export function browserNotify(title: string, body: string, onClick?: () => void) {
  if (!('Notification' in window) || Notification.permission !== 'granted') return
  try {
    const n = new Notification(title, { body, icon: '/icons/icon-192.png', tag: 'sm-alert' })
    n.onclick = () => {
      window.focus()
      onClick?.()
      n.close()
    }
  } catch {
    /* certains navigateurs mobiles exigent le service worker : la cloche et le son suffisent */
  }
}
