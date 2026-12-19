<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'info' | 'success' | 'warning' | 'error' }>(), { tone: 'info' })
</script>

<template>
  <div
    :role="tone === 'error' ? 'alert' : 'status'"
    class="rounded-xl border px-4 py-3 text-[15px]"
    :class="{
      'border-sky-200 bg-sky-50 text-sky-900': tone === 'info',
      'border-verify/30 bg-verify-50 text-verify': tone === 'success',
      'border-warn/30 bg-warn-50 text-warn': tone === 'warning',
      'border-bad/30 bg-bad-50 text-bad-700': tone === 'error',
    }"
  >
    <slot />
  </div>
</template>
