import { reactive, readonly } from 'vue'

// App-wide pop-up notes, rendered by <AppToasts> in App.vue.
//
//   const toast = useToast()
//   toast.error(t('errors.server'))
//   toast.success(t('common.saved'))
//
// The same message shown again while it is still up is not stacked twice.

const state = reactive({ items: [] })
let nextId = 1

function remove(id) {
  const i = state.items.findIndex((item) => item.id === id)
  if (i !== -1) state.items.splice(i, 1)
}

function show(kind, message, { duration = 5000, action = null } = {}) {
  if (!message) return
  const existing = state.items.find((item) => item.message === message)
  if (existing) return existing.id

  const id = nextId++
  state.items.push({ id, kind, message, action })
  if (state.items.length > 3) state.items.shift()
  if (duration) setTimeout(() => remove(id), duration)
  return id
}

const api = {
  state: readonly(state),
  remove,
  success: (message, options) => show('success', message, options),
  error: (message, options) => show('error', message, { duration: 7000, ...options }),
  info: (message, options) => show('info', message, options),
}

export function useToast() {
  return api
}
