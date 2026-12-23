---
code: MAN-ERP-03
role: Jefe de Inventario
subtitle: Guía operativa completa paso a paso para la gestión integral del Catálogo Master (Marcas, Tipos CMS, Fichas con IA, Tarifario BOB/PEN), Ingresos de Lotes, Stock Serializado (Importador Excel General), Traspasos, Salidas y Solicitudes de Corrección a Gerencia.
version: v3.0
date: 22 de diciembre de 2026
audience: Jefes y responsables de inventario, almacén central y control de stock en Display Importadora.
scope: Administración operativa del Catálogo Master (crear y editar sin eliminar), recepción y carga de lotes, supervisión de testing, stock por serial e importación masiva, traspasos y guías de despacho, salidas físicas, POS, consultas de garantías/sucursales y envío de solicitudes de corrección a Gerencia General.
permissions_count: 27 permisos asignados
url: https://erp.displayimportador.com
currencies: Bolivia (Bs. — BOB) y Display Perú (S/ — PEN)
---

# 1. Propósito del Rol y Alcance Operativo

El **Jefe de Inventario** es el responsable operativo de toda la cadena de suministro e inventario físico de Display Importadora: mantiene limpio y estandarizado el **Catálogo Master** (marcas, tipos de producto, fichas técnicas, fotos y tarifario multi-moneda), ingresa los lotes y manifiestos de importación, supervisa el flujo de testeo, administra el stock serializado en almacenes, despacha y controla los traspasos hacia sucursales, registra salidas físicas y escala a **Gerencia General** cualquier corrección definitiva de auditoría.

> [!IMPORTANT]
> **Segregación de Funciones (Controles Fase I):** Para proteger la integridad contable y de auditoría, el **Jefe de Inventario** cuenta con **27 permisos operativos**, pero **NO puede eliminar registros maestros**, **NO puede aprobar sus propias solicitudes de corrección**, **NO puede anular ventas del POS**, **NO visualiza costos de importación (`ver_costos`)** y **NO administra usuarios ni roles**.

## 1.1 Mapa Exacto de tu Menú Lateral

| Sección | Opción del Menú | Permisos Asignados | Nivel de Acceso Real |
| --- | --- | --- | --- |
| *(Principal)* | `Escritorio` | `escritorio`, `reportes` | Panel ejecutivo completo y reportes operativos. |
| **Ventas** | `Punto de Venta (POS)` | `listar_ventas`, `registrar_ventas` | Vender y consultar historial *(sin permiso de anulación)*. |
| **Catálogo** | `Marcas` | `listar_marca`, `registrar_marca`, `editar_marca` | Crear y editar marcas *(sin eliminar)*. |
| **Catálogo** | `Tipos de Producto` | `listar_categoria`, `registrar_categoria`, `editar_categoria` | Crear y editar categorías y esquemas CMS *(sin eliminar)*. |
| **Catálogo** | `Fichas Técnicas` | `listar_ficha_tecnica`, `registrar_ficha_tecnica`, `editar_ficha_tecnica` | Crear, editar, IA (n8n), galería, tarifario BOB/PEN e importador Excel *(sin eliminar)*. |
| **Inventarios** | `Almacenes` | `listar_almacen` | Solo consulta de almacenes y depósitos. |
| **Inventarios** | `Stock por Serial` | `listar_inventario` + `registrar_lotes` | Consulta total, exportación Excel, carga de Excel General, ficha de unidad, fotos y solicitar corrección de serial. |
| **Inventarios** | `Ingresos` | `listar_lotes`, `registrar_lotes`, `editar_lotes` | Crear lotes, importar manifiestos Excel, pistolear seriales, editar y finalizar lotes. |
| **Inventarios** | `Testing` | `listar_testing` | Supervisión de cola `En Testeo` y equipos testeados *(sin registrar testeo directo)*. |
| **Inventarios** | `Traspasos` | `listar_traspasos`, `registrar_traspasos`, `recibir_traspasos` | Crear, despachar, gestionar guía/courier, recibir y cancelar traspasos. |
| **Inventarios** | `Salidas Físicas` | `listar_salidas`, `registrar_salidas` | Registrar y consultar salidas por ventas, garantías, donantes, bajas o uso interno. |
| **Inventarios** | `Correcciones` | `solicitar_correcciones` | Enviar solicitudes formales a Gerencia General y consultar su resolución. |
| **Config** | `Garantías` | `listar_garantias` | Consultar matriz de garantías y usar el Simulador en Vivo *(sin crear/editar reglas)*. |
| **Config** | `Sucursales` | `listar_sucursal` | Solo consulta de tiendas comerciales. |

