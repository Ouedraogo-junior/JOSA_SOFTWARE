import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api } from '../../../shared/api/client'
import { fieldErrors } from '../../../shared/api/resources'
import { frDate } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { BOND_STATUS, type MarketDetail } from '../api'
import { Countdown, DocButtons, SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

const daysUntil = (iso: string | null) => {
  if (!iso) return null
  const today = new Date(new Date().toDateString())
  return Math.round((new Date(`${iso}T00:00:00`).getTime() - today.getTime()) / 86_400_000)
}

/** Étape 2 de la maquette : demande de caution, réponse de la banque, caution obtenue. */
export function BondStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('caution')
  const b = m.bond
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'caution')
  const [addingBank, setAddingBank] = useState(false)
  const [values, setValues] = useState<Values>({
    bank_id: b?.bank_id ?? null,
    amount: b?.amount ?? m.bond_amount,
    deposit_deadline: b?.deposit_deadline ?? m.deposit_deadline?.slice(0, 10) ?? null,
    validity: b?.validity ?? '120 jours',
    salutation_id: b?.salutation_id ?? null,
    status: b?.status ?? 'draft',
    fees: b?.fees ?? null,
    specs_file_id: b?.specs_file_id ?? null,
    template_file_id: b?.template_file_id ?? null,
    notice_file_id: b?.notice_file_id ?? null,
    file_id: b?.file_id ?? null,
    expires_on: b?.expires_on ?? null,
  })
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }
  const status = BOND_STATUS[(b?.status ?? 'draft') as keyof typeof BOND_STATUS]

  const request: FieldDef[] = [
    { name: 'bank_id', label: 'Banque', type: 'select', required: true,
      optionsFrom: { endpoint: '/banks', label: (r) => String(r.name) },
      action: addingBank ? undefined : { label: 'Ajouter une autre banque', onClick: () => setAddingBank(true) } },
    { name: 'amount', label: 'Montant de la caution', type: 'money', required: true },
    { name: 'deposit_deadline', label: 'Délai de dépôt', type: 'date' },
    { name: 'validity', label: 'Délai de validité', placeholder: '120 jours' },
    { name: 'salutation_id', label: "Formule d'appel de la lettre", type: 'select',
      optionsFrom: { endpoint: '/salutations', label: (r) => String(r.name) } },
    { name: 'status', label: 'Réponse de la banque', type: 'select', options: [
      { value: 'draft', label: 'Demande non encore envoyée' },
      { value: 'pending', label: 'En attente' },
      { value: 'granted', label: 'Accordée' },
      { value: 'refused', label: 'Refusée' },
    ] },
    { name: 'fees', label: 'Frais de caution', type: 'money', hint: 'Enregistrés comme dépense du marché, à valider.' },
  ]
  const pieces: FieldDef[] = [
    { name: 'specs_file_id', label: 'Données particulières', type: 'file', fileRelation: 'specs_file' },
    { name: 'template_file_id', label: 'Modèle de caution', type: 'file', fileRelation: 'template_file' },
    { name: 'notice_file_id', label: 'Avis de publication', type: 'file', fileRelation: 'notice_file' },
  ]
  const obtained: FieldDef[] = [
    { name: 'file_id', label: 'Caution obtenue', type: 'file', fileRelation: 'file', hint: 'La joindre la marque « accordée ».' },
    { name: 'expires_on', label: "Date d'expiration de la caution", type: 'date', hint: "Une alerte prévient avant l'expiration." },
  ]
  const left = daysUntil(b?.expires_on ?? null)

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>2. Demande de caution</h3>
          <StepBadge done={done} label={status.label} tone={status.tone} />
        </div>
        <div className="card-b">
          {error && <div className="alert alert-error" role="alert">{error}</div>}
          <FormFields fields={request.slice(0, 1)} values={values} errors={errors} onChange={set} />
          {addingBank && (
            <QuickBank onCancel={() => setAddingBank(false)} onAdded={(id) => { setAddingBank(false); set('bank_id', id) }} />
          )}
          <FormFields fields={request.slice(1)} values={values} errors={errors} onChange={set} />

          <hr className="sep" />
          <h4 className="subhead">Pièces à joindre à la demande</h4>
          <FormFields fields={pieces} values={values} errors={errors} onChange={set} item={b as never} />

          <hr className="sep" />
          <FormFields fields={obtained} values={values} errors={errors} onChange={set} item={b as never} />

          {!done && <p className="muted tiny">Cette étape ne bloque pas la suite : l'offre financière est déjà ouverte.</p>}
          <StepFoot done={done} busy={busy} onSave={(complete) => save(values, complete)} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Lettre de demande de caution">
          <p className="small muted">La lettre reprendra l'en-tête de la structure, la banque, le montant, les délais et l'intitulé du marché.</p>
          <DocButtons marketId={m.id} docs={[['Demande de caution', 'Aperçu, modification, impression', 'caution']]} />
          <p className="muted tiny">Enregistrez d'abord la banque et le montant : la lettre les reprend.</p>
        </SideCard>
        {b?.expires_on && (
          <SideCard title="Validité de la caution">
            <Countdown days={left} date={frDate(b.expires_on)} label="expiration" />
          </SideCard>
        )}
      </div>
    </div>
  )
}

/** « + Ajouter une autre banque… » de la maquette : ouvert à tous, la banque rejoint la liste. */
export function QuickBank({ onAdded, onCancel }: { onAdded: (id: number) => void; onCancel: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [name, setName] = useState('')
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)

  async function add() {
    setBusy(true)
    try {
      const { data } = await api.post<{ id: number; name: string }>('/banks/quick', { name })
      await qc.invalidateQueries({ queryKey: ['/banks'] })
      toast(`Banque « ${data.name} » ajoutée à la liste.`)
      onAdded(data.id)
    } catch (e) {
      setErr(fieldErrors(e).name ?? 'Impossible d’ajouter la banque.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="inline-create">
      <div className="inline-create-head"><b><Icon name="building" /> Nouvelle banque</b></div>
      <div className={`field${err ? ' has-error' : ''}`}>
        <label htmlFor="quick-bank">Nom de la banque</label>
        <input id="quick-bank" value={name} autoFocus placeholder="Ex. Banque Commerciale du Burkina"
          onChange={(e) => { setName(e.target.value); setErr('') }}
          onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add() } }} />
        {err && <span className="field-error">{err}</span>}
      </div>
      <div className="inline-create-actions">
        <button type="button" className="btn btn-ghost" onClick={onCancel}>Annuler</button>
        <button type="button" className="btn" onClick={add} disabled={busy || !name.trim()}><Icon name="check" /> Ajouter</button>
      </div>
    </div>
  )
}
