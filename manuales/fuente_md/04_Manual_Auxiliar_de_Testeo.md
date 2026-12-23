---
code: MAN-ERP-04
role: Auxiliar de Testeo
subtitle: Guía operativa completa paso a paso para la Mesa de Testeo Rápido: verificación de seriales, hardware real, batería, checklist de defectos físicos, clasificación CAT A–D y consulta técnica.
version: v3.0
date: 22 de diciembre de 2026
audience: Auxiliares y técnicos de laboratorio / mesa de testeo en almacenes centrales y talleres.
scope: Escritorio, Mesa de Testeo Rápido (registro y consulta), consulta en solo lectura de Fichas Técnicas y Almacenes. Sin acceso a precios de venta, costos ni edición de catálogos.
permissions_count: 5 permisos asignados
url: https://erp.displayimportador.com
currencies: Bolivia (Bs. — BOB) y Display Perú (S/ — PEN)
---

# 1. Propósito del Rol y Alcance Operativo

El rol **Auxiliar de Testeo** es la pieza clave que convierte un equipo recién recibido en almacén (en estado `EN_TESTEO`) en inventario técnico confiable, clasificado y trazable. Su trabajo consiste en inspeccionar físicamente cada unidad, verificar su hardware real en sistema operativo o BIOS, evaluar la salud de batería, registrar cualquier detalle estético o funcional y asignar la condición comercial (`CAT A`, `CAT B`, `CAT C+`, `CAT C` o `CAT D`) junto con su estado operativo.

> [!IMPORTANT]
> **Enfoque 100% Técnico y Registro Directo (Opción A):** El sistema está optimizado para procesar cada equipo en **15 a 30 segundos** con lector de código de barras o teclado. Por seguridad comercial, este rol **no puede ver costos de importación, no puede editar precios, no puede vender ni traspasar equipos y no puede crear o eliminar modelos del catálogo**.

## 1.1 Mapa Exacto de tu Menú Lateral

Al iniciar sesión en `https://erp.displayimportador.com`, tu menú lateral izquierdo mostrará únicamente las secciones habilitadas para tus **5 permisos**:

| Sección del Menú | Opción Visible | Permiso que la Habilita | Nivel de Acceso Real |
| --- | --- | --- | --- |
| *(Principal)* | `Escritorio` | `escritorio` | Solo lectura de indicadores generales y stock por sucursal/CAT. |
| **Catálogo** | `Fichas Técnicas` | `listar_ficha_tecnica` | **Solo consulta** de modelos, especificaciones y galería de fotos. |
| **Inventarios** | `Almacenes` | `listar_almacen` | **Solo consulta** de códigos y ubicaciones de depósitos. |
| **Inventarios** | `Testing` | `listar_testing`, `registrar_testing` | **Operación completa** en la Mesa de Testeo Rápido (búsqueda, registro y actualización de testeo). |

## 1.2 Qué PUEDES y Qué NO PUEDES Hacer

| Acción | ¿Permitido? | Detalle Operativo |
| --- | --- | --- |
| Buscar equipos por serial o tomarlos de la cola `En Testeo` | **Sí** | Desde `Inventarios → Testing`. |
| Registrar hardware real (CPU, RAM, Disco, GPU), batería, defectos, CAT y estado | **Sí** | Se guarda con tu usuario, fecha, hora y tiempo invertido por equipo. |
| Consultar fichas técnicas y galería de fotos para verificar un modelo | **Sí** | Desde `Catálogo → Fichas Técnicas` (solo lectura). |
| Crear, editar o eliminar Fichas Técnicas, Tarifarios o Almacenes | **No** | Aunque en pantalla aparezcan íconos de acción, el servidor bloqueará cualquier intento con error **403 (Sin permisos)**. |
| Corregir un serial mal escrito de un lote ya ingresado | **No** | Debes reportarlo al **Jefe de Inventario** o **Gerencia General** para que realicen una *Corrección Auditada de Serial*. |
| Realizar ventas, traspasos, salidas físicas o ver costos | **No** | Módulos restringidos a otros roles. |

---

# 2. Acceso al Sistema y Seguridad de Sesión

1. Abre Google Chrome, Edge o navegador móvil e ingresa a la URL oficial: **`https://erp.displayimportador.com`**.
2. En la pantalla de acceso (**`Bienvenido`**), completa los dos campos obligatorios:
   - **`Correo Electrónico`**: tu correo corporativo asignado (formato válido `usuario@dominio.com`).
   - **`Contraseña`**: tu contraseña personal. Puedes pulsar el ícono del ojo para verificar lo que escribes.
