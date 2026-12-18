import { defineStore } from 'pinia'

import { t } from '@/i18n'

const LEAGUE_NAME_KEYS = { 1: 'beginner', 2: 'bronze', 3: 'silver', 4: 'gold', 5: 'paradise' }

export const useLeagueStore = defineStore('league', () => {
  const leagues = ref(
    window.Kado.leagues.map(league => ({
      ...league,
      name: t(`leagues.${LEAGUE_NAME_KEYS[league.level]}`),
    })),
  )

  return {
    leagues,
    paradiseLeagueId: computed(() => leagues.value[leagues.value.length - 1].level),
  }
})
