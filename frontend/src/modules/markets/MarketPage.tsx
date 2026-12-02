import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Navigate, useNavigate, useParams } from 'react-router-dom'
import { api, errorMessage } from '../../shared/api/client'
import { useList } from '../../shared/api/resources'
import { fcfa, frDate } from '../../shared/lib/format'
import { Icon } from '../../shared/ui/Icon'
import { useToast } from '../../shared/ui/Toast'
import { STATUS, type Expense } from '../expenses/api'
import { ExpenseFormSheet } from '../expenses/ExpenseSheets'
import { STATUS_TONE, useMarket, type MarketDetail, type StepKey, type StepState } from './api'
import { MarketFormSheet } from './MarketFormSheet'
import { BondStep } from './steps/BondStep'
import { LockPane, SideCard } from './steps/common'
import { FinancialStep } from './steps/FinancialStep'
import { PurchaseStep } from './steps/PurchaseStep'
import { TechnicalStep } from './steps/TechnicalStep'
import './markets.css'

const TABS = ['fiche', 'depenses', 'documents'] as const
type Tab = (typeof TABS)[number]

/**
 * Fiche d'un marché public, comme dans la maquette :
 * en-tête (Documents, Ajouter une dépense), onglets Suivi des étapes · Fiche · Dépenses · Documents,
 * stepper des 11 étapes et panneau de l'étape choisie.
 */
export function MarketPage() {
  const { id, section } = useParams()
  const query = useMarket(id)
  const [addingExpense, setAddingExpense] = useState(false)

  if (query.isLoading) return <div className="resource-loading"><div className="spinner" /></div>
  if (query.isError || !query.data) {
    return (
      <div className="empty card">
        <p>{query.isError ? errorMessage(query.error) : 'Marché introuvable.'}</p>
        <Link to="/marches/public" className="btn">Retour aux marchés</Link>
      </div>
    )
  }

  const m = query.data
  const tab: Tab | 'suivi' = TABS.includes(section as Tab) ? (section as Tab) : 'suivi'
  const stepKey = (tab === 'suivi' ? section ?? m.current_step : m.current_step) as StepKey
  const step = m.steps.find((s) => s.key === stepKey)
  if (tab === 'suivi' && !step) return <Navigate to={`/marches/public/${m.id}`} replace />
  const base = `/marches/public/${m.id}`

  return (
    <div className="market">
      <div className="crumbs"><Link to="/marches/public">Marchés publics</Link> / {m.authority?.acronym ?? m.authority?.name}</div>
      <div className="market-head">
        <div>
          <h1>{m.title}</h1>
          <p className="market-head-meta">
            <b>{m.authority?.acronym ?? m.authority?.name}</b>
            {m.procedure_type && <> · {m.procedure_type.name}</>}
            {m.notice_reference && <> · {m.notice_reference}</>}
            {' '}· montants en {m.amounts_mode}{' '}
            <span className={`badge badge-dot ${STATUS_TONE[m.status] ?? ''}`}>{m.status_label}</span>
          </p>
        </div>
        <div className="market-head-actions">
          <Link to={`${base}/documents`} className="btn"><Icon name="doc" /> Documents</Link>
          <button className="btn" onClick={() => setAddingExpense(true)}><Icon name="wallet" /> Ajouter une dépense</button>
        </div>
      </div>

      <div className="tabs" role="tablist">
        <NavLink to={base} className="tab" role="tab" aria-selected={tab === 'suivi'} end={false}
          onClick={(e) => { if (tab === 'suivi') e.preventDefault() }}>Suivi des étapes</NavLink>
        <NavLink to={`${base}/fiche`} className="tab" role="tab" aria-selected={tab === 'fiche'}>Fiche du marché</NavLink>
        <NavLink to={`${base}/depenses`} className="tab" role="tab" aria-selected={tab === 'depenses'}>Dépenses</NavLink>
        <NavLink to={`${base}/documents`} className="tab" role="tab" aria-selected={tab === 'documents'}>Documents</NavLink>
      </div>

      {tab === 'suivi' && step && (
        <>
          <Stepper market={m} selected={step.key} />
          <StepPanel key={`${m.id}-${step.key}`} market={m} step={step} />
        </>
      )}
      {tab === 'fiche' && <FicheTab market={m} />}
      {tab === 'depenses' && <ExpensesTab market={m} onAdd={() => setAddingExpense(true)} />}
      {tab === 'documents' && <DocumentsTab market={m} />}

      {addingExpense && <ExpenseFormSheet expense={null} subject={`market:${m.id}`} onClose={() => setAddingExpense(false)} />}
    </div>
  )
}

