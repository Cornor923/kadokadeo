<script setup>
import KadoPoints from '@svg/k.svg'

import { t } from '@/i18n'

// the themes of the site, bought with Kado points (App\Http\Controllers\Api\ThemeController)
const authStore = useAuthStore()
const { fetchThemes, buyTheme, chooseTheme, isLoading, error } = useAccount()

const themes = ref([])
const notice = ref(null)
// the look of each theme: its pattern and its title bar
const previews = {
  base: { pattern: '/gfx/bgBodyPattern.jpg', title: '/gfx/bgTitleBlue.svg', panel: 'bg-kado-blue-200' },
  karbon: { pattern: '/gfx/themes/karbon/patternBG.jpg', title: '/gfx/themes/karbon/greyh2_bg.jpg', panel: 'bg-kado-slate-50' },
}

const load = () => fetchThemes().then((data) => {
  themes.value = data
}).catch(() => {}) // (shown by error)
load()

const refresh = (message) => {
  notice.value = message
  authStore.fetchUser()
  load()
}
const buy = (theme) => {
  if (confirm(t('shop.confirm_buy', { theme: theme.name, price: formatScore(theme.price) }))) {
    notice.value = null
    buyTheme(theme.key).then(() => refresh(t('shop.theme_bought', { theme: theme.name })))
  }
}
const use = (theme) => {
  notice.value = null
  chooseTheme(theme.key).then(() => refresh(t('shop.theme_used', { theme: theme.name })))
}
</script>

<template>
  <div class="space-y-4">
    <p>
      {{ $t('shop.theme_intro', { site: $t('common.site_name') }) }}
    </p>

    <MessageError v-if="error">{{ error }}</MessageError>
    <MessageSuccess v-else-if="notice">{{ notice }}</MessageSuccess>
    <Loader v-if="isLoading && !themes.length" />

    <div class="grid gap-4 sm:grid-cols-2">
      <div
        v-for="theme in themes"
        :key="theme.key"
        class="border-2 bg-white"
        :class="theme.active ? 'border-kado-orange-500' : 'border-kado-teal-500'"
      >
        <!-- the preview: the pattern of the background, around a panel with the title bar of the theme -->
        <div class="p-3" :style="{ background: `url(${previews[theme.key]?.pattern}) repeat` }">
          <div class="h-20 border-2 border-white" :class="previews[theme.key]?.panel">
            <div class="h-[35px] pl-10 pt-1 text-lg font-bold" :style="{ background: `url(${previews[theme.key]?.title}) no-repeat` }">
              {{ theme.name }}
            </div>
          </div>
        </div>
        <div class="flex items-center justify-between gap-2 p-2">
          <div class="text-sm">
            <template v-if="theme.price === 0">{{ $t('shop.free') }}</template>
            <template v-else-if="theme.owned">{{ $t('shop.bought') }}</template>
            <template v-else>
              <strong>{{ formatScore(theme.price) }}</strong>
              <KadoPoints role="img" :aria-label="$t('shop.points_alt')" class="ml-1 inline size-4" />
            </template>
          </div>
          <span v-if="theme.active" class="font-bold text-kado-orange-500">{{ $t('shop.current_theme') }}</span>
          <FormButton v-else-if="theme.owned" size="lg" @click="use(theme)">{{ $t('shop.use') }}</FormButton>
          <FormButton v-else
                      size="lg"
                      variant="pink"
                      :disabled="(authStore.user?.kado_points ?? 0) < theme.price"
                      :title="(authStore.user?.kado_points ?? 0) < theme.price ? $t('shop.not_enough_points') : ''"
                      @click="buy(theme)">{{ $t('shop.buy') }}</FormButton>
        </div>
      </div>
    </div>
  </div>
</template>
