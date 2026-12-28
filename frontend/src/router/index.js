import { createRouter, createWebHistory } from 'vue-router'
import { TOKEN_KEY } from '@/services/http'
import { activeDiningSlug } from '@/stores/dining'
import { useAuthStore } from '@/stores/auth'
import CustomerLayout from '@/layouts/CustomerLayout.vue'
import DashboardLayout from '@/layouts/DashboardLayout.vue'
import KitchenLayout from '@/layouts/KitchenLayout.vue'
import PlatformAdminLayout from '@/layouts/PlatformAdminLayout.vue'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      // Root: a diner with an active table session goes back to that menu;
      // everyone else gets the public homepage.
      path: '/',
      name: 'home',
      component: () => import('@/views/LandingView.vue'),
      beforeEnter: () => {
        const slug = activeDiningSlug()
        return slug ? `/r/${slug}` : true
      },
    },
    {
      path: '/scan',
      name: 'scan-required',
      component: () => import('@/views/customer/ScanRequired.vue'),
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/dashboard/LoginView.vue'),
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/views/dashboard/RegisterView.vue'),
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/views/dashboard/ForgotPasswordView.vue'),
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/views/dashboard/ResetPasswordView.vue'),
    },
    {
      // "Check your inbox" after sign-up, and where the emailed confirmation
      // link lands (?status=verified|expired|invalid). Open without a token so
      // the link works on any device.
      path: '/verify-email',
      name: 'verify-email',
      component: () => import('@/views/dashboard/VerifyEmailView.vue'),
    },
    {
      // Standalone so both managerial and kitchen staff can reach it without
      // tripping the DashboardLayout's kitchen-only redirect.
      path: '/profile',
      name: 'profile',
      component: () => import('@/views/dashboard/ProfileView.vue'),
      meta: { requiresAuth: true },
    },
    {
      // Standalone by design: a locked-out owner must not be shown a dashboard
      // shell whose every link answers 402.
      path: '/checkout',
      name: 'checkout',
      component: () => import('@/views/dashboard/CheckoutView.vue'),
      meta: { requiresAuth: true },
    },
    {
      // Stand-in for a provider's hosted card page while developing. The API
      // behind it 404s unless the sandbox gateway is active locally.
      path: '/sandbox-pay',
      name: 'sandbox-pay',
      component: () => import('@/views/dashboard/SandboxPayView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/dashboard',
      component: DashboardLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'dashboard-overview',
          component: () => import('@/views/dashboard/DashboardOverview.vue'),
        },
        {
          path: 'menu',
          name: 'dashboard-menu',
          component: () => import('@/views/dashboard/MenuManager.vue'),
        },
        {
          path: 'design',
          name: 'dashboard-design',
          component: () => import('@/views/dashboard/MenuDesign.vue'),
        },
        {
          path: 'orders',
          name: 'dashboard-orders',
          component: () => import('@/views/dashboard/OrdersBoard.vue'),
        },
        {
          path: 'orders/history',
          name: 'dashboard-orders-history',
          component: () => import('@/views/dashboard/OrdersHistory.vue'),
        },
        {
          path: 'reviews',
          name: 'dashboard-reviews',
          component: () => import('@/views/dashboard/ReviewsManager.vue'),
        },
        {
          path: 'tables',
          name: 'dashboard-tables',
          component: () => import('@/views/dashboard/TablesManager.vue'),
        },
        {
          path: 'team',
          name: 'dashboard-team',
          component: () => import('@/views/dashboard/EmployeesManager.vue'),
        },
        {
          path: 'settings',
          name: 'dashboard-settings',
          component: () => import('@/views/dashboard/RestaurantSettings.vue'),
        },
      ],
    },
    {
      // Platform administration — cross-tenant management for super-admins.
      path: '/admin',
      component: PlatformAdminLayout,
      meta: { requiresAuth: true, requiresSuperAdmin: true },
      children: [
        {
          path: '',
          name: 'admin-overview',
          component: () => import('@/views/admin/PlatformOverview.vue'),
        },
        {
          path: 'restaurants',
          name: 'admin-restaurants',
          component: () => import('@/views/admin/RestaurantsAdmin.vue'),
        },
        {
          path: 'users',
          name: 'admin-users',
          component: () => import('@/views/admin/UsersAdmin.vue'),
        },
        {
          path: 'payments',
          name: 'admin-payments',
          component: () => import('@/views/admin/PaymentsAdmin.vue'),
        },
        {
          path: 'roles',
          name: 'admin-roles',
          component: () => import('@/views/admin/RolesAdmin.vue'),
        },
        {
          path: 'categories',
          name: 'admin-categories',
          component: () => import('@/views/admin/CategoryCatalogAdmin.vue'),
        },
      ],
    },
    {
      // Kitchen display — minimal full-screen board for kitchen/waiter staff.
      path: '/kitchen',
      component: KitchenLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'kitchen',
          component: () => import('@/views/dashboard/KitchenBoard.vue'),
        },
      ],
    },
    {
      // Waiter display — everything ready to carry, and tables that called.
      path: '/waiter',
      component: KitchenLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'waiter',
          component: () => import('@/views/dashboard/WaiterBoard.vue'),
        },
      ],
    },
    {
      // Bar display — drinks to make.
      path: '/bar',
      component: KitchenLayout,
      meta: { requiresAuth: true },
      children: [
        {
          path: '',
          name: 'bar',
          component: () => import('@/views/dashboard/BarBoard.vue'),
        },
      ],
    },
    {
      // Landing target of a scanned table QR code — opens a dining session
      // then redirects into the restaurant portal below.
      path: '/t/:token',
      name: 'table-order',
      component: () => import('@/views/customer/TableEntry.vue'),
    },
    {
      // Customer portal. Gated: only reachable with a dining session started
      // by scanning a QR (see the guard below).
      path: '/r/:slug',
      component: CustomerLayout,
      meta: { requiresDining: true },
      children: [
        {
          path: '',
          name: 'restaurant-home',
          component: () => import('@/views/customer/CustomerHome.vue'),
        },
        {
          path: 'menu',
          name: 'restaurant-menu',
          component: () => import('@/views/customer/MenuView.vue'),
        },
      ],
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: { name: 'scan-required' },
    },
  ],
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    // Hash scrolling is handled inside MenuView so the sticky bars are offset.
    if (to.hash) return false
    return { top: 0 }
  },
})

