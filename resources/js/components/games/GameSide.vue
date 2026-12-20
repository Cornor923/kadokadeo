<script setup>
import { t } from '@/i18n'

const props = defineProps({
  game: { type: Object, required: true },
  isZoomed: { type: Boolean, default: false },
  // more paliers: [{ score, img, alt }] (a clan defense, a mission step...)
  goals: { type: Array, default: () => [] },
  // the tab open first (a clan run: the paliers)
  initialTab: { type: String, default: 'gameRules' },
})
const { isLoading, fetchScores } = useGames()
const authStore = useAuthStore()
const periodStore = usePeriodStore()
const leagueStore = useLeagueStore()
const achievementStore = useAchievementStore()

// the kado points of each star (green, orange, red), paid at the close of the period (App\Services\StarRewardService)
const starRewards = window.Kado.star_rewards ?? []
const scores = ref([])
const personalBestForPeriod = ref(null)
const personalBest = ref(null)
const worldsBest = ref(null)
const currentScore = ref(0)
const league = ref(null)
const leaguesScores = ref({})
// the usual stars, when nobody drew the ones of the game (star_images)
const STARS = [
  { img: '/gfx/achievements/levels/site/green_stars-1.png', alt: t('games.star_green') },
  { img: '/gfx/achievements/levels/site/orange_stars-1.png', alt: t('games.star_orange') },
  { img: '/gfx/achievements/levels/site/red_stars-1.png', alt: t('games.star_red') },
]
const palliers = computed(() => {
  const s = []
  if (props.game.stars?.length > 2) {
    STARS.forEach((star, index) => {
      const score = props.game.stars[index]
      if (personalBestForPeriod.value?.score >= score) return
      s.push({ score, points: starRewards[index] ?? 0, img: props.game.star_images?.[index] ?? star.img, alt: star.alt, isSmooth: true })
    })
  }
  if (personalBestForPeriod.value) {
    s.push({ score: personalBestForPeriod.value.score, points: null, img: '/gfx/iconBlueArrow.gif', alt: t('games.period_record') })
  }
  const bestScore = scores.value?.[0]
  if (bestScore && bestScore.user?.etwin_id !== authStore.user?.etwin_id && league.value?.level === leagueStore.paradiseLeagueId) {
    s.push({ score: bestScore.score + 1, points: null, img: '/gfx/iconFeather.gif', alt: t('common.feather') })
  }
  // keyed by league id; shown before the first run of the period too
  const leagueScore = league.value ? leaguesScores.value[league.value.id] : null
  // required_score null: nobody played in the league yet, only the stars count
  if (leagueScore && (!personalBestForPeriod.value || leagueScore.required_score === null || leagueScore.required_score > personalBestForPeriod.value.score)) {
    // the promotion also asks for a minimum star
    const minStarScore = props.game.stars?.[league.value.promotion_min_stars] ?? 0
    const score = Math.max((leagueScore.required_score ?? -1) + 1, minStarScore)
    const nextLevel = league.value.level + 1
    const drawing = nextLevel === leagueStore.paradiseLeagueId ? props.game.paradise_image : null
    s.push({ score, points: null, img: drawing ?? `/gfx/leagues/${nextLevel}s.svg`, alt: t('games.next_league'), isSmooth: !!drawing })
  }
  s.push(...props.goals.map((goal) => ({ points: null, ...goal })))
  s.push({ score: 0, points: 0, img: '/gfx/iconContract.png', alt: t('games.contract') })
  s.sort((a, b) => b.score - a.score)
  return s
})
// record of the period, mine, of the world: the run being played beats them on screen
const records = computed(() =>
  [personalBestForPeriod, personalBest, worldsBest].map((record) => Math.max(record.value?.score ?? 0, currentScore.value)),
)
// the three hold in the panel (345px) up to 7 digits at the height of the GIFs (15px), smaller beyond
const recordSize = computed(() => {
  const digits = String(Math.max(...records.value)).length
  return digits <= 7 ? null : digits === 8 ? 13 : digits === 9 ? 12 : 10
})
const nextPallierIndex = computed(() => {
  return palliers.value.findLastIndex((p) => currentScore.value < p.score)
})
const notZoomedHiddenState = computed(() => (props.isZoomed ? '' : 'hidden'))

