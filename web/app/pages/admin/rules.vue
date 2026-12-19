<script setup lang="ts">
/** Commission rules (global / organization / event) with a preview calculator (§13, §17). */
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t } = useI18n()
const rows = ref<any[]>([])
const err = ref('')
const blank = () => ({ id: null as number | null, scope: 'global', scope_id: '', applies_to: 'online', type: 'percent', value: 500, payer: 'buyer', split_buyer_percent: 50, basis: 'activated', min_fee_paisa: '', max_fee_paisa: '', platform_absorbs_gateway_fee: false })
const form = reactive(blank())
const preview = reactive({ price_paisa: 150000, quantity: 2 })
const result = ref<any>(null)
async function load() {
  try { rows.value = (await api('/admin/rules')).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
function body() {
  return { ...form, scope_id: form.scope === 'global' ? null : form.scope_id, min_fee_paisa: form.min_fee_paisa || null, max_fee_paisa: form.max_fee_paisa || null, split_buyer_percent: form.payer === 'split' ? form.split_buyer_percent : null }
}
async function save() {
  err.value = ''
  try {
    if (form.id) await api('/admin/rules/' + form.id, { method: 'PUT', body: body() })
    else await api('/admin/rules', { method: 'POST', body: body() })
    Object.assign(form, blank())
    load()
  } catch (e) { err.value = errorMessage(e, t) }
}
async function remove(r: any) {
  if (!confirm(t('admin.delete_rule'))) return
  try { await api('/admin/rules/' + r.id, { method: 'DELETE' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
async function calc() {
  try { result.value = (await api('/admin/rules/preview', { method: 'POST', body: { ...body(), ...preview } })).data } catch (e) { err.value = errorMessage(e, t) }
}
const describe = (r: any) => (r.type === 'percent' ? r.value / 100 + '%' : formatPaisa(r.value)) + ' ' + r.type.replace(/_/g, ' ')
</script>

<template>
  <div class="space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.rules') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('admin.scope') }}</th><th>{{ t('admin.applies_to') }}</th><th>{{ t('admin.fee') }}</th><th>{{ t('admin.payer') }}</th><th>min / max</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id">
            <td>{{ r.scope }} <span class="text-xs text-muted">{{ r.scope_id }}</span></td><td>{{ r.applies_to }}</td><td>{{ describe(r) }}<span v-if="r.applies_to !== 'online'" class="text-xs text-muted"> ({{ r.basis }})</span></td>
            <td>{{ r.payer }}<span v-if="r.payer === 'split'"> {{ r.split_buyer_percent }}%</span></td>
            <td>{{ r.min_fee_paisa ? formatPaisa(r.min_fee_paisa) : '—' }} / {{ r.max_fee_paisa ? formatPaisa(r.max_fee_paisa) : '—' }}</td>
            <td class="whitespace-nowrap"><UiButton size="sm" variant="ghost" @click="Object.assign(form, { ...blank(), ...r, scope_id: r.scope_id || '', min_fee_paisa: r.min_fee_paisa || '', max_fee_paisa: r.max_fee_paisa || '' })">{{ t('common.edit') }}</UiButton><UiButton size="sm" variant="ghost" @click="remove(r)">{{ t('common.delete') }}</UiButton></td>
          </tr>
        </tbody>
      </table>
    </div>
    <form class="grid gap-3 rounded-xl border border-line bg-white p-5 sm:grid-cols-3" @submit.prevent="save">
      <h2 class="text-lg font-semibold sm:col-span-3">{{ form.id ? t('common.edit') : t('common.add') }}</h2>
      <UiField v-slot="{ id }" :label="t('admin.scope')"><select :id="id" v-model="form.scope" class="field-input"><option value="global">global</option><option value="organization">organization</option><option value="event">event</option></select></UiField>
      <UiField v-if="form.scope !== 'global'" v-slot="{ id }" :label="t('admin.scope_id')"><input :id="id" v-model="form.scope_id" class="field-input" maxlength="26" required /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.applies_to')"><select :id="id" v-model="form.applies_to" class="field-input"><option value="online">online</option><option value="offline">offline</option><option value="all">all</option></select></UiField>
      <UiField v-slot="{ id }" :label="t('admin.fee_type')"><select :id="id" v-model="form.type" class="field-input"><option value="percent">percent</option><option value="flat_per_ticket">flat per ticket</option><option value="flat_per_event">flat per event</option></select></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('admin.value')" :hint="form.type === 'percent' ? t('admin.bps_hint') : t('admin.paisa_hint')"><input :id="id" v-model.number="form.value" type="number" min="0" class="field-input" :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.payer')"><select :id="id" v-model="form.payer" class="field-input"><option value="buyer">{{ t('admin.payer_customer') }}</option><option value="organizer">{{ t('admin.payer_organizer') }}</option><option value="split">{{ t('admin.payer_split') }}</option></select></UiField>
      <UiField v-if="form.payer === 'split'" v-slot="{ id }" :label="t('admin.split_buyer')"><input :id="id" v-model.number="form.split_buyer_percent" type="number" min="0" max="100" class="field-input" /></UiField>
      <UiField v-if="form.applies_to !== 'online'" v-slot="{ id }" :label="t('admin.basis')"><select :id="id" v-model="form.basis" class="field-input"><option value="activated">activated</option><option value="generated">generated</option></select></UiField>
      <UiField v-slot="{ id }" :label="t('admin.min_fee')" optional><input :id="id" v-model="form.min_fee_paisa" type="number" min="0" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.max_fee')" optional><input :id="id" v-model="form.max_fee_paisa" type="number" min="0" class="field-input" /></UiField>
      <label class="flex items-center gap-2 text-sm"><input v-model="form.platform_absorbs_gateway_fee" type="checkbox" /> {{ t('admin.absorbs_gateway') }}</label>
      <div class="sm:col-span-3"><UiButton type="submit">{{ t('common.save') }}</UiButton></div>
    </form>
    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('admin.calculator') }}</h2>
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <UiField v-slot="{ id }" :label="t('admin.price_paisa')"><input :id="id" v-model.number="preview.price_paisa" type="number" class="field-input w-40" /></UiField>
        <UiField v-slot="{ id }" :label="t('org.quantity')"><input :id="id" v-model.number="preview.quantity" type="number" min="1" class="field-input w-24" /></UiField>
        <UiButton variant="secondary" @click="calc">{{ t('admin.calculate') }}</UiButton>
      </div>
      <dl v-if="result" class="mt-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div><dt class="text-muted">{{ t('checkout.subtotal') }}</dt><dd class="font-semibold">{{ result.subtotal.formatted }}</dd></div>
        <div><dt class="text-muted">{{ t('checkout.service_fee') }}</dt><dd class="font-semibold">{{ formatPaisa(result.buyer_fee_paisa) }}</dd></div>
        <div><dt class="text-muted">{{ t('admin.buyer_pays') }}</dt><dd class="font-semibold">{{ result.buyer_pays.formatted }}</dd></div>
        <div><dt class="text-muted">{{ t('admin.organizer_gets') }}</dt><dd class="font-semibold">{{ result.organizer_gets_before_gateway.formatted }}</dd></div>
      </dl>
    </section>
  </div>
</template>
