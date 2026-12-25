import { useState } from 'react'
import { useDraft } from '../../shared/lib/useDraft'
import { DraftBanner } from '../../shared/ui/DraftBanner'
import { Link, Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../shared/api/client'
import { fieldErrors, useOptions } from '../../shared/api/resources'
import { fcfa, frDate, num, todayIso } from '../../shared/lib/format'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { DocumentWindow } from '../documents/DocumentWindow'
import { ExpenseFormSheet } from '../expenses/ExpenseSheets'
import { SubjectExpenses } from '../expenses/SubjectExpenses'
import { Deliveries } from '../markets/components/Deliveries'
import { ExternalBlocks } from '../markets/components/ExternalBlocks'
import { flattenExternal, nestExternal } from '../markets/components/external'
import { Receipts } from '../markets/components/Receipts'
import { SideCard } from '../markets/steps/common'
import { computeAmounts, ORDER_TONE, useOrder, useOrderWrite, type OrderDetail, type OrderLine } from './api'
import '../markets/markets.css'
import './orders.css'

/** Parcours d'une commande privée (cahier des charges section 6). */
const STEPS = [
  ['proforma', 'Proforma'], ['commandee', 'Commande confirmée'], ['livree', 'Livrée'], ['facturee', 'Facturée'], ['payee', 'Payée'],
] as const

/** Fiche d'une commande privée : produits et remise, commande extérieure, suite (proforma → encaissements), dépenses. */
export function OrderPage() {
  const { id, section } = useParams()
  const order = useOrder(id)
  const [params] = useSearchParams()
  const [addingExpense, setAddingExpense] = useState(false)
  const openDoc = params.get('doc')

  if (order.isLoading) return <div className="resource-loading"><div className="spinner" /></div>
  if (order.isError || !order.data) return <Navigate to="/prives" replace />
  const o = order.data
  const tab = section === 'depenses' ? 'depenses' : 'commande'
  const base = `/prives/${o.id}`

  return (
    <div className="market order">
      <div className="crumbs"><Link to="/prives">Marchés privés</Link> / {o.client.name}</div>
      <div className="market-head">
        <div>
          <h1>Commande {o.client.name}</h1>
          <p className="market-head-meta">
            {o.order_type === 'locale' ? 'Commande locale' : 'Commande extérieure'} du {frDate(o.ordered_on)}
            {o.client_reference && <> · bon de commande n° {o.client_reference}</>} · montants en {o.amounts_mode}{' '}
            <span className={`badge badge-dot ${ORDER_TONE[o.status]}`}>{o.status_label}</span>
          </p>
        </div>
        <div className="market-head-actions">
          <button className="btn" onClick={() => setAddingExpense(true)}><Icon name="wallet" /> Ajouter une dépense</button>
        </div>
      </div>

      <div className="tabs" role="tablist">
        {([['commande', base, 'Commande'], ['depenses', `${base}/depenses`, 'Dépenses']] as const).map(([key, to, label]) => (
          <Link key={key} to={to} role="tab" aria-selected={tab === key} className={`tab${tab === key ? ' active' : ''}`}>{label}</Link>
        ))}
      </div>

      {tab === 'commande' ? (
        <>
          <OrderStepper order={o} />
          <OrderBody key={o.id} order={o} />
        </>
      ) : (
        <SubjectExpenses subject={`order:${o.id}`} title="Dépenses de la commande" onAdd={() => setAddingExpense(true)} />
      )}
      {openDoc && <DocumentWindow key={openDoc} base={`/orders/${o.id}`} type={openDoc} />}
      {addingExpense && <ExpenseFormSheet expense={null} subject={`order:${o.id}`} onClose={() => setAddingExpense(false)} />}
    </div>
  )
}

function OrderStepper({ order: o }: { order: OrderDetail }) {
  const done = {
    proforma: !!o.proforma_number, commandee: !!o.confirmed_on, livree: o.fully_delivered,
    facturee: !!o.invoice_number, payee: o.status === 'payee',
  }
  const current = STEPS.findIndex(([k]) => !done[k])
  return (
    <div className="stepper order-stepper" role="list" aria-label="Avancement de la commande">
      {STEPS.map(([k, t], i) => (
        <div key={k} role="listitem" className={`st ${done[k] ? 'done' : i === current && !o.cancelled_at ? 'current' : 'upcoming'}`}>
          <span className="n">{done[k] ? <Icon name="check" /> : i + 1}</span>
          <span className="t">{t}{k === 'livree' && !done.livree && o.deliveries.length > 0 ? ' (partielle)' : ''}</span>
        </div>
      ))}
    </div>
  )
}

function OrderBody({ order: o }: { order: OrderDetail }) {
  const toast = useToast()
  const navigate = useNavigate()
  const [, setParams] = useSearchParams()
  const write = useOrderWrite(o.id)
  const cancelled = !!o.cancelled_at
  const locked = o.lines_locked
  const [lines, setLines] = useState<OrderLine[]>(o.lines)
  const [discountType, setDiscountType] = useState<string | null>(o.discount_type)
  const [discountValue, setDiscountValue] = useState<number>(o.discount_value ?? 0)
  const [mode, setMode] = useState(o.amounts_mode)
  const [notes, setNotes] = useState(o.notes ?? '')
  const [ext, setExt] = useState<Values>(() => flattenExternal(o.external))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [dirty, setDirty] = useState(false)
  const [confirmCancel, setConfirmCancel] = useState<string | null>(null)
  const a = computeAmounts(lines, discountType, discountValue, mode, o.amounts.vat_rate)
  const touch = () => setDirty(true)
  type OrderDraft = { lines: OrderLine[]; discountType: string | null; discountValue: number; mode: typeof mode; notes: string; ext: Values }
  const draft = useDraft<OrderDraft>(`order.${o.id}`, { lines, discountType, discountValue, mode, notes, ext }, dirty)
  function restoreDraft() {
    const d = draft.found?.value
    if (!d) return
    if (!locked) setLines(d.lines)
    setDiscountType(d.discountType)
    setDiscountValue(d.discountValue)
    setMode(d.mode)
    setNotes(d.notes)
    setExt(d.ext)
    setDirty(true)
    draft.restored()
    toast('Saisie reprise. Pensez à enregistrer.')
  }

  async function run(fn: () => Promise<unknown>, message?: string) {
    try {
      await fn()
      if (message) toast(message)
      setErrors({})
      return true
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      toast(Object.values(f)[0] ?? errorMessage(err), 'error')
      return false
    }
  }

  const payload = () => ({
    ...(locked ? {} : { lines: lines.map((l) => ({ ...l, quantity: Number(l.quantity) || 0 })) }),
    ...(o.invoice_number ? {} : { discount_type: discountType, discount_value: discountType ? discountValue : null, amounts_mode: mode }),
    notes: notes || null,
    ...(o.order_type === 'exterieure' ? { external: nestExternal(ext) } : {}),
  })
  const save = async (message = 'Commande enregistrée.') => {
    const ok = await run(() => write.mutateAsync({ method: 'put', url: '', data: payload() }), message)
    if (ok) { setDirty(false); draft.clear() }
    return ok
  }
  const openDoc = (type: string) => setParams((p) => { p.set('doc', type); return p })

  return (
    <div className="step-grid">
      <div className="step-side">
        {cancelled && (
          <div className="note note-warn"><Icon name="alert" /><div>Commande annulée le {frDate(o.cancelled_at!.slice(0, 10))}{o.cancel_reason ? ` : ${o.cancel_reason}` : ''}.</div></div>
        )}
        <section className="card step-card">
          <div className="card-h">
            <h3>Commande</h3>
            {locked && <span className="badge badge-grey">{o.invoice_number ? 'Facturée' : 'Livraison commencée'} : produits figés</span>}
          </div>
          <div className="card-b">
            {draft.found && !cancelled && <DraftBanner savedAt={draft.found.savedAt} onRestore={restoreDraft} onDiscard={draft.discard}
              what="Une modification de la commande non enregistrée" />}
            <LinesEditor lines={lines} locked={locked || cancelled} errors={errors}
              onChange={(next) => { setLines(next); touch() }} />

            <div className="order-terms">
              <div className="field">
                <label>Remise</label>
                <div className="discount">
                  <div className="seg" role="radiogroup" aria-label="Type de remise">
                    {([[null, 'Aucune'], ['percent', '%'], ['amount', 'FCFA']] as const).map(([v, label]) => (
                      <button key={label} type="button" role="radio" aria-checked={discountType === v} className={discountType === v ? 'on navy' : ''}
                        disabled={!!o.invoice_number || cancelled} onClick={() => { setDiscountType(v); touch() }}>{label}</button>
                    ))}
                  </div>
                  {discountType && (
                    <span className="input-suffix discount-input">
                      <input inputMode="decimal" aria-label={discountType === 'percent' ? 'Remise en pourcentage' : 'Remise en FCFA'}
                        value={discountType === 'amount' ? num(discountValue) : String(discountValue)} disabled={!!o.invoice_number || cancelled}
                        onChange={(e) => { setDiscountValue(discountType === 'amount' ? Number(e.target.value.replace(/\D/g, '')) || 0 : Number(e.target.value.replace(',', '.')) || 0); touch() }} />
                      <span>{discountType === 'percent' ? '%' : 'FCFA'}</span>
                    </span>
                  )}
                </div>
                {errors.discount_value && <span className="field-error">{errors.discount_value}</span>}
                {discountType === 'amount' && a.discount > 0 && <span className="field-hint">Soit {String(a.discountRate).replace('.', ',')} % du sous-total.</span>}
              </div>
              <div className="field">
                <label htmlFor="o-mode">Montants</label>
                <select id="o-mode" value={mode} disabled={!!o.invoice_number || cancelled} onChange={(e) => { setMode(e.target.value as 'HTVA' | 'TTC'); touch() }}>
                  <option value="HTVA">Hors TVA (HTVA)</option><option value="TTC">TVA comprise (TTC)</option>
                </select>
              </div>
            </div>

            <div className="sum order-sum">
              <div><span>Sous-total HTVA</span><span className="mono">{fcfa(a.subtotal)}</span></div>
              {a.discount > 0 && <div><span>Remise{discountType === 'percent' ? ` (${String(discountValue).replace('.', ',')} %)` : ''}</span><span className="mono">− {num(a.discount)}</span></div>}
              {mode === 'TTC' && <div><span>TVA ({num(o.amounts.vat_rate)} %)</span><span className="mono">{num(a.vat)}</span></div>}
              <div className="tot"><span>Total {mode}</span><span className="mono">{fcfa(a.total)}</span></div>
            </div>

            <div className="field order-notes">
              <label htmlFor="o-notes">Notes</label>
              <textarea id="o-notes" rows={2} value={notes} disabled={cancelled} placeholder="Conditions particulières, délai convenu…"
                onChange={(e) => { setNotes(e.target.value); touch() }} />
            </div>
            {!cancelled && (
              <div className="step-foot">
                {dirty && <span className="small muted">Modifications non enregistrées</span>}
                <button type="button" className="btn btn-primary" disabled={write.isPending || !dirty} onClick={() => save()}><Icon name="check" /> Enregistrer la commande</button>
              </div>
            )}
          </div>
        </section>

        {o.order_type === 'exterieure' && (
          <section className="card step-card">
            <div className="card-h"><h3>Commande extérieure</h3></div>
            <div className="card-b">
              <ExternalBlocks values={ext} expenses={o.auto_expenses} errors={errors} disabled={cancelled}
                onChange={(n, v) => { setExt((x) => ({ ...x, [n]: v })); touch() }} />
            </div>
          </section>
        )}

        <section className="card step-card">
          <div className="card-h"><h3>Suite de la commande</h3></div>
          <div className="card-b flow">
            <FlowStep n={1} done={!!o.proforma_number} title={o.proforma_number ? `Facture proforma ${o.proforma_number}` : 'Facture proforma (devis)'}
              sub={o.proforma_number ? `Établie le ${frDate(o.proforma_date)} · même numérotation que les marchés publics` : 'Le devis à envoyer au client'}>
              <button type="button" className={`btn ${o.proforma_number ? '' : 'btn-navy'}`} disabled={write.isPending || cancelled || lines.length === 0}
                onClick={async () => {
                  if (dirty && !(await save('Commande enregistrée.'))) return
                  if (o.proforma_number || await run(() => write.mutateAsync({ method: 'post', url: '/proforma' }), 'Proforma établie.')) openDoc('proforma')
                }}>
                <Icon name="doc" /> {o.proforma_number ? 'Voir la proforma' : 'Générer la proforma'}
              </button>
            </FlowStep>

            <FlowStep n={2} done={!!o.confirmed_on} title="Confirmation de la commande"
              sub={o.confirmed_on ? `Confirmée le ${frDate(o.confirmed_on)}${o.client_reference ? ` · bon de commande n° ${o.client_reference}` : ''}` : 'Le client confirme (bon de commande, accord écrit)'}>
              {!cancelled && <Confirmation order={o} dirty={dirty} save={save} run={run} />}
            </FlowStep>

            <FlowStep n={3} done={o.fully_delivered} title="Livraison"
              sub={o.deliveries.length ? `${o.deliveries.length} bordereau(x) de livraison${o.fully_delivered ? '' : ' · livraison partielle'}` : 'Génère le bordereau de livraison'}>
              {null}
            </FlowStep>
            {o.confirmed_on ? (
              <div className="flow-body">
                <Deliveries
                  items={o.lines.map((l) => ({ id: l.id!, designation: l.designation + (l.brand ? ` — ${l.brand}` : ''), ordered: Number(l.quantity), delivered: l.delivered_quantity ?? 0 }))}
                  deliveries={o.deliveries} locked={!!o.invoice_number || cancelled} defaultPlace={o.external.delivery?.place ?? o.client.address}
                  onCreate={async (data) => {
                    if (dirty && !(await save())) throw new Error('Enregistrez d’abord la commande.')
                    return write.mutateAsync({ method: 'post', url: '/deliveries', data }) as Promise<OrderDetail & { delivery_id: number }>
                  }}
                  onUpdate={(id, data) => write.mutateAsync({ method: 'put', url: `/deliveries/${id}`, data })}
                  onDelete={(id) => write.mutateAsync({ method: 'delete', url: `/deliveries/${id}` })} />
              </div>
            ) : <p className="flow-body muted small">Disponible après la confirmation de la commande.</p>}

            <FlowStep n={4} done={!!o.invoice_number} title={o.invoice_number ? `Facture ${o.invoice_number}` : 'Facture'}
              sub={o.invoice_number ? `Émise le ${frDate(o.invoice_date)}` : o.deliveries.length ? (o.fully_delivered ? 'Commande livrée : la facture peut être émise' : 'Livraison partielle : la facture portera sur toute la commande') : 'Après la livraison'}>
              <button type="button" className={`btn ${o.invoice_number ? '' : 'btn-navy'}`} disabled={write.isPending || cancelled || o.deliveries.length === 0}
                onClick={async () => {
                  if (o.invoice_number || await run(() => write.mutateAsync({ method: 'post', url: '/invoice' }), 'Facture émise.')) openDoc('facture')
                }}>
                <Icon name="doc" /> {o.invoice_number ? 'Voir la facture' : 'Générer la facture'}
              </button>
            </FlowStep>
          </div>
        </section>

        {o.invoice_number && (
          <Receipts
            title="Paiements du client" receipts={o.receipts} closed={cancelled} canValidate={o.is_admin}
            defaults={() => ({ received_on: todayIso(), mode: 'Virement', reference: '', file_id: null, amount: o.settlement.remaining || null })}
            onCreate={(data) => write.mutateAsync({ method: 'post', url: '/receipts', data })}
            onValidate={(id) => write.mutateAsync({ method: 'post', url: `/receipts/${id}/validate` })}
            onUnvalidate={(id) => write.mutateAsync({ method: 'delete', url: `/receipts/${id}/validate` })}
            onDelete={(id) => write.mutateAsync({ method: 'delete', url: `/receipts/${id}` })} />
        )}
      </div>

      <div className="step-side">
        <SideCard title="Client">
          <dl className="kv kv-narrow">
            <dt>Nom</dt><dd>{o.client.name}</dd>
            {o.client.contact_name && <><dt>Contact</dt><dd>{o.client.contact_name}</dd></>}
            <dt>Téléphone</dt><dd>{o.client.phone ?? '—'}</dd>
            {o.client.email && <><dt>E-mail</dt><dd>{o.client.email}</dd></>}
            <dt>Adresse</dt><dd>{o.client.address ?? '—'}</dd>
            {o.client.type === 'entreprise' && <><dt>IFU</dt><dd>{o.client.ifu ?? '—'}</dd></>}
          </dl>
        </SideCard>
        <SideCard title="Situation">
          <div className="sum">
            <div><span>Montant de la commande</span><span className="mono">{fcfa(o.settlement.total)}</span></div>
            <div><span>Encaissé (validé)</span><span className="mono text-ok">{fcfa(o.settlement.received)}</span></div>
            {o.settlement.pending > 0 && <div><span>En attente de validation</span><span className="mono">{fcfa(o.settlement.pending)}</span></div>}
            <div className="tot"><span>Reste à percevoir</span><span className="mono">{fcfa(o.settlement.remaining)}</span></div>
          </div>
          <div className="progress progress-lg"><i style={{ width: `${o.settlement.total ? Math.min(100, (o.settlement.received / o.settlement.total) * 100) : 0}%` }} /></div>
        </SideCard>
        {o.margin && (
          <SideCard title="Marge de la commande">
            <div className="sum">
              <div><span>Encaissements</span><span className="mono">{fcfa(o.margin.receipts)}</span></div>
              <div><span>Dépenses (achats, transport…)</span><span className="mono">− {num(o.margin.expenses)}</span></div>
              <div className="tot"><span>Marge actuelle</span><span className={`mono ${o.margin.margin >= 0 ? 'text-ok' : 'text-bad'}`}>{fcfa(o.margin.margin)}</span></div>
            </div>
          </SideCard>
        )}
        <section className="card step-card">
          <div className="card-b close-box">
            {cancelled ? (
              <button type="button" className="btn" disabled={write.isPending} onClick={() => run(() => write.mutateAsync({ method: 'delete', url: '/cancel' }), 'Commande rouverte.')}>Rouvrir la commande</button>
            ) : confirmCancel !== null ? (
              <>
                <div className="field">
                  <label htmlFor="o-cancel">Motif de l'annulation</label>
                  <input id="o-cancel" value={confirmCancel} onChange={(e) => setConfirmCancel(e.target.value)} placeholder="Facultatif" autoFocus />
                </div>
                <div className="row-gap">
                  <button type="button" className="btn btn-ghost" onClick={() => setConfirmCancel(null)}>Retour</button>
                  <button type="button" className="btn btn-danger" disabled={write.isPending}
                    onClick={async () => { if (await run(() => write.mutateAsync({ method: 'post', url: '/cancel', data: { reason: confirmCancel || null } }), 'Commande annulée.')) setConfirmCancel(null) }}>
                    Annuler la commande
                  </button>
                </div>
              </>
            ) : (
              <button type="button" className="btn btn-ghost" onClick={() => setConfirmCancel('')} disabled={o.status === 'payee'}>Annuler la commande</button>
            )}
            {o.can_delete && (cancelled || o.status === 'brouillon') && (
              <button type="button" className="btn btn-ghost text-bad" disabled={write.isPending}
                onClick={async () => { if (await run(() => write.mutateAsync({ method: 'delete', url: '' }), 'Commande supprimée.')) navigate('/prives') }}>
                <Icon name="trash" /> Supprimer la commande
              </button>
            )}
          </div>
        </section>
      </div>
    </div>
  )
}

function FlowStep({ n, done, title, sub, children }: { n: number; done: boolean; title: string; sub: string; children: React.ReactNode }) {
  return (
    <div className={`flow-step${done ? ' done' : ''}`}>
      <span className="flow-n">{done ? <Icon name="check" /> : n}</span>
      <div className="grow"><b>{title}</b><span className="small muted">{sub}</span></div>
      {children && <div className="flow-act">{children}</div>}
    </div>
  )
}

/** Confirmation : date, n° de bon de commande, bon joint ; annulable tant qu'aucune livraison n'est faite. */
function Confirmation({ order: o, dirty, save, run }: {
  order: OrderDetail
  dirty: boolean
  save: () => Promise<boolean>
  run: (fn: () => Promise<unknown>, message?: string) => Promise<boolean>
}) {
  const write = useOrderWrite(o.id)
  const [open, setOpen] = useState(false)
  const [values, setValues] = useState<Values>({})

  if (o.confirmed_on) {
    return o.deliveries.length === 0
      ? <button type="button" className="btn btn-ghost btn-sm" disabled={write.isPending} onClick={() => run(() => write.mutateAsync({ method: 'delete', url: '/confirm' }), 'Confirmation retirée.')}>Annuler la confirmation</button>
      : null
  }
  if (!open) {
    return (
      <button type="button" className="btn btn-navy" disabled={o.lines.length === 0 && !dirty}
        onClick={() => { setValues({ confirmed_on: todayIso(), client_reference: o.client_reference ?? '', confirmation_file_id: o.confirmation_file_id }); setOpen(true) }}>
        <Icon name="check" /> Confirmer
      </button>
    )
  }
  return (
    <div className="inline-create flow-form">
      <FormFields
        fields={[
          { name: 'confirmed_on', label: 'Date de confirmation', type: 'date', required: true },
          { name: 'client_reference', label: 'N° du bon de commande', placeholder: 'Facultatif' },
          { name: 'confirmation_file_id', label: 'Bon de commande ou accord du client', type: 'file', fileRelation: 'confirmation_file', wide: true },
        ]}
        values={values} errors={{}} item={o as never} onChange={(n, v) => setValues((x) => ({ ...x, [n]: v }))} />
      <div className="inline-create-actions">
        <button className="btn btn-ghost" onClick={() => setOpen(false)}>Annuler</button>
        <button className="btn btn-primary" disabled={write.isPending} onClick={async () => {
          if (dirty && !(await save())) return
          if (await run(() => write.mutateAsync({ method: 'post', url: '/confirm', data: values }), 'Commande confirmée.')) setOpen(false)
        }}><Icon name="check" /> Confirmer la commande</button>
      </div>
    </div>
  )
}

/** Lignes de produits : choisies dans le catalogue (marque, conditionnement et prix repris) ou saisies librement. */
function LinesEditor({ lines, locked, errors, onChange }: {
  lines: OrderLine[]
  locked: boolean
  errors: Record<string, string>
  onChange: (lines: OrderLine[]) => void
}) {
  const products = useOptions<{ id: number; designation: string; brand: string | null; packaging: string | null; unit: string | null; reference_price: number | null }>('/products')
  const [pick, setPick] = useState('')
  // Un nouveau produit reprend le délai de la ligne précédente.
  const lastDelay = lines[lines.length - 1]?.delivery_time ?? null
  const update = (i: number, patch: Partial<OrderLine>) => onChange(lines.map((l, k) => (k === i ? { ...l, ...patch } : l)))

  function addProduct(id: string) {
    const p = products.data?.find((x) => String(x.id) === id)
    if (!p) return
    onChange([...lines, { product_id: p.id, designation: p.designation, brand: p.brand, unit: p.packaging || p.unit, delivery_time: lastDelay, quantity: 1, unit_price: p.reference_price ?? 0 }])
    setPick('')
  }

  return (
    <>
      {lines.length === 0 ? (
        <p className="muted small">Aucun produit : ajoutez-les depuis le catalogue ou en ligne libre.</p>
      ) : (
        <div className="olines">
          {lines.map((l, i) => (
            <div key={l.id ?? `n${i}`} className="oline">
              <label className="oline-name"><span>Produit</span>
                <input value={l.designation} disabled={locked} aria-invalid={errors[`lines.${i}.designation`] ? true : undefined}
                  onChange={(e) => update(i, { designation: e.target.value })} /></label>
              <label><span>Marque</span><input value={l.brand ?? ''} disabled={locked} placeholder="—" onChange={(e) => update(i, { brand: e.target.value || null })} /></label>
              <label><span>Conditionnement</span><input value={l.unit ?? ''} disabled={locked} onChange={(e) => update(i, { unit: e.target.value || null })} /></label>
              <label><span>Délai</span><input value={l.delivery_time ?? ''} disabled={locked} placeholder={locked ? '—' : '15 jours'} onChange={(e) => update(i, { delivery_time: e.target.value || null })} /></label>
              <label><span>Qté</span><input inputMode="decimal" className="r" value={l.quantity} disabled={locked}
                aria-invalid={errors[`lines.${i}.quantity`] ? true : undefined} onChange={(e) => update(i, { quantity: e.target.value.replace(',', '.') })} /></label>
              <label><span>Prix unit. HT</span><input inputMode="numeric" className="r" value={num(l.unit_price)} disabled={locked}
                onChange={(e) => update(i, { unit_price: Number(e.target.value.replace(/\D/g, '')) || 0 })} /></label>
              <b className="mono oline-total">{num(Math.round((Number(l.quantity) || 0) * l.unit_price))}</b>
              {!locked && <button type="button" className="iconbtn oline-del" aria-label={`Retirer ${l.designation}`} onClick={() => onChange(lines.filter((_, k) => k !== i))}><Icon name="trash" /></button>}
              {l.delivered_quantity ? <span className="tiny muted oline-deliv">Livré : {num(l.delivered_quantity)}</span> : null}
            </div>
          ))}
        </div>
      )}
      {errors.lines && <div className="alert alert-error" role="alert">{errors.lines}</div>}
      {!locked && (
        <div className="oline-add">
          <select value={pick} aria-label="Ajouter un produit du catalogue" onChange={(e) => addProduct(e.target.value)}>
            <option value="">+ Ajouter un produit du catalogue…</option>
            {products.data?.map((p) => <option key={p.id} value={p.id}>{p.designation}{p.brand ? ` — ${p.brand}` : ''}{p.packaging ? ` (${p.packaging})` : ''}</option>)}
          </select>
          <button type="button" className="btn btn-sm" onClick={() => onChange([...lines, { product_id: null, designation: '', brand: null, unit: null, delivery_time: lastDelay, quantity: 1, unit_price: 0 }])}>
            <Icon name="plus" /> Ligne libre
          </button>
          <Link to="/catalogue" className="tiny">Gérer le catalogue</Link>
        </div>
      )}
    </>
  )
}
