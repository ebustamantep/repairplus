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
 * \file    repairplus/lib/repairplus.lib.php
 * \ingroup repairplus
 * \brief   Common helper functions for RepairPlus (100% standalone & portable,
 *          respecting TakePOS payment modes, assigned cash/bank accounts, and multicurrency)
 */

/**
 * Operator timezone or fallback to server timezone.
 *
 * @return string
 */
function repairplus_tz()
{
	if (!empty($_SESSION['dol_tz_string'])) {
		try {
			new DateTimeZone($_SESSION['dol_tz_string']);
			return 'tzuserrel';
		} catch (Exception $e) {
			// Fallback to server timezone
		}
	}
	return 'tzserver';
}

/**
 * Print a timestamp in operator timezone.
 *
 * @param int|string $time   Timestamp
 * @param string     $format Format for dol_print_date
 * @return string
 */
function repairplus_print_date($time, $format = 'day')
{
	if (empty($time)) {
		return '';
	}
	return dol_print_date($time, $format, repairplus_tz());
}

/**
 * Parse a YYYY-MM-DD or YYYY-MM-DDTHH:MM input into a Dolibarr timestamp.
 *
 * @param string $paramName GETPOST parameter name
 * @return int              Timestamp or 0
 */
function repairplus_getpost_datetime($paramName)
{
	$val = trim((string) GETPOST($paramName, 'alphanohtml'));
	if ($val !== '') {
		$ts = strtotime($val);
		if ($ts !== false && $ts > 0) {
			return $ts;
		}
	}
	$day = GETPOSTINT($paramName.'day');
	$month = GETPOSTINT($paramName.'month');
	$year = GETPOSTINT($paramName.'year');
	$hour = GETPOSTINT($paramName.'hour');
	$min = GETPOSTINT($paramName.'min');
	if ($year > 0 && $month > 0 && $day > 0) {
		return dol_mktime($hour, $min, 0, $month, $day, $year, repairplus_tz());
	}
	return 0;
}

/**
 * Format an amount for tickets (e.g. "$ 1.234,56" or "Bs 450,00").
 *
 * @param float|string $amount        Amount
 * @param string       $currency_code Currency code (optional, defaults to $conf->currency)
 * @return string
 */
function repairplus_ticket_amount($amount, $currency_code = '')
{
	global $langs, $conf;

	if (empty($currency_code)) {
		$currency_code = $conf->currency;
	}
	$amount = (float) price2num($amount, 'MT');
	$symbol = $langs->getCurrencySymbol($currency_code);
	if (empty($symbol)) {
		$symbol = $currency_code;
	}
	return ($amount < 0 ? '-' : '').$symbol.' '.number_format(abs($amount), 2, ',', '.');
}

/**
 * Return the configured footer message for a given ticket type ('service', 'invoice', or 'warranty').
 *
 * @param string $type Ticket type ('service', 'invoice', 'warranty')
 * @return string
 */
function repairplus_get_ticket_footer($type = 'service')
{
	if ($type === 'invoice') {
		return getDolGlobalString('REPAIRPLUS_INVOICE_FOOTER_TEXT', '');
	}
	if ($type === 'warranty') {
		return getDolGlobalString('REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT', '');
	}
	return getDolGlobalString('REPAIRPLUS_WARRANTY_TEXT', '');
}

/**
 * Idempotently ensure all v2.0.0 columns and indexes exist in llx_repairplus_order and
 * llx_repairplus_orderdet so existing installations upgrading in-place without toggling
 * module activation work seamlessly.
 *
 * @param DoliDB $db    Database handler
 * @param bool   $force Force column inspection even if REPAIRPLUS_SCHEMA_VERSION == '2.0.0'
 * @return bool         True if schema is ready
 */
