import { useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors } from '../../../shared/api/resources'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail, type Receipt } from '../api'
import { SideCard } from './common'
import { useStepSave } from './useStepSave'

const MODES = ['Virement', 'Chèque', 'Espèces', 'Mobile money']

/**
 * Étape 11 de la maquette : décompte (retenue de garantie, pénalités, impôts retenus), encaissements validés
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
            <h3>11. Paiement — décompte</h3>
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

        <Receipts market={m} />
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

/** Encaissements : saisie en place, validation par l'administrateur, annulation. */
function Receipts({ market: m }: { market: MarketDetail }) {
  const closed = !!m.closed_at
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const [open, setOpen] = useState(false)
  const [values, setValues] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})

  function start() {
    const retention = m.settlement.remaining === 0 && m.settlement.retention_remaining > 0
    setValues({
      kind: retention ? 'retenue' : 'paiement', received_on: todayIso(), mode: 'Virement', reference: '', file_id: null,
      amount: retention ? m.settlement.retention_remaining : m.settlement.remaining || null,
    })
    setErrors({})
    setOpen(true)
  }

  async function submit() {
    try {
      await write.mutateAsync({ method: 'post', url: '/receipts', data: values })
      toast('Encaissement enregistré, en attente de validation.')
      setOpen(false)
    } catch (err) {
      setErrors(fieldErrors(err))
      if (!Object.keys(fieldErrors(err)).length) toast(errorMessage(err), 'error')
    }
  }

  async function act(r: Receipt, method: 'post' | 'delete', url: string, message: string) {
    try {
      await write.mutateAsync({ method, url: `/receipts/${r.id}${url}` })
      toast(message)
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <section className="card step-card">
      <div className="card-h">
        <h3>Encaissements</h3>
        {!closed && !open && <button type="button" className="btn btn-sm" onClick={start}><Icon name="plus" /> Enregistrer un encaissement</button>}
      </div>
      {open && (
        <div className="card-b">
          <div className="inline-create">
            <FormFields
              fields={[
                { name: 'kind', label: 'Nature', type: 'select', options: [{ value: 'paiement', label: "Paiement de l'autorité" }, { value: 'retenue', label: 'Restitution de la retenue de garantie' }] },
                { name: 'received_on', label: 'Date', type: 'date', required: true },
                { name: 'amount', label: 'Montant (FCFA)', type: 'money', required: true },
                { name: 'mode', label: 'Mode', type: 'select', options: MODES.map((x) => ({ value: x, label: x })) },
                { name: 'reference', label: 'Référence', placeholder: 'Trésor OP 2026/…, n° de chèque' },
                { name: 'file_id', label: "Avis de crédit ou copie du chèque", type: 'file' },
              ]}
              values={values} errors={errors} onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
            <div className="note note-info step-note"><Icon name="info" /><div>L'encaissement n'est comptabilisé qu'après validation.</div></div>
            <div className="step-foot">
              <button type="button" className="btn btn-ghost" onClick={() => setOpen(false)}>Annuler</button>
              <button type="button" className="btn btn-primary" disabled={write.isPending} onClick={submit}>Enregistrer</button>
            </div>
          </div>
        </div>
      )}
      {m.receipts.length === 0 ? (
        <p className="card-b muted small">Aucun encaissement enregistré.</p>
      ) : (
        <div className="receipts">
          {m.receipts.map((r) => (
            <div key={r.id} className="receipt">
              <div className="receipt-main">
                <b className="mono">{fcfa(r.amount)}</b>
                <span className="small">{frDate(r.received_on)} · {r.mode}{r.kind === 'retenue' ? ' · retenue de garantie' : ''}</span>
                {r.reference && <span className="tiny muted">{r.reference}</span>}
                {r.file && <a className="tiny" href={r.file.url} target="_blank" rel="noreferrer"><Icon name="paperclip" className="icon icon-sm" /> {r.file.original_name}</a>}
              </div>
              <div className="receipt-side">
                {r.validated_at
                  ? <span className="badge badge-dot badge-green" title={r.validated_by ? `Validé par ${r.validated_by}` : undefined}>Validé</span>
                  : <span className="badge badge-dot badge-amber">À valider</span>}
                {!closed && (r.validated_at ? (
                  <button type="button" className="btn btn-sm btn-ghost" disabled={write.isPending} onClick={() => act(r, 'delete', '/validate', 'Validation annulée.')}>Annuler la validation</button>
                ) : (
                  <>
                    <button type="button" className="btn btn-sm btn-ok" disabled={write.isPending} onClick={() => act(r, 'post', '/validate', 'Encaissement validé.')}><Icon name="check" /> Valider</button>
                    <button type="button" className="btn btn-sm btn-ghost" disabled={write.isPending} onClick={() => act(r, 'delete', '', 'Encaissement supprimé.')} aria-label="Supprimer"><Icon name="trash" /></button>
                  </>
                ))}
              </div>
            </div>
          ))}
        </div>
      )}
    </section>
  )
}
