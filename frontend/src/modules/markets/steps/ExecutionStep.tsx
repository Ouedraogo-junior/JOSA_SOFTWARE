import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors } from '../../../shared/api/resources'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { docSearch } from '../../documents/api'
import { EXPENSE_STATE, useMarketWrite, type ExecutionExternal, type MarketDetail, type MarketItem } from '../api'
import { Countdown, SideCard, StepFoot } from './common'
import { useStepSave } from './useStepSave'

type Section = keyof ExecutionExternal

/** Rubriques de l'exécution extérieure ; « code » : catégorie de la dépense créée pour le coût. */
const EXTERNAL: { key: Section; title: string; code?: string; fields: FieldDef[] }[] = [
  { key: 'supplier', title: 'Proposition des fournitures', code: 'marchandises', fields: [
    { name: 'supplier.name', label: 'Fournisseur', placeholder: 'Ex. Supermax Healthcare' },
    { name: 'supplier.country', label: 'Pays' },
    { name: 'supplier.proforma', label: 'Proforma du fournisseur', placeholder: 'Référence' },
    { name: 'supplier.lead_time', label: 'Délai de fabrication', placeholder: 'Ex. 3 semaines' },
    { name: 'supplier.currency_amount', label: 'Prix en devise', type: 'number' },
    { name: 'supplier.currency', label: 'Devise', suggestions: ['USD', 'EUR', 'CNY', 'GBP', 'INR'] },
    { name: 'supplier.amount', label: 'Prix (FCFA)', type: 'money', hint: 'Devient une dépense « Achat de marchandises » à valider.' },
  ] },
  { key: 'transport', title: 'Conditions de transport', code: 'transport', fields: [
    { name: 'transport.mode', label: 'Mode', suggestions: ['Avion', 'Bateau', 'Route', 'Bateau puis route'] },
    { name: 'transport.forwarder', label: 'Transitaire' },
    { name: 'transport.shipped_on', label: "Date d'expédition", type: 'date' },
    { name: 'transport.eta', label: 'Arrivée prévue', type: 'date' },
    { name: 'transport.amount', label: 'Coût (FCFA)', type: 'money' },
  ] },
  { key: 'customs', title: 'Conditions douanières', code: 'douane', fields: [
    { name: 'customs.declarant', label: 'Déclarant' },
    { name: 'customs.cleared_on', label: 'Date de dédouanement', type: 'date' },
    { name: 'customs.documents', label: 'Documents', placeholder: 'DAU, BL maritime…' },
    { name: 'customs.amount', label: 'Droits et taxes (FCFA)', type: 'money' },
  ] },
  { key: 'delivery', title: 'Conditions de livraison', fields: [
    { name: 'delivery.place', label: 'Lieu de livraison' },
    { name: 'delivery.arrived_on', label: "Date d'arrivée réelle", type: 'date' },
    { name: 'delivery.condition', label: 'État de la marchandise', placeholder: 'Bon état' },
  ] },
]

const flatten = (ext: ExecutionExternal) => Object.fromEntries(
  Object.entries(ext ?? {}).flatMap(([k, o]) => Object.entries(o ?? {}).map(([f, v]) => [`${k}.${f}`, v])),
)
const nest = (flat: Values) => {
  const out: Record<string, Record<string, unknown>> = {}
  for (const [k, v] of Object.entries(flat)) {
    const [section, field] = k.split('.')
    out[section] = { ...out[section], [field]: v === '' ? null : v }
  }
  return out
}

/**
 * Étape 10 de la maquette : exécution locale ou extérieure, livraisons et bordereaux,
 * réceptions et PV (fin du marché), facture définitive.
 */
