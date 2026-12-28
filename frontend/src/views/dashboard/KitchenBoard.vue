<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/i18n'
import { Bell, BellOff, ConciergeBell, CookingPot, Check } from 'lucide-vue-next'
import { useOrdersStore } from '@/stores/orders'
import StockAlertsBanner from '@/components/dashboard/StockAlertsBanner.vue'
import SoldOutPanel from '@/components/dashboard/SoldOutPanel.vue'
import UndoBar from '@/components/dashboard/UndoBar.vue'
import { useChime } from '@/composables/useChime'
import { useTicketClock } from '@/composables/useTicketClock'
import { useUndo } from '@/composables/useUndo'
import { nextItemStep, onBoard } from '@/utils/orderStatus'

const { t } = useI18n()
const store = useOrdersStore()
const { kitchen, loading, error, actionError, freshIds, lastUpdated } = storeToRefs(store)

const { soundOn, chime } = useChime()
const { elapsed, urgencyClass } = useTicketClock()
const { pending, run, undo } = useUndo()

const TO_COOK = ['pending', 'preparing']

// This board's items of an order (cancelled ones are not work).
function boardItems(order) {
  return order.items.filter((i) => i.status !== 'cancelled' && onBoard(i, 'kitchen'))
}

// Orders with something still to cook, oldest first so nothing waits too long.
// The cooks' work ends at "ready"; from there the waiter display takes over.
const tickets = computed(() =>
  kitchen.value
    .map((order) => ({ ...order, items: boardItems(order) }))
    .filter((order) => order.items.some((i) => TO_COOK.includes(i.status)))
    .sort((a, b) => new Date(a.created_at) - new Date(b.created_at)),
)

// Tables whose dishes stand ready but haven't been picked up yet, so a cook
// notices food getting cold.
const waiting = computed(() => {
  const tables = new Map()
  for (const order of kitchen.value) {
    const n = boardItems(order).filter((i) => i.status === 'ready').reduce((sum, i) => sum + i.quantity, 0)
    if (!n) continue
    const key = order.table?.id ?? `order-${order.id}`
    const entry = tables.get(key) || { key, name: order.table?.name || t('orders.table'), dishes: 0 }
    entry.dishes += n
    tables.set(key, entry)
  }
  return [...tables.values()]
})

function readyCount(order) {
  return order.items.filter((i) => !TO_COOK.includes(i.status)).length
}

// Chime only for new orders with something for this board.
watch(freshIds, (ids) => {
  if (tickets.value.some((order) => ids.has(order.id))) chime()
})

const lastUpdatedLabel = computed(() =>
  lastUpdated.value ? lastUpdated.value.toLocaleTimeString(intlLocale()) : '—',
)

const step = nextItemStep

// "Ready" sends the waiter to the pass, so it can be taken back for a moment.
function markReady(order, items) {
  store.acknowledge(order.id)
  const dishes = items.map((i) => `${i.quantity}× ${i.product_name}`).join(', ')
  run(`${order.table?.name || t('orders.table')}: ${dishes} · ${t('orders.itemStatus.ready')}`, (hold) =>
    store.advance(order, 'ready', 'kitchen', items.map((i) => i.id), { hold }),
  )
}

async function advanceItem(order, item) {
  const { next } = step(item.status)
  if (next === 'ready') return markReady(order, [item])
  try {
    await store.advanceItem(order, item, next)
    store.acknowledge(order.id)
  } catch {
    // resurfaces on the next poll
  }
}

const toCook = (order) => order.items.filter((i) => TO_COOK.includes(i.status))