const BILLING_ROUTES = ['checkout', 'sandbox-pay', 'admin-payments']

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  const hasToken = !!localStorage.getItem(TOKEN_KEY)
  if (to.meta.requiresAuth && !hasToken) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }
  // An unconfirmed email keeps the account out of everything but the
  // "check your inbox" screen and the profile (to fix a mistyped address).
  if (to.meta.requiresAuth && to.name !== 'profile') {
    if (!auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        return { name: 'login', query: { redirect: to.fullPath } }
      }
    }
    if (auth.mustVerifyEmail) return { name: 'verify-email' }
  }

  if ((to.name === 'login' || to.name === 'register') && hasToken) {
    // Send already-authenticated users to their role's home (kitchen staff to
    // the kitchen display, everyone else to the owner dashboard).
    return auth.homeRoute
  }

  // The platform admin area is super-admin only. Roles live on the loaded
  // user, so fetch it first when we hold a token but haven't hydrated yet.
  if (to.meta.requiresSuperAdmin) {
    if (hasToken && !auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        return { name: 'login', query: { redirect: to.fullPath } }
      }
    }
    if (!auth.isSuperAdmin) {
      return auth.homeRoute
    }
  }

  // Plans, checkout and payment screens don't exist while billing is off.
  if (BILLING_ROUTES.includes(to.name) && hasToken) {
    if (!auth.user) {
      try {
        await auth.fetchMe()
      } catch {
        return { name: 'login', query: { redirect: to.fullPath } }
      }
    }
    if (!auth.billingEnabled) return auth.homeRoute
  }

  // The customer menu portal normally only opens for a table whose QR was
  // scanned. Authenticated staff/owner/super-admin (the only users who hold a
  // token — customers are anonymous) may instead open it as a browse-only
  // preview: no dining session, so the ordering UI stays hidden.
  if (to.meta.requiresDining) {
    const slug = activeDiningSlug()
    const hasDiningSession = slug && slug === to.params.slug
    if (!hasDiningSession && !hasToken) {
      return { name: 'scan-required' }
    }
  }

  return true
})

export default router
