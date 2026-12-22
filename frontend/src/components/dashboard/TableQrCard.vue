<script setup>
/* oxlint-disable no-useless-escape -- see printQr(): the `<\/script>` escape is required. */
import { ref, computed, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import QRCode from 'qrcode'
import { X } from 'lucide-vue-next'
import { markOnboarding } from '@/services/dashboard'

const props = defineProps({
  table: { type: Object, required: true },
})

const { t } = useI18n()
const emit = defineEmits(['delete'])

// The URL a customer lands on after scanning — resolved by /t/:token.
const orderUrl = computed(() =>
  props.table.qr_token ? `${window.location.origin}/t/${props.table.qr_token}` : '',
)

const dataUrl = ref('')

const { te } = useI18n()
const statusLabel = computed(() =>
  te(`tables.status.${props.table.status}`) ? t(`tables.status.${props.table.status}`) : props.table.status,
)

watchEffect(async () => {
  if (!orderUrl.value) {
    dataUrl.value = ''
    return
  }
  try {
    dataUrl.value = await QRCode.toDataURL(orderUrl.value, {
      width: 320,
      margin: 1,
      color: { dark: '#1c1917', light: '#ffffff' },
    })
  } catch {
    dataUrl.value = ''
  }
})

// Getting the code onto paper ticks off the checklist's "print QR codes" step.
function markPrinted() {
  markOnboarding('qr_printed').catch(() => {})
}

function download() {
  if (!dataUrl.value) return
  markPrinted()
  const link = document.createElement('a')
  link.href = dataUrl.value
  link.download = `${props.table.name.replace(/\s+/g, '-').toLowerCase()}-qr.png`
  link.click()
}

const esc = (v) => String(v).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c])

function print() {
  if (!dataUrl.value) return
  markPrinted()
  const win = window.open('', '_blank')
  if (!win) return
  // The `<\/script>` below MUST keep its backslash: an unescaped closing tag
  // would terminate this component's own script block when the SFC is parsed.
  // no-useless-escape flags it and its autofix breaks the build, so the rule
  // is turned off for this file rather than obeyed.
  win.document.write(`
    <html><head><title>${esc(t('tables.printTitle', { name: props.table.name }))}</title>
    <style>
      body { font-family: system-ui, sans-serif; text-align:center; padding:40px; }
      h1 { font-size:28px; margin:0 0 4px; }
      p { color:#666; margin:0 0 24px; }
      img { width:320px; height:320px; }
    </style></head>
    <body>
      <h1>${esc(props.table.name)}</h1>
      <p>${esc(t('tables.scanToOrder'))}</p>
      <img src="${dataUrl.value}" />
      <script>window.onload = () => { window.print(); }<\/script>
    </body></html>
  `)
  win.document.close()
}
</script>

<template>
  <article class="flex flex-col card p-4">
    <div class="flex items-center justify-between">
      <h3 class="min-w-0 truncate font-bold text-ink-900">{{ table.name }}</h3>
      <span
        class="ml-2 shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
        :class="table.status === 'occupied' ? 'bg-brand-100 text-brand-700' : 'bg-canvas text-ink-500'"
      >
        {{ statusLabel }}
      </span>
    </div>

    <div class="mx-auto mt-3 grid aspect-square w-full max-w-[220px] place-items-center rounded-xl bg-canvas p-3">
      <img v-if="dataUrl" :src="dataUrl" :alt="t('tables.qrAlt', { name: table.name })" class="h-full w-full object-contain" />
      <span v-else class="text-xs text-ink-400">{{ t('tables.noQr') }}</span>
    </div>

    <p class="mt-2 truncate text-xs text-ink-400" :title="orderUrl">{{ orderUrl }}</p>

    <div class="mt-3 flex items-center gap-2">
      <button
        class="min-w-0 flex-1 truncate rounded-full bg-brand-500 px-2 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-600"
        @click="print"
      >
        {{ t('tables.print') }}
      </button>
      <button
        class="min-w-0 flex-1 truncate rounded-full border border-hairline px-2 py-1.5 text-xs font-semibold text-ink-600 transition hover:bg-canvas"
        @click="download"
      >
        {{ t('tables.download') }}
      </button>
      <button
        class="grid h-8 w-8 shrink-0 place-items-center rounded-full border border-hairline text-ink-400 transition hover:bg-red-50 hover:text-red-500"
        :title="t('tables.deleteTitle')" :aria-label="t('tables.deleteTitle')"
        @click="emit('delete', table)"
      >
        <X :size="14" />
      </button>
    </div>
  </article>
</template>
