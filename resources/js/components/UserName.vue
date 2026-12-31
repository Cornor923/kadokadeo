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
  // the preview of a skin (components/shop/SkinPreview.vue): shown to a player who turned the skins off too
  preview: { type: Boolean, default: false },
})

const SKINS = {
  'piou-frais': 'skin-piou-frais',
  'splash': 'skin-splash',
  'mandapomme': 'skin-mandapomme',
  'lave': 'skin-lave',
  'binary': 'skin-binary',
  'medusa': 'skin-medusa',
  'cosmocrash': 'skin-cosmocrash',
  'phagocytoz': 'skin-phagocytoz',
  'kslash': 'skin-kslash',
  'galaxie': 'skin-galaxie',
  'encre': 'skin-encre',
  'chouquette': 'skin-chouquette',
  'arc-en-ciel': 'skin-letters skin-arc-en-ciel',
  'tubulo': 'skin-letters skin-tubulo',
  'premium': 'skin-premium',
}

// what moves or runs around the letters, on an element around the name, out of its filter
const DECORS = {
  'cosmocrash': 'skin-cosmocrash-sparkles',
  'phagocytoz': 'skin-phagocytoz-cell',
  'kslash': 'skin-kslash-shuriken',
}

const authStore = useAuthStore()
// (a visitor sees them)
const skin = computed(() => (props.preview || (authStore.user?.preferences?.show_skins ?? true) ? SKINS[props.user?.skin] : undefined))
const treatment = computed(() => (props.size === 'lg' ? 'skin-lg' : props.dark ? 'skin-sm-dark' : 'skin-sm'))
// (the ink runs in large only)
const decor = computed(() => (props.user.skin === 'encre' ? props.size === 'lg' && 'skin-encre-drip' : DECORS[props.user.skin]))
// (an accent or an emoji stays whole)
const split = (text) => (Intl.Segmenter ? Array.from(new Intl.Segmenter().segment(text), ({ segment }) => segment) : [...text])
const name = computed(() => props.user.display_name ?? '')
// binary: one box by letter
const letters = computed(() => (props.user.skin === 'binary' ? split(name.value) : null))
// the skins whose letters move one by one (skin-letters): the words and the spaces between them, in turn, with the rank of
// the first letter of each
const words = computed(() => {
  if (!['arc-en-ciel', 'tubulo'].includes(props.user.skin)) return null
  let rank = 0
  return name.value.split(/(\s+)/).map((text, i) => {
    const word = { text, start: rank, letters: i % 2 ? null : split(text) }
    rank += split(text).length
    return word
  })
})
</script>

<template>
  <span v-if="skin" :class="decor"><span class="skin-text in-[a:hover]:underline" :class="[skin, treatment]"><template v-if="letters"><span v-for="(letter, i) in letters" :key="i">{{ letter }}</span></template><template v-else-if="words"><template v-for="(word, i) in words" :key="i"><span v-if="word.letters"><span v-for="(letter, j) in word.letters" :key="j" :style="{ '--i': word.start + j }">{{ letter }}</span></span><template v-else>{{ word.text }}</template></template></template><template v-else>{{ user.display_name }}</template></span><span v-if="user.skin === 'cosmocrash' || user.skin === 'kslash'" aria-hidden="true"><span v-if="user.skin === 'kslash'"></span></span></span>
  <template v-else>{{ user?.display_name }}</template>
</template>
