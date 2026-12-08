import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors, type StoredFile } from '../../../shared/api/resources'
import { frDate, num, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { docSearch } from '../../documents/api'

export interface DeliveryItem {
  id: number
  designation: string
  ordered: number
  delivered: number
}

export interface DeliveryRecord {
  id: number
  number: string
  delivered_on: string
  receiver: string | null
  signed_file_id: number | null
  signed_file: StoredFile | null
  lines: { item_id: number; quantity: number }[]
}

/**
 * Livraisons (marchés publics, étape 10, et commandes privées) : commandé / livré / reste,
 * bordereaux numérotés avec copie signée, nouvelle livraison saisie en place.
 */
export function Deliveries({ items, deliveries, locked, defaultPlace, onCreate, onUpdate, onDelete }: {
  items: DeliveryItem[]
  deliveries: DeliveryRecord[]
  /** Plus de nouvelle livraison ni d'annulation (étape terminée, commande facturée). */
  locked: boolean
  defaultPlace?: string | null
  onCreate: (data: Record<string, unknown>) => Promise<{ delivery_id: number; deliveries: DeliveryRecord[] }>
  onUpdate: (id: number, data: Record<string, unknown>) => Promise<unknown>
  onDelete: (id: number) => Promise<unknown>
}) {
  const left = (i: DeliveryItem) => Math.max(0, Math.round((i.ordered - i.delivered) * 1000) / 1000)
  const allDelivered = items.length > 0 && items.every((i) => left(i) === 0)

  return (
    <>
      <div className="deliv">
        <div className="deliv-row deliv-head" aria-hidden><span>Désignation</span><span>Commandé</span><span>Livré</span><span>Reste</span></div>
        {items.map((i) => (
          <div key={i.id} className="deliv-row">
            <span className="deliv-name">{i.designation}</span>
            <span className="mono"><small>Commandé </small>{num(i.ordered)}</span>
            <span className="mono"><small>Livré </small>{num(i.delivered)}</span>
            <span className="mono">{left(i) > 0 ? <b className="text-accent"><small>Reste </small>{num(left(i))}</b> : <Icon name="check" className="icon icon-sm text-ok" />}</span>
          </div>
        ))}
      </div>
      <div className="files">
        {deliveries.map((d) => <DeliveryRow key={d.id} delivery={d} locked={locked} onUpdate={onUpdate} onDelete={onDelete} />)}
      </div>
      {!locked && (allDelivered
        ? <span className="badge badge-dot badge-green">Tout est livré</span>
        : <NewDelivery items={items.filter((i) => left(i) > 0)} left={left} defaultPlace={defaultPlace} onCreate={onCreate} />)}
    </>
  )
}

function DeliveryRow({ delivery: d, locked, onUpdate, onDelete }: {
  delivery: DeliveryRecord
  locked: boolean
  onUpdate: (id: number, data: Record<string, unknown>) => Promise<unknown>
  onDelete: (id: number) => Promise<unknown>
}) {
  const toast = useToast()
  const [busy, setBusy] = useState(false)
  const count = d.lines.reduce((s, l) => s + l.quantity, 0)

  async function act(fn: () => Promise<unknown>, message: string) {
    setBusy(true)
    try {
      await fn()
      toast(message)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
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
            onChange={(_, v) => act(() => onUpdate(d.id, { signed_file_id: v }), v ? 'Bordereau signé joint.' : 'Bordereau signé retiré.')} />
        </div>
      </div>
      <div className="deliv-actions">
        <Link className="btn btn-sm" to={{ search: docSearch('livraison', { delivery: d.id }) }}><Icon name="eye" /> Bordereau</Link>
        {!locked && <button type="button" className="btn btn-sm btn-ghost" disabled={busy} onClick={() => act(() => onDelete(d.id), `Livraison ${d.number} annulée.`)}>Annuler</button>}
      </div>
    </div>
  )
}

/** « Nouvelle livraison et bordereau » : quantités proposées = reste à livrer ; formulaire en place, pas de fenêtre. */
function NewDelivery({ items, left, defaultPlace, onCreate }: {
  items: DeliveryItem[]
  left: (i: DeliveryItem) => number
  defaultPlace?: string | null
  onCreate: (data: Record<string, unknown>) => Promise<{ delivery_id: number; deliveries: DeliveryRecord[] }>
}) {
  const toast = useToast()
  const [, setParams] = useSearchParams()
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [head, setHead] = useState<Values>({})
  const [qty, setQty] = useState<Record<number, string>>({})
  const [errors, setErrors] = useState<Record<string, string>>({})

  function start() {
    setHead({ delivered_on: todayIso(), place: defaultPlace ?? '', receiver: '' })
    setQty(Object.fromEntries(items.map((i) => [i.id, String(left(i))])))
    setErrors({})
    setOpen(true)
  }

  async function submit() {
    setBusy(true)
    try {
      const res = await onCreate({ ...head, lines: items.map((i) => ({ item_id: i.id, quantity: Number(qty[i.id]) || 0 })) })
      const d = res.deliveries.find((x) => x.id === res.delivery_id)
      toast(`Bordereau ${d?.number ?? ''} généré.`)
      setOpen(false)
      setParams((p) => { p.set('doc', 'livraison'); p.set('delivery', String(res.delivery_id)); return p })
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(Object.keys(f).length ? f : { lines: errorMessage(err) })
    } finally {
      setBusy(false)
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
        {items.map((i) => (
          <div key={i.id} className="deliv-row">
            <span className="deliv-name">{i.designation}</span>
            <span className="mono"><small>Reste </small>{num(left(i))}</span>
            <label><span className="sr-only">Quantité livrée — {i.designation}</span>
              <input inputMode="decimal" value={qty[i.id] ?? ''} onChange={(e) => setQty((x) => ({ ...x, [i.id]: e.target.value.replace(',', '.') }))} /></label>
          </div>
        ))}
      </div>
      {lineError.length > 0 && <div className="alert alert-error" role="alert">{lineError.join(' ')}</div>}
      <div className="step-foot">
        <button type="button" className="btn btn-ghost" onClick={() => setOpen(false)}>Annuler</button>
        <button type="button" className="btn btn-primary" disabled={busy} onClick={submit}>Générer le bordereau de livraison</button>
      </div>
    </div>
  )
}
