import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { useToast } from '../../shared/ui/Toast'
import { useSettings, type Settings } from './useSettings'

/** Les alertes de la maquette : nom, active, délai, destinataires. */
const ALERTS: { on: string; days?: string; label: string; unit?: string; admin?: boolean }[] = [
  { on: 'deposit_on', days: 'deposit_days', label: 'Date limite de dépôt proche', unit: 'jours avant' },
  { on: 'bond_on', days: 'bond_expiry_days', label: 'Caution bientôt expirée', unit: 'jours avant' },
  { on: 'piece_on', days: 'piece_expiry_days', label: 'Pièce administrative bientôt expirée ou manquante', unit: 'jours avant' },
  { on: 'execution_on', days: 'execution_end_days', label: "Fin d'exécution proche", unit: 'jours avant' },
  { on: 'validation_on', label: 'Validation en attente (dépenses, enregistrement, encaissements)', admin: true },
  { on: 'payment_on', days: 'payment_late_days', label: 'Paiement en retard', unit: 'jours après la facture' },
  { on: 'retention_on', days: 'retention_days', label: 'Retenue de garantie à réclamer', unit: 'jours avant' },
  { on: 'repayment_on', days: 'repayment_days', label: 'Échéance de remboursement d’un prêt', unit: 'jours avant' },
]

export function AlertsTab() {
  const query = useSettings()
  if (query.isError) return <div className="alert alert-error">{errorMessage(query.error)}</div>
  if (!query.data) return <div className="resource-loading"><div className="spinner" /></div>
  return <AlertsForm initial={query.data.alerts} />
}

function AlertsForm({ initial }: { initial: Settings['alerts'] }) {
  const qc = useQueryClient()
  const toast = useToast()
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const set = (k: string, v: unknown) => {
    setValues((x) => ({ ...x, [k]: v }))
    setErrors((e) => ({ ...e, [`alerts.${k}`]: '' }))
  }

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    try {
      const { data } = await api.put<Settings>('/settings', { alerts: values })
      qc.setQueryData(['/settings'], data)
      qc.invalidateQueries({ queryKey: ['/alerts'] })
      setErrors({})
      toast('Alertes enregistrées.')
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} className="card alerts-card" noValidate>
      <div className="card-h"><h3>Alertes</h3></div>
      <ul className="alerts-rows">
        {ALERTS.map((a) => {
          const on = Boolean(values[a.on])
          const err = a.days ? errors[`alerts.${a.days}`] : undefined
          return (
            <li key={a.on} className={on ? undefined : 'is-off'}>
              <label className="alerts-toggle">
                <input type="checkbox" checked={on} onChange={(e) => set(a.on, e.target.checked)} />
                <span>
                  <b>{a.label}</b>
                  <span className="muted tiny">{a.admin ? 'Administrateur' : 'Tous les utilisateurs'}</span>
                </span>
              </label>
              <span className="alerts-days">
                {a.days ? (
                  <>
                    <input type="number" min={0} max={365} inputMode="numeric" disabled={!on}
                      value={values[a.days] === null || values[a.days] === undefined ? '' : String(values[a.days])}
                      onChange={(e) => set(a.days!, e.target.value === '' ? null : Number(e.target.value))}
                      aria-label={`Délai : ${a.label}`} aria-invalid={err ? true : undefined} />
                    <span className="muted small">{a.unit}</span>
                  </>
                ) : (
                  <span className="muted small">Immédiat</span>
                )}
              </span>
              {err && <span className="field-error">{err}</span>}
            </li>
          )
        })}
      </ul>
      <div className="settings-save">
        <button className="btn btn-primary" disabled={busy}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </form>
  )
}
