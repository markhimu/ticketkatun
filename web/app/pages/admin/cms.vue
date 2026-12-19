<script setup lang="ts">
/** CMS: pages, posts, FAQs, categories, cities, venues. Rich text is sanitized by the API. */
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t } = useI18n()
const types = {
  pages: ['slug', 'title_bn', 'title_en', 'body_bn', 'body_en', 'seo_description', 'is_published'],
  posts: ['slug', 'title_bn', 'title_en', 'excerpt_bn', 'excerpt_en', 'body_bn', 'body_en', 'cover', 'category', 'seo_title', 'seo_description', 'published_at'],
  faqs: ['question_bn', 'question_en', 'answer_bn', 'answer_en', 'group', 'sort'],
  categories: ['slug', 'name_bn', 'name_en', 'icon', 'intro_bn', 'intro_en', 'sort', 'is_active'],
  cities: ['slug', 'name_bn', 'name_en', 'intro_bn', 'intro_en', 'sort'],
  venues: ['slug', 'name', 'address', 'city_id', 'lat', 'lng', 'capacity', 'map_url', 'about'],
} as const
type Type = keyof typeof types
const type = ref<Type>('pages')
const rows = ref<any[]>([])
const editing = ref<Record<string, any> | null>(null)
const err = ref('')
const longFields = new Set(['body_bn', 'body_en', 'intro_bn', 'intro_en', 'answer_bn', 'answer_en', 'about', 'excerpt_bn', 'excerpt_en'])
const boolFields = new Set(['is_published', 'is_active'])
async function load() {
  try { rows.value = (await api('/admin/cms/' + type.value)).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(type, () => { editing.value = null; load() })
function edit(row?: any) {
  editing.value = Object.fromEntries(types[type.value].map((f) => [f, row?.[f] ?? (boolFields.has(f) ? true : '')]))
  if (row) editing.value.id = row.id
}
async function save() {
  err.value = ''
  const { id, ...body } = editing.value!
  for (const k of Object.keys(body)) if (body[k] === '') body[k] = null
  try {
    await api('/admin/cms/' + type.value + (id ? '/' + id : ''), { method: id ? 'PUT' : 'POST', body })
    editing.value = null
    load()
  } catch (e) { err.value = errorMessage(e, t) }
}
async function remove(row: any) {
  if (!confirm(t('admin.delete_confirm'))) return
  try { await api(`/admin/cms/${type.value}/${row.id}`, { method: 'DELETE' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
async function uploadCover(ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  if (!f || !editing.value) return
  const fd = new FormData()
  fd.append('file', f)
  fd.append('folder', 'posts')
  try { editing.value.cover = (await api('/admin/upload', { method: 'POST', body: fd })).url } catch (e) { err.value = errorMessage(e, t) }
}
const label = (r: any) => r.title_en || r.name_en || r.name || r.question_en || r.slug
</script>

<template>
  <div class="space-y-4">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.cms') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div class="flex flex-wrap gap-2" role="tablist">
      <button v-for="k in Object.keys(types)" :key="k" type="button" role="tab" :aria-selected="type === k" class="rounded-full border px-3 py-1 text-sm font-semibold" :class="type === k ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-line bg-white'" @click="type = k as Type">{{ t('admin.cms.' + k) }}</button>
      <UiButton size="sm" class="ml-auto" @click="edit()">{{ t('common.add') }}</UiButton>
    </div>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <tbody>
          <tr v-for="r in rows" :key="r.id"><td class="font-semibold">{{ label(r) }}</td><td class="text-muted">{{ r.slug }}</td>
            <td class="whitespace-nowrap text-right"><UiButton size="sm" variant="ghost" @click="edit(r)">{{ t('common.edit') }}</UiButton><UiButton size="sm" variant="ghost" @click="remove(r)">{{ t('common.delete') }}</UiButton></td></tr>
          <tr v-if="!rows.length"><td class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <form v-if="editing" class="grid gap-3 rounded-xl border border-line bg-white p-5 md:grid-cols-2" @submit.prevent="save">
      <template v-for="f in types[type]" :key="f">
        <label v-if="boolFields.has(f)" class="flex items-center gap-2 text-sm"><input v-model="editing[f]" type="checkbox" /> {{ f }}</label>
        <UiField v-else-if="longFields.has(f)" v-slot="{ id }" :label="f" class="md:col-span-2"><textarea :id="id" v-model="editing[f]" rows="6" class="field-input font-mono text-sm" /></UiField>
        <UiField v-else v-slot="{ id }" :label="f"><input :id="id" v-model="editing[f]" class="field-input" :type="f === 'published_at' ? 'datetime-local' : 'text'" /></UiField>
      </template>
      <label v-if="type === 'posts'" class="text-sm"><span class="field-label">{{ t('org.cover') }}</span><input type="file" accept="image/jpeg,image/png,image/webp" @change="uploadCover" /></label>
      <div class="flex gap-2 md:col-span-2"><UiButton type="submit">{{ t('common.save') }}</UiButton><UiButton variant="secondary" @click="editing = null">{{ t('common.cancel') }}</UiButton></div>
    </form>
  </div>
</template>
