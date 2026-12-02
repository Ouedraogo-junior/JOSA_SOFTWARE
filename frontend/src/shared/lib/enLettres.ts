/**
 * Montant en toutes lettres, en français (orthographe traditionnelle des documents administratifs) :
 * 7 670 000 → « sept millions six cent soixante-dix mille ».
 */
const UNITS = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
  'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf']
const TENS = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante']

function below100(n: number, plural: boolean): string {
  if (n < 20) return UNITS[n]
  const t = Math.floor(n / 10)
  const u = n % 10
  if (t <= 6) return TENS[t] + (u === 0 ? '' : u === 1 ? ' et un' : `-${UNITS[u]}`)
  if (t === 7) return 'soixante' + (u === 1 ? ' et onze' : `-${UNITS[10 + u]}`)
  // 80 à 99
  if (n === 80) return plural ? 'quatre-vingts' : 'quatre-vingt'
  return `quatre-vingt-${UNITS[n - 80]}`
}

/** « plural » : cent / quatre-vingts prennent un s en fin de nombre ou devant million(s), pas devant mille. */
function below1000(n: number, plural: boolean): string {
  const h = Math.floor(n / 100)
  const r = n % 100
  let out = ''
  if (h > 0) out = h === 1 ? 'cent' : `${UNITS[h]} cent${r === 0 && plural ? 's' : ''}`
  if (r > 0) out += (out ? ' ' : '') + below100(r, plural)
  return out
}

export function enLettres(value: number): string {
  let n = Math.round(Math.abs(value))
  if (n === 0) return 'zéro'
  const parts: string[] = []
  const scales: [number, string][] = [[1e9, 'milliard'], [1e6, 'million']]
  for (const [size, word] of scales) {
    const q = Math.floor(n / size)
    if (q > 0) {
      parts.push(`${below1000(q, true)} ${word}${q > 1 ? 's' : ''}`)
      n %= size
    }
  }
  const thousands = Math.floor(n / 1000)
  if (thousands > 0) {
    parts.push(thousands === 1 ? 'mille' : `${below1000(thousands, false)} mille`)
    n %= 1000
  }
  if (n > 0) parts.push(below1000(n, true))
  return (value < 0 ? 'moins ' : '') + parts.join(' ')
}
