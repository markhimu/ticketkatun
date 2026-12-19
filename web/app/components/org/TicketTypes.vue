<script setup lang="ts">
/** Ticket types + online/offline allocations with a capacity bar (§16 wizard). */
const props = defineProps<{ event: any }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const { tx } = useLocaleText()
const err = ref('')
const ok = ref('')
const blank = () => ({ id: null as number | null, name_bn: '', name_en: '', description: '', price_taka: '', quantity: 100, min_per_order: 1, max_per_order: 10, color: '#2563EB', is_hidden: false })
const form = reactive(blank())
const show = ref(false)
const alloc = reactive<Record<number, { online: number; offline: number }>>({})
watch(() => props.event, (e) => {
  for (const tt of e.ticket_types) alloc[tt.id] = { online: tt.allocation.online, offline: tt.allocation.offline }
}, { immediate: true })

const totalQty = computed(() => props.event.ticket_types.reduce((s: number, x: any) => s + x.quantity, 0))
const pct = computed(() => Math.min(100, Math.round((totalQty.value / props.event.capacity) * 100)))

function edit(tt: any) {
  Object.assign(form, { id: tt.id, name_bn: tt.name_bn, name_en: tt.name_en, description: tt.description || '', price_taka: String(tt.price_paisa / 100), quantity: tt.quantity, min_per_order: tt.min_per_order, max_per_order: tt.max_per_order, color: tt.color || '#2563EB', is_hidden: tt.is_hidden })
  show.value = true
}
function create() {
  Object.assign(form, blank())
  show.value = true
}
async function saveType() {
  err.value = ''
  const body = { ...form, price_paisa: takaToPaisa(form.price_taka) }
  try {
    if (form.id) await api(`/organizer/events/${props.event.id}/ticket-types/${form.id}`, { method: 'PUT', body })
    else await api(`/organizer/events/${props.event.id}/ticket-types`, { method: 'POST', body })
    show.value = false
    emit('changed')
  } catch (e) { err.value = errorMessage(e, t) }
}
async function remove(tt: any) {
  if (!confirm(t('org.delete_type_confirm', { name: tt.name_en }))) return
  try { await api(`/organizer/events/${props.event.id}/ticket-types/${tt.id}`, { method: 'DELETE' }); emit('changed') } catch (e) { err.value = errorMessage(e, t) }
}
function setOnline(tt: any, v: number) {
  const online = Math.max(0, Math.min(tt.quantity, Number(v) || 0))
  alloc[tt.id] = { online, offline: tt.quantity - online }
}
async function saveAlloc() {
  err.value = ''
  ok.value = ''
  try {
    const r = await api(`/organizer/events/${props.event.id}/allocations`, { method: 'PUT', body: { allocations: Object.entries(alloc).map(([id, a]) => ({ ticket_type_id: Number(id), ...a })) } })
    ok.value = r.errors?.length ? r.errors[0] : t('org.saved')
    emit('changed')
  } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <section class="rounded-xl border border-line bg-white p-5">
      <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-semibold">{{ t('org.tab.tickets') }}</h2><UiButton size="sm" @click="create">{{ t('common.add') }}</UiButton></div>
      <div class="mt-3" :aria-label="t('org.capacity_used', { used: totalQty, cap: event.capacity })">
        <div class="h-3 overflow-hidden rounded-full bg-surface"><div class="h-full" :class="totalQty > event.capacity ? 'bg-bad' : 'bg-brand-600'" :style="{ width: pct + '%' }" /></div>
        <p class="mt-1 text-sm text-muted">{{ t('org.capacity_used', { used: totalQty, cap: event.capacity }) }}</p>
      </div>
      <div class="mt-4 overflow-x-auto">
        <table class="tbl">
          <thead><tr><th>{{ t('verify.type') }}</th><th>{{ t('org.price') }}</th><th>{{ t('org.quantity') }}</th><th>{{ t('org.online') }}</th><th>{{ t('org.offline') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
          <tbody>
            <tr v-for="tt in event.ticket_types" :key="tt.id">
              <td><span class="mr-2 inline-block size-3 rounded-full" :style="{ background: tt.color || '#999' }" />{{ tx(tt, 'name') }} <UiBadge v-if="tt.is_hidden">{{ t('org.hidden') }}</UiBadge></td>
              <td>{{ tt.price.formatted }}</td>
              <td>{{ tt.quantity }}</td>
              <td><label><span class="sr-only">{{ t('org.online') }}</span><input :value="alloc[tt.id]?.online" type="number" min="0" :max="tt.quantity" class="field-input w-24 py-1" @input="setOnline(tt, ($event.target as HTMLInputElement).valueAsNumber)" /></label></td>
              <td>{{ alloc[tt.id]?.offline }}</td>
              <td class="whitespace-nowrap"><UiButton size="sm" variant="ghost" @click="edit(tt)">{{ t('common.edit') }}</UiButton><UiButton size="sm" variant="ghost" @click="remove(tt)">{{ t('common.delete') }}</UiButton></td>
            </tr>
            <tr v-if="!event.ticket_types.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
          </tbody>
        </table>
      </div>
      <p class="mt-3 text-sm text-muted">{{ t('org.alloc_note') }}</p>
      <UiButton v-if="event.ticket_types.length" class="mt-3" @click="saveAlloc">{{ t('org.save_allocations') }}</UiButton>
    </section>

    <UiModal :open="show" :title="form.id ? t('common.edit') : t('common.add')" @close="show = false">
      <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveType">
        <UiField v-slot="{ id }" :label="t('org.f.name_bn')"><input :id="id" v-model="form.name_bn" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.f.name_en')"><input :id="id" v-model="form.name_en" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.price_taka')"><input :id="id" v-model="form.price_taka" type="number" min="0" step="1" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.quantity')"><input :id="id" v-model.number="form.quantity" type="number" min="1" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.min_per_order')"><input :id="id" v-model.number="form.min_per_order" type="number" min="1" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('org.max_per_order')"><input :id="id" v-model.number="form.max_per_order" type="number" min="1" max="50" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('org.color')"><input :id="id" v-model="form.color" type="color" class="h-10 w-20 rounded border border-line" /></UiField>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.is_hidden" type="checkbox" /> {{ t('org.hidden_online') }}</label>
        <UiField v-slot="{ id }" :label="t('org.f.description')" optional class="sm:col-span-2"><input :id="id" v-model="form.description" class="field-input" maxlength="500" /></UiField>
        <UiButton type="submit" class="sm:col-span-2">{{ t('common.save') }}</UiButton>
      </form>
    </UiModal>
  </div>
</template>