function repairplus_ensure_schema($db, $force = false)
{
	global $conf;
	static $checked = false;

	if (!$force && ($checked || getDolGlobalString('REPAIRPLUS_SCHEMA_VERSION') === '2.0.0')) {
		$checked = true;
		return true;
	}

	$tOrder = MAIN_DB_PREFIX.'repairplus_order';
	$tDet = MAIN_DB_PREFIX.'repairplus_orderdet';

	$orderCols = array();
	$res = $db->query("SHOW COLUMNS FROM ".$tOrder);
	if (!$res) {
		return false;
	}
	while ($row = $db->fetch_object($res)) {
		$orderCols[$row->Field] = true;
	}

	$alterOrder = array(
		'business_profile' => "ADD COLUMN business_profile VARCHAR(24) DEFAULT 'general' NOT NULL",
		'order_kind' => "ADD COLUMN order_kind SMALLINT DEFAULT 0 NOT NULL",
		'fk_parent_order' => "ADD COLUMN fk_parent_order INTEGER DEFAULT NULL",
		'vehicle_plate' => "ADD COLUMN vehicle_plate VARCHAR(32) DEFAULT NULL",
		'odometer_km' => "ADD COLUMN odometer_km INTEGER DEFAULT NULL",
		'profile_data' => "ADD COLUMN profile_data TEXT DEFAULT NULL",
		'warranty_days' => "ADD COLUMN warranty_days INTEGER DEFAULT 0 NOT NULL",
		'warranty_km' => "ADD COLUMN warranty_km INTEGER DEFAULT 0 NOT NULL",
		'date_warranty_end' => "ADD COLUMN date_warranty_end DATETIME DEFAULT NULL",
		'km_warranty_end' => "ADD COLUMN km_warranty_end INTEGER DEFAULT NULL",
		'warranty_valid' => "ADD COLUMN warranty_valid SMALLINT DEFAULT NULL",
		'default_cost_bearer' => "ADD COLUMN default_cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL",
		'fk_user_tech' => "ADD COLUMN fk_user_tech INTEGER DEFAULT NULL",
	);
	foreach ($alterOrder as $col => $ddl) {
		if (empty($orderCols[$col])) {
			if (!$db->query("ALTER TABLE ".$tOrder." ".$ddl)) {
				return false;
			}
		}
	}

	// Ensure new indexes on llx_repairplus_order
	$orderIdx = array();
	$resIdx = $db->query("SHOW INDEX FROM ".$tOrder);
	while ($resIdx && ($row = $db->fetch_object($resIdx))) {
		$orderIdx[$row->Key_name] = true;
	}
	$wantedIdx = array(
		'idx_repairplus_order_parent' => "ADD INDEX idx_repairplus_order_parent (fk_parent_order)",
		'idx_repairplus_order_plate' => "ADD INDEX idx_repairplus_order_plate (vehicle_plate)",
		'idx_repairplus_order_kind' => "ADD INDEX idx_repairplus_order_kind (entity, order_kind)",
	);
	foreach ($wantedIdx as $idxName => $ddl) {
		if (empty($orderIdx[$idxName])) {
			$db->query("ALTER TABLE ".$tOrder." ".$ddl);
		}
	}

	$detCols = array();
	$resDet = $db->query("SHOW COLUMNS FROM ".$tDet);
	if (!$resDet) {
		return false;
	}
	while ($row = $db->fetch_object($resDet)) {
		$detCols[$row->Field] = true;
	}

	$alterDet = array(
		'unit_cost_ht' => "ADD COLUMN unit_cost_ht DOUBLE(24,8) DEFAULT 0 NOT NULL",
		'cost_bearer' => "ADD COLUMN cost_bearer VARCHAR(24) DEFAULT 'customer' NOT NULL",
		'fk_user_tech' => "ADD COLUMN fk_user_tech INTEGER DEFAULT NULL",
	);
	foreach ($alterDet as $col => $ddl) {
		if (empty($detCols[$col])) {
			if (!$db->query("ALTER TABLE ".$tDet." ".$ddl)) {
				return false;
			}
		}
	}

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	dolibarr_set_const($db, 'REPAIRPLUS_SCHEMA_VERSION', '2.0.0', 'chaine', 0, '', $conf->entity);
	$checked = true;
	return true;
}

/**
 * Catalog of configurable business profiles ('general', 'mobile', 'appliance', 'auto').
 *
 * @param Translate $langs Translation object
 * @return array<string,array<string,mixed>>
 */
