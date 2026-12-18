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

ALTER TABLE llx_repairplus_order ADD UNIQUE INDEX uk_repairplus_order_ref (entity, ref);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_fk_soc (fk_soc);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_status (entity, status);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_dates (date_start, date_end_planned);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_parent (fk_parent_order);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_plate (vehicle_plate);
ALTER TABLE llx_repairplus_order ADD INDEX idx_repairplus_order_kind (entity, order_kind);
