# Diseño: Perfiles de Negocio, Garantías y Servicio Pos-Entrega en RepairPlus (v2.0.0)

## 1. Intención y Propósito
Ampliar **RepairPlus** (`custom/repairplus`, v2.0.0) para que un mismo módulo 100% portable se adapte desde su panel de administración al rubro específico del comercio (**1. Reparación de Celulares y afines**, **2. Reparación de Electrodomésticos**, **3. Reparación o Servicio de Autos**, además del modo **General**) y gestione de punta a punta las **Garantías y Servicios Pos-Entrega**: validando si un reingreso ocurre dentro de los límites de garantía (tiempo y/o kilometraje), registrando los ajustes y repuestos empleados, descontando inventario de forma exacta e identificando explícitamente **quién asume el costo** (*Taller/Empresa*, *Técnico*, *Proveedor* o *Cliente*).

## 2. Metas, No-Metas y Anti-Metas
- **Metas:**
  - Configuración desde `admin/setup.php` del **Tipo de Negocio** (`REPAIRPLUS_BUSINESS_TYPE`), parámetros predeterminados de **Garantía** (días, kilómetros para autos, política ante garantías vencidas) y pie de ticket para comprobantes de garantía.
  - Adaptación dinámica de formularios, listados y tickets térmicos (80 mm y 58 mm) tanto en **Backoffice** como en el modal de **TakePOS**, según el rubro configurado.
  - Sello automático de cobertura de garantía al finalizar/entregar una orden (`warranty_days`, `date_warranty_end` y, en autos, `warranty_km`, `km_warranty_end`), impreso en el Ticket Factura.
  - Procesamiento de **Órdenes de Garantía y Pos-Entrega** vinculadas a la orden original (`fk_parent_order`), con numeración propia (`GARYYMM-NNNN`), validación automática de vigencia y asignación de responsable del costo (`cost_bearer`) por cabecera y línea por línea.
  - Cierre contable limpio: descuento de stock de todos los repuestos físicos utilizados; cierre directo sin factura en \$0 cuando el cliente no paga nada; facturación únicamente de las líneas a cargo del cliente cuando hay costos mixtos o fuera de garantía.
  - Reporte en Backoffice (`warranty_report.php`) de garantías procesadas y costos asumidos desglosados por responsable (*Taller, Técnico, Proveedor, Cliente*).
  - Actualización automática y retrocompatible desde `v1.0.x` sin pérdida de datos.
- **No-Metas:**
  - No generar automáticamente facturas de proveedor ni notas de crédito de compra cuando el costo lo asume `supplier` (se registra y totaliza en el reporte de garantías).
  - No afectar automáticamente el módulo de nómina/salarios cuando el costo lo asume `technician` (se registra el usuario técnico y el monto asumido en la orden y en el reporte).
- **Anti-Metas:**
  - Nunca reabrir ni alterar facturas finales ya validadas/pagadas (`fk_facture_final`) de la orden original, para no descuadrar cierres de caja X/Z de `posplus` ni contabilidad cerrada.
  - Nunca emitir facturas de cliente por \$0.00 cuando el 100% del arreglo pos-entrega es cubierto sin cargo al cliente.
  - Nunca borrar ni ocultar datos históricos de órdenes previas si el administrador cambia el perfil de negocio más adelante (cada orden recuerda el `business_profile` con el que se creó).

## 3. Restricciones Globales
- 100% autocontenido en `custom/repairplus/`, compatible con Dolibarr 23+ (probado en 24.0.2) y PHP 7.4/8.3.
- Integración opcional con `posplus` y `multimoneda` manteniendo respaldo nativo completo.
- Soporte completo de formatos térmicos de **80 mm** y **58 mm**.
- En archivos `.lang`, todo signo `%` literal debe escaparse como `%%` para PHP 8+.
- Paquete de distribución generado con entradas `/` compatibles con Linux en `D:\laragon\releases\repairplus\module_repairplus-2.0.0.zip`.

## 4. Enfoques Evaluados
1. **Opción 1 (Seleccionada): Órdenes de Garantía Vinculadas (`fk_parent_order`) sobre `llx_repairplus_order` + Motor Dinámico de Perfiles.**
   - Reutiliza toda la infraestructura probada de Backoffice, TakePOS, stock, pagos POS y tickets 80/58 mm; permite múltiples reingresos por garantía sobre una misma orden original sin alterar su factura cerrada; mantiene el esquema SQL compacto y fácil de migrar.
