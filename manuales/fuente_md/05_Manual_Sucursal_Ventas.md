---
code: MAN-ERP-05
role: Sucursal / Ventas
subtitle: Guía operativa completa paso a paso para tiendas comerciales: Punto de Venta (POS) en computadora y celular, cobro multi-moneda (Bs. / S/), comprobantes por WhatsApp, recepción de traspasos, salidas físicas y consulta de stock/garantías.
version: v3.0
date: 22 de diciembre de 2026
audience: Asesores comerciales, vendedores y encargados de tiendas en Bolivia (La Paz, Cochabamba, Santa Cruz) y Display Perú.
scope: Punto de Venta (POS) y ventas, recepción de traspasos, salidas físicas, consulta de stock por serial, simulador de garantías y consulta de fichas técnicas, sucursales y almacenes.
permissions_count: 12 permisos asignados
url: https://erp.displayimportador.com
currencies: Bolivia (Bs. — BOB) y Display Perú (S/ — PEN)
---

# 1. Propósito del Rol y Alcance Operativo

El rol **Sucursal / Ventas** gestiona la operación comercial diaria en tienda física: consulta el stock serializado disponible en su sucursal, recibe formalmente los equipos enviados desde almacén central mediante traspasos, concreta ventas rápidas desde el **Punto de Venta (POS)** (optimizado tanto para PC como para celular), emite comprobantes al cliente por WhatsApp o impresión y registra salidas físicas por garantías u otros descargos autorizados.

> [!IMPORTANT]
> **Control de Anulaciones y Precios Base:** Por política de control interno de Display Importadora, el rol **Sucursal / Ventas** **no puede anular ventas ya completadas** ni modificar el tarifario maestro ni ver costos de importación. Si una venta requiere anulación, debe solicitarse a **Gerencia General** o **Super-Admin**.

## 1.1 Mapa Exacto de tu Menú Lateral

Al iniciar sesión en `https://erp.displayimportador.com`, verás estas secciones habilitadas por tus **12 permisos**:

| Sección | Opción del Menú | Permisos Asignados | Nivel de Acceso Real |
| --- | --- | --- | --- |
| *(Principal)* | `Escritorio` | `escritorio` | Consulta de métricas globales y stock por sucursal/CAT. |
| **Ventas** | `Punto de Venta (POS)` | `listar_ventas`, `registrar_ventas` | Catálogo en vivo, carrito, cobro, comprobante e historial *(sin anulación)*. |
| **Catálogo** | `Fichas Técnicas` | `listar_ficha_tecnica` | Consulta de modelos, fotos y especificaciones *(solo lectura)*. |
| **Inventarios** | `Almacenes` | `listar_almacen` | Consulta de depósitos *(solo lectura)*. |
| **Inventarios** | `Stock por Serial` | `listar_inventario` | Búsqueda de unidades por serial, ficha completa e impresión de sticker. |
| **Inventarios** | `Traspasos` | `listar_traspasos`, `recibir_traspasos` | Ver traspasos entrantes, revisar guía y **confirmar recepción en destino**. |
| **Inventarios** | `Salidas Físicas` | `listar_salidas`, `registrar_salidas` | Consultar y registrar salidas físicas (ventas directas, cambios por garantía, etc.). |
| **Config** | `Garantías` | `listar_garantias` | Consultar reglas vigentes y usar el **Simulador de Garantía en Vivo**. |
| **Config** | `Sucursales` | `listar_sucursal` | Consultar datos, horarios y teléfonos de tiendas *(solo lectura)*. |

## 1.2 Qué PUEDES y Qué NO PUEDES Hacer

