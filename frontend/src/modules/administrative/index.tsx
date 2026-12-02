import type { AppModule } from '../../app/modules'
import { AdminPiecesPage } from './AdminPiecesPage'

/**
 * Module Dossier administratif. Comme la maquette n'a pas d'entrée de menu pour ces éléments :
 * - personnel, pièces administratives et litiges sont des onglets ou cartes des Paramètres ;
 * - la page des pièces reste ouverte à tous (lien des alertes de la cloche), en lecture pour les agents.
 */
export const administrativeModule: AppModule = {
  id: 'administrative',
  routes: [{ path: '/pieces-administratives', element: <AdminPiecesPage /> }],
  nav: [],
}
