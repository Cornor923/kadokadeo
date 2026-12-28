import { render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test } from 'vitest'

import Levels from './Levels.vue'
import SiteProgress from './SiteProgress.vue'

beforeEach(() => {
  setActivePinia(createPinia())
})

const levels = [[20, 'first'], [60, 'second'], [80, 'third']].map(([target, title], index) => (
  { id: index + 1, level: index + 1, target, title, description: `${title} level`, icon: `${title}.png`, skin: null }
))
const show = (progress) => {
  const { container } = render(SiteProgress, { props: { achievement: { id: 1, game: null, levels }, progress }, global: { components: { AchievementsLevels: Levels } } })
  return { text: container.textContent.replace(/\s+/g, ' ').trim(), grey: container.querySelectorAll('.grayscale-90').length, width: container.querySelector('[style]').style.width }
}

test('a player who has nothing yet', () => {
  expect(show(null)).toEqual({ text: 'first level0 / 20', grey: 3, width: '0%' })
})

test('between two levels', () => {
  expect(show({ current_value: 30, completed_level: 1 })).toEqual({ text: 'second level30 / 60', grey: 2, width: '50%' })
})

test('past the last level', () => {
  expect(show({ current_value: 85, completed_level: 3 })).toEqual({ text: 'third level85', grey: 0, width: '100%' })
})
