import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'

const SLOTS = [
  { kind: 'header', url: 'header_url', label: 'En-tête des documents', hint: 'Bandeau du haut du papier à en-tête (image large, PNG ou JPG).', wide: true },
  { kind: 'footer', url: 'footer_url', label: 'Pied de page des documents', hint: 'Bandeau du bas (adresse, téléphones…).', wide: true },
  { kind: 'signature', url: 'signature_url', label: 'Signature du signataire', hint: 'Fond transparent (PNG) de préférence.', wide: false },
  { kind: 'stamp', url: 'stamp_url', label: 'Cachet', hint: 'Fond transparent (PNG) de préférence.', wide: false },
] as const

/**
 * Papier à en-tête, signature et cachet utilisés dans tous les documents générés.
 * Sans en-tête, les documents affichent un en-tête texte (nom, RCCM, IFU, contacts).
 */
export function BrandingSection({ values, onChange }: { values: Values; onChange: (data: Values) => void }) {
  return (
    <section className="card settings-section">
      <h2>Documents : en-tête, signature et cachet</h2>
      <div className="branding-grid">
        {SLOTS.map((s) => (
          <ImageSlot key={s.kind} kind={s.kind} label={s.label} hint={s.hint} wide={s.wide}
            url={values[s.url] as string | null} onChange={onChange} />
        ))}
      </div>
    </section>
  )
}

function ImageSlot({ kind, label, hint, wide, url, onChange }: {
  kind: string; label: string; hint: string; wide: boolean; url: string | null; onChange: (data: Values) => void
}) {
  const qc = useQueryClient()
  const toast = useToast()
  const input = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)

  async function run(request: Promise<{ data: Values }>, message: string) {
    setBusy(true)
    try {
      const { data } = await request
      qc.setQueryData(['/structure'], data)
      onChange(data)
      toast(message)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className={`branding-slot${wide ? ' wide' : ''}`}>
      <b className="small">{label}</b>
      <div className="branding-preview">
        {url ? <img src={url} alt={label} /> : <span className="muted small"><Icon name="image" /> Aucune image</span>}
      </div>
      <div className="branding-actions">
        <button type="button" className="btn btn-sm" disabled={busy} onClick={() => input.current?.click()}>
          <Icon name="upload" /> {url ? 'Remplacer' : 'Ajouter'}
        </button>
        {url && (
          <button type="button" className="btn btn-sm btn-ghost btn-danger-text" disabled={busy}
            onClick={() => run(api.delete<Values>(`/structure/images/${kind}`), 'Image retirée.')}>
            <Icon name="trash" /> Retirer
          </button>
        )}
      </div>
      <span className="field-hint">{hint}</span>
      <input ref={input} type="file" hidden accept="image/png,image/jpeg,image/webp"
        onChange={(e) => {
          const f = e.target.files?.[0]
          e.target.value = ''
          if (!f) return
          const form = new FormData()
          form.append('image', f)
          run(api.post<Values>(`/structure/images/${kind}`, form), 'Image enregistrée.')
        }} />
    </div>
  )
}
