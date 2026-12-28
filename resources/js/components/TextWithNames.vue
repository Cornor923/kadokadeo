<script setup>
// a text made out of a template (a notification, a toast) whose names of players keep their skin: a string, or the parts
// made by textWithName (composables/helpers.js), texts and players
defineProps({
  text: { type: [String, Array], required: true },
})
</script>

<template>
  <template v-if="typeof text === 'string'">{{ text }}</template>
  <template v-for="(part, index) in text" v-else :key="index">
    <template v-if="typeof part === 'string'">{{ part }}</template>
    <UserName v-else :user="part" />
  </template>
</template>
