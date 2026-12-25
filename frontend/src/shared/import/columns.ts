/**
 * Correspondance entre les colonnes d'un tableau importé et les champs d'un article,
 * devinée d'après les titres (« Désignation », « Qté », « Prix unitaire »…) puis retenue pour la fois suivante.
 */
import type { Grid } from './readTable'

export type Target =
  | 'ignore' | 'designation' | 'unit' | 'quantity' | 'unit_price' | 'origin'
  | 'delivery_time' | 'requested_spec' | 'proposed_spec'

export const TARGETS: { value: Target; label: string }[] = [
  { value: 'ignore', label: '— Ignorer —' },
  { value: 'designation', label: 'Désignation' },
  { value: 'unit', label: 'Conditionnement / unité' },
  { value: 'quantity', label: 'Quantité' },
  { value: 'unit_price', label: 'Prix unitaire' },
  { value: 'origin', label: 'Origine' },
  { value: 'delivery_time', label: 'Délai' },
  { value: 'requested_spec', label: 'Spécifications demandées' },
  { value: 'proposed_spec', label: 'Spécifications proposées' },
]

export const norm = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim()

/** Titre de colonne reconnu, ou null. L'ordre compte : « prix total » est ignoré avant « prix ». */
function fromTitle(title: string): Target | null {
  const t = norm(title)
  if (!t) return null
  if (/^(n|no|n°|n o|numero|num|item|items|ordre|rang|#)\.?$/.test(t) || /^n ?°/.test(t)) return 'ignore'
  if (/montant|total|prix total|valeur/.test(t)) return 'ignore'
  if (/specification|caracteristique|prescription/.test(t)) return /propos|offert/.test(t) ? 'proposed_spec' : 'requested_spec'
  if (/designation|libelle|article|produit|description|intitule|objet|denomination/.test(t)) return 'designation'
  if (/quantite|qte|qty|nombre|nbre|quant/.test(t)) return 'quantity'
  if (/prix unitaire|p\.? ?u\b|^pu\b|prix/.test(t)) return 'unit_price'
  if (/conditionnement|unite|cond\b|udm|presentation|emballage|mesure/.test(t)) return 'unit'
  if (/origine|pays|provenance|fabrication/.test(t)) return 'origin'
  if (/delai/.test(t)) return 'delivery_time'
  if (/marque|fabricant|reference/.test(t)) return 'ignore'
  return null
}

const MEMORY = 'sm.import.columns'

function memory(): Record<string, Target> {
  try {
    return JSON.parse(localStorage.getItem(MEMORY) ?? '{}')
  } catch {
    return {}
  }
}

/** Retient les choix faits pour des titres non reconnus d'office (« Libellé article » → désignation…). */
export function remember(titles: string[], mapping: Target[]) {
  try {
    const m = memory()
    titles.forEach((t, i) => { if (norm(t) && mapping[i]) m[norm(t)] = mapping[i] })
    localStorage.setItem(MEMORY, JSON.stringify(m))
  } catch { /* stockage indisponible : sans importance */ }
}

/** Ligne de titres parmi les premières lignes : celle qui a le plus de titres reconnus (au moins deux). */
export function findHeader(grid: Grid): number {
  const mem = memory()
  let best = -1
  let score = 1
  grid.slice(0, 12).forEach((row, i) => {
    const s = row.filter((c) => {
      const t = mem[norm(c)] ?? fromTitle(c)
      return t && t !== 'ignore'
    }).length
    if (s > score) { score = s; best = i }
  })
  return best
}

const isNumber = (s: string) => /^[\d\s.,]+$/.test(s.replace(/\u00a0/g, ' ').trim()) && /\d/.test(s)

/** Correspondance proposée pour chaque colonne. */
export function guessMapping(grid: Grid, header: number): Target[] {
  const width = grid[0]?.length ?? 0
  const mem = memory()
  const body = grid.slice(header + 1)
  const mapping: Target[] = Array.from({ length: width }, (_, i) => {
    if (header < 0) return 'ignore'
    const title = grid[header][i] ?? ''
    return mem[norm(title)] ?? fromTitle(title) ?? 'ignore'
  })

  // Une seule colonne par champ : on garde la première.
  const seen = new Set<Target>()
  mapping.forEach((t, i) => {
    if (t === 'ignore') return
    if (seen.has(t)) mapping[i] = 'ignore'
    seen.add(t)
  })

  // Pas de titres reconnus : la colonne au texte le plus long est la désignation, la première colonne de nombres après elle la quantité.
  if (!seen.has('designation') && width) {
    const avg = (i: number) => body.reduce((s, r) => s + (isNumber(r[i] ?? '') ? 0 : (r[i] ?? '').length), 0) / Math.max(1, body.length)
    const d = Array.from({ length: width }, (_, i) => i).filter((i) => mapping[i] === 'ignore').sort((a, b) => avg(b) - avg(a))[0]
    if (d !== undefined) mapping[d] = 'designation'
    if (!seen.has('quantity')) {
      const numeric = (i: number) => body.filter((r) => isNumber(r[i] ?? '')).length >= body.length * 0.6
      const q = Array.from({ length: width }, (_, i) => i).find((i) => i > (d ?? -1) && mapping[i] === 'ignore' && numeric(i))
      if (q !== undefined) mapping[q] = 'quantity'
    }
  }
  return mapping
}

/** « 1 200 », « 1.200 », « 12,5 », « 100 boîtes » → nombre ; null si rien de lisible. */
export function parseQuantity(s: string): number | null {
  const m = s.replace(/\u00a0|\u202f/g, ' ').match(/\d[\d .,]*/)
  if (!m) return null
  let v = m[0].trim().replace(/ /g, '')
  if (/^\d{1,3}(\.\d{3})+$/.test(v)) v = v.replace(/\./g, '')
  else if (/^\d{1,3}(,\d{3})+$/.test(v) && !v.includes('.')) v = v.replace(/,/g, '')
  else v = v.replace(',', '.')
  const n = Number(v)
  return Number.isFinite(n) ? n : null
}

/** Prix en francs CFA, sans décimales : « 4 500 F », « 4.500 », « 4500,00 » → 4500. */
export function parsePrice(s: string): number | null {
  const q = parseQuantity(s.replace(/[,.]\d{1,2}(?!\d)/, ''))
  return q === null ? null : Math.round(q)
}