function repairplus_get_business_profiles($langs)
{
	$langs->load('repairplus@repairplus');

	return array(
		'general' => array(
			'code' => 'general',
			'label' => $langs->trans('RppProfileGeneral'),
			'section_title' => $langs->trans('RppDeviceSection'),
			'icon' => 'fa-laptop',
			'has_km_warranty' => false,
			'fields' => array(
				'device_type' => array('label' => $langs->trans('RppDeviceType'), 'placeholder' => 'Laptop, Celular, TV, Impresora...'),
				'device_brand' => array('label' => $langs->trans('RppDeviceBrand'), 'placeholder' => $langs->trans('RppDeviceBrand')),
				'device_model' => array('label' => $langs->trans('RppDeviceModel'), 'placeholder' => $langs->trans('RppDeviceModel')),
				'device_serial' => array('label' => $langs->trans('RppDeviceSerial'), 'placeholder' => 'S/N o IMEI'),
				'accessories' => array('label' => $langs->trans('RppAccessories'), 'placeholder' => 'Cargador, forro, cable...'),
			),
			'extra_fields' => array(),
		),
		'mobile' => array(
			'code' => 'mobile',
			'label' => $langs->trans('RppProfileMobile'),
			'section_title' => $langs->trans('RppMobileSection'),
			'icon' => 'fa-mobile-alt',
			'has_km_warranty' => false,
			'fields' => array(
				'device_type' => array('label' => $langs->trans('RppMobileType'), 'placeholder' => 'Smartphone, Tablet, Smartwatch...'),
				'device_brand' => array('label' => $langs->trans('RppDeviceBrand'), 'placeholder' => 'Samsung, Apple, Xiaomi, Motorola...'),
				'device_model' => array('label' => $langs->trans('RppDeviceModel'), 'placeholder' => 'Galaxy A54, iPhone 14...'),
				'device_serial' => array('label' => $langs->trans('RppMobileSerial'), 'placeholder' => 'IMEI (15 dígitos) / Serial'),
				'accessories' => array('label' => $langs->trans('RppMobileAccessories'), 'placeholder' => 'Bandeja SIM, MicroSD, Forro, Cargador...'),
			),
			'extra_fields' => array(
				'unlock_code' => array(
					'label' => $langs->trans('RppMobileUnlockCode'),
					'type' => 'text',
					'placeholder' => 'PIN, Contraseña o Patrón (1-2-5-8)',
					'storage' => 'json',
					'private_on_invoice' => true,
				),
				'physical_check' => array(
					'label' => $langs->trans('RppMobilePhysicalCheck'),
					'type' => 'text',
					'placeholder' => 'Pantalla rayada, humedad, batería, tapa...',
					'storage' => 'json',
					'private_on_invoice' => false,
				),
			),
		),
		'appliance' => array(
			'code' => 'appliance',
			'label' => $langs->trans('RppProfileAppliance'),
			'section_title' => $langs->trans('RppApplianceSection'),
			'icon' => 'fa-plug',
			'has_km_warranty' => false,
			'fields' => array(
				'device_type' => array('label' => $langs->trans('RppApplianceType'), 'placeholder' => 'Nevera, Lavadora, Aire Acond., TV, Microondas...'),
				'device_brand' => array('label' => $langs->trans('RppDeviceBrand'), 'placeholder' => 'LG, Whirlpool, Samsung, Mabe...'),
				'device_model' => array('label' => $langs->trans('RppDeviceModel'), 'placeholder' => $langs->trans('RppDeviceModel')),
				'device_serial' => array('label' => $langs->trans('RppApplianceSerial'), 'placeholder' => 'N° de Serie de placa'),
				'accessories' => array('label' => $langs->trans('RppApplianceAccessories'), 'placeholder' => 'Control remoto, bandeja, manguera, cable...'),
			),
			'extra_fields' => array(
				'voltage_spec' => array(
					'label' => $langs->trans('RppApplianceVoltage'),
					'type' => 'text',
					'placeholder' => '110V / 220V / BTU / Kg / Litros',
					'storage' => 'json',
					'private_on_invoice' => false,
				),
				'service_location' => array(
					'label' => $langs->trans('RppApplianceLocation'),
					'type' => 'text',
					'placeholder' => 'En taller, a domicilio, golpes visibles...',
					'storage' => 'json',
					'private_on_invoice' => false,
				),
			),
		),
		'auto' => array(
			'code' => 'auto',
			'label' => $langs->trans('RppProfileAuto'),
			'section_title' => $langs->trans('RppAutoSection'),
			'icon' => 'fa-car',
			'has_km_warranty' => true,
			'fields' => array(
				'device_type' => array('label' => $langs->trans('RppAutoType'), 'placeholder' => 'Sedán, SUV, Pick-up, Camión, Moto...'),
				'device_brand' => array('label' => $langs->trans('RppDeviceBrand'), 'placeholder' => 'Toyota, Chevrolet, Ford, Hyundai...'),
				'device_model' => array('label' => $langs->trans('RppDeviceModel'), 'placeholder' => 'Corolla, Hilux, Aveo...'),
				'device_serial' => array('label' => $langs->trans('RppAutoSerial'), 'placeholder' => 'VIN / Serial de carrocería'),
				'accessories' => array('label' => $langs->trans('RppAutoAccessories'), 'placeholder' => 'Caucho repuesto, gato, llaves, carnet...'),
			),
			'extra_fields' => array(
				'vehicle_plate' => array(
					'label' => $langs->trans('RppAutoPlate'),
					'type' => 'text',
					'placeholder' => 'Ej: AB123CD',
					'storage' => 'column',
					'private_on_invoice' => false,
				),
				'odometer_km' => array(
					'label' => $langs->trans('RppAutoOdometer'),
					'type' => 'number',
					'placeholder' => 'Ej: 85400',
					'storage' => 'column',
					'private_on_invoice' => false,
				),
				'vehicle_year' => array(
					'label' => $langs->trans('RppAutoYear'),
					'type' => 'text',
					'placeholder' => 'Ej: 2020 Blanco',
					'storage' => 'json',
					'private_on_invoice' => false,
				),
				'fuel_level' => array(
					'label' => $langs->trans('RppAutoFuel'),
					'type' => 'select',
					'options' => array(
						'' => '--',
						'E' => 'Reserva (E)',
						'1/4' => '1/4 Tanque',
						'1/2' => '1/2 Tanque',
						'3/4' => '3/4 Tanque',
						'F' => 'Lleno (F)',
					),
					'storage' => 'json',
					'private_on_invoice' => false,
				),
			),
		),
	);
}

