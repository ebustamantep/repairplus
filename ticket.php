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
 * \file    repairplus/ticket.php
 * \ingroup repairplus
 * \brief   Thermal ticket printer (80 mm and 58 mm) for:
 *          - type=service : Service Order & Review Advance Ticket
 *          - type=invoice : Final Repair Invoice Ticket (with spare parts, advance deduction & payment)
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
 * @var Societe $mysoc
 */

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/repairplus/lib/repairplus.lib.php');
dol_include_once('/repairplus/class/repairorder.class.php');

$langs->loadLangs(array('main', 'bills', 'companies', 'cashdesk', 'repairplus@repairplus'));

if (!$user->hasRight('repairplus', 'order', 'read') && !$user->hasRight('takepos', 'run')) {
	accessforbidden();
}

$id = GETPOSTINT('id');
$type = GETPOST('type', 'aZ09'); // 'service', 'invoice', or 'warranty'
$width = GETPOST('width', 'aZ09'); // '80mm' or '58mm'
if (!in_array($width, array('80mm', '58mm'))) {
	$width = getDolGlobalString('REPAIRPLUS_TICKET_WIDTH', '80mm');
	if (!in_array($width, array('80mm', '58mm'))) {
		$width = '80mm';
	}
}
$autoprint = GETPOSTINT('autoprint');

$order = new RepairOrder($db);
if ($id <= 0 || $order->fetch($id) <= 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}

$isWarrantyOrder = ((int) $order->order_kind !== RepairOrder::KIND_STANDARD);
if ($type === '') {
	$type = ($isWarrantyOrder && (int) $order->status === RepairOrder::STATUS_DELIVERED ? 'warranty' : 'service');
} elseif (!in_array($type, array('service', 'invoice', 'warranty'), true)) {
	$type = 'service';
}

$advInvoice = null;
if ($order->fk_facture_advance > 0) {
	$tmpInv = new Facture($db);
	if ($tmpInv->fetch($order->fk_facture_advance) > 0) {
		$advInvoice = $tmpInv;
	}
}

$finalInvoice = null;
if ($order->fk_facture_final > 0) {
	$tmpInv = new Facture($db);
	if ($tmpInv->fetch($order->fk_facture_final) > 0) {
		$tmpInv->fetch_lines();
		$finalInvoice = $tmpInv;
	}
}

// If type=invoice was requested but no final invoice exists yet, fall back appropriately
if ($type == 'invoice' && !$finalInvoice) {
	$type = ($isWarrantyOrder && (int) $order->status === RepairOrder::STATUS_DELIVERED ? 'warranty' : 'service');
}

$parentOrder = null;
if ((int) $order->fk_parent_order > 0) {
	$tmpParent = new RepairOrder($db);
	if ($tmpParent->fetch((int) $order->fk_parent_order) > 0) {
		$parentOrder = $tmpParent;
	}
}
$rootOrder = ($isWarrantyOrder ? $order->resolveWarrantyRootOrder() : null);
$profileCfg = repairplus_get_profile_config($order->business_profile, $langs);

$cur = $conf->currency;
$is58 = ($width === '58mm');
$maxWidthCss = ($is58 ? '54mm' : '76mm');
$fontSizeCss = ($is58 ? '10.5px' : '12px');
$boldClass = (getDolGlobalInt('REPAIRPLUS_TICKET_BOLD') ? ' tkbold' : '');

/**
 * Helper to fetch payments of an invoice
 *
 * @param DoliDB $db    Database handler
 * @param int    $facid Invoice ID
 * @return array<int,array{code:string,label:string,amount:float,currency:string,num:string,change:float}>
 */
