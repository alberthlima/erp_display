---
code: MAN-ERP-01
role: Super-Admin
subtitle: Manual maestro integral de administración y operación del ERP Display Importadora: configuración inicial, usuarios y roles (18 módulos), almacenes y sucursales, catálogo master con CMS e IA (n8n), tarifario multi-moneda (Bs. / S/), importadores Excel, ciclo completo de inventario, POS, garantías y bandeja de correcciones.
version: v3.0
date: 22 de diciembre de 2026
audience: Administradores del sistema, responsables de TI y dirección técnica de Display Importadora.
scope: Control total de los 50 permisos y los 16 módulos del menú lateral, incluyendo alta de estructura, gestión de usuarios/roles, eliminación controlada de registros, importadores masivos, anulaciones y autorizaciones de auditoría.
permissions_count: 50 permisos asignados (Control Total del Sistema)
url: https://erp.displayimportador.com
currencies: Bolivia (Bs. — BOB) y Display Perú (S/ — PEN)
---

# 1. Propósito del Rol y Arquitectura Funcional del ERP

El rol **Super-Admin** tiene control completo (**50 permisos** en los **16 módulos del menú lateral**) sobre el ERP de Display Importadora en **`https://erp.displayimportador.com`**. Su responsabilidad abarca la configuración inicial del sistema, la administración de usuarios y matriz de roles, el mantenimiento del Catálogo Master (con campos dinámicos CMS e integración IA con n8n), la carga masiva de datos desde Excel, la supervisión de todo el ciclo de vida del inventario serializado, el Punto de Venta multi-moneda (`Bolivia Bs.` y `Perú S/`), las reglas de garantía y el soporte operativo de nivel superior.

> [!CAUTION]
> **Uso responsable de permisos destructivos:** El rol **Super-Admin** posee permisos de **eliminación** (`eliminar_marca`, `eliminar_categoria`, `eliminar_ficha_tecnica`, `eliminar_almacen`, `eliminar_sucursal`, `eliminar_usuario`, `eliminar_rol`) y de **anulación / corrección definitiva**. Como buena práctica de auditoría, prioriza siempre **desactivar (`Inactivo`)** en lugar de eliminar registros que ya tienen historial operativo.

## 1.1 Mapa Completo del Menú Lateral (16 Módulos)

| Sección | Módulo | Ruta | Permisos Asociados |
| --- | --- | --- | --- |
| *(Principal)* | `Escritorio` | `/dashboard` | `escritorio`, `reportes` |
| **Ventas** | `Punto de Venta (POS)` | `/ventas` | `listar_ventas`, `registrar_ventas`, `anular_ventas` |
| **Catálogo** | `Marcas` | `/marcas` | `listar_marca`, `registrar_marca`, `editar_marca`, `eliminar_marca` |
| **Catálogo** | `Tipos de Producto` | `/tipos-producto` | `listar_categoria`, `registrar_categoria`, `editar_categoria`, `eliminar_categoria` |
| **Catálogo** | `Fichas Técnicas` | `/fichas-tecnicas` | `listar_ficha_tecnica`, `registrar_ficha_tecnica`, `editar_ficha_tecnica`, `eliminar_ficha_tecnica` |
| **Inventarios** | `Almacenes` | `/almacenes` | `listar_almacen`, `registrar_almacen`, `editar_almacen`, `eliminar_almacen` |
| **Inventarios** | `Stock por Serial` | `/inventario` | `listar_inventario`, `ver_costos`, `registrar_lotes`, `aprobar_correcciones` |
| **Inventarios** | `Ingresos` | `/ingresos` | `listar_lotes`, `registrar_lotes`, `editar_lotes` |
| **Inventarios** | `Testing` | `/testing` | `listar_testing`, `registrar_testing`, `aprobar_testing` |
| **Inventarios** | `Traspasos` | `/traspasos` | `listar_traspasos`, `registrar_traspasos`, `recibir_traspasos` |
| **Inventarios** | `Salidas Físicas` | `/salidas` | `listar_salidas`, `registrar_salidas` |
| **Inventarios** | `Correcciones` | `/correcciones` | `solicitar_correcciones`, `aprobar_correcciones` |
| **Config** | `Garantías` | `/garantias` | `listar_garantias`, `gestionar_garantias` |
| **Config** | `Sucursales` | `/sucursales` | `listar_sucursal`, `registrar_sucursal`, `editar_sucursal`, `eliminar_sucursal` |
| **Config** | `Roles y Permisos` | `/roles-permisos` | `listar_rol`, `registrar_rol`, `editar_rol`, `eliminar_rol` |
| **Config** | `Usuarios` | `/usuarios` | `listar_usuario`, `registrar_usuario`, `editar_usuario`, `eliminar_usuario` |

