/**
 * Utilidades para normalizar y sanitizar especificaciones dinámicas (specs)
 * contra el attributes_schema de una categoría.
 */

const escapeRegex = str => String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

const hasNegatedTerm = (text, pattern) => {
  const negRegex = new RegExp(`\\b(?:sin|no\\s+(?:tiene|cuenta\\s+con|incluye|posee|soporta|es))\\s+(?:[\\wáéíóúñ]+\\s+){0,2}(?:${pattern})\\b`, 'i')
  return negRegex.test(text)
}

const hasAffirmativeTerm = (text, pattern) => {
  const posRegex = new RegExp(`\\b(?:${pattern})\\b`, 'i')
  return posRegex.test(text) && !hasNegatedTerm(text, pattern)
}

const parseExplicitBoolean = val => {
  if (typeof val === 'boolean') return val
  if (typeof val === 'number') return val === 1
  if (typeof val === 'string') {
    const clean = val.trim().toLowerCase()
    if (['true', '1', 'si', 'sí', 'yes'].includes(clean)) return true
    if (['false', '0', 'no'].includes(clean)) return false
  }
  return null
}

/**
 * Filtra un objeto `specs` dejando únicamente las claves definidas en `schema`
 * con valores compatibles con la validación del backend (`DynamicSchema`).
 */
export function filterSpecsToSchema(rawSpecs = {}, schema = []) {
  if (!rawSpecs || typeof rawSpecs !== 'object' || !Array.isArray(schema) || schema.length === 0) {
    return {}
  }

  const clean = {}

  for (const field of schema) {
    const key = field?.key
    if (!key || !(key in rawSpecs)) continue

    const val = rawSpecs[key]
    if (val === undefined || val === null || val === '') continue

    const options = Array.isArray(field.options) ? field.options.map(String) : []

    if (field.type === 'select') {
      const strVal = String(val)
      if (options.length === 0 || options.includes(strVal)) {
        clean[key] = strVal
      }
      continue
    }

    if (field.type === 'multiselect') {
      const arr = Array.isArray(val) ? val.map(String) : []
      clean[key] = options.length > 0 ? arr.filter(item => options.includes(item)) : arr
      continue
    }

    if (field.type === 'boolean') {
      const parsed = parseExplicitBoolean(val)
      if (parsed !== null) clean[key] = parsed
      continue
    }

    if (field.type === 'integer') {
      const num = Number.parseInt(val, 10)
      if (!Number.isNaN(num)) clean[key] = num
      continue
    }

    if (field.type === 'number') {
      const num = Number(val)
      if (!Number.isNaN(num)) clean[key] = num
      continue
    }

    clean[key] = String(val).slice(0, 255)
  }

  return clean
}

/**
 * Normaliza las especificaciones sugeridas por la IA contra el schema de la categoría
 * para que coincidan exactamente con las opciones de los desplegables de Vuetify
 * y nunca incluyan claves ajenas al schema (evita errores 422 del backend).
 */
