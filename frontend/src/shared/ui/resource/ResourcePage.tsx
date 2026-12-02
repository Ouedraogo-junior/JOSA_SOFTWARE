import { useEffect, useState, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { errorMessage } from '../../api/client'
import { fieldErrors, useList, useRemove, useSave } from '../../api/resources'
import { FormFields } from '../form/FormFields'
import type { FieldDef, Values } from '../form/fields'
import { Icon } from '../Icon'
import { Sheet } from '../Sheet'
import { useToast } from '../Toast'
import './resource.css'

type Row = Record<string, unknown> & { id: number }

export interface Column<T> {
  label: string
  render: (item: T) => ReactNode
  align?: 'right'
}

/** Configuration d'une page de liste : catalogue, dossier, listes des paramètres… */
export interface ResourceConfig<T extends Row = Row> {
  endpoint: string
  title: string
  description?: string
  /** « Nouveau produit » */
  newLabel: string
  /** « le produit » : titre du panneau de modification et messages. */
  singular: string
  searchPlaceholder?: string
  emptyText: string
  /** Carte sur téléphone. */
  itemTitle: (item: T) => ReactNode
  itemSubtitle?: (item: T) => ReactNode
  itemAside?: (item: T) => ReactNode
  /** Tableau sur ordinateur. */
  columns: Column<T>[]
  fields: FieldDef[]
  defaults?: Values
  toForm?: (item: T) => Values
  fromForm?: (values: Values, item: T | null) => Values
  canDelete?: (item: T) => boolean
  deleteLabel?: string
  /** Paramètres fixes ajoutés à la requête de liste. */
  params?: Record<string, string | number>
  /** Puces de filtre au-dessus de la liste (ex. catégories du catalogue). */
  chips?: ChipsFilter
  /** Autres données à rafraîchir après un enregistrement (ex. ['/expenses', '/alerts']). */
  invalidates?: string[]
}

export interface ChipsFilter {
  /** Paramètre envoyé à l'API (ex. category). */
  param: string
  allLabel: string
  queryKey: string
  load: () => Promise<{ value: string; label: string }[]>
}

interface ResourcePageProps<T extends Row> {
  config: ResourceConfig<T>
  /** Masque le titre (page intégrée dans un onglet). */
  embedded?: boolean
  /** Ouvre la création avec ces valeurs (ex. renouveler une pièce). Changer l'objet rouvre le panneau. */
  createWith?: Values | null
}

export function ResourcePage<T extends Row>({ config, embedded, createWith }: ResourcePageProps<T>) {
  const [q, setQ] = useState('')
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState<T | 'new' | null>(null)
  const [initial, setInitial] = useState<Values | null>(null)

  // Recherche lancée 300 ms après la dernière frappe.
  useEffect(() => {
    const t = setTimeout(() => setSearch(q.trim()), 300)
    return () => clearTimeout(t)
  }, [q])

  // Nouvelle demande de création venant du parent (ex. « Renouveler ») : ouvre le panneau.
  const [lastCreateWith, setLastCreateWith] = useState(createWith)
  if (createWith !== lastCreateWith) {
    setLastCreateWith(createWith)
    if (createWith) {
      setInitial(createWith)
      setEditing('new')
    }
  }

  const [chip, setChip] = useState<string | null>(null)
  const chipOptions = useQuery({
    queryKey: [config.endpoint, 'chips', config.chips?.queryKey],
    queryFn: () => config.chips!.load(),
    enabled: !!config.chips,
  })

  const list = useList<T>(config.endpoint, {
    q: search || undefined, per_page: 200, ...config.params,
    ...(config.chips && chip ? { [config.chips.param]: chip } : {}),
  })
  const canWrite = list.data?.meta.can_write ?? false
  const items = list.data?.data ?? []

  const openNew = () => {
    setInitial(null)
    setEditing('new')
  }

  return (
    <section className={`resource${embedded ? ' resource-embedded' : ''}`}>
      <div className="resource-head">
        <div>
          {embedded ? <h2>{config.title}</h2> : <h1>{config.title}</h1>}
          {config.description && <p className="muted">{config.description}</p>}
        </div>
        {canWrite && (
          <button className="btn btn-primary resource-add" onClick={openNew}>
            <Icon name="plus" /> <span>{config.newLabel}</span>
          </button>
        )}
      </div>

      <label className="search">
        <Icon name="search" />
        <input type="search" placeholder={config.searchPlaceholder ?? 'Rechercher…'} value={q}
          onChange={(e) => setQ(e.target.value)} aria-label="Rechercher" />
      </label>

      {config.chips && (chipOptions.data?.length ?? 0) > 0 && (
        <div className="chips" role="group" aria-label="Filtrer">
          <button className="chip" aria-pressed={chip === null} onClick={() => setChip(null)}>{config.chips.allLabel}</button>
          {chipOptions.data!.map((c) => (
            <button key={c.value} className="chip" aria-pressed={chip === c.value} onClick={() => setChip(c.value)}>{c.label}</button>
          ))}
        </div>
      )}

      {list.isError && <div className="alert alert-error">{errorMessage(list.error)}</div>}

      {list.isLoading ? (
        <div className="resource-loading"><div className="spinner" /></div>
      ) : items.length === 0 ? (
        <div className="empty card">
          <p>{search ? `Aucun résultat pour « ${search} ».` : chip ? 'Aucun élément dans cette catégorie.' : config.emptyText}</p>
          {canWrite && !search && !chip && (
            <button className="btn" onClick={openNew}><Icon name="plus" /> {config.newLabel}</button>
          )}
        </div>
      ) : (
        <>
          {/* Téléphone : cartes */}
          <ul className="cards">
            {items.map((item) => (
              <li key={item.id}>
                <button className="row-card card" onClick={() => setEditing(item)}>
                  <span className="row-main">
                    <b>{config.itemTitle(item)}</b>
                    {config.itemSubtitle && <span className="muted small">{config.itemSubtitle(item)}</span>}
                  </span>
                  {config.itemAside && <span className="row-aside">{config.itemAside(item)}</span>}
                </button>
              </li>
            ))}
          </ul>

          {/* Ordinateur : tableau */}
          <div className="table-wrap card">
            <table className="table">
              <thead>
                <tr>
                  {config.columns.map((c) => (
                    <th key={c.label} className={c.align === 'right' ? 'num' : undefined}>{c.label}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr key={item.id} onClick={() => setEditing(item)} tabIndex={0}
                    onKeyDown={(e) => e.key === 'Enter' && setEditing(item)}>
                    {config.columns.map((c) => (
                      <td key={c.label} className={c.align === 'right' ? 'num' : undefined}>{c.render(item)}</td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {list.data?.meta.total !== undefined && list.data.meta.total > items.length && (
            <p className="muted small">{items.length} sur {list.data.meta.total} affichés. Affinez la recherche.</p>
          )}
        </>
      )}

      {canWrite && (
        <button className="fab" onClick={openNew} aria-label={config.newLabel}>
          <Icon name="plus" />
        </button>
      )}

      {editing && (
        <ResourceForm config={config} item={editing === 'new' ? null : editing} initial={initial}
          readOnly={!canWrite} onClose={() => setEditing(null)} />
      )}
    </section>
  )
}

/** Panneau de création / modification d'un élément (réutilisé par les cartes de l'onglet Listes). */
export function ResourceForm<T extends Row>({ config, item, initial, readOnly, onClose }: {
  config: ResourceConfig<T>
  item: T | null
  initial: Values | null
  readOnly: boolean
  onClose: () => void
}) {
  const toast = useToast()
  const save = useSave<T>(config.endpoint, config.invalidates)
  const remove = useRemove(config.endpoint, config.invalidates)
  const [values, setValues] = useState<Values>(() =>
    item ? (config.toForm ? config.toForm(item) : { ...item }) : { ...config.defaults, ...initial },
  )
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)

  const onChange = (name: string, value: unknown) => {
    setValues((v) => ({ ...v, [name]: value }))
    setErrors((e) => ({ ...e, [name]: '' }))
  }

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setError(null)
    try {
      const payload = config.fromForm ? config.fromForm(values, item) : values
      await save.mutateAsync({ id: item?.id, values: payload })
      toast(item ? 'Modifications enregistrées.' : 'Ajouté.')
      onClose()
    } catch (err) {
      const fields = fieldErrors(err)
      setErrors(fields)
      setError(Object.keys(fields).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    }
  }

  async function doDelete() {
    if (!item) return
    try {
      await remove.mutateAsync(item.id)
      toast('Supprimé.')
      onClose()
    } catch (err) {
      setConfirmDelete(false)
      setError(errorMessage(err))
    }
  }

  const deletable = item && !readOnly && (config.canDelete?.(item) ?? true)
  const title = readOnly ? `Détail : ${config.singular}` : item ? `Modifier ${config.singular}` : config.newLabel

  return (
    <Sheet title={title} onClose={onClose}
      footer={readOnly ? (
        <button className="btn btn-block" onClick={onClose}>Fermer</button>
      ) : (
        <div className="form-actions">
          {deletable && (confirmDelete ? (
            <span className="confirm">
              <span>Confirmer ?</span>
              <button type="button" className="btn btn-danger" onClick={doDelete} disabled={remove.isPending}>
                {config.deleteLabel ?? 'Supprimer'}
              </button>
              <button type="button" className="btn btn-ghost" onClick={() => setConfirmDelete(false)}>Annuler</button>
            </span>
          ) : (
            <button type="button" className="btn btn-ghost btn-danger-text" onClick={() => setConfirmDelete(true)}>
              <Icon name="trash" /> {config.deleteLabel ?? 'Supprimer'}
            </button>
          ))}
          <button type="submit" form="resource-form" className="btn btn-primary" disabled={save.isPending}>
            {save.isPending ? 'Enregistrement…' : 'Enregistrer'}
          </button>
        </div>
      )}>
      <form id="resource-form" onSubmit={submit} noValidate>
        {error && <div className="alert alert-error" role="alert">{error}</div>}
        <fieldset disabled={readOnly} className="plain">
          <FormFields fields={config.fields} values={values} errors={errors} onChange={onChange} item={item} />
        </fieldset>
      </form>
    </Sheet>
  )
}
