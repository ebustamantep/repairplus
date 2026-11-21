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
 * \file    repairplus/class/actions_repairplus.class.php
 * \ingroup repairplus
 * \brief   Hooks for TakePOS and Invoice Card:
 *          - Adds the "Servicios / Reparaciones" button to the TakePOS action bar
 *          - Injects the JS popup launcher into TakePOS
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Class ActionsRepairplus
 */
class ActionsRepairplus extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler
	 */
	public $db;

	/**
	 * @var string Error message
	 */
	public $error = '';

	/**
	 * @var string[] Errors
	 */
	public $errors = array();

	/**
	 * @var mixed[] Hook results
	 */
	public $results = array();

	/**
	 * @var ?string String displayed by executeHook()
	 */
	public $resprints;

	/**
	 * @var int Priority of hook (60 so it runs after posplus if both are active)
	 */
	public $priority = 60;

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
	 * actionButtons. Called on TakePOS frontend to add the "Reparaciones" button.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Current object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                             0 to append buttons
	 */
	public function actionButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		if (!getDolGlobalInt('REPAIRPLUS_ENABLE_TAKEPOS', 1)) {
			return 0;
		}

		$langs->load('repairplus@repairplus');

		$this->results = array(
			array(
				array(
					'title' => '<span class="fa fa-tools paddingrightonly"></span><div class="trunc">'.$langs->trans('RppMenuTitle').'</div>',
					'action' => 'RepairplusOpenPOS();',
				),
			),
		);

		return 0;
	}

	/**
	 * addHtmlHeader. Injects JS functions into TakePOS frontend so the "Reparaciones"
	 * button opens the RepairPlus modal and can optionally pass an advance or final invoice
	 * to the TakePOS / POSPlus payment window.
	 * Also ensures the button is present even when another module (e.g. POSPLUS_CASHCOUNT)
	 * returns 1 (replace) in ActionButtons hook.
	 *
	 * @param array<string,mixed> $parameters  Hook metadata
	 * @param CommonObject        $object      Current object
	 * @param string              $action      Current action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                             0
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$this->resprints = '';

		$script = isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '';
		if (strpos($script, '/takepos/index.php') === false) {
			return 0;
		}
		if (!getDolGlobalInt('REPAIRPLUS_ENABLE_TAKEPOS', 1)) {
			return 0;
		}

		$langs->load('repairplus@repairplus');
		$posUrl = dol_buildpath('/repairplus/pos_repair.php', 1);
		$token = currentToken();
		$title = $langs->trans('RppMenuTitle');

		$this->resprints = '<script>
var repairplusPosUrl = "'.dol_escape_js($posUrl).'";
var repairplusPosToken = "'.dol_escape_js($token).'";
var repairplusPosTitle = "'.dol_escape_js($title).'";

function RepairplusOpenPOS(orderId) {
	var url = repairplusPosUrl + "?token=" + encodeURIComponent(repairplusPosToken) + "&place=" + encodeURIComponent(typeof place !== "undefined" ? place : "0");
	if (orderId && Number(orderId) > 0) {
		url += "&id=" + encodeURIComponent(orderId);
	}
	$.colorbox({
		href: url,
		width: "92%",
		height: "92%",
		transition: "none",
		iframe: "true",
		title: repairplusPosTitle
	});
}

// Called from inside pos_repair.php when operator chooses to pay a draft repair invoice via POSPlus / TakePOS
function RepairplusPayInvoiceInPOS(invoiceid) {
	$("#invoiceid").val(invoiceid);
	if (typeof PosplusPayPlus === "function") {
		PosplusPayPlus();
	} else {
		$.colorbox.close();
		$("#poslines").load("'.dol_escape_js(DOL_URL_ROOT.'/takepos/invoice.php').'?place=" + encodeURIComponent(place) + "&invoiceid=" + encodeURIComponent(invoiceid));
	}
}

$(document).ready(function() {
	// Ensure the RepairPlus button is visible in .div3 even if another module replaced ActionButtons
	if ($("button[onclick*=\"RepairplusOpenPOS\"]").length === 0) {
		var $div3 = $(".div3").first();
		if ($div3.length) {
			var $btn = $("<button type=\"button\" class=\"actionbutton\" onclick=\"RepairplusOpenPOS();\"></button>");
			$btn.html("<span class=\"fa fa-tools paddingrightonly\"></span><div class=\"trunc\">" + repairplusPosTitle + "</div>");
			$div3.append($btn);
		}
	}
});
</script>';

		return 0;
	}
}
