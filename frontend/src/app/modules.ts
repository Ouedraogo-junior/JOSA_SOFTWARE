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
  /** Réservé à certains rôles ; absent = tous les rôles. */
  roles?: Role[]
  section?: string
}

export interface AppModule {
  id: string
  routes: { path: string; element: ReactNode; roles?: Role[] }[]
  nav: NavItem[]
}

import { coreModule } from '../modules/core'

/** Les modules s'ajoutent ici au fil des parties. */
export const modules: AppModule[] = [coreModule]

export const navItems = modules.flatMap((m) => m.nav)
