<script setup>
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  ArrowRight,
  BellRing,
  Check,
  ChefHat,
  MessageSquareText,
  Palette,
  QrCode,
  ReceiptText,
  ScanLine,
  Smartphone,
  UtensilsCrossed,
  Users,
} from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'
import LanguageSwitcher from '@/components/ui/LanguageSwitcher.vue'

// Public homepage at orderrest.com: what OrderRest is, and the way in.
// Diners never land here; the router sends an active table session back to
// its menu first.
const { t, tm, rt, locale } = useI18n()
const auth = useAuthStore()

const signedIn = computed(() => auth.isAuthenticated)
const dashboardRoute = computed(() => (auth.user ? auth.homeRoute : { name: 'dashboard-overview' }))

onMounted(async () => {
  if (signedIn.value && !auth.user) {
    try {
      await auth.fetchMe()
    } catch {
      /* expired token: the interceptor clears it */
    }
  }
})

watch(locale, () => (document.title = t('landing.metaTitle')), { immediate: true })

const stepIcons = [UtensilsCrossed, QrCode, ChefHat]
const featureIcons = [Smartphone, ChefHat, ReceiptText, Palette, Users, MessageSquareText]
const steps = computed(() => tm('landing.how.steps'))
const features = computed(() => tm('landing.features.items'))
const guestPoints = computed(() => tm('landing.guests.points'))
const dishes = computed(() => tm('landing.preview.dishes'))

const year = new Date().getFullYear()

const primaryButton =
  'inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-br from-brand-500 to-accent-500 px-5 py-3 text-sm font-semibold text-white shadow-[0_12px_28px_-12px_rgb(5_150_105/0.9)] transition hover:-translate-y-0.5 hover:shadow-[0_16px_32px_-12px_rgb(5_150_105/0.9)]'
const secondaryButton =
  'inline-flex items-center justify-center gap-2 rounded-xl border border-hairline-strong bg-surface px-5 py-3 text-sm font-semibold text-ink-800 transition hover:border-ink-300 hover:bg-canvas'
</script>