| Acción | ¿Permitido? | Detalle |
| --- | --- | --- |
| Vender equipos en `Punto de Venta (POS)` y enviar comprobante por WhatsApp/Imprimir | **Sí** | Soporta Efectivo, QR, Transferencia, Tarjeta y Mixto, en `Bs.` (Bolivia) o `S/` (Perú). |
| Recibir traspasos en estado `EN_TRANSITO` dirigidos a tu sucursal | **Sí** | Cambia el stock a tu tienda y queda disponible para vender de inmediato. |
| Consultar stock real, garantías exactas y specs de cualquier serial | **Sí** | En `Stock por Serial`, `Fichas Técnicas` y `Simulador de Garantía`. |
| Anular una venta ya confirmada (`COMPLETADO`) | **No** | Exclusivo de **Gerencia General** / **Super-Admin** (`anular_ventas`). |
| Crear traspasos de salida o cancelar traspasos | **No** | Requiere `registrar_traspasos` (Jefe de Inventario / Administración). |
| Editar precios del tarifario maestro, fichas técnicas, marcas o ver costos | **No** | El backend bloqueará cualquier intento con error **403**. |

---

# 2. Acceso al Sistema y Seguridad de Sesión

1. Ingresa a **`https://erp.displayimportador.com`** desde la computadora de tienda o desde tu teléfono celular.
2. Introduce tu **`Correo Electrónico`** y **`Contraseña`** y presiona **`Acceder`**.
3. Recuerda:
   - Hay un límite de **10 intentos fallidos por minuto** (error `429`).
   - Cada venta, recepción de traspaso y salida física queda registrada bajo tu nombre de usuario y hora exacta.

---

# 3. Módulo Principal: Punto de Venta (`Ventas → Punto de Venta (POS)`)

El encabezado muestra **`Punto de Venta (POS)`** *(Venta rápida por serial/IMEI • Optimizado para celular)*.

## 3.1 Selección de Sucursal y Moneda Automática

En la esquina superior derecha encontrarás:

- **`Sucursal / Tienda`**: despliega y selecciona tu tienda (por defecto carga la primera sucursal comercial activa).
- **Chip de Moneda**: cambia automáticamente según el país de la sucursal seleccionada:
  - **`Bolivia (Bs.)`** (`BOB`) para tiendas en Bolivia (`LPZ-1`, `LPZ-2`, `CBBA-1`, `SCZ-1`, etc.).
  - **`Perú (S/)`** (`PEN`) para tiendas de Display Perú.

> [!WARNING]
> Si cambias de **`Sucursal / Tienda`** cuando ya tenías equipos agregados, **el carrito se vaciará automáticamente** para evitar mezclar stock o monedas de distintas sucursales.

## 3.2 Pestaña `Vender` — Paso a Paso de una Venta

En la parte superior verás tus 3 KPIs del día: **`Ventas Hoy`**, **`Equipos Hoy`** y **`Total Hoy`** (en la moneda de la tienda).

### Paso 1: Buscar y Agregar Equipos al Carrito

1. Usa la barra de búsqueda **`Buscar por serial, IMEI, modelo, marca o CPU...`**:
   - **Atajo ultrarrápido con escáner o teclado:** si escaneas el serial/IMEI exacto y presionas **`Enter`** (o si tu búsqueda devuelve exactamente 1 resultado), el sistema **agrega automáticamente el equipo al carrito** y limpia el buscador para el siguiente.
2. También puedes filtrar el catálogo disponible en tienda usando:
   - **Chips de condición:** `Todos`, `CAT A`, `CAT B`, `CAT C`, `CAT D`.
   - **Filtro `Categoría`**: Laptops, Monitores, PCs, etc.
3. En cada tarjeta de equipo disponible verás:
   - Marca, categoría y **Nombre del Modelo**.
   - Chip **`CAT`** (A/B/C+/C/D), número de **`serial`**, meses de **garantía automática** (`{n}m`) y **salud de batería** (`%`).
   - Hardware resumido (`CPU • RAM • Disco • GPU`).
   - Alerta visual si el equipo está en **`DISPONIBLE_CON_DETALLE`** o tiene defectos registrados (revísalos con el cliente antes de cobrar).
   - **Precio vigente del tarifario** (o aviso `Sin precio tarifario` si aún no se asignó precio).
4. Haz clic en **`Agregar`** (el botón cambiará a **`En carrito`**).

### Paso 2: Revisar Carrito, Precio y Datos del Pago

- **En computadora (Desktop):** el panel **`Carrito (N)`** permanece fijo a la derecha.
- **En celular (Mobile):** verás la barra inferior con el total y el botón **`Cobrar`**, que abre la ventana a pantalla completa **`Finalizar Venta (N)`**.

