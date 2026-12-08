import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../shared/api/client'
import { useList } from '../../shared/api/resources'
import { fcfa, frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { ListToolbar } from '../../shared/ui/ListToolbar'
import { periodRange } from '../../shared/lib/periods'
import { useSession } from '../core/auth/session'
import { STATUS_TONE, useMarketStatuses, type MarketSummary } from './api'
import { MarketFormSheet } from './MarketFormSheet'
import './markets.css'

/** Compte à rebours du dépôt, tant que l'offre n'est pas déposée. */
export function DepositCountdown({ market: m }: { market: Pick<MarketSummary, 'deposit_days_left' | 'submitted'> }) {
  if (m.submitted || m.deposit_days_left === null) return null
  const d = m.deposit_days_left
  const tone = d < 0 ? 'late' : d <= 7 ? 'soon' : ''
  const text = d < 0 ? `dépassée de ${-d} j` : d === 0 ? "aujourd'hui" : `dans ${d} j`
  return <span className={`countdown-tag ${tone}`}>{text}</span>
}

/** Liste des marchés publics de la maquette : puces de statut, recherche, tableau. */
export function MarketsListPage() {
  const navigate = useNavigate()
  const { structure } = useSession()
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '')
  const [search, setSearch] = useState(q.trim())
  const [creating, setCreating] = useState(params.get('nouveau') === '1')
  const status = params.get('statut')

  useEffect(() => {
    const t = setTimeout(() => setSearch(q.trim()), 300)
    return () => clearTimeout(t)
  }, [q])

  const statuses = useMarketStatuses()
  const period = periodRange(params.get('periode'))
  const list = useList<MarketSummary>('/markets', { per_page: 200, q: search || undefined, status: status ?? undefined, from: period.from, to: period.to })
  const items = list.data?.data ?? []
  const total = statuses.data?.reduce((s, x) => s + x.count, 0)

  const setStatus = (key: string | null) => {
    const next = new URLSearchParams(params)
    if (key) next.set('statut', key)
    else next.delete('statut')
    setParams(next, { replace: true })
  }

  return (
    <div className="markets">
      <div className="resource-head">
        <div>
          <h1>Marchés publics</h1>
          <p className="muted">{total === undefined ? '…' : `${total} marché${total > 1 ? 's' : ''} suivi${total > 1 ? 's' : ''}`}</p>
        </div>
        <button className="btn btn-primary resource-add" onClick={() => setCreating(true)}>
          <Icon name="plus" /> <span>Nouveau marché public</span>
        </button>
      </div>

      <div className="chips" role="group" aria-label="Filtrer par statut">
        <button className="chip" aria-pressed={!status} onClick={() => setStatus(null)}>Tous · {total ?? '…'}</button>
        {statuses.data?.filter((s) => s.count > 0).map((s) => (
          <button key={s.key} className="chip" aria-pressed={status === s.key} onClick={() => setStatus(s.key)}>
            {s.label} · {s.count}
          </button>
        ))}
      </div>

      <ListToolbar q={q} onSearch={setQ} placeholder="Rechercher un intitulé, une autorité, une référence…" periodHint="date de dépôt"
        empty={items.length === 0}
        spec={() => ({
          title: 'Marchés publics',
          organisation: structure?.acronym ?? structure?.name,
          subtitle: [status && `Statut : ${statuses.data?.find((x) => x.key === status)?.label}`, period.label && `Dépôt : ${period.label.toLowerCase()}`, search && `Recherche : ${search}`].filter(Boolean).join(' · '),
          rows: items,
          columns: [
            { label: 'Référence', value: (m) => m.notice_reference, width: 30 },
            { label: 'Intitulé', value: (m) => m.title, width: 60 },
            { label: 'Autorité', value: (m) => m.authority?.acronym ?? m.authority?.name, width: 16 },
            { label: 'Procédure', value: (m) => m.procedure_type?.name, width: 20 },
            { label: 'Date de dépôt', value: (m) => m.deposit_deadline, type: 'date' },
            { label: 'Étape', value: (m) => `${m.current_step_number}/11 ${m.current_step_title}`, width: 22 },
            { label: 'Statut', value: (m) => m.status_label, width: 16 },
            { label: `Offre (FCFA)`, value: (m) => m.offer_amount || null, type: 'money' },
            { label: 'Mode', value: (m) => m.amounts_mode, width: 8 },
          ],
        })} />

      {list.isError && <div className="alert alert-error">{errorMessage(list.error)}</div>}

      {list.isLoading ? (
        <div className="resource-loading"><div className="spinner" /></div>
      ) : items.length === 0 ? (
        <div className="empty card">
          <p>{search ? `Aucun marché pour « ${search} ».` : status ? 'Aucun marché dans ce statut.' : 'Aucun marché pour le moment.'}</p>
          {!search && !status && (
            <button className="btn btn-primary" onClick={() => setCreating(true)}><Icon name="plus" /> Nouveau marché public</button>
          )}
        </div>
      ) : (
        <>
          <ul className="cards">
            {items.map((m) => (
              <li key={m.id}>
                <button className="card row-card market-card" onClick={() => navigate(`/marches/public/${m.id}`)}>
                  <span className="row-main">
                    <b className="market-card-title">{m.title}</b>
                    <span className="muted small">
                      <b className="ink2">{m.authority?.acronym ?? m.authority?.name}</b> · Étape {m.current_step_number}/11 : {m.current_step_title}
                    </span>
                    <span className="market-card-foot">
                      <span className={`badge badge-dot ${STATUS_TONE[m.status] ?? ''}`}>{m.status_label}</span>
                      {m.deposit_deadline && <span className="muted tiny">Dépôt {frDate(m.deposit_deadline)}</span>}
                      <DepositCountdown market={m} />
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>

          <div className="table-wrap card">
            <table className="table">
              <thead>
                <tr>
                  <th>Référence</th>
                  <th>Intitulé</th>
                  <th>Autorité</th>
                  <th>Procédure</th>
                  <th>Dépôt</th>
                  <th>Étape</th>
                  <th className="num">Offre</th>
                  <th>Statut</th>
                </tr>
              </thead>
              <tbody>
                {items.map((m) => {
                  const [head, ...rest] = (m.notice_reference ?? '—').split('/')
                  return (
                    <tr key={m.id} tabIndex={0} onClick={() => navigate(`/marches/public/${m.id}`)}
                      onKeyDown={(e) => e.key === 'Enter' && navigate(`/marches/public/${m.id}`)}>
                      <td className="small nowrap"><b>{head}</b>{rest.length > 0 && <div className="muted tiny">{rest.join('/')}</div>}</td>
                      <td className="market-title-cell">
                        <div className="strong">{m.title}</div>
                        <div className="tiny muted">{m.lots_count > 1 ? `${m.lots_count} lots` : 'Lot unique'} · montants {m.amounts_mode}</div>
                      </td>
                      <td><b>{m.authority?.acronym ?? m.authority?.name}</b></td>
                      <td className="small">{m.procedure_type?.name ?? '—'}</td>
                      <td className="small nowrap">{frDate(m.deposit_deadline)}<div><DepositCountdown market={m} /></div></td>
                      <td className="small"><b>{m.current_step_number}/11</b> <span className="muted">{m.current_step_title}</span></td>
                      <td className="num mono nowrap small">{m.offer_amount ? fcfa(m.offer_amount) : '—'}</td>
                      <td><span className={`badge badge-dot ${STATUS_TONE[m.status] ?? ''}`}>{m.status_label}</span></td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
        </>
      )}

      <button className="fab" onClick={() => setCreating(true)} aria-label="Nouveau marché public"><Icon name="plus" /></button>
      {creating && (
        <MarketFormSheet market={null} onClose={() => {
          setCreating(false)
          if (params.get('nouveau')) {
            const next = new URLSearchParams(params)
            next.delete('nouveau')
            setParams(next, { replace: true })
          }
        }} />
      )}
    </div>
  )
}
