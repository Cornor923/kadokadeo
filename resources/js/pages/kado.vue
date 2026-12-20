<script setup>
import KadoPoints from '@svg/k.svg'

import { t } from '@/i18n'

// "Kado", the shop of the site: what a player buys with Kado points and chooses among what he owns, the theme of the site
// (components/shop/Themes.vue) and the skin of his name (components/shop/Skins.vue)
const route = useRoute()
const authStore = useAuthStore()
// (App\Settings\SkinSettings::$enabled)
const skinsEnabled = window.Kado.skins_enabled
const tabs = [
  { label: t('shop.themes'), value: 'themes', route: { name: 'kado' } },
  ...(skinsEnabled ? [{ label: t('shop.skins_title'), value: 'skins', route: { name: 'kado.skins' } }] : []),
]
// (the themes for a link to the skins once they are turned off)
const selectedTab = computed(() => Math.max(0, tabs.findIndex((tab) => tab.value === route.meta.tab)))
</script>

<template>
  <NavTabs :items="tabs" :selected-index="selectedTab" />

  <div class="relative px-2 space-y-4">
    <KadoPageTitle>{{ $t('titles.kado') }}</KadoPageTitle>

    <p>
      {{ $t('shop.your_points') }}
      <strong>{{ formatScore(authStore.user?.kado_points ?? 0) }}</strong>
      <KadoPoints role="img" :aria-label="$t('shop.points_alt')" class="ml-1 inline size-5" />
    </p>

    <template v-if="tabs[selectedTab].value === 'skins'">
      <KadoSectionTitle>{{ $t('shop.skins_title') }}</KadoSectionTitle>
      <ShopSkins />
    </template>
    <template v-else>
      <KadoSectionTitle>{{ $t('shop.theme_title') }}</KadoSectionTitle>
      <ShopThemes />
    </template>
  </div>
</template>
