import type { AppModule } from '../../app/modules'
import { ResourcePage } from '../../shared/ui/resource/ResourcePage'
import { authorities, clients, competitors, products } from './configs'

/** Module Catalogue : produits, autorités contractantes, clients, concurrents. */
export const catalogModule: AppModule = {
  id: 'catalog',
  routes: [
    { path: '/produits', element: <ResourcePage key="products" config={products} /> },
    { path: '/autorites', element: <ResourcePage key="authorities" config={authorities} /> },
    { path: '/clients', element: <ResourcePage key="clients" config={clients} /> },
    { path: '/concurrents', element: <ResourcePage key="competitors" config={competitors} /> },
  ],
  nav: [
    { to: '/produits', label: 'Produits', icon: 'box', mobile: true, section: 'Catalogue' },
    { to: '/clients', label: 'Clients', icon: 'handshake', mobile: true, section: 'Catalogue' },
    { to: '/autorites', label: 'Autorités contractantes', icon: 'hospital', section: 'Catalogue' },
    { to: '/concurrents', label: 'Concurrents', icon: 'flag', section: 'Catalogue' },
  ],
}
