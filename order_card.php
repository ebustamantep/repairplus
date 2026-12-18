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
 * \file    repairplus/order_card.php
 * \ingroup repairplus
 * \brief   Card of a Repair Service Order:
 *          1. Customer registration/selection (Name, Identification, Phone, Address)
 *          2. Device details (Type, Brand, Model, Serial, Issue, Accessories)
 *          3. Date range (Start date, Planned end date) & Review Advance payment
 *          4. Spare parts from stock & Labor lines
 *          5. Final Invoice & Payment + Thermal Tickets (80mm / 58mm)
 */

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
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/repairplus/lib/repairplus.lib.php');
dol_include_once('/repairplus/class/repairorder.class.php');

$langs->loadLangs(array('companies', 'products', 'bills', 'stocks', 'repairplus@repairplus'));

if (!$user->hasRight('repairplus', 'order', 'read')) {
	accessforbidden();
}
$permtowrite = $user->hasRight('repairplus', 'order', 'write');
$permtodelete = $user->hasRight('repairplus', 'order', 'delete');

$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$cancel = GETPOST('cancel', 'alpha');
$socid = GETPOSTINT('socid');

$object = new RepairOrder($db);
if ($id > 0) {
	if ($object->fetch($id) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
} elseif ($action != 'create' && $action != 'add') {
	header('Location: '.dol_buildpath('/repairplus/order_list.php', 1));
	exit;
}

/*
 * Actions
 */

if ($cancel) {
	if ($action == 'add') {
		header('Location: '.dol_buildpath('/repairplus/order_list.php', 1));
		exit;
	}
	$action = '';
}

// Create new repair order (+ optional advance invoice & payment)
if ($action == 'add' && $permtowrite) {
	$createProfileCfg = repairplus_get_profile_config('', $langs);
	$selSocId = GETPOSTINT('fk_soc');
	$custName = trim((string) GETPOST('customer_name', 'alphanohtml'));
	$custIdProf = trim((string) GETPOST('customer_idprof', 'alphanohtml'));
	$custPhone = trim((string) GETPOST('customer_phone', 'alphanohtml'));
	$custAddress = trim((string) GETPOST('customer_address', 'alphanohtml'));

	$object->business_profile = (string) $createProfileCfg['code'];
	$object->device_type = trim((string) GETPOST('device_type', 'alphanohtml'));
	$object->device_brand = trim((string) GETPOST('device_brand', 'alphanohtml'));
	$object->device_model = trim((string) GETPOST('device_model', 'alphanohtml'));
	$object->device_serial = trim((string) GETPOST('device_serial', 'alphanohtml'));
	$object->setProfileDataArray(repairplus_collect_profile_post($createProfileCfg));
	$object->issue_description = trim((string) GETPOST('issue_description', 'alphanohtml'));
	$object->accessories = trim((string) GETPOST('accessories', 'alphanohtml'));
	$object->technical_report = trim((string) GETPOST('technical_report', 'alphanohtml'));

	$dtStart = repairplus_getpost_datetime('date_start');
	$dtEnd = repairplus_getpost_datetime('date_end_planned');
	$object->date_start = ($dtStart > 0 ? $dtStart : dol_now());
	$object->date_end_planned = ($dtEnd > 0 ? $dtEnd : 0);
	$object->fk_warehouse = GETPOSTINT('fk_warehouse');
	$object->note_public = trim((string) GETPOST('note_public', 'alphanohtml'));

	$advAmount = (float) price2num(GETPOST('advance_amount', 'alpha'), 'MT');
	$payMode = GETPOST('paiement_code', 'aZ09');
	$bankAccId = GETPOSTINT('account_id');
	$payRef = trim((string) GETPOST('num_payment', 'alphanohtml'));

	$db->begin();
	$resSoc = $object->resolveOrCreateCustomer($user, $custName, $custIdProf, $custPhone, $custAddress, $selSocId);
	if ($resSoc <= 0) {
		$db->rollback();
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
		$action = 'create';
	} else {
		$newId = $object->create($user);
		if ($newId <= 0) {
			$db->rollback();
			setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
			$action = 'create';
		} else {
			$advOk = true;
			if ($advAmount > 0) {
				$advFacId = $object->createAdvanceInvoice($user, $advAmount, $payMode, $bankAccId, $payRef, '', true);
				if ($advFacId <= 0) {
					$advOk = false;
					setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
				}
			}
			if ($advOk) {
				$db->commit();
				setEventMessages($langs->trans('RppMsgOrderCreated', $object->ref), null, 'mesgs');
				header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
				exit;
			} else {
				$db->rollback();
				$action = 'create';
			}
		}
	}
}

// Update header / technical report / status
if ($action == 'update' && $permtowrite && $object->id > 0) {
	$editProfileCfg = repairplus_get_profile_config($object->business_profile, $langs);
	$object->customer_name = trim((string) GETPOST('customer_name', 'alphanohtml'));
	$object->customer_idprof = trim((string) GETPOST('customer_idprof', 'alphanohtml'));
	$object->customer_phone = trim((string) GETPOST('customer_phone', 'alphanohtml'));
	$object->customer_address = trim((string) GETPOST('customer_address', 'alphanohtml'));
	$object->device_type = trim((string) GETPOST('device_type', 'alphanohtml'));
	$object->device_brand = trim((string) GETPOST('device_brand', 'alphanohtml'));
	$object->device_model = trim((string) GETPOST('device_model', 'alphanohtml'));
	$object->device_serial = trim((string) GETPOST('device_serial', 'alphanohtml'));
	$mergedExtra = array_merge($object->getProfileDataArray(), repairplus_collect_profile_post($editProfileCfg));
	$object->setProfileDataArray($mergedExtra);
	$object->issue_description = trim((string) GETPOST('issue_description', 'alphanohtml'));
	$object->accessories = trim((string) GETPOST('accessories', 'alphanohtml'));
	$object->technical_report = trim((string) GETPOST('technical_report', 'alphanohtml'));
	if (GETPOSTISSET('fk_user_tech')) {
		$object->fk_user_tech = GETPOSTINT('fk_user_tech');
	}
	$dtStart = repairplus_getpost_datetime('date_start');
	$dtEnd = repairplus_getpost_datetime('date_end_planned');
	if ($dtStart > 0) {
		$object->date_start = $dtStart;
	}
	$object->date_end_planned = ($dtEnd > 0 ? $dtEnd : 0);
	$object->fk_warehouse = GETPOSTINT('fk_warehouse');

	if ($object->update($user) > 0) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	} else {
		setEventMessages($object->error, $object->errors, 'errors');
	}
}

// Change status
if ($action == 'setstatus' && $permtowrite && $object->id > 0) {
	$newStatus = GETPOSTINT('status');
	$object->status = $newStatus;
	if ($object->update($user) > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	}
}

// Register advance payment on existing order (if not registered at creation)
if ($action == 'register_advance' && $permtowrite && $object->id > 0 && (int) $object->order_kind === RepairOrder::KIND_STANDARD && !in_array((int) $object->status, array(RepairOrder::STATUS_DELIVERED, RepairOrder::STATUS_CANCELED), true)) {
	$advAmount = (float) price2num(GETPOST('advance_amount', 'alpha'), 'MT');
	$payMode = GETPOST('paiement_code', 'aZ09');
	$bankAccId = GETPOSTINT('account_id');
	$payRef = trim((string) GETPOST('num_payment', 'alphanohtml'));

	$advFacId = $object->createAdvanceInvoice($user, $advAmount, $payMode, $bankAccId, $payRef, '', true);
	if ($advFacId > 0) {
		$advInv = new Facture($db);
		$advInv->fetch($advFacId);
		setEventMessages($langs->trans('RppMsgAdvanceCreated', $advInv->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
	}
}

// Add spare part from stock or service line
if ($action == 'addline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
	$fk_product = GETPOSTINT('fk_product');
	$line_type = GETPOSTINT('line_type');
	$label = trim((string) GETPOST('label', 'alphanohtml'));
	$qty = (float) price2num(GETPOST('qty', 'alpha'), 'MS');
	$price_ttc = (float) price2num(GETPOST('price_ttc', 'alpha'), 'MU');
	$tva_tx = (GETPOST('tva_tx', 'alpha') !== '' ? (float) price2num(GETPOST('tva_tx', 'alpha'), 'MU') : -1.0);
	$fk_wh = GETPOSTINT('line_warehouse');
	$cost_bearer = GETPOST('cost_bearer', 'aZ09');
	$fk_user_tech = GETPOSTINT('fk_user_tech');

	$resLine = $object->addLine($user, $fk_product, $label, $qty, $price_ttc, $tva_tx, $line_type, $fk_wh, '', $cost_bearer, $fk_user_tech);
	if ($resLine > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), null, 'errors');
	}
}

