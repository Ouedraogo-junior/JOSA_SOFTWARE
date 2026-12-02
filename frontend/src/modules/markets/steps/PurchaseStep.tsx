import { useState } from 'react'
import { fcfa, frDate, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import type { MarketDetail } from '../api'
import { Countdown, SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

const FIELDS: FieldDef[] = [
  { name: 'purchased_on', label: "Date d'achat", type: 'date', required: true },
  { name: 'purchase_amount', label: 'Montant payé', type: 'money' },
  { name: 'purchase_file_id', label: "Justificatif d'achat", type: 'file', fileRelation: 'purchase_file', wide: true, required: true,
    hint: 'Reçu scanné ou photo.' },
]

/** Étape 1 de la maquette : achat du dossier. */
export function PurchaseStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('achat')
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'achat')
  const [values, setValues] = useState<Values>({
    purchased_on: m.purchased_on ?? todayIso(),
    purchase_amount: m.purchase_amount ?? m.file_price,
    purchase_file_id: m.purchase_file_id,
  })

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>1. Achat du dossier</h3>
          <StepBadge done={done} label={done ? 'Dossier acheté' : undefined} tone="badge-green" />
        </div>
        <div className="card-b">
          {error && <div className="alert alert-error" role="alert">{error}</div>}
          <FormFields fields={FIELDS} values={values} errors={errors} item={m as never}
            onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
          <div className="note note-info step-note">
            <Icon name="info" />
            <div>À l'enregistrement, le prix du dossier devient une <b>dépense du marché</b>, soumise à la validation de l'administrateur.</div>
          </div>
          {!done && (
            <p className="muted tiny">Cette étape ne bloque pas la suite : vous pouvez passer à l'offre financière et revenir ici plus tard.</p>
          )}
          <StepFoot done={done} busy={busy} onSave={(complete) => save(values, complete)} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Date limite de dépôt">
          <Countdown days={m.submitted ? null : m.deposit_days_left} date={frDate(m.deposit_deadline)} label="date de dépôt" />
          {m.deposit_deadline && <p className="muted small">Dépôt le {frDate(m.deposit_deadline)} à {m.deposit_deadline.slice(11, 16)}</p>}
        </SideCard>
        <SideCard title="Informations clés">
          <dl className="kv">
            <dt>Autorité</dt><dd>{m.authority?.acronym ?? m.authority?.name}</dd>
            <dt>Prix du dossier</dt><dd>{fcfa(m.file_price)}</dd>
            <dt>Budget prévisionnel</dt><dd>{fcfa(m.budget)}</dd>
            <dt>Caution</dt><dd>{fcfa(m.bond?.amount ?? m.bond_amount)}</dd>
            <dt>Délai d'exécution</dt><dd>{m.execution_days ? `${m.execution_days} jours` : '—'}</dd>
          </dl>
        </SideCard>
      </div>
    </div>
  )
}
