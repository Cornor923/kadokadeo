<script setup>
import { t } from '@/i18n'

const { isLoading, fetchGames } = useGames()
const route = useRoute()
const games = ref([])
const categories = ref([])
// games where the player is in the promotion slots of their league
const promotionGameIds = ref([])
// the categories are rows of the database, named in French by the seeder: Action, Réflexion
function categoryLabel(name) {
  const key = name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
  const labels = { action: t('games.category_action'), reflexion: t('games.category_reflexion') }
  return labels[key] ?? name
}

fetchGames().then((data) => {
  games.value = data.data
  categories.value = data.categories
  promotionGameIds.value = data.promotion_game_ids ?? []
})

const gamesFiltered = computed(() => {
  if (route.query.category) {
    return games.value.filter(
      (game) =>
        game.category_id === categories.value.find((c) => c.name === route.query.category)?.id,
    )
  }
  const favs = games.value.filter((game) => game.is_favorite)
  if (favs.length > 0) {
    return favs
  }
  return games.value
})
</script>

<template>
  <NavTabs
    :items="[
      {
        label: $t('games.selection'), value: 'favs', route: {name: 'games.index'} },
      ...categories.map((cat) => ({
        label: categoryLabel(cat.name),
        value: cat.name,
        route: { name: 'games.index', query: { category: cat.name } },
      })),
    ]"
    :selected-index="route.query.category ? categories.findIndex((c) => c.name === route.query.category) + 1 : 0"
  />

  <div>
    <GamesDailyGameBlock class="px-2" />

    <div class="relative min-h-48 grid grid-cols-2 sm:grid-cols-3 justify-around px-2 gap-4">
      <Loader v-if="isLoading">{{ $t('games.loading_games') }}</Loader>
      <template v-else>
        <RouterLink
          v-for="game in gamesFiltered"
          :key="`game-${game.id}`"
          class="relative w-full aspect-[113/71] sm:w-[226px] sm:h-[142px] sm:aspect-auto"
          :to="{ name: 'games.show', params: { id: game.id } }"
          :title="$t('games.play', { game: game.name })"
        >
          <GamesGameBox
            :game="game"
            :promotion="promotionGameIds.includes(game.id)"
            fixed
            heading
          />
        </RouterLink>
      </template>
    </div>
  </div>
</template>
