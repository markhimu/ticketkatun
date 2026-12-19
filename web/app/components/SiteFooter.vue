<script setup lang="ts">
const localePath = useLocalePath()
const { t } = useI18n()
const s = await useSiteSettings()
const explore = [['nav.events', '/events'], ['nav.verify', '/verify-ticket-guide'], ['footer.how_to_buy', '/how-to-buy'], ['nav.blog', '/blog']] as const
const help = [['footer.faq', '/faq'], ['footer.refund', '/refund-policy'], ['footer.contact', '/contact'], ['footer.about', '/about']] as const
const organizers = [['nav.sell', '/sell-tickets'], ['footer.organizer_guide', '/organizer-guide'], ['footer.organizer_login', '/organizer/login']] as const
const legal = [['footer.terms', '/terms'], ['footer.privacy', '/privacy']] as const
const wa = computed(() => whatsappLink(s.value.contact_whatsapp))
</script>

<template>
  <footer class="mt-20 bg-night text-white/80">
    <div class="container-page grid gap-10 py-14 lg:grid-cols-[1.3fr_2fr]">
      <div>
        <AppLogo dark />
        <p class="mt-4 max-w-sm text-[15px] leading-relaxed text-white/70">{{ t('footer.tagline') }}</p>
        <ul class="mt-6 space-y-2.5 text-[15px]">
          <li v-if="s.contact_phone"><a :href="'tel:' + s.contact_phone.replace(/[^\d+]/g, '')" class="inline-flex items-center gap-2.5 hover:text-white"><UiIcon name="phone" class="size-4 text-marigold" />{{ s.contact_phone }}</a></li>
          <li v-if="wa"><a :href="wa" target="_blank" rel="noopener" class="inline-flex items-center gap-2.5 hover:text-white"><UiIcon name="message" class="size-4 text-marigold" />{{ t('footer.whatsapp') }} — {{ s.contact_whatsapp }}</a></li>
          <li v-if="s.contact_email"><a :href="'mailto:' + s.contact_email" class="inline-flex items-center gap-2.5 hover:text-white"><UiIcon name="mail" class="size-4 text-marigold" />{{ s.contact_email }}</a></li>
          <li v-if="s.contact_address" class="flex items-start gap-2.5"><UiIcon name="pin" class="mt-1 size-4 shrink-0 text-marigold" /><span>{{ s.contact_address }}</span></li>
          <li v-if="s.contact_hours" class="flex items-center gap-2.5"><UiIcon name="clock" class="size-4 text-marigold" />{{ s.contact_hours }}</li>
        </ul>
        <div class="mt-6 flex gap-2">
          <a v-if="s.facebook_url" :href="s.facebook_url" target="_blank" rel="noopener" aria-label="Facebook" class="grid size-10 place-items-center rounded-full bg-white/10 hover:bg-white/20"><UiIcon name="facebook" class="size-[18px]" /></a>
          <a v-if="s.instagram_url" :href="s.instagram_url" target="_blank" rel="noopener" aria-label="Instagram" class="grid size-10 place-items-center rounded-full bg-white/10 hover:bg-white/20"><UiIcon name="instagram" class="size-[18px]" /></a>
          <a v-if="s.linkedin_url" :href="s.linkedin_url" target="_blank" rel="noopener" aria-label="LinkedIn" class="grid size-10 place-items-center rounded-full bg-white/10 hover:bg-white/20"><UiIcon name="linkedin" class="size-[18px]" /></a>
          <a v-if="s.x_url" :href="s.x_url" target="_blank" rel="noopener" aria-label="X" class="grid size-10 place-items-center rounded-full bg-white/10 hover:bg-white/20"><UiIcon name="xlogo" class="size-[16px]" /></a>
          <a v-if="s.youtube_url" :href="s.youtube_url" target="_blank" rel="noopener" aria-label="YouTube" class="grid size-10 place-items-center rounded-full bg-white/10 hover:bg-white/20"><UiIcon name="youtube" class="size-[18px]" /></a>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-8 sm:grid-cols-4">
        <nav v-for="(group, gi) in [[t('footer.explore'), explore], [t('footer.help'), help], [t('footer.for_organizers'), organizers], [t('footer.legal'), legal]]" :key="gi" :aria-label="String(group[0])">
          <h2 class="text-sm font-semibold text-white">{{ group[0] }}</h2>
          <ul class="mt-3 space-y-2 text-[15px]">
            <li v-for="[k, p] in (group[1] as readonly (readonly [string, string])[])" :key="p"><NuxtLink :to="localePath(p)" class="text-white/70 hover:text-white">{{ t(k) }}</NuxtLink></li>
          </ul>
        </nav>
      </div>
    </div>
    <div class="border-t border-white/10">
      <div class="container-page flex flex-col gap-4 py-6 text-sm text-white/60 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2">
          <span class="mr-1">{{ t('footer.we_accept') }}</span>
          <span v-for="p in ['bKash', 'Nagad', 'Rocket', 'Visa', 'Mastercard', 'AmEx']" :key="p" class="rounded-md bg-white px-2 py-0.5 text-xs font-bold text-night">{{ p }}</span>
        </div>
        <p>© {{ new Date().getFullYear() }} {{ s.brand_name }} (ticketkatun.com)<span v-if="s.trade_license" class="block sm:ml-4 sm:inline">{{ t('footer.trade_license') }} {{ s.trade_license }}</span></p>
      </div>
    </div>
  </footer>
</template>
