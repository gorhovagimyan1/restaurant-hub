<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { Boxes, X } from 'lucide-vue-next'
import { useDashboardStore } from '@/stores/dashboard'
import * as api from '@/services/dashboard'

/**
 * Restocking: "24 arrived" goes in the Add box and is put on top of whatever
 * is left by then. The "left" number is only edited to correct a miscount.
 * Lists only categories that count portions.
 */
const emit = defineEmits(['close'])

const { t } = useI18n()
const dashboard = useDashboardStore()

const loading = ref(true)
const saving = ref(false)
const error = ref(null)
const search = ref('')

const products = ref([])
// id -> { left, add }; left '' = not counted
const rows = reactive({})
const original = {}

const countingCategories = computed(() => dashboard.categories.filter((c) => c.counts_stock))

onMounted(async () => {
  try {
    const counting = new Set(countingCategories.value.map((c) => c.id))
    products.value = (await api.getProducts()).filter((p) => counting.has(p.category_id))
    for (const p of products.value) {
      original[p.id] = p.stock_quantity ?? ''
      rows[p.id] = { left: original[p.id], add: '' }
    }
  } catch {
    error.value = t('menuManager.loadError')
  } finally {
    loading.value = false
  }
})

const groups = computed(() => {
  const q = search.value.trim().toLowerCase()
  return countingCategories.value
    .map((category) => ({
      category,
      products: products.value.filter(
        (p) => p.category_id === category.id && (!q || p.name.toLowerCase().includes(q)),
      ),
    }))
    .filter((group) => group.products.length)
})

const leftChanged = (p) => String(rows[p.id].left) !== String(original[p.id])
const changed = computed(() => products.value.filter((p) => leftChanged(p) || Number(rows[p.id].add) > 0))

const total = (p) => Number(rows[p.id].left || 0) + Number(rows[p.id].add || 0)

async function save() {
  error.value = null
  saving.value = true
  try {
    await dashboard.saveStock(
      changed.value.map((p) => {
        const { left, add } = rows[p.id]
        return {
          id: p.id,
          // Sent only when corrected by hand, so sales made while this window
          // was open still count.
          ...(leftChanged(p) ? { stock_quantity: left === '' ? null : Number(left) } : {}),
          ...(Number(add) > 0 ? { add: Number(add) } : {}),
        }
      }),
    )
    emit('close')
  } catch (err) {
    error.value = err?.response?.data?.message || t('menuManager.stockError')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div
    class="fixed inset-0 z-50 flex items-end justify-center bg-ink-900/50 backdrop-blur-[2px] sm:items-center sm:p-4"
    @click.self="emit('close')"
  >
    <form
      class="flex max-h-[94vh] w-full max-w-xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:max-h-[90vh] sm:rounded-2xl"
      @submit.prevent="save"
    >
      <header class="border-b border-hairline px-5 py-4 sm:px-6">
        <div class="flex items-center justify-between gap-3">
          <h2 class="text-lg font-semibold tracking-tight text-ink-900">{{ t('menuManager.stockTitle') }}</h2>
          <button
            type="button"
            class="-mr-1.5 rounded-lg p-1.5 text-ink-400 transition hover:bg-canvas hover:text-ink-700"
            :aria-label="t('common.cancel')"
            @click="emit('close')"
          >
            <X :size="18" />
          </button>
        </div>
        <p class="mt-1 text-sm text-ink-500">{{ t('menuManager.stockIntro') }}</p>
        <input
          v-if="products.length > 8"
          v-model="search"
          :placeholder="t('menuManager.search')"
          class="field mt-3"
          @keydown.enter.prevent
        />
      </header>

      <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-3 sm:px-6">
        <p v-if="loading" class="py-10 text-center text-sm text-ink-400">{{ t('common.loading') }}</p>

        <div v-else-if="!products.length && !error" class="py-10 text-center">
          <Boxes :size="32" class="mx-auto text-ink-300" />
          <p class="mt-3 text-sm font-semibold text-ink-800">{{ t('menuManager.stockEmpty') }}</p>
          <p class="mx-auto mt-1 max-w-sm text-sm text-ink-500">{{ t('menuManager.stockEmptyHint') }}</p>
        </div>

        <p v-else-if="!groups.length && !error" class="py-10 text-center text-sm text-ink-400">
          {{ t('menuManager.nothingToShow') }}
        </p>

        <section v-for="group in groups" v-else :key="group.category.id">
          <div class="flex items-end gap-2 pb-1 pt-4 text-xs font-medium text-ink-400">
            <h3 class="min-w-0 flex-1 truncate font-semibold text-ink-600">{{ group.category.name }}</h3>
            <span class="w-20 text-center">{{ t('menuManager.stockLeft') }}</span>
            <span class="w-20 text-center">{{ t('menuManager.stockAdd') }}</span>
          </div>
          <ul class="divide-y divide-hairline">
            <li v-for="p in group.products" :key="p.id" class="flex items-center gap-2 py-2">
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-ink-800">{{ p.name }}</p>
                <p v-if="Number(rows[p.id].add) > 0" class="text-xs font-medium text-brand-700">
                  {{ t('menuManager.stockTotal', { n: total(p) }) }}
                </p>
                <p v-else-if="p.daily_stock" class="truncate text-xs text-ink-400">
                  {{ t('menuManager.stockDaily', { n: p.daily_stock }) }}
                </p>
                <p v-else-if="rows[p.id].left === ''" class="text-xs text-ink-400">{{ t('menuManager.notTracked') }}</p>
              </div>
              <input
                v-model="rows[p.id].left"
                type="number"
                min="0"
                max="100000"
                inputmode="numeric"
                placeholder="—"
                class="field w-20 shrink-0 text-center"
                :aria-label="`${p.name}: ${t('menuManager.stockLeft')}`"
              />
              <input
                v-model="rows[p.id].add"
                type="number"
                min="0"
                max="100000"
                inputmode="numeric"
                placeholder="+"
                class="field w-20 shrink-0 text-center"
                :aria-label="`${p.name}: ${t('menuManager.stockAdd')}`"
              />
            </li>
          </ul>
        </section>
      </div>

      <footer class="border-t border-hairline bg-white px-5 py-3 sm:px-6">
        <p v-if="error" class="mb-3 rounded-xl bg-red-50 px-3 py-2 text-sm text-red-600" role="alert">{{ error }}</p>
        <div class="flex items-center justify-end gap-2">
          <span v-if="changed.length" class="mr-auto text-xs text-ink-400">{{ t('menuManager.changed', { n: changed.length }) }}</span>
          <button type="button" class="btn-ghost rounded-xl px-4 py-2 text-sm font-medium" @click="emit('close')">
            {{ t('common.cancel') }}
          </button>
          <button
            type="submit"
            :disabled="saving || !changed.length"
            class="btn-brand rounded-xl px-5 py-2 text-sm font-semibold disabled:opacity-60"
          >
            {{ saving ? t('menuManager.saving') : t('menuManager.saveStock') }}
          </button>
        </div>
      </footer>
    </form>
  </div>
</template>
