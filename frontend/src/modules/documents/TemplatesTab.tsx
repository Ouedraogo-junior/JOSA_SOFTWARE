import { useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { api, errorMessage } from '../../shared/api/client'
import { fieldErrors, useList } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { Sheet } from '../../shared/ui/Sheet'
import { useToast } from '../../shared/ui/Toast'
import { useFieldCatalog, type DocTemplate } from './api'
import { LetterEditor, type LetterEditorHandle } from './LetterEditor'
import './document.css'

/**
 * Paramètres › Modèles de documents : lettres modifiables, une ou plusieurs par type
 * (ex. lettre de soumission selon la procédure). Les bordereaux se construisent à partir des articles.
 */
export function TemplatesTab() {
  const catalog = useFieldCatalog()
  const list = useList<DocTemplate>('/document-templates', { per_page: 200 })
  const [editing, setEditing] = useState<DocTemplate | { type: string } | null>(null)
  const all = list.data?.data ?? []

  if (!catalog.data || list.isLoading) return <div className="resource-loading"><div className="spinner" /></div>

  return (
    <div className="templates">
      <div className="note note-info templates-note">
        <Icon name="info" />
        <div>
          Les lettres sont produites à partir de ces modèles et des données du marché. Les bordereaux, la liste des
          fournitures, les spécifications, le personnel et les CV sont construits automatiquement à partir des articles et du
          dossier administratif. L'en-tête, la signature et le cachet se règlent dans l'onglet Entreprise.
        </div>
      </div>
      <div className="list-cards">
        {catalog.data.types.map((t) => {
          const items = all.filter((x) => x.type === t.key)
          return (
            <section key={t.key} className="card list-card">
              <header className="list-card-head">
                <h3>{t.label} <span className="muted small">{items.length}</span></h3>
                <button className="btn btn-sm" onClick={() => setEditing({ type: t.key })}><Icon name="plus" /> Nouveau</button>
              </header>
              <ul className="list-card-items">
                {items.map((x) => (
                  <li key={x.id}>
                    <button onClick={() => setEditing(x)}>
                      <span className="list-card-text">
                        <span>{x.name}</span>
                        <span className="muted tiny">{x.procedure_type ? `Procédure : ${x.procedure_type.name}` : 'Toutes procédures'}</span>
                      </span>
                      {x.is_default && <span className="badge badge-green">Par défaut</span>}
                      <Icon name="edit" className="icon list-card-edit" />
                    </button>
                  </li>
                ))}
              </ul>
            </section>
          )
        })}
      </div>
      {editing && (
        <TemplateSheet template={'id' in editing ? editing : null} type={editing.type!}
          typeLabel={catalog.data.types.find((t) => t.key === editing.type)?.label ?? ''} onClose={() => setEditing(null)} />
      )}
    </div>
  )
}

function TemplateSheet({ template, type, typeLabel, onClose }: { template: DocTemplate | null; type: string; typeLabel: string; onClose: () => void }) {
  const qc = useQueryClient()
  const toast = useToast()
  const editor = useRef<LetterEditorHandle>(null)
  const [values, setValues] = useState<Values>(() => ({
    name: template?.name ?? '', procedure_type_id: template?.procedure_type_id ?? null, is_default: template?.is_default ?? false,
  }))
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  const [confirm, setConfirm] = useState(false)
  // Nouveau modèle : on part du modèle par défaut du même type.
  const base = useList<DocTemplate>('/document-templates', { type, per_page: 50 })
  const startBody = template?.body ?? base.data?.data.find((x) => x.is_default)?.body ?? base.data?.data[0]?.body

  async function save() {
    setBusy(true)
    try {
      const payload = { ...values, body: editor.current?.body() ?? startBody, ...(template ? {} : { type }) }
      if (template) await api.put(`/document-templates/${template.id}`, payload)
      else await api.post('/document-templates', payload)
      await qc.invalidateQueries({ queryKey: ['/document-templates'] })
      qc.invalidateQueries({ queryKey: ['/markets', 'doc'] })
      toast('Modèle enregistré.')
      onClose()
    } catch (err) {
      setErrors(fieldErrors(err))
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  async function remove() {
    try {
      await api.delete(`/document-templates/${template!.id}`)
      await qc.invalidateQueries({ queryKey: ['/document-templates'] })
      toast('Modèle supprimé.')
      onClose()
    } catch (err) {
      toast(errorMessage(err), 'error')
      setConfirm(false)
    }
  }

  return (
    <Sheet title={template ? `Modèle — ${typeLabel}` : `Nouveau modèle — ${typeLabel}`} onClose={onClose}
      footer={(
        <div className="form-actions">
          {template && (confirm ? (
            <span className="confirm">
              <span>Supprimer ?</span>
              <button type="button" className="btn btn-danger" onClick={remove}>Supprimer</button>
              <button type="button" className="btn btn-ghost" onClick={() => setConfirm(false)}>Annuler</button>
            </span>
          ) : (
            <button type="button" className="btn btn-ghost btn-danger-text" onClick={() => setConfirm(true)}><Icon name="trash" /> Supprimer</button>
          ))}
          <button type="button" className="btn btn-primary" disabled={busy || !startBody} onClick={save}>Enregistrer</button>
        </div>
      )}>
      <FormFields
        fields={[
          { name: 'name', label: 'Nom du modèle', required: true, wide: true },
          { name: 'procedure_type_id', label: 'Type de procédure', type: 'select', emptyLabel: 'Toutes procédures',
            optionsFrom: { endpoint: '/procedure-types', label: (r) => String(r.name) }, hint: 'Ce modèle sera choisi pour les marchés de cette procédure.' },
          { name: 'is_default', label: 'Modèle par défaut', type: 'checkbox' },
        ]}
        values={values} errors={errors} onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      <div className="template-paper">
        {startBody === undefined
          ? <div className="resource-loading"><div className="spinner" /></div>
          : <LetterEditor editorRef={editor} body={startBody} />}
      </div>
    </Sheet>
  )
}
