import { useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useSession } from '../../core/auth/session'
import { useMarketWrite, type MarketDetail } from '../api'
import { SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

/**
 * Étape 9 (8 de la maquette) : saisie par l'agent, validation par l'administrateur.
 * Frais = montant du marché × taux d'enregistrement ; total = frais + droit ; le total devient une dépense du marché.
 */
export function RegistrationStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('enregistrement')
  const r = m.registration
  const validated = !!r.validated_at
  const { structure } = useSession()
  const isAdmin = structure?.role === 'admin'
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const { save, errors, error, busy } = useStepSave(m, 'enregistrement')
  const [date, setDate] = useState(m.registration_on ?? todayIso())
  const [base, setBase] = useState<'HTVA' | 'TTC'>(r.base)
  const [duty, setDuty] = useState<number>(r.duty)
  const [confirm, setConfirm] = useState(false)

  // Calcul en direct, avec le taux du paramètre (figé une fois validé).
  const ht = m.awarded_totals.ht
  const amount = base === 'TTC' ? ht + Math.round((ht * m.totals.vat_rate) / 100) : ht
  const fees = Math.round((amount * r.rate) / 100)
  const total = fees + duty
  const payload = { registration_on: date, registration_base: base, registration_duty: duty }

  async function act(method: 'post' | 'delete', message: string) {
    try {
      if (method === 'post' && !(await save(payload, false))) return
      await write.mutateAsync({ method, url: '/registration/validate' })
      toast(message)
      setConfirm(false)
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  const badge = validated
    ? <StepBadge done label="Validé par l'administrateur" tone="badge-green" />
    : m.registration_on ? <StepBadge done={false} label="En attente de validation" tone="badge-amber" /> : <StepBadge done={false} />

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h"><h3>9. Enregistrement aux impôts</h3>{badge}</div>
        <div className="card-b">
          {(error || errors.registration_on) && <div className="alert alert-error" role="alert">{errors.registration_on ?? error}</div>}
          <div className="form-grid">
            <div className="field">
              <label htmlFor="en-d">Date d'enregistrement</label>
              <input id="en-d" type="date" value={date} readOnly={validated} onChange={(e) => setDate(e.target.value)} />
            </div>
            <div className="field">
              <label htmlFor="en-b">Montant du marché exprimé en</label>
              <select id="en-b" value={base} disabled={validated} onChange={(e) => setBase(e.target.value as 'HTVA' | 'TTC')}>
                <option value="HTVA">HTVA</option><option value="TTC">TTC</option>
              </select>
            </div>
            <div className="field"><label>Montant du marché (FCFA)</label><input readOnly value={num(amount)} /></div>
            <div className="field"><label>Frais d'enregistrement ({num(r.rate)} %)</label><input readOnly value={num(fees)} /></div>
            <div className="field">
              <label htmlFor="en-dr">Droit d'enregistrement (FCFA)</label>
              <input id="en-dr" inputMode="numeric" value={num(duty)} readOnly={validated}
                onChange={(e) => setDuty(Number(e.target.value.replace(/\D/g, '')) || 0)} />
            </div>
            <div className="field"><label>Total enregistrement (FCFA)</label><input readOnly className="total-input" value={num(total)} /></div>
          </div>
          <div className="note note-info step-note">
            <Icon name="info" />
            <div>Après validation de l'administrateur, le total est enregistré automatiquement comme <b>dépense du marché</b>.</div>
          </div>

          {validated ? (
            <>
              <p className="small muted">Validé le {frDate(r.validated_at)}{r.validated_by ? ` par ${r.validated_by}` : ''}.</p>
              <StepFoot done={done} busy={busy} onSave={(complete) => save({}, complete)}
                extra={isAdmin && !done ? (
                  <button type="button" className="btn btn-ghost" disabled={write.isPending} onClick={() => act('delete', 'Validation annulée : la dépense est retirée.')}>
                    Annuler la validation
                  </button>
                ) : undefined} />
            </>
          ) : (
            <div className="step-foot">
              <button type="button" className="btn" disabled={busy} onClick={() => save(payload, false)}>
                {m.registration_on ? 'Enregistrer' : "Enregistrer et soumettre à validation"}
              </button>
              {isAdmin ? (
                confirm ? (
                  <span className="confirm">
                    <span className="small">Créer une dépense de <b>{fcfa(total)}</b> ?</span>
                    <button type="button" className="btn btn-ok" disabled={write.isPending} onClick={() => act('post', 'Enregistrement validé et dépense créée.')}>Valider</button>
                    <button type="button" className="btn btn-ghost" onClick={() => setConfirm(false)}>Annuler</button>
                  </span>
                ) : (
                  <button type="button" className="btn btn-ok" onClick={() => setConfirm(true)}><Icon name="check" /> Valider l'enregistrement</button>
                )
              ) : (
                m.registration_on && <span className="small muted">En attente de l'administrateur</span>
              )}
            </div>
          )}
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Calcul">
          <div className="sum">
            <div><span>Montant {base}</span><span className="mono">{num(amount)}</span></div>
            <div><span>× {num(r.rate)} %</span><span className="mono">{num(fees)}</span></div>
            <div><span>+ Droit d'enregistrement</span><span className="mono">{num(duty)}</span></div>
            <div className="tot"><span>Total</span><span className="mono">{fcfa(total)}</span></div>
          </div>
          <p className="tiny muted">Taux et base par défaut : Paramètres › Taux. Le montant est celui attribué à l'étape 7.</p>
        </SideCard>
      </div>
    </div>
  )
}
