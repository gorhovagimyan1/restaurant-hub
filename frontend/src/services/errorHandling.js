import i18n from '@/i18n'
import { useToast } from '@/composables/useToast'

// Last line of defence for errors no screen handled: the person gets a short,
// translated note instead of a blank or frozen page, and Sentry (which wraps
// app.config.errorHandler) still gets the details.

const RELOAD_KEY = 'or_chunk_reload_at'

// After a deploy, a tab opened earlier asks for page files that no longer
// exist. Loading the new version fixes it, so reload, at most once a minute
// so a real outage can't loop.
export function isStaleChunk(err) {
  const msg = String(err?.message || err || '')
  return /dynamically imported module|Importing a module script failed|error loading dynamically imported module|Failed to fetch dynamically/i.test(msg)
}

let reloading = false

// Whether this page is already on its way to the new version.
export const isReloading = () => reloading

function reloadOnce(to) {
  const last = Number(sessionStorage.getItem(RELOAD_KEY) || 0)
  if (Date.now() - last < 60_000) return false
  sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
  reloading = true
  window.location.assign(to || window.location.href)
  return true
}

function tell(err) {
  const toast = useToast()
  const t = i18n.global.t
  // Request failures already carry a friendly message (see services/http.js).
  const message = err?.isAxiosError ? err.response?.data?.message || t('errors.unexpected') : t('errors.unexpected')
  toast.error(message, { action: { label: t('errors.reload'), run: () => window.location.reload() } })
}

export function installErrorHandling(app, router) {
  app.config.errorHandler = (err, instance, info) => {
    console.error(err, info)
    tell(err)
  }

  router.onError((err, to) => {
    if (isStaleChunk(err) && reloadOnce(to?.fullPath)) return
    console.error(err)
    tell(err)
  })

  window.addEventListener('unhandledrejection', (event) => {
    const err = event.reason
    // A 401/402/403-unverified/409 is already handled by redirecting.
    const status = err?.response?.status
    if (err?.isAxiosError && [401, 402, 409].includes(status)) return
    if (err?.isAxiosError && status === 403 && err.response?.data?.errors?.code === 'email_unverified') return
    if (isStaleChunk(err) && reloadOnce()) return
    tell(err)
  })
}
