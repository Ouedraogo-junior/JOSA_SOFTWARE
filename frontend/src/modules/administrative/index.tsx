import type { AppModule } from '../../app/modules'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { AdminPiecesPage } from './AdminPiecesPage'
import { litigations, staff } from './configs'

/** Module Dossier administratif : pièces, personnel, litiges. Consultable par tous, modifiable par l'administrateur. */
export const administrativeModule: AppModule = {
  id: 'administrative',
  routes: [
    { path: '/pieces-administratives', element: <AdminPiecesPage /> },
    { path: '/personnel', element: <ResourcePage key="staff" config={staff} /> },
    { path: '/litiges', element: <ResourcePage key="litigations" config={litigations} /> },
  ],
  nav: [
    { to: '/pieces-administratives', label: 'Pièces administratives', mobileLabel: 'Pièces', icon: 'idCard', mobile: true, section: 'Dossier administratif' },
    { to: '/personnel', label: 'Personnel', icon: 'users', section: 'Dossier administratif' },
    { to: '/litiges', label: 'Litiges', icon: 'scale', section: 'Dossier administratif' },
  ],
}
