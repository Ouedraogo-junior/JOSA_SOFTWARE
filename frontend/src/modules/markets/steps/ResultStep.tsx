import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { fcfa, num } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail } from '../api'
import { analyse } from './analysis'
import { SideCard, StepFoot } from './common'
import { useStepSave } from './useStepSave'

type Result = 'retenu' | 'non_retenu' | null
type Adjust = Record<number, { quantity: number | string; unit_price: number }>

/**
 * Étape 7 (6 de la maquette) : résultat par lot.
 * Non retenu : remarques et, en cas d'abus, contestation. Retenu : ajustement des quantités et des prix, proforma.
 */
export function ResultStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('resultat')
  const toast = useToast()
  const [, setParams] = useSearchParams()
  const write = useMarketWrite(m.id)
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'resultat')
  const [results, setResults] = useState<Record<number, Result>>(() => Object.fromEntries(m.lots.map((l) => [l.id, l.result])))
  const [adjust, setAdjust] = useState<Adjust>(() => Object.fromEntries(m.lots.flatMap((l) => l.items.map((i) => [i.id!, {
    quantity: i.awarded_quantity ?? i.quantity, unit_price: i.awarded_unit_price ?? i.unit_price,
  }]))))
  const [appeal, setAppeal] = useState<Values>({
    result_remarks: m.result_remarks ?? '', appeal_arguments: m.appeal_arguments ?? '',
    appeal_date: m.appeal_date ?? '', appeal_status: m.appeal_status ?? 'en_cours', appeal_file_id: m.appeal_file_id,
  })
  const [contest, setContest] = useState(!!m.appeal_arguments)

  const won = m.lots.filter((l) => results[l.id] === 'retenu')
  const lost = m.lots.filter((l) => results[l.id] === 'non_retenu')
  const rate = m.totals.vat_rate
  const withMode = (ht: number) => (m.amounts_mode === 'TTC' ? ht + Math.round((ht * rate) / 100) : ht)
  const line = (id: number) => Math.round((Number(adjust[id]?.quantity) || 0) * (adjust[id]?.unit_price || 0))
  const offerWon = withMode(won.reduce((s, l) => s + l.totals.ht, 0))
  const adjustedWon = withMode(won.reduce((s, l) => s + l.items.reduce((t, i) => t + line(i.id!), 0), 0))

  const payload = () => ({
    lots: m.lots.map((l) => ({ id: l.id, result: results[l.id] })),
    adjustments: won.flatMap((l) => l.items.map((i) => ({ id: i.id, quantity: Number(adjust[i.id!].quantity) || 0, unit_price: adjust[i.id!].unit_price }))),
    result_remarks: appeal.result_remarks || null,
    appeal_arguments: contest ? (appeal.appeal_arguments || null) : null,
    appeal_date: contest ? (appeal.appeal_date || null) : null,
    appeal_status: contest ? appeal.appeal_status : null,
    appeal_file_id: contest ? (appeal.appeal_file_id ?? null) : null,
  })

  /** Enregistre le résultat, attribue le numéro de proforma et l'ouvre. */
  async function openProforma() {
    try {
      if (!(await save(payload(), false))) return
      await write.mutateAsync({ method: 'post', url: '/proforma' })
      setParams((p) => { p.set('doc', 'proforma'); return p })
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <div className="step-grid">
      <div className="step-side">
        <section className="card step-card">
          <div className="card-h"><h3>7. Résultat{m.lots.length > 1 ? ' par lot' : ''}</h3></div>
          <div className="card-b">
            {(error || errors.lots) && <div className="alert alert-error" role="alert">{errors.lots ?? error}</div>}
            {m.lots.map((l) => (
              <div key={l.id} className="result-row">
                <div className="result-lot">
                  <b>{l.name}</b>
                  <span className="muted tiny">Offre : {fcfa(l.totals.offer)}</span>
                </div>
                <div className="seg" role="radiogroup" aria-label={`Résultat ${l.name}`}>
                  {([['retenu', 'Retenu'], ['non_retenu', 'Non retenu'], [null, 'En attente']] as const).map(([v, label]) => (
                    <button key={label} type="button" role="radio" aria-checked={results[l.id] === v}
                      className={`${results[l.id] === v ? 'on' : ''} ${v ?? 'attente'}`}
                      onClick={() => { setResults((r) => ({ ...r, [l.id]: v })); setErrors({}) }} disabled={done}>
                      {label}
                    </button>
                  ))}
                </div>
              </div>
            ))}
            {won.length === 0 && lost.length === 0 && (
              <div className="note note-warn result-note">
                <Icon name="clock" />
                <div>Résultat en attente. Saisissez la décision dès sa publication : <b>Retenu</b> pour continuer vers la proforma et le contrat,
                  <b> Non retenu</b> pour noter les remarques et, si besoin, contester.</div>
              </div>
            )}
          </div>
        </section>

        {lost.length > 0 && (
          <section className="card step-card">
            <div className="card-h">
              <h3>{lost.length === m.lots.length ? 'Marché non retenu' : 'Lot(s) non retenu(s)'}</h3>
              <span className={`badge badge-dot ${contest && appeal.appeal_status !== 'rejete' ? 'badge-amber' : 'badge-red'}`}>
                {contest && appeal.appeal_status !== 'rejete' ? 'En recours' : 'Non retenu'}
              </span>
            </div>
            <div className="card-b">
              <FormFields fields={[{ name: 'result_remarks', label: "Remarques : ce qui n'a pas marché", type: 'textarea', wide: true }]}
                values={appeal} errors={errors} onChange={(n, v) => setAppeal((x) => ({ ...x, [n]: v }))} />
              <label className="check contest-check">
                <input type="checkbox" checked={contest} onChange={(e) => setContest(e.target.checked)} />
                <span className="grow"><b>Un abus est constaté : contester la décision</b></span>
              </label>
              {contest && (
                <FormFields
                  fields={[
                    { name: 'appeal_arguments', label: 'Arguments de la contestation', type: 'textarea', wide: true },
                    { name: 'appeal_date', label: 'Date du recours', type: 'date' },
                    { name: 'appeal_status', label: 'Suite du recours', type: 'select', options: [
                      { value: 'en_cours', label: "En cours d'examen" }, { value: 'accepte', label: 'Recours accepté' }, { value: 'rejete', label: 'Recours rejeté' },
                    ] },
                    { name: 'appeal_file_id', label: "Recours adressé à l'autorité", type: 'file', fileRelation: 'appeal_file', wide: true },
                  ]}
                  values={appeal} errors={errors} item={m as never} onChange={(n, v) => setAppeal((x) => ({ ...x, [n]: v }))} />
              )}
              {won.length === 0 && (
                <div className="step-foot">
                  <button type="button" className="btn btn-primary" disabled={busy} onClick={() => save(payload(), false)}>
                    <Icon name="check" /> Enregistrer
                  </button>
                </div>
              )}
            </div>
          </section>
        )}

        {won.length > 0 && (
          <section className="card step-card">
            <div className="card-h"><h3>Ajustement des quantités et des prix</h3><span className="badge badge-dot badge-green">Retenu</span></div>
            <div className="card-b">
              <p className="small muted step-intro">
                Certains éléments peuvent augmenter ou diminuer après attribution. Les modifications sont reprises dans la proforma,
                le contrat et la facture ; l'offre déposée reste inchangée.
              </p>
              {won.map((l) => (
                <div key={l.id} className="adjust-lot">
                  {m.lots.length > 1 && <b className="small">{l.name}</b>}
                  <div className="adjust">
                    <div className="adjust-row adjust-head" aria-hidden><span>Désignation</span><span>Qté</span><span>Prix unit. HT</span><span>Total HT</span></div>
                    {l.items.map((i) => {
                      const a = adjust[i.id!]
                      const changed = Number(a.quantity) !== i.quantity || a.unit_price !== i.unit_price
                      return (
                        <div key={i.id} className={`adjust-row${changed ? ' is-changed' : ''}`}>
                          <span className="adjust-name">
                            {i.designation}
                            {changed && <span className="muted tiny">Offre : {num(i.quantity)} × {num(i.unit_price)}</span>}
                          </span>
                          <label><span>Qté</span>
                            <input inputMode="decimal" value={a.quantity} disabled={done}
                              onChange={(e) => setAdjust((x) => ({ ...x, [i.id!]: { ...x[i.id!], quantity: e.target.value.replace(',', '.') } }))} /></label>
                          <label><span>Prix unit. HT</span>
                            <input inputMode="numeric" value={num(a.unit_price)} disabled={done}
                              onChange={(e) => setAdjust((x) => ({ ...x, [i.id!]: { ...x[i.id!], unit_price: Number(e.target.value.replace(/\D/g, '')) || 0 } }))} /></label>
                          <b className="mono adjust-total">{num(line(i.id!))}</b>
                        </div>
                      )
                    })}
                  </div>
                </div>
              ))}
              <StepFoot done={done} busy={busy || write.isPending} onSave={(complete) => save(payload(), complete)}
                extra={(
                  <button type="button" className="btn btn-navy" disabled={busy || write.isPending} onClick={openProforma}>
                    <Icon name="doc" /> {m.proforma_number ? `Voir la proforma ${m.proforma_number}` : 'Générer la facture proforma'}
                  </button>
                )} />
            </div>
          </section>
        )}
      </div>

      <div className="step-side">
        {won.length > 0 && (
          <SideCard title="Montant attribué">
            <div className="sum">
              <div><span>Montant de l'offre ({m.amounts_mode})</span><span className="mono">{fcfa(offerWon)}</span></div>
              <div className="tot"><span>Après ajustement</span><span className="mono">{fcfa(adjustedWon)}</span></div>
            </div>
            {adjustedWon !== offerWon && (
              <p className="small muted">Écart : {adjustedWon > offerWon ? '+' : '−'}{fcfa(Math.abs(adjustedWon - offerWon))}</p>
            )}
            {m.proforma_number && <p className="small">Proforma <b>{m.proforma_number}</b>{m.proforma_date ? ` du ${m.proforma_date.split('-').reverse().join('/')}` : ''}</p>}
          </SideCard>
        )}
        <SideCard title="Rappel de la soumission">
          {m.lots.map((l) => {
            const bids = m.bids.filter((b) => b.market_lot_id === l.id)
            const a = analyse(bids.map((b) => ({
              key: String(b.id), name: b.is_self ? 'Notre offre' : b.competitor?.name ?? '', self: b.is_self, amount: b.amount_corrected ?? b.amount_read,
            })))
            return (
              <div key={l.id} className="recall">
                {m.lots.length > 1 && <b className="small">{l.name.split(':')[0]}</b>}
                {a.ranked.length === 0 ? <p className="muted small">Aucune offre saisie à l'étape 5.</p> : a.ranked.map((o) => (
                  <div key={o.key} className={`recall-line${o.self ? ' is-self' : ''}`}>
                    <span>{o.rank}. {o.name}</span><span className="mono">{num(o.amount)}</span>
                  </div>
                ))}
              </div>
            )
          })}
        </SideCard>
      </div>
    </div>
  )
}
