import { useState } from 'react'
import { useDraft } from '../../shared/lib/useDraft'
import { DraftBanner } from '../../shared/ui/DraftBanner'
import { useQueryClient } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { Sheet } from '../../shared/ui/Sheet'
import { useToast } from '../../shared/ui/Toast'
import { marketKey, type MarketDetail } from './api'

/** « 2026-12-07 09:00 » (API) ⇄ « 2026-12-07T09:00 » (champ date et heure). */
const toInput = (v: string | null) => (v ? v.replace(' ', 'T').slice(0, 16) : '')
const fromInput = (v: unknown) => (v ? String(v).replace('T', ' ') : null)

/**
 * Fiche du marché (cahier des charges 4.4), comme le formulaire « Nouveau marché public » de la maquette.
 * Les lots et articles se saisissent ensuite à l'étape « Offre financière ».
 */
export function MarketFormSheet({ market, onClose }: { market: MarketDetail | null; onClose: () => void }) {
  const toast = useToast()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [values, setValues] = useState<Values>(() => market
    ? { ...market, deposit_deadline: toInput(market.deposit_deadline) }
    : { amounts_mode: 'HTVA', lots_count: 1 })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [newAuthority, setNewAuthority] = useState(false)
  const [touched, setTouched] = useState(false)
  const draft = useDraft<Values>(`market.form.${market?.id ?? 'new'}`, values, touched)

  const fields: FieldDef[] = [
    { name: 'title', label: 'Intitulé du marché', required: true, wide: true, type: 'textarea',
      placeholder: 'Ex. Acquisition de matériels de bureau au profit du CHR de Dori' },
    {
      name: 'contracting_authority_id', label: 'Autorité contractante', type: 'select', required: true, wide: true,
      optionsFrom: { endpoint: '/authorities', label: (r) => (r.acronym ? `${r.acronym} — ${r.name}` : String(r.name)) },
      action: newAuthority ? undefined : { label: 'Nouvelle autorité', onClick: () => setNewAuthority(true) },
    },
    { name: 'procedure_type_id', label: 'Type de procédure', type: 'select',
      optionsFrom: { endpoint: '/procedure-types', label: (r) => String(r.name) }, hint: 'Détermine le modèle de lettre de soumission.' },
    { name: 'notice_reference', label: "Référence de l'avis", placeholder: 'N°2026-11/MS/SG/CHR-DR/DG/PRCP' },
    { name: 'notice_date', label: "Date de l'avis", type: 'date' },
    { name: 'review', label: 'Revue des marchés publics', placeholder: 'RMP N°4441 du 07/07/2026, page 89' },
    { name: 'funding_source', label: 'Source de financement', placeholder: 'Budget CHR-DR, gestion 2026' },
    { name: 'deposit_deadline', label: 'Date limite de dépôt', type: 'datetime-local', hint: 'Déclenche une alerte avant la date.' },
    { name: 'file_price', label: 'Prix du dossier', type: 'money' },
    { name: 'budget', label: 'Budget prévisionnel', type: 'money' },
    { name: 'bond_amount', label: 'Montant de la caution', type: 'money' },
    { name: 'execution_days', label: "Délai d'exécution (jours)", type: 'number' },
    { name: 'amounts_mode', label: 'Montants exprimés en', type: 'select', required: true,
      options: [{ value: 'HTVA', label: 'HTVA' }, { value: 'TTC', label: 'TTC' }] },
    ...(market ? [] : [{ name: 'lots_count', label: 'Nombre de lots', type: 'number' as const, hint: 'Modifiable ensuite.' }]),
  ]

  const change = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })); setTouched(true) }
  const cancel = () => { draft.clear(); onClose() }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setError(null)
    const payload = Object.fromEntries(fields.map((f) => [f.name, values[f.name] === '' ? null : values[f.name]]))
    payload.deposit_deadline = fromInput(values.deposit_deadline)
    try {
      const { data } = market
        ? await api.put<MarketDetail>(`/markets/${market.id}`, payload)
        : await api.post<MarketDetail>('/markets', payload)
      draft.clear()
      setTouched(false)
      qc.setQueryData(marketKey(data.id), data)
      qc.invalidateQueries({ queryKey: ['/markets'], predicate: (q) => q.queryKey[1] !== 'detail' })
      qc.invalidateQueries({ queryKey: ['/alerts'] })
      qc.invalidateQueries({ queryKey: ['/expenses', 'subjects'] })
      if (market) {
        toast('Fiche du marché enregistrée.')
        onClose()
      } else {
        toast('Marché créé. Étape suivante : achat du dossier.')
        navigate(`/marches/public/${data.id}/achat`)
      }
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      setError(Object.keys(f).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Sheet title={market ? 'Modifier la fiche du marché' : 'Nouveau marché public'} onClose={onClose}
      footer={(
        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={cancel}>Annuler</button>
          <button type="submit" form="market-form" className="btn btn-primary" disabled={busy}>
            {busy ? 'Enregistrement…' : market ? 'Enregistrer' : 'Créer le marché'}
          </button>
        </div>
      )}>
      {!market && (
        <p className="muted small sheet-lead">
          Renseignez la fiche telle qu'elle figure dans l'avis. Les lots et les articles seront saisis à l'étape « Offre financière ».
        </p>
      )}
      <form id="market-form" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        {draft.found && (
          <DraftBanner savedAt={draft.found.savedAt} what="Une saisie de la fiche non enregistrée"
            onRestore={() => { setValues(draft.found!.value); setTouched(true); draft.restored() }} onDiscard={draft.discard} />
        )}
        <FormFields fields={fields.slice(0, 2)} values={values} errors={errors} onChange={change} />
        {/* La nouvelle autorité se saisit juste sous son champ. */}
        {newAuthority && (
          <NewAuthority
            onCancel={() => setNewAuthority(false)}
            onCreated={(id) => {
              setNewAuthority(false)
              setValues((v) => ({ ...v, contracting_authority_id: id }))
              setErrors((x) => ({ ...x, contracting_authority_id: '' }))
            }} />
        )}
        <FormFields fields={fields.slice(2)} values={values} errors={errors} onChange={change} />
      </form>
    </Sheet>
  )
}

/** Autorité absente de la liste : ajoutée sur place, puis choisie. */
function NewAuthority({ onCreated, onCancel }: { onCreated: (id: number) => void; onCancel: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [values, setValues] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function add() {
    setBusy(true)
    try {
      const { data } = await api.post<{ id: number }>('/authorities', values)
      await qc.invalidateQueries({ queryKey: ['/authorities'] })
      toast('Autorité ajoutée à la liste.')
      onCreated(data.id)
    } catch (err) {
      setErrors(fieldErrors(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="inline-create">
      <div className="inline-create-head">
        <b><Icon name="hospital" /> Nouvelle autorité contractante</b>
      </div>
      <FormFields
        fields={[
          { name: 'name', label: 'Nom', required: true, wide: true, placeholder: 'Centre Hospitalier Régional de Ouahigouya' },
          { name: 'acronym', label: 'Sigle', placeholder: 'CHR-OHG' },
          { name: 'city', label: 'Ville', placeholder: 'Ouahigouya' },
        ]}
        values={values} errors={errors}
        onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      <div className="inline-create-actions">
        <button type="button" className="btn btn-ghost" onClick={onCancel}>Annuler</button>
        <button type="button" className="btn" onClick={add} disabled={busy}><Icon name="check" /> Ajouter</button>
      </div>
    </div>
  )
}
