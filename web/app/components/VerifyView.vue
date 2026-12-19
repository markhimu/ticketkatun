<script setup lang="ts">
import type { VerifyData } from '~/types/api'
/** Public verify page (§11). SSR, noindex, no-store; every invalid token is the same generic 404. */
const props = defineProps<{ token: string; kind: 't' | 'v' }>()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const event = useRequestEvent()
// SSR: pass the visitor's IP on so per-IP rate limits apply to them, not to the Nuxt server.
const fwd = useRequestHeaders(['x-forwarded-for', 'cf-connecting-ip'])
const { data, error } = await useAsyncData<{ data: VerifyData }>('verify-' + props.kind + props.token.slice(0, 24),
  () => api('/public/verify' + (props.kind === 'v' ? '-v/' : '/') + encodeURIComponent(props.token), { headers: fwd }))
if (error.value && import.meta.server && event) setResponseStatus(event, 404)
useHead({ title: t('verify.title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }, { name: 'referrer', content: 'no-referrer' }] })
const v = computed(() => data.value?.data)
const look = computed(() => ({
  active: { cls: 'bg-verify text-white', icon: 'check', title: t('verify.active'), text: t('verify.active_text') },
  used: { cls: 'bg-bad text-white', icon: 'x', title: t('verify.used'), text: t('verify.used_text', { when: formatEventDate(v.value?.used_at, locale.value), gate: v.value?.used_gate || '—' }) },
  inactive: { cls: 'bg-warn text-white', icon: 'alert', title: t('verify.inactive'), text: t('verify.inactive_text') },
  void: { cls: 'bg-ink text-white', icon: 'x', title: t('verify.void'), text: t('verify.void_text') },
  suspended: { cls: 'bg-bad text-white', icon: 'ban', title: t('verify.suspended'), text: t('verify.suspended_text') },
}[v.value?.status || 'void']))
</script>

<template>
  <div class="container-page max-w-xl py-8">
    <div v-if="!v" class="rounded-2xl bg-ink p-6 text-white">
      <UiIcon name="alert" class="size-10" />
      <h1 class="mt-3 text-2xl font-bold">{{ t('verify.invalid') }}</h1>
      <p class="mt-2 text-white/85">{{ t('verify.invalid_text') }}</p>
    </div>
    <template v-else>
      <div class="rounded-2xl p-6" :class="look.cls">
        <UiIcon :name="look.icon" class="size-10" />
        <h1 class="mt-3 text-2xl font-bold">{{ look.title }}</h1>
        <p class="mt-1 text-[15px] opacity-95">{{ look.text }}</p>
      </div>
      <div class="mt-4 rounded-2xl border border-line p-5">
        <p class="text-lg font-semibold">{{ tx(v.event, 'title') }}</p>
        <p class="text-sm text-muted">{{ formatEventDate(v.event.starts_at, locale) }}<template v-if="v.event.venue"> • {{ v.event.venue.name }}</template></p>
        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
          <div><dt class="text-muted">{{ t('verify.serial') }}</dt><dd class="text-lg font-bold">No. {{ v.serial_label }}</dd></div>
          <div><dt class="text-muted">{{ t('verify.type') }}</dt><dd class="font-semibold">{{ tx(v.ticket_type, 'name') }}</dd></div>
          <div v-if="v.sold_via" class="col-span-2"><dt class="text-muted">{{ t('verify.sold_via') }}</dt>
            <dd class="font-semibold">
              <template v-if="v.sold_via.type === 'online'">{{ t('verify.sold_online') }}</template>
              <template v-else-if="v.sold_via.type === 'organizer'">{{ t('verify.sold_organizer') }}</template>
              <template v-else>{{ t('verify.seller', { name: v.sold_via.name }) }}<template v-if="v.sold_via.phone"> — <a :href="'tel:' + v.sold_via.phone.replace(/\D/g, '')" class="underline">{{ v.sold_via.phone }}</a></template></template>
            </dd></div>
          <div v-if="v.buyer_phone_masked"><dt class="text-muted">{{ t('verify.buyer_phone') }}</dt><dd class="font-semibold tracking-wide">{{ v.buyer_phone_masked }}</dd></div>
        </dl>
      </div>
      <ul class="mt-4 space-y-2 rounded-2xl bg-surface p-5 text-[15px]">
        <li>{{ t('verify.tip_buying', { serial: v.serial_label.split('/')[0] }) }}</li>
        <li>{{ t('verify.tip_private') }}</li>
        <li>{{ t('verify.tip_after') }}</li>
      </ul>
      <p v-if="v.event.helpline" class="mt-4 text-sm">{{ t('event.helpline') }}: <a :href="'tel:' + v.event.helpline.replace(/\D/g, '')" class="font-semibold">{{ v.event.helpline }}</a></p>
      <UiButton :to="localePath('/events/' + v.event.slug)" variant="secondary" class="mt-4">{{ t('verify.see_event') }}</UiButton>
    </template>
  </div>
</template>
