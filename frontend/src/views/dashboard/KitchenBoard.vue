<script setup>
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/i18n'
import { Bell, BellOff, CookingPot, Check } from 'lucide-vue-next'
import { useOrdersStore } from '@/stores/orders'
import ServiceCallsBanner from '@/components/dashboard/ServiceCallsBanner.vue'
import StockAlertsBanner from '@/components/dashboard/StockAlertsBanner.vue'
import SoldOutPanel from '@/components/dashboard/SoldOutPanel.vue'
import { useChime } from '@/composables/useChime'
import { useTicketClock } from '@/composables/useTicketClock'
import { nextItemStep, onBoard } from '@/utils/orderStatus'

const { t } = useI18n()
const store = useOrdersStore()
const { kitchen, loading, error, actionError, freshIds, lastUpdated } = storeToRefs(store)

const { soundOn, chime } = useChime()
const { elapsed, urgencyClass } = useTicketClock()

const ACTIVE = ['pending', 'preparing', 'ready']

// This board's items of an order (cancelled ones are not work).
function boardItems(order) {
  return order.items.filter((i) => i.status !== 'cancelled' && onBoard(i, 'kitchen'))
}

// Orders with something still to do here, oldest first so nothing waits too
// long. Once this board's items are delivered the ticket leaves, even if
// another board is still busy with the same order.
const tickets = computed(() =>
  kitchen.value
    .map((order) => ({ ...order, items: boardItems(order) }))
    .filter((order) => order.items.some((i) => ACTIVE.includes(i.status)))
    .sort((a, b) => new Date(a.created_at) - new Date(b.created_at)),
)

function servedCount(order) {
  return order.items.filter((i) => i.status === 'served').length
}

// Chime only for new orders with something for this board.
watch(freshIds, (ids) => {
  if (tickets.value.some((order) => ids.has(order.id))) chime()
})

const lastUpdatedLabel = computed(() =>
  lastUpdated.value ? lastUpdated.value.toLocaleTimeString(intlLocale()) : '—',
)

async function advanceItem(order, item, status) {
  try {
    await store.advanceItem(order, item, status)
    store.acknowledge(order.id)
  } catch {
    // resurfaces on the next poll
  }
}
const step = nextItemStep

// Whole-order shortcuts (cascade to every item server-side).
async function advanceOrder(order, status) {
  try {
    await store.advance(order, status, 'kitchen')
    store.acknowledge(order.id)
  } catch {
    // resurfaces on the next poll
  }
}

function hasCooking(order) {
  return order.items.some((i) => i.status === 'pending' || i.status === 'preparing')
}

function hasReady(order) {
  return order.items.some((i) => i.status === 'ready')
}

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

    <!-- Waiter / bill calls -->
    <ServiceCallsBanner dark />

    <!-- Items running low or out -->
    <StockAlertsBanner dark />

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
            <p class="mt-1 text-xs text-stone-400">{{ t('orders.deliveredCount', { done: servedCount(order), total: order.items.length }) }}</p>
          </div>
        </header>

        <ul class="mt-3 space-y-2.5">
          <li
            v-for="item in order.items"
            :key="item.id"
            class="flex items-center justify-between gap-3"
            :class="{ 'opacity-45': item.status === 'served' }"
          >
            <div class="min-w-0">
              <p class="text-base font-semibold leading-snug text-white">
                <span class="text-brand-400">{{ item.quantity }}×</span> {{ item.product_name }}
              </p>
              <p v-if="item.notes" class="text-sm font-medium italic text-brand-300">“{{ item.notes }}”</p>
            </div>

            <button
              v-if="step(item.status)"
              class="max-w-[45%] shrink-0 rounded-lg px-3 py-1.5 text-xs font-bold text-white transition"
              :class="step(item.status).btn"
              @click="advanceItem(order, item, step(item.status).next)"
            >
              {{ step(item.status).action }}
            </button>
            <span v-else class="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-teal-400"><Check :size="13" /> {{ t('orders.delivered') }}</span>
          </li>
        </ul>

        <!-- Whole-order shortcuts -->
        <footer
          v-if="hasCooking(order) || hasReady(order)"
          class="mt-3 flex gap-2 border-t border-stone-700 pt-3"
        >
          <button
            v-if="hasCooking(order)"
            class="flex-1 rounded-lg bg-emerald-600 px-2 py-2 text-xs font-bold text-white transition hover:bg-emerald-500"
            @click="advanceOrder(order, 'ready')"
          >
            {{ t('orders.markAllReady') }}
          </button>
          <button
            v-if="hasReady(order)"
            class="flex-1 rounded-lg bg-sky-600 px-2 py-2 text-xs font-bold text-white transition hover:bg-sky-500"
            @click="advanceOrder(order, 'served')"
          >
            {{ t('orders.deliverAll') }}
          </button>
        </footer>
      </article>
    </div>
  </div>
</template>
