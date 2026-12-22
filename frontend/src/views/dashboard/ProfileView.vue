<script setup>
import { useI18n } from 'vue-i18n'
import { computed, onMounted, reactive, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue'
import PasswordInput from '@/components/ui/PasswordInput.vue'
import PasswordRules from '@/components/ui/PasswordRules.vue'
import { isStrongPassword } from '@/utils/password'

const { t } = useI18n()

const auth = useAuthStore()
const router = useRouter()
const { user } = storeToRefs(auth)

// --- Profile details form ---
const profile = reactive({ first_name: '', last_name: '', email: '', phone: '', current_password: '' })
// A new email address needs the current password (the server checks it too).
const emailChanged = computed(
  () => !!user.value && profile.email.trim().toLowerCase() !== (user.value.email || '').toLowerCase(),
)
const profileErrors = ref({})
const profileMessage = ref(null)
const savingProfile = ref(false)

// --- Change password form ---
const pw = reactive({ current_password: '', password: '', password_confirmation: '' })
const pwErrors = ref({})
const pwMessage = ref(null)
const savingPassword = ref(false)

function syncProfile() {
  if (!user.value) return
  profile.first_name = user.value.first_name ?? ''
  profile.last_name = user.value.last_name ?? ''
  profile.email = user.value.email ?? ''
  profile.phone = user.value.phone ?? ''
}

onMounted(async () => {
  if (!user.value) {
    try {
      await auth.fetchMe()
    } catch {
      return // interceptor handles the 401 redirect
    }
  }
  syncProfile()
})

async function saveProfile() {
  profileErrors.value = {}
  profileMessage.value = null
  savingProfile.value = true
  try {
    const { current_password, ...details } = profile
    await auth.updateProfile(emailChanged.value ? { ...details, current_password } : details)
    profile.current_password = ''
    // A changed address has to be confirmed before going on.
    if (auth.mustVerifyEmail) return router.push({ name: 'verify-email' })
    profileMessage.value = t('auth.profile.updated')
  } catch (err) {
    profileErrors.value = err?.response?.data?.errors || {}
    if (!Object.keys(profileErrors.value).length) {
      profileErrors.value = { _: [err?.response?.data?.message || t('auth.profile.updateFailed')] }
    }
  } finally {
    savingProfile.value = false
  }
}

async function savePassword() {
  pwErrors.value = {}
  pwMessage.value = null
  savingPassword.value = true
  try {
    pwMessage.value = await auth.changePassword({ ...pw })
    pw.current_password = ''
    pw.password = ''
    pw.password_confirmation = ''
  } catch (err) {
    pwErrors.value = err?.response?.data?.errors || {}
    if (!Object.keys(pwErrors.value).length) {
      pwErrors.value = { _: [err?.response?.data?.message || t('auth.profile.changeFailed')] }
    }
  } finally {
    savingPassword.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-canvas text-ink-800">
    <header class="border-b border-hairline bg-white px-5 py-3">
      <div class="mx-auto flex max-w-2xl items-center justify-between gap-3">
        <RouterLink :to="auth.homeRoute" class="text-sm text-ink-500 hover:text-brand-600">
          {{ t('auth.profile.back') }}
        </RouterLink>
        <span class="font-bold">{{ t('auth.profile.title') }}</span>
        <LanguageSwitcher />
      </div>
    </header>

    <main class="mx-auto max-w-2xl space-y-6 p-5">
      <!-- Profile details -->
      <section class="card p-6">
        <h2 class="text-lg font-bold text-ink-900">{{ t('auth.profile.details') }}</h2>
        <p v-if="user?.roles?.length" class="mt-1 text-xs text-ink-400">
          {{ t('auth.profile.role', { roles: user.roles.join(', ') }) }}
        </p>

        <form class="mt-4 space-y-4" @submit.prevent="saveProfile">
          <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.firstName') }}</label>
              <input
                v-model="profile.first_name"
                type="text"
                required
                class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
              />
              <p v-if="profileErrors.first_name" class="mt-1 text-xs text-red-600">
                {{ profileErrors.first_name[0] }}
              </p>
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.lastName') }}</label>
              <input
                v-model="profile.last_name"
                type="text"
                required
                class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
              />
              <p v-if="profileErrors.last_name" class="mt-1 text-xs text-red-600">
                {{ profileErrors.last_name[0] }}
              </p>
            </div>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.email') }}</label>
            <input
              v-model="profile.email"
              type="email"
              required
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <p v-if="profileErrors.email" class="mt-1 text-xs text-red-600">
              {{ profileErrors.email[0] }}
            </p>
          </div>
          <div v-if="emailChanged">
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.profile.current') }}</label>
            <PasswordInput
              v-model="profile.current_password"
              required
              autocomplete="current-password"
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <p v-if="profileErrors.current_password" class="mt-1 text-xs text-red-600">
              {{ profileErrors.current_password[0] }}
            </p>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.phone') }}</label>
            <input
              v-model="profile.phone"
              type="text"
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <p v-if="profileErrors.phone" class="mt-1 text-xs text-red-600">
              {{ profileErrors.phone[0] }}
            </p>
          </div>

          <p v-if="profileErrors._" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
            {{ profileErrors._[0] }}
          </p>
          <p v-if="profileMessage" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
            {{ profileMessage }}
          </p>

          <button
            type="submit"
            :disabled="savingProfile"
            class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-600 disabled:opacity-60"
          >
            {{ savingProfile ? t('auth.profile.saving') : t('auth.profile.save') }}
          </button>
        </form>
      </section>

      <!-- Change password -->
      <section class="card p-6">
        <h2 class="text-lg font-bold text-ink-900">{{ t('auth.profile.changePassword') }}</h2>
        <p class="mt-1 text-xs text-ink-400">
          {{ t('auth.profile.changeHint') }}
        </p>

        <form class="mt-4 space-y-4" @submit.prevent="savePassword">
          <div>
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.profile.current') }}</label>
            <PasswordInput
              v-model="pw.current_password"
              required
              autocomplete="current-password"
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <p v-if="pwErrors.current_password" class="mt-1 text-xs text-red-600">
              {{ pwErrors.current_password[0] }}
            </p>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.profile.newPassword') }}</label>
            <PasswordInput
              v-model="pw.password"
              required
              autocomplete="new-password"
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <PasswordRules :password="pw.password" />
            <p v-if="pwErrors.password" class="mt-1 text-xs text-red-600">
              {{ pwErrors.password[0] }}
            </p>
          </div>
          <div>
            <label class="mb-1 block text-sm font-medium text-ink-700">{{ t('auth.profile.confirmNew') }}</label>
            <PasswordInput
              v-model="pw.password_confirmation"
              required
              autocomplete="new-password"
              class="w-full rounded-lg border border-hairline-strong px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-200"
            />
            <p v-if="pw.password_confirmation && pw.password_confirmation !== pw.password" class="mt-1 text-xs text-red-600">{{ t('auth.register.mismatch') }}</p>
          </div>

          <p v-if="pwErrors._" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">
            {{ pwErrors._[0] }}
          </p>
          <p v-if="pwMessage" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
            {{ pwMessage }}
          </p>

          <button
            type="submit"
            :disabled="savingPassword || !pw.current_password || !isStrongPassword(pw.password) || pw.password !== pw.password_confirmation"
            class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-600 disabled:opacity-60"
          >
            {{ savingPassword ? t('auth.profile.updating') : t('auth.profile.changePassword') }}
          </button>
        </form>
      </section>
    </main>
  </div>
</template>
