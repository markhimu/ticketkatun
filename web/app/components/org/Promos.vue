<script setup lang="ts">
const props = defineProps<{ event: any }>()
const { t, locale } = useI18n()
const rows = ref<any[]>([])
const err = ref('')
const form = reactive({ code: '', type: 'percent', value: 10, max_uses: '', ends_at: '' })
async function load() {
  try { rows.value = (await api(`/organizer/events/${props.event.id}/promo-codes`)).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
async function add() {
  err.value = ''
  const body = { ...form, value: form.type === 'flat' ? takaToPaisa(form.value) : Number(form.value), max_uses: form.max_uses || null, ends_at: form.ends_at ? form.ends_at + ':00+06:00' : null }
  try { await api(`/organizer/events/${props.event.id}/promo-codes`, { method: 'POST', body }); form.code = ''; load() } catch (e) { err.value = errorMessage(e, t) }
}
async function toggle(p: any) {
  try { await api(`/organizer/events/${props.event.id}/promo-codes/${p.id}`, { method: 'PATCH', body: { is_active: !p.is_active } }); load() } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-4">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <form class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-6" @submit.prevent="add">
      <UiField v-slot="{ id }" :label="t('checkout.promo')"><input :id="id" v-model="form.code" class="field-input uppercase" pattern="[A-Za-z0-9_-]+" required /></UiField>
      <UiField v-slot="{ id }" :label="t('org.promo.type')"><select :id="id" v-model="form.type" class="field-input"><option value="percent">%</option><option value="flat">৳</option></select></UiField>
      <UiField v-slot="{ id }" :label="t('org.promo.value')"><input :id="id" v-model.number="form.value" type="number" min="1" class="field-input" required /></UiField>
      <UiField v-slot="{ id }" :label="t('org.promo.max_uses')" optional><input :id="id" v-model="form.max_uses" type="number" min="1" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.promo.ends')" optional><input :id="id" v-model="form.ends_at" type="datetime-local" class="field-input" /></UiField>
      <div class="flex items-end"><UiButton type="submit" block>{{ t('common.add') }}</UiButton></div>
    </form>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('checkout.promo') }}</th><th>{{ t('org.promo.value') }}</th><th>{{ t('org.promo.used') }}</th><th>{{ t('org.promo.ends') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="p in rows" :key="p.id">
            <td class="font-mono font-semibold">{{ p.code }}</td>
            <td>{{ p.type === 'percent' ? p.value + '%' : formatPaisa(p.value) }}</td>
            <td>{{ p.used_count }}<template v-if="p.max_uses"> / {{ p.max_uses }}</template></td>
            <td>{{ formatEventDate(p.ends_at, locale) }}</td>
            <td><UiBadge :tone="p.is_active ? 'green' : 'gray'">{{ p.is_active ? t('org.active') : t('org.inactive') }}</UiBadge></td>
            <td><UiButton size="sm" variant="ghost" @click="toggle(p)">{{ p.is_active ? t('org.deactivate') : t('org.activate') }}</UiButton></td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
