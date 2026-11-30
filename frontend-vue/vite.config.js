import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// La app compilada se publica en frontend/app y la sirve el mismo nginx del frontend.
// En desarrollo (`npm run dev`) las llamadas a /api/v2 se mandan al servidor.
export default defineConfig({
  plugins: [vue()],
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
    },
  },
})
