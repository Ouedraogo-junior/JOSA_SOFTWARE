import type { AppModule } from '../../app/modules'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { products } from './configs'

/**
 * Module Catalogue : « Catalogue produits » du menu (section Gestion).
 * Autorités contractantes, clients et concurrents sont gérés dans les cartes
 * de l'onglet Paramètres › Listes ; les clients aussi dans Marchés privés.
 */
export const catalogModule: AppModule = {
  id: 'catalog',
  routes: [{ path: '/catalogue', element: <ResourcePage key="products" config={products} /> }],
  nav: [{ to: '/catalogue', label: 'Catalogue produits', mobileLabel: 'Catalogue', icon: 'box', mobile: true, section: 'Gestion' }],
}