3. Presiona el botón **`Acceder`**.
4. Si tus credenciales son correctas, ingresarás directamente al **`Escritorio`**.

> [!WARNING]
> **Bloqueo por intentos fallidos y cuentas inactivas:**
> - El sistema permite un máximo de **10 intentos de inicio de sesión por minuto**. Si superas este límite verás el error **`429 (Demasiados Intentos)`** y deberás esperar 1 minuto.
> - Si tu cuenta fue marcada como **Inactiva** por Administración o Gerencia, el acceso será rechazado automáticamente.
> - Nunca compartas tu usuario ni tu contraseña: **cada testeo guarda tu nombre y el cronómetro exacto** en la trazabilidad del equipo.

---

# 3. Escritorio (Panel Ejecutivo de Consulta)

Al entrar a **`Escritorio`** (`Panel Ejecutivo • Operaciones TI e Inventario`), verás un resumen en tiempo real del inventario global:

- **4 Tarjetas KPI superiores:**
  1. **`Total Unidades Físicas`**: total de equipos registrados y cantidad de modelos en catálogo.
  2. **`Disponibles para Venta`**: equipos listos (`Blancos` y `Amarillos`).
  3. **`En Testeo / Taller`**: equipos pendientes de diagnóstico o en espera de repuesto.
  4. **`En Tránsito`**: equipos en viaje entre almacenes y sucursales.
- **Botón `Actualizar Métricas`**: recarga las cifras en vivo desde la base de datos.
- **Accesos Rápidos**: haz clic en **`Mesa de Testeo`** para ir directo a tu estación de trabajo.
- **Tablas de resumen**: **`Stock Físico por Almacén / Sucursal`** y **`Condición Estética en Stock Disponible`** (desglose por `CAT A`, `CAT B`, `CAT C+`, `CAT C` y `CAT D`).

---

# 4. Módulo Principal: Mesa de Testeo Rápido (`Inventarios → Testing`)

Esta es tu pantalla principal de trabajo diario. Su encabezado muestra **`Mesa de Testeo Rápido (Registro Directo)`** con el indicador **`15 segundos por equipo`**.

## 4.1 Indicadores Diarios (KPIs Superiores)

En la parte superior verás 4 contadores de tu jornada diaria:

| Tarjeta KPI | Qué Mide |
| --- | --- |
| **`Testeados Hoy`** | Cantidad total de equipos procesados y guardados en el día actual. |
| **`Disponibles Venta`** | Equipos aprobados listos para venta hoy (muestra también `+ N por aprobar` si hubiera pendientes). |
| **`Espera Repuesto`** | Equipos enviados hoy a espera de piezas/repuestos. |
| **`Donantes / Piezas`** | Equipos clasificados hoy para extracción de repuestos. |

## 4.2 Panel Derecho: Cola de Pendientes e Historial Reciente

En el costado derecho cuentas con dos pestañas y un botón de recarga (`↻`):

- **Pestaña `En Testeo (N)`**: lista los equipos que fueron ingresados por lote o manifiesto en estado `EN_TESTEO` y están esperando tu revisión física. **Con 1 solo clic sobre cualquier equipo de esta cola**, el sistema carga automáticamente su serial, modelo, almacén y activa el cronómetro de testeo.
- **Pestaña `Testeados (N)`**: muestra los últimos equipos que ya procesaste, útil para verificar rápidamente que un equipo quedó guardado con el CAT y estado correctos.

## 4.3 Paso a Paso Detallado para Testear un Equipo

### Paso 1: Ubicar el Equipo por Serial (Cero Errores de Dedo)

Tienes **tres formas** de cargar el equipo en el campo **`ESCANEAR O ESCRIBIR SERIAL (3+ caracteres para ver coincidencias)... [Enter]`**:

1. **Pistola lectora de códigos de barras (recomendado):** haz clic en el campo del serial, escanea la etiqueta física del equipo y la lectora enviará `Enter` automáticamente.
2. **Búsqueda predictiva manual:** escribe al menos **3 caracteres** del número de serie. Tras un instante aparecerá la lista **`Coincidencias encontradas en inventario`**. Selecciona siempre el equipo correcto de la lista desplegable o presiona **`Buscar / Cargar`**.
3. **Selección desde la cola derecha:** haz clic en un equipo dentro de la pestaña **`En Testeo`**.

