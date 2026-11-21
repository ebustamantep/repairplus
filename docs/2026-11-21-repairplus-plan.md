# RepairPlus Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the 100% portable `repairplus` Dolibarr module (`custom/repairplus`) for managing device repair orders from reception and advance payment ticket (80/58mm) through spare-parts stock allocation to final invoice ticket (80/58mm) and payment in both Backoffice and TakePOS.

**Architecture:** Self-contained Dolibarr custom module with its own SQL tables (`llx_repairplus_order`, `llx_repairplus_orderdet`), domain classes (`RepairOrder`, `RepairOrderLine`), invoice/stock/payment service helper (`lib/repairplus.lib.php`), Backoffice CRUD & billing UI (`order_list.php`, `order_card.php`), TakePOS hook & modal UI (`class/actions_repairplus.class.php`, `pos_repair.php`), 80mm/58mm thermal ticket printer (`ticket.php`), and ZIP packager (`build/buildzip.php`).

**Tech Stack:** PHP 7.4/8.x, Dolibarr 23/24 API (`DolibarrModules`, `CommonObject`, `Societe`, `Product`, `Facture`, `Paiement`, `DiscountAbsolute`, `MouvementStock`), MariaDB/MySQL, jQuery (TakePOS modal integration).

**Spec:** `d:/laragon/www/2402plus/custom/repairplus/docs/2026-11-21-repairplus-design.md`

## Global Constraints

- 100% portable inside `custom/repairplus` — zero core file modifications and no hard dependency on other custom modules (`posplus` is used optionally if enabled, with full native fallback).
- Module ID `958900`, rights class `repairplus`, compatible with Dolibarr 23+ (tested on 24.0.2).
- Support both 80mm and 58mm thermal ticket layouts for Service/Advance Ticket and Final Invoice Ticket.
- Bilingual translation files (`es_ES`, `en_US`).

## Review Focus

- Creating a repair order with a new customer (name, ID/RIF, phone, address) automatically creates or updates the `Societe` thirdparty without failing on duplicate names or tax IDs.
- Advance payment generates a validated deposit/advance invoice (`fk_facture_advance`), records its payment in the selected bank/cash account, links it via `llx_element_element`, and applies the advance credit/deduction on the final invoice so `RemainToPay` equals `Total - Advance`.
- Adding spare parts from stock records product ID, warehouse, quantity, price, and VAT, and decrements stock exactly once when finalizing the invoice (even if Dolibarr's native `STOCK_CALCULATE_ON_BILL` is off).
- Thermal ticket rendering (`ticket.php`) works cleanly in both `80mm` and `58mm` modes for both `service` (reception/advance) and `invoice` (final invoice with advance deduction and payments).
- TakePOS integration (`pos_repair.php` + `ActionsRepairplus`) allows creating orders, charging advances, adding stock spare parts, and generating/paying final invoices directly from the POS interface.

---

### Task 1: Module Descriptor, SQL Schema, Translations, and Helper Library

**Files:**
- Create: `custom/repairplus/core/modules/modRepairPlus.class.php`
- Create: `custom/repairplus/sql/llx_repairplus_order.sql`
- Create: `custom/repairplus/sql/llx_repairplus_order.key.sql`
- Create: `custom/repairplus/sql/llx_repairplus_orderdet.sql`
- Create: `custom/repairplus/sql/llx_repairplus_orderdet.key.sql`
- Create: `custom/repairplus/langs/es_ES/repairplus.lang`
- Create: `custom/repairplus/langs/en_US/repairplus.lang`
- Create: `custom/repairplus/lib/repairplus.lib.php`

- [ ] **Step 1: Create SQL schema files and module descriptor `modRepairPlus.class.php`**
- [ ] **Step 2: Create language files (`es_ES` and `en_US`) and helper library `lib/repairplus.lib.php`**
- [ ] **Step 3: Enable module and verify tables are created in database**

### Task 2: Core Domain Class (`RepairOrder` & `RepairOrderLine`) with Customer, Stock, Advance & Final Invoice Logic

**Files:**
- Create: `custom/repairplus/class/repairorder.class.php`
- Test: `custom/repairplus/test_cli.php` (CLI verification script removed before packaging)

- [ ] **Step 1: Implement `RepairOrder` and `RepairOrderLine` in `custom/repairplus/class/repairorder.class.php`**
  - `getNextNumRef()` generating `SRVYYMM-NNNN`
  - `resolveOrCreateCustomer($user, $name, $idprof, $phone, $address, $socid = 0)`
  - `create($user)`, `fetch($id, $ref)`, `update($user)`, `delete($user)`
  - `addLine($user, $fk_product, $label, $qty, $price_ttc, $tva_tx, $line_type, $fk_warehouse, $description)`
  - `updateLine(...)`, `deleteLine($user, $lineid)`, `updateTotals()`
  - `createAdvanceInvoice($user, $amount_ttc, $paiement_code, $account_id, $num_payment = '', $terminal = '')`
  - `createFinalInvoice($user, $paiement_code = '', $account_id = 0, $pay_amount = 0, $num_payment = '', $terminal = '')`
- [ ] **Step 2: Run CLI verification test to verify full lifecycle (Customer creation -> Order creation -> Advance invoice & payment -> Add stock spare part -> Final invoice with advance deduction, stock decrement & final payment)**

### Task 3: Thermal Ticket Generator (80mm & 58mm) for Service/Advance and Final Invoice

**Files:**
- Create: `custom/repairplus/ticket.php`
- Create: `custom/repairplus/admin/setup.php`
- Create: `custom/repairplus/admin/about.php`

- [ ] **Step 1: Implement `ticket.php` supporting `type=service` (Order + Advance Ticket) and `type=invoice` (Final Invoice Ticket with Advance deduction and payment breakdown) in `80mm` and `58mm` widths**
- [ ] **Step 2: Implement `admin/setup.php` and `admin/about.php` for configuring default ticket width (80mm/58mm), default warehouse, default payment account, and warranty terms**

### Task 4: Backoffice UI (List & Card) and TakePOS Integration (Hook & POS Modal)

**Files:**
- Create: `custom/repairplus/order_list.php`
- Create: `custom/repairplus/order_card.php`
- Create: `custom/repairplus/ajax_repair.php`
- Create: `custom/repairplus/pos_repair.php`
- Create: `custom/repairplus/class/actions_repairplus.class.php`
- Create: `custom/repairplus/build/buildzip.php`
- Create: `custom/repairplus/README.md`
- Create: `custom/repairplus/COPYING`
- Create: `custom/repairplus/ChangeLog.md`

- [ ] **Step 1: Implement `order_list.php`, `order_card.php`, and `ajax_repair.php` (product search with live stock & price, customer lookup)**
- [ ] **Step 2: Implement TakePOS integration (`class/actions_repairplus.class.php` and `pos_repair.php`) so operators can manage repair orders, print 80/58mm tickets, and load advance/final invoices into TakePOS / `posplus`**
- [ ] **Step 3: Add `build/buildzip.php`, documentation files, and run full end-to-end verification**
