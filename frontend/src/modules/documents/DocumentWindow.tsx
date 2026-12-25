import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { uploadFile } from '../../shared/api/resources'
import { todayIso } from '../../shared/lib/format'
import { clearDraft, readDraft, writeDraft, type Draft } from '../../shared/lib/useDraft'
import { DraftBanner } from '../../shared/ui/DraftBanner'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { DOC_PARAMS, useBranding, useDocsList, type DocResponse } from './api'
import { FileSheets } from './FileSheets'
import { isInvoice } from './invoiceFill'
import { LetterEditor, type LetterEditorHandle } from './LetterEditor'
import { PaperSheet, PrintBands, SignBlock } from './Paper'
import { downloadWord } from './word'
import './document.css'

/** Largeur d'une feuille A4 à l'écran (210 mm à 96 ppp). */
const A4_PX = 794

/**
 * Document d'un marché dans une fenêtre, comme dans la maquette (« openDoc ») :
 * zone de défilement propre, zoom, plein écran, Word, impression / PDF, modification des lettres.
 * La fenêtre est pilotée par l'adresse (?doc=…&lot=…) : elle se rouvre au rechargement et se ferme avec « Retour ».
 */
const OWN_DATE = ['proforma', 'facture', 'livraison']

export function DocumentWindow({ base, type }: { base: string; type: string }) {
  const [root, sourceId] = base.split('/').filter(Boolean)
  const [params, setParams] = useSearchParams()
  const qc = useQueryClient()
  const toast = useToast()
  const lot = params.get('lot') ?? ''
  const staff = params.get('staff') ?? ''
  const delivery = params.get('delivery') ?? ''
  const date = params.get('date') ?? todayIso()
  const [withSign, setWithSign] = useState(true)
  const [editing, setEditing] = useState(false)
  const [templateBody, setTemplateBody] = useState<{ id: number; body: string } | null>(null)
  const [saveAs, setSaveAs] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const [wording, setWording] = useState(false)
  const [full, setFull] = useState(() => window.innerWidth < 900)
  const [zoom, setZoom] = useState<number | 'fit'>('fit')
  const [fitZoom, setFitZoom] = useState(1)
  const editor = useRef<LetterEditorHandle>(null)
  const ownInput = useRef<HTMLInputElement>(null)
  const stage = useRef<HTMLDivElement>(null)

  const branding = useBranding()
  const docs = useDocsList(base)
  const key = [`/${root}`, 'doc', sourceId, type, lot, staff, delivery, date]
  const doc = useQuery({
    queryKey: key,
    queryFn: async () => (await api.get<DocResponse>(`${base}/documents/${type}`,
      { params: { lot: lot || undefined, staff: staff || undefined, delivery: delivery || undefined, date } })).data,
  })

  const close = () => {
    const next = new URLSearchParams(params)
    DOC_PARAMS.forEach((k) => next.delete(k))
    setParams(next)
  }
  const set = (k: string, v: string) => {
    const next = new URLSearchParams(params)
    if (v) next.set(k, v)
    else next.delete(k)
    setParams(next, { replace: true })
  }

  // Page derrière figée, impression limitée à la fenêtre, Échap pour fermer, nom du PDF proposé.
  useEffect(() => {
    document.body.classList.add('doc-open')
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape' && !editing) close() }
    document.addEventListener('keydown', onKey)
    return () => {
      document.body.classList.remove('doc-open')
      document.removeEventListener('keydown', onKey)
    }
  })
  useEffect(() => {
    if (!doc.data) return
    const previous = document.title
    document.title = `${doc.data.title} - ${doc.data.market.title.slice(0, 60)}`
    return () => { document.title = previous }
  }, [doc.data])

  // « Ajuster » : la feuille occupe la largeur disponible (jamais au-delà de 100 %).
  useLayoutEffect(() => {
    const el = stage.current
    if (!el) return
    const measure = () => setFitZoom(Math.min(1, (el.clientWidth - 32) / A4_PX))
    measure()
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => ro.disconnect()
  }, [full, doc.data])

  const scale = zoom === 'fit' ? fitZoom : zoom
  const step = (delta: number) => setZoom(Math.min(2, Math.max(0.4, Math.round((scale + delta) * 10) / 10)))

  const d = doc.data
  const b = branding.data
  const entry = docs.data?.documents.find((x) => x.type === type)
  const scope = entry?.scope
  const first = d?.sections[0]
  const letter = d && d.sections.length === 1 && first?.kind === 'letter' ? first.letter : undefined
  const scopeId = first ? first.lot_id ?? first.staff_id ?? null : null
  const refresh = async () => {
    await qc.invalidateQueries({ queryKey: [`/${root}`, 'doc', sourceId] })
    qc.invalidateQueries({ queryKey: [`/${root}`, 'docs', sourceId] })
  }

  async function act(fn: () => Promise<unknown>, message: string, after?: () => void) {
    setBusy(true)
    try {
      await fn()
      toast(message)
      after?.()
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  // Brouillon de la lettre en cours de modification : gardé à chaque frappe, proposé à la réouverture.
  const draftKey = letter ? `letter.${base}.${type}.${scopeId ?? ''}` : null
  const [letterDraft, setLetterDraft] = useState<Draft<string> | null>(null)
  const [draftChecked, setDraftChecked] = useState<string | null>(null)
  if (draftKey !== draftChecked) {
    setDraftChecked(draftKey)
    setLetterDraft(draftKey ? readDraft<string>(draftKey) : null)
  }
  const keepDraft = () => {
    const body = editor.current?.body()
    if (draftKey && body) writeDraft(draftKey, body)
  }
  useEffect(() => {
    if (!editing) return
    const onLeave = (e: BeforeUnloadEvent) => { keepDraft(); e.preventDefault(); e.returnValue = '' }
    window.addEventListener('beforeunload', onLeave)
    return () => window.removeEventListener('beforeunload', onLeave)
  })
  const forgetDraft = () => { if (draftKey) clearDraft(draftKey); setLetterDraft(null) }

  const saveForMarket = () => {
    const body = editor.current?.body()
    if (!body) return
    act(async () => {
      const templateId = templateBody && templateBody.id > 0 ? templateBody.id : letter?.template_id
      await api.put(`${base}/documents/${type}`, { body, scope_id: scopeId, document_template_id: templateId })
      await refresh()
    }, 'Lettre enregistrée pour ce marché.', () => { setEditing(false); setTemplateBody(null); forgetDraft() })
  }
  // Document fourni par l'utilisateur (lettre de soumission, pièces techniques) : il remplace le document généré.
  const replaceable = !!entry?.replaceable && !!d && d.sections.length === 1 && first?.type === type
  const own = replaceable ? first?.file : undefined
  const hasFiles = !!d?.sections.some((s) => s.file)
  const attachOwn = (file: File) => act(async () => {
    const stored = await uploadFile(file)
    await api.put(`${base}/documents/${type}/file`, { file_id: stored.id, scope_id: scopeId })
    await refresh()
  }, 'Votre fichier sera utilisé pour ce document.')
  const backToGenerated = () => act(async () => {
    await api.delete(`${base}/documents/${type}/file`, { params: { scope_id: scopeId ?? undefined } })
    await refresh()
  }, 'Le document généré est de nouveau utilisé.')
  // Pages fournies dans l'impression : en-tête et pied de page dans chaque feuille générée, pas de bandeaux fixes.
  useEffect(() => {
    if (!hasFiles) return
    const root = document.documentElement
    const had = root.classList.contains('print-flow')
    root.classList.add('print-flow')
    return () => { if (!had) root.classList.remove('print-flow') }
  }, [hasFiles])

  async function toWord() {
    if (!d || !b) return
    setWording(true)
    try {
      await downloadWord(d, b, withSign)
    } catch {
      toast('Le fichier Word n’a pas pu être créé. Vérifiez la connexion et réessayez.', 'error')
    } finally {
      setWording(false)
    }
  }

  const saveAsTemplate = () => {
    const body = editor.current?.body()
    if (!body || !saveAs?.trim()) return
    act(async () => {
      await api.post('/document-templates', { type, name: saveAs.trim(), body })
      await qc.invalidateQueries({ queryKey: key })
      qc.invalidateQueries({ queryKey: ['/document-templates'] })
    }, 'Modèle enregistré : il sera proposé pour les prochains marchés.', () => setSaveAs(null))
  }
  const reset = () => act(async () => {
    await api.delete(`${base}/documents/${type}`, { params: { scope_id: scopeId ?? undefined } })
    await refresh()
  }, 'Lettre remise au modèle.', () => setEditing(false))

  return createPortal(
    <div className="docwin-backdrop" onMouseDown={(e) => { if (e.target === e.currentTarget && !editing) close() }}>
      <div className={`docwin${full ? ' is-full' : ''}${editing ? ' is-editing' : ''}`} role="dialog" aria-modal="true" aria-label={d?.title ?? 'Document'}>
        <header className="docwin-head no-print">
          <div className="docwin-title">
            <Icon name="doc" />
            <div>
              <h2>{d?.title ?? 'Document'}</h2>
              {d && <p className="muted tiny">{d.market.title}</p>}
            </div>
          </div>
          <div className="docwin-head-actions">
            <button type="button" className="iconbtn" title={full ? 'Réduire' : 'Agrandir'} aria-label={full ? 'Réduire la fenêtre' : 'Agrandir la fenêtre'}
              onClick={() => setFull((f) => !f)}>
              <Icon name={full ? 'shrink' : 'expand'} />
            </button>
            <button type="button" className="iconbtn" title="Fermer" aria-label="Fermer" onClick={close} disabled={editing}><Icon name="x" /></button>
          </div>
        </header>

        {d && b && (
          <div className="docwin-bar no-print">
            <div className="doc-controls">
              {scope === 'lot' && (docs.data?.lots.length ?? 0) > 1 && (
                <label className="doc-control">
                  <span>Lot</span>
                  <select value={lot} onChange={(e) => set('lot', e.target.value)} disabled={editing}>
                    {type === 'offre_financiere' && <option value="">Tous les lots</option>}
                    {docs.data!.lots.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
                  </select>
                </label>
              )}
              {scope === 'staff' && (docs.data?.staff.length ?? 0) > 1 && (
                <label className="doc-control">
                  <span>Employé</span>
                  <select value={staff} onChange={(e) => set('staff', e.target.value)} disabled={editing}>
                    <option value="">Tout le personnel</option>
                    {docs.data!.staff.map((p) => <option key={p.id} value={p.id}>{p.full_name}</option>)}
                  </select>
                </label>
              )}
              {scope === 'delivery' && (docs.data?.deliveries.length ?? 0) > 1 && (
                <label className="doc-control">
                  <span>Livraison</span>
                  <select value={delivery || String(docs.data!.deliveries.at(-1)!.id)} onChange={(e) => set('delivery', e.target.value)}>
                    {docs.data!.deliveries.map((x) => <option key={x.id} value={x.id}>{x.number} du {x.delivered_on.split('-').reverse().join('/')}</option>)}
                  </select>
                </label>
              )}
              {/* Proforma, facture et bordereau portent leur propre date. */}
              {!OWN_DATE.includes(type) && (
                <label className="doc-control">
                  <span>Date du document</span>
                  <input type="date" value={date} onChange={(e) => set('date', e.target.value)} disabled={editing} />
                </label>
              )}
              {(b.signature_url || b.stamp_url) && (
                <label className="doc-check">
                  <input type="checkbox" checked={withSign} onChange={(e) => setWithSign(e.target.checked)} /> Signature et cachet
                </label>
              )}
              {!editing && <div className="zoom" role="group" aria-label="Zoom">
                <button type="button" onClick={() => step(-0.1)} aria-label="Réduire le zoom">−</button>
                <button type="button" className="zoom-value" onClick={() => setZoom(zoom === 'fit' ? 1 : 'fit')}
                  title={zoom === 'fit' ? 'Afficher en taille réelle' : 'Ajuster à la fenêtre'}>
                  {zoom === 'fit' ? 'Ajusté' : `${Math.round(scale * 100)} %`}
                </button>
                <button type="button" onClick={() => step(0.1)} aria-label="Agrandir le zoom">+</button>
              </div>}
            </div>

            <div className="doc-actions">
              {!editing ? (
                <>
                  {letter && !own && <button className="btn" onClick={() => setEditing(true)}><Icon name="edit" /> Modifier</button>}
                  {letter?.saved && !own && <span className="badge badge-blue">Modifiée pour ce marché</span>}
                  {replaceable && !own && (
                    <button className="btn" disabled={busy} onClick={() => ownInput.current?.click()}><Icon name="upload" /> Utiliser mon fichier</button>
                  )}
                  {!own && (
                    <button className="btn" disabled={busy || wording} onClick={toWord}>
                      <Icon name="download" /> {wording ? 'Préparation…' : 'Télécharger (Word)'}
                    </button>
                  )}
                  <button className="btn btn-primary" onClick={() => window.print()}><Icon name="print" /> Imprimer / PDF</button>
                </>
              ) : (
                <>
                  {d.templates.length > 1 && (
                    <label className="doc-control">
                      <span>Partir du modèle</span>
                      <select value={templateBody && templateBody.id > 0 ? templateBody.id : ''} onChange={(e) => {
                        const t = d.templates.find((x) => x.id === Number(e.target.value))
                        setTemplateBody(t ? { id: t.id, body: t.body } : null)
                      }}>
                        <option value="">Texte actuel</option>
                        {d.templates.map((t) => <option key={t.id} value={t.id}>{t.name}{t.is_default ? ' (par défaut)' : ''}</option>)}
                      </select>
                    </label>
                  )}
                  <button className="btn btn-primary" disabled={busy} onClick={saveForMarket}><Icon name="check" /> Enregistrer pour ce marché</button>
                  <button className="btn" disabled={busy} onClick={() => setSaveAs(saveAs === null ? '' : null)}><Icon name="plus" /> Enregistrer comme modèle</button>
                  {letter?.saved && <button className="btn btn-ghost" disabled={busy} onClick={reset}>Revenir au modèle</button>}
                  <button className="btn btn-ghost" onClick={() => { setEditing(false); setTemplateBody(null); setSaveAs(null); forgetDraft() }}>Annuler</button>
                </>
              )}
            </div>
            {editing && saveAs !== null && (
              <div className="inline-create doc-saveas">
                <div className="field">
                  <label htmlFor="saveas">Nom du nouveau modèle</label>
                  <input id="saveas" autoFocus value={saveAs} placeholder="Ex. Lettre de soumission — appel d'offres ouvert"
                    onChange={(e) => setSaveAs(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && saveAsTemplate()} />
                </div>
                <div className="inline-create-actions">
                  <button className="btn" disabled={busy || !saveAs.trim()} onClick={saveAsTemplate}><Icon name="check" /> Enregistrer le modèle</button>
                </div>
              </div>
            )}
            <input ref={ownInput} type="file" hidden accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,image/*"
              onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) attachOwn(f) }} />
            {own && (
              <div className="own-file-bar">
                <Icon name="paperclip" />
                <span className="grow">Votre fichier est utilisé pour ce document : <a href={own.url} target="_blank" rel="noopener"><b>{own.original_name}</b></a></span>
                <button className="btn btn-sm" disabled={busy} onClick={() => ownInput.current?.click()}>Remplacer</button>
                <button className="btn btn-sm btn-ghost" disabled={busy} onClick={backToGenerated}>Revenir au document généré</button>
              </div>
            )}
            {!editing && letter && letterDraft && (
              <DraftBanner savedAt={letterDraft.savedAt} what="Une modification de cette lettre non enregistrée"
                onDiscard={forgetDraft}
                onRestore={() => { setTemplateBody({ id: -1, body: letterDraft.value }); setEditing(true); setLetterDraft(null) }} />
            )}
            {!editing && d.sections.some((s) => s.html.includes('class="missing"')) && (
              <div className="note note-warn">
                <Icon name="alert" />
                <div>Des informations manquent (entre crochets). Complétez la fiche du marché ou Paramètres › Entreprise, ou modifiez la lettre.</div>
              </div>
            )}
          </div>
        )}

        <div className="docwin-stage" ref={stage}>
          {doc.isError ? (
            <div className="empty card"><p>{errorMessage(doc.error)}</p></div>
          ) : !d || !b ? (
            <div className="resource-loading"><div className="spinner" /></div>
          ) : (
            <>
              <PrintBands b={b} />
              <div className="papers" style={{ zoom: editing ? 1 : scale }}>
                {d.sections.map((s, i) => s.file ? <FileSheets key={`file-${s.type}-${s.lot_id ?? ''}-${s.staff_id ?? ''}-${i}`} file={s.file} /> : (
                  <PaperSheet key={`${s.type}-${s.lot_id ?? ''}-${s.staff_id ?? ''}-${i}`} b={b} fill={isInvoice(s.html) ? s.html : undefined}>
                    {editing && i === 0 && letter ? (
                      <LetterEditor key={templateBody?.id ?? 'current'} editorRef={editor} onInput={keepDraft} body={templateBody?.body ?? letter.body} values={letter.values} />
                    ) : (
                      <div className="doc-content" dangerouslySetInnerHTML={{ __html: s.html }} />
                    )}
                    {s.sign && <SignBlock sign={d.sign} b={b} withImages={withSign} />}
                  </PaperSheet>
                ))}
              </div>
            </>
          )}
        </div>
      </div>
    </div>,
    document.body,
  )
}