Completa los campos del cobro:

1. **`Precio venta` (por cada equipo):** precarga el precio vigente del tarifario. Puedes ajustarlo manualmente (número mayor o igual a `0`) si cuentas con autorización comercial. Si el equipo figuraba `Sin precio tarifario`, debes ingresar el precio acordado aquí.
2. **`Método de pago`** *(selecciona un chip)*:
   - **`Efectivo`** (`EFECTIVO`)
   - **`QR`** (`QR`)
   - **`Transf.`** (`TRANSFERENCIA`)
   - **`Tarjeta`** (`TARJETA`)
   - **`Mixto`** (`MIXTO`)
3. **`N° Operación / Banco / Ref.`** *(aparece automáticamente cuando el método no es `EFECTIVO`)*: anota el código de transacción bancaria o comprobante QR para conciliación contable.
4. **Datos del Cliente (opcionales, pero altamente recomendados para garantía):**
   - **`Cliente (opcional)` / `Nombre del cliente`** (si se deja vacío, queda como `Cliente Mostrador`).
   - **`CI / NIT`**
   - **`WhatsApp`** (con código de país, ej. `5917XXXXXXX` o `519XXXXXXXX` para enviar el comprobante con 1 clic).
5. **`Descuento`**: monto global en moneda local (opcional; el sistema valida que no supere el subtotal).
6. **`Observaciones (opcional)`**: notas adicionales de la venta (ej. accesorios entregados, detalle de pago mixto).
7. Presiona **`Confirmar Venta`** (o **`Limpiar` / `Vaciar`** si deseas descartar el carrito).

### Paso 3: Emitir y Enviar el Comprobante (`SaleReceiptDialog`)

Al confirmarse la venta, los equipos pasan automáticamente a estado **`VENDIDO`** (descontándose del stock disponible) y se abre el **Comprobante de Venta** con:

- Código oficial de venta, sucursal, fecha/hora, estado **`COMPLETADO`**, datos del cliente y vendedor.
- Detalle de cada equipo: marca, modelo, `S/N`, `CAT`, **`Garantía {n}m`**, hardware y precio.
- Subtotal, Descuento y **TOTAL**.

Usa los botones inferiores del comprobante:

- **`WhatsApp`**: abre `wa.me` con el mensaje del comprobante ya formateado (incluye serial y meses de garantía) listo para enviar al cliente.
- **`Copiar`**: copia el texto formateado al portapapeles para pegarlo en cualquier chat.
- **`Imprimir`**: abre la vista de impresión para ticket o hoja física.

## 3.3 Pestaña `Historial` (Consulta de Ventas Anteriores)

Haz clic en la pestaña **`Historial (N)`** para consultar ventas pasadas y reenviar comprobantes:

- **4 KPIs superiores:** `Ventas Hoy`, `Total Hoy (Bs.)`, `Total Hoy (S/)` y `Ventas del Mes`.
- **Filtros disponibles:** `Buscar código, cliente o serial...`, `Sucursal`, `Pago` (`Efectivo`, `QR`, `Transf.`, `Tarjeta`, `Mixto`) y `Estado` (`COMPLETADO`, `ANULADO`).
- En cualquier venta de la lista, presiona **`Comprobante`** para volver a abrirlo, imprimirlo o reenviarlo por WhatsApp.

> [!WARNING]
> **¿Cómo proceder si te equivocaste en una venta?**
> El botón **`Anular`** dentro del comprobante solo es visible para **Gerencia General** y **Super-Admin**. Si hubo un error de serial, cliente o devolución, anota el **Código de Venta** y el **Motivo** y repórtalo de inmediato a tu Jefe de Inventario o Gerencia General para que ejecuten la anulación (que devuelve el equipo al stock disponible de la tienda).

---

# 4. Recepción de Mercadería: Traspasos (`Inventarios → Traspasos`)

Cuando Almacén Central envía equipos a tu tienda, llegan registrados como un traspaso en estado **`EN_TRANSITO`**. **Hasta que no confirmes la recepción, esos equipos NO aparecerán disponibles en tu POS.**

## Paso a Paso para Recibir un Traspaso

