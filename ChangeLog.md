# CHANGELOG REPAIRPLUS FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

## 1.0.0

- Initial release:
  - Repair service orders table (`llx_repairplus_order`) and lines (`llx_repairplus_orderdet`).
  - Automatic thirdparty lookup/creation from customer name, tax ID (CI/RIF), phone, and address.
  - Device tracking (Type, Brand, Model, Serial, Reported Issue, Accessories, Technical Report) and date range (Start and Estimated Completion).
  - Review Advance invoice (`Facture::TYPE_DEPOSIT`) + payment + automatic discount application on Final Invoice.
  - Spare parts attachment from product stock with automatic stock decrement on finalization.
  - 80 mm and 58 mm thermal ticket generator (`ticket.php`) for Service/Advance Tickets and Final Invoice Tickets.
  - Backoffice UI (`order_list.php`, `order_card.php`) and TakePOS modal UI (`pos_repair.php`).
