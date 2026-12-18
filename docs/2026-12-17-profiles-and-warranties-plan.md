# Business Profiles, Warranties & Post-Delivery Service Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Expand `RepairPlus` (`v1.1.0`) with admin-configurable business profiles (*General*, *Celulares y afines*, *Electrodomésticos*, *Autos*) and end-to-end Warranty / Post-Delivery Service orders (`GAR...`) with automatic coverage validation (days & km), per-line cost bearer attribution (*Taller, Técnico, Proveedor, Cliente*), exact stock deduction, 80/58mm warranty tickets, and an assumed-costs report.

**Architecture:** Extends `llx_repairplus_order` and `llx_repairplus_orderdet` backwards-compatibly (via `sql/update_1.1.0.sql` + idempotent runtime schema check `repairplus_ensure_schema()`), drives vertical-specific labels and extra fields from a central profile catalog in `lib/repairplus.lib.php`, models warranty/post-delivery claims as linked child orders (`fk_parent_order`, `order_kind IN (1,2)`) on `RepairOrder`, and adds `warranty_report.php` for cost-bearer accounting.

**Tech Stack:** PHP 7.4/8.3, Dolibarr 23/24 API (`DolibarrModules`, `CommonObject`, `Facture`, `Paiement`, `MouvementStock`, `Product`, `User`), MariaDB/MySQL, jQuery.

**Spec:** `d:/laragon/www/2402plus/custom/repairplus/docs/2026-12-17-profiles-and-warranties-design.md`

## Global Constraints

- 100% self-contained in `custom/repairplus/` — zero Dolibarr core modifications and optional `posplus`/`multicurrency` integration with native fallback.
- Escape every literal `%` as `%%` in `langs/*/*.lang` for PHP 8+ `Translate::trans()` compatibility.
- Support both `80mm` and `58mm` thermal ticket widths across `service`, `invoice`, and `warranty` modes.
- Never alter closed parent `fk_facture_final` invoices and never create `$0.00` `Facture` records when 100% of a warranty claim is assumed by non-customer bearers.
- Package `module_repairplus-1.1.0.zip` with `/` entry paths into `D:\laragon\releases\repairplus\module_repairplus-1.1.0.zip` (never version `.zip` files in git).

## Review Focus

- Upgrading an existing `v1.0.x` database without disabling/enabling the module in Dolibarr UI still adds all `v1.1.0` columns automatically via `repairplus_ensure_schema($db)` without SQL errors.
- Mixed-bearer warranty orders (`workshop` spare part + `customer` spare part) when Dolibarr `STOCK_CALCULATE_ON_BILL = 1` is enabled must decrement stock once for **both** parts (neither skipping the non-invoiced `workshop` part nor double-decrementing the invoiced `customer` part).
- Changing `REPAIRPLUS_BUSINESS_TYPE` in Admin from `mobile` to `auto` preserves `business_profile = 'mobile'` and `profile_data` on previously created mobile orders, while `unlock_code` is never printed on public `type=invoice` tickets.
- Expired warranty claims (either past `date_warranty_end` OR exceeding `km_warranty_end` in `auto` profile) reject non-customer cost bearers when `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY = 0`, and allow post-delivery processing (`order_kind = 2`, `warranty_valid = 0`) when `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY = 1`.
- Chained warranty re-entries (opening a warranty claim from a child warranty order that had `$0` customer charge) evaluate coverage against the root parent order's `date_warranty_end` / `km_warranty_end` rather than failing on an empty child warranty date.

---

### Task 1: SQL Schema Migration (`1.1.0`), Constants, Translations & Profile Catalog Library

**Files:**
- Modify: `custom/repairplus/sql/llx_repairplus_order.sql`
- Modify: `custom/repairplus/sql/llx_repairplus_order.key.sql`
- Modify: `custom/repairplus/sql/llx_repairplus_orderdet.sql`
- Create: `custom/repairplus/sql/update_1.1.0.sql`
- Modify: `custom/repairplus/core/modules/modRepairPlus.class.php`
- Modify: `custom/repairplus/langs/es_ES/repairplus.lang`
- Modify: `custom/repairplus/langs/en_US/repairplus.lang`
- Modify: `custom/repairplus/lib/repairplus.lib.php`

**Interfaces:**
- Produces:
  - `repairplus_ensure_schema(DoliDB $db): bool`
  - `repairplus_get_business_profiles(Translate $langs): array<string,array{label:string,section_title:string,fields:array<string,array{label:string,placeholder:string}>,extra_fields:array<string,array{label:string,type:string,placeholder?:string,options?:array<string,string>,storage:string,private_on_invoice?:bool}>,has_km_warranty:bool}>`
  - `repairplus_get_profile_config(string $profileCode, Translate $langs): array`
  - `repairplus_get_cost_bearers(Translate $langs): array<string,string>` (`workshop`, `technician`, `supplier`, `customer`)
  - `repairplus_get_internal_users(DoliDB $db): array<int,string>`
  - `repairplus_get_ticket_footer(string $type = 'service'): string` (supports `'service'`, `'invoice'`, `'warranty'`)

