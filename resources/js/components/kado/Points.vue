<script setup>
// an image, not the SVG in the page: its gradients are found by id, those of the first K of the page for all of them, and
// they draw nothing when that one is in a hidden tab
import icon from '@svg/k.svg?url'
</script>

<template>
  <img :src="icon" alt="" />
</template>
