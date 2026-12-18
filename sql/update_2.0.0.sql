-- Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- 2.0.0: Business profiles, warranties, post-delivery orders & cost bearers
ALTER TABLE llx_repairplus_order ADD COLUMN business_profile VARCHAR(24) DEFAULT 'general' NOT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN order_kind SMALLINT DEFAULT 0 NOT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN fk_parent_order INTEGER DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN vehicle_plate VARCHAR(32) DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN odometer_km INTEGER DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN profile_data TEXT DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN warranty_days INTEGER DEFAULT 0 NOT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN warranty_km INTEGER DEFAULT 0 NOT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN date_warranty_end DATETIME DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN km_warranty_end INTEGER DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN warranty_valid SMALLINT DEFAULT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN default_cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL;
ALTER TABLE llx_repairplus_order ADD COLUMN fk_user_tech INTEGER DEFAULT NULL;

ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_parent (fk_parent_order);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_plate (vehicle_plate);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_kind (entity, order_kind);

ALTER TABLE llx_repairplus_orderdet ADD COLUMN unit_cost_ht DOUBLE(24,8) DEFAULT 0 NOT NULL;
ALTER TABLE llx_repairplus_orderdet ADD COLUMN cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL;
ALTER TABLE llx_repairplus_orderdet ADD COLUMN fk_user_tech INTEGER DEFAULT NULL;
