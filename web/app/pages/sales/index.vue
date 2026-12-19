<script setup lang="ts">
/** Sales people: sell and activate printed (offline) tickets. Gate staff use /gate. */
definePageMeta({ layout: 'gate' })
</script>

<template>
  <StaffScannerApp mode="sell" />
</template>
