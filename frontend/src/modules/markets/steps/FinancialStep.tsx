import { useEffect, useRef, useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors, useList } from '../../../shared/api/resources'
import { enLettres } from '../../../shared/lib/enLettres'
import { fcfa, num } from '../../../shared/lib/format'
import { useDraft } from '../../../shared/lib/useDraft'
import { DraftBanner } from '../../../shared/ui/DraftBanner'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { Sheet } from '../../../shared/ui/Sheet'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail, type MarketItem, type MarketLot } from '../api'
import { DocButtons, SideCard, StepBadge, StepFoot } from './common'
import { ImportItems } from './ImportItems'
import { useStepSave } from './useStepSave'

type LocalLot = { id: number; name: string; items: MarketItem[] }

const lineTotal = (i: MarketItem) => Math.round((Number(i.quantity) || 0) * (Number(i.unit_price) || 0))
const lotTotal = (l: LocalLot) => l.items.reduce((s, i) => s + lineTotal(i), 0)
const toLocal = (l: MarketLot): LocalLot => ({ id: l.id, name: l.name, items: l.items.map((i) => ({ ...i })) })
const payload = (l: LocalLot) => ({
  name: l.name,
  items: l.items.map(({ total_ht: _t, ...i }) => i),
})

/** Délai proposé par défaut sur chaque ligne : le délai d'exécution du marché. */
const marketDelay = (m: MarketDetail) => (m.execution_days ? `${m.execution_days} jours` : '')

type FinancialDraft = { lots: LocalLot[]; letter: Values }

/** Échec d'enregistrement d'un lot, déjà affiché sous le titre de l'étape. */
class LotSaveError extends Error {}

/** Premier message d'erreur d'enregistrement d'un lot (« La quantité de la ligne 2 est obligatoire. »). */
function firstError(err: unknown) {
  const f = fieldErrors(err)
  return Object.values(f).find(Boolean) ?? errorMessage(err)
}

/**
 * Étape 3 de la maquette : articles de chaque lot. Ces lignes, saisies une seule fois,
 * produiront les bordereaux, la lettre de soumission, la proforma, la facture et le bordereau de livraison.
 */
