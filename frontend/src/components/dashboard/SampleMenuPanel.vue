<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { Sparkles, Trash2 } from 'lucide-vue-next'
import { getOnboarding, addSampleMenu, removeSampleMenu } from '@/services/dashboard'
import { useDashboardStore } from '@/stores/dashboard'
import { useDialog } from '@/composables/useDialog'
import { useToast } from '@/composables/useToast'

// On the menu page: offers the example menu while the menu is empty, and
// once it's in, a banner to take it out again.
const props = defineProps({
  empty: { type: Boolean, default: false },
})

const { t } = useI18n()
const dashboard = useDashboardStore()
const { confirm } = useDialog()
const toast = useToast()

const hasSample = ref(false)
const busy = ref(false)

const offer = computed(() => props.empty && !hasSample.value)

async function load() {
  try {
    hasSample.value = (await getOnboarding()).has_sample_menu
  } catch {
    hasSample.value = false
  }
}

async function reloadMenu() {
  dashboard.resetMenu()
  await dashboard.init()
}

async function add() {
  busy.value = true
  try {
    hasSample.value = (await addSampleMenu()).has_sample_menu
    await reloadMenu()
    toast.success(t('onboarding.sample.added'))
  } catch (err) {
    toast.error(err?.response?.data?.message || t('errors.unexpected'))
  } finally {
    busy.value = false
  }
}

async function remove() {
  if (!(await confirm({ message: t('onboarding.sample.removeConfirm'), danger: true, confirmText: t('onboarding.sample.remove') }))) return
  busy.value = true
  try {
    hasSample.value = (await removeSampleMenu()).has_sample_menu
    await reloadMenu()
    toast.success(t('onboarding.sample.removed'))
  } catch (err) {
    toast.error(err?.response?.data?.message || t('errors.unexpected'))
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div v-if="offer" class="mb-4 flex flex-col gap-4 rounded-2xl border border-brand-200 bg-gradient-to-br from-brand-50 to-surface p-5 sm:flex-row sm:items-center">
    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-accent-500 text-white">
      <Sparkles :size="20" />
    </span>
    <div class="min-w-0 flex-1">
      <p class="font-bold text-ink-900">{{ t('onboarding.sample.emptyTitle') }}</p>
      <p class="text-sm text-ink-600">{{ t('onboarding.sample.emptyText') }}</p>
    </div>
    <button
      type="button"
      class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-xl bg-gradient-to-br from-brand-500 to-accent-500 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:-translate-y-0.5 disabled:opacity-60 sm:self-auto"
      :disabled="busy"
      @click="add"
    >
      <Sparkles :size="16" /> {{ busy ? t('onboarding.sample.adding') : t('onboarding.sample.use') }}
    </button>
  </div>

  <div v-else-if="hasSample" class="mb-4 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50/70 px-4 py-3 sm:flex-row sm:items-center">
    <Sparkles :size="18" class="hidden shrink-0 text-amber-600 sm:block" />
    <div class="min-w-0 flex-1">
      <p class="text-sm font-semibold text-amber-900">{{ t('onboarding.sample.bannerTitle') }}</p>
      <p class="text-sm text-amber-800/90">{{ t('onboarding.sample.bannerText') }}</p>
    </div>
    <button
      type="button"
      class="inline-flex shrink-0 items-center gap-1.5 self-start rounded-xl border border-amber-300 bg-surface px-3 py-2 text-sm font-semibold text-amber-900 transition hover:bg-amber-100 disabled:opacity-60 sm:self-auto"
      :disabled="busy"
      @click="remove"
    >
      <Trash2 :size="15" /> {{ t('onboarding.sample.remove') }}
    </button>
  </div>
</template>
