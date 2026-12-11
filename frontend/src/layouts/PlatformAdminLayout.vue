<script setup>
import { useI18n } from 'vue-i18n'
import { computed, ref, watch, onMounted } from 'vue'
import { RouterView, RouterLink, useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import {
  LayoutDashboard,
  Store,
  Users,
  ShieldCheck,
  KeyRound,
  CreditCard,
  CircleUserRound,
  LogOut,
  Menu as MenuIcon,
  X,
  LayoutList,
} from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'
import { useBillingStore } from '@/stores/billing'
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue'

const { t } = useI18n()

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { user } = storeToRefs(auth)

// Mobile slide-in navigation.
const navOpen = ref(false)
watch(() => route.fullPath, () => (navOpen.value = false))

const nav = computed(() => [
  { name: 'admin-overview', label: t('shell.nav.overview'), icon: LayoutDashboard, exact: true },
  { name: 'admin-restaurants', label: t('shell.admin.restaurants'), icon: Store },
  { name: 'admin-users', label: t('shell.admin.users'), icon: Users },
  ...(auth.billingEnabled
    ? [{ name: 'admin-payments', label: t('shell.admin.payments'), icon: CreditCard }]
    : []),
  { name: 'admin-roles', label: t('shell.admin.roles'), icon: KeyRound },
  { name: 'admin-categories', label: t('catalog.nav'), icon: LayoutList },
])

// Unconfirmed payments are money not yet recognised, so the count sits in the
// nav rather than waiting to be discovered on the screen itself. It lives in
// the store so confirming one on the queue screen clears the badge here.
const billing = useBillingStore()
const { pendingCount: pendingPayments } = storeToRefs(billing)

const linkClass =
  'flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-canvas'
const activeClass = 'bg-brand-50 text-brand-700 font-semibold ring-1 ring-brand-100'

onMounted(async () => {
  if (!user.value) {
    try {
      await auth.fetchMe()
    } catch {
      // interceptor handles the redirect on 401
      return
    }
  }
  if (auth.billingEnabled) billing.refreshPendingCount()
})

// Keep the badge honest after an admin confirms something on the queue screen.
watch(
  () => route.fullPath,
  () => auth.billingEnabled && billing.refreshPendingCount(),
)

async function logout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="flex min-h-screen bg-canvas text-ink-800">
    <!-- Mobile drawer backdrop -->
    <div v-if="navOpen" class="fixed inset-0 z-40 bg-black/40 sm:hidden" @click="navOpen = false"></div>

    <!-- Sidebar -->
    <aside
      class="fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col border-r border-hairline bg-white transition-transform duration-200 sm:static sm:z-auto sm:translate-x-0"
      :class="navOpen ? 'translate-x-0 shadow-xl' : '-translate-x-full'"
    >
      <div class="flex items-center gap-1 border-b border-hairline/70 px-3 py-3">
        <!-- Clicking the brand mark returns to the platform overview. -->
        <RouterLink
          :to="{ name: 'admin-overview' }"
          class="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-2 py-1.5 transition hover:bg-canvas"
          :title="t('shell.admin.goOverview')"
        >
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-slate-700 to-slate-900 text-white shadow-sm">
            <ShieldCheck :size="20" :stroke-width="2.25" />
          </span>
          <span class="min-w-0 flex-1">
            <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500">
              {{ t('shell.admin.platform') }}
            </span>
            <span class="block truncate font-bold text-ink-900">{{ t('shell.admin.administration') }}</span>
          </span>
        </RouterLink>
        <button
          class="shrink-0 rounded-lg p-1 text-ink-400 transition hover:bg-canvas sm:hidden"
          :aria-label="t('shell.closeMenu')"
          @click="navOpen = false"
        >
          <X :size="20" />
        </button>
      </div>

      <nav class="flex-1 space-y-1 p-3">
        <RouterLink
          v-for="item in nav"
          :key="item.name"
          :to="{ name: item.name }"
          :class="linkClass"
          :active-class="item.exact ? undefined : activeClass"
          :exact-active-class="item.exact ? activeClass : undefined"
        >
          <component :is="item.icon" :size="18" class="shrink-0" />
          <span class="min-w-0 flex-1">{{ item.label }}</span>
          <span
            v-if="item.name === 'admin-payments' && pendingPayments"
            class="shrink-0 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800"
          >
            {{ pendingPayments }}
          </span>
        </RouterLink>
      </nav>

      <div class="border-t border-hairline/70 p-3">
        <div class="mb-2 hidden px-1 sm:block"><LanguageSwitcher /></div>
        <RouterLink :to="{ name: 'profile' }" :class="linkClass">
          <CircleUserRound :size="18" class="shrink-0" />
          <span class="truncate">{{ user?.full_name || t('shell.myProfile') }}</span>
        </RouterLink>
        <button :class="[linkClass, 'mt-1 w-full text-left']" @click="logout">
          <LogOut :size="18" class="shrink-0" />
          {{ t('shell.signOut') }}
        </button>
      </div>
    </aside>

    <!-- Main -->
    <div class="flex min-w-0 flex-1 flex-col">
      <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-hairline bg-white/90 px-4 py-3 backdrop-blur sm:hidden">
        <button class="rounded-lg p-1.5 text-ink-600 hover:bg-canvas" :aria-label="t('shell.openMenu')" @click="navOpen = true">
          <MenuIcon :size="22" />
        </button>
        <span class="min-w-0 flex-1 truncate font-bold">{{ t('shell.admin.platformAdmin') }}</span>
        <LanguageSwitcher />
        <button class="flex items-center gap-1.5 text-sm text-ink-500" @click="logout">
          <LogOut :size="16" /> {{ t('shell.signOut') }}
        </button>
      </header>
      <main class="flex-1 overflow-y-auto p-5">
        <RouterView />
      </main>
    </div>
  </div>
</template>