---

# 2. Acceso, Seguridad y Orden de Puesta en Marcha

## 2.1 Inicio de Sesión y Protecciones de Seguridad

1. Ingresa a **`https://erp.displayimportador.com`**, introduce **`Correo Electrónico`** y **`Contraseña`**, y pulsa **`Acceder`**.
2. Protecciones activas en el sistema:
   - **Rate Limiting (`throttle:10,1`):** máximo 10 intentos de login por minuto por IP (superarlo devuelve error `429`).
   - **Bloqueo de usuarios inactivos:** cualquier usuario con estado `Inactivo` (`state = 2`) es rechazado en el login.
   - **JWT con duración de 24 horas** (`JWT_TTL=1440` min) y lista negra de tokens al cerrar sesión.

## 2.2 Secuencia Recomendada de Configuración Inicial

Si despliegas una nueva ciudad, país o línea de productos, sigue siempre este orden:
1. **`Roles y Permisos`** y **`Usuarios`** → definir quién opera qué.
2. **`Almacenes`** y **`Sucursales`** → definir depósitos físicos y tiendas comerciales (con su país/moneda).
3. **`Marcas`** y **`Tipos de Producto`** → definir fabricantes y plantillas dinámicas CMS.
4. **`Garantías`** → configurar la matriz de cobertura hardware/batería por categoría, CAT y precio.
5. **`Fichas Técnicas`** → crear o importar modelos master, fotos y tarifario (`BOB` / `PEN`).
6. **`Ingresos`** → cargar manifiestos o inventario inicial (`Stock por Serial`).
7. **`Testing` → `Traspasos` → `Punto de Venta (POS)`** → ciclo operativo continuo.

---

# 3. Administración de Accesos (`Config`)

## 3.1 Roles y Permisos (`Config → Roles y Permisos`)

El sistema viene preconfigurado con **10 roles oficiales** (`Super-Admin`, `Gerencia General`, `Jefe de Inventario`, `Adquisiciones / Compras`, `Logística y Conteos`, `Técnico de Testeo`, `Auxiliar de Testeo`, `Especialista Técnico`, `Sucursal / Ventas` y `Garantías y Envíos`) sobre **18 módulos de permisos**.

1. Usa **`Buscar Rol`** + `Enter` para localizar un rol.
2. Haz clic en **`Agregar Rol`** (o el ícono de lápiz para editar):
   - **`Nombre del Rol`** *(obligatorio)*.
   - **`Permisos del Rol *`** *(al menos 1 permiso obligatorio)*: marca los checkboxes en la matriz de 18 módulos.
   - **Regla clave de dependencia:** en todo módulo que tiene permiso de **`Listado`**, las demás acciones (`Registrar`, `Editar`, `Eliminar`, `Recibir`, `Anular`, `Gestionar`) permanecen bloqueadas hasta activar **`Listado`**. Al desmarcar `Listado`, se desmarcan automáticamente todas las acciones de ese módulo.
3. Confirma con **`Guardar Rol`** o **`Actualizar Rol`**.

## 3.2 Usuarios (`Config → Usuarios`)

1. Haz clic en **`Agregar Usuario`**:
   - **`Nombre *`**, **`Apellido *`**, **`Correo Electronico *`**, **`Password *`** (mín. 6 caracteres, con visor de ojo), **`Rol *`** y **`Avatar`** opcional (JPG/PNG/GIF/WebP máx. 10MB).
   - Se crea automáticamente en estado **`Activo`** (`1`). Pulsa **`Guardar Usuario`**.
2. Para editar o bloquear un usuario, haz clic en el ícono de lápiz:
   - **`Password (Dejar vacío para no cambiar)`**: solo escríbelo si deseas restablecer la contraseña.
   - **`Estado`**: cambia entre **`Activo`** y **`Inactivo`** para revocar acceso sin perder trazabilidad.
   - **`Cambiar Avatar`**: opcional. Pulsa **`Actualizar Usuario`**.

## 3.3 Almacenes (`Inventarios → Almacenes`) y Sucursales (`Config → Sucursales`)

- **Almacenes (Depósitos internos — no venden ni salen en Web):**
  - Botón **`Nuevo Almacén`**: `Código de Almacén *` (ej. `DEP-C`), `Nombre del Almacén *`, `Ciudad *` (selector con 10 ciudades de Bolivia o texto libre), `Zona / Sector`, `Dirección Física y Detalle Operativo` y switch **`Almacén Operativo / Activo`**. Guarda con **`Guardar Almacén`**.
