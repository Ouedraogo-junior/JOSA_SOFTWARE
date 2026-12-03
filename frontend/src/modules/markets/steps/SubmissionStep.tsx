import { useEffect, useMemo, useRef, useState } from 'react'
import { errorMessage } from '../../../shared/api/client'
import { fieldErrors, useList } from '../../../shared/api/resources'
import { fcfa, frDate, num, todayIso } from '../../../shared/lib/format'
import { FormFields } from '../../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../../shared/ui/form/fields'
import { Icon } from '../../../shared/ui/Icon'
import { useSession } from '../../core/auth/session'
import { useMarketWrite, type MarketDetail } from '../api'
import { analyse, pct, type Offer } from './analysis'
import { SideCard, StepBadge, StepFoot } from './common'
import { useStepSave } from './useStepSave'

type Row = { key: string; name: string; amount_read: number | null; amount_corrected: number | null; observations: string }
type LotBids = { self: Omit<Row, 'name' | 'key'>; rows: Row[] }

const PIECE_STATUS: Record<string, { label: string; tone: string }> = {
  valide: { label: 'À jour', tone: 'badge-green' },
  sans_expiration: { label: 'À jour', tone: 'badge-green' },
  expire_bientot: { label: 'Expire bientôt', tone: 'badge-amber' },
  expiree: { label: 'Expirée', tone: 'badge-red' },
  manquante: { label: 'Absente du dossier', tone: 'badge-red' },
}

let seq = 0
const newKey = () => `n${++seq}`
const signed = (v: number) => `${v > 0 ? '+' : v < 0 ? '−' : ''}${fcfa(Math.abs(Math.round(v)))}`
const money = (v: string) => (v.replace(/\D/g, '') ? Number(v.replace(/\D/g, '')) : null)

/**
 * Étape 5 de la maquette : dépôt, tableau des soumissionnaires, classement ;
 * ajouts du cahier des charges v0.2 : analyse (moyenne, écart), simulation, bordereau d'envoi, pièces à fournir.
 */
