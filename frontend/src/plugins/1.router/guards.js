import { isTokenExpired } from '@/utils/api'
import { getStoredUser, isFullAccessRole } from '@/composables/usePermissions'

export const setupGuards = router => {
  router.beforeEach(to => {
    if (to.meta.public)
      return

    const token = localStorage.getItem('token')
    const USER = getStoredUser()
    const isLoggedIn = Boolean(token && USER && !isTokenExpired(token))

    if ((token || localStorage.getItem('user')) && !isLoggedIn) {
      localStorage.removeItem('token')
      localStorage.removeItem('user')
    }

    if (to.meta.unauthenticatedOnly) {
      if (isLoggedIn)
        return '/'
      else
        return undefined
    }

    if (!isLoggedIn && to.matched.length) {
      return {
        name: 'login',
        query: {
          ...to.query,
          to: to.fullPath !== '/' ? to.path : undefined,
        },
      }
    }

    if (USER && !isFullAccessRole(USER.role?.name)) {
      const permissions = Array.isArray(USER.permissions) ? USER.permissions : []
      const requiredPermission = to.meta.permission

      if (!requiredPermission || requiredPermission === 'all' || permissions.includes(requiredPermission)) {
        return true
      }

      return {
        name: 'not-authorized',
      }
    }
  })
}
