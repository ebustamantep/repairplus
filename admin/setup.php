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
 * \file    repairplus/admin/setup.php
 * \ingroup repairplus
 * \brief   RepairPlus setup page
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

require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT."/core/class/html.form.class.php";
dol_include_once('/repairplus/lib/repairplus.lib.php');

$langs->loadLangs(array("admin", "repairplus@repairplus"));

if (!$user->admin) {
	accessforbidden();
}

repairplus_ensure_schema($db);
$businessProfiles = repairplus_get_business_profiles($langs);

$action = GETPOST('action', 'aZ09');

if ($action == 'update') {
	$businessType = GETPOST('REPAIRPLUS_BUSINESS_TYPE', 'aZ09');
	if (!isset($businessProfiles[$businessType])) {
		$businessType = 'general';
	}
	$warDays = (string) max(0, GETPOSTINT('REPAIRPLUS_DEFAULT_WARRANTY_DAYS'));
	$warKm = (string) max(0, GETPOSTINT('REPAIRPLUS_DEFAULT_WARRANTY_KM'));
	$allowExpired = GETPOSTINT('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY') ? '1' : '0';
	$warrantyClaimFooter = GETPOST('REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT', 'alphanohtml');

	$width = GETPOST('REPAIRPLUS_TICKET_WIDTH', 'aZ09');
	if (!in_array($width, array('80mm', '58mm'))) {
		$width = '80mm';
	}
	$bold = GETPOSTINT('REPAIRPLUS_TICKET_BOLD') ? '1' : '0';
	$takepos = GETPOSTINT('REPAIRPLUS_ENABLE_TAKEPOS') ? '1' : '0';
	$wh = (string) GETPOSTINT('REPAIRPLUS_DEFAULT_WAREHOUSE');
	$warranty = GETPOST('REPAIRPLUS_WARRANTY_TEXT', 'alphanohtml');
	$invoiceFooter = GETPOST('REPAIRPLUS_INVOICE_FOOTER_TEXT', 'alphanohtml');

	dolibarr_set_const($db, 'REPAIRPLUS_BUSINESS_TYPE', $businessType, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_DEFAULT_WARRANTY_DAYS', $warDays, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_DEFAULT_WARRANTY_KM', $warKm, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', $allowExpired, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT', $warrantyClaimFooter, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_TICKET_WIDTH', $width, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_TICKET_BOLD', $bold, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_ENABLE_TAKEPOS', $takepos, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_DEFAULT_WAREHOUSE', $wh, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_WARRANTY_TEXT', $warranty, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'REPAIRPLUS_INVOICE_FOOTER_TEXT', $invoiceFooter, 'chaine', 0, '', $conf->entity);

	setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	header("Location: ".$_SERVER["PHP_SELF"]);
	exit;
}

$form = new Form($db);
$warehouses = repairplus_get_warehouses($db);

llxHeader('', $langs->trans("RepairPlusSetup"));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans("RepairPlusSetup"), $linkback, 'title_setup');

$head = repairplusAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans("RepairPlusSetup"), -1, 'fa-tools');

$curBusinessType = getDolGlobalString('REPAIRPLUS_BUSINESS_TYPE', 'general');
if (!isset($businessProfiles[$curBusinessType])) {
	$curBusinessType = 'general';
}
$curWarDays = getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_DAYS', 30);
$curWarKm = getDolGlobalInt('REPAIRPLUS_DEFAULT_WARRANTY_KM', 2000);
$curAllowExpired = getDolGlobalInt('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 1);
$curWarrantyClaimFooter = getDolGlobalString('REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT', '');

$curWidth = getDolGlobalString('REPAIRPLUS_TICKET_WIDTH', '80mm');
$curBold = getDolGlobalInt('REPAIRPLUS_TICKET_BOLD', 0);
$curTakepos = getDolGlobalInt('REPAIRPLUS_ENABLE_TAKEPOS', 1);
$curWh = getDolGlobalInt('REPAIRPLUS_DEFAULT_WAREHOUSE', 0);
$curWarranty = getDolGlobalString('REPAIRPLUS_WARRANTY_TEXT', '');
$curInvoiceFooter = getDolGlobalString('REPAIRPLUS_INVOICE_FOOTER_TEXT', '');

print '<form method="post" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

// -----------------------------------------------------------------
// Section 1: Business Profile
// -----------------------------------------------------------------
print '<table class="noborder centpercent marginbottomonly">';
print '<tr class="liste_titre">';
print '<td colspan="2"><span class="fa fa-industry paddingright"></span>'.$langs->trans("RppSetupProfileSection").'</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td class="width40p">'.$langs->trans("RppSetupBusinessType").'</td>';
print '<td>';
print '<select name="REPAIRPLUS_BUSINESS_TYPE" class="flat minwidth300">';
foreach ($businessProfiles as $pCode => $pDef) {
	print '<option value="'.dol_escape_htmltag($pCode).'"'.($curBusinessType === $pCode ? ' selected' : '').'>'.dol_escape_htmltag($pDef['label']).'</option>';
}
print '</select>';
print '</td></tr>';
print '</table><br>';

// -----------------------------------------------------------------
// Section 2: Warranties & Post-Delivery Service
// -----------------------------------------------------------------
print '<table class="noborder centpercent marginbottomonly">';
print '<tr class="liste_titre">';
print '<td colspan="2"><span class="fa fa-shield-alt paddingright"></span>'.$langs->trans("RppSetupWarrantySection").'</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td class="width40p">'.$langs->trans("RppSetupDefaultWarrantyDays").'</td>';
print '<td><input type="number" min="0" step="1" name="REPAIRPLUS_DEFAULT_WARRANTY_DAYS" class="flat width100" value="'.((int) $curWarDays).'"></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupDefaultWarrantyKm").'</td>';
print '<td><input type="number" min="0" step="100" name="REPAIRPLUS_DEFAULT_WARRANTY_KM" class="flat width100" value="'.((int) $curWarKm).'"></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupAllowExpiredWarranty").'</td>';
print '<td><input type="checkbox" name="REPAIRPLUS_ALLOW_EXPIRED_WARRANTY" value="1"'.($curAllowExpired ? ' checked' : '').'></td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupWarrantyClaimFooterText").'</td>';
print '<td><textarea name="REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT" class="flat quatrevingtpercent" rows="3">'.dol_escape_htmltag($curWarrantyClaimFooter).'</textarea></td>';
print '</tr>';
print '</table><br>';

// -----------------------------------------------------------------
// Section 3: General & Thermal Ticket Settings
// -----------------------------------------------------------------
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="width40p"><span class="fa fa-print paddingright"></span>'.$langs->trans("RppSetupGeneralSection").'</td>';
print '<td>'.$langs->trans("Value").'</td>';
print '</tr>';

// Ticket Width (80mm / 58mm)
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupTicketWidth").'</td>';
print '<td>';
print '<select name="REPAIRPLUS_TICKET_WIDTH" class="flat minwidth150">';
print '<option value="80mm"'.($curWidth == '80mm' ? ' selected' : '').'>80 mm (Estándar)</option>';
print '<option value="58mm"'.($curWidth == '58mm' ? ' selected' : '').'>58 mm (Compacto)</option>';
print '</select>';
print '</td></tr>';

// Bold ticket
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupTicketBold").'</td>';
print '<td><input type="checkbox" name="REPAIRPLUS_TICKET_BOLD" value="1"'.($curBold ? ' checked' : '').'></td>';
print '</tr>';

// Enable TakePOS button
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupEnableTakePOS").'</td>';
print '<td><input type="checkbox" name="REPAIRPLUS_ENABLE_TAKEPOS" value="1"'.($curTakepos ? ' checked' : '').'></td>';
print '</tr>';

// Default warehouse
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupDefaultWarehouse").'</td>';
print '<td>';
print '<select name="REPAIRPLUS_DEFAULT_WAREHOUSE" class="flat minwidth200">';
print '<option value="0">-- '.$langs->trans("Select").' --</option>';
foreach ($warehouses as $wid => $wlabel) {
	print '<option value="'.((int) $wid).'"'.($curWh == (int) $wid ? ' selected' : '').'>'.dol_escape_htmltag($wlabel).'</option>';
}
print '</select>';
print '</td></tr>';

// Service order ticket footer text
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupWarrantyText").'</td>';
print '<td><textarea name="REPAIRPLUS_WARRANTY_TEXT" class="flat quatrevingtpercent" rows="3">'.dol_escape_htmltag($curWarranty).'</textarea></td>';
print '</tr>';

// Final invoice ticket footer text
print '<tr class="oddeven">';
print '<td>'.$langs->trans("RppSetupInvoiceFooterText").'</td>';
print '<td><textarea name="REPAIRPLUS_INVOICE_FOOTER_TEXT" class="flat quatrevingtpercent" rows="3">'.dol_escape_htmltag($curInvoiceFooter).'</textarea></td>';
print '</tr>';

print '</table>';

print '<div class="tabsAction">';
print '<input type="submit" class="butAction" value="'.$langs->trans("Save").'">';
print '</div>';

print '</form>';

print dol_get_fiche_end();
llxFooter();
$db->close();
