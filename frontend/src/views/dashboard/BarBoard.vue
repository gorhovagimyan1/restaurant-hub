<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/i18n'
import { Bell, BellOff, Check, GlassWater } from 'lucide-vue-next'
import { useOrdersStore } from '@/stores/orders'
import StockAlertsBanner from '@/components/dashboard/StockAlertsBanner.vue'
import SoldOutPanel from '@/components/dashboard/SoldOutPanel.vue'
import UndoBar from '@/components/dashboard/UndoBar.vue'
import { useChime } from '@/composables/useChime'
import { useTicketClock } from '@/composables/useTicketClock'
import { useUndo } from '@/composables/useUndo'

// Drinks to make. Finished ones move to the waiter display.
const { t } = useI18n()
const store = useOrdersStore()
const { kitchen, loading, error, actionError, freshIds, lastUpdated } = storeToRefs(store)
const { soundOn, chime } = useChime()
const { elapsed, urgencyClass } = useTicketClock()
const { pending, run, undo } = useUndo()

const oldestFirst = computed(() =>
  [...kitchen.value].sort((a, b) => new Date(a.created_at) - new Date(b.created_at)),
)

const isToMake = (i) => i.prep_station === 'bar' && ['pending', 'preparing'].includes(i.status)

// One ticket per order, holding only the drinks still to be made.
const toMake = computed(() =>
  oldestFirst.value
    .map((order) => ({ order, items: order.items.filter(isToMake) }))
    .filter((ticket) => ticket.items.length),
)

// "3× Mojito": the same drinks across tickets, to make together.
const totals = computed(() => {
  const counts = new Map()
  for (const { items } of toMake.value) {
    for (const i of items) counts.set(i.product_name, (counts.get(i.product_name) || 0) + i.quantity)
  }
  return [...counts].map(([name, quantity]) => ({ name, quantity })).sort((a, b) => b.quantity - a.quantity)
})

// Chime for new drinks to make.
const seen = new Set()
let primed = false
watch(
  [toMake, lastUpdated],
  () => {
    if (!lastUpdated.value) return
    const ids = toMake.value.flatMap(({ items }) => items.map((i) => i.id))
    const isNew = ids.some((id) => !seen.has(id))
    ids.forEach((id) => seen.add(id))
    if (primed && isNew) chime()
    primed = true
  },
  { immediate: true },
)

const lastUpdatedLabel = computed(() =>
  lastUpdated.value ? lastUpdated.value.toLocaleTimeString(intlLocale()) : '—',
)

const tableName = (order) => order.table?.name || t('orders.table')

function markDone(order, item) {
  store.acknowledge(order.id)
  run(`${tableName(order)}: ${item.quantity}× ${item.product_name} · ${t('orders.itemStatus.ready')}`, (hold) =>
    store.advance(order, 'ready', 'bar', [item.id], { hold }),
  )
}

onMounted(() => store.start())
onBeforeUnmount(() => store.stop())
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-stone-400">
        {{ t('orders.kitchenSummary', { tickets: t('orders.activeTickets', toMake.length), time: lastUpdatedLabel }) }}
        <span v-if="loading" class="text-stone-500">· {{ t('orders.refreshing') }}</span>
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <SoldOutPanel board="bar" />
        <button
          class="flex items-center gap-1.5 rounded-full border border-stone-600 px-3 py-1.5 text-sm font-medium text-stone-300 hover:bg-stone-800"
          @click="soundOn = !soundOn"
        >
          <component :is="soundOn ? Bell : BellOff" :size="15" />
          {{ soundOn ? t('orders.soundOn') : t('orders.soundOff') }}
        </button>
      </div>
    </div>

    <p v-if="error" class="mb-4 rounded-xl bg-red-500/20 px-4 py-3 text-sm text-red-300">{{ error }}</p>
    <p v-if="actionError" class="mb-4 rounded-xl bg-red-500/20 px-4 py-3 text-sm text-red-300" role="alert">{{ actionError }}</p>

    <StockAlertsBanner dark />

    <div
      v-if="!loading && !toMake.length"
      class="mt-6 rounded-2xl border border-dashed border-stone-700 px-6 py-20 text-center"
    >
      <GlassWater :size="48" class="mx-auto text-stone-600" />
      <h3 class="mt-3 text-lg font-semibold text-stone-200">{{ t('orders.noBarTickets') }}</h3>
      <p class="mt-1 text-sm text-stone-400">{{ t('orders.noBarTicketsHint') }}</p>
    </div>

    <template v-else>
      <ul v-if="toMake.length > 1" class="mb-3 flex flex-wrap gap-2">
        <li
          v-for="drink in totals"
          :key="drink.name"
          class="rounded-full bg-stone-800 px-3 py-1 text-sm font-medium text-stone-200"
        >
          <span class="font-bold text-brand-400">{{ drink.quantity }}×</span> {{ drink.name }}
        </li>
      </ul>

      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <article
          v-for="{ order, items } in toMake"
          :key="order.id"
          class="rounded-2xl bg-stone-800 p-4"
          :class="[urgencyClass(order), { 'animate-pulse': freshIds.has(order.id) }]"
        >
          <header class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-xl font-bold leading-tight text-white">{{ order.table?.name || t('orders.table') }}</p>
              <p class="text-xs text-stone-400">{{ order.order_number }}</p>
            </div>
            <span class="shrink-0 rounded-full bg-stone-700 px-2.5 py-1 text-sm font-semibold tabular-nums text-stone-100">
              ⏱ {{ elapsed(order) }}
            </span>
          </header>
          <ul class="mt-3 divide-y divide-stone-700 border-t border-stone-700">
            <li v-for="item in items" :key="item.id" class="flex items-center justify-between gap-3 py-2.5 last:pb-0">
              <div class="min-w-0">
                <p class="text-lg font-semibold leading-snug text-white">
                  <span class="text-brand-400">{{ item.quantity }}×</span> {{ item.product_name }}
                </p>
                <p v-if="item.notes" class="text-sm font-medium italic text-brand-300">“{{ item.notes }}”</p>
              </div>
              <button
                class="flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg bg-emerald-600 px-4 text-sm font-bold text-white transition hover:bg-emerald-500"
                @click="markDone(order, item)"
              >
                <Check :size="16" /> {{ t('orders.drinkDone') }}
              </button>
            </li>
          </ul>
        </article>
      </div>
    </template>

    <UndoBar :pending="pending" @undo="undo" />
  </div>
</template>
