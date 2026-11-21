# Diseño del Módulo RepairPlus (Gestión de Servicios de Reparación)

## 1. Intención y Propósito
Construir un módulo 100% portable y autocontenido para Dolibarr 23+ (`custom/repairplus`, ID `958900`) que gestione todo el ciclo de vida de órdenes de servicio y reparación de equipos:
1. Recepción del aparato con captura/creación rápida del cliente (*Nombre, Identificación CI/RIF, Teléfono, Dirección*).
2. Registro de detalles del aparato (*Tipo, Marca, Modelo, Serial, Falla reportada, Accesorios recibidos*) y rango de fechas (*Fecha de inicio y Fecha estimada de finalización*).
3. Cobro opcional de un **Avance de revisión**, generando un **Ticket de Avance** asociado a una factura de anticipo/avance (`Facture::TYPE_DEPOSIT`) y su pago, disponible tanto en Backoffice como en TakePOS.
4. Gestión en taller: anexo de **repuestos del stock** del comercio (`llx_product`) y mano de obra conforme se determina cuáles se utilizaron.
5. Cierre y facturación final: generación de la **Factura Final de origen** (`Facture::TYPE_STANDARD`) con los repuestos utilizados (descontando stock del almacén seleccionado) y servicios, aplicando automáticamente el descuento/crédito del avance previo (`llx_societe_remise_except`), registro del pago final del saldo e impresión del **Ticket Factura en formato térmico 80 mm o 58 mm**.

## 2. Metas, No-Metas y Restricciones
- **Metas:**
  - Portabilidad 100%: funciona en cualquier instalación estándar de Dolibarr (`modSociete`, `modProduct`, `modFacture`) sin requerir archivos fuera de `custom/repairplus` ni modificaciones al core.
  - Integración transparente con `posplus` / `multimoneda` cuando estén presentes (para pagos multimoneda en TakePOS), con fallback nativo completo cuando no estén instalados.
  - Disponible tanto en **Backoffice** (menú propio bajo Comercial / Servicios o Productos, listado, ficha completa) como en **TakePOS** (botón en barra de acciones que abre modal interactivo para recibir equipos, cobrar avances, anexar repuestos, facturar y cobrar).
  - Impresión propia de tickets térmicos en **80 mm** y **58 mm** para:
    - **Ticket de Servicio / Avance** (con datos del cliente, equipo, falla, accesorios, fechas, monto del avance y factura de avance).
    - **Ticket Factura Final** (con datos fiscales, equipo reparado, repuestos/servicios facturados, descuento del avance aplicado, pagos y saldo).
  - Empaquetador ZIP incluido (`build/buildzip.php`) para distribución directa.
- **No-Metas:**
  - No modificar tablas ni archivos del núcleo de Dolibarr.
  - No depender obligatoriamente de `fichinter` ni `ticket` del core.

## 3. Enfoques Considerados
1. **Enfoque A (Seleccionado): Módulo propio `repairplus` con tablas dedicadas conectado a Facturas de Anticipo y Facturas Estándar de Dolibarr.**
   - Mantiene limpias las órdenes en taller, genera facturas reales (`TYPE_DEPOSIT` para el avance y `TYPE_STANDARD` para el cierre con descuento vinculado vía `DiscountAbsolute`), descuenta stock de forma nativa al validar la factura final o desde la orden, y ofrece vistas en Backoffice y TakePOS.
2. **Enfoque B (Descartado): Facturas en borrador con Extrafields.**
   - Ensucia los borradores de TakePOS y complica el manejo contable de avances antes de saber qué repuestos se usarán.

## 4. Modelo de Datos (`custom/repairplus/sql/`)

### Tabla `llx_repairplus_order`
- `rowid` INTEGER AUTO_INCREMENT PRIMARY KEY
- `entity` INTEGER DEFAULT 1 NOT NULL
- `ref` VARCHAR(64) NOT NULL (ej. `SRV2611-0001`)
- `fk_soc` INTEGER NOT NULL (Tercero/cliente en `llx_societe`)
- `customer_name` VARCHAR(128) (Snapshot nombre cliente)
- `customer_idprof` VARCHAR(64) (Snapshot identificación CI/RIF)
- `customer_phone` VARCHAR(64) (Snapshot teléfono)
- `customer_address` TEXT (Snapshot dirección)
- `device_type` VARCHAR(128) NOT NULL (Tipo de aparato: Laptop, Celular, TV, etc.)
- `device_brand` VARCHAR(128) (Marca)
- `device_model` VARCHAR(128) (Modelo)
- `device_serial` VARCHAR(128) (Serial / IMEI)
- `issue_description` TEXT NOT NULL (Falla reportada)
- `accessories` TEXT (Accesorios dejados)
- `technical_report` TEXT (Diagnóstico / informe técnico)
- `date_start` DATETIME NOT NULL (Fecha de recepción/inicio)
- `date_end_Planned` DATETIME (Fecha de posible finalización)
- `date_finish` DATETIME (Fecha real de finalización/entrega)
- `advance_amount` DOUBLE(24,8) DEFAULT 0 NOT NULL (Monto del avance de revisión en moneda principal)
- `fk_facture_advance` INTEGER DEFAULT NULL (ID de la factura de avance `llx_facture`)
- `fk_discount_advance` INTEGER DEFAULT NULL (ID del descuento generado por el avance en `llx_societe_remise_except`)
- `fk_facture_final` INTEGER DEFAULT NULL (ID de la factura final `llx_facture`)
- `fk_warehouse` INTEGER DEFAULT NULL (Almacén para descargo de repuestos)
- `total_ht` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `total_tva` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `total_ttc` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `status` SMALLINT DEFAULT 0 NOT NULL:
  - `0`: Borrador / Recibido (`STATUS_RECEIVED`)
  - `1`: En Revisión / Reparación (`STATUS_IN_PROGRESS`)
  - `2`: Listo para Entregar (`STATUS_READY`)
  - `3`: Facturado y Entregado (`STATUS_DELIVERED`)
  - `9`: Cancelado (`STATUS_CANCELED`)
