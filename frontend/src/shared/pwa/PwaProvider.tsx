import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { useRegisterSW } from 'virtual:pwa-register/react'

export interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>
}

interface PwaState {
  online: boolean
  needRefresh: boolean
  update: () => void
  installEvent: BeforeInstallPromptEvent | null
  clearInstall: () => void
}

const PwaContext = createContext<PwaState | null>(null)

/**
 * Enregistre le service worker dès l'ouverture de l'application (y compris sur
 * l'écran de connexion) et suit l'état réseau, les mises à jour et l'installation.
 */
export function PwaProvider({ children }: { children: ReactNode }) {
  const [online, setOnline] = useState(navigator.onLine)
  const [installEvent, setInstallEvent] = useState<BeforeInstallPromptEvent | null>(null)
  const {
    needRefresh: [needRefresh],
    updateServiceWorker,
  } = useRegisterSW()

  useEffect(() => {
    const on = () => setOnline(true)
    const off = () => setOnline(false)
    const install = (e: Event) => {
      e.preventDefault()
      setInstallEvent(e as BeforeInstallPromptEvent)
    }
    window.addEventListener('online', on)
    window.addEventListener('offline', off)
    window.addEventListener('beforeinstallprompt', install)
    return () => {
      window.removeEventListener('online', on)
      window.removeEventListener('offline', off)
      window.removeEventListener('beforeinstallprompt', install)
    }
  }, [])

  return (
    <PwaContext.Provider
      value={{
        online,
        needRefresh,
        update: () => updateServiceWorker(true),
        installEvent,
        clearInstall: () => setInstallEvent(null),
      }}
    >
      {children}
    </PwaContext.Provider>
  )
}

export function usePwa() {
  const ctx = useContext(PwaContext)
  if (!ctx) throw new Error('usePwa doit être utilisé dans PwaProvider')
  return ctx
}
