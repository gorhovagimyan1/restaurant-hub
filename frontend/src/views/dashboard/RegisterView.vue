<script setup>
import { useI18n } from 'vue-i18n'
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AuthShell from '@/components/auth/AuthShell.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import PasswordRules from '@/components/ui/PasswordRules.vue'
import { isStrongPassword } from '@/utils/password'

const { t } = useI18n()

const router = useRouter()
const auth = useAuthStore()

const form = reactive({
  first_name: '',
  last_name: '',
  email: '',
  phone: '',
  restaurant_name: '',
  password: '',
  password_confirmation: '',
})

const errors = ref({})
const generalError = ref(null)

// Checked in the browser as they type, mirroring RegisterRequest, so the
// button only turns on for a form the server will accept (bar a taken email).
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const REQUIRED = ['restaurant_name', 'first_name', 'last_name', 'email', 'password', 'password_confirmation']

const clientErrors = computed(() => {
  const e = {}
  for (const field of REQUIRED) {
    const value = form[field].trim()
    if (!value) e[field] = t('auth.register.required')
    else if (form[field].length > 255) e[field] = t('auth.register.tooLong')
  }
  if (!e.email && !EMAIL.test(form.email.trim())) e.email = t('auth.register.emailInvalid')
  if (!e.password && !isStrongPassword(form.password)) e.password = t('auth.register.passwordWeak')
  if (!e.password_confirmation && form.password_confirmation !== form.password) {
    e.password_confirmation = t('auth.register.mismatch')
  }
  return e
})

// A field shows its problem once it has been left (blur), not while it's
// still being filled in for the first time.
const touched = reactive({})
function touch(field) {
  touched[field] = true
}

// A server-side error (e.g. email already taken) stays until that field changes.
watch(
  () => ({ ...form }),
  (now, before) => {
    for (const field of Object.keys(now)) {
      if (now[field] !== before[field] && errors.value[field]) {
        const rest = { ...errors.value }
        delete rest[field]
        errors.value = rest
      }
    }
  },
)

const canSubmit = computed(
  () => !auth.loading && !Object.keys(clientErrors.value).length && !Object.keys(errors.value).length,
)

function fieldError(field) {
  return errors.value[field]?.[0] || (touched[field] ? clientErrors.value[field] : null)
}

async function submit() {
  if (!canSubmit.value) return
  errors.value = {}
  generalError.value = null
  try {
    await auth.register({ ...form, phone: form.phone.trim() || null })
    // First confirm the email address, when the platform asks for it.
    if (auth.mustVerifyEmail) return router.push({ name: 'verify-email' })
    // Straight to pricing rather than the dashboard: a new owner should see
    // what the product costs up front. They can still take the trial from
    // there, so this informs rather than blocks.
    // With billing switched off there is no pricing to show.
    router.push(auth.billingEnabled ? { name: 'checkout', query: { welcome: '1' } } : auth.homeRoute)
  } catch (err) {
    errors.value = err?.response?.data?.errors || {}
    if (!Object.keys(errors.value).length) {
      generalError.value = err?.response?.data?.message || t('auth.register.failed')
    }
  }
}

const inputClass =
  'w-full field'
</script>

<template>
  <AuthShell :title="t('auth.register.title')" :subtitle="t('auth.register.subtitle')">
    <form class="space-y-4" @submit.prevent="submit">
      <div>
        <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.register.restaurantName') }}</label>
        <input v-model="form.restaurant_name" type="text" required maxlength="255" :class="inputClass" @blur="touch('restaurant_name')" />
        <p v-if="fieldError('restaurant_name')" class="mt-1 text-xs text-red-600">
          {{ fieldError('restaurant_name') }}
        </p>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.firstName') }}</label>
          <input v-model="form.first_name" type="text" required maxlength="255" :class="inputClass" @blur="touch('first_name')" />
          <p v-if="fieldError('first_name')" class="mt-1 text-xs text-red-600">
            {{ fieldError('first_name') }}
          </p>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.lastName') }}</label>
          <input v-model="form.last_name" type="text" required maxlength="255" :class="inputClass" @blur="touch('last_name')" />
          <p v-if="fieldError('last_name')" class="mt-1 text-xs text-red-600">
            {{ fieldError('last_name') }}
          </p>
        </div>
      </div>

      <div>
        <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.email') }}</label>
        <input v-model="form.email" type="email" required maxlength="255" autocomplete="username" :class="inputClass" @blur="touch('email')" />
        <p v-if="fieldError('email')" class="mt-1 text-xs text-red-600">{{ fieldError('email') }}</p>
      </div>

      <div>
        <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.register.phoneOptional') }}</label>
        <input v-model="form.phone" type="text" :class="inputClass" />
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.password') }}</label>
          <PasswordInput v-model="form.password" required autocomplete="new-password" :class="inputClass" @blur="touch('password')" />
          <p v-if="fieldError('password')" class="mt-1 text-xs text-red-600">
            {{ fieldError('password') }}
          </p>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-medium text-ink-700">{{ t('auth.register.confirm') }}</label>
          <PasswordInput
            v-model="form.password_confirmation"
            required
            autocomplete="new-password"
            :class="inputClass"
            @blur="touch('password_confirmation')"
          />
          <p v-if="fieldError('password_confirmation')" class="mt-1 text-xs text-red-600">
            {{ fieldError('password_confirmation') }}
          </p>
        </div>
      </div>
      <PasswordRules :password="form.password" class="!mt-2" />

      <p v-if="generalError" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-600">
        {{ generalError }}
      </p>

      <button
        type="submit"
        :disabled="!canSubmit"
        class="btn-brand w-full rounded-xl py-3 text-sm font-semibold transition hover:-translate-y-0.5 disabled:opacity-60"
      >
        {{ auth.loading ? t('auth.register.submitting') : t('auth.register.submit') }}
      </button>
    </form>

    <p class="mt-6 text-center text-sm text-ink-500">
      {{ t('auth.register.have') }}
      <RouterLink :to="{ name: 'login' }" class="font-semibold text-brand-600 hover:underline">
        {{ t('auth.register.signIn') }}
      </RouterLink>
    </p>
  </AuthShell>
</template>
