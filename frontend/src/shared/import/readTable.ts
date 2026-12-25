/**
 * Lecture d'un tableau, quelle que soit sa source : copier-coller depuis Word, Excel ou un PDF,
 * ou fichier .xlsx, .csv, .docx ou .pdf. Le résultat est toujours une grille de textes (lignes × cellules).
 * Tout se fait dans le navigateur : rien n'est envoyé au serveur.
 */
import { unzipSync, strFromU8 } from 'fflate'

export type Grid = string[][]

export class ImportError extends Error {}

const clean = (s: string) => s.replace(/\u00a0/g, ' ').replace(/[ \t]+/g, ' ').replace(/ *\n */g, '\n').trim()

/** Supprime les lignes vides et égalise le nombre de colonnes. */
export function tidy(grid: Grid): Grid {
  const rows = grid.map((r) => r.map(clean)).filter((r) => r.some((c) => c !== ''))
  const width = Math.max(0, ...rows.map((r) => r.length))
  // Colonnes entièrement vides retirées (fréquentes dans les tableaux Word et PDF).
  const used = Array.from({ length: width }, (_, i) => rows.some((r) => (r[i] ?? '') !== ''))
  return rows.map((r) => Array.from({ length: width }, (_, i) => r[i] ?? '').filter((_, i) => used[i]))
}

/* ----- Copier-coller ----- */

/** Contenu collé : le tableau HTML (Word, Excel, navigateur) s'il y en a un, sinon le texte. */
export function readClipboard(data: DataTransfer): Grid {
  const html = data.getData('text/html')
  if (html && /<table/i.test(html)) {
    const grid = readHtml(html)
    if (grid.length) return grid
  }
  return readText(data.getData('text/plain'))
}

/** Le plus grand tableau d'un fragment HTML, en tenant compte des cellules fusionnées. */
export function readHtml(html: string): Grid {
  const doc = new DOMParser().parseFromString(html, 'text/html')
  const tables = Array.from(doc.querySelectorAll('table')).filter((t) => !t.querySelector('table'))
  if (!tables.length) return []
  // Word coupe souvent un long tableau en plusieurs : on garde ceux qui ont le même nombre de colonnes que le plus grand.
  const grids = tables.map(htmlTable).map(tidy)
  return mergeSimilar(grids)
}

function htmlTable(table: HTMLTableElement): Grid {
  const grid: Grid = []
  Array.from(table.rows).forEach((tr, r) => {
    grid[r] ??= []
    let c = 0
    Array.from(tr.cells).forEach((cell) => {
      while (grid[r][c] !== undefined) c++
      const text = cellText(cell)
      const cs = Math.max(1, cell.colSpan || 1)
      const rs = Math.max(1, cell.rowSpan || 1)
      for (let dr = 0; dr < rs; dr++) {
        grid[r + dr] ??= []
        for (let dc = 0; dc < cs; dc++) grid[r + dr][c + dc] = dr === 0 && dc === 0 ? text : ''
      }
      c += cs
    })
  })
  return grid.map((row) => Array.from(row, (v) => v ?? ''))
}

function cellText(el: Element): string {
  const parts: string[] = []
  const walk = (n: Node) => {
    if (n.nodeType === Node.TEXT_NODE) parts.push(n.textContent ?? '')
    else if (n instanceof Element) {
      if (n.tagName === 'BR') parts.push('\n')
      const block = /^(P|DIV|LI|H\d)$/.test(n.tagName)
      if (block && parts.length) parts.push('\n')
      n.childNodes.forEach(walk)
    }
  }
  walk(el)
  return clean(parts.join('').replace(/\n{2,}/g, '\n'))
}

/** Texte tabulé (Excel), ou CSV avec « ; » ou « , ». Les guillemets d'Excel (cellules sur plusieurs lignes) sont gérés. */
export function readText(text: string): Grid {
  const sample = text.slice(0, 4000)
  const sep = sample.includes('\t') ? '\t' : (sample.split(';').length >= sample.split(',').length ? ';' : ',')
  const rows: Grid = [[]]
  let cell = ''
  let quoted = false
  for (let i = 0; i < text.length; i++) {
    const ch = text[i]
    if (quoted) {
      if (ch === '"' && text[i + 1] === '"') { cell += '"'; i++ }
      else if (ch === '"') quoted = false
      else cell += ch
    } else if (ch === '"' && cell === '') quoted = true
    else if (ch === sep) { rows[rows.length - 1].push(cell); cell = '' }
    else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && text[i + 1] === '\n') i++
      rows[rows.length - 1].push(cell); cell = ''
      rows.push([])
    } else cell += ch
  }
  rows[rows.length - 1].push(cell)
  return tidy(rows)
}

