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
 * \file    repairplus/warranty_report.php
 * \ingroup repairplus
 * \brief   Warranty & Post-Delivery Assumed-Costs Report broken down by cost bearer
 *          (Workshop/Company, Technician, Supplier, Customer) in both PMP internal cost and TTC commercial value.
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

dol_include_once('/repairplus/lib/repairplus.lib.php');
dol_include_once('/repairplus/class/repairorder.class.php');

$langs->loadLangs(array('companies', 'bills', 'products', 'repairplus@repairplus'));

if (!$user->hasRight('repairplus', 'order', 'read')) {
	accessforbidden();
}

repairplus_ensure_schema($db);

$date_from = trim((string) GETPOST('date_from', 'alphanohtml'));
$date_to = trim((string) GETPOST('date_to', 'alphanohtml'));
$search_kind = GETPOST('search_kind', 'alpha');
$search_bearer = GETPOST('search_bearer', 'aZ09');
$search_tech = GETPOSTINT('search_tech');
$search_status = GETPOST('search_status', 'alpha');

if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$date_from = '';
	$date_to = '';
	$search_kind = '';
	$search_bearer = '';
	$search_tech = 0;
	$search_status = '';
}

$costBearers = repairplus_get_cost_bearers($langs);
$internalUsers = repairplus_get_internal_users($db);

$where = " WHERE o.entity IN (".getEntity('repairplus_order').")";
$where .= " AND o.order_kind IN (".RepairOrder::KIND_WARRANTY.", ".RepairOrder::KIND_POST_DELIVERY.")";
if ($search_status !== '' && $search_status !== '-1') {
	$where .= " AND o.status = ".((int) $search_status);
} else {
	$where .= " AND o.status <> ".RepairOrder::STATUS_CANCELED;
}
if ($date_from !== '') {
	$tsFrom = strtotime($date_from.' 00:00:00');
	if ($tsFrom !== false && $tsFrom > 0) {
		$where .= " AND o.date_start >= '".$db->idate($tsFrom)."'";
	}
}
if ($date_to !== '') {
	$tsTo = strtotime($date_to.' 23:59:59');
	if ($tsTo !== false && $tsTo > 0) {
		$where .= " AND o.date_start <= '".$db->idate($tsTo)."'";
	}
}
if ($search_kind !== '' && $search_kind !== '-1') {
	$where .= " AND o.order_kind = ".((int) $search_kind);
}
if ($search_bearer !== '' && isset($costBearers[$search_bearer])) {
	$where .= " AND d.cost_bearer = '".$db->escape($search_bearer)."'";
}
if ($search_tech > 0) {
	$where .= " AND COALESCE(d.fk_user_tech, o.fk_user_tech) = ".((int) $search_tech);
}

$sql = "SELECT d.rowid as line_id, d.fk_order, d.fk_product, d.line_type, d.label, d.qty, d.unit_cost_ht, d.total_ht, d.total_ttc, d.cost_bearer,";
$sql .= " COALESCE(d.fk_user_tech, o.fk_user_tech) as effective_tech_id,";
$sql .= " o.ref as order_ref, o.order_kind, o.fk_parent_order, o.customer_name, o.device_type, o.device_brand, o.device_model, o.vehicle_plate, o.date_start, o.status,";
$sql .= " p.ref as parent_ref,";
$sql .= " u.login as tech_login, u.firstname as tech_firstname, u.lastname as tech_lastname";
$sql .= " FROM ".MAIN_DB_PREFIX."repairplus_orderdet as d";
$sql .= " INNER JOIN ".MAIN_DB_PREFIX."repairplus_order as o ON o.rowid = d.fk_order";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."repairplus_order as p ON p.rowid = o.fk_parent_order";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."user as u ON u.rowid = COALESCE(d.fk_user_tech, o.fk_user_tech)";
$sql .= $where;
$sql .= " ORDER BY o.date_start DESC, o.rowid DESC, d.rang ASC, d.rowid ASC LIMIT 500";

$resql = $db->query($sql);

$summary = array(
	RepairOrder::BEARER_WORKSHOP => array('count' => 0, 'cost_ht' => 0.0, 'ttc' => 0.0, 'color' => '#1e40af', 'bg' => '#eff6ff', 'border' => '#93c5fd'),
	RepairOrder::BEARER_TECHNICIAN => array('count' => 0, 'cost_ht' => 0.0, 'ttc' => 0.0, 'color' => '#92400e', 'bg' => '#fffbeb', 'border' => '#fcd34d'),
	RepairOrder::BEARER_SUPPLIER => array('count' => 0, 'cost_ht' => 0.0, 'ttc' => 0.0, 'color' => '#6b21a8', 'bg' => '#faf5ff', 'border' => '#d8b4fe'),
	RepairOrder::BEARER_CUSTOMER => array('count' => 0, 'cost_ht' => 0.0, 'ttc' => 0.0, 'color' => '#166534', 'bg' => '#f0fdf4', 'border' => '#86efac'),
);

