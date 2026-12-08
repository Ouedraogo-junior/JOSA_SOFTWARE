import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import type { Branding } from '../documents/api'
import { GeneratedFooter, GeneratedHeader } from '../documents/Letterhead'
import { LetterheadImport } from './LetterheadImport'
import '../documents/document.css'

const BANDS = [
  { kind: 'header', url: 'header_url', label: 'En-tête', hint: 'Bandeau du haut (image large, PNG ou JPG).', wide: true },
  { kind: 'footer', url: 'footer_url', label: 'Pied de page', hint: 'Bandeau du bas (adresse, téléphones…).', wide: true },
] as const
const SIGNS = [
  { kind: 'signature', url: 'signature_url', label: 'Signature du signataire', hint: 'Fond transparent (PNG) de préférence.', wide: false },
  { kind: 'stamp', url: 'stamp_url', label: 'Cachet', hint: 'Fond transparent (PNG) de préférence.', wide: false },
] as const

const TEMPLATES = [
  { key: 'classique', label: 'Classique', hint: 'Logo et nom à gauche, identifiants à droite' },
  { key: 'bandeau', label: 'Bandeau', hint: 'Bande pleine aux couleurs de la structure' },
  { key: 'centre', label: 'Centré', hint: 'Logo au-dessus, tout centré' },
] as const

/** Les informations du formulaire, au format du papier à en-tête des documents. */
const toBranding = (v: Values, template?: string): Branding => ({
  name: String(v.name ?? ''), acronym: (v.acronym as string) ?? null, rccm: (v.rccm as string) ?? null, ifu: (v.ifu as string) ?? null,
  bank_account: (v.bank_account as string) ?? null, address: (v.address as string) ?? null, city: (v.city as string) ?? null,
  phone: (v.phone as string) ?? null, email: (v.email as string) ?? null, brand_color: (v.brand_color as string) ?? null,
  accent_color: (v.accent_color as string) ?? null, logo_url: (v.logo_url as string) ?? null, legal_form: (v.legal_form as string) ?? null,
  letterhead_mode: 'generated', letterhead_template: (template ?? v.letterhead_template ?? 'classique') as Branding['letterhead_template'],
  letterhead_tagline: (v.letterhead_tagline as string) ?? null,
  header_url: null, footer_url: null, signature_url: null, stamp_url: null,
})

/**
 * Papier à en-tête des documents, en deux façons :
 * - généré : un modèle au choix, rempli avec le logo, les informations et les couleurs de la structure ;
 * - importé : la page à en-tête existante (PDF ou photo), découpée automatiquement.
 * Puis la signature et le cachet.
 */
export function BrandingSection({ values, onChange, onField }: { values: Values; onChange: (data: Values) => void; onField: (name: string, value: unknown) => void }) {
  const [importing, setImporting] = useState(false)
  const mode = (values.letterhead_mode as string) ?? 'generated'

  return (
    <section className="card settings-section">
      <h2>Papier à en-tête des documents</h2>
      <div className="seg lh-mode" role="radiogroup" aria-label="Papier à en-tête">
        {([['generated', 'Modèle généré'], ['image', 'Mon papier à en-tête']] as const).map(([v, label]) => (
          <button key={v} type="button" role="radio" aria-checked={mode === v} className={mode === v ? 'on navy' : ''} onClick={() => onField('letterhead_mode', v)}>{label}</button>
        ))}
      </div>

      {mode === 'generated' ? (
        <>
          <p className="small muted">Composé automatiquement avec votre logo, les informations ci-dessus (raison sociale, RCCM, IFU, compte, adresse, téléphones, e-mail) et vos couleurs. Rien à découper.</p>
          <div className="lh-templates" role="radiogroup" aria-label="Modèle">
            {TEMPLATES.map((t) => (
              <button key={t.key} type="button" role="radio" aria-checked={values.letterhead_template === t.key}
                className={`lh-template${(values.letterhead_template ?? 'classique') === t.key ? ' on' : ''}`} onClick={() => onField('letterhead_template', t.key)}>
                <span className="lh-mini"><span className="lh-mini-sheet"><GeneratedHeader b={toBranding(values, t.key)} /><span className="lh-mini-body" /><GeneratedFooter b={toBranding(values, t.key)} /></span></span>
                <b>{t.label}</b>
                <span className="tiny muted">{t.hint}</span>
              </button>
            ))}
          </div>
          <div className="field">
            <label htmlFor="lh-tagline">Activités (une par ligne)</label>
            <textarea id="lh-tagline" rows={4} value={(values.letterhead_tagline as string) ?? ''}
              placeholder={"Fourniture d'équipements et d'instruments médicaux\nConsommables médico-chirurgicaux\nProduits d'hygiène"}
              onChange={(e) => onField('letterhead_tagline', e.target.value)} />
            <span className="field-hint">Affichées sous le nom. Le logo se change en haut de cette page ; les couleurs, plus bas. Pensez à « Enregistrer ».</span>
          </div>
        </>
      ) : (
        <>
          <p className="small muted">Votre papier à en-tête officiel : importez la page A4 vierge, l'en-tête et le pied de page sont découpés automatiquement. Vous pouvez aussi déposer chaque bandeau vous-même.</p>
          {importing ? (
            <LetterheadImport onCancel={() => setImporting(false)} onDone={(data) => { setImporting(false); onChange(data) }} />
          ) : (
            <button type="button" className="btn btn-navy lh-import-btn" onClick={() => setImporting(true)}><Icon name="upload" /> Importer mon papier à en-tête (PDF ou photo)</button>
          )}
          <div className="branding-grid">
            {BANDS.map((s) => (
              <ImageSlot key={s.kind} kind={s.kind} label={s.label} hint={s.hint} wide={s.wide} url={values[s.url] as string | null} onChange={onChange} />
            ))}
          </div>
        </>
      )}

      <h3 className="subhead">Signature et cachet</h3>
      <div className="branding-grid">
        {SIGNS.map((s) => (
          <ImageSlot key={s.kind} kind={s.kind} label={s.label} hint={s.hint} wide={s.wide} url={values[s.url] as string | null} onChange={onChange} />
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
