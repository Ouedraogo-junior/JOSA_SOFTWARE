import type { AppModule } from '../../app/modules'
import { SettingsPage } from './SettingsPage'

/** Module Paramètres (administrateur) : dernier lien de la section Gestion, comme dans la maquette. */
export const settingsModule: AppModule = {
  id: 'settings',
  routes: [
    { path: '/parametres', element: <SettingsPage />, roles: ['admin'] },
    { path: '/parametres/:onglet', element: <SettingsPage />, roles: ['admin'] },
  ],
  nav: [{ to: '/parametres', label: 'Paramètres', icon: 'gear', roles: ['admin'], section: 'Gestion' }],
}
