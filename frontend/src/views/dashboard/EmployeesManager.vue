<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDialog } from '@/composables/useDialog'
import { storeToRefs } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import {
  fetchEmployees,
  inviteEmployee,
  updateEmployee,
  deleteEmployee,
  ASSIGNABLE_ROLES,
  roleLabel,
} from '@/services/employees'

const { t } = useI18n()
const dialog = useDialog()
const auth = useAuthStore()
const { user } = storeToRefs(auth)

const employees = ref([])
const loading = ref(true)
const error = ref(null)
const notice = ref(null)

const form = ref({ first_name: '', last_name: '', email: '', phone: '', role: 'waiter' })
const inviting = ref(false)
const formErrors = ref({})

// Only the owner hands out (or takes away) the manager role.
const actsAsOwner = computed(() => auth.hasRole('restaurant-owner') || auth.hasRole('super-admin'))
const roleOptions = computed(() =>
  actsAsOwner.value ? ASSIGNABLE_ROLES : ASSIGNABLE_ROLES.filter((r) => r.value !== 'restaurant-manager'),
)

// Rows the current user may edit: never yourself, never an owner, and a
// fellow manager only when you are the owner.
function isManageable(employee) {
  if (employee.email === user.value?.email || employee.role === 'restaurant-owner') return false
  return employee.role !== 'restaurant-manager' || actsAsOwner.value
}

const staffCount = computed(() => employees.value.length)

async function load() {
  loading.value = true
  error.value = null
  try {
    employees.value = await fetchEmployees()
  } catch (err) {
    error.value = err?.response?.data?.message || t('employees.loadError')
  } finally {
    loading.value = false
  }
}

async function invite() {
  formErrors.value = {}
  notice.value = null
  if (inviting.value) return
  inviting.value = true
  try {
    await inviteEmployee({
      first_name: form.value.first_name.trim(),
      last_name: form.value.last_name.trim(),
      email: form.value.email.trim(),
      phone: form.value.phone.trim() || null,
      role: form.value.role,
    })
    notice.value = t('employees.invited', { email: form.value.email.trim() })
    form.value = { first_name: '', last_name: '', email: '', phone: '', role: 'waiter' }
    await load()
  } catch (err) {
    formErrors.value = err?.response?.data?.errors || {}
    if (!Object.keys(formErrors.value).length) {
      error.value = err?.response?.data?.message || t('employees.inviteError')
    }
  } finally {
    inviting.value = false
  }
}

async function changeRole(employee, role) {
  try {
    const updated = await updateEmployee(employee.id, { role, is_active: employee.is_active })
    Object.assign(employee, updated)
  } catch (err) {
    error.value = err?.response?.data?.message || t('employees.roleError')
    await load()
  }
}

async function toggleActive(employee) {
  try {
    const updated = await updateEmployee(employee.id, {
      role: employee.role,
      is_active: !employee.is_active,
    })
    Object.assign(employee, updated)
  } catch (err) {
    error.value = err?.response?.data?.message || t('employees.statusError')
    await load()
  }
}

