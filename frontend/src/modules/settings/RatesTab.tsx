import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { useToast } from '../../shared/ui/Toast'

type Settings = Record<string, Values>

const GROUPS: { key: string; title: string; hint?: string; fields: FieldDef[] }[] = [
  {
    key: 'rates', title: 'Taux', hint: 'Valeurs de départ ; utilisées dans tous les calculs des marchés.',
    fields: [
      { name: 'vat', label: 'TVA', type: 'percent' },
      { name: 'registration', label: "Frais d'enregistrement", type: 'percent' },
      { name: 'registration_base', label: "Base de l'enregistrement", type: 'select',
        options: [{ value: 'HTVA', label: 'Montant HTVA' }, { value: 'TTC', label: 'Montant TTC' }] },
      { name: 'retention', label: 'Retenue de garantie', type: 'percent' },
      { name: 'retention_months', label: 'Durée avant restitution (mois)', type: 'number' },
      { name: 'penalty_per_day', label: 'Pénalité de retard par jour', type: 'percent' },
      { name: 'penalty_cap', label: 'Plafond des pénalités', type: 'percent' },
    ],
  },
  {
    key: 'numbering', title: 'Numérotation des documents',
    fields: [
      { name: 'mode', label: 'Numérotation', type: 'select', wide: true,
        options: [{ value: 'yearly', label: 'Remise à zéro chaque année (PF-2026-001)' }, { value: 'continuous', label: 'Suite continue (PF-001)' }] },
      { name: 'proforma_prefix', label: 'Préfixe des proformas' },
      { name: 'invoice_prefix', label: 'Préfixe des factures' },
      { name: 'delivery_prefix', label: 'Préfixe des bordereaux de livraison' },
      { name: 'digits', label: 'Nombre de chiffres', type: 'number' },
    ],
  },
  {
    key: 'documents', title: 'Documents',
    fields: [
      { name: 'place', label: 'Lieu affiché avant la date', placeholder: 'Ouagadougou' },
      { name: 'warranty_months', label: 'Durée de garantie proposée (mois)', type: 'number' },
      { name: 'delivery_note_prices', label: 'Afficher les prix sur le bordereau de livraison', type: 'checkbox', wide: true },
    ],
  },
  {
    key: 'alerts', title: 'Alertes', hint: 'Nombre de jours avant l’échéance pour prévenir.',
    fields: [
      { name: 'deposit_days', label: 'Date limite de dépôt', type: 'number' },
      { name: 'bond_expiry_days', label: 'Expiration d’une caution', type: 'number' },
      { name: 'piece_expiry_days', label: 'Expiration d’une pièce administrative', type: 'number' },
      { name: 'execution_end_days', label: "Fin d'exécution", type: 'number' },
      { name: 'payment_late_days', label: 'Paiement en retard après (jours)', type: 'number' },
    ],
  },
]

export function RatesTab() {
  const query = useQuery({ queryKey: ['/settings'], queryFn: async () => (await api.get<Settings>('/settings')).data })
  if (query.isError) return <div className="alert alert-error">{errorMessage(query.error)}</div>
  if (!query.data) return <div className="resource-loading"><div className="spinner" /></div>
  return <RatesForm initial={query.data} />
}

function RatesForm({ initial }: { initial: Settings }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [values, setValues] = useState<Settings>(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      const { data } = await api.put<Settings>('/settings', values)
      qc.setQueryData(['/settings'], data)
      setErrors({})
      toast('Paramètres enregistrés.')
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} className="settings-form" noValidate>
      {GROUPS.map((g) => {
        const groupErrors = Object.fromEntries(
          Object.entries(errors).filter(([k]) => k.startsWith(`${g.key}.`)).map(([k, v]) => [k.slice(g.key.length + 1), v]),
        )
        return (
          <section key={g.key} className="card settings-section">
            <h2>{g.title}</h2>
            {g.hint && <p className="muted small">{g.hint}</p>}
            <FormFields fields={g.fields} values={values[g.key] ?? {}} errors={groupErrors}
              onChange={(name, value) => setValues((v) => ({ ...v, [g.key]: { ...v[g.key], [name]: value } }))} />
          </section>
        )
      })}
      <div className="settings-save">
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </form>
  )
}
