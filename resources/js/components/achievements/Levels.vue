<script setup>
// the icons of the levels of an achievement, grey until they are reached, and the skins they give; inside a
// v-lazy-container (the images)
defineProps({
  levels: { type: Array, required: true },
  // the number of the last one reached
  completed: { type: Number, default: 0 },
})
</script>

<template>
  <div class="flex flex-wrap">
    <div class="relative"
         v-for="level of levels"
         :key="level.id"
         :title="`${level.title}\n${level.description}`"
         :class="{'grayscale-90': completed < level.level }"
    >
      <img :data-src="`/gfx/achievements/bg${levels.length === 3 ? level.level - 1 : ''}.png`" class="size-10 justify-self-center"/>
      <img
        :data-src="level.icon"
        data-loading="/gfx/achievements/loading.png"
        data-error="/gfx/achievements/error.png"
        class="absolute top-[2.5px] left-[2.5px] grid size-[35px] rounded-sm"
      />
    </div>
    <div v-if="levels.some((level) => level.skin)" class="flex flex-col justify-center gap-0.5 px-2 text-sm leading-4">
      <AchievementsSkin v-for="level of levels" :key="level.id" :skin="level.skin" />
    </div>
  </div>
</template>
