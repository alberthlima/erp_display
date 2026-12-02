# Guía Técnica: Flujo en n8n para Enriquecimiento de Fichas Técnicas con IA

## 1. Objetivo del Flujo
Permitir que el ERP envíe una marca y un modelo (ej: `Dell P2419H` o `ThinkPad T490`) a n8n, y que n8n:
1. Busque en la web la ficha técnica oficial del fabricante (Dell, Lenovo, HP, Apple, etc.).
2. Genere un párrafo comercial realista y profesional con citas al fabricante.
3. Extraiga los atributos de chasis oficiales estructurados en JSON (pantalla, resolución, panel, procesador base, puertos).
4. Retorne los datos estructurados al ERP en menos de 5 segundos.

---

## 2. Diagrama de Nodos en n8n

```mermaid
flowchart LR
    A["Webhook (POST)\n/webhook/enrich-hardware"] --> B["AI Agent (LangChain)"]
    subgraph AI_Engine ["Motor de Inteligencia"]
        B --- C["Chat Model\n(OpenAI GPT-4o / Claude / Gemini)"]
        B --- D["Herramienta de Búsqueda Web\n(Tavily / SerpAPI / DuckDuckGo)"]
        B --- E["Structured Output Parser\n(Esquema JSON)"]
    end
    B --> F["Code Node\n(Limpieza y Formato)"]
    F --> G["Respond to Webhook\n(HTTP 200 JSON)"]
```

---

## 3. Configuración Paso a Paso de los Nodos en n8n

### Nodo 1: Webhook (Trigger)
- **Método HTTP:** `POST`
- **Path:** `enrich-hardware`
- **Authentication:** None (o Header Auth con un token secreto ej: `X-ERP-Token: tu_clave_secreta`)
- **Respond:** `Using 'Respond to Webhook' Node`
- **Payload esperado:**
```json
{
  "brand": "Dell",
  "model": "P2419H",
  "category": "Monitores"
}
```

---

### Nodo 2: AI Agent (LangChain)
- **Agent Type:** `Tools Agent`
- **System Prompt:**
```text
Eres un especialista técnico en hardware informático y electrónica corporativa (laptops, monitores, mini PCs, servidores).
Tu trabajo es investigar el modelo suministrado por el usuario, encontrar la página oficial del fabricante o su soporte técnico oficial, y devolver especificaciones de fábrica exactas y verídicas.

REGLAS ESTRICTAS:
1. Si el producto es un MONITOR, NO inventes procesador ni RAM. Concéntrate en tamaño de pantalla (ej: 23.8"), resolución (ej: 1920x1080 FHD), tipo de panel (IPS/VA/TN), tasa de refresco (60Hz/75Hz) y puertos (HDMI, DisplayPort, VGA).
2. Si el producto es una LAPTOP, indica el procesador base o generación oficial, pantalla, tipo de teclado, puertos y chasis.
3. Encuentra la URL oficial del fabricante (dell.com, lenovo.com, hp.com, etc.).
4. Devuelve ÚNICAMENTE el JSON estructurado solicitado.
```
- **User Prompt:**
```text
Investiga y enriquece este equipo:
Marca: {{ $json.body.brand }}
Modelo: {{ $json.body.model }}
Tipo / Categoría: {{ $json.body.category }}
```

---

### Nodo 3: Conexiones del AI Agent
1. **Model (LLM):**
   - Conectar nodo `OpenAI Chat Model` (usar modelo `gpt-4o-mini` para costo bajo y alta velocidad, o `gpt-4o` para máxima precisión) o `Google Gemini Chat Model` (`gemini-1.5-pro`).
   - Temperatura: `0.1` (muy baja para evitar alucinaciones).
2. **Tools (Herramienta de búsqueda):**
   - Conectar nodo `Tavily Search` o `SerpAPI`. (Tavily ofrece 1,000 búsquedas gratis al mes y está optimizado para agentes IA).
3. **Output Parser (Structured Output Parser):**
   - Configura el JSON Schema para garantizar la respuesta:
```json
{
  "type": "object",
  "properties": {
    "canonical_model": { "type": "string" },
    "official_url": { "type": "string" },
    "commercial_description": { "type": "string" },
    "specs": {
      "type": "object",
      "properties": {
        "processor_model": { "type": "string" },
        "screen_size": { "type": "string" },
        "screen_resolution": { "type": "string" },
        "panel_type": { "type": "string" },
        "refresh_rate": { "type": "string" },
        "ports": { "type": "string" },
        "weight_kg": { "type": "string" }
      }
    }
  },
  "required": ["canonical_model", "official_url", "commercial_description", "specs"]
}
```

---

### Nodo 4: Code Node (Post-procesamiento)
Este nodo garantiza que si el parser devuelve el objeto como string o como objeto directo, se normalice de forma segura antes de responder al ERP:
```javascript
const output = $input.first().json.output || $input.first().json;

let parsedData = output;
if (typeof output === 'string') {
  try {
    parsedData = JSON.parse(output);
  } catch (e) {
    parsedData = { raw_output: output };
  }
}

return [{
  json: {
    success: true,
    data: parsedData
  }
}];
```

---

### Nodo 5: Respond to Webhook
- **Response Code:** `200`
- **Response Data:** `First Entry JSON`
- **Headers:** `Content-Type: application/json`

---

## 4. Conexión del ERP con n8n

En el backend del ERP (Laravel):
1. Se definen las variables en `.env` (cargadas vía `config/services.php` para compatibilidad con `php artisan config:cache`):
   ```env
   N8N_ENRICH_WEBHOOK_URL="https://tu-instancia-n8n.com/webhook/enrich-hardware"
   N8N_ENRICH_WEBHOOK_TOKEN="tu_clave_secreta_compartida"
   N8N_ENRICH_TIMEOUT=35
   ```
2. En `ProductController.php`, la función `aiSuggest` lee `config('services.n8n.enrich_webhook_url')`, adjunta el header `X-ERP-Token` si está configurado, envía `brand`, `model`, `category` y `category_schema`, y filtra las `specs` devueltas contra el `attributes_schema` de la categoría para evitar errores `422`.
3. Si n8n no está configurado o falla, `aiSuggest` utiliza automáticamente un generador de respaldo compatible con las claves reales del schema.
4. El frontend de Vue normaliza el JSON resultante con `aiSpecsNormalizer.js` y autocompleta:
   - El nombre oficial del modelo.
   - El párrafo comercial enriquecido con accesos directos a Google, Google Imágenes HD y web del fabricante.
   - Los atributos dinámicos del chasis mapeados a las opciones exactas del `attributes_schema`.
