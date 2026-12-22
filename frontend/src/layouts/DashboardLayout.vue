<script setup>
import { useI18n } from 'vue-i18n'
import { computed, ref, watch, onMounted } from 'vue'
import { RouterView, RouterLink, useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import {
  LayoutDashboard,
  ReceiptText,
  ClipboardList,
  ChefHat,
  Martini,
  BookOpen,
  Palette,
  QrCode,
  MessageSquareText,
  Users,
  Settings,
  ExternalLink,
  UtensilsCrossed,
  LogOut,
  Menu as MenuIcon,
  X,
} from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'
import { useDashboardStore } from '@/stores/dashboard'
import { useBillingStore } from '@/stores/billing'
import TrialBanner from '@/components/dashboard/TrialBanner.vue'
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue'
import StockAlertsBanner from '@/components/dashboard/StockAlertsBanner.vue'

const { t } = useI18n()

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const dashboard = useDashboardStore()
const billing = useBillingStore()
const { restaurant } = storeToRefs(dashboard)
const { user } = storeToRefs(auth)

// Mobile slide-in navigation.
const navOpen = ref(false)
watch(() => route.fullPath, () => (navOpen.value = false))

// Grouped so the sidebar reads as "what's happening now" vs "what I've set up"
// rather than one long undifferentiated list.
const sections = computed(() =>
  [
    {
      label: t('shell.sections.operations'),
      items: [
        { name: 'dashboard-overview', label: t('shell.nav.overview'), icon: LayoutDashboard, exact: true },
        { name: 'dashboard-orders', label: t('shell.nav.liveOrders'), icon: ReceiptText, exact: true },
        { name: 'dashboard-orders-history', label: t('shell.nav.allOrders'), icon: ClipboardList },
        { name: 'kitchen', label: t('shell.kitchenDisplay'), icon: ChefHat },
        { name: 'bar', label: t('shell.barDisplay'), icon: Martini },
      ],
    },
    {
      label: t('shell.sections.restaurant'),
      items: [
        { name: 'dashboard-menu', label: t('shell.nav.menu'), icon: BookOpen, exact: true },
        {
          name: 'dashboard-design',
          label: t('shell.nav.menuDesign'),
          icon: Palette,
          show: auth.can('restaurant.manage'),
        },
        { name: 'dashboard-reviews', label: t('shell.nav.reviews'), icon: MessageSquareText, show: auth.can('products.manage') },
        { name: 'dashboard-tables', label: t('shell.nav.tables'), icon: QrCode },
        { name: 'dashboard-team', label: t('shell.nav.team'), icon: Users, show: auth.can('employees.manage') },
        {
          name: 'dashboard-settings',
          label: t('shell.nav.settings'),
          icon: Settings,
          show: auth.can('restaurant.manage'),
        },
      ],
    },
  ]
    .map((section) => ({ ...section, items: section.items.filter((i) => i.show !== false) }))
    .filter((section) => section.items.length),
)

// The current screen's name, shown in the desktop top bar.
const currentLabel = computed(() => {
  for (const section of sections.value) {
    const match = section.items.find((item) => item.name === route.name)
    if (match) return match.label
  }
  return t('shell.dashboard')
})

// Each link: an icon tile + label; the active one gets a soft brand pill,
// a tinted tile and a small accent bar on the left (see .nav-link in CSS).
const linkClass = 'nav-link group'
const activeClass = 'nav-link-active'

onMounted(async () => {
  if (!user.value) {
    try {
      await auth.fetchMe()
    } catch {
      // interceptor handles the redirect on 401
      return
    }
  }
  // Kitchen/waiter staff don't have menu-management access — send them to
  // their display instead of loading (and failing) the owner dashboard.
  if (auth.isKitchenOnly) {
    router.replace(auth.homeRoute)
    return
  }
  if (!restaurant.value) {
    try {
      await dashboard.init()
    } catch {
      // A lapsed subscription answers 402 here; the http interceptor has
      // already redirected to checkout, so there is nothing to do but stop.
      return
    }
  }

  // Drives the countdown banner. Only the owner can act on it, and only they
  // may read it — asking as a waiter would just earn a 403.
  if (auth.can('billing.manage')) {
    billing.load()
  }
})

async function logout() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="flex min-h-screen bg-canvas text-ink-800">
    <!-- Mobile drawer backdrop -->
    <div
      v-if="navOpen"
      class="fixed inset-0 z-40 bg-ink-900/40 backdrop-blur-[2px] sm:hidden"
      @click="navOpen = false"
    ></div>

    <!-- Sidebar: static on desktop, slide-in drawer on mobile -->
    <aside
      class="fixed inset-y-0 left-0 z-50 flex w-[17rem] shrink-0 flex-col border-r border-hairline bg-gradient-to-b from-surface via-surface to-brand-50/40 transition-transform duration-200 sm:sticky sm:top-0 sm:z-auto sm:h-screen sm:translate-x-0"
      :class="navOpen ? 'translate-x-0 shadow-pop' : '-translate-x-full'"
    >
      <div class="flex items-center gap-1 px-3 py-4">
        <!-- The brand block doubles as the way home, as it does on most apps. -->
        <RouterLink
          :to="{ name: 'dashboard-overview' }"
          class="flex min-w-0 flex-1 items-center gap-3 rounded-2xl border border-hairline bg-surface px-3 py-2.5 shadow-[0_1px_2px_rgb(16_21_28/0.04)] transition hover:border-brand-200 hover:shadow-[0_6px_18px_-10px_rgb(5_150_105/0.45)]"
          :title="t('shell.goOverview', { name: restaurant?.name || t('auth.brand') })"
        >
          <span
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-[0_6px_16px_-6px_rgba(5,150,105,0.8)]"
          >
            <UtensilsCrossed :size="18" :stroke-width="2.25" />
          </span>
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold text-ink-900">
              {{ restaurant?.name || t('auth.brand') }}
            </span>
            <span class="block truncate text-xs text-ink-400">OrderRest</span>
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

      <nav class="flex-1 overflow-y-auto px-3 pb-3">
        <div v-for="section in sections" :key="section.label" class="mb-5 last:mb-0">
          <p class="px-3 pb-2 text-[0.6875rem] font-semibold uppercase tracking-[0.08em] text-ink-400">{{ section.label }}</p>
          <div class="space-y-1">
            <RouterLink
              v-for="item in section.items"
              :key="item.name"
              :to="{ name: item.name }"
              :class="linkClass"
              :active-class="item.exact ? undefined : activeClass"
              :exact-active-class="item.exact ? activeClass : undefined"
            >
              <span class="nav-icon">
                <component :is="item.icon" :size="16" :stroke-width="2" />
              </span>
              <span class="truncate">{{ item.label }}</span>
            </RouterLink>
          </div>
        </div>

        <div class="mt-5 px-1">
          <a
            :href="restaurant ? `/r/${restaurant.slug}` : '/'"
            target="_blank"
            class="group flex items-center justify-between gap-2 rounded-2xl bg-gradient-to-br from-brand-500 to-accent-500 px-4 py-3 text-sm font-semibold text-white shadow-[0_10px_24px_-12px_rgb(5_150_105/0.9)] transition hover:-translate-y-0.5 hover:shadow-[0_14px_28px_-12px_rgb(5_150_105/0.9)]"
          >
            {{ t('shell.viewMenu') }}
            <ExternalLink :size="15" class="shrink-0 opacity-80 transition group-hover:opacity-100" />
          </a>
        </div>
      </nav>

      <div class="p-3">
        <div class="flex items-center gap-2 rounded-2xl border border-hairline bg-surface p-2 shadow-[0_1px_2px_rgb(16_21_28/0.04)]">
          <RouterLink
            :to="{ name: 'profile' }"
            class="flex min-w-0 flex-1 items-center gap-3 rounded-xl px-1.5 py-1 transition hover:bg-canvas"
            :title="t('shell.myProfile')"
          >
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-ink-700 to-ink-900 text-sm font-semibold text-white">
              {{ (user?.full_name || '?').charAt(0).toUpperCase() }}
            </span>
            <span class="min-w-0 flex-1">
              <span class="block truncate text-sm font-semibold text-ink-900">{{ user?.full_name || t('shell.myProfile') }}</span>
              <span class="block truncate text-xs text-ink-400">{{ user?.email }}</span>
            </span>
          </RouterLink>
          <button
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-ink-400 transition hover:bg-red-50 hover:text-red-600"
            :title="t('shell.signOut')"
            :aria-label="t('shell.signOut')"
            @click="logout"
          >
            <LogOut :size="17" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- Mobile bar -->
      <header
        class="sticky top-0 z-30 flex items-center gap-3 border-b border-hairline bg-surface/85 px-4 py-3 backdrop-blur sm:hidden"
      >
        <button
          class="rounded-lg p-1.5 text-ink-600 transition hover:bg-canvas"
          :aria-label="t('shell.openMenu')"
          @click="navOpen = true"
        >
          <MenuIcon :size="22" />
        </button>
        <span class="min-w-0 flex-1 truncate font-semibold text-ink-900">
          {{ restaurant?.name || t('shell.dashboard') }}
        </span>
        <LanguageSwitcher />
        <button
          class="flex items-center gap-1.5 text-sm text-ink-500 transition hover:text-ink-800"
          @click="logout"
        >
          <LogOut :size="16" /> {{ t('shell.signOut') }}
        </button>
      </header>

      <!-- Desktop bar: keeps the current screen named and the public menu one click away -->
      <header
        class="sticky top-0 z-30 hidden items-center gap-4 border-b border-hairline bg-surface/80 px-8 py-3.5 backdrop-blur sm:flex"
      >
        <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink-800">
          {{ currentLabel }}
        </span>
        <a
          v-if="restaurant"
          :href="`/r/${restaurant.slug}`"
          target="_blank"
          class="flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-ink-500 transition hover:bg-canvas hover:text-ink-800"
        >
          <ExternalLink :size="14" /> /r/{{ restaurant.slug }}
        </a>
        <LanguageSwitcher />
        <RouterLink
          :to="{ name: 'profile' }"
          class="flex h-8 w-8 items-center justify-center rounded-full bg-canvas text-xs font-semibold text-ink-600 transition hover:bg-hairline"
          :title="user?.full_name || t('shell.myProfile')"
        >
          {{ (user?.full_name || '?').charAt(0).toUpperCase() }}
        </RouterLink>
      </header>

      <main class="flex-1 overflow-y-auto p-5 sm:p-8">
        <div class="mx-auto w-full max-w-[84rem]">
          <TrialBanner />
          <StockAlertsBanner v-if="auth.can('orders.view')" />
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>
