---
code: MAN-ERP-02
role: Gerencia General
subtitle: Guía ejecutiva y de control interno paso a paso: autorización exclusiva de la Bandeja de Correcciones Definitivas, corrección auditada de seriales, anulación de ventas POS, visibilidad de costos de importación, tarifario multi-moneda (Bs. / S/), políticas de garantía y gobierno de usuarios y sucursales.
version: v3.0
date: 22 de diciembre de 2026
audience: Dirección y Gerencia General de Display Importadora (Bolivia y Display Perú).
scope: Acceso total (50 permisos) con enfoque en control interno, aprobaciones exclusivas de auditoría, anulación de ventas, costos/márgenes, políticas de garantía, gobierno de usuarios/roles/sucursales y supervisión ejecutiva del inventario.
permissions_count: 50 permisos asignados (Acceso Total + Autorizaciones Exclusivas)
url: https://erp.displayimportador.com
currencies: Bolivia (Bs. — BOB) y Display Perú (S/ — PEN)
---

# 1. Propósito del Rol y Controles Exclusivos de Gerencia

El rol **Gerencia General** concentra la máxima autoridad operativa, comercial y de auditoría dentro del ERP de Display Importadora. Aunque dispone de acceso a los **50 permisos del sistema** (los 16 módulos del menú lateral), su uso diario está diseñado en torno a **5 responsabilidades críticas que ningún rol operativo puede ejecutar sin su autorización**:

1. **Aprobación o rechazo de la `Bandeja de Correcciones Definitivas`** (`aprobar_correcciones`): correcciones de serial, excepciones de garantía, ajustes de inventario y solicitudes de anulación.
2. **Anulación oficial de ventas en el Punto de Venta (POS)** (`anular_ventas`): con motivo obligatorio de auditoría y retorno automático del equipo al stock disponible.
3. **Control de Costos de Importación y Márgenes** (`ver_costos` + Tarifario Multi-Moneda `BOB` / `PEN`): visualización del costo de importación en cada unidad y gestión de precios oficiales por variante y CAT.
4. **Definición de Políticas y Excepciones de Garantía** (`gestionar_garantias`): reglas por categoría, grado CAT, umbral de precio y modelo específico.
5. **Gobierno de Estructura y Accesos**: creación/cierre de sucursales y almacenes, alta y **bloqueo inmediato de usuarios inactivos**, y configuración de la matriz de roles y permisos.

> [!IMPORTANT]
> **Auditoría Inmutable:** Toda autorización, rechazo, anulación de venta o corrección de serial que ejecute Gerencia General queda grabada permanentemente con su nombre de usuario, fecha, hora y observación en el historial de auditoría.

## 1.1 Mapa de tu Menú Lateral (Acceso Completo — 16 Módulos)

| Sección | Módulos Disponibles | Enfoque de Gerencia General |
| --- | --- | --- |
| *(Principal)* | `Escritorio` | Monitoreo ejecutivo de inventario total, disponibilidad, taller, tránsito, stock por sucursal y distribución CAT. |
| **Ventas** | `Punto de Venta (POS)` | Auditoría del `Historial` en `Bs.` y `S/`, emisión de comprobantes y **Anulación de Ventas**. |
| **Catálogo** | `Marcas`, `Tipos de Producto`, `Fichas Técnicas` | Supervisión de catálogo master, **Tarifario Multi-Moneda (`Bolivia Bs.` / `Perú S/`)**, precios especiales y eliminación controlada si se requiere. |
| **Inventarios** | `Almacenes`, `Stock por Serial`, `Ingresos`, `Testing`, `Traspasos`, `Salidas Físicas`, `Correcciones` | **Bandeja de Correcciones Definitivas** (autorización exclusiva), **Costos de Importación**, `Corregir Serial` directo, exportación Excel y auditoría logística. |
| **Config** | `Garantías`, `Sucursales`, `Roles y Permisos`, `Usuarios` | Políticas y excepciones de garantía, tiendas publicadas en Web/IA, activación/desactivación de personal y permisos. |

---

# 2. Acceso al Sistema y Tablero Ejecutivo (`Escritorio`)

