import { render, screen } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'

import { createAppI18n } from '@/i18n'

import GameScript from './GameScript.vue'

const loadGameTexts = vi.fn()

vi.mock('@/i18n/catalogs', async(importOriginal) => ({
  ...(await importOriginal()),
  loadGameTexts: (...args) => loadGameTexts(...args),
}))

const TEXTS = {
  games: {
    change_run_shortcut: 'Maj+R',
    no_canvas: 'Pas de canvas',
    webgl_unsupported_title: 'Pas de WebGL',
    webgl_unsupported_text: 'Activez l’accélération graphique',
  },
}

const GAME = {
  id: 3,
  name: 'Iron Chouquette',
  pascal_name: 'IronChouquette',
  is_arkadeo: false,
  gamedata: { url: '/gamesdata/ironchouquette.js', module: true },
}

// PixiJS is a script of the page (layouts/default.blade.php)
function renderGame({ webgl }) {
  window.evts = new EventTarget()
  window.Kado = { locale: 'fr', locales: ['fr'] }
  globalThis.PIXI = {
    utils: { isWebGLSupported: () => webgl, destroyTextureCache: () => {}, clearTextureCache: () => {} },
    Loader: { shared: { resources: {} } },
  }
  const pinia = createPinia()
  setActivePinia(pinia)
  return render(GameScript, {
    props: { game: GAME },
    global: { plugins: [pinia, createAppI18n('fr', { fr: TEXTS })] },
  })
}

beforeEach(() => {
  // the game goes no further than its texts
  loadGameTexts.mockReset().mockReturnValue(new Promise(() => {}))
})

test('without WebGL, the player is told why the game is not shown, and the game is not loaded', async() => {
  renderGame({ webgl: false })

  expect(await screen.findByText('Pas de WebGL')).toBeTruthy()
  expect(screen.getByText('Activez l’accélération graphique')).toBeTruthy()
  expect(loadGameTexts).not.toHaveBeenCalled()
})

test('with WebGL, the game is loaded without the message', async() => {
  renderGame({ webgl: true })

  await vi.waitFor(() => expect(loadGameTexts).toHaveBeenCalled())
  expect(screen.queryByText('Pas de WebGL')).toBeNull()
})