**Interpretación del estado del serial encontrado:**

- **Chip verde (Equipo encontrado en inventario):** el equipo ya existía en el sistema (por ejemplo, vino de un lote de importación). Se activa automáticamente el cronómetro **`Tiempo: MM:SS`** que mide tu duración real de testeo en ese equipo y se precargan su modelo, almacén y datos previos si los tuviera.
- **Alerta amarilla (Serial no encontrado / coincidencia parcial):** el número de serie no está registrado en ningún lote previo.

> [!CAUTION]
> **¿Qué hacer si el serial físico NO aparece en la búsqueda?**
> 1. Verifica que no hayas confundido el `0` (cero) con la `O` (letra O), ni el `1` con la `I` o `L`.
> 2. Revisa tanto la etiqueta de la tapa como el serial del BIOS (`wmic bios get serialnumber` o pantalla F2/F10).
> 3. Si el equipo vino en un lote/manifiesto pero su serial está mal digitado, **NO lo crees como nuevo**. Anota el serial del manifiesto y el serial real físico y repórtalo al **Jefe de Inventario** para que solicite la *Corrección Auditada de Serial*.
> 4. Únicamente si el equipo es genuinamente un ingreso físico fuera de lote autorizado por tu jefe, marca la casilla obligatoria **`Confirmar que es un serial nuevo fuera de lote (verificado físicamente)`** para habilitar el guardado.

### Paso 2: Confirmar Modelo Master y Variante de Hardware (1 Clic)

1. **`Modelo Master (Ficha Técnica) *`** *(obligatorio)*: verifica que el modelo precargado corresponda exactamente al equipo que tienes en la mesa (ej. `ELITEBOOK 840 G8`, `THINKPAD T14 GEN 2`). Si es un ingreso nuevo, búscalo escribiendo el nombre del modelo.
2. **Chips de Variantes Existentes (Ahorro de Tiempo):** al seleccionar un modelo, debajo aparecerán chips clicables con las configuraciones de hardware que ya existen para ese modelo (mostrando CPU, RAM, Disco y precios de referencia). **Si tu equipo coincide exactamente con uno de esos chips, haz clic en él**: llenará automáticamente CPU, RAM, Almacenamiento, Tipo de Disco y GPU, evitando crear variantes duplicadas en el tarifario.
3. **`Almacén Destino`**: confirma el depósito donde está físicamente el equipo (por defecto `DEP-C`). Solo cámbialo si estás operando en otro almacén asignado.

### Paso 3: Verificar el Hardware Real en Pantalla / BIOS

Dentro del bloque **`Hardware Verificado en Pantalla`**, confirma o completa los 5 campos exactos según lo que reporta el equipo encendido (Administrador de Tareas / BIOS / `dxdiag`):

| Campo | Tipo de Control | Opciones / Ejemplos Reales |
| --- | --- | --- |
| **`Procesador (CPU)`** | Lista con escritura libre | `I3 8VA` a `I9 12VA`, `RYZEN 5 PRO`, `RYZEN 7 PRO`, `APPLE M1/M2/M3`, `CELERON`, `XEON` (o escribe la generación exacta si no está listada). |
| **`Memoria RAM`** | Botones rápidos | `4GB`, `8GB`, `16GB`, `32GB`, `64GB`. |
| **`Almacenamiento`** | Botones rápidos | `128GB`, `256GB`, `512GB`, `1TB`, `2TB`. |
| **`Tipo de Disco`** | Lista desplegable | `SSD NVMe`, `SSD SATA`, `HDD`, `eMMC`. |
| **`Tarjeta de Video (GPU)`** | Lista con escritura libre | Por defecto `Integrada`. También `Intel Iris Xe`, `Intel UHD`, `AMD Radeon`, `NVIDIA Quadro T1000/T2000`, `RTX A2000/3050/3060/4060`, etc. |

> [!TIP]
> **Consistencia de nomenclatura:** Usa siempre los botones rápidos y las opciones sugeridas en CPU y GPU antes de escribir texto libre. Si escribes `i5 11va` distinto a `I5 11VA`, podrías generar variantes separadas que obliguen a asignar precios dobles.

### Paso 4: Registrar Batería y Checklist Rápido de Detalles Físicos

