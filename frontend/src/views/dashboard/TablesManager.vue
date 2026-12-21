<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDialog } from '@/composables/useDialog'
import { fetchTables, createTable, deleteTable } from '@/services/tables'
import TableQrCard from '@/components/dashboard/TableQrCard.vue'

const { t } = useI18n()
const dialog = useDialog()
const tables = ref([])
const loading = ref(true)
const error = ref(null)

const newName = ref('')
const newCapacity = ref(4)
const creating = ref(false)

async function load() {
  loading.value = true
  error.value = null
  try {
    tables.value = await fetchTables()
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
    <header class="mb-5">
      <h1 class="text-[1.375rem] font-semibold tracking-tight text-ink-900 sm:text-2xl">{{ t('tables.title') }}</h1>
      <p class="text-sm text-ink-500">
        {{ t('tables.hint') }}
      </p>
    </header>

    <!-- Add table -->
    <form
      class="mb-6 flex flex-col gap-3 card p-4 sm:flex-row sm:flex-wrap sm:items-end"
      @submit.prevent="add"
    >
      <div class="w-full sm:w-auto sm:flex-1">
        <label class="block text-xs font-medium text-ink-500">{{ t('tables.name') }}</label>
        <input
          v-model="newName"
          type="text"
          :placeholder="t('tables.namePlaceholder')"
          class="mt-1 w-full field sm:w-64"
        />
      </div>
      <div>
        <label class="block text-xs font-medium text-ink-500">{{ t('tables.seats') }}</label>
        <input
          v-model="newCapacity"
          type="number"
          min="1"
          max="50"
          class="mt-1 w-full field sm:w-24"
        />
      </div>
      <button
        type="submit"
        class="w-full rounded-full bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-600 disabled:opacity-60 sm:w-auto sm:py-2"
        :disabled="creating"
      >
        {{ creating ? t('tables.adding') : t('tables.add') }}
      </button>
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
