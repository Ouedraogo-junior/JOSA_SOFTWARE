import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// L'API Laravel tourne sur http://localhost:8000 en développement.
// Le proxy garde le même domaine pour que les cookies Sanctum fonctionnent.
const API_URL = process.env.VITE_API_PROXY ?? 'http://localhost:8000'

export default defineConfig({
  plugins: [
    react(),
    VitePWA({
      registerType: 'prompt',
      includeAssets: ['favicon.svg', 'icons/apple-touch-icon.png'],
      manifest: {
        name: 'Suivi des marchés',
        short_name: 'Marchés',
        description: 'Suivi des marchés publics et privés, dépenses et documents',
        lang: 'fr',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        orientation: 'portrait',
        background_color: '#F3F6FA',
        theme_color: '#0B2D63',
        icons: [
          { src: 'icons/icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'icons/icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: 'icons/icon-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        // L'interface est mise en cache ; les données de l'API ne le sont jamais.
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//, /^\/sanctum\//, /^\/storage\//],
        globPatterns: ['**/*.{js,css,html,svg,png,woff2}'],
        // Lecteur PDF (import du papier à en-tête) : chargé seulement quand on en a besoin, pas mis en cache d'avance.
        globIgnores: ['**/pdf.worker*', '**/pdf-*.js', '**/pdf.min*'],
      },
      devOptions: { enabled: false },
    }),
  ],
  server: {
    port: 5173,
    proxy: {
      '/api': { target: API_URL, changeOrigin: true },
      '/sanctum': { target: API_URL, changeOrigin: true },
      '/storage': { target: API_URL, changeOrigin: true },
    },
  },
})
