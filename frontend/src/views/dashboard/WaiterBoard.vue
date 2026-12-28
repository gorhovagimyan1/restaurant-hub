<script setup>
import { computed, ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '@/i18n'
import { Bell, BellOff, Check, ConciergeBell, ReceiptText } from 'lucide-vue-next'
import { useOrdersStore } from '@/stores/orders'
import ServiceCallsBanner from '@/components/dashboard/ServiceCallsBanner.vue'
import { useDialog } from '@/composables/useDialog'
import { useChime } from '@/composables/useChime'
import { useTicketClock } from '@/composables/useTicketClock'
import { useWakeLock } from '@/composables/useWakeLock'
import { formatPrice } from '@/utils/format'

// What is ready to carry, from the kitchen and the bar alike, and the tables
// that called. Only here is an order marked delivered.
const { t } = useI18n()
const store = useOrdersStore()
const { kitchen, billRequests, openTables, loading, error, actionError, lastUpdated } = storeToRefs(store)
const { soundOn, chime } = useChime()
const { elapsed, urgencyClass } = useTicketClock()
useWakeLock()
const { confirm } = useDialog()

const oldestFirst = computed(() =>
  [...kitchen.value].sort((a, b) => new Date(a.created_at) - new Date(b.created_at)),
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

// Chime for anything newly ready.
const seen = new Set()
let primed = false
watch(
  [toServe, lastUpdated],
  () => {
    if (!lastUpdated.value) return
    const ids = toServe.value.flatMap((card) => card.items.map((i) => i.id))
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

// Failures show in the store's error line, and the card comes back.
function deliver(card) {
  return Promise.allSettled(
    card.parts.map(({ order, itemIds }) => store.advance(order, 'served', 'waiter', itemIds)),
  )
}

// Tables that may pay without having tapped "request bill".
const otherTables = computed(() =>
  openTables.value.filter((table) => !billRequests.value.some((bill) => bill.id === table.id)),
)

const settlingId = ref(null)

async function takePayment(table) {
  if (settlingId.value) return
  const items = openTables.value.find((o) => o.id === table.id)?.orders.flatMap((o) => o.items) ?? []
  const undelivered = items.some((i) => ['pending', 'preparing', 'ready'].includes(i.status))
  const question = t('orders.settleConfirm', { table: table.name, amount: formatPrice(table.total ?? 0) })
  const sure = await confirm({
    message: undelivered ? `${t('orders.notAllDelivered')} ${question}` : question,
    danger: undelivered,
  })
  if (!sure) return
  settlingId.value = table.id
  try {
    await store.settle(table.id)
  } catch {
    // the global error note explains it; the table stays on the list
  } finally {
    settlingId.value = null
  }
}

onMounted(() => store.start())
onBeforeUnmount(() => store.stop())
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-stone-400">
        {{ t('orders.waiterSummary', { n: toServe.length, time: lastUpdatedLabel }) }}
        <span v-if="loading" class="text-stone-500">· {{ t('orders.refreshing') }}</span>
      </p>
      <div class="flex flex-wrap items-center gap-2">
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

    <ServiceCallsBanner dark :bills="false" />

    <!-- Tables that asked to pay -->
    <section v-if="billRequests.length" class="mb-6">
      <h2 class="mb-3 flex items-center gap-2 text-lg font-bold text-amber-300">
        <ReceiptText :size="20" /> {{ t('orders.billRequested') }}
        <span class="rounded-full bg-amber-500/25 px-2.5 py-0.5 text-sm tabular-nums">{{ billRequests.length }}</span>
      </h2>
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
        <article v-for="bill in billRequests" :key="bill.id" class="rounded-2xl bg-amber-950/50 p-4 ring-2 ring-amber-400/70">
          <header class="flex items-start justify-between gap-3">
            <p class="min-w-0 text-xl font-bold leading-tight text-white">{{ bill.name }}</p>
            <p v-if="bill.total !== null" class="shrink-0 text-xl font-bold tabular-nums leading-tight text-amber-300">{{ formatPrice(bill.total) }}</p>
          </header>
          <ul v-if="bill.items.length" class="mt-3 space-y-1 border-t border-amber-400/25 pt-3 text-sm text-stone-200">
            <li v-for="item in bill.items" :key="item.id">
              <span class="font-semibold text-amber-300">{{ item.quantity }}×</span> {{ item.product_name }}
            </li>
          </ul>
          <button
            class="mt-4 min-h-11 w-full rounded-lg bg-emerald-600 px-4 text-sm font-bold text-white transition hover:bg-emerald-500 disabled:opacity-60"
            :disabled="settlingId === bill.id"
            @click="takePayment(bill)"
          >
            {{ settlingId === bill.id ? t('orders.closing') : t('orders.markPaid') }}
          </button>
        </article>
      </div>
    </section>


    <div
      v-if="!loading && !toServe.length"
      class="mt-6 rounded-2xl border border-dashed border-stone-700 px-6 py-20 text-center"
    >
      <ConciergeBell :size="48" class="mx-auto text-stone-600" />
      <h3 class="mt-3 text-lg font-semibold text-stone-200">{{ t('orders.nothingToServe') }}</h3>
      <p class="mt-1 text-sm text-stone-400">{{ t('orders.nothingToServeHint') }}</p>
    </div>

    <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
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

    <!-- Everyone else still to pay: guests often just ask in person -->
    <section v-if="otherTables.length" class="mt-8">
      <h2 class="mb-3 text-sm font-semibold text-stone-400">{{ t('orders.openTables', { n: otherTables.length }) }}</h2>
      <ul class="divide-y divide-stone-700 rounded-2xl bg-stone-800 px-4">
        <li v-for="table in otherTables" :key="table.id" class="flex items-center justify-between gap-3 py-3">
          <div class="min-w-0">
            <p class="truncate font-bold text-white">{{ table.name }}</p>
            <p class="text-sm tabular-nums text-stone-300">{{ formatPrice(table.total) }}</p>
          </div>
          <button
            class="min-h-11 max-w-[60%] shrink-0 rounded-lg border border-stone-600 px-3 text-sm font-semibold text-stone-100 transition hover:bg-stone-700 disabled:opacity-60"
            :disabled="settlingId === table.id"
            @click="takePayment(table)"
          >
            {{ settlingId === table.id ? t('orders.closing') : t('orders.markPaid') }}
          </button>
        </li>
      </ul>
    </section>
  </div>
</template>
