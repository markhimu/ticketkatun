<script setup lang="ts">
/** Pages with a full-bleed photo hero set `definePageMeta({ heroOverlay: true })`. */
const route = useRoute()
const overlay = computed(() => !!route.meta.heroOverlay)
</script>

<template>
  <div class="flex min-h-screen flex-col">
    <ImpersonationBanner />
    <SiteHeader :overlay="overlay" />
    <main id="main" class="flex-1">
      <slot />
    </main>
    <SiteFooter />
  </div>
</template>
