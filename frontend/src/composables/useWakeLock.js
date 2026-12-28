import { onMounted, onBeforeUnmount } from 'vue'

/**
 * Keep the screen on while a display is open, where the browser can. The lock
 * is lost whenever the page is hidden, so take it again on return.
 */
export function useWakeLock() {
  let lock = null
  let active = false

  async function request() {
    if (!active || document.hidden || !navigator.wakeLock) return
    try {
      const next = await navigator.wakeLock.request('screen')
      if (active) lock = next
      else next.release()
    } catch {
      // refused (e.g. battery saver): the screen just dims as usual
    }
  }

  onMounted(() => {
    active = true
    request()
    document.addEventListener('visibilitychange', request)
  })
  onBeforeUnmount(() => {
    active = false
    document.removeEventListener('visibilitychange', request)
    lock?.release().catch(() => {})
    lock = null
  })
}
