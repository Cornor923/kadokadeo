<script setup>
// the name of a player, with the skin he wears (config kado.skins): every page shows the names through it, in a link or
// in a sentence (<i18n-t>), never display_name; plain text only where there is no markup (title, confirm(), <option>).
// In plain text too when the player who looks turned the skins off (App\Enums\UserPreference::SHOW_SKINS). Its styles:
// @utility skin-* of app.css
const props = defineProps({
  // { display_name, skin }, as the API gives a player (App\Http\Resources\UserLightResource); null: nothing is shown
  user: { type: Object, default: null },
  // lg: the titles (an outline and a glow around the letters)
  size: { type: String, default: 'sm', validator: (value) => ['sm', 'lg'].includes(value) },
  // in small on a dark background
  dark: { type: Boolean, default: false },
  // the preview of a skin (components/account/SkinPreview.vue): shown to a player who turned the skins off too
  preview: { type: Boolean, default: false },
})

const SKINS = {
  'piou-frais': 'skin-piou-frais',
  'splash': 'skin-splash',
  'mandapomme': 'skin-mandapomme',
  'lave': 'skin-lave',
  'medusa': 'skin-medusa',
  'galaxie': 'skin-galaxie',
  'encre': 'skin-encre',
  'chouquette': 'skin-chouquette',
  'arc-en-ciel': 'skin-arc-en-ciel',
  'tubulo': 'skin-tubulo',
  'premium': 'skin-premium',
}

const authStore = useAuthStore()
// (a visitor sees them)
const skin = computed(() => (props.preview || (authStore.user?.preferences?.show_skins ?? true) ? SKINS[props.user?.skin] : undefined))
const treatment = computed(() => (props.size === 'lg' ? 'skin-lg' : props.dark ? 'skin-sm-dark' : 'skin-sm'))
const drips = computed(() => props.user.skin === 'encre' && props.size === 'lg')
</script>

<template>
  <span v-if="skin" :class="{ 'skin-encre-drip': drips }"><span class="skin-text in-[a:hover]:underline" :class="[skin, treatment]">{{ user.display_name }}</span></span>
  <template v-else>{{ user?.display_name }}</template>
</template>
