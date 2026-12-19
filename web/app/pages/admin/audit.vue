<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const q = reactive({ action: '', organization_id: '', actor_user_id: '', subject_id: '' })
const rows = ref<any[]>([])
const cursor = ref<string | null>(null)
const err = ref('')
async function load(append = false) {
  err.value = ''
  try {
    const r = await api('/admin/audit', { query: { ...Object.fromEntries(Object.entries(q).filter(([, v]) => v)), cursor: append ? cursor.value : undefined } })
    rows.value = append ? [...rows.value, ...r.data] : r.data
    cursor.value = r.next_cursor
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(() => load())
</script>

<template>
  <div class="space-y-4">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.audit') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <form class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-5" @submit.prevent="load()">
      <UiField v-slot="{ id }" :label="t('admin.action')"><input :id="id" v-model="q.action" class="field-input" placeholder="ticket." /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.org_id')"><input :id="id" v-model="q.organization_id" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.actor_id')"><input :id="id" v-model="q.actor_user_id" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.subject_id')"><input :id="id" v-model="q.subject_id" class="field-input" /></UiField>
      <div class="flex items-end"><UiButton type="submit" block>{{ t('common.search') }}</UiButton></div>
    </form>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('org.rep.date') }}</th><th>{{ t('admin.action') }}</th><th>{{ t('admin.actor_id') }}</th><th>{{ t('admin.subject_id') }}</th><th>{{ t('admin.change') }}</th><th>IP</th></tr></thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id">
            <td class="whitespace-nowrap">{{ formatEventDate(r.created_at, locale) }}</td><td class="font-mono text-xs">{{ r.action }}</td>
            <td class="text-xs">{{ r.actor_user_id }} <span class="text-muted">{{ r.actor_role }}</span></td><td class="text-xs">{{ r.subject_type }} {{ r.subject_id }}</td>
            <td><pre class="max-w-md overflow-x-auto text-xs">{{ r.after || r.before }}</pre></td><td class="text-xs">{{ r.ip }}</td>
          </tr>
        </tbody>
      </table>
    </div>
    <UiButton v-if="cursor" variant="secondary" @click="load(true)">{{ t('common.next') }}</UiButton>
  </div>
</template>
