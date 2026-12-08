import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { todayIso } from '../../shared/lib/format'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { Sheet } from '../../shared/ui/Sheet'
import { useToast } from '../../shared/ui/Toast'
import type { OrderDetail } from './api'

/**
 * « Nouvelle commande privée » de la maquette : client (retrouvé ou créé sur place), type de commande, date.
 * Les produits se saisissent ensuite sur la fiche de la commande.
 */
export function OrderFormSheet({ onClose }: { onClose: () => void }) {
  const toast = useToast()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [values, setValues] = useState<Values>({ order_type: 'locale', ordered_on: todayIso(), amounts_mode: 'HTVA' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [newClient, setNewClient] = useState(false)
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }

  const head: FieldDef[] = [
    { name: 'client_id', label: 'Client', type: 'select', required: true, wide: true,
      optionsFrom: { endpoint: '/clients', label: (r) => (r.contact_name ? `${r.name} — ${r.contact_name}` : String(r.name)) },
      action: newClient ? undefined : { label: 'Nouveau client', onClick: () => setNewClient(true) } },
  ]
  const rest: FieldDef[] = [
    { name: 'ordered_on', label: 'Date de la commande', type: 'date', required: true },
    { name: 'amounts_mode', label: 'Montants', type: 'select', options: [{ value: 'HTVA', label: 'Hors TVA (HTVA)' }, { value: 'TTC', label: 'TVA comprise (TTC)' }] },
  ]

  async function submit() {
    setBusy(true)
    setError(null)
    try {
      const { data } = await api.post<OrderDetail>('/orders', values)
      qc.invalidateQueries({ queryKey: ['/orders'] })
      toast('Commande créée : ajoutez les produits.')
      onClose()
      navigate(`/prives/${data.id}`)
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      setError(Object.keys(f).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Sheet title="Nouvelle commande privée" onClose={onClose}
      footer={<><button className="btn" onClick={onClose}>Annuler</button><button className="btn btn-primary" disabled={busy} onClick={submit}>Créer la commande</button></>}>
      {error && <div className="alert alert-error" role="alert">{error}</div>}
      <FormFields fields={head} values={values} errors={errors} onChange={set} />
      {newClient && <QuickClient onCancel={() => setNewClient(false)} onAdded={(id) => { setNewClient(false); set('client_id', id) }} />}
      <div className="field">
        <label>Type de commande</label>
        <div className="seg" role="radiogroup" aria-label="Type de commande">
          {([['locale', 'Locale'], ['exterieure', 'Extérieure']] as const).map(([v, label]) => (
            <button key={v} type="button" role="radio" aria-checked={values.order_type === v} className={values.order_type === v ? 'on navy' : ''} onClick={() => set('order_type', v)}>
              {label}
            </button>
          ))}
        </div>
        <span className="field-hint">Extérieure : produits commandés hors du pays (fournisseur, transport, douane).</span>
      </div>
      <FormFields fields={rest} values={values} errors={errors} onChange={set} />
    </Sheet>
  )
}

/** Client créé sur place ; il est retrouvé pour ses commandes suivantes. */
function QuickClient({ onAdded, onCancel }: { onAdded: (id: number) => void; onCancel: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [values, setValues] = useState<Values>({ type: 'entreprise', active: true })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const company = values.type === 'entreprise'

  async function add() {
    setBusy(true)
    try {
      const { data } = await api.post<{ id: number; name: string }>('/clients', values)
      await qc.invalidateQueries({ queryKey: ['/clients'] })
      toast(`Client « ${data.name} » ajouté.`)
      onAdded(data.id)
    } catch (e) {
      setErrors(fieldErrors(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="inline-create">
      <div className="inline-create-head"><b><Icon name="user" /> Nouveau client</b></div>
      <FormFields
        fields={[
          { name: 'type', label: 'Type', type: 'select', options: [{ value: 'entreprise', label: 'Entreprise, clinique, pharmacie…' }, { value: 'particulier', label: 'Particulier' }] },
          { name: 'name', label: company ? 'Raison sociale' : 'Nom et prénom', required: true },
          { name: 'contact_name', label: 'Contact', showIf: () => company },
          { name: 'phone', label: 'Téléphone', type: 'tel' },
          { name: 'address', label: 'Adresse' },
          { name: 'ifu', label: 'IFU', required: company, showIf: () => company },
          { name: 'rccm', label: 'RCCM', required: company, showIf: () => company },
        ]}
        values={values} errors={errors} onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      <div className="inline-create-actions">
        <button className="btn btn-ghost" onClick={onCancel}>Annuler</button>
        <button className="btn" disabled={busy} onClick={add}><Icon name="check" /> Ajouter le client</button>
      </div>
    </div>
  )
}