---

# 2. Acceso al Sistema y Escritorio

1. Accede a **`https://erp.displayimportador.com`** con tu **`Correo Electrónico`** y **`Contraseña`**, luego haz clic en **`Acceder`** *(máximo 10 intentos por minuto; cuentas inactivas bloqueadas)*.
2. En el **`Escritorio`** (`Panel Ejecutivo • Operaciones TI e Inventario`):
   - Revisa los 4 KPIs globales: **`Total Unidades Físicas`**, **`Disponibles para Venta`**, **`En Testeo / Taller`** y **`En Tránsito`**.
   - Usa **`Actualizar Métricas`** para refrescar los datos en tiempo real.
   - Verifica el balance por ubicación en **`Stock Físico por Almacén / Sucursal`** y la calidad del inventario disponible en **`Condición Estética en Stock Disponible`** (`CAT A`, `B`, `C+`, `C`, `D`).

---

# 3. Gestión del Catálogo Master

## 3.1 Marcas (`Catálogo → Marcas`)

Mantén estandarizados los fabricantes antes de crear fichas técnicas:

1. Usa **`Buscar Marca...`** para verificar que la marca no exista previamente.
2. Haz clic en **`Agregar Marca`** (`Agregar Nueva Marca`):
   - **`Nombre de la Marca *`** *(obligatorio, se convierte automáticamente a MAYÚSCULAS)*.
   - **`Slug (Autocompletado)`**: se genera automáticamente del nombre.
   - **`Logo de la Marca`**: imagen opcional (JPG, PNG, WebP o GIF, vista previa inmediata).
   - **`Marca Activa`**: interruptor activado por defecto.
   - Presiona **`Guardar Marca`**.
3. Para modificar una marca existente, pulsa el ícono de lápiz (**`Actualizar Marca`**) y guarda con **`Actualizar Marca`**. *(El botón eliminar está bloqueado para tu rol).*

## 3.2 Tipos de Producto y Campos Dinámicos CMS (`Catálogo → Tipos de Producto`)

Define las categorías (ej. `LAPTOPS`, `MONITORES`, `ALL IN ONE`, `PC ESCRITORIO`, `ACCESORIOS`) y qué campos técnicos tendrá cada una:

1. Haz clic en **`Nuevo Tipo de Producto`** (o el lápiz para editar uno existente):
   - **`Código *`** *(obligatorio, mayúsculas, ej. `LAPTOPS`)*.
   - **`Nombre de Categoría *`** *(obligatorio, ej. `Laptops / Portátiles`)*.
   - **`Slug (Opcional)`**, **`Descripción / Alcance`** e **`Imagen / Icono de Categoría`**.
   - **`¿Maneja Variantes de Hardware en Recepción / Testing?`**: actívalo para equipos con CPU/RAM/Disco (Laptops, PCs, AIO) y desactívalo para productos fijos (Monitores, Accesorios).
2. Configura las **2 pestañas de Plantilla CMS**:
   - **Pestaña 1 — `Plantilla Chasis / Ficha Técnica (Nivel 1)`**: atributos fijos del modelo (pantalla, resolución, táctil, tipo de panel, teclado, peso, etc.).
   - **Pestaña 2 — `Ejes de Variantes Técnicas (Nivel 2)`** *(habilitada solo si activaste variantes)*: atributos que varían unidad por unidad.
   - En cada campo agregado con **`Agregar campo`** defines: `Nombre del campo *`, `Clave interna`, `Tipo` (`Select`, `Combobox`, `Selección múltiple`, `Texto libre`, `Número decimal`, `Número entero`, `Sí / No`), `Req.`, `Grupo`, `Unidad` y `Opciones` (escribe y presiona `Enter`). Puedes reordenarlos con las flechas arriba/abajo.
3. Activa **`Categoría Activa en el Catálogo`** y guarda con **`Guardar Categoria`** / **`Actualizar Categoria`**.

## 3.3 Fichas Técnicas — Catálogo Master (`Catálogo → Fichas Técnicas`)

Es la tabla maestra de modelos (Nivel 1). Usa **`Buscar modelo...`**, **`Filtrar Marca`** y **`Filtrar Tipo`** antes de crear una ficha nueva para evitar duplicados.

### A. Crear o Editar una Ficha Técnica (con Enriquecimiento IA)

1. Presiona **`Agregar Ficha Técnica`** (o el ícono de edición **`Editar Ficha`** en la fila):
   - **`Marca *`** y **`Tipo de Producto (Categoría) *`** *(obligatorios)*.
   - **`Modelo Master (Único) *`** *(se convierte a MAYÚSCULAS)*.
   - **Enriquecimiento con IA (n8n):** haz clic en el botón **`Generar con IA`** junto al nombre del modelo:
     - El sistema consulta automáticamente el webhook de IA configurado.
     - Si el modelo **no existe o es demasiado genérico**, verás una alerta amarilla con el botón **`Verificar en Google`** y **no sobrescribirá tus datos**.
     - Al **crear una ficha nueva**, autocompleta `Modelo`, `Gama Comercial`, `Descripción Comercial Enriquecida`, `SKU Base` y las especificaciones dinámicas, además de mostrar enlaces útiles (`Buscar Ficha en Google`, `Buscar Fotos HD`, `Web Fabricante`).
     - Al **editar una ficha existente**, la IA muestra un banner comparativo (**`Atributos detectados por IA`**) para que revises y decidas si presionar **`Copiar / Aplicar a los campos`** sin perder datos ya validados.
   - **`SKU Base`** y **`Slug (Identificador único)`**: al crear se autogeneran (`{MARCA4}-{MODELO}`); al **editar**, ambos campos son editables y cuentan con el botón de recarga (`Regenerar SKU Base y Slug desde Marca y Modelo actual`).
   - **`Gama Comercial`**: `Entrada / Económica`, `Media / Corporativa` (defecto), `Alta / Workstation` o `Gamer`.
   - **`Ficha Técnica Dinámica`**: completa los atributos específicos de la categoría elegida.
   - **Imágenes del Chasis**: **`Foto Oficial de Portada (Frontal)`** (máx. 10MB) y hasta **4 fotos adicionales** en galería.
   - **`Descripción Comercial Enriquecida`**, **`Garantía Excepcional (Opcional)`** (`0–120 meses`; dejar vacío para heredar las reglas generales de garantía) y switch **`Modelo Activo en Catálogo`**.
2. Presiona **`Guardar Ficha Técnica`** o **`Guardar Cambios`**.

### B. Gestión Rápida de Galería de Fotos

Haz clic en el ícono de imagen (**`Galería de Fotos`**) o directamente en la miniatura de la columna `Foto`:
- En **`Foto Oficial de Portada`** puedes subir/reemplazar o pulsar **`Quitar portada`**.
- En **`Fotos de Chasis / Ángulos`** (`Total: X/4`) puedes añadir fotos adicionales o marcar fotos existentes **`Para borrar`** (con opción `Restaurar` antes de guardar).
- Confirma con **`Guardar Cambios`**.

### C. Tarifario de Precios Multi-Moneda (`Bolivia Bs.` / `Perú S/`)

