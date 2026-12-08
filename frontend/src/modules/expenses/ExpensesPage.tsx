import { useEffect, useState } from 'react'
import { NavLink, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../shared/api/client'
import { useList } from '../../shared/api/resources'
import { fcfa, frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { ListToolbar } from '../../shared/ui/ListToolbar'
import { periodRange } from '../../shared/lib/periods'
import { useToast } from '../../shared/ui/Toast'
import { useSession } from '../core/auth/session'
import { STATUS, useExpenseAction, useExpenseSummary, type Expense, type ExpenseStatus } from './api'
import { ExpenseFormSheet, PaySheet, RejectSheet } from './ExpenseSheets'
import './expenses.css'

const FILTERS: { key: string; label: string; status?: ExpenseStatus; mine?: boolean }[] = [
  { key: 'toutes', label: 'Toutes' },
  { key: 'attente', label: 'En attente', status: 'pending' },
  { key: 'approuvees', label: 'Approuvée', status: 'approved' },
  { key: 'payees', label: 'Payée', status: 'paid' },
  { key: 'rejetees', label: 'Rejetée', status: 'rejected' },
  { key: 'miennes', label: 'Mes demandes', mine: true },
]

type Opened = { kind: 'form'; expense: Expense | null } | { kind: 'reject' | 'pay'; expense: Expense } | null

/**
 * Page Dépenses de la maquette : « Toutes les dépenses » et « À valider ».
 * Aucune sortie d'argent sans l'accord de l'administrateur.
 */
export function ExpensesPage({ validation = false }: { validation?: boolean }) {
  const { structure } = useSession()
  const isAdmin = structure?.role === 'admin'
  const [params, setParams] = useSearchParams()
  const filter = FILTERS.find((f) => f.key === params.get('filtre')) ?? FILTERS[0]
  const [q, setQ] = useState('')
  const [search, setSearch] = useState('')
  const [opened, setOpened] = useState<Opened>(params.get('nouvelle') ? { kind: 'form', expense: null } : null)

  useEffect(() => {
    const t = setTimeout(() => setSearch(q.trim()), 300)
    return () => clearTimeout(t)
  }, [q])

  const summary = useExpenseSummary()
  const period = periodRange(params.get('periode'))
  const list = useList<Expense>('/expenses', {
    per_page: 200,
    from: period.from,
    to: period.to,
    q: search || undefined,
    status: validation ? 'pending' : filter.status,
    mine: !validation && filter.mine ? 1 : undefined,
  })
  const items = list.data?.data ?? []
  const s = summary.data
  const pending = s?.statuses.pending

  const closeSheet = () => {
    setOpened(null)
    if (params.get('nouvelle')) {
      params.delete('nouvelle')
      setParams(params, { replace: true })
    }
  }

  return (
    <div className="expenses">
      <div className="resource-head">
        <div>
          <h1>Dépenses</h1>
          <p className="muted">Aucune sortie d'argent sans l'accord de l'administrateur</p>
        </div>
        <button className="btn btn-primary resource-add" onClick={() => setOpened({ kind: 'form', expense: null })}>
          <Icon name="plus" /> <span>Nouvelle dépense</span>
        </button>
      </div>

      <div className="tabs" role="tablist">
        <NavLink to="/depenses" end className="tab" role="tab">
          Toutes les dépenses<span className="tab-count">{s?.total_count ?? '…'}</span>
        </NavLink>
        <NavLink to="/depenses/validation" className="tab" role="tab">
          À valider<span className="tab-count">{pending?.count ?? '…'}</span>
        </NavLink>
      </div>

      {validation && !isAdmin && (
        <div className="note note-warn expenses-block">
          <Icon name="lock" />
          <div>Vous voyez les demandes en attente. Seul l'administrateur peut les approuver ou les rejeter.</div>
        </div>
      )}

      {!validation && (
        <>
          <div className="kpis">
            <div className="card kpi">
              <span className="kpi-ic tone-amber"><Icon name="clock" /></span>
              <div>
                <div className="kpi-lab">En attente de validation</div>
                <b>{pending?.count ?? '…'}</b>
                <span>{fcfa(pending?.amount ?? 0)}</span>
              </div>
            </div>
            <div className="card kpi">
              <span className="kpi-ic tone-blue"><Icon name="wallet" /></span>
              <div>
                <div className="kpi-lab">Dépenses des 30 derniers jours</div>
                <b className="kpi-money">{fcfa(s?.last_30_days ?? 0)}</b>
                <span>hors dépenses rejetées</span>
              </div>
            </div>
            <div className="card kpi">
              <span className="kpi-ic tone-green"><Icon name="folder" /></span>
              <div>
                <div className="kpi-lab">Rattachées à un marché</div>
                <b>{s ? `${s.linked_percent} %` : '…'}</b>
                <span>le reste en frais généraux</span>
              </div>
            </div>
          </div>

          <div className="chips" role="group" aria-label="Filtrer par état">
            {FILTERS.map((f) => (
              <button key={f.key} className="chip" aria-pressed={filter.key === f.key}
                onClick={() => {
                  const next = new URLSearchParams(params)
                  if (f.key === 'toutes') next.delete('filtre')
                  else next.set('filtre', f.key)
                  setParams(next, { replace: true })
                }}>
                {f.label}
              </button>
            ))}
          </div>
        </>
      )}

      <ListToolbar q={q} onSearch={setQ} placeholder="Rechercher un objet, un bénéficiaire…" periodHint="date de la dépense"
        empty={items.length === 0}
        spec={() => ({
          title: validation ? 'Dépenses à valider' : 'Dépenses',
          organisation: structure?.acronym ?? structure?.name,
          subtitle: [!validation && filter.key !== 'toutes' && filter.label, period.label && `Période : ${period.label.toLowerCase()}`, search && `Recherche : ${search}`].filter(Boolean).join(' · '),
          rows: items,
          columns: [
            { label: 'Date', value: (e) => e.spent_on, type: 'date' },
            { label: 'Marché ou commande', value: (e) => e.subject_label ?? 'Frais généraux', width: 40 },
            { label: 'Objet', value: (e) => e.label, width: 45 },
            { label: 'Bénéficiaire', value: (e) => e.beneficiary, width: 26 },
            { label: 'Catégorie', value: (e) => e.category.name, width: 22 },
            { label: 'Montant (FCFA)', value: (e) => e.amount, type: 'money' },
            { label: 'Statut', value: (e) => STATUS[e.status].label, width: 14 },
            { label: 'Demandée par', value: (e) => e.requester?.name, width: 20 },
            { label: 'Payée le', value: (e) => e.paid_on, type: 'date' },
          ],
        })} />

      {list.isError && <div className="alert alert-error">{errorMessage(list.error)}</div>}

      {list.isLoading ? (
        <div className="resource-loading"><div className="spinner" /></div>
      ) : items.length === 0 ? (
        <div className="empty card">
          <p>{search ? `Aucun résultat pour « ${search} ».` : validation ? 'Aucune demande en attente.' : 'Aucune dépense.'}</p>
        </div>
      ) : (
        <>
          {/* Téléphone : cartes avec les actions de l'administrateur */}
          <ul className="cards expense-cards">
            {items.map((e) => (
              <li key={e.id} className="card expense-card">
                <button className="expense-card-main" onClick={() => setOpened({ kind: 'form', expense: e })}>
                  <span className="row-main">
                    <b>{e.label}</b>
                    <span className="muted small">{frDate(e.spent_on)} · {e.category.name}</span>
                    <span className="muted small">{e.subject_label ?? 'Frais généraux'}{e.beneficiary ? ` · ${e.beneficiary}` : ''}</span>
                  </span>
                  <span className="row-aside">
                    <b className="mono">{fcfa(e.amount)}</b>
                    <StatusBadge expense={e} />
                  </span>
                </button>
                <Actions expense={e} isAdmin={isAdmin} open={setOpened} />
              </li>
            ))}
          </ul>

          {/* Ordinateur : tableau de la maquette */}
          <div className="table-wrap card">
            <table className="table">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Marché</th>
                  <th>Objet</th>
                  <th>Catégorie</th>
                  <th className="num">Montant</th>
                  <th>Statut</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {items.map((e) => (
                  <tr key={e.id} onClick={() => setOpened({ kind: 'form', expense: e })} tabIndex={0}
                    onKeyDown={(ev) => ev.key === 'Enter' && ev.target === ev.currentTarget && setOpened({ kind: 'form', expense: e })}>
                    <td className="nowrap">{frDate(e.spent_on)}</td>
                    <td className="small">{e.subject_label ?? <span className="muted">Frais généraux</span>}</td>
                    <td>
                      <div className="expense-label">{e.label}</div>
                      <div className="muted tiny">
                        {[e.beneficiary, e.is_auto && 'créée automatiquement', e.file && 'justificatif joint', `par ${e.requester?.name ?? '—'}`]
                          .filter(Boolean).join(' · ')}
                      </div>
                    </td>
                    <td className="small">{e.category.name}</td>
                    <td className="num mono nowrap">{fcfa(e.amount)}</td>
                    <td><StatusBadge expense={e} /></td>
                    <td className="num nowrap" onClick={(ev) => ev.stopPropagation()}>
                      <Actions expense={e} isAdmin={isAdmin} open={setOpened} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}

      <div className="note note-info expenses-block">
        <Icon name="info" />
        <div>
          Circuit d'une dépense : <b>demande</b> (agent ou création automatique) → <b>validation</b> de l'administrateur →{' '}
          <b>décaissement</b> avec la preuve de paiement.
        </div>
      </div>

      <button className="fab" onClick={() => setOpened({ kind: 'form', expense: null })} aria-label="Nouvelle dépense">
        <Icon name="plus" />
      </button>

      {opened?.kind === 'form' && <ExpenseFormSheet expense={opened.expense} onClose={closeSheet} />}
      {opened?.kind === 'reject' && <RejectSheet expense={opened.expense} onClose={closeSheet} />}
      {opened?.kind === 'pay' && <PaySheet expense={opened.expense} onClose={closeSheet} />}
    </div>
  )
}

function StatusBadge({ expense: e }: { expense: Expense }) {
  return <span className={`badge badge-dot ${STATUS[e.status].tone}`}>{STATUS[e.status].label}</span>
}

/** Boutons de la maquette : Approuver / Rejeter, Marquer payée, motif du rejet. */
function Actions({ expense: e, isAdmin, open }: { expense: Expense; isAdmin: boolean; open: (o: Opened) => void }) {
  const toast = useToast()
  const action = useExpenseAction()

  if (isAdmin && e.status === 'pending') {
    return (
      <div className="expense-actions">
        <button className="btn btn-sm btn-ok" disabled={action.isPending} onClick={async () => {
          try {
            await action.mutateAsync({ id: e.id, action: 'approve' })
            toast('Dépense approuvée.')
          } catch (err) {
            toast(errorMessage(err), 'error')
          }
        }}>
          <Icon name="check" /> Approuver
        </button>
        <button className="btn btn-sm btn-bad" onClick={() => open({ kind: 'reject', expense: e })}>Rejeter</button>
      </div>
    )
  }
  if (isAdmin && e.status === 'approved') {
    return (
      <div className="expense-actions">
        <button className="btn btn-sm" onClick={() => open({ kind: 'pay', expense: e })}>
          <Icon name="coins" /> Marquer payée
        </button>
      </div>
    )
  }
  if (e.status === 'rejected' && e.rejection_reason) {
    return <span className="muted tiny expense-reason" title={e.rejection_reason}>Motif : {e.rejection_reason}</span>
  }
  return null
}
