import { ref, onMounted, onBeforeUnmount } from 'vue'

/** What a held change rejects with when it was undone, rather than failed. */
export const UNDONE = Symbol('undone')

const WINDOW = 5000

/**
 * A few seconds to take back a tap. The change is held on this screen and only
 * sent when the time is up, the next one is made, or the screen is left, so an
 * undone tap never reaches the server. Should the page die first, nothing was
 * saved and the item is simply still on the board.
 *
 *   run('Table 4', (hold) => store.advance(..., { hold }))
 */
export function useUndo() {
  const pending = ref(null) // { label } while it can still be undone
  let decide = null
  let timer = null
  // Sent one after another: delivering a drink must not overtake its "done".
  let queue = Promise.resolve()

  function close() {
    clearTimeout(timer)
    pending.value = null
    const current = decide
    decide = null
    return current
  }

  const flush = () => close()?.send()
  const undo = () => close()?.cancel(UNDONE)

  function run(label, change) {
    flush()
    const previous = queue
    const decision = new Promise((send, cancel) => (decide = { send, cancel }))
    const hold = decision.then(() => previous)
    queue = Promise.allSettled([previous, change(hold)])
    pending.value = { label }
    timer = setTimeout(flush, WINDOW)
  }

  // For changes that need no undo: sent at once, after any still waiting.
  function runNow(change) {
    flush()
    queue = Promise.allSettled([queue, change(queue)])
  }

  // Phones pause timers in the background, so don't leave a change waiting.
  const onHide = () => document.hidden && flush()
  onMounted(() => document.addEventListener('visibilitychange', onHide))
  onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onHide)
    flush()
  })

  return { pending, run, runNow, undo }
}
