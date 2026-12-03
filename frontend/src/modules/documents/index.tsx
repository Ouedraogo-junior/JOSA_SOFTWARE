import type { AppModule } from '../../app/modules'
import { DocumentsHome } from './DocumentsHome'

/** Module Documents : entrée « Documents » du menu ; les documents s'ouvrent en fenêtre sur la page du marché (?doc=…). */
export const documentsModule: AppModule = {
  id: 'documents',
  routes: [
    { path: '/documents', element: <DocumentsHome /> },
  ],
  nav: [{ to: '/documents', label: 'Documents', icon: 'doc', section: 'Marchés' }],
}