- [ ] **Step 1: Write failing test `scratch/test_task1_schema_and_profiles.php`** verifying `modRepairPlus` v1.1.0 constants & menu `warranty_report.php`, `repairplus_ensure_schema($db)` creating all 13 new `llx_repairplus_order` columns and 3 new `llx_repairplus_orderdet` columns idempotently, `repairplus_get_business_profiles()` returning `general`, `mobile`, `appliance`, `auto` with `unlock_code` marked `private_on_invoice`, `repairplus_get_cost_bearers()` returning all 4 bearers, `repairplus_get_ticket_footer('warranty')`, and PHP 8 `sprintf` check across `es_ES` and `en_US`.
- [ ] **Step 2: Run test to verify RED**
- [ ] **Step 3: Implement SQL files, `modRepairPlus` v1.1.0 updates, bilingual `.lang` keys, and `lib/repairplus.lib.php` functions**
- [ ] **Step 4: Run test to verify GREEN**

---

### Task 2: `RepairOrder` Domain Engine — Profiles, Warranty Sealing, Coverage Math, Linked `GAR...` Orders & Cost-Bearer Billing/Stock

**Files:**
- Modify: `custom/repairplus/class/repairorder.class.php`

**Interfaces:**
- Consumes: `repairplus_ensure_schema()`, `repairplus_get_profile_config()` from Task 1.
- Produces on `RepairOrder`:
  - Constants: `KIND_STANDARD = 0`, `KIND_WARRANTY = 1`, `KIND_POST_DELIVERY = 2`, `BEARER_CUSTOMER = 'customer'`, `BEARER_WORKSHOP = 'workshop'`, `BEARER_TECHNICIAN = 'technician'`, `BEARER_SUPPLIER = 'supplier'`.
  - Properties: `$business_profile`, `$order_kind`, `$fk_parent_order`, `$vehicle_plate`, `$odometer_km`, `$profile_data`, `$warranty_days`, `$warranty_km`, `$date_warranty_end`, `$km_warranty_end`, `$warranty_valid`, `$default_cost_bearer`, `$fk_user_tech`.
  - `getProfileDataArray(): array<string,string>` & `setProfileDataArray(array $data): void`
  - `getNextNumRef(?int $kind = null): string` (`SRVYYMM-NNNN` vs `GARYYMM-NNNN`)
  - `addLine($user, $fk_product, $label = '', $qty = 1.0, $price_ttc = 0.0, $tva_tx = -1.0, $line_type = 0, $fk_warehouse = 0, $description = '', $cost_bearer = '', $fk_user_tech = 0): int`
  - `getCustomerPayableTotals(): array{ht:float,tva:float,ttc:float}`
  - `getAssumedTotalsByBearer(): array<string,array{ttc:float,cost_ht:float,count:int}>`
  - `resolveWarrantyRootOrder(): RepairOrder`
  - `evaluateWarrantyCoverage(int $current_km = 0, int $at_ts = 0): array{valid:bool,has_warranty:bool,days_left:?int,km_left:?int,date_end:int,km_end:int,reason:string}`
  - `createWarrantyOrder(User $user, string $issue_description, int $current_km = 0, string $default_cost_bearer = '', int $fk_user_tech = 0): int`
  - `fetchChildWarrantyOrders(): RepairOrder[]`
  - `closeWarrantyWithoutInvoice(User $user): int`
  - Updated `createFinalInvoice(...)` & `decrementSparePartsStock($user, $defaultWh = 0, $onlyNonCustomerWhenBillStock = false)` handling warranty sealing, mixed-bearer stock deduction under both `STOCK_CALCULATE_ON_BILL = 0` and `1`, and zero-charge delegation.

- [ ] **Step 1: Write failing test `scratch/test_task2_warranty_domain.php`** covering:
  1. Profile persistence (`auto` with `vehicle_plate`, `odometer_km = 50000`, `profile_data` fuel/year; changing global `REPAIRPLUS_BUSINESS_TYPE` later keeps `auto` on the order).
  2. Standard order delivery sealing `warranty_days = 30`, `warranty_km = 2000` -> `date_warranty_end` and `km_warranty_end = 52000`.
  3. Valid warranty claim at `51200 km` -> `GAR...` ref, `order_kind = 1`, `warranty_valid = 1`, `100% workshop` + `technician` lines -> `closeWarrantyWithoutInvoice()` decrements stock once, creates **no** `Facture`, sets `STATUS_DELIVERED`, and records PMP `unit_cost_ht` & `getAssumedTotalsByBearer()`.
  4. Chained warranty claim opened from that `$0` child `GAR...` order resolves root `SRV...` warranty dates/km correctly.
  5. Mixed-bearer claim (`workshop` part + `customer` part) with `STOCK_CALCULATE_ON_BILL = 1` decrements stock **exactly 1 unit each** for both parts and bills **only** the `customer` part on the new `Facture`.
  6. Expired warranty claim (`53500 km` > `52000 km`) blocked when `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY = 0` with `workshop` bearer, and permitted as `order_kind = 2`, `warranty_valid = 0` when `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY = 1`.
