import { useMemo, useRef, useState } from 'react'
import { api, errorMessage } from '../../../shared/api/client'
import { TARGETS, findHeader, guessMapping, norm, parsePrice, parseQuantity, remember, type Target } from '../../../shared/import/columns'
import { ImportError, readClipboard, readFile, type Grid } from '../../../shared/import/readTable'
import { num } from '../../../shared/lib/format'
import { Icon } from '../../../shared/ui/Icon'
import { Sheet } from '../../../shared/ui/Sheet'
import type { MarketItem } from '../api'

/** Une ligne de l'aperçu, modifiable avant l'import. */
type Row = {
  include: boolean
  designation: string
  unit: string
  quantity: string
  unit_price: string
  origin: string
  delivery_time: string
  requested_spec: string
  proposed_spec: string
}

type Matched = { product_id: number; unit: string | null; origin: string | null; reference_price: number | null; proposed_spec: string | null } | null

const TOTAL_ROW = /^(sous[- ]?)?total|^montant|^arr[eê]t[eé]|^tva\b|^net a payer/i

function toRows(grid: Grid, header: number, mapping: Target[]): Row[] {
  const pick = (r: string[], t: Target) => {
    const i = mapping.indexOf(t)
    return i >= 0 ? (r[i] ?? '').trim() : ''
  }
  // Titres répétés (tableau coupé sur plusieurs pages ou en plusieurs morceaux) : retirés.
  const titles = header >= 0 ? norm(grid[header].join('|')) : null
  return grid.slice(header + 1).filter((r) => norm(r.join('|')) !== titles).map((r) => {
    const designation = pick(r, 'designation').replace(/\n/g, ' ')
    const row: Row = {
      include: true,
      designation,
      unit: pick(r, 'unit').replace(/\n/g, ' '),
      quantity: pick(r, 'quantity'),
      unit_price: pick(r, 'unit_price'),
      origin: pick(r, 'origin'),
      delivery_time: pick(r, 'delivery_time'),
      requested_spec: pick(r, 'requested_spec'),
      proposed_spec: pick(r, 'proposed_spec'),
    }
    // Lignes de totaux et lignes sans désignation ni quantité : décochées d'office.
    if (TOTAL_ROW.test(norm(designation)) || (!designation && !row.quantity)) row.include = false
    return row
  })
}

function rowError(r: Row): string | null {
  if (!r.designation.trim()) return 'Désignation manquante'
  const q = parseQuantity(r.quantity)
  if (q === null || q <= 0) return 'Quantité manquante'
  if (r.unit_price.trim() && parsePrice(r.unit_price) === null) return 'Prix illisible'
  return null
}

/**
 * « Importer des produits » : le client colle ou envoie le tableau reçu (Word, Excel, PDF),
 * vérifie la correspondance des colonnes et corrige l'aperçu, puis tout est ajouté au lot d'un coup.
 */
