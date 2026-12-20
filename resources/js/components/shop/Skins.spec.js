import { fireEvent, render, screen } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'
import { nextTick } from 'vue'

import french from '@/../lang/fr/site.json'
import { createAppI18n } from '@/i18n'
import { useAuthStore } from '@/stores/auth'

import Skins from './Skins.vue'

const api = vi.hoisted(() => ({ fetchSkins: vi.fn(), buySkin: vi.fn(), chooseSkin: vi.fn() }))
vi.mock('@/composables/useAccount', () => ({
  useAccount: () => ({ isLoading: false, error: { value: null }, ...api }),
}))

const SKIN = { price: null, owned: false, active: false, levels: [] }
const LAGON = { ...SKIN, key: 'splash', price: 2000 }
const POMME = { ...SKIN, key: 'mandapomme', owned: true }
const ENCRE = { ...SKIN, key: 'encre', levels: [{ game: 'Interwheel', level: 3, title: 'Everest', description: 'Monter très haut' }, { game: 'Opalus 2', level: 1, title: 'Arc-en-ciel', description: '' }] }

let authStore
beforeEach(() => {
  window.evts = new EventTarget()
  vi.stubGlobal('confirm', vi.fn(() => true))
  api.fetchSkins.mockReset().mockResolvedValue([LAGON, POMME, ENCRE])
  api.buySkin.mockReset().mockResolvedValue()
  api.chooseSkin.mockReset().mockResolvedValue()
})

async function renderSkins(user = {}) {
  const pinia = createPinia()
  setActivePinia(pinia)
  authStore = useAuthStore()
  authStore.user = { display_name: 'Zorglub', skin: null, kado_points: 3000, preferences: { show_skins: true }, ...user }
  authStore.fetchUser = vi.fn().mockResolvedValue()
  const { container } = render(Skins, { global: { plugins: [pinia, createAppI18n('fr', { fr: french })], stubs: { RouterLink: { template: '<a><slot /></a>' } } } })
  await screen.findByText('Splash')
  return container
}

const button = (name) => screen.queryByRole('button', { name })

test('each skin shows what the player can do', async() => {
  await renderSkins()

  expect(screen.getAllByRole('button').map((b) => b.getAttribute('aria-label'))).toEqual(['Acheter Splash', 'Utiliser Mandapomme'])
  expect(screen.getByText('Verrouillé')).toBeTruthy()
  expect(screen.getByText('Interwheel · Everest')).toBeTruthy()
  expect(screen.getByText('Monter très haut')).toBeTruthy()
  expect(screen.getByText('Opalus 2 · Arc-en-ciel')).toBeTruthy()
})

test('a skin bought is worn at once, two clicks send one purchase', async() => {
  await renderSkins()
  let bought
  api.buySkin.mockReturnValue(new Promise((resolve) => {
    bought = resolve
  }))
  const buy = button('Acheter Splash')
  buy.click()
  buy.click()
  await nextTick()

  expect(confirm).toHaveBeenCalledExactlyOnceWith('Acheter le skin Splash pour 2 000 points Kado ?')
  expect(api.buySkin).toHaveBeenCalledExactlyOnceWith('splash', 2000)
  expect(button('Utiliser Mandapomme').disabled).toBe(true)

  api.fetchSkins.mockResolvedValue([{ ...LAGON, owned: true, active: true }, POMME, ENCRE])
  bought()
  await screen.findByText('Porté')
  expect(screen.getByRole('status').textContent).toContain('Le skin Splash est à vous !')
  expect(authStore.user.skin).toBe('splash')
  expect(authStore.fetchUser).toHaveBeenCalled()
  expect(button('Acheter Splash')).toBeNull()
})

test('a purchase not confirmed or too expensive is not sent', async() => {
  confirm.mockReturnValue(false)
  await renderSkins()
  await fireEvent.click(button('Acheter Splash'))
  expect(api.buySkin).not.toHaveBeenCalled()

  authStore.user.kado_points = 1999
  await nextTick()
  expect(button('Acheter Splash').disabled).toBe(true)
})

test('the skin is taken off', async() => {
  api.fetchSkins.mockResolvedValue([{ ...POMME, active: true }, LAGON])
  await renderSkins({ skin: 'mandapomme' })
  await fireEvent.click(button('Enlever mon skin'))

  expect(api.chooseSkin).toHaveBeenCalledExactlyOnceWith(null)
  expect(authStore.user.skin).toBeNull()
})

test('a player who turned the skins off sees the previews, and is told that the names stay plain', async() => {
  const container = await renderSkins({ preferences: { show_skins: false } })

  expect(container.querySelectorAll('.skin-splash')).toHaveLength(2)
  expect(container.textContent).toContain('Vous avez choisi de ne pas afficher les skins')
})