/** Assemble les tableaux qui ont le même nombre de colonnes que le plus long (tableau coupé en plusieurs morceaux). */
function mergeSimilar(grids: Grid[]): Grid {
  const usable = grids.filter((g) => g.length && g[0].length >= 2)
  if (!usable.length) return grids.sort((a, b) => b.length - a.length)[0] ?? []
  const main = usable.reduce((a, b) => (b.length > a.length ? b : a))
  const width = main[0].length
  return usable.filter((g) => g[0].length === width).flat()
}

/* ----- Fichiers ----- */

export async function readFile(file: File): Promise<Grid> {
  const name = file.name.toLowerCase()
  if (/\.(xls|doc)$/.test(name)) {
    throw new ImportError('Ancien format Office (.xls, .doc) : enregistrez le fichier en .xlsx ou .docx, ou copiez-collez le tableau.')
  }
  if (name.endsWith('.csv') || name.endsWith('.txt')) return readText(await file.text())
  const buf = new Uint8Array(await file.arrayBuffer())
  if (name.endsWith('.xlsx') || name.endsWith('.xlsm')) return readXlsx(buf)
  if (name.endsWith('.docx')) return readDocx(buf)
  if (name.endsWith('.pdf')) return readPdf(buf)
  throw new ImportError('Format non pris en charge. Utilisez un fichier Excel (.xlsx), Word (.docx), PDF ou CSV.')
}

function unzip(buf: Uint8Array): Record<string, Uint8Array> {
  try {
    return unzipSync(buf)
  } catch {
    throw new ImportError('Fichier illisible ou abîmé.')
  }
}

const xml = (s: string) => new DOMParser().parseFromString(s, 'application/xml')
/** Éléments par nom local (les fichiers Office utilisent des espaces de noms). */
const all = (el: Element | Document, local: string) => Array.from(el.getElementsByTagNameNS('*', local))
const kids = (el: Element, local: string) => Array.from(el.children).filter((c) => c.localName === local)

