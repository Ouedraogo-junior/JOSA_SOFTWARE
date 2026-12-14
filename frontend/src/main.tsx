// Styles de base en premier : ceux des composants, chargés ensuite, peuvent les compléter.
import './shared/styles/tokens.css'
import './shared/styles/base.css'
import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { App } from './app/App'
import { SessionProvider } from './modules/core/auth/session'
import { PwaProvider } from './shared/pwa/PwaProvider'
import { ToastProvider } from './shared/ui/Toast'
import { applyPrintMode } from './shared/lib/printMode'

applyPrintMode()

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, refetchOnWindowFocus: false },
  },
})

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <PwaProvider>
      <QueryClientProvider client={queryClient}>
        <BrowserRouter>
          <SessionProvider>
            <ToastProvider>
              <App />
            </ToastProvider>
          </SessionProvider>
        </BrowserRouter>
      </QueryClientProvider>
    </PwaProvider>
  </StrictMode>,
)
