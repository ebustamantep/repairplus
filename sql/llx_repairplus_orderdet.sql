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

CREATE TABLE llx_repairplus_orderdet(
	rowid INTEGER AUTO_INCREMENT PRIMARY KEY,
	fk_order INTEGER NOT NULL,
	fk_product INTEGER DEFAULT NULL,
	line_type SMALLINT DEFAULT 0 NOT NULL,
	label VARCHAR(255) NOT NULL,
	description TEXT,
	qty DOUBLE(24,8) DEFAULT 1 NOT NULL,
	subprice DOUBLE(24,8) DEFAULT 0 NOT NULL,
	price_ttc DOUBLE(24,8) DEFAULT 0 NOT NULL,
	unit_cost_ht DOUBLE(24,8) DEFAULT 0 NOT NULL,
	tva_tx DOUBLE(24,8) DEFAULT 0 NOT NULL,
	total_ht DOUBLE(24,8) DEFAULT 0 NOT NULL,
	total_tva DOUBLE(24,8) DEFAULT 0 NOT NULL,
	total_ttc DOUBLE(24,8) DEFAULT 0 NOT NULL,
	cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL,
	fk_user_tech INTEGER DEFAULT NULL,
	fk_warehouse INTEGER DEFAULT NULL,
	stock_decremented SMALLINT DEFAULT 0 NOT NULL,
	rang INTEGER DEFAULT 0 NOT NULL
) ENGINE=innodb;