// Aggregate summary totals without row limit
$sqlSum = "SELECT d.cost_bearer, COUNT(d.rowid) as cnt, COALESCE(SUM(d.unit_cost_ht * d.qty), 0) as sum_cost_ht, COALESCE(SUM(d.total_ttc), 0) as sum_ttc";
$sqlSum .= " FROM ".MAIN_DB_PREFIX."repairplus_orderdet as d";
$sqlSum .= " INNER JOIN ".MAIN_DB_PREFIX."repairplus_order as o ON o.rowid = d.fk_order";
$sqlSum .= $where;
$sqlSum .= " GROUP BY d.cost_bearer";
$resSum = $db->query($sqlSum);
if ($resSum) {
	while ($sObj = $db->fetch_object($resSum)) {
		$b = (!empty($sObj->cost_bearer) && isset($summary[$sObj->cost_bearer]) ? (string) $sObj->cost_bearer : RepairOrder::BEARER_CUSTOMER);
		$summary[$b]['count'] += (int) $sObj->cnt;
		$summary[$b]['cost_ht'] = (float) price2num($summary[$b]['cost_ht'] + (float) $sObj->sum_cost_ht, 'MT');
		$summary[$b]['ttc'] = (float) price2num($summary[$b]['ttc'] + (float) $sObj->sum_ttc, 'MT');
	}
}

$rows = array();
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$obj->computed_cost_ht = (float) price2num((float) $obj->unit_cost_ht * (float) $obj->qty, 'MT');
		$rows[] = $obj;
	}
}

llxHeader('', $langs->trans('RppReportTitle'));

print load_fiche_titre($langs->trans('RppReportTitle'), '', 'fa-shield-alt');

// Summary Cards by Cost Bearer
print '<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:14px; margin-bottom:18px;">';
foreach ($summary as $bCode => $sData) {
	print '<div style="background:'.$sData['bg'].'; border:1px solid '.$sData['border'].'; border-radius:8px; padding:12px 16px;">';
	print '<div style="font-weight:700; color:'.$sData['color'].'; font-size:1.05em; margin-bottom:6px;">'.dol_escape_htmltag($costBearers[$bCode]).' <span class="small opacitymedium">('.((int) $sData['count']).')</span></div>';
	print '<div style="display:flex; justify-content:space-between; font-size:0.95em; margin-bottom:3px;"><span>'.$langs->trans('RppReportInternalCost').':</span><b>'.repairplus_ticket_amount($sData['cost_ht'], $conf->currency).'</b></div>';
	print '<div style="display:flex; justify-content:space-between; font-size:1.08em; color:'.$sData['color'].';"><span>'.$langs->trans('RppReportCommercialVal').':</span><b>'.repairplus_ticket_amount($sData['ttc'], $conf->currency).'</b></div>';
	print '</div>';
}
print '</div>';

// Filter Form
print '<form method="get" action="'.$_SERVER['PHP_SELF'].'">';
print '<div style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; padding:10px 14px; margin-bottom:14px; display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end;">';
print '<div><label class="small"><b>Desde</b></label><br><input type="date" name="date_from" class="flat" value="'.dol_escape_htmltag($date_from).'"></div>';
print '<div><label class="small"><b>Hasta</b></label><br><input type="date" name="date_to" class="flat" value="'.dol_escape_htmltag($date_to).'"></div>';

print '<div><label class="small"><b>Tipo</b></label><br><select name="search_kind" class="flat">';
print '<option value="">-- Todos --</option>';
print '<option value="1"'.($search_kind === '1' ? ' selected' : '').'>'.$langs->trans('RppOrderKindWarranty').'</option>';
print '<option value="2"'.($search_kind === '2' ? ' selected' : '').'>'.$langs->trans('RppOrderKindPostDelivery').'</option>';
print '</select></div>';

print '<div><label class="small"><b>'.$langs->trans('RppCostBearer').'</b></label><br><select name="search_bearer" class="flat">';
print '<option value="">-- Todos --</option>';
foreach ($costBearers as $bCode => $bLabel) {
	print '<option value="'.dol_escape_htmltag($bCode).'"'.($search_bearer === $bCode ? ' selected' : '').'>'.dol_escape_htmltag($bLabel).'</option>';
}
print '</select></div>';

