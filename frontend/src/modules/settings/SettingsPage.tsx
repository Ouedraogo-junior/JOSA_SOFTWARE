import { useSearchParams } from 'react-router-dom'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { lists, users } from './configs'
import { RatesTab } from './RatesTab'
import { StructureTab } from './StructureTab'
import './settings.css'

const TABS = [
  { key: 'structure', label: 'Structure' },
  { key: 'taux', label: 'Taux et documents' },
  { key: 'listes', label: 'Listes' },
  { key: 'utilisateurs', label: 'Utilisateurs' },
]

/** Paramètres de la structure (administrateur). L'onglet est gardé dans l'adresse. */
export function SettingsPage() {
  const [params, setParams] = useSearchParams()
  const tab = TABS.some((t) => t.key === params.get('onglet')) ? params.get('onglet')! : 'structure'
  const listKey = lists.some((l) => l.key === params.get('liste')) ? params.get('liste')! : lists[0].key
  const list = lists.find((l) => l.key === listKey)!

  return (
    <div>
      <div className="resource-head">
        <div>
          <h1>Paramètres</h1>
          <p className="muted">Propres à cette structure. Les autres structures ont les leurs.</p>
        </div>
      </div>

      <div className="tabs" role="tablist">
        {TABS.map((t) => (
          <button key={t.key} role="tab" className="tab" aria-selected={tab === t.key}
            onClick={() => setParams({ onglet: t.key }, { replace: true })}>
            {t.label}
          </button>
        ))}
      </div>

      {tab === 'structure' && <StructureTab />}
      {tab === 'taux' && <RatesTab />}
      {tab === 'utilisateurs' && <ResourcePage key="users" config={users} embedded />}
      {tab === 'listes' && (
        <>
          <label className="field list-picker">
            <span className="sr-only">Liste à modifier</span>
            <select value={listKey} onChange={(e) => setParams({ onglet: 'listes', liste: e.target.value }, { replace: true })}>
              {lists.map((l) => <option key={l.key} value={l.key}>{l.label}</option>)}
            </select>
          </label>
          <ResourcePage key={list.key} config={list.config} embedded />
        </>
      )}
    </div>
  )
}
