import axios from 'axios'
import i18n from '@/i18n'

export const TOKEN_KEY = 'rh_token'

// Base URL is proxied to the Laravel backend in dev (see vite.config.js).
// Override with VITE_API_URL for other environments.
const http = axios.create({
  baseURL: import.meta.env.VITE_API_URL || '/api',
  headers: {
    Accept: 'application/json',
  },
  // Never leave a button spinning forever when the server or network hangs.
  timeout: 30000,
})

// The words a person sees when a request fails for reasons that aren't
// theirs to fix. Screens show `err.response.data.message` (or their own
// fallback), so putting the friendly text there covers every screen at once.
function friendlyFailure(error) {
  const t = i18n.global.t
  const response = error?.response

  if (!response) {
    // Cancelled on purpose (e.g. leaving a page): nothing to tell anyone.
    if (axios.isCancel(error)) return
    const message = error?.code === 'ECONNABORTED' ? t('errors.timeout') : t('errors.offline')
    error.response = { status: 0, data: { success: false, message, errors: {} } }
    error.friendly = true
    return
  }

  if (response.status >= 500) {
    const data = response.data
    const fromOurApi = data && typeof data === 'object' && data.success === false && data.message
    // Our API's own 503s explain themselves ("couldn't send the email");
    // anything else 5xx, or a proxy's HTML page, gets the general apology.
    if (!(fromOurApi && response.status === 503)) {
      const original = fromOurApi ? data.message : null
      response.data = { ...(fromOurApi ? data : { errors: {} }), success: false, message: t('errors.server') }
      // Locally the real message still helps; on the live site Sentry has it.
      if (import.meta.env.DEV && original) console.error('[api]', response.status, original)
      error.friendly = true
    }
  }
}

// Attach the bearer token (if any) to every request.
http.interceptors.request.use((config) => {
  // API messages and validation errors come back in the visitor's language.
  config.headers['Accept-Language'] = i18n.global.locale.value
  const token = localStorage.getItem(TOKEN_KEY)
  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }
  return config
})

// On 401, drop the token and bounce to the login screen. On 402, the
// restaurant's trial or subscription has lapsed — send them to checkout. On 409
// from the public QR flow, the table's dining session has ended (bill settled)
// — clear it and send the guest to the "scan again" screen.
http.interceptors.response.use(
  (response) => response,
  async (error) => {
    friendlyFailure(error)
    const status = error?.response?.status
    const url = error?.config?.url || ''

    if (status === 401) {
      localStorage.removeItem(TOKEN_KEY)
      const { default: router } = await import('@/router')
      if (router.currentRoute.value.name !== 'login') {
        router.push({ name: 'login' })
      }
    }

    // The account's email isn't confirmed yet (and the platform requires it).
    if (status === 403 && error?.response?.data?.errors?.code === 'email_unverified') {
      const { default: router } = await import('@/router')
      if (router.currentRoute.value.name !== 'verify-email') {
        router.push({ name: 'verify-email' })
      }
    }

    // The restaurant was suspended by the platform: sign out, and say why on
    // the login screen.
    if (status === 403 && error?.response?.data?.errors?.code === 'restaurant_suspended') {
      localStorage.removeItem(TOKEN_KEY)
      const { default: router } = await import('@/router')
      router.push({ name: 'login', query: { reason: 'suspended' } })
    }

    // Payment Required: every gated dashboard endpoint answers this once the
    // trial runs out, so catching it here means no screen has to check.
    if (status === 402) {
      const { default: router } = await import('@/router')
      if (router.currentRoute.value.name !== 'checkout') {
        router.push({ name: 'checkout' })
      }
    }

    if (status === 409 && url.includes('/public/tables/')) {
      const { useDiningStore } = await import('@/stores/dining')
      useDiningStore().end()
      const { default: router } = await import('@/router')
      if (router.currentRoute.value.name !== 'scan-required') {
        router.push({ name: 'scan-required' })
      }
    }

    return Promise.reject(error)
  },
)

export default http
