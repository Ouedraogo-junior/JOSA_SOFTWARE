import { Navigate, Outlet, Route, Routes } from 'react-router-dom'
import { LoginPage } from '../modules/core/auth/LoginPage'
import { useSession } from '../modules/core/auth/session'
import { AppLayout } from '../modules/core/layout/AppLayout'
import { StructurePickerPage } from '../modules/core/structure/StructurePickerPage'
import { modules } from './modules'

function Loading() {
  return (
    <div className="center-screen" aria-busy="true">
      <div className="spinner" />
    </div>
  )
}

/** Exige une session et une structure active. */
function RequireStructure() {
  const { session, structure, loading } = useSession()
  if (loading) return <Loading />
  if (!session) return <Navigate to="/connexion" replace />
  if (!structure) return <Navigate to="/structures" replace />
  return <Outlet />
}

function RequireRole({ roles }: { roles?: string[] }) {
  const { structure } = useSession()
  if (roles && structure && !roles.includes(structure.role)) return <Navigate to="/" replace />
  return <Outlet />
}

export function App() {
  const { loading } = useSession()
  if (loading) return <Loading />

  return (
    <Routes>
      <Route path="/connexion" element={<LoginPage />} />
      <Route path="/structures" element={<StructurePickerPage />} />
      <Route element={<RequireStructure />}>
        <Route element={<AppLayout />}>
          {modules.flatMap((m) =>
            m.routes.map((r) => (
              <Route key={m.id + r.path} element={<RequireRole roles={r.roles} />}>
                <Route path={r.path} element={r.element} />
              </Route>
            )),
          )}
        </Route>
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
