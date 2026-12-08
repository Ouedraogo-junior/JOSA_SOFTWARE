import { useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors, type StoredFile } from '../../../shared/api/resources'
import { fcfa, frDate } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'

export interface ReceiptRecord {
  id: number
  kind: 'paiement' | 'retenue'
  amount: number
  mode: string
  reference: string | null
  file: StoredFile | null
  received_on: string
  validated_at: string | null
  validated_by: string | null
}

const MODES = ['Virement', 'Chèque', 'Espèces', 'Mobile money']

/**
 * Encaissements (marchés publics, étape 11, et commandes privées) : saisie en place,
 * validation par l'administrateur, annulation de la validation, suppression d'un encaissement non validé.
 */
export function Receipts({ receipts, closed, canValidate, withKinds, defaults, onCreate, onValidate, onUnvalidate, onDelete, title = 'Encaissements' }: {
  receipts: ReceiptRecord[]
  /** Plus de saisie (marché clôturé, commande annulée…). */
  closed: boolean
  canValidate: boolean
  /** Propose « Restitution de la retenue de garantie ». */
  withKinds?: boolean
  defaults: () => Values
  onCreate: (data: Values) => Promise<unknown>
  onValidate: (id: number) => Promise<unknown>
  onUnvalidate: (id: number) => Promise<unknown>
  onDelete: (id: number) => Promise<unknown>
  title?: string
}) {
  const toast = useToast()
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)
  const [values, setValues] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})

  const fields: FieldDef[] = [
    ...(withKinds ? [{ name: 'kind', label: 'Nature', type: 'select' as const, options: [
      { value: 'paiement', label: "Paiement de l'autorité" }, { value: 'retenue', label: 'Restitution de la retenue de garantie' },
    ] }] : []),
    { name: 'received_on', label: 'Date', type: 'date', required: true },
    { name: 'amount', label: 'Montant (FCFA)', type: 'money', required: true },
    { name: 'mode', label: 'Mode', type: 'select', options: MODES.map((x) => ({ value: x, label: x })) },
    { name: 'reference', label: 'Référence', placeholder: 'N° de virement, de chèque…' },
    { name: 'file_id', label: 'Avis de crédit ou copie du chèque', type: 'file' },
  ]

  async function run(fn: () => Promise<unknown>, message: string) {
    setBusy(true)
    try {
      await fn()
      toast(message)
      return true
    } catch (err) {
      const f = fieldErrors(err)
      if (Object.keys(f).length) setErrors(f)
      else toast(errorMessage(err), 'error')
      return false
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="card step-card">
      <div className="card-h">
        <h3>{title}</h3>
        {!closed && !open && (
          <button type="button" className="btn btn-sm" onClick={() => { setValues(defaults()); setErrors({}); setOpen(true) }}>
            <Icon name="plus" /> Enregistrer un encaissement
          </button>
        )}
      </div>
      {open && (
        <div className="card-b">
          <div className="inline-create">
            <FormFields fields={fields} values={values} errors={errors}
              onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
            <div className="note note-info step-note"><Icon name="info" /><div>L'encaissement n'est comptabilisé qu'après validation de l'administrateur.</div></div>
            <div className="step-foot">
              <button type="button" className="btn btn-ghost" onClick={() => setOpen(false)}>Annuler</button>
              <button type="button" className="btn btn-primary" disabled={busy}
                onClick={async () => { if (await run(() => onCreate(values), 'Encaissement enregistré, en attente de validation.')) setOpen(false) }}>Enregistrer</button>
            </div>
          </div>
        </div>
      )}
      {receipts.length === 0 ? (
        <p className="card-b muted small">Aucun encaissement enregistré.</p>
      ) : (
        <div className="receipts">
          {receipts.map((r) => (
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
                {!closed && r.validated_at && canValidate && (
                  <button type="button" className="btn btn-sm btn-ghost" disabled={busy} onClick={() => run(() => onUnvalidate(r.id), 'Validation annulée.')}>Annuler la validation</button>
                )}
                {!closed && !r.validated_at && (
                  <>
                    {canValidate && <button type="button" className="btn btn-sm btn-ok" disabled={busy} onClick={() => run(() => onValidate(r.id), 'Encaissement validé.')}><Icon name="check" /> Valider</button>}
                    <button type="button" className="btn btn-sm btn-ghost" disabled={busy} onClick={() => run(() => onDelete(r.id), 'Encaissement supprimé.')} aria-label="Supprimer"><Icon name="trash" /></button>
                  </>
                )}
              </div>
            </div>
          ))}
        </div>
      )}
    </section>
  )
}
