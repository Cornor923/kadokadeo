import { readFileSync } from 'node:fs'
import { fileURLToPath, URL } from 'node:url'

import tailwindcss from '@tailwindcss/vite'
import vue from '@vitejs/plugin-vue'
import laravel from 'laravel-vite-plugin'
import { resolve } from 'path'
import AutoImport from 'unplugin-auto-import/vite'
import Components from 'unplugin-vue-components/vite'
import { defineConfig } from 'vite'
import vueDevTools from 'vite-plugin-vue-devtools'
import wasm from 'vite-plugin-wasm'
import svgLoader from 'vite-svg-loader'

// the version of the site (package.json), shown in the bar of the top (nav/TopBar.vue)
const { version } = JSON.parse(readFileSync(new URL('./package.json', import.meta.url), 'utf8'))

// Vitest shares the auto-imports of the site: what only serves the browser or the build stays out of its runs
const isVitest = Boolean(process.env.VITEST)

export default defineConfig({
  plugins: [
    !isVitest && laravel({
      input: ['resources/css/app.css', 'resources/js/main.js', 'resources/js/replay-player.js', 'resources/js/admin/marktwin.js'],
      refresh: true,
    }),
    !isVitest && tailwindcss(),
    vue(),
    !isVitest && vueDevTools(),
    svgLoader({
      svgo: false,
    }),
    // the WebAssembly of @eternaltwin/marktwin (the messages of the forums), imported as an ES module
    wasm(),
    AutoImport({
      include: [
        /\.[tj]s$/, // .ts, .js
        /\.vue$/,
        /\.vue\?vue/, // .vue
      ],
      imports: [
        // presets
        'vue',
        'vue-router',
        {
          'dayjs': [
            ['default', 'dayjs'],
          ],
        },
      ],

      // Auto import for module exports under directories
      // by default it only scan one level of modules under the directory
      dirs: [
        './resources/js/stores',
        './resources/js/composables',
      ],
      dts: false,
      viteOptimizeDeps: true,
      injectAtEnd: true,
      vueTemplate: true,
      eslintrc: {
        enabled: true,
        filepath: './.eslintrc-auto-import.mjs',
        globalsPropValue: true,
      },
    }),
    Components({
      dirs: ['resources/js/components'],
      extensions: ['vue'],
      deep: true,
      dts: false,
      directoryAsNamespace: true,
      collapseSamePrefixes: true,
    }),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
      '@svg': fileURLToPath(new URL('./resources/svg', import.meta.url)),
      public: resolve('./public'),
    },
  },
  // (esbuild can't pre-bundle its .wasm import: vite-plugin-wasm loads it)
  optimizeDeps: {
    exclude: ['@eternaltwin/marktwin'],
  },
  define: {
    'import.meta.env.VITE_APP_VERSION': JSON.stringify(version),
    // the options of vue-i18n for a bundler: the composition API only, out of its bundle
    __VUE_I18N_FULL_INSTALL__: true,
    __VUE_I18N_LEGACY_API__: false,
    __INTLIFY_PROD_DEVTOOLS__: false,
  },
  publicDir: 'public',
  // *.spec.js: the tests that need Vue; the *.test.mjs stay under node --test
  test: {
    environment: 'jsdom',
    // Testing Library unmounts between two tests through the global afterEach
    globals: true,
    include: ['resources/js/**/*.spec.js'],
  },
  server: {
    // the URL of the assets in the pages (nginx sends /vite to Vite); VITE_ORIGIN when nginx is not on the port 80
    // (compose.override.yaml)
    origin: process.env.VITE_ORIGIN || 'http://kadokadeo.localhost/vite',
    cors: true,
  },
})
