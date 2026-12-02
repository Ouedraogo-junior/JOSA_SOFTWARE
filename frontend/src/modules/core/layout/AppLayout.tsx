import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { navItems, type NavItem } from '../../../app/modules'
import { Icon } from '../../../shared/ui/Icon'
import { PwaBanner } from '../../../shared/pwa/PwaBanner'
import { useSession } from '../auth/session'
import { AlertsBell } from './AlertsBell'
import './layout.css'

function visible(items: NavItem[], role: string | undefined) {
  return items.filter((i) => !i.roles || (role && i.roles.includes(role as never)))
}

/**
 * Mise en page reprise de la maquette :
 * - ordinateur (≥ 1024 px) : barre latérale bleue (Pilotage, Marchés, Gestion),
 *   barre du haut avec recherche, alertes, utilisateur et déconnexion ;
 * - téléphone : barre du haut compacte + barre de navigation en bas + tiroir « Plus ».
 */
export function AppLayout() {
  const { structure } = useSession()
  const [drawer, setDrawer] = useState(false)
  const location = useLocation()
  const items = visible(navItems, structure?.role)
  const mobileItems = items.filter((i) => i.mobile).slice(0, 4)

  const sections = items.reduce<Record<string, NavItem[]>>((acc, i) => {
    const k = i.section ?? ''
    ;(acc[k] ??= []).push(i)
    return acc
  }, {})

  const navList = (onClick?: () => void) =>
    Object.entries(sections).map(([section, list]) => (
      <div key={section || 'main'}>
        {section && <div className="nav-section">{section}</div>}
        {list.map((i) => (
          <NavLink key={i.to} to={i.to} end={i.end} className="nav-link" onClick={onClick}>
            <Icon name={i.icon} />
            <span>{i.label}</span>
            {i.badge && <i.badge />}
          </NavLink>
        ))}
      </div>
    ))

  return (
    <div className="shell">
      <aside className="sidebar" aria-label="Navigation principale">
        <div className="sidebar-logo">
          {structure?.logo_url ? <img src={structure.logo_url} alt={structure.name} /> : <b>{structure?.acronym ?? structure?.name}</b>}
        </div>
        <nav className="sidebar-nav">{navList()}</nav>
        <div className="sidebar-foot">
          Suivi des marchés
          <br />
          Réalisé par FasoDev
        </div>
      </aside>

      <div className="main">
        <header className="topbar">
          <span className="topbar-brand">
            <StructureLogo />
            <b>{structure?.acronym ?? structure?.name}</b>
          </span>
          <GlobalSearch />
          <span className="topbar-sp" />
          <AlertsBell />
          <UserMenu />
        </header>

        <PwaBanner />

        <main className="content" key={location.pathname}>
          <Outlet />
        </main>
      </div>

      <nav className="bottomnav" aria-label="Navigation">
        {mobileItems.map((i) => (
          <NavLink key={i.to} to={i.to} end={i.end} className="bottomnav-link">
            <span className="bottomnav-icon">
              <Icon name={i.icon} />
              {i.badge && <i.badge />}
            </span>
            <span>{i.mobileLabel ?? i.label}</span>
          </NavLink>
        ))}
        <button className="bottomnav-link" onClick={() => setDrawer(true)}>
          <Icon name="menu" />
          <span>Plus</span>
        </button>
      </nav>

      {drawer && (
        <div className="drawer-backdrop" onClick={() => setDrawer(false)}>
          <div className="drawer" role="dialog" aria-label="Menu" onClick={(e) => e.stopPropagation()}>
            <div className="drawer-handle" />
            <nav>{navList(() => setDrawer(false))}</nav>
          </div>
        </div>
      )}
    </div>
  )
}

/** Recherche de la maquette : ouvre la liste des marchés filtrée. */
function GlobalSearch() {
  const navigate = useNavigate()
  const [q, setQ] = useState('')
  return (
    <form className="topbar-search" role="search" onSubmit={(e) => {
      e.preventDefault()
      if (q.trim()) navigate(`/marches/public?q=${encodeURIComponent(q.trim())}`)
    }}>
      <Icon name="search" />
      <input type="search" value={q} onChange={(e) => setQ(e.target.value)}
        placeholder="Rechercher un marché, une autorité, une référence…" aria-label="Rechercher" />
    </form>
  )
}

/**
 * Nom et rôle de l'utilisateur, comme dans la maquette.
 * Un appui ouvre : Mon compte, Changer de structure, Se déconnecter.
 */
function UserMenu() {
  const { session, structure, logout } = useSession()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const ref = useRef<HTMLDivElement>(null)
  const canSwitch = (session?.structures.length ?? 0) > 1

  useEffect(() => {
    if (!open) return
    const close = (e: MouseEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === 'Escape' : !ref.current?.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', close)
    document.addEventListener('keydown', close)
    return () => {
      document.removeEventListener('mousedown', close)
      document.removeEventListener('keydown', close)
    }
  }, [open])

  const go = (to: string) => {
    setOpen(false)
    navigate(to)
  }

  return (
    <div className="user-menu" ref={ref}>
      <button className="topbar-user" onClick={() => setOpen((o) => !o)} aria-haspopup="menu" aria-expanded={open}>
        <span className="avatar">{initials(session?.user.name)}</span>
        <span className="topbar-user-text">
          <b>{session?.user.name}</b>
          <span>{structure?.role === 'admin' ? 'Administrateur' : 'Agent'}</span>
        </span>
        <Icon name="chevronDown" className="icon topbar-chevron" />
      </button>
      {open && (
        <div className="popover user-popover" role="menu">
          <div className="user-popover-head">
            <b>{session?.user.name}</b>
            <span className="muted small">@{session?.user.username} · {structure?.acronym ?? structure?.name}</span>
          </div>
          <button role="menuitem" onClick={() => go('/mon-compte')}><Icon name="key" /> Mon compte</button>
          {canSwitch && <button role="menuitem" onClick={() => go('/structures')}><Icon name="swap" /> Changer de structure</button>}
          <button role="menuitem" className="danger" onClick={() => logout()}><Icon name="logout" /> Se déconnecter</button>
        </div>
      )}
      <button className="iconbtn topbar-logout" onClick={() => logout()} title="Se déconnecter" aria-label="Se déconnecter">
        <Icon name="logout" />
      </button>
    </div>
  )
}

function StructureLogo() {
  const { structure } = useSession()
  return (
    <span className="structure-logo" style={{ background: structure?.logo_url ? '#fff' : 'var(--brand)' }}>
      {structure?.logo_url ? <img src={structure.logo_url} alt="" /> : <Icon name="building" />}
    </span>
  )
}

function initials(name?: string) {
  return (name ?? '?')
    .split(/\s+/)
    .map((p) => p[0])
    .slice(0, 2)
    .join('')
    .toUpperCase()
}
