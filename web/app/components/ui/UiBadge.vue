<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'gray' | 'green' | 'red' | 'orange' | 'blue' | 'brand' }>(), { tone: 'gray' })
</script>

<template>
  <span
    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap"
    :class="{
      'bg-surface text-ink': tone === 'gray',
      'bg-verify-50 text-verify': tone === 'green',
      'bg-bad-50 text-bad-700': tone === 'red',
      'bg-warn-50 text-warn': tone === 'orange',
      'bg-sky-100 text-sky-800': tone === 'blue',
      'bg-brand-100 text-brand-700': tone === 'brand',
    }"
  ><slot /></span>
</template>
