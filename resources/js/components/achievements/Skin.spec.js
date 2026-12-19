import { render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'

import UserName from '../UserName.vue'

let pinia
beforeEach(() => {
  window.evts = new EventTarget() // the stores listen to the games
  pinia = createPinia()
  setActivePinia(pinia)
})

// (the switch is read once, when the component is loaded)
const show = async(skin, enabled = true) => {
  window.Kado = { skins_enabled: enabled }
  vi.resetModules()
  const { default: Skin } = await import('./Skin.vue')
  return render(Skin, { props: { skin }, global: { plugins: [pinia], components: { UserName }, mocks: { $t: (key, values) => ({ 'skin.encre': 'Encre' })[key] ?? `${key} ${values.skin}` } } }).container
}

test('the name of the skin is drawn with its own style', async() => {
  const container = await show('encre')

  expect(container.textContent).toBe('Encre')
  expect(container.querySelector('.skin-text').classList).toContain('skin-encre')
})

test.each([
  ['a level without skin', null, true],
  ['the skins off', 'encre', false],
])('nothing with %s', async(_, skin, enabled) => {
  expect((await show(skin, enabled)).textContent).toBe('')
})