function repairplus_get_invoice_payments($db, $facid)
{
	global $conf, $langs;

	$list = array();
	if ((int) $facid <= 0) {
		return $list;
	}
	$sql = "SELECT p.pos_change, p.num_paiement as num_payment, pf.amount, pf.multicurrency_amount, f.multicurrency_code,";
	$sql .= " cp.code, cp.libelle as label, ba.currency_code as bankcurrency";
	$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf";
	$sql .= " JOIN ".MAIN_DB_PREFIX."facture as f ON f.rowid = pf.fk_facture";
	$sql .= " JOIN ".MAIN_DB_PREFIX."paiement as p ON p.rowid = pf.fk_paiement";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_paiement as cp ON p.fk_paiement = cp.id";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."bank as b ON b.rowid = p.fk_bank";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."bank_account as ba ON ba.rowid = b.fk_account";
	$sql .= " WHERE pf.fk_facture = ".((int) $facid);
	$sql .= " ORDER BY p.datep ASC, p.rowid ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$bankcur = (!empty($obj->bankcurrency) ? $obj->bankcurrency : $conf->currency);
			if ($bankcur != $conf->currency && $bankcur == $obj->multicurrency_code && (float) $obj->multicurrency_amount != 0) {
				$amt = (float) $obj->multicurrency_amount;
				$pcur = $bankcur;
			} else {
				$amt = (float) $obj->amount;
				$pcur = $conf->currency;
			}
			$key = 'PaymentTypeShort'.$obj->code;
			$lbl = $langs->trans($key);
			if ($lbl == $key) {
				$key2 = 'PaymentType'.$obj->code;
				$lbl = $langs->trans($key2);
				if ($lbl == $key2) {
					$lbl = ($obj->label ? $obj->label : $obj->code);
				}
			}
			$list[] = array(
				'code' => (string) $obj->code,
				'label' => (string) $lbl,
				'amount' => $amt,
				'currency' => $pcur,
				'num' => (string) $obj->num_payment,
				'change' => (float) $obj->pos_change,
			);
		}
	}
	return $list;
}

$ticketDocTitle = $langs->trans('RppTicketServiceTitle');
if ($type == 'invoice') {
	$ticketDocTitle = $langs->trans('RppTicketInvoiceTitle');
} elseif ($type == 'warranty') {
	$ticketDocTitle = ((int) $order->order_kind === RepairOrder::KIND_POST_DELIVERY ? $langs->trans('RppTicketPostDeliveryTitle') : $langs->trans('RppTicketWarrantyTitle'));
}

$selfBase = $_SERVER['PHP_SELF'].'?id='.((int) $order->id).'&type='.urlencode($type);

