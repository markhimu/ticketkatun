export interface Membership {
  organization_id: string
  organization: string
  organization_status: 'pending' | 'approved' | 'suspended'
  role: 'owner' | 'manager' | 'seller' | 'gate_staff'
}
/** Which account table the signed-in account lives in (each has its own login page). */
export type AccountType = 'customer' | 'user' | 'admin'
export type Portal = 'customer' | 'organizer' | 'admin'

export interface AuthUser {
  id: string
  type: AccountType
  name: string
  email: string | null
  email_verified: boolean
  phone: string | null
  phone_masked: string | null
  phone_verified: boolean
  avatar_url: string | null
  has_password: boolean
  google_linked: boolean
  marketing_opt_in: boolean
  locale: string
  platform_role: 'super_admin' | 'manager' | null
  two_factor_enabled: boolean
  two_factor_required: boolean
  session_kind: 'customer' | 'panel' | 'impersonation' | null
  impersonator: { id: string; name: string } | null
  memberships: Membership[]
}

/** Login answer: either a session (token kept server-side by the BFF) or a 2FA challenge. */
export interface LoginResult { user?: AuthUser; two_factor_required?: boolean; challenge?: string; created?: boolean }

export function useAuth() {
  const user = useState<AuthUser | null>('tk-user', () => null)
  const loaded = useState<boolean>('tk-user-loaded', () => false)
  const org = useState<string | null>('tk-org', () => null)

  async function fetchUser(force = false) {
    if (loaded.value && !force) return user.value
    if (import.meta.client && !document.cookie.split('; ').some((c) => c === 'tk_in=1')) {
      user.value = null
      loaded.value = true
      return null
    }
    // Only a 401 means "signed out". A busy server (429/5xx) gets one retry and is not cached as signed out.
    let settled = true
    for (let attempt = 0; attempt < 2; attempt++) {
      try {
        user.value = (await api<{ user: AuthUser }>('/auth/me')).user
        settled = true
        break
      } catch (e) {
        user.value = null
        settled = e instanceof ApiError && e.status === 401
        if (settled) break
        await new Promise((r) => setTimeout(r, 800))
      }
    }
    loaded.value = settled
    if (user.value && !org.value) {
      org.value = user.value.memberships.find((m) => m.role === 'owner' || m.role === 'manager')?.organization_id ?? null
      // An admin who opened an organizer's panel keeps that context across reloads (this tab only).
      if (!org.value && user.value.type === 'admin' && import.meta.client) org.value = sessionStorage.getItem('tk-admin-org')
    }
    return user.value
  }

  function setUser(u: AuthUser | null | undefined) {
    if (!u) return
    user.value = u
    loaded.value = true
    org.value = u.memberships.find((m) => m.role === 'owner' || m.role === 'manager')?.organization_id ?? null
  }

  async function logout() {
    try { await api('/auth/logout', { method: 'POST' }) } catch { /* already logged out */ }
    user.value = null
    org.value = null
    loaded.value = true
  }

  async function stopImpersonating() {
    await api('/auth/impersonation/stop', { method: 'POST' })
    org.value = null
    loaded.value = false
    reloadNuxtApp({ path: useLocalePath()('/admin/users'), force: true })
  }

  const managedOrgs = computed(() => (user.value?.memberships || []).filter((m) => m.role === 'owner' || m.role === 'manager'))
  const currentMembership = computed(() => managedOrgs.value.find((m) => m.organization_id === org.value) || null)
  const isAdminActing = computed(() => user.value?.type === 'admin' && !!org.value && !currentMembership.value)
  const isSuperAdmin = computed(() => user.value?.platform_role === 'super_admin')
  const isOwner = computed(() => currentMembership.value?.role === 'owner' || isAdminActing.value)

  /** Where a user should land after signing in. */
  function homeFor(u: AuthUser | null): string {
    if (!u) return '/'
    if (u.type === 'admin') return '/admin'
    if (u.type === 'user') return u.memberships.some((m) => m.role === 'owner' || m.role === 'manager') ? '/organizer' : '/'
    return '/account'
  }

  /** The login page of each account table. */
  function loginPathFor(portal: Portal): string {
    return portal === 'admin' ? '/admin/login' : portal === 'organizer' ? '/organizer/login' : '/login'
  }

  return { user, loaded, org, fetchUser, setUser, logout, stopImpersonating, managedOrgs, currentMembership, isOwner, isAdminActing, isSuperAdmin, homeFor, loginPathFor }
}

/** Sensitive actions (§20.3): ask for the password, then retry the action once. */
export function usePasswordConfirm() {
  const open = useState<boolean>('tk-pw-open', () => false)
  const pending = useState<(() => void) | null>('tk-pw-pending', () => null)

  async function withConfirm<T>(fn: () => Promise<T>): Promise<T> {
    try {
      return await fn()
    } catch (e) {
      if (e instanceof ApiError && e.code === 'PASSWORD_CONFIRMATION_REQUIRED') {
        await new Promise<void>((resolve) => { pending.value = resolve; open.value = true })
        return await fn()
      }
      throw e
    }
  }

  return { open, pending, withConfirm }
}