export function ImportItems({ defaultDelay, hasItems, onClose, onImport }: {
  defaultDelay: string
  hasItems: boolean
  onClose: () => void
  onImport: (items: MarketItem[], replace: boolean) => Promise<void>
}) {
  const [grid, setGrid] = useState<Grid | null>(null)
  const [source, setSource] = useState('')
  const [header, setHeader] = useState(-1)
  const [detected, setDetected] = useState(-1)
  const [mapping, setMapping] = useState<Target[]>([])
  const [rows, setRows] = useState<Row[]>([])
  const [error, setError] = useState<string | null>(null)
  const [reading, setReading] = useState(false)
  const [busy, setBusy] = useState(false)
  const [delay, setDelay] = useState(defaultDelay)
  const [create, setCreate] = useState(true)
  const [replace, setReplace] = useState(false)
  const fileInput = useRef<HTMLInputElement>(null)

  function load(g: Grid, from: string) {
    if (!g.length) {
      setError('Aucun tableau reconnu. Vérifiez que vous avez bien copié les lignes du tableau.')
      return
    }
    const h = findHeader(g)
    const m = guessMapping(g, h)
    setGrid(g)
    setSource(from)
    setHeader(h)
    setDetected(h)
    setMapping(m)
    setRows(toRows(g, h, m))
    setError(null)
  }

  async function onFile(file: File | undefined) {
    if (!file) return
    setReading(true)
    setError(null)
    try {
      load(await readFile(file), file.name)
    } catch (err) {
      setError(err instanceof ImportError ? err.message : 'Lecture du fichier impossible.')
    } finally {
      setReading(false)
      if (fileInput.current) fileInput.current.value = ''
    }
  }

  function remap(next: Target[], h = header) {
    setMapping(next)
    if (grid) setRows(toRows(grid, h, next))
  }

  function setColumn(i: number, t: Target) {
    // Un champ ne va que dans une colonne : l'ancienne colonne de ce champ est ignorée.
    remap(mapping.map((m, k) => (k === i ? t : t !== 'ignore' && m === t ? 'ignore' : m)))
  }

  const setRow = (i: number, patch: Partial<Row>) => setRows((all) => all.map((r, k) => (k === i ? { ...r, ...patch } : r)))

  const included = rows.filter((r) => r.include)
  const errors = included.filter((r) => rowError(r)).length
  const has = (t: Target) => mapping.includes(t)
  const titles = grid && header >= 0 ? grid[header] : null
  const width = grid?.[0]?.length ?? 0
  const sample = useMemo(() => (grid ? grid.slice(header + 1, header + 4) : []), [grid, header])

  async function submit() {
    if (!included.length || errors) return
    setBusy(true)
    setError(null)
    try {
      if (titles) remember(titles, mapping)
      const res = await api.post<{ items: Matched[]; created: number }>('/products/bulk', {
        create,
        items: included.map((r) => ({
          designation: r.designation.trim(),
          unit: r.unit || null,
          origin_country: r.origin || null,
          reference_price: parsePrice(r.unit_price),
          proposed_spec: r.proposed_spec || null,
        })),
      })
      const items: MarketItem[] = included.map((r, i) => {
        const p = res.data.items[i]
        return {
          product_id: p?.product_id ?? null,
          designation: r.designation.trim().slice(0, 500),
          origin: r.origin || p?.origin || null,
          unit: (r.unit || p?.unit || null)?.slice(0, 100) ?? null,
          quantity: parseQuantity(r.quantity) ?? 1,
          unit_price: parsePrice(r.unit_price) ?? p?.reference_price ?? 0,
          delivery_time: r.delivery_time || delay || null,
          delivery_earliest: null,
          delivery_latest: null,
          delivery_place: null,
          requested_spec: r.requested_spec || null,
          proposed_spec: r.proposed_spec || p?.proposed_spec || null,
        }
      })
      await onImport(items, replace)
    } catch (err) {
      setError(errorMessage(err))
      setBusy(false)
    }
  }

  return (
    <Sheet wide title="Importer des produits" onClose={onClose}
      footer={grid ? (
        <div className="import-foot">
          <span className="small">
            <b>{included.length}</b> ligne{included.length > 1 ? 's' : ''} à importer
            {errors > 0 && <span className="import-err"> · {errors} à corriger ou à décocher</span>}
          </span>
          <div className="form-actions">
            <button type="button" className="btn btn-ghost" onClick={() => { setGrid(null); setRows([]) }} disabled={busy}>Autre tableau</button>
            <button type="button" className="btn btn-primary" disabled={busy || !included.length || errors > 0} onClick={submit}>
              <Icon name="check" /> {busy ? 'Import…' : `Importer ${included.length} article${included.length > 1 ? 's' : ''}`}
            </button>
          </div>
        </div>
      ) : undefined}>
      {error && <div className="alert alert-error" role="alert">{error}</div>}

      {!grid ? (
        <div className="import-source">
          <div className="import-paste">
            <label htmlFor="import-paste"><b>1. Copiez le tableau</b> dans Word, Excel ou le PDF (sélection puis Ctrl+C), <b>puis collez-le ici</b> (Ctrl+V).</label>
            <textarea id="import-paste" rows={6} placeholder="Collez le tableau ici…"
              onPaste={(e) => { e.preventDefault(); load(readClipboard(e.clipboardData), 'Tableau collé') }} />
          </div>
          <div className="import-or"><span>ou</span></div>
          <div className="import-file">
            <p><b>2. Envoyez le fichier</b> : Excel (.xlsx, .csv), Word (.docx) ou PDF.</p>
            <input ref={fileInput} type="file" hidden accept=".xlsx,.xlsm,.csv,.txt,.docx,.pdf,.xls,.doc"
              onChange={(e) => onFile(e.target.files?.[0])} />
            <button type="button" className="btn" onClick={() => fileInput.current?.click()} disabled={reading}>
              <Icon name="upload" /> {reading ? 'Lecture…' : 'Choisir un fichier'}
            </button>
            <p className="muted tiny">Un PDF scanné (une image) ne peut pas être lu : copiez le tableau depuis le fichier d'origine si possible.</p>
          </div>
        </div>
      ) : (
        <>
          <section className="import-block">
            <div className="import-block-h">
              <h4>Colonnes du tableau <span className="muted small">· {source}</span></h4>
              <label className="check small">
                <input type="checkbox" checked={header >= 0} disabled={detected < 0 && header < 0}
                  onChange={(e) => {
                    const h = e.target.checked ? Math.max(detected, 0) : -1
                    setHeader(h)
                    remap(h >= 0 ? guessMapping(grid, h) : mapping, h)
                  }} />
                Ligne de titres détectée
              </label>
            </div>
            <p className="muted tiny">Vérifiez à quoi correspond chaque colonne. Votre choix sera retenu pour les prochains imports.</p>
            <div className="import-cols">
              <table>
                <thead>
                  <tr>
                    {Array.from({ length: width }, (_, i) => (
                      <th key={i}>
                        <select aria-label={`Colonne ${i + 1}`} value={mapping[i] ?? 'ignore'} onChange={(e) => setColumn(i, e.target.value as Target)}
                          className={mapping[i] && mapping[i] !== 'ignore' ? 'is-set' : undefined}>
                          {TARGETS.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                        </select>
                        {titles && <span className="import-title">{titles[i]}</span>}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {sample.map((r, k) => (
                    <tr key={k}>{Array.from({ length: width }, (_, i) => <td key={i}>{r[i]}</td>)}</tr>
                  ))}
                </tbody>
              </table>
            </div>
            {!has('designation') && <p className="import-err small">Choisissez la colonne de la désignation.</p>}
            {has('designation') && !has('quantity') && <p className="import-err small">Choisissez la colonne de la quantité.</p>}
          </section>

          <section className="import-block">
            <div className="import-block-h">
              <h4>Aperçu ({rows.length} ligne{rows.length > 1 ? 's' : ''})</h4>
              <span className="muted tiny">Corrigez directement dans le tableau ; décochez les lignes à ne pas importer.</span>
            </div>
            <div className="import-preview">
              <table>
                <thead>
                  <tr>
                    <th className="c-check">
                      <input type="checkbox" aria-label="Tout cocher" checked={rows.length > 0 && rows.every((r) => r.include)}
                        onChange={(e) => setRows((all) => all.map((r) => ({ ...r, include: e.target.checked })))} />
                    </th>
                    <th className="c-no">N°</th>
                    <th>Désignation</th>
                    <th className="c-unit">Cond.</th>
                    <th className="c-qty">Qté</th>
                    <th className="c-price">Prix unit.</th>
                    {has('delivery_time') && <th className="c-unit">Délai</th>}
                    {has('requested_spec') && <th className="c-spec">Spécif. demandées</th>}
                  </tr>
                </thead>
                <tbody>
                  {rows.map((r, i) => {
                    const err = r.include ? rowError(r) : null
                    return (
                      <tr key={i} className={`${r.include ? '' : 'is-off'}${err ? ' is-err' : ''}`} title={err ?? undefined}>
                        <td className="c-check"><input type="checkbox" aria-label={`Importer la ligne ${i + 1}`} checked={r.include} onChange={(e) => setRow(i, { include: e.target.checked })} /></td>
                        <td className="c-no">{i + 1}</td>
                        <td><input aria-label={`Désignation ${i + 1}`} value={r.designation} onChange={(e) => setRow(i, { designation: e.target.value })} /></td>
                        <td className="c-unit"><input aria-label={`Conditionnement ${i + 1}`} value={r.unit} onChange={(e) => setRow(i, { unit: e.target.value })} /></td>
                        <td className="c-qty"><input aria-label={`Quantité ${i + 1}`} className="num" inputMode="decimal" value={r.quantity} onChange={(e) => setRow(i, { quantity: e.target.value })} /></td>
                        <td className="c-price"><input aria-label={`Prix ${i + 1}`} className="num" inputMode="numeric" value={r.unit_price} placeholder="—"
                          onBlur={() => { const p = parsePrice(r.unit_price); if (p !== null) setRow(i, { unit_price: num(p) }) }}
                          onChange={(e) => setRow(i, { unit_price: e.target.value })} /></td>
                        {has('delivery_time') && <td className="c-unit"><input aria-label={`Délai ${i + 1}`} value={r.delivery_time} onChange={(e) => setRow(i, { delivery_time: e.target.value })} /></td>}
                        {has('requested_spec') && <td className="c-spec"><span className="clamp">{r.requested_spec}</span></td>}
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          </section>

          <section className="import-options">
            <label className="field">
              <span>Délai de livraison {has('delivery_time') ? '(lignes sans délai)' : 'de chaque ligne'}</span>
              <input value={delay} onChange={(e) => setDelay(e.target.value)} placeholder="Ex. 30 jours" />
            </label>
            <label className="check">
              <input type="checkbox" checked={create} onChange={(e) => setCreate(e.target.checked)} />
              Ajouter au catalogue les produits qui n'y sont pas encore
            </label>
            {hasItems && (
              <div className="import-mode" role="radiogroup" aria-label="Articles déjà présents">
                <label className="check"><input type="radio" checked={!replace} onChange={() => setReplace(false)} /> Ajouter à la suite des articles du lot</label>
                <label className="check"><input type="radio" checked={replace} onChange={() => setReplace(true)} /> Remplacer les articles du lot</label>
              </div>
            )}
          </section>
        </>
      )}
    </Sheet>
  )
}