1. Ingresa a **`https://erp.displayimportador.com`** con tu **`Correo Electrónico`** y **`Contraseña`**, y presiona **`Acceder`**.
2. En **`Escritorio`** (`Panel Ejecutivo • Operaciones TI e Inventario`):
   - **4 KPIs en tiempo real:** `Total Unidades Físicas` (con total de modelos en catálogo), `Disponibles para Venta` (Blancos y Amarillos), `En Testeo / Taller` y `En Tránsito`.
   - **`Stock Físico por Almacén / Sucursal`**: compara el stock activo distribuido en cada depósito (`Almacén`) y tienda (`Tienda`) por ciudad.
   - **`Condición Estética en Stock Disponible`**: verifica la proporción de equipos en `CAT A`, `CAT B`, `CAT C+`, `CAT C` y `CAT D`.
   - Usa **`Actualizar Métricas`** para refrescar los datos al instante.

---

# 3. Bandeja de Correcciones Definitivas (`Inventarios → Correcciones`)

Este es el centro de autorización exclusiva de Gerencia General (`Autorización exclusiva de Gerencia General • Auditoría inmutable de cambios`).

## 3.1 Tipos de Solicitudes que Recibirás

| Tipo de Solicitud | Qué Solicita el Equipo Operativo |
| --- | --- |
| `CORRECCION_SERIAL` | Corregir un número de serie mal digitado en un manifiesto o ingreso por el serial físico/BIOS real. |
| `ANULACION_VENTA` | Solicitud documentada para revertir una venta del POS. |
| `ANULACION_SALIDA` | Reversión de una salida física registrada por error. |
| `AJUSTE_INVENTARIO` | Modificación extraordinaria de estado, ubicación o registro de inventario. |
| `EXCEPCION_GARANTIA` | Autorización puntual de cobertura fuera de la matriz estándar. |

## 3.2 Paso a Paso para Revisar, Aprobar o Rechazar una Solicitud

1. Entra a **`Inventarios → Correcciones`**.
2. Revisa los **3 KPIs superiores clicables** para filtrar con 1 clic: **`Pendientes`** (vista por defecto), **`Aprobadas`** y **`Rechazadas`**.
3. También puedes filtrar por **`Buscar código, serial o motivo...`**, **`Tipo de Corrección`** y **`Estado`**.
4. En cada tarjeta de solicitud **`PENDIENTE`**, evalúa cuidadosamente:
   - Código de solicitud, tipo de corrección, usuario solicitante, fecha y marca/modelo del equipo.
   - **`Actual: {valor}`** frente a **`Propuesto: {valor}`**.
   - **`Motivo`** detallado proporcionado por el solicitante.
5. Toma una decisión:
   - **Para autorizar:** haz clic en **`Aprobar y Ejecutar`**. En el modal **`Autorizar y Ejecutar Corrección`**, ingresa una **`Observación de Gerencia (opcional)`** y presiona **`Confirmar Autorización`**. El sistema aplica la corrección y registra tu nombre en **`Autorizó`**.
   - **Para rechazar:** haz clic en **`Rechazar`**. En el modal **`Rechazar Solicitud`**, escribe obligatoriamente el **`Motivo del rechazo *`** *(mínimo 3 caracteres)* y presiona **`Confirmar Rechazo`**. El solicitante podrá leer tu motivo exacto en su bandeja.

## 3.3 Corrección Directa de Serial desde Stock por Serial

Además de la bandeja, Gerencia General puede corregir un serial directamente sobre una unidad:

1. Ve a **`Inventarios → Stock por Serial`**, busca el equipo y abre su **Ficha de Unidad** (`Ver Ficha y Diagnóstico de Unidad`).
2. En el encabezado de la ficha, presiona **`Corregir Serial`**.
3. En el diálogo **`Corregir Número de Serie`**:
   - **`Nuevo Serial Real (BIOS / Etiqueta) *`** *(obligatorio)*.
   - **`Motivo de la corrección *`** *(obligatorio)*.
   - Casilla **`Guardar el serial anterior como Alias de búsqueda`** *(activada por defecto; mantener activada para que el serial anterior siga siendo rastreable en búsquedas y manifiestos antiguos)*.
4. Confirma el cambio: queda auditado en la pestaña **`Trazabilidad`**.

---

# 4. Control Comercial: Auditoría de Ventas POS, Anulaciones, Costos y Tarifario

## 4.1 Auditoría y Anulación de Ventas (`Ventas → Punto de Venta (POS)`)

1. Abre **`Ventas → Punto de Venta (POS)`** y ve a la pestaña **`Historial (N)`**.
2. Revisa los **4 KPIs ejecutivos**:
   - **`Ventas Hoy`** (cantidad de operaciones y equipos vendidos hoy)
   - **`Total Hoy (Bs.)`** (recaudación Bolivia)
   - **`Total Hoy (S/)`** (recaudación Display Perú)
   - **`Ventas del Mes`** (acumulado mensual)
