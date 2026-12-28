import { getByText, render } from '@testing-library/vue'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, expect, test, vi } from 'vitest'
import { nextTick, ref } from 'vue'

import french from '@/../lang/fr/site.json'
import { createAppI18n } from '@/i18n'

import GameSide from './GameSide.vue'

const api = vi.hoisted(() => ({ isLoading: null, fetchScores: vi.fn() }))
vi.mock('@/composables/useGames', () => ({
  useGames: () => ({ isLoading: api.isLoading, fetchScores: api.fetchScores }),
}))
vi.mock('@/composables/useRealtime', async(importOriginal) => ({
  ...(await importOriginal()),
  useChannel: vi.fn(),
  usePolling: vi.fn(),
  onRealtimeReconnect: vi.fn(),
  refetchSoon: (fn) => fn,
}))
vi.mock('@/stores/period', () => ({ usePeriodStore: () => ({ period: null }) }))

const SCORES = { scores: [{ id: 1, score: 1200 }], worlds_best: null, personal_best: null, personal_best_for_period: null }

beforeEach(() => {
  window.evts = new EventTarget()
  window.Kado = { leagues: [], star_rewards: [] }
  api.isLoading = ref(false)
  api.fetchScores.mockReset().mockResolvedValue(SCORES)
})

function renderSide() {
  const pinia = createPinia()
  setActivePinia(pinia)
  return render(GameSide, {
    props: { game: { id: 7, name: 'Pyramide', stars: [] } },
    global: {
      plugins: [pinia, createAppI18n('fr', { fr: french })],
      stubs: {
        RouterLink: { template: '<a><slot /></a>' },
        GameScoreTable: { props: ['scores'], template: '<table data-testid="scores" />' },
        GameControls: true,
        GameSideTabs: true,
      },
    },
  }).container
}

test('the scores refreshing keep their table, under a loader that covers the ranking only', async() => {
  const container = renderSide()
  await nextTick()

  api.isLoading.value = true
  await nextTick()

  const ranking = container.querySelector('#gameRanking')
  expect(ranking.querySelector('[data-testid="scores"]')).toBeTruthy()
  // the loader (absolute inset-0) covers its nearest positioned parent: it must be in the ranking, not the whole game
  const loader = getByText(ranking, 'Chargement des scores...')
  expect(loader.parentElement.classList).toContain('relative')
  expect(ranking.contains(loader.parentElement)).toBe(true)
})
