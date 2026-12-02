import { useEffect, useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { todayIso } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { useBranding, useMarketDocs, type DocResponse } from './api'
import { LetterEditor, type LetterEditorHandle } from './LetterEditor'
import { PaperSheet, PrintBands, SignBlock } from './Paper'
import './document.css'

/**
 * Aperçu d'un document d'un marché sur papier à en-tête, prêt à imprimer ou enregistrer en PDF
 * (« Imprimer » puis « Enregistrer au format PDF »). Les lettres se modifient pour ce marché.
 */
export function DocumentPage() {
  const { id, type } = useParams()
  const [params, setParams] = useSearchParams()
  const qc = useQueryClient()
  const toast = useToast()
  const lot = params.get('lot') ?? ''
  const staff = params.get('staff') ?? ''
  const date = params.get('date') ?? todayIso()
  const [withSign, setWithSign] = useState(true)
  const [editing, setEditing] = useState(false)
  const [templateBody, setTemplateBody] = useState<{ id: number; body: string } | null>(null)
  const [saveAs, setSaveAs] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const editor = useRef<LetterEditorHandle>(null)

  const branding = useBranding()
  const docs = useMarketDocs(id!)
  const key = ['/markets', 'doc', id, type, lot, staff, date]
  const doc = useQuery({
    queryKey: key,
    queryFn: async () => (await api.get<DocResponse>(`/markets/${id}/documents/${type}`, { params: { lot: lot || undefined, staff: staff || undefined, date } })).data,
  })

  // Nom proposé pour le PDF : « Lettre de soumission - CHR-DR ».
  useEffect(() => {
    const previous = document.title
    if (doc.data) document.title = `${doc.data.title} - ${doc.data.market.title.slice(0, 60)}`
    return () => { document.title = previous }
  }, [doc.data])

  const set = (k: string, v: string) => {
    const next = new URLSearchParams(params)
    if (v) next.set(k, v)
    else next.delete(k)
    setParams(next, { replace: true })
  }

  if (doc.isLoading || branding.isLoading) return <div className="resource-loading"><div className="spinner" /></div>
  if (doc.isError || !doc.data || !branding.data) {
    return <div className="empty card"><p>{errorMessage(doc.error)}</p><Link className="btn" to={`/marches/public/${id}/documents`}>Retour</Link></div>
  }

  const d = doc.data
  const b = branding.data
  const entry = docs.data?.documents.find((x) => x.type === type)
  const scope = entry?.scope
  const first = d.sections[0]
  const letter = d.sections.length === 1 && first.kind === 'letter' ? first.letter : undefined
  const scopeId = first.lot_id ?? first.staff_id ?? null

  async function saveForMarket() {
    const body = editor.current?.body()
    if (!body) return
    setBusy(true)
    try {
      await api.put(`/markets/${id}/documents/${type}`, { body, scope_id: scopeId, document_template_id: templateBody?.id ?? letter?.template_id })
      await qc.invalidateQueries({ queryKey: ['/markets', 'doc', id] })
      qc.invalidateQueries({ queryKey: ['/markets', 'docs', id] })
      toast('Lettre enregistrée pour ce marché.')
      setEditing(false)
      setTemplateBody(null)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  async function saveAsTemplate() {
    const body = editor.current?.body()
    if (!body || !saveAs?.trim()) return
    setBusy(true)
    try {
      await api.post('/document-templates', { type, name: saveAs.trim(), body })
      await qc.invalidateQueries({ queryKey: key })
      qc.invalidateQueries({ queryKey: ['/document-templates'] })
      toast('Modèle enregistré : il sera proposé pour les prochains marchés.')
      setSaveAs(null)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  async function reset() {
    setBusy(true)
    try {
      await api.delete(`/markets/${id}/documents/${type}`, { params: { scope_id: scopeId ?? undefined } })
      await qc.invalidateQueries({ queryKey: ['/markets', 'doc', id] })
      qc.invalidateQueries({ queryKey: ['/markets', 'docs', id] })
      toast('Lettre remise au modèle.')
      setEditing(false)
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className={`docpage${editing ? " is-editing" : ""}`}>
      <div className="doc-toolbar no-print">
        <div className="doc-toolbar-head">
          <Link to={`/marches/public/${id}/documents`} className="btn btn-ghost btn-sm"><Icon name="arrowRight" className="icon flip" /> Documents du marché</Link>
          <h1>{d.title}</h1>
          <p className="muted small">{d.market.title}</p>
        </div>

        <div className="doc-controls">
          {(scope === 'lot' && (docs.data?.lots.length ?? 0) > 1) && (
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
          <label className="doc-control">
            <span>Date du document</span>
            <input type="date" value={date} onChange={(e) => set('date', e.target.value)} disabled={editing} />
          </label>
          {(b.signature_url || b.stamp_url) && (
            <label className="doc-check">
              <input type="checkbox" checked={withSign} onChange={(e) => setWithSign(e.target.checked)} />
              Signature et cachet
            </label>
          )}
        </div>

        <div className="doc-actions">
          {letter && !editing && (
            <button className="btn" onClick={() => setEditing(true)}><Icon name="edit" /> Modifier la lettre</button>
          )}
          {letter && !editing && letter.saved && (
            <span className="badge badge-blue">Modifiée pour ce marché</span>
          )}
          {!editing && (
            <button className="btn btn-primary" onClick={() => window.print()}><Icon name="download" /> Imprimer / PDF</button>
          )}
          {editing && (
            <>
              {d.templates.length > 1 && (
                <label className="doc-control">
                  <span>Partir du modèle</span>
                  <select value={templateBody?.id ?? ''} onChange={(e) => {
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
              <button className="btn btn-ghost" onClick={() => { setEditing(false); setTemplateBody(null); setSaveAs(null) }}>Annuler</button>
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
        {!editing && d.sections.some((s) => s.html.includes('class="missing"')) && (
          <div className="note note-warn">
            <Icon name="alert" />
            <div>Des informations manquent (entre crochets). Complétez la fiche du marché ou Paramètres › Entreprise, ou modifiez la lettre.</div>
          </div>
        )}
      </div>

      <PrintBands b={b} />
      <div className="papers">
        {d.sections.map((s, i) => (
          <PaperSheet key={`${s.type}-${s.lot_id ?? ''}-${s.staff_id ?? ''}-${i}`} b={b}>
            {editing && i === 0 && letter ? (
              <LetterEditor key={templateBody?.id ?? 'current'} editorRef={editor}
                body={templateBody?.body ?? letter.body} values={letter.values} />
            ) : (
              <div className="doc-content" dangerouslySetInnerHTML={{ __html: s.html }} />
            )}
            {s.sign && <SignBlock sign={d.sign} b={b} withImages={withSign} />}
          </PaperSheet>
        ))}
      </div>
    </div>
  )
}
