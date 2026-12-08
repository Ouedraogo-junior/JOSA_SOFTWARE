import { FormFields } from '../../../shared/ui/form/FormFields'
import type { Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { EXPENSE_STATE } from '../api'
import { EXTERNAL } from './external'

/** Rubriques fournisseur, transport, douane, livraison ; l'état de la dépense de chaque coût est affiché. */
export function ExternalBlocks({ values, onChange, expenses, errors = {}, disabled }: {
  values: Values
  onChange: (name: string, value: unknown) => void
  expenses: Record<string, { status: string; amount: number }>
  errors?: Record<string, string>
  disabled?: boolean
}) {
  return (
    <div className="ext-blocks">
      <div className="note note-info">
        <Icon name="globe" />
        <div>Produits commandés à l'extérieur. Chaque coût (achat, transport, douane) devient une dépense soumise à validation.
          La livraison au client se fait ensuite comme une livraison locale.</div>
      </div>
      {EXTERNAL.map((b) => {
        const exp = b.code ? expenses[b.code] : undefined
        return (
          <fieldset key={b.key} className="ext-block" disabled={disabled}>
            <div className="ext-block-h">
              <b>{b.title}</b>
              {exp && <span className={`badge badge-dot ${EXPENSE_STATE[exp.status].tone}`}>{EXPENSE_STATE[exp.status].label}</span>}
            </div>
            <FormFields fields={b.fields} values={values} errors={errors} onChange={onChange} />
          </fieldset>
        )
      })}
    </div>
  )
}