if (!empty($internalUsers)) {
	print '<div><label class="small"><b>'.$langs->trans('RppAssignedTech').'</b></label><br><select name="search_tech" class="flat"><option value="0">-- Todos --</option>';
	foreach ($internalUsers as $uId => $uName) {
		print '<option value="'.((int) $uId).'"'.((int) $search_tech === (int) $uId ? ' selected' : '').'>'.dol_escape_htmltag($uName).'</option>';
	}
	print '</select></div>';
}

print '<div>';
print '<button type="submit" class="button"><span class="fa fa-search paddingrightonly"></span>Filtrar</button> ';
print '<a class="button" href="'.$_SERVER['PHP_SELF'].'">Limpiar</a>';
print '</div>';
print '</div>';
print '</form>';

$cardUrlBase = dol_buildpath('/repairplus/order_card.php', 1);
$ticketUrlBase = dol_buildpath('/repairplus/ticket.php', 1);

print '<div class="div-table-responsive">';
print '<table class="tagtable liste centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('Ref').'</th>';
print '<th>'.$langs->trans('RppParentOrder').'</th>';
print '<th class="center">'.$langs->trans('RppDateStart').'</th>';
print '<th>'.$langs->trans('RppTicketCustomer').' / '.$langs->trans('RppTicketDevice').'</th>';
print '<th>'.$langs->trans('RppLabel').'</th>';
print '<th class="right">'.$langs->trans('RppQty').'</th>';
print '<th>'.$langs->trans('RppCostBearer').'</th>';
print '<th class="right">'.$langs->trans('RppReportInternalCost').'</th>';
print '<th class="right">'.$langs->trans('RppReportCommercialVal').'</th>';
print '<th class="center">'.$langs->trans('Status').'</th>';
print '<th class="center">Ticket</th>';
print '</tr>';

if (!empty($rows)) {
	foreach ($rows as $r) {
		$techFull = trim((string) $r->tech_firstname.' '.(string) $r->tech_lastname);
		if ($techFull === '') {
			$techFull = (string) $r->tech_login;
		}
		$devInfo = trim($r->device_type.' '.$r->device_brand.' '.$r->device_model.($r->vehicle_plate ? ' ['.$r->vehicle_plate.']' : ''));
		print '<tr class="oddeven">';
		print '<td class="nowraponall"><a href="'.dol_escape_htmltag($cardUrlBase.'?id='.((int) $r->fk_order)).'"><b>'.dol_escape_htmltag($r->order_ref).'</b></a> ';
		print ((int) $r->order_kind === RepairOrder::KIND_WARRANTY ? '<span class="badge badge-status4">GAR</span>' : '<span class="badge badge-status1">POS-ENT</span>');
		print '</td>';
		print '<td class="nowraponall">';
		if ((int) $r->fk_parent_order > 0 && !empty($r->parent_ref)) {
			print '<a href="'.dol_escape_htmltag($cardUrlBase.'?id='.((int) $r->fk_parent_order)).'">'.dol_escape_htmltag($r->parent_ref).'</a>';
		} else {
			print '-';
		}
		print '</td>';
		print '<td class="center nowraponall">'.repairplus_print_date($db->jdate($r->date_start), '%d/%m/%Y').'</td>';
		print '<td><b>'.dol_escape_htmltag($r->customer_name).'</b><br><span class="small opacitymedium">'.dol_escape_htmltag($devInfo).'</span></td>';
		print '<td>'.dol_escape_htmltag($r->label).'</td>';
		print '<td class="right">'.price2num($r->qty, 'MS').'</td>';
		print '<td>'.repairplus_render_bearer_badge($r->cost_bearer, $langs, $techFull);
		if ($r->cost_bearer !== RepairOrder::BEARER_TECHNICIAN && $techFull !== '') {
			print '<br><span class="small opacitymedium">'.$langs->trans('RppAssignedTech').': '.dol_escape_htmltag($techFull).'</span>';
		}
		print '</td>';
		print '<td class="right nowraponall">'.repairplus_ticket_amount($r->computed_cost_ht, $conf->currency).'</td>';
		print '<td class="right nowraponall"><b>'.repairplus_ticket_amount($r->total_ttc, $conf->currency).'</b></td>';
		print '<td class="center">'.RepairOrder::LibStatut((int) $r->status, 5).'</td>';
		print '<td class="center nowraponall"><a class="butAction" style="padding:3px 8px; background:#0284c7; color:#fff;" target="_blank" href="'.dol_escape_htmltag($ticketUrlBase.'?id='.((int) $r->fk_order).'&type=warranty').'">🛡 Ticket</a></td>';
		print '</tr>';
	}
} else {
	print '<tr><td colspan="11" class="center opacitymedium">'.$langs->trans('NoRecordFound').'</td></tr>';
}

print '</table>';
print '</div>';

llxFooter();
$db->close();
