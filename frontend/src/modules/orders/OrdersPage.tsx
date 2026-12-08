import { useEffect, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { errorMessage } from '../../shared/api/client'
import { useList } from '../../shared/api/resources'
import { fcfa, frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { ListToolbar } from '../../shared/ui/ListToolbar'
import { periodRange } from '../../shared/lib/periods'
import { useSession } from '../core/auth/session'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { clients } from '../catalog/configs'
import { ORDER_TONE, useOrderStatuses, type OrderSummary } from './api'
import { OrderFormSheet } from './OrderFormSheet'
import '../markets/markets.css'
import './orders.css'

/** Marchés privés de la maquette : commandes des clients (puces de statut, recherche, tableau) et fiche des clients. */
export function OrdersPage() {
  const [params, setParams] = useSearchParams()
  const tab = params.get('onglet') === 'clients' ? 'clients' : 'commandes'
  const [creating, setCreating] = useState(params.get('nouveau') === '1')

  return (
    <div className="markets">
      <div className="resource-head">
        <div>
          <h1>Marchés privés</h1>
          <p className="muted">Commandes passées directement par les clients : cliniques, pharmacies, entreprises, particuliers.</p>
        </div>
        {tab === 'commandes' && (
          <button className="btn btn-primary resource-add" onClick={() => setCreating(true)}><Icon name="plus" /> <span>Nouvelle commande</span></button>
        )}
      </div>
      <div className="tabs" role="tablist">
        {([['commandes', 'Commandes'], ['clients', 'Clients']] as const).map(([key, label]) => (
          <button key={key} role="tab" className={`tab${tab === key ? ' active' : ''}`} aria-selected={tab === key}
            onClick={() => setParams(key === 'commandes' ? {} : { onglet: key }, { replace: true })}>
            {label}
          </button>
        ))}
      </div>
      {tab === 'clients' ? <ResourcePage key="clients" config={clients} embedded /> : <OrdersList onCreate={() => setCreating(true)} />}
      {creating && <OrderFormSheet onClose={() => setCreating(false)} />}
    </div>
  )
}

function OrdersList({ onCreate }: { onCreate: () => void }) {
  const navigate = useNavigate()
  const { structure } = useSession()
  const [params, setParams] = useSearchParams()
  const [q, setQ] = useState(params.get('q') ?? '')
  const [search, setSearch] = useState(q.trim())
  const status = params.get('statut')

  useEffect(() => {
    const t = setTimeout(() => setSearch(q.trim()), 300)
    return () => clearTimeout(t)
  }, [q])

  const statuses = useOrderStatuses()
  const period = periodRange(params.get('periode'))
  const list = useList<OrderSummary>('/orders', { per_page: 200, q: search || undefined, status: status ?? undefined, from: period.from, to: period.to })
  const items = list.data?.data ?? []
  const total = statuses.data?.reduce((s, x) => s + x.count, 0)
  const setStatus = (key: string | null) => {
    const next = new URLSearchParams(params)
    next.delete('onglet')
    if (key) next.set('statut', key)
    else next.delete('statut')
    setParams(next, { replace: true })
  }
  const open = (id: number) => navigate(`/prives/${id}`)
  const type = (o: OrderSummary) => o.order_type === 'locale'
    ? <span className="tag">Locale</span> : <span className="tag tag-violet">Extérieure</span>

  return (
    <>
      <div className="chips" role="group" aria-label="Filtrer par statut">
        <button className="chip" aria-pressed={!status} onClick={() => setStatus(null)}>Toutes · {total ?? '…'}</button>
        {statuses.data?.filter((s) => s.count > 0).map((s) => (
          <button key={s.key} className="chip" aria-pressed={status === s.key} onClick={() => setStatus(s.key)}>{s.label} · {s.count}</button>
        ))}
      </div>
      <ListToolbar q={q} onSearch={setQ} placeholder="Rechercher un client, un produit, un numéro de proforma ou de facture…" periodHint="date de commande"
        empty={items.length === 0}
        spec={() => ({
          title: 'Marchés privés',
          organisation: structure?.acronym ?? structure?.name,
          subtitle: [status && `Statut : ${statuses.data?.find((x) => x.key === status)?.label}`, period.label && `Commandes : ${period.label.toLowerCase()}`, search && `Recherche : ${search}`].filter(Boolean).join(' · '),
          rows: items,
          columns: [
            { label: 'Date', value: (o) => o.ordered_on, type: 'date' },
            { label: 'Client', value: (o) => o.client?.name, width: 30 },
            { label: 'Type', value: (o) => (o.order_type === 'locale' ? 'Locale' : 'Extérieure'), width: 11 },
            { label: 'Produits', value: (o) => o.products.join(', '), width: 50 },
            { label: 'Montant (FCFA)', value: (o) => o.total, type: 'money' },
            { label: 'Mode', value: (o) => o.amounts_mode, width: 8 },
            { label: 'Reste à percevoir', value: (o) => (o.invoice_number ? o.remaining : null), type: 'money' },
            { label: 'Proforma', value: (o) => o.proforma_number, width: 14 },
            { label: 'Facture', value: (o) => o.invoice_number, width: 14 },
            { label: 'Statut', value: (o) => o.status_label, width: 16 },
          ],
        })} />
      {list.isError && <div className="alert alert-error">{errorMessage(list.error)}</div>}
      {list.isLoading ? (
        <div className="resource-loading"><div className="spinner" /></div>
      ) : items.length === 0 ? (
        <div className="empty card">
          <p>{search ? `Aucune commande pour « ${search} ».` : status ? 'Aucune commande dans ce statut.' : 'Aucune commande pour le moment.'}</p>
          {!search && !status && <button className="btn btn-primary" onClick={onCreate}><Icon name="plus" /> Nouvelle commande</button>}
        </div>
      ) : (
        <>
          <ul className="cards">
            {items.map((o) => (
              <li key={o.id}>
                <button className="card row-card market-card" onClick={() => open(o.id)}>
                  <span className="row-main">
                    <b className="market-card-title">{o.client?.name}</b>
                    <span className="muted small">{o.products.join(', ') || 'Aucun produit'}</span>
                    <span className="market-card-foot">
                      <span className={`badge badge-dot ${ORDER_TONE[o.status]}`}>{o.status_label}</span>
                      {type(o)}
                      <span className="muted tiny">{frDate(o.ordered_on)}</span>
                      <b className="mono small">{fcfa(o.total)}</b>
                    </span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
          <div className="table-wrap card">
            <table className="table">
              <thead>
                <tr><th>Client</th><th>Type</th><th>Date</th><th>Produits</th><th className="num">Montant</th><th>Proforma</th><th>Statut</th></tr>
              </thead>
              <tbody>
                {items.map((o) => (
                  <tr key={o.id} tabIndex={0} onClick={() => open(o.id)} onKeyDown={(e) => e.key === 'Enter' && open(o.id)}>
                    <td><b>{o.client?.name}</b>{o.client?.contact_name && <div className="tiny muted">{o.client.contact_name}</div>}</td>
                    <td>{type(o)}</td>
                    <td className="small nowrap">{frDate(o.ordered_on)}</td>
                    <td className="small">{o.products.join(', ') || <span className="muted">—</span>}</td>
                    <td className="num mono nowrap small">{fcfa(o.total)}<div className="tiny muted">{o.amounts_mode}</div></td>
                    <td className="small nowrap">{o.proforma_number ?? '—'}</td>
                    <td><span className={`badge badge-dot ${ORDER_TONE[o.status]}`}>{o.status_label}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </>
  )
}