export function normalizeAiSpecsToSchema(aiSpecs = {}, schema = [], commercialDescription = '') {
  if (!Array.isArray(schema) || schema.length === 0) return {}

  const sourceSpecs = aiSpecs && typeof aiSpecs === 'object' ? aiSpecs : {}
  const normalized = {}
  const descText = String(commercialDescription || '').toLowerCase()
  const specsText = JSON.stringify(sourceSpecs).toLowerCase()
  const fullText = `${descText} ${specsText}`

  for (const field of schema) {
    const key = field.key
    const labelLower = String(field.label || '').toLowerCase()
    const options = Array.isArray(field.options) ? field.options.map(String) : []
    const val = sourceSpecs[key]
    const valText = val !== undefined && val !== null ? String(val) : ''

    if (field.type === 'select' && options.length > 0) {
      // 1. Coincidencia exacta (excepto refresh_rate, donde se prioriza la frecuencia máxima)
      if (valText && options.includes(valText) && key !== 'refresh_rate' && !labelLower.includes('refresco')) {
        normalized[key] = valText
        continue
      }

      // 2. Tamaño de pantalla (pulgadas)
      if (key === 'screen_size' || labelLower.includes('pulgada')) {
        const valDecMatch = valText.match(/(\d{1,2}\.\d)/)
        const valNumMatch = valDecMatch || valText.match(/(\d{1,2}(?:\.\d)?)/)
        const descUnitMatch = descText.match(/(?:^|[^\d.])(\d{1,2}(?:\.\d)?)\s*(?:"|''|″|pulgadas?|pulg\.?|inch(?:es)?)/i)
        const numMatch = valDecMatch || descUnitMatch || valNumMatch

        if (numMatch) {
          const targetNum = Number.parseFloat(numMatch[1])
          let bestOpt = null
          let minDiff = Number.POSITIVE_INFINITY

          for (const opt of options) {
            const optNumMatch = opt.match(/(\d{1,2}(?:\.\d)?)/)
            if (optNumMatch) {
              const optNum = Number.parseFloat(optNumMatch[1])
              const diff = Math.abs(optNum - targetNum)
              if (diff < minDiff) {
                minDiff = diff
                bestOpt = opt
              }
            }
          }

          if (bestOpt && minDiff <= 0.6) {
            normalized[key] = bestOpt
            continue
          }
        }
      }

      // 3. Resolución de pantalla
      if (key === 'screen_resolution' || labelLower.includes('resolución') || labelLower.includes('resolucion')) {
        const searchTarget = `${valText.toLowerCase()} ${descText}`
        const matchResolution = text => options.find(opt => {
          const optLower = opt.toLowerCase()
          if (/\b(?:5k|5120)\b/i.test(text)) return optLower.includes('5k')
          if (/\b(?:4k|uhd|3840)\b/i.test(text)) return optLower.includes('4k') || optLower.includes('3840')
          if (/\b(?:2k|qhd|2560)\b/i.test(text)) return optLower.includes('2k') || optLower.includes('2560') || optLower.includes('qhd')
          if (/\b(?:fhd|full\s*hd|1920|1080)\b/i.test(text)) return optLower.includes('fhd') || optLower.includes('1920')
          if (/\b(?:sxga|1280\s*x\s*1024)\b/i.test(text)) return optLower.includes('sxga') || optLower.includes('1280')
          if (/\b(?:1366|768|hd\+?)\b/i.test(text)) return optLower.includes('1366') || /\bhd\b/i.test(optLower)
          return false
        })

        const matched = (valText ? matchResolution(valText.toLowerCase()) : null) || matchResolution(searchTarget)
        if (matched) {
          normalized[key] = matched
          continue
        }
      }

      // 4. Tipo de panel (IPS, VA, TN, OLED, LED) — siempre por palabra completa
      if (key === 'panel_type' || labelLower.includes('panel')) {
        const findPanel = text => options.find(opt => {
          const baseToken = opt.split(/\s|\(/)[0].replace(/[^A-Za-z0-9]/g, '')
          if (!baseToken) return false
          return new RegExp(`\\b${escapeRegex(baseToken)}\\b`, 'i').test(text)
        })

        const matched = (valText ? findPanel(valText) : null) || findPanel(descText)
        if (matched) {
          normalized[key] = matched
          continue
        }
      }

      // 5. Tasa de refresco — seleccionar siempre la tasa MÁXIMA soportada
      if (key === 'refresh_rate' || labelLower.includes('refresco')) {
        const allMatches = [
          ...valText.matchAll(/(\d{2,3})\s*hz/gi),
          ...fullText.matchAll(/(\d{2,3})\s*hz/gi),
        ]
        const hzList = allMatches
          .map(m => Number.parseInt(m[1], 10))
          .filter(h => h >= 50 && h <= 540)

        let targetHz = null
        if (hzList.length > 0) {
          targetHz = Math.max(...hzList)
        } else if (valText) {
          const fallbackMatch = valText.match(/\b(\d{2,3})\b/)
          if (fallbackMatch) targetHz = Number.parseInt(fallbackMatch[1], 10)
        }

        if (targetHz) {
          const matched = options.find(opt => new RegExp(`\\b${targetHz}\\b`).test(opt))
          if (matched) {
            normalized[key] = matched
            continue
          }
        }
      }

      // 6. Base de monitor (Inclinable Estándar vs Ajustable en altura)
      if (key === 'base_type' || labelLower.includes('base')) {
        const baseText = `${valText} ${descText}`.toLowerCase()
        if (/\b(?:ajustable|altura|pivot|pivote|ergon[oó]mic[ao])\b/i.test(baseText)) {
          const matched = options.find(opt => opt.toLowerCase().includes('ajustable'))
          if (matched) {
            normalized[key] = matched
            continue
          }
        } else if (/\b(?:inclinable|inclinaci[oó]n|tilt|est[aá]ndar)\b/i.test(baseText)) {
          const matched = options.find(opt => opt.toLowerCase().includes('inclinable'))
          if (matched) {
            normalized[key] = matched
            continue
          }
        }
      }

      // 7. Fallback por coincidencia parcial solo contra el valor directo `valText`
      if (valText) {
        const valLower = valText.toLowerCase().trim()
        const matched = options.find(opt => {
          const optLower = opt.toLowerCase()
          return optLower === valLower || optLower.includes(valLower) || valLower.includes(optLower)
        })
        if (matched) {
          normalized[key] = matched
        }
      }
      continue
    }

    // 8. Multiselect (ej: video_inputs: ['HDMI', 'VGA', 'DisplayPort'])
    if (field.type === 'multiselect' && options.length > 0) {
      const explicitSource = Array.isArray(val)
        ? val.join(' ')
        : valText

      const scanText = explicitSource || descText
      const selectedArr = options.filter(opt => {
        const token = escapeRegex(opt)
        return hasAffirmativeTerm(scanText, token)
      })

      if (selectedArr.length > 0) {
        normalized[key] = selectedArr
      }
      continue
    }

    // 9. Booleans — priorizar valor explícito de IA y respetar negaciones en descripción
    if (field.type === 'boolean') {
      const explicitBool = parseExplicitBoolean(val)
      if (explicitBool !== null) {
        normalized[key] = explicitBool
        continue
      }

      if (key.includes('speaker') || key.includes('parlante') || labelLower.includes('parlante')) {
        if (hasAffirmativeTerm(descText, 'parlantes?|altavoc(?:es|z)|speakers?|audio\\s+integrado')) {
          normalized[key] = true
        }
      } else if (key.includes('vesa') || labelLower.includes('vesa')) {
        if (hasAffirmativeTerm(descText, 'vesa|montaje\\s+vesa')) {
          normalized[key] = true
        }
      } else if (key.includes('touch') || labelLower.includes('táctil') || labelLower.includes('tactil')) {
        if (hasAffirmativeTerm(descText, 't[aá]ctil|touchscreen|pantalla\\s+touch')) {
          normalized[key] = true
        }
      } else if (key.includes('webcam') || labelLower.includes('cámara') || labelLower.includes('camara')) {
        if (hasAffirmativeTerm(descText, 'c[aá]mara\\s+web|webcam')) {
          normalized[key] = true
        }
      } else if (key.includes('fingerprint') || labelLower.includes('huella')) {
        if (hasAffirmativeTerm(descText, 'lector\\s+de\\s+huella|huella\\s+dactilar|fingerprint')) {
          normalized[key] = true
        }
      }
      continue
    }

    // 10. Numéricos, texto y combobox
    if (val !== undefined && val !== null && val !== '') {
      if (field.type === 'integer') {
        const parsedInt = Number.parseInt(val, 10)
        if (!Number.isNaN(parsedInt)) normalized[key] = parsedInt
      } else if (field.type === 'number') {
        const parsedNum = Number(val)
        if (!Number.isNaN(parsedNum)) normalized[key] = parsedNum
      } else {
        normalized[key] = String(val).slice(0, 255)
      }
    }
  }

  return normalized
}
