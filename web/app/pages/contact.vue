<script setup lang="ts">
/** Contact: details come from Admin → Settings (one place to update), plus the admin-editable page text. */
const { t } = useI18n()
const s = await useSiteSettings()
const wa = computed(() => whatsappLink(s.value.contact_whatsapp))
const socials = computed(() => ([
  ['Facebook', s.value.facebook_url, 'facebook'], ['Instagram', s.value.instagram_url, 'instagram'], ['LinkedIn', s.value.linkedin_url, 'linkedin'],
  ['X', s.value.x_url, 'xlogo'], ['YouTube', s.value.youtube_url, 'youtube'],
] as const).filter(([, url]) => !!url))
</script>

<template>
  <CmsPage slug="contact">
    <ul class="mt-8 grid gap-3 sm:grid-cols-2">
      <li v-if="s.contact_phone"><a :href="'tel:' + s.contact_phone.replace(/[^\d+]/g, '')" class="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-line hover:ring-night/30"><UiIcon name="phone" class="size-5 text-brand-600" /><span><span class="block text-xs text-muted">{{ t('admin.brand.contact_phone') }}</span><span class="tabular font-semibold text-night">{{ s.contact_phone }}</span></span></a></li>
      <li v-if="wa"><a :href="wa" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-line hover:ring-night/30"><UiIcon name="message" class="size-5 text-verify" /><span><span class="block text-xs text-muted">WhatsApp</span><span class="tabular font-semibold text-night">{{ s.contact_whatsapp }}</span></span></a></li>
      <li v-if="s.contact_email"><a :href="'mailto:' + s.contact_email" class="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-line hover:ring-night/30"><UiIcon name="mail" class="size-5 text-brand-600" /><span><span class="block text-xs text-muted">{{ t('admin.brand.contact_email') }}</span><span class="font-semibold text-night">{{ s.contact_email }}</span></span></a></li>
      <li v-if="s.contact_hours" class="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-line"><UiIcon name="clock" class="size-5 text-brand-600" /><span><span class="block text-xs text-muted">{{ t('admin.brand.contact_hours') }}</span><span class="font-semibold text-night">{{ s.contact_hours }}</span></span></li>
      <li v-if="s.contact_address" class="flex items-center gap-3 rounded-2xl bg-white p-4 ring-1 ring-line sm:col-span-2"><UiIcon name="pin" class="size-5 text-brand-600" /><span><span class="block text-xs text-muted">{{ t('admin.brand.contact_address') }}</span><span class="font-semibold text-night">{{ s.contact_address }}</span></span></li>
    </ul>
    <div v-if="socials.length" class="mt-6 flex flex-wrap gap-2">
      <a v-for="[label, url, icon] in socials" :key="label" :href="url!" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-semibold text-night ring-1 ring-line hover:ring-night/30"><UiIcon :name="icon" class="size-4" />{{ label }}</a>
    </div>
  </CmsPage>
</template>
