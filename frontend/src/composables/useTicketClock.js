import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'

/** How long an order has been waiting, kept current while a board is open. */
export function useTicketClock() {
  const { t } = useI18n()
  const now = ref(Date.now())
  let timer = null

  onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 15000)))
  onBeforeUnmount(() => clearInterval(timer))

  function minutes(order) {
    const since = order.ordered_at || order.created_at
    return since ? Math.max(0, (now.value - new Date(since).getTime()) / 60000) : null
  }

  function elapsed(order) {
    const mins = minutes(order)
    if (mins === null) return ''
    if (mins < 1) return t('orders.justNow')
    if (mins < 60) return t('orders.shortMin', { n: Math.floor(mins) })
    return t('orders.shortHm', { h: Math.floor(mins / 60), m: Math.floor(mins % 60) })
  }

  function urgencyClass(order) {
    const mins = minutes(order)
    if (mins >= 15) return 'ring-2 ring-red-500'
    if (mins >= 8) return 'ring-2 ring-amber-500'
    return 'ring-1 ring-stone-700'
  }

  return { elapsed, urgencyClass }
}