1. **`Salud %`**: ingresa un número entre `0` y `100` (ej. `86` para 86% de capacidad respecto a diseño, obtenido mediante `powercfg /batteryreport` o diagnóstico BIOS/macOS).
2. **`Ciclos Batería`**: ingresa el número de ciclos de carga (mínimo `0`; especialmente relevante en MacBooks y laptops empresariales).
3. **`Checklist Rápido de Detalles Físicos (Degrada CAT automáticamente)`**: haz clic en cada chip que corresponda a un hallazgo real en el equipo. El sistema **ajusta automáticamente la condición CAT y el Estado Operativo** según la severidad:

| Defecto en el Checklist | Efecto Automático en el Sistema |
| --- | --- |
| `Batería baja / Descarga rápida` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Microrayón en tapa superior` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Rayones pronunciados` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Mancha blanca / Píxeles en pantalla` | **Degrada automáticamente a `CAT C`** y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Pantalla táctil no responde` | **Degrada automáticamente a `CAT C`** y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Teclado con teclas duras` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Bisagra floja o con juego` | **Degrada automáticamente a `CAT C`** y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Sonido / Parlantes con distorsión` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |
| `Puerto USB inhabilitado` | Si estaba en `CAT A`, degrada a `CAT B` y cambia estado a `DISPONIBLE_CON_DETALLE`. |

### Paso 5: Confirmar Condición Cosmética (CAT), Estado Operativo y Observaciones

1. **`Condición Cosmética / Grado Comercial (CAT)`**: verifica o ajusta manualmente el botón final según la tabla oficial de la Sección 6.1 (`CAT A`, `CAT B`, `CAT C+`, `CAT C`, `CAT D`).
2. **`Estado Operativo (Ciclo de Vida)`**: selecciona el estado exacto del equipo según la tabla de la Sección 6.2 (por defecto `DISPONIBLE` o `DISPONIBLE_CON_DETALLE` si marcaste defectos).
3. **`Observaciones Técnicas / Accesorios Faltantes`**: campo de texto libre opcional. Anota cualquier detalle adicional que no esté en los 9 chips (ej. *“Sin cargador original”*, *“Falta goma antideslizante inferior derecha”*, *“Teclado en inglés retroiluminado”*, *“Requiere flex de pantalla”*).

### Paso 6: Guardar y Pasar al Siguiente Equipo

1. Presiona el botón **`GUARDAR EQUIPO Y CONTINUAR (Enter)`**.
   - El botón permanecerá deshabilitado si falta el `Serial` o si es un serial no encontrado y no marcaste la casilla de confirmación.
2. El sistema guarda el testeo al instante, incrementa tus KPIs del día, limpia los campos específicos de la unidad, **mantiene seleccionado el mismo `Modelo Master`** (ideal cuando testeas 20 equipos seguidos del mismo lote) y devuelve el cursor automáticamente al campo de escaneo de serial.

---

# 5. Módulos de Consulta (Solo Lectura)

## 5.1 Catálogo Master — Fichas Técnicas (`Catálogo → Fichas Técnicas`)

Úsalo únicamente cuando necesites verificar qué especificaciones de chasis (tamaño de pantalla, resolución, si es táctil, tipo de panel, teclado, fotos de referencia) corresponden a un modelo:

- Usa el campo **`Buscar modelo...`** o los filtros **`Filtrar Marca`** y **`Filtrar Tipo`**.
- Haz clic en la **miniatura de la foto** (columna `Foto`) para ver las fotos oficiales del chasis y confirmar visualmente el modelo físico.
- **No presiones** `Agregar Ficha Técnica`, `Importar Excel`, `Editar` ni `Eliminar`: esos cambios corresponden al Jefe de Inventario y serán rechazados por tus permisos.

## 5.2 Almacenes (`Inventarios → Almacenes`)

Te permite consultar la lista de códigos de almacén (`DEP-C`, etc.), ciudad, zona y dirección física para asegurarte de seleccionar el **`Almacén Destino`** correcto en la Mesa de Testeo.

---

# 6. Tablas Oficiales de Referencia

## 6.1 Criterios de Categoría Cosmética (CAT)

| Categoría | Etiqueta en Pantalla | Criterio Técnico y Estético |
| --- | --- | --- |
| **`CAT A`** | `Excelente` | Chasis, pantalla y teclado impecables. Sin detalles visibles. 100% operativo. |
| **`CAT B`** | `Muy Bueno` | Micro-detalles mínimos de uso normal (ej. microrayón leve en tapa). 100% funcional. |
| **`CAT C+`** | `Bueno con Detalle Leve` | Estética buena con algún detalle cosmético puntual o desgaste moderado. 100% operativo. |
| **`CAT C`** | `Detalles` | Rayones pronunciados, mancha blanca/píxeles en pantalla, táctil inoperativo o bisagra con juego. |
| **`CAT D`** | `Outlet / Falla` | Detalles estéticos fuertes, falla funcional menor o batería degradada severamente. |

## 6.2 Estados Operativos Disponibles en Mesa de Testeo

| Estado en Sistema | Etiqueta y Color | Cuándo Seleccionarlo |
| --- | --- | --- |
| `DISPONIBLE` | **Listo / Disponible (Blanco)** | Equipo 100% probado, sin defectos bloqueantes. Queda habilitado para venta y traspaso. |
| `DISPONIBLE_CON_DETALLE` | **Con Detalle Estético (Amarillo)** | Equipo operativo para venta pero con observaciones estéticas/funcionales documentadas en el checklist. |
| `EN_ESPERA_REPUESTO` | **Espera Repuesto (Verde)** | Equipo incompleto o con falla reparable que espera pieza (ej. RAM, disco, teclado, pantalla, batería). |
| `EN_TESTEO` | **En Testeo Batería (Naranja)** | Equipo que sigue en banco de pruebas (ej. prueba prolongada de descarga de batería o estrés). No sale a venta. |
| `PARA_REPUESTO` | **Para Repuesto / Donante (Rosado)** | Equipo no rentable de reparar; se destina a donar piezas en taller. |
| `SIN_SOLUCION` | **Baja Técnica / Sin Solución (Rojo)** | Placa dañada o equipo irrecuperable para baja definitiva. |

---

# 7. Checklist Diario del Auxiliar de Testeo

- [ ] Iniciar sesión con tu cuenta personal en `https://erp.displayimportador.com`.
- [ ] Entrar a `Inventarios → Testing` y verificar el `Almacén Destino` activo.
- [ ] Priorizar los equipos de la cola derecha **`En Testeo`** antes de escanear equipos sueltos.
- [ ] Verificar físicamente serial en etiqueta + BIOS, CPU, RAM, almacenamiento, GPU y salud/ciclos de batería.
- [ ] Utilizar los **chips de variantes existentes** (1 clic) siempre que el hardware coincida.
- [ ] Marcar todos los hallazgos reales en el **Checklist Rápido de Detalles Físicos** y documentar accesorios faltantes en observaciones.
- [ ] Al finalizar la jornada, revisar tus 4 tarjetas KPI del día y la pestaña **`Testeados`** para confirmar que ningún equipo quedó sin registrar.
- [ ] Cerrar sesión si compartes computadora o tablet de laboratorio.

