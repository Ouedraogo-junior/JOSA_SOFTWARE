import type { AppModule } from '../../app/modules'
import { HomePage } from './pages/HomePage'

/** Module Core : accueil. Connexion et choix de structure sont hors mise en page (voir App.tsx). */
export const coreModule: AppModule = {
  id: 'core',
  routes: [{ path: '/', element: <HomePage /> }],
  nav: [{ to: '/', label: 'Accueil', icon: 'home', mobile: true }],
}
