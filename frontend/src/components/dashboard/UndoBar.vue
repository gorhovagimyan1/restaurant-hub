<script setup>
import { useI18n } from 'vue-i18n'
import { Undo2 } from 'lucide-vue-next'

// The "take that back" bar for a board using useUndo().
defineProps({ pending: { type: Object, default: null } })
defineEmits(['undo'])
const { t } = useI18n()
</script>

<template>
  <!-- The spacer keeps the last card clear of the bar -->
  <div v-if="pending">
    <div class="h-20" />
    <div class="pointer-events-none fixed inset-x-0 bottom-4 z-40 flex justify-center px-4" role="status">
      <div class="pointer-events-auto flex max-w-full items-center gap-3 rounded-xl bg-stone-100 py-1.5 pl-4 pr-1.5 text-stone-900 shadow-lg">
        <span class="min-w-0 truncate text-sm font-medium">{{ pending.label }}</span>
        <button
          class="flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg bg-stone-900 px-4 text-sm font-bold text-white transition hover:bg-stone-700"
          @click="$emit('undo')"
        >
          <Undo2 :size="16" /> {{ t('orders.undo') }}
        </button>
      </div>
    </div>
  </div>
</template>
