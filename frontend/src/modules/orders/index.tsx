import type { AppModule } from '../../app/modules'
import { OrderPage } from './OrderPage'
import { OrdersPage } from './OrdersPage'

/** Marchés privés : commandes des clients (proforma, confirmation, livraison, facture, encaissements) et clients. */
export const ordersModule: AppModule = {
  id: 'orders',
  routes: [
    { path: '/prives', element: <OrdersPage /> },
    { path: '/prives/:id', element: <OrderPage /> },
    { path: '/prives/:id/:section', element: <OrderPage /> },
  ],
  nav: [{ to: '/prives', label: 'Marchés privés', icon: 'cart', section: 'Marchés' }],
}
