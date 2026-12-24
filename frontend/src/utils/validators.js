// Validadores personalizados en español para reutilizar en toda la aplicación

export const requiredValidator = value => {
  if (
    value === null
    || value === undefined
    || value === ''
    || (typeof value === 'string' && value.trim().length === 0)
    || (Array.isArray(value) && value.length === 0)
  )
    return 'Este campo es obligatorio'
  return true
}

export const emailValidator = value => {
  if (!value)
    return 'Este campo es obligatorio'
  
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
  if (!emailRegex.test(value))
    return 'Por favor ingresa un correo electrónico válido'
  
  return true
}

export const passwordValidator = value => {
  if (!value)
    return 'Este campo es obligatorio'
  
  if (value.length < 8)
    return 'La contraseña debe tener al menos 8 caracteres'
  
  return true
}

export const optionalPasswordValidator = value => {
  if (!value)
    return true

  return passwordValidator(value)
}

export const selectValidator = value => {
  if (value === null || value === undefined || value === '')
    return 'Por favor selecciona una opción'
  return true
}

const extractFirstFile = input => {
  if (!input) return null
  if (typeof File !== 'undefined' && input instanceof File) return input
  if (Array.isArray(input)) return input[0] || null
  if (typeof FileList !== 'undefined' && input instanceof FileList) return input.item(0) || null
  return null
}

// Validadores para archivos
export const imageValidator = files => {
  const file = extractFirstFile(files)
  if (!file)
    return 'Este campo es obligatorio'

  const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp']

  if (!allowedTypes.includes(file.type)) {
    return 'Solo se permiten archivos de imagen (JPG, PNG, GIF, WebP)'
  }

  const maxSize = 10 * 1024 * 1024 // 10MB en bytes
  if (file.size > maxSize) {
    return 'La imagen no debe superar los 10MB'
  }

  return true
}

export const pdfValidator = files => {
  const file = extractFirstFile(files)
  if (!file)
    return 'Este campo es obligatorio'

  if (file.type !== 'application/pdf') {
    return 'Solo se permiten archivos PDF'
  }

  const maxSize = 10 * 1024 * 1024 // 10MB en bytes
  if (file.size > maxSize) {
    return 'El PDF no debe superar los 10MB'
  }

  return true
}

export const optionalAvatarValidator = files => {
  const file = extractFirstFile(files)
  if (!file)
    return true // No es obligatorio

  const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp']

  if (!allowedTypes.includes(file.type)) {
    return 'Solo se permiten archivos de imagen (JPG, PNG, GIF, WebP)'
  }

  const maxSize = 2 * 1024 * 1024 // 2MB en bytes
  if (file.size > maxSize) {
    return 'La imagen no debe superar los 2MB'
  }

  return true
}

export const optionalImageValidator = files => {
  const file = extractFirstFile(files)
  if (!file)
    return true // No es obligatorio

  const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp']

  if (!allowedTypes.includes(file.type)) {
    return 'Solo se permiten archivos de imagen (JPG, PNG, GIF, WebP)'
  }

  const maxSize = 10 * 1024 * 1024 // 10MB en bytes
  if (file.size > maxSize) {
    return 'La imagen no debe superar los 10MB'
  }

  return true
}

// Validador opcional para PDF (no requerido)
export const optionalPdfValidator = files => {
  const file = extractFirstFile(files)
  if (!file)
    return true // No es obligatorio

  if (file.type !== 'application/pdf') {
    return 'Solo se permiten archivos PDF'
  }

  const maxSize = 10 * 1024 * 1024 // 10MB en bytes
  if (file.size > maxSize) {
    return 'El PDF no debe superar los 10MB'
  }

  return true
}