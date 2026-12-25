import { draftAge } from '../lib/useDraft'
import { Icon } from './Icon'

/** « Une saisie non enregistrée a été retrouvée » : reprendre ou écarter. */
export function DraftBanner({ savedAt, onRestore, onDiscard, what = 'Une saisie non enregistrée' }: {
  savedAt: number
  onRestore: () => void
  onDiscard: () => void
  what?: string
}) {
  return (
    <div className="draft-banner" role="status">
      <Icon name="clock" />
      <span className="grow">{what} a été retrouvée ({draftAge(savedAt)}).</span>
      <button type="button" className="btn btn-sm btn-primary" onClick={onRestore}>Reprendre</button>
      <button type="button" className="btn btn-sm btn-ghost" onClick={onDiscard}>Écarter</button>
    </div>
  )
}
