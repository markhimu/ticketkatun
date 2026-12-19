<script setup lang="ts">
/**
 * Brand logo from the official logo pack (public/brand). `dark` picks the reverse version (white
 * "ticket", red "katun") for dark backgrounds. An admin-uploaded logo (Admin → Settings) wins.
 */
const props = withDefaults(defineProps<{ dark?: boolean; size?: 'sm' | 'md' }>(), { dark: false, size: 'md' })
const settings = await useSiteSettings()
// The wordmark is 631 × 88 (≈ 7.2 : 1). Pack minimum on screen: 70 px wide.
const h = computed(() => (props.size === 'sm' ? 'h-5 sm:h-6' : 'h-6 sm:h-7'))
</script>

<template>
  <img v-if="settings.logo" :src="settings.logo" :alt="settings.brand_name" :class="[h, 'w-auto']" height="28" />
  <img v-else :src="dark ? '/brand/logo-reverse.svg' : '/brand/logo.svg'" :alt="settings.brand_name" :class="[h, 'w-auto shrink-0']" width="201" height="28" />
</template>
