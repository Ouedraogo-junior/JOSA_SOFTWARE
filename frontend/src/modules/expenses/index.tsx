import type { AppModule } from '../../app/modules'
import { ExpensesPage } from './ExpensesPage'
import { PendingBadge } from './PendingBadge'

/** Module Dépenses : demandes, validation par l'administrateur, décaissement. */
export const expensesModule: AppModule = {
  id: 'expenses',
  routes: [
    { path: '/depenses', element: <ExpensesPage /> },
    { path: '/depenses/validation', element: <ExpensesPage validation /> },
  ],
  nav: [{ to: '/depenses', label: 'Dépenses', icon: 'wallet', mobile: true, section: 'Gestion', badge: PendingBadge }],
}
