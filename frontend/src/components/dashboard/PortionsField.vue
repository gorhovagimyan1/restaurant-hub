<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * One question instead of three stock fields: is this item counted, and does
 * it last until someone restocks it (bottles) or start fresh every day (cakes)?
 * Shown only for products in a category that counts portions.
 */
const mode = defineModel('mode', { type: String, required: true }) // none | restock | daily
const left = defineModel('left', { type: [Number, String], default: '' })
const daily = defineModel('daily', { type: [Number, String], default: '' })
const warnAt = defineModel('warnAt', { type: [Number, String], default: '' })

const { t } = useI18n()

const modes = computed(() => [
  { value: 'none', label: t('menuManager.portionsNone') },
  { value: 'restock', label: t('menuManager.portionsRestock') },
  { value: 'daily', label: t('menuManager.portionsDaily') },
])
const hints = {
  none: 'menuManager.portionsNoneHint',
  restock: 'menuManager.portionsRestockHint',
  daily: 'menuManager.portionsDailyHint',
}
const labelClass = 'mb-1 block text-xs font-medium text-ink-500'
</script>

<template>
  <fieldset class="rounded-2xl border border-hairline p-4">
    <legend class="sr-only">{{ t('menuManager.portions') }}</legend>
    <p class="mb-2 text-sm font-semibold text-ink-800" aria-hidden="true">{{ t('menuManager.portions') }}</p>

    <div class="grid gap-1 rounded-xl bg-canvas p-1 sm:grid-cols-3">
      <label
        v-for="m in modes"
        :key="m.value"
        class="cursor-pointer rounded-lg px-3 py-2 text-center text-sm font-medium transition has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-brand-500/25"
        :class="mode === m.value ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'"
      >
        <input v-model="mode" type="radio" name="portions-mode" :value="m.value" class="sr-only" />
        {{ m.label }}
      </label>
    </div>
    <p class="mt-2 text-xs text-ink-500">{{ t(hints[mode]) }}</p>

    <div v-if="mode !== 'none'" class="mt-3 grid grid-cols-2 items-end gap-3">
      <div v-if="mode === 'restock'">
        <label :class="labelClass" for="portions-left">{{ t('menuManager.portionsLeftNow') }}</label>
        <input id="portions-left" v-model="left" type="number" min="0" max="100000" required inputmode="numeric" class="field" />
      </div>
      <div v-else>
        <label :class="labelClass" for="portions-daily">{{ t('menuManager.portionsPerDay') }}</label>
        <input id="portions-daily" v-model="daily" type="number" min="1" max="100000" required inputmode="numeric" class="field" />
      </div>
      <div>
        <label :class="labelClass" for="portions-warn">{{ t('menuManager.lowStockAt') }}</label>
        <input id="portions-warn" v-model="warnAt" type="number" min="0" max="100000" inputmode="numeric" placeholder="5" class="field" />
      </div>
    </div>
  </fieldset>
</template>
