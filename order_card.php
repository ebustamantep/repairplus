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
	$selSocId = GETPOSTINT('fk_soc');
	$custName = trim((string) GETPOST('customer_name', 'alphanohtml'));
	$custIdProf = trim((string) GETPOST('customer_idprof', 'alphanohtml'));
	$custPhone = trim((string) GETPOST('customer_phone', 'alphanohtml'));
	$custAddress = trim((string) GETPOST('customer_address', 'alphanohtml'));

	$object->device_type = trim((string) GETPOST('device_type', 'alphanohtml'));
	$object->device_brand = trim((string) GETPOST('device_brand', 'alphanohtml'));
	$object->device_model = trim((string) GETPOST('device_model', 'alphanohtml'));
	$object->device_serial = trim((string) GETPOST('device_serial', 'alphanohtml'));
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
	$object->customer_name = trim((string) GETPOST('customer_name', 'alphanohtml'));
	$object->customer_idprof = trim((string) GETPOST('customer_idprof', 'alphanohtml'));
	$object->customer_phone = trim((string) GETPOST('customer_phone', 'alphanohtml'));
	$object->customer_address = trim((string) GETPOST('customer_address', 'alphanohtml'));
	$object->device_type = trim((string) GETPOST('device_type', 'alphanohtml'));
	$object->device_brand = trim((string) GETPOST('device_brand', 'alphanohtml'));
	$object->device_model = trim((string) GETPOST('device_model', 'alphanohtml'));
	$object->device_serial = trim((string) GETPOST('device_serial', 'alphanohtml'));
	$object->issue_description = trim((string) GETPOST('issue_description', 'alphanohtml'));
	$object->accessories = trim((string) GETPOST('accessories', 'alphanohtml'));
	$object->technical_report = trim((string) GETPOST('technical_report', 'alphanohtml'));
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
if ($action == 'register_advance' && $permtowrite && $object->id > 0) {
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
if ($action == 'addline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED) {
	$fk_product = GETPOSTINT('fk_product');
	$line_type = GETPOSTINT('line_type');
	$label = trim((string) GETPOST('label', 'alphanohtml'));
	$qty = (float) price2num(GETPOST('qty', 'alpha'), 'MS');
	$price_ttc = (float) price2num(GETPOST('price_ttc', 'alpha'), 'MU');
	$tva_tx = (GETPOST('tva_tx', 'alpha') !== '' ? (float) price2num(GETPOST('tva_tx', 'alpha'), 'MU') : -1.0);
	$fk_wh = GETPOSTINT('line_warehouse');

	$resLine = $object->addLine($user, $fk_product, $label, $qty, $price_ttc, $tva_tx, $line_type, $fk_wh);
	if ($resLine > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), null, 'errors');
	}
}

// Delete line
if ($action == 'deleteline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED) {
	$lineid = GETPOSTINT('lineid');
	if ($object->deleteLine($user, $lineid) > 0) {
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id));
		exit;
	}
}

// Finalize, generate Final Invoice, deduct advance & spare parts stock, and record final payment
if ($action == 'finalize_bill' && $permtowrite && $object->id > 0) {
	$payMode = GETPOST('final_paiement_code', 'aZ09');
	$bankAccId = GETPOSTINT('final_account_id');
	$payAmount = (GETPOST('final_pay_amount', 'alpha') !== '' ? (float) price2num(GETPOST('final_pay_amount', 'alpha'), 'MT') : -1.0);
	$payRef = trim((string) GETPOST('final_num_payment', 'alphanohtml'));

	$finalFacId = $object->createFinalInvoice($user, $payMode, $bankAccId, $payAmount, $payRef, '', true);
	if ($finalFacId > 0) {
		$fInv = new Facture($db);
		$fInv->fetch($finalFacId);
		setEventMessages($langs->trans('RppMsgFinalInvoiceCreated', $fInv->ref), null, 'mesgs');
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&autoprint_invoice=1');
		exit;
	} else {
		setEventMessages($langs->trans($object->error ? $object->error : 'Error'), $object->errors, 'errors');
	}
}

