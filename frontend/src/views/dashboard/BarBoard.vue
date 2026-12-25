<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/i18n'
import { Bell, BellOff, Check, ConciergeBell, GlassWater, Undo2 } from 'lucide-vue-next'
import { useOrdersStore } from '@/stores/orders'
import ServiceCallsBanner from '@/components/dashboard/ServiceCallsBanner.vue'
import StockAlertsBanner from '@/components/dashboard/StockAlertsBanner.vue'
import SoldOutPanel from '@/components/dashboard/SoldOutPanel.vue'
import { useChime } from '@/composables/useChime'
import { useTicketClock } from '@/composables/useTicketClock'
import { useUndo } from '@/composables/useUndo'

// The waiters' screen, split by the two jobs they do: drinks to make, and
// everything (kitchen dishes included) that is ready to go to a table.
const { t } = useI18n()
const store = useOrdersStore()
const { kitchen, loading, error, actionError, freshIds, lastUpdated } = storeToRefs(store)
const { soundOn, chime } = useChime()
const { elapsed, urgencyClass } = useTicketClock()
const { pending, run, runNow, undo } = useUndo()

const tab = ref('make') // phones show one list at a time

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

// One card per table, so a single trip covers all its orders.
const toServe = computed(() => {
  const tables = new Map()
  for (const order of oldestFirst.value) {
    const items = order.items.filter((i) => i.status === 'ready')
    if (!items.length) continue
    const key = order.table?.id ?? `order-${order.id}`
    if (!tables.has(key)) tables.set(key, { key, oldest: order, parts: [], items: [] })
    const card = tables.get(key)
    card.parts.push({ order, itemIds: items.map((i) => i.id) })
    card.items.push(...items)
  }
  return [...tables.values()]
})

// "3× Mojito": the same drinks across tickets, to make together.
const totals = computed(() => {
  const counts = new Map()
  for (const { items } of toMake.value) {
    for (const i of items) counts.set(i.product_name, (counts.get(i.product_name) || 0) + i.quantity)
  }
  return [...counts].map(([name, quantity]) => ({ name, quantity })).sort((a, b) => b.quantity - a.quantity)
})

const lists = computed(() => [
  { key: 'make', label: t('orders.toMake'), icon: GlassWater, count: toMake.value.length },
  { key: 'serve', label: t('orders.toServe'), icon: ConciergeBell, count: toServe.value.length },
])

