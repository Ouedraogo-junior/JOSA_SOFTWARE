import type { AppModule } from '../../app/modules'
import { MarketPage } from './MarketPage'
import { MarketsListPage } from './MarketsListPage'

/**
 * Section « Marchés » du menu de la maquette.
 * Marchés publics : liste, fiche et 11 étapes. Marchés privés : module orders. Documents : module documents.
 */
export const marketsModule: AppModule = {
  id: 'markets',
  routes: [
    { path: '/marches/public', element: <MarketsListPage /> },
    { path: '/marches/public/:id', element: <MarketPage /> },
    { path: '/marches/public/:id/:section', element: <MarketPage /> },
  ],
  nav: [
    { to: '/marches/public', label: 'Marchés publics', mobileLabel: 'Marchés', icon: 'folder', mobile: true, section: 'Marchés' },
  ],
}
