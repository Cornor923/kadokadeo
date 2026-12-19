import { render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'

import french from '@/../lang/fr/site.json'
import { createAppI18n } from '@/i18n'

import Account from './account.vue'

const route = vi.hoisted(() => ({ meta: {} }))
vi.mock('vue-router', async(original) => ({ ...await original(), useRoute: () => route }))
vi.mock('@/composables/useAccount', () => ({
  useAccount: () => ({ isLoading: false, error: null, fetchThemes: () => Promise.resolve([]) }),
}))

beforeEach(() => {
  window.evts = new EventTarget()
  window.Kado = { skins_enabled: true }
  setActivePinia(createPinia())
})

// the titles of the page with this tab open
function titlesOf(tab) {
  route.meta = { tab }
  const { container } = render(Account, {
    global: {
      plugins: [createAppI18n('fr', { fr: french })],
      stubs: { Tabs: true, Skins: true, Preferences: true },
    },
  })
  return [...container.querySelectorAll('h1, h2')].map((title) => title.textContent)
}

test('each tab shows its content only', () => {
  expect(titlesOf(undefined)).toEqual(['Mon compte', 'Thème du site', 'Skins de pseudo'])
  expect(titlesOf('preferences')).toEqual(['Préférences'])
})

test('the skins turned off are not a section of the account', () => {
  window.Kado.skins_enabled = false
  expect(titlesOf(undefined)).toEqual(['Mon compte', 'Thème du site'])
})