export function SubmissionStep({ market: m }: { market: MarketDetail }) {
  const done = m.completed_steps.includes('soumission')
  const { structure } = useSession()
  const write = useMarketWrite(m.id)
  const { save, errors, setErrors, error, busy } = useStepSave(m, 'soumission')
  const competitors = useList<{ id: number; name: string }>('/competitors', { per_page: 500 })
  const selfName = structure?.acronym ?? structure?.name ?? 'Notre offre'
  const who = m.authority?.acronym ?? m.authority?.name ?? ''

  const [deposit, setDeposit] = useState<Values>({
    submitted_at: (m.submitted_at ?? m.deposit_deadline ?? '').replace(' ', 'T').slice(0, 16),
    submission_place: m.submission_place ?? `Secrétariat de la PRM ${who}`,
    receipt_file_id: m.receipt_file_id,
    dispatch_file_id: m.dispatch_file_id,
  })
  const [lotIndex, setLotIndex] = useState(0)
  const [bids, setBids] = useState<Record<number, LotBids>>(() => Object.fromEntries(m.lots.map((l) => {
    const own = m.bids.filter((b) => b.market_lot_id === l.id)
    const self = own.find((b) => b.is_self)
    return [l.id, {
      self: {
        amount_read: self?.amount_read ?? l.totals.offer,
        amount_corrected: self?.amount_corrected ?? null,
        observations: self?.observations ?? '',
      },
      rows: own.filter((b) => !b.is_self).map((b) => ({
        key: String(b.id), name: b.competitor?.name ?? '', amount_read: b.amount_read,
        amount_corrected: b.amount_corrected, observations: b.observations ?? '',
      })),
    }]
  })))
  const [dirtyLots, setDirtyLots] = useState<Set<number>>(new Set())
  const [pieces, setPieces] = useState(() => ({
    deadline: m.pieces_deadline ?? '',
    provided: Object.fromEntries(m.admin_pieces.map((p) => [p.type.id, p.provided_at ?? ''])) as Record<number, string>,
  }))
  const [piecesDirty, setPiecesDirty] = useState(false)
  const [simulated, setSimulated] = useState<number | null>(null)
  const [localError, setLocalError] = useState<string | null>(null)
  const focusKey = useRef<string | null>(null)
  const table = useRef<HTMLDivElement>(null)

  const lot = m.lots[Math.min(lotIndex, m.lots.length - 1)]
  const current = bids[lot.id]

  // Nouveau soumissionnaire : le curseur va dans son nom.
  useEffect(() => {
    if (!focusKey.current) return
    table.current?.querySelector<HTMLInputElement>(`[data-bid="${focusKey.current}"]`)?.focus()
    focusKey.current = null
  })

  const touch = (fn: (b: LotBids) => LotBids) => {
    setBids((all) => ({ ...all, [lot.id]: fn(all[lot.id]) }))
    setDirtyLots((d) => new Set(d).add(lot.id))
    setLocalError(null)
  }
  const setRow = (key: string, patch: Partial<Row>) => touch((b) => ({ ...b, rows: b.rows.map((r) => (r.key === key ? { ...r, ...patch } : r)) }))
  const addRow = () => {
    const key = newKey()
    touch((b) => ({ ...b, rows: [...b.rows, { key, name: '', amount_read: null, amount_corrected: null, observations: '' }] }))
    focusKey.current = key
  }

  const offers: Offer[] = useMemo(() => [
    { key: 'self', name: selfName, self: true, amount: current.self.amount_corrected ?? current.self.amount_read },
    ...current.rows.map((r) => ({ key: r.key, name: r.name || 'Sans nom', self: false, amount: r.amount_corrected ?? r.amount_read })),
  ], [current, selfName])
  const real = analyse(offers)
  const sim = analyse(offers, simulated ?? real.self?.amount ?? null)

  /** Enregistre les tableaux modifiés et les pièces remises, avant l'étape. */
  async function saveTables() {
    for (const id of dirtyLots) {
      const b = bids[id]
      try {
        await write.mutateAsync({
          method: 'put', url: `/bids/${id}`, data: {
            self: { ...b.self, observations: b.self.observations || null },
            bids: b.rows.filter((r) => r.name.trim() || r.amount_read).map((r) => ({
              name: r.name, amount_read: r.amount_read, amount_corrected: r.amount_corrected, observations: r.observations || null,
            })),
          },
        })
      } catch (err) {
        setLotIndex(m.lots.findIndex((l) => l.id === id))
        const message = Object.values(fieldErrors(err)).find(Boolean) ?? errorMessage(err)
        setLocalError(message)
        throw err
      }
    }
    setDirtyLots(new Set())
    if (piecesDirty) {
      await write.mutateAsync({
        method: 'put', url: '/admin-pieces', data: {
          pieces_deadline: pieces.deadline || null,
          pieces: Object.entries(pieces.provided).map(([id, at]) => ({ admin_piece_type_id: Number(id), provided_at: at || null })),
        },
      })
      setPiecesDirty(false)
    }
  }

  const depositFields: FieldDef[] = [
    { name: 'submitted_at', label: 'Date et heure de dépôt', type: 'datetime-local', required: true },
    { name: 'submission_place', label: 'Lieu de dépôt' },
    { name: 'dispatch_file_id', label: "Bordereau d'envoi", type: 'file', fileRelation: 'dispatch_file', hint: 'Préparé par la secrétaire, à joindre.' },
    { name: 'receipt_file_id', label: 'Accusé de réception', type: 'file', fileRelation: 'receipt_file', hint: 'Décharge remise au dépôt (facultatif).' },
  ]
  const missingPieces = m.admin_pieces.filter((p) => !pieces.provided[p.type.id]).length
  const known = Object.entries(m.competitor_history).filter(([, h]) => h.markets > 0)

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>5. Soumission</h3>
          <StepBadge done={done} label={done ? 'Offre déposée' : undefined} tone="badge-blue" />
        </div>
        <div className="card-b">
          {(localError || error) && <div className="alert alert-error" role="alert">{localError ?? error}</div>}
          <FormFields fields={depositFields} values={deposit} errors={errors} item={m as never}
            onChange={(n, v) => { setDeposit((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />

          <hr className="sep" />
          <div className="bids-head">
            <h4 className="subhead">Ouverture des plis : tableau des soumissionnaires</h4>
            <button type="button" className="btn btn-sm" onClick={addRow}><Icon name="plus" /> Ajouter un soumissionnaire</button>
          </div>
          {m.lots.length > 1 && (
            <div className="chips" role="tablist" aria-label="Lots">
              {m.lots.map((l, i) => (
                <button key={l.id} className="chip" aria-pressed={i === lotIndex} onClick={() => { setLotIndex(i); setSimulated(null) }}>
                  {l.name.split(':')[0]}{dirtyLots.has(l.id) ? ' •' : ''}
                </button>
              ))}
            </div>
          )}

          <div className="bids" ref={table}>
            <div className="bid-row bid-head" aria-hidden>
              <span>Entreprise</span><span>Montant lu ({m.amounts_mode})</span><span>Montant corrigé</span><span>Observations</span><span />
            </div>
            <div className="bid-row is-self">
              <label><span>Entreprise</span><b>{selfName} <span className="muted tiny">(notre offre)</span></b></label>
              <label><span>Montant lu ({m.amounts_mode})</span>
                <input inputMode="numeric" value={num(current.self.amount_read ?? 0)}
                  onChange={(e) => touch((b) => ({ ...b, self: { ...b.self, amount_read: money(e.target.value) } }))} /></label>
              <label><span>Montant corrigé</span>
                <input inputMode="numeric" placeholder="—" value={current.self.amount_corrected ? num(current.self.amount_corrected) : ''}
                  onChange={(e) => touch((b) => ({ ...b, self: { ...b.self, amount_corrected: money(e.target.value) } }))} /></label>
              <label><span>Observations</span>
                <input value={current.self.observations} onChange={(e) => touch((b) => ({ ...b, self: { ...b.self, observations: e.target.value } }))} /></label>
              <span />
            </div>
            {current.rows.map((r) => (
              <div key={r.key} className="bid-row">
                <label><span>Entreprise</span>
                  <input data-bid={r.key} list="competitors-list" placeholder="Nom de l'entreprise" value={r.name}
                    onChange={(e) => setRow(r.key, { name: e.target.value })} /></label>
                <label><span>Montant lu ({m.amounts_mode})</span>
                  <input inputMode="numeric" value={r.amount_read ? num(r.amount_read) : ''} onChange={(e) => setRow(r.key, { amount_read: money(e.target.value) })} /></label>
                <label><span>Montant corrigé</span>
                  <input inputMode="numeric" placeholder="—" value={r.amount_corrected ? num(r.amount_corrected) : ''}
                    onChange={(e) => setRow(r.key, { amount_corrected: money(e.target.value) })} /></label>
                <label><span>Observations</span>
                  <input value={r.observations} onChange={(e) => setRow(r.key, { observations: e.target.value })} /></label>
                <button type="button" className="btn btn-ghost icon-btn" aria-label={`Retirer ${r.name || 'la ligne'}`}
                  onClick={() => touch((b) => ({ ...b, rows: b.rows.filter((x) => x.key !== r.key) }))}><Icon name="trash" /></button>
              </div>
            ))}
            {current.rows.length === 0 && (
              <p className="muted small bids-empty">Après l'ouverture des plis, ajoutez les autres soumissionnaires et leurs montants.</p>
            )}
          </div>
          <datalist id="competitors-list">
            {(competitors.data?.data ?? []).map((c) => <option key={c.id} value={c.name} />)}
          </datalist>
          <p className="muted tiny">Les nouvelles entreprises rejoignent la liste des concurrents ; leur historique sert pour les marchés suivants.</p>

          <hr className="sep" />
          <div className="bids-head">
            <h4 className="subhead">Pièces administratives à fournir après la soumission</h4>
            <span className={`badge ${missingPieces ? 'badge-amber' : 'badge-green'}`}>
              {missingPieces ? `${missingPieces} à remettre` : 'Toutes remises'}
            </span>
          </div>
          <div className="field pieces-deadline">
            <label htmlFor="pieces-deadline">Délai fixé par l'autorité</label>
            <input id="pieces-deadline" type="date" value={pieces.deadline}
              onChange={(e) => { setPieces((p) => ({ ...p, deadline: e.target.value })); setPiecesDirty(true) }} />
            <span className="field-hint">Un rappel s'affiche sous la cloche tant qu'une pièce manque.</span>
          </div>
          <ul className="provide-list">
            {m.admin_pieces.map((p) => {
              const st = PIECE_STATUS[p.company_status]
              const at = pieces.provided[p.type.id]
              return (
                <li key={p.type.id} className={at ? 'is-provided' : undefined}>
                  <span className="provide-name">
                    <b>{p.type.code}</b> <span className="small">{p.type.name}</span>
                    <span className={`badge ${st.tone}`}>{st.label}</span>
                    {p.file && <a className="tiny" href={p.file.url} target="_blank" rel="noopener">Voir la pièce</a>}
                  </span>
                  <span className="provide-at">
                    {at ? (
                      <>
                        <Icon name="check" className="icon ok" />
                        <input type="date" aria-label={`Date de remise ${p.type.code}`} value={at}
                          onChange={(e) => { setPieces((x) => ({ ...x, provided: { ...x.provided, [p.type.id]: e.target.value } })); setPiecesDirty(true) }} />
                        <button type="button" className="btn btn-ghost icon-btn" aria-label={`Annuler la remise ${p.type.code}`}
                          onClick={() => { setPieces((x) => ({ ...x, provided: { ...x.provided, [p.type.id]: '' } })); setPiecesDirty(true) }}><Icon name="x" /></button>
                      </>
                    ) : (
                      <button type="button" className="btn btn-sm"
                        onClick={() => { setPieces((x) => ({ ...x, provided: { ...x.provided, [p.type.id]: todayIso() } })); setPiecesDirty(true) }}>
                        Remise aujourd'hui
                      </button>
                    )}
                  </span>
                </li>
              )
            })}
          </ul>

          {(dirtyLots.size > 0 || piecesDirty) && <p className="dirty-note">Modifications non enregistrées</p>}
          <StepFoot done={done} busy={busy || write.isPending}
            onSave={(complete) => save({
              submitted_at: deposit.submitted_at ? String(deposit.submitted_at).replace('T', ' ') : null,
              submission_place: deposit.submission_place || null,
              receipt_file_id: deposit.receipt_file_id ?? null,
              dispatch_file_id: deposit.dispatch_file_id ?? null,
              pieces_deadline: pieces.deadline || null,
            }, complete, saveTables)} />
        </div>
      </section>

      <div className="step-side">
        <SideCard title={m.lots.length > 1 ? `Analyse des offres — ${lot.name.split(':')[0]}` : 'Analyse des offres'}>
          {real.count < 2 || !real.self ? (
            <p className="muted small">Saisissez au moins une autre offre pour comparer.</p>
          ) : (
            <>
              <div className="sum">
                <div><span>Notre offre</span><b className="mono">{fcfa(real.self.amount)}</b></div>
                <div><span>Moyenne des {real.count} offres</span><span className="mono">{fcfa(Math.round(real.average))}</span></div>
                <div><span>Écart à la moyenne</span><span className="mono">{signed(real.self.gapAverage)} ({pct(real.self.gapAveragePct)})</span></div>
                <div><span>Moins-disant</span><span className="mono">{fcfa(real.min)}</span></div>
                <div className="tot"><span>Rang</span><span>{real.self.rank} / {real.count}</span></div>
              </div>
              <p className="analysis-verdict">
                <span className={`badge badge-dot ${real.self.below ? 'badge-green' : 'badge-amber'}`}>
                  {real.self.below ? 'En dessous de la moyenne' : 'Au-dessus de la moyenne'}
                </span>
                {real.self.rank === 1 ? <span className="badge badge-blue">Moins-disant</span>
                  : <span className="muted small">{pct(real.self.gapMinPct)} par rapport au moins-disant</span>}
              </p>
            </>
          )}
        </SideCard>

        <SideCard title="Classement provisoire">
          {real.ranked.length === 0 ? <p className="muted small">Aucune offre saisie.</p> : (
            <ol className="ranking">
              {real.ranked.map((o) => (
                <li key={o.key} className={o.self ? 'is-self' : undefined}>
                  <span className="rank">{o.rank}</span>
                  <span className="rank-name"><b>{o.name}</b><span className="mono tiny muted">{fcfa(o.amount)}</span></span>
                  <span className="small">{o.rank === 1 ? 'moins-disant' : pct(o.gapMinPct)}</span>
                </li>
              ))}
            </ol>
          )}
          <p className="tiny muted">Classement sur le montant corrigé, sinon le montant lu.</p>
        </SideCard>

        {real.count >= 2 && real.self && (
          <SideCard title="Simulation de notre montant">
            <div className="field">
              <label htmlFor="simulate">Montant simulé ({m.amounts_mode})</label>
              <input id="simulate" inputMode="numeric" value={num(simulated ?? real.self.amount)}
                onChange={(e) => setSimulated(money(e.target.value))} />
            </div>
            {sim.self && (
              <div className="sum simulation">
                <div><span>Rang obtenu</span><b>{sim.self.rank} / {sim.count}</b></div>
                <div><span>Nouvelle moyenne</span><span className="mono">{fcfa(Math.round(sim.average))}</span></div>
                <div><span>Écart à la moyenne</span><span className="mono">{pct(sim.self.gapAveragePct)}</span></div>
                <div><span>Écart au moins-disant</span><span className="mono">{sim.self.rank === 1 ? 'moins-disant' : pct(sim.self.gapMinPct)}</span></div>
              </div>
            )}
            {(() => {
              const others = real.ranked.filter((o) => !o.self)
              const best = others.length ? others[0].amount : null
              return best ? (
                <p className="small">Pour être moins-disant, il faut une offre inférieure à <b className="mono">{fcfa(best)}</b>
                  {' '}({pct((best / real.self!.amount - 1) * 100)} par rapport à notre offre).</p>
              ) : null
            })()}
            <div className="sim-actions">
              {simulated !== null && <button type="button" className="btn btn-sm btn-ghost" onClick={() => setSimulated(null)}>Revenir à notre offre</button>}
            </div>
            <p className="tiny muted">La simulation ne modifie ni le tableau ni l'offre déposée.</p>
          </SideCard>
        )}

        {known.length > 0 && (
          <SideCard title="Concurrents déjà rencontrés">
            {known.map(([id, h]) => {
              const name = m.bids.find((b) => String(b.competitor?.id) === id)?.competitor?.name
              return (
                <div key={id} className="known-line">
                  <b className="small">{name}</b>
                  <span className="muted tiny">
                    {h.markets} autre{h.markets > 1 ? 's' : ''} marché{h.markets > 1 ? 's' : ''}
                    {h.average_gap !== null && <> · en moyenne {pct(h.average_gap)} par rapport à nous</>}
                  </span>
                </div>
              )
            })}
          </SideCard>
        )}

        {m.submitted_at && (
          <SideCard title="Dépôt">
            <dl className="kv">
              <dt>Déposée le</dt><dd>{frDate(m.submitted_at)} à {m.submitted_at.slice(11, 16)}</dd>
              <dt>Lieu</dt><dd>{m.submission_place ?? '—'}</dd>
              <dt>Bordereau d'envoi</dt><dd>{m.dispatch_file ? 'Joint' : 'À joindre'}</dd>
            </dl>
          </SideCard>
        )}
      </div>
    </div>
  )
}
