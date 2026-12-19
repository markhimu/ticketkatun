<script setup lang="ts">
/** FAQ block + FAQPage JSON-LD when there are questions. */
const props = withDefaults(defineProps<{ items: Array<Record<string, string | undefined>>; title?: string; schema?: boolean }>(), { title: '', schema: true })
const { tx } = useLocaleText()
const list = computed(() => (props.items || []).map((f) => ({ q: tx(f, 'q') || tx(f, 'question'), a: tx(f, 'a') || tx(f, 'answer') })).filter((f) => f.q && f.a))
if (props.schema) {
  useJsonLd(() => list.value.length ? {
    '@context': 'https://schema.org', '@type': 'FAQPage',
    mainEntity: list.value.map((f) => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: f.a } })),
  } : null)
}
</script>

<template>
  <section v-if="list.length">
    <h2 v-if="title" class="font-display mb-3 text-xl font-bold text-night">{{ title }}</h2>
    <div class="divide-y divide-line rounded-xl border border-line">
      <details v-for="(f, i) in list" :key="i" class="group p-4">
        <summary class="cursor-pointer list-none font-semibold marker:hidden">{{ f.q }}</summary>
        <p class="mt-2 text-[15px] text-muted">{{ f.a }}</p>
      </details>
    </div>
  </section>
</template>
