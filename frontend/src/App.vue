<script setup>
import { RouterView } from 'vue-router'
import AppDialog from '@/components/ui/AppDialog.vue'
import AppToasts from '@/components/ui/AppToasts.vue'
</script>

<template>
  <RouterView />
  <AppDialog />
  <AppToasts />
</template>
