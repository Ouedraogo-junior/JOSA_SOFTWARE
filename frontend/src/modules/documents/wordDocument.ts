/**
 * Construction d'un vrai fichier Word (.docx) à partir d'un document du logiciel.
 *
 * Le document est décrit une seule fois, côté serveur, en HTML (mêmes balises et classes que l'aperçu).
 * Ici, chaque balise est traduite en élément Word : paragraphes, listes numérotées, tableaux à largeurs fixes,
 * en-tête et pied de page Word (répétés sur chaque page), sauts de section entre les pièces d'une offre.
 */
import {
  AlignmentType, BorderStyle, Document, Footer, Header, HeightRule, HorizontalPositionRelativeFrom, ImageRun, LevelFormat,
  Packer, Paragraph, ShadingType, Table, TableCell, TableLayoutType, TableRow, TextRun, TextWrappingType, VerticalAlignSection,
  VerticalAlignTable, VerticalPositionRelativeFrom, WidthType,
  type IBorderOptions, type IParagraphOptions, type IRunOptions, type ISectionOptions, type ITableCellOptions,
} from 'docx'
import type { Branding, DocResponse, DocSection } from './api'
import { addRows } from './invoiceFill'
import { contacts, ids, lines } from './letterheadText'

type Block = Paragraph | Table
type Align = (typeof AlignmentType)[keyof typeof AlignmentType]
type Picture = { data: Uint8Array; type: 'png' | 'jpg'; width: number; height: number }

/* ----- Unités : 1 mm = 56,7 twips (positions, largeurs), 9525 EMU = 1 px à 96 ppp (images) ----- */
const mm = (v: number) => Math.round(v * 56.693)
const pt = (v: number) => Math.round(v * 20)
const px = (v: number) => Math.round((v * 96) / 25.4)
const emu = (v: number) => Math.round(v * 36000)
const PAGE = { width: 210, height: 297 }

