/** Une offre du tableau des soumissionnaires. */
export interface Offer {
  key: string
  name: string
  self: boolean
  amount: number | null
}

export interface Analysis {
  ranked: (Offer & { amount: number; rank: number; gapMinPct: number })[]
  count: number
  average: number
  min: number
  self: null | {
    amount: number
    rank: number
    gapAverage: number
    gapAveragePct: number
    gapMin: number
    gapMinPct: number
    below: boolean
  }
}

/**
 * Analyse de l'ouverture des plis (cahier des charges v0.2) : classement du moins cher au plus cher,
 * moyenne de toutes les offres, écart de notre offre à la moyenne et au moins-disant.
 * selfAmount : montant simulé pour notre offre (sinon celui du tableau).
 */
export function analyse(offers: Offer[], selfAmount?: number | null): Analysis {
  const valid = offers
    .map((o) => (o.self && selfAmount !== undefined ? { ...o, amount: selfAmount } : o))
    .filter((o): o is Offer & { amount: number } => !!o.amount && o.amount > 0)
  const sorted = [...valid].sort((a, b) => a.amount - b.amount || Number(b.self) - Number(a.self))
  const count = sorted.length
  const min = count ? sorted[0].amount : 0
  const average = count ? sorted.reduce((s, o) => s + o.amount, 0) / count : 0
  const ranked = sorted.map((o, i) => ({ ...o, rank: i + 1, gapMinPct: min ? (o.amount / min - 1) * 100 : 0 }))
  const me = ranked.find((o) => o.self)

  return {
    ranked,
    count,
    average,
    min,
    self: me ? {
      amount: me.amount,
      rank: me.rank,
      gapAverage: me.amount - average,
      gapAveragePct: average ? (me.amount / average - 1) * 100 : 0,
      gapMin: me.amount - min,
      gapMinPct: me.gapMinPct,
      below: me.amount <= average,
    } : null,
  }
}

export const pct = (v: number) => `${v > 0 ? '+' : v < 0 ? '−' : ''}${Math.abs(v).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} %`
