<script setup>
// the skin given by a level of an achievement (App\Http\Resources\AchievementLevelResource), its name drawn with its own
// style; nothing for a level without skin, or while the skins are off
defineProps({
  // its key
  skin: { type: String, default: null },
})

const enabled = window.Kado.skins_enabled
</script>

<template>
  <span v-if="enabled && skin" class="font-bold" :title="$t('achievement_banner.skin', { skin: $t(`skin.${skin}`) })"><UserName :user="{ display_name: $t(`skin.${skin}`), skin }" /></span>
</template>
