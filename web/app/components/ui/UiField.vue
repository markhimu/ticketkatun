<script setup lang="ts">
/** Label + control + hint + error, with aria wiring. The control goes in the default slot and receives `id` and `describedby`. */
const props = defineProps<{ label: string; hint?: string; error?: string | string[] | null; optional?: boolean }>()
const id = useId()
const err = computed(() => (Array.isArray(props.error) ? props.error[0] : props.error) || '')
const describedby = computed(() => [props.hint ? id + '-hint' : '', err.value ? id + '-err' : ''].filter(Boolean).join(' ') || undefined)
</script>

<template>
  <div>
    <label :for="id" class="field-label">{{ label }} <span v-if="optional" class="font-normal text-muted">({{ $t('common.optional') }})</span></label>
    <slot :id="id" :describedby="describedby" :invalid="!!err" />
    <p v-if="hint" :id="id + '-hint'" class="mt-1 text-xs text-muted">{{ hint }}</p>
    <p v-if="err" :id="id + '-err'" class="mt-1 text-sm text-bad">{{ err }}</p>
  </div>
</template>
