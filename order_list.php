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
 * \file    repairplus/order_list.php
 * \ingroup repairplus
 * \brief   List of repair service orders with filters, invoice links, and quick ticket print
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
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/repairplus/lib/repairplus.lib.php');
dol_include_once('/repairplus/class/repairorder.class.php');

$langs->loadLangs(array('companies', 'bills', 'repairplus@repairplus'));

if (!$user->hasRight('repairplus', 'order', 'read')) {
	accessforbidden();
}
$permtowrite = $user->hasRight('repairplus', 'order', 'write');

$socid = GETPOSTINT('socid');
$search_ref = trim((string) GETPOST('search_ref', 'alphanohtml'));
$search_customer = trim((string) GETPOST('search_customer', 'alphanohtml'));
$search_device = trim((string) GETPOST('search_device', 'alphanohtml'));
$search_status = GETPOST('search_status', 'alpha');

if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$search_ref = '';
	$search_customer = '';
	$search_device = '';
	$search_status = '';
}

$sql = "SELECT o.rowid, o.ref, o.fk_soc, o.customer_name, o.customer_idprof, o.customer_phone,";
$sql .= " o.device_type, o.device_brand, o.device_model, o.device_serial, o.issue_description,";
$sql .= " o.date_start, o.date_end_planned, o.advance_amount, o.fk_facture_advance, o.fk_facture_final,";
$sql .= " o.total_ttc, o.status";
$sql .= " FROM ".MAIN_DB_PREFIX."repairplus_order as o";
$sql .= " WHERE o.entity IN (".getEntity('repairplus_order').")";
if ($socid > 0) {
	$sql .= " AND o.fk_soc = ".((int) $socid);
}
if ($search_ref !== '') {
	$sql .= " AND o.ref LIKE '%".$db->escape($search_ref)."%'";
}
if ($search_customer !== '') {
	$esc = $db->escape($search_customer);
	$sql .= " AND (o.customer_name LIKE '%".$esc."%' OR o.customer_idprof LIKE '%".$esc."%' OR o.customer_phone LIKE '%".$esc."%')";
}
if ($search_device !== '') {
	$esc = $db->escape($search_device);
	$sql .= " AND (o.device_type LIKE '%".$esc."%' OR o.device_brand LIKE '%".$esc."%' OR o.device_model LIKE '%".$esc."%' OR o.device_serial LIKE '%".$esc."%')";
}
if ($search_status !== '' && $search_status !== '-1') {
	$sql .= " AND o.status = ".((int) $search_status);
}
$sql .= " ORDER BY o.rowid DESC LIMIT 200";

$resql = $db->query($sql);

llxHeader('', $langs->trans('RppMenuListOrders'));

$newcardbutton = '';
if ($permtowrite) {
	$newcardbutton = dolGetButtonTitle($langs->trans('RppMenuNewOrder'), '', 'fa fa-plus-circle', dol_buildpath('/repairplus/order_card.php?action=create'.($socid > 0 ? '&socid='.$socid : ''), 1));
}

print load_fiche_titre($langs->trans('RppMenuListOrders'), $newcardbutton, 'fa-tools');

print '<form method="post" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
if ($socid > 0) {
	print '<input type="hidden" name="socid" value="'.((int) $socid).'">';
}

print '<div class="div-table-responsive">';
print '<table class="tagtable liste centpercent">';

// Filter row
print '<tr class="liste_titre_filter">';
print '<td class="liste_titre"><input type="text" class="flat maxwidth100" name="search_ref" value="'.dol_escape_htmltag($search_ref).'" placeholder="Ref..."></td>';
print '<td class="liste_titre"><input type="text" class="flat maxwidth150" name="search_customer" value="'.dol_escape_htmltag($search_customer).'" placeholder="'.$langs->trans('RppCustomerName').' / ID"></td>';
print '<td class="liste_titre"><input type="text" class="flat maxwidth150" name="search_device" value="'.dol_escape_htmltag($search_device).'" placeholder="'.$langs->trans('RppDeviceType').' / Serial"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre"></td>';
print '<td class="liste_titre center">';
print '<select name="search_status" class="flat maxwidth125">';
print '<option value="-1">-- '.$langs->trans('Status').' --</option>';
foreach (array(
	RepairOrder::STATUS_RECEIVED => $langs->trans('RppStatusReceived'),
	RepairOrder::STATUS_IN_PROGRESS => $langs->trans('RppStatusInProgress'),
	RepairOrder::STATUS_READY => $langs->trans('RppStatusReady'),
	RepairOrder::STATUS_DELIVERED => $langs->trans('RppStatusDelivered'),
	RepairOrder::STATUS_CANCELED => $langs->trans('RppStatusCanceled'),
) as $stCode => $stLabel) {
	print '<option value="'.$stCode.'"'.($search_status !== '' && $search_status !== '-1' && (int) $search_status === $stCode ? ' selected' : '').'>'.dol_escape_htmltag($stLabel).'</option>';
}
print '</select>';
print '</td>';
print '<td class="liste_titre right">';
print '<button type="submit" class="liste_titre button_search" name="button_search_x" value="x"><span class="fa fa-search"></span></button> ';
print '<button type="submit" class="liste_titre button_removefilter" name="button_removefilter_x" value="x"><span class="fa fa-remove"></span></button>';
print '</td>';
print '</tr>';

