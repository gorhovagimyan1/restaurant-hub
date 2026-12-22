<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowRight, Check, ChefHat, PartyPopper, QrCode, Rocket, Smartphone, Sparkles, UtensilsCrossed, X } from 'lucide-vue-next'
import { getOnboarding, markOnboarding, addSampleMenu } from '@/services/dashboard'
import { useDashboardStore } from '@/stores/dashboard'
import { useToast } from '@/composables/useToast'
import { useDialog } from '@/composables/useDialog'

// "Get your restaurant ready" on the overview: four steps that tick
// themselves off from the restaurant's data, until the owner hides it.
const { t } = useI18n()
const { confirm } = useDialog()
const toast = useToast()
const dashboard = useDashboardStore()
const addingSample = ref(false)

const state = ref(null)
const hiding = ref(false)

const visible = computed(() => state.value && !state.value.dismissed)
const allDone = computed(() => state.value && state.value.completed === state.value.total)
const percent = computed(() => (state.value ? Math.round((state.value.completed / state.value.total) * 100) : 0))

const steps = computed(() => {
  const s = state.value
  if (!s) return []
  const testUrl = s.test_table_token ? `/t/${s.test_table_token}` : null
  return [
    { key: 'menu', icon: UtensilsCrossed, to: { name: 'dashboard-menu' } },
    { key: 'tables', icon: ChefHat, to: { name: 'dashboard-tables' } },
    { key: 'qr', icon: QrCode, to: { name: 'dashboard-tables' } },
    // Opens the guest menu of their first table in a new tab; until a table
    // exists the step points to the tables page instead.
    { key: 'order', icon: Smartphone, href: testUrl, to: testUrl ? null : { name: 'dashboard-tables' } },
  ].map((step) => ({ ...step, done: !!s.steps[step.key] }))
})

// The first unfinished step gets the highlighted button.
const nextKey = computed(() => steps.value.find((s) => !s.done)?.key)

async function load() {
  try {
    state.value = await getOnboarding()
  } catch {
    state.value = null // the checklist is a helper: never block the overview
  }
}

async function hide() {
  if (!allDone.value && !(await confirm({ message: t('onboarding.hideConfirm') }))) return
  hiding.value = true
  try {
    state.value = await markOnboarding('dismissed')
  } catch {
    /* the global error note explains it */
  } finally {
    hiding.value = false
  }
}

// Step 1 shortcut: fill the menu with the example dishes.
async function useSample() {
  addingSample.value = true
  try {
    state.value = await addSampleMenu()
    dashboard.resetMenu() // the menu page loads the new categories fresh
    toast.success(t('onboarding.sample.added'))
  } catch (err) {
    toast.error(err?.response?.data?.message || t('errors.unexpected'))
  } finally {
    addingSample.value = false
  }
}

onMounted(load)
defineExpose({ reload: load })
</script>

<template>
  <section v-if="visible" class="card overflow-hidden">
    <!-- All four done: a short well-done, then it can go. -->
    <div v-if="allDone" class="flex items-center gap-4 bg-gradient-to-br from-brand-50 to-surface p-5">
      <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-accent-500 text-white">
        <PartyPopper :size="20" />
      </span>
      <div class="min-w-0 flex-1">
        <h2 class="font-bold text-ink-900">{{ t('onboarding.doneTitle') }}</h2>
        <p class="text-sm text-ink-500">{{ t('onboarding.doneText') }}</p>
      </div>
      <button type="button" class="btn-ghost rounded-xl px-3.5 py-2 text-sm font-medium" :disabled="hiding" @click="hide">
        {{ t('onboarding.hide') }}
      </button>
    </div>

    <template v-else>
      <header class="flex items-start gap-4 border-b border-hairline p-5">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-[0_8px_18px_-8px_rgb(5_150_105/0.8)]">
          <Rocket :size="20" />
        </span>
        <div class="min-w-0 flex-1">
          <h2 class="font-bold text-ink-900">{{ t('onboarding.title') }}</h2>
          <p class="text-sm text-ink-500">{{ t('onboarding.subtitle') }}</p>
          <div class="mt-3 flex items-center gap-3">
            <div class="h-2 max-w-xs flex-1 overflow-hidden rounded-full bg-canvas">
              <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-accent-500 transition-all duration-500" :style="{ width: `${percent}%` }"></div>
            </div>
            <span class="text-xs font-semibold text-ink-500">
              {{ t('onboarding.progress', { done: state.completed, total: state.total }) }}
            </span>
          </div>
        </div>
        <button
          type="button"
          class="-mr-1 -mt-1 rounded-lg p-1.5 text-ink-400 transition hover:bg-canvas hover:text-ink-700"
          :aria-label="t('onboarding.hide')"
          :title="t('onboarding.hide')"
          :disabled="hiding"
          @click="hide"
        >
          <X :size="18" />
        </button>
      </header>

      <ol class="divide-y divide-hairline">
        <li v-for="(step, i) in steps" :key="step.key" class="flex items-start gap-4 px-5 py-4 sm:items-center" :class="step.done && 'bg-canvas/40'">
          <span
            class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-sm font-bold"
            :class="step.done ? 'bg-brand-500 text-white' : step.key === nextKey ? 'bg-brand-50 text-brand-700 ring-2 ring-brand-200' : 'bg-canvas text-ink-400'"
          >
            <Check v-if="step.done" :size="17" :stroke-width="3" />
            <template v-else>{{ i + 1 }}</template>
          </span>
          <!-- Phones: the button sits under the text; wider: to its right. -->
          <div class="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
          <div class="min-w-0 flex-1">
            <p class="font-semibold" :class="step.done ? 'text-ink-400 line-through decoration-ink-300' : 'text-ink-900'">
              {{ t(`onboarding.steps.${step.key}.title`) }}
            </p>
            <p v-if="!step.done" class="mt-0.5 text-sm text-ink-500">{{ t(`onboarding.steps.${step.key}.text`) }}</p>
            <button
              v-if="step.key === 'menu' && !step.done"
              type="button"
              class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800 disabled:opacity-60"
              :disabled="addingSample"
              @click="useSample"
            >
              <Sparkles :size="15" /> {{ addingSample ? t('onboarding.sample.adding') : t('onboarding.sample.use') }}
            </button>
          </div>
          <template v-if="!step.done">
            <a
              v-if="step.href"
              :href="step.href"
              target="_blank"
              rel="noopener"
              class="shrink-0 items-center gap-1.5 self-start rounded-xl sm:self-auto px-3.5 py-2 text-sm font-semibold transition sm:inline-flex"
              :class="step.key === nextKey ? 'inline-flex bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-sm hover:-translate-y-0.5' : 'hidden text-brand-700 hover:bg-brand-50'"
            >
              {{ t(`onboarding.steps.${step.key}.action`) }} <ArrowRight :size="15" />
            </a>
            <RouterLink
              v-else
              :to="step.to"
              class="shrink-0 items-center gap-1.5 self-start rounded-xl sm:self-auto px-3.5 py-2 text-sm font-semibold transition sm:inline-flex"
              :class="step.key === nextKey ? 'inline-flex bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-sm hover:-translate-y-0.5' : 'hidden text-brand-700 hover:bg-brand-50'"
            >
              {{ t(`onboarding.steps.${step.key}.action`) }} <ArrowRight :size="15" />
            </RouterLink>
          </template>
          </div>
        </li>
      </ol>
    </template>
  </section>
</template>
