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
 * \file    repairplus/pos_repair.php
 * \ingroup repairplus
 * \brief   TakePOS Modal UI for Repair Service Orders:
 *          - List / filter active repair orders
 *          - Create new repair order with customer data, device fields, date range & advance ticket
 *          - Attach stock spare parts & labor lines
 *          - Finalize & bill (either immediate payment + 80/58mm ticket or open in POSPlus multimoneda popup)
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

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/repairplus/lib/repairplus.lib.php');
dol_include_once('/repairplus/class/repairorder.class.php');

$langs->loadLangs(array('main', 'bills', 'companies', 'cashdesk', 'repairplus@repairplus'));

if (!$user->hasRight('takepos', 'run') && !$user->hasRight('repairplus', 'order', 'read')) {
	accessforbidden();
}
$permtowrite = ($user->hasRight('takepos', 'run') || $user->hasRight('repairplus', 'order', 'write'));

$terminal = (!empty($_SESSION['takeposterminal']) ? (string) $_SESSION['takeposterminal'] : '1');
$id = GETPOSTINT('id');
$action = GETPOST('action', 'aZ09');
$tab = GETPOST('tab', 'aZ09'); // 'list', 'new', 'view'
if (empty($tab)) {
	$tab = ($id > 0 ? 'view' : 'list');
}

$errmsg = '';
$okmsg = '';
$openPosInvoiceId = 0;
$autoTicketType = '';

$object = new RepairOrder($db);
if ($id > 0) {
	$object->fetch($id);
}

// 1. Create new order from POS modal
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
	$dtStart = repairplus_getpost_datetime('date_start');
	$dtEnd = repairplus_getpost_datetime('date_end_planned');
	$object->date_start = ($dtStart > 0 ? $dtStart : dol_now());
	$object->date_end_planned = ($dtEnd > 0 ? $dtEnd : 0);
	$object->fk_warehouse = GETPOSTINT('fk_warehouse');
	$object->pos_source = $terminal;

	$advAmount = (float) price2num(GETPOST('advance_amount', 'alpha'), 'MT');
	$payMode = GETPOST('paiement_code', 'aZ09');
	$bankAccId = GETPOSTINT('account_id');
	$payRef = trim((string) GETPOST('num_payment', 'alphanohtml'));

	$db->begin();
	$resSoc = $object->resolveOrCreateCustomer($user, $custName, $custIdProf, $custPhone, $custAddress, $selSocId);
	if ($resSoc <= 0) {
		$db->rollback();
		$errmsg = $langs->trans($object->error ? $object->error : 'Error');
		$tab = 'new';
	} else {
		$newId = $object->create($user);
		if ($newId <= 0) {
			$db->rollback();
			$errmsg = $langs->trans($object->error ? $object->error : 'Error');
			$tab = 'new';
		} else {
			$advOk = true;
			if ($advAmount > 0) {
				$advFacId = $object->createAdvanceInvoice($user, $advAmount, $payMode, $bankAccId, $payRef, $terminal, true);
				if ($advFacId <= 0) {
					$advOk = false;
					$errmsg = $langs->trans($object->error ? $object->error : 'Error');
				}
			}
			if ($advOk) {
				$db->commit();
				$id = $object->id;
				$object->fetch($id);
				$tab = 'view';
				$okmsg = $langs->trans('RppMsgOrderCreated', $object->ref);
				$autoTicketType = 'service';
			} else {
				$db->rollback();
				$tab = 'new';
			}
		}
	}
}

// 2. Add spare part or labor line in POS modal
if ($action == 'addline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
	$fk_product = GETPOSTINT('fk_product');
	$line_type = GETPOSTINT('line_type');
	$label = trim((string) GETPOST('label', 'alphanohtml'));
	$qty = (float) price2num(GETPOST('qty', 'alpha'), 'MS');
	$price_ttc = (float) price2num(GETPOST('price_ttc', 'alpha'), 'MU');
	$tva_tx = (GETPOST('tva_tx', 'alpha') !== '' ? (float) price2num(GETPOST('tva_tx', 'alpha'), 'MU') : -1.0);
	$cost_bearer = GETPOST('cost_bearer', 'aZ09');
	$fk_user_tech = GETPOSTINT('fk_user_tech');

	if ($object->addLine($user, $fk_product, $label, $qty, $price_ttc, $tva_tx, $line_type, $object->fk_warehouse, '', $cost_bearer, $fk_user_tech) > 0) {
		$object->fetch($object->id);
		$okmsg = $langs->trans('RecordSaved');
	} else {
		$errmsg = $langs->trans($object->error ? $object->error : 'Error');
	}
	$tab = 'view';
}

// 3. Delete line
if ($action == 'deleteline' && $permtowrite && $object->id > 0 && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
	$lineid = GETPOSTINT('lineid');
	$object->deleteLine($user, $lineid);
	$object->fetch($object->id);
	$tab = 'view';
}

// 3b. Open linked warranty / post-delivery order from TakePOS modal
if ($action == 'create_warranty' && $permtowrite && $object->id > 0) {
	$curKm = GETPOSTINT('current_km');
	$wIssue = trim((string) GETPOST('warranty_issue', 'alphanohtml'));
	$defBearer = GETPOST('default_cost_bearer', 'aZ09');
	$techId = GETPOSTINT('fk_user_tech');

	$newGarId = $object->createWarrantyOrder($user, $wIssue, $curKm, $defBearer, $techId);
	if ($newGarId > 0) {
		$id = (int) $newGarId;
		$object = new RepairOrder($db);
		$object->fetch($id);
		$okmsg = $langs->trans('RppMsgWarrantyCreated', $object->ref);
	} else {
		$errmsg = $langs->trans($object->error ? $object->error : 'Error');
	}
	$tab = 'view';
}

// 3c. Close zero-charge warranty / post-delivery order directly from TakePOS modal
if ($action == 'close_warranty_zero' && $permtowrite && $object->id > 0) {
	if ($object->closeWarrantyWithoutInvoice($user) > 0) {
		$object->fetch($object->id);
		$okmsg = $langs->trans('RppMsgWarrantyClosedZero', $object->ref);
		$autoTicketType = 'warranty';
	} else {
		$errmsg = $langs->trans($object->error ? $object->error : 'Error');
	}
	$tab = 'view';
}

