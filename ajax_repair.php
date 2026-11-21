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
 * \file    repairplus/ajax_repair.php
 * \ingroup repairplus
 * \brief   AJAX endpoints for RepairPlus:
 *          - action=customer_info : get name, idprof, phone, address of a selected Societe
 *          - action=search_customer : search customers by name or tax ID
 *          - action=product_info  : get price, vat rate, and stock of a selected Product
 *          - action=search_products : search stock spare parts / services by ref or label
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

header('Content-Type: application/json; charset=UTF-8');

if (!$user->hasRight('repairplus', 'order', 'read') && !$user->hasRight('takepos', 'run')) {
	print json_encode(array('error' => 'Access forbidden'));
	exit;
}

$action = GETPOST('action', 'aZ09');

if ($action == 'customer_info') {
	$socid = GETPOSTINT('socid');
	$soc = new Societe($db);
	if ($socid > 0 && $soc->fetch($socid) > 0) {
		print json_encode(array(
			'id' => (int) $soc->id,
			'name' => (string) $soc->name,
			'idprof' => (string) ($soc->tva_intra ? $soc->tva_intra : $soc->idprof1),
			'phone' => (string) ($soc->phone ? $soc->phone : $soc->phone_mobile),
			'address' => (string) trim($soc->address.($soc->town ? ', '.$soc->town : ''), ', '),
		));
	} else {
		print json_encode(array('error' => 'Not found'));
	}
	exit;
}

if ($action == 'search_customer') {
	$q = trim((string) GETPOST('q', 'alphanohtml'));
	$items = array();
	$sql = "SELECT rowid, nom, siren, tva_intra, phone, address, town";
	$sql .= " FROM ".MAIN_DB_PREFIX."societe";
	$sql .= " WHERE entity IN (".getEntity('societe').")";
	if ($q !== '') {
		$esc = $db->escape($q);
		$sql .= " AND (nom LIKE '%".$esc."%' OR siren LIKE '%".$esc."%' OR tva_intra LIKE '%".$esc."%' OR phone LIKE '%".$esc."%')";
	}
	$sql .= " ORDER BY nom ASC LIMIT 25";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$idprof = ($obj->tva_intra ? $obj->tva_intra : $obj->siren);
			$items[] = array(
				'id' => (int) $obj->rowid,
				'name' => (string) $obj->nom,
				'idprof' => (string) $idprof,
				'phone' => (string) $obj->phone,
				'address' => (string) trim($obj->address.($obj->town ? ', '.$obj->town : ''), ', '),
			);
		}
	}
	print json_encode(array('items' => $items));
	exit;
}

if ($action == 'product_info') {
	$prodid = GETPOSTINT('fk_product');
	$prod = new Product($db);
	if ($prodid > 0 && $prod->fetch($prodid) > 0) {
		$tva = (float) $prod->tva_tx;
		$pttc = ((float) $prod->price_ttc > 0 ? (float) $prod->price_ttc : (float) $prod->price * (1 + ($tva / 100.0)));
		print json_encode(array(
			'id' => (int) $prod->id,
			'ref' => (string) $prod->ref,
			'label' => (string) ($prod->ref.' - '.$prod->label),
			'price_ttc' => (float) price2num($pttc, 'MU'),
			'tva_tx' => (float) price2num($tva, 'MU'),
			'stock' => (float) $prod->stock_reel,
			'type' => (int) $prod->type,
		));
	} else {
		print json_encode(array('error' => 'Not found'));
	}
	exit;
}

if ($action == 'search_products') {
	$q = trim((string) GETPOST('q', 'alphanohtml'));
	$items = array();
	$sql = "SELECT rowid, ref, label, price, price_ttc, tva_tx, stock, fk_product_type";
	$sql .= " FROM ".MAIN_DB_PREFIX."product";
	$sql .= " WHERE entity IN (".getEntity('product').") AND tosell = 1";
	if ($q !== '') {
		$esc = $db->escape($q);
		$sql .= " AND (ref LIKE '%".$esc."%' OR label LIKE '%".$esc."%' OR barcode LIKE '%".$esc."%')";
	}
	$sql .= " ORDER BY fk_product_type ASC, ref ASC LIMIT 40";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$tva = (float) $obj->tva_tx;
			$pttc = ((float) $obj->price_ttc > 0 ? (float) $obj->price_ttc : (float) $obj->price * (1 + ($tva / 100.0)));
			$items[] = array(
				'id' => (int) $obj->rowid,
				'ref' => (string) $obj->ref,
				'label' => (string) $obj->label,
				'full_label' => (string) ($obj->ref.' - '.$obj->label),
				'price_ttc' => (float) price2num($pttc, 'MU'),
				'tva_tx' => (float) price2num($tva, 'MU'),
				'stock' => (float) $obj->stock,
				'type' => (int) $obj->fk_product_type,
			);
		}
	}
	print json_encode(array('items' => $items));
	exit;
}

print json_encode(array('error' => 'Unknown action'));
$db->close();
