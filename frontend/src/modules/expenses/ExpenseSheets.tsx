import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { errorMessage } from '../../shared/api/client'
import { fieldErrors, useRemove, useSave } from '../../shared/api/resources'
import { fcfa, frDate, todayIso as today } from '../../shared/lib/format'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { Sheet } from '../../shared/ui/Sheet'
import { useToast } from '../../shared/ui/Toast'
import { PAYMENT_METHODS, STATUS, paymentLabel, useExpenseAction, useExpenseSubjects, type Expense } from './api'

/**
 * Demande de dépense (création) ou détail d'une dépense existante.
 * La maquette : marché concerné, objet, catégorie, montant, bénéficiaire, justificatif.
 */
export function ExpenseFormSheet({ expense, subject, onClose }: {
  expense: Expense | null
  /** Marché pré-choisi (bouton « Ajouter une dépense » d'un marché) : « type:id ». */
  subject?: string
  onClose: () => void
}) {
  const toast = useToast()
  const qc = useQueryClient()
  const save = useSave<Expense>('/expenses')
  const remove = useRemove('/expenses')
  const subjects = useExpenseSubjects()
  const readOnly = expense ? !expense.can_edit : false

  const [values, setValues] = useState<Values>(() => expense
    ? {
        ...expense,
        subject: expense.subject_type ? `${expense.subject_type}:${expense.subject_id}` : '',
      }
    : { spent_on: today(), subject: subject ?? '' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)

  const fields: FieldDef[] = [
    {
      name: 'subject', label: 'Marché concerné', type: 'select', wide: true,
      emptyLabel: 'Frais généraux (aucun marché)',
      options: (subjects.data ?? []).map((s) => ({ value: `${s.type}:${s.id}`, label: s.label })),
      hint: subjects.data?.length ? undefined : 'Les marchés seront proposés ici dès leur ajout.',
    },
    { name: 'label', label: 'Objet', required: true, wide: true, placeholder: 'Ex. Transport des marchandises' },
    {
      name: 'expense_category_id', label: 'Catégorie', type: 'select', required: true,
      optionsFrom: { endpoint: '/expense-categories', label: (r) => String(r.name) },
    },
    { name: 'amount', label: 'Montant', type: 'money', required: true },
    { name: 'beneficiary', label: 'Bénéficiaire', placeholder: 'Ex. Transports Wend-Yam' },
    { name: 'spent_on', label: 'Date', type: 'date', required: true },
    { name: 'file_id', label: 'Justificatif', type: 'file', fileRelation: 'file', wide: true,
      hint: 'Devis, facture ou reçu (photo acceptée).' },
  ]

  const onChange = (name: string, value: unknown) => {
    setValues((v) => ({ ...v, [name]: value }))
    setErrors((e) => ({ ...e, [name]: '', ...(name === 'subject' ? { subject_type: '', subject_id: '' } : {}) }))
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    const [subject_type, subject_id] = String(values.subject || '').split(':')
    const payload = {
      expense_category_id: values.expense_category_id, label: values.label, beneficiary: values.beneficiary || null,
      amount: values.amount, spent_on: values.spent_on, file_id: values.file_id ?? null,
      subject_type: subject_type || null, subject_id: subject_id ? Number(subject_id) : null,
    }
    try {
      await save.mutateAsync({ id: expense?.id, values: payload })
      qc.invalidateQueries({ queryKey: ['/alerts'] })
      toast(expense
        ? expense.status === 'rejected' ? 'Demande corrigée et renvoyée à l’administrateur.' : 'Dépense mise à jour.'
        : 'Demande envoyée à l’administrateur.')
      onClose()
    } catch (err) {
      const f = fieldErrors(err)
      if (f.subject_type || f.subject_id) f.subject = f.subject_type || f.subject_id
      setErrors(f)
      setError(Object.keys(f).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    }
  }

  async function doDelete() {
    if (!expense) return
    try {
      await remove.mutateAsync(expense.id)
      qc.invalidateQueries({ queryKey: ['/alerts'] })
      toast('Demande supprimée.')
      onClose()
    } catch (err) {
      setConfirmDelete(false)
      setError(errorMessage(err))
    }
  }

  const title = !expense ? 'Nouvelle demande de dépense' : readOnly ? 'Détail de la dépense' : 'Modifier la dépense'

  return (
    <Sheet title={title} onClose={onClose}
      footer={readOnly ? (
        <button className="btn btn-block" onClick={onClose}>Fermer</button>
      ) : (
        <div className="form-actions">
          {expense?.can_delete && (confirmDelete ? (
            <span className="confirm">
              <span>Confirmer ?</span>
              <button type="button" className="btn btn-danger" onClick={doDelete} disabled={remove.isPending}>Supprimer</button>
              <button type="button" className="btn btn-ghost" onClick={() => setConfirmDelete(false)}>Annuler</button>
            </span>
          ) : (
            <button type="button" className="btn btn-ghost btn-danger-text" onClick={() => setConfirmDelete(true)}>
              <Icon name="trash" /> Supprimer
            </button>
          ))}
          <button type="submit" form="expense-form" className="btn btn-primary" disabled={save.isPending}>
            {save.isPending ? 'Envoi…' : !expense ? 'Soumettre la demande' : expense.status === 'rejected' ? 'Corriger et renvoyer' : 'Enregistrer'}
          </button>
        </div>
      )}>
      {expense && <ExpenseHistory expense={expense} />}
      <form id="expense-form" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        <fieldset disabled={readOnly} className="plain">
          <FormFields fields={fields} values={values} errors={errors} onChange={onChange} item={expense as never} />
        </fieldset>
      </form>
      {!expense && (
        <div className="note note-info expense-note">
          <Icon name="lock" />
          <div>La demande sera transmise à l'administrateur. Aucun décaissement avant son approbation.</div>
        </div>
      )}
    </Sheet>
  )
}

/** Suivi de la dépense : demandée, validée ou rejetée, payée. */
function ExpenseHistory({ expense: e }: { expense: Expense }) {
  return (
    <div className="expense-history">
      <div className="expense-history-head">
        <span className={`badge badge-dot ${STATUS[e.status].tone}`}>{STATUS[e.status].label}</span>
        <b className="mono">{fcfa(e.amount)}</b>
      </div>
      <ol className="timeline">
        <li className="done">
          <b>{e.is_auto ? 'Créée automatiquement' : 'Demandée'}</b>
          <span>{e.requester?.name ?? '—'} · {frDate(e.created_at)}</span>
        </li>
        {e.status === 'rejected' ? (
          <li className="bad">
            <b>Rejetée</b>
            <span>{e.validator?.name} · {frDate(e.validated_at)}</span>
            {e.rejection_reason && <q>{e.rejection_reason}</q>}
          </li>
        ) : (
          <li className={e.validated_at ? 'done' : ''}>
            <b>{e.validated_at ? 'Approuvée' : 'Validation de l’administrateur'}</b>
            <span>{e.validated_at ? `${e.validator?.name} · ${frDate(e.validated_at)}` : 'En attente'}</span>
          </li>
        )}
        {e.status !== 'rejected' && (
          <li className={e.status === 'paid' ? 'done' : ''}>
            <b>{e.status === 'paid' ? 'Payée' : 'Décaissement'}</b>
            <span>
              {e.status === 'paid'
                ? `${paymentLabel(e.payment_method)}${e.payment_reference ? ` (${e.payment_reference})` : ''} · ${frDate(e.paid_on)}`
                : 'Après approbation'}
            </span>
            {e.payment_file && (
              <a href={e.payment_file.url} target="_blank" rel="noopener" className="small">
                <Icon name="paperclip" className="icon icon-sm" /> Preuve de paiement
              </a>
            )}
          </li>
        )}
      </ol>
      {e.status === 'rejected' && e.can_edit && (
        <p className="muted small">Corrigez la demande puis renvoyez-la : elle repassera en attente de validation.</p>
      )}
    </div>
  )
}

/** Rejet avec motif (maquette : « Rejeter la dépense »). */
export function RejectSheet({ expense, onClose }: { expense: Expense; onClose: () => void }) {
  const toast = useToast()
  const action = useExpenseAction()
  const [reason, setReason] = useState('')
  const [error, setError] = useState<string | null>(null)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    try {
      await action.mutateAsync({ id: expense.id, action: 'reject', values: { reason } })
      toast('Dépense rejetée : le demandeur voit le motif.')
      onClose()
    } catch (err) {
      setError(errorMessage(err))
    }
  }

  return (
    <Sheet title="Rejeter la dépense" onClose={onClose}
      footer={(
        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={onClose}>Annuler</button>
          <button type="submit" form="reject-form" className="btn btn-danger" disabled={action.isPending}>Rejeter</button>
        </div>
      )}>
      <p className="sheet-lead">{expense.label} — <b>{fcfa(expense.amount)}</b></p>
      <form id="reject-form" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        <FormFields fields={[{ name: 'reason', label: 'Motif du rejet', type: 'textarea', required: true, wide: true,
          placeholder: 'Ex. Montant supérieur au devis validé. Merci de joindre un nouveau devis.' }]}
          values={{ reason }} errors={{}} onChange={(_, v) => { setReason(String(v ?? '')); setError(null) }} />
      </form>
    </Sheet>
  )
}

/** Décaissement d'une dépense approuvée, avec la preuve de paiement. */
export function PaySheet({ expense, onClose }: { expense: Expense; onClose: () => void }) {
  const toast = useToast()
  const action = useExpenseAction()
  const [values, setValues] = useState<Values>({ paid_on: today(), payment_method: 'especes' })
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)

  const fields: FieldDef[] = [
    { name: 'paid_on', label: 'Date', type: 'date', required: true },
    { name: 'payment_method', label: 'Mode de paiement', type: 'select', required: true, options: PAYMENT_METHODS },
    { name: 'payment_reference', label: 'Référence', placeholder: 'N° de chèque, de virement…', wide: true },
    { name: 'payment_file_id', label: 'Preuve de paiement', type: 'file', wide: true },
  ]

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      await action.mutateAsync({ id: expense.id, action: 'pay', values })
      toast('Dépense marquée payée.')
      onClose()
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      setError(Object.keys(f).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    }
  }

  return (
    <Sheet title="Décaissement" onClose={onClose}
      footer={(
        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={onClose}>Annuler</button>
          <button type="submit" form="pay-form" className="btn btn-primary" disabled={action.isPending}>Confirmer le paiement</button>
        </div>
      )}>
      <p className="sheet-lead">{expense.label} — <b>{fcfa(expense.amount)}</b>{expense.beneficiary ? ` · ${expense.beneficiary}` : ''}</p>
      <form id="pay-form" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        <FormFields fields={fields} values={values} errors={errors}
          onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      </form>
    </Sheet>
  )
}
