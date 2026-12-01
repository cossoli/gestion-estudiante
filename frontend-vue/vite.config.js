import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'

// La app compilada se publica en frontend/app y la sirve el mismo nginx del frontend.
// En desarrollo (`npm run dev`) las llamadas a /api/v2 se mandan al servidor.
export default defineConfig({
  plugins: [
    vue(),
    // PWA: se puede instalar en el celular ("Agregar a la pantalla principal").
    // El service worker guarda la app (HTML, JS, CSS, íconos) para que abra rápido,
    // pero los datos siempre se piden al servidor: /api/v2 nunca se guarda en caché.
    VitePWA({
      registerType: 'autoUpdate', // al publicar una versión nueva, se actualiza sola
      includeAssets: ['iconos/apple-touch-icon.png', 'iconos/favicon-64.png'],
      manifest: {
        id: '/app/',
        name: 'IFDC Río Colorado — Gestión Académica',
        short_name: 'IFDC RC',
        description: 'Sistema de Gestión Académica del Instituto de Formación Docente Continua de Río Colorado',
        lang: 'es-AR',
        start_url: '/app/',
        scope: '/app/',
        display: 'standalone',
        orientation: 'portrait',
        background_color: '#ffffff',
        theme_color: '#4caf1a',
        icons: [
          { src: 'iconos/icono-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'iconos/icono-512.png', sizes: '512x512', type: 'image/png' },
          { src: 'iconos/icono-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        navigateFallback: '/app/index.html',
        navigateFallbackAllowlist: [/^\/app\//],
        cleanupOutdatedCaches: true,
        runtimeCaching: [
          // Datos: siempre del servidor
          { urlPattern: ({ url }) => url.pathname.startsWith('/api/'), handler: 'NetworkOnly' },
          // Estilos y logo del sitio (fuera de /app/): del servidor, y de la caché si no hay conexión
          {
            urlPattern: ({ url }) => url.pathname === '/styles.css' || url.pathname.startsWith('/assets/'),
            handler: 'NetworkFirst',
            options: { cacheName: 'sitio', networkTimeoutSeconds: 4 },
          },
          {
            urlPattern: ({ url }) => /fonts\.(googleapis|gstatic)\.com$/.test(url.hostname),
            handler: 'StaleWhileRevalidate',
            options: { cacheName: 'fuentes', expiration: { maxEntries: 20 } },
          },
        ],
      },
    }),
  ],
  base: '/app/',
  build: {
    outDir: '../frontend/app',
    emptyOutDir: true,
  },
  server: {
    proxy: {
      '/api/v2': { target: 'https://svr2.pumpkinseed-broadnose.ts.net', changeOrigin: true },
      '/styles.css': { target: 'https://svr2.pumpkinseed-broadnose.ts.net', changeOrigin: true },
      '/assets/logo.png': { target: 'https://svr2.pumpkinseed-broadnose.ts.net', changeOrigin: true },
      '/assets/logo-320.png': { target: 'https://svr2.pumpkinseed-broadnose.ts.net', changeOrigin: true },
    },
  },
})
