<script setup>
import { useI18n } from 'vue-i18n'
import { CircleAlert, CircleCheck, Info, X } from 'lucide-vue-next'
import { useToast } from '@/composables/useToast'

const { t } = useI18n()
const toast = useToast()

const icons = { success: CircleCheck, error: CircleAlert, info: Info }
const tones = {
  success: 'text-brand-600',
  error: 'text-rose-600',
  info: 'text-sky-600',
}

function runAction(item) {
  item.action?.run()
  toast.remove(item.id)
}
</script>

<template>
  <div
    class="pointer-events-none fixed inset-x-0 bottom-4 z-[70] flex flex-col items-center gap-2 px-4 sm:bottom-6"
    aria-live="polite"
  >
    <TransitionGroup
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="translate-y-2 opacity-0"
      leave-active-class="transition duration-150 ease-in"
      leave-to-class="opacity-0"
    >
      <div
        v-for="item in toast.state.items"
        :key="item.id"
        :role="item.kind === 'error' ? 'alert' : 'status'"
        class="pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-2xl border border-hairline bg-surface px-4 py-3 shadow-pop"
      >
        <component :is="icons[item.kind]" :size="20" class="mt-0.5 shrink-0" :class="tones[item.kind]" />
        <p class="flex-1 text-sm font-medium text-ink-800">{{ item.message }}</p>
        <button
          v-if="item.action"
          type="button"
          class="shrink-0 rounded-lg px-2 py-1 text-sm font-semibold text-brand-700 hover:bg-brand-50"
          @click="runAction(item)"
        >
          {{ item.action.label }}
        </button>
        <button
          type="button"
          class="-mr-1 shrink-0 rounded-lg p-1 text-ink-400 hover:bg-canvas hover:text-ink-700"
          :aria-label="t('errors.dismiss')"
          @click="toast.remove(item.id)"
        >
          <X :size="16" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>