Haz clic en el botón **`Tarifario (N)`** o en el ícono de etiqueta (**`Tarifario de Precios (Bs)`**) de cualquier modelo:

1. En la ventana **`Tarifario de Precios: {modelo}`**, elige la moneda arriba: **`Bolivia (Bs.)`** (`BOB`) o **`Perú (S/)`** (`PEN`). Cada pestaña muestra cuántas unidades en stock existen para ese país.
2. En la matriz verás cada **`Configuración de Hardware`** (variante creada automáticamente desde Testing o Carga Inicial) cruzada con las columnas **`CAT A`**, **`CAT B`**, **`CAT C`** y **`CAT D`**.
   - Si existe stock sin precio en una celda, aparecerá un ícono ámbar de alerta **`N ud(s) sin precio`**.
3. Digita el precio de venta oficial en cada celda correspondiente y haz clic en **`Guardar Precios`**.
   - **Efecto inmediato:** los precios se aplican al instante en el **POS** y en **Stock por Serial** para todas las unidades activas de esa variante y grado en las sucursales de ese país.

### D. Importación Masiva de Fichas desde Excel (2 Pasos + Auditoría)

1. Presiona **`Importar Excel`** en la barra superior.
2. **Paso 1:** selecciona el archivo `.xlsx`, `.xls` o `.csv` (máx. 50MB; soporta hojas multi-sucursal `I.G.`, `LP T1`, `LP T2`, `CBBA`, `SCZ`):
   - Puedes pulsar **`Descargar Excel Observado`** para bajar una copia anotada (`_OBSERVADO_`) con alertas antes de importar.
   - Pulsa **`Analizar y Abrir Staging`**.
3. **Paso 2 (`Mesa de Homologación de Modelos`):**
   - Revisa los 5 KPIs (`Pestañas`, `Unidades Físicas`, `Modelos Únicos`, `Variaciones Agrupadas ⚡`, `Ya en Catálogo`).
   - Filtra por `Todos`, `⚡ Agrupados`, `Nuevos`, `Observados` o `Existentes`.
   - En cada fila puedes corregir el **`MODELO CANÓNICO (EDITABLE)`**, asignar **`MARCA`** y **`TIPO / CATEGORÍA`**, y elegir la acción **`Crear`** u **`Omitir`**.
   - El sistema bloquea la confirmación si existe algún duplicado `Marca + Modelo` entre las filas marcadas como `Crear` o si falta completar Marca/Categoría.
4. Haz clic en **`Confirmar e Importar N Fichas`**.

---

# 4. Ingresos de Mercadería y Lotes (`Inventarios → Ingresos`)

Todo equipo que ingresa por importación o compra debe entrar por un lote para garantizar trazabilidad desde el día 1.

## 4.1 Importar Manifiesto Excel (Formato Alison o Español — 2 Pasos)

1. En **`Inventarios → Ingresos`**, haz clic en **`Importar Excel`**.
2. **Paso 1:**
   - **`Código de Lote *`**: autogenerado (`LOT-YYYY-XXXX`), con botón mágico para regenerar.
   - **`Almacén de Recepción Física *`**: por defecto `DEP-C`.
   - **`Seleccionar archivo Excel (.xlsx, .xls, .csv) *`**.
   - **`Observaciones de Recepción (Opcional)`**.
   - Presiona **`Analizar Excel y Calcular Cantidad`**.
3. **Paso 2:**
   - Verifica los 4 KPIs (`Cantidad Calculada`, `Seriales Nuevos`, `Modelos Detectados`, `Duplicados / Sin Serial`) y la **`Referencia / Nombre del Manifiesto`**.
   - Asocia cada modelo detectado con su **`FICHA TÉCNICA DEL CATÁLOGO *`** usando el buscador desplegable y define **`Importar`** u **`Omitir`**.
4. Presiona **`Crear Lote e Importar N Equipos`**. Todas las unidades ingresan automáticamente en estado **`EN_TESTEO`**, apareciendo de inmediato en la cola del laboratorio.

