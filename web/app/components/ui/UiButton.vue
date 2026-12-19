<script setup lang="ts">
interface Props {
  variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'dark' | 'light'
  size?: 'sm' | 'md' | 'lg'
  type?: 'button' | 'submit'
  loading?: boolean
  disabled?: boolean
  to?: string
  href?: string
  block?: boolean
}
const props = withDefaults(defineProps<Props>(), { variant: 'primary', size: 'md', type: 'button', loading: false, disabled: false, to: undefined, href: undefined, block: false })
const cls = computed(() => [
  'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-xl font-semibold transition-[background-color,box-shadow,transform] active:translate-y-px disabled:cursor-not-allowed disabled:opacity-60',
  props.block ? 'w-full' : '',
  { sm: 'px-3 py-1.5 text-sm', md: 'px-4 py-2.5 text-[15px]', lg: 'px-6 py-3.5 text-base' }[props.size],
  {
    primary: 'bg-brand-600 text-white shadow-[0_6px_16px_-8px_rgb(20_20_20/0.45)] hover:bg-brand-700',
    secondary: 'border border-line bg-white text-ink hover:border-night/30',
    ghost: 'text-night hover:bg-night/5',
    danger: 'bg-bad text-white hover:bg-bad-700',
    dark: 'bg-night text-white hover:bg-night-700',
    light: 'bg-white/10 text-white ring-1 ring-white/25 hover:bg-white/20',
  }[props.variant],
])
</script>

<template>
  <NuxtLink v-if="to" :to="to" :class="cls"><slot /></NuxtLink>
  <a v-else-if="href" :href="href" :class="cls"><slot /></a>
  <button v-else :type="type" :class="cls" :disabled="disabled || loading" :aria-busy="loading || undefined">
    <UiSpinner v-if="loading" class="size-4" />
    <slot />
  </button>
</template>
