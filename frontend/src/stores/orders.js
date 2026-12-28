import { defineStore } from 'pinia'
import { ref, computed, watch } from 'vue'
import { fetchOrders, updateOrderStatus, updateOrderItemStatus } from '@/services/orders'
import { settleTable, fetchServiceCalls, acknowledgeCall } from '@/services/tables'
import { subscribeToBoard } from '@/services/realtime'
import i18n from '@/i18n'
import { UNDONE } from '@/composables/useUndo'
import { isKitchen, isOpen, boardCovers } from '@/utils/orderStatus'

// Without a live socket the boards poll briskly; with one, changes arrive as
// they happen and the slow poll is only a safety net for a missed message.
const POLL_INTERVAL = 4000
const SAFETY_POLL_INTERVAL = 30000

// Whole-order actions move items forward like the server's cascade does:
// target status ← the item statuses it overtakes.
const CASCADE = {
  preparing: ['pending'],
  ready: ['pending', 'preparing'],
  served: ['pending', 'preparing', 'ready'],
  cancelled: ['pending', 'preparing', 'ready', 'served'],
}
const ITEM_TARGET = { preparing: 'preparing', ready: 'ready', served: 'served', cancelled: 'cancelled' }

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
  let billTables = new Set() // tables whose bill request was already announced
  // Counts up with each new waiter call or bill request. A counter, not a
  // flag: two in a row must be announced twice.
  const freshCalls = ref(0)

  let timer = null
  const actionError = ref(null) // a tapped change the server rejected
  let actionErrorTimer = null

  // Changes tapped on this screen but not yet confirmed by the server, as
  // functions that re-apply them — so a refresh that lands mid-request
  // doesn't flash the card back to its old state.
  const pendingEdits = new Map() // orderId -> [edit]
  let editSeq = 0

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

  // Tables waiting for their bill, with what they ordered and owe.
  const billRequests = computed(() =>
    serviceCalls.value
      .filter((call) => call.bill_requested)
      .map((call) => {
        const table = openTables.value.find((o) => o.id === call.id)
        const items = (table?.orders ?? []).flatMap((o) => o.items).filter((i) => i.status !== 'cancelled')
        return { id: call.id, name: call.name, total: table?.total ?? null, items }
      }),
  )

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
      orders.value = data.map(withPendingEdits)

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
          if (call.bill_requested && !billTables.has(call.id)) fresh = true
        }
        billTables = new Set(calls.filter((c) => c.bill_requested).map((c) => c.id))
        if (fresh && lastUpdated.value) freshCalls.value++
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

  function withPendingEdits(order) {
    const edits = pendingEdits.get(order.id)
    return edits ? edits.reduce((o, e) => e.apply(o), order) : order
  }

  function replaceOrder(updated) {
    const index = orders.value.findIndex((o) => o.id === updated.id)
    if (index !== -1) orders.value.splice(index, 1, withPendingEdits(updated))
  }

  /**
   * Show a tapped change at once, then confirm it with the server. The card
   * never waits on the network; if the server says no, it snaps back and the
   * board shows why. Other screens hear about it over the WebSocket.
   */
  async function optimistic(orderId, apply, request) {
    const edit = { id: ++editSeq, apply }
    pendingEdits.set(orderId, [...(pendingEdits.get(orderId) || []), edit])
    const current = orders.value.find((o) => o.id === orderId)
    const before = new Map(current?.items.map((i) => [i.id, i.status]))
    if (current) replaceOrder(current)
    const touched = new Set(
      orders.value.find((o) => o.id === orderId)?.items.filter((i) => i.status !== before.get(i.id)).map((i) => i.id),
    )

    const settle = () => {
      const rest = (pendingEdits.get(orderId) || []).filter((e) => e.id !== edit.id)
      if (rest.length) pendingEdits.set(orderId, rest)
      else pendingEdits.delete(orderId)
    }

    try {
      const updated = await request()
      settle()
      replaceOrder(updated)
      return updated
    } catch (err) {
      settle()
      if (err === UNDONE) {
        // Taken back before it was sent: put the items back right away.
        const shown = orders.value.find((o) => o.id === orderId)
        if (shown) {
          replaceOrder({
            ...shown,
            items: shown.items.map((i) => (touched.has(i.id) ? { ...i, status: before.get(i.id) } : i)),
          })
        }
        refresh({ silent: true })
        return null
      }
      showActionError(err)
      refresh({ silent: true }) // back to the server's truth
      throw err
    }
  }

  function showActionError(err) {
    actionError.value = err?.response?.data?.message || i18n.global.t('orders.updateFailed')
    clearTimeout(actionErrorTimer)
    actionErrorTimer = setTimeout(() => (actionError.value = null), 5000)
  }

  // `hold`: a promise to wait for before sending (see useUndo).
  function advance(order, status, board = null, itemIds = null, { hold = null } = {}) {
    // From a board, only what is ready can be delivered.
    const from = board && status === 'served' ? ['ready'] : CASCADE[status] || []
    const target = ITEM_TARGET[status]
    const apply = (o) => ({
      ...o,
      // A board action only moves that board's items; the server then
      // derives the order status from them, so leave it to the response.
      status: board ? o.status : status,
      items: o.items.map((i) =>
        target &&
        from.includes(i.status) &&
        (!board || boardCovers(i, board, status)) &&
        (!itemIds || itemIds.includes(i.id))
          ? { ...i, status: target }
          : i,
      ),
    })
    return optimistic(order.id, apply, async () => {
      await hold
      return updateOrderStatus(order.id, status, board, itemIds)
    })
  }

  // Advance a single item; the API returns the refreshed parent order.
  function advanceItem(order, item, status) {
    const apply = (o) => ({
      ...o,
      items: o.items.map((i) => (i.id === item.id ? { ...i, status } : i)),
    })
    return optimistic(order.id, apply, () => updateOrderItemStatus(item.id, status))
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
    actionError,
    freshIds,
    serviceCalls,
    freshCalls,
    kitchen,
    openTables,
    billRequests,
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
