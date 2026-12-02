import type { AppModule } from '../../app/modules'
import { AccountPage } from './pages/AccountPage'
import { HomePage } from './pages/HomePage'
import './pages/home.css'

/** Module Core : accueil. Connexion et choix de structure sont hors mise en page (voir App.tsx). */
export const coreModule: AppModule = {
  id: 'core',
  routes: [{ path: '/', element: <HomePage /> }],
  nav: [{ to: '/', label: 'Accueil', icon: 'home', mobile: true }],
}

/** Compte de l'utilisateur connecté (en fin de menu). */
export const accountModule: AppModule = {
  id: 'account',
  routes: [{ path: '/mon-compte', element: <AccountPage /> }],
  nav: [{ to: '/mon-compte', label: 'Mon compte', icon: 'key', section: 'Compte' }],
}
