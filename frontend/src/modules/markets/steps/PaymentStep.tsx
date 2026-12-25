import { useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail } from '../api'
import { Receipts } from '../components/Receipts'
import { SideCard } from './common'
import { PaymentDossier } from './PaymentDossier'
import { useStepSave } from './useStepSave'

/**
 * Étape 12 (11 de la maquette) : décompte (retenue de garantie, pénalités, impôts retenus), encaissements validés
 * par l'administrateur, situation, marge et clôture.
 */
export function PaymentStep({ market: m }: { market: MarketDetail }) {
  const s = m.settlement
  const closed = !!m.closed_at
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const { save, errors, error, busy } = useStepSave(m, 'paiement')
  const [penalty, setPenalty] = useState<number>(s.penalty)
  const [taxes, setTaxes] = useState<number>(s.withheld_taxes)
  const [confirm, setConfirm] = useState(false)
  const net = Math.max(0, s.base - s.retention - penalty - taxes)
  const dirty = penalty !== s.penalty || taxes !== s.withheld_taxes

  async function reopen() {
    try {
      await write.mutateAsync({ method: 'delete', url: '/close' })
      toast('Marché rouvert.')
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <div className="step-grid">
      <div className="step-side">
        <section className="card step-card">
          <div className="card-h">
            <h3>12. Paiement — décompte</h3>
            {closed && <span className="badge badge-dot badge-green">Marché clôturé</span>}
          </div>
          <div className="card-b">
            {(error || errors.remaining || errors.receipts) && <div className="alert alert-error" role="alert">{errors.remaining ?? errors.receipts ?? error}</div>}
            <div className="decompte">
              <div className="decompte-row"><span>Montant du marché ({m.amounts_mode}, après ajustements)</span><b className="mono">{fcfa(s.base)}</b></div>
              <div className="decompte-row">
                <span>– Retenue de garantie ({num(s.retention_rate)} %)<small>Restituée à la fin de la période de garantie</small></span>
                <span className="mono">− {num(s.retention)}</span>
              </div>
              <div className="decompte-row">
                <span>– Pénalités de retard
                  <small>{s.delay_days ? `${s.delay_days} jour(s) de retard · calcul : ${num(s.penalty_proposed)}` : 'Aucun retard constaté'}
                    {penalty !== s.penalty_proposed && !closed && (
                      <> · <button type="button" className="linklike" onClick={() => setPenalty(s.penalty_proposed)}>reprendre le calcul</button></>
                    )}</small>
                </span>
                <span className="decompte-input">−<input inputMode="numeric" aria-label="Pénalités" value={num(penalty)} disabled={closed}
                  onChange={(e) => setPenalty(Number(e.target.value.replace(/\D/g, '')) || 0)} /></span>
              </div>
              <div className="decompte-row">
                <span>– Impôts / TVA retenus par l'autorité<small>Selon les règles appliquées par l'autorité</small></span>
                <span className="decompte-input">−<input inputMode="numeric" aria-label="Impôts retenus" value={num(taxes)} disabled={closed}
                  onChange={(e) => setTaxes(Number(e.target.value.replace(/\D/g, '')) || 0)} /></span>
              </div>
              <div className="decompte-row decompte-total"><span>Montant net attendu</span><b className="mono">{fcfa(net)}</b></div>
            </div>
            {dirty && !closed && (
              <div className="step-foot">
                <button type="button" className="btn btn-primary" disabled={busy}
                  onClick={() => save({ penalty_amount: penalty, withheld_taxes: taxes }, false)}>Enregistrer le décompte</button>
              </div>
            )}
          </div>
        </section>

        <PaymentDossier market={m} closed={closed} />

        <Receipts
          receipts={m.receipts} closed={closed} canValidate withKinds
          defaults={() => {
            const retention = s.remaining === 0 && s.retention_remaining > 0
            return { kind: retention ? 'retenue' : 'paiement', received_on: todayIso(), mode: 'Virement', reference: '', file_id: null,
              amount: retention ? s.retention_remaining : s.remaining || null }
          }}
          onCreate={(data) => write.mutateAsync({ method: 'post', url: '/receipts', data })}
          onValidate={(id) => write.mutateAsync({ method: 'post', url: `/receipts/${id}/validate` })}
          onUnvalidate={(id) => write.mutateAsync({ method: 'delete', url: `/receipts/${id}/validate` })}
          onDelete={(id) => write.mutateAsync({ method: 'delete', url: `/receipts/${id}` })} />
      </div>

      <div className="step-side">
        <SideCard title="Situation">
          <div className="sum">
            <div><span>Net attendu</span><span className="mono">{fcfa(s.net)}</span></div>
            <div><span>Encaissé (validé)</span><span className="mono text-ok">{fcfa(s.received)}</span></div>
            {s.pending > 0 && <div><span>En attente de validation</span><span className="mono">{fcfa(s.pending)}</span></div>}
            <div className="tot"><span>Reste à percevoir</span><span className="mono">{fcfa(s.remaining)}</span></div>
          </div>
          <div className="progress progress-lg"><i style={{ width: `${s.net ? Math.min(100, (s.received / s.net) * 100) : 0}%` }} /></div>
        </SideCard>

        <SideCard title="Retenue de garantie">
          <div className="sum">
            <div><span>Montant retenu</span><span className="mono">{fcfa(s.retention)}</span></div>
            <div><span>Restitué (validé)</span><span className="mono">{fcfa(s.retention_received)}</span></div>
          </div>
          <p className="small muted">{s.retention_due_on ? `Restituable le ${frDate(s.retention_due_on)} : une alerte le rappellera.` : 'Date de restitution connue après le PV de réception.'}</p>
        </SideCard>

        {m.margin && (
          <SideCard title="Marge du marché">
            <div className="sum">
              <div><span>Encaissements</span><span className="mono">{fcfa(m.margin.receipts)}</span></div>
              <div><span>Dépenses du marché</span><span className="mono">− {num(m.margin.expenses)}</span></div>
              <div className="tot"><span>Marge</span><span className={`mono ${m.margin.margin >= 0 ? 'text-ok' : 'text-bad'}`}>{fcfa(m.margin.margin)}</span></div>
            </div>
            <p className="tiny muted">Définitive à la restitution de la retenue de garantie.</p>
          </SideCard>
        )}

        {closed ? (
          <section className="card step-card">
            <div className="card-b close-box">
              <p className="small">Clôturé le {frDate(m.closed_at!.slice(0, 10))}.</p>
              <button type="button" className="btn" disabled={write.isPending} onClick={reopen}>Rouvrir le marché</button>
            </div>
          </section>
        ) : confirm ? (
          <section className="card step-card">
            <div className="card-b close-box">
              <p className="small">{s.remaining > 0
                ? <>Il reste <b>{fcfa(s.remaining)}</b> à percevoir. Clôturer quand même ce marché ?</>
                : 'Tout le montant attendu est encaissé. Le marché passera au statut « Clôturé ».'}</p>
              <div className="row-gap">
                <button type="button" className="btn btn-ghost" onClick={() => setConfirm(false)}>Annuler</button>
                <button type="button" className="btn btn-primary" disabled={busy}
                  onClick={async () => { if (await save({ penalty_amount: penalty, withheld_taxes: taxes, force: true }, true)) setConfirm(false) }}>
                  <Icon name="flag" /> Clôturer
                </button>
              </div>
            </div>
          </section>
        ) : (
          <button type="button" className="btn btn-primary btn-block" onClick={() => setConfirm(true)}><Icon name="flag" /> Clôturer le marché</button>
        )}
      </div>
    </div>
  )
}
