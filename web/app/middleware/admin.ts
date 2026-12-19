/** Admin panel: admin accounts only. The API enforces the real permissions. */
export default defineNuxtRouteMiddleware(async (to) => {
  if (to.path.endsWith('/admin/login')) return
  const { fetchUser, homeFor } = useAuth()
  const localePath = useLocalePath()
  const u = await fetchUser()
  if (!u) return navigateTo(localePath('/admin/login') + '?redirect=' + encodeURIComponent(to.fullPath))
  if (u.type !== 'admin') return navigateTo(localePath(homeFor(u)))
})
