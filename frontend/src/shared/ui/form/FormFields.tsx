import type { StoredFile } from '../../api/resources'
import { Field } from './Field'
import type { FieldDef, Values } from './fields'

/** Grille de champs : une colonne sur téléphone, deux sur ordinateur. */
export function FormFields({ fields, values, errors, onChange, item }: {
  fields: FieldDef[]
  values: Values
  errors: Record<string, string>
  onChange: (name: string, value: unknown) => void
  item?: Record<string, unknown> | null
}) {
  return (
    <div className="form-grid">
      {fields
        .filter((f) => !f.showIf || f.showIf(values))
        .map((f) => (
          <Field key={f.name} def={f} values={values} error={errors[f.name]} onChange={onChange}
            currentFile={f.fileRelation ? (item?.[f.fileRelation] as StoredFile | null) : undefined} />
        ))}
    </div>
  )
}
