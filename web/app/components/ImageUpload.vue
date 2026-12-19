<script setup lang="ts">
/**
 * Pick an image → compressed to WebP in the browser (max 5 MB input) → uploaded to `endpoint`.
 * Emits the server's JSON answer. Preview shows the compressed result and its size.
 */
const props = withDefaults(defineProps<{ endpoint: string; label: string; current?: string | null; maxSize?: number; round?: boolean; extra?: Record<string, string> }>(), { current: null, maxSize: 1600, round: false, extra: () => ({}) })
const emit = defineEmits<{ uploaded: [res: any] }>()
const { t } = useI18n()
const { withConfirm } = usePasswordConfirm()
const preview = ref<string | null>(null)
const info = ref('')
const err = ref('')
const busy = ref(false)
const input = ref<HTMLInputElement | null>(null)
const id = useId()

async function pick(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (!file) return
  err.value = ''
  info.value = ''
  busy.value = true
  try {
    const { blob, width, height } = await compressToWebp(file, props.maxSize)
    if (preview.value) URL.revokeObjectURL(preview.value)
    preview.value = URL.createObjectURL(blob)
    info.value = t('upload.compressed', { from: kb(file.size), to: kb(blob.size), w: width, h: height })
    const res = await withConfirm(() => apiUpload(props.endpoint, blob, file.name.replace(/\.[^.]+$/, '') + '.webp', props.extra))
    emit('uploaded', res)
  } catch (e) {
    err.value = e instanceof ImageError ? t('upload.' + e.code) : errorMessage(e, t)
  } finally {
    busy.value = false
    if (input.value) input.value.value = ''
  }
}
const kb = (n: number) => (n > 1024 * 1024 ? (n / 1024 / 1024).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB')
onBeforeUnmount(() => { if (preview.value) URL.revokeObjectURL(preview.value) })
</script>

<template>
  <div>
    <p class="field-label">{{ label }}</p>
    <div class="flex items-center gap-4">
      <div class="grid size-20 shrink-0 place-items-center overflow-hidden bg-paper ring-1 ring-line" :class="round ? 'rounded-full' : 'rounded-xl'">
        <img v-if="preview || current" :src="preview || current!" alt="" class="h-full w-full object-contain" />
        <UiIcon v-else name="image" class="size-7 text-muted" />
      </div>
      <div class="min-w-0">
        <label :for="id" class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-line bg-white px-4 py-2 text-sm font-semibold hover:border-night/30" :class="busy && 'pointer-events-none opacity-60'">
          <UiSpinner v-if="busy" class="size-4" /><UiIcon v-else name="upload" class="size-4" />{{ t('upload.choose') }}
        </label>
        <input :id="id" ref="input" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pick" />
        <p class="mt-1.5 text-xs text-muted">{{ info || t('upload.rules') }}</p>
        <p v-if="err" class="mt-1 text-sm text-bad">{{ err }}</p>
      </div>
    </div>
  </div>
</template>
