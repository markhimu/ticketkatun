<script setup lang="ts">
/** Always visible while an admin is acting as another user ("log in as"). */
const { user, stopImpersonating } = useAuth()
const { t } = useI18n()
const busy = ref(false)
async function stop() {
  busy.value = true
  try { await stopImpersonating() } finally { busy.value = false }
}
</script>

<template>
  <div v-if="user?.impersonator" class="relative z-[60] bg-marigold text-night">
    <div class="container-page flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-sm">
      <UiIcon name="eye" class="size-4" />
      <p class="font-semibold">{{ t('impersonation.banner', { name: user.name, admin: user.impersonator.name }) }}</p>
      <button type="button" class="ml-auto rounded-lg bg-night px-3 py-1 font-semibold text-white hover:bg-night-700 disabled:opacity-60" :disabled="busy" @click="stop">{{ t('impersonation.stop') }}</button>
    </div>
  </div>
</template>
