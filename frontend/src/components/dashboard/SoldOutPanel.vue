<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { Ban, X } from 'lucide-vue-next'
import * as api from '@/services/dashboard'

/**
 * "Sold out today" for the kitchen and bar screens: whoever runs out of a dish
 * takes it off the guests' menu with one tap. It returns the next morning.
 */
const props = defineProps({
  board: { type: String, required: true }, // kitchen | bar
})

const { t, locale } = useI18n()

const open = ref(false)
const loading = ref(false)
const error = ref(null)
const search = ref('')
const dishes = ref([])
const busy = ref(new Set())

const soldOutCount = computed(() => dishes.value.filter((d) => d.sold_out_today).length)

const groups = computed(() => {
  const q = search.value.trim().toLowerCase()
  const byCategory = new Map()
  for (const dish of dishes.value) {
    if (q && !dish.name.toLowerCase().includes(q)) continue
    if (!byCategory.has(dish.category_id)) byCategory.set(dish.category_id, { id: dish.category_id, name: dish.category, dishes: [] })
    byCategory.get(dish.category_id).dishes.push(dish)
  }
  return [...byCategory.values()]
})

async function load() {
  loading.value = true
  error.value = null
  try {
    dishes.value = await api.getSoldOutList(props.board)
  } catch {
    error.value = t('orders.soldOutError')
  } finally {
    loading.value = false
  }
}

function show() {
  search.value = ''
  open.value = true
  load()
}

async function toggle(dish) {
  if (busy.value.has(dish.id)) return
  busy.value = new Set(busy.value).add(dish.id)
  error.value = null
  try {
    const saved = await api.setSoldOut(dish.id, !dish.sold_out_today)
    dishes.value = dishes.value.map((d) => (d.id === saved.id ? { ...d, sold_out_today: saved.sold_out_today } : d))
  } catch {
    error.value = t('orders.soldOutError')
  } finally {
    const rest = new Set(busy.value)
    rest.delete(dish.id)
    busy.value = rest
  }
}

// The number on the button is useful without opening the list.
onMounted(load)
watch(locale, load)
</script>

<template>
  <button
    type="button"
    class="flex items-center gap-1.5 rounded-full border border-stone-600 px-3 py-1.5 text-sm font-medium text-stone-300 hover:bg-stone-800"
    @click="show"
  >
    <Ban :size="15" /> {{ t('orders.soldOutToday') }}
    <span v-if="soldOutCount" class="rounded-full bg-red-500 px-1.5 text-xs font-bold tabular-nums text-white">{{ soldOutCount }}</span>
  </button>

  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-end justify-center bg-black/70 sm:items-center sm:p-4"
      role="dialog"
      aria-modal="true"
      :aria-label="t('orders.soldOutToday')"
      @click.self="open = false"
      @keydown.esc="open = false"
    >
      <div class="flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden rounded-t-2xl bg-stone-900 text-stone-100 shadow-2xl ring-1 ring-stone-700 sm:rounded-2xl">
        <header class="border-b border-stone-700 p-4">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-lg font-bold">{{ t('orders.soldOutToday') }}</h2>
            <button type="button" class="rounded-lg p-2 text-stone-400 hover:bg-stone-800 hover:text-white" :aria-label="t('common.close')" @click="open = false">
              <X :size="20" />
            </button>
          </div>
          <p class="mt-1 text-sm text-stone-400">{{ t('orders.soldOutHint') }}</p>
          <input
            v-if="dishes.length > 8"
            v-model="search"
            :placeholder="t('menuManager.search')"
            class="mt-3 w-full rounded-xl border border-stone-600 bg-stone-800 px-3 py-2.5 text-base text-white outline-none placeholder:text-stone-500 focus:border-brand-400"
          />
        </header>

        <div class="min-h-0 flex-1 overflow-y-auto px-4 pb-4">
          <p v-if="error" class="mt-4 rounded-xl bg-red-500/20 px-4 py-3 text-sm text-red-300" role="alert">{{ error }}</p>
          <p v-if="loading && !dishes.length" class="py-10 text-center text-sm text-stone-400">{{ t('common.loading') }}</p>
          <p v-else-if="!groups.length && !error" class="py-10 text-center text-sm text-stone-400">{{ t('orders.soldOutNone') }}</p>

          <section v-for="group in groups" :key="group.id">
            <h3 class="pb-1 pt-4 text-xs font-semibold uppercase tracking-wide text-stone-400">{{ group.name }}</h3>
            <ul class="space-y-1.5">
              <li v-for="dish in group.dishes" :key="dish.id">
                <button
                  type="button"
                  class="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition disabled:opacity-60"
                  :class="dish.sold_out_today ? 'bg-red-500/20 ring-1 ring-red-500/50' : 'bg-stone-800 hover:bg-stone-700'"
                  :aria-pressed="dish.sold_out_today"
                  :disabled="busy.has(dish.id)"
                  @click="toggle(dish)"
                >
                  <span class="min-w-0 text-base font-semibold" :class="dish.sold_out_today ? 'text-red-200' : 'text-white'">{{ dish.name }}</span>
                  <span
                    class="shrink-0 rounded-full px-2.5 py-1 text-xs font-bold"
                    :class="dish.sold_out_today ? 'bg-red-500 text-white' : 'bg-stone-700 text-stone-300'"
                  >
                    {{ dish.sold_out_today ? t('orders.soldOutState') : t('orders.onSale') }}
                  </span>
                </button>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </div>
  </Teleport>
</template>
