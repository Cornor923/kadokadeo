<script setup>
// the name of the player with a skin, in large as in the titles and in small as in the rankings; a long name is wrapped
defineProps({
  user: { type: Object, required: true },
})
</script>

<template>
  <div class="flex flex-1 flex-col items-center justify-center gap-1 px-3 py-4 text-center wrap-anywhere">
    <p class="max-w-full font-junegull text-3xl font-bold tracking-widest"><UserName :user="user" size="lg" preview /></p>
    <p class="max-w-full text-sm"><UserName :user="user" preview /></p>
  </div>
</template>
