<script setup lang="ts">
const { t, locale } = useI18n()
const localePath = useLocalePath()
useSeo(() => ({ title: t('sell.title'), description: t('sell.meta') }))
const points = computed(() => locale.value === 'bn'
  ? [
      ['প্রতিটি টিকিটে স্বাক্ষরিত QR', 'সার্ভারের গোপন কী ছাড়া কেউ বৈধ টিকিট বানাতে পারে না। নকল QR গেটে "অবৈধ" দেখায়।'],
      ['একবারই প্রবেশ', 'প্রথম স্ক্যানের পর একই টিকিটের ফটোকপি বা স্ক্রিনশট "ইতিমধ্যে ব্যবহৃত" দেখায়।'],
      ['প্রিন্টেড টিকিট বিক্রেতা সক্রিয় করে', 'A4 এ টিকিট প্রিন্ট করুন। বিক্রেতা ফোনে স্ক্যান করে বিক্রির সময় সক্রিয় করে, তাই চুরি হওয়া টিকিট অকেজো।'],
      ['ফোনই গেট স্ক্যানার', 'আলাদা যন্ত্র লাগে না। গেট স্টাফ ফোনে স্ক্যান করে "অনুমোদন" চাপে। লাইভ ড্যাশবোর্ডে প্রবেশ দেখুন।'],
      ['অনলাইন বিক্রি', 'ক্রেতা বিকাশে পেমেন্ট করেন। সেটেলমেন্ট রিপোর্টে প্রতিটি টাকার হিসাব।'],
    ]
  : [
      ['Signed QR on every ticket', 'Nobody can make a valid ticket without the server key. A fake QR shows "Invalid" at the gate.'],
      ['One entry per ticket', 'After the first scan, photocopies and screenshots of the same ticket show "Already used".'],
      ['Printed tickets activated by your sellers', 'Print on plain A4. Sellers scan each ticket with their phone at the moment of sale, so stolen or leaked tickets are useless.'],
      ['Your phone is the gate scanner', 'No special hardware. Gate staff scan with a phone and tap Approve. Watch entries live on your dashboard.'],
      ['Online sales', 'Buyers pay with bKash. Settlement reports show every taka.'],
    ])
</script>

<template>
  <div class="container-page max-w-4xl py-10">
    <Breadcrumbs :items="[{ label: t('nav.sell') }]" />
    <h1 class="mt-4 text-3xl font-bold sm:text-4xl">{{ t('sell.title') }}</h1>
    <p class="mt-3 text-lg text-muted">{{ t('sell.meta') }}</p>
    <UiButton :to="localePath('/register-organizer')" size="lg" class="mt-6">{{ t('sell.cta') }}</UiButton>
    <div class="mt-10 space-y-6">
      <section v-for="[h, p] in points" :key="h">
        <h2 class="text-xl font-semibold">{{ h }}</h2>
        <p class="mt-1 text-muted">{{ p }}</p>
      </section>
    </div>
  </div>
</template>