2. **Opción 2 (Descartada): Tablas y pantallas separadas (`llx_repairplus_warranty`).**
   - Duplica innecesariamente la lógica de líneas de stock, facturación parcial, modal TakePOS e impresión térmica.
3. **Opción 3 (Descartada): Reabrir la orden original `SRV...` y añadir líneas con flag de garantía.**
   - Mezcla fechas cuando hay más de un reingreso y colisiona con `fk_facture_final` cuando el cliente debe pagar una diferencia.

## 5. Especificación Funcional y Técnica

### 5.1. Perfiles de Negocio (`REPAIRPLUS_BUSINESS_TYPE`)
Definidos mediante un catálogo central `repairplus_get_business_profiles($langs)` en `lib/repairplus.lib.php`. Al crear una orden se guarda `business_profile` en la fila de la orden.

| Código | Nombre en Admin | Etiquetas Base (`device_type`, `device_brand`, `device_model`, `device_serial`, `accessories`) | Campos Específicos del Perfil | Unidad de Garantía |
| :--- | :--- | :--- | :--- | :--- |
| `general` | General / Multirubro *(por defecto en upgrades)* | Tipo de aparato, Marca, Modelo, Serial / IMEI, Accesorios recibidos | *(Ninguno adicional)* | Días |
| `mobile` | 1. Reparación de Celulares y afines | Tipo de dispositivo, Marca, Modelo, IMEI / Serial, Accesorios (SIM, SD, forro...) | `unlock_code` (*PIN / Patrón de desbloqueo*), `physical_check` (*Estado físico: pantalla, humedad, batería...*) | Días |
| `appliance` | 2. Reparación de Electrodomésticos | Tipo de electrodoméstico, Marca, Modelo, N° de Serie, Accesorios / Piezas recibidas | `voltage_spec` (*Voltaje / Capacidad*), `service_location` (*Condición estética / Ubicación*) | Días |
| `auto` | 3. Reparación o Servicio de Autos | Tipo de vehículo, Marca, Modelo, VIN / Chasis, Inventario / Objetos en vehículo | `vehicle_plate` (*Placa / Matrícula* — columna indexada), `odometer_km` (*Kilometraje Km* — columna entera), `vehicle_year` (*Año / Color*), `fuel_level` (*Nivel combustible: E, 1/4, 1/2, 3/4, F*) | Días y/o Km |

- *Decisión del diseñador (privacidad):* El campo `unlock_code` (PIN/Patrón del celular) se muestra en la ficha interna de taller y opcionalmente en la orden interna, pero **no** se imprime en el Ticket Factura público.

### 5.2. Configuración en `admin/setup.php`
Se añaden dos secciones claras a `admin/setup.php`:
1. **Perfil del Negocio:**
   - `REPAIRPLUS_BUSINESS_TYPE`: selector (`general`, `mobile`, `appliance`, `auto`).
2. **Garantías y Servicio Pos-Entrega:**
   - `REPAIRPLUS_DEFAULT_WARRANTY_DAYS`: entero >= 0 (por defecto `30`).
   - `REPAIRPLUS_DEFAULT_WARRANTY_KM`: entero >= 0 (por defecto `2000`, aplicable al perfil `auto`; `0` = no limitar por km).
   - `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY`: checkbox (`1` por defecto = permite abrir orden pos-entrega aunque la garantía esté vencida, marcándola como *Fuera de Garantía* y permitiendo elegir responsable; `0` = si está vencida, bloquea asignar el costo a Taller/Técnico/Proveedor y obliga a que el responsable sea `customer`).
   - `REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT`: textarea editable para el mensaje al pie del **Ticket de Garantía / Pos-Entrega**.

### 5.3. Esquema de Base de Datos y Migración (`sql/`)
Se actualizan `llx_repairplus_order.sql`, `llx_repairplus_order.key.sql`, `llx_repairplus_orderdet.sql` para instalaciones nuevas, se crea `sql/update_2.0.0.sql` para `_load_tables()`, y se incluye `repairplus_ensure_schema($db)` en `lib/repairplus.lib.php` (ejecutado de forma idempotente una vez por sesión si la versión en BD es anterior a `2.0.0`) para garantizar que actualizaciones por reemplazo directo de carpeta también creen las columnas sin error:

**Columnas nuevas en `llx_repairplus_order`:**
- `business_profile VARCHAR(24) DEFAULT 'general' NOT NULL`
- `order_kind SMALLINT DEFAULT 0 NOT NULL` (`0` = Estándar `SRV`, `1` = Garantía `GAR`, `2` = Pos-Entrega fuera de garantía `GAR`)
- `fk_parent_order INTEGER DEFAULT NULL`
- `vehicle_plate VARCHAR(32) DEFAULT NULL`
- `odometer_km INTEGER DEFAULT NULL`
- `profile_data TEXT DEFAULT NULL` (JSON de campos extra del perfil)
- `warranty_days INTEGER DEFAULT 0 NOT NULL`
- `warranty_km INTEGER DEFAULT 0 NOT NULL`
- `date_warranty_end DATETIME DEFAULT NULL`
- `km_warranty_end INTEGER DEFAULT NULL`
- `warranty_valid SMALLINT DEFAULT NULL` (`1` = Vigente al ingreso, `0` = Vencida / Fuera de límites)
- `default_cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL`
- `fk_user_tech INTEGER DEFAULT NULL`

**Columnas nuevas en `llx_repairplus_orderdet`:**
- `cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL` (`customer`, `workshop`, `technician`, `supplier`)
- `fk_user_tech INTEGER DEFAULT NULL`
- `unit_cost_ht DOUBLE(24,8) DEFAULT 0 NOT NULL` (captura `pmp` o `cost_price` del producto en `llx_product` al anexar el repuesto, o `0` en mano de obra libre)

### 5.4. Ciclo de Garantía y Reglas de Negocio
1. **Al entregar una Orden Estándar (`order_kind = 0`):**
   - En el bloque **"Finalizar, Facturar y Cobrar"** (Backoffice y TakePOS), el operador ve los campos **Días de garantía** (precargado con `REPAIRPLUS_DEFAULT_WARRANTY_DAYS`) y, si el perfil es `auto`, **Km de garantía** (precargado con `REPAIRPLUS_DEFAULT_WARRANTY_KM`) y **Km de entrega** (precargado con `odometer_km`).
   - Al cerrarse/facturarse (`date_finish`), se calculan y guardan:
     - `date_warranty_end = ($warranty_days > 0 ? $date_finish + ($warranty_days * 86400) : null)`
     - `km_warranty_end = ($warranty_km > 0 && $odometer_km > 0 ? $odometer_km + $warranty_km : null)`
2. **Evaluación y Apertura de Garantía / Pos-Entrega (`action=create_warranty`):**
   - En cualquier orden con `status == STATUS_DELIVERED`, aparece el botón **"Garantía / Pos-Entrega"** (tanto en `order_card.php` como en `pos_repair.php`), además de una lista de garantías hijas vinculadas si ya existen.
   - Muestra un formulario/modal rápido con el estado actual de la garantía del equipo/auto:
     - Compara la fecha actual contra `date_warranty_end`.
     - Si el perfil es `auto`, pide el **Kilometraje actual de reingreso** y lo compara en vivo contra `km_warranty_end`.
     - Pide: *Motivo del reingreso / Falla reportada*, *Responsable del costo por defecto* (precargado en `workshop` si está **Dentro de garantía**, o `customer` si está **Fuera de garantía**), y *Técnico asignado / responsable* (selector de usuarios internos de Dolibarr).
   - Al confirmar, crea la nueva orden vinculada (`fk_parent_order = $parent->id`), con referencia `GARYYMM-NNNN`, `order_kind = ($isWithinWarranty ? 1 : 2)` y `warranty_valid = ($isWithinWarranty ? 1 : 0)`.
   - *Decisión del diseñador (reingresos encadenados):* Si se abre garantía desde una orden que ya era hija o desde la original, la vigencia se evalúa contra `date_warranty_end` / `km_warranty_end` de la orden raíz/padre que otorgó la garantía (a menos que la orden hija haya facturado piezas nuevas con su propia garantía).
3. **Anexo de Repuestos/Ajustes y Responsable por Línea:**
   - En órdenes con `order_kind IN (1, 2)`, el formulario de agregar líneas incluye el selector **Asume el costo** (`Taller/Empresa`, `Técnico`, `Proveedor`, `Cliente`, precargado con `default_cost_bearer` de la orden) y selector de Técnico cuando se elige `Técnico`.
   - En la tabla de líneas y en el cuadro de resumen financiero se muestra:
     - **Valor Total Trabajos / Repuestos:** suma de todas las líneas.
     - **Monto Cubierto / Asumido (No cobrado al cliente):** desglosado por *Taller*, *Técnico*, *Proveedor*.
     - **Neto a Cobrar al Cliente:** suma exclusiva de líneas con `cost_bearer = 'customer'` (menos avance si existiera).