const refreshScores = () => {
  return fetchScores(props.game.id).then((data) => {
    scores.value = data.scores
    worldsBest.value = data.worlds_best
    personalBest.value = data.personal_best
    personalBestForPeriod.value = data.personal_best_for_period
    league.value = data.league ?? null
    leaguesScores.value = data.leagues_scores ?? {}
  })
}

const updateCurrentScore = (evt) => {
  if (evt.detail?.score != null) {
    currentScore.value = evt.detail.score
  }
}

// a run in the top 10 of the league of the player, a record of the game, a run taken out (App\Events\GameScoresChanged): the
// leaderboard again, a bit later (the players watching the game do not all ask at once). Polled only without the realtime
const refreshSoon = refetchSoon(refreshScores, { delay: 1000, jitter: 3000 })
const gameChannel = () => `games.${props.game.id}`
useChannel(gameChannel, {
  'scores.changed': (e) => {
    const samePeriod = !e.period_id || !periodStore.period || e.period_id === periodStore.period.id
    if (samePeriod && (!e.league_id || e.league_id === league.value?.id || e.world_best)) {
      refreshSoon()
    }
  },
}, { isPrivate: false, resync: refreshScores })
useChannel('site', { 'period.started': refetchSoon(refreshScores, { delay: 2000, jitter: 10000 }) }, { isPrivate: false })
usePolling(refreshScores, 1200000, { channel: gameChannel })

onMounted(() => {
  // window.evts.addEventListener('gameFinished', refreshScores)
  window.evts.addEventListener('score', updateCurrentScore)
})
onUnmounted(() => {
  // window.evts.removeEventListener('gameFinished', refreshScores)
  window.evts.removeEventListener('score', updateCurrentScore)
})

refreshScores()

const selectedTab = ref(props.initialTab)

const menus = [
  { id: 'gameRules', label: t('games.rules'), icon: '/gfx/iconGameRules.png' },
  { id: 'gameStars', label: t('games.steps'), icon: '/gfx/iconGameStars.png' },
  { id: 'gameRanking', label: t('common.ranking'), icon: '/gfx/iconGameRanking.png' },
  ...(achievementStore.enabled ? [{ id: 'achievements', label: t('common.achievements'), icon: '/gfx/iconAchievements.png' }] : []),
]
</script>

