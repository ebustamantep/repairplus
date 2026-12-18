# CHANGELOG REPAIRPLUS FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## 2.0.0

- Configurable **Business Profiles** in module admin (`REPAIRPLUS_BUSINESS_TYPE`), adapting Backoffice forms, TakePOS modal, lists, and 80/58 mm thermal tickets to the store's vertical while preserving each order's historical profile:
  - `general`: General / Multirubro
  - `mobile`: 1. Reparación de Celulares y afines (*IMEI/Serial*, *PIN/Patrón de desbloqueo* omitted on public invoice tickets, *Estado físico*)
  - `appliance`: 2. Reparación de Electrodomésticos (*N° de Serie*, *Voltaje/Capacidad*, *Condición estética / Ubicación*)
  - `auto`: 3. Reparación o Servicio de Autos (*Placa / Matrícula* indexed filter, *VIN / Chasis*, *Kilometraje*, *Año / Color*, *Nivel de combustible*)
- **Warranties & Post-Delivery Service (`GARYYMM-NNNN`)**:
  - Automatic warranty sealing upon delivery (`warranty_days`, `date_warranty_end`, and for `auto`, `warranty_km`, `km_warranty_end`), printed on the Final Invoice Ticket.
  - Linked Warranty (`order_kind = 1`) and Post-Delivery (`order_kind = 2`) orders (`fk_parent_order`) from delivered orders in both Backoffice and TakePOS, with automatic date & odometer coverage evaluation and expired-warranty policy (`REPAIRPLUS_ALLOW_EXPIRED_WARRANTY`).
  - Per-line **Cost Bearer** tracking (`workshop` *Taller/Empresa*, `technician` *Técnico*, `supplier` *Proveedor*, `customer` *Cliente*) with internal PMP spare-part cost capture (`unit_cost_ht`).
  - Zero-charge warranty closing without creating `$0.00` customer invoices, exact mixed-bearer stock deduction, 80/58 mm **Warranty / Post-Delivery Ticket** (`ticket.php?type=warranty`) with editable footer (`REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT`), and **Warranty & Assumed-Costs Report** (`warranty_report.php`).

## 1.0.1

- Separate editable ticket footer messages in module admin (`admin/setup.php`) for:
  - Service Order / Advance Ticket (`REPAIRPLUS_WARRANTY_TEXT`)
  - Final Invoice Ticket (`REPAIRPLUS_INVOICE_FOOTER_TEXT`)

## 1.0.0

- Initial release:
  - Repair service orders table (`llx_repairplus_order`) and lines (`llx_repairplus_orderdet`).
  - Automatic thirdparty lookup/creation from customer name, tax ID (CI/RIF), phone, and address.
  - Device tracking (Type, Brand, Model, Serial, Reported Issue, Accessories, Technical Report) and date range (Start and Estimated Completion).
  - Review Advance invoice (`Facture::TYPE_DEPOSIT`) + payment + automatic discount application on Final Invoice.
  - Spare parts attachment from product stock with automatic stock decrement on finalization.
  - 80 mm and 58 mm thermal ticket generator (`ticket.php`) for Service/Advance Tickets and Final Invoice Tickets.
  - Backoffice UI (`order_list.php`, `order_card.php`) and TakePOS modal UI (`pos_repair.php`).