// 4. Finalize & record payment directly + open 80/58mm Invoice / Warranty Ticket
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
	$usePosplusPopup = GETPOSTINT('use_posplus_popup');

	if ($usePosplusPopup) {
		// Create draft final invoice (with customer-payable spare parts & advance deduction) and hand it to POSPlus multimoneda popup
		$finalFacId = $object->createFinalInvoice($user, $payMode, $bankAccId, 0, '', $terminal, false);
		if ($finalFacId > 0) {
			$openPosInvoiceId = (int) $finalFacId;
		} elseif ($finalFacId === 0) {
			$object->fetch($object->id);
			$okmsg = $langs->trans('RppMsgWarrantyClosedZero', $object->ref);
			$autoTicketType = 'warranty';
		} else {
			$errmsg = $langs->trans($object->error ? $object->error : 'Error');
		}
	} else {
		$finalFacId = $object->createFinalInvoice($user, $payMode, $bankAccId, $payAmount, $payRef, $terminal, true);
		if ($finalFacId > 0) {
			$fInv = new Facture($db);
			$fInv->fetch($finalFacId);
			$object->fetch($object->id);
			$okmsg = $langs->trans('RppMsgFinalInvoiceCreated', ($fInv->ref ? $fInv->ref : (string) $finalFacId));
			$autoTicketType = ((int) $object->order_kind !== RepairOrder::KIND_STANDARD ? 'warranty' : 'invoice');
		} elseif ($finalFacId === 0) {
			$object->fetch($object->id);
			$okmsg = $langs->trans('RppMsgWarrantyClosedZero', $object->ref);
			$autoTicketType = 'warranty';
		} else {
			$errmsg = $langs->trans($object->error ? $object->error : 'Error');
		}
	}
	$tab = 'view';
}

$posPaymentModes = repairplus_get_pos_payment_modes($db, $terminal);
$paymentModes = repairplus_get_payment_modes($db, $terminal);
$bankAccounts = repairplus_get_bank_accounts($db);
$warehouses = repairplus_get_warehouses($db);
$defaultAccId = repairplus_get_default_account($db, 'LIQ', $terminal);
$defaultWhId = getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0);
if ($defaultWhId <= 0 && !empty($warehouses)) {
	reset($warehouses);
	$defaultWhId = (int) key($warehouses);
}

$costBearers = repairplus_get_cost_bearers($langs);
$internalUsers = repairplus_get_internal_users($db);

$ajaxUrl = dol_buildpath('/repairplus/ajax_repair.php', 1);
$ticketUrl = dol_buildpath('/repairplus/ticket.php', 1);

