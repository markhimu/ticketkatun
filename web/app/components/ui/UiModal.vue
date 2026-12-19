<script setup lang="ts">
const props = defineProps<{ open: boolean; title: string }>()
const emit = defineEmits<{ close: [] }>()
const panel = ref<HTMLElement | null>(null)
let lastFocus: HTMLElement | null = null

function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') emit('close')
  if (e.key === 'Tab' && panel.value) {
    const f = panel.value.querySelectorAll<HTMLElement>('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')
    if (!f.length) return
    const first = f[0]!, last = f[f.length - 1]!
    if (e.shiftKey && document.activeElement === first) { last.focus(); e.preventDefault() }
    else if (!e.shiftKey && document.activeElement === last) { first.focus(); e.preventDefault() }
  }
}
watch(() => props.open, async (o) => {
  if (o) {
    lastFocus = document.activeElement as HTMLElement
    await nextTick()
    panel.value?.querySelector<HTMLElement>('input, button, select, textarea')?.focus()
  } else {
    lastFocus?.focus()
  }
})
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-0 sm:items-center sm:p-4" @keydown="onKey" @click.self="emit('close')">
      <div ref="panel" role="dialog" aria-modal="true" :aria-label="title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:max-w-lg sm:rounded-2xl">
        <div class="mb-4 flex items-start justify-between gap-4">
          <h2 class="text-lg font-semibold">{{ title }}</h2>
          <button type="button" class="rounded p-1 text-muted hover:bg-surface" :aria-label="$t('common.close')" @click="emit('close')"><UiIcon name="x" class="size-5" /></button>
        </div>
        <slot />
      </div>
    </div>
  </Teleport>
</template>