4. **Cierre, Descuento de Stock y Facturación Mixta:**
   - **Caso A — Neto a Cobrar al Cliente == 0:**
     - Botón **"Finalizar Garantía y Emitir Ticket (Sin Cargo al Cliente)"**.
     - Ejecuta `closeWarrantyOrder($user)`: descuenta del almacén vía `MouvementStock` todas las líneas con `fk_product > 0` y `stock_decremented == 0`, marca `status = STATUS_DELIVERED`, `date_finish = dol_now()`, **no crea factura** y abre `ticket.php?id=X&type=warranty`.
   - **Caso B — Neto a Cobrar al Cliente > 0:**
     - Botón **"Finalizar, Facturar Cargo Cliente y Cobrar"** (más botón POSPlus en TakePOS).
     - Crea `Facture::TYPE_STANDARD` únicamente con las líneas donde `cost_bearer == 'customer'`.
     - Descuenta stock de **todas** las líneas físicas de la orden sin duplicar: si `STOCK_CALCULATE_ON_BILL` está activo en Dolibarr, `Facture::validate()` descuenta las líneas de `customer` y `decrementSparePartsStock()` descuenta con `MouvementStock` únicamente las líneas con `cost_bearer != 'customer'`; si `STOCK_CALCULATE_ON_BILL` está inactivo, `decrementSparePartsStock()` descuenta todas las líneas físicas. Todas quedan con `stock_decremented = 1`.
     - Registra el cobro en el modo de pago del POS elegido y emite el ticket.

### 5.5. Impresión de Tickets (`ticket.php` en 80 mm y 58 mm)
- **Bloque Equipo/Vehículo dinámico:** Usa las etiquetas del `business_profile` de la orden e imprime los metadatos presentes (ej. `PLACA`, `KM`, `AÑO/COLOR`, `COMBUSTIBLE` en Autos; `VOLTAJE/CAP.` en Electrodomésticos; `ESTADO FÍSICO` en Celulares).
- **En `type=invoice`:** Si la orden otorgó garantía (`date_warranty_end` o `km_warranty_end`), imprime una banda destacada antes del pie con la fecha (y/o km) límite de garantía.
- **Nuevo `type=warranty` (Ticket de Garantía / Pos-Entrega):**
  - Título: `TICKET DE GARANTIA` (si `order_kind == 1`) o `SERVICIO POS-ENTREGA` (si `order_kind == 2`), mostrando `ORDEN: GAR...` y `ORDEN ORIG.: SRV...`.
  - Lista todas las líneas realizadas: las cubiertas muestran etiqueta `[CUBIERTO GARANTIA]` y monto a cliente `$ 0,00` (*decisión del diseñador:* en el ticket impreso para el cliente no se expone si internamente lo paga el Técnico o el Taller, mostrándose como cubierto, mientras en Backoffice y reportes sí se detalla el responsable exacto); las líneas con `cost_bearer == 'customer'` muestran su importe a pagar.
  - Imprime `TOTAL A PAGAR CLIENTE`, pagos (si hubo cargo parcial), pie editable `REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT` y línea de firma de conformidad de retiro.

### 5.6. Reporte de Garantías y Costos Asumidos (`warranty_report.php`)
- Nueva entrada en el menú izquierdo bajo **Comercial → Servicios Reparación → Garantías y Costos**.
- Filtros por rango de fechas, tipo (`En Garantía` / `Pos-Entrega`), responsable del costo (`Taller`, `Técnico`, `Proveedor`, `Cliente`) y técnico.
- Tarjetas de resumen en la parte superior con el total asumido por **Taller**, por **Técnicos**, por **Proveedores** y cobrado a **Clientes** (tanto en costo PMP de repuestos como en valor comercial TTC), seguido del detalle línea por línea con enlace a la orden `GAR...` y a su orden origen `SRV...`.

## 6. Lo que queda a criterio del implementador
- Disposición visual exacta de CSS en las tarjetas de resumen de `warranty_report.php` y badges de estado de garantía, siguiendo el estilo limpio ya empleado en `order_card.php` y `pos_repair.php`.
- Estructura interna de funciones auxiliares de renderizado de campos de perfil para compartir código entre `order_card.php` y `pos_repair.php`.
