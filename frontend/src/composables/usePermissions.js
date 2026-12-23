const FULL_ACCESS_ROLES = ['Super-Admin', 'Gerencia General']

export const getStoredUser = () => {
  try {
    const raw = localStorage.getItem('user')
    return raw ? JSON.parse(raw) : null
  } catch {
    return null
  }
}

export const isFullAccessRole = roleName => {
  return FULL_ACCESS_ROLES.includes(roleName)
}

export const usePermissions = () => {
  const user = computed(() => getStoredUser())
  const roleName = computed(() => user.value?.role?.name || '')
  const permissions = computed(() =>
    Array.isArray(user.value?.permissions) ? user.value.permissions : [],
  )
  const isFullAccess = computed(() => isFullAccessRole(roleName.value))

  const hasPermission = perm => {
    if (!perm || perm === 'all') return true
    if (isFullAccess.value) return true
    return permissions.value.includes(perm)
  }

  const hasAnyPermission = perms => {
    if (!Array.isArray(perms) || perms.length === 0) return true
    if (isFullAccess.value) return true
    return perms.some(p => permissions.value.includes(p))
  }

  return {
    user,
    roleName,
    permissions,
    isFullAccess,
    hasPermission,
    hasAnyPermission,
  }
}
