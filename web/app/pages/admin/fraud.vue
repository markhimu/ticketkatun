<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const data = ref<any>(null)
const err = ref('')
async function load() {
  try { data.value = await api('/admin/fraud') } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
async function resolve(id: number) {
  try { await api(`/admin/flags/${id}/resolve`, { method: 'POST' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.fraud') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <template v-if="data">
      <section class="min-w-0 rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.alerts') }}</h2>
        <ul class="mt-2 divide-y divide-line text-sm">
          <li v-for="f in data.flags" :key="f.id" class="flex items-start justify-between gap-3 py-2">
            <div><UiBadge tone="red">{{ f.type }}</UiBadge> <span class="text-muted">{{ formatEventDate(f.created_at, locale) }}</span><p class="mt-1">{{ f.message }}</p></div>
            <UiButton size="sm" variant="secondary" @click="resolve(f.id)">{{ t('org.resolve') }}</UiButton>
          </li>
          <li v-if="!data.flags.length" class="py-2 text-muted">{{ t('org.no_alerts') }}</li>
        </ul>
      </section>
      <div class="grid gap-6 lg:grid-cols-2">
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('admin.invalid_scans') }}</h2>
          <div class="mt-2 overflow-x-auto"><table class="tbl"><tbody><tr v-for="(r, i) in data.invalid_scans" :key="i"><td class="text-xs break-all">{{ r.event_id }}</td><td class="text-xs break-all">{{ r.device_id }}</td><td>{{ r.result }}</td><td class="text-right">{{ r.c }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('admin.repeated_used') }}</h2>
          <div class="mt-2 overflow-x-auto"><table class="tbl"><tbody><tr v-for="(r, i) in data.repeated_used" :key="i"><td class="text-xs break-all">{{ r.ticket_id }}</td><td class="text-right">{{ r.c }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('admin.login_failures') }}</h2>
          <div class="mt-2 overflow-x-auto"><table class="tbl"><tbody><tr v-for="(r, i) in data.login_failures" :key="i"><td>{{ r.ip }}</td><td class="text-right">{{ r.c }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('admin.overrides') }}</h2>
          <div class="mt-2 overflow-x-auto"><table class="tbl"><tbody><tr v-for="o in data.overrides" :key="o.id"><td class="text-muted">{{ formatEventDate(o.created_at, locale) }}</td><td class="text-xs break-all">{{ o.ticket_id }}</td><td>{{ o.reason }}</td></tr></tbody></table></div>
        </section>
      </div>
    </template>
  </div>
</template>