/** Excel : la première feuille qui contient des données. */
export function readXlsx(buf: Uint8Array): Grid {
  const files = unzip(buf)
  const text = (p: string) => (files[p] ? strFromU8(files[p]) : null)
  const shared = text('xl/sharedStrings.xml')
  const strings = shared
    ? all(xml(shared), 'si').map((si) => all(si, 't').map((t) => t.textContent ?? '').join(''))
    : []

  const book = xml(text('xl/workbook.xml') ?? '')
  const rels = xml(text('xl/_rels/workbook.xml.rels') ?? '')
  const targets = Object.fromEntries(all(rels, 'Relationship').map((r) => [r.getAttribute('Id'), r.getAttribute('Target') ?? '']))
  const sheets = all(book, 'sheet').map((s) => {
    const id = s.getAttribute('r:id') ?? s.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
    const target = (targets[id ?? ''] ?? '').replace(/^\/?xl\//, '').replace(/^\//, '')
    return `xl/${target}`
  })
  const paths = sheets.length ? sheets : Object.keys(files).filter((p) => /^xl\/worksheets\/sheet\d+\.xml$/.test(p)).sort()

  for (const path of paths) {
    const src = text(path)
    if (!src) continue
    const grid: Grid = []
    all(xml(src), 'row').forEach((row, ri) => {
      const r = Number(row.getAttribute('r') ?? ri + 1) - 1
      grid[r] ??= []
      kids(row, 'c').forEach((c, ci) => {
        const ref = c.getAttribute('r')
        const col = ref ? colIndex(ref) : ci
        const t = c.getAttribute('t')
        const v = kids(c, 'v')[0]?.textContent ?? ''
        let value = v
        if (t === 's') value = strings[Number(v)] ?? ''
        else if (t === 'inlineStr') value = all(c, 't').map((x) => x.textContent ?? '').join('')
        else if (t === 'b') value = v === '1' ? 'VRAI' : 'FAUX'
        else if (v && !t) value = String(Number(Number(v).toPrecision(12)))
        grid[r][col] = value
      })
    })
    const out = tidy(Array.from(grid, (row) => Array.from(row ?? [], (v) => v ?? '')))
    if (out.length) return out
  }
  throw new ImportError('Aucune donnée trouvée dans le classeur.')
}

function colIndex(ref: string): number {
  const letters = ref.match(/^[A-Z]+/)?.[0] ?? 'A'
  return letters.split('').reduce((n, ch) => n * 26 + ch.charCodeAt(0) - 64, 0) - 1
}

/** Word : les tableaux du document (un tableau coupé en plusieurs morceaux est réassemblé). */
export function readDocx(buf: Uint8Array): Grid {
  const files = unzip(buf)
  const src = files['word/document.xml']
  if (!src) throw new ImportError('Document Word illisible.')
  const body = xml(strFromU8(src))
  const tables = all(body, 'tbl').filter((t) => !t.parentElement?.closest('tbl') && !all(t, 'tbl').length)
  if (!tables.length) throw new ImportError('Aucun tableau trouvé dans ce document Word.')

  const grids = tables.map((tbl) => {
    const grid: Grid = []
    const merged: Record<number, number> = {} // colonne -> ligne d'origine d'une fusion verticale
    kids(tbl, 'tr').forEach((tr, r) => {
      const row: string[] = []
      let c = 0
      kids(tr, 'tc').forEach((tc) => {
        const pr = kids(tc, 'tcPr')[0]
        const span = Number(pr && kids(pr, 'gridSpan')[0]?.getAttribute('w:val')) || 1
        const vMerge = pr && kids(pr, 'vMerge')[0]
        const text = kids(tc, 'p').map(paragraph).join('\n')
        if (vMerge && vMerge.getAttribute('w:val') !== 'restart') {
          row[c] = '' // suite d'une cellule fusionnée verticalement
        } else {
          row[c] = text
          if (vMerge) merged[c] = r
        }
        for (let k = 1; k < span; k++) row[c + k] = ''
        c += span
      })
      grid.push(row)
    })
    return tidy(grid)
  })
  return mergeSimilar(grids)
}

function paragraph(p: Element): string {
  let out = ''
  const walk = (n: Element) => {
    for (const ch of Array.from(n.children)) {
      if (ch.localName === 't') out += ch.textContent ?? ''
      else if (ch.localName === 'tab') out += ' '
      else if (ch.localName === 'br' || ch.localName === 'cr') out += '\n'
      else if (ch.localName !== 'pPr' && ch.localName !== 'rPr') walk(ch)
    }
  }
  walk(p)
  return out
}

/* ----- PDF ----- */

type Piece = { x: number; y: number; w: number; h: number; s: string; page: number }

const HEADER_WORDS = /d[ée]signation|libell[ée]|quantit[ée]|qt[ée]|prix|conditionnement|unit[ée]/i

/**
 * PDF : on reconstitue les lignes d'après la position des mots, puis les colonnes d'après la ligne de titres
 * (celle qui contient « Désignation », « Quantité »…). Fonctionne pour les PDF qui contiennent du texte,
 * pas pour les documents scannés.
 */
export async function readPdf(buf: Uint8Array): Promise<Grid> {
  const pdfjs = await import('pdfjs-dist')
  const worker = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default
  pdfjs.GlobalWorkerOptions.workerSrc = worker
  let pdf
  try {
    pdf = await pdfjs.getDocument({ data: buf }).promise
  } catch {
    throw new ImportError('PDF illisible ou protégé.')
  }
  const pieces: Piece[] = []
  for (let p = 1; p <= pdf.numPages; p++) {
    const page = await pdf.getPage(p)
    const content = await page.getTextContent()
    for (const it of content.items) {
      if (!('str' in it) || !it.str.trim()) continue
      const [, , , d, e, f] = it.transform as number[]
      pieces.push({ x: e, y: f, w: it.width, h: Math.abs(d) || it.height || 10, s: it.str, page: p })
    }
  }
  if (!pieces.length) {
    throw new ImportError('Ce PDF ne contient pas de texte (document scanné). Copiez-collez le tableau ou saisissez-le depuis Word ou Excel.')
  }
  return pdfGrid(pieces)
}

/** Regroupe les morceaux de texte en lignes (même hauteur), de haut en bas, page par page. */
function toLines(pieces: Piece[]) {
  const sorted = [...pieces].sort((a, b) => a.page - b.page || b.y - a.y || a.x - b.x)
  const lines: { page: number; y: number; h: number; items: Piece[] }[] = []
  for (const p of sorted) {
    const last = lines[lines.length - 1]
    if (last && last.page === p.page && Math.abs(last.y - p.y) <= Math.max(2.5, p.h * 0.45)) last.items.push(p)
    else lines.push({ page: p.page, y: p.y, h: p.h, items: [p] })
  }
  lines.forEach((l) => l.items.sort((a, b) => a.x - b.x))
  return lines
}

/** Morceaux d'une ligne séparés par un espace assez large : une cellule chacun. */
function cellsOf(items: Piece[]) {
  const cells: { x0: number; x1: number; s: string }[] = []
  for (const it of items) {
    const last = cells[cells.length - 1]
    const gap = last ? it.x - last.x1 : Infinity
    if (last && gap < Math.max(6, it.h * 0.9)) {
      last.s += (gap > it.h * 0.15 ? ' ' : '') + it.s
      last.x1 = it.x + it.w
    } else cells.push({ x0: it.x, x1: it.x + it.w, s: it.s })
  }
  return cells
}

export function pdfGrid(pieces: Piece[]): Grid {
  const lines = toLines(pieces)
  const headerIndex = lines.findIndex((l) => {
    const text = l.items.map((i) => i.s).join(' ')
    return (text.match(new RegExp(HEADER_WORDS.source, 'gi')) ?? []).length >= 2
  })

  // Bornes des colonnes : cellules de la ligne de titres, sinon positions les plus fréquentes.
  let starts: number[]
  let headerText = ''
  if (headerIndex >= 0) {
    const cells = cellsOf(lines[headerIndex].items)
    starts = cells.map((c) => c.x0)
    headerText = cells.map((c) => c.s).join('|')
  } else {
    const counts = new Map<number, number>()
    lines.forEach((l) => cellsOf(l.items).forEach((c) => {
      const k = Math.round(c.x0 / 8) * 8
      counts.set(k, (counts.get(k) ?? 0) + 1)
    }))
    const min = Math.max(3, lines.length * 0.25)
    starts = [...counts.entries()].filter(([, n]) => n >= min).map(([x]) => x).sort((a, b) => a - b)
    if (!starts.length) starts = [0]
  }
  const column = (x: number) => {
    let col = 0
    starts.forEach((s, i) => { if (x >= s - 4) col = i })
    return col
  }

  const rows: { cells: string[]; page: number; y: number; h: number }[] = []
  const body = headerIndex >= 0 ? lines.slice(headerIndex) : lines
  body.forEach((line, i) => {
    const cells = Array(starts.length).fill('') as string[]
    cellsOf(line.items).forEach((c) => {
      const k = column(c.x0 + 1)
      cells[k] = cells[k] ? `${cells[k]} ${c.s}` : c.s
    })
    if (headerIndex >= 0 && i > 0 && cells.join('|') === headerText) return // titres répétés en haut de page
    const prev = rows[rows.length - 1]
    const filled = cells.filter(Boolean).length
    // Suite d'une cellule sur plusieurs lignes : peu de cellules remplies, pas de numéro, juste sous la ligne précédente.
    const close = prev && prev.page === line.page && prev.y - line.y < line.h * 2.6
    const continuation = prev && close && i > (headerIndex >= 0 ? 1 : 0)
      && (filled <= Math.max(1, Math.floor(starts.length / 3)) || (!cells[0] && /^\d+$/.test(prev.cells[0])))
      && !/^\d+[.)]?$/.test(cells[0])
    if (continuation) {
      cells.forEach((v, k) => { if (v) prev.cells[k] = prev.cells[k] ? `${prev.cells[k]}\n${v}` : v })
      prev.y = line.y
    } else rows.push({ cells, page: line.page, y: line.y, h: line.h })
  })
  return tidy(rows.map((r) => r.cells))
}
