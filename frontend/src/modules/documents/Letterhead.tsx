import type { Branding } from './api'
import { contacts, ids, lines } from './letterheadHtml'

/**
 * Papier à en-tête généré : composé à partir du logo, des informations et des couleurs de la structure,
 * selon un des trois modèles (classique, bandeau, centré). Aucune image à préparer.
 */

export function GeneratedHeader({ b }: { b: Branding }) {
  const brand = b.brand_color ?? '#0b2d63'
  const accent = b.accent_color ?? '#f07f0a'
  const t = b.letterhead_template ?? 'classique'
  const style = { ['--lh-brand' as string]: brand, ['--lh-accent' as string]: accent }
  const logo = b.logo_url ? <img className="glh-logo" src={b.logo_url} alt="" /> : null
  const name = <b className="glh-name">{b.name}{b.legal_form && !b.name.toUpperCase().includes(b.legal_form.toUpperCase()) ? ` ${b.legal_form}` : ''}</b>

  if (t === 'bandeau') {
    return (
      <div className="glh glh-bandeau" style={style}>
        <div className="glh-band">
          {logo && <span className="glh-logo-wrap">{logo}</span>}
          <div className="glh-text">
            {name}
            {lines(b).length > 0 && <span className="glh-tag">{lines(b).join(' · ')}</span>}
          </div>
        </div>
        {ids(b).length > 0 && <div className="glh-ids">{ids(b).join('   |   ')}</div>}
      </div>
    )
  }
  if (t === 'centre') {
    return (
      <div className="glh glh-centre" style={style}>
        {logo}
        {name}
        {lines(b).length > 0 && <span className="glh-tag">{lines(b).join(' · ')}</span>}
        {ids(b).length > 0 && <span className="glh-ids">{ids(b).join('   |   ')}</span>}
      </div>
    )
  }
  return (
    <div className="glh glh-classique" style={style}>
      {logo}
      <div className="glh-text">
        {name}
        {lines(b).map((l) => <span key={l} className="glh-tag-line">{l}</span>)}
      </div>
      {ids(b).length > 0 && <div className="glh-ids">{ids(b).map((x) => <span key={x}>{x}</span>)}</div>}
    </div>
  )
}

export function GeneratedFooter({ b }: { b: Branding }) {
  const style = { ['--lh-brand' as string]: b.brand_color ?? '#0b2d63', ['--lh-accent' as string]: b.accent_color ?? '#f07f0a' }
  const t = b.letterhead_template ?? 'classique'
  if (contacts(b).length === 0) return null
  return <div className={`glf glf-${t}`} style={style}>{contacts(b).join('   •   ')}</div>
}