/**
 * Return profile config for a specific code (or current global REPAIRPLUS_BUSINESS_TYPE when empty),
 * safely falling back to 'general'.
 *
 * @param string    $profileCode Profile code ('general', 'mobile', 'appliance', 'auto', or '')
 * @param Translate $langs       Translation object
 * @return array<string,mixed>
 */
function repairplus_get_profile_config($profileCode, $langs)
{
	if ($profileCode === '') {
		$profileCode = getDolGlobalString('REPAIRPLUS_BUSINESS_TYPE', 'general');
	}
	$profiles = repairplus_get_business_profiles($langs);
	return (isset($profiles[$profileCode]) ? $profiles[$profileCode] : $profiles['general']);
}

/**
 * Return map of cost bearers for warranty & post-delivery claims.
 *
 * @param Translate $langs Translation object
 * @return array<string,string> code => translated label
 */
function repairplus_get_cost_bearers($langs)
{
	$langs->load('repairplus@repairplus');

	return array(
		'workshop' => $langs->trans('RppBearerWorkshop'),
		'technician' => $langs->trans('RppBearerTechnician'),
		'supplier' => $langs->trans('RppBearerSupplier'),
		'customer' => $langs->trans('RppBearerCustomer'),
	);
}

/**
 * Collect profile extra fields from POST/GET according to profile config.
 *
 * @param array<string,mixed> $profileCfg Profile configuration from repairplus_get_profile_config()
 * @return array<string,string>
 */
