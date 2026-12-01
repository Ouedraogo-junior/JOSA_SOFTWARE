import { useState } from 'react'
import { Icon } from '../ui/Icon'
import { usePwa } from './PwaProvider'
import './pwa.css'

const DISMISS_KEY = 'sm.installDismissed'

/** Bandeau : hors ligne, nouvelle version disponible, ou proposition d'installation. */
export function PwaBanner() {
  const { online, needRefresh, update, installEvent, clearInstall } = usePwa()
  const [dismissed, setDismissed] = useState(() => {
    try {
      return localStorage.getItem(DISMISS_KEY) === '1'
    } catch {
      return false
    }
  })

  if (!online) {
    return (
      <div className="pwa-banner pwa-offline" role="status">
        <Icon name="wifiOff" />
        <span>Hors ligne : les données affichées peuvent ne pas être à jour. Les modifications sont impossibles.</span>
      </div>
    )
  }

  if (needRefresh) {
    return (
      <div className="pwa-banner" role="status">
        <Icon name="download" />
        <span>Une nouvelle version est disponible.</span>
        <button className="btn btn-primary" onClick={update}>
          Mettre à jour
        </button>
      </div>
    )
  }

  if (installEvent && !dismissed) {
    return (
      <div className="pwa-banner" role="status">
        <Icon name="download" />
        <span>Installez l'application sur cet appareil pour l'ouvrir en un geste.</span>
        <button
          className="btn btn-primary"
          onClick={async () => {
            await installEvent.prompt()
            clearInstall()
          }}
        >
          Installer
        </button>
        <button
          className="btn btn-ghost"
          onClick={() => {
            setDismissed(true)
            try {
              localStorage.setItem(DISMISS_KEY, '1')
            } catch {
              /* ignoré */
            }
          }}
        >
          Plus tard
        </button>
      </div>
    )
  }

  return null
}