/** Les 11 étapes ; sur téléphone la bande défile et l'étape choisie est centrée. */
function Stepper({ market: m, selected }: { market: MarketDetail; selected: StepKey }) {
  const ref = useRef<HTMLDivElement>(null)
  const sel = m.steps.find((s) => s.key === selected)!

  useEffect(() => {
    const el = ref.current?.querySelector<HTMLElement>('.st.sel')
    el?.scrollIntoView({ block: 'nearest', inline: 'center' })
  }, [selected])

  return (
    <>
      <div className="stepper-label">
        <b>Étape {sel.number}/11 · {sel.title}</b>
        <span className="muted tiny">En cours : {m.current_step_title}</span>
      </div>
      <div className="stepper" ref={ref} role="list" aria-label="Étapes du marché">
        {m.steps.map((s) => (
          <Link key={s.key} role="listitem" to={`/marches/public/${m.id}/${s.key}`} replace
            className={`st ${s.state}${s.key === selected ? ' sel' : ''}`}
            aria-current={s.key === selected ? 'step' : undefined}
            title={s.state === 'todo' ? 'Étape passée, à compléter' : undefined}>
            {s.locked_for_me && <span className="lock"><Icon name="lock" /></span>}
            <span className="n">{s.state === 'done' ? <Icon name="check" /> : s.number}</span>
            <span className="t">{s.title}</span>
          </Link>
        ))}
      </div>
    </>
  )
}

function StepPanel({ market: m, step }: { market: MarketDetail; step: StepState }) {
  const navigate = useNavigate()
  const goCurrent = (
    <button className="btn" onClick={() => navigate(`/marches/public/${m.id}/${m.current_step}`)}>Aller à l'étape en cours</button>
  )

  if (step.locked_for_me) {
    return (
      <LockPane icon="lock" title="Étape réservée à l'administrateur">
        Le financement, l'exécution et le paiement sont gérés uniquement par l'administrateur.
      </LockPane>
    )
  }
  if (!step.open) {
    return (
      <LockPane icon="clock" title="Étape pas encore atteinte" action={goCurrent}>
        Ce marché est à l'étape {m.current_step_number} : {m.current_step_title}. Chaque étape terminée débloque la suivante.
      </LockPane>
    )
  }
  if (!step.available) {
    return (
      <LockPane icon="info" title={`L'étape « ${step.title} » arrive avec la partie ${step.part}`} action={goCurrent}>
        Les étapes 1 à 4 sont prêtes. Celle-ci sera livrée dans une prochaine partie du développement.
      </LockPane>
    )
  }

  switch (step.key) {
    case 'achat': return <PurchaseStep market={m} />
    case 'caution': return <BondStep market={m} />
    case 'financiere': return <FinancialStep market={m} />
    case 'technique': return <TechnicalStep market={m} />
    default: return null
  }
}