<template>
  <div class="min-h-screen bg-surface text-ink-800">
    <!-- Top bar -->
    <header class="sticky top-0 z-40 border-b border-hairline/70 bg-surface/80 backdrop-blur">
      <div class="mx-auto flex max-w-6xl items-center gap-4 px-5 py-3.5">
        <RouterLink to="/" class="flex items-center gap-2.5">
          <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-[0_6px_16px_-6px_rgba(5,150,105,0.8)]">
            <UtensilsCrossed :size="18" :stroke-width="2.25" />
          </span>
          <span class="text-base font-bold tracking-tight text-ink-900">OrderRest</span>
        </RouterLink>

        <nav class="ml-6 hidden items-center gap-6 text-sm font-medium text-ink-500 md:flex">
          <a href="#how" class="transition hover:text-ink-900">{{ t('landing.nav.how') }}</a>
          <a href="#features" class="transition hover:text-ink-900">{{ t('landing.nav.features') }}</a>
        </nav>

        <div class="ml-auto flex items-center gap-2 sm:gap-3">
          <div class="hidden sm:block"><LanguageSwitcher /></div>
          <template v-if="signedIn">
            <RouterLink :to="dashboardRoute" :class="primaryButton" class="!px-4 !py-2">
              {{ t('landing.nav.dashboard') }}
            </RouterLink>
          </template>
          <template v-else>
            <RouterLink :to="{ name: 'login' }" class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-semibold text-ink-700 transition hover:bg-canvas">
              {{ t('landing.nav.signIn') }}
            </RouterLink>
            <div class="hidden sm:block">
              <RouterLink :to="{ name: 'register' }" :class="primaryButton" class="!px-4 !py-2">
                {{ t('landing.nav.start') }}
              </RouterLink>
            </div>
          </template>
        </div>
      </div>
    </header>

    <!-- Hero -->
    <section class="relative overflow-hidden">
      <div class="pointer-events-none absolute inset-0">
        <div class="absolute -top-40 left-1/2 h-[36rem] w-[60rem] -translate-x-1/2 rounded-full bg-gradient-to-br from-brand-100/70 via-accent-400/10 to-transparent blur-3xl"></div>
      </div>

      <div class="relative mx-auto grid max-w-6xl items-center gap-14 px-5 pb-20 pt-14 lg:grid-cols-[1.05fr_1fr] lg:pt-20">
        <div>
          <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700">
            <ScanLine :size="14" /> {{ t('landing.hero.badge') }}
          </span>
          <h1 class="mt-5 text-4xl font-extrabold leading-[1.08] tracking-tight text-ink-900 sm:text-5xl lg:text-[3.4rem]">
            {{ t('landing.hero.title') }}
          </h1>
          <p class="mt-5 max-w-xl text-base leading-relaxed text-ink-500 sm:text-lg">
            {{ t('landing.hero.subtitle') }}
          </p>
          <div class="mt-8 flex flex-col gap-3 sm:flex-row">
            <RouterLink :to="signedIn ? dashboardRoute : { name: 'register' }" :class="primaryButton">
              {{ signedIn ? t('landing.nav.dashboard') : t('landing.hero.primary') }}
              <ArrowRight :size="16" />
            </RouterLink>
            <a href="#how" :class="secondaryButton">{{ t('landing.hero.secondary') }}</a>
          </div>
          <p class="mt-4 text-xs text-ink-400">{{ t('landing.hero.note') }}</p>
        </div>

        <!-- Product preview: a guest's phone, and the kitchen board it feeds -->
        <div class="mx-auto flex w-full max-w-md items-start lg:max-w-none" aria-hidden="true">
          <div class="relative z-10 w-[46%] max-w-[13rem] shrink-0 rounded-[2rem] border-[6px] border-ink-900 bg-surface p-3 shadow-pop">
            <div class="mx-auto mb-2 h-1.5 w-12 rounded-full bg-ink-900/80"></div>
            <p class="text-[0.6875rem] font-semibold text-ink-400">{{ t('landing.preview.table') }}</p>
            <p class="mb-2 text-sm font-bold text-ink-900">{{ t('landing.preview.menu') }}</p>
            <div v-for="(dish, i) in dishes" :key="i" class="mb-1.5 flex items-center gap-2 rounded-lg bg-canvas p-1.5">
              <span class="h-7 w-7 shrink-0 rounded-md bg-gradient-to-br" :class="['from-amber-300 to-orange-400', 'from-lime-300 to-brand-400', 'from-yellow-200 to-amber-300'][i]"></span>
              <span class="truncate text-[0.6875rem] font-medium text-ink-700">{{ rt(dish) }}</span>
            </div>
            <div class="mt-2 rounded-lg bg-gradient-to-br from-brand-500 to-accent-500 py-1.5 text-center text-[0.6875rem] font-semibold text-white">
              {{ t('landing.preview.cart') }}
            </div>
          </div>
          <div class="relative -ml-6 mt-10 min-w-0 flex-1 rounded-3xl border border-hairline bg-surface py-4 pl-10 pr-4 shadow-pop">
            <div class="mb-3 flex items-center justify-between">
              <span class="text-sm font-semibold text-ink-900">{{ t('landing.preview.board') }}</span>
              <span class="flex items-center gap-1.5 text-xs font-medium text-brand-600">
                <span class="h-2 w-2 animate-pulse rounded-full bg-brand-500"></span> {{ t('landing.preview.live') }}
              </span>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div v-for="(col, ci) in ['cooking', 'ready']" :key="col" class="rounded-2xl bg-canvas p-2.5">
                <p class="mb-2 text-[0.6875rem] font-semibold uppercase tracking-wider text-ink-400">{{ t(`landing.preview.${col}`) }}</p>
                <div
                  v-for="(dish, di) in ci === 0 ? dishes.slice(0, 2) : dishes.slice(2)"
                  :key="di"
                  class="mb-2 rounded-xl border bg-surface p-2.5 last:mb-0"
                  :class="ci === 0 ? 'border-amber-200' : 'border-brand-200'"
                >
                  <p class="text-xs font-semibold text-ink-800">{{ rt(dish) }}</p>
                  <p class="mt-0.5 text-[0.6875rem] text-ink-400">{{ t('landing.preview.table') }}</p>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </section>

    <!-- How it works -->
    <section id="how" class="scroll-mt-20 border-t border-hairline bg-canvas py-20">
      <div class="mx-auto max-w-6xl px-5">
        <p class="text-sm font-semibold text-brand-600">{{ t('landing.how.eyebrow') }}</p>
        <h2 class="mt-2 max-w-2xl text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">{{ t('landing.how.title') }}</h2>
        <ol class="mt-10 grid gap-5 md:grid-cols-3">
          <li v-for="(step, i) in steps" :key="i" class="relative rounded-2xl border border-hairline bg-surface p-6">
            <span class="absolute right-5 top-5 text-4xl font-extrabold text-ink-900/[0.06]">{{ i + 1 }}</span>
            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
              <component :is="stepIcons[i]" :size="20" />
            </span>
            <h3 class="mt-4 text-base font-semibold text-ink-900">{{ rt(step.title) }}</h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-500">{{ rt(step.text) }}</p>
          </li>
        </ol>
      </div>
    </section>

    <!-- Features -->
    <section id="features" class="scroll-mt-20 py-20">
      <div class="mx-auto max-w-6xl px-5">
        <p class="text-sm font-semibold text-brand-600">{{ t('landing.features.eyebrow') }}</p>
        <h2 class="mt-2 max-w-2xl text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">{{ t('landing.features.title') }}</h2>
        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="(feature, i) in features"
            :key="i"
            class="group rounded-2xl border border-hairline bg-surface p-6 transition hover:-translate-y-0.5 hover:border-brand-200 hover:shadow-[0_16px_32px_-20px_rgb(5_150_105/0.5)]"
          >
            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-accent-500 text-white shadow-[0_8px_18px_-8px_rgb(5_150_105/0.8)]">
              <component :is="featureIcons[i]" :size="20" />
            </span>
            <h3 class="mt-4 text-base font-semibold text-ink-900">{{ rt(feature.title) }}</h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-500">{{ rt(feature.text) }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- For guests -->
    <section class="border-y border-hairline bg-canvas py-20">
      <div class="mx-auto grid max-w-6xl items-center gap-10 px-5 md:grid-cols-2">
        <div>
          <p class="text-sm font-semibold text-brand-600">{{ t('landing.guests.eyebrow') }}</p>
          <h2 class="mt-2 text-3xl font-bold tracking-tight text-ink-900 sm:text-4xl">{{ t('landing.guests.title') }}</h2>
        </div>
        <ul class="space-y-3">
          <li v-for="(point, i) in guestPoints" :key="i" class="flex items-start gap-3 rounded-2xl border border-hairline bg-surface p-4">
            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-500 text-white">
              <Check :size="14" :stroke-width="3" />
            </span>
            <span class="text-sm font-medium text-ink-700">{{ rt(point) }}</span>
          </li>
        </ul>
      </div>
    </section>

    <!-- Final call to action -->
    <section class="py-20">
      <div class="mx-auto max-w-6xl px-5">
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-brand-700 via-brand-600 to-accent-500 px-6 py-14 text-center text-white sm:px-12">
          <div class="pointer-events-none absolute -right-20 -top-20 h-72 w-72 rounded-full bg-white/10 blur-2xl"></div>
          <div class="pointer-events-none absolute -bottom-24 -left-16 h-72 w-72 rounded-full bg-accent-400/30 blur-3xl"></div>
          <div class="relative">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/25">
              <BellRing :size="22" />
            </span>
            <h2 class="mx-auto mt-5 max-w-2xl text-3xl font-bold tracking-tight sm:text-4xl">{{ t('landing.cta.title') }}</h2>
            <p class="mx-auto mt-3 max-w-xl text-white/80">{{ t('landing.cta.text') }}</p>
            <RouterLink
              :to="signedIn ? dashboardRoute : { name: 'register' }"
              class="mt-8 inline-flex items-center gap-2 rounded-xl bg-white px-6 py-3 text-sm font-semibold text-brand-700 shadow-lg transition hover:-translate-y-0.5"
            >
              {{ signedIn ? t('landing.nav.dashboard') : t('landing.cta.button') }}
              <ArrowRight :size="16" />
            </RouterLink>
          </div>
        </div>
      </div>
    </section>

    <!-- Footer -->
    <footer class="border-t border-hairline">
      <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-5 py-8 text-sm text-ink-400 sm:flex-row">
        <div class="flex items-center gap-2">
          <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-brand-500 to-accent-500 text-white">
            <UtensilsCrossed :size="14" />
          </span>
          <span>© {{ year }} OrderRest. {{ t('landing.footer.rights') }}</span>
        </div>
        <div class="flex items-center gap-4">
          <div class="sm:hidden"><LanguageSwitcher /></div>
          <RouterLink :to="{ name: 'login' }" class="transition hover:text-ink-800">{{ t('landing.footer.signIn') }}</RouterLink>
          <RouterLink :to="{ name: 'register' }" class="transition hover:text-ink-800">{{ t('landing.footer.start') }}</RouterLink>
        </div>
      </div>
    </footer>
  </div>
</template>
