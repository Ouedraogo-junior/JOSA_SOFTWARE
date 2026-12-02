/** Description déclarative d'un champ de formulaire. */
export type FieldType =
  | 'text'
  | 'textarea'
  | 'email'
  | 'tel'
  | 'number'
  | 'money'
  | 'percent'
  | 'date'
  | 'datetime-local'
  | 'select'
  | 'checkbox'
  | 'file'
  | 'password'
  | 'color'

export interface Option {
  value: string | number
  label: string
}

export type Values = Record<string, unknown>

export interface FieldDef {
  name: string
  label: string
  type?: FieldType
  required?: boolean
  hint?: string
  placeholder?: string
  /** Choix fixes pour un select. */
  options?: Option[]
  /** Choix chargés depuis une liste de l'API (banques, types de pièces…). */
  optionsFrom?: { endpoint: string; label: (row: Record<string, unknown>) => string }
  /** Petit bouton sous le champ (ex. « + Nouvelle autorité »). */
  action?: { label: string; onClick: () => void }
  /** Libellé du choix vide d'un select (par défaut « — Choisir — »). */
  emptyLabel?: string
  /** Suggestions proposées pendant la saisie (texte libre accepté). */
  suggestions?: string[]
  /** Occupe toute la largeur sur ordinateur. */
  wide?: boolean
  /** Affiché seulement si la condition est vraie. */
  showIf?: (values: Values) => boolean
  /** Pour un champ fichier : nom de la relation qui décrit le fichier joint (ex. « cv »). */
  fileRelation?: string
  autoComplete?: string
  inputMode?: 'numeric' | 'decimal' | 'text' | 'tel' | 'email'
}
