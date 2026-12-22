import * as Sentry from '@sentry/vue'

// Error tracking, tracing and Session Replay for the SPA (Sentry project
// orderrest-frontend). Off unless the build was given VITE_SENTRY_DSN.
const environment = (() => {
  const host = window.location.hostname
  if (host === 'orderrest.com' || host === 'www.orderrest.com') return 'production'
  if (host.startsWith('staging.')) return 'staging'
  return 'development'
})()

export function initSentry(app, router) {
  const dsn = import.meta.env.VITE_SENTRY_DSN
  if (!dsn) return

  Sentry.init({
    app,
    dsn,
    environment,
    release: import.meta.env.VITE_SENTRY_RELEASE || undefined,
    integrations: [
      Sentry.browserTracingIntegration({ router }),
      // Text, inputs and images are masked by default, so replays show the
      // layout and clicks, not guests' names or what staff type.
      Sentry.replayIntegration(),
    ],
    // Every trace in development and on staging, 10% in production.
    tracesSampleRate: environment === 'production' ? 0.1 : 1.0,
    // The API is same-origin (/api), so only it gets trace headers.
    tracePropagationTargets: [/^\/api\//, window.location.origin],
    replaysSessionSampleRate: environment === 'production' ? 0.05 : 0,
    replaysOnErrorSampleRate: 1.0,
    enableLogs: true,
  })
}

export function setSentryUser(user) {
  Sentry.setUser(user ? { id: String(user.id) } : null)
}