<template>
  <div :class="{ 'grid @md:grid-cols-2': isZoomed }">
    <GamesGameSideTabs v-if="!isZoomed" v-model="selectedTab" :tabs="menus">
      <template #after="{ tab }">
        <img  v-if="tab.id === 'gameStars' && league"
              :src="`/gfx/leagues/${league.level}s.svg`"
              :alt="league.name"
              class="w-6 h-auto" />
      </template>
    </GamesGameSideTabs>

    <div>
      <GamesGameSideHeading v-if="isZoomed" class="my-2 text-center">{{ $t('games.rules') }}</GamesGameSideHeading>

      <article id="gameRules" class="m-2" :class="selectedTab === 'gameRules' ? '' : notZoomedHiddenState">
        <p class="my-2">{{ game.description ?? $t('games.no_description') }}</p>
        <hr class="mx-auto my-2 w-[200px] border-t border-kado-blue-700" />
        <GamesGameControls :game="game" />
      </article>
    </div>

    <div>
      <GamesGameSideHeading v-if="isZoomed" class="my-2 flex justify-center">{{ $t('games.steps') }}
        <img  v-if="league"
              :src="`/gfx/leagues/${league.level}s.svg`"
              :alt="league.name"
              class="w-6 h-auto" />
      </GamesGameSideHeading>

      <article id="gameStars" class="m-2" :class="selectedTab === 'gameStars' ? '' : notZoomedHiddenState">
        <KadoTable borderless
                   plain-header
                   rows="white"
                   class="w-full">
          <thead>
            <tr>
              <th scope="col">{{ $t('games.period_record') }}</th>
              <th scope="col">{{ $t('games.my_record') }}</th>
              <th scope="col">{{ $t('games.world_record') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td v-for="(record, index) in records" :key="index">
                <Number :value="record" color="orange" :size="recordSize" />
              </td>
            </tr>
          </tbody>
        </KadoTable>

        <GamesGameSideHeading class="my-2 text-right">{{ $t('games.goals') }}</GamesGameSideHeading>
        <KadoTable borderless
                   plain-header
                   rows="none"
                   class="w-full">
          <thead>
            <tr>
              <th scope="col" class="w-7.5"></th>
              <th scope="col" class="text-left">{{ $t('games.steps') }}</th>
              <th scope="col" class="text-right">{{ $t('games.value') }}</th>
            </tr>
          </thead>
          <tbody>
            <!-- a palier reached during a run must not paint its row again (its SVG digits rasterized again by the GPU of the
                 browser, under the WebGL of the game: a micro-lag): the cells faded on layers of their own (a <tr> gets none),
                 with the blue and white of the rows (rows="none": on the <tr> they would not fade), the arrow on every row,
                 only shown on the next one -->
            <tr v-for="(pallier, index) in palliers"
                :key="index"
                :class="[index % 2 ? '*:bg-white' : '*:bg-kado-blue-100', { '*:opacity-35': nextPallierIndex < index }]">
              <td class="py-0 will-change-[opacity]">
                <img src="/gfx/iconOrangeArrow.gif"
                     :alt="nextPallierIndex === index ? $t('games.next_step') : ''"
                     :class="{ invisible: nextPallierIndex !== index }" />
              </td>
              <td class="py-0 text-left will-change-[opacity]">
                <!-- all at the same size: twice the one of the small pixel art icons (17px), which stay sharp; no padding: five steps hold in the panel -->
                <img :src="pallier.img"
                     :alt="pallier.alt"
                     :title="pallier.alt"
                     class="mr-1 size-8.5 object-contain align-middle"
                     :class="{ '[image-rendering:pixelated]': !pallier.isSmooth }" />
                <Number :value="pallier.score" color="orange" />
              </td>
              <td class="py-0 text-right will-change-[opacity]">
                <template v-if="pallier.points !== null">
                  <Number :value="pallier.points" color="green" />
                  <KadoPoints class="inline size-4.25" />
                </template>
              </td>
            </tr>
          </tbody>
        </KadoTable>
      </article>
    </div>

    <div>
      <GamesGameSideHeading v-if="isZoomed" class="my-2 text-center">{{ $t('common.ranking') }}</GamesGameSideHeading>

      <article id="gameRanking" class="m-2" :class="selectedTab === 'gameRanking' ? '' : notZoomedHiddenState">
        <!-- the loader covers the scores only (absolute: the panel is not positioned, it would cover the game), they stay under it while they refresh -->
        <div class="relative" :class="{ 'min-h-24': isLoading }">
          <Loader v-if="isLoading">{{ $t('games.loading_scores') }}</Loader>
          <GamesGameScoreTable :scores="scores" class="mx-auto" />
        </div>
        <p class="my-2 text-center font-bold">
          <RouterLink :to="{ name: 'games.ranking', params: { id: game.id }, query: { period: periodStore.period?.id, league: league?.id } }">
            {{ $t('games.game_ranking') }}
          </RouterLink>
        </p>
      </article>
    </div>

    <div v-if="achievementStore.enabled">
      <GamesGameSideHeading v-if="isZoomed" class="my-2 text-center">{{ $t('common.achievements') }}</GamesGameSideHeading>

      <article id="achievements" class="relative m-2 min-h-24" :class="selectedTab === 'achievements' ? '' : notZoomedHiddenState">
        <Loader v-if="achievementStore.isLoading">{{ $t('games.loading_achievements') }}</Loader>
        <template v-else>
          <GamesGameAchievements :game="game" />
        </template>
      </article>
    </div>
  </div>
</template>

