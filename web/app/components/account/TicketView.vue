<script setup lang="ts">
/** A buyer's ticket, designed like the printed e-ticket: brand band with both logos, details, QR stub. */
const props = withDefaults(defineProps<{ ticket: any; showInstructions?: boolean }>(), { showInstructions: true })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const tk = computed(() => props.ticket)
const status = computed(() => ({
  active: { cls: 'bg-verify text-white', text: t('ticket.status.active') },
  used: { cls: 'bg-night/10 text-night', text: t('ticket.status.used') },
  void: { cls: 'bg-bad text-white', text: t('ticket.status.void') },
  inactive: { cls: 'bg-marigold text-night', text: t('ticket.status.inactive') },
} as Record<string, { cls: string; text: string }>)[tk.value.status] || { cls: 'bg-night/10 text-night', text: tk.value.status })
const live = computed(() => ['active', 'used'].includes(tk.value.status))
const open = ref(false)
</script>

<template>
  <article class="overflow-hidden rounded-[var(--radius-ticket)] bg-white shadow-[0_20px_50px_-30px_rgb(20_20_20/0.6)] ring-1 ring-line">
    <!-- Brand band: platform logo left, organizer logo right -->
    <div class="flex items-center justify-between gap-4 bg-night px-5 py-3">
      <AppLogo dark size="sm" />
      <span class="flex items-center gap-2 text-sm font-semibold text-white/90">
        <span class="hidden sm:inline">{{ tk.event.organizer.name }}</span>
        <img v-if="tk.event.organizer.logo" :src="tk.event.organizer.logo" :alt="tk.event.organizer.name" width="32" height="32" class="size-8 rounded-full bg-white object-cover" loading="lazy" />
      </span>
    </div>

    <div class="flex flex-col md:flex-row">
      <div class="min-w-0 flex-1 p-5 sm:p-6">
        <div class="flex items-start justify-between gap-3">
          <h3 class="font-display text-xl font-bold leading-tight text-night sm:text-2xl">
            <NuxtLink :to="localePath('/events/' + tk.event.slug)" class="hover:underline">{{ tx(tk.event, 'title') }}</NuxtLink>
          </h3>
          <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold" :class="status.cls">{{ status.text }}</span>
        </div>
        <p v-if="tk.event.venue" class="mt-1 text-[15px] text-muted">{{ tk.event.venue.name }}<template v-if="tx(tk.event.venue, 'city')">, {{ tx(tk.event.venue, 'city') }}</template></p>

        <dl class="mt-5 grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-3">
          <div><dt class="text-xs text-muted">{{ t('ticket.date') }}</dt><dd class="font-semibold text-night">{{ formatEventDate(tk.event.starts_at, locale, false) }}</dd></div>
          <div><dt class="text-xs text-muted">{{ t('ticket.time') }}</dt><dd class="font-semibold text-night">{{ formatTime(tk.event.starts_at, locale) }}<span v-if="tk.event.doors_open_at" class="block text-xs font-normal text-muted">{{ t('event.doors_open', { time: formatTime(tk.event.doors_open_at, locale) }) }}</span></dd></div>
          <div><dt class="text-xs text-muted">{{ t('ticket.type') }}</dt><dd class="flex items-center gap-1.5 font-semibold text-night"><span class="size-2.5 rounded-full" :style="{ background: tk.ticket_type.color || 'var(--color-night)' }" />{{ tx(tk.ticket_type, 'name') }}</dd></div>
          <div><dt class="text-xs text-muted">{{ t('ticket.number') }}</dt><dd class="font-display tabular text-lg font-bold text-night">{{ tk.serial_label }}</dd></div>
          <div><dt class="text-xs text-muted">{{ t('ticket.holder') }}</dt><dd class="font-semibold text-night">{{ tk.order.buyer_name }}<span class="tabular block text-sm font-semibold text-muted">{{ tk.order.buyer_phone_masked }}</span><span v-if="tk.order.buyer_email_masked" class="block break-all text-xs font-normal text-muted">{{ tk.order.buyer_email_masked }}</span></dd></div>
          <div><dt class="text-xs text-muted">{{ t('ticket.order') }}</dt><dd class="font-display tabular font-bold text-night"><NuxtLink :to="localePath('/account/orders/' + tk.order.code)" class="hover:underline">{{ tk.order.code }}</NuxtLink></dd></div>
        </dl>

        <p v-if="tk.status === 'used'" class="mt-4 rounded-xl bg-night/5 px-3 py-2 text-sm text-night">{{ t('ticket.used_at', { time: formatEventDate(tk.used_at, locale), gate: tk.used_gate || '' }) }}</p>

        <div class="mt-5 flex flex-wrap gap-2">
          <UiButton v-if="tk.pdf_url" :href="tk.pdf_url" variant="dark" size="sm"><UiIcon name="download" class="size-4" />{{ t('ticket.download_pdf') }}</UiButton>
          <UiButton v-if="tk.event.venue?.map_url" :href="tk.event.venue.map_url" variant="secondary" size="sm"><UiIcon name="pin" class="size-4" />{{ t('event.map') }}</UiButton>
          <button v-if="showInstructions" type="button" class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-sm font-semibold text-night hover:bg-night/5" :aria-expanded="open" @click="open = !open"><UiIcon name="shield" class="size-4 text-verify" />{{ t('ticket.how_to_verify') }}</button>
        </div>
      </div>

      <!-- Stub -->
      <div class="relative flex flex-col items-center justify-center gap-3 border-t-2 border-dashed border-line bg-paper p-6 md:w-64 md:border-l-2 md:border-t-0">
        <span class="absolute -left-3 -top-3 hidden size-6 rounded-full bg-paper ring-1 ring-line md:block" aria-hidden="true" />
        <span class="absolute -bottom-3 -left-3 hidden size-6 rounded-full bg-paper ring-1 ring-line md:block" aria-hidden="true" />
        <div class="rounded-2xl bg-white p-3 ring-1 ring-line" :class="!live && 'opacity-30'">
          <img v-if="live" :src="'/api/v1/account/tickets/' + tk.id + '/qr'" :alt="t('ticket.qr_alt', { n: tk.serial_label })" width="176" height="176" class="size-44" loading="lazy" />
          <div v-else class="grid size-44 place-items-center text-muted"><UiIcon name="ban" class="size-10" /></div>
        </div>
        <p v-if="tk.manual_code" class="text-center text-xs text-muted">{{ t('ticket.manual_code') }}<span class="font-display tabular mt-0.5 block text-base font-bold tracking-wider text-night">{{ tk.manual_code }}</span></p>
        <p class="text-center text-xs text-muted">{{ t('ticket.show_at_gate') }}</p>
      </div>
    </div>

    <div v-if="open" class="border-t border-line bg-verify-50/60 px-5 py-4 sm:px-6">
      <p class="font-semibold text-night">{{ t('ticket.instructions_title') }}</p>
      <ol class="mt-2 space-y-1.5 text-sm text-ink">
        <li v-for="(n, i) in [1, 3, 4]" :key="n" class="flex gap-2.5"><span class="font-display grid size-5 shrink-0 place-items-center rounded-full bg-verify text-[11px] font-bold text-white">{{ i + 1 }}</span>{{ t('ticket.instruction_' + n) }}</li>
      </ol>
    </div>
  </article>
</template>
