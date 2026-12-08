import { useSearchParams } from 'react-router-dom'
import type { ExportSpec } from '../lib/exportList'
import { PERIODS } from '../lib/periods'
import { ExportButtons } from './ExportButtons'
import { Icon } from './Icon'

/** Barre d'une liste : recherche, période (paramètre « periode » de l'adresse) et exports Excel / PDF. */
export function ListToolbar<T>({ q, onSearch, placeholder, periodHint, spec, empty }: {
  q: string
  onSearch: (q: string) => void
  placeholder: string
  /** Date sur laquelle porte la période (« date de dépôt »…). */
  periodHint?: string
  spec: () => ExportSpec<T>
  empty: boolean
}) {
  const [params, setParams] = useSearchParams()
  const period = params.get('periode') ?? ''

  return (
    <div className="list-toolbar">
      <label className="search">
        <Icon name="search" />
        <input type="search" placeholder={placeholder} value={q} onChange={(e) => onSearch(e.target.value)} aria-label="Rechercher" />
      </label>
      <div className="list-toolbar-side">
        <label className="period" title={periodHint ? `Période appliquée à la ${periodHint}` : undefined}>
          <Icon name="clock" />
          <select value={period} aria-label="Période" onChange={(e) => {
            const next = new URLSearchParams(params)
            if (e.target.value) next.set('periode', e.target.value)
            else next.delete('periode')
            setParams(next, { replace: true })
          }}>
            {PERIODS.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}
          </select>
        </label>
        <ExportButtons spec={spec} disabled={empty} />
      </div>
    </div>
  )
}
