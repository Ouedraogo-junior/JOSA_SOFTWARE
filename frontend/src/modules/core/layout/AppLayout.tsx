import { useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { navItems, type NavItem } from '../../../app/modules'
import { Icon } from '../../../shared/ui/Icon'
import { PwaBanner } from '../../../shared/pwa/PwaBanner'
import { useSession } from '../auth/session'
import './layout.css'

function visible(items: NavItem[], role: string | undefined) {
  return items.filter((i) => !i.roles || (role && i.roles.includes(role as never)))
}

/**
 * Mise en page :
 * - téléphone : barre du haut + barre de navigation en bas + tiroir « Plus » ;
 * - ordinateur (≥ 1024 px) : barre latérale fixe, pas de barre du bas.
 */
export function AppLayout() {
  const { session, structure, logout } = useSession()
  const [drawer, setDrawer] = useState(false)
  const location = useLocation()
  const navigate = useNavigate()
  const items = visible(navItems, structure?.role)
  const mobileItems = items.filter((i) => i.mobile).slice(0, 4)
  const canSwitch = (session?.structures.length ?? 0) > 1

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
          <NavLink key={i.to} to={i.to} end={i.to === '/'} className="nav-link" onClick={onClick}>
            <Icon name={i.icon} />
            <span>{i.label}</span>
          </NavLink>
        ))}
      </div>
    ))

  return (
    <div className="shell">
      <aside className="sidebar" aria-label="Navigation principale">
        <div className="sidebar-brand">
          <StructureLogo />
          <div className="sidebar-brand-text">
            <b>{structure?.acronym ?? structure?.name}</b>
            <span>Suivi des marchés</span>
          </div>
        </div>
        <nav className="sidebar-nav">
          {navList()}
          {canSwitch && (
            <NavLink to="/structures" className="nav-link">
              <Icon name="swap" />
              <span>Changer de structure</span>
            </NavLink>
          )}
        </nav>
        <div className="sidebar-foot">FasoDev</div>
      </aside>

      <div className="main">
        <header className="topbar">
          <button className="topbar-structure" onClick={() => canSwitch && navigate('/structures')}
            disabled={!canSwitch}
            title={canSwitch ? 'Changer de structure' : undefined}
          >
            <span className="topbar-logo-mobile">
              <StructureLogo />
            </span>
            <span className="topbar-title">
              <span className="title-short">{structure?.acronym ?? structure?.name}</span>
              <span className="title-full">{structure?.name}</span>
            </span>
            {canSwitch && <Icon name="swap" className="icon topbar-swap" />}
          </button>
          <div className="topbar-user">
            <span className="avatar" title={session?.user.name}>
              {initials(session?.user.name)}
            </span>
            <span className="topbar-user-text">
              <b>{session?.user.name}</b>
              <span>{structure?.role === 'admin' ? 'Administrateur' : 'Agent'}</span>
            </span>
            <button className="btn btn-ghost icon-btn" onClick={() => logout()} aria-label="Se déconnecter">
              <Icon name="logout" />
            </button>
          </div>
        </header>

        <PwaBanner />

        <main className="content" key={location.pathname}>
          <Outlet />
        </main>
      </div>

      <nav className="bottomnav" aria-label="Navigation">
        {mobileItems.map((i) => (
          <NavLink key={i.to} to={i.to} end={i.to === '/'} className="bottomnav-link">
            <Icon name={i.icon} />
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
            {canSwitch && (
              <NavLink to="/structures" className="nav-link" onClick={() => setDrawer(false)}>
                <Icon name="swap" />
                <span>Changer de structure</span>
              </NavLink>
            )}
            <button className="nav-link" onClick={() => logout()}>
              <Icon name="logout" />
              <span>Se déconnecter</span>
            </button>
          </div>
        </div>
      )}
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