const NONE: IBorderOptions = { style: BorderStyle.NONE, size: 0, color: 'auto' }
const NO_BORDERS = { top: NONE, bottom: NONE, left: NONE, right: NONE }
const line = (color: string, size = 4): IBorderOptions => ({ style: BorderStyle.SINGLE, size, color })
const hex = (c: string | null | undefined, fallback: string) => (/^#[0-9a-f]{6}$/i.test(c ?? '') ? c! : fallback).slice(1).toUpperCase()

/** Mise en forme héritée par les textes et paragraphes d'un bloc. */
interface Style {
  size: number // points
  line: number // interligne Word (240 = simple)
  after: number // points après chaque paragraphe
  align?: Align
  bold?: boolean
  italics?: boolean
  underline?: boolean
  color?: string
  font?: string
  indentLeft?: number
  firstLine?: number
  spacing?: number
  keepNext?: boolean
}

const TEXT: Style = { size: 10.5, line: 300, after: 9 }
const INVOICE: Style = { size: 9.5, line: 264, after: 0 }

/* ----- Textes ----- */

function run(text: string, s: Style, extra: Partial<IRunOptions> = {}): TextRun {
  return new TextRun({
    text, size: Math.round(s.size * 2), font: s.font, bold: s.bold, italics: s.italics, color: s.color,
    underline: s.underline ? {} : undefined, characterSpacing: s.spacing, ...extra,
  })
}

const INLINE = new Set(['B', 'STRONG', 'I', 'EM', 'U', 'SPAN', 'BR', 'A', 'SMALL', 'SUB', 'SUP', 'FONT'])
const isInline = (n: Node) => n.nodeType === Node.TEXT_NODE || (n instanceof Element && INLINE.has(n.tagName))

/** Textes d'une suite de nœuds en ligne ; les espaces multiples du HTML sont réduits, comme à l'écran. */
function runs(nodes: Node[], style: Style): TextRun[] {
  const out: TextRun[] = []
  let pending = true // début de ligne : pas d'espace en tête
  const walk = (n: Node, s: Style, highlight: boolean) => {
    if (n.nodeType === Node.TEXT_NODE) {
      let text = (n.textContent ?? '').replace(/[ \t\r\n]+/g, ' ')
      if (pending) text = text.replace(/^ /, '')
      if (!text) return
      pending = text.endsWith(' ')
      out.push(run(text, s, highlight ? { highlight: 'yellow' } : {}))
      return
    }
    if (!(n instanceof Element)) return
    if (n.tagName === 'BR') {
      out.push(new TextRun({ break: 1 }))
      pending = true
      return
    }
    const next = { ...s }
    if (/^(B|STRONG)$/.test(n.tagName)) next.bold = true
    if (/^(I|EM)$/.test(n.tagName)) next.italics = true
    if (n.tagName === 'U') next.underline = true
    n.childNodes.forEach((c) => walk(c, next, highlight || n.classList.contains('missing')))
  }
  nodes.forEach((n) => walk(n, style, false))
  return out
}

const hasBreak = (n: Node) => n instanceof Element && (n.tagName === 'BR' || !!n.querySelector('br'))

function paragraph(nodes: Node[] | string, s: Style, extra: Partial<IParagraphOptions> = {}): Paragraph {
  return new Paragraph({
    children: typeof nodes === 'string' ? [run(nodes, s)] : runs(nodes, s),
    // Texte justifié avec des retours à la ligne : Word étirerait chaque ligne courte sur toute la largeur.
    alignment: s.align === AlignmentType.JUSTIFIED && Array.isArray(nodes) && nodes.some(hasBreak) ? AlignmentType.LEFT : s.align,
    keepNext: s.keepNext,
    spacing: { before: 0, after: pt(s.after), line: s.line },
    indent: s.indentLeft || s.firstLine ? { left: s.indentLeft, firstLine: s.firstLine } : undefined,
    ...extra,
  })
}

/** Word exige un paragraphe entre deux tableaux et à la fin d'une cellule : le plus petit possible. */
const spacer = (points = 1) => new Paragraph({ children: [], spacing: { before: 0, after: 0, line: pt(points), lineRule: 'exact' } })

/* ----- Tableaux ----- */

interface CellSpec { children: Block[]; width: number; options?: Partial<ITableCellOptions> }

/** Tableau de mise en page (sans bordures) : cadres, titre de facture, signatures. */
function layout(cells: CellSpec[], options: { indent?: number; height?: number } = {}): Table {
  return new Table({
    layout: TableLayoutType.FIXED,
    width: { size: cells.reduce((s, c) => s + c.width, 0), type: WidthType.DXA },
    columnWidths: cells.map((c) => c.width),
    indent: { size: options.indent ?? 0, type: WidthType.DXA },
    borders: { ...NO_BORDERS, insideHorizontal: NONE, insideVertical: NONE },
    rows: [new TableRow({
      cantSplit: true,
      height: options.height ? { value: options.height, rule: HeightRule.ATLEAST } : undefined,
      children: cells.map((c) => new TableCell({
        width: { size: c.width, type: WidthType.DXA }, borders: NO_BORDERS, margins: { top: 0, bottom: 0, left: 0, right: 0 },
        ...c.options, children: c.children.length ? c.children : [spacer()],
      })),
    })],
  })
}

/** Largeurs des colonnes : celles indiquées dans les titres (en %), le reste partagé entre les autres colonnes. */
function columns(rows: HTMLTableRowElement[], total: number): { grid: number[]; place: Map<Element, number> } {
  const place = new Map<Element, number>()
  const busy: boolean[][] = []
  let count = 0
  rows.forEach((tr, r) => {
    busy[r] ??= []
    let c = 0
    Array.from(tr.cells).forEach((cell) => {
      while (busy[r][c]) c++
      place.set(cell, c)
      for (let y = 0; y < cell.rowSpan; y++) {
        busy[r + y] ??= []
        for (let x = 0; x < cell.colSpan; x++) busy[r + y][c + x] = true
      }
      c += cell.colSpan
      count = Math.max(count, c)
    })
  })
  const share: (number | undefined)[] = Array(count).fill(undefined)
  place.forEach((c, cell) => {
    const w = parseFloat((cell as HTMLElement).style.width)
    if ((cell as HTMLTableCellElement).colSpan === 1 && w > 0) share[c] ??= w / 100
  })
  const known = share.reduce<number>((s, v) => s + (v ?? 0), 0)
  const free = share.filter((v) => v === undefined).length
  const grid = share.map((v) => Math.round(total * (v ?? Math.max(0.05, (1 - known) / Math.max(1, free)))))
  const sum = grid.reduce((a, b) => a + b, 0)
  return { grid: grid.map((w) => Math.round((w * total) / sum)), place }
}

function dataTable(el: HTMLTableElement, ctx: Context): Table {
  const rows = Array.from(el.rows)
  const { grid, place } = columns(rows, ctx.width)
  const invoice = el.classList.contains('inv-table')
  const delivery = el.classList.contains('dn-table')
  const size = invoice ? 9 : el.classList.contains('small') ? 8.5 : 9.5
  const pad = invoice ? { top: 40, bottom: 40, left: 80, right: 80 }
    : el.classList.contains('tight') ? { top: 20, bottom: 20, left: 100, right: 100 } : { top: 60, bottom: 60, left: 90, right: 90 }
  let n = 0

  return new Table({
    layout: TableLayoutType.FIXED,
    width: { size: ctx.width, type: WidthType.DXA },
    columnWidths: grid,
    rows: rows.map((tr) => {
      const head = tr.parentElement?.tagName === 'THEAD'
      const group = tr.classList.contains('inv-lot')
      const total = tr.classList.contains('total')
      if (!head) n++
      return new TableRow({
        tableHeader: head,
        cantSplit: true,
        children: Array.from(tr.cells).map((cell) => {
          const c = place.get(cell) ?? 0
          const th = cell.tagName === 'TH'
          let align: Align = AlignmentType.LEFT
          if (cell.classList.contains('c') || (th && !invoice) || (total && !invoice)) align = AlignmentType.CENTER
          if (delivery && c >= 2) align = c >= 6 ? AlignmentType.RIGHT : AlignmentType.CENTER
          if (cell.classList.contains('r')) align = AlignmentType.RIGHT
          const s: Style = {
            size: invoice && th ? 8 : size, line: 252, after: 0, align,
            bold: th || total || group, color: invoice && th ? 'FFFFFF' : group ? ctx.brand : undefined,
          }
          const fill = invoice ? (th ? ctx.brand : group ? 'EEF2F8' : n % 2 === 0 ? 'F8FAFC' : undefined) : th ? 'D9D9D9' : undefined
          const rule = line('E3E7EE')
          return new TableCell({
            children: blocks(Array.from(cell.childNodes), { ...ctx, style: s, cell: true }),
            columnSpan: cell.colSpan > 1 ? cell.colSpan : undefined,
            rowSpan: cell.rowSpan > 1 ? cell.rowSpan : undefined,
            width: { size: grid.slice(c, c + cell.colSpan).reduce((a, b) => a + b, 0), type: WidthType.DXA },
            margins: pad,
            verticalAlign: invoice && !th ? VerticalAlignTable.TOP : VerticalAlignTable.CENTER,
            shading: fill ? { type: ShadingType.CLEAR, fill, color: 'auto' } : undefined,
            borders: invoice
              ? { top: NONE, left: delivery || th ? NONE : rule, right: delivery || th ? NONE : rule, bottom: rule }
              : { top: line('222222'), bottom: line('222222'), left: line('222222'), right: line('222222') },
          })
        }),
      })
    }),
  })
}

/* ----- Blocs ----- */

interface Context {
  /** Largeur disponible, en twips. */
  width: number
  style: Style
  brand: string
  /** Contenu d'une cellule : pas d'espace après les paragraphes. */
  cell?: boolean
  list: { next: number }
}

/** Traduit une suite de nœuds : les textes en ligne consécutifs forment un paragraphe. */
function blocks(nodes: Node[], ctx: Context): Block[] {
  const out: Block[] = []
  let inline: Node[] = []
  const flush = () => {
    if (inline.some((n) => (n.textContent ?? '').trim() || (n instanceof Element && n.tagName === 'BR'))) out.push(paragraph(inline, ctx.style))
    inline = []
  }
  for (const n of nodes) {
    if (isInline(n)) inline.push(n)
    else if (n instanceof HTMLElement) {
      flush()
      const next = block(n, ctx)
      // Deux tableaux à la suite seraient fusionnés par Word.
      if (next[0] instanceof Table && out[out.length - 1] instanceof Table) out.push(spacer(6))
      out.push(...next)
    }
  }
  flush()
  if (ctx.cell) {
    if (!out.length) out.push(paragraph('', ctx.style))
    if (out[out.length - 1] instanceof Table) out.push(spacer())
  }
  return out
}

function classStyle(el: HTMLElement, s: Style): Style {
  const next = { ...s }
  const is = (c: string) => el.classList.contains(c)
  if (is('right') || el.style.textAlign === 'right') next.align = AlignmentType.RIGHT
  if (is('center') || el.style.textAlign === 'center') next.align = AlignmentType.CENTER
  if (is('justify') || el.style.textAlign === 'justify') next.align = AlignmentType.JUSTIFIED
  if (is('indent')) next.firstLine = mm(12)
  if (is('to')) { next.indentLeft = mm(98); next.after = 14 }
  if (is('object')) next.after = 14
  if (is('small')) next.size = 9.5
  if (is('big')) next.size = 13
  if (is('cover-by')) next.after = 14
  return next
}

function block(el: HTMLElement, ctx: Context): Block[] {
  const s = classStyle(el, ctx.style)
  const kids = Array.from(el.childNodes)
  const all = (sel: string) => Array.from(el.querySelectorAll<HTMLElement>(sel))

  if (el.tagName === 'TABLE') return [dataTable(el as HTMLTableElement, ctx), ...(ctx.cell ? [] : [spacer(6)])]
  if (el.tagName === 'OL' || el.tagName === 'UL') return list(el, { ...ctx, style: s }, 0)
  if (/^H[1-6]$/.test(el.tagName)) {
    const title = el.classList.contains('title') || el.tagName === 'H1'
    return [paragraph(kids, { ...s, bold: true, size: title ? 13 : 11, underline: title, align: title ? AlignmentType.CENTER : s.align, after: title ? 12 : 6, keepNext: true })]
  }

  if (el.classList.contains('cover-box')) return coverBox(el, ctx)
  if (el.classList.contains('inv')) return blocks(kids, { ...ctx, style: INVOICE })
  if (el.classList.contains('inv-head')) return invoiceHead(el, ctx)
  if (el.classList.contains('inv-parties')) {
    const gap = mm(2.5)
    const left = Math.round((ctx.width - gap) * 0.4)
    const [a, b] = all('.inv-box')
    return [layout([
      { width: left, children: box(a, ctx), options: boxOptions(ctx.brand) },
      { width: gap, children: [] },
      { width: ctx.width - gap - left, children: box(b, ctx), options: boxOptions(ctx.brand) },
    ]), spacer(8)]
  }
  if (el.classList.contains('inv-totals')) return totals(el, ctx)
  if (el.classList.contains('inv-words')) return [spacer(8), paragraph(kids, { ...s, after: 5 })]
  if (el.classList.contains('inv-pay')) {
    return [new Paragraph({
      children: Array.from(el.children).flatMap((c, i) => [...(i ? [run('  ', s)] : []), ...runs([c], { ...s, size: 8.5, color: '444444' })]),
      spacing: { before: 0, after: pt(4), line: s.line },
    })]
  }
  if (el.classList.contains('dn-signs')) {
    const gap = mm(4)
    const w = Math.round((ctx.width - gap) / 2)
    const frame = { borders: { top: line('D9DEE6'), bottom: line('D9DEE6'), left: line('D9DEE6'), right: line('D9DEE6') }, margins: { top: 120, bottom: 120, left: 160, right: 160 } }
    const [a, b] = Array.from(el.children) as HTMLElement[]
    return [spacer(16), layout([
      { width: w, children: box(a, ctx), options: frame }, { width: gap, children: [] }, { width: w, children: box(b, ctx), options: frame },
    ], { height: mm(30) })]
  }

  // Paragraphe, ou simple conteneur s'il renferme d'autres blocs.
  if (kids.every(isInline)) return kids.length ? [paragraph(kids, s)] : []
  return blocks(kids, { ...ctx, style: s })
}

/** Liste : numéros, lettres « a) » ou puces ; chaque liste repart de 1. */
function list(el: HTMLElement, ctx: Context, level: number): Block[] {
  const instance = ctx.list.next++
  const reference = el.tagName === 'UL' ? 'puces' : el.classList.contains('alpha') ? 'lettres' : 'numeros'
  return Array.from(el.children).flatMap((li) => {
    const out: Block[] = []
    let inline: Node[] = []
    let first = true
    const flush = () => {
      if (!inline.some((n) => (n.textContent ?? '').trim())) { inline = []; return }
      const s = { ...ctx.style, after: 6 }
      out.push(first
        ? paragraph(inline, s, { numbering: { reference, level, instance }, indent: undefined })
        : paragraph(inline, { ...s, indentLeft: mm(12 + level * 8) }))
      first = false
      inline = []
    }
    li.childNodes.forEach((n) => {
      if (isInline(n)) inline.push(n)
      else if (n instanceof HTMLElement) {
        if (n.tagName === 'OL' || n.tagName === 'UL') { flush(); out.push(...list(n, ctx, Math.min(level + 1, 2))) }
        else if (Array.from(n.childNodes).every(isInline)) { flush(); inline = Array.from(n.childNodes); flush() }
        else { flush(); out.push(...block(n, ctx)) }
      }
    })
    flush()
    return out
  })
}

/** Grand encadré de la page de garde : cadre gris épais, filet noir, fond blanc. */
function coverBox(el: HTMLElement, ctx: Context): Block[] {
  const offer = el.classList.contains('cover-offer')
  const margin = pt(14)
  const inner = ctx.width - margin * 2
  const frame = line('333333', 12)
  const text = paragraph(Array.from(el.firstElementChild?.childNodes ?? []), {
    ...ctx.style, font: 'Georgia', bold: true, size: offer ? 20 : 14, line: 290, after: 0, align: offer ? AlignmentType.CENTER : AlignmentType.LEFT, spacing: offer ? 20 : undefined,
  })
  const white = layout([{
    width: inner, children: [text],
    options: {
      borders: { top: frame, bottom: frame, left: frame, right: frame }, margins: { top: pt(16), bottom: pt(16), left: pt(14), right: pt(14) },
      shading: { type: ShadingType.CLEAR, fill: 'FFFFFF', color: 'auto' },
    },
  }])
  const grey = layout([{
    width: ctx.width, children: [white, spacer(1)],
    options: { margins: { top: margin, bottom: margin, left: margin, right: margin }, shading: { type: ShadingType.CLEAR, fill: '7F7F7F', color: 'auto' } },
  }])
  return offer ? [spacer(8), grey] : [grey, spacer(24)]
}

function invoiceHead(el: HTMLElement, ctx: Context): Block[] {
  const title = el.querySelector('.inv-title')
  const right = Math.round(ctx.width * 0.4)
  const under = { borders: { ...NO_BORDERS, bottom: line(ctx.brand, 16) }, margins: { top: 0, bottom: 80, left: 0, right: 0 }, verticalAlign: VerticalAlignTable.BOTTOM }
  return [layout([
    {
      width: ctx.width - right, options: under,
      children: [new Paragraph({
        spacing: { before: 0, after: 0 },
        children: [
          run(title?.querySelector('span')?.textContent ?? '', { ...ctx.style, size: 14, bold: true, color: ctx.brand }),
          run(`   ${title?.querySelector('b')?.textContent ?? ''}`, { ...ctx.style, size: 10.5, bold: true, color: '444444' }),
        ],
      })],
    },
    {
      width: right, options: under,
      children: [new Paragraph({
        alignment: AlignmentType.RIGHT, spacing: { before: 0, after: 0 },
        children: Array.from(el.querySelectorAll('.inv-meta > div')).flatMap((d, i) => [
          run(`${i ? '     ' : ''}${d.querySelector('span')?.textContent ?? ''}  `, { ...ctx.style, size: 8.5, color: '666666' }),
          run(d.querySelector('b')?.textContent ?? '', { ...ctx.style, bold: true }),
        ]),
      })],
    },
  ]), spacer(8)]
}

const boxOptions = (brand: string): Partial<ITableCellOptions> => ({
  borders: { top: line('D9DEE6'), bottom: line('D9DEE6'), right: line('D9DEE6'), left: line(brand, 24) },
  margins: { top: 70, bottom: 70, left: 130, right: 100 },
  shading: { type: ShadingType.CLEAR, fill: 'F7F9FC', color: 'auto' },
})

/** Cadre « Doit », « Objet », signatures d'un bordereau : une ligne par élément. */
function box(el: HTMLElement | undefined, ctx: Context): Block[] {
  if (!el) return []
  return Array.from(el.children).map((c) => c.classList.contains('inv-label')
    ? paragraph((c.textContent ?? '').toUpperCase(), { ...ctx.style, size: 7.5, bold: true, color: ctx.brand })
    : paragraph([c], { ...ctx.style, size: 9 }))
}

function totals(el: HTMLElement, ctx: Context): Block[] {
  const width = Math.round(ctx.width * 0.46)
  const label = Math.round(width * 0.52)
  const rule = line('D9DEE6')
  const rows = Array.from(el.children)
  return [new Table({
    layout: TableLayoutType.FIXED,
    width: { size: width, type: WidthType.DXA },
    columnWidths: [label, width - label],
    alignment: AlignmentType.RIGHT,
    rows: rows.map((r, i) => {
      const net = r.classList.contains('inv-net')
      return new TableRow({
        cantSplit: true,
        children: Array.from(r.children).map((c, k) => new TableCell({
          width: { size: k ? width - label : label, type: WidthType.DXA },
          margins: { top: 50, bottom: 50, left: 120, right: 120 },
          borders: { top: rule, bottom: rule, left: k ? NONE : rule, right: k ? rule : NONE },
          shading: net ? { type: ShadingType.CLEAR, fill: ctx.brand, color: 'auto' } : undefined,
          children: [paragraph((c.textContent ?? '').trim(), {
            ...ctx.style, size: net ? 10.5 : 9.5, bold: k > 0 || net, color: net ? 'FFFFFF' : undefined,
            align: k ? AlignmentType.RIGHT : AlignmentType.LEFT, keepNext: i < rows.length - 1,
          })],
        })),
      })
    }),
  })]
}

/* ----- Images ----- */

const cache = new Map<string, Promise<Picture | null>>()

/** Image prête pour Word (PNG ou JPEG) ; les autres formats (WebP, SVG) sont convertis en PNG. */
function picture(url: string | null | undefined): Promise<Picture | null> {
  if (!url) return Promise.resolve(null)
  let found = cache.get(url)
  if (!found) {
    found = load(url)
    cache.set(url, found)
    found.then((p) => { if (!p) cache.delete(url) })
  }
  return found
}

async function load(url: string): Promise<Picture | null> {
  try {
    const blob = await (await fetch(url, { credentials: 'include' })).blob()
    const src = URL.createObjectURL(blob)
    try {
      const img = new Image()
      img.src = src
      await img.decode()
      const width = img.naturalWidth || 600
      const height = img.naturalHeight || 200
      if (blob.type === 'image/png' || blob.type === 'image/jpeg') {
        return { data: new Uint8Array(await blob.arrayBuffer()), type: blob.type === 'image/png' ? 'png' : 'jpg', width, height }
      }
      const canvas = document.createElement('canvas')
      canvas.width = width
      canvas.height = height
      canvas.getContext('2d')!.drawImage(img, 0, 0, width, height)
      const png = await new Promise<Blob | null>((ok) => canvas.toBlob(ok, 'image/png'))
      return png && { data: new Uint8Array(await png.arrayBuffer()), type: 'png', width, height }
    } finally {
      URL.revokeObjectURL(src)
    }
  } catch {
    return null
  }
}

/** Taille en mm, proportions gardées, dans un cadre maximal. */
function fit(p: Picture, maxWidth: number, maxHeight: number) {
  const k = Math.min(maxWidth / p.width, maxHeight / p.height)
  return { width: p.width * k, height: p.height * k }
}

const image = (p: Picture, size: { width: number; height: number }) =>
  new ImageRun({ type: p.type, data: p.data, transformation: { width: px(size.width), height: px(size.height) } })

/** Image posée sur la page à une hauteur donnée, d'un bord à l'autre (bandeaux, page fournie). */
const placed = (p: Picture, size: { width: number; height: number }, top: number, left = 0) => new ImageRun({
  type: p.type, data: p.data, transformation: { width: px(size.width), height: px(size.height) },
  floating: {
    horizontalPosition: { relative: HorizontalPositionRelativeFrom.PAGE, offset: emu(left) },
    verticalPosition: { relative: VerticalPositionRelativeFrom.PAGE, offset: emu(top) },
    wrap: { type: TextWrappingType.NONE }, behindDocument: true, allowOverlap: true,
  },
})

/* ----- Papier à en-tête ----- */

interface Letterhead { header?: Header; footer?: Footer; top: number; bottom: number }

async function letterhead(b: Branding, side: number): Promise<Letterhead> {
  const images = (b.letterhead_mode ?? (b.header_url || b.footer_url ? 'image' : 'generated')) === 'image'
  if (images) {
    const [h, f] = await Promise.all([picture(b.header_url), picture(b.footer_url)])
    const hs = h && { width: PAGE.width, height: (h.height / h.width) * PAGE.width }
    const fs = f && { width: PAGE.width, height: (f.height / f.width) * PAGE.width }
    return {
      header: h && hs ? new Header({ children: [new Paragraph({ children: [placed(h, hs, 0)] })] }) : undefined,
      footer: f && fs ? new Footer({ children: [new Paragraph({ children: [placed(f, fs, PAGE.height - fs.height)] })] }) : undefined,
      top: (hs?.height ?? 12) + 5,
      bottom: (fs?.height ?? 12) + 3,
    }
  }

  // Papier généré : composé en éléments Word, modifiables.
  const brand = hex(b.brand_color, '#0b2d63')
  const accent = hex(b.accent_color, '#f07f0a')
  const template = b.letterhead_template ?? 'classique'
  const width = mm(PAGE.width - side * 2)
  const logo = await picture(b.logo_url)
  const s: Style = { size: 8.5, line: 252, after: 0, color: '444444' }
  const name = b.name + (b.legal_form && !b.name.toUpperCase().includes(b.legal_form.toUpperCase()) ? ` ${b.legal_form}` : '')
  const title = (color: string, align?: Align) => paragraph(name, { ...s, size: 17, bold: true, color, align })
  const logoCell = (maxHeight: number) => {
    const size = logo && fit(logo, 45, maxHeight)
    return logo && size ? { size, paragraph: (align?: Align) => new Paragraph({ alignment: align, spacing: { before: 0, after: 0 }, children: [image(logo, size)] }) } : null
  }

  let children: Block[]
  if (template === 'bandeau') {
    const l = logoCell(16)
    const lw = l ? mm(l.size.width + 6) : 0
    const cell: Partial<ITableCellOptions> = {
      shading: { type: ShadingType.CLEAR, fill: brand, color: 'auto' }, verticalAlign: VerticalAlignTable.CENTER,
      borders: { ...NO_BORDERS, bottom: line(accent, 24) }, margins: { top: 140, bottom: 140, left: 140, right: 100 },
    }
    children = [layout([
      ...(l ? [{ width: lw, children: [l.paragraph()], options: cell }] : []),
      { width: width - lw, options: cell, children: [title('FFFFFF'), ...(lines(b).length ? [paragraph(lines(b).join(' · '), { ...s, color: 'FFFFFF' })] : [])] },
    ]), paragraph(ids(b).join('   |   '), { ...s, size: 8, bold: true, color: brand, align: AlignmentType.CENTER }, { spacing: { before: 80, after: 0 } })]
  } else if (template === 'centre') {
    const l = logoCell(18)
    const c = AlignmentType.CENTER
    children = [
      ...(l ? [l.paragraph(c)] : []), title(brand, c),
      ...(lines(b).length ? [paragraph(lines(b).join(' · '), { ...s, align: c })] : []),
      paragraph(ids(b).join('   |   '), { ...s, size: 8, align: c }, { border: { bottom: { style: BorderStyle.DOUBLE, size: 8, color: brand, space: 6 } } }),
    ]
  } else {
    const l = logoCell(22)
    const lw = l ? mm(l.size.width + 5) : 0
    const rw = ids(b).length ? mm(52) : 0
    const cell: Partial<ITableCellOptions> = {
      verticalAlign: VerticalAlignTable.CENTER, borders: { ...NO_BORDERS, bottom: line(brand, 20) }, margins: { top: 0, bottom: 160, left: 0, right: 0 },
    }
    children = [layout([
      ...(l ? [{ width: lw, children: [l.paragraph()], options: cell }] : []),
      { width: width - lw - rw, options: cell, children: [title(brand), ...lines(b).map((x) => new Paragraph({ spacing: { before: 0, after: 0 }, children: [run('•  ', { ...s, color: accent, bold: true }), run(x, s)] }))] },
      ...(rw ? [{ width: rw, options: cell, children: ids(b).map((x) => paragraph(x, { ...s, size: 8, align: AlignmentType.RIGHT })) }] : []),
    ]), new Paragraph({ children: [], spacing: { before: 0, after: 0, line: pt(3), lineRule: 'exact' }, border: { bottom: line(accent, 18) } })]
  }
  const foot = contacts(b).length ? [paragraph(contacts(b).join('   •   '), { ...s, size: 8, align: AlignmentType.CENTER },
    { border: { top: { style: BorderStyle.SINGLE, size: 12, color: brand, space: 6 } } })] : []
  // Marge haute indicative : Word descend le texte de lui-même si l'en-tête est plus haut.
  return { header: new Header({ children: [...children, spacer(6)] }), footer: foot.length ? new Footer({ children: foot }) : undefined, top: 30, bottom: 22 }
}

/* ----- Signature ----- */

async function signature(sign: DocResponse['sign'], b: Branding, withImages: boolean, width: number, invoice: boolean): Promise<Block[]> {
  const w = mm(72)
  const s: Style = { size: invoice ? 9.5 : 10.5, line: 276, after: 0, align: AlignmentType.CENTER, keepNext: true }
  const pictures = withImages ? (await Promise.all([picture(b.signature_url), picture(b.stamp_url)])).filter((p) => p !== null) : []
  const sizes = pictures.map((p) => (pictures.length === 1 ? fit(p, 70, 30) : fit(p, 34, 28)))
  const title = /^(Le|La) /.test(sign.title) ? sign.title : `Le ${sign.title}`
  return [spacer(8), layout([
    { width: width - w, children: [] },
    {
      width: w,
      children: [
        paragraph(sign.company, { ...s, bold: true }),
        paragraph(title, { ...s, bold: true }),
        pictures.length
          ? new Paragraph({ alignment: AlignmentType.CENTER, keepNext: true, spacing: { before: 0, after: 0 }, children: pictures.map((p, i) => image(p, sizes[i])) })
          : new Paragraph({ children: [], keepNext: true, spacing: { before: 0, after: 0, line: mm(28), lineRule: 'exact' } }),
        paragraph(sign.name ?? '', { ...s, bold: true, underline: true }),
        paragraph(`Fait à ${sign.place}, le ${sign.date}`, { ...s, keepNext: false }),
      ],
    },
  ])]
}

/* ----- Document ----- */

export interface WordOptions {
  withSign: boolean
  /** Pour chaque section : tient sur une page (elle est alors centrée en hauteur, comme dans l'aperçu). */
  short: boolean[]
  /** Pour chaque section : lignes vides ajoutées au tableau d'une facture courte. */
  fill: number[]
  /** Pages d'un document fourni (PDF ou image), en adresses « data: ». */
  pages: (section: DocSection) => Promise<string[]>
}

export async function buildWord(d: DocResponse, b: Branding, options: WordOptions): Promise<Blob> {
  const brand = hex(b.brand_color, '#1f3a5f')
  const lists = { next: 1 }
  const heads = new Map<number, Letterhead>()
  const sections: ISectionOptions[] = []

  for (const [i, s] of d.sections.entries()) {
    if (s.file) {
      const pages = (await Promise.all((await options.pages(s)).map(picture))).filter((p) => p !== null)
      const children = pages.length
        ? pages.map((p, k) => {
          const size = fit(p, PAGE.width, PAGE.height - 1)
          return new Paragraph({ pageBreakBefore: k > 0, children: [placed(p, size, 0, (PAGE.width - size.width) / 2)] })
        })
        : [paragraph(`Document fourni, à insérer ici : ${s.file.original_name}`, { ...TEXT, bold: true, align: AlignmentType.CENTER })]
      // En-têtes vides explicites : sinon Word reprend ceux de la section précédente.
      sections.push({
        properties: { page: { size: { width: mm(PAGE.width), height: mm(PAGE.height) }, margin: { top: mm(15), bottom: mm(15), left: mm(15), right: mm(15) } } },
        headers: { default: new Header({ children: [new Paragraph('')] }) },
        footers: { default: new Footer({ children: [new Paragraph('')] }) },
        children,
      })
      continue
    }

    const root = new DOMParser().parseFromString(s.html, 'text/html').body
    addRows(root, options.fill[i])
    const invoice = !!root.querySelector('.inv')
    const side = invoice ? 11 : 16
    if (!heads.has(side)) heads.set(side, await letterhead(b, side))
    const head = heads.get(side)!
    const width = mm(PAGE.width - side * 2)
    const children = blocks(Array.from(root.childNodes), { width, style: TEXT, brand, list: lists })
    if (s.sign) children.push(...await signature(d.sign, b, options.withSign, width, invoice))
    if (children[children.length - 1] instanceof Table) children.push(spacer())
    sections.push({
      properties: {
        verticalAlign: options.short[i] ? VerticalAlignSection.CENTER : undefined,
        page: {
          size: { width: mm(PAGE.width), height: mm(PAGE.height) },
          margin: { top: mm(head.top), bottom: mm(head.bottom), left: mm(side), right: mm(side), header: mm(8), footer: mm(8) },
        },
      },
      headers: head.header ? { default: head.header } : undefined,
      footers: head.footer ? { default: head.footer } : undefined,
      children,
    })
  }

  const level = (format: (typeof LevelFormat)[keyof typeof LevelFormat], texts: string[]) => texts.map((text, i) => ({
    level: i, format, text, alignment: AlignmentType.LEFT,
    style: { paragraph: { indent: { left: mm(12 + i * 8), hanging: mm(7) } } },
  }))
  return Packer.toBlob(new Document({
    title: d.title,
    creator: b.name,
    styles: { default: { document: { run: { font: 'Arial', size: 21, language: { value: 'fr-FR' } } } } },
    numbering: {
      config: [
        { reference: 'numeros', levels: level(LevelFormat.DECIMAL, ['%1.', '%2.', '%3.']) },
        { reference: 'lettres', levels: level(LevelFormat.LOWER_LETTER, ['%1)', '%2)', '%3)']) },
        { reference: 'puces', levels: level(LevelFormat.BULLET, ['•', '–', '•']) },
      ],
    },
    sections,
  }))
}
