import { reactive, readonly } from 'vue'

// One app-wide dialog, rendered by <AppDialog> in App.vue. Use it instead of
// window.alert / window.confirm:
//
//   const { confirm, alert } = useDialog()
//   if (!(await confirm({ message: t('tables.deleteConfirm'), danger: true }))) return
//   await alert(t('something.failed'))
//
// confirm() resolves true (confirmed) or false (cancelled, Esc, backdrop);
// alert() resolves once it's closed.

const state = reactive({
  open: false,
  kind: 'confirm', // 'confirm' | 'alert'
  title: '',
  message: '',
  confirmText: '',
  cancelText: '',
  danger: false,
})

let resolver = null

function settle(value) {
  const resolve = resolver
  resolver = null
  state.open = false
  resolve?.(value)
}

function show(kind, options) {
  // A new dialog replaces one that is still open; the old one counts as cancelled.
  if (resolver) settle(false)

  const opts = typeof options === 'string' ? { message: options } : options || {}
  Object.assign(state, {
    open: true,
    kind,
    title: opts.title || '',
    message: opts.message || '',
    confirmText: opts.confirmText || '',
    cancelText: opts.cancelText || '',
    danger: !!opts.danger,
  })

  return new Promise((resolve) => {
    resolver = resolve
  })
}

export function useDialog() {
  return {
    confirm: (options) => show('confirm', options),
    alert: (options) => show('alert', options).then(() => undefined),
  }
}

// For <AppDialog> only.
export function useDialogState() {
  return {
    state: readonly(state),
    accept: () => settle(true),
    dismiss: () => settle(false),
  }
}