top_httphead('text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title><?php echo dol_escape_htmltag($ticketDocTitle.' - '.$order->ref); ?></title>
<style>
@page {
	margin: 2mm;
}
body {
	margin: 0;
	padding: 8px 0;
	background: #f4f6f9;
	font-family: "Courier New", Courier, monospace;
}
.noprint-bar {
	max-width: 420px;
	margin: 0 auto 10px auto;
	padding: 8px 12px;
	background: #fff;
	border: 1px solid #d0d7de;
	border-radius: 6px;
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	justify-content: space-between;
	align-items: center;
	font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
	font-size: 12px;
	box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}
.noprint-bar a, .noprint-bar button {
	padding: 5px 10px;
	border-radius: 4px;
	border: 1px solid #bbb;
	background: #f8f9fa;
	color: #222;
	text-decoration: none;
	cursor: pointer;
	font-size: 12px;
}
.noprint-bar a.active {
	background: #0d6efd;
	color: #fff;
	border-color: #0a58ca;
	font-weight: 600;
}
.noprint-bar button.btn-print {
	background: #198754;
	color: #fff;
	border-color: #146c43;
	font-weight: 600;
}
.tk-paper {
	background: #fff;
	max-width: <?php echo $maxWidthCss; ?>;
	margin: 0 auto;
	padding: 3mm 2mm;
	box-shadow: 0 1px 4px rgba(0,0,0,0.12);
}
.tk {
	font-family: "Courier New", Courier, monospace;
	font-size: <?php echo $fontSizeCss; ?>;
	line-height: 1.28;
	color: #000;
	width: 100%;
	word-wrap: break-word;
}
.tk .c { text-align: center; }
.tk table { width: 100%; border-collapse: collapse; }
.tk td { padding: 1px 0; vertical-align: top; }
.tk td.l { text-align: left; }
.tk td.r { text-align: right; white-space: nowrap; padding-left: 4px; }
.tk tr.sep td, .tk .sep { border-top: 1px dashed #000; padding-top: 3px; margin-top: 3px; }
.tk .sep-double { border-top: 2px solid #000; padding-top: 3px; margin-top: 3px; }
.tk tr.total td { font-weight: bold; font-size: 1.12em; }
.tk .title { font-weight: bold; margin-top: 3px; }
.tk .small { font-size: 0.9em; }
.tk .upper { text-transform: uppercase; }
.tk .box-adv { border: 1px dashed #000; padding: 3px 4px; margin: 4px 0; }
.tk .sig-box { margin-top: 16px; padding-top: 12px; text-align: center; }
.tk .sig-line { border-top: 1px solid #000; width: 85%; margin: 0 auto 2px auto; }
.tk.tkbold, .tk.tkbold * { font-weight: bold; }
@media print {
	body { background: #fff; padding: 0; }
	.noprint-bar { display: none !important; }
	.tk-paper { box-shadow: none; padding: 0; max-width: <?php echo $maxWidthCss; ?>; }
}
</style>
</head>
<body>

<div class="noprint-bar">
	<div>
		<a href="<?php echo dol_escape_htmltag($selfBase.'&width=80mm'); ?>" class="<?php echo (!$is58 ? 'active' : ''); ?>"><?php echo $langs->trans('RppTicketWidth80'); ?></a>
		<a href="<?php echo dol_escape_htmltag($selfBase.'&width=58mm'); ?>" class="<?php echo ($is58 ? 'active' : ''); ?>"><?php echo $langs->trans('RppTicketWidth58'); ?></a>
	</div>
	<div>
		<?php if ($finalInvoice || $isWarrantyOrder) { ?>
			<a href="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF'].'?id='.((int) $order->id).'&type=service&width='.$width); ?>" class="<?php echo ($type == 'service' ? 'active' : ''); ?>"><?php echo $langs->trans('RppTicketOrderRef'); ?></a>
			<?php if ($isWarrantyOrder) { ?>
				<a href="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF'].'?id='.((int) $order->id).'&type=warranty&width='.$width); ?>" class="<?php echo ($type == 'warranty' ? 'active' : ''); ?>"><?php echo $langs->trans('RppOrderKindWarranty'); ?></a>
			<?php } ?>
			<?php if ($finalInvoice) { ?>
				<a href="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF'].'?id='.((int) $order->id).'&type=invoice&width='.$width); ?>" class="<?php echo ($type == 'invoice' ? 'active' : ''); ?>"><?php echo $langs->trans('RppFinalInvoice'); ?></a>
			<?php } ?>
		<?php } ?>
		<button type="button" class="btn-print" onclick="window.print();">🖨 <?php echo $langs->trans('RppTicketPrintNow'); ?></button>
	</div>
</div>

<div class="tk-paper">
<div class="tk<?php echo $boldClass; ?>">

<?php
// ---- Company Header ----
$companyid = ($mysoc->tva_intra ? $mysoc->tva_intra : $mysoc->idprof1);
print '<div class="c">';
if ($companyid) {
	print dol_escape_htmltag($companyid).'<br>';
}
print '<b class="upper">'.dol_escape_htmltag($mysoc->name).'</b><br>';
if ($mysoc->address) {
	print nl2br(dol_escape_htmltag($mysoc->address)).'<br>';
}
$townstate = trim($mysoc->town.($mysoc->state ? ' - '.$mysoc->state : ''), ' -');
if ($townstate) {
	print dol_escape_htmltag($townstate).'<br>';
}
if ($mysoc->phone) {
	print dol_escape_htmltag($mysoc->phone).'<br>';
}
print '</div>';

// ---- Document Title & Order / Invoice Numbers ----
print '<div class="c sep-double"><b>';
print dol_escape_htmltag($ticketDocTitle);
print '</b></div>';

print '<table class="title sep">';
if (($type == 'invoice' || $type == 'warranty') && $finalInvoice) {
	$docname = (getDolGlobalString('TAKEPOS_RECEIPT_NAME') ? getDolGlobalString('TAKEPOS_RECEIPT_NAME') : $langs->trans('Invoice'));
	print '<tr><td class="l"><span class="upper">'.dol_escape_htmltag($docname).':</span></td><td class="r"><b>'.dol_escape_htmltag($finalInvoice->ref).'</b></td></tr>';
}
print '<tr><td class="l">'.$langs->trans('RppTicketOrderRef').':</td><td class="r"><b>'.dol_escape_htmltag($order->ref).'</b></td></tr>';
if ($parentOrder) {
	$origRefs = $parentOrder->ref;
	if ($rootOrder && (int) $rootOrder->id > 0 && (int) $rootOrder->id !== (int) $order->id && (int) $rootOrder->id !== (int) $parentOrder->id) {
		$origRefs = $rootOrder->ref.' / '.$parentOrder->ref;
	}
	print '<tr><td class="l">'.$langs->trans('RppTicketOriginOrder').':</td><td class="r"><b>'.dol_escape_htmltag($origRefs).'</b></td></tr>';
}
print '<tr><td class="l">'.$langs->trans('RppTicketDateIn').':</td><td class="r">'.repairplus_print_date($order->date_start, '%d/%m/%Y %H:%M').'</td></tr>';
if (!empty($order->date_end_planned)) {
	print '<tr><td class="l">'.$langs->trans('RppTicketDateEst').':</td><td class="r">'.repairplus_print_date($order->date_end_planned, '%d/%m/%Y').'</td></tr>';
}
if (($type == 'invoice' || $type == 'warranty') && !empty($order->date_finish)) {
	print '<tr><td class="l">ENTREGA:</td><td class="r">'.repairplus_print_date($order->date_finish, '%d/%m/%Y %H:%M').'</td></tr>';
}
print '</table>';

// ---- Customer Block ----
print '<div class="sep">';
print '<b>'.$langs->trans('RppTicketCustomer').':</b> '.dol_escape_htmltag($order->customer_name).'<br>';
if (!empty($order->customer_idprof)) {
	print '<b>'.$langs->trans('RppTicketIdProf').':</b> '.dol_escape_htmltag($order->customer_idprof).'<br>';
}
if (!empty($order->customer_phone)) {
	print '<b>'.$langs->trans('RppTicketPhone').':</b> '.dol_escape_htmltag($order->customer_phone).'<br>';
}
if (!empty($order->customer_address)) {
	print '<b>'.$langs->trans('RppTicketAddress').':</b> '.nl2br(dol_escape_htmltag($order->customer_address)).'<br>';
}
print '</div>';

// ---- Device / Vehicle & Issue Block (Profile-aware) ----
print '<div class="sep">';
$devParts = array_filter(array($order->device_type, $order->device_brand, $order->device_model));
$devLabel = (!empty($profileCfg['fields']['device_type']['label']) ? $profileCfg['fields']['device_type']['label'] : $langs->trans('RppTicketDevice'));
$serLabel = (!empty($profileCfg['fields']['device_serial']['label']) ? $profileCfg['fields']['device_serial']['label'] : $langs->trans('RppTicketSerial'));
$accLabel = (!empty($profileCfg['fields']['accessories']['label']) ? $profileCfg['fields']['accessories']['label'] : $langs->trans('RppTicketAccessories'));

print '<b><span class="upper">'.dol_escape_htmltag($devLabel).':</span></b> '.dol_escape_htmltag(implode(' | ', $devParts)).'<br>';
if (!empty($order->device_serial)) {
	print '<b><span class="upper">'.dol_escape_htmltag($serLabel).':</span></b> '.dol_escape_htmltag($order->device_serial).'<br>';
}
if (!empty($profileCfg['extra_fields']) && is_array($profileCfg['extra_fields'])) {
	foreach ($profileCfg['extra_fields'] as $efKey => $efDef) {
		if ($type !== 'service' && !empty($efDef['private_on_invoice'])) {
			continue;
		}
		$efVal = $order->getExtraFieldValue($efKey);
		if ($efVal === '') {
			continue;
		}
		if ($efKey === 'odometer_km') {
			$efDisp = ((int) $efVal).' km';
		} elseif (!empty($efDef['type']) && $efDef['type'] === 'select' && isset($efDef['options'][$efVal])) {
			$efDisp = (string) $efDef['options'][$efVal];
		} else {
			$efDisp = $efVal;
		}
		print '<b><span class="upper">'.dol_escape_htmltag($efDef['label']).':</span></b> '.dol_escape_htmltag($efDisp).'<br>';
	}
}
if (!empty($order->accessories)) {
	print '<b><span class="upper">'.dol_escape_htmltag($accLabel).':</span></b> '.nl2br(dol_escape_htmltag($order->accessories)).'<br>';
}
print '<b>'.$langs->trans('RppTicketIssue').':</b> '.nl2br(dol_escape_htmltag($order->issue_description)).'<br>';
if (!empty($order->technical_report)) {
	print '<b>'.$langs->trans('RppTicketDiagnosis').':</b> '.nl2br(dol_escape_htmltag($order->technical_report)).'<br>';
}
print '</div>';

if ($type == 'service') {
	// ============================================================
	// MODE 1: SERVICE / ADVANCE TICKET (80mm / 58mm)
	// ============================================================

	// Show spare parts / labor if already attached
	if (!empty($order->lines)) {
		print '<table class="sep">';
		foreach ($order->lines as $line) {
			$qtytxt = price2num($line->qty, 'MS').'x '.repairplus_ticket_amount($line->price_ttc, $cur);
			print '<tr><td class="l" colspan="2">'.dol_escape_htmltag($qtytxt).'</td></tr>';
			print '<tr><td class="l"><span class="upper">'.dol_escape_htmltag($line->label).'</span></td><td class="r">'.repairplus_ticket_amount($line->total_ttc, $cur).'</td></tr>';
		}
		print '<tr class="sep total"><td class="l">'.$langs->trans('RppTicketTotalRepair').'</td><td class="r">'.repairplus_ticket_amount($order->total_ttc, $cur).'</td></tr>';
		print '</table>';
	} else {
		print '<div class="sep c small"><i>'.$langs->trans('RppTicketPendingReview').'</i></div>';
	}

	// Advance of Review Box
	print '<div class="box-adv">';
	print '<table>';
	print '<tr class="total"><td class="l">'.$langs->trans('RppTicketAdvanceBox').':</td><td class="r">'.repairplus_ticket_amount($order->advance_amount, $cur).'</td></tr>';
	if ($advInvoice) {
		print '<tr><td class="l">'.$langs->trans('RppTicketAdvanceRef').':</td><td class="r">'.dol_escape_htmltag($advInvoice->ref).'</td></tr>';
		$advPayments = repairplus_get_invoice_payments($db, $advInvoice->id);
		foreach ($advPayments as $ap) {
			$pLabel = $ap['label'].($ap['num'] !== '' ? ' (#'.$ap['num'].')' : '');
			print '<tr><td class="l small">'.dol_escape_htmltag($pLabel).'</td><td class="r small">'.repairplus_ticket_amount($ap['amount'], $ap['currency']).'</td></tr>';
		}
	}
	if (!empty($order->lines)) {
		print '<tr class="sep"><td class="l"><b>'.$langs->trans('RppRemainingToPay').':</b></td><td class="r"><b>'.repairplus_ticket_amount($order->getRemainingToPay(), $cur).'</b></td></tr>';
	}
	print '</table>';
	print '</div>';

	// Service Order Footer terms & Signature
	$serviceFooter = repairplus_get_ticket_footer('service');
	if ($serviceFooter !== '') {
		print '<div class="sep small c">'.nl2br(dol_escape_htmltag($serviceFooter)).'</div>';
	}
	print '<div class="sig-box">';
	print '<div class="sig-line"></div>';
	print '<span class="small">'.$langs->trans('RppTicketSignatureCustomer').'</span>';
	print '</div>';
} elseif ($type == 'invoice' && $finalInvoice) {
	// ============================================================
	// MODE 2: FINAL INVOICE TICKET (80mm / 58mm)
	// ============================================================

	// Currency of the final invoice (supports multicurrency if invoice was converted in POS)
	$invCur = $conf->currency;
	$usemc = (isModEnabled('multicurrency') && !empty($finalInvoice->multicurrency_code) && $finalInvoice->multicurrency_code != $conf->currency && (float) $finalInvoice->multicurrency_tx > 0);
	if ($usemc) {
		$invCur = $finalInvoice->multicurrency_code;
	}
	$amt = function ($main, $foreign) use ($usemc) {
		return ($usemc ? (float) $foreign : (float) $main);
	};
	$money = function ($amount) use ($invCur) {
		return repairplus_ticket_amount($amount, $invCur);
	};

	// Tax marks (E = exempt, G = general)
	print '<table class="sep">';
	$grossRepairTTC = 0.0;
	$advanceDeductedTTC = 0.0;

	foreach ($finalInvoice->lines as $line) {
		$lineTtc = $amt($line->total_ttc, $line->multicurrency_total_ttc);
		$lineHt = $amt($line->total_ht, $line->multicurrency_total_ht);
		$unitHt = $amt($line->subprice, $line->multicurrency_subprice);

		if ($lineTtc < 0 || !empty($line->fk_remise_except)) {
			$advanceDeductedTTC += abs($lineTtc);
			continue;
		}
		$grossRepairTTC += $lineTtc;

		$desc = (!empty($line->product_label) ? $line->product_label : $line->desc);
		$desc = dol_string_nohtmltag((string) $desc);
		$mark = ((float) $line->tva_tx > 0 ? 'G' : 'E');
		$qtyline = price2num($line->qty, 'MS').'x '.$money($unitHt);

		print '<tr><td class="l" colspan="2">'.dol_escape_htmltag($qtyline).'</td></tr>';
		print '<tr><td class="l"><span class="upper">'.dol_escape_htmltag($desc).'</span> ('.$mark.')</td><td class="r">'.$money($lineHt).'</td></tr>';
	}

	// Subtotal & Taxes breakdown
	print '<tr class="sep"><td class="l">'.$langs->trans('RppTicketSubtotal').'</td><td class="r">'.$money($amt($finalInvoice->total_ht, $finalInvoice->multicurrency_total_ht)).'</td></tr>';
	if (abs((float) $finalInvoice->total_tva) > 0.001) {
		print '<tr><td class="l">'.$langs->trans('RppTicketVat').'</td><td class="r">'.$money($amt($finalInvoice->total_tva, $finalInvoice->multicurrency_total_tva)).'</td></tr>';
	}

	// Show Total Repair, Less Advance Ticket, and Net Invoice Total
	if ($advanceDeductedTTC > 0.001) {
		print '<tr class="sep"><td class="l"><b>'.$langs->trans('RppTicketTotalRepair').'</b></td><td class="r"><b>'.$money($grossRepairTTC).'</b></td></tr>';
		$advRefTxt = ($advInvoice ? ' ('.$advInvoice->ref.')' : '');
		print '<tr><td class="l">'.$langs->trans('RppTicketAdvanceApplied').dol_escape_htmltag($advRefTxt).'</td><td class="r">-'.$money($advanceDeductedTTC).'</td></tr>';
	}

	$netTotalTTC = $amt($finalInvoice->total_ttc, $finalInvoice->multicurrency_total_ttc);
	print '<tr class="sep total"><td class="l">'.$langs->trans('RppTicketNetToPay').'</td><td class="r">'.$money($netTotalTTC).'</td></tr>';

	// Payments recorded on Final Invoice
	$finalPayments = repairplus_get_invoice_payments($db, $finalInvoice->id);
	if (!empty($finalPayments)) {
		$firstPay = true;
		foreach ($finalPayments as $fp) {
			$payAmt = $fp['amount'];
			$hasChange = ($fp['change'] > 0 && $fp['currency'] == $conf->currency);
			if ($hasChange) {
				$payAmt += $fp['change'];
			}
			print '<tr'.($firstPay ? ' class="sep"' : '').'><td class="l">'.dol_escape_htmltag($fp['label']).'</td><td class="r">'.repairplus_ticket_amount($payAmt, $fp['currency']).'</td></tr>';
			if ($hasChange) {
				print '<tr><td class="l">'.$langs->trans('Change').'</td><td class="r">'.repairplus_ticket_amount($fp['change'], $fp['currency']).'</td></tr>';
			}
			if ($fp['num'] !== '') {
				print '<tr><td class="l small" colspan="2">Ref: '.dol_escape_htmltag($fp['num']).'</td></tr>';
			}
			$firstPay = false;
		}
	}
	print '</table>';

	// Warranty Granted Box (if warranty days and/or warranty km were sealed)
	if (!empty($order->date_warranty_end) || !empty($order->km_warranty_end)) {
		print '<div class="box-adv">';
		print '<div class="c"><b>'.dol_escape_htmltag($langs->trans('RppTicketWarrantyGranted')).'</b></div>';
		print '<table>';
		if (!empty($order->date_warranty_end)) {
			$daysTxt = ((int) $order->warranty_days > 0 ? ' ('.((int) $order->warranty_days).'d)' : '');
			print '<tr><td class="l">'.dol_escape_htmltag($langs->trans('RppWarrantyValidUntil')).':</td><td class="r"><b>'.repairplus_print_date($order->date_warranty_end, '%d/%m/%Y').dol_escape_htmltag($daysTxt).'</b></td></tr>';
		}
		if (!empty($order->km_warranty_end)) {
			print '<tr><td class="l">'.dol_escape_htmltag($langs->trans('RppWarrantyKm')).':</td><td class="r"><b>'.((int) $order->km_warranty_end).' km</b></td></tr>';
		}
		print '</table>';
		print '</div>';
	}

	$invoiceFooter = repairplus_get_ticket_footer('invoice');
	if ($invoiceFooter !== '') {
		print '<div class="sep small c">'.nl2br(dol_escape_htmltag($invoiceFooter)).'</div>';
	}
} elseif ($type == 'warranty') {
	// ============================================================
	// MODE 3: WARRANTY / POST-DELIVERY TICKET (80mm / 58mm)
	// ============================================================
	if (!empty($order->lines)) {
		print '<table class="sep">';
		foreach ($order->lines as $line) {
			$isCust = ((int) $order->order_kind === RepairOrder::KIND_STANDARD || $line->cost_bearer === RepairOrder::BEARER_CUSTOMER || $line->cost_bearer === '');
			if ($isCust) {
				$qtytxt = price2num($line->qty, 'MS').'x '.repairplus_ticket_amount($line->price_ttc, $cur).' ['.$langs->trans('RppTicketCustomerChargeTag').']';
				print '<tr><td class="l" colspan="2">'.dol_escape_htmltag($qtytxt).'</td></tr>';
				print '<tr><td class="l"><span class="upper">'.dol_escape_htmltag($line->label).'</span></td><td class="r">'.repairplus_ticket_amount($line->total_ttc, $cur).'</td></tr>';
			} else {
				// Discreetly print [CUBIERTO GARANTIA] $0,00 without exposing internal workshop/technician/supplier attribution to the customer
				$qtytxt = price2num($line->qty, 'MS').'x ['.$langs->trans('RppTicketCoveredTag').']';
				print '<tr><td class="l" colspan="2">'.dol_escape_htmltag($qtytxt).'</td></tr>';
				print '<tr><td class="l"><span class="upper">'.dol_escape_htmltag($line->label).'</span></td><td class="r">'.repairplus_ticket_amount(0, $cur).'</td></tr>';
			}
		}

		$payable = $order->getCustomerPayableTotals();
		$coveredTtc = max(0.0, (float) $order->total_ttc - (float) $payable['ttc']);
		if ($coveredTtc > 0.001) {
			print '<tr class="sep"><td class="l">'.dol_escape_htmltag($langs->trans('RppTicketCoveredTag')).'</td><td class="r">'.repairplus_ticket_amount($coveredTtc, $cur).'</td></tr>';
		}
		if ((float) $order->advance_amount > 0.001) {
			print '<tr><td class="l">'.dol_escape_htmltag($langs->trans('RppTicketAdvanceApplied')).'</td><td class="r">-'.repairplus_ticket_amount($order->advance_amount, $cur).'</td></tr>';
		}
		$netCustToPay = ((float) $order->advance_amount > 0.001 ? $order->getRemainingToPay() : (float) $payable['ttc']);
		print '<tr class="sep total"><td class="l">'.dol_escape_htmltag($langs->trans('RppTicketNetToPay')).'</td><td class="r">'.repairplus_ticket_amount($netCustToPay, $cur).'</td></tr>';

		if ($finalInvoice) {
			$garPayments = repairplus_get_invoice_payments($db, $finalInvoice->id);
			$firstPay = true;
			foreach ($garPayments as $fp) {
				$hasChange = ($fp['change'] > 0 && $fp['currency'] == $conf->currency);
				$payAmt = $fp['amount'] + ($hasChange ? $fp['change'] : 0);
				print '<tr'.($firstPay ? ' class="sep"' : '').'><td class="l">'.dol_escape_htmltag($fp['label']).'</td><td class="r">'.repairplus_ticket_amount($payAmt, $fp['currency']).'</td></tr>';
				if ($hasChange) {
					print '<tr><td class="l">'.$langs->trans('Change').'</td><td class="r">'.repairplus_ticket_amount($fp['change'], $fp['currency']).'</td></tr>';
				}
				if ($fp['num'] !== '') {
					print '<tr><td class="l small" colspan="2">Ref: '.dol_escape_htmltag($fp['num']).'</td></tr>';
				}
				$firstPay = false;
			}
		}
		print '</table>';
	} else {
		print '<div class="sep c small"><i>'.$langs->trans('RppTicketPendingReview').'</i></div>';
	}

	$warrantyClaimFooter = repairplus_get_ticket_footer('warranty');
	if ($warrantyClaimFooter !== '') {
		print '<div class="sep small c">'.nl2br(dol_escape_htmltag($warrantyClaimFooter)).'</div>';
	}
	print '<div class="sig-box">';
	print '<div class="sig-line"></div>';
	print '<span class="small">'.$langs->trans('RppTicketSignatureCustomer').'</span>';
	print '</div>';
}
?>

</div>
</div>
<?php if ($autoprint) { ?>
<script>
window.addEventListener('load', function() {
	window.print();
});
</script>
<?php } ?>
</body>
</html>
<?php
$db->close();
