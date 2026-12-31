import { readFileSync } from 'node:fs'
import { join } from 'node:path'

import { render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test } from 'vitest'

import { textWithName } from '@/composables/helpers'
import { useAuthStore } from '@/stores/auth'

import TextWithNames from './TextWithNames.vue'
import UserName from './UserName.vue'

const ROOT = join(import.meta.dirname, '../../..')
const PLAYER = { display_name: 'Zorglub', skin: 'lave' }

let pinia
beforeEach(() => {
  window.evts = new EventTarget() // the stores listen to the games
  pinia = createPinia()
  setActivePinia(pinia)
})

const show = (component, props) => render(component, { props, global: { plugins: [pinia], components: { UserName } } }).container
const skinOf = (container) => container.querySelector('.skin-text')

test('every skin of the catalogue has its style and its names', () => {
  const catalogue = readFileSync(join(ROOT, 'config/kado.php'), 'utf8').match(/^ {4}'skins' => \[\n(.*?)^ {4}\],/ms)[1]
  const keys = [...catalogue.matchAll(/^ {8}'([\w-]+)' =>/gm)].map((match) => match[1])
  const css = readFileSync(join(ROOT, 'resources/css/app.css'), 'utf8')

  expect(keys).toHaveLength(15)
  for (const language of ['fr', 'en']) {
    expect(Object.keys(JSON.parse(readFileSync(join(ROOT, `resources/lang/${language}/site.json`), 'utf8')).skin)).toEqual(keys)
  }
  for (const skin of keys) {
    expect(skinOf(show(UserName, { user: { ...PLAYER, skin } })).classList).toContain(`skin-${skin}`)
    expect(css).toContain(`@utility skin-${skin} {`)
  }
})

test.each([
  [{}, 'skin-sm'],
  [{ dark: true }, 'skin-sm-dark'],
  [{ size: 'lg' }, 'skin-lg'],
  [{ size: 'lg', dark: true }, 'skin-lg'],
])('with %o the treatment is %s', (props, treatment) => {
  expect(skinOf(show(UserName, { user: PLAYER, ...props })).classList).toContain(treatment)
})

test('binary: a box by letter, the name stays whole', () => {
  const container = show(UserName, { user: { display_name: 'Zoé 👩‍🚀', skin: 'binary' } })

  expect(container.textContent).toBe('Zoé 👩‍🚀')
  expect([...skinOf(container).children].map((letter) => letter.textContent)).toEqual(['Z', 'o', 'é', ' ', '👩‍🚀'])
})

test.each(['arc-en-ciel', 'tubulo'])('%s: the letters move one by one, in their words', (skin) => {
  const container = show(UserName, { user: { display_name: 'Zoé 👩‍🚀 b', skin } })
  const words = [...skinOf(container).children]

  expect(skinOf(container).classList).toContain('skin-letters')
  expect(container.textContent).toBe('Zoé 👩‍🚀 b')
  expect(words.map((word) => [...word.children].map((letter) => letter.textContent))).toEqual([['Z', 'o', 'é'], ['👩‍🚀'], ['b']])
  // (their rank in the name, spaces included)
  expect(words.flatMap((word) => [...word.children].map((letter) => letter.style.getPropertyValue('--i')))).toEqual(['0', '1', '2', '4', '6'])
})

test.each([
  ['cosmocrash', 'skin-cosmocrash-sparkles', 1],
  ['phagocytoz', 'skin-phagocytoz-cell', 0],
  ['kslash', 'skin-kslash-shuriken', 1],
  ['encre', 'skin-encre-drip', 0],
  ['lave', '', 0],
])('the decor of %s is around the name, out of its text', (skin, decor, hidden) => {
  const container = show(UserName, { user: { ...PLAYER, skin }, size: 'lg' })

  expect(skinOf(container).parentElement.className).toBe(decor)
  expect(container.querySelectorAll('[aria-hidden]')).toHaveLength(hidden)
  expect(container.textContent).toBe('Zorglub')
})

test.each([
  ['no skin', { ...PLAYER, skin: null }],
  ['a skin that this page does not know', { ...PLAYER, skin: 'retro' }],
])('with %s the name is plain', (_, user) => {
  const container = show(UserName, { user })

  expect(skinOf(container)).toBeNull()
  expect(container.textContent).toBe('Zorglub')
})

test('a player who turned the skins off sees plain names, except in the previews', () => {
  useAuthStore().user = { preferences: { show_skins: false } }

  expect(skinOf(show(UserName, { user: PLAYER }))).toBeNull()
  expect(skinOf(show(UserName, { user: PLAYER, preview: true })).classList).toContain('skin-lave')
})

test('a name is never read as HTML', () => {
  const container = show(UserName, { user: { ...PLAYER, display_name: '<b>x</b>' } })

  expect(container.querySelector('b')).toBeNull()
  expect(container.textContent).toBe('<b>x</b>')
})

test('a translated text keeps the skin of its player', () => {
  const container = show(TextWithNames, { text: textWithName(PLAYER, (name) => `Bravo ${name} !`) })

  expect(container.textContent).toBe('Bravo Zorglub !')
  expect(skinOf(container).textContent).toBe('Zorglub')
})
