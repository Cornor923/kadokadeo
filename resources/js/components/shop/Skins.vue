<script setup>
import KadoPoints from '@svg/k.svg'

import { t } from '@/i18n'

// the skins of the name of the player (App\Http\Controllers\Api\SkinController): the ones he owns, the ones for sale and
// the ones a level of an achievement gives
const authStore = useAuthStore()
const { fetchSkins, isLoading, error: loadError } = useAccount()
const { buySkin, chooseSkin, error: actionError } = useAccount()
const error = computed(() => actionError.value ?? loadError.value)

const skins = ref(null)
const notice = ref(null)
// a purchase or a choice being sent, until the skins are read again: one at a time
const busy = ref(false)
const messages = ref(null)

const balance = computed(() => authStore.user?.kado_points ?? 0)
const wearsNone = computed(() => skins.value?.every((skin) => !skin.active))
const hidesSkins = computed(() => authStore.user?.preferences?.show_skins === false)
// (an admin may leave a level without a title)
const levelName = (level) => [level.game, level.title ?? t('achievement_banner.level', { level: level.level })].filter(Boolean).join(' · ')
const nameOf = (skin) => t(`skin.${skin.key}`)
// the name of the player with a skin
const nameWith = (skin) => ({ display_name: authStore.user?.display_name, skin })

const load = () => fetchSkins().then((data) => {
  skins.value = data
}).catch(() => {}) // (shown by error)
load()

// key: the skin the player wears after (null: none)
const send = async(request, key, message) => {
  if (busy.value) {
    return
  }
  busy.value = true
  notice.value = null
  try {
    await request()
    authStore.user.skin = key // (the menu, at once)
    notice.value = message
  } catch {
    // (shown by error) the buttons may be at the bottom of a phone
    nextTick(() => messages.value?.scrollIntoView?.({ block: 'center' }))
  }
  // a refused purchase too: the price or the balance were not the ones shown
  await Promise.all([load(), authStore.fetchUser().catch(() => {})])
  busy.value = false
}
const buy = (skin) => {
  if (!busy.value && confirm(t('shop.confirm_buy_skin', { skin: nameOf(skin), price: formatScore(skin.price) }))) {
    send(() => buySkin(skin.key, skin.price), skin.key, t('shop.skin_bought', { skin: nameOf(skin) }))
  }
}
const use = (skin) => send(() => chooseSkin(skin.key), skin.key, t('shop.skin_used', { skin: nameOf(skin) }))
const takeOff = () => send(() => chooseSkin(null), null, t('shop.skin_taken_off'))
</script>

<template>
  <div class="space-y-4">
    <p>{{ $t('shop.skins_intro') }}</p>
    <KadoNotice v-if="hidesSkins" variant="warning" as="p">
      <i18n-t keypath="shop.skins_hidden">
        <template #link><RouterLink :to="{ name: 'account' }">{{ $t('shop.skins_hidden_link') }}</RouterLink></template>
      </i18n-t>
    </KadoNotice>

    <div ref="messages" role="status">
      <MessageError v-if="error">{{ error }}</MessageError>
      <MessageSuccess v-else-if="notice">{{ notice }}</MessageSuccess>
    </div>
    <Loader v-if="isLoading && !skins" />

    <ul v-if="skins" class="grid gap-4 sm:grid-cols-2">
      <li class="flex min-w-0 flex-col border-2 bg-white" :class="wearsNone ? 'border-kado-orange-500' : 'border-kado-teal-500'">
        <ShopSkinPreview :user="nameWith(null)" />
        <div class="flex min-h-12 items-center justify-between gap-2 bg-kado-blue-100 p-2">
          <h3 class="text-base font-bold">{{ $t('shop.no_skin') }}</h3>
          <span v-if="wearsNone" class="font-bold text-kado-orange-700">{{ $t('shop.no_skin_worn') }}</span>
          <FormButton v-else
                      size="lg"
                      :disabled="busy"
                      @click="takeOff">{{ $t('shop.take_off_skin') }}</FormButton>
        </div>
      </li>

      <li v-for="skin in skins"
          :key="skin.key"
          class="flex min-w-0 flex-col border-2 bg-white"
          :class="skin.active ? 'border-kado-orange-500' : 'border-kado-teal-500'">
        <ShopSkinPreview :user="nameWith(skin.key)" />
        <div class="space-y-2 bg-kado-blue-100 p-2">
          <div class="flex min-h-8 items-center justify-between gap-2">
            <div>
              <h3 class="text-base font-bold">{{ nameOf(skin) }}</h3>
              <div class="text-sm">
                <template v-if="skin.owned">{{ $t('shop.skin_owned') }}</template>
                <template v-else-if="skin.price !== null">
                  <strong>{{ formatScore(skin.price) }}</strong>
                  <KadoPoints role="img" :aria-label="$t('shop.points_alt')" class="ml-1 inline size-4" />
                </template>
                <template v-else><span aria-hidden="true">🔒 </span>{{ $t('shop.skin_locked') }}</template>
              </div>
            </div>
            <span v-if="skin.active" class="font-bold text-kado-orange-700">{{ $t('shop.skin_worn') }}</span>
            <FormButton v-else-if="skin.owned"
                        size="lg"
                        :disabled="busy"
                        :aria-label="$t('shop.use_skin', { skin: nameOf(skin) })"
                        @click="use(skin)">{{ $t('shop.use') }}</FormButton>
            <FormButton v-else-if="skin.price !== null"
                        size="lg"
                        variant="pink"
                        :disabled="busy || balance < skin.price"
                        :title="balance < skin.price ? $t('shop.not_enough_points') : ''"
                        :aria-label="$t('shop.buy_skin', { skin: nameOf(skin) })"
                        @click="buy(skin)">{{ $t('shop.buy') }}</FormButton>
          </div>
          <div v-if="skin.levels.length" class="text-xs">
            <p>{{ skin.price === null ? $t('shop.skin_levels', skin.levels.length) : $t('shop.skin_levels_too', skin.levels.length) }}</p>
            <ul class="mt-1 space-y-1">
              <li v-for="(level, index) in skin.levels" :key="index" class="border-l-2 border-kado-teal-500 pl-2">
                <strong>{{ levelName(level) }}</strong>
                <div>{{ level.description }}</div>
              </li>
            </ul>
          </div>
        </div>
      </li>
    </ul>
  </div>
</template>
