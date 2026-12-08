import type { ComponentType, ReactNode } from 'react'
import type { IconName } from '../shared/ui/Icon'
import type { Role } from '../modules/core/types'

/**
 * Contrat d'un module de l'interface.
 * Chaque module (marchés, dépenses, catalogue…) déclare ses pages et ses
 * entrées de menu ici ; la mise en page et le routeur les assemblent.
 */
export interface NavItem {
  to: string
  label: string
  icon: IconName
  /** Affiché dans la barre du bas sur téléphone (4 entrées au maximum). */
  mobile?: boolean
  /** Libellé court pour la barre du bas. */
  mobileLabel?: string
  /** Réservé à certains rôles ; absent = tous les rôles. */
  roles?: Role[]
  section?: string
  /** Lien actif seulement sur l'adresse exacte (tableau de bord « / »). */
  end?: boolean
  /** Pastille affichée à droite du lien (ex. nombre de dépenses à valider). */
  badge?: ComponentType
}

export interface AppModule {
  id: string
  routes: { path: string; element: ReactNode; roles?: Role[] }[]
  nav: NavItem[]
}

import { administrativeModule } from '../modules/administrative'
import { catalogModule } from '../modules/catalog'
import { documentsModule } from '../modules/documents'
import { accountModule, coreModule } from '../modules/core'
import { expensesModule } from '../modules/expenses'
import { marketsModule } from '../modules/markets'
import { ordersModule } from '../modules/orders'
import { settingsModule } from '../modules/settings'

/**
 * Les modules s'ajoutent ici au fil des parties. L'ordre est celui du menu de la maquette :
 * Pilotage (tableau de bord) · Marchés (publics, privés, documents) · Gestion (dépenses, catalogue, paramètres).
 */
export const modules: AppModule[] = [
  coreModule,
  marketsModule,
  ordersModule,
  documentsModule,
  expensesModule,
  catalogModule,
  settingsModule,
  administrativeModule,
  accountModule,
]

export const navItems = modules.flatMap((m) => m.nav)