// Delete order
if ($action == 'delete' && $permtodelete && $object->id > 0 && empty($object->fk_facture_final)) {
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
.rpp-ac-results { position: absolute; z-index: 1000; background: #fff; border: 1px solid #94a3b8; border-radius: 4px; max-height: 220px; overflow-y: auto; width: 340px; box-shadow: 0 4px 10px rgba(0,0,0,0.15); display: none; }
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
	print '<input type="hidden" name="fk_soc" id="rpp_fk_soc" value="'.((int) $object->fk_soc).'">';

	print '<div class="rpp-grid">';

	// 1. Customer Card
	print '<div class="rpp-card">';
	print '<h3><span class="fa fa-user paddingrightonly"></span>'.$langs->trans('RppCustomerSection').'</h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('RppExistingCustomer').'</td><td style="position:relative;">';
	print '<input type="text" id="rpp_customer_search" class="flat minwidth250" placeholder="Buscar cliente por nombre o CI/RIF..." autocomplete="off">';
	print '<div id="rpp_customer_ac" class="rpp-ac-results"></div>';
	print '</td></tr>';
	print '<tr><td class="fieldrequired">'.$langs->trans('RppCustomerName').'</td><td><input type="text" name="customer_name" id="rpp_customer_name" class="flat minwidth250" required value="'.dol_escape_htmltag((string) $object->customer_name).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerIdProf').'</td><td><input type="text" name="customer_idprof" id="rpp_customer_idprof" class="flat minwidth200" placeholder="V-12345678 / J-..." value="'.dol_escape_htmltag((string) $object->customer_idprof).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerPhone').'</td><td><input type="text" name="customer_phone" id="rpp_customer_phone" class="flat minwidth200" value="'.dol_escape_htmltag((string) $object->customer_phone).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppCustomerAddress').'</td><td><textarea name="customer_address" id="rpp_customer_address" class="flat minwidth250" rows="2">'.dol_escape_htmltag((string) $object->customer_address).'</textarea></td></tr>';
	print '</table>';
	print '</div>';

	// 2. Device Card
	print '<div class="rpp-card">';
	print '<h3><span class="fa fa-laptop paddingrightonly"></span>'.$langs->trans('RppDeviceSection').'</h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans('RppDeviceType').'</td><td><input type="text" name="device_type" class="flat minwidth200" required placeholder="Ej: Laptop, Celular, TV, Impresora..." value="'.dol_escape_htmltag((string) $object->device_type).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppDeviceBrand').' / '.$langs->trans('RppDeviceModel').'</td><td>';
	print '<input type="text" name="device_brand" class="flat maxwidth125" placeholder="'.$langs->trans('RppDeviceBrand').'" value="'.dol_escape_htmltag((string) $object->device_brand).'"> ';
	print '<input type="text" name="device_model" class="flat maxwidth150" placeholder="'.$langs->trans('RppDeviceModel').'" value="'.dol_escape_htmltag((string) $object->device_model).'">';
	print '</td></tr>';
	print '<tr><td>'.$langs->trans('RppDeviceSerial').'</td><td><input type="text" name="device_serial" class="flat minwidth200" placeholder="S/N o IMEI" value="'.dol_escape_htmltag((string) $object->device_serial).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppAccessories').'</td><td><input type="text" name="accessories" class="flat minwidth250" placeholder="Ej: Cargador, forro, cable..." value="'.dol_escape_htmltag((string) $object->accessories).'"></td></tr>';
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
	$head = repairplusOrderPrepareHead($object);
	print dol_get_fiche_head($head, 'card', $langs->trans('RppTabOrderCard'), -1, 'fa-tools');

	$linkback = '<a href="'.dol_buildpath('/repairplus/order_list.php', 1).'">'.$langs->trans('BackToList').'</a>';
	$morehtmlref = '<div class="refidno">';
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
	if ($permtodelete && empty($object->fk_facture_final)) {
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

	// Right: Device & Technical Diagnosis
	print '<div class="rpp-card">';
	print '<h3><span class="fa fa-laptop paddingrightonly"></span>'.$langs->trans('RppDeviceSection').'</h3>';
	print '<table class="border centpercent">';
	print '<tr><td class="titlefield">'.$langs->trans('RppDeviceType').'</td><td><input type="text" name="device_type" class="flat minwidth200" value="'.dol_escape_htmltag($object->device_type).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppDeviceBrand').' / '.$langs->trans('RppDeviceModel').'</td><td>';
	print '<input type="text" name="device_brand" class="flat maxwidth125" value="'.dol_escape_htmltag($object->device_brand).'"> ';
	print '<input type="text" name="device_model" class="flat maxwidth150" value="'.dol_escape_htmltag($object->device_model).'">';
	print '</td></tr>';
	print '<tr><td>'.$langs->trans('RppDeviceSerial').'</td><td><input type="text" name="device_serial" class="flat minwidth200" value="'.dol_escape_htmltag($object->device_serial).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppAccessories').'</td><td><input type="text" name="accessories" class="flat minwidth250" value="'.dol_escape_htmltag($object->accessories).'"></td></tr>';
	print '<tr><td>'.$langs->trans('RppIssueDescription').'</td><td><textarea name="issue_description" class="flat minwidth250" rows="2">'.dol_escape_htmltag($object->issue_description).'</textarea></td></tr>';
	print '<tr><td><b>'.$langs->trans('RppTechnicalReport').'</b></td><td><textarea name="technical_report" class="flat minwidth250" rows="2" placeholder="Diagnóstico técnico y trabajos realizados...">'.dol_escape_htmltag($object->technical_report).'</textarea></td></tr>';
	print '</table>';
	if ($permtowrite) {
		print '<div class="right" style="margin-top:8px;"><button type="submit" class="button"><span class="fa fa-save paddingrightonly"></span>'.$langs->trans('Save').'</button></div>';
	}
	print '</div>';

	print '</div>'; // end rpp-grid
	print '</form>';

	// Optional: Register Advance Payment if not yet registered
	if ($permtowrite && empty($object->fk_facture_advance) && empty($object->fk_facture_final)) {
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

	if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED) {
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

		print '<div style="position:relative; flex:1; min-width:220px;"><label class="small"><b>'.$langs->trans('RppProduct').' (Buscar en Stock)</b></label><br>';
		print '<input type="text" id="rpp_product_search" class="flat centpercent" placeholder="Escriba código o nombre del repuesto..." autocomplete="off">';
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

		print '<div><button type="submit" class="butAction" style="margin:0;"><span class="fa fa-plus paddingrightonly"></span>Agregar</button></div>';
		print '</div>';
		print '</form>';
	}

	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th>Tipo</th>';
	print '<th>'.$langs->trans('RppLabel').'</th>';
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
			print '<td class="right">'.price2num($line->qty, 'MS').'</td>';
			print '<td class="right">'.repairplus_ticket_amount($line->price_ttc, $conf->currency).'</td>';
			print '<td class="right">'.price2num($line->tva_tx, 'MU').'%</td>';
			print '<td class="right"><b>'.repairplus_ticket_amount($line->total_ttc, $conf->currency).'</b></td>';
			print '<td class="center">';
			if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED) {
				print '<a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&action=deleteline&lineid='.((int) $line->id).'&token='.newToken().'"><span class="fa fa-trash"></span></a>';
			}
			print '</td>';
			print '</tr>';
		}
	} else {
		print '<tr><td colspan="7" class="center opacitymedium">'.$langs->trans('RppNoLinesYet').'</td></tr>';
	}
	print '</table>';
	print '</div>';

	// ============================================================
	// 5. FINANCIAL SUMMARY & FINAL INVOICE / PAYMENT SECTION
	// ============================================================
	$remainToPay = $object->getRemainingToPay();

	print '<div class="rpp-grid">';
	print '<div class="rpp-summary-box">';
	print '<div class="rpp-summary-row"><span>'.$langs->trans('RppTicketSubtotal').':</span><span>'.repairplus_ticket_amount($object->total_ht, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row"><span>'.$langs->trans('RppTicketVat').':</span><span>'.repairplus_ticket_amount($object->total_tva, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row total"><span>'.$langs->trans('RppTotalOrder').':</span><span>'.repairplus_ticket_amount($object->total_ttc, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row advance"><span>'.$langs->trans('RppLessAdvance').':</span><span>-'.repairplus_ticket_amount($object->advance_amount, $conf->currency).'</span></div>';
	print '<div class="rpp-summary-row remain"><span>'.$langs->trans('RppRemainingToPay').':</span><span>'.repairplus_ticket_amount($remainToPay, $conf->currency).'</span></div>';
	print '</div>';

	print '<div class="rpp-card">';
	if ($object->fk_facture_final > 0) {
		$fInv = new Facture($db);
		$fInv->fetch($object->fk_facture_final);
		print '<h3><span class="fa fa-check-circle" style="color:#198754;"></span> '.$langs->trans('RppStatusDelivered').'</h3>';
		print '<p>'.$langs->trans('RppFinalInvoice').': '.$fInv->getNomUrl(1).'</p>';
		print '<p><a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=80mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (80mm)</a> ';
		print '<a class="butAction" style="background:#198754; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=58mm').'">🧾 '.$langs->trans('RppBtnPrintInvoiceTicket').' (58mm)</a></p>';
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
		print '</table>';
		print '<div class="right" style="margin-top:10px;">';
		print '<button type="submit" class="butAction" style="background:#198754; color:#fff;"><span class="fa fa-check-double paddingrightonly"></span>'.$langs->trans('RppBtnFinalizeAndBill').'</button>';
		print '</div>';
		print '</form>';
	} else {
		print '<h3><span class="fa fa-info-circle paddingrightonly"></span>'.$langs->trans('RppBtnFinalizeAndBill').'</h3>';
		print '<p class="opacitymedium">Anexe al menos un repuesto o línea de mano de obra para habilitar la facturación y cobro final.</p>';
	}
	print '</div>';
	print '</div>';

	print dol_get_fiche_end();

	if (GETPOSTINT('autoprint_invoice') && $object->fk_facture_final > 0) {
		$autoUrl = $ticketUrl.'?id='.((int) $object->id).'&type=invoice&autoprint=1';
		print '<script>window.open("'.dol_escape_js($autoUrl).'", "_blank", "width=460,height=720");</script>';
	}
}
?>
<script>
$(document).ready(function() {
	var ajaxUrl = "<?php echo dol_escape_js($ajaxUrl); ?>";

	// Customer autocomplete on creation form
	var custTimer = null;
	$("#rpp_customer_search").on("input", function() {
		var q = $(this).val();
		clearTimeout(custTimer);
		if (q.length < 1) {
			$("#rpp_customer_ac").hide();
			return;
		}
		custTimer = setTimeout(function() {
			$.getJSON(ajaxUrl, { action: "search_customer", q: q }, function(data) {
				var box = $("#rpp_customer_ac").empty();
				if (!data || !data.items || !data.items.length) {
					box.hide();
					return;
				}
				$.each(data.items, function(i, item) {
					var div = $('<div class="rpp-ac-item"></div>');
					div.text(item.name + (item.idprof ? " (" + item.idprof + ")" : "") + (item.phone ? " - " + item.phone : ""));
					div.on("click", function() {
						$("#rpp_fk_soc").val(item.id);
						$("#rpp_customer_name").val(item.name);
						$("#rpp_customer_idprof").val(item.idprof);
						$("#rpp_customer_phone").val(item.phone);
						$("#rpp_customer_address").val(item.address);
						$("#rpp_customer_search").val(item.name);
						box.hide();
					});
					box.append(div);
				});
				box.show();
			});
		}, 180);
	});

	// Product / Spare part autocomplete on order card
	var prodTimer = null;
	$("#rpp_product_search").on("input focus", function() {
		var q = $(this).val();
		clearTimeout(prodTimer);
		prodTimer = setTimeout(function() {
			$.getJSON(ajaxUrl, { action: "search_products", q: q }, function(data) {
				var box = $("#rpp_product_ac").empty();
				if (!data || !data.items || !data.items.length) {
					box.hide();
					return;
				}
				$.each(data.items, function(i, item) {
					var div = $('<div class="rpp-ac-item"></div>');
					var stockInfo = (item.type == 0 ? " [Stock: " + item.stock + "]" : " [Servicio]");
					div.text(item.full_label + " — $" + Number(item.price_ttc).toFixed(2) + stockInfo);
					div.on("click", function() {
						$("#rpp_line_fk_product").val(item.id);
						$("#rpp_line_type").val(item.type == 1 ? "1" : "0");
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
		}, 180);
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
});
</script>
<?php
llxFooter();
$db->close();
