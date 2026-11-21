<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    repairplus/class/repairorder.class.php
 * \ingroup repairplus
 * \brief   Domain classes for Repair Service Orders (RepairOrder & RepairOrderLine)
 *          including customer creation, stock spare parts, advance ticket invoice,
 *          and final invoice with advance deduction and stock movement.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/commonobjectline.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
dol_include_once('/repairplus/lib/repairplus.lib.php');

/**
 * Class RepairOrder
 */
class RepairOrder extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'repairplus_order';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'repairplus_order';

	/**
	 * @var string Name of line table without prefix
	 */
	public $table_element_line = 'repairplus_orderdet';

	/**
	 * @var string Field with ID of parent key if this object has a parent
	 */
	public $fk_element = 'fk_order';

	/**
	 * @var string Picto
	 */
	public $picto = 'fa-tools';

	const STATUS_RECEIVED = 0;
	const STATUS_IN_PROGRESS = 1;
	const STATUS_READY = 2;
	const STATUS_DELIVERED = 3;
	const STATUS_CANCELED = 9;

	const LINE_TYPE_PART = 0;
	const LINE_TYPE_SERVICE = 1;

	/** @var int */
	public $entity;
	/** @var string */
	public $ref;
	/** @var int */
	public $fk_soc;
	/** @var string */
	public $customer_name;
	/** @var string */
	public $customer_idprof;
	/** @var string */
	public $customer_phone;
	/** @var string */
	public $customer_address;
	/** @var string */
	public $device_type;
	/** @var string */
	public $device_brand;
	/** @var string */
	public $device_model;
	/** @var string */
	public $device_serial;
	/** @var string */
	public $issue_description;
	/** @var string */
	public $accessories;
	/** @var string */
	public $technical_report;
	/** @var int|string */
	public $date_start;
	/** @var int|string */
	public $date_end_planned;
	/** @var int|string */
	public $date_finish;
	/** @var float */
	public $advance_amount = 0.0;
	/** @var int */
	public $fk_facture_advance = 0;
	/** @var int */
	public $fk_discount_advance = 0;
	/** @var int */
	public $fk_facture_final = 0;
	/** @var int */
	public $fk_warehouse = 0;
	/** @var float */
	public $total_ht = 0.0;
	/** @var float */
	public $total_tva = 0.0;
	/** @var float */
	public $total_ttc = 0.0;
	/** @var int */
	public $status = self::STATUS_RECEIVED;
	/** @var string */
	public $pos_source = '';
	/** @var string */
	public $note_public = '';
	/** @var string */
	public $note_private = '';
	/** @var int|string */
	public $datec;
	/** @var int */
	public $fk_user_creat;
	/** @var int */
	public $fk_user_modif;

	/**
	 * @var RepairOrderLine[]
	 */
	public $lines = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Generate next reference in format SRVYYMM-NNNN.
	 *
	 * @return string
	 */
	public function getNextNumRef()
	{
		global $conf;

		$prefix = 'SRV'.dol_print_date(dol_now(), '%y%m').'-';
		$sql = "SELECT MAX(CAST(SUBSTRING(ref, ".(strlen($prefix) + 1).") AS UNSIGNED)) as maxnum";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity IN (".getEntity($this->element).")";
		$sql .= " AND ref LIKE '".$this->db->escape($prefix)."%'";

		$max = 0;
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$max = (int) $obj->maxnum;
		}
		return $prefix.sprintf('%04d', $max + 1);
	}

	/**
	 * Resolve an existing thirdparty or create/update one from the reception form fields.
	 *
	 * @param User   $user    Current user
	 * @param string $name    Customer name
	 * @param string $idprof  Identification (CI / RIF / Tax ID)
	 * @param string $phone   Phone number
	 * @param string $address Address
	 * @param int    $socid   Optional pre-selected Societe ID
	 * @return int            >0 Societe ID, <0 on error
	 */
	public function resolveOrCreateCustomer($user, $name, $idprof, $phone, $address, $socid = 0)
	{
		global $conf;

		$name = trim((string) $name);
		$idprof = trim((string) $idprof);
		$phone = trim((string) $phone);
		$address = trim((string) $address);

		$soc = new Societe($this->db);

		// 1. If socid was selected, load and optionally enrich missing fields
		if ((int) $socid > 0 && $soc->fetch((int) $socid) > 0) {
			$needUpdate = false;
			if ($name !== '' && $soc->name !== $name && empty($idprof)) {
				// Use the loaded customer's data if name wasn't overridden
			}
			if ($idprof !== '' && empty($soc->idprof1) && empty($soc->tva_intra)) {
				$soc->idprof1 = $idprof;
				$soc->tva_intra = $idprof;
				$needUpdate = true;
			}
			if ($phone !== '' && empty($soc->phone)) {
				$soc->phone = $phone;
				$needUpdate = true;
			}
			if ($address !== '' && empty($soc->address)) {
				$soc->address = $address;
				$needUpdate = true;
			}
			if ($needUpdate) {
				$soc->update($soc->id, $user);
			}
			$this->fk_soc = (int) $soc->id;
			$this->customer_name = ($name !== '' ? $name : (string) $soc->name);
			$this->customer_idprof = ($idprof !== '' ? $idprof : ($soc->tva_intra ? $soc->tva_intra : (string) $soc->idprof1));
			$this->customer_phone = ($phone !== '' ? $phone : (string) $soc->phone);
			$this->customer_address = ($address !== '' ? $address : (string) $soc->address);
			return (int) $soc->id;
		}

		// 2. Try to find existing customer by idprof / tva_intra first
		if ($idprof !== '') {
			$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."societe";
			$sql .= " WHERE entity IN (".getEntity('societe').")";
			$sql .= " AND (siren = '".$this->db->escape($idprof)."' OR tva_intra = '".$this->db->escape($idprof)."')";
			$sql .= " ORDER BY rowid DESC LIMIT 1";
			$resql = $this->db->query($sql);
			if ($resql && ($obj = $this->db->fetch_object($resql))) {
				if ($soc->fetch((int) $obj->rowid) > 0) {
					$needUpdate = false;
					if ($phone !== '' && $soc->phone !== $phone) {
						$soc->phone = $phone;
						$needUpdate = true;
					}
					if ($address !== '' && $soc->address !== $address) {
						$soc->address = $address;
						$needUpdate = true;
					}
					if ($needUpdate) {
						$soc->update($soc->id, $user);
					}
					$this->fk_soc = (int) $soc->id;
					$this->customer_name = ($name !== '' ? $name : (string) $soc->name);
					$this->customer_idprof = $idprof;
					$this->customer_phone = ($phone !== '' ? $phone : (string) $soc->phone);
					$this->customer_address = ($address !== '' ? $address : (string) $soc->address);
					return (int) $soc->id;
				}
			}
		}

		// 3. Otherwise create a new customer
		if ($name === '') {
			$this->error = 'RppErrCustomerNameRequired';
			return -1;
		}

		$soc = new Societe($this->db);
		$soc->name = $name;
		$soc->client = 1;
		$soc->code_client = 'auto';
		$soc->idprof1 = $idprof;
		$soc->tva_intra = $idprof;
		$soc->phone = $phone;
		$soc->address = $address;
		$soc->entity = $conf->entity;

		$newid = $soc->create($user);
		if ($newid <= 0) {
			// If auto code_client failed (e.g. numbering module requires explicit code), assign a unique code
			$soc->code_client = 'CU'.dol_print_date(dol_now(), '%y%m%d%H%M%S').mt_rand(10, 99);
			$newid = $soc->create($user);
		}
		if ($newid <= 0) {
			$this->error = $soc->error;
			$this->errors = $soc->errors;
			return -2;
		}

		$this->fk_soc = (int) $newid;
		$this->customer_name = $name;
		$this->customer_idprof = $idprof;
		$this->customer_phone = $phone;
		$this->customer_address = $address;

		return (int) $newid;
	}

	/**
	 * Create repair service order in database.
	 *
	 * @param User $user User creating the order
	 * @return int       >0 order ID if OK, <0 if KO
	 */
	public function create($user)
	{
		global $conf;

		if (empty($this->device_type)) {
			$this->error = 'RppErrDeviceTypeRequired';
			return -1;
		}
		if (empty($this->issue_description)) {
			$this->error = 'RppErrIssueRequired';
			return -1;
		}
		if (empty($this->fk_soc) || $this->fk_soc <= 0) {
			$resSoc = $this->resolveOrCreateCustomer(
				$user,
				$this->customer_name,
				$this->customer_idprof,
				$this->customer_phone,
				$this->customer_address,
				0
			);
			if ($resSoc <= 0) {
				return -1;
			}
		}

		if (empty($this->ref)) {
			$this->ref = $this->getNextNumRef();
		}
		if (empty($this->date_start)) {
			$this->date_start = dol_now();
		}
		if (empty($this->fk_warehouse)) {
			$this->fk_warehouse = getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0);
		}

		$now = dol_now();
		$this->entity = (!empty($this->entity) ? (int) $this->entity : (int) $conf->entity);

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (";
		$sql .= "entity, ref, fk_soc, customer_name, customer_idprof, customer_phone, customer_address,";
		$sql .= " device_type, device_brand, device_model, device_serial, issue_description, accessories, technical_report,";
		$sql .= " date_start, date_end_planned, date_finish, advance_amount, fk_facture_advance, fk_discount_advance, fk_facture_final,";
		$sql .= " fk_warehouse, total_ht, total_tva, total_ttc, status, pos_source, note_public, note_private, datec, fk_user_creat";
		$sql .= ") VALUES (";
		$sql .= ((int) $this->entity).",";
		$sql .= " '".$this->db->escape($this->ref)."',";
		$sql .= " ".((int) $this->fk_soc).",";
		$sql .= " '".$this->db->escape((string) $this->customer_name)."',";
		$sql .= " ".($this->customer_idprof !== '' && $this->customer_idprof !== null ? "'".$this->db->escape((string) $this->customer_idprof)."'" : "NULL").",";
		$sql .= " ".($this->customer_phone !== '' && $this->customer_phone !== null ? "'".$this->db->escape((string) $this->customer_phone)."'" : "NULL").",";
		$sql .= " ".($this->customer_address !== '' && $this->customer_address !== null ? "'".$this->db->escape((string) $this->customer_address)."'" : "NULL").",";
		$sql .= " '".$this->db->escape((string) $this->device_type)."',";
		$sql .= " ".($this->device_brand !== '' && $this->device_brand !== null ? "'".$this->db->escape((string) $this->device_brand)."'" : "NULL").",";
		$sql .= " ".($this->device_model !== '' && $this->device_model !== null ? "'".$this->db->escape((string) $this->device_model)."'" : "NULL").",";
		$sql .= " ".($this->device_serial !== '' && $this->device_serial !== null ? "'".$this->db->escape((string) $this->device_serial)."'" : "NULL").",";
		$sql .= " '".$this->db->escape((string) $this->issue_description)."',";
		$sql .= " ".($this->accessories !== '' && $this->accessories !== null ? "'".$this->db->escape((string) $this->accessories)."'" : "NULL").",";
		$sql .= " ".($this->technical_report !== '' && $this->technical_report !== null ? "'".$this->db->escape((string) $this->technical_report)."'" : "NULL").",";
		$sql .= " '".$this->db->idate($this->date_start)."',";
		$sql .= " ".(!empty($this->date_end_planned) ? "'".$this->db->idate($this->date_end_planned)."'" : "NULL").",";
		$sql .= " ".(!empty($this->date_finish) ? "'".$this->db->idate($this->date_finish)."'" : "NULL").",";
		$sql .= " ".((float) price2num($this->advance_amount, 'MT')).",";
		$sql .= " ".((int) $this->fk_facture_advance > 0 ? (int) $this->fk_facture_advance : "NULL").",";
		$sql .= " ".((int) $this->fk_discount_advance > 0 ? (int) $this->fk_discount_advance : "NULL").",";
		$sql .= " ".((int) $this->fk_facture_final > 0 ? (int) $this->fk_facture_final : "NULL").",";
		$sql .= " ".((int) $this->fk_warehouse > 0 ? (int) $this->fk_warehouse : "NULL").",";
		$sql .= " ".((float) price2num($this->total_ht, 'MT')).",";
		$sql .= " ".((float) price2num($this->total_tva, 'MT')).",";
		$sql .= " ".((float) price2num($this->total_ttc, 'MT')).",";
		$sql .= " ".((int) $this->status).",";
		$sql .= " ".($this->pos_source !== '' && $this->pos_source !== null ? "'".$this->db->escape((string) $this->pos_source)."'" : "NULL").",";
		$sql .= " ".($this->note_public !== '' && $this->note_public !== null ? "'".$this->db->escape((string) $this->note_public)."'" : "NULL").",";
		$sql .= " ".($this->note_private !== '' && $this->note_private !== null ? "'".$this->db->escape((string) $this->note_private)."'" : "NULL").",";
		$sql .= " '".$this->db->idate($now)."',";
		$sql .= " ".((int) $user->id);
		$sql .= ")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -2;
		}

		$this->id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
		return $this->id;
	}

	/**
	 * Load order from database.
	 *
	 * @param int    $id  Row ID
	 * @param string $ref Order ref
	 * @return int        >0 if found, 0 if not found, <0 on error
	 */
	public function fetch($id, $ref = '')
	{
		$sql = "SELECT rowid, entity, ref, fk_soc, customer_name, customer_idprof, customer_phone, customer_address,";
		$sql .= " device_type, device_brand, device_model, device_serial, issue_description, accessories, technical_report,";
		$sql .= " date_start, date_end_planned, date_finish, advance_amount, fk_facture_advance, fk_discount_advance, fk_facture_final,";
		$sql .= " fk_warehouse, total_ht, total_tva, total_ttc, status, pos_source, note_public, note_private, datec, fk_user_creat, fk_user_modif";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE entity IN (".getEntity($this->element).")";
		if ((int) $id > 0) {
			$sql .= " AND rowid = ".((int) $id);
		} else {
			$sql .= " AND ref = '".$this->db->escape($ref)."'";
		}

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}

		$this->id = (int) $obj->rowid;
		$this->entity = (int) $obj->entity;
		$this->ref = (string) $obj->ref;
		$this->fk_soc = (int) $obj->fk_soc;
		$this->customer_name = (string) $obj->customer_name;
		$this->customer_idprof = (string) $obj->customer_idprof;
		$this->customer_phone = (string) $obj->customer_phone;
		$this->customer_address = (string) $obj->customer_address;
		$this->device_type = (string) $obj->device_type;
		$this->device_brand = (string) $obj->device_brand;
		$this->device_model = (string) $obj->device_model;
		$this->device_serial = (string) $obj->device_serial;
		$this->issue_description = (string) $obj->issue_description;
		$this->accessories = (string) $obj->accessories;
		$this->technical_report = (string) $obj->technical_report;
		$this->date_start = $this->db->jdate($obj->date_start);
		$this->date_end_planned = (!empty($obj->date_end_planned) ? $this->db->jdate($obj->date_end_planned) : 0);
		$this->date_finish = (!empty($obj->date_finish) ? $this->db->jdate($obj->date_finish) : 0);
		$this->advance_amount = (float) $obj->advance_amount;
		$this->fk_facture_advance = (int) $obj->fk_facture_advance;
		$this->fk_discount_advance = (int) $obj->fk_discount_advance;
		$this->fk_facture_final = (int) $obj->fk_facture_final;
		$this->fk_warehouse = (int) $obj->fk_warehouse;
		$this->total_ht = (float) $obj->total_ht;
		$this->total_tva = (float) $obj->total_tva;
		$this->total_ttc = (float) $obj->total_ttc;
		$this->status = (int) $obj->status;
		$this->pos_source = (string) $obj->pos_source;
		$this->note_public = (string) $obj->note_public;
		$this->note_private = (string) $obj->note_private;
		$this->datec = $this->db->jdate($obj->datec);
		$this->fk_user_creat = (int) $obj->fk_user_creat;
		$this->fk_user_modif = (int) $obj->fk_user_modif;

		$this->fetchLines();
		return 1;
	}

	/**
	 * Fetch lines of the repair order.
	 *
	 * @return int >=0 number of lines, <0 on error
	 */
	public function fetchLines()
	{
		$this->lines = array();

		$sql = "SELECT d.rowid, d.fk_order, d.fk_product, d.line_type, d.label, d.description,";
		$sql .= " d.qty, d.subprice, d.price_ttc, d.tva_tx, d.total_ht, d.total_tva, d.total_ttc,";
		$sql .= " d.fk_warehouse, d.stock_decremented, d.rang,";
		$sql .= " p.ref as product_ref, p.label as product_label, p.stock as product_stock";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element_line." as d";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p ON p.rowid = d.fk_product";
		$sql .= " WHERE d.fk_order = ".((int) $this->id);
		$sql .= " ORDER BY d.rang ASC, d.rowid ASC";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$line = new RepairOrderLine($this->db);
			$line->id = (int) $obj->rowid;
			$line->fk_order = (int) $obj->fk_order;
			$line->fk_product = (int) $obj->fk_product;
			$line->line_type = (int) $obj->line_type;
			$line->label = (string) $obj->label;
			$line->description = (string) $obj->description;
			$line->qty = (float) $obj->qty;
			$line->subprice = (float) $obj->subprice;
			$line->price_ttc = (float) $obj->price_ttc;
			$line->tva_tx = (float) $obj->tva_tx;
			$line->total_ht = (float) $obj->total_ht;
			$line->total_tva = (float) $obj->total_tva;
			$line->total_ttc = (float) $obj->total_ttc;
			$line->fk_warehouse = (int) $obj->fk_warehouse;
			$line->stock_decremented = (int) $obj->stock_decremented;
			$line->rang = (int) $obj->rang;
			$line->product_ref = (string) $obj->product_ref;
			$line->product_label = (string) $obj->product_label;
			$line->product_stock = (float) $obj->product_stock;
			$this->lines[] = $line;
		}
		return count($this->lines);
	}

	/**
	 * Update header fields of the repair order.
	 *
	 * @param User $user Current user
	 * @return int       >0 if OK, <0 if KO
	 */
	public function update($user)
	{
		// Sync customer data onto thirdparty if edited
		if ($this->fk_soc > 0) {
			$soc = new Societe($this->db);
			if ($soc->fetch($this->fk_soc) > 0) {
				$changed = false;
				if (!empty($this->customer_phone) && $soc->phone !== $this->customer_phone) {
					$soc->phone = $this->customer_phone;
					$changed = true;
				}
				if (!empty($this->customer_address) && $soc->address !== $this->customer_address) {
					$soc->address = $this->customer_address;
					$changed = true;
				}
				if (!empty($this->customer_idprof) && empty($soc->tva_intra)) {
					$soc->tva_intra = $this->customer_idprof;
					$soc->idprof1 = $this->customer_idprof;
					$changed = true;
				}
				if ($changed) {
					$soc->update($soc->id, $user);
				}
			}
		}

		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
		$sql .= " fk_soc = ".((int) $this->fk_soc).",";
		$sql .= " customer_name = '".$this->db->escape((string) $this->customer_name)."',";
		$sql .= " customer_idprof = ".($this->customer_idprof !== '' ? "'".$this->db->escape((string) $this->customer_idprof)."'" : "NULL").",";
		$sql .= " customer_phone = ".($this->customer_phone !== '' ? "'".$this->db->escape((string) $this->customer_phone)."'" : "NULL").",";
		$sql .= " customer_address = ".($this->customer_address !== '' ? "'".$this->db->escape((string) $this->customer_address)."'" : "NULL").",";
		$sql .= " device_type = '".$this->db->escape((string) $this->device_type)."',";
		$sql .= " device_brand = ".($this->device_brand !== '' ? "'".$this->db->escape((string) $this->device_brand)."'" : "NULL").",";
		$sql .= " device_model = ".($this->device_model !== '' ? "'".$this->db->escape((string) $this->device_model)."'" : "NULL").",";
		$sql .= " device_serial = ".($this->device_serial !== '' ? "'".$this->db->escape((string) $this->device_serial)."'" : "NULL").",";
		$sql .= " issue_description = '".$this->db->escape((string) $this->issue_description)."',";
		$sql .= " accessories = ".($this->accessories !== '' ? "'".$this->db->escape((string) $this->accessories)."'" : "NULL").",";
		$sql .= " technical_report = ".($this->technical_report !== '' ? "'".$this->db->escape((string) $this->technical_report)."'" : "NULL").",";
		$sql .= " date_start = '".$this->db->idate($this->date_start ? $this->date_start : dol_now())."',";
		$sql .= " date_end_planned = ".(!empty($this->date_end_planned) ? "'".$this->db->idate($this->date_end_planned)."'" : "NULL").",";
		$sql .= " date_finish = ".(!empty($this->date_finish) ? "'".$this->db->idate($this->date_finish)."'" : "NULL").",";
		$sql .= " advance_amount = ".((float) price2num($this->advance_amount, 'MT')).",";
		$sql .= " fk_facture_advance = ".((int) $this->fk_facture_advance > 0 ? (int) $this->fk_facture_advance : "NULL").",";
		$sql .= " fk_discount_advance = ".((int) $this->fk_discount_advance > 0 ? (int) $this->fk_discount_advance : "NULL").",";
		$sql .= " fk_facture_final = ".((int) $this->fk_facture_final > 0 ? (int) $this->fk_facture_final : "NULL").",";
		$sql .= " fk_warehouse = ".((int) $this->fk_warehouse > 0 ? (int) $this->fk_warehouse : "NULL").",";
		$sql .= " status = ".((int) $this->status).",";
		$sql .= " note_public = ".($this->note_public !== '' ? "'".$this->db->escape((string) $this->note_public)."'" : "NULL").",";
		$sql .= " note_private = ".($this->note_private !== '' ? "'".$this->db->escape((string) $this->note_private)."'" : "NULL").",";
		$sql .= " fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id);

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Delete repair order and its lines (only if not yet billed with final invoice).
	 *
	 * @param User $user Current user
	 * @return int       >0 if OK, <0 if KO
	 */
	public function delete($user)
	{
		$this->db->begin();
		$sql1 = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element_line." WHERE fk_order = ".((int) $this->id);
		if (!$this->db->query($sql1)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$sql2 = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element." WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql2)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -2;
		}
		$this->db->commit();
		return 1;
	}

	/**
	 * Add a spare part from stock or a labor/service line to the repair order.
	 *
	 * @param User   $user         Current user
	 * @param int    $fk_product   Product ID from llx_product (0 for free service/labor line)
	 * @param string $label        Line label (optional if $fk_product > 0)
	 * @param float  $qty          Quantity
	 * @param float  $price_ttc    Unit price TTC (if <= 0 and $fk_product > 0, uses product selling price)
	 * @param float  $tva_tx       VAT rate (if < 0 and $fk_product > 0, uses product VAT rate)
	 * @param int    $line_type    0 = Spare part (stock), 1 = Service/Labor
	 * @param int    $fk_warehouse Warehouse ID for stock decrement (optional)
	 * @param string $description  Additional description
	 * @return int                 >0 new line ID, <0 on error
	 */
	public function addLine($user, $fk_product, $label = '', $qty = 1.0, $price_ttc = 0.0, $tva_tx = -1.0, $line_type = self::LINE_TYPE_PART, $fk_warehouse = 0, $description = '')
	{
		$fk_product = (int) $fk_product;
		$qty = (float) ($qty > 0 ? $qty : 1.0);
		$price_ttc = (float) $price_ttc;

		if ($fk_product > 0) {
			$prod = new Product($this->db);
			if ($prod->fetch($fk_product) <= 0) {
				$this->error = 'ErrorProductNotFound';
				return -1;
			}
			if (trim($label) === '') {
				$label = $prod->ref.' - '.$prod->label;
			}
			if ($tva_tx < 0) {
				$tva_tx = (float) $prod->tva_tx;
			}
			if ($price_ttc <= 0) {
				if ((float) $prod->price_ttc > 0) {
					$price_ttc = (float) $prod->price_ttc;
				} else {
					$price_ttc = (float) $prod->price * (1 + ($tva_tx / 100.0));
				}
			}
			if ((int) $prod->type == Product::TYPE_SERVICE) {
				$line_type = self::LINE_TYPE_SERVICE;
			}
		} else {
			if (trim($label) === '') {
				$this->error = 'ErrorFieldRequired: label';
				return -1;
			}
			if ($tva_tx < 0) {
				$tva_tx = 0.0;
			}
		}

		if ($fk_warehouse <= 0) {
			$fk_warehouse = ((int) $this->fk_warehouse > 0 ? (int) $this->fk_warehouse : getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0));
		}

		$divisor = 1.0 + ($tva_tx / 100.0);
		$subprice = (float) price2num($price_ttc / $divisor, 'MU');
		$total_ttc = (float) price2num($price_ttc * $qty, 'MT');
		$total_ht = (float) price2num($total_ttc / $divisor, 'MT');
		$total_tva = (float) price2num($total_ttc - $total_ht, 'MT');

		$rang = count($this->lines) + 1;

		$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element_line." (";
		$sql .= "fk_order, fk_product, line_type, label, description, qty, subprice, price_ttc, tva_tx,";
		$sql .= " total_ht, total_tva, total_ttc, fk_warehouse, stock_decremented, rang";
		$sql .= ") VALUES (";
		$sql .= ((int) $this->id).",";
		$sql .= " ".($fk_product > 0 ? $fk_product : "NULL").",";
		$sql .= " ".((int) $line_type).",";
		$sql .= " '".$this->db->escape($label)."',";
		$sql .= " ".($description !== '' ? "'".$this->db->escape($description)."'" : "NULL").",";
		$sql .= " ".((float) $qty).",";
		$sql .= " ".((float) $subprice).",";
		$sql .= " ".((float) price2num($price_ttc, 'MU')).",";
		$sql .= " ".((float) $tva_tx).",";
		$sql .= " ".((float) $total_ht).",";
		$sql .= " ".((float) $total_tva).",";
		$sql .= " ".((float) $total_ttc).",";
		$sql .= " ".($fk_warehouse > 0 ? (int) $fk_warehouse : "NULL").",";
		$sql .= " 0,";
		$sql .= " ".((int) $rang);
		$sql .= ")";

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -2;
		}
		$lineid = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element_line);

		// Move status from RECEIVED to IN_PROGRESS automatically when parts/labor are added
		if ($this->status == self::STATUS_RECEIVED) {
			$this->status = self::STATUS_IN_PROGRESS;
			$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET status = ".((int) self::STATUS_IN_PROGRESS)." WHERE rowid = ".((int) $this->id));
		}

		$this->updateTotals();
		$this->fetchLines();

		return $lineid;
	}

	/**
	 * Delete a line from the repair order.
	 *
	 * @param User $user   Current user
	 * @param int  $lineid Line rowid
	 * @return int         >0 if OK, <0 if KO
	 */
	public function deleteLine($user, $lineid)
	{
		$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element_line;
		$sql .= " WHERE rowid = ".((int) $lineid)." AND fk_order = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->updateTotals();
		$this->fetchLines();
		return 1;
	}

	/**
	 * Recalculate order total_ht, total_tva, total_ttc from lines.
	 *
	 * @return int >0 if OK, <0 if KO
	 */
	public function updateTotals()
	{
		$sql = "SELECT COALESCE(SUM(total_ht), 0) as tht, COALESCE(SUM(total_tva), 0) as ttva, COALESCE(SUM(total_ttc), 0) as tttc";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element_line;
		$sql .= " WHERE fk_order = ".((int) $this->id);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->total_ht = (float) price2num($obj ? $obj->tht : 0, 'MT');
		$this->total_tva = (float) price2num($obj ? $obj->ttva : 0, 'MT');
		$this->total_ttc = (float) price2num($obj ? $obj->tttc : 0, 'MT');

		$sqlUp = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";
		$sqlUp .= " total_ht = ".((float) $this->total_ht).",";
		$sqlUp .= " total_tva = ".((float) $this->total_tva).",";
		$sqlUp .= " total_ttc = ".((float) $this->total_ttc);
		$sqlUp .= " WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sqlUp)) {
			$this->error = $this->db->lasterror();
			return -2;
		}
		return 1;
	}

	/**
	 * Return remaining balance to pay on the repair order (Total TTC minus Advance paid).
	 *
	 * @return float
	 */
	public function getRemainingToPay()
	{
		$rem = (float) $this->total_ttc - (float) $this->advance_amount;
		return ($rem > 0 ? (float) price2num($rem, 'MT') : 0.0);
	}

	/**
	 * Create (and optionally pay) the Advance / Deposit Invoice associated with this repair order.
	 * If $record_payment is true, validates the invoice, records the payment into $account_id,
	 * and creates the DiscountAbsolute credit so it can be linked/deducted on the final invoice.
	 * If $record_payment is false (e.g. operator wants to pay it via POSPlus multimoneda popup in TakePOS),
	 * creates the draft/validated invoice ready for POS payment.
	 *
	 * @param User   $user           Current user
	 * @param float  $amount_ttc     Advance amount in main currency
	 * @param string $paiement_code  Payment mode code (e.g. 'LIQ', 'CB')
	 * @param int    $account_id     Bank/cash account ID
	 * @param string $num_payment    Optional payment reference
	 * @param string $terminal       Optional TakePOS terminal number
	 * @param bool   $record_payment True to validate & record payment immediately
	 * @return int                   >0 Invoice ID, <0 on error
	 */
	public function createAdvanceInvoice($user, $amount_ttc, $paiement_code = 'LIQ', $account_id = 0, $num_payment = '', $terminal = '', $record_payment = true)
	{
		global $langs, $conf;

		$langs->loadLangs(array('bills', 'repairplus@repairplus'));
		$amount_ttc = (float) price2num($amount_ttc, 'MT');
		if ($amount_ttc <= 0) {
			$this->error = 'ErrorAmountMustBePositive';
			return -1;
		}

		if ((int) $this->fk_facture_advance > 0) {
			return (int) $this->fk_facture_advance;
		}

		$this->db->begin();

		$inv = new Facture($this->db);
		$inv->socid = (int) $this->fk_soc;
		$inv->type = Facture::TYPE_DEPOSIT;
		$inv->date = dol_now();
		$inv->note_public = $langs->transnoentities('RppTicketOrderRef').': '.$this->ref.' - '.$this->getDeviceSummary();
		if ($terminal !== '') {
			$inv->module_source = 'takepos';
			$inv->pos_source = (string) $terminal;
		}

		$facid = $inv->create($user);
		if ($facid <= 0) {
			$this->error = $inv->error;
			$this->errors = $inv->errors;
			$this->db->rollback();
			return -2;
		}

		$desc = $langs->transnoentities('RppAdvanceLineDesc', $this->ref, $this->getDeviceSummary());
		$resline = $inv->addline(
			$desc,
			$amount_ttc,
			1,
			0, // 0% tax on advance deposit line (or tax is broken down on final invoice)
			0,
			0,
			0,
			0,
			'',
			'',
			0,
			0,
			'',
			'TTC',
			$amount_ttc,
			Facture::TYPE_DEPOSIT
		);
		if ($resline < 0) {
			$this->error = $inv->error;
			$this->db->rollback();
			return -3;
		}

		// Link repair order and advance invoice in element_element
		$inv->add_object_linked($this->element, $this->id);

		if ($record_payment) {
			// If the selected bank account is in a foreign currency (e.g. VEF), set invoice multicurrency code BEFORE validating
			$term = ($terminal !== '' ? $terminal : ($this->pos_source ? $this->pos_source : '1'));
			$targetAccId = ($account_id > 0 ? (int) $account_id : repairplus_get_default_account($this->db, $paiement_code, $term));
			if (isModEnabled('bank') && isModEnabled('multicurrency') && $targetAccId > 0) {
				require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
				$accObj = new Account($this->db);
				if ($accObj->fetch($targetAccId) > 0 && !empty($accObj->currency_code) && $accObj->currency_code != $conf->currency) {
					$inv->setMulticurrencyCode($accObj->currency_code);
					$inv->fetch($facid);
				}
			}

			$resval = $inv->validate($user);
			if ($resval <= 0) {
				$this->error = $inv->error;
				$this->db->rollback();
				return -4;
			}

			// Record payment
			$payid = $this->recordInvoicePayment($user, $inv, $amount_ttc, $paiement_code, $targetAccId, $num_payment);
			if ($payid < 0) {
				$this->db->rollback();
				return -5;
			}
			$inv->setPaid($user);

			// Create future discount credit (DiscountAbsolute) from the paid deposit invoice if not already created
			$discid = $this->ensureAdvanceDiscount($user, $inv);
			if ($discid > 0) {
				$this->fk_discount_advance = $discid;
			}
		}

		$this->advance_amount = $amount_ttc;
		$this->fk_facture_advance = (int) $facid;
		if ($this->update($user) < 0) {
			$this->db->rollback();
			return -6;
		}

		$this->db->commit();
		return (int) $facid;
	}

	/**
	 * Ensure a DiscountAbsolute exists for a paid advance invoice so it can be applied to the final invoice.
	 *
	 * @param User    $user Current user
	 * @param Facture $inv  Advance invoice
	 * @return int          >0 Discount ID, 0 if none
	 */
	public function ensureAdvanceDiscount($user, $inv)
	{
		global $langs;
		$langs->load('repairplus@repairplus');

		if ((int) $this->fk_discount_advance > 0) {
			return (int) $this->fk_discount_advance;
		}
		// Check if Dolibarr already created a discount linked to this invoice source
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."societe_remise_except";
		$sql .= " WHERE fk_facture_source = ".((int) $inv->id)." AND fk_facture IS NULL AND fk_facture_line IS NULL";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$this->fk_discount_advance = (int) $obj->rowid;
			return (int) $obj->rowid;
		}

		$inv->fetch($inv->id);
		$disc = new DiscountAbsolute($this->db);
		$disc->description = $langs->transnoentities('RppAdvanceLineDesc', $this->ref, $this->getDeviceSummary());
		$disc->fk_soc = (int) $this->fk_soc;
		$disc->fk_facture_source = (int) $inv->id;
		$disc->amount_ht = (float) $inv->total_ht;
		$disc->amount_tva = (float) $inv->total_tva;
		$disc->amount_ttc = (float) $inv->total_ttc;
		$disc->tva_tx = 0;
		$disc->multicurrency_amount_ht = (float) ($inv->multicurrency_total_ht ? $inv->multicurrency_total_ht : $inv->total_ht);
		$disc->multicurrency_amount_tva = (float) ($inv->multicurrency_total_tva ? $inv->multicurrency_total_tva : $inv->total_tva);
		$disc->multicurrency_amount_ttc = (float) ($inv->multicurrency_total_ttc ? $inv->multicurrency_total_ttc : $inv->total_ttc);

		$discid = $disc->create($user);
		if ($discid > 0) {
			$this->fk_discount_advance = (int) $discid;
			return (int) $discid;
		}
		return 0;
	}

	/**
	 * Create Final Invoice with all attached spare parts and labor lines, apply the advance ticket
	 * discount, decrement spare-part stock from the warehouse, and optionally record the final payment.
	 *
	 * @param User   $user           Current user
	 * @param string $paiement_code  Payment mode code ('LIQ', 'CB', ...)
	 * @param int    $account_id     Bank/cash account ID
	 * @param float  $pay_amount     Amount paid now (defaults to remaining balance)
	 * @param string $num_payment    Optional payment reference
	 * @param string $terminal       Optional TakePOS terminal number
	 * @param bool   $record_payment True to validate invoice and record final payment immediately;
	 *                               False to leave as draft for TakePOS / POSPlus payment popup
	 * @return int                   >0 Final invoice ID, <0 on error
	 */
	public function createFinalInvoice($user, $paiement_code = 'LIQ', $account_id = 0, $pay_amount = -1.0, $num_payment = '', $terminal = '', $record_payment = true)
	{
		global $langs, $conf;

		$langs->loadLangs(array('bills', 'stocks', 'repairplus@repairplus'));
		$this->fetchLines();

		if (empty($this->lines)) {
			$this->error = 'RppNoLinesYet';
			return -1;
		}

		// If final invoice already exists, return it
		if ((int) $this->fk_facture_final > 0) {
			$existing = new Facture($this->db);
			if ($existing->fetch((int) $this->fk_facture_final) > 0) {
				return (int) $existing->id;
			}
		}

		$this->db->begin();

		$inv = new Facture($this->db);
		$inv->socid = (int) $this->fk_soc;
		$inv->type = Facture::TYPE_STANDARD;
		$inv->date = dol_now();
		$inv->note_public = $langs->transnoentities('RppTicketOrderRef').': '.$this->ref.' | '.$this->getDeviceSummary();
		if ($terminal !== '') {
			$inv->module_source = 'takepos';
			$inv->pos_source = (string) $terminal;
		}

		$facid = $inv->create($user);
		if ($facid <= 0) {
			$this->error = $inv->error;
			$this->errors = $inv->errors;
			$this->db->rollback();
			return -2;
		}

		// Link final invoice to repair order and to advance invoice if present
		$inv->add_object_linked($this->element, $this->id);
		if ((int) $this->fk_facture_advance > 0) {
			$inv->add_object_linked('facture', (int) $this->fk_facture_advance);
		}

		// Add spare parts and service lines to final invoice
		foreach ($this->lines as $line) {
			$prodType = ($line->line_type == self::LINE_TYPE_SERVICE ? Product::TYPE_SERVICE : Product::TYPE_PRODUCT);
			$fk_prod = ($line->fk_product > 0 ? (int) $line->fk_product : 0);
			$desc = $line->label.(!empty($line->description) ? "\n".$line->description : '');

			$resline = $inv->addline(
				$desc,
				$line->subprice,
				$line->qty,
				$line->tva_tx,
				0,
				0,
				$fk_prod,
				0,
				'',
				'',
				0,
				0,
				'',
				'TTC',
				$line->price_ttc,
				$prodType
			);
			if ($resline < 0) {
				$this->error = $inv->error;
				$this->db->rollback();
				return -3;
			}
		}

		// Apply Advance Ticket deduction if an advance was registered
		if ((int) $this->fk_facture_advance > 0 && (float) $this->advance_amount > 0) {
			$advInv = new Facture($this->db);
			if ($advInv->fetch((int) $this->fk_facture_advance) > 0) {
				// If advance invoice was paid, ensure discount exists and insert it into final invoice
				$discid = $this->ensureAdvanceDiscount($user, $advInv);
				$applied = false;
				if ($discid > 0) {
					$disc = new DiscountAbsolute($this->db);
					if ($disc->fetch($discid) > 0 && empty($disc->fk_facture) && empty($disc->fk_facture_line)) {
						$resDisc = $inv->insert_discount($discid);
						if ($resDisc > 0) {
							$applied = true;
						}
					}
				}
				if (!$applied) {
					// Fallback negative deduction line referencing the advance invoice
					$dedDesc = $langs->transnoentities('RppAdvanceDeductionDesc', $advInv->ref, $this->ref);
					$resDed = $inv->addline(
						$dedDesc,
						-$this->advance_amount,
						1,
						0,
						0,
						0,
						0,
						0,
						'',
						'',
						0,
						0,
						'',
						'TTC',
						-$this->advance_amount,
						Product::TYPE_SERVICE
					);
					if ($resDed < 0) {
						$this->error = $inv->error;
						$this->db->rollback();
						return -4;
					}
				}
			}
		} elseif ((float) $this->advance_amount > 0) {
			// Advance amount recorded without separate advance invoice: add deduction line
			$dedDesc = $langs->transnoentities('RppAdvanceDeductionDesc', $this->ref, $this->ref);
			$resDed = $inv->addline(
				$dedDesc,
				-$this->advance_amount,
				1,
				0,
				0,
				0,
				0,
				0,
				'',
				'',
				0,
				0,
				'',
				'TTC',
				-$this->advance_amount,
				Product::TYPE_SERVICE
			);
			if ($resDed < 0) {
				$this->error = $inv->error;
				$this->db->rollback();
				return -4;
			}
		}

		$inv->fetch($facid);

		// Decrement stock for spare parts
		$defaultWh = ((int) $this->fk_warehouse > 0 ? (int) $this->fk_warehouse : getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0));
		if ($record_payment) {
			$term = ($terminal !== '' ? $terminal : ($this->pos_source ? $this->pos_source : '1'));
			$targetAccId = ($account_id > 0 ? (int) $account_id : repairplus_get_default_account($this->db, $paiement_code, $term));
			if (isModEnabled('bank') && isModEnabled('multicurrency') && $targetAccId > 0) {
				require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
				$accObj = new Account($this->db);
				if ($accObj->fetch($targetAccId) > 0 && !empty($accObj->currency_code) && $accObj->currency_code != $conf->currency) {
					$inv->setMulticurrencyCode($accObj->currency_code);
					$inv->fetch($facid);
				}
			}

			$resval = $inv->validate($user, '', $defaultWh);
			if ($resval <= 0) {
				$this->error = $inv->error;
				$this->db->rollback();
				return -5;
			}
			$inv->fetch($facid);

			// If Dolibarr's native STOCK_CALCULATE_ON_BILL is not active, decrement spare parts stock explicitly
			$this->decrementSparePartsStock($user, $defaultWh);

			$remainToPay = (float) price2num($inv->getRemainToPay(), 'MT');
			$amountToPay = ($pay_amount >= 0 ? (float) price2num($pay_amount, 'MT') : $remainToPay);

			if ($amountToPay > 0) {
				$payid = $this->recordInvoicePayment($user, $inv, $amountToPay, $paiement_code, $targetAccId, $num_payment);
				if ($payid < 0) {
					$this->db->rollback();
					return -6;
				}
			}

			$inv->fetch($facid);
			if ((float) price2num($inv->getRemainToPay(), 'MT') <= 0.01) {
				$inv->setPaid($user);
			}

			$this->status = self::STATUS_DELIVERED;
			$this->date_finish = dol_now();
		} else {
			// When sending draft invoice to TakePOS / POSPlus, decrement spare parts stock if not handled by STOCK_CALCULATE_ON_BILL
			$this->decrementSparePartsStock($user, $defaultWh);
			$this->status = self::STATUS_READY;
		}

		$this->fk_facture_final = (int) $facid;
		if ($this->update($user) < 0) {
			$this->db->rollback();
			return -7;
		}

		$this->db->commit();
		return (int) $facid;
	}

	/**
	 * Decrement stock for spare part lines that haven't been decremented yet when STOCK_CALCULATE_ON_BILL is off.
	 *
	 * @param User $user      Current user
	 * @param int  $defaultWh Default warehouse ID
	 * @return int            >=0 number of movements
	 */
	public function decrementSparePartsStock($user, $defaultWh = 0)
	{
		if (!isModEnabled('stock')) {
			return 0;
		}
		$nativeBillStock = getDolGlobalInt('STOCK_CALCULATE_ON_BILL');
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
		$mvt = new MouvementStock($this->db);
		$mvt->setOrigin($this->element, $this->id);

		$count = 0;
		foreach ($this->lines as $line) {
			if ((int) $line->fk_product <= 0 || (int) $line->stock_decremented == 1) {
				continue;
			}
			$wh = ((int) $line->fk_warehouse > 0 ? (int) $line->fk_warehouse : (int) $defaultWh);
			if ($wh <= 0) {
				// Pick first open warehouse if none configured
				$whList = repairplus_get_warehouses($this->db);
				if (!empty($whList)) {
					reset($whList);
					$wh = (int) key($whList);
				}
			}
			if ($wh > 0 && !$nativeBillStock) {
				$labelMvt = 'Orden de Reparación '.$this->ref.' ('.$this->getDeviceSummary().')';
				$resMvt = $mvt->livraison($user, (int) $line->fk_product, $wh, (float) $line->qty, (float) $line->subprice, $labelMvt);
				if ($resMvt > 0) {
					$count++;
				}
			}
			$this->db->query("UPDATE ".MAIN_DB_PREFIX.$this->table_element_line." SET stock_decremented = 1, fk_warehouse = ".($wh > 0 ? (int) $wh : "NULL")." WHERE rowid = ".((int) $line->id));
			$line->stock_decremented = 1;
		}
		return $count;
	}

	/**
	 * Record a customer payment on a validated invoice and write bank transaction.
	 * Supports bank accounts in both the main currency (USD) and foreign currency (e.g. VEF/Bs).
	 *
	 * @param User    $user          Current user
	 * @param Facture $inv           Validated invoice
	 * @param float   $amount        Amount in main currency
	 * @param string  $paiement_code Payment mode code ('LIQ', 'CB', 'LIQBS', 'PM', ...)
	 * @param int     $account_id    Bank account ID
	 * @param string  $num_payment   Payment reference
	 * @return int                   >0 Payment ID, <0 on error
	 */
	public function recordInvoicePayment($user, $inv, $amount, $paiement_code = 'LIQ', $account_id = 0, $num_payment = '')
	{
		global $conf;

		$amount = (float) price2num($amount, 'MT');
		if ($amount <= 0) {
			return 0;
		}
		if (empty($paiement_code)) {
			$paiement_code = 'LIQ';
		}

		$payTypeId = (int) dol_getIdFromCode($this->db, $paiement_code, 'c_paiement', 'code', 'id', 1);
		if ($payTypeId <= 0) {
			$payTypeId = (int) dol_getIdFromCode($this->db, 'LIQ', 'c_paiement', 'code', 'id', 1);
		}

		if ($account_id <= 0 && isModEnabled('bank')) {
			$account_id = repairplus_get_default_account($this->db, $paiement_code, $this->pos_source ? $this->pos_source : '1');
		}

		$bankCurrency = $conf->currency;
		if (isModEnabled('bank') && $account_id > 0) {
			require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
			$acc = new Account($this->db);
			if ($acc->fetch($account_id) > 0 && !empty($acc->currency_code)) {
				$bankCurrency = $acc->currency_code;
			}
		}

		$inv->fetch($inv->id);
		$invCurrency = (!empty($inv->multicurrency_code) ? $inv->multicurrency_code : $conf->currency);
		$invRate = ((float) $inv->multicurrency_tx > 0 ? (float) $inv->multicurrency_tx : 1.0);
		$payInForeign = (isModEnabled('multicurrency') && $bankCurrency != $conf->currency && $bankCurrency == $invCurrency && $invRate > 0);

		$paiement = new Paiement($this->db);
		$paiement->datepaye = dol_now();
		$paiement->fk_account = (int) $account_id;
		if ($payInForeign) {
			$amountMc = (float) price2num($amount * $invRate, 'MT');
			$paiement->amounts = array();
			$paiement->multicurrency_amounts = array($inv->id => $amountMc);
			$paiement->multicurrency_code = array($inv->id => $invCurrency);
			$paiement->multicurrency_tx = array($inv->id => $invRate);
		} else {
			$paiement->amounts = array($inv->id => $amount);
			$paiement->multicurrency_amounts = array();
		}
		$paiement->paiementid = $payTypeId;
		$paiement->paiementcode = $paiement_code;
		$paiement->num_payment = (string) $num_payment;

		$payid = $paiement->create($user, 1);
		if ($payid <= 0) {
			$this->error = $paiement->error;
			$this->errors = $paiement->errors;
			return -1;
		}

		if (isModEnabled('bank') && $account_id > 0) {
			$resbank = repairplus_add_payment_to_bank($this->db, $paiement, $user, $account_id);
			if ($resbank < 0) {
				$this->error = $paiement->error;
				$this->errors = $paiement->errors;
				return -2;
			}
		}

		return (int) $payid;
	}

	/**
	 * Return human-readable summary of the device (Type | Brand | Model | S/N).
	 *
	 * @return string
	 */
	public function getDeviceSummary()
	{
		$parts = array_filter(array_map('trim', array(
			$this->device_type,
			$this->device_brand,
			$this->device_model,
			($this->device_serial ? 'S/N: '.$this->device_serial : '')
		)));
		return implode(' ', $parts);
	}

	/**
	 * Return HTML badge for order status.
	 *
	 * @param int $mode 0=long label, 1=short, 5=badge
	 * @return string
	 */
	public function getLibStatut($mode = 5)
	{
		return self::LibStatut($this->status, $mode);
	}

	/**
	 * Return status label or badge for a given status code.
	 *
	 * @param int $status Status code
	 * @param int $mode   Display mode
	 * @return string
	 */
	public static function LibStatut($status, $mode = 5)
	{
		global $langs;
		$langs->load('repairplus@repairplus');

		$label = '';
		$statusType = 'status0';
		switch ((int) $status) {
			case self::STATUS_RECEIVED:
				$label = $langs->trans('RppStatusReceived');
				$statusType = 'status1';
				break;
			case self::STATUS_IN_PROGRESS:
				$label = $langs->trans('RppStatusInProgress');
				$statusType = 'status4';
				break;
			case self::STATUS_READY:
				$label = $langs->trans('RppStatusReady');
				$statusType = 'status2';
				break;
			case self::STATUS_DELIVERED:
				$label = $langs->trans('RppStatusDelivered');
				$statusType = 'status6';
				break;
			case self::STATUS_CANCELED:
				$label = $langs->trans('RppStatusCanceled');
				$statusType = 'status9';
				break;
		}
		if ($mode == 0 || $mode == 1) {
			return $label;
		}
		return dolGetStatus($label, $label, '', $statusType, $mode);
	}
}

/**
 * Class RepairOrderLine
 */
class RepairOrderLine extends CommonObjectLine
{
	/** @var int */
	public $id;
	/** @var int */
	public $fk_order;
	/** @var int */
	public $fk_product;
	/** @var int */
	public $line_type;
	/** @var string */
	public $label;
	/** @var string */
	public $description;
	/** @var float */
	public $qty;
	/** @var float */
	public $subprice;
	/** @var float */
	public $price_ttc;
	/** @var float */
	public $tva_tx;
	/** @var float */
	public $total_ht;
	/** @var float */
	public $total_tva;
	/** @var float */
	public $total_ttc;
	/** @var int */
	public $fk_warehouse;
	/** @var int */
	public $stock_decremented;
	/** @var int */
	public $rang;
	/** @var string */
	public $product_ref;
	/** @var string */
	public $product_label;
	/** @var float */
	public $product_stock;
}
