<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { MailCheck, MailWarning } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'
import AuthShell from '@/components/auth/AuthShell.vue'

// Three ways in:
//  - after sign-up / sign-in with an unconfirmed email: "check your inbox"
//  - from the emailed link, ?status=verified: confirmed, continue
//  - from an old or broken link, ?status=expired|invalid: send a new one
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const status = computed(() => route.query.status || 'pending')
const signedIn = computed(() => auth.isAuthenticated)

const sending = ref(false)
const checking = ref(false)
const notice = ref(null)
const error = ref(null)

onMounted(async () => {
  if (!signedIn.value) return
  try {
    await auth.fetchMe()
  } catch {
    return
  }
  // Already confirmed (or verification switched off): nothing to do here.
  if (status.value === 'pending' && !auth.mustVerifyEmail) {
    router.replace(auth.homeRoute)
  }
})

async function resend() {
  error.value = null
  notice.value = null
  sending.value = true
  try {
    notice.value = await auth.resendVerificationEmail()
  } catch (err) {
    error.value =
      err?.response?.status === 429
        ? t('auth.verify.tooMany')
        : err?.response?.data?.message || t('auth.verify.sendFailed')
  } finally {
    sending.value = false
  }
}

// "I've confirmed it": the link may have been opened on another device.
async function checkAgain() {
  error.value = null
  notice.value = null
  checking.value = true
  try {
    await auth.fetchMe()
    if (auth.mustVerifyEmail) {
      error.value = t('auth.verify.stillPending')
    } else {
      router.replace(auth.homeRoute)
    }
  } finally {
    checking.value = false
  }
}

function goOn() {
  router.replace(signedIn.value ? auth.homeRoute : { name: 'login' })
}

async function signOut() {
  await auth.logout()
  router.replace({ name: 'login' })
}

const primaryButton =
  'w-full rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-600 disabled:opacity-60'
const secondaryButton =
  'w-full rounded-xl border border-hairline-strong px-5 py-2.5 text-sm font-medium text-ink-700 transition hover:bg-canvas disabled:opacity-60'
</script>

<template>
  <AuthShell>
    <!-- Confirmed from the emailed link -->
    <div v-if="status === 'verified'" class="space-y-5 text-center">
      <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-green-50 text-green-600">
        <MailCheck :size="28" />
      </span>
      <div>
        <h1 class="text-[1.375rem] font-semibold tracking-tight text-ink-900">{{ t('auth.verify.doneTitle') }}</h1>
        <p class="mt-1 text-sm text-ink-500">
          {{ signedIn ? t('auth.verify.doneSignedIn') : t('auth.verify.doneSignIn') }}
        </p>
      </div>
      <button type="button" :class="primaryButton" @click="goOn">
        {{ signedIn ? t('auth.verify.continue') : t('auth.login.submit') }}
      </button>
    </div>

    <!-- Waiting for the click, or the link was old / broken -->
    <div v-else class="space-y-5">
      <div class="text-center">
        <span
          class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl"
          :class="status === 'pending' ? 'bg-brand-50 text-brand-600' : 'bg-amber-50 text-amber-600'"
        >
          <MailCheck v-if="status === 'pending'" :size="28" />
          <MailWarning v-else :size="28" />
        </span>
        <h1 class="mt-4 text-[1.375rem] font-semibold tracking-tight text-ink-900">
          {{ status === 'pending' ? t('auth.verify.title') : t('auth.verify.badLinkTitle') }}
        </h1>
        <p class="mt-1 text-sm text-ink-500">
          <i18n-t v-if="status === 'pending'" keypath="auth.verify.sentTo" scope="global">
            <template #email>
              <span class="font-medium text-ink-800">{{ auth.user?.email }}</span>
            </template>
          </i18n-t>
          <template v-else>{{ status === 'expired' ? t('auth.verify.expired') : t('auth.verify.invalid') }}</template>
        </p>
      </div>

      <p v-if="notice" class="rounded-xl bg-green-50 px-3 py-2 text-sm text-green-700">{{ notice }}</p>
      <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>

      <template v-if="signedIn">
        <div class="space-y-2">
          <button v-if="status === 'pending'" type="button" :class="primaryButton" :disabled="checking" @click="checkAgain">
            {{ t('auth.verify.confirmedIt') }}
          </button>
          <button
            type="button"
            :class="status === 'pending' ? secondaryButton : primaryButton"
            :disabled="sending"
            @click="resend"
          >
            {{ sending ? t('auth.verify.sending') : t('auth.verify.resend') }}
          </button>
        </div>
        <p class="text-center text-xs text-ink-400">
          {{ t('auth.verify.checkSpam') }}
          <RouterLink :to="{ name: 'profile' }" class="font-medium text-brand-600 hover:text-brand-700">
            {{ t('auth.verify.wrongEmail') }}
          </RouterLink>
        </p>
        <button type="button" class="block w-full text-center text-xs text-ink-400 hover:text-brand-600" @click="signOut">
          {{ t('auth.verify.signOut') }}
        </button>
      </template>

      <template v-else>
        <p class="text-center text-sm text-ink-500">{{ t('auth.verify.signInToResend') }}</p>
        <RouterLink :to="{ name: 'login' }" :class="primaryButton" class="block text-center">
          {{ t('auth.login.submit') }}
        </RouterLink>
      </template>
    </div>
  </AuthShell>
</template>