3. Filtra por **`Sucursal`**, **`Pago`** (`Efectivo`, `QR`, `Transf.`, `Tarjeta`, `Mixto`), **`Estado`** (`COMPLETADO`, `ANULADO`) o **`Buscar código, cliente o serial...`**.
4. Haz clic en **`Comprobante`** en la venta que deseas auditar o anular.
5. **Procedimiento oficial para Anular una Venta (`COMPLETADO`):**
   - Dentro del comprobante, presiona el botón **`Anular`** *(visible exclusivamente para roles con `anular_ventas`)*.
   - En el recuadro de confirmación, escribe el **`Motivo de anulación`** *(si se deja vacío, el sistema guarda `"Anulación solicitada desde POS"` — se recomienda especificar siempre el motivo real, ej. devolución del cliente, error de serial o duplicidad de cobro)*.
   - Presiona **`Confirmar Anulación`**.
   - **Resultado automático:** la venta pasa a estado **`ANULADO`** (mostrando la alerta con el motivo en el comprobante) y **todos los equipos de esa venta regresan automáticamente a stock disponible** en su sucursal.

## 4.2 Visibilidad de Costos de Importación y Precios (`Stock por Serial` y `Fichas Técnicas`)

- **Costo de Importación por Unidad:** al abrir cualquier **Ficha de Unidad** en **`Inventarios → Stock por Serial`** y entrar a la pestaña **`Garantía & Precios`**, Gerencia General visualiza tanto el **Precio Vigente** (`Bs.` / `S/` o `Precio Especial Autorizado`) como el **Costo de Importación**, permitiendo evaluar márgenes reales por unidad y por categoría CAT.
- **Exportación de Inventario:** usa **`Exportar Excel`** en `Stock por Serial` (con los filtros que desees: país/sucursal, marca, categoría, CAT o estado) para reportes gerenciales.
- **Tarifario Multi-Moneda (`Catálogo → Fichas Técnicas`):**
  - Haz clic en **`Tarifario (N)`** en cualquier modelo.
  - Alterna entre **`Bolivia (Bs.)`** (`BOB`) y **`Perú (S/)`** (`PEN`), verifica si hay alertas ámbar **`N ud(s) sin precio`** y guarda ajustes masivos con **`Guardar Precios`**. Los cambios se reflejan de inmediato en todas las tiendas del país correspondiente.

---

# 5. Políticas y Excepciones de Garantía (`Config → Garantías`)

Controla exactamente qué cobertura de hardware y batería asigna el sistema automáticamente al vender o cotizar un equipo.

## 5.1 Crear o Editar una Regla de Garantía

1. Entra a **`Config → Garantías`** y presiona **`Nueva Regla`** (o el ícono **`Editar Regla`** en una fila existente).
2. Completa los campos:
   - **`Tipo de Producto (Categoría)`**: elige una categoría específica o déjalo vacío para **`Universal / Todas las categorías`**.
   - **`Grado / Condición *`**: `ALL` (Todos), `A`, `B`, `A_B` (CAT A y B), `C+`, `C`, `C_D` (CAT C y D) o `D`.
   - **`Modelo Específico (Opcional - Excepciones de Lote)`**: selecciónalo solo si la regla aplica a un modelo puntual.
   - **`Precio Mínimo (Bs)`** y **`Precio Máximo (Bs)`**: define umbrales de precio (ej. equipos `≥ Bs 3000` con 24 meses vs `< Bs 3000` con 12 meses).
   - **`Garantía de Hardware *`**: meses (`0` a `120`, defecto `24`).
   - **`Garantía de Batería`**: `No aplica`, `0 meses` (sin garantía de batería), `1`, `2`, `3` o `6` meses.
   - **`Solo restringir batería (heredar el hardware del CAT / Precio)`** *(aparece cuando elegiste un Modelo Específico)*: ideal para lotes con batería agotada donde mantienes la garantía normal de hardware.
   - **`Observaciones y Excepciones`**: texto visible para vendedores y clientes en el comprobante/simulador.
   - **`Prioridad de Evaluación`**: mayor número se evalúa primero (ej. `10` o `20` para excepciones puntuales frente a `0` en reglas generales).
   - **`Regla Activa`**: interruptor para activar o pausar la regla sin borrarla.
3. Pulsa **`Guardar Regla`** / **`Guardar Cambios`**.

## 5.2 Validar Reglas con el Simulador en Vivo

