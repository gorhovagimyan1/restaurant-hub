import { defineStore } from 'pinia'
import { ref, computed, watch } from 'vue'
import { fetchOrders, updateOrderStatus, updateOrderItemStatus } from '@/services/orders'
import { settleTable, fetchServiceCalls, acknowledgeCall } from '@/services/tables'
import { subscribeToBoard } from '@/services/realtime'
import i18n from '@/i18n'
import { isKitchen, isOpen } from '@/utils/orderStatus'

// Without a live socket the boards poll briskly; with one, changes arrive as
// they happen and the slow poll is only a safety net for a missed message.
const POLL_INTERVAL = 4000
const SAFETY_POLL_INTERVAL = 30000

// Collapse a burst of socket nudges (a whole order marked ready) into one fetch.
const PUSH_DEBOUNCE = 150

/**
 * Live orders for the staff dashboard. Updates the moment the backend pushes a
 * change over the WebSocket (falling back to polling when it can't), and flags
 * newly-arrived orders so the board can highlight / chime them.
 */
export const useOrdersStore = defineStore('orders', () => {
  const orders = ref([])
  const loading = ref(false)
  const error = ref(null)
  const lastUpdated = ref(null)

  const knownIds = ref(new Set())
  const freshIds = ref(new Set()) // orders seen for the first time on the latest poll

  // Tables asking for a waiter / bill.
  const serviceCalls = ref([])
  const knownCallKeys = ref(new Set())
  const hasFreshCall = ref(false) // a new waiter call arrived on the latest poll

  let timer = null
  const live = ref(false) // the WebSocket is connected and pushing changes
  let unsubscribe = null
  let session = 0 // bumps on every start/stop, so a late subscribe can tell it's stale
  let pushTimer = null

  // Orders still needing kitchen action (shown as cards).
  const kitchen = computed(() => orders.value.filter((order) => isKitchen(order.status)))

  // Tables with an open (unpaid) bill — grouped for the payment view.
  const openTables = computed(() => {
    const groups = new Map()
    for (const order of orders.value) {
      if (!isOpen(order.status)) continue
      const id = order.table?.id
      if (id == null) continue
      if (!groups.has(id)) {
        groups.set(id, {
          id,
          name: order.table?.name || i18n.global.t('tables.fallbackName', { n: id }),
          billRequested: !!order.table?.bill_requested,
          orders: [],
          total: 0,
        })
      }
      const group = groups.get(id)
      group.orders.push(order)
      group.total += Number(order.total) || 0
      if (order.table?.bill_requested) group.billRequested = true
    }
    // Tables that asked for the bill float to the top.
    return [...groups.values()].sort(
      (a, b) => Number(b.billRequested) - Number(a.billRequested) || a.name.localeCompare(b.name),
    )
  })

  const done = computed(() => orders.value.filter((order) => !isOpen(order.status)))
  const activeCount = computed(() => kitchen.value.length)

  async function refresh({ silent = false } = {}) {
    if (!silent) loading.value = true
    try {
      const data = await fetchOrders()
      const incomingFresh = new Set()
      for (const order of data) {
        if (!knownIds.value.has(order.id)) {
          incomingFresh.add(order.id)
          knownIds.value.add(order.id)
        }
      }
      // Only treat as "fresh" (chime) after the initial load has populated ids.
      freshIds.value = lastUpdated.value ? incomingFresh : new Set()
      orders.value = data

      // Service calls (waiter/bill) polled alongside orders.
      const calls = await fetchServiceCalls().catch(() => null)
      if (calls) {
        let fresh = false
        for (const call of calls) {
          const key = `${call.id}:${call.waiter_called ? 'w' : ''}:${call.since}`
          if (call.waiter_called && !knownCallKeys.value.has(key)) {
            fresh = true
            knownCallKeys.value.add(key)
          }
        }
        hasFreshCall.value = lastUpdated.value ? fresh : false
        serviceCalls.value = calls
      }

      error.value = null
      lastUpdated.value = new Date()
    } catch (err) {
      error.value = err?.response?.data?.message || i18n.global.t('orders.loadError')
    } finally {
      loading.value = false
    }
  }

  function acknowledge(id) {
    freshIds.value.delete(id)
    freshIds.value = new Set(freshIds.value)
  }

  function clearFresh() {
    freshIds.value = new Set()
  }

  async function advance(order, status, board = null) {
    const updated = await updateOrderStatus(order.id, status, board)
    const index = orders.value.findIndex((o) => o.id === order.id)
    if (index !== -1) orders.value.splice(index, 1, updated)
    return updated
  }

  // Advance a single item; the API returns the refreshed parent order.
  async function advanceItem(order, item, status) {
    const updated = await updateOrderItemStatus(item.id, status)
    const index = orders.value.findIndex((o) => o.id === order.id)
    if (index !== -1) orders.value.splice(index, 1, updated)
    return updated
  }

  async function settle(tableId) {
    await settleTable(tableId)
    await refresh({ silent: true })
  }

  async function ackCall(tableId) {
    await acknowledgeCall(tableId)
    serviceCalls.value = serviceCalls.value.filter((c) => c.id !== tableId || c.bill_requested)
    await refresh({ silent: true })
  }

  function schedule(interval) {
    if (timer) clearInterval(timer)
    timer = setInterval(() => refresh({ silent: true }), interval)
  }

  function onPush() {
    clearTimeout(pushTimer)
    pushTimer = setTimeout(() => refresh({ silent: true }), PUSH_DEBOUNCE)
  }

  function onSocketStatus(connected) {
    const reconnected = connected && !live.value
    live.value = connected
    schedule(connected ? SAFETY_POLL_INTERVAL : POLL_INTERVAL)
    // Anything that happened while the socket was down was never pushed.
    if (reconnected && lastUpdated.value) refresh({ silent: true })
  }

  async function start() {
    stop()
    const current = session
    refresh()
    schedule(POLL_INTERVAL)

    // Ignore callbacks from a subscription a later stop()/start() replaced.
    const ifCurrent = (fn) => (arg) => current === session && fn(arg)

    try {
      const off = await subscribeToBoard({
        onActivity: ifCurrent(onPush),
        onStatus: ifCurrent(onSocketStatus),
      })
      if (current !== session) off?.() // stopped while we were connecting
      else unsubscribe = off
    } catch {
      // Realtime unavailable: the fast poll above carries on.
    }
  }

  function stop() {
    session++
    if (timer) {
      clearInterval(timer)
      timer = null
    }
    clearTimeout(pushTimer)
    unsubscribe?.()
    unsubscribe = null
    live.value = false
  }

  // Dish names come in the current language; don't wait for the next poll.
  watch(
    () => i18n.global.locale.value,
    () => {
      if (timer) refresh({ silent: true })
    },
  )

  return {
    orders,
    loading,
    error,
    lastUpdated,
    live,
    freshIds,
    serviceCalls,
    hasFreshCall,
    kitchen,
    openTables,
    done,
    activeCount,
    refresh,
    advance,
    advanceItem,
    settle,
    ackCall,
    acknowledge,
    clearFresh,
    start,
    stop,
  }
})