onMounted(() => store.start())
onBeforeUnmount(() => store.stop())
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-stone-400">
        {{ t('orders.kitchenSummary', { tickets: t('orders.activeTickets', tickets.length), time: lastUpdatedLabel }) }}
        <span v-if="loading" class="text-stone-500">· {{ t('orders.refreshing') }}</span>
      </p>
      <div class="flex flex-wrap items-center gap-2">
        <SoldOutPanel board="kitchen" />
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

    <!-- Items running low or out -->
    <StockAlertsBanner dark />

    <!-- Cooked, not picked up yet -->
    <section v-if="waiting.length" class="mb-4 rounded-2xl bg-emerald-950/40 px-4 py-3 ring-1 ring-emerald-500/30">
      <h2 class="flex items-center gap-2 text-sm font-semibold text-emerald-300">
        <ConciergeBell :size="16" /> {{ t('orders.waitingForWaiter') }}
      </h2>
      <ul class="mt-2 flex flex-wrap gap-2">
        <li v-for="table in waiting" :key="table.key" class="rounded-full bg-stone-800 px-3 py-1 text-sm font-medium text-stone-200">
          {{ table.name }} <span class="text-stone-400">· {{ t('orders.dishCount', table.dishes) }}</span>
        </li>
      </ul>
    </section>

    <div
      v-if="!loading && !tickets.length"
      class="mt-6 rounded-2xl border border-dashed border-stone-700 px-6 py-20 text-center"
    >
      <CookingPot :size="48" class="mx-auto text-stone-600" />
      <h3 class="mt-3 text-lg font-semibold text-stone-200">
        {{ t('orders.noTickets') }}
      </h3>
      <p class="mt-1 text-sm text-stone-400">
        {{ t('orders.noTicketsHint') }}
      </p>
    </div>

    <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
      <article
        v-for="order in tickets"
        :key="order.id"
        class="rounded-2xl bg-stone-800 p-4"
        :class="[urgencyClass(order), { 'animate-pulse': freshIds.has(order.id) }]"
      >
        <header class="flex items-start justify-between gap-2 border-b border-stone-700 pb-3">
          <div>
            <p class="text-xl font-bold leading-tight text-white">{{ order.table?.name || t('orders.table') }}</p>
            <p class="text-xs text-stone-400">{{ order.order_number }}</p>
          </div>
          <div class="text-right">
            <span class="rounded-full bg-stone-700 px-2.5 py-1 text-sm font-semibold text-stone-100 tabular-nums">
              ⏱ {{ elapsed(order) }}
            </span>
            <p class="mt-1 text-xs text-stone-400">{{ t('orders.readyCount', { done: readyCount(order), total: order.items.length }) }}</p>
          </div>
        </header>

        <ul class="mt-3 space-y-2.5">
          <li
            v-for="item in order.items"
            :key="item.id"
            class="flex items-center justify-between gap-3"
            :class="{ 'opacity-45': !step(item.status) }"
          >
            <div class="min-w-0">
              <p class="text-base font-semibold leading-snug text-white">
                <span class="text-brand-400">{{ item.quantity }}×</span> {{ item.product_name }}
              </p>
              <p v-if="item.notes" class="text-sm font-medium italic text-brand-300">“{{ item.notes }}”</p>
            </div>

            <button
              v-if="step(item.status)"
              class="max-w-[45%] min-h-11 shrink-0 rounded-lg px-4 py-1.5 text-sm font-bold text-white transition"
              :class="step(item.status).btn"
              @click="advanceItem(order, item)"
            >
              {{ step(item.status).action }}
            </button>
            <span v-else class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-teal-400"><Check :size="13" /> {{ t(`orders.itemStatus.${item.status}`) }}</span>
          </li>
        </ul>

        <!-- Whole-order shortcut -->
        <footer v-if="toCook(order).length > 1" class="mt-3 border-t border-stone-700 pt-3">
          <button
            class="min-h-11 w-full rounded-lg bg-emerald-600 px-2 py-2 text-sm font-bold text-white transition hover:bg-emerald-500"
            @click="markReady(order, toCook(order))"
          >
            {{ t('orders.markAllReady') }}
          </button>
        </footer>
      </article>
    </div>

    <UndoBar :pending="pending" @undo="undo" />
  </div>
</template>