top_httphead('text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?php echo dol_escape_htmltag($langs->trans('RppMenuTitle')); ?></title>
<script src="<?php echo DOL_URL_ROOT; ?>/includes/jquery/js/jquery.min.js"></script>
<style>
* { box-sizing: border-box; }
body {
	margin: 0;
	padding: 12px 16px;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
	font-size: 13.5px;
	background: #f1f5f9;
	color: #1e293b;
}
.pos-nav {
	display: flex;
	gap: 8px;
	align-items: center;
	margin-bottom: 12px;
	padding-bottom: 8px;
	border-bottom: 2px solid #cbd5e1;
}
.pos-btn {
	display: inline-block;
	padding: 7px 14px;
	border-radius: 6px;
	border: 1px solid #94a3b8;
	background: #fff;
	color: #1e293b;
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
	font-size: 13px;
}
.pos-btn.primary { background: #0d6efd; color: #fff; border-color: #0a58ca; }
.pos-btn.success { background: #198754; color: #fff; border-color: #146c43; }
.pos-btn.warn { background: #f59e0b; color: #fff; border-color: #d97706; }
.pos-card {
	background: #fff;
	border: 1px solid #cbd5e1;
	border-radius: 8px;
	padding: 12px 14px;
	margin-bottom: 12px;
}
.pos-card h3 { margin: 0 0 10px 0; font-size: 14px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 5px; }
.pos-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media (max-width: 780px) { .pos-grid { grid-template-columns: 1fr; } }
table.pos-tbl { width: 100%; border-collapse: collapse; }
table.pos-tbl th, table.pos-tbl td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
table.pos-tbl th { background: #f8fafc; font-weight: 600; color: #475569; }
input[type="text"], input[type="number"], input[type="date"], input[type="datetime-local"], select, textarea {
	padding: 6px 8px;
	border: 1px solid #94a3b8;
	border-radius: 4px;
	font-size: 13px;
	width: 100%;
}
.msg-err { background: #fee2e2; border: 1px solid #ef4444; color: #991b1b; padding: 8px 12px; border-radius: 6px; margin-bottom: 10px; font-weight: 600; }
.msg-ok { background: #dcfce7; border: 1px solid #22c55e; color: #166534; padding: 8px 12px; border-radius: 6px; margin-bottom: 10px; font-weight: 600; }
.ac-list { position: absolute; top: 100%; left: 0; z-index: 9999; background: #fff; border: 1px solid #64748b; border-radius: 4px; max-height: 220px; overflow-y: auto; min-width: 280px; width: 100%; box-shadow: 0 6px 16px rgba(0,0,0,0.2); display: none; }
.ac-item { padding: 6px 10px; cursor: pointer; border-bottom: 1px solid #f1f5f9; font-size: 12.5px; }
.ac-item:hover { background: #eff6ff; }
</style>
</head>
<body>

<?php if ($openPosInvoiceId > 0) { ?>
<script>
if (window.parent && typeof window.parent.RepairplusPayInvoiceInPOS === "function") {
	window.parent.RepairplusPayInvoiceInPOS(<?php echo (int) $openPosInvoiceId; ?>);
}
</script>
<?php } ?>

<div class="pos-nav">
	<a class="pos-btn <?php echo ($tab == 'list' ? 'primary' : ''); ?>" href="<?php echo $_SERVER['PHP_SELF'].'?tab=list'; ?>">📋 <?php echo $langs->trans('RppMenuListOrders'); ?></a>
	<a class="pos-btn <?php echo ($tab == 'new' ? 'primary' : ''); ?>" href="<?php echo $_SERVER['PHP_SELF'].'?tab=new'; ?>">➕ <?php echo $langs->trans('RppMenuNewOrder'); ?></a>
	<?php if ($object->id > 0) { ?>
		<a class="pos-btn <?php echo ($tab == 'view' ? 'primary' : ''); ?>" href="<?php echo $_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view'; ?>">🔧 <?php echo dol_escape_htmltag($object->ref); ?></a>
	<?php } ?>
</div>

<?php
if ($errmsg !== '') {
	print '<div class="msg-err">'.dol_escape_htmltag($errmsg).'</div>';
}
if ($okmsg !== '') {
	print '<div class="msg-ok">'.dol_escape_htmltag($okmsg).'</div>';
}

if ($tab == 'new') {
	// ============================================================
	// POS MODAL: NEW REPAIR SERVICE ORDER & ADVANCE TICKET
	// ============================================================
	$nowStr = repairplus_print_date(dol_now(), '%Y-%m-%dT%H:%M');
	$estStr = repairplus_print_date(dol_now() + 86400 * 2, '%Y-%m-%d');

	print '<form method="post" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.currentToken().'">';
	print '<input type="hidden" name="action" value="add">';

	print '<div class="pos-grid">';

	// Customer block
	$sqlSoc = "SELECT rowid, nom, siren, tva_intra, phone, address, town FROM ".MAIN_DB_PREFIX."societe";
	$sqlSoc .= " WHERE entity IN (".getEntity('societe').") AND status = 1";
	$sqlSoc .= " ORDER BY nom ASC LIMIT 500";
	$resSocList = $db->query($sqlSoc);

	print '<div class="pos-card">';
	print '<h3>👤 '.$langs->trans('RppCustomerSection').'</h3>';
	print '<div style="margin-bottom:8px;">';
	print '<label><b>'.$langs->trans('RppExistingCustomer').'</b></label>';
	print '<select name="fk_soc" id="pos_fk_soc">';
	print '<option value="0">-- '.$langs->trans('SelectThirdParty').' --</option>';
	if ($resSocList) {
		while ($objS = $db->fetch_object($resSocList)) {
			$idp = ($objS->tva_intra ? $objS->tva_intra : $objS->siren);
			$addr = trim($objS->address.($objS->town ? ', '.$objS->town : ''), ', ');
			$lbl = $objS->nom.($idp ? ' ('.$idp.')' : '');
			print '<option value="'.((int) $objS->rowid).'" data-name="'.dol_escape_htmltag((string) $objS->nom).'" data-idprof="'.dol_escape_htmltag((string) $idp).'" data-phone="'.dol_escape_htmltag((string) $objS->phone).'" data-address="'.dol_escape_htmltag((string) $addr).'">'.dol_escape_htmltag($lbl).'</option>';
		}
	}
	print '</select>';
	print '</div>';
	print '<div style="margin-bottom:8px;"><label><b>'.$langs->trans('RppCustomerName').' *</b></label><input type="text" name="customer_name" id="pos_cust_name" required></div>';
	print '<div class="pos-grid" style="margin-bottom:8px;">';
	print '<div><label><b>'.$langs->trans('RppCustomerIdProf').'</b></label><input type="text" name="customer_idprof" id="pos_cust_idprof" placeholder="V- / J-..."></div>';
	print '<div><label><b>'.$langs->trans('RppCustomerPhone').'</b></label><input type="text" name="customer_phone" id="pos_cust_phone"></div>';
	print '</div>';
	print '<div><label><b>'.$langs->trans('RppCustomerAddress').'</b></label><input type="text" name="customer_address" id="pos_cust_address"></div>';
	print '</div>';

	// Device / Vehicle block (Profile-aware)
	$posNewProfile = repairplus_get_profile_config('', $langs);
	print '<div class="pos-card">';
	print '<h3>🔧 '.dol_escape_htmltag($posNewProfile['section_title']).' <small style="font-weight:normal; color:#64748b;">('.dol_escape_htmltag($posNewProfile['label']).')</small></h3>';
	print '<div class="pos-grid" style="margin-bottom:8px;">';
	print '<div><label><b>'.dol_escape_htmltag($posNewProfile['fields']['device_type']['label']).' *</b></label><input type="text" name="device_type" required placeholder="'.dol_escape_htmltag($posNewProfile['fields']['device_type']['placeholder']).'"></div>';
	print '<div><label><b>'.dol_escape_htmltag($posNewProfile['fields']['device_serial']['label']).'</b></label><input type="text" name="device_serial" placeholder="'.dol_escape_htmltag($posNewProfile['fields']['device_serial']['placeholder']).'"></div>';
	print '</div>';
	print '<div class="pos-grid" style="margin-bottom:8px;">';
	print '<div><label><b>'.dol_escape_htmltag($posNewProfile['fields']['device_brand']['label']).'</b></label><input type="text" name="device_brand" placeholder="'.dol_escape_htmltag($posNewProfile['fields']['device_brand']['placeholder']).'"></div>';
	print '<div><label><b>'.dol_escape_htmltag($posNewProfile['fields']['device_model']['label']).'</b></label><input type="text" name="device_model" placeholder="'.dol_escape_htmltag($posNewProfile['fields']['device_model']['placeholder']).'"></div>';
	print '</div>';
	if (!empty($posNewProfile['extra_fields'])) {
		print '<div class="pos-grid" style="margin-bottom:8px;">';
		foreach ($posNewProfile['extra_fields'] as $efKey => $efDef) {
			print '<div><label><b>'.dol_escape_htmltag($efDef['label']).'</b></label>';
			if ($efDef['type'] === 'select' && !empty($efDef['options'])) {
				print '<select name="'.dol_escape_htmltag($efKey).'">';
				foreach ($efDef['options'] as $optK => $optL) {
					print '<option value="'.dol_escape_htmltag((string) $optK).'">'.dol_escape_htmltag((string) $optL).'</option>';
				}
				print '</select>';
			} elseif ($efDef['type'] === 'number') {
				print '<input type="number" min="0" step="1" name="'.dol_escape_htmltag($efKey).'" placeholder="'.dol_escape_htmltag(isset($efDef['placeholder']) ? $efDef['placeholder'] : '').'">';
			} else {
				print '<input type="text" name="'.dol_escape_htmltag($efKey).'" placeholder="'.dol_escape_htmltag(isset($efDef['placeholder']) ? $efDef['placeholder'] : '').'">';
			}
			print '</div>';
		}
		print '</div>';
	}
	print '<div style="margin-bottom:8px;"><label><b>'.dol_escape_htmltag($posNewProfile['fields']['accessories']['label']).'</b></label><input type="text" name="accessories" placeholder="'.dol_escape_htmltag($posNewProfile['fields']['accessories']['placeholder']).'"></div>';
	print '<div><label><b>'.$langs->trans('RppIssueDescription').' *</b></label><textarea name="issue_description" rows="2" required placeholder="Falla reportada..."></textarea></div>';
	print '</div>';

	print '</div>'; // end pos-grid

	// Dates & Advance block
	print '<div class="pos-card">';
	print '<h3>📅 '.$langs->trans('RppDatesAndAdvanceSection').'</h3>';
	print '<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap:10px;">';
	print '<div><label><b>'.$langs->trans('RppDateStart').' *</b></label><input type="datetime-local" name="date_start" required value="'.dol_escape_htmltag($nowStr).'"></div>';
	print '<div><label><b>'.$langs->trans('RppDateEndPlanned').'</b></label><input type="date" name="date_end_planned" value="'.dol_escape_htmltag($estStr).'"></div>';
	print '<div><label><b>'.$langs->trans('RppAdvanceAmount').' ('.$conf->currency.')</b> <span id="pos_adv_eq" style="color:#0284c7; font-size:12px;"></span></label><input type="number" step="0.01" min="0" name="advance_amount" id="pos_adv_amount" value="0.00"></div>';
	print '<div><label><b>'.$langs->trans('RppPaymentMode').' (POS)</b></label>';
	print '<select name="paiement_code" class="pos-paymode-select" data-acc-target="#pos_adv_accid" data-amt-source="#pos_adv_amount" data-eq-target="#pos_adv_eq">';
	foreach ($posPaymentModes as $pCode => $pm) {
		$optText = $pm['label'].($pm['account_label'] ? ' — '.$pm['account_label'].' ['.$pm['currency'].']' : '');
		print '<option value="'.dol_escape_htmltag($pCode).'" data-accountid="'.((int) $pm['accountid']).'" data-currency="'.dol_escape_htmltag($pm['currency']).'" data-rate="'.((float) $pm['rate']).'">'.dol_escape_htmltag($optText).'</option>';
	}
	print '</select>';
	print '<input type="hidden" name="account_id" id="pos_adv_accid" value="'.((int) $defaultAccId).'">';
	print '</div>';
	print '<div><label><b>'.$langs->trans('RppPaymentRef').'</b></label><input type="text" name="num_payment" placeholder="Ref / Confirmación..."></div>';
	if (!empty($warehouses)) {
		print '<div><label><b>'.$langs->trans('RppWarehouse').'</b></label><select name="fk_warehouse">';
		foreach ($warehouses as $wId => $wLabel) {
			print '<option value="'.((int) $wId).'"'.($wId == $defaultWhId ? ' selected' : '').'>'.dol_escape_htmltag($wLabel).'</option>';
		}
		print '</select></div>';
	}
	print '</div>';
	print '</div>';

	print '<div style="text-align:center;">';
	print '<button type="submit" class="pos-btn success" style="font-size:15px; padding:10px 24px;">✅ '.$langs->trans('RppBtnCreateOrder').'</button>';
	print '</div>';
	print '</form>';
} elseif ($tab == 'view' && $object->id > 0) {
	// ============================================================
	// POS MODAL: VIEW ORDER, ATTACH SPARE PARTS, PRINT TICKETS & BILL
	// ============================================================
	$isWarrantyOrder = ((int) $object->order_kind !== RepairOrder::KIND_STANDARD);
	$posViewProfile = repairplus_get_profile_config($object->business_profile, $langs);
	$parentOrder = null;
	if ((int) $object->fk_parent_order > 0) {
		$tmpP = new RepairOrder($db);
		if ($tmpP->fetch((int) $object->fk_parent_order) > 0) {
			$parentOrder = $tmpP;
		}
	}

	print '<div class="pos-card" style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px;">';
	print '<div>';
	print '<b style="font-size:16px;">'.dol_escape_htmltag($object->ref).'</b> ';
	if ((int) $object->order_kind === RepairOrder::KIND_WARRANTY) {
		print '<span style="background:#dbeafe; color:#1e40af; padding:2px 8px; border-radius:999px; font-size:11.5px; font-weight:700;">'.$langs->trans('RppOrderKindWarranty').'</span> ';
	} elseif ((int) $object->order_kind === RepairOrder::KIND_POST_DELIVERY) {
		print '<span style="background:#fef3c7; color:#92400e; padding:2px 8px; border-radius:999px; font-size:11.5px; font-weight:700;">'.$langs->trans('RppOrderKindPostDelivery').'</span> ';
	}
	if ($parentOrder) {
		print '<small>('.$langs->trans('RppParentOrder').': <a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $parentOrder->id).'&tab=view"><b>'.dol_escape_htmltag($parentOrder->ref).'</b></a>)</small> ';
	}
	print '— '.dol_escape_htmltag($object->customer_name);
	if ($object->customer_idprof) {
		print ' ('.dol_escape_htmltag($object->customer_idprof).')';
	}
	$extraMeta = array();
	if (!empty($posViewProfile['extra_fields'])) {
		foreach ($posViewProfile['extra_fields'] as $efKey => $efDef) {
			$v = $object->getExtraFieldValue($efKey);
			if ($v !== '') {
				$extraMeta[] = $efDef['label'].': '.($efKey === 'odometer_km' ? ((int) $v).' km' : $v);
			}
		}
	}
	print '<br><span style="color:#475569;">'.dol_escape_htmltag($object->getDeviceSummary()).(!empty($extraMeta) ? ' | '.dol_escape_htmltag(implode(' | ', $extraMeta)) : '').' | '.dol_escape_htmltag($object->issue_description).'</span>';
	print '</div>';
	print '<div style="display:flex; flex-wrap:wrap; gap:6px;">';
	print '<a class="pos-btn primary" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=service&width=80mm').'">🖨 Ticket Servicio (80mm)</a>';
	print '<a class="pos-btn primary" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=service&width=58mm').'">🖨 Ticket Servicio (58mm)</a>';
	if ($isWarrantyOrder) {
		print '<a class="pos-btn warn" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=80mm').'">🛡 Ticket Garantía (80mm)</a>';
		print '<a class="pos-btn warn" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=58mm').'">🛡 Ticket Garantía (58mm)</a>';
	}
	if ($object->fk_facture_final > 0) {
		print '<a class="pos-btn success" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=80mm').'">🧾 Ticket Factura (80mm)</a>';
		print '<a class="pos-btn success" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=58mm').'">🧾 Ticket Factura (58mm)</a>';
	}
	print '</div>';
	print '</div>';

	// Attach spare parts from stock & labor
	print '<div class="pos-card">';
	print '<h3>📦 '.$langs->trans('RppLinesSection').'</h3>';
	if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; margin-bottom:10px; background:#f8fafc; padding:8px; border-radius:6px;">';
		print '<input type="hidden" name="token" value="'.currentToken().'">';
		print '<input type="hidden" name="action" value="addline">';
		print '<input type="hidden" name="fk_product" id="pos_line_fk_product" value="0">';

		print '<div style="width:120px;"><label><b>Tipo</b></label><select name="line_type" id="pos_line_type"><option value="0">Repuesto</option><option value="1">Servicio</option></select></div>';
		print '<div style="flex:1; min-width:180px; position:relative;"><label><b>Producto / Servicio</b></label><input type="text" id="pos_prod_search" placeholder="Buscar producto o servicio..." autocomplete="off"><div id="pos_prod_ac" class="ac-list"></div></div>';
		print '<div style="flex:1; min-width:170px;"><label><b>'.$langs->trans('RppLabel').'</b></label><input type="text" name="label" id="pos_line_label" required></div>';
		print '<div style="width:70px;"><label><b>'.$langs->trans('RppQty').'</b></label><input type="number" step="0.01" min="0.01" name="qty" value="1"></div>';
		print '<div style="width:95px;"><label><b>'.$langs->trans('RppUnitPriceTTC').'</b></label><input type="number" step="0.01" min="0" name="price_ttc" id="pos_line_price" value="0.00" required></div>';
		print '<div style="width:65px;"><label><b>IVA %</b></label><input type="number" step="0.01" min="0" name="tva_tx" id="pos_line_tva" value="16"></div>';
		if ($isWarrantyOrder) {
			$isExpiredStrict = (((int) $object->order_kind === RepairOrder::KIND_POST_DELIVERY || ($object->warranty_valid !== null && (int) $object->warranty_valid === 0)) && !getDolGlobalInt('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 1));
			print '<div style="width:140px;"><label><b>'.$langs->trans('RppCostBearer').'</b></label><select name="cost_bearer">';
			foreach ($costBearers as $bCode => $bLabel) {
				if ($isExpiredStrict && $bCode !== RepairOrder::BEARER_CUSTOMER) {
					continue;
				}
				print '<option value="'.dol_escape_htmltag($bCode).'"'.($object->default_cost_bearer === $bCode ? ' selected' : '').'>'.dol_escape_htmltag($bLabel).'</option>';
			}
			print '</select></div>';
			if (!empty($internalUsers)) {
				print '<div style="width:140px;"><label><b>'.$langs->trans('RppAssignedTech').'</b></label><select name="fk_user_tech"><option value="0">--</option>';
				foreach ($internalUsers as $uId => $uName) {
					print '<option value="'.((int) $uId).'"'.((int) $object->fk_user_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
				}
				print '</select></div>';
			}
		}
		print '<div><button type="submit" class="pos-btn primary">➕ Anexar</button></div>';
		print '</form>';
	}

	print '<table class="pos-tbl">';
	print '<tr><th>Tipo</th><th>'.$langs->trans('RppLabel').'</th>'.($isWarrantyOrder ? '<th>'.$langs->trans('RppCostBearer').'</th>' : '').'<th>'.$langs->trans('RppQty').'</th><th>'.$langs->trans('RppUnitPriceTTC').'</th><th>'.$langs->trans('RppTotalTTC').'</th><th></th></tr>';
	if (!empty($object->lines)) {
		foreach ($object->lines as $line) {
			print '<tr>';
			print '<td>'.($line->line_type == RepairOrder::LINE_TYPE_SERVICE ? 'Servicio' : 'Repuesto').'</td>';
			print '<td><b>'.dol_escape_htmltag($line->label).'</b></td>';
			if ($isWarrantyOrder) {
				print '<td>'.repairplus_render_bearer_badge($line->cost_bearer, $langs, $line->tech_fullname).'</td>';
			}
			print '<td>'.price2num($line->qty, 'MS').'</td>';
			print '<td>'.repairplus_ticket_amount($line->price_ttc, $conf->currency).'</td>';
			print '<td><b>'.repairplus_ticket_amount($line->total_ttc, $conf->currency).'</b></td>';
			print '<td>';
			if ($permtowrite && $object->status != RepairOrder::STATUS_DELIVERED && empty($object->fk_facture_final)) {
				print '<a href="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view&action=deleteline&lineid='.((int) $line->id).'&token='.currentToken().'" style="color:#dc2626; text-decoration:none;">✖</a>';
			}
			print '</td></tr>';
		}
	} else {
		print '<tr><td colspan="'.($isWarrantyOrder ? 7 : 6).'" style="text-align:center; color:#64748b;">'.$langs->trans('RppNoLinesYet').'</td></tr>';
	}
	print '</table>';
	print '</div>';

	// Summary & Final Payment / Zero-Charge Warranty Close
	$remain = $object->getRemainingToPay();
	$payableTotals = $object->getCustomerPayableTotals();
	$assumedTotalTtc = max(0.0, (float) $object->total_ttc - (float) $payableTotals['ttc']);

	print '<div class="pos-grid">';
	print '<div class="pos-card">';
	print '<h3>💰 Resumen de Cuenta</h3>';
	print '<p><b>'.$langs->trans('RppTotalOrder').':</b> '.repairplus_ticket_amount($object->total_ttc, $conf->currency).'</p>';
	if ($isWarrantyOrder) {
		print '<p style="color:#1e40af;"><b>'.$langs->trans('RppAssumedAmount').':</b> -'.repairplus_ticket_amount($assumedTotalTtc, $conf->currency).'</p>';
	}
	if ((float) $object->advance_amount > 0.001 || !$isWarrantyOrder) {
		print '<p style="color:#0284c7;"><b>'.$langs->trans('RppLessAdvance').':</b> -'.repairplus_ticket_amount($object->advance_amount, $conf->currency).'</p>';
	}
	print '<p style="font-size:16px; color:#15803d;"><b>'.($isWarrantyOrder ? $langs->trans('RppCustomerPayable') : $langs->trans('RppRemainingToPay')).': '.repairplus_ticket_amount($remain, $conf->currency).'</b></p>';
	print '</div>';

	print '<div class="pos-card">';
	if ($object->status == RepairOrder::STATUS_DELIVERED) {
		print '<h3>✅ '.($isWarrantyOrder && empty($object->fk_facture_final) ? $langs->trans('RppStatusDeliveredWarranty') : $langs->trans('RppStatusDelivered')).'</h3>';
		if (!empty($object->date_warranty_end) || !empty($object->km_warranty_end)) {
			$wp = array();
			if (!empty($object->date_warranty_end)) {
				$wp[] = repairplus_print_date($object->date_warranty_end, '%d/%m/%Y');
			}
			if (!empty($object->km_warranty_end)) {
				$wp[] = ((int) $object->km_warranty_end).' km';
			}
			print '<p style="font-size:12.5px;"><b>'.$langs->trans('RppWarrantyValidUntil').':</b> '.dol_escape_htmltag(implode(' / ', $wp)).'</p>';
		}
		print '<p>';
		if ($isWarrantyOrder) {
			print '<a class="pos-btn warn" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=80mm').'">🛡 Ticket Garantía (80mm)</a> ';
			print '<a class="pos-btn warn" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=warranty&width=58mm').'">🛡 Ticket Garantía (58mm)</a> ';
		}
		if ($object->fk_facture_final > 0) {
			print '<a class="pos-btn success" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=80mm').'">🧾 Ticket Factura (80mm)</a> ';
			print '<a class="pos-btn success" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $object->id).'&type=invoice&width=58mm').'">🧾 Ticket Factura (58mm)</a>';
		}
		print '</p>';
	} elseif ($permtowrite && !empty($object->lines) && $isWarrantyOrder && (float) $payableTotals['ttc'] <= 0.0001) {
		print '<h3>🛡 '.$langs->trans('RppBtnCloseWarrantyZero').'</h3>';
		print '<p style="color:#475569; font-size:12.5px;">Sin cargo al cliente ($ 0,00). Se descontará el inventario de repuestos y se emitirá el ticket de garantía.</p>';
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view">';
		print '<input type="hidden" name="token" value="'.currentToken().'">';
		print '<input type="hidden" name="action" value="close_warranty_zero">';
		print '<button type="submit" class="pos-btn primary">✅ '.$langs->trans('RppBtnCloseWarrantyZero').'</button>';
		print '</form>';
	} elseif ($permtowrite && !empty($object->lines)) {
		print '<h3>🧾 '.$langs->trans('RppBtnFinalizeAndBill').'</h3>';
		print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view">';
		print '<input type="hidden" name="token" value="'.currentToken().'">';
		print '<input type="hidden" name="action" value="finalize_bill">';
		print '<div class="pos-grid" style="margin-bottom:8px;">';
		print '<div><label><b>Monto a Cobrar ('.$conf->currency.')</b> <span id="pos_fin_eq" style="color:#0284c7; font-size:12px;"></span></label><input type="number" step="0.01" min="0" name="final_pay_amount" id="pos_fin_amount" value="'.price2num($remain, 'MT').'"></div>';
		print '<div><label><b>'.$langs->trans('RppPaymentMode').' (POS)</b></label>';
		print '<select name="final_paiement_code" class="pos-paymode-select" data-acc-target="#pos_fin_accid" data-amt-source="#pos_fin_amount" data-eq-target="#pos_fin_eq">';
		foreach ($posPaymentModes as $pCode => $pm) {
			$optText = $pm['label'].($pm['account_label'] ? ' — '.$pm['account_label'].' ['.$pm['currency'].']' : '');
			print '<option value="'.dol_escape_htmltag($pCode).'" data-accountid="'.((int) $pm['accountid']).'" data-currency="'.dol_escape_htmltag($pm['currency']).'" data-rate="'.((float) $pm['rate']).'">'.dol_escape_htmltag($optText).'</option>';
		}
		print '</select>';
		print '<input type="hidden" name="final_account_id" id="pos_fin_accid" value="'.((int) $defaultAccId).'">';
		print '</div>';
		print '</div>';
		if (!$isWarrantyOrder) {
			$defWarDays = ($object->warranty_days !== null ? (int) $object->warranty_days : getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_DAYS', 30));
			print '<div class="pos-grid" style="margin-bottom:8px;">';
			print '<div><label><b>'.$langs->trans('RppWarrantyDays').'</b></label><input type="number" min="0" step="1" name="warranty_days" value="'.$defWarDays.'"></div>';
			if (!empty($posViewProfile['has_km_warranty'])) {
				$defWarKm = ($object->warranty_km !== null ? (int) $object->warranty_km : getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_KM', 2000));
				print '<div><label><b>'.$langs->trans('RppAutoOdometer').'</b></label><input type="number" min="0" step="1" name="delivery_odometer_km" value="'.dol_escape_htmltag($object->getExtraFieldValue('odometer_km')).'"></div>';
				print '<div><label><b>'.$langs->trans('RppWarrantyKm').'</b></label><input type="number" min="0" step="100" name="warranty_km" value="'.$defWarKm.'"></div>';
			}
			print '</div>';
		}
		print '<div style="margin-bottom:8px;"><label><b>'.$langs->trans('RppPaymentRef').'</b></label><input type="text" name="final_num_payment" placeholder="Ref / Confirmación..."></div>';
		print '<div style="display:flex; gap:8px; flex-wrap:wrap;">';
		print '<button type="submit" class="pos-btn success">✅ Emitir Factura, Cobrar e Imprimir</button>';
		if (isModEnabled('posplus')) {
			print '<button type="submit" name="use_posplus_popup" value="1" class="pos-btn warn">💱 '.$langs->trans('RppBtnPayInPOS').'</button>';
		}
		print '</div>';
		print '</form>';
	} else {
		print '<p style="color:#64748b;">Anexe los repuestos o mano de obra utilizados para finalizar la orden.</p>';
	}
	print '</div>';
	print '</div>';

	// Warranty / Post-Delivery Panel on Delivered Orders in TakePOS
	$childWarranties = $object->fetchChildWarrantyOrders();
	if ($object->status == RepairOrder::STATUS_DELIVERED || !empty($childWarranties)) {
		$cov = $object->evaluateWarrantyCoverage();
		print '<div class="pos-card" style="border-color:#93c5fd;">';
		print '<h3>🛡 '.$langs->trans('RppWarrantySection').' ';
		if (!$cov['has_warranty']) {
			print '<small style="color:#64748b;">['.$langs->trans('RppWarrantyStatusNone').']</small>';
		} elseif ($cov['valid']) {
			print '<small style="color:#15803d;">['.$langs->trans('RppWarrantyStatusValid').']</small>';
		} else {
			print '<small style="color:#dc2626;">['.$langs->trans('RppWarrantyStatusExpired').']</small>';
		}
		print '</h3>';

		if (!empty($childWarranties)) {
			print '<div style="margin-bottom:8px; font-size:12.5px;"><b>'.$langs->trans('RppChildWarrantyOrders').':</b> ';
			foreach ($childWarranties as $ch) {
				print '<a class="pos-btn" style="padding:2px 8px; margin-right:4px;" href="'.$_SERVER['PHP_SELF'].'?id='.((int) $ch->id).'&tab=view">'.dol_escape_htmltag($ch->ref).'</a>';
			}
			print '</div>';
		}

		if ($permtowrite && $object->status == RepairOrder::STATUS_DELIVERED) {
			$allowExpired = (bool) getDolGlobalInt('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 1);
			$preBearer = ($cov['valid'] ? RepairOrder::BEARER_WORKSHOP : RepairOrder::BEARER_CUSTOMER);
			print '<form method="post" action="'.$_SERVER['PHP_SELF'].'?id='.((int) $object->id).'&tab=view" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;">';
			print '<input type="hidden" name="token" value="'.currentToken().'">';
			print '<input type="hidden" name="action" value="create_warranty">';
			if (!empty($posViewProfile['has_km_warranty'])) {
				print '<div style="width:120px;"><label><b>'.$langs->trans('RppAutoOdometer').'</b></label><input type="number" min="0" step="1" name="current_km" id="pos_war_current_km" data-km-end="'.((int) $cov['km_end']).'" data-date-ok="'.($cov['valid'] || $cov['reason'] === 'expired_km' ? '1' : '0').'" data-allow-expired="'.($allowExpired ? '1' : '0').'" value="'.dol_escape_htmltag($object->getExtraFieldValue('odometer_km')).'"></div>';
			}
			print '<div style="flex:1; min-width:200px;"><label><b>'.$langs->trans('RppIssueDescription').' *</b></label><input type="text" name="warranty_issue" required placeholder="Falla de garantía o servicio pos-entrega..."></div>';
			print '<div style="width:150px;"><label><b>'.$langs->trans('RppCostBearer').'</b></label><select name="default_cost_bearer" id="pos_war_bearer">';
			foreach ($costBearers as $bCode => $bLabel) {
				if (!$cov['valid'] && !$allowExpired && $bCode !== RepairOrder::BEARER_CUSTOMER) {
					continue;
				}
				print '<option value="'.dol_escape_htmltag($bCode).'"'.($preBearer === $bCode ? ' selected' : '').'>'.dol_escape_htmltag($bLabel).'</option>';
			}
			print '</select></div>';
			if (!empty($internalUsers)) {
				print '<div style="width:150px;"><label><b>'.$langs->trans('RppAssignedTech').'</b></label><select name="fk_user_tech"><option value="0">--</option>';
				foreach ($internalUsers as $uId => $uName) {
					print '<option value="'.((int) $uId).'"'.((int) $object->fk_user_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
				}
				print '</select></div>';
			}
			print '<div><button type="submit" class="pos-btn primary">🛡 '.$langs->trans('RppBtnOpenWarranty').'</button></div>';
			print '</form>';
		}
		print '</div>';
	}

	if ($autoTicketType !== '') {
		$autoUrl = $ticketUrl.'?id='.((int) $object->id).'&type='.urlencode($autoTicketType);
		print '<script>window.open("'.dol_escape_js($autoUrl).'", "_blank", "width=460,height=720");</script>';
	}
} else {
	// ============================================================
	// POS MODAL: LIST ORDERS
	// ============================================================
	$sql = "SELECT rowid, ref, order_kind, customer_name, customer_idprof, customer_phone, device_type, device_brand, device_model, vehicle_plate,";
	$sql .= " date_start, date_end_planned, advance_amount, total_ttc, fk_facture_final, status";
	$sql .= " FROM ".MAIN_DB_PREFIX."repairplus_order";
	$sql .= " WHERE entity IN (".getEntity('repairplus_order').")";
	$sql .= " ORDER BY rowid DESC LIMIT 50";
	$resql = $db->query($sql);

	print '<div class="pos-card">';
	print '<table class="pos-tbl">';
	print '<tr><th>Ref</th><th>'.$langs->trans('RppTicketCustomer').'</th><th>'.$langs->trans('RppTicketDevice').'</th><th>'.$langs->trans('RppDateStart').'</th><th>'.$langs->trans('RppAdvanceAmount').'</th><th>'.$langs->trans('RppTotalOrder').'</th><th>'.$langs->trans('Status').'</th><th>Acciones</th></tr>';
	if ($resql && $db->num_rows($resql) > 0) {
		while ($obj = $db->fetch_object($resql)) {
			$viewUrl = $_SERVER['PHP_SELF'].'?id='.((int) $obj->rowid).'&tab=view';
			$isWarRow = ((int) $obj->order_kind !== RepairOrder::KIND_STANDARD);
			$devTxt = trim($obj->device_type.' '.$obj->device_brand.' '.$obj->device_model.($obj->vehicle_plate ? ' ['.$obj->vehicle_plate.']' : ''));
			print '<tr>';
			print '<td><a href="'.dol_escape_htmltag($viewUrl).'"><b>'.dol_escape_htmltag($obj->ref).'</b></a>'.($isWarRow ? ' <small style="background:#dbeafe; color:#1e40af; padding:1px 6px; border-radius:999px; font-weight:700;">GAR</small>' : '').'</td>';
			print '<td>'.dol_escape_htmltag($obj->customer_name).($obj->customer_idprof ? ' <small>('.dol_escape_htmltag($obj->customer_idprof).')</small>' : '').'</td>';
			print '<td>'.dol_escape_htmltag($devTxt).'</td>';
			print '<td>'.repairplus_print_date($db->jdate($obj->date_start), '%d/%m/%Y').'</td>';
			print '<td>'.repairplus_ticket_amount($obj->advance_amount, $conf->currency).'</td>';
			print '<td><b>'.repairplus_ticket_amount($obj->total_ttc, $conf->currency).'</b></td>';
			print '<td>'.RepairOrder::LibStatut((int) $obj->status, 1).'</td>';
			print '<td>';
			print '<a class="pos-btn" style="padding:3px 8px;" href="'.dol_escape_htmltag($viewUrl).'">Abrir</a> ';
			print '<a class="pos-btn" style="padding:3px 8px;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $obj->rowid).'&type=service').'">🖨</a>';
			if ($isWarRow) {
				print ' <a class="pos-btn warn" style="padding:3px 8px;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $obj->rowid).'&type=warranty').'">🛡</a>';
			}
			if ((int) $obj->fk_facture_final > 0) {
				print ' <a class="pos-btn success" style="padding:3px 8px;" target="_blank" href="'.dol_escape_htmltag($ticketUrl.'?id='.((int) $obj->rowid).'&type=invoice').'">🧾</a>';
			}
			print '</td></tr>';
		}
	} else {
		print '<tr><td colspan="8" style="text-align:center;">'.$langs->trans('NoRecordFound').'</td></tr>';
	}
	print '</table>';
	print '</div>';
}
?>
<script>
$(document).ready(function() {
	var ajaxUrl = "<?php echo dol_escape_js($ajaxUrl); ?>";
	var ajaxToken = "<?php echo dol_escape_js(currentToken()); ?>";

	$("#pos_fk_soc").on("change", function() {
		var $opt = $(this).find("option:selected");
		var socid = parseInt($(this).val() || "0", 10);
		if (socid > 0) {
			$("#pos_cust_name").val($opt.data("name") || "");
			$("#pos_cust_idprof").val($opt.data("idprof") || "");
			$("#pos_cust_phone").val($opt.data("phone") || "");
			$("#pos_cust_address").val($opt.data("address") || "");
		}
	});

	var posProdTimer = null;
	function triggerPosProductSearch() {
		var q = $("#pos_prod_search").val() || "";
		var ltype = $("#pos_line_type").val() || "";
		if (q === "") {
			$("#pos_line_fk_product").val("0");
		}
		clearTimeout(posProdTimer);
		posProdTimer = setTimeout(function() {
			$.getJSON(ajaxUrl, { op: "search_products", q: q, line_type: ltype, token: ajaxToken }, function(data) {
				var box = $("#pos_prod_ac").empty();
				if (!data || !data.items || !data.items.length) { box.hide(); return; }
				$.each(data.items, function(i, item) {
					var st = (Number(item.type) === 0 ? " [Repuesto - Stock: " + item.stock + "]" : " [Servicio]");
					var d = $('<div class="ac-item"></div>').text(item.full_label + " — $" + Number(item.price_ttc).toFixed(2) + st);
					d.on("mousedown click", function(ev) {
						ev.preventDefault();
						$("#pos_line_fk_product").val(item.id);
						$("#pos_line_type").val(Number(item.type) === 1 ? "1" : "0");
						$("#pos_line_label").val(item.full_label);
						$("#pos_line_price").val(Number(item.price_ttc).toFixed(2));
						$("#pos_line_tva").val(Number(item.tva_tx).toFixed(2));
						$("#pos_prod_search").val(item.full_label);
						box.hide();
					});
					box.append(d);
				});
				box.show();
			});
		}, 150);
	}
	$("#pos_prod_search").on("input focus click", triggerPosProductSearch);
	$("#pos_line_type").on("change", function() {
		$("#pos_line_fk_product").val("0");
		$("#pos_prod_search").val("").attr("placeholder", $(this).val() === "1" ? "Buscar servicio..." : "Buscar repuesto...");
		if ($("#pos_prod_ac").is(":visible")) {
			triggerPosProductSearch();
		}
	});

	$(document).on("click", function(e) {
		if (!$(e.target).closest("#pos_cust_search, #pos_cust_ac").length) { $("#pos_cust_ac").hide(); }
		if (!$(e.target).closest("#pos_prod_search, #pos_prod_ac").length) { $("#pos_prod_ac").hide(); }
	});

	var mainCur = "<?php echo dol_escape_js($conf->currency); ?>";
	function syncPosPaymode($sel) {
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
				$(eqTarget).text("(≈ " + eq + " " + cur + ")");
			} else {
				$(eqTarget).text("");
			}
		}
	}
	$(".pos-paymode-select").each(function() {
		var $sel = $(this);
		syncPosPaymode($sel);
		$sel.on("change", function() { syncPosPaymode($sel); });
		var amtSource = $sel.data("amt-source");
		if (amtSource) {
			$(amtSource).on("input change", function() { syncPosPaymode($sel); });
		}
	});

	$("#pos_war_current_km").on("input change", function() {
		var kmEnd = parseInt($(this).data("km-end") || "0", 10);
		var dateOk = String($(this).data("date-ok")) === "1";
		var allowExp = String($(this).data("allow-expired")) === "1";
		var curKm = parseInt($(this).val() || "0", 10);
		if (kmEnd > 0 && curKm > 0) {
			var valid = (dateOk && curKm <= kmEnd);
			var $b = $("#pos_war_bearer");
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
</body>
</html>
<?php
$db->close();