async function remove(employee) {
  if (!(await dialog.confirm({ message: t('employees.confirmRemove', { name: employee.full_name }), danger: true, confirmText: t('common.delete') }))) return
  try {
    await deleteEmployee(employee.id)
    employees.value = employees.value.filter((e) => e.id !== employee.id)
  } catch (err) {
    error.value = err?.response?.data?.message || t('employees.removeError')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <header class="mb-5">
      <h1 class="text-[1.375rem] font-semibold tracking-tight text-ink-900 sm:text-2xl">{{ t('employees.title') }}</h1>
      <p class="text-sm text-ink-500">
        {{ t('employees.subtitle') }}
      </p>
    </header>

    <!-- Invite form -->
    <form
      class="mb-6 card p-4"
      @submit.prevent="invite"
    >
      <p class="mb-3 text-sm font-semibold text-ink-700">{{ t('employees.invite') }}</p>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div>
          <label class="block text-xs font-medium text-ink-500">{{ t('employees.firstName') }}</label>
          <input
            v-model="form.first_name"
            type="text"
            required
            class="field mt-1 w-full"
          />
          <p v-if="formErrors.first_name" class="mt-1 text-xs text-red-600">
            {{ formErrors.first_name[0] }}
          </p>
        </div>
        <div>
          <label class="block text-xs font-medium text-ink-500">{{ t('employees.lastName') }}</label>
          <input
            v-model="form.last_name"
            type="text"
            required
            class="field mt-1 w-full"
          />
          <p v-if="formErrors.last_name" class="mt-1 text-xs text-red-600">
            {{ formErrors.last_name[0] }}
          </p>
        </div>
        <div>
          <label class="block text-xs font-medium text-ink-500">{{ t('employees.email') }}</label>
          <input
            v-model="form.email"
            type="email"
            required
            class="field mt-1 w-full"
          />
          <p v-if="formErrors.email" class="mt-1 text-xs text-red-600">
            {{ formErrors.email[0] }}
          </p>
        </div>
        <div>
          <label class="block text-xs font-medium text-ink-500">{{ t('employees.phone') }}</label>
          <input
            v-model="form.phone"
            type="text"
            class="field mt-1 w-full"
          />
        </div>
        <div>
          <label class="block text-xs font-medium text-ink-500">{{ t('employees.role') }}</label>
          <select
            v-model="form.role"
            class="field field-select mt-1 w-full"
          >
            <option v-for="r in roleOptions" :key="r.value" :value="r.value">
              {{ r.label }}
            </option>
          </select>
        </div>
        <div class="flex items-end">
          <button
            type="submit"
            :disabled="inviting"
            class="w-full rounded-xl bg-brand-500 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-600 disabled:opacity-60"
          >
            {{ inviting ? t('employees.sending') : t('employees.sendInvite') }}
          </button>
        </div>
      </div>
      <p v-if="notice" class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
        {{ notice }}
      </p>
    </form>

    <p v-if="error" class="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ error }}
    </p>

    <!-- Staff list -->
    <div class="overflow-hidden card">
      <div class="flex items-center justify-between border-b border-hairline px-4 py-3">
        <p class="text-sm font-semibold text-ink-700">{{ t('employees.members') }}</p>
        <span class="text-xs text-ink-400">{{ t('employees.total', { n: staffCount }) }}</span>
      </div>

      <p v-if="loading" class="px-4 py-6 text-sm text-ink-400">{{ t('common.loading') }}</p>
      <p v-else-if="!employees.length" class="px-4 py-6 text-sm text-ink-400">
        {{ t('employees.empty') }}
      </p>

      <ul v-else class="divide-y divide-hairline">
        <li
          v-for="employee in employees"
          :key="employee.id"
          class="flex flex-wrap items-center gap-3 px-4 py-3"
        >
          <div class="min-w-0 flex-1">
            <p class="truncate font-medium text-ink-900">
              {{ employee.full_name }}
              <span
                v-if="employee.email === user?.email"
                class="ml-1 rounded bg-canvas px-1.5 py-0.5 text-xs font-normal text-ink-500"
                >{{ t('employees.you') }}</span
              >
            </p>
            <p class="truncate text-xs text-ink-400">{{ employee.email }}</p>
          </div>

          <!-- Controls: inline on desktop, own line on mobile -->
          <div class="flex w-full items-center gap-2 sm:w-auto">
            <!-- Owner / self: read-only role badge -->
            <span
              v-if="!isManageable(employee)"
              class="rounded-lg bg-canvas px-2.5 py-1 text-xs font-medium text-ink-600"
            >
              {{ employee.role === 'restaurant-owner' ? t('employees.owner') : roleLabel(employee.role) }}
            </span>

            <!-- Manageable staff: editable role -->
            <select
              v-else
              :value="employee.role"
              class="field field-select-sm py-1 pl-2.5 text-xs"
              @change="changeRole(employee, $event.target.value)"
            >
              <option v-for="r in roleOptions" :key="r.value" :value="r.value">
                {{ r.label }}
              </option>
            </select>

            <button
              v-if="isManageable(employee)"
              class="rounded-lg px-2.5 py-1 text-xs font-medium transition"
              :class="
                employee.is_active
                  ? 'bg-green-50 text-green-700 hover:bg-green-100'
                  : 'bg-canvas text-ink-500 hover:bg-hairline'
              "
              @click="toggleActive(employee)"
            >
              {{ employee.is_active ? t('employees.active') : t('employees.inactive') }}
            </button>
            <span
              v-else
              class="rounded-lg bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700"
            >
              {{ t('employees.active') }}
            </span>

            <button
              v-if="isManageable(employee)"
              class="ml-auto rounded-lg px-2 py-1 text-xs font-medium text-red-500 hover:bg-red-50 sm:ml-0"
              @click="remove(employee)"
            >
              {{ t('employees.remove') }}
            </button>
          </div>
        </li>
      </ul>
    </div>
  </div>
</template>