- **Sucursales Comerciales (Tiendas — habilitadas para POS y Web/IA):**
  - Botón **`Nueva Sucursal`**:
    - *Sección 1 (Datos):* `Código de Tienda *` (ej. `LPZ-1`, `CBBA-1`, `SCZ-1`), `Nombre de la Tienda *`, `Ciudad *`, `Zona / Centro Comercial`, `Dirección Física`.
    - *Sección 2 (Contacto y Atención):* `Teléfono / WhatsApp de Ventas`, `Correo Electrónico`, `Enlace Google Maps`, `Facebook de la Tienda`, horarios (`Lunes a Viernes`, `Sábados`, `Domingos`).
    - *Sección 3 (Visibilidad):* **`Visible en Catálogo Web / Agentes IA`** (`Publicada`/`Privada`) y **`Sucursal Activa`**.

## 3.4 Reglas y Políticas de Garantía (`Config → Garantías`)

- **`Nueva Regla`** / **`Editar Regla`**: configura `Tipo de Producto` (o vacío para `Universal / Todas`), `Grado / Condición *` (`ALL`, `A`, `B`, `A_B`, `C+`, `C`, `C_D`, `D`), `Modelo Específico` (opcional para excepciones), `Precio Mínimo (Bs)`, `Precio Máximo (Bs)`, `Garantía de Hardware *` (`0–120` meses), `Garantía de Batería` (`No aplica`, `0`, `1`, `2`, `3`, `6` meses), switch **`Solo restringir batería`** (si elegiste modelo específico), `Observaciones y Excepciones`, `Prioridad de Evaluación` (mayor número evalúa primero) y `Regla Activa`.
- **`Simular Garantía`**: abre el **`Probador en Vivo`** para validar instantáneamente el cálculo exacto antes de comunicar políticas a tiendas.

---

# 4. Catálogo Master (`Catálogo`)

## 4.1 Marcas (`Catálogo → Marcas`)

- **`Agregar Marca`**: `Nombre de la Marca *` (auto-mayúsculas), `Slug (Autocompletado)`, `Logo de la Marca` (con vista previa y botón `Quitar logo`) y `Marca Activa`. Soporta edición y eliminación controlada.

## 4.2 Tipos de Producto y Esquemas CMS (`Catálogo → Tipos de Producto`)

*(Nota: la ruta antigua `/categorias` redirige automáticamente a `/tipos-producto`).*

- **`Nuevo Tipo de Producto`**: `Código *`, `Nombre de Categoría *`, `Slug`, `Descripción / Alcance`, `Imagen / Icono`, switch **`¿Maneja Variantes de Hardware en Recepción / Testing?`** y **`Categoría Activa en el Catálogo`**.
- **Constructor CMS (2 Pestañas):**
  - **`Plantilla Chasis / Ficha Técnica (Nivel 1)`**: campos fijos del modelo (pantalla, resolución, táctil, panel, teclado, etc.).
  - **`Ejes de Variantes Técnicas (Nivel 2)`**: campos variables por unidad *(habilitada si activaste variantes)*.
  - En cada campo (`Agregar campo`): `Nombre del campo *`, `Clave interna`, `Tipo` (`Select`, `Combobox`, `Selección múltiple`, `Texto libre`, `Número decimal`, `Número entero`, `Sí / No`), `Req.`, `Grupo`, `Unidad`, `Opciones` (Enter por opción), `Texto de ayuda` y orden arriba/abajo.

## 4.3 Fichas Técnicas, IA (n8n), Galería, Tarifario e Importador Excel (`Catálogo → Fichas Técnicas`)

- **Crear / Editar Ficha (`Agregar Ficha Técnica` / `Editar Ficha`):**
  - `Marca *`, `Tipo de Producto *`, `Modelo Master (Único) *` (mayúsculas).
  - **`Generar con IA`** (n8n): consulta el webhook configurado en `backend/.env` (`N8N_ENRICH_WEBHOOK_URL`). Al crear rellena automáticamente gama, descripción, SKU sugerido y atributos dinámicos (mostrando `Buscar Ficha en Google`, `Buscar Fotos HD`, `Web Fabricante`); si el modelo no existe, muestra advertencia con `Verificar en Google` sin sobrescribir. Al editar, muestra un banner comparativo con el botón explícito **`Copiar / Aplicar a los campos`**.
  - **`SKU Base`** y **`Slug`** son editables al actualizar (con botón de recarga `Regenerar SKU Base y Slug`).
  - `Gama Comercial` (`Entrada / Económica`, `Media / Corporativa`, `Alta / Workstation`, `Gamer`), `Ficha Técnica Dinámica` (según categoría), `Foto Oficial de Portada` (máx. 10MB), hasta **4 fotos de galería**, `Descripción Comercial Enriquecida`, `Garantía Excepcional (Opcional)` (`0–120` meses) y `Modelo Activo`.
