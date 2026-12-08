import { useState } from 'react'
import { DEFAULT_PREFS, loadPrefs, playSound, savePrefs, unlockAudioOnGesture, type NotifyPrefs, type SoundName } from '../../../shared/lib/notify'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'

/** Réglages des notifications des alertes, pour cet appareil : son, type de son, volume, notification du navigateur. */
export function NotificationSettings({ userId }: { userId: number }) {
  const toast = useToast()
  const [p, setP] = useState<NotifyPrefs>(() => loadPrefs(userId))
  const update = (patch: Partial<NotifyPrefs>) => {
    const next = { ...p, ...patch }
    setP(next)
    savePrefs(userId, next)
  }
  const supported = 'Notification' in window
  const permission = supported ? Notification.permission : 'denied'

  async function enableBrowser(on: boolean) {
    if (!on) return update({ browser: false })
    if (!supported) return toast("Ce navigateur n'affiche pas de notifications.", 'error')
    const result = permission === 'granted' ? 'granted' : await Notification.requestPermission()
    if (result === 'granted') update({ browser: true })
    else toast('Notifications refusées par le navigateur : autorisez-les dans les réglages du site.', 'error')
  }

  function test() {
    unlockAudioOnGesture()
    if (!playSound(p.soundName, p.volume)) {
      // Premier geste : le son est débloqué, on rejoue juste après.
      setTimeout(() => playSound(p.soundName, p.volume), 120)
    }
  }

  return (
    <section className="card account-card notify-card">
      <h2><Icon name="bell" className="icon icon-sm" /> Notifications des alertes</h2>
      <p className="small muted">Un son à l'arrivée d'une nouvelle alerte (dépense à valider, date de dépôt proche, paiement en retard…), tant que l'application est ouverte. Réglage propre à cet appareil.</p>

      <label className="check">
        <input type="checkbox" checked={p.sound} onChange={(e) => update({ sound: e.target.checked })} />
        <span className="grow"><b>Jouer un son</b></span>
      </label>
      {p.sound && (
        <div className="notify-row">
          <div className="seg" role="radiogroup" aria-label="Son">
            {(['carillon', 'doux', 'bip'] as SoundName[]).map((s) => (
              <button key={s} type="button" role="radio" aria-checked={p.soundName === s} className={p.soundName === s ? 'on navy' : ''}
                onClick={() => { update({ soundName: s }); playSound(s, p.volume) }}>{s === 'carillon' ? 'Carillon' : s === 'doux' ? 'Doux' : 'Bip'}</button>
            ))}
          </div>
          <label className="notify-volume">
            <span className="small">Volume</span>
            <input type="range" min={0.1} max={1} step={0.05} value={p.volume} onChange={(e) => update({ volume: Number(e.target.value) })} />
          </label>
          <button type="button" className="btn btn-sm" onClick={test}><Icon name="bell" /> Tester</button>
        </div>
      )}

      <label className="check">
        <input type="checkbox" checked={p.scope === 'urgent'} onChange={(e) => update({ scope: e.target.checked ? 'urgent' : 'all' })} />
        <span className="grow"><b>Seulement les alertes importantes</b><span className="small muted"> — retards, échéances proches, validations à faire</span></span>
      </label>

      <label className="check">
        <input type="checkbox" checked={p.browser && permission === 'granted'} disabled={!supported} onChange={(e) => enableBrowser(e.target.checked)} />
        <span className="grow"><b>Notification du navigateur</b><span className="small muted"> — quand l'application est dans un autre onglet ou réduite</span></span>
      </label>
      {permission === 'denied' && supported && <p className="tiny muted">Le navigateur bloque les notifications pour ce site : autorisez-les dans ses réglages (icône du cadenas).</p>}

      <p className="tiny muted">Les navigateurs n'autorisent le son qu'après un premier clic dans la page : touchez l'écran une fois après l'ouverture.
        {JSON.stringify(p) !== JSON.stringify(DEFAULT_PREFS) && <> · <button type="button" className="linklike" onClick={() => update(DEFAULT_PREFS)}>Réglages par défaut</button></>}</p>
    </section>
  )
}
