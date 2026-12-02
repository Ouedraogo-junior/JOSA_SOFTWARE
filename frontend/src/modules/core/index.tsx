import type { AppModule } from '../../app/modules'
import { AccountPage } from './pages/AccountPage'
import { HomePage } from './pages/HomePage'
import './pages/home.css'

/** Module Core : tableau de bord. Connexion et choix de structure sont hors mise en page (voir App.tsx). */
export const coreModule: AppModule = {
  id: 'core',
  routes: [{ path: '/', element: <HomePage /> }],
  nav: [{ to: '/', end: true, label: 'Tableau de bord', mobileLabel: 'Accueil', icon: 'home', mobile: true, section: 'Pilotage' }],
}

/** Compte de l'utilisateur : ouvert depuis le menu sur son nom (barre du haut), pas depuis le menu latéral. */
export const accountModule: AppModule = {
  id: 'account',
  routes: [{ path: '/mon-compte', element: <AccountPage /> }],
  nav: [],
}