function repairplus_collect_profile_post($profileCfg)
{
	$collected = array();
	if (!empty($profileCfg['extra_fields']) && is_array($profileCfg['extra_fields'])) {
		foreach ($profileCfg['extra_fields'] as $efKey => $efDef) {
			if (GETPOSTISSET($efKey)) {
				$collected[$efKey] = trim((string) GETPOST($efKey, 'alphanohtml'));
			}
		}
	}
	return $collected;
}

/**
 * Render an HTML badge for a cost bearer ('workshop', 'technician', 'supplier', 'customer').
 *
 * @param string    $bearer   Cost bearer code
 * @param Translate $langs    Translation object
 * @param string    $techName Optional technician full name
 * @return string             HTML badge
 */
function repairplus_render_bearer_badge($bearer, $langs, $techName = '')
{
	$bearers = repairplus_get_cost_bearers($langs);
	$label = (isset($bearers[$bearer]) ? $bearers[$bearer] : $bearers['customer']);
	if ($bearer === 'technician' && $techName !== '') {
		$label .= ': '.$techName;
	}
	$bg = '#e2e8f0';
	$fg = '#1e293b';
	if ($bearer === 'workshop') {
		$bg = '#dbeafe';
		$fg = '#1e40af';
	} elseif ($bearer === 'technician') {
		$bg = '#fef3c7';
		$fg = '#92400e';
	} elseif ($bearer === 'supplier') {
		$bg = '#f3e8ff';
		$fg = '#6b21a8';
	} elseif ($bearer === 'customer') {
		$bg = '#dcfce7';
		$fg = '#166534';
	}
	return '<span style="display:inline-block; padding:2px 8px; border-radius:999px; font-size:11.5px; font-weight:600; background:'.$bg.'; color:'.$fg.';">'.dol_escape_htmltag($label).'</span>';
}

/**
 * Return list of active internal Dolibarr users for technician assignment.
 *
 * @param DoliDB $db Database handler
 * @return array<int,string> userid => full name / login
 */
function repairplus_get_internal_users($db)
{
	$users = array();
	$sql = "SELECT rowid, login, firstname, lastname FROM ".MAIN_DB_PREFIX."user";
	$sql .= " WHERE entity IN (".getEntity('user').") AND statut = 1 AND fk_soc IS NULL";
	$sql .= " ORDER BY firstname ASC, lastname ASC, login ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$full = trim($obj->firstname.' '.$obj->lastname);
			$users[(int) $obj->rowid] = ($full !== '' ? $full.' ('.$obj->login.')' : (string) $obj->login);
		}
	}
	return $users;
}

/**
 * Check if a bank account is a Cash account (TYPE_CASH = 2).
 *
 * @param DoliDB $db        Database handler
 * @param int    $accountid Bank account ID
 * @return bool
 */
function repairplus_bank_account_is_cash($db, $accountid)
{
	$accountid = (int) $accountid;
	if ($accountid <= 0 || !isModEnabled('bank')) {
		return false;
	}
	require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
	$acc = new Account($db);
	return ($acc->fetch($accountid) > 0 && (int) $acc->type == Account::TYPE_CASH);
}

/**
 * Record payment bank line safely (handles cash accounts requiring 'LIQ' operation code in Dolibarr core).
 *
 * @param DoliDB   $db        Database handler
 * @param Paiement $payment   Created payment object
 * @param User     $user      Current user
 * @param int      $accountid Bank account ID
 * @return int                >0 if OK, <0 if KO
 */
function repairplus_add_payment_to_bank($db, $payment, $user, $accountid)
{
	if (!isModEnabled('bank') || (int) $accountid <= 0) {
		return 1;
	}
	$origCode = $payment->paiementcode;
	if (repairplus_bank_account_is_cash($db, (int) $accountid)) {
		$payment->paiementcode = 'LIQ';
	}
	$res = $payment->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', (int) $accountid, '', '');
	$payment->paiementcode = $origCode;
	return $res;
}

/**
 * Bank account configured in TakePOS for a payment mode code of c_paiement on a terminal.
 * Same mapping as takepos/invoice.php and posplus (LIQ -> CASH, CHQ -> CHEQUE).
 *
 * @param string $paycode  Code of c_paiement (LIQ, CB, CHQ, LIQBS, PM, ...)
 * @param string $terminal Terminal number ('1', '2', ...)
 * @return int             Bank account ID, or 0
 */
