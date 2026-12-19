<script setup lang="ts">
/** Gates (allowed ticket types), staff assignments and seller serial ranges (§10, §12.1). */
const props = defineProps<{ event: any }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const { tx } = useLocaleText()
const err = ref('')
const members = ref<any[]>([])
const staff = ref<any>({ assignments: [], ranges: [] })
async function load() {
  try {
    const [m, s] = await Promise.all([api('/organizer/members'), api(`/organizer/events/${props.event.id}/staff`)])
    members.value = m.data.filter((x: any) => x.is_active)
    staff.value = s
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)

const gate = reactive({ id: null as number | null, name: '', allowed: [] as number[] })
async function saveGate() {
  err.value = ''
  const body = { name: gate.name, allowed_ticket_type_ids: gate.allowed.length ? gate.allowed : null }
  try {
    if (gate.id) await api(`/organizer/events/${props.event.id}/gates/${gate.id}`, { method: 'PUT', body })
    else await api(`/organizer/events/${props.event.id}/gates`, { method: 'POST', body })
    Object.assign(gate, { id: null, name: '', allowed: [] })
    emit('changed')
  } catch (e) { err.value = errorMessage(e, t) }
}
function editGate(g: any) { Object.assign(gate, { id: g.id, name: g.name, allowed: [...(g.allowed_ticket_type_ids || [])].map(Number) }) }

const assign = reactive({ organization_member_id: '', role: 'gate_staff', gate_id: '' })
async function doAssign() {
  err.value = ''
  try { await api(`/organizer/events/${props.event.id}/staff`, { method: 'POST', body: { ...assign, gate_id: assign.gate_id || null } }); load() } catch (e) { err.value = errorMessage(e, t) }
}
async function unassign(id: number) {
  try { await api(`/organizer/events/${props.event.id}/staff/${id}`, { method: 'DELETE' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
const range = reactive({ organization_member_id: '', ticket_type_id: '', serial_from: '', serial_to: '' })
async function addRange() {
  err.value = ''
  try { await api(`/organizer/events/${props.event.id}/ranges`, { method: 'POST', body: { ...range, ticket_type_id: range.ticket_type_id || null } }); load() } catch (e) { err.value = errorMessage(e, t) }
}
async function delRange(id: number) {
  try { await api(`/organizer/events/${props.event.id}/ranges/${id}`, { method: 'DELETE' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
const typeName = (id: number) => tx(props.event.ticket_types.find((x: any) => x.id === Number(id)), 'name')
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.gates.title') }}</h2>
      <ul class="mt-3 divide-y divide-line">
        <li v-for="g in event.gates" :key="g.id" class="flex items-center justify-between gap-3 py-2">
          <div><p class="font-semibold">{{ g.name }}</p><p class="text-sm text-muted">{{ g.allowed_ticket_type_ids?.length ? g.allowed_ticket_type_ids.map(typeName).join(', ') : t('org.gates.all_types') }}</p></div>
          <UiButton size="sm" variant="ghost" @click="editGate(g)">{{ t('common.edit') }}</UiButton>
        </li>
      </ul>
      <form class="mt-3 grid gap-3 sm:grid-cols-3" @submit.prevent="saveGate">
        <UiField v-slot="{ id }" :label="t('org.gates.name')"><input :id="id" v-model="gate.name" class="field-input" required placeholder="Gate 1 – VIP" /></UiField>
        <fieldset class="sm:col-span-2"><legend class="field-label">{{ t('org.gates.allowed') }}</legend>
          <label v-for="tt in event.ticket_types" :key="tt.id" class="mr-4 inline-flex items-center gap-1 text-sm"><input v-model="gate.allowed" type="checkbox" :value="tt.id" /> {{ tx(tt, 'name') }}</label>
          <p class="text-xs text-muted">{{ t('org.gates.none_means_all') }}</p>
        </fieldset>
        <div><UiButton type="submit">{{ gate.id ? t('common.save') : t('common.add') }}</UiButton></div>
      </form>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.staff.title') }}</h2>
      <p class="mt-1 text-sm text-muted">{{ t('org.staff.text') }}</p>
      <table class="tbl mt-3">
        <thead><tr><th>{{ t('auth.name') }}</th><th>{{ t('org.role') }}</th><th>{{ t('gate.choose_gate') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="a in staff.assignments" :key="a.id"><td>{{ a.name }}</td><td>{{ t('org.roles.' + a.role) }}</td><td>{{ a.gate || t('org.gates.any') }}</td><td><UiButton size="sm" variant="ghost" @click="unassign(a.id)">{{ t('common.delete') }}</UiButton></td></tr>
          <tr v-if="!staff.assignments.length"><td colspan="4" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
      <form class="mt-3 grid gap-3 sm:grid-cols-4" @submit.prevent="doAssign">
        <UiField v-slot="{ id }" :label="t('auth.name')"><select :id="id" v-model="assign.organization_member_id" class="field-input" required><option v-for="m in members" :key="m.id" :value="m.id">{{ m.name }} ({{ t('org.roles.' + m.role) }})</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.role')"><select :id="id" v-model="assign.role" class="field-input"><option value="gate_staff">{{ t('org.roles.gate_staff') }}</option><option value="seller">{{ t('org.roles.seller') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('gate.choose_gate')"><select :id="id" v-model="assign.gate_id" class="field-input" :disabled="assign.role !== 'gate_staff'"><option value="">{{ t('org.gates.any') }}</option><option v-for="g in event.gates" :key="g.id" :value="g.id">{{ g.name }}</option></select></UiField>
        <div class="flex items-end"><UiButton type="submit" block>{{ t('org.staff.assign') }}</UiButton></div>
      </form>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.ranges.title') }}</h2>
      <p class="mt-1 text-sm text-muted">{{ t('org.ranges.text') }}</p>
      <table class="tbl mt-3">
        <thead><tr><th>{{ t('auth.name') }}</th><th>{{ t('verify.type') }}</th><th>{{ t('verify.serial') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="r in staff.ranges" :key="r.id"><td>{{ r.name }}</td><td>{{ r.ticket_type_id ? typeName(r.ticket_type_id) : t('common.all') }}</td><td>{{ r.serial_from }}–{{ r.serial_to }}</td><td><UiButton size="sm" variant="ghost" @click="delRange(r.id)">{{ t('common.delete') }}</UiButton></td></tr>
          <tr v-if="!staff.ranges.length"><td colspan="4" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
      <form class="mt-3 grid gap-3 sm:grid-cols-5" @submit.prevent="addRange">
        <UiField v-slot="{ id }" :label="t('org.roles.seller')"><select :id="id" v-model="range.organization_member_id" class="field-input" required><option v-for="m in members.filter((x) => x.role === 'seller')" :key="m.id" :value="m.id">{{ m.name }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('verify.type')"><select :id="id" v-model="range.ticket_type_id" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="tt in event.ticket_types" :key="tt.id" :value="tt.id">{{ tx(tt, 'name') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.serial_from')"><input :id="id" v-model="range.serial_from" type="number" min="1" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.serial_to')"><input :id="id" v-model="range.serial_to" type="number" min="1" class="field-input" required /></UiField>
        <div class="flex items-end"><UiButton type="submit" block>{{ t('common.add') }}</UiButton></div>
      </form>
    </section>
  </div>
</template>
