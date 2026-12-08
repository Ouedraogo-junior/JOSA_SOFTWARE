import { useEffect, useRef, useState } from 'react'
import { api, errorMessage } from '../../shared/api/client'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { cropBand, detectBands, renderToCanvas, type Bands } from './letterheadDetect'

/**
 * « Importer mon papier à en-tête » : la page A4 vierge (PDF, ou photo / scan) ; l'en-tête et le pied de page
 * sont repérés et découpés automatiquement, avec deux réglettes pour ajuster.
 */
export function LetterheadImport({ onDone, onCancel }: { onDone: (data: Values) => void; onCancel: () => void }) {
  const toast = useToast()
  const input = useRef<HTMLInputElement>(null)
  const holder = useRef<HTMLDivElement>(null)
  const [page, setPage] = useState<HTMLCanvasElement | null>(null)
  const [bands, setBands] = useState<Bands>({ headerEnd: 0.15, footerStart: 0.88 })
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (page && holder.current) holder.current.replaceChildren(page)
  }, [page])

  async function load(file: File) {
    setBusy(true)
    try {
      const canvas = await renderToCanvas(file)
      canvas.className = 'lhi-canvas'
      setBands(detectBands(canvas))
      setPage(canvas)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  async function save() {
    if (!page) return
    setBusy(true)
    try {
      let data: Values = {}
      for (const [kind, from, to] of [['header', 0, bands.headerEnd], ['footer', bands.footerStart, 1]] as const) {
        if (to - from < 0.01) {
          await api.delete(`/structure/images/${kind}`).catch(() => undefined)
          continue
        }
        const form = new FormData()
        form.append('image', await cropBand(page, from, to), `${kind}.jpg`)
        data = (await api.post<Values>(`/structure/images/${kind}`, form)).data
      }
      toast('Papier à en-tête importé : il est utilisé dans tous les documents.')
      onDone(data)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  const pct = (v: number) => `${(v * 100).toFixed(1)}%`

  return (
    <div className="inline-create lhi">
      <div className="inline-create-head"><b><Icon name="upload" /> Importer mon papier à en-tête</b></div>
      {!page ? (
        <>
          <p className="small">Déposez votre <b>page A4 vierge à en-tête</b> : un PDF (dans Word : « Fichier › Enregistrer sous › PDF »), ou une photo / un scan bien droit.
            Le logiciel repère le bandeau du haut et celui du bas.</p>
          <div className="inline-create-actions">
            <button className="btn btn-ghost" onClick={onCancel}>Annuler</button>
            <button className="btn btn-primary" disabled={busy} onClick={() => input.current?.click()}>
              {busy ? 'Lecture…' : <><Icon name="upload" /> Choisir le fichier</>}
            </button>
          </div>
        </>
      ) : (
        <>
          <p className="small">Vérifiez les deux zones repérées (en couleur). Ajustez avec les réglettes si besoin : tout ce qui est dans la zone sera imprimé sur chaque page.</p>
          <div className="lhi-stage">
            <div className="lhi-page">
              <div ref={holder} />
              <div className="lhi-zone lhi-head" style={{ height: pct(bands.headerEnd) }}><span>En-tête</span></div>
              <div className="lhi-zone lhi-foot" style={{ top: pct(bands.footerStart), height: pct(1 - bands.footerStart) }}><span>Pied de page</span></div>
            </div>
            <div className="lhi-controls">
              <label className="field">
                <span>Bas de l'en-tête : {Math.round(bands.headerEnd * 297)} mm</span>
                <input type="range" min={0} max={0.45} step={0.002} value={bands.headerEnd}
                  onChange={(e) => setBands((b) => ({ ...b, headerEnd: Number(e.target.value) }))} />
              </label>
              <label className="field">
                <span>Haut du pied de page : {Math.round((1 - bands.footerStart) * 297)} mm de haut</span>
                <input type="range" min={0.55} max={1} step={0.002} value={bands.footerStart}
                  onChange={(e) => setBands((b) => ({ ...b, footerStart: Number(e.target.value) }))} />
              </label>
              <p className="tiny muted">Une zone vide (réglette au bord) n'est pas utilisée : pas d'en-tête ou pas de pied de page.</p>
              <div className="inline-create-actions">
                <button className="btn btn-ghost" onClick={() => setPage(null)}>Autre fichier</button>
                <button className="btn btn-primary" disabled={busy} onClick={save}><Icon name="check" /> {busy ? 'Enregistrement…' : 'Utiliser ce papier à en-tête'}</button>
              </div>
            </div>
          </div>
        </>
      )}
      <input ref={input} type="file" hidden accept="application/pdf,image/png,image/jpeg,image/webp"
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) load(f) }} />
    </div>
  )
}
