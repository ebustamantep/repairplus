# REPAIRPLUS FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## Features

100% portable repair service management module for Dolibarr 23+:

- **Device Reception & Quick Customer Registration**: Register or search the customer (Name, Tax ID / CI / RIF, Phone, Address), device details (Type, Brand, Model, Serial/IMEI, Reported Issue, Accessories Received), and date range (Start/Reception Date and Estimated Completion Date).
- **Review Advance Ticket (80 mm / 58 mm)**: Optional review advance payment at reception or during inspection, generating a linked Advance Deposit Invoice (`Facture::TYPE_DEPOSIT`), recording the payment in the selected cash/bank account, and printing the Service / Advance Ticket in 80 mm or 58 mm thermal format.
- **Stock Spare Parts & Labor Attachment**: Search and attach spare parts from the store's stock (`llx_product`, showing live stock availability) and labor/service lines as the technician determines which parts were used.
- **Final Invoice Ticket & Payment (80 mm / 58 mm)**: Automatically builds the Final Invoice (`Facture::TYPE_STANDARD`) with all spare parts and labor, applies the Review Advance discount/deduction so only the remaining balance is charged, decrements spare parts from the warehouse stock, records the final payment, and prints the Final Invoice Ticket in 80 mm or 58 mm format.
- **Configurable Business Verticals**: Switch in Admin (`admin/setup.php`) between *General / Multirubro*, *1. Reparación de Celulares y afines* (IMEI, private PIN/Pattern, Physical Condition), *2. Reparación de Electrodomésticos* (Serial, Voltage/Capacity, Location/Condition), and *3. Reparación o Servicio de Autos* (License Plate, VIN, Odometer Km, Year/Color, Fuel Level). Each order remembers the profile under which it was created.
- **Warranties & Post-Delivery Service (`GAR...`)**: Seal warranty coverage by days (and/or kilometers for Autos) on delivery, validate coverage automatically on re-entry, process linked `GAR...` orders in Backoffice and TakePOS, attribute costs line-by-line to *Workshop/Company*, *Technician*, *Supplier*, or *Customer*, close `$0` covered claims cleanly without `$0` customer invoices while decrementing stock, print 80/58 mm Warranty Tickets, and audit assumed costs in `Garantías y Costos` (`warranty_report.php`).
- **Backoffice & TakePOS Integration**: Available both in Backoffice (`Commercial -> Servicios Reparación`) and directly inside TakePOS via the `Servicios Reparación` action button (with optional integration with `POSPlus` multimoneda payment popup when installed).

## Licenses

GPLv3 or (at your option) any later version. See file COPYING for more information.
