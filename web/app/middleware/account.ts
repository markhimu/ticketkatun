/** Customer dashboard: customer accounts only (staff and admins have their own panels). */
export default defineNuxtRouteMiddleware(async (to) => {
  const { fetchUser, homeFor } = useAuth()
  const localePath = useLocalePath()
  const u = await fetchUser()
  if (!u) return navigateTo(localePath('/login') + '?redirect=' + encodeURIComponent(to.fullPath))
  if (u.type !== 'customer') return navigateTo(localePath(homeFor(u)))
})
