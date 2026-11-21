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

CREATE TABLE llx_repairplus_order(
	rowid INTEGER AUTO_INCREMENT PRIMARY KEY,
	entity INTEGER DEFAULT 1 NOT NULL,
	ref VARCHAR(64) NOT NULL,
	fk_soc INTEGER NOT NULL,
	customer_name VARCHAR(128) NOT NULL,
	customer_idprof VARCHAR(64),
	customer_phone VARCHAR(64),
	customer_address TEXT,
	device_type VARCHAR(128) NOT NULL,
	device_brand VARCHAR(128),
	device_model VARCHAR(128),
	device_serial VARCHAR(128),
	issue_description TEXT NOT NULL,
	accessories TEXT,
	technical_report TEXT,
	date_start DATETIME NOT NULL,
	date_end_planned DATETIME,
	date_finish DATETIME,
	advance_amount DOUBLE(24,8) DEFAULT 0 NOT NULL,
	fk_facture_advance INTEGER DEFAULT NULL,
	fk_discount_advance INTEGER DEFAULT NULL,
	fk_facture_final INTEGER DEFAULT NULL,
	fk_warehouse INTEGER DEFAULT NULL,
	total_ht DOUBLE(24,8) DEFAULT 0 NOT NULL,
	total_tva DOUBLE(24,8) DEFAULT 0 NOT NULL,
	total_ttc DOUBLE(24,8) DEFAULT 0 NOT NULL,
	status SMALLINT DEFAULT 0 NOT NULL,
	pos_source VARCHAR(32) DEFAULT NULL,
	note_public TEXT,
	note_private TEXT,
	datec DATETIME,
	tms TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat INTEGER,
	fk_user_modif INTEGER
) ENGINE=innodb;
