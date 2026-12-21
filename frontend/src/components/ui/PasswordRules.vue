<script setup>
import { useI18n } from 'vue-i18n'
import { Check, Circle } from 'lucide-vue-next'
import { PASSWORD_RULES } from '@/utils/password'

// Live checklist under a new-password field.
defineProps({ password: { type: String, default: '' } })
const { t } = useI18n()
</script>

<template>
  <ul class="mt-2 grid grid-cols-1 gap-x-4 gap-y-1 text-xs sm:grid-cols-2" aria-live="polite">
    <li
      v-for="rule in PASSWORD_RULES"
      :key="rule.key"
      class="flex items-center gap-1.5 transition-colors"
      :class="rule.test(password) ? 'text-green-700' : 'text-ink-400'"
    >
      <Check v-if="rule.test(password)" class="h-3.5 w-3.5 shrink-0" />
      <Circle v-else class="h-3 w-3 shrink-0" />
      {{ t(`auth.passwordRules.${rule.key}`) }}
    </li>
  </ul>
</template>
