import { useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { errorMessage } from '../../shared/api/client'
import { fieldErrors } from '../../shared/api/resources'
import { FormFields } from '../../shared/ui/form/FormFields'
import type { FieldDef, Values } from '../../shared/ui/form/fields'
import { Icon } from '../../shared/ui/Icon'
import { Sheet } from '../../shared/ui/Sheet'
import { useToast } from '../../shared/ui/Toast'
import { useSession } from '../core/auth/session'
import { dateTime, usePlatformStructures, usePlatformUsers, usePlatformWrite, useSupportLog, type PlatformStructure } from './api'
import './platform.css'

const TABS = [['structures', 'Structures', 'building'], ['utilisateurs', 'Utilisateurs', 'users'], ['support', 'Accès du support', 'shield']] as const

/** Espace Superadmin (FasoDev) : structures, comptes, accès du support ; hors de toute structure. */
export function AdminPage() {
  const { session, logout } = useSession()
  const navigate = useNavigate()
  const { tab = 'structures' } = useParams()
  if (!session) return <Navigate to="/connexion" replace />
  if (!session.user.is_platform_admin) return <Navigate to="/" replace />
  const member = session.structures.filter((s) => !s.support)

  return (
    <div className="platform">
      <header className="platform-top">
        <div className="platform-brand"><span className="platform-ic"><Icon name="shield" /></span><div><b>Administration de la plateforme</b><span>FasoDev · {session.user.name}</span></div></div>
        <div className="platform-top-actions">
          {member.length > 0 && <button className="btn btn-sm" onClick={() => navigate('/structures')}><Icon name="swap" /> Mes structures</button>}
          <button className="btn btn-sm btn-ghost" onClick={() => logout()}><Icon name="logout" /> Se déconnecter</button>
        </div>
      </header>
      <main className="platform-main">
        <div className="tabs" role="tablist">
          {TABS.map(([key, label, icon]) => (
            <button key={key} role="tab" className={`tab${tab === key ? ' active' : ''}`} aria-selected={tab === key} onClick={() => navigate(`/admin/${key}`)}>
              <Icon name={icon} className="icon icon-sm" /> {label}
            </button>
          ))}
        </div>
        {tab === 'utilisateurs' ? <UsersTab /> : tab === 'support' ? <SupportTab /> : <StructuresTab />}
      </main>
    </div>
  )
}

/* ------------------------------------------------------------------ Structures */

function StructuresTab() {
  const list = usePlatformStructures()
  const [editing, setEditing] = useState<PlatformStructure | 'new' | null>(null)
  const [created, setCreated] = useState<{ name: string; username: string; password: string } | null>(null)

  return (
    <>
      <div className="resource-head">
        <div>
          <h1>Structures</h1>
          <p className="muted">Chaque structure a ses propres données, utilisateurs, listes et papier à en-tête.</p>
        </div>
        <button className="btn btn-primary resource-add" onClick={() => setEditing('new')}><Icon name="plus" /> <span>Nouvelle structure</span></button>
      </div>
      {created && <TemporaryPassword title={`Structure « ${created.name} » créée`} username={created.username} password={created.password} onClose={() => setCreated(null)} />}
      {list.isLoading ? <div className="resource-loading"><div className="spinner" /></div> : (
        <div className="pf-grid">
          {list.data?.map((s) => <StructureCard key={s.id} structure={s} onEdit={() => setEditing(s)} />)}
        </div>
      )}
      {editing && <StructureSheet structure={editing === 'new' ? null : editing} onClose={() => setEditing(null)}
        onCreated={(c) => { setEditing(null); setCreated(c) }} />}
    </>
  )
}

function StructureCard({ structure: s, onEdit }: { structure: PlatformStructure; onEdit: () => void }) {
  const toast = useToast()
  const navigate = useNavigate()
  const { refresh, selectStructure } = useSession()
  const write = usePlatformWrite()
  const [panel, setPanel] = useState<'support' | 'admin' | null>(null)
  const [reason, setReason] = useState('')
  const [admin, setAdmin] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [password, setPassword] = useState<{ username: string; password: string } | null>(null)

  async function run<T>(fn: () => Promise<T>, message?: string) {
    try {
      const r = await fn()
      if (message) toast(message)
      setErrors({})
      return r
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      if (!Object.keys(f).length) toast(errorMessage(err), 'error')
      return undefined
    }
  }

  async function enter() {
    if (!s.support_open && !(await run(() => write.mutateAsync({ method: 'post', url: `/structures/${s.id}/support`, data: { reason } })))) return
    await refresh()
    selectStructure(s.id)
    navigate('/', { replace: true })
  }

  return (
    <article className={`card pf-card${s.active ? '' : ' is-off'}`}>
      <div className="pf-card-h">
        <span className="pf-logo" style={{ background: s.brand_color ?? 'var(--brand)' }}>{s.logo_url ? <img src={s.logo_url} alt="" /> : (s.acronym ?? s.name).slice(0, 2)}</span>
        <div className="grow">
          <b>{s.name}</b>
          <span className="muted small">{[s.acronym, s.city, s.rccm].filter(Boolean).join(' · ') || '—'}</span>
        </div>
        {!s.active && <span className="badge badge-red">Suspendue</span>}
        {s.support_open && <span className="badge badge-amber">Support ouvert</span>}
      </div>
      <dl className="pf-stats">
        <div><dt>Utilisateurs</dt><dd>{s.users}</dd></div>
        <div><dt>Marchés</dt><dd>{s.markets}</dd></div>
        <div><dt>Commandes</dt><dd>{s.orders}</dd></div>
        <div><dt>Dépenses</dt><dd>{s.expenses}</dd></div>
      </dl>
      <p className="small muted pf-meta">
        Administrateur(s) : {s.admins.length ? s.admins.map((a) => `${a.name} (${a.username})`).join(', ') : <b className="text-bad">aucun</b>}<br />
        Dernière activité : {dateTime(s.last_activity)}
      </p>

      {panel === 'support' && (
        <div className="inline-create">
          <div className="field">
            <label htmlFor={`r-${s.id}`}>Motif de l'accès du support</label>
            <input id={`r-${s.id}`} value={reason} autoFocus placeholder="Ex. aide à la saisie de l'offre financière (demande de M. X)" onChange={(e) => setReason(e.target.value)} />
            {errors.reason ? <span className="field-error">{errors.reason}</span> : <span className="field-hint">Visible par l'administrateur de la structure. Accès administrateur pendant 8 heures au plus.</span>}
          </div>
          <div className="inline-create-actions">
            <button className="btn btn-ghost" onClick={() => setPanel(null)}>Annuler</button>
            <button className="btn btn-primary" disabled={write.isPending} onClick={enter}><Icon name="arrowRight" /> Entrer dans la structure</button>
          </div>
        </div>
      )}
      {panel === 'admin' && !password && (
        <div className="inline-create">
          <FormFields
            fields={[
              { name: 'name', label: 'Nom et prénom', required: true },
              { name: 'username', label: 'Pseudo', required: true, hint: 'Pseudo existant : le compte devient administrateur de cette structure.' },
              { name: 'email', label: 'E-mail', type: 'email' },
            ]}
            values={admin} errors={errors} onChange={(n, v) => setAdmin((x) => ({ ...x, [n]: v }))} />
          <div className="inline-create-actions">
            <button className="btn btn-ghost" onClick={() => setPanel(null)}>Annuler</button>
            <button className="btn" disabled={write.isPending} onClick={async () => {
              const r = await run(() => write.mutateAsync({ method: 'post', url: `/structures/${s.id}/admins`, data: admin }) as Promise<{ admin: { username: string }; temporary_password: string | null }>, 'Administrateur ajouté.')
              if (r?.temporary_password) setPassword({ username: r.admin.username, password: r.temporary_password })
              else if (r) setPanel(null)
            }}><Icon name="check" /> Ajouter</button>
          </div>
        </div>
      )}
      {password && <TemporaryPassword title="Administrateur créé" username={password.username} password={password.password} onClose={() => { setPassword(null); setPanel(null) }} />}

      {!panel && (
        <div className="pf-actions">
          <button className="btn btn-sm btn-navy" disabled={!s.active} onClick={() => (s.support_open ? enter() : setPanel('support'))}>
            <Icon name="arrowRight" /> {s.support_open ? 'Retourner dans la structure' : 'Entrer dans la structure'}
          </button>
          <button className="btn btn-sm" onClick={onEdit}><Icon name="edit" /> Modifier</button>
          <button className="btn btn-sm" onClick={() => { setAdmin({}); setErrors({}); setPanel('admin') }}><Icon name="user" /> Ajouter un administrateur</button>
          {s.support_open && <button className="btn btn-sm btn-ghost" onClick={() => run(() => write.mutateAsync({ method: 'delete', url: `/structures/${s.id}/support` }), 'Accès du support fermé.')}>Fermer l'accès du support</button>}
          <button className="btn btn-sm btn-ghost" onClick={() => run(() => write.mutateAsync({ method: 'put', url: `/structures/${s.id}`, data: { active: !s.active } }), s.active ? 'Structure suspendue.' : 'Structure réactivée.')}>
            {s.active ? 'Suspendre' : 'Réactiver'}
          </button>
        </div>
      )}
    </article>
  )
}

const STRUCTURE_FIELDS: FieldDef[] = [
  { name: 'name', label: 'Raison sociale', required: true, wide: true },
  { name: 'acronym', label: 'Sigle' },
  { name: 'legal_form', label: 'Forme juridique', suggestions: ['SARL', 'SA', 'SAS', 'SNC', 'Entreprise individuelle', 'GIE', 'Association'] },
  { name: 'rccm', label: 'RCCM' },
  { name: 'ifu', label: 'IFU' },
  { name: 'city', label: 'Ville', suggestions: ['Ouagadougou', 'Bobo-Dioulasso', 'Koudougou', 'Ouahigouya', 'Banfora', 'Kaya', 'Tenkodogo', 'Fada N’Gourma'] },
  { name: 'address', label: 'Adresse' },
  { name: 'phone', label: 'Téléphone(s)', type: 'tel' },
  { name: 'email', label: 'E-mail', type: 'email' },
  { name: 'brand_color', label: 'Couleur principale', type: 'color' },
  { name: 'accent_color', label: "Couleur d'accent", type: 'color' },
]

function StructureSheet({ structure, onClose, onCreated }: {
  structure: PlatformStructure | null
  onClose: () => void
  onCreated: (c: { name: string; username: string; password: string }) => void
}) {
  const toast = useToast()
  const write = usePlatformWrite()
  const [values, setValues] = useState<Values>(() => structure ? { ...structure } : { brand_color: '#0B2D63', accent_color: '#F07F0A', city: 'Ouagadougou' })
  const [admin, setAdmin] = useState<Values>({})
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [error, setError] = useState<string | null>(null)

  async function submit() {
    setError(null)
    try {
      const data = Object.fromEntries(STRUCTURE_FIELDS.map((f) => [f.name, values[f.name] === '' ? null : values[f.name] ?? null]))
      if (structure) {
        await write.mutateAsync({ method: 'put', url: `/structures/${structure.id}`, data })
        toast('Structure enregistrée.')
        onClose()
      } else {
        const r = await write.mutateAsync({ method: 'post', url: '/structures', data: { ...data, admin } }) as { structure: { name: string }; admin: { username: string }; temporary_password: string }
        onCreated({ name: r.structure.name, username: r.admin.username, password: r.temporary_password })
      }
    } catch (err) {
      const f = fieldErrors(err)
      setErrors(f)
      setError(Object.keys(f).length ? 'Vérifiez les champs signalés.' : errorMessage(err))
    }
  }

  const adminErrors = Object.fromEntries(Object.entries(errors).filter(([k]) => k.startsWith('admin.')).map(([k, v]) => [k.slice(6), v]))
  return (
    <Sheet title={structure ? `Modifier ${structure.name}` : 'Nouvelle structure'} onClose={onClose}
      footer={<><button className="btn" onClick={onClose}>Annuler</button><button className="btn btn-primary" disabled={write.isPending} onClick={submit}>{structure ? 'Enregistrer' : 'Créer la structure'}</button></>}>
      {error && <div className="alert alert-error" role="alert">{error}</div>}
      <FormFields fields={STRUCTURE_FIELDS} values={values} errors={errors} onChange={(n, v) => { setValues((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [n]: '' })) }} />
      {!structure && (
        <>
          <h4 className="subhead">Premier administrateur</h4>
          <p className="small muted">Il reçoit un mot de passe provisoire, qu'il change à sa première connexion. Il ajoute ensuite lui-même ses agents.</p>
          <FormFields
            fields={[
              { name: 'name', label: 'Nom et prénom', required: true },
              { name: 'username', label: 'Pseudo de connexion', required: true, placeholder: 'Ex. awa.traore' },
              { name: 'email', label: 'E-mail', type: 'email' },
              { name: 'phone', label: 'Téléphone', type: 'tel' },
            ]}
            values={admin} errors={adminErrors} onChange={(n, v) => { setAdmin((x) => ({ ...x, [n]: v })); setErrors((x) => ({ ...x, [`admin.${n}`]: '' })) }} />
          <p className="tiny muted">Les listes de départ (banques, catégories de dépenses, pièces administratives, taux, modèles de lettres) sont créées automatiquement. Le papier à en-tête se règle ensuite dans Paramètres › Entreprise.</p>
        </>
      )}
    </Sheet>
  )
}

/** Mot de passe provisoire : affiché une seule fois, à transmettre à la personne. */
function TemporaryPassword({ title, username, password, onClose }: { title: string; username: string; password: string; onClose: () => void }) {
  const toast = useToast()
  return (
    <div className="note note-ok pf-password" role="status">
      <Icon name="key" />
      <div className="grow">
        <b>{title}</b>
        <p className="small">Pseudo : <b className="mono">{username}</b> · Mot de passe provisoire : <b className="mono">{password}</b></p>
        <p className="tiny">Transmettez-le maintenant : il ne sera plus affiché. Il devra être changé à la première connexion.</p>
      </div>
      <div className="pf-actions">
        <button className="btn btn-sm" onClick={() => navigator.clipboard?.writeText(`Pseudo : ${username}\nMot de passe provisoire : ${password}`).then(() => toast('Copié.'))}>Copier</button>
        <button className="btn btn-sm btn-ghost" onClick={onClose}>Fermer</button>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ Utilisateurs */

function UsersTab() {
  const toast = useToast()
  const { session } = useSession()
  const [q, setQ] = useState('')
  const users = usePlatformUsers(q.trim())
  const write = usePlatformWrite()
  const [shown, setShown] = useState<{ username: string; password: string } | null>(null)

  async function run(fn: () => Promise<unknown>, message?: string) {
    try {
      const r = await fn()
      if (message) toast(message)
      return r
    } catch (err) {
      toast(errorMessage(err), 'error')
      return undefined
    }
  }

  return (
    <>
      <div className="resource-head"><div><h1>Utilisateurs</h1><p className="muted">Comptes de toutes les structures. Chaque structure gère ses agents dans Paramètres › Utilisateurs.</p></div></div>
      {shown && <TemporaryPassword title="Mot de passe réinitialisé" username={shown.username} password={shown.password} onClose={() => setShown(null)} />}
      <label className="search"><Icon name="search" /><input type="search" placeholder="Rechercher un nom, un pseudo, un e-mail…" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Rechercher" /></label>
      <div className="table-wrap card pf-users">
        <table className="table">
          <thead><tr><th>Nom</th><th>Pseudo</th><th>Structures</th><th>Dernière connexion</th><th>État</th><th /></tr></thead>
          <tbody>
            {users.data?.map((u) => (
              <tr key={u.id}>
                <td><b>{u.name}</b>{u.email && <div className="tiny muted">{u.email}</div>}</td>
                <td className="mono small">{u.username ?? '—'}</td>
                <td className="small">{u.is_platform_admin ? <span className="badge badge-violet">Superadmin</span> : u.structures.map((s) => `${s.name} (${s.role === 'admin' ? 'admin' : 'agent'})`).join(', ') || <span className="muted">aucune</span>}</td>
                <td className="small nowrap">{dateTime(u.last_login_at)}</td>
                <td>
                  {u.active ? <span className="badge badge-dot badge-green">Actif</span> : <span className="badge badge-dot badge-red">Désactivé</span>}
                  {u.must_change_password && <div className="tiny muted">mot de passe provisoire</div>}
                </td>
                <td className="nowrap right">
                  {u.id !== session?.user.id && (
                    <>
                      <button className="btn btn-sm" onClick={async () => {
                        const r = await run(() => write.mutateAsync({ method: 'post', url: `/users/${u.id}/reset-password` })) as { temporary_password: string } | undefined
                        if (r) setShown({ username: u.username ?? u.name, password: r.temporary_password })
                      }}><Icon name="key" /> Réinitialiser</button>{' '}
                      <button className="btn btn-sm btn-ghost" onClick={() => run(() => write.mutateAsync({ method: 'put', url: `/users/${u.id}`, data: { active: !u.active } }), u.active ? 'Compte désactivé.' : 'Compte réactivé.')}>
                        {u.active ? 'Désactiver' : 'Réactiver'}
                      </button>
                    </>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  )
}

/* ------------------------------------------------------------------ Journal du support */

function SupportTab() {
  const log = useSupportLog()
  return (
    <>
      <div className="resource-head"><div><h1>Accès du support</h1><p className="muted">Chaque entrée dans une structure, avec son motif. Les structures voient aussi les accès qui les concernent.</p></div></div>
      <div className="table-wrap card">
        <table className="table">
          <thead><tr><th>Début</th><th>Fin</th><th>Structure</th><th>Par</th><th>Motif</th></tr></thead>
          <tbody>
            {log.data?.length ? log.data.map((s) => (
              <tr key={s.id}>
                <td className="small nowrap">{dateTime(s.started_at)}</td>
                <td className="small nowrap">{s.open ? <span className="badge badge-amber">En cours</span> : dateTime(s.ended_at)}</td>
                <td><b>{s.structure}</b></td>
                <td className="small">{s.user}</td>
                <td className="small">{s.reason}</td>
              </tr>
            )) : <tr><td colSpan={5} className="muted small">Aucun accès pour le moment.</td></tr>}
          </tbody>
        </table>
      </div>
    </>
  )
}
