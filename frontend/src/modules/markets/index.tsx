import type { AppModule } from '../../app/modules'
import { DocumentsPage, PrivateMarketsPage, PublicMarketsPage } from './MarketsPages'

/**
 * Section « Marchés » du menu de la maquette.
 * Les pages arrivent avec leurs parties : marchés publics (parties 4 à 8), marchés privés (partie 9),
 * documents (partie 5). Les clients sont déjà gérés dans Marchés privés.
 */
export const marketsModule: AppModule = {
  id: 'markets',
  routes: [
    { path: '/marches/public', element: <PublicMarketsPage /> },
    { path: '/prives', element: <PrivateMarketsPage /> },
    { path: '/documents', element: <DocumentsPage /> },
  ],
  nav: [
    { to: '/marches/public', label: 'Marchés publics', mobileLabel: 'Marchés', icon: 'folder', mobile: true, section: 'Marchés' },
    { to: '/prives', label: 'Marchés privés', icon: 'cart', section: 'Marchés' },
    { to: '/documents', label: 'Documents', icon: 'doc', section: 'Marchés' },
  ],
}
