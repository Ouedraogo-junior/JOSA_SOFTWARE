import { useImperativeHandle, useMemo, useRef, useState, type Ref } from 'react'
import { Icon } from '../../shared/ui/Icon'
import { useFieldCatalog } from './api'
import { chip, fromEditor, toEditor } from './fields'

export interface LetterEditorHandle {
  /** Texte avec les champs {{…}}. */
  body: () => string
}

/**
 * Éditeur d'une lettre ou d'un modèle (contenteditable).
 * Les champs du marché apparaissent comme des étiquettes : ils suivront les données du marché.
 * values : valeurs du marché (aperçu réel) ; sans values, on affiche le libellé de chaque champ (modèle).
 */
export function LetterEditor({ body, values, editorRef, onInput }: {
  body: string
  /** Appelé à chaque modification du texte (brouillon automatique). */
  onInput?: () => void
  values?: Record<string, string | null>
  editorRef: Ref<LetterEditorHandle>
}) {
  const el = useRef<HTMLDivElement>(null)
  const catalog = useFieldCatalog()
  const labels = useMemo(() => Object.fromEntries((catalog.data?.fields ?? []).flatMap((g) => g.fields.map((f) => [f.key, f.label]))), [catalog.data])

  const show = (key: string) => {
    if (values) {
      const v = values[key]
      return v ? { text: v } : { text: `[${labels[key] ?? key}]`, empty: true }
    }
    return { text: `«${labels[key] ?? key}»` }
  }
  // HTML de départ calculé une seule fois : l'éditeur garde ensuite la main sur son contenu.
  const [initial, setInitial] = useState<string | null>(null)
  if (initial === null && (values || catalog.data)) setInitial(toEditor(body, show))

  useImperativeHandle(editorRef, () => ({ body: () => (el.current ? fromEditor(el.current) : body) }), [body])

  const exec = (command: string, arg?: string) => {
    el.current?.focus()
    document.execCommand(command, false, arg)
  }

  if (initial === null) return <div className="resource-loading"><div className="spinner" /></div>

  return (
    <div className="letter-editor">
      <div className="editor-toolbar no-print" role="toolbar" aria-label="Mise en forme">
        <button type="button" title="Gras" onMouseDown={(e) => e.preventDefault()} onClick={() => exec('bold')}><b>G</b></button>
        <button type="button" title="Italique" onMouseDown={(e) => e.preventDefault()} onClick={() => exec('italic')}><i>I</i></button>
        <button type="button" title="Souligné" onMouseDown={(e) => e.preventDefault()} onClick={() => exec('underline')}><u>S</u></button>
        <button type="button" title="Liste à puces" onMouseDown={(e) => e.preventDefault()} onClick={() => exec('insertUnorderedList')}>• Liste</button>
        <button type="button" title="Liste numérotée" onMouseDown={(e) => e.preventDefault()} onClick={() => exec('insertOrderedList')}>1. Liste</button>
        <select aria-label="Insérer un champ" value="" onMouseDown={() => el.current?.focus()}
          onChange={(e) => {
            const key = e.target.value
            if (!key) return
            const s = show(key)
            exec('insertHTML', `${chip(key, s.text, s.empty)}&nbsp;`)
          }}>
          <option value="">+ Insérer un champ…</option>
          {catalog.data?.fields.map((g) => (
            <optgroup key={g.group} label={g.group}>
              {g.fields.map((f) => <option key={f.key} value={f.key}>{f.label}</option>)}
            </optgroup>
          ))}
        </select>
      </div>
      <div ref={el} className="doc-content editor-area" contentEditable suppressContentEditableWarning onInput={onInput}
        dangerouslySetInnerHTML={{ __html: initial }} />
      <p className="muted tiny no-print editor-help">
        <Icon name="info" className="icon icon-sm" /> Les étiquettes colorées sont des champs remplis automatiquement depuis le marché.
        Supprimez-en une pour écrire un texte fixe à la place.
      </p>
    </div>
  )
}
