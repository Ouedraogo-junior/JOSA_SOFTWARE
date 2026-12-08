/** Périodes des listes : bornes « du » et « au » (aaaa-mm-jj) envoyées à l'API. */
export const PERIODS = [
  { key: '', label: 'Toutes les dates' },
  { key: 'annee', label: 'Cette année' },
  { key: 'annee-1', label: "L'année dernière" },
  { key: '12mois', label: '12 derniers mois' },
  { key: 'trimestre', label: '3 derniers mois' },
] as const

const iso = (d: Date) => d.toLocaleDateString('en-CA')

export function periodRange(key: string | null): { from?: string; to?: string; label?: string } {
  const today = new Date()
  const y = today.getFullYear()
  const label = PERIODS.find((p) => p.key === key)?.label
  switch (key) {
    case 'annee': return { from: `${y}-01-01`, to: `${y}-12-31`, label }
    case 'annee-1': return { from: `${y - 1}-01-01`, to: `${y - 1}-12-31`, label }
    case '12mois': { const d = new Date(today); d.setFullYear(y - 1); d.setDate(d.getDate() + 1); return { from: iso(d), to: iso(today), label } }
    case 'trimestre': { const d = new Date(today); d.setMonth(d.getMonth() - 3); d.setDate(d.getDate() + 1); return { from: iso(d), to: iso(today), label } }
    default: return {}
  }
}
