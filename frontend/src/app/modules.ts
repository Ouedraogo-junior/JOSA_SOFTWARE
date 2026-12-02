import type { ReactNode } from 'react'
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
}

export interface AppModule {
  id: string
  routes: { path: string; element: ReactNode; roles?: Role[] }[]
  nav: NavItem[]
}

import { administrativeModule } from '../modules/administrative'
import { catalogModule } from '../modules/catalog'
import { accountModule, coreModule } from '../modules/core'
import { settingsModule } from '../modules/settings'

/** Les modules s'ajoutent ici au fil des parties ; l'ordre est celui du menu. */
export const modules: AppModule[] = [coreModule, catalogModule, administrativeModule, settingsModule, accountModule]

export const navItems = modules.flatMap((m) => m.nav)
