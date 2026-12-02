import { useState } from 'react'
import { useList } from '../../shared/api/resources'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { ResourceForm, type ResourceConfig } from '../../shared/ui/resource/ResourcePage'
import { lists } from './configs'

type Row = Record<string, unknown> & { id: number }

/** Onglet Listes de la maquette : une carte par liste, avec « Ajouter » et un appui pour modifier. */
export function ListsTab() {
  return (
    <div className="list-cards">
      {lists.map((l) => <ListCard key={l.key} config={l.config} title={l.label} />)}
    </div>
  )
}

function ListCard({ config, title }: { config: ResourceConfig; title: string }) {
  const [q, setQ] = useState('')
  const [editing, setEditing] = useState<Row | 'new' | null>(null)
  const list = useList<Row>(config.endpoint, { per_page: 500 })
  const all = list.data?.data ?? []
  const canWrite = list.data?.meta.can_write ?? false
  const needle = q.trim().toLowerCase()
  const items = needle
    ? all.filter((i) => [config.itemTitle(i), config.itemSubtitle?.(i)].some((v) => String(v ?? '').toLowerCase().includes(needle)))
    : all

  return (
    <section className="card list-card">
      <header className="list-card-head">
        <h3>{title} <span className="muted small">{list.data ? all.length : ''}</span></h3>
        {canWrite && (
          <button className="btn btn-sm" onClick={() => setEditing('new')}>
            <Icon name="plus" /> Ajouter
          </button>
        )}
      </header>
      {config.description && <p className="muted small list-card-desc">{config.description}</p>}
      {all.length > 8 && (
        <input className="list-card-search" type="search" placeholder="Filtrer…" value={q}
          onChange={(e) => setQ(e.target.value)} aria-label={`Filtrer ${title}`} />
      )}
      {list.isLoading ? (
        <div className="resource-loading"><div className="spinner" /></div>
      ) : items.length === 0 ? (
        <p className="muted small list-card-empty">{needle ? 'Aucun résultat.' : config.emptyText}</p>
      ) : (
        <ul className="list-card-items">
          {items.map((i) => (
            <li key={i.id}>
              <button onClick={() => setEditing(i)} className={i.active === false ? 'is-inactive' : undefined}>
                <span className="list-card-text">
                  <span>{config.itemTitle(i)}</span>
                  {config.itemSubtitle && <span className="muted tiny">{config.itemSubtitle(i)}</span>}
                </span>
                {i.active === false ? <span className="badge badge-grey">Inactif</span> : i.is_system ? <span className="badge">De base</span> : null}
                <Icon name="edit" className="icon list-card-edit" />
              </button>
            </li>
          ))}
        </ul>
      )}
      {editing && (
        <ResourceForm config={config} item={editing === 'new' ? null : editing} initial={null as Values | null}
          readOnly={!canWrite} onClose={() => setEditing(null)} />
      )}
    </section>
  )
}