---

# 8. Solución de Problemas y Preguntas Frecuentes (FAQ)

| Problema / Situación | Causa Probable | Cómo Resolverlo |
| --- | --- | --- |
| El botón **`GUARDAR EQUIPO Y CONTINUAR (Enter)`** está deshabilitado | Falta escribir el serial, o el serial no existe en BD y no marcaste la casilla de confirmación. | Verifica el serial escaneado; si es nuevo fuera de lote y está autorizado, marca **`Confirmar que es un serial nuevo fuera de lote`**. |
| El modelo físico no aparece en **`Modelo Master (Ficha Técnica)`** | La ficha técnica aún no fue creada en el Catálogo Master. | **No uses otro modelo parecido.** Aparta el equipo y solicita al Jefe de Inventario que cree la Ficha Técnica primero. |
| Guardé un equipo con CAT o hardware equivocado | Error de digitación al guardar. | Vuelve a escanear el mismo serial en la Mesa de Testeo, corrige los campos y presiona **`GUARDAR EQUIPO Y CONTINUAR`** nuevamente (el sistema registrará el cambio en el historial de auditoría). |
| El serial del lote tiene una letra o número mal escrito | Error en el manifiesto de importación original. | No crees un serial duplicado. Informa ambos seriales (el del sistema y el físico) al Jefe de Inventario para solicitar una *Corrección de Serial* a Gerencia. |
| Aparece error **403** al hacer clic en un botón | Intentaste ejecutar una acción fuera de los 5 permisos de tu rol (ej. editar una ficha técnica). | Regresa a **`Inventarios → Testing`**. Si necesitas un cambio en catálogo o almacenes, coordina con el Jefe de Inventario. |
| Aparece error **429** al iniciar sesión | Más de 10 intentos fallidos en 1 minuto. | Espera 60 segundos y verifica mayúsculas/minúsculas de tu contraseña antes de intentar de nuevo. |