- `pos_source` VARCHAR(32) DEFAULT NULL (Terminal TakePOS si se creó desde POS)
- `note_public` TEXT
- `note_private` TEXT
- `datec` DATETIME
- `tms` TIMESTAMP
- `fk_user_creat` INTEGER
- `fk_user_modif` INTEGER

### Tabla `llx_repairplus_orderdet` (Repuestos y Mano de Obra)
- `rowid` INTEGER AUTO_INCREMENT PRIMARY KEY
- `fk_order` INTEGER NOT NULL
- `fk_product` INTEGER DEFAULT NULL (ID en `llx_product`, NULL si es línea libre de servicio/mano de obra)
- `line_type` SMALLINT DEFAULT 0 NOT NULL (`0` = Repuesto/Producto de stock, `1` = Mano de obra/Servicio)
- `label` VARCHAR(255) NOT NULL
- `description` TEXT
- `qty` DOUBLE(24,8) DEFAULT 1 NOT NULL
- `subprice` DOUBLE(24,8) DEFAULT 0 NOT NULL (Precio unitario HT)
- `price_ttc` DOUBLE(24,8) DEFAULT 0 NOT NULL (Precio unitario TTC)
- `tva_tx` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `total_ht` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `total_tva` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `total_ttc` DOUBLE(24,8) DEFAULT 0 NOT NULL
- `fk_warehouse` INTEGER DEFAULT NULL
- `stock_decremented` SMALLINT DEFAULT 0 NOT NULL (`1` si ya descontó stock directamente o vía factura)
- `rang` INTEGER DEFAULT 0

## 5. Flujo de Negocio y Contabilidad en Dolibarr
1. **Cliente rápido:** Si el operador llena los datos de un nuevo cliente (Nombre, Identificación `idprof1`/`tva_intra`, Teléfono `phone`, Dirección `address`), el módulo busca si ya existe por identificación o crea/actualiza automáticamente el registro en `llx_societe` (`client = 1`, `code_client = 'auto'`).
2. **Avance de Revisión (`createAdvanceInvoice`):**
   - Si se indica un monto de avance (`> 0`) al recibir o durante la revisión:
   - Se crea una factura de anticipo (`Facture::TYPE_DEPOSIT`) o estándar según configuración, con la línea *"Avance de revisión - Orden SRV-XXXX (<Tipo> <Marca> <Modelo>)"*.
   - Se valida la factura, se registra el pago (`Paiement`) en la cuenta bancaria/caja seleccionada y, si se desea descontar de la factura final, se convierte o registra el crédito disponible (`DiscountAbsolute`) o línea de deducción vinculada a la orden (`fk_facture_advance`), dejando el vínculo en `llx_element_element`.
   - Desde TakePOS, también se puede enviar la factura de avance o la factura final directamente al visor del POS / `PosplusPayPlus()` para usar el cobro multimoneda de `posplus`.
3. **Repuestos del Stock (`addOrderLine`):**
   - Permite buscar productos del stock (`llx_product`), ver su stock actual por almacén, y anexarlos con cantidad y precio.
   - Permite también agregar líneas de servicio/mano de obra.
4. **Facturación Final y Pago (`createFinalInvoice`):**
   - Crea la factura final (`Facture::TYPE_STANDARD`) asociada al cliente y a la orden (`llx_element_element`).
   - Vuelca todas las líneas de repuestos (con `fk_product`, para que al validar la factura con el almacén elegido Dolibarr descuente el stock automáticamente, o descuenta el stock explícitamente con `MouvementStock` si la configuración de Dolibarr no descuenta al validar factura) y las líneas de servicio.
   - Si existe un avance pagado (`fk_facture_advance`), inserta automáticamente el descuento del avance (vía `DiscountAbsolute` de Dolibarr o línea de deducción referenciando la factura de avance) para que el `RemainToPay` sea exactamente `Total Reparación - Avance`.
   - Permite registrar el pago final inmediatamente en Backoffice (seleccionando modo de pago y cuenta/caja) o en TakePOS (cargando la factura en el POS / abriendo `payplus.php` o el pago integrado), y abre el **Ticket Factura (80 mm / 58 mm)** listo para imprimir.

## 6. Tickets Térmicos 80 mm y 58 mm (`ticket.php`)
- Configurable en `admin/setup.php` (`REPAIRPLUS_TICKET_WIDTH`: `80mm` o `58mm`, más selector rápido en la propia ventana de impresión para cambiar entre 80 mm y 58 mm con un clic).
- Dos modos de impresión en `ticket.php`:
  1. `type=service` (Ticket de Servicio / Avance): Muestra cabecera de empresa, N° de Orden, Fechas de inicio y entrega estimada, Cliente (Nombre, ID/RIF, Teléfono, Dirección), Equipo (Tipo, Marca, Modelo, Serial, Accesorios, Falla), Avance recibido (y ref de factura de avance + método de pago), repuestos si ya hay cargados, condiciones de servicio y línea de firma.
  2. `type=invoice` (Ticket Factura Final): Muestra cabecera fiscal de empresa, Datos completos del cliente, N° de Factura y Orden de Servicio asociada, Equipo reparado, detalle de repuestos y mano de obra con impuestos `(E)/(G)`, Subtotal, IVA, Total Reparación, **Menos Avance Abonado (Ref. Factura Avance)**, Pagos registrados y Neto Pagado.
