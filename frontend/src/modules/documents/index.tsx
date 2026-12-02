import type { AppModule } from '../../app/modules'
import { DocumentPage } from './DocumentPage'
import { DocumentsHome } from './DocumentsHome'

/** Module Documents : aperçu et impression des documents des marchés ; entrée « Documents » du menu. */
export const documentsModule: AppModule = {
  id: 'documents',
  routes: [
    { path: '/documents', element: <DocumentsHome /> },
    { path: '/marches/public/:id/document/:type', element: <DocumentPage /> },
  ],
  nav: [{ to: '/documents', label: 'Documents', icon: 'doc', section: 'Marchés' }],
}
