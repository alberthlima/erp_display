// Utilidades compartidas para plantillas dinámicas (attributes_schema / variant_schema)
// y reglas por CAT (A, B, C, D).

export const FIELD_TYPES = [
  { title: 'Lista cerrada (Select)', value: 'select' },
  { title: 'Lista + escritura libre (Combobox)', value: 'combobox' },
  { title: 'Selección múltiple', value: 'multiselect' },
  { title: 'Texto libre', value: 'text' },
  { title: 'Número decimal', value: 'number' },
  { title: 'Número entero', value: 'integer' },
  { title: 'Sí / No (Switch)', value: 'boolean' },
]

export const OPTION_TYPES = ['select', 'combobox', 'multiselect']

export const GRADES = ['A', 'B', 'C', 'D']

export const GRADE_COLORS = { A: 'success', B: 'info', C: 'warning', D: 'secondary' }

export const VARIANT_COLUMN_KEYS = ['cpu', 'ram_gb', 'storage_capacity', 'storage_type', 'gpu']

export const slugifyKey = text => {
  if (!text) return ''

  return text
    .toString()
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
    .replace(/[^a-z0-9\s_]/g, '')
    .replace(/[\s-]+/g, '_')
    .replace(/_+/g, '_')
}

export const newSchemaField = () => ({
  key: '',
  label: '',
  type: 'select',
  required: false,
  options: [],
  placeholder: '',
  unit: '',
  group: '',
  default: false,
  _autoKey: true,
})

/** Clona la plantilla del backend a un formato editable. */
export const normalizeSchema = fields => {
  if (!Array.isArray(fields)) return []

  return fields.map(f => ({
    key: f.key || '',
    label: f.label || '',
    type: f.type || 'select',
    required: Boolean(f.required),
    options: Array.isArray(f.options) ? [...f.options] : [],
    placeholder: f.placeholder || '',
    unit: f.unit || '',
    group: f.group || '',
    default: Boolean(f.default),
    _autoKey: false,
  }))
}

/** Limpia la plantilla editable antes de enviarla al backend. */
export const sanitizeSchema = fields => {
  return (fields || [])
    .filter(f => f.label && f.label.trim() !== '')
    .map(f => {
      const item = {
        key: f.key && f.key.trim() !== '' ? slugifyKey(f.key) : slugifyKey(f.label),
        label: f.label.trim(),
        type: f.type || 'text',
        required: Boolean(f.required),
      }

      if (OPTION_TYPES.includes(item.type)) {
        item.options = Array.isArray(f.options) ? f.options.map(o => String(o).trim()).filter(Boolean) : []
      }
      if (['text', 'number', 'integer'].includes(item.type) && f.placeholder) item.placeholder = f.placeholder.trim()
      if (f.unit) item.unit = f.unit.trim()
      if (f.group) item.group = f.group.trim()
      if (item.type === 'boolean') item.default = Boolean(f.default)

      return item
    })
}

export const defaultGradeRules = () => [
  { grade: 'A', name: 'Excelente / Como nuevo', warranty_months: 24, publish_web: true },
  { grade: 'B', name: 'Detalles leves de uso', warranty_months: 12, publish_web: true },
  { grade: 'C', name: 'Detalles evidentes', warranty_months: 6, publish_web: false },
  { grade: 'D', name: 'Fallas / Outlet', warranty_months: 3, publish_web: false },
]

/** Garantiza siempre las 4 filas A-D, rellenando con valores por defecto. */
export const normalizeGradeRules = rules => {
  const byGrade = Object.fromEntries((rules || []).map(r => [r.grade, r]))

  return defaultGradeRules().map(def => ({
    ...def,
    ...(byGrade[def.grade] ? {
      name: byGrade[def.grade].name ?? def.name,
      warranty_months: byGrade[def.grade].warranty_months ?? def.warranty_months,
      publish_web: Boolean(byGrade[def.grade].publish_web),
    } : {}),
  }))
}

export const sanitizeGradeRules = rules => (rules || []).map(r => ({
  grade: r.grade,
  name: r.name ? String(r.name).trim() : null,
  warranty_months: Number(r.warranty_months ?? 0),
  publish_web: Boolean(r.publish_web),
}))

/** Valores iniciales de un formulario dinámico (switches en false o su default). */
export const buildDefaults = schema => {
  const values = {}

  ;(schema || []).forEach(f => {
    if (f.type === 'boolean') values[f.key] = f.default ?? false
    else if (f.type === 'multiselect') values[f.key] = []
  })

  return values
}

/** Separa los valores del formulario de variante en columnas + variant_attrs. */
export const splitVariantValues = values => {
  const payload = { variant_attrs: {} }

  Object.entries(values || {}).forEach(([key, value]) => {
    const empty = value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)
    if (VARIANT_COLUMN_KEYS.includes(key)) payload[key] = empty ? null : value
    else if (!empty) payload.variant_attrs[key] = value
  })

  return payload
}

/** Inverso: aplana una variante del backend para el formulario dinámico. */
export const joinVariantValues = variant => {
  if (!variant) return {}
  const values = { ...(variant.variant_attrs || {}) }

  VARIANT_COLUMN_KEYS.forEach(k => {
    if (variant[k] !== null && variant[k] !== undefined) values[k] = typeof variant[k] === 'number' ? String(variant[k]) : variant[k]
  })

  return values
}

export const formatBs = value => {
  if (value === null || value === undefined || value === '') return '—'

  return 'Bs ' + Number(value).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
