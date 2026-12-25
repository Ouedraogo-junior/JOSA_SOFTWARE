import { useState } from 'react'
import { frDate } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import type { MarketDetail } from '../api'
import { Countdown, SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

const addDays = (iso: string, days: number) => {
  const d = new Date(`${iso}T00:00:00`)
  d.setDate(d.getDate() + days)
  return d.toLocaleDateString('en-CA')
}
const daysUntil = (iso: string) => Math.round((new Date(`${iso}T00:00:00`).getTime() - new Date(new Date().toDateString()).getTime()) / 86_400_000)

/** Étape 8 (7 de la maquette) : contrat reçu, signé et renvoyé, revenu avec l'ordre de service ; compte à rebours d'exécution. */
export function ContractStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('contrat')
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'contrat')
  const [values, setValues] = useState<Values>({
    contract_received_on: m.contract_received_on, contract_sent_on: m.contract_sent_on, contract_returned_on: m.contract_returned_on,
    service_order_on: m.service_order_on, contract_file_id: m.contract_file_id, service_order_file_id: m.service_order_file_id,
  })
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }

  const os = values.service_order_on as string | null
  const end = os && m.execution_days ? addDays(os, m.execution_days) : null
  const left = end ? daysUntil(end) : null
  const elapsed = end && m.execution_days ? Math.min(100, Math.max(0, ((m.execution_days - (left ?? 0)) / m.execution_days) * 100)) : 0

  const milestones: [string, string, string?][] = [
    ['contract_received_on', 'Contrat reçu'],
    ['contract_sent_on', 'Contrat signé et renvoyé'],
    ['contract_returned_on', "Contrat revenu avec l'ordre de service"],
    ['service_order_on', "Date de l'ordre de service = début d'exécution", m.execution_days ? `Lance le compte à rebours de ${m.execution_days} jours` : "Renseignez le délai d'exécution dans la fiche du marché"],
  ]
  const firstEmpty = milestones.findIndex(([k]) => !values[k])

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>8. Contrat et ordre de service</h3>
          <StepBadge done={done} label={done ? 'Exécution lancée' : undefined} tone="badge-green" />
        </div>
        <div className="card-b">
          {error && <div className="alert alert-error" role="alert">{error}</div>}
          <ol className="timeline contract-timeline">
            {milestones.map(([key, label, hint], i) => (
              <li key={key} className={values[key] ? 'done' : i === firstEmpty ? 'cur' : ''}>
                <b>{label}</b>
                {hint && <span>{hint}</span>}
                <div className="field">
                  <input type="date" aria-label={label} value={(values[key] as string) ?? ''}
                    onChange={(e) => set(key, e.target.value || null)} aria-invalid={errors[key] ? true : undefined} />
                  {errors[key] && <span className="field-error">{errors[key]}</span>}
                </div>
              </li>
            ))}
          </ol>
          <FormFields
            fields={[
              { name: 'contract_file_id', label: 'Contrat signé', type: 'file', fileRelation: 'contract_file' },
              { name: 'service_order_file_id', label: 'Ordre de service', type: 'file', fileRelation: 'service_order_file' },
            ]}
            values={values} errors={errors} item={m as never} onChange={set} />
          <StepFoot done={done} busy={busy} onSave={(complete) => save(values, complete)} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Compte à rebours d'exécution">
          {end ? (
            <>
              <Countdown days={left} date={frDate(end)} label="fin prévue" />
              <div className="progress"><i style={{ width: `${elapsed}%` }} /></div>
              <p className="small muted">Début le {frDate(os)} · délai de {m.execution_days} jours</p>
              <p className="tiny muted">Alertes au seuil réglé dans Paramètres › Alertes, à J-7 et au dépassement.</p>
            </>
          ) : (
            <p className="muted small">Le compte à rebours démarre dès que la date de l'ordre de service est saisie.</p>
          )}
        </SideCard>
      </div>
    </div>
  )
}
