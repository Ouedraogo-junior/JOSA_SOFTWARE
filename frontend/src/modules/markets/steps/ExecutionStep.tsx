import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { fcfa, frDate, num } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail } from '../api'
import { Deliveries } from '../components/Deliveries'
import { ExternalBlocks } from '../components/ExternalBlocks'
import { flattenExternal, nestExternal } from '../components/external'
import { Countdown, SideCard, StepFoot } from './common'
import { useStepSave } from './useStepSave'

/**
 * Étape 11 (10 de la maquette) : exécution locale ou extérieure, livraisons et bordereaux,
 * réceptions et PV (fin du marché), facture définitive.
 */
export function ExecutionStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('execution')
  const toast = useToast()
  const [, setParams] = useSearchParams()
  const write = useMarketWrite(m.id)
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'execution')
  const [type, setType] = useState(m.execution_type)
  const [ext, setExt] = useState<Values>(() => flattenExternal(m.execution_external))
  const [values, setValues] = useState<Values>({
    technical_reception_on: m.technical_reception_on, reception_on: m.reception_on,
    reception_pv_on: m.reception_pv_on, reception_pv_file_id: m.reception_pv_file_id,
  })
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }
  const payload = () => ({ ...values, execution_type: type, execution_external: nestExternal(ext) })

  const items = m.lots.filter((l) => l.result === 'retenu').flatMap((l) => l.items)
  const end = m.execution_end

  async function openInvoice() {
    try {
      if (!(await save(payload(), false))) return
      if (!m.invoice_number) await write.mutateAsync({ method: 'post', url: '/invoice' })
      setParams((p) => { p.set('doc', 'facture'); return p })
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <div className="step-grid">
      <div className="step-side">
        <section className="card step-card">
          <div className="card-h">
            <h3>11. Exécution</h3>
            <div className="seg" role="radiogroup" aria-label="Type d'exécution">
              {([['locale', 'Locale'], ['exterieure', 'Extérieure']] as const).map(([v, label]) => (
                <button key={v} type="button" role="radio" aria-checked={type === v} className={type === v ? 'on navy' : ''} onClick={() => setType(v)}>
                  {label}
                </button>
              ))}
            </div>
          </div>
          {type === 'exterieure' && (
            <div className="card-b">
              <ExternalBlocks values={ext} expenses={m.auto_expenses} errors={errors} onChange={(n, v) => setExt((x) => ({ ...x, [n]: v }))} />
            </div>
          )}

          <div className={`card-b${type === 'exterieure' ? ' card-b-sep' : ''}`}>
            {error && <div className="alert alert-error" role="alert">{error}</div>}
            <h4 className="subhead">Livraisons{type === 'exterieure' ? ' au client' : ''}</h4>
            <Deliveries
              items={items.map((i) => ({ id: i.id!, designation: i.designation, ordered: i.awarded_quantity ?? i.quantity, delivered: i.delivered_quantity ?? 0 }))}
              deliveries={m.deliveries} locked={done} defaultPlace={m.execution_external.delivery?.place ?? m.authority?.city}
              onCreate={(data) => write.mutateAsync({ method: 'post', url: '/deliveries', data }) as Promise<MarketDetail & { delivery_id: number }>}
              onUpdate={(id, data) => write.mutateAsync({ method: 'put', url: `/deliveries/${id}`, data })}
              onDelete={(id) => write.mutateAsync({ method: 'delete', url: `/deliveries/${id}` })} />

            <hr className="sep" />
            <h4 className="subhead">Réception et fin du marché</h4>
            <FormFields
              fields={[
                { name: 'service_order_on', label: "Début d'exécution (OS)", type: 'date' },
                { name: 'technical_reception_on', label: 'Réception technique', type: 'date' },
                { name: 'reception_on', label: 'Réception', type: 'date' },
                { name: 'reception_pv_on', label: 'Date du PV de réception', type: 'date', required: true, hint: 'Marque la fin du marché.' },
                { name: 'reception_pv_file_id', label: 'PV de réception signé', type: 'file', fileRelation: 'reception_pv_file', wide: true },
              ]}
              values={{ ...values, service_order_on: m.service_order_on }} errors={errors} item={m as never}
              onChange={(n, v) => n !== 'service_order_on' && set(n, v)} />

            <hr className="sep" />
            <div className="invoice-row">
              <div>
                <b>Facture définitive</b>
                <div className="small muted">Même contenu que la proforma {m.proforma_number ?? ''}, numérotation propre.</div>
              </div>
              <button type="button" className={`btn ${m.invoice_number ? '' : 'btn-navy'}`} disabled={busy || write.isPending} onClick={openInvoice}>
                <Icon name="doc" /> {m.invoice_number ? `Voir la facture ${m.invoice_number}` : 'Générer la facture définitive'}
              </button>
            </div>
            <StepFoot done={done} busy={busy} onSave={(complete) => save(payload(), complete)} />
          </div>
        </section>
      </div>

      <div className="step-side">
        <SideCard title="Délai d'exécution">
          {!end ? <p className="muted small">Pas d'ordre de service saisi (étape 8).</p> : m.reception_pv_on ? (
            <div className={`note ${m.delay_days > 0 ? 'note-warn' : 'note-ok'}`}>
              <Icon name={m.delay_days > 0 ? 'alert' : 'check'} />
              <div>Exécution terminée le {frDate(m.reception_pv_on)}
                {m.delay_days > 0 ? `, avec ${m.delay_days} jour(s) de retard.` : ', dans les délais.'}</div>
            </div>
          ) : (
            <Countdown days={m.execution_days_left} date={frDate(end)} label="fin prévue" />
          )}
          {m.delay_days > 0 && (
            <p className="small">Pénalités estimées : <b>{fcfa(m.settlement.penalty_proposed)}</b>
              <span className="muted"> ({num(m.settlement.penalty_per_day)} % par jour, plafond {num(m.settlement.penalty_cap)} %)</span></p>
          )}
        </SideCard>
        <SideCard title="Proforma et facture">
          <dl className="kv">
            <dt>Proforma</dt><dd>{m.proforma_number ?? '—'}</dd>
            <dt>Facture</dt><dd>{m.invoice_number ? `${m.invoice_number} du ${frDate(m.invoice_date)}` : '—'}</dd>
            <dt>Montant</dt><dd>{fcfa(m.awarded_totals.offer)}</dd>
          </dl>
        </SideCard>
      </div>
    </div>
  )
}
