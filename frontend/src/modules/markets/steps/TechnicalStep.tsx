import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { errorMessage } from '../../../shared/api/client'
import { uploadFile, useList } from '../../../shared/api/resources'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { AnnexesButton } from '../../documents/AnnexesButton'
import { docSearch, useMarketDocs } from '../../documents/api'
import { useMarketWrite, type MarketDetail, type MarketItem } from '../api'
import { DocButtons, SideCard, StepFoot } from './common'
import { useStepSave } from './useStepSave'

type Specs = Record<number, Record<number, { requested_spec: string; proposed_spec: string }>>

/** Étape 4 de la maquette : pièces à inclure, spécifications, pièces scannées. */
export function TechnicalStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('technique')
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const { save, error, busy } = useStepSave(m, 'technique')
  const [pieces, setPieces] = useState<string[]>(m.technical_pieces)
  const [sel, setSel] = useState(0)
  const [specs, setSpecs] = useState<Specs>({})
  const [uploading, setUploading] = useState(false)
  const fileInput = useRef<HTMLInputElement>(null)
  const staff = useList<{ id: number; full_name: string; position: string | null; years_experience: number | null }>('/staff', { per_page: 100 })

  const docs = useMarketDocs(m.id)
  /** Document de chaque pièce (les attestations de travail : un document par employé). */
  const docType = (piece: string) => (piece === 'attestations' ? 'attestation' : piece)
  const ownFile = (piece: string) => (docs.data?.documents.find((d) => d.type === docType(piece))?.own_file?.length ?? 0) > 0

  const lot = m.lots[Math.min(sel, m.lots.length - 1)]
  const scans = m.files.filter((f) => f.step === 'technique')
  const spec = (item: MarketItem, field: 'requested_spec' | 'proposed_spec') =>
    specs[lot.id]?.[item.id!]?.[field] ?? item[field] ?? ''

  const setSpec = (item: MarketItem, field: 'requested_spec' | 'proposed_spec', value: string) =>
    setSpecs((s) => {
      const current = s[lot.id]?.[item.id!] ?? { requested_spec: spec(item, 'requested_spec'), proposed_spec: spec(item, 'proposed_spec') }
      return { ...s, [lot.id]: { ...s[lot.id], [item.id!]: { ...current, [field]: value } } }
    })

  /** Les spécifications sont enregistrées avec les articles de chaque lot modifié. */
  async function saveSpecs() {
    for (const [lotId, changed] of Object.entries(specs)) {
      const l = m.lots.find((x) => x.id === Number(lotId))
      if (!l) continue
      await write.mutateAsync({
        method: 'put', url: `/lots/${l.id}`,
        data: { name: l.name, items: l.items.map(({ total_ht: _t, ...i }) => ({ ...i, ...changed[i.id!] })) },
      })
    }
    setSpecs({})
  }

  async function attach(file: File) {
    setUploading(true)
    try {
      const stored = await uploadFile(file)
      await write.mutateAsync({ method: 'post', url: '/files', data: { file_id: stored.id, step: 'technique', label: file.name } })
      toast('Pièce jointe ajoutée.')
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setUploading(false)
    }
  }

  return (
    <div className="step-grid">
      <div className="step-side">
        <section className="card step-card">
          <div className="card-h">
            <h3>4. Offre technique — pièces à inclure</h3>
            <span className="muted small">{done ? 'Terminée · ' : ''}{pieces.length} / {m.technical_catalog.length} cochées</span>
          </div>
          <div className="card-b">
            <p className="small muted step-intro">
              Les pièces sont produites à partir du dossier administratif de la structure (personnel, CV, situation juridique)
              et des articles du marché. Cochez celles exigées par ce dossier. Pour utiliser votre propre document à la place
              d'une pièce générée, ouvrez-la puis « Utiliser mon fichier ».
            </p>
            {error && <div className="alert alert-error" role="alert">{error}</div>}
            <div className="checks">
              {m.technical_catalog.map((p, i) => (
                <label key={p.key} className="check">
                  <input type="checkbox" checked={pieces.includes(p.key)}
                    onChange={(e) => setPieces((x) => (e.target.checked ? [...x, p.key] : x.filter((k) => k !== p.key)))} />
                  <span className="grow">{i + 1}. {p.label}</span>
                  {ownFile(p.key) && <span className="badge badge-blue">Votre fichier</span>}
                  <Link className="tiny piece-open" to={{ search: docSearch(docType(p.key)) }} onClick={(e) => e.stopPropagation()}>Ouvrir</Link>
                </label>
              ))}
            </div>
          </div>
        </section>

        <section className="card step-card">
          <div className="card-h"><h3>Résumé des spécifications techniques</h3></div>
          <div className="card-b">
            {m.lots.length > 1 && (
              <div className="chips" role="tablist" aria-label="Lots">
                {m.lots.map((l, i) => (
                  <button key={l.id} className="chip" aria-pressed={i === sel} onClick={() => setSel(i)}>{l.name.split(':')[0]}</button>
                ))}
              </div>
            )}
            {lot.items.length === 0 ? (
              <p className="muted small">Aucun article dans ce lot : ajoutez-les à l'étape « Offre financière ».</p>
            ) : (
              <div className="spec-rows">
                {lot.items.map((it) => (
                  <div key={it.id} className="spec-row">
                    <b className="small">{it.designation}</b>
                    <label>
                      Spécifications demandées (copiées du dossier)
                      <textarea value={spec(it, 'requested_spec')} onChange={(e) => setSpec(it, 'requested_spec', e.target.value)} />
                    </label>
                    <label>
                      Spécifications proposées
                      <textarea value={spec(it, 'proposed_spec')} onChange={(e) => setSpec(it, 'proposed_spec', e.target.value)} />
                    </label>
                  </div>
                ))}
              </div>
            )}
          </div>
        </section>

        <section className="card step-card">
          <div className="card-h"><h3>Pièces scannées à joindre</h3></div>
          <div className="card-b">
            {scans.length > 0 && (
              <div className="files-list">
                {scans.map((f) => (
                  <div key={f.id} className="file-chip">
                    <Icon name="paperclip" />
                    <a href={f.file.url} target="_blank" rel="noopener">{f.label || f.file.original_name}</a>
                    <button type="button" className="btn btn-ghost icon-btn" aria-label="Retirer la pièce"
                      onClick={() => write.mutate({ method: 'delete', url: `/files/${f.id}` })}>
                      <Icon name="close" />
                    </button>
                  </div>
                ))}
              </div>
            )}
            <button type="button" className="btn btn-block file-btn" disabled={uploading} onClick={() => fileInput.current?.click()}>
              <Icon name="upload" /> {uploading ? 'Envoi en cours…' : 'Joindre RCCM, attestations, prospectus…'}
            </button>
            <input ref={fileInput} type="file" hidden accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,image/*"
              onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) attach(f) }} />

            <StepFoot done={done} busy={busy || write.isPending}
              onSave={(complete) => save({ technical_pieces: pieces }, complete, saveSpecs)} />
          </div>
        </section>
      </div>

      <div className="step-side">
        <SideCard title="Export de l'offre technique">
          <p className="small muted">Les pièces cochées sont générées dans l'ordre de la liste ; les pièces scannées (pièces administratives à jour et pièces jointes ici) s'assemblent en un PDF.</p>
          <DocButtons marketId={m.id} docs={[['Offre technique complète', `${m.technical_pieces.length} pièce(s) générée(s)`, 'offre_technique']]} />
          <AnnexesButton market={m} block />
          {pieces.join() !== m.technical_pieces.join() && <p className="dirty-note">Enregistrez l'étape pour mettre à jour l'offre générée.</p>}
        </SideCard>
        <SideCard title="Personnel proposé">
          {(staff.data?.data ?? []).length === 0
            ? <p className="muted small">Aucun membre du personnel enregistré (Paramètres › Personnel).</p>
            : staff.data!.data.map((s) => (
              <div key={s.id} className="staff-line">
                <span className="avatar">{s.full_name.split(' ').map((x) => x[0]).slice(0, 2).join('')}</span>
                <span>
                  <b className="small">{s.full_name}</b>
                  <span className="muted tiny" style={{ display: 'block' }}>
                    {[s.position, s.years_experience ? `${s.years_experience} ans` : null].filter(Boolean).join(' · ')}
                  </span>
                </span>
              </div>
            ))}
        </SideCard>
      </div>
    </div>
  )
}
