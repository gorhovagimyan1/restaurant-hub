import { fileURLToPath, URL } from 'node:url'
import process from 'node:process'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'
import tailwindcss from '@tailwindcss/vite'
import { sentryVitePlugin } from '@sentry/vite-plugin'

// With SENTRY_AUTH_TOKEN (a Railway build variable), production builds upload
// source maps to Sentry so live errors show real file names and lines, then
// delete them: the maps never reach the public site.
const uploadSourceMaps = Boolean(process.env.SENTRY_AUTH_TOKEN)

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    vue(),
    vueDevTools(),
    tailwindcss(),
    // Last, so it sees the final bundles.
    sentryVitePlugin({
      disable: !uploadSourceMaps,
      org: 'orderrest',
      project: 'orderrest-frontend',
      authToken: process.env.SENTRY_AUTH_TOKEN,
      release: { name: process.env.VITE_SENTRY_RELEASE || undefined },
      sourcemaps: { filesToDeleteAfterUpload: ['./dist/**/*.map'] },
      telemetry: false,
    }),
  ],
  build: {
    // 'hidden': maps are made for the upload but the bundles don't point to them.
    sourcemap: uploadSourceMaps ? 'hidden' : false,
  },
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: true,
    allowedHosts: true,

    proxy: {
      '/api': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      '/storage': {
        target: 'http://localhost:8000',
        changeOrigin: true,
      },
      // Live-board WebSocket → Reverb (`php artisan reverb:start`).
      '^/app/': {
        target: 'ws://localhost:8080',
        ws: true,
      },
    },
  },
})