1. Ve a **`Inventarios → Traspasos`**.
2. Filtra por **`Destino`** (tu sucursal) y **`Estado`** = **`EN_TRANSITO`**, o busca por **`Código de Traspaso`** (ej. `TRASP-2026-0014`).
3. Haz clic en el código del traspaso o en el ícono del ojo (**`Ver Detalle y Gestionar`**).
4. Verifica los datos de envío en la tarjeta **`Datos de Transporte y Guía de Despacho`**:
   - **`Transportista / Flota / Courier`**, **`N° de Guía`**, **`Bultos`** y **`Seguimiento / Incidencias de envío`**.
   - Si necesitas una copia física firmada, pulsa **`Imprimir Guía`**.
5. **Validación física obligatoria:** contrasta cada número de serie que llegó físicamente en la caja contra la tabla de unidades del traspaso (`Serial`, `Modelo`, `Hardware`, `CAT`).
6. Si todo llegó completo y correcto, presiona el botón **`Confirmar Recepción en Destino`**.
   - El traspaso cambia a estado **`RECIBIDO`**, registra tu usuario como **`Recibido Por`** y todas las unidades pasan instantáneamente al stock activo de tu tienda (listas para vender en el POS).

> [!CAUTION]
> **¿Qué hacer si falta un equipo o un serial no coincide en el envío?**
> **NO confirmes la recepción todavía.** Anota la incidencia en **`Seguimiento / Incidencias de envío`** (si aplica) o comunica de inmediato al **Jefe de Inventario** el código de traspaso y el serial faltante/sobrante antes de dar conformidad.

---

# 5. Salidas Físicas de Inventario (`Inventarios → Salidas Físicas`)

Mientras el **POS** es el canal principal para ventas rápidas de mostrador, el módulo **`Salidas Físicas`** permite descargar equipos por motivos especiales como **reposiciones por garantía** o bajas autorizadas.

## Paso a Paso para Registrar una Salida Física

1. Ve a **`Inventarios → Salidas Físicas`** y haz clic en **`Nueva Salida`**.
2. Completa el modal **`Registro de Salida Física de Inventario`**:
   - **`Código de Salida *`**: autogenerado (`SAL-YYYY-XXXX`), editable si se requiere.
   - **`Sucursal / Almacén de Salida *`**: selecciona tu tienda.
   - **`Tipo de Salida *`**:
     - `CAMBIO_GARANTIA` (`Reposición por Garantía (Azul)`): exige que el equipo esté `DISPONIBLE` o `DISPONIBLE_CON_DETALLE` y aprobado. Muestra los campos **`Nombre / Razón Social del Cliente *`**, **`CI / NIT`** y **`Teléfono / WhatsApp`**.
     - `VENTA` (`Venta Directa a Cliente`): misma elegibilidad y campos de cliente *(prefiere usar el módulo POS para ventas habituales)*.
     - `BAJA_TECNICA` (`Baja Técnica / Siniestro (Rojo)`), `USO_DONANTE` (`Para Repuesto (Rosado)`) y `USO_INTERNO` (`Asignación Uso Interno / TI`): solo bajo autorización de Jefatura/Gerencia.
3. Escanea o escribe cada serial en **`Pistolee el serial con la lectora y presione Enter...`** y pulsa **`Añadir`**.
4. Agrega el detalle claro en **`Observaciones y Motivo de Salida`** (ej. *“Cambio por garantía del equipo S/N anterior XXXXX aprobado por Gerencia”*).
5. Presiona **`Confirmar Salida`**.

---

# 6. Consulta de Stock por Serial y Garantías

## 6.1 Stock por Serial (`Inventarios → Stock por Serial`)

Úsalo para responder consultas rápidas de clientes (disponibilidad en otras tiendas, detalles estéticos, batería o trazabilidad):

