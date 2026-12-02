import type { AppModule } from '../../app/modules'
import { MarketPage } from './MarketPage'
import { PrivateMarketsPage } from './MarketsPages'
import { MarketsListPage } from './MarketsListPage'

/**
 * Section « Marchés » du menu de la maquette.
 * Marchés publics : liste, fiche et étapes (1 à 4 dans cette partie).
 * Marchés privés arrivent en partie 9 ; les clients y sont déjà. Documents : module documents.
 */
export const marketsModule: AppModule = {
  id: 'markets',
  routes: [
    { path: '/marches/public', element: <MarketsListPage /> },
    { path: '/marches/public/:id', element: <MarketPage /> },
    { path: '/marches/public/:id/:section', element: <MarketPage /> },
    { path: '/prives', element: <PrivateMarketsPage /> },
  ],
  nav: [
    { to: '/marches/public', label: 'Marchés publics', mobileLabel: 'Marchés', icon: 'folder', mobile: true, section: 'Marchés' },
    { to: '/prives', label: 'Marchés privés', icon: 'cart', section: 'Marchés' },
  ],
}