// Header row
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('Ref').'</th>';
print '<th>'.$langs->trans('RppTicketCustomer').'</th>';
print '<th>'.$langs->trans('RppTicketDevice').'</th>';
print '<th class="center">'.$langs->trans('RppDateStart').'</th>';
print '<th class="center">'.$langs->trans('RppDateEndPlanned').'</th>';
print '<th class="right">'.$langs->trans('RppAdvanceAmount').'</th>';
print '<th class="right">'.$langs->trans('RppTotalOrder').'</th>';
print '<th class="center">'.$langs->trans('Status').'</th>';
print '<th class="center">Tickets</th>';
print '</tr>';

$ticketUrlBase = dol_buildpath('/repairplus/ticket.php', 1);
$cardUrlBase = dol_buildpath('/repairplus/order_card.php', 1);

if ($resql && $db->num_rows($resql) > 0) {
	while ($obj = $db->fetch_object($resql)) {
		$cardUrl = $cardUrlBase.'?id='.((int) $obj->rowid);
		$devSummary = trim($obj->device_type.' '.$obj->device_brand.' '.$obj->device_model.($obj->device_serial ? ' ('.$obj->device_serial.')' : ''));

		print '<tr class="oddeven">';
		print '<td class="nowraponall"><a href="'.dol_escape_htmltag($cardUrl).'"><b><span class="fa fa-tools paddingrightonly"></span>'.dol_escape_htmltag($obj->ref).'</b></a></td>';
		print '<td><b>'.dol_escape_htmltag($obj->customer_name).'</b>';
		if ($obj->customer_idprof) {
			print ' <span class="opacitymedium">('.dol_escape_htmltag($obj->customer_idprof).')</span>';
		}
		if ($obj->customer_phone) {
			print '<br><span class="small opacitymedium"><span class="fa fa-phone"></span> '.dol_escape_htmltag($obj->customer_phone).'</span>';
		}
		print '</td>';
		print '<td><b>'.dol_escape_htmltag($devSummary).'</b><br><span class="small opacitymedium">'.dol_escape_htmltag(dol_trunc($obj->issue_description, 55)).'</span></td>';
		print '<td class="center nowraponall">'.repairplus_print_date($db->jdate($obj->date_start), '%d/%m/%Y %H:%M').'</td>';
		print '<td class="center nowraponall">'.(!empty($obj->date_end_planned) ? repairplus_print_date($db->jdate($obj->date_end_planned), '%d/%m/%Y') : '-').'</td>';
		print '<td class="right nowraponall">'.repairplus_ticket_amount($obj->advance_amount, $conf->currency).'</td>';
		print '<td class="right nowraponall"><b>'.repairplus_ticket_amount($obj->total_ttc, $conf->currency).'</b></td>';
		print '<td class="center">'.RepairOrder::LibStatut((int) $obj->status, 5).'</td>';
		print '<td class="center nowraponall">';
		print '<a class="butAction" style="padding:4px 8px; margin:2px;" target="_blank" href="'.dol_escape_htmltag($ticketUrlBase.'?id='.((int) $obj->rowid).'&type=service').'" title="'.$langs->trans('RppBtnPrintServiceTicket').'">🖨 Servicio</a>';
		if ((int) $obj->fk_facture_final > 0) {
			print '<a class="butAction" style="padding:4px 8px; margin:2px; background:#198754;" target="_blank" href="'.dol_escape_htmltag($ticketUrlBase.'?id='.((int) $obj->rowid).'&type=invoice').'" title="'.$langs->trans('RppBtnPrintInvoiceTicket').'">🧾 Factura</a>';
		}
		print '</td>';
		print '</tr>';
	}
} else {
	print '<tr><td colspan="9" class="opacitymedium center">'.$langs->trans('NoRecordFound').'</td></tr>';
}

print '</table>';
print '</div>';
print '</form>';

llxFooter();
$db->close();
