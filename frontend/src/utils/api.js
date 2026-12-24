import { ofetch } from 'ofetch'

function parseJwt(token) {
  try {
    if (!token || typeof token !== 'string') return null
    const parts = token.split('.')
    if (parts.length < 2) return null

    const base64Url = parts[1]
    const base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/')
    const jsonPayload = decodeURIComponent(
      atob(base64)
        .split('')
        .map(c => '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2))
        .join('')
    )

    return JSON.parse(jsonPayload)
  } catch (e) {
    return null
  }
}

export function isTokenExpired(token) {
  const decodedToken = parseJwt(token)
  if (!decodedToken || !decodedToken.exp) {
    return true
  }
  // Margen de seguridad de 30 segundos
  const currentTime = Math.floor(Date.now() / 1000)
  return decodedToken.exp - 30 < currentTime
}

// Candado para evitar mensajes triplicados y bucles de recarga en llamadas paralelas
let isHandlingExpiry = false

function handleSessionExpired() {
  if (isHandlingExpiry) return
  isHandlingExpiry = true

  // Limpiar credenciales
  localStorage.removeItem('token')
  localStorage.removeItem('user')

  try {
    const toast = useMaterializeToast()
    toast.showError(
      'Tu sesión ha expirado por inactividad.',
      'Por favor, ingresa nuevamente'
    )
  } catch (e) {
    console.warn('Toast no disponible fuera de contexto Vue:', e)
  }

  // Redireccionar limpiamente a login tras mostrar el toast
  setTimeout(() => {
    isHandlingExpiry = false
    if (window.location.pathname !== '/login') {
      window.location.href = '/login'
    }
  }, 1200)
}

export const $api = ofetch.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  headers: {
    Accept: 'application/json',
  },

  async onRequest(context) {
    const requestUrl = typeof context.request === 'string' ? context.request : ''
    const isAuthRoute = requestUrl.includes('auth/login') || requestUrl.includes('auth/register')

    const headers = new Headers(context.options.headers)
    headers.set('Accept', 'application/json')

    // Si es ruta de login/registro, no validar token
    if (isAuthRoute) {
      context.options.headers = headers
      return
    }

    const accessToken = localStorage.getItem('token')

    // Validar expiración local del token antes de enviar la petición
    if (!accessToken || isTokenExpired(accessToken)) {
      handleSessionExpired()
      // Cancelar petición arrojando excepción controlada
      throw new Error('SESSION_EXPIRED')
    }

    // Adjuntar cabecera de autorización Bearer
    headers.set('Authorization', `Bearer ${accessToken}`)
    context.options.headers = headers
  },

  async onResponseError({ request, response }) {
    const requestUrl = typeof request === 'string' ? request : ''
    const isAuthRoute = requestUrl.includes('auth/login')

    // Si el servidor responde 401 Unauthorized (token revocado o expirado)
    if (!isAuthRoute && response?.status === 401) {
      handleSessionExpired()
    } else if (!isAuthRoute && response?.status === 403) {
      try {
        const toast = useMaterializeToast()
        toast.showError(
          response?._data?.message || 'No cuentas con permisos suficientes para realizar esta acción.',
          'Acceso Restringido',
        )
      } catch (e) {
        console.warn('Toast 403 no disponible:', e)
      }
    }
  },
})
