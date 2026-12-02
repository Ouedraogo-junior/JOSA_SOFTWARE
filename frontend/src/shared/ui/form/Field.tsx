import { useId, useRef, useState } from 'react'
import { useOptions, uploadFile, type StoredFile } from '../../api/resources'
import { errorMessage } from '../../api/client'
import { Icon } from '../Icon'
import type { FieldDef, Values } from './fields'

interface FieldProps {
  def: FieldDef
  values: Values
  error?: string
  onChange: (name: string, value: unknown) => void
  /** Fichier déjà joint (relation de l'enregistrement), pour l'afficher. */
  currentFile?: StoredFile | null
}

/** Affiche un champ selon sa description. Les montants sont des entiers FCFA. */
export function Field({ def, values, error, onChange, currentFile }: FieldProps) {
  const id = useId()
  const value = values[def.name]
  const type = def.type ?? 'text'
  const hintId = def.hint ? `${id}-hint` : undefined
  const common = {
    id,
    name: def.name,
    required: def.required,
    'aria-invalid': error ? true : undefined,
    'aria-describedby': hintId,
  }

  if (type === 'checkbox') {
    return (
      <div className={`field field-check${def.wide ? ' field-wide' : ''}`}>
        <label htmlFor={id}>
          <input {...common} type="checkbox" checked={Boolean(value)} onChange={(e) => onChange(def.name, e.target.checked)} />
          <span>{def.label}</span>
        </label>
        {def.hint && <span id={hintId} className="field-hint">{def.hint}</span>}
        {error && <span className="field-error">{error}</span>}
      </div>
    )
  }

  let input
  switch (type) {
    case 'textarea':
      input = (
        <textarea {...common} rows={4} placeholder={def.placeholder} value={(value as string) ?? ''}
          onChange={(e) => onChange(def.name, e.target.value)} />
      )
      break
    case 'select':
      input = <SelectInput def={def} common={common} value={value} onChange={onChange} />
      break
    case 'money':
      input = (
        <div className="input-suffix">
          <input {...common} type="text" inputMode="numeric" placeholder={def.placeholder ?? '0'}
            value={value === null || value === undefined || value === '' ? '' : new Intl.NumberFormat('fr-FR').format(Number(value))}
            onChange={(e) => {
              const digits = e.target.value.replace(/\D/g, '')
              onChange(def.name, digits === '' ? null : Number(digits))
            }} />
          <span>FCFA</span>
        </div>
      )
      break
    case 'percent':
    case 'number':
      input = (
        <div className={type === 'percent' ? 'input-suffix' : undefined}>
          <input {...common} type="number" step={type === 'percent' ? '0.001' : '1'} inputMode="decimal"
            placeholder={def.placeholder} value={value === null || value === undefined ? '' : String(value)}
            onChange={(e) => onChange(def.name, e.target.value === '' ? null : Number(e.target.value))} />
          {type === 'percent' && <span>%</span>}
        </div>
      )
      break
    case 'file':
      input = <FileInput def={def} value={value as number | null} current={currentFile} onChange={onChange} />
      break
    default: {
      const listId = def.suggestions ? `${id}-list` : undefined
      input = (
        <>
          <input {...common} type={type} list={listId} placeholder={def.placeholder} autoComplete={def.autoComplete}
            inputMode={def.inputMode} value={(value as string) ?? ''}
            onChange={(e) => onChange(def.name, e.target.value)} />
          {listId && (
            <datalist id={listId}>
              {def.suggestions!.map((s) => <option key={s} value={s} />)}
            </datalist>
          )}
        </>
      )
    }
  }

  return (
    <div className={`field${def.wide ? ' field-wide' : ''}${error ? ' has-error' : ''}`}>
      <label htmlFor={id}>
        {def.label}
        {def.required && <span className="req" aria-hidden="true"> *</span>}
      </label>
      {input}
      {def.action && (
        <button type="button" className="field-action" onClick={def.action.onClick}>
          <Icon name="plus" /> {def.action.label}
        </button>
      )}
      {def.hint && <span id={hintId} className="field-hint">{def.hint}</span>}
      {error && <span className="field-error" role="alert">{error}</span>}
    </div>
  )
}

function SelectInput({ def, common, value, onChange }: {
  def: FieldDef
  common: Record<string, unknown>
  value: unknown
  onChange: FieldProps['onChange']
}) {
  const remote = useOptions<Record<string, unknown>>(def.optionsFrom?.endpoint ?? '', Boolean(def.optionsFrom))
  const options = def.options ?? (remote.data ?? []).map((row) => ({ value: row.id as number, label: def.optionsFrom!.label(row) }))

  return (
    <select {...common} value={value === null || value === undefined ? '' : String(value)}
      onChange={(e) => {
        const raw = e.target.value
        const match = options.find((o) => String(o.value) === raw)
        onChange(def.name, raw === '' ? null : (match?.value ?? raw))
      }}>
      <option value="">{remote.isLoading ? 'Chargement…' : (def.emptyLabel ?? '— Choisir —')}</option>
      {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
    </select>
  )
}

/** Téléversement immédiat ; le formulaire garde l'identifiant du fichier. */
function FileInput({ def, value, current, onChange }: {
  def: FieldDef
  value: number | null
  current?: StoredFile | null
  onChange: FieldProps['onChange']
}) {
  const ref = useRef<HTMLInputElement>(null)
  const [file, setFile] = useState<StoredFile | null>(current && current.id === value ? current : null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const shown = value ? file : null

  return (
    <div className="file-input">
      {shown ? (
        <div className="file-chip">
          <Icon name="paperclip" />
          <a href={shown.url} target="_blank" rel="noopener">{shown.original_name}</a>
          <button type="button" className="btn btn-ghost icon-btn" aria-label="Retirer le fichier"
            onClick={() => { setFile(null); onChange(def.name, null) }}>
            <Icon name="close" />
          </button>
        </div>
      ) : (
        <button type="button" className="btn btn-block file-btn" disabled={busy} onClick={() => ref.current?.click()}>
          <Icon name="paperclip" /> {busy ? 'Envoi en cours…' : 'Joindre un fichier ou une photo'}
        </button>
      )}
      <input ref={ref} type="file" hidden accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,.xls,.xlsx,image/*"
        onChange={async (e) => {
          const picked = e.target.files?.[0]
          e.target.value = ''
          if (!picked) return
          setBusy(true)
          setError(null)
          try {
            const stored = await uploadFile(picked)
            setFile(stored)
            onChange(def.name, stored.id)
          } catch (err) {
            setError(errorMessage(err))
          } finally {
            setBusy(false)
          }
        }} />
      {error && <span className="field-error" role="alert">{error}</span>}
    </div>
  )
}