## 4.2 Crear Lote Manual y Cargar Seriales Pistoleados

1. Haz clic en **`Nuevo Lote Manual`**: completa `Código de Lote *`, `Almacén de Recepción Física *`, `Referencia / Nombre de Manifiesto`, `Estado del Lote` (`RECIBIDO`, `EN_TESTEO`, `BORRADOR`) y `Observaciones`. Guarda.
2. En la tabla de lotes, haz clic en **`Cargar Seriales al Lote`** (disponible mientras el lote no esté `FINALIZADO`):
   - Selecciona el **`Modelo / Ficha Técnica *`**.
   - En **`Seriales Pistoleados / Pegados:`**, escanea con la lectora o pega la lista (separados por salto de línea, coma o punto y coma; el sistema elimina duplicados y convierte a mayúsculas mostrando el conteo en vivo).
   - Confirma: las unidades entran en **`EN_TESTEO`**.
3. Usa **`Ver Detalle y Seriales`** para revisar el progreso (`Total Equipos`, `Pendientes de Testeo`), buscar un serial puntual o pulsar **`Finalizar Lote`** cuando todos los equipos hayan sido recepcionados.
4. Usa **`Editar / Cambiar Estado`** para actualizar referencia, estado u observaciones *(el almacén no puede cambiarse si el lote ya contiene unidades)*.

---

# 5. Stock por Serial e Importador de Inventario Inicial (`Inventarios → Stock por Serial`)

## 5.1 Consulta Avanzada, Exportación y Ficha de Unidad

- **Escaneo rápido:** pistolea un serial en **`Escanear Código de Barras / Serial`** y presiona `Enter` para abrir directamente la **Ficha de Unidad**.
- **Filtros combinables:** `Almacén / Sucursal`, `Categoría`, `Marca`, `Condición CAT` (`A`, `B`, `C+`, `C`, `D`), `Modelo / Ficha Técnica`, `Estado Operativo` (los 10 estados del sistema) y **`Limpiar Filtros`**.
- **Exportación:** pulsa **`Exportar Excel`** para descargar el inventario filtrado en formato `.xlsx`.
- **Ficha de Unidad (`Ver Ficha y Diagnóstico de Unidad`):**
  - Revisa las 4 pestañas (`Hardware & Specs`, `Batería & Testeo`, `Garantía & Precios`, `Trazabilidad`).
  - En **`Trazabilidad`**, puedes subir evidencia visual con **`Adjuntar Foto`** (`Fotografías de Respaldo`) y consultar el historial completo de movimientos y reclasificaciones de CAT.
  - En el encabezado, si detectas un serial erróneo, presiona **`Solicitar Corrección`** para enviar una solicitud formal (`CORRECCION_SERIAL`) directo a **Gerencia General**.
  - Usa **`Imprimir Ticket / Sticker`** para rotular el equipo físicamente.

## 5.2 Carga de Inventario Inicial (Excel General — Mesa de Staging 4 Pestañas)

Para cargas masivas de inventario inicial desde el archivo **`02 EXCEL GENERAL`**:

1. Haz clic en **`Cargar Inventario Inicial (Excel General)`**.
2. **Paso 1:** selecciona el archivo `.xlsx`/`.xls`. Puedes descargar primero **`Descargar Auditoría Excel`** o continuar con **`Analizar Excel General`**.
3. **Paso 2 (`Mesa de Staging • Carga Inicial de Stock`):**
   - Revisa los 6 KPIs (`Filas Leídas`, `Seriales Nuevos`, `Modelos`, `Sin Ficha`, `Alias (/G, /T)`, `Dup. / Sin S/N`).
   - Configura los 2 interruptores clave:
     - **`Autogenerar código interno (INT-...) para filas sin serial`** (activado por defecto).
     - **`Sincronizar precios del Excel en la matriz de Tarifario (Variante × CAT)`** (activado por defecto).
   - Revisa las **4 pestañas de depuración**:
     1. **`Modelos y Fichas`**: asigna la `FICHA TÉCNICA DEL ERP *` a cada grupo o usa **`Omitir sin ficha`**.
     2. **`Variantes por Modelo`**: edita en línea `CPU`, `RAM (GB)`, `CAPACIDAD`, `TIPO DISCO` y `GPU` para unificar duplicados y revisa precios por CAT (`Bs.`/`S/`).
     3. **`Sucursales y Estados`**: mapea cada pestaña del Excel con su sucursal ERP y verifica los colores de estado detectados.
     4. **`Alertas / Seriales`**: revisa advertencias de duplicados o filas sin serial.