export function FinancialStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('financiere')
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const { save, error, busy } = useStepSave(m, 'financiere')
  const [lots, setLots] = useState<LocalLot[]>(() => m.lots.map(toLocal))
  const [sel, setSel] = useState(0)
  const [dirty, setDirty] = useState<Set<number>>(new Set())
  const [letter, setLetter] = useState<Values>({ additives: m.additives, discount: m.discount })
  const [editing, setEditing] = useState<number | null>(null)
  const [expanded, setExpanded] = useState<number | null>(null)
  const focusRow = useRef<number | null>(null)
  const area = useRef<HTMLDivElement>(null)

  // Nouvelle ligne : le curseur va dans sa désignation (tableau sur ordinateur, carte ouverte sur téléphone).
  useEffect(() => {
    if (focusRow.current === null) return
    const inputs = area.current?.querySelectorAll<HTMLInputElement>(`[data-designation="${focusRow.current}"]`) ?? []
    const visible = Array.from(inputs).find((el) => el.offsetParent !== null)
    visible?.focus()
    visible?.scrollIntoView({ block: 'center', behavior: 'smooth' })
    focusRow.current = null
  })
  const [picking, setPicking] = useState(false)
  const [importing, setImporting] = useState(false)
  const [lotError, setLotError] = useState<string | null>(null)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const defaultDelay = marketDelay(m)
  const [bulkDelay, setBulkDelay] = useState(defaultDelay)

  // Brouillon : lots modifiés et champs de la lettre, gardés tant qu'ils ne sont pas enregistrés.
  const letterDirty = (letter.additives ?? null) !== (m.additives ?? null) || (letter.discount ?? null) !== (m.discount ?? null)
  const draft = useDraft<FinancialDraft>(`market.${m.id}.financiere`,
    { lots: lots.filter((l) => dirty.has(l.id)), letter }, dirty.size > 0 || letterDirty)

  function restoreDraft() {
    const saved = draft.found?.value
    if (!saved) return
    const known = new Set(lots.map((l) => l.id))
    const keep = saved.lots.filter((l) => known.has(l.id))
    setLots((all) => all.map((l) => keep.find((k) => k.id === l.id) ?? l))
    setDirty(new Set(keep.map((l) => l.id)))
    setLetter(saved.letter)
    draft.restored()
    toast('Saisie reprise. Pensez à enregistrer.')
  }

  const lot = lots[Math.min(sel, lots.length - 1)]
  const rate = m.totals.vat_rate
  const ht = lotTotal(lot)
  const vat = m.amounts_mode === 'TTC' ? Math.round((ht * rate) / 100) : 0
  const marketHt = lots.reduce((s, l) => s + lotTotal(l), 0)
  const marketOffer = m.amounts_mode === 'TTC' ? marketHt + Math.round((marketHt * rate) / 100) : marketHt

  const change = (fn: (l: LocalLot) => LocalLot) => {
    setLots((all) => all.map((l) => (l.id === lot.id ? fn(l) : l)))
    setDirty((d) => new Set(d).add(lot.id))
    setLotError(null)
  }
  /** « Ligne libre » de la maquette : une ligne vide s'ajoute au tableau. */
  const addBlank = () => {
    const index = lot.items.length
    change((l) => ({ ...l, items: [...l.items, { ...EMPTY_ITEM, designation: '', origin: 'Burkina Faso', unit: 'Unité', delivery_time: defaultDelay || null }] }))
    setExpanded(index)
    focusRow.current = index
  }
  const setItem = (index: number, patch: Partial<MarketItem>) =>
    change((l) => ({ ...l, items: l.items.map((it, i) => (i === index ? { ...it, ...patch } : it)) }))

  /** Enregistre les lots modifiés ; met à jour les numéros des nouvelles lignes. */
  async function saveDirty() {
    for (const id of dirty) {
      const local = lots.find((l) => l.id === id)
      if (!local) continue
      try {
        const res = await write.mutateAsync({ method: 'put', url: `/lots/${id}`, data: payload(local) })
        const fresh = res.lots.find((l) => l.id === id)
        if (fresh) setLots((all) => all.map((l) => (l.id === id ? toLocal(fresh) : l)))
        setDirty((d) => { const n = new Set(d); n.delete(id); return n })
      } catch (err) {
        setSel(lots.findIndex((l) => l.id === id))
        const message = firstError(err)
        setLotError(message)
        throw new LotSaveError(message)
      }
    }
  }

  /** Import d'un tableau : les articles sont ajoutés (ou remplacent ceux du lot) et le lot est enregistré aussitôt. */
  async function importItems(items: MarketItem[], replace: boolean) {
    const next: LocalLot = { ...lot, items: replace ? items : [...lot.items, ...items] }
    try {
      const res = await write.mutateAsync({ method: 'put', url: `/lots/${lot.id}`, data: payload(next) })
      const fresh = res.lots.find((l) => l.id === lot.id)
      setLots((all) => all.map((l) => (l.id === lot.id ? (fresh ? toLocal(fresh) : next) : l)))
      setDirty((d) => { const n = new Set(d); n.delete(lot.id); return n })
      setLotError(null)
      setImporting(false)
      toast(`${items.length} article${items.length > 1 ? 's' : ''} importé${items.length > 1 ? 's' : ''} et enregistré${items.length > 1 ? 's' : ''}.`)
    } catch (err) {
      // Échec d'enregistrement : les lignes restent dans le lot, à corriger puis enregistrer.
      setLots((all) => all.map((l) => (l.id === lot.id ? next : l)))
      setDirty((d) => new Set(d).add(lot.id))
      setLotError(firstError(err))
      setImporting(false)
    }
  }

  /** Même délai pour toutes les lignes du lot. */
  const applyDelay = () => change((l) => ({ ...l, items: l.items.map((it) => ({ ...it, delivery_time: bulkDelay.trim() || null })) }))

  async function selectLot(i: number) {
    if (i === sel) return
    try {
      await saveDirty()
      setSel(i)
      setConfirmDelete(false)
    } catch { /* message affiché */ }
  }

  async function addLot() {
    try {
      await saveDirty()
      const res = await write.mutateAsync({ method: 'post', url: '/lots', data: {} })
      // Les intitulés peuvent changer (« Lot unique » devient « Lot 1 ») : on reprend tout.
      setLots(res.lots.map(toLocal))
      setSel(res.lots.length - 1)
      toast('Lot ajouté.')
    } catch (err) {
      if (!(err instanceof LotSaveError)) setLotError(firstError(err))
    }
  }

  async function deleteLot() {
    try {
      const res = await write.mutateAsync({ method: 'delete', url: `/lots/${lot.id}` })
      setLots(res.lots.map(toLocal))
      setDirty((d) => { const n = new Set(d); n.delete(lot.id); return n })
      setSel(0)
      setConfirmDelete(false)
      toast('Lot supprimé.')
    } catch (err) {
      setLotError(firstError(err))
    }
  }

  return (
    <div className="step-grid step-grid-table">
      <section className="card step-card">
        <div className="card-h">
          <h3>3. Offre financière</h3>
          <StepBadge done={done} />
        </div>
        <div className="card-b">
          <p className="muted small step-intro">Les articles saisis ici alimentent tous les documents du marché.</p>
          {(error || lotError) && <div className="alert alert-error" role="alert">{lotError ?? error}</div>}
          {draft.found && <DraftBanner savedAt={draft.found.savedAt} onRestore={restoreDraft} onDiscard={draft.discard}
            what="Une saisie d'articles non enregistrée" />}

          <div className="lot-bar">
            {lots.length > 1 && (
              <div className="chips" role="tablist" aria-label="Lots">
                {lots.map((l, i) => (
                  <button key={l.id} className="chip" role="tab" aria-pressed={i === sel} onClick={() => selectLot(i)}>
                    {l.name.split(':')[0]}{dirty.has(l.id) ? ' •' : ''}
                  </button>
                ))}
              </div>
            )}
            <button type="button" className="btn btn-sm" onClick={addLot} disabled={write.isPending}>
              <Icon name="plus" /> Ajouter un lot
            </button>
            {lots.length > 1 && (confirmDelete ? (
              <span className="confirm">
                <span className="small">Supprimer ce lot et ses articles ?</span>
                <button type="button" className="btn btn-sm btn-danger" onClick={deleteLot}>Supprimer</button>
                <button type="button" className="btn btn-sm btn-ghost" onClick={() => setConfirmDelete(false)}>Annuler</button>
              </span>
            ) : (
              <button type="button" className="btn btn-sm btn-ghost btn-danger-text" onClick={() => setConfirmDelete(true)}>
                <Icon name="trash" /> Supprimer le lot
              </button>
            ))}
          </div>

          <div className="lot-name">
            <div className="field">
              <label htmlFor="lot-name">Intitulé du lot</label>
              <input id="lot-name" value={lot.name} onChange={(e) => change((l) => ({ ...l, name: e.target.value }))} />
            </div>
          </div>

          <div ref={area}>
          {lot.items.length === 0 ? (
            <div className="empty card import-empty">
              <p>Aucun article dans ce lot.</p>
              <p className="small muted">Vous avez reçu la liste des produits sous forme de tableau (Word, Excel ou PDF) ? Importez-la en une fois.</p>
              <button type="button" className="btn btn-primary" onClick={() => setImporting(true)}><Icon name="upload" /> Importer un tableau de produits</button>
            </div>
          ) : (
            <>
              <div className="delay-bar">
                <label htmlFor="bulk-delay">Délai de livraison</label>
                <input id="bulk-delay" value={bulkDelay} placeholder="Ex. 30 jours" onChange={(e) => setBulkDelay(e.target.value)} />
                <button type="button" className="btn btn-sm" onClick={applyDelay}>Appliquer à toutes les lignes</button>
                {defaultDelay && <span className="muted tiny">Délai d'exécution du marché : {defaultDelay}</span>}
              </div>
              {/* Ordinateur : tableau éditable de la maquette */}
              <div className="items-table-wrap">
                <table className="items-table">
                  <thead>
                    <tr>
                      <th className="rowno">N°</th>
                      <th style={{ minWidth: 220 }}>Désignation</th>
                      <th style={{ width: 120 }}>Origine</th>
                      <th style={{ width: 120 }}>Cond.</th>
                      <th style={{ width: 80 }} className="num">Qté</th>
                      <th style={{ width: 120 }} className="num">Prix unit. HT</th>
                      <th style={{ width: 110 }}>Délai</th>
                      <th className="num">Total HT</th>
                      <th style={{ width: 76 }} />
                    </tr>
                  </thead>
                  <tbody>
                    {lot.items.map((it, i) => (
                      <tr key={it.id ?? `new-${i}`}>
                        <td className="rowno">{i + 1}</td>
                        <td><input data-designation={i} aria-label={`Désignation ligne ${i + 1}`} placeholder="Désignation" value={it.designation} onChange={(e) => setItem(i, { designation: e.target.value })} /></td>
                        <td><input aria-label={`Origine ligne ${i + 1}`} value={it.origin ?? ''} onChange={(e) => setItem(i, { origin: e.target.value })} /></td>
                        <td><input aria-label={`Conditionnement ligne ${i + 1}`} value={it.unit ?? ''} onChange={(e) => setItem(i, { unit: e.target.value })} /></td>
                        <td><input aria-label={`Quantité ligne ${i + 1}`} className="num" inputMode="decimal" value={it.quantity}
                          onChange={(e) => setItem(i, { quantity: e.target.value.replace(',', '.') as unknown as number })} /></td>
                        <td><input aria-label={`Prix unitaire ligne ${i + 1}`} className="num" inputMode="numeric" value={num(it.unit_price)}
                          onChange={(e) => setItem(i, { unit_price: Number(e.target.value.replace(/\D/g, '')) || 0 })} /></td>
                        <td><input aria-label={`Délai ligne ${i + 1}`} value={it.delivery_time ?? ''} onChange={(e) => setItem(i, { delivery_time: e.target.value })} /></td>
                        <td className="num mono nowrap">{num(lineTotal(it))}</td>
                        <td className="nowrap">
                          <button type="button" className="btn btn-ghost icon-btn" title="Détails (lieu, délais, spécifications)" onClick={() => setEditing(i)}>
                            <Icon name="edit" />
                          </button>
                          <button type="button" className="btn btn-ghost icon-btn" title="Retirer la ligne"
                            onClick={() => change((l) => ({ ...l, items: l.items.filter((_, k) => k !== i) }))}>
                            <Icon name="trash" />
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              {/* Téléphone : une carte par article, qui s'ouvre sur place pour la modifier */}
              <ul className="item-cards">
                {lot.items.map((it, i) => (
                  <li key={it.id ?? `new-${i}`} className={expanded === i ? 'is-open' : undefined}>
                    <button type="button" className="item-card" aria-expanded={expanded === i} onClick={() => setExpanded(expanded === i ? null : i)}>
                      <span className="row-main">
                        <b>{i + 1}. {it.designation || <span className="muted">Nouvel article</span>}</b>
                        <span className="muted small">{num(Number(it.quantity))} × {fcfa(it.unit_price)}{it.unit ? ` · ${it.unit}` : ''}</span>
                        {it.delivery_time && <span className="muted tiny">Délai : {it.delivery_time}</span>}
                      </span>
                      <span className="row-aside"><b className="mono">{num(lineTotal(it))}</b></span>
                    </button>
                    {expanded === i && (
                      <div className="item-inline">
                        <label className="wide">Désignation
                          <input data-designation={i} value={it.designation} placeholder="Désignation" onChange={(e) => setItem(i, { designation: e.target.value })} />
                        </label>
                        <label>Origine<input value={it.origin ?? ''} onChange={(e) => setItem(i, { origin: e.target.value })} /></label>
                        <label>Conditionnement<input value={it.unit ?? ''} onChange={(e) => setItem(i, { unit: e.target.value })} /></label>
                        <label>Quantité<input inputMode="decimal" value={it.quantity}
                          onChange={(e) => setItem(i, { quantity: e.target.value.replace(',', '.') as unknown as number })} /></label>
                        <label>Prix unitaire HT<input inputMode="numeric" value={num(it.unit_price)}
                          onChange={(e) => setItem(i, { unit_price: Number(e.target.value.replace(/\D/g, '')) || 0 })} /></label>
                        <label className="wide">Délai de livraison<input value={it.delivery_time ?? ''} onChange={(e) => setItem(i, { delivery_time: e.target.value })} /></label>
                        <div className="item-inline-actions wide">
                          <button type="button" className="btn btn-sm" onClick={() => setEditing(i)}><Icon name="edit" /> Détails</button>
                          <button type="button" className="btn btn-sm btn-ghost btn-danger-text" onClick={() => {
                            change((l) => ({ ...l, items: l.items.filter((_, k) => k !== i) }))
                            setExpanded(null)
                          }}><Icon name="trash" /> Retirer</button>
                        </div>
                      </div>
                    )}
                  </li>
                ))}
              </ul>
            </>
          )}
          </div>

          <div className="items-actions">
            <button type="button" className="btn" onClick={() => setImporting(true)}><Icon name="upload" /> Importer un tableau</button>
            <button type="button" className="btn" onClick={() => setPicking(true)}><Icon name="box" /> Ajouter depuis le catalogue</button>
            <button type="button" className="btn" onClick={addBlank}><Icon name="plus" /> Ligne libre</button>
            {dirty.size > 0 && <span className="dirty-note">Modifications non enregistrées</span>}
          </div>

          <hr className="sep" />
          <h4 className="subhead">Lettre de soumission</h4>
          <FormFields
            fields={[
              { name: 'additives', label: 'Additifs (numéros et dates)', placeholder: 'Néant' },
              { name: 'discount', label: 'Rabais proposés', placeholder: 'NA' },
            ]}
            values={letter} errors={{}} onChange={(n, v) => setLetter((x) => ({ ...x, [n]: v }))} />

          <StepFoot done={done} busy={busy || write.isPending}
            onSave={async (complete) => { if (await save(letter, complete, saveDirty)) draft.clear() }} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title={lots.length > 1 ? `Montant — ${lot.name.split(':')[0]}` : "Montant de l'offre"}>
          <div className="sum">
            <div><span>Total HTVA</span><b className="mono">{fcfa(ht)}</b></div>
            {m.amounts_mode === 'TTC' ? (
              <>
                <div><span>TVA {num(rate)} %</span><span className="mono">{fcfa(vat)}</span></div>
                <div className="tot"><span>Total TTC</span><span className="mono">{fcfa(ht + vat)}</span></div>
              </>
            ) : (
              <div className="tot"><span>Montant de l'offre (HTVA)</span><span className="mono">{fcfa(ht)}</span></div>
            )}
          </div>
          <p className="in-words">
            Arrêté à la somme de <b>{enLettres(ht + vat)}</b> francs CFA {m.amounts_mode}.
          </p>
          {lots.length > 1 && <p className="small">Offre totale ({lots.length} lots) : <b>{fcfa(marketOffer)}</b></p>}
          {m.budget ? (
            <p className="small">
              Budget prévisionnel : {fcfa(m.budget)}{' '}
              {marketOffer > m.budget
                ? <span className="badge badge-red">dépassé</span>
                : <span className="badge badge-green">respecté</span>}
            </p>
          ) : null}
        </SideCard>
        <SideCard title="Documents de l'offre financière">
          <DocButtons marketId={m.id} docs={[
            ['Lettre de soumission', 'Modèle pré-rempli, modifiable, ou votre fichier', 'soumission', { lot: lot.id }],
            ['Bordereau des prix unitaires', 'Prix en lettres et en chiffres', 'bpu', { lot: lot.id }],
            ['Bordereau des prix pour les fournitures', 'Quantités et totaux', 'bpf', { lot: lot.id }],
            ['Bordereau des prix et calendrier', 'Délais au lieu de réalisation', 'bpc', { lot: lot.id }],
            ['Offre financière complète', 'Les quatre documents, tous les lots', 'offre_financiere'],
          ]} />
          {dirty.size > 0 && <p className="dirty-note">Enregistrez les articles pour les voir dans les documents.</p>}
        </SideCard>
      </div>

      {editing !== null && (
        <ItemSheet
          item={lot.items[editing]}
          defaultDelay={defaultDelay}
          onClose={() => setEditing(null)}
          onSave={(item) => {
            setItem(editing, item)
            setEditing(null)
          }}
          onRemove={() => {
            change((l) => ({ ...l, items: l.items.filter((_, k) => k !== editing) }))
            setEditing(null)
            setExpanded(null)
          }} />
      )}
      {picking && (
        <CatalogPicker defaultDelay={defaultDelay} onClose={() => setPicking(false)} onPick={(items) => {
          change((l) => ({ ...l, items: [...l.items, ...items] }))
          setPicking(false)
          toast(`${items.length} article${items.length > 1 ? 's' : ''} ajouté${items.length > 1 ? 's' : ''}. Pensez à enregistrer.`)
        }} />
      )}
      {importing && (
        <ImportItems defaultDelay={defaultDelay} hasItems={lot.items.length > 0}
          onClose={() => setImporting(false)} onImport={importItems} />
      )}
    </div>
  )
}

const EMPTY_ITEM: MarketItem = {
  product_id: null, designation: '', origin: null, unit: null, quantity: 1, unit_price: 0,
  delivery_time: null, delivery_earliest: null, delivery_latest: null, delivery_place: null, requested_spec: null, proposed_spec: null,
}

const ITEM_FIELDS: FieldDef[] = [
  { name: 'designation', label: 'Désignation', required: true, wide: true },
  { name: 'origin', label: "Pays d'origine" },
  { name: 'unit', label: 'Conditionnement' },
  { name: 'quantity', label: 'Quantité', type: 'number', required: true },
  { name: 'unit_price', label: 'Prix unitaire HT', type: 'money', required: true },
  { name: 'delivery_time', label: 'Délai de livraison offert', placeholder: '45 jours' },
  { name: 'delivery_earliest', label: 'Délai au plus tôt (dossier)', placeholder: '30 jours' },
  { name: 'delivery_latest', label: 'Délai au plus tard (dossier)', placeholder: '45 jours' },
  { name: 'delivery_place', label: 'Lieu de livraison' },
  { name: 'requested_spec', label: 'Spécifications demandées (copiées du dossier)', type: 'textarea', wide: true },
  { name: 'proposed_spec', label: 'Spécifications proposées', type: 'textarea', wide: true },
]

/** Détail d'un article (téléphone, ou « Détails » d'une ligne sur ordinateur). */
function ItemSheet({ item, defaultDelay, onSave, onClose, onRemove }: {
  item: MarketItem | null
  defaultDelay: string
  onSave: (item: MarketItem) => void
  onClose: () => void
  onRemove?: () => void
}) {
  const [values, setValues] = useState<Values>(() => item ? { ...item } : { quantity: 1, unit_price: 0, origin: 'Burkina Faso', delivery_time: defaultDelay })
  const [errors, setErrors] = useState<Record<string, string>>({})

  function submit(e: React.FormEvent) {
    e.preventDefault()
    const missing: Record<string, string> = {}
    if (!String(values.designation ?? '').trim()) missing.designation = 'La désignation est obligatoire.'
    if (!(Number(values.quantity) > 0)) missing.quantity = 'La quantité doit être supérieure à zéro.'
    if (Object.keys(missing).length) return setErrors(missing)
    onSave({ ...EMPTY_ITEM, ...(values as Partial<MarketItem>), quantity: Number(values.quantity), unit_price: Number(values.unit_price) || 0 })
  }

  return (
    <Sheet title={item ? 'Article' : 'Nouvelle ligne'} onClose={onClose}
      footer={(
        <div className="form-actions">
          {onRemove && <button type="button" className="btn btn-ghost btn-danger-text" onClick={onRemove}><Icon name="trash" /> Retirer</button>}
          <button type="submit" form="item-form" className="btn btn-primary">Valider</button>
        </div>
      )}>
      <form id="item-form" onSubmit={submit} noValidate>
        <FormFields fields={ITEM_FIELDS} values={values} errors={errors}
          onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      </form>
      <p className="muted tiny">La ligne sera enregistrée avec le lot.</p>
    </Sheet>
  )
}

type Product = {
  id: number; designation: string; category: string | null; unit: string | null; packaging: string | null
  origin_country: string | null; reference_price: number | null; proposed_spec: string | null
}

/** « Ajouter depuis le catalogue » de la maquette : cases à cocher et quantités. */
function CatalogPicker({ defaultDelay, onPick, onClose }: { defaultDelay: string; onPick: (items: MarketItem[]) => void; onClose: () => void }) {
  const [q, setQ] = useState('')
  const list = useList<Product>('/products', { per_page: 500, active_only: 1 })
  const [picked, setPicked] = useState<Record<number, number>>({})
  const needle = q.trim().toLowerCase()
  const products = (list.data?.data ?? []).filter((p) => !needle || `${p.designation} ${p.category ?? ''}`.toLowerCase().includes(needle))
  const count = Object.keys(picked).length

  function confirm() {
    const all = list.data?.data ?? []
    onPick(Object.entries(picked).map(([id, quantity]) => {
      const p = all.find((x) => x.id === Number(id))!
      return {
        product_id: p.id, designation: p.designation, origin: p.origin_country, unit: p.packaging || p.unit,
        quantity, unit_price: p.reference_price ?? 0, delivery_time: defaultDelay || null, delivery_earliest: null, delivery_latest: null, delivery_place: null,
        requested_spec: null, proposed_spec: p.proposed_spec,
      }
    }))
  }

  return (
    <Sheet title="Ajouter depuis le catalogue" onClose={onClose}
      footer={(
        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={onClose}>Annuler</button>
          <button type="button" className="btn btn-primary" disabled={!count} onClick={confirm}>
            Ajouter{count ? ` (${count})` : ''}
          </button>
        </div>
      )}>
      <label className="search">
        <Icon name="search" />
        <input type="search" placeholder="Rechercher un produit…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Rechercher un produit" />
      </label>
      {list.isLoading ? <div className="resource-loading"><div className="spinner" /></div> : (
        <ul className="catalog-pick">
          {products.map((p) => (
            <li key={p.id}>
              <label>
                <input type="checkbox" checked={p.id in picked}
                  onChange={(e) => setPicked((x) => {
                    const n = { ...x }
                    if (e.target.checked) n[p.id] = 1
                    else delete n[p.id]
                    return n
                  })} />
                <span className="row-main">
                  <b>{p.designation}</b>
                  <span className="muted tiny">{[p.category, p.packaging || p.unit, fcfa(p.reference_price)].filter(Boolean).join(' · ')}</span>
                </span>
              </label>
              {p.id in picked && (
                <input type="number" min={1} aria-label={`Quantité de ${p.designation}`} value={picked[p.id]}
                  onChange={(e) => setPicked((x) => ({ ...x, [p.id]: Math.max(0, Number(e.target.value)) }))} />
              )}
            </li>
          ))}
          {products.length === 0 && <li className="muted small">Aucun produit.</li>}
        </ul>
      )}
    </Sheet>
  )
}
