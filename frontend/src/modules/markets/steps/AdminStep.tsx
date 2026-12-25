import { useRef, useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { uploadFile } from '../../../shared/api/resources'
import { todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useToast } from '../../../shared/ui/Toast'
import { useMarketWrite, type MarketDetail } from '../api'
import { DocButtons, SideCard, StepFoot } from './common'
import { useStepSave } from './useStepSave'

const PIECE_STATUS: Record<string, { label: string; tone: string }> = {
  valide: { label: 'À jour', tone: 'badge-green' },
  sans_expiration: { label: 'À jour', tone: 'badge-green' },
  expire_bientot: { label: 'Expire bientôt', tone: 'badge-amber' },
  expiree: { label: 'Expirée', tone: 'badge-red' },
  manquante: { label: 'Absente du dossier', tone: 'badge-red' },
}

type PieceRow = { included: boolean; copies: number; file_id: number | null; file_name: string | null; file_url: string | null; provided_at: string }

/**
 * Étape 6 (facultative) : pièces administratives transmises à l'autorité après la soumission,
 * bordereau d'envoi généré à partir des pièces cochées, accusé de réception.
 */
export function AdminStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('administratif')
  const toast = useToast()
  const write = useMarketWrite(m.id)
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'administratif')
  const [values, setValues] = useState<Values>({
    pieces_deadline: m.pieces_deadline,
    dispatch_recipient: m.dispatch_recipient ?? m.dispatch_recipient_default,
    dispatch_salutation_id: m.dispatch_salutation_id,
    dispatch_file_id: m.dispatch_file_id,
    receipt_file_id: m.receipt_file_id,
  })
  const [rows, setRows] = useState<Record<number, PieceRow>>(() => Object.fromEntries(m.admin_pieces.map((p) => [p.type.id, {
    included: p.included, copies: p.copies, file_id: p.market_file_id,
    file_name: p.market_file?.original_name ?? null, file_url: p.market_file?.url ?? null, provided_at: p.provided_at ?? '',
  }])))
  const [dirty, setDirty] = useState(false)
  const [uploading, setUploading] = useState<number | null>(null)
  const fileInput = useRef<HTMLInputElement>(null)
  const target = useRef<number | null>(null)

  const setRow = (id: number, patch: Partial<PieceRow>) => {
    setRows((all) => ({ ...all, [id]: { ...all[id], ...patch } }))
    setDirty(true)
  }
  const included = m.admin_pieces.filter((p) => rows[p.type.id]?.included)
  const missing = included.filter((p) => !rows[p.type.id]?.provided_at).length

  async function attach(file: File) {
    const id = target.current
    if (id === null) return
    setUploading(id)
    try {
      const stored = await uploadFile(file)
      setRow(id, { file_id: stored.id, file_name: stored.original_name, file_url: stored.url })
    } catch (err) {
      toast(errorMessage(err), 'error')
    } finally {
      setUploading(null)
    }
  }

  /** Les pièces s'enregistrent avant l'étape (incluses, exemplaires, fichier, date de remise). */
  async function savePieces() {
    if (!dirty) return
    await write.mutateAsync({
      method: 'put', url: '/admin-pieces', data: {
        pieces: Object.entries(rows).map(([id, r]) => ({
          admin_piece_type_id: Number(id), included: r.included, copies: Math.max(1, Number(r.copies) || 1),
          file_id: r.file_id, provided_at: r.provided_at || null,
        })),
      },
    })
    setDirty(false)
  }

  const fields: FieldDef[] = [
    { name: 'pieces_deadline', label: "Délai fixé par l'autorité", type: 'date', hint: "Un rappel s'affiche sous la cloche tant qu'une pièce cochée n'est pas remise." },
    { name: 'dispatch_recipient', label: 'Destinataire du bordereau', placeholder: m.dispatch_recipient_default, wide: true,
      hint: 'Après « À » : par exemple « Directeur des Marchés Publics du CHU-T » ou « Personne Responsable de la Commande Publique ».' },
    { name: 'dispatch_salutation_id', label: "Formule d'appel", type: 'select',
      optionsFrom: { endpoint: '/salutations', label: (r) => String(r.name) }, hint: '« Veuillez agréer, Monsieur le Directeur… »' },
  ]
  const files: FieldDef[] = [
    { name: 'dispatch_file_id', label: "Bordereau d'envoi signé (scan)", type: 'file', fileRelation: 'dispatch_file', hint: 'Facultatif : copie signée et déchargée.' },
    { name: 'receipt_file_id', label: 'Accusé de réception', type: 'file', fileRelation: 'receipt_file', hint: "Décharge remise par l'autorité." },
  ]
  const change = (n: string, v: unknown) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>6. Dossier administratif</h3>
          <span className={`badge ${done ? 'badge-green' : 'badge-grey'}`}>{done ? 'Terminée' : 'Facultative'}</span>
        </div>
        <div className="card-b">
          <p className="muted small step-intro">
            Pièces administratives demandées par l'autorité après la soumission. Cochez celles à transmettre : elles forment le bordereau d'envoi.
            Cette étape ne bloque pas la suite.
          </p>
          {error && <div className="alert alert-error" role="alert">{error}</div>}
          <FormFields fields={fields} values={values} errors={errors} onChange={change} />

          <div className="bids-head">
            <h4 className="subhead">Pièces à transmettre</h4>
            <span className={`badge ${missing ? 'badge-amber' : 'badge-green'}`}>
              {included.length === 0 ? 'Aucune pièce cochée' : missing ? `${missing} à remettre sur ${included.length}` : 'Toutes remises'}
            </span>
          </div>
          <ul className="provide-list admin-pieces">
            {m.admin_pieces.map((p) => {
              const r = rows[p.type.id]
              const st = PIECE_STATUS[p.company_status]
              return (
                <li key={p.type.id} className={`${r.included ? '' : 'is-off'}${r.included && r.provided_at ? ' is-provided' : ''}`}>
                  <label className="provide-name">
                    <input type="checkbox" checked={r.included} aria-label={`Transmettre ${p.type.code}`}
                      onChange={(e) => setRow(p.type.id, { included: e.target.checked })} />
                    <b>{p.type.code}</b> <span className="small">{p.type.name}</span>
                    <span className={`badge ${st.tone}`}>{st.label}</span>
                  </label>
                  {r.included && (
                    <div className="piece-tools">
                      <label className="copies">
                        <span className="tiny muted">Exemplaires</span>
                        <input type="number" min={1} max={50} value={r.copies} aria-label={`Exemplaires ${p.type.code}`}
                          onChange={(e) => setRow(p.type.id, { copies: Math.max(1, Number(e.target.value) || 1) })} />
                      </label>
                      <span className="piece-file">
                        {r.file_id ? (
                          <>
                            <a className="small" href={r.file_url ?? '#'} target="_blank" rel="noopener"><Icon name="paperclip" /> {r.file_name ?? 'Fichier joint'}</a>
                            <button type="button" className="btn btn-ghost icon-btn" aria-label={`Retirer le fichier ${p.type.code}`}
                              onClick={() => setRow(p.type.id, { file_id: null, file_name: null, file_url: null })}><Icon name="x" /></button>
                          </>
                        ) : (
                          <>
                            {p.file && <a className="tiny" href={p.file.url} target="_blank" rel="noopener">Pièce du dossier</a>}
                            <button type="button" className="btn btn-sm btn-ghost" disabled={uploading === p.type.id}
                              onClick={() => { target.current = p.type.id; fileInput.current?.click() }}>
                              <Icon name="upload" /> {uploading === p.type.id ? 'Envoi…' : 'Joindre'}
                            </button>
                          </>
                        )}
                      </span>
                      <span className="provide-at">
                        {r.provided_at ? (
                          <>
                            <Icon name="check" className="icon ok" />
                            <input type="date" aria-label={`Date de remise ${p.type.code}`} value={r.provided_at}
                              onChange={(e) => setRow(p.type.id, { provided_at: e.target.value })} />
                            <button type="button" className="btn btn-ghost icon-btn" aria-label={`Annuler la remise ${p.type.code}`}
                              onClick={() => setRow(p.type.id, { provided_at: '' })}><Icon name="x" /></button>
                          </>
                        ) : (
                          <button type="button" className="btn btn-sm" onClick={() => setRow(p.type.id, { provided_at: todayIso() })}>Remise aujourd'hui</button>
                        )}
                      </span>
                    </div>
                  )}
                </li>
              )
            })}
          </ul>
          <input ref={fileInput} type="file" hidden accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.doc,.docx,image/*"
            onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) attach(f) }} />
          <p className="muted tiny">
            La liste des pièces se règle dans Paramètres › Pièces administratives. « Pièce du dossier » : la pièce à jour du dossier de la structure ;
            « Joindre » : un fichier propre à ce marché.
          </p>

          <hr className="sep" />
          <FormFields fields={files} values={values} errors={errors} item={m as never} onChange={change} />

          {dirty && <p className="dirty-note">Modifications non enregistrées</p>}
          <StepFoot done={done} busy={busy || write.isPending}
            onSave={async (complete) => {
              const ok = await save({
                pieces_deadline: values.pieces_deadline || null,
                dispatch_recipient: values.dispatch_recipient || null,
                dispatch_salutation_id: values.dispatch_salutation_id ?? null,
                dispatch_file_id: values.dispatch_file_id ?? null,
                receipt_file_id: values.receipt_file_id ?? null,
              }, complete, savePieces)
              if (ok && !complete) setDirty(false)
            }} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title="Bordereau d'envoi">
          <p className="small muted">Généré avec les pièces cochées et leur nombre d'exemplaires. Enregistrez d'abord vos changements.</p>
          <DocButtons marketId={m.id} docs={[
            ["Bordereau d'envoi des pièces administratives", 'Modèle pré-rempli, modifiable', 'bordereau_envoi'],
          ]} />
          {dirty && <p className="dirty-note">Enregistrez pour mettre à jour le bordereau.</p>}
        </SideCard>
      </div>
    </div>
  )
}