function repairplus_get_mode_bankaccount($paycode, $terminal = '1')
{
	$terminal = ($terminal !== '' ? (string) $terminal : (!empty($_SESSION['takeposterminal']) ? (string) $_SESSION['takeposterminal'] : '1'));
	$suffix = $paycode;
	if ($paycode == 'LIQ') {
		$suffix = 'CASH';
	} elseif ($paycode == 'CHQ') {
		$suffix = 'CHEQUE';
	}
	$accid = getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_'.$suffix.$terminal);
	if ($accid <= 0 && $terminal !== '1') {
		$accid = getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_'.$suffix.'1');
	}
	return (int) $accid;
}

/**
 * Short translated label of a payment mode.
 *
 * @param string $code    Code of c_paiement
 * @param string $dblabel Label in database
 * @return string
 */
function repairplus_payment_label($code, $dblabel = '')
{
	global $langs;
	$langs->load('bills');

	$key = 'PaymentTypeShort'.$code;
	$label = $langs->trans($key);
	if ($label != $key) {
		return $label;
	}
	$key = 'PaymentType'.$code;
	$label = $langs->trans($key);
	if ($label != $key) {
		return $label;
	}
	return ($dblabel !== '' ? $dblabel : (string) $code);
}

/**
 * Return the payment modes configured in TakePOS for the terminal (or all active modes if TakePOS
 * has no bank accounts assigned yet), along with their assigned bank account, currency, exchange rate,
 * and whether they require a payment reference.
 *
 * @param DoliDB $db       Database handler
 * @param string $terminal TakePOS terminal ('1' by default)
 * @return array<string,array{code:string,label:string,accountid:int,account_label:string,currency:string,rate:float,iscash:bool,needref:bool}>
 */
function repairplus_get_pos_payment_modes($db, $terminal = '')
{
	global $conf;

	if ($terminal === '') {
		$terminal = (!empty($_SESSION['takeposterminal']) ? (string) $_SESSION['takeposterminal'] : '1');
	}

	require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
	if (isModEnabled('multicurrency')) {
		require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
	}

	$posModes = array();
	$allModes = array();

	$sql = "SELECT id, code, libelle FROM ".MAIN_DB_PREFIX."c_paiement";
	$sql .= " WHERE entity IN (".getEntity('c_paiement').") AND active = 1";
	$sql .= " ORDER BY libelle ASC, id ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$code = (string) $obj->code;
			$label = repairplus_payment_label($code, (string) $obj->libelle);
			$accountid = repairplus_get_mode_bankaccount($code, $terminal);
			$accLabel = '';
			$accCurrency = $conf->currency;
			$iscash = ($code == 'LIQ' || strpos($code, 'LIQ') === 0);

			if (isModEnabled('bank') && $accountid > 0) {
				$acc = new Account($db);
				if ($acc->fetch($accountid) > 0 && (int) $acc->clos == Account::STATUS_OPEN) {
					$accLabel = $acc->label.' ('.$acc->ref.')';
					$accCurrency = ($acc->currency_code ? $acc->currency_code : $conf->currency);
					$iscash = ((int) $acc->type == Account::TYPE_CASH);
				} else {
					$accountid = 0;
				}
			}

			$rate = 1.0;
			if (isModEnabled('multicurrency') && $accCurrency != $conf->currency) {
				$tmp = MultiCurrency::getIdAndTxFromCode($db, $accCurrency, dol_now());
				if (!empty($tmp[1]) && (float) $tmp[1] > 0) {
					$rate = (float) $tmp[1];
				}
			}

			$entry = array(
				'code' => $code,
				'label' => $label,
				'accountid' => (int) $accountid,
				'account_label' => $accLabel,
				'currency' => $accCurrency,
				'rate' => $rate,
				'iscash' => $iscash,
				'needref' => !$iscash,
			);

			$allModes[$code] = $entry;
			if ((isModEnabled('bank') && $accountid > 0) || (!isModEnabled('bank') && ($code == 'LIQ' || $code == 'CB'))) {
				$posModes[$code] = $entry;
			}
		}
	}

	// If TakePOS has assigned modes, return ONLY those assigned in the POS (exact match with TakePOS / POSPlus)
	if (!empty($posModes)) {
		return $posModes;
	}
	return $allModes;
}

