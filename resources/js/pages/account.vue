<template>
  <!-- the preferences of the player; what he buys is on the page "Kado" (kado.vue) -->
  <div class="relative px-2 space-y-4">
    <KadoPageTitle>{{ $t('titles.preferences') }}</KadoPageTitle>
    <AccountPreferences />
  </div>
</template>
