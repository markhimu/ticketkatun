<script setup lang="ts">
/** Cloudflare Turnstile. Renders nothing when no site key is configured (local dev). */
const model = defineModel<string | null>({ default: null })
const config = useRuntimeConfig()
const el = ref<HTMLElement | null>(null)
const siteKey = config.public.turnstileSiteKey
onMounted(() => {
  if (!siteKey || !el.value) return
  const render = () => (window as any).turnstile.render(el.value, { sitekey: siteKey, callback: (tok: string) => { model.value = tok }, 'expired-callback': () => { model.value = null } })
  if ((window as any).turnstile) return render()
  const s = document.createElement('script')
  s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
  s.async = true
  s.onload = render
  document.head.appendChild(s)
})
</script>

<template>
  <div v-if="siteKey" ref="el" class="min-h-[65px]" />
</template>
