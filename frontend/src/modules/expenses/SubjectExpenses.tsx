import { useList } from '../../shared/api/resources'
import { fcfa, frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { SideCard } from '../markets/steps/common'
import { STATUS, type Expense } from './api'

/** Dépenses rattachées à un marché ou à une commande (« market:5 », « order:3 ») : liste, total, répartition. */
export function SubjectExpenses({ subject, title, budget, onAdd }: { subject: string; title: string; budget?: number | null; onAdd: () => void }) {
  const list = useList<Expense>('/expenses', { subject, per_page: 200 })
  const items = list.data?.data ?? []
  const counted = items.filter((e) => e.status !== 'rejected')
  const total = counted.reduce((s, e) => s + e.amount, 0)
  const byCat = Object.entries(counted.reduce<Record<string, number>>((acc, e) => {
    acc[e.category.name] = (acc[e.category.name] ?? 0) + e.amount
    return acc
  }, {})).sort((a, b) => b[1] - a[1])

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>{title}</h3>
          <button className="btn btn-sm btn-primary" onClick={onAdd}><Icon name="plus" /> Ajouter une dépense</button>
        </div>
        {list.isLoading ? <div className="resource-loading"><div className="spinner" /></div> : items.length === 0 ? (
          <p className="muted small card-b">Aucune dépense rattachée.</p>
        ) : (
          <ul className="expense-lines">
            {items.map((e) => (
              <li key={e.id}>
                <span className="row-main">
                  <b className="small">{e.label}</b>
                  <span className="muted tiny">{frDate(e.spent_on)} · {e.category.name}{e.is_auto ? ' · automatique' : ''}</span>
                </span>
                <span className="row-aside">
                  <b className="mono small">{fcfa(e.amount)}</b>
                  <span className={`badge badge-dot ${STATUS[e.status].tone}`}>{STATUS[e.status].label}</span>
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
      <div className="step-side">
        <SideCard title="Total dépensé">
          <b className="big-amount">{fcfa(total)}</b>
          <p className="muted tiny">Hors dépenses rejetées.</p>
          {budget ? (
            <>
              <p className="small muted">Budget prévisionnel : {fcfa(budget)} ({Math.round((total / budget) * 100)} % utilisé)</p>
              <div className="progress"><i style={{ width: `${Math.min(100, (total / budget) * 100)}%` }} /></div>
            </>
          ) : null}
        </SideCard>
        <SideCard title="Par catégorie">
          {byCat.length === 0 ? <p className="muted small">Aucune dépense.</p> : byCat.map(([cat, v]) => (
            <div key={cat} className="cat-line">
              <div><span>{cat}</span><span className="mono">{fcfa(v)}</span></div>
              <div className="progress"><i style={{ width: `${(v / total) * 100}%` }} /></div>
            </div>
          ))}
        </SideCard>
      </div>
    </div>
  )
}
