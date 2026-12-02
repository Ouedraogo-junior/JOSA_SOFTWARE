/** Formats d'affichage communs (FCFA, dates, pourcentages). */

const money = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 })
const number = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 })
const date = new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })

/** 1 250 000 FCFA */
export function fcfa(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—'
  return `${money.format(value)} FCFA`
}

export function num(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—'
  return number.format(value)
}

/** 2026-12-02 → 02/12/2026 */
export function frDate(value: string | null | undefined): string {
  if (!value) return '—'
  const d = new Date(value.length === 10 ? `${value}T00:00:00` : value)
  return Number.isNaN(d.getTime()) ? '—' : date.format(d)
}

/** « dans 5 jours », « il y a 3 jours », « aujourd'hui » */
export function relativeDays(days: number | null | undefined): string {
  if (days === null || days === undefined) return ''
  if (days === 0) return "aujourd'hui"
  if (days > 0) return days === 1 ? 'demain' : `dans ${days} jours`
  return days === -1 ? 'hier' : `il y a ${-days} jours`
}

/** Date du jour au format AAAA-MM-JJ (heure locale). */
export function todayIso(): string {
  return new Date().toLocaleDateString('en-CA')
}