export function ExecutionStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('execution')
  const toast = useToast()
  const [, setParams] = useSearchParams()
  const write = useMarketWrite(m.id)
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'execution')
  const [type, setType] = useState(m.execution_type)
  const [ext, setExt] = useState<Values>(() => flatten(m.execution_external))
  const [values, setValues] = useState<Values>({
    technical_reception_on: m.technical_reception_on, reception_on: m.reception_on,
    reception_pv_on: m.reception_pv_on, reception_pv_file_id: m.reception_pv_file_id,
  })
  const set = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }
  const payload = () => ({ ...values, execution_type: type, execution_external: nest(ext) })

  const items = m.lots.filter((l) => l.result === 'retenu').flatMap((l) => l.items)
  const ordered = (i: MarketItem) => i.awarded_quantity ?? i.quantity
  const left = (i: MarketItem) => Math.max(0, ordered(i) - (i.delivered_quantity ?? 0))
  const allDelivered = items.length > 0 && items.every((i) => left(i) === 0)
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
            <h3>10. Exécution</h3>
            <div className="seg" role="radiogroup" aria-label="Type d'exécution">
              {([['locale', 'Locale'], ['exterieure', 'Extérieure']] as const).map(([v, label]) => (
                <button key={v} type="button" role="radio" aria-checked={type === v} className={type === v ? 'on navy' : ''} onClick={() => setType(v)}>
                  {label}
                </button>
              ))}
            </div>
          </div>
          {type === 'exterieure' && (
            <div className="card-b ext-blocks">
              <div className="note note-info">
                <Icon name="globe" />
                <div>Produits commandés à l'extérieur. Chaque coût (achat, transport, douane) devient une dépense du marché soumise à validation.
                  L'exécution se termine par la livraison locale ci-dessous.</div>
              </div>
              {EXTERNAL.map((b) => {
                const exp = b.code ? m.auto_expenses[b.code] : undefined
                return (
                  <section key={b.key} className="ext-block">
                    <div className="ext-block-h">
                      <b>{b.title}</b>
                      {exp && <span className={`badge badge-dot ${EXPENSE_STATE[exp.status].tone}`}>{EXPENSE_STATE[exp.status].label}</span>}
                    </div>
                    <FormFields fields={b.fields} values={ext} errors={errors} onChange={(n, v) => setExt((x) => ({ ...x, [n]: v }))} />
                  </section>
                )
              })}
            </div>
          )}

          <div className={`card-b${type === 'exterieure' ? ' card-b-sep' : ''}`}>
            {error && <div className="alert alert-error" role="alert">{error}</div>}
            <h4 className="subhead">Livraisons{type === 'exterieure' ? ' au client' : ''}</h4>
            <div className="deliv">
              <div className="deliv-row deliv-head" aria-hidden><span>Désignation</span><span>Commandé</span><span>Livré</span><span>Reste</span></div>
              {items.map((i) => (
                <div key={i.id} className="deliv-row">
                  <span className="deliv-name">{i.designation}</span>
                  <span className="mono"><small>Commandé </small>{num(ordered(i))}</span>
                  <span className="mono"><small>Livré </small>{num(i.delivered_quantity ?? 0)}</span>
                  <span className="mono">{left(i) > 0 ? <b className="text-accent"><small>Reste </small>{num(left(i))}</b> : <Icon name="check" className="icon icon-sm text-ok" />}</span>
                </div>
              ))}
            </div>

            <div className="files">
              {m.deliveries.map((d) => <DeliveryRow key={d.id} market={m} delivery={d} />)}
            </div>
            {!done && (allDelivered
              ? <span className="badge badge-dot badge-green">Tout est livré</span>
              : <NewDelivery market={m} items={items} left={left} />)}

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
          {!end ? <p className="muted small">Pas d'ordre de service saisi (étape 7).</p> : m.reception_pv_on ? (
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

/** Un bordereau : ouverture du document et copie signée par le réceptionnaire. */
function DeliveryRow({ market: m, delivery: d }: { market: MarketDetail; delivery: MarketDetail['deliveries'][number] }) {
  const write = useMarketWrite(m.id)
  const toast = useToast()
  const count = d.lines.reduce((s, l) => s + l.quantity, 0)
  const done = m.completed_steps.includes('execution')

  async function act(method: 'put' | 'delete', data?: unknown) {
    try {
      await write.mutateAsync({ method, url: `/deliveries/${d.id}`, data })
      toast(method === 'delete' ? `Livraison ${d.number} annulée.` : 'Bordereau signé joint.')
    } catch (err) {
      toast(errorMessage(err), 'error')
    }
  }

  return (
    <div className="file deliv-file">
      <Icon name="truck" />
      <div className="grow">
        <b>{d.number}</b>
        <div className="tiny muted">Livraison du {frDate(d.delivered_on)} · {num(count)} article(s){d.receiver ? ` · reçu par ${d.receiver}` : ''}</div>
        <div className="deliv-signed">
          <FormFields fields={[{ name: 'signed_file_id', label: 'Copie signée par le réceptionnaire', type: 'file', fileRelation: 'signed_file' }]}
            values={{ signed_file_id: d.signed_file_id }} errors={{}} item={d as never}
            onChange={(_, v) => act('put', { signed_file_id: v })} />
        </div>
      </div>
      <div className="deliv-actions">
        <Link className="btn btn-sm" to={{ search: docSearch('livraison', { delivery: d.id }) }}><Icon name="eye" /> Bordereau</Link>
        {!done && <button type="button" className="btn btn-sm btn-ghost" disabled={write.isPending} onClick={() => act('delete')}>Annuler</button>}
      </div>
    </div>
  )
}

/** « Nouvelle livraison et bordereau » : quantités proposées = reste à livrer ; formulaire en place, pas de fenêtre. */
function NewDelivery({ market: m, items, left }: { market: MarketDetail; items: MarketItem[]; left: (i: MarketItem) => number }) {
  const write = useMarketWrite(m.id)
  const toast = useToast()
  const [, setParams] = useSearchParams()
  const [open, setOpen] = useState(false)
  const [head, setHead] = useState<Values>({ delivered_on: todayIso(), place: m.execution_external.delivery?.place ?? m.authority?.city ?? '', receiver: '' })
  const [qty, setQty] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const pending = items.filter((i) => left(i) > 0)

  function start() {
    setQty(Object.fromEntries(pending.map((i) => [i.id!, String(left(i))])))
    setErrors({})
    setOpen(true)
  }

  async function submit() {
    try {
      const res = await write.mutateAsync({ method: 'post', url: '/deliveries', data: {
        ...head, lines: pending.map((i) => ({ item_id: i.id, quantity: Number(qty[i.id!]) || 0 })),
      } }) as MarketDetail & { delivery_id: number }
      const d = res.deliveries.find((x) => x.id === res.delivery_id)
      toast(`Bordereau ${d?.number ?? ''} généré.`)
      setOpen(false)
      setParams((p) => { p.set('doc', 'livraison'); p.set('delivery', String(res.delivery_id)); return p })
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(Object.keys(f).length ? f : { lines: errorMessage(err) })
    }
  }

  if (!open) {
    return <button type="button" className="btn btn-navy" onClick={start}><Icon name="truck" /> Nouvelle livraison et bordereau</button>
  }

  const lineError = Object.entries(errors).filter(([k]) => k.startsWith('lines')).map(([, v]) => v)
  return (
    <div className="inline-create">
      <div className="inline-create-head"><b><Icon name="truck" /> Nouvelle livraison</b></div>
      <FormFields
        fields={[
          { name: 'delivered_on', label: 'Date de livraison', type: 'date', required: true },
          { name: 'place', label: 'Lieu' },
          { name: 'receiver', label: 'Réceptionnaire', placeholder: 'Nom et fonction' },
        ]}
        values={head} errors={errors} onChange={(n, v) => setHead((x) => ({ ...x, [n]: v }))} />
      <div className="deliv deliv-new">
        <div className="deliv-row deliv-head" aria-hidden><span>Désignation</span><span>Reste à livrer</span><span>Qté livrée</span></div>
        {pending.map((i) => (
          <div key={i.id} className="deliv-row">
            <span className="deliv-name">{i.designation}</span>
            <span className="mono"><small>Reste </small>{num(left(i))}</span>
            <label><span className="sr-only">Quantité livrée — {i.designation}</span>
              <input inputMode="decimal" value={qty[i.id!] ?? ''} onChange={(e) => setQty((x) => ({ ...x, [i.id!]: e.target.value.replace(',', '.') }))} /></label>
          </div>
        ))}
      </div>
      {lineError.length > 0 && <div className="alert alert-error" role="alert">{lineError.join(' ')}</div>}
      <div className="step-foot">
        <button type="button" className="btn btn-ghost" onClick={() => setOpen(false)}>Annuler</button>
        <button type="button" className="btn btn-primary" disabled={write.isPending} onClick={submit}>Générer le bordereau de livraison</button>
      </div>
    </div>
  )
}