4. Presiona **`Confirmar y Cargar N Equipos`** *(se habilita cuando ningún grupo en `IMPORT` queda sin ficha asociada)*.

---

# 6. Traspasos entre Almacenes y Tiendas (`Inventarios → Traspasos`)

## 6.1 Crear y Despachar un Nuevo Traspaso

1. Haz clic en **`Nuevo Traspaso`**:
   - **`Código de Traspaso *`**: autogenerado (`TRASP-YYYY-XXXX`).
   - **`Almacén Origen *`** (defecto `DEP-C`) y **`Sucursal Destino *`** (debe ser distinta al origen).
   - Escanea cada equipo en **`Pistolee el serial con la lectora y presione Enter para añadir...`** + **`Añadir`** (o selecciónalos en **`Equipos Seleccionados para el Traspaso *`**). El sistema permite traspasar unidades en estado **`DISPONIBLE`**, **`DISPONIBLE_CON_DETALLE`** y **`EN_TESTEO`**.
   - Interruptor **`Despachar inmediatamente en tránsito`**: activado por defecto (cambia las unidades a `EN_TRANSITO` al crear); si lo desactivas, queda en `BORRADOR`.
   - **`Observaciones del Despacho`** (opcional).
2. Presiona **`Crear y Despachar Traspaso`**.

## 6.2 Gestionar Guía de Despacho, Recepción y Cancelación

Al abrir un traspaso (**`Ver Detalle y Gestionar`**):

- **Tarjeta `Datos de Transporte y Guía de Despacho`**: completa **`Transportista / Flota / Courier`**, **`N° de Guía`**, **`Bultos`** y **`Seguimiento / Incidencias de envío`**. Presiona **`Guardar Guía`** y luego **`Imprimir Guía`** para entregar el documento físico con líneas de firma al transportista.
- **Botones de flujo según estado:**
  - **`Despachar en Tránsito`**: si el traspaso está en `BORRADOR`.
  - **`Confirmar Recepción en Destino`**: si está `EN_TRANSITO` (ingresa las unidades al almacén/tienda destino).
  - **`Cancelar Traspaso`**: disponible en `BORRADOR` o `EN_TRANSITO`; devuelve automáticamente todas las unidades al almacén de origen.

---

# 7. Salidas Físicas y Bandeja de Correcciones

## 7.1 Salidas Físicas (`Inventarios → Salidas Físicas`)

Haz clic en **`Nueva Salida`**, selecciona sucursal y **`Tipo de Salida *`**:
- `VENTA` y `CAMBIO_GARANTIA`: solo admiten equipos `DISPONIBLE` / `DISPONIBLE_CON_DETALLE` aprobados y solicitan datos del cliente (`Nombre *`, `CI / NIT`, `Teléfono`).
- `BAJA_TECNICA` (Rojo), `USO_DONANTE` (Rosado) y `USO_INTERNO` (TI): admiten cualquier estado no terminal (excluye `EN_TRANSITO`, `VENDIDO`, `SIN_SOLUCION`, `USO_INTERNO`, `USADO_POR_GARANTIA`).
- Pistolea los seriales, escribe **`Observaciones y Motivo de Salida`** y pulsa **`Confirmar Salida`**.

## 7.2 Solicitar Correcciones Definitivas a Gerencia (`Inventarios → Correcciones`)

