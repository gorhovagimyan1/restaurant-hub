<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDialogState } from '@/composables/useDialog'

const { t } = useI18n()
const { state, accept, dismiss } = useDialogState()

const confirmButton = ref(null)
let previousFocus = null

const title = computed(
  () => state.title || (state.kind === 'confirm' ? t('common.areYouSure') : ''),
)
const confirmLabel = computed(
  () => state.confirmText || (state.kind === 'confirm' ? t('common.confirm') : t('common.ok')),
)
const cancelLabel = computed(() => state.cancelText || t('common.cancel'))

watch(
  () => state.open,
  async (open) => {
    if (open) {
      window.addEventListener('keydown', onKeydown)
      previousFocus = document.activeElement
      await nextTick()
      confirmButton.value?.focus()
    } else {
      window.removeEventListener('keydown', onKeydown)
      previousFocus?.focus?.()
      previousFocus = null
    }
  },
)

function onKeydown(e) {
  if (e.key === 'Escape') {
    e.preventDefault()
    dismiss()
  }
}
</script>

<template>
  <Transition
    enter-active-class="transition duration-150 ease-out"
    enter-from-class="opacity-0"
    leave-active-class="transition duration-100 ease-in"
    leave-to-class="opacity-0"
  >
    <div
      v-if="state.open"
      class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 p-4"
      @click.self="dismiss"
    >
      <div
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="title ? 'app-dialog-title' : undefined"
        aria-describedby="app-dialog-message"
        class="w-full max-w-sm rounded-2xl bg-white p-5 shadow-xl"
      >
        <h2 v-if="title" id="app-dialog-title" class="text-lg font-bold text-ink-900">
          {{ title }}
        </h2>
        <p id="app-dialog-message" class="mt-1.5 whitespace-pre-line text-sm text-ink-600">
          {{ state.message }}
        </p>

        <div class="mt-5 flex justify-end gap-2">
          <button
            v-if="state.kind === 'confirm'"
            type="button"
            class="rounded-xl border border-hairline-strong px-4 py-2.5 text-sm font-medium text-ink-700 transition hover:bg-canvas"
            @click="dismiss"
          >
            {{ cancelLabel }}
          </button>
          <button
            ref="confirmButton"
            type="button"
            class="rounded-xl px-5 py-2.5 text-sm font-semibold text-white transition"
            :class="state.danger ? 'bg-red-600 hover:bg-red-700' : 'bg-brand-500 hover:bg-brand-600'"
            @click="accept"
          >
            {{ confirmLabel }}
          </button>
        </div>
      </div>
    </div>
  </Transition>
</template>
