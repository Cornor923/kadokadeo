<script setup>
// an achievement of the site on the profile of a player: its levels, and how far he is from the next one (no page of a game
// shows it)
const props = defineProps({
  achievement: { type: Object, required: true },
  // none for a player who has nothing yet
  progress: { type: Object, default: null },
})

const value = computed(() => props.progress?.current_value ?? 0)
const completed = computed(() => props.progress?.completed_level ?? 0)
const nextLevel = computed(() => props.achievement.levels.find((level) => level.level > completed.value))
const percent = computed(() => (nextLevel.value ? Math.min(100, (value.value / nextLevel.value.target) * 100) : 100))
</script>

<template>
  <div>
    <AchievementsLevels :levels="achievement.levels" :completed="completed" />
    <div class="text-sm">{{ (nextLevel ?? achievement.levels.at(-1))?.description }}</div>
    <div class="flex items-center gap-2">
      <div class="h-1 flex-1 bg-kado-slate-200">
        <div class="h-1 bg-kado-green-500" :style="{ width: `${percent}%` }"></div>
      </div>
      <span class="text-sm font-bold">{{ nextLevel ? `${formatScore(value)} / ${formatScore(nextLevel.target)}` : formatScore(value) }}</span>
    </div>
  </div>
</template>
