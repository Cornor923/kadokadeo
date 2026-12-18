import { render, screen } from '@testing-library/vue'
import { expect, test } from 'vitest'

import { createAppI18n } from '@/i18n'

import GameBox from './GameBox.vue'

const TEXTS = {
  games: { favorite_alt: 'Jeu favori', star_alt: 'étoile {star}' },
  common: { promotion_qualified: 'Qualifié pour la promotion' },
}

const GAME = { id: 1, name: 'Hammerfest', image_path: '/gfx/games/hammerfest.png', is_favorite: false, user_star: null }

function renderBox(game = {}, props = {}) {
  return render(GameBox, {
    props: { game: { ...GAME, ...game }, ...props },
    global: { plugins: [createAppI18n('fr', { fr: TEXTS })] },
  })
}

test.each([
  [0, '/gfx/starGreenMedium.gif'],
  [1, '/gfx/starOrangeMedium.gif'],
  [2, '/gfx/starRedMedium.gif'],
])('the star %i of the player on the game is shown', (star, image) => {
  renderBox({ user_star: star })

  expect(screen.getByAltText(`étoile ${star}`).getAttribute('src')).toBe(image)
})

test('without a star on the game, none is shown', () => {
  renderBox({ user_star: null })

  expect(screen.queryByAltText(/étoile/)).toBeNull()
})

test('the box shows the name and the image of the game', () => {
  renderBox()

  expect(screen.getByText('Hammerfest')).toBeTruthy()
  expect(screen.getByAltText('Hammerfest').getAttribute('src')).toBe('/gfx/games/hammerfest.png')
})

test('a favorite game is marked', () => {
  renderBox({ is_favorite: true })

  expect(screen.getByAltText('Jeu favori')).toBeTruthy()
})

test('the promotion icon is only shown when asked', () => {
  renderBox()
  expect(screen.queryByLabelText('Qualifié pour la promotion')).toBeNull()

  renderBox({}, { promotion: true })
  expect(screen.getByLabelText('Qualifié pour la promotion')).toBeTruthy()
})