Presiona **`Simular Garantía`** para desplegar el **`Probador en Vivo`**, selecciona `Tipo de Producto`, `Grado (CAT)`, `Precio en Bs` y opcionalmente `Modelo`, y verifica al instante los meses resultantes de Hardware, Batería y observaciones.

---

# 6. Gobierno de Sucursales, Almacenes, Usuarios y Roles

## 6.1 Sucursales Comerciales (`Config → Sucursales`) y Almacenes (`Inventarios → Almacenes`)

- **Sucursales (Tiendas):** haz clic en **`Nueva Sucursal`** o edita una existente para gestionar `Código de Tienda *` (ej. `LPZ-1`, `SCZ-1`), `Nombre *`, `Ciudad *`, `Zona`, `Dirección`, `Teléfono / WhatsApp de Ventas`, `Correo`, `Enlace Google Maps`, `Facebook`, horarios (`Lunes a Viernes`, `Sábados`, `Domingos`) y los interruptores **`Visible en Catálogo Web / Agentes IA`** (`Publicada`/`Privada`) y **`Sucursal Activa`**.
- **Almacenes (Depósitos):** en **`Inventarios → Almacenes`**, gestiona `Código *` (ej. `DEP-C`), `Nombre *`, `Ciudad *`, `Zona`, `Dirección` y `Almacén Operativo / Activo` *(los almacenes no permiten ventas directas ni publicación web)*.

## 6.2 Gestión y Bloqueo Inmediato de Usuarios (`Config → Usuarios`)

- **Crear Usuario (`Agregar Usuario`):** completa `Nombre *`, `Apellido *`, `Correo Electronico *`, `Password *` (mín. 6 caracteres), `Rol *` y opcionalmente `Avatar`, luego pulsa **`Guardar Usuario`**.
- **Desactivar Acceso Inmediatamente (Baja de Personal):**
  1. Busca al colaborador en **`Buscar Usuario`** y haz clic en el ícono de editar (lápiz).
  2. Cambia el campo **`Estado`** de **`Activo`** a **`Inactivo`**.
  3. Presiona **`Actualizar Usuario`**. El usuario queda bloqueado de inmediato para iniciar sesión, **conservando intacto todo su historial de auditoría** (preferible siempre a eliminar el usuario).

## 6.3 Matriz de Roles y Permisos (`Config → Roles y Permisos`)

- Consulta qué permisos posee cada uno de los 10 roles del sistema o edítalos con el ícono de lápiz.
- **Regla de dependencia en la matriz:** en cada uno de los **18 módulos**, los permisos de acción (`Registrar`, `Editar`, `Eliminar`, `Recibir`, `Anular`, etc.) solo se habilitan cuando está marcado el permiso de **`Listado`** de ese módulo.

---

# 7. Supervisión Operativa de Inventario y Logística

Gerencia General puede auditar o intervenir en cualquier momento en:

- **`Inventarios → Ingresos`**: seguimiento de lotes recibidos, progreso de testeo por lote y manifiestos importados.
- **`Inventarios → Testing`**: métricas de productividad diaria de laboratorio (`Testeados Hoy`, `Disponibles Venta`, `Espera Repuesto`, `Donantes`).
- **`Inventarios → Traspasos`**: control de mercadería `EN_TRANSITO`, transportista, número de guía, bultos y tiempos de recepción entre almacén central y tiendas.
- **`Inventarios → Salidas Físicas`**: control de bajas técnicas (`BAJA_TECNICA`), equipos donantes (`USO_DONANTE`), cambios por garantía (`CAMBIO_GARANTIA`) y asignaciones internas (`USO_INTERNO`).

---

# 8. Checklist Semanal de Gerencia General

- [ ] Revisar y despachar todas las solicitudes **`Pendientes`** en **`Inventarios → Correcciones`**.
- [ ] Auditar en **`POS → Historial`** las ventas de Bolivia (`Bs.`) y Perú (`S/`), verificando descuentos aplicados y ventas en estado `ANULADO`.
- [ ] Revisar en **`Escritorio`** el stock `En Tránsito` (asegurar que ningún traspaso lleve días sin recibirse) y el volumen en `En Testeo / Taller`.
- [ ] Verificar en **`Fichas Técnicas → Tarifario`** que los modelos recién ingresados tengan precios vigentes en `BOB` y `PEN`.
- [ ] Auditar en **`Config → Usuarios`** que ex-colaboradores figuren en estado **`Inactivo`**.
- [ ] Revisar **`Salidas Físicas`** filtrando por `BAJA_TECNICA` y `USO_DONANTE` para control de mermas.
