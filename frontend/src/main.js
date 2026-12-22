import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import router from './router'
import i18n from './i18n'
import { initSentry } from './sentry'
import { installErrorHandling } from './services/errorHandling'

const app = createApp(App)

// Ours first: Sentry wraps app.config.errorHandler and calls it after reporting.
installErrorHandling(app, router)
initSentry(app, router)

app.use(createPinia())
app.use(router)
app.use(i18n)

app.mount('#app')