- **Galería Rápida (`Galería de Fotos`):** cambiar/quitar portada y gestionar hasta 4 ángulos del chasis (`Para borrar` / `Restaurar`).
- **Tarifario Multi-Moneda (`Tarifario (N)`):** alterna **`Bolivia (Bs.)`** (`BOB`) y **`Perú (S/)`** (`PEN`), muestra alertas ámbar **`N ud(s) sin precio`** y actualiza en bloque con **`Guardar Precios`**.
- **Importar Modelos desde Excel (`Importar Excel` — 2 Pasos):**
  - *Paso 1:* sube `.xlsx`/`.xls`/`.csv` (máx. 50MB); permite **`Descargar Excel Observado`** o **`Analizar y Abrir Staging`**.
  - *Paso 2 (`Mesa de Homologación`):* 5 KPIs, filtros (`Todos`, `⚡ Agrupados`, `Nuevos`, `Observados`, `Existentes`), edición en línea de modelo canónico, marca, categoría y acción `Crear`/`Omitir`, bloqueando duplicados antes de **`Confirmar e Importar N Fichas`**.

---

# 5. Ciclo Completo de Inventario y Operaciones (`Inventarios`)

## 5.1 Ingresos de Mercadería (`Inventarios → Ingresos`)

- **`Importar Excel` (Manifiesto Alison / Español — 2 Pasos):** código `LOT-YYYY-XXXX`, almacén (defecto `DEP-C`), análisis de cantidades/duplicados, asociación de cada modelo a su Ficha Técnica y creación masiva en estado `EN_TESTEO`.
- **`Nuevo Lote Manual`** y **`Cargar Seriales al Lote`**: pistoleo/pegado masivo de seriales asociados a un modelo; gestión desde **`Ver Detalle y Seriales`** (`Finalizar Lote`), **`Editar / Cambiar Estado`** y **`Eliminar Lote`** *(bloqueado si el lote ya tiene unidades)*.

## 5.2 Mesa de Testeo Rápido (`Inventarios → Testing`)

- Cola derecha **`En Testeo`** (1 clic) y **`Testeados`**, búsqueda predictiva (3+ caracteres) con cronómetro por equipo, casilla obligatoria **`Confirmar que es un serial nuevo fuera de lote`** para seriales no existentes, chips de variantes de 1 clic, campos de hardware (CPU, RAM `4GB–64GB`, Almacenamiento `128GB–2TB`, Tipo de Disco, GPU), batería (`Salud %`, `Ciclos`), **Checklist Rápido de 9 defectos con degradación automática de CAT**, 6 estados operativos y guardado rápido **`GUARDAR EQUIPO Y CONTINUAR (Enter)`**.

## 5.3 Stock por Serial e Importador Excel General (`Inventarios → Stock por Serial`)

- Escáner directo (abre la Ficha de Unidad al instante en coincidencia exacta de `serial` o `serial_tapa`), 6 filtros combinables (incluidos los 10 estados operativos), **`Exportar Excel`** y **Ficha de Unidad** de 4 pestañas (`Hardware & Specs`, `Batería & Testeo`, `Garantía & Precios` con **Costo de Importación**, y `Trazabilidad` con **`Adjuntar Foto`**, historial de reclasificaciones CAT, **`Imprimir Ticket / Sticker`** y botón directo **`Corregir Serial`** con preservación de Alias).
- **`Cargar Inventario Inicial (Excel General)`**: staging en 2 pasos con **`Descargar Auditoría Excel`**, 6 KPIs, switches de autogeneración `INT-...` y sincronización de precios al Tarifario, y **4 pestañas** (`Modelos y Fichas`, `Variantes por Modelo` editable en línea, `Sucursales y Estados`, `Alertas / Seriales`).

## 5.4 Traspasos (`Inventarios → Traspasos`)

