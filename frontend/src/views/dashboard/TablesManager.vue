<script setup>
import { computed, ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { Printer } from 'lucide-vue-next'
import { useDialog } from '@/composables/useDialog'
import { useToast } from '@/composables/useToast'
import { markOnboarding } from '@/services/dashboard'
import { fetchTables, createTable, createTables, deleteTable } from '@/services/tables'
import { printTableQrs } from '@/utils/tableQr'
import TableQrCard from '@/components/dashboard/TableQrCard.vue'

const { t } = useI18n()
const dialog = useDialog()
const toast = useToast()
const tables = ref([])
const loading = ref(true)
const error = ref(null)

const newName = ref('')
const newCapacity = ref(4)
const creating = ref(false)

// 'many' adds numbered tables in one go; it's what a new restaurant needs.
const mode = ref('one')
const MAX_BULK = 50
const bulkCount = ref(10)
const bulkPrefix = ref(t('tables.defaultPrefix'))

const validCount = computed(() => {
  const n = Number(bulkCount.value)
  return Number.isInteger(n) && n >= 1 && n <= MAX_BULK ? n : 0
})

// Shows the names before they are created. Same rule as the server: carry on
// after the highest number already used with this name.
const bulkPreview = computed(() => {
  const prefix = bulkPrefix.value.trim()
  if (!prefix || !validCount.value) return ''
  const last = tables.value.reduce((max, table) => {
    const match = table.name.trim().match(/^(.*?)\s+(\d{1,6})$/)
    return match && match[1].toLowerCase() === prefix.toLowerCase() ? Math.max(max, Number(match[2])) : max
  }, 0)
  const from = `${prefix} ${last + 1}`
  return validCount.value === 1 ? from : `${from} – ${prefix} ${last + validCount.value}`
})

async function load() {
  loading.value = true
  error.value = null
  try {
    tables.value = await fetchTables()
    if (!tables.value.length) mode.value = 'many'
  } catch (err) {
    error.value = err?.response?.data?.message || t('tables.loadError')
  } finally {
    loading.value = false
  }
}

async function add() {
  const name = newName.value.trim()
  if (!name || creating.value) return
  creating.value = true
  try {
    const table = await createTable({ name, capacity: Number(newCapacity.value) || 4 })
    tables.value.push(table)
    newName.value = ''
    newCapacity.value = 4
  } catch (err) {
    error.value = err?.response?.data?.message || t('tables.createError')
  } finally {
    creating.value = false
  }
}

async function addMany() {
  if (!bulkPreview.value || creating.value) return
  creating.value = true
  error.value = null
  try {
    const created = await createTables({
      count: validCount.value,
      prefix: bulkPrefix.value.trim(),
      capacity: Number(newCapacity.value) || 4,
    })
    tables.value.push(...created)
    toast.success(t('tables.addedMany', { n: created.length }))
  } catch (err) {
    error.value = err?.response?.data?.message || t('tables.createError')
  } finally {
    creating.value = false
  }
}

async function printAll() {
  const opened = await printTableQrs(tables.value, {
    title: t('tables.title'),
    caption: t('tables.scanToOrder'),
  })
  // Ticks off the checklist's "print QR codes" step.
  if (opened) markOnboarding('qr_printed').catch(() => {})
  else toast.error(t('tables.printBlocked'))
}

async function remove(table) {
  if (!(await dialog.confirm({ message: t('tables.deleteConfirm', { name: table.name }), danger: true, confirmText: t('common.delete') }))) return
  try {
    await deleteTable(table.id)
    tables.value = tables.value.filter((t) => t.id !== table.id)
  } catch (err) {
    error.value = err?.response?.data?.message || t('tables.deleteError')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div>
        <h1 class="text-[1.375rem] font-semibold tracking-tight text-ink-900 sm:text-2xl">{{ t('tables.title') }}</h1>
        <p class="text-sm text-ink-500">
          {{ t('tables.hint') }}
        </p>
      </div>
      <button
        v-if="tables.length > 1"
        type="button"
        class="flex shrink-0 items-center justify-center gap-2 rounded-full border border-hairline bg-white px-4 py-2.5 text-sm font-semibold text-ink-700 transition hover:bg-canvas sm:py-2"
        @click="printAll"
      >
        <Printer :size="16" /> {{ t('tables.printAll', { n: tables.length }) }}
      </button>
    </header>

    <!-- Add tables: one with its own name, or several numbered ones -->
    <form class="mb-6 card p-4" @submit.prevent="mode === 'many' ? addMany() : add()">
      <div class="mb-4 inline-flex rounded-full bg-canvas p-1" role="group" :aria-label="t('tables.addMode')">
        <button
          v-for="m in ['one', 'many']"
          :key="m"
          type="button"
          :aria-pressed="mode === m"
          class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
          :class="mode === m ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-900'"
          @click="mode = m"
        >
          {{ t(`tables.mode.${m}`) }}
        </button>
      </div>

      <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <label v-if="mode === 'one'" class="block w-full sm:w-64">
          <span class="block text-xs font-medium text-ink-500">{{ t('tables.name') }}</span>
          <input v-model="newName" type="text" maxlength="60" :placeholder="t('tables.namePlaceholder')" class="mt-1 w-full field" />
        </label>
        <template v-else>
          <label class="block sm:w-28">
            <span class="block text-xs font-medium text-ink-500">{{ t('tables.howMany') }}</span>
            <input v-model="bulkCount" type="number" inputmode="numeric" min="1" :max="MAX_BULK" required class="mt-1 w-full field" @focus="$event.target.select()" />
          </label>
          <label class="block sm:w-48">
            <span class="block text-xs font-medium text-ink-500">{{ t('tables.prefix') }}</span>
            <input v-model="bulkPrefix" type="text" maxlength="50" required class="mt-1 w-full field" />
          </label>
        </template>
        <label class="block">
          <span class="block text-xs font-medium text-ink-500">{{ t(mode === 'many' ? 'tables.seatsEach' : 'tables.seats') }}</span>
          <input v-model="newCapacity" type="number" min="1" max="50" class="mt-1 w-full field sm:w-28" />
        </label>
        <button
          type="submit"
          class="w-full rounded-full bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-600 disabled:opacity-60 sm:w-auto sm:py-2"
          :disabled="creating || (mode === 'many' && !bulkPreview)"
        >
          {{ creating ? t('tables.adding') : mode === 'many' && validCount !== 1 && bulkPreview ? t('tables.addMany', { n: validCount }) : t('tables.add') }}
        </button>
      </div>

      <p v-if="mode === 'many'" class="mt-3 text-xs text-ink-500">
        {{ bulkPreview ? t('tables.willAdd', { names: bulkPreview }) : t('tables.bulkLimit', { max: MAX_BULK }) }}
      </p>
    </form>

    <p v-if="error" class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-600">{{ error }}</p>

    <div v-if="loading" class="py-16 text-center text-sm text-ink-400">{{ t('tables.loading') }}</div>

    <div
      v-else-if="tables.length === 0"
      class="rounded-2xl border border-dashed border-hairline px-6 py-16 text-center text-sm text-ink-500"
    >
      {{ t('tables.empty') }}
    </div>

    <div
      v-else
      class="grid grid-cols-1 gap-4 min-[480px]:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5"
    >
      <TableQrCard v-for="table in tables" :key="table.id" :table="table" @delete="remove" />
    </div>
  </div>
</template>