// Chime for new drinks to make, and for anything others made ready to carry.
// Drinks finished on this screen were already seen in "To make".
const seen = new Set()
let primed = false
watch(
  [toMake, toServe, lastUpdated],
  () => {
    if (!lastUpdated.value) return
    const ids = [...toMake.value, ...toServe.value].flatMap((entry) => entry.items.map((i) => i.id))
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

function deliver(card) {
  runNow((hold) =>
    Promise.allSettled(
      card.parts.map(({ order, itemIds }) => store.advance(order, 'served', 'bar', itemIds, { hold })),
    ),
  )
}

onMounted(() => store.start())
onBeforeUnmount(() => store.stop())
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-stone-400">
        {{ t('orders.kitchenSummary', { tickets: t('orders.activeTickets', toMake.length + toServe.length), time: lastUpdatedLabel }) }}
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

    <ServiceCallsBanner dark />
    <StockAlertsBanner dark />

    <!-- Phones: one list at a time -->
    <div class="mb-4 grid grid-cols-2 gap-1 rounded-xl bg-stone-800 p-1 md:hidden">
      <button
        v-for="list in lists"
        :key="list.key"
        class="flex items-center justify-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold transition"
        :class="tab === list.key ? 'bg-stone-100 text-stone-900' : 'text-stone-300'"
        :aria-pressed="tab === list.key"
        @click="tab = list.key"
      >
        {{ list.label }}
        <span
          class="min-w-6 rounded-full px-1.5 py-0.5 text-xs tabular-nums"
          :class="list.count ? 'bg-brand-500 text-white' : 'bg-stone-600 text-stone-200'"
        >{{ list.count }}</span>
      </button>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
      <section
        v-for="list in lists"
        :key="list.key"
        class="min-w-0 md:block"
        :class="{ hidden: tab !== list.key }"
        :aria-label="list.label"
      >
        <h2 class="mb-3 hidden items-center gap-2 text-lg font-bold text-white md:flex">
          <component :is="list.icon" :size="20" class="text-brand-400" />
          {{ list.label }}
          <span class="rounded-full bg-stone-700 px-2.5 py-0.5 text-sm tabular-nums text-stone-200">{{ list.count }}</span>
        </h2>

        <div
          v-if="!loading && !list.count"
          class="rounded-2xl border border-dashed border-stone-700 px-6 py-14 text-center"
        >
          <component :is="list.icon" :size="40" class="mx-auto text-stone-600" />
          <h3 class="mt-3 font-semibold text-stone-200">
            {{ list.key === 'make' ? t('orders.noBarTickets') : t('orders.nothingToServe') }}
          </h3>
          <p class="mt-1 text-sm text-stone-400">
            {{ list.key === 'make' ? t('orders.noBarTicketsHint') : t('orders.nothingToServeHint') }}
          </p>
        </div>

        <!-- To make -->
        <template v-else-if="list.key === 'make'">
          <ul v-if="toMake.length > 1" class="mb-3 flex flex-wrap gap-2">
            <li
              v-for="drink in totals"
              :key="drink.name"
              class="rounded-full bg-stone-800 px-3 py-1 text-sm font-medium text-stone-200"
            >
              <span class="font-bold text-brand-400">{{ drink.quantity }}×</span> {{ drink.name }}
            </li>
          </ul>

          <div class="grid gap-4 2xl:grid-cols-2">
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

        <!-- To serve -->
        <div v-else class="grid gap-4 2xl:grid-cols-2">
          <article
            v-for="card in toServe"
            :key="card.key"
            class="flex flex-col rounded-2xl bg-stone-800 p-4"
            :class="urgencyClass(card.oldest)"
          >
            <header class="flex items-start justify-between gap-2">
              <p class="min-w-0 text-xl font-bold leading-tight text-white">{{ card.oldest.table?.name || t('orders.table') }}</p>
              <span class="shrink-0 rounded-full bg-stone-700 px-2.5 py-1 text-sm font-semibold tabular-nums text-stone-100">
                ⏱ {{ elapsed(card.oldest) }}
              </span>
            </header>
            <ul class="mt-3 flex-1 space-y-2 border-t border-stone-700 pt-3">
              <li v-for="item in card.items" :key="item.id">
                <p class="text-lg font-semibold leading-snug text-white">
                  <span class="text-brand-400">{{ item.quantity }}×</span> {{ item.product_name }}
                  <!-- Picked up at the pass, not the bar. -->
                  <span
                    v-if="item.prep_station === 'kitchen'"
                    class="ml-1 rounded-full bg-amber-500/15 px-2 py-0.5 align-middle text-xs font-semibold text-amber-300"
                  >{{ t('orders.stations.kitchen') }}</span>
                </p>
                <p v-if="item.notes" class="text-sm font-medium italic text-brand-300">“{{ item.notes }}”</p>
              </li>
            </ul>
            <button
              class="mt-4 flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg bg-sky-600 px-4 text-sm font-bold text-white transition hover:bg-sky-500"
              @click="deliver(card)"
            >
              <Check :size="16" /> {{ t('orders.delivered') }}
            </button>
          </article>
        </div>
      </section>
    </div>

    <!-- Keeps the last card clear of the undo bar -->
    <div v-if="pending" class="h-20" />
    <div v-if="pending" class="pointer-events-none fixed inset-x-0 bottom-4 z-40 flex justify-center px-4" role="status">
      <div class="pointer-events-auto flex max-w-full items-center gap-3 rounded-xl bg-stone-100 py-1.5 pl-4 pr-1.5 text-stone-900 shadow-lg">
        <span class="min-w-0 truncate text-sm font-medium">{{ pending.label }}</span>
        <button
          class="flex min-h-11 shrink-0 items-center gap-1.5 rounded-lg bg-stone-900 px-4 text-sm font-bold text-white transition hover:bg-stone-700"
          @click="undo"
        >
          <Undo2 :size="16" /> {{ t('orders.undo') }}
        </button>
      </div>
    </div>
  </div>
</template>
