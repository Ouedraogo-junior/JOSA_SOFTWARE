import { useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { BrandingSection } from './BrandingSection'

const pick = (d: Values) => ({ header_url: d.header_url, footer_url: d.footer_url, signature_url: d.signature_url, stamp_url: d.stamp_url, letterhead_mode: d.letterhead_mode })

const IDENTITY: FieldDef[] = [
  { name: 'name', label: 'Raison sociale', required: true, wide: true },
  { name: 'acronym', label: 'Sigle' },
  { name: 'legal_form', label: 'Forme juridique', placeholder: 'SARL, SA, EI…' },
  { name: 'rccm', label: 'RCCM' },
  { name: 'ifu', label: 'IFU' },
  { name: 'bank_account', label: 'Compte bancaire', wide: true },
  { name: 'address', label: 'Adresse' },
  { name: 'city', label: 'Ville' },
  { name: 'phone', label: 'Téléphones', type: 'tel' },
  { name: 'email', label: 'Adresse e-mail', type: 'email' },
]

const SIGNATORY: FieldDef[] = [
  { name: 'signatory_name', label: 'Nom du signataire', wide: true },
  { name: 'signatory_title', label: 'Fonction' },
  { name: 'signatory_id_number', label: 'N° de CNIB' },
  { name: 'signatory_birth_date', label: 'Date de naissance', type: 'date' },
  { name: 'signatory_birth_place', label: 'Lieu de naissance' },
]

const COLORS: FieldDef[] = [
  { name: 'brand_color', label: 'Couleur principale', type: 'color' },
  { name: 'accent_color', label: "Couleur d'accent", type: 'color' },
]

/** Identité de la structure : reprise dans l'en-tête et le bloc de signature des documents. */
export function StructureTab() {
  const query = useQuery({ queryKey: ['/structure'], queryFn: async () => (await api.get<Values>('/structure')).data })
  if (query.isError) return <div className="alert alert-error">{errorMessage(query.error)}</div>
  if (!query.data) return <div className="resource-loading"><div className="spinner" /></div>
  return <StructureForm initial={query.data} />
}

function StructureForm({ initial }: { initial: Values }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [values, setValues] = useState<Values>(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const logoInput = useRef<HTMLInputElement>(null)

  const onChange = (name: string, value: unknown) => {
    setValues((v) => ({ ...v, [name]: value }))
    setErrors((e) => ({ ...e, [name]: '' }))
  }

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      const { data } = await api.put<Values>('/structure', values)
      qc.setQueryData(['/structure'], data)
      await qc.invalidateQueries({ queryKey: ['session'] }) // nom, couleurs, logo dans la mise en page
      toast('Informations de la structure enregistrées.')
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  async function uploadLogo(file: File) {
    const form = new FormData()
    form.append('image', file)
    try {
      const { data } = await api.post<Values>('/structure/images/logo', form)
      qc.setQueryData(['/structure'], data)
      setValues((v) => ({ ...v, logo_url: data.logo_url }))
      await qc.invalidateQueries({ queryKey: ['session'] })
      toast('Logo mis à jour.')
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <form onSubmit={save} className="settings-form" noValidate>
      <section className="card settings-section">
        <h2>Logo</h2>
        <div className="logo-row">
          <div className="logo-preview">
            {values.logo_url ? <img src={values.logo_url as string} alt="Logo de la structure" /> : <Icon name="image" />}
          </div>
          <div>
            <button type="button" className="btn" onClick={() => logoInput.current?.click()}>
              <Icon name="image" /> {values.logo_url ? 'Changer le logo' : 'Ajouter le logo'}
            </button>
            <p className="field-hint">PNG ou JPG, 4 Mo au plus. Utilisé dans l'application et les documents.</p>
          </div>
          <input ref={logoInput} type="file" hidden accept="image/png,image/jpeg,image/webp"
            onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) uploadLogo(f) }} />
        </div>
      </section>

      <section className="card settings-section">
        <h2>Identité</h2>
        <FormFields fields={IDENTITY} values={values} errors={errors} onChange={onChange} />
      </section>

      <section className="card settings-section">
        <h2>Signataire des documents</h2>
        <FormFields fields={SIGNATORY} values={values} errors={errors} onChange={onChange} />
      </section>

      <BrandingSection values={values} onField={onChange} onChange={(data) => {
        setValues((v) => ({ ...v, ...pick(data) }))
        qc.setQueryData(['/structure'], data)
      }} />

      <section className="card settings-section">
        <h2>Couleurs</h2>
        <FormFields fields={COLORS} values={values} errors={errors} onChange={onChange} />
      </section>

      <div className="settings-save">
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </form>
  )
}