function FicheTab({ market: m }: { market: MarketDetail }) {
  const [editing, setEditing] = useState(false)
  const [confirm, setConfirm] = useState(false)
  const [busy, setBusy] = useState(false)
  const toast = useToast()
  const navigate = useNavigate()

  async function remove() {
    setBusy(true)
    try {
      await api.delete(`/markets/${m.id}`)
      toast('Marché supprimé.')
      navigate('/marches/public', { replace: true })
    } catch (err) {
      toast(errorMessage(err), 'error')
      setConfirm(false)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>Informations du marché</h3>
          <button className="btn btn-sm" onClick={() => setEditing(true)}><Icon name="edit" /> Modifier</button>
        </div>
        <div className="card-b">
          <dl className="kv">
            <dt>Intitulé</dt><dd>{m.title}</dd>
            <dt>Procédure</dt><dd>{m.procedure_type?.name ?? '—'}</dd>
            <dt>Référence</dt><dd>{m.notice_reference ?? '—'}{m.notice_date ? ` du ${frDate(m.notice_date)}` : ''}</dd>
            <dt>Revue</dt><dd>{m.review ?? '—'}</dd>
            <dt>Autorité</dt><dd>{m.authority?.name}{m.authority?.acronym ? ` (${m.authority.acronym})` : ''}</dd>
            <dt>Financement</dt><dd>{m.funding_source ?? '—'}</dd>
            <dt>Prix du dossier</dt><dd>{fcfa(m.file_price)}</dd>
            <dt>Budget prévisionnel</dt><dd>{fcfa(m.budget)}</dd>
            <dt>Caution</dt><dd>{fcfa(m.bond?.amount ?? m.bond_amount)}</dd>
            <dt>Délai d'exécution</dt><dd>{m.execution_days ? `${m.execution_days} jours` : '—'}</dd>
            <dt>Date de dépôt</dt><dd>{m.deposit_deadline ? `${frDate(m.deposit_deadline)} à ${m.deposit_deadline.slice(11, 16)}` : '—'}</dd>
            <dt>Montants en</dt><dd>{m.amounts_mode}</dd>
          </dl>
          {m.can_delete && (
            <div className="step-foot">
              {confirm ? (
                <span className="confirm">
                  <span className="small">Supprimer ce marché, ses lots et ses pièces ?</span>
                  <button className="btn btn-danger" disabled={busy} onClick={remove}>Supprimer</button>
                  <button className="btn btn-ghost" onClick={() => setConfirm(false)}>Annuler</button>
                </span>
              ) : (
                <button className="btn btn-ghost btn-danger-text" onClick={() => setConfirm(true)}><Icon name="trash" /> Supprimer le marché</button>
              )}
            </div>
          )}
        </div>
      </section>
      <SideCard title="Lots">
        {m.lots.map((l) => (
          <div key={l.id} className="lot-line">
            <b className="small">{l.name}</b>
            <div className="muted small">{l.items.length} article(s) · {fcfa(l.totals.offer)}</div>
          </div>
        ))}
        <div className="sum lot-total">
          <div className="tot"><span>Offre {m.amounts_mode}</span><span className="mono">{fcfa(m.totals.offer)}</span></div>
        </div>
      </SideCard>
      {editing && <MarketFormSheet market={m} onClose={() => setEditing(false)} />}
    </div>
  )
}

function ExpensesTab({ market: m, onAdd }: { market: MarketDetail; onAdd: () => void }) {
  const list = useList<Expense>('/expenses', { subject: `market:${m.id}`, per_page: 200 })
  const items = list.data?.data ?? []
  const counted = items.filter((e) => e.status !== 'rejected')
  const total = counted.reduce((s, e) => s + e.amount, 0)
  const byCat = Object.entries(counted.reduce<Record<string, number>>((acc, e) => {
    acc[e.category.name] = (acc[e.category.name] ?? 0) + e.amount
    return acc
  }, {})).sort((a, b) => b[1] - a[1])

  return (
    <div className="step-grid">
      <section className="card step-card">
        <div className="card-h">
          <h3>Dépenses du marché</h3>
          <button className="btn btn-sm btn-primary" onClick={onAdd}><Icon name="plus" /> Ajouter une dépense</button>
        </div>
        {list.isLoading ? <div className="resource-loading"><div className="spinner" /></div> : items.length === 0 ? (
          <p className="muted small card-b">Aucune dépense rattachée à ce marché.</p>
        ) : (
          <ul className="expense-lines">
            {items.map((e) => (
              <li key={e.id}>
                <span className="row-main">
                  <b className="small">{e.label}</b>
                  <span className="muted tiny">{frDate(e.spent_on)} · {e.category.name}{e.is_auto ? ' · automatique' : ''}</span>
                </span>
                <span className="row-aside">
                  <b className="mono small">{fcfa(e.amount)}</b>
                  <span className={`badge badge-dot ${STATUS[e.status].tone}`}>{STATUS[e.status].label}</span>
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
      <div className="step-side">
        <SideCard title="Total dépensé">
          <b className="big-amount">{fcfa(total)}</b>
          <p className="muted tiny">Hors dépenses rejetées.</p>
          {m.budget ? (
            <>
              <p className="small muted">Budget prévisionnel : {fcfa(m.budget)} ({Math.round((total / m.budget) * 100)} % utilisé)</p>
              <div className="progress"><i style={{ width: `${Math.min(100, (total / m.budget) * 100)}%` }} /></div>
            </>
          ) : null}
        </SideCard>
        <SideCard title="Par catégorie">
          {byCat.length === 0 ? <p className="muted small">Aucune dépense.</p> : byCat.map(([cat, v]) => (
            <div key={cat} className="cat-line">
              <div><span>{cat}</span><span className="mono">{fcfa(v)}</span></div>
              <div className="progress"><i style={{ width: `${(v / total) * 100}%` }} /></div>
            </div>
          ))}
        </SideCard>
      </div>
    </div>
  )
}

function DocumentsTab({ market: m }: { market: MarketDetail }) {
  const perLot = (name: string) => (m.lots.length > 1 ? m.lots.map((l) => `${name} — ${l.name.split(':')[0]}`) : [name])
  const docs: [string, string][] = [
    ['Demande de caution', 'Étape 2'],
    ...perLot('Lettre de soumission').map((d): [string, string] => [d, 'Étape 3']),
    ...perLot('Bordereau des prix unitaires').map((d): [string, string] => [d, 'Étape 3']),
    ...perLot('Bordereau des prix pour les fournitures').map((d): [string, string] => [d, 'Étape 3']),
    ...perLot('Bordereau des prix et calendrier').map((d): [string, string] => [d, 'Étape 3']),
    ['Offre technique', 'Étape 4'],
  ]
  return (
    <section className="card step-card">
      <div className="card-h">
        <h3>Documents du marché</h3>
        <span className="badge badge-amber">Partie 5</span>
      </div>
      <ul className="models-list">
        {docs.map(([name, stepName]) => (
          <li key={name}>
            <Icon name="doc" />
            <b>{name}</b>
            <span className="badge badge-grey">{stepName}</span>
          </li>
        ))}
      </ul>
      <div className="note note-info models-note">
        <Icon name="info" />
        <div>Ces documents seront générés à partir de la fiche et des articles déjà saisis, avec l'en-tête de la structure.</div>
      </div>
    </section>
  )
}
