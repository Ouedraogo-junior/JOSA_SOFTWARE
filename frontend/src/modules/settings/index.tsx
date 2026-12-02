import type { AppModule } from '../../app/modules'
import { SettingsPage } from './SettingsPage'

/** Module Paramètres : identité de la structure, taux, listes, utilisateurs (administrateur). */
export const settingsModule: AppModule = {
  id: 'settings',
  routes: [{ path: '/parametres', element: <SettingsPage />, roles: ['admin'] }],
  nav: [{ to: '/parametres', label: 'Paramètres', icon: 'gear', roles: ['admin'], section: 'Administration' }],
}