- **`Nuevo Traspaso`**: código `TRASP-YYYY-XXXX`, Origen ≠ Destino, pistoleo de unidades (`DISPONIBLE`, `DISPONIBLE_CON_DETALLE` y `EN_TESTEO`), despacho inmediato (`EN_TRANSITO`) o `BORRADOR`.
- En **`Ver Detalle y Gestionar`**: tarjeta **`Datos de Transporte y Guía de Despacho`** (`Transportista`, `N° de Guía`, `Bultos`, `Seguimiento`, **`Guardar Guía`**, **`Imprimir Guía`**) y flujo completo (`Despachar en Tránsito`, `Confirmar Recepción en Destino`, `Cancelar Traspaso`).

## 5.5 Salidas Físicas (`Inventarios → Salidas Físicas`)

- **`Nueva Salida`** (`SAL-YYYY-XXXX`): soporta `VENTA`, `CAMBIO_GARANTIA` (solo unidades disponibles aprobadas + datos de cliente), `BAJA_TECNICA`, `USO_DONANTE` y `USO_INTERNO`.

## 5.6 Bandeja de Correcciones Definitivas (`Inventarios → Correcciones`)

- Permite tanto crear **`Nueva Solicitud`** (`CORRECCION_SERIAL`, `ANULACION_VENTA`, `ANULACION_SALIDA`, `AJUSTE_INVENTARIO`, `EXCEPCION_GARANTIA`) como resolver solicitudes **`Pendientes`** mediante **`Aprobar y Ejecutar`** o **`Rechazar`** (con motivo obligatorio de 3+ caracteres).

---

# 6. Punto de Venta Multi-Moneda (`Ventas → Punto de Venta (POS)`)

- Selector de **`Sucursal / Tienda`** con cambio automático de moneda (`Bolivia Bs.` / `Perú S/`), búsqueda rápida por serial/IMEI/modelo (`Enter` agrega directo al carrito), filtros por CAT y categoría, carrito Desktop y Checkout Mobile (**`Cobrar`**), ajuste de precio por ítem, 5 métodos de pago (`EFECTIVO`, `QR`, `TRANSFERENCIA`, `TARJETA`, `MIXTO`) con `N° Operación / Banco / Ref.`, datos del cliente, descuento validado (`<= subtotal`), comprobante con **`WhatsApp`**, **`Copiar`**, **`Imprimir`** y botón **`Anular`** (revierte la venta y devuelve las unidades al stock disponible de la sucursal).

---

# 7. Referencia Rápida de Estados y Diagnóstico de Errores

## 7.1 Los 10 Estados Operativos del Sistema

| Estado | Referencia Visual | Significado |
| --- | --- | --- |
| `DISPONIBLE` | Blanco / Verde | Listo y habilitado para venta en POS y traspaso. |
| `DISPONIBLE_CON_DETALLE` | Amarillo | Habilitado para venta con observaciones físicas documentadas. |
| `EN_TESTEO` | Naranja / Azul | Ingresado por lote o en pruebas de batería; no vendible aún. |
| `EN_ESPERA_REPUESTO` | Verde taller | Requiere pieza o repuesto antes de salir a venta. |
| `PARA_REPUESTO` | Rosado | Destinado a extracción de repuestos (donante). |
| `SIN_SOLUCION` | Rojo | Baja técnica definitiva / irrecuperable. |
| `EN_TRANSITO` | Índigo | En viaje dentro de un traspaso entre almacén y sucursal. |
| `USADO_POR_GARANTIA` | Azul | Entregado como reposición por garantía. |
| `USO_INTERNO` | Gris | Asignado a uso interno / TI de la empresa. |
| `VENDIDO` | Cerrado | Vendido a cliente; excluido del stock activo. |

## 7.2 Códigos de Error y Resolución Rápida

| Error / Síntoma | Causa | Acción del Super-Admin |
| --- | --- | --- |
| **401** en login o uso | Contraseña incorrecta, usuario `Inactivo` o token expirado. | Verificar estado del usuario en `Config → Usuarios` o restablecer contraseña. |
| **403** en una acción | El rol del usuario no tiene el permiso requerido en backend. | Revisar la matriz del rol en `Config → Roles y Permisos` (recordar dependencia de `Listado`). |
| **422** al guardar | Campo obligatorio vacío, SKU/Slug duplicado o descuento > subtotal. | Corregir el campo indicado en la notificación toast. |
| **429** en login | Más de 10 intentos fallidos en 1 minuto desde la misma IP. | Esperar 60 segundos; verificar que el usuario no tenga bloqueo de mayúsculas. |
| Error de IA (`Generar con IA`) | Webhook de n8n no configurado o servicio `autoflow-n8n-1` caído. | Verificar `N8N_ENRICH_WEBHOOK_URL` y `N8N_ENRICH_WEBHOOK_TOKEN` en `backend/.env` y recrear `erp_backend`. |