/**
 * Return list of active payment modes (code => label) respecting TakePOS configuration.
 *
 * @param DoliDB $db       Database handler
 * @param string $terminal Terminal
 * @return array<string,string>
 */
function repairplus_get_payment_modes($db, $terminal = '')
{
	$modes = repairplus_get_pos_payment_modes($db, $terminal);
	$out = array();
	foreach ($modes as $code => $m) {
		$out[$code] = $m['label'].($m['account_label'] ? ' — '.$m['account_label'].' ['.$m['currency'].']' : '');
	}
	return $out;
}

/**
 * Return list of open bank/cash accounts (all currencies configured).
 *
 * @param DoliDB $db Database handler
 * @return array<int,string> id => label
 */
function repairplus_get_bank_accounts($db)
{
	global $conf;

	$accounts = array();
	if (!isModEnabled('bank')) {
		return $accounts;
	}
	$sql = "SELECT rowid, ref, label, currency_code, courant FROM ".MAIN_DB_PREFIX."bank_account";
	$sql .= " WHERE entity IN (".getEntity('bank_account').") AND clos = 0";
	$sql .= " ORDER BY courant DESC, label ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$cur = (!empty($obj->currency_code) ? $obj->currency_code : $conf->currency);
			$accounts[(int) $obj->rowid] = $obj->label.' ('.$obj->ref.' - '.$cur.')';
		}
	}
	return $accounts;
}

/**
 * Return list of open warehouses.
 *
 * @param DoliDB $db Database handler
 * @return array<int,string> id => label
 */
function repairplus_get_warehouses($db)
{
	$warehouses = array();
	if (!isModEnabled('stock')) {
		return $warehouses;
	}
	$sql = "SELECT rowid, ref, lieu FROM ".MAIN_DB_PREFIX."entrepot";
	$sql .= " WHERE entity IN (".getEntity('stock').") AND statut = 1";
	$sql .= " ORDER BY ref ASC";
	$resql = $db->query($sql);
	if ($resql) {
		while ($obj = $db->fetch_object($resql)) {
			$warehouses[(int) $obj->rowid] = $obj->ref.(!empty($obj->lieu) ? ' - '.$obj->lieu : '');
		}
	}
	return $warehouses;
}

/**
 * Get default bank account ID for a payment code and optional TakePOS terminal.
 *
 * @param DoliDB $db       Database handler
 * @param string $paycode  Payment code (LIQ, CB, LIQBS, PM, ...)
 * @param string $terminal TakePOS terminal number
 * @return int
 */
function repairplus_get_default_account($db, $paycode = 'LIQ', $terminal = '1')
{
	$accid = repairplus_get_mode_bankaccount($paycode, $terminal);
	if ($accid > 0) {
		return $accid;
	}
	$accounts = repairplus_get_bank_accounts($db);
	if (!empty($accounts)) {
		reset($accounts);
		return (int) key($accounts);
	}
	return 0;
}

/**
 * Prepare admin pages header tabs.
 *
 * @return array<int,array{0:string,1:string,2:string}>
 */
function repairplusAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("repairplus@repairplus");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/repairplus/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/repairplus/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'repairplus@repairplus');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'repairplus@repairplus', 'remove');

	return $head;
}

/**
 * Prepare order card header tabs.
 *
 * @param RepairOrder $object Repair order object
 * @return array<int,array{0:string,1:string,2:string}>
 */
function repairplusOrderPrepareHead($object)
{
	global $langs, $conf;

	$langs->load("repairplus@repairplus");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/repairplus/order_card.php", 1).'?id='.((int) $object->id);
	$head[$h][1] = $langs->trans("RppTabOrderCard");
	$head[$h][2] = 'card';
	$h++;

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'repairplus@repairplus');
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'repairplus@repairplus', 'remove');

	return $head;
}
