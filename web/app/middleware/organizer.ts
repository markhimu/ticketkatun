/** Organizer panel: organizer owners/managers, or an admin who opened an organizer from Admin → Organizers. */
export default defineNuxtRouteMiddleware(async (to) => {
  if (to.path.endsWith('/organizer/login')) return
  const { fetchUser, managedOrgs, org, homeFor } = useAuth()
  const localePath = useLocalePath()
  const u = await fetchUser()
  if (!u) return navigateTo(localePath('/organizer/login') + '?redirect=' + encodeURIComponent(to.fullPath))
  if (u.type === 'admin') {
    if (!org.value) return navigateTo(localePath('/admin/organizations'))
    return
  }
  if (u.type !== 'user' || !managedOrgs.value.length) return navigateTo(localePath(homeFor(u)))
})
