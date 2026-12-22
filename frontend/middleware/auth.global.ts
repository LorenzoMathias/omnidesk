export default defineNuxtRouteMiddleware(async (to) => {
  const publicRoutes = ['/login', '/auth/callback']
  const auth = useAuth()

  auth.hydrateFromStorage()

  if (publicRoutes.includes(to.path)) {
    if (to.path === '/login' && auth.isAuthenticated.value) {
      return navigateTo('/tickets')
    }
    return
  }

  if (!auth.isAuthenticated.value) {
    return navigateTo('/login')
  }

  if (!auth.user.value) {
    try {
      await auth.fetchUserInfo()
    } catch {
      auth.clearSession()
      return navigateTo('/login?reason=session_revoked')
    }
  }
})
