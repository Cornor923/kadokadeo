<script setup>
// the boxes of the games, to choose one
defineProps({
  title: { type: String, default: null },
})
const emit = defineEmits(['select'])

const { isLoading, fetchGames } = useGames()
const games = ref([])
// the favorite games of the player first (each part in the order of the list of the games)
fetchGames().then((data) => {
  const playable = data.data.filter((game) => !game.is_arkadeo)
  games.value = [...playable.filter((game) => game.is_favorite), ...playable.filter((game) => !game.is_favorite)]
})
</script>

<template>
  <div class="relative min-h-48 grid grid-cols-2 sm:grid-cols-3 gap-4">
    <Loader v-if="isLoading">{{ $t('clan_game_picker.loading') }}</Loader>
    <button
      v-for="game in games"
      :key="game.id"
      type="button"
      class="relative w-full aspect-[113/71] cursor-pointer border-0 bg-transparent p-0"
      :title="title ? `${title} ${game.name}` : game.name"
      @click="emit('select', game)"
    >
      <GamesGameBox :game="game" />
    </button>
  </div>
</template>
