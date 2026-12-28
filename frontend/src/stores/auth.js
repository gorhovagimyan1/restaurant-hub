import { defineStore } from 'pinia'
import { ref, computed, watch } from 'vue'
import http, { TOKEN_KEY } from '@/services/http'
import { useDashboardStore } from '@/stores/dashboard'
import { setSentryUser } from '@/sentry'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem(TOKEN_KEY))
  const user = ref(null)
  // Tag Sentry reports with the signed-in staff member's id (no name or email).
  watch(user, (u) => setSentryUser(u))
  const loading = ref(false)

  const isAuthenticated = computed(() => !!token.value)
  const roles = computed(() => user.value?.roles ?? [])
  const permissions = computed(() => user.value?.permissions ?? [])

  function hasRole(role) {
    return roles.value.includes(role)
  }

  function can(permission) {
    return permissions.value.includes(permission)
  }

  // Billing can be switched off per deployment (BILLING_ENABLED): then there
  // are no plans, checkout or payment screens anywhere.
  const billingEnabled = computed(() => user.value?.features?.billing !== false)

  // Signed up (or changed email) but hasn't opened the confirmation link yet,
  // while the platform requires it: only the "check your inbox" screen and
  // the profile are open to them.
  const mustVerifyEmail = computed(
    () => !!user.value && user.value.features?.email_verification === true && !user.value.email_verified,
  )

  // Platform super-admins are routed to the cross-tenant admin area.
  const isSuperAdmin = computed(() => roles.value.includes('super-admin'))

  // Kitchen/front-of-house staff who should land on the kitchen display rather
  // than the owner dashboard (which they lack permissions for).
  const isKitchenOnly = computed(() => {
    const managerial = ['super-admin', 'restaurant-owner', 'restaurant-manager']
    return roles.value.length > 0 && !roles.value.some((r) => managerial.includes(r))
  })

  // The staff displays someone works with: cooks finish dishes, waiters carry
  // them, and either may make the drinks. Owners and managers see all three.
  const displays = computed(() => {
    if (!user.value) return []
    if (!isKitchenOnly.value) return ['kitchen', 'bar', 'waiter']
    const cook = !roles.value.includes('waiter') || roles.value.includes('kitchen-staff')
    return [cook && 'kitchen', 'bar', roles.value.includes('waiter') && 'waiter'].filter(Boolean)
  })

  // Where a freshly-authenticated user should be sent. Waiters get the waiter
  // display; cooks (and anyone who is both) the kitchen one.
  const homeRoute = computed(() => {
    if (isSuperAdmin.value) return { name: 'admin-overview' }
    if (!isKitchenOnly.value) return { name: 'dashboard-overview' }
    const waiterOnly = roles.value.includes('waiter') && !roles.value.includes('kitchen-staff')
    return waiterOnly ? { name: 'waiter' } : { name: 'kitchen' }
  })

  function setToken(value) {
    token.value = value
    if (value) {
      localStorage.setItem(TOKEN_KEY, value)
    } else {
      localStorage.removeItem(TOKEN_KEY)
    }
  }

  async function login(credentials) {
    loading.value = true
    try {
      const { data } = await http.post('/auth/login', credentials)
      // Drop any previous account's tenant data before adopting the new one.
      useDashboardStore().reset()
      setToken(data.data.token)
      user.value = data.data.user
      return data.data.user
    } finally {
      loading.value = false
    }
  }

  async function register(payload) {
    loading.value = true
    try {
      const { data } = await http.post('/auth/register', payload)
      useDashboardStore().reset()
      setToken(data.data.token)
      user.value = data.data.user
      return data.data.user
    } finally {
      loading.value = false
    }
  }

  async function fetchMe() {
    const { data } = await http.get('/auth/me')
    user.value = data.data
    return user.value
  }

  async function logout() {
    try {
      await http.post('/auth/logout')
    } catch {
      // ignore network/expired-token errors on logout
    }
    setToken(null)
    user.value = null
    useDashboardStore().reset()
    // Lazy: the socket client only ships with the staff boards.
    import('@/services/realtime').then((m) => m.disconnectRealtime())
  }

  // Request a password reset email. Returns the API's (deliberately vague)
  // confirmation message.
  async function forgotPassword(email) {
    const { data } = await http.post('/auth/forgot-password', { email })
    return data.message
  }

  // Complete a password reset with the token from the emailed link.
  async function resetPassword(payload) {
    const { data } = await http.post('/auth/reset-password', payload)
    return data.message
  }

  // Update the signed-in user's profile details.
  async function updateProfile(payload) {
    const { data } = await http.put('/auth/profile', payload)
    user.value = data.data
    return user.value
  }

  // Send the "confirm your email" message again.
  async function resendVerificationEmail() {
    const { data } = await http.post('/auth/email/verification-notification')
    return data.message
  }

  // Change the signed-in user's password (revokes other sessions server-side).
  async function changePassword(payload) {
    const { data } = await http.put('/auth/password', payload)
    return data.message
  }

  return {
    token,
    user,
    loading,
    isAuthenticated,
    roles,
    permissions,
    hasRole,
    can,
    isSuperAdmin,
    isKitchenOnly,
    homeRoute,
    displays,
    login,
    register,
    fetchMe,
    logout,
    billingEnabled,
    mustVerifyEmail,
    resendVerificationEmail,
    forgotPassword,
    resetPassword,
    updateProfile,
    changePassword,
  }
})
