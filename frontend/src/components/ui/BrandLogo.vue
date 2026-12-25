<script setup>
import { computed } from 'vue'
import logo from '@/assets/brand/logo.svg'
import logoWhite from '@/assets/brand/logo-white.svg'
import mark from '@/assets/brand/mark.svg'

// The OrderRest logo: a serving dish and a QR code. Size it with a height
// class (h-9); the QR part turns to mush much below that.
const props = defineProps({
  // full: symbol and name; white: the same for dark or green backgrounds;
  // mark: the symbol alone, next to text that already says the name.
  variant: { type: String, default: 'full' },
})

const src = computed(() => ({ full: logo, white: logoWhite, mark })[props.variant])
</script>

<template>
  <img :src="src" :alt="variant === 'mark' ? '' : 'OrderRest'" class="w-auto shrink-0" />
</template>
