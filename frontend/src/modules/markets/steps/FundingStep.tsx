import { useState } from 'react'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { EXPENSE_STATE, type MarketDetail } from '../api'
import { QuickBank } from './BondStep'
import { SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

const LOAN = ['pret', 'prefinancement']

/**
 * Étape 10 (9 de la maquette) : origine des fonds, banque, montant accordé, date, accord joint.
 * Prêt ou préfinancement : taux, durée, frais et échéance ; les intérêts deviennent une dépense du marché.
 */
export function FundingStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('financement')
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'financement')
  const [addingBank, setAddingBank] = useState(false)
  const [values, setValues] = useState<Values>({
    funding_origin: m.funding_origin ?? 'fonds_propres',
    funding_bank_id: m.funding_bank_id,
    funding_amount: m.funding_amount ?? m.awarded_totals.offer,
    funding_on: m.funding_on ?? todayIso(),
    funding_file_id: m.funding_file_id,
    funding_rate: m.funding_rate,
    funding_months: m.funding_months,
    funding_fees: m.funding_fees,
    funding_repayment_on: m.funding_repayment_on,
  })
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }
  const loan = LOAN.includes(String(values.funding_origin))

  const head: FieldDef[] = [
    { name: 'funding_origin', label: 'Origine des fonds', type: 'select', required: true, emptyLabel: '— Choisir —',
      options: Object.entries(m.funding_origins).map(([value, label]) => ({ value, label })) },
    { name: 'funding_bank_id', label: 'Banque', type: 'select', required: loan, emptyLabel: '— Aucune —',
      showIf: (v) => v.funding_origin !== 'fonds_propres',
      optionsFrom: { endpoint: '/banks', label: (r) => String(r.name) },
      action: addingBank ? undefined : { label: 'Ajouter une autre banque', onClick: () => setAddingBank(true) } },
  ]
  const rest: FieldDef[] = [
    { name: 'funding_amount', label: loan ? 'Montant accordé (FCFA)' : 'Montant mobilisé (FCFA)', type: 'money', required: true },
    { name: 'funding_on', label: 'Date de financement', type: 'date', required: true },
    { name: 'funding_rate', label: "Taux d'intérêt annuel", type: 'percent', showIf: () => loan },
    { name: 'funding_months', label: 'Durée (mois)', type: 'number', showIf: () => loan },
    { name: 'funding_fees', label: 'Frais de dossier (FCFA)', type: 'money', showIf: () => loan },
    { name: 'funding_repayment_on', label: 'Échéance de remboursement', type: 'date', showIf: () => loan,
      hint: "Un rappel s'affiche dans la cloche avant l'échéance." },
    { name: 'funding_file_id', label: loan ? "Accord de la banque" : 'Justificatif', type: 'file', fileRelation: 'funding_file', wide: true },
  ]

  // Calcul en direct, comme côté serveur : intérêts simples.
  const amount = Number(values.funding_amount) || 0
  const interest = loan ? Math.round(amount * (Number(values.funding_rate) || 0) / 100 * (Number(values.funding_months) || 0) / 12) : 0
  const cost = interest + (loan ? Number(values.funding_fees) || 0 : 0)
  const need = m.awarded_totals.offer
  const cover = need ? Math.round((amount / need) * 100) : 0
  const expense = m.auto_expenses.interets

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>10. Financement</h3>
          <StepBadge done={done} label={done ? 'Financement obtenu' : undefined} tone="badge-green" />
        </div>
        <div className="card-b">
          {error && <div className="alert alert-error" role="alert">{error}</div>}
          <FormFields fields={head} values={values} errors={errors} onChange={set} />
          {addingBank && (
            <QuickBank onCancel={() => setAddingBank(false)} onAdded={(id) => { setAddingBank(false); set('funding_bank_id', id) }} />
          )}
          <FormFields fields={rest} values={values} errors={errors} onChange={set} item={m as never} />
          <StepFoot done={done} busy={busy} onSave={(complete) => save(values, complete)} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Couverture du marché">
          <div className="sum">
            <div><span>Montant du marché ({m.amounts_mode})</span><span className="mono">{fcfa(need)}</span></div>
            <div><span>Montant {loan ? 'accordé' : 'mobilisé'}</span><span className="mono">{fcfa(amount)}</span></div>
          </div>
          <div className="progress progress-lg"><i style={{ width: `${Math.min(100, cover)}%` }} /></div>
          <p className="small muted">{cover} % du montant du marché{amount < need ? ` · reste ${fcfa(need - amount)} à couvrir` : ''}</p>
        </SideCard>
        {loan && (
          <SideCard title="Coût du financement">
            <div className="sum">
              <div><span>Intérêts ({num(Number(values.funding_rate) || 0)} % × {Number(values.funding_months) || 0} mois)</span><span className="mono">{num(interest)}</span></div>
              <div><span>Frais de dossier</span><span className="mono">{num(Number(values.funding_fees) || 0)}</span></div>
              <div className="tot"><span>Total</span><span className="mono">{fcfa(cost)}</span></div>
            </div>
            {expense ? (
              <p className="small"><span className={`badge badge-dot ${EXPENSE_STATE[expense.status].tone}`}>{EXPENSE_STATE[expense.status].label}</span> {fcfa(expense.amount)}</p>
            ) : (
              <p className="tiny muted">Enregistré comme dépense du marché (« Intérêts bancaires »), soumise à validation.</p>
            )}
            {values.funding_repayment_on ? <p className="small muted">Échéance le {frDate(values.funding_repayment_on as string)}</p> : null}
          </SideCard>
        )}
      </div>
    </div>
  )
}