1. Escanea o escribe el serial en **`Escanear Código de Barras / Serial`** y presiona `Enter`: si hay coincidencia exacta por `serial` o `serial_tapa`, se abrirá automáticamente la **Ficha de Unidad**.
2. También puedes filtrar por **`Almacén / Sucursal`**, **`Categoría`**, **`Marca`**, **`Condición CAT`**, **`Modelo / Ficha Técnica`** y **`Estado Operativo`**.
3. Dentro de la **Ficha de Unidad** tienes 4 pestañas de consulta:
   - **`Hardware & Specs`**: CPU, RAM, Disco, GPU y especificaciones del chasis.
   - **`Batería & Testeo`**: porcentaje de salud, ciclos, chips de defectos y observaciones técnicas.
   - **`Garantía & Precios`**: meses de garantía de hardware y batería calculados automáticamente y **Precio Vigente** (`Bs.` o `S/`).
   - **`Trazabilidad`**: historial de movimientos, fotos de respaldo y ubicación actual.
4. Botón **`Imprimir Ticket / Sticker`**: imprime la etiqueta de vitrina/unidad.

## 6.2 Simulador de Garantías (`Config → Garantías`)

Si un cliente te pregunta cuántos meses de garantía tiene un equipo según su precio o categoría antes de cerrar la venta:

1. Entra a **`Config → Garantías`** y presiona **`Simular Garantía`**.
2. En el panel **`Probador en Vivo`** selecciona **`Tipo de Producto`**, **`Grado (CAT)`**, ingresa el **`Precio en Bs`** y opcionalmente el **`Modelo`**.
3. El sistema mostrará al instante los **meses de Hardware**, **meses de Batería** y cualquier **observación o excepción vigente**.

## 6.3 Fichas Técnicas, Sucursales y Almacenes (Solo Lectura)

- **`Catálogo → Fichas Técnicas`**: muestra fotos de portada y galería oficial para enseñar al cliente, más las especificaciones del chasis.
- **`Config → Sucursales`**: consulta direcciones, teléfonos/WhatsApp y horarios de otras tiendas de Display Importadora para derivar clientes.

---

# 7. Checklist Diario de Sucursal / Ventas

- [ ] Revisar **`Inventarios → Traspasos`** filtrando `EN_TRANSITO` y recibir físicamente cualquier envío que haya llegado a tienda.
- [ ] Abrir **`Ventas → Punto de Venta (POS)`**, verificar que esté seleccionada tu **`Sucursal / Tienda`** y la moneda correcta (`Bs.` o `S/`).
- [ ] Al vender cada equipo, verificar que el serial escaneado coincida físicamente con el equipo entregado al cliente.
- [ ] Si el equipo figura en **`DISPONIBLE_CON_DETALLE`**, informar transparentemente el detalle estético al cliente antes de confirmar.
- [ ] Registrar el **`N° Operación / Banco / Ref.`** en todo cobro por QR, Transferencia o Tarjeta.
- [ ] Enviar el **Comprobante por WhatsApp** o entregarlo impreso.
- [ ] Al cierre del día, cuadrar la pestaña **`Historial`** (`Total Hoy` por método de pago) contra caja física y comprobantes bancarios.

---

# 8. Solución de Problemas y Preguntas Frecuentes (FAQ)

| Situación | Causa | Solución |
| --- | --- | --- |
| Un equipo llegó a la tienda pero no aparece en el POS | El traspaso sigue en `EN_TRANSITO` o el equipo sigue en estado `EN_TESTEO`. | Ve a `Traspasos` y confirma la recepción. Si ya está en tienda pero en `EN_TESTEO`, coordina con Laboratorio/Jefe de Inventario. |
| El equipo aparece en el POS con **`Sin precio tarifario`** | Aún no se cargó precio para esa variante y CAT en el Tarifario Master. | Consulta el precio oficial al Jefe de Inventario/Gerencia e ingrésalo manualmente en el campo `Precio venta` del carrito. |
| El botón **`Confirmar Venta`** rechaza el descuento | El descuento ingresado supera el subtotal del carrito. | Verifica que `Descuento` sea menor o igual al subtotal. |
| Necesito anular una venta ya confirmada | Tu rol no tiene permiso `anular_ventas`. | Envía el código de venta y motivo a Gerencia General o Super-Admin para que la anulen desde el comprobante. |
| Error **403** en `Fichas Técnicas`, `Garantías` o `Sucursales` | Intentaste crear, editar o eliminar un registro maestro. | Esos módulos son de solo lectura para tu rol; solicita cambios al Jefe de Inventario o Administración. |