Cuando necesites una corrección irreversible de auditoría, envíala formalmente a **Gerencia General**:

1. Entra a **`Inventarios → Correcciones`** y haz clic en **`Nueva Solicitud`** *(o desde la Ficha de Unidad usando `Solicitar Corrección`)*.
2. Completa el modal **`Nueva Solicitud de Corrección a Gerencia`**:
   - **`Tipo de Corrección`**: elige entre `CORRECCION_SERIAL`, `ANULACION_VENTA`, `ANULACION_SALIDA`, `AJUSTE_INVENTARIO` o `EXCEPCION_GARANTIA`.
   - **`Valor / Referencia Actual (opcional)`**: ej. el serial incorrecto o código de venta.
   - **`Valor Propuesto (opcional)`**: ej. el serial real físico/BIOS.
   - **`Motivo detallado *`** *(mínimo 5 caracteres)*: explica claramente la evidencia y el motivo.
3. Pulsa **`Enviar a Gerencia`**.
4. Da seguimiento en los 3 KPIs clicables (**`Pendientes`**, **`Aprobadas`**, **`Rechazadas`**) para leer las notas de resolución de Gerencia.

---

# 8. Supervisión de Testing, POS y Consultas

- **`Inventarios → Testing`**: revisa en vivo la cola **`En Testeo`** y los **`Testeados`** del día para medir el avance de tus auxiliares y detectar cuellos de botella.
- **`Ventas → Punto de Venta (POS)`**: puedes operar ventas y consultar el **`Historial`** de todas las tiendas *(sin botón de anulación)*.
- **`Config → Garantías`, `Sucursales` y `Inventarios → Almacenes`**: acceso en solo lectura, incluyendo el **`Simulador de Garantía`** para resolver dudas de cobertura.

---

# 9. Checklist Diario del Jefe de Inventario

- [ ] Revisar **`Escritorio`** y la cola **`En Testeo`** para balancear carga de trabajo en laboratorio.
- [ ] Ingresar los manifiestos/lotes del día en **`Ingresos`** verificando que cada modelo tenga su Ficha Técnica creada previamente.
- [ ] Revisar en **`Fichas Técnicas → Tarifario`** que no existan celdas con alerta ámbar **`ud(s) sin precio`** en `Bolivia (Bs.)` ni en `Perú (S/)`.
- [ ] Despachar los **`Traspasos`** solicitados por sucursales registrando transportista, guía y bultos, y verificar que no queden envíos atascados en `EN_TRANSITO`.
- [ ] Revisar el estado de tus solicitudes en **`Correcciones`** y atender cualquier observación de Gerencia General.
- [ ] Exportar respaldo periódico de **`Stock por Serial`** si se requiere para auditoría física semanal.

---

# 10. Solución de Problemas y Preguntas Frecuentes (FAQ)

| Situación | Causa | Solución |
| --- | --- | --- |
| No puedo finalizar la importación de Fichas Excel | Alguna fila en `Crear` está duplicada (`Marca + Modelo`) o sin Marca/Categoría. | Revisa las alertas en rojo en la Mesa de Homologación, cambia el duplicado a `Omitir` o corrige el nombre canónico. |
| Al editar un lote no me deja cambiar el `Almacén de Recepción` | El lote ya tiene unidades/seriales cargados. | Crea un **Traspaso** para mover esas unidades al almacén correcto. |
| Error **403** al intentar eliminar una ficha/marca o aprobar una corrección | Tu rol no tiene permisos de eliminación ni de aprobación de Gerencia. | Para eliminar maestros o aprobar correcciones, coordina con **Gerencia General** o **Super-Admin**. |
| Un equipo no aparece disponible al crear una Salida por `VENTA` o `CAMBIO_GARANTIA` | El equipo no está en `DISPONIBLE` / `DISPONIBLE_CON_DETALLE` o está en otra sucursal. | Consulta su estado y ubicación exacta en **`Stock por Serial`**. |
