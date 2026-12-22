<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { Wallet, ReceiptText, Flame, Armchair, BellRing, RefreshCw, ArrowRight } from 'lucide-vue-next'
import { getOverview } from '@/services/dashboard'
import { formatPrice } from '@/utils/format'
import PageHeader from '@/components/ui/PageHeader.vue'
import AppCard from '@/components/ui/AppCard.vue'
import StatCard from '@/components/ui/StatCard.vue'
import GettingStarted from '@/components/dashboard/GettingStarted.vue'

const router = useRouter()
const { t, locale } = useI18n()

const data = ref(null)
const gettingStarted = ref(null)
const loading = ref(true)
const error = ref(null)

const currency = computed(() => data.value?.currency || 'AMD')

const statusColors = {
  pending: 'bg-ink-900/5 text-ink-600',
  accepted: 'bg-sky-50 text-sky-700',
  preparing: 'bg-indigo-50 text-indigo-700',
  ready: 'bg-brand-50 text-brand-700',
  served: 'bg-teal-50 text-teal-700',
  completed: 'bg-ink-900/5 text-ink-500',
  cancelled: 'bg-red-50 text-red-600',
}

// Primary stat tiles derived from the payload.
const tiles = computed(() => {
  const d = data.value
  if (!d) return []
  return [
    { label: t('overview.todayRevenue'), value: formatPrice(d.today.revenue, currency.value), hint: t('overview.completedHint', { n: d.today.completed }), icon: Wallet, featured: true },
    { label: t('overview.todayOrders'), value: d.today.orders, hint: t('overview.avgHint', { price: formatPrice(d.today.avg_order, currency.value) }), icon: ReceiptText },
    { label: t('overview.activeOrders'), value: d.live.active_orders, hint: t('overview.liveHint', { pending: d.live.pending, ready: d.live.ready }), icon: Flame, to: 'dashboard-orders' },
    { label: t('overview.occupiedTables'), value: `${d.tables.occupied}/${d.tables.total}`, hint: t('overview.freeHint', { n: d.tables.available }), icon: Armchair, to: 'dashboard-tables' },
  ]
})

const serviceTotal = computed(() =>
  data.value ? data.value.service.waiter_calls + data.value.service.bill_requests : 0,
)

// The busiest seller sets the bar length for the rest.
const topPeak = computed(() =>
  Math.max(1, ...(data.value?.top_products || []).map((p) => p.quantity)),
)

function timeAgo(iso) {
  if (!iso) return ''
  const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  if (mins < 1) return t('overview.justNow')
  if (mins < 60) return t('overview.minsAgo', { n: mins })
  const hrs = Math.round(mins / 60)
  return t('overview.hrsAgo', { n: hrs })
}

async function load() {
  loading.value = true
  error.value = null
  if (data.value) gettingStarted.value?.reload() // a manual refresh; on first load it fetches itself
  try {
    data.value = await getOverview()
  } catch (err) {
    error.value = err?.response?.data?.message || t('overview.loadError')
  } finally {
    loading.value = false
  }
}

function go(name) {
  if (name) router.push({ name })
}

// Dish names come from the API in the current language: re-fetch on a switch.
watch(locale, () => load())

onMounted(load)
</script>

<template>
  <div>
    <PageHeader :title="t('overview.title')" :subtitle="t('overview.subtitle')">
      <template #actions>
        <button
          class="btn-ghost flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-medium disabled:opacity-60"
          :disabled="loading"
          @click="load"
        >
          <RefreshCw :size="15" :class="loading && 'animate-spin'" />
          {{ loading ? t('overview.refreshing') : t('overview.refresh') }}
        </button>
      </template>
    </PageHeader>

    <GettingStarted ref="gettingStarted" class="mb-5" />

    <p v-if="error" class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-600">{{ error }}</p>

    <!-- Skeleton keeps the layout from jumping once the numbers land. -->
    <div v-if="loading && !data" class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <div v-for="n in 4" :key="n" class="card h-[7.5rem] animate-pulse bg-surface-muted"></div>
    </div>

    <div v-else-if="data" class="space-y-5">
      <!-- Stat tiles -->
      <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          v-for="tile in tiles"
          :key="tile.label"
          v-bind="tile"
          @open="go"
        />
      </div>

      <!-- Service calls banner -->
      <button
        v-if="serviceTotal"
        type="button"
        class="flex w-full items-center gap-3 rounded-2xl border border-brand-200/70 bg-brand-50/60 px-4 py-3 text-left transition hover:bg-brand-50"
        @click="go('dashboard-orders')"
      >
        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-500/10 text-brand-600">
          <BellRing :size="17" />
        </span>
        <span class="min-w-0 flex-1 text-sm font-medium text-brand-800">
          {{
            t('overview.waiting', {
              calls: t('overview.waiterCalls', data.service.waiter_calls),
              bills: t('overview.billRequests', data.service.bill_requests),
            })
          }}
        </span>
        <ArrowRight :size="16" class="shrink-0 text-brand-600" />
      </button>

      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <!-- Recent orders -->
        <AppCard :title="t('overview.recentOrders')" flush>
          <template #action>
            <button
              class="flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-brand-600 transition hover:bg-brand-50"
              @click="go('dashboard-orders')"
            >
              {{ t('overview.viewAll') }} <ArrowRight :size="13" />
            </button>
          </template>

          <p v-if="!data.recent_orders.length" class="px-5 pb-5 text-sm text-ink-400">
            {{ t('overview.noOrders') }}
          </p>
          <ul v-else class="divide-y divide-hairline">
            <li
              v-for="order in data.recent_orders"
              :key="order.id"
              class="flex items-center gap-3 px-5 py-3"
            >
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-ink-800">
                  {{ order.table?.name || order.order_number }}
                </p>
                <p class="text-xs text-ink-400">{{ timeAgo(order.created_at) }}</p>
              </div>
              <span
                class="rounded-full px-2 py-0.5 text-[11px] font-medium"
                :class="statusColors[order.status] || 'bg-ink-900/5 text-ink-600'"
              >
                {{ t(`overview.status.${order.status}`, order.status) }}
              </span>
              <span class="w-24 text-right text-sm font-semibold tabular-nums text-ink-800">
                {{ formatPrice(order.total, currency) }}
              </span>
            </li>
          </ul>
        </AppCard>

        <!-- Top products -->
        <AppCard :title="t('overview.topSellers')" :hint="t('overview.topHint')" flush>
          <p v-if="!data.top_products.length" class="px-5 pb-5 text-sm text-ink-400">
            {{ t('overview.noItems') }}
          </p>
          <ul v-else class="space-y-3 px-5 pb-5">
            <li v-for="(product, i) in data.top_products" :key="product.name">
              <div class="flex items-center gap-3">
                <span class="w-4 text-xs font-semibold tabular-nums text-ink-300">{{ i + 1 }}</span>
                <span class="min-w-0 flex-1 truncate text-sm text-ink-800">{{ product.name }}</span>
                <span class="text-sm font-semibold tabular-nums text-ink-600">
                  ×{{ product.quantity }}
                </span>
              </div>
              <!-- A bar makes the gap between #1 and #5 readable at a glance. -->
              <div class="ml-7 mt-1.5 h-1 overflow-hidden rounded-full bg-canvas">
                <div
                  class="h-full rounded-full bg-gradient-to-r from-brand-500 to-accent-500"
                  :style="{ width: `${Math.round((product.quantity / topPeak) * 100)}%` }"
                ></div>
              </div>
            </li>
          </ul>
        </AppCard>
      </div>
    </div>
  </div>
</template>