- [ ] **Step 2: Run test to verify RED**
- [ ] **Step 3: Implement `RepairOrder` & `RepairOrderLine` upgrades in `custom/repairplus/class/repairorder.class.php`**
- [ ] **Step 4: Run test to verify GREEN**

---

### Task 3: Admin Configuration (`admin/setup.php`) & 80/58mm Thermal Tickets (`ticket.php`)

**Files:**
- Modify: `custom/repairplus/admin/setup.php`
- Modify: `custom/repairplus/ticket.php`

**Interfaces:**
- Consumes: Task 1 profile/footer helpers and Task 2 `RepairOrder` properties & methods.
- Produces:
  - `admin/setup.php` saving `REPAIRPLUS_BUSINESS_TYPE`, `REPAIRPLUS_DEFAULT_WARRANTY_DAYS`, `REPAIRPLUS_DEFAULT_WARRANTY_KM`, `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY`, `REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT`.
  - `ticket.php` supporting `type=service`, `type=invoice`, and `type=warranty` in `80mm` and `58mm`.

- [ ] **Step 1: Write failing test `scratch/test_task3_admin_and_tickets.php`** verifying:
  1. `admin/setup.php` renders inputs for `REPAIRPLUS_BUSINESS_TYPE`, `REPAIRPLUS_DEFAULT_WARRANTY_DAYS`, `REPAIRPLUS_DEFAULT_WARRANTY_KM`, `REPAIRPLUS_ALLOW_EXPIRED_WARRANTY`, and `REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT`.
  2. `ticket.php` for a `mobile` order prints `unlock_code` on `type=service` but **omits** `unlock_code` on `type=invoice`, and prints the **Garantía** expiration box on `type=invoice`.
  3. `ticket.php` for an `auto` order prints `vehicle_plate`, `odometer_km`, and `km_warranty_end`.
  4. `ticket.php?type=warranty` on a warranty order with a `technician`-assumed line and a `customer`-assumed line prints parent ref `SRV...`, labels the technician line `[CUBIERTO GARANTIA]` without leaking the technician's internal dispute label to the customer receipt, prints the customer payable total, and renders `REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT`.
- [ ] **Step 2: Run test to verify RED**
- [ ] **Step 3: Implement `admin/setup.php` and `ticket.php` enhancements**
- [ ] **Step 4: Run test to verify GREEN**

---

### Task 4: Backoffice UI, TakePOS Modal, Warranty Assumed-Costs Report & Release `v1.1.0`

**Files:**
- Modify: `custom/repairplus/order_card.php`
- Modify: `custom/repairplus/order_list.php`
- Modify: `custom/repairplus/pos_repair.php`
- Create: `custom/repairplus/warranty_report.php`
- Modify: `custom/repairplus/ChangeLog.md`
- Modify: `custom/repairplus/README.md`

**Interfaces:**
- Consumes: All Task 1–3 interfaces.
- Produces:
  - Profile-aware forms & lists in `order_card.php`, `order_list.php`, and `pos_repair.php`
  - Warranty creation, per-line cost bearer assignment, and zero-charge/mixed closing actions in `order_card.php` and `pos_repair.php`
  - `warranty_report.php` filterable dashboard & table of assumed warranty/post-delivery costs by bearer (`workshop`, `technician`, `supplier`, `customer`)
  - Release package `D:\laragon\releases\repairplus\module_repairplus-1.1.0.zip`

- [ ] **Step 1: Write failing test `scratch/test_task4_ui_and_report.php`** verifying HTTP/CLI rendering of `order_card.php` (create form under `auto` & `mobile` profiles, delivered order warranty panel, warranty order card with cost-bearer selector and zero-charge close action), `order_list.php` (plate filter & `GAR` badge), `pos_repair.php` (profile fields & warranty action), and `warranty_report.php` (accurate totals per bearer `workshop`, `technician`, `supplier`, `customer` matching seeded warranty orders).
- [ ] **Step 2: Run test to verify RED**
- [ ] **Step 3: Implement `order_card.php`, `order_list.php`, `pos_repair.php`, `warranty_report.php`, `ChangeLog.md`, and `README.md`**
- [ ] **Step 4: Run test to verify GREEN, dispatch whole-branch reviewer subagent, run full regression suite + PHP lint, and build `D:\laragon\releases\repairplus\module_repairplus-1.1.0.zip`**
