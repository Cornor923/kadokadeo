import { render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'

import french from '@/../lang/fr/site.json'
import { createAppI18n } from '@/i18n'

import Kado from './kado.vue'

const route = vi.hoisted(() => ({ meta: {} }))
vi.mock('vue-router', async(original) => ({ ...await original(), useRoute: () => route }))

beforeEach(() => {
  window.evts = new EventTarget()
  window.Kado = { skins_enabled: true }
  setActivePinia(createPinia())
})

// the titles of the page with this tab open
function titlesOf(tab) {
  route.meta = { tab }
  const { container } = render(Kado, {
    global: {
      plugins: [createAppI18n('fr', { fr: french })],
      stubs: { Tabs: true, Skins: true, Themes: true },
    },
  })
  return [...container.querySelectorAll('h1, h2')].map((title) => title.textContent)
}

test('each tab shows its content only', () => {
  expect(titlesOf(undefined)).toEqual(['Kado', 'Thème du site'])
  expect(titlesOf('skins')).toEqual(['Kado', 'Skins de pseudo'])
})

test('a link to the skins shows the themes once the skins are turned off', () => {
  window.Kado.skins_enabled = false
  expect(titlesOf('skins')).toEqual(['Kado', 'Thème du site'])
})
