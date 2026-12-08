/**
 * Export des listes (cahier des charges section 8 : « export des listes en Excel et en PDF »).
 * Excel : vrai fichier .xlsx (montants en nombres, dates en dates) ; PDF : page A4 paysage imprimée
 * via la boîte de dialogue du navigateur (« Enregistrer au format PDF »).
 */
export interface ExportColumn<T> {
  label: string
  value: (row: T) => string | number | null | undefined
  type?: 'text' | 'money' | 'number' | 'date'
  /** Largeur Excel, en caractères. */
  width?: number
}

export interface ExportSpec<T> {
  /** Titre (« Marchés publics ») et nom du fichier. */
  title: string
  /** Filtres appliqués, rappelés sous le titre (« Statut : Soumis · Période : 2026 »). */
  subtitle?: string
  organisation?: string
  columns: ExportColumn<T>[]
  rows: T[]
}

const fileName = (title: string, ext: string) =>
  `${title.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^\w]+/g, '-').replace(/^-|-$/g, '')}-${new Date().toLocaleDateString('en-CA')}.${ext}`

const parseDate = (v: unknown) => (typeof v === 'string' && /^\d{4}-\d{2}-\d{2}/.test(v) ? new Date(`${v.slice(0, 10)}T00:00:00`) : null)

export async function exportExcel<T>(spec: ExportSpec<T>) {
  const { default: writeXlsxFile } = await import('write-excel-file/browser')
  const header = spec.columns.map((c) => ({ value: c.label, fontWeight: 'bold' as const, backgroundColor: '#E9EEF6', wrap: true }))
  const data = spec.rows.map((r) => spec.columns.map((c) => {
    const v = c.value(r)
    if (v === null || v === undefined || v === '') return null
    if (c.type === 'money' || c.type === 'number') return { type: Number, value: Number(v), format: c.type === 'money' ? '#,##0' : '#,##0.###' }
    if (c.type === 'date') {
      const d = parseDate(v)
      return d ? { type: Date, value: d, format: 'dd/mm/yyyy' } : { type: String, value: String(v) }
    }
    return { type: String, value: String(v) }
  }))
  const intro = [
    [{ value: spec.title, fontWeight: 'bold' as const, fontSize: 14 }],
    [{ value: [spec.organisation, spec.subtitle, `Export du ${new Date().toLocaleDateString('fr-FR')}`].filter(Boolean).join(' · ') }],
    [],
  ]
  await writeXlsxFile([...intro, header, ...data] as never, {
    sheet: spec.title.slice(0, 31),
    columns: spec.columns.map((c) => ({ width: c.width ?? (c.type === 'money' ? 16 : c.type === 'date' ? 12 : 24) })),
    stickyRowsCount: intro.length + 1,
  } as never).toFile(fileName(spec.title, 'xlsx'))
}

const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]!)
const money = (n: number) => new Intl.NumberFormat('fr-FR').format(n).replace(/ | /g, ' ')

export function exportPdf<T>(spec: ExportSpec<T>) {
  const cell = (c: ExportColumn<T>, r: T) => {
    const v = c.value(r)
    if (v === null || v === undefined || v === '') return '<td class="muted">—</td>'
    if (c.type === 'money' || c.type === 'number') return `<td class="r">${money(Number(v))}</td>`
    if (c.type === 'date') {
      const d = parseDate(v)
      return `<td>${d ? d.toLocaleDateString('fr-FR') : esc(String(v))}</td>`
    }
    return `<td>${esc(String(v))}</td>`
  }
  const html = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${esc(spec.title)}</title><style>
    @page { size: A4 landscape; margin: 12mm; }
    body { font: 10pt/1.35 Arial, Helvetica, sans-serif; color: #1c2533; margin: 0; }
    h1 { font-size: 15pt; margin: 0 0 2px; color: #1f3a5f; }
    p.sub { margin: 0 0 10px; color: #667; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1f3a5f; color: #fff; text-align: left; font-size: 8.5pt; text-transform: uppercase; letter-spacing: .03em; padding: 5px 6px; }
    td { padding: 4px 6px; border-bottom: 1px solid #e3e7ee; vertical-align: top; }
    tr:nth-child(even) td { background: #f7f9fc; }
    td.r, th.r { text-align: right; white-space: nowrap; }
    td.muted { color: #999; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  </style></head><body>
    <h1>${esc(spec.title)}</h1>
    <p class="sub">${esc([spec.organisation, spec.subtitle, `${spec.rows.length} ligne(s)`, `Export du ${new Date().toLocaleDateString('fr-FR')}`].filter(Boolean).join(' · '))}</p>
    <table><thead><tr>${spec.columns.map((c) => `<th${c.type === 'money' || c.type === 'number' ? ' class="r"' : ''}>${esc(c.label)}</th>`).join('')}</tr></thead>
    <tbody>${spec.rows.map((r) => `<tr>${spec.columns.map((c) => cell(c, r)).join('')}</tr>`).join('')}</tbody></table>
  </body></html>`

  // Impression dans un cadre invisible : la page de l'application n'est pas touchée.
  const frame = document.createElement('iframe')
  frame.setAttribute('aria-hidden', 'true')
  frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'
  document.body.appendChild(frame)
  const doc = frame.contentDocument!
  doc.open()
  doc.write(html)
  doc.close()
  frame.contentWindow!.document.title = fileName(spec.title, 'pdf').replace(/\.pdf$/, '')
  setTimeout(() => {
    frame.contentWindow!.focus()
    frame.contentWindow!.print()
    setTimeout(() => frame.remove(), 1000)
  }, 150)
}
