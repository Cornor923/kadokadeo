<script setup>
// the inside of the box of a game (frame, favorite, image, star of the player, name): the parent gives the outer
// element (a link on /games, a button in the choice of the clan attack) and its size, at the ratio 113/71
import PromotionPlay from '@svg/promotionPlay.svg'

defineProps({
  game: { type: Object, required: true },
  // the player is in the promotion slots of their league on this game
  promotion: { type: Boolean, default: false },
  // the box of /games: 226 x 142 px from sm (the size of gameBox.png, its parent too), the name larger from md
  fixed: { type: Boolean, default: false },
  // the name is a heading (/games); not in a button, where a heading is not allowed
  heading: { type: Boolean, default: false },
})

// the star of the player on the game in the current period (user_star: 0 green, 1 orange, 2 red)
const STAR_IMAGES = ['/gfx/starGreenMedium.gif', '/gfx/starOrangeMedium.gif', '/gfx/starRedMedium.gif']
</script>

<template>
  <div
    class="relative z-[2] w-full h-full bg-[url('/gfx/gameBox.png')] bg-no-repeat bg-[length:100%_100%]"
    :class="{ 'sm:bg-auto': fixed }"
  ></div>
  <PromotionPlay
    v-if="promotion"
    class="absolute z-[3] left-[5.4%] top-[5.8%] w-[6.19%] h-[10.56%]"
    :class="{ 'sm:left-3 sm:top-2 sm:w-[14px] sm:h-[15px]': fixed }"
    :aria-label="$t('common.promotion_qualified')"
  />
  <img
    v-if="game.is_favorite"
    src="/gfx/iconGameLiked.gif"
    :alt="$t('games.favorite_alt')"
    class="absolute z-[3] left-[3.54%] top-[39.4%] w-[7.96%] h-auto"
    :class="{ 'sm:left-2 sm:top-14 sm:w-[18px]': fixed }"
  />
  <div class="absolute left-[15.93%] top-[5.63%] w-[78.4%]" :class="{ 'sm:left-9 sm:top-2 sm:w-[178px]': fixed }">
    <img class="w-full h-auto" :src="game.image_path" :alt="game.name" />
  </div>
  <div class="size-8 absolute z-[2] left-[3%] bottom-[14%] w-[14%] h-[14%]">
    <img
      v-if="STAR_IMAGES[game.user_star]"
      :src="STAR_IMAGES[game.user_star]"
      :alt="$t('games.star_alt', { star: game.user_star })"
      class="w-full"
    />
  </div>
  <component
    :is="heading ? 'h3' : 'span'"
    class="absolute top-[78.87%] left-[55%] z-10 w-[77.88%] -translate-x-1/2 text-center text-base font-normal text-kado-blue-800 text-nowrap"
    :class="{ 'md:text-xl sm:top-28 sm:w-44': fixed }"
  >
    {{ game.name }}
  </component>
</template>