// Update cost bearer on an existing line
if ($action == 'updatelinebearer' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
	$lineid = GETPOSTINT('lineid');
	$cost_bearer = GETPOST('cost_bearer', 'aZ09');
	$fk_user_tech = GETPOSTINT('fk_user_tech');
	if ($object->updateLineCostBearer($user, $lineid, $cost_bearer, $fk_user_tech) > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), null, 'errors');
	}
}

// Delete line
if ($action == 'deleteline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
	$lineid = GETPOSTINT('lineid');
	if ($object->deleteLine($user, $lineid) > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	}
}

// Close zero-charge warranty / post-delivery order without creating a $0 Facture
if ($action == 'close_warranty_zero' && $permtowrite && $object->id > 0) {
	$resClose = $object->closeWarrantyWithoutInvoice($user);
	if ($resClose > 0) {
		setEventMessages($langs->trans('RppMsgWarrantyClosedZero', $object->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&autoprint_warranty=1');
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
	}
}

// Open linked warranty / post-delivery order from a delivered order
if ($action == 'create_warranty' && $permtowrite && $object->id > 0) {
	$curKm = GETPOSTINT('current_km');
	$wIssue = trim((string) GETPOST('warranty_issue', 'alphanohtml'));
	$defBearer = GETPOST('default_cost_bearer', 'aZ09');
	$techId = GETPOSTINT('fk_user_tech');

	$newGarId = $object->createWarrantyOrder($user, $wIssue, $curKm, $defBearer, $techId);
	if ($newGarId > 0) {
		$garObj = new RepairOrder($db);
		$garObj->fetch($newGarId);
		setEventMessages($langs->trans('RppMsgWarrantyCreated', $garObj->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $newGarId));
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
	}
}

// Finalize, generate Final Invoice, deduct advance & spare parts stock, and record final payment
if ($action == 'finalize_bill' && $permtowrite && $object->id > 0) {
	if (GETPOSTISSET('warranty_days')) {
		$object->warranty_days = max(0, GETPOSTINT('warranty_days'));
	}
	if (GETPOSTISSET('warranty_km')) {
		$object->warranty_km = max(0, GETPOSTINT('warranty_km'));
	}
	if (GETPOST('delivery_odometer_km', 'alpha') !== '') {
		$object->odometer_km = max(0, GETPOSTINT('delivery_odometer_km'));
	}
	$payMode = GETPOST('final_paiement_code', 'aZ09');
	$bankAccId = GETPOSTINT('final_account_id');
	$payAmount = (GETPOST('final_pay_amount', 'alpha') !== '' ? (float) price2num(GETPOST('final_pay_amount', 'alpha'), 'MT') : -1.0);
	$payRef = trim((string) GETPOST('final_num_payment', 'alphanohtml'));

	$finalFacId = $object->createFinalInvoice($user, $payMode, $bankAccId, $payAmount, $payRef, '', true);
	if ($finalFacId > 0) {
		$fInv = new Facture($db);
		$fInv->fetch($finalFacId);
		setEventMessages($langs->trans('RppMsgFinalInvoiceCreated', $fInv->ref), null, 'mesgs');
		$printParam = ((int) $object->order_kind !== RepairOrder::KIND_STANDARD ? 'autoprint_warranty=1' : 'autoprint_invoice=1');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&'.$printParam);
		exit;
	} elseif ($finalFacId === 0) {
		setEventMessages($langs->trans('RppMsgWarrantyClosedZero', $object->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&autoprint_warranty=1');
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
	}
}

// Delete order
if ($action == 'delete' && $permtodelete && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final) && empty($object->fk_facture_advance) && count($object->fetchChildWarrantyOrders()) === 0) {
	if ($object->delete($user) > 0) {
		header('Location: '.dol_buildpath('/repairplus/order_list.php', 1));
		exit;
	}
}

$form = new Form($db);
$posPaymentModes = repairplus_get_pos_payment_modes($db);
$paymentModes = repairplus_get_payment_modes($db);
$bankAccounts = repairplus_get_bank_accounts($db);
$warehouses = repairplus_get_warehouses($db);
$defaultAccId = repairplus_get_default_account($db, 'LIQ', '1');
$defaultWhId = ((int) $object->fk_warehouse > 0 ? (int) $object->fk_warehouse : getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0));
if ($defaultWhId <= 0 && !empty($warehouses)) {
	reset($warehouses);
	$defaultWhId = (int) key($warehouses);
}

$costBearers = repairplus_get_cost_bearers($langs);
$internalUsers = repairplus_get_internal_users($db);

$ajaxUrl = dol_buildpath('/repairplus/ajax_repair.php', 1);
$ticketUrl = dol_buildpath('/repairplus/ticket.php', 1);

llxHeader('', $langs->trans('RppTabOrderCard'));
?>
<style>
.rpp-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
@media (max-width: 900px) { .rpp-grid { grid-template-columns: 1fr; } }
.rpp-card { background: #fff; border: 1px solid #d0d7de; border-radius: 6px; padding: 14px 16px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); }
.rpp-card h3 { margin: 0 0 12px 0; padding-bottom: 6px; border-bottom: 2px solid #0d6efd; font-size: 1.05em; color: #1e293b; }
.rpp-summary-box { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px 16px; }
.rpp-summary-row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 1.02em; }
.rpp-summary-row.total { border-top: 2px solid #334155; margin-top: 6px; padding-top: 8px; font-weight: bold; font-size: 1.2em; color: #0f172a; }
.rpp-summary-row.advance { color: #0284c7; font-weight: 600; }
.rpp-summary-row.remain { color: #15803d; font-weight: bold; font-size: 1.25em; }
.rpp-ac-results { position: absolute; top: 100%; left: 0; z-index: 9999; background: #fff; border: 1px solid #64748b; border-radius: 4px; max-height: 240px; overflow-y: auto; min-width: 340px; width: 100%; box-shadow: 0 6px 16px rgba(0,0,0,0.18); display: none; }
.rpp-ac-item { padding: 6px 10px; cursor: pointer; border-bottom: 1px solid #f1f5f9; font-size: 12.5px; }
.rpp-ac-item:hover { background: #eff6ff; }
</style>

<?php
if ($action == 'create') {
	// ============================================================
	// CREATE NEW REPAIR SERVICE ORDER VIEW
	// ============================================================
	$preSoc = new Societe($db);
	if ($socid > 0 && $preSoc->fetch($socid) > 0) {
		$object->fk_soc = $preSoc->id;
		$object->customer_name = $preSoc->name;
		$object->customer_idprof = ($preSoc->tva_intra ? $preSoc->tva_intra : $preSoc->idprof1);
		$object->customer_phone = $preSoc->phone;
		$object->customer_address = $preSoc->address;
	}

	$linkback = '<a href="'.dol_buildpath('/repairplus/order_list.php', 1).'">'.$langs->trans('BackToList').'</a>';
	print load_fiche_titre($langs->trans('RppMenuNewOrder'), $linkback, 'fa-tools');

	print '<form method="post" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="add">';

	print '<div class="rpp-grid">';

	// 1. Customer Card
	print '<div class="rpp-card">';
	print '<h3><span class="fa fa-user paddingrightonly"></span>'.$langs->trans('RppCustomerSection').'</h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('RppExistingCustomer').'</td><td>';
	print img_picto('', 'company', 'class="pictofixedwidth"');
	print $form->select_company((int) $object->fk_soc, 'fk_soc', '', 'SelectThirdParty', 0, 0, array(), 0, 'minwidth250 maxwidth400');
	print '</td></tr>';
	print '<tr><td class="fieldrequired">'.$langs->trans('RppCustomerName').'</td><td><input type="text" name="customer_name" id="rpp_customer_name" class="flat minwidth250" required value="'.dol_escape_htmltag((string) $object->customer_name).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerIdProf').'</td><td><input type="text" name="customer_idprof" id="rpp_customer_idprof" class="flat minwidth200" placeholder="V-12345678 / J-..." value="'.dol_escape_htmltag((string) $object->customer_idprof).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerPhone').'</td><td><input type="text" name="customer_phone" id="rpp_customer_phone" class="flat minwidth200" value="'.dol_escape_htmltag((string) $object->customer_phone).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerAddress').'</td><td><textarea name="customer_address" id="rpp_customer_address" class="flat minwidth250" rows="2">'.dol_escape_htmltag((string) $object->customer_address).'</textarea></td></tr>';
	print '</table>';
	print '</div>';

	// 2. Device / Vehicle Card (Profile-aware)
	$createProfile = repairplus_get_profile_config('', $langs);
	print '<div class="rpp-card">';
	print '<h3><span class="fa '.dol_escape_htmltag($createProfile['icon']).' paddingrightonly"></span>'.dol_escape_htmltag($createProfile['section_title']).' <span class="small opacitymedium">('.dol_escape_htmltag($createProfile['label']).')</span></h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefieldcreate fieldrequired">'.dol_escape_htmltag($createProfile['fields']['device_type']['label']).'</td><td><input type="text" name="device_type" class="flat minwidth200" required placeholder="'.dol_escape_htmltag($createProfile['fields']['device_type']['placeholder']).'" value="'.dol_escape_htmltag((string) $object->device_type).'"></td></tr>';
	print '<tr><td>'.dol_escape_htmltag($createProfile['fields']['device_brand']['label']).' / '.dol_escape_htmltag($createProfile['fields']['device_model']['label']).'</td><td>';
	print '<input type="text" name="device_brand" class="flat maxwidth125" placeholder="'.dol_escape_htmltag($createProfile['fields']['device_brand']['placeholder']).'" value="'.dol_escape_htmltag((string) $object->device_brand).'"> ';
	print '<input type="text" name="device_model" class="flat maxwidth150" placeholder="'.dol_escape_htmltag($createProfile['fields']['device_model']['placeholder']).'" value="'.dol_escape_htmltag((string) $object->device_model).'">';
	print '</td></tr>';
	print '<tr><td>'.dol_escape_htmltag($createProfile['fields']['device_serial']['label']).'</td><td><input type="text" name="device_serial" class="flat minwidth200" placeholder="'.dol_escape_htmltag($createProfile['fields']['device_serial']['placeholder']).'" value="'.dol_escape_htmltag((string) $object->device_serial).'"></td></tr>';
	if (!empty($createProfile['extra_fields'])) {
		foreach ($createProfile['extra_fields'] as $efKey => $efDef) {
			$efVal = $object->getExtraFieldValue($efKey);
			print '<tr><td>'.dol_escape_htmltag($efDef['label']).'</td><td>';
			if ($efDef['type'] === 'select' && !empty($efDef['options'])) {
				print '<select name="'.dol_escape_htmltag($efKey).'" class="flat minwidth150">';
				foreach ($efDef['options'] as $optK => $optL) {
					print '<option value="'.dol_escape_htmltag((string) $optK).'"'.((string) $efVal === (string) $optK ? ' selected' : '').'>'.dol_escape_htmltag((string) $optL).'</option>';
				}
				print '</select>';
			} elseif ($efDef['type'] === 'number') {
				print '<input type="number" step="1" min="0" name="'.dol_escape_htmltag($efKey).'" class="flat minwidth150" placeholder="'.dol_escape_htmltag(isset($efDef['placeholder']) ? $efDef['placeholder'] : '').'" value="'.dol_escape_htmltag($efVal).'">';
			} else {
				print '<input type="text" name="'.dol_escape_htmltag($efKey).'" class="flat minwidth200" placeholder="'.dol_escape_htmltag(isset($efDef['placeholder']) ? $efDef['placeholder'] : '').'" value="'.dol_escape_htmltag($efVal).'">';
			}
			print '</td></tr>';
		}
	}
	print '<tr><td>'.dol_escape_htmltag($createProfile['fields']['accessories']['label']).'</td><td><input type="text" name="accessories" class="flat minwidth250" placeholder="'.dol_escape_htmltag($createProfile['fields']['accessories']['placeholder']).'" value="'.dol_escape_htmltag((string) $object->accessories).'"></td></tr>';
	print '<tr><td class="fieldrequired">'.$langs->trans('RppIssueDescription').'</td><td><textarea name="issue_description" class="flat minwidth250" rows="2" required placeholder="Describa la falla reportada o revisión solicitada...">'.dol_escape_htmltag((string) $object->issue_description).'</textarea></td></tr>';
	print '</table>';
	print '</div>';

	print '</div>'; // end rpp-grid

	// 3. Dates & Review Advance Card
	print '<div class="rpp-card" style="margin-bottom:16px;">';
	print '<h3><span class="fa fa-calendar-alt paddingrightonly"></span>'.$langs->trans('RppDatesAndAdvanceSection').'</h3>';
	print '<table class="border centpercent">';
	$nowStr = repairplus_print_date(dol_now(), '%Y-%m-%dT%H:%M');
	$estStr = repairplus_print_date(dol_now() + 86400 * 2, '%Y-%m-%d');
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans('RppDateStart').'</td><td><input type="datetime-local" name="date_start" class="flat" required value="'.dol_escape_htmltag($nowStr).'"></td>';
	print '<td>'.$langs->trans('RppDateEndPlanned').'</td><td><input type="date" name="date_end_planned" class="flat" value="'.dol_escape_htmltag($estStr).'"></td></tr>';

	print '<tr><td><b>'.$langs->trans('RppAdvanceAmount').' ('.$conf->currency.')</b></td><td>';
	print '<input type="number" step="0.01" min="0" name="advance_amount" id="rpp_adv_amount" class="flat maxwidth100" value="0.00">';
	print ' <span id="rpp_adv_eq" class="small opacitymedium"></span>';
	print '</td>';
	print '<td>'.$langs->trans('RppPaymentMode').' (POS)</td><td>';
	print '<select name="paiement_code" id="rpp_adv_paymode" class="flat rpp-paymode-select" data-acc-target="#rpp_adv_accid" data-amt-source="#rpp_adv_amount" data-eq-target="#rpp_adv_eq">';
	foreach ($posPaymentModes as $pCode => $pm) {
		$optText = $pm['label'].($pm['account_label'] ? ' — '.$pm['account_label'].' ['.$pm['currency'].']' : '');
		print '<option value="'.dol_escape_htmltag($pCode).'" data-accountid="'.((int) $pm['accountid']).'" data-currency="'.dol_escape_htmltag($pm['currency']).'" data-rate="'.((float) $pm['rate']).'">'.dol_escape_htmltag($optText).'</option>';
	}
	print '</select> ';
	print '<input type="hidden" name="account_id" id="rpp_adv_accid" value="'.((int) $defaultAccId).'">';
	print '<input type="text" name="num_payment" class="flat maxwidth100" placeholder="'.$langs->trans('RppPaymentRef').'">';
	print '</td></tr>';

	if (!empty($warehouses)) {
		print '<tr><td>'.$langs->trans('RppWarehouse').'</td><td colspan="3">';
		print '<select name="fk_warehouse" class="flat minwidth200">';
		foreach ($warehouses as $wId => $wLabel) {
			print '<option value="'.((int) $wId).'"'.($wId == $defaultWhId ? ' selected' : '').'>'.dol_escape_htmltag($wLabel).'</option>';
		}
		print '</select>';
		print '</td></tr>';
	}
	print '</table>';
	print '</div>';

	print '<div class="center">';
	print '<button type="submit" class="butAction"><span class="fa fa-check paddingrightonly"></span>'.$langs->trans('RppBtnCreateOrder').'</button> ';
	print '<a class="butActionCancel" href="'.dol_buildpath('/repairplus/order_list.php', 1).'">'.$langs->trans('Cancel').'</a>';
	print '</div>';
	print '</form>';
} else {
	// ============================================================
	// VIEW & MANAGE EXISTING REPAIR ORDER
	// ============================================================
	$isWarrantyOrder = ((int) $object->order_kind !== RepairOrder::KIND_STANDARD);
	$viewProfile = repairplus_get_profile_config($object->business_profile, $langs);
	$parentOrder = null;
	if ((int) $object->fk_parent_order > 0) {
		$tmpP = new RepairOrder($db);
		if ($tmpP->fetch((int) $object->fk_parent_order) > 0) {
			$parentOrder = $tmpP;
		}
	}

	$head = repairplusOrderPrepareHead($object);
	print dol_get_fiche_head($head, 'card', $langs->trans('RppTabOrderCard'), -1, 'fa-tools');

	$linkback = '<a href="'.dol_buildpath('/repairplus/order_list.php', 1).'">'.$langs->trans('BackToList').'</a>';
	$morehtmlref = '<div class="refidno">';
	if ((int) $object->order_kind === RepairOrder::KIND_WARRANTY) {
		$morehtmlref .= '<span class="badge badge-status4">'.$langs->trans('RppOrderKindWarranty').'</span> ';
	} elseif ((int) $object->order_kind === RepairOrder::KIND_POST_DELIVERY) {
		$morehtmlref .= '<span class="badge badge-status1">'.$langs->trans('RppOrderKindPostDelivery').'</span> ';
	}
	if ($parentOrder) {
		$morehtmlref .= $langs->trans('RppParentOrder').': <a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $parentOrder->id).'"><b>'.dol_escape_htmltag($parentOrder->ref).'</b></a> &nbsp;|&nbsp; ';
	}
	$morehtmlref .= dol_escape_htmltag($object->customer_name);
	if ($object->customer_idprof) {
		$morehtmlref .= ' ('.dol_escape_htmltag($object->customer_idprof).')';
	}
	$morehtmlref .= '<br>'.dol_escape_htmltag($object->getDeviceSummary());
	$morehtmlref .= '</div>';

	dol_banner_tab($object, 'id', $linkback, 1, 'rowid', 'ref', $morehtmlref);

	// Top Action Bar (Tickets 80mm / 58mm, Status transitions)
	print '<div class="tabsAction" style="margin-bottom:14px;">';
	print '<a class="butAction" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=service&width=80mm').'">🖨 '.$langs->trans('RppBtnPrintServiceTicket').' (80mm)</a>';
	print '<a class="butAction" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=service&width=58mm').'">🖨 '.$langs->trans('RppBtnPrintServiceTicket').' (58mm)</a>';

	if ($isWarrantyOrder) {
		print '<a class="butAction" style="background:#0284c7; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=80mm').'">🛡 '.$langs->trans('RppBtnPrintWarrantyTicket').' (80mm)</a>';
		print '<a class="butAction" style="background:#0284c7; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=58mm').'">🛡 '.$langs->trans('RppBtnPrintWarrantyTicket').' (58mm)</a>';
	}

	if ($object->fk_facture_final > 0) {
		print '<a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=80mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (80mm)</a>';
		print '<a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=58mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (58mm)</a>';
	}

	if ($permtowrite && $object->status == RepairOrder::STATUS_RECEIVED) {
		print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=setstatus&status='.RepairOrder::STATUS_IN_PROGRESS.'&token='.newToken().'">'.$langs->trans('RppBtnStartRepair').'</a>';
	}
	if ($permtowrite && $object->status == RepairOrder::STATUS_IN_PROGRESS) {
		print '<a class="butAction" href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=setstatus&status='.RepairOrder::STATUS_READY.'&token='.newToken().'">'.$langs->trans('RppBtnMarkReady').'</a>';
	}
	if ($permtodelete && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final) && empty($object->fk_facture_advance)) {
		print '<a class="butActionDelete" href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=delete&token='.newToken().'" onclick="return confirm(\'¿Eliminar esta orden de servicio?\');">'.$langs->trans('Delete').'</a>';
	}
	print '</div>';

	// Editable Customer, Device & Diagnosis Form
	print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';

	print '<div class="rpp-grid">';

	// Left: Customer & Dates/Invoices
	print '<div class="rpp-card">';
	print '<h3><span class="fa fa-user paddingrightonly"></span>'.$langs->trans('RppCustomerSection').' & '.$langs->trans('RppDatesAndAdvanceSection').'</h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefield">'.$langs->trans('RppCustomerName').'</td><td>';
	print '<input type="text" name="customer_name" class="flat minwidth200" value="'.dol_escape_htmltag($object->customer_name).'">';
	if ($object->fk_soc > 0) {
		print ' <a href="'.DOL_URL_ROOT.'/societe/card.php?socid='.((int) $object->fk_soc).'" target="_blank" title="Ver Tercero"><span class="fa fa-external-link-alt"></span></a>';
	}
	print '</td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerIdProf').'</td><td><input type="text" name="customer_idprof" class="flat minwidth150" value="'.dol_escape_htmltag($object->customer_idprof).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerPhone').'</td><td><input type="text" name="customer_phone" class="flat minwidth150" value="'.dol_escape_htmltag($object->customer_phone).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerAddress').'</td><td><input type="text" name="customer_address" class="flat minwidth250" value="'.dol_escape_htmltag($object->customer_address).'"></td></tr>';

	$dtStartVal = ($object->date_start ? repairplus_print_date($object->date_start, '%Y-%m-%dT%H:%M') : '');
	$dtEndVal = ($object->date_end_planned ? repairplus_print_date($object->date_end_planned, '%Y-%m-%d') : '');
	print '<tr><td>'.$langs->trans('RppDateStart').'</td><td><input type="datetime-local" name="date_start" class="flat" value="'.dol_escape_htmltag($dtStartVal).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppDateEndPlanned').'</td><td><input type="date" name="date_end_planned" class="flat" value="'.dol_escape_htmltag($dtEndVal).'"></td></tr>';

	if (!empty($warehouses)) {
		print '<tr><td>'.$langs->trans('RppWarehouse').'</td><td>';
		print '<select name="fk_warehouse" class="flat minwidth200">';
		foreach ($warehouses as $wId => $wLabel) {
			print '<option value="'.((int) $wId).'"'.($wId == $defaultWhId ? ' selected' : '').'>'.dol_escape_htmltag($wLabel).'</option>';
		}
		print '</select>';
		print '</td></tr>';
	}

	// Linked Advance Invoice
	print '<tr><td><b>'.$langs->trans('RppAdvanceInvoice').'</b></td><td>';
	if ($object->fk_facture_advance > 0) {
		$advInv = new Facture($db);
		if ($advInv->fetch($object->fk_facture_advance) > 0) {
			print $advInv->getNomUrl(1).' — <b>'.repairplus_ticket_amount($object->advance_amount, $conf->currency).'</b>';
		}
	} else {
		print '<span class="opacitymedium">Sin avance registrado ('.repairplus_ticket_amount($object->advance_amount, $conf->currency).')</span>';
	}
	print '</td></tr>';

	// Linked Final Invoice
	if ($object->fk_facture_final > 0) {
		print '<tr><td><b>'.$langs->trans('RppFinalInvoice').'</b></td><td>';
		$finInv = new Facture($db);
		if ($finInv->fetch($object->fk_facture_final) > 0) {
			print $finInv->getNomUrl(1).' — <b>'.repairplus_ticket_amount($finInv->total_ttc, $conf->currency).'</b>';
		}
		print '</td></tr>';
	}
	print '</table>';
	print '</div>';

	// Right: Device / Vehicle & Technical Diagnosis (Profile-aware)
	print '<div class="rpp-card">';
	print '<h3><span class="fa '.dol_escape_htmltag($viewProfile['icon']).' paddingrightonly"></span>'.dol_escape_htmltag($viewProfile['section_title']).' <span class="small opacitymedium">('.dol_escape_htmltag($viewProfile['label']).')</span></h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefield">'.dol_escape_htmltag($viewProfile['fields']['device_type']['label']).'</td><td><input type="text" name="device_type" class="flat minwidth200" value="'.dol_escape_htmltag($object->device_type).'"></td></tr>';
	print '<tr><td>'.dol_escape_htmltag($viewProfile['fields']['device_brand']['label']).' / '.dol_escape_htmltag($viewProfile['fields']['device_model']['label']).'</td><td>';
	print '<input type="text" name="device_brand" class="flat maxwidth125" value="'.dol_escape_htmltag($object->device_brand).'"> ';
	print '<input type="text" name="device_model" class="flat maxwidth150" value="'.dol_escape_htmltag($object->device_model).'">';
	print '</td></tr>';
	print '<tr><td>'.dol_escape_htmltag($viewProfile['fields']['device_serial']['label']).'</td><td><input type="text" name="device_serial" class="flat minwidth200" value="'.dol_escape_htmltag($object->device_serial).'"></td></tr>';
	if (!empty($viewProfile['extra_fields'])) {
		foreach ($viewProfile['extra_fields'] as $efKey => $efDef) {
			$efVal = $object->getExtraFieldValue($efKey);
			print '<tr><td>'.dol_escape_htmltag($efDef['label']).'</td><td>';
			if ($efDef['type'] === 'select' && !empty($efDef['options'])) {
				print '<select name="'.dol_escape_htmltag($efKey).'" class="flat minwidth150">';
				foreach ($efDef['options'] as $optK => $optL) {
					print '<option value="'.dol_escape_htmltag((string) $optK).'"'.((string) $efVal === (string) $optK ? ' selected' : '').'>'.dol_escape_htmltag((string) $optL).'</option>';
				}
				print '</select>';
			} elseif ($efDef['type'] === 'number') {
				print '<input type="number" step="1" min="0" name="'.dol_escape_htmltag($efKey).'" class="flat minwidth150" value="'.dol_escape_htmltag($efVal).'">';
			} else {
				print '<input type="text" name="'.dol_escape_htmltag($efKey).'" class="flat minwidth200" value="'.dol_escape_htmltag($efVal).'">';
			}
			print '</td></tr>';
		}
	}
	print '<tr><td>'.dol_escape_htmltag($viewProfile['fields']['accessories']['label']).'</td><td><input type="text" name="accessories" class="flat minwidth250" value="'.dol_escape_htmltag($object->accessories).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppIssueDescription').'</td><td><textarea name="issue_description" class="flat minwidth250" rows="2">'.dol_escape_htmltag($object->issue_description).'</textarea></td></tr>';
	print '<tr><td><b>'.$langs->trans('RppTechnicalReport').'</b></td><td><textarea name="technical_report" class="flat minwidth250" rows="2" placeholder="Diagnóstico técnico y trabajos realizados...">'.dol_escape_htmltag($object->technical_report).'</textarea></td></tr>';
	if (!empty($internalUsers)) {
		print '<tr><td>'.$langs->trans('RppAssignedTech').'</td><td><select name="fk_user_tech" class="flat minwidth200"><option value="0">--</option>';
		foreach ($internalUsers as $uId => $uName) {
			print '<option value="'.((int) $uId).'"'.((int) $object->fk_user_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
		}
		print '</select></td></tr>';
	}
	print '</table>';
	if ($permtowrite) {
		print '<div class="right" style="margin-top:8px;"><button type="submit" class="button"><span class="fa fa-save paddingrightonly"></span>'.$langs->trans('Save').'</button></div>';
	}
	print '</div>';

	print '</div>'; // end rpp-grid
	print '</form>';

	// Optional: Register Advance Payment if not yet registered
	if ($permtowrite && !$isWarrantyOrder && !in_array((int) $object->status, array(RepairOrder::STATUS_DELIVERED, RepairOrder::STATUS_CANCELED), true) && empty($object->fk_facture_advance) && empty($object->fk_facture_final)) {
		print '<div class="rpp-card" style="margin-bottom:16px; background:#f0f9ff; border-color:#bae6fd;">';
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="register_advance">';
		print '<b><span class="fa fa-hand-holding-usd paddingrightonly"></span>'.$langs->trans('RppBtnRegisterAdvance').' ('.$conf->currency.'):</b>';
		print '<input type="number" step="0.01" min="0.01" name="advance_amount" id="rpp_regadv_amount" class="flat maxwidth100" placeholder="Monto" required value="'.($object->advance_amount > 0 ? price2num($object->advance_amount, 'MT') : '').'">';
		print '<span id="rpp_regadv_eq" class="small opacitymedium"></span>';
		print '<select name="paiement_code" class="flat rpp-paymode-select" data-acc-target="#rpp_regadv_accid" data-amt-source="#rpp_regadv_amount" data-eq-target="#rpp_regadv_eq">';
		foreach ($posPaymentModes as $pCode => $pm) {
			$optText = $pm['label'].($pm['account_label'] ? ' — '.$pm['account_label'].' ['.$pm['currency'].']' : '');
			print '<option value="'.dol_escape_htmltag($pCode).'" data-accountid="'.((int) $pm['accountid']).'" data-currency="'.dol_escape_htmltag($pm['currency']).'" data-rate="'.((float) $pm['rate']).'">'.dol_escape_htmltag($optText).'</option>';
		}
		print '</select>';
		print '<input type="hidden" name="account_id" id="rpp_regadv_accid" value="'.((int) $defaultAccId).'">';
		print '<input type="text" name="num_payment" class="flat maxwidth100" placeholder="'.$langs->trans('RppPaymentRef').'">';
		print '<button type="submit" class="butAction" style="margin:0;">'.$langs->trans('RppBtnRegisterAdvance').'</button>';
		print '</form>';
		print '</div>';
	}

	// ============================================================
	// 4. SPARE PARTS FROM STOCK & LABOR LINES
	// ============================================================
	print '<div class="rpp-card" style="margin-bottom:16px;">';
	print '<h3><span class="fa fa-boxes paddingrightonly"></span>'.$langs->trans('RppLinesSection').'</h3>';

	if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'" style="background:#f8fafc; padding:10px; border:1px solid #e2e8f0; border-radius:6px; margin-bottom:12px;">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="addline">';
		print '<input type="hidden" name="fk_product" id="rpp_line_fk_product" value="0">';

		print '<div style="display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end;">';
		print '<div><label class="small"><b>Tipo</b></label><br>';
		print '<select name="line_type" id="rpp_line_type" class="flat">';
		print '<option value="0">'.$langs->trans('RppLineTypePart').'</option>';
		print '<option value="1">'.$langs->trans('RppLineTypeService').'</option>';
		print '</select></div>';

		print '<div style="position:relative; flex:1; min-width:230px;"><label class="small"><b>'.$langs->trans('RppProduct').' / Servicio</b></label><br>';
		print '<input type="text" id="rpp_product_search" class="flat centpercent" placeholder="Buscar producto o servicio registrado..." autocomplete="off">';
		print '<div id="rpp_product_ac" class="rpp-ac-results"></div></div>';

		print '<div style="flex:1; min-width:200px;"><label class="small"><b>'.$langs->trans('RppLabel').'</b></label><br>';
		print '<input type="text" name="label" id="rpp_line_label" class="flat centpercent" required placeholder="Descripción del repuesto o servicio"></div>';

		print '<div><label class="small"><b>'.$langs->trans('RppQty').'</b></label><br>';
		print '<input type="number" step="0.01" min="0.01" name="qty" id="rpp_line_qty" class="flat maxwidth75" value="1"></div>';

		print '<div><label class="small"><b>'.$langs->trans('RppUnitPriceTTC').'</b></label><br>';
		print '<input type="number" step="0.01" min="0" name="price_ttc" id="rpp_line_price_ttc" class="flat maxwidth100" value="0.00" required></div>';

		print '<div><label class="small"><b>'.$langs->trans('RppVatRate').'</b></label><br>';
		print '<input type="number" step="0.01" min="0" name="tva_tx" id="rpp_line_tva_tx" class="flat maxwidth75" value="16"></div>';

		if (!empty($warehouses)) {
			print '<div><label class="small"><b>'.$langs->trans('RppWarehouse').'</b></label><br>';
			print '<select name="line_warehouse" class="flat maxwidth150">';
			foreach ($warehouses as $wId => $wLabel) {
				print '<option value="'.((int) $wId).'"'.($wId == $defaultWhId ? ' selected' : '').'>'.dol_escape_htmltag($wLabel).'</option>';
			}
			print '</select></div>';
		}

		if ($isWarrantyOrder) {
			$isExpiredStrict = (((int) $object->order_kind === RepairOrder::KIND_POST_DELIVERY || ($object->warranty_valid !== null && (int) $object->warranty_valid === 0)) && !getDolGlobalInt('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 1));
			print '<div><label class="small"><b>'.$langs->trans('RppCostBearer').'</b></label><br>';
			print '<select name="cost_bearer" class="flat maxwidth150">';
			foreach ($costBearers as $bCode => $bLabel) {
				if ($isExpiredStrict && $bCode !== RepairOrder::BEARER_CUSTOMER) {
					continue;
				}
				print '<option value="'.dol_escape_htmltag($bCode).'"'.($object->default_cost_bearer === $bCode ? ' selected' : '').'>'.dol_escape_htmltag($bLabel).'</option>';
			}
			print '</select></div>';

			if (!empty($internalUsers)) {
				print '<div><label class="small"><b>'.$langs->trans('RppAssignedTech').'</b></label><br>';
				print '<select name="fk_user_tech" class="flat maxwidth150"><option value="0">--</option>';
				foreach ($internalUsers as $uId => $uName) {
					print '<option value="'.((int) $uId).'"'.((int) $object->fk_user_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
				}
				print '</select></div>';
			}
		}

		print '<div><button type="submit" class="butAction" style="margin:0;"><span class="fa fa-plus paddingrightonly"></span>Agregar</button></div>';
		print '</div>';
		print '</form>';
	}

	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th>Tipo</th>';
	print '<th>'.$langs->trans('RppLabel').'</th>';
	if ($isWarrantyOrder) {
		print '<th>'.$langs->trans('RppCostBearer').'</th>';
	}
	print '<th class="right">'.$langs->trans('RppQty').'</th>';
	print '<th class="right">'.$langs->trans('RppUnitPriceTTC').'</th>';
	print '<th class="right">'.$langs->trans('RppVatRate').'</th>';
	print '<th class="right">'.$langs->trans('RppTotalTTC').'</th>';
	print '<th class="center"></th>';
	print '</tr>';

	if (!empty($object->lines)) {
		foreach ($object->lines as $line) {
			print '<tr class="oddeven">';
			print '<td>'.($line->line_type == RepairOrder::LINE_TYPE_SERVICE ? '<span class="badge badge-status4">'.$langs->trans('RppLineTypeService').'</span>' : '<span class="badge badge-status1">'.$langs->trans('RppLineTypePart').'</span>').'</td>';
			print '<td><b>'.dol_escape_htmltag($line->label).'</b>';
			if ($line->fk_product > 0) {
				print ' <a href="'.DOL_URL_ROOT.'/product/card.php?id='.((int) $line->fk_product).'" target="_blank"><span class="fa fa-cube"></span></a>';
				print ' <span class="small opacitymedium">('.$langs->trans('RppStockAvailable').': '.price2num($line->product_stock, 'MS').')</span>';
			}
			print '</td>';
			if ($isWarrantyOrder) {
				print '<td>'.repairplus_render_bearer_badge($line->cost_bearer, $langs, $line->tech_fullname);
				if ((float) $line->unit_cost_ht > 0) {
					print '<br><span class="small opacitymedium">PMP: '.repairplus_ticket_amount((float) $line->unit_cost_ht * (float) $line->qty, $conf->currency).'</span>';
				}
				print '</td>';
			}
			print '<td class="right">'.price2num($line->qty, 'MS').'</td>';
			print '<td class="right">'.repairplus_ticket_amount($line->price_ttc, $conf->currency).'</td>';
			print '<td class="right">'.price2num($line->tva_tx, 'MU').'%</td>';
			print '<td class="right"><b>'.repairplus_ticket_amount($line->total_ttc, $conf->currency).'</b></td>';
			print '<td class="center">';
			if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
				print '<a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=deleteline&lineid='.((int) $line->id).'&token='.newToken().'"><span class="fa fa-trash"></span></a>';
			}
			print '</td>';
			print '</tr>';
		}
	} else {
		print '<tr><td colspan="'.($isWarrantyOrder ? 8 : 7).'" class="center opacitymedium">'.$langs->trans('RppNoLinesYet').'</td></tr>';
	}
	print '</table>';
	print '</div>';

	// ============================================================
	// 5. FINANCIAL SUMMARY & FINAL INVOICE / WARRANTY CLOSE SECTION
	// ============================================================
	$remainToPay = $object->getRemainingToPay();
	$payableTotals = $object->getCustomerPayableTotals();
	$bearerTotals = $object->getAssumedTotalsByBearer();
	$assumedTotalTtc = max(0.0, (float) $object->total_ttc - (float) $payableTotals['ttc']);

	print '<div class="rpp-grid">';
	print '<div class="rpp-summary-box">';
	print '<div class="rpp-summary-row"><span>'.$langs->trans('RppTicketSubtotal').':</span><span>'.repairplus_ticket_amount($object->total_ht, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row"><span>'.$langs->trans('RppTicketVat').':</span><span>'.repairplus_ticket_amount($object->total_tva, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row total"><span>'.$langs->trans('RppTotalOrder').':</span><span>'.repairplus_ticket_amount($object->total_ttc, $conf->currency).'</span></div>';
	if ($isWarrantyOrder) {
		print '<div class="rpp-summary-row" style="color:#1e40af; font-weight:600;"><span>'.$langs->trans('RppAssumedAmount').':</span><span>-'.repairplus_ticket_amount($assumedTotalTtc, $conf->currency).'</span></div>';
		foreach (array(RepairOrder::BEARER_WORKSHOP, RepairOrder::BEARER_TECHNICIAN, RepairOrder::BEARER_SUPPLIER) as $bKey) {
			if (!empty($bearerTotals[$bKey]['count'])) {
				print '<div class="rpp-summary-row small opacitymedium" style="padding-left:12px;"><span>↳ '.dol_escape_htmltag($costBearers[$bKey]).' (PMP: '.repairplus_ticket_amount($bearerTotals[$bKey]['cost_ht'], $conf->currency).')</span><span>'.repairplus_ticket_amount($bearerTotals[$bKey]['ttc'], $conf->currency).'</span></div>';
			}
		}
	}
	if ((float) $object->advance_amount > 0.001 || !$isWarrantyOrder) {
		print '<div class="rpp-summary-row advance"><span>'.$langs->trans('RppLessAdvance').':</span><span>-'.repairplus_ticket_amount($object->advance_amount, $conf->currency).'</span></div>';
	}
	print '<div class="rpp-summary-row remain"><span>'.($isWarrantyOrder ? $langs->trans('RppCustomerPayable') : $langs->trans('RppRemainingToPay')).':</span><span>'.repairplus_ticket_amount($remainToPay, $conf->currency).'</span></div>';
	print '</div>';

	print '<div class="rpp-card">';
	if ($object->status == RepairOrder::STATUS_DELIVERED) {
		print '<h3><span class="fa fa-check-circle" style="color:#198754;"></span> '.($isWarrantyOrder && empty($object->fk_facture_final) ? $langs->trans('RppStatusDeliveredWarranty') : $langs->trans('RppStatusDelivered')).'</h3>';
		if ($object->fk_facture_final > 0) {
			$fInv = new Facture($db);
			$fInv->fetch($object->fk_facture_final);
			print '<p>'.$langs->trans('RppFinalInvoice').': '.$fInv->getNomUrl(1).'</p>';
		}
		if (!empty($object->date_warranty_end) || !empty($object->km_warranty_end)) {
			print '<p class="small"><b>'.$langs->trans('RppWarrantyValidUntil').':</b> ';
			$wParts = array();
			if (!empty($object->date_warranty_end)) {
				$wParts[] = repairplus_print_date($object->date_warranty_end, '%d/%m/%Y').' ('.((int) $object->warranty_days).'d)';
			}
			if (!empty($object->km_warranty_end)) {
				$wParts[] = ((int) $object->km_warranty_end).' km';
			}
			print dol_escape_htmltag(implode(' / ', $wParts)).'</p>';
		}
		print '<p>';
		if ($isWarrantyOrder) {
			print '<a class="butAction" style="background:#0284c7; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=80mm').'">🛡 '.$langs->trans('RppBtnPrintWarrantyTicket').' (80mm)</a> ';
			print '<a class="butAction" style="background:#0284c7; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=58mm').'">🛡 '.$langs->trans('RppBtnPrintWarrantyTicket').' (58mm)</a> ';
		}
		if ($object->fk_facture_final > 0) {
			print '<a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=80mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (80mm)</a> ';
			print '<a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=58mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (58mm)</a>';
		}
		print '</p>';
	} elseif ($permtowrite && !empty($object->lines) && $isWarrantyOrder && (float) $payableTotals['ttc'] <= 0.0001) {
		// Case A: 100% covered warranty / post-delivery -> close without creating a $0 Facture
		print '<h3><span class="fa fa-shield-alt paddingrightonly" style="color:#0284c7;"></span>'.$langs->trans('RppBtnCloseWarrantyZero').'</h3>';
		print '<p class="small opacitymedium">El 100% de los repuestos/ajustes de esta orden está cubierto sin cargo al cliente. Se descontará el stock utilizado y se emitirá el comprobante térmico de garantía.</p>';
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="close_warranty_zero">';
		print '<div class="right" style="margin-top:10px;">';
		print '<button type="submit" class="butAction" style="background:#0284c7; color:#fff;"><span class="fa fa-check-circle paddingrightonly"></span>'.$langs->trans('RppBtnCloseWarrantyZero').'</button>';
		print '</div>';
		print '</form>';
	} elseif ($permtowrite && !empty($object->lines)) {
		print '<h3><span class="fa fa-file-invoice-dollar paddingrightonly"></span>'.$langs->trans('RppBtnFinalizeAndBill').'</h3>';
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'">';
		print '<input type="hidden" name="token" value="'.newToken().'">';
		print '<input type="hidden" name="action" value="finalize_bill">';
		print '<table class="border centpercent">';
		print '<tr><td><b>'.$langs->trans('RppFinalPaymentAmount').' ('.$conf->currency.')</b></td>';
		print '<td><input type="number" step="0.01" min="0" name="final_pay_amount" id="rpp_fin_amount" class="flat maxwidth100" value="'.price2num($remainToPay, 'MT').'"> <span id="rpp_fin_eq" class="small opacitymedium"></span></td></tr>';
		print '<tr><td>'.$langs->trans('RppPaymentMode').' (POS)</td><td>';
		print '<select name="final_paiement_code" class="flat rpp-paymode-select" data-acc-target="#rpp_fin_accid" data-amt-source="#rpp_fin_amount" data-eq-target="#rpp_fin_eq">';
		foreach ($posPaymentModes as $pCode => $pm) {
			$optText = $pm['label'].($pm['account_label'] ? ' — '.$pm['account_label'].' ['.$pm['currency'].']' : '');
			print '<option value="'.dol_escape_htmltag($pCode).'" data-accountid="'.((int) $pm['accountid']).'" data-currency="'.dol_escape_htmltag($pm['currency']).'" data-rate="'.((float) $pm['rate']).'">'.dol_escape_htmltag($optText).'</option>';
		}
		print '</select>';
		print '<input type="hidden" name="final_account_id" id="rpp_fin_accid" value="'.((int) $defaultAccId).'">';
		print '</td></tr>';
		print '<tr><td>'.$langs->trans('RppPaymentRef').'</td><td><input type="text" name="final_num_payment" class="flat maxwidth150"></td></tr>';
		if (!$isWarrantyOrder) {
			$defWarDays = ($object->warranty_days !== null ? (int) $object->warranty_days : getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_DAYS', 30));
			print '<tr><td>'.$langs->trans('RppWarrantyDays').'</td><td><input type="number" min="0" step="1" name="warranty_days" class="flat maxwidth75" value="'.$defWarDays.'"></td></tr>';
			if (!empty($viewProfile['has_km_warranty'])) {
				$defWarKm = ($object->warranty_km !== null ? (int) $object->warranty_km : getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_KM', 2000));
				print '<tr><td>'.$langs->trans('RppAutoOdometer').' / '.$langs->trans('RppWarrantyKm').'</td><td>';
				print '<input type="number" min="0" step="1" name="delivery_odometer_km" class="flat maxwidth100" placeholder="Km actual" value="'.dol_escape_htmltag($object->getExtraFieldValue('odometer_km')).'"> + ';
				print '<input type="number" min="0" step="100" name="warranty_km" class="flat maxwidth100" placeholder="Km garantía" value="'.$defWarKm.'"> km';
				print '</td></tr>';
			}
		}
		print '</table>';
		print '<div class="right" style="margin-top:10px;">';
		print '<button type="submit" class="butAction" style="background:#198754; color:#fff;"><span class="fa fa-check-double paddingrightonly"></span>'.$langs->trans('RppBtnFinalizeAndBill').'</button>';
		print '</div>';
		print '</form>';
	} else {
		print '<h3><span class="fa fa-info-circle paddingrightonly"></span>'.$langs->trans('RppBtnFinalizeAndBill').'</h3>';
		print '<p class="opacitymedium">Anexe al menos un repuesto o línea de mano de obra para habilitar el cierre de la orden.</p>';
	}
	print '</div>';
	print '</div>';

	// ============================================================
	// 6. WARRANTY & POST-DELIVERY PANEL (ON DELIVERED ORDERS)
	// ============================================================
	$childWarranties = $object->fetchChildWarrantyOrders();
	if ($object->status == RepairOrder::STATUS_DELIVERED || !empty($childWarranties)) {
		$cov = $object->evaluateWarrantyCoverage();
		print '<div class="rpp-card" style="margin-bottom:16px; border-color:#93c5fd;">';
		print '<h3><span class="fa fa-shield-alt paddingrightonly"></span>'.$langs->trans('RppWarrantySection').' ';
		if (!$cov['has_warranty']) {
			print '<span class="badge badge-status0">'.$langs->trans('RppWarrantyStatusNone').'</span>';
		} elseif ($cov['valid']) {
			print '<span class="badge badge-status4">'.$langs->trans('RppWarrantyStatusValid').'</span>';
		} else {
			print '<span class="badge badge-status8">'.$langs->trans('RppWarrantyStatusExpired').'</span>';
		}
		print '</h3>';

		if ($cov['has_warranty']) {
			print '<p class="small">';
			if ($cov['date_end'] > 0) {
				print '<b>'.$langs->trans('RppWarrantyValidUntil').':</b> '.repairplus_print_date($cov['date_end'], '%d/%m/%Y').' ('.((int) $cov['days_left']).' d) &nbsp; ';
			}
			if ($cov['km_end'] > 0) {
				print '<b>'.$langs->trans('RppWarrantyKm').':</b> '.((int) $cov['km_end']).' km';
			}
			print '</p>';
		}

		if (!empty($childWarranties)) {
			print '<p><b>'.$langs->trans('RppChildWarrantyOrders').':</b></p>';
			print '<table class="noborder centpercent" style="margin-bottom:12px;">';
			print '<tr class="liste_titre"><th>Ref</th><th>Tipo</th><th>'.$langs->trans('RppIssueDescription').'</th><th>'.$langs->trans('RppCostBearer').'</th><th class="right">'.$langs->trans('RppTotalOrder').'</th><th class="center">'.$langs->trans('Status').'</th></tr>';
			foreach ($childWarranties as $ch) {
				print '<tr class="oddeven">';
				print '<td><a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $ch->id).'"><b>'.dol_escape_htmltag($ch->ref).'</b></a></td>';
				print '<td>'.((int) $ch->order_kind === RepairOrder::KIND_WARRANTY ? '<span class="badge badge-status4">'.$langs->trans('RppOrderKindWarranty').'</span>' : '<span class="badge badge-status1">'.$langs->trans('RppOrderKindPostDelivery').'</span>').'</td>';
				print '<td>'.dol_escape_htmltag($ch->issue_description).'</td>';
				print '<td>'.repairplus_render_bearer_badge($ch->default_cost_bearer, $langs).'</td>';
				print '<td class="right">'.repairplus_ticket_amount($ch->total_ttc, $conf->currency).'</td>';
				print '<td class="center">'.$ch->getLibStatut(5).'</td>';
				print '</tr>';
			}
			print '</table>';
		}

		if ($permtowrite && $object->status == RepairOrder::STATUS_DELIVERED) {
			$allowExpired = (bool) getDolGlobalInt('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 1);
			$preBearer = ($cov['valid'] ? RepairOrder::BEARER_WORKSHOP : RepairOrder::BEARER_CUSTOMER);
			print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'" style="background:#f8fafc; padding:12px; border:1px solid #cbd5e1; border-radius:6px;">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="create_warranty">';
			print '<div style="display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end;">';
			if (!empty($viewProfile['has_km_warranty'])) {
				print '<div><label class="small"><b>'.$langs->trans('RppAutoOdometer').'</b></label><br>';
				print '<input type="number" min="0" step="1" name="current_km" id="rpp_war_current_km" data-km-end="'.((int) $cov['km_end']).'" data-date-ok="'.($cov['valid'] || $cov['reason'] === 'expired_km' ? '1' : '0').'" data-allow-expired="'.($allowExpired ? '1' : '0').'" class="flat maxwidth100" value="'.dol_escape_htmltag($object->getExtraFieldValue('odometer_km')).'"></div>';
			}
			print '<div style="flex:1; min-width:240px;"><label class="small"><b>'.$langs->trans('RppIssueDescription').' *</b></label><br>';
			print '<input type="text" name="warranty_issue" class="flat centpercent" required placeholder="Motivo del reingreso por garantía o pos-entrega..."></div>';
			print '<div><label class="small"><b>'.$langs->trans('RppCostBearer').'</b></label><br>';
			print '<select name="default_cost_bearer" id="rpp_war_bearer" class="flat maxwidth150">';
			foreach ($costBearers as $bCode => $bLabel) {
				if (!$cov['valid'] && !$allowExpired && $bCode !== RepairOrder::BEARER_CUSTOMER) {
					continue;
				}
				print '<option value="'.dol_escape_htmltag($bCode).'"'.($preBearer === $bCode ? ' selected' : '').'>'.dol_escape_htmltag($bLabel).'</option>';
			}
			print '</select></div>';
			if (!empty($internalUsers)) {
				print '<div><label class="small"><b>'.$langs->trans('RppAssignedTech').'</b></label><br>';
				print '<select name="fk_user_tech" class="flat maxwidth150"><option value="0">--</option>';
				foreach ($internalUsers as $uId => $uName) {
					print '<option value="'.((int) $uId).'"'.((int) $object->fk_user_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
				}
				print '</select></div>';
			}
			print '<div><button type="submit" class="butAction" style="margin:0; background:#0284c7; color:#fff;"><span class="fa fa-shield-alt paddingrightonly"></span>'.$langs->trans('RppBtnOpenWarranty').'</button></div>';
			print '</div>';
			print '</form>';
		}
		print '</div>';
	}

	print dol_get_fiche_end();

	if (GETPOSTINT('autoprint_invoice') && $object->fk_facture_final > 0) {
		$autoUrl = $ticketUrl.'?id='.((int) $object->id).'&type=invoice&autoprint=1';
		print '<script>window.open("'.dol_escape_js($autoUrl).'", "_blank", "width=460,height=720");</script>';
	} elseif (GETPOSTINT('autoprint_warranty')) {
		$autoUrl = $ticketUrl.'?id='.((int) $object->id).'&type=warranty&autoprint=1';
		print '<script>window.open("'.dol_escape_js($autoUrl).'", "_blank", "width=460,height=720");</script>';
	}
}
?>
<script>
$(document).ready(function() {
	var ajaxUrl = "<?php echo dol_escape_js($ajaxUrl); ?>";
	var ajaxToken = "<?php echo dol_escape_js(currentToken()); ?>";

	// Native Dolibarr thirdparty selector (select_company) -> auto-fill customer fields on change
	$("#fk_soc").on("change", function() {
		var socid = parseInt($(this).val() || "0", 10);
		if (socid > 0) {
			$.getJSON(ajaxUrl, { op: "customer_info", socid: socid, token: ajaxToken }, function(data) {
				if (data && data.id) {
					$("#rpp_customer_name").val(data.name || "");
					$("#rpp_customer_idprof").val(data.idprof || "");
					$("#rpp_customer_phone").val(data.phone || "");
					$("#rpp_customer_address").val(data.address || "");
				}
			});
		}
	});

	// Product / Spare part & Service autocomplete on order card
	var prodTimer = null;
	function triggerProductSearch() {
		var q = $("#rpp_product_search").val() || "";
		var ltype = $("#rpp_line_type").val() || "";
		if (q === "") {
			$("#rpp_line_fk_product").val("0");
		}
		clearTimeout(prodTimer);
		prodTimer = setTimeout(function() {
			$.getJSON(ajaxUrl, { op: "search_products", q: q, line_type: ltype, token: ajaxToken }, function(data) {
				var box = $("#rpp_product_ac").empty();
				if (!data || !data.items || !data.items.length) {
					box.hide();
					return;
				}
				$.each(data.items, function(i, item) {
					var div = $('<div class="rpp-ac-item"></div>');
					var stockInfo = (Number(item.type) === 0 ? " [Repuesto - Stock: " + item.stock + "]" : " [Servicio]");
					div.text(item.full_label + " — $" + Number(item.price_ttc).toFixed(2) + stockInfo);
					div.on("mousedown click", function(ev) {
						ev.preventDefault();
						$("#rpp_line_fk_product").val(item.id);
						$("#rpp_line_type").val(Number(item.type) === 1 ? "1" : "0");
						$("#rpp_line_label").val(item.full_label);
						$("#rpp_line_price_ttc").val(Number(item.price_ttc).toFixed(2));
						$("#rpp_line_tva_tx").val(Number(item.tva_tx).toFixed(2));
						$("#rpp_product_search").val(item.full_label);
						box.hide();
					});
					box.append(div);
				});
				box.show();
			});
		}, 150);
	}
	$("#rpp_product_search").on("input focus click", triggerProductSearch);
	$("#rpp_line_type").on("change", function() {
		$("#rpp_line_fk_product").val("0");
		$("#rpp_product_search").val("").attr("placeholder", $(this).val() === "1" ? "Buscar servicio registrado..." : "Buscar repuesto en stock...");
		if ($("#rpp_product_ac").is(":visible")) {
			triggerProductSearch();
		}
	});

	$(document).on("click", function(e) {
		if (!$(e.target).closest("#rpp_customer_search, #rpp_customer_ac").length) {
			$("#rpp_customer_ac").hide();
		}
		if (!$(e.target).closest("#rpp_product_search, #rpp_product_ac").length) {
			$("#rpp_product_ac").hide();
		}
	});

	// Sync POS payment mode -> bank account ID & foreign currency equivalent preview
	var mainCur = "<?php echo dol_escape_js($conf->currency); ?>";
	function syncPaymodeSelect($sel) {
		var $opt = $sel.find("option:selected");
		var accId = $opt.data("accountid") || 0;
		var cur = $opt.data("currency") || mainCur;
		var rate = parseFloat($opt.data("rate") || "1");
		var accTarget = $sel.data("acc-target");
		var amtSource = $sel.data("amt-source");
		var eqTarget = $sel.data("eq-target");

		if (accTarget) {
			$(accTarget).val(accId);
		}
		if (amtSource && eqTarget) {
			var amt = parseFloat($(amtSource).val() || "0");
			if (cur !== mainCur && rate > 0 && amt > 0) {
				var eq = (amt * rate).toFixed(2);
				$(eqTarget).text("≈ " + eq + " " + cur);
			} else {
				$(eqTarget).text("");
			}
		}
	}
	$(".rpp-paymode-select").each(function() {
		var $sel = $(this);
		syncPaymodeSelect($sel);
		$sel.on("change", function() { syncPaymodeSelect($sel); });
		var amtSource = $sel.data("amt-source");
		if (amtSource) {
			$(amtSource).on("input change", function() { syncPaymodeSelect($sel); });
		}
	});

	$("#rpp_war_current_km").on("input change", function() {
		var kmEnd = parseInt($(this).data("km-end") || "0", 10);
		var dateOk = String($(this).data("date-ok")) === "1";
		var allowExp = String($(this).data("allow-expired")) === "1";
		var curKm = parseInt($(this).val() || "0", 10);
		if (kmEnd > 0 && curKm > 0) {
			var valid = (dateOk && curKm <= kmEnd);
			var $b = $("#rpp_war_bearer");
			if (!valid) {
				$b.val("customer");
				if (!allowExp) {
					$b.find("option").each(function() {
						if ($(this).val() !== "customer") $(this).prop("disabled", true);
					});
				}
			} else {
				$b.find("option").prop("disabled", false);
				$b.val("workshop");
			}
		}
	});
});
</script>
<?php
llxFooter();
$db->close();
