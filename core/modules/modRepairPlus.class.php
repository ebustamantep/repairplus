<?php
/* Copyright (C) 2026		Edgar Bustamante	<ebustamantep@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \defgroup   repairplus     Module RepairPlus
 * \brief      Management of repair service orders, advance tickets (80mm/58mm),
 *             spare parts from stock, and final invoice tickets (80mm/58mm) in
 *             both Backoffice and TakePOS.
 * \file       repairplus/core/modules/modRepairPlus.class.php
 * \ingroup    repairplus
 * \brief      Description and activation file for module RepairPlus
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';


/**
 * Description and activation class for module RepairPlus
 */
class modRepairPlus extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf, $langs;

		$this->db = $db;

		$this->numero = 958900;
		$this->rights_class = 'repairplus';
		$this->family = "crm";
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "RepairPlusDescription";
		$this->descriptionlong = "RepairPlusDescriptionLong";
		$this->editor_name = 'Edgar Bustamante';
		$this->editor_url = '';
		$this->version = '2.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-tools';

		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(),
			'js' => array(),
			'hooks' => array(
				'data' => array(
					'takeposfrontend',
					'takeposinvoice',
					'invoicecard',
					'main',
				),
				'entity' => '0',
			),
			'moduleforexternal' => 0,
			'websitetemplates' => 0,
			'captcha' => 0
		);

		$this->dirs = array();

		$this->config_page_url = array("setup.php@repairplus");

		$this->hidden = getDolGlobalInt('MODULE_REPAIRPLUS_DISABLED');
		$this->depends = array('modSociete', 'modProduct', 'modFacture');
		$this->requiredby = array();
		$this->conflictwith = array();

		$this->langfiles = array("repairplus@repairplus");

		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(23, 0);

		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		// Constants: array(name, type, value, description, visible, entity, deleteonunactive)
		$this->const = array(
			1 => array('REPAIRPLUS_TICKET_WIDTH', 'chaine', '80mm', 'Default ticket width (80mm or 58mm)', 0, 'current', 0),
			2 => array('REPAIRPLUS_TICKET_BOLD', 'chaine', '0', 'Print thermal ticket in bold', 0, 'current', 0),
			3 => array('REPAIRPLUS_ENABLE_TAKEPOS', 'chaine', '1', 'Show repair service button on TakePOS', 0, 'current', 0),
			4 => array('REPAIRPLUS_DEFAULT_WAREHOUSE', 'chaine', '0', 'Default warehouse ID for spare parts stock decrement', 0, 'current', 0),
			5 => array('REPAIRPLUS_WARRANTY_TEXT', 'chaine', 'Pasados 30 días de la fecha de notificación no nos hacemos responsables por equipos no retirados.', 'Footer terms printed on service ticket', 0, 'current', 0),
			6 => array('REPAIRPLUS_INVOICE_FOOTER_TEXT', 'chaine', 'Gracias por su preferencia.', 'Footer terms printed on final invoice ticket', 0, 'current', 0),
			7 => array('REPAIRPLUS_BUSINESS_TYPE', 'chaine', 'general', 'Business vertical profile (general, mobile, appliance, auto)', 0, 'current', 0),
			8 => array('REPAIRPLUS_DEFAULT_WARRANTY_DAYS', 'chaine', '30', 'Default warranty duration in days upon delivery', 0, 'current', 0),
			9 => array('REPAIRPLUS_DEFAULT_WARRANTY_KM', 'chaine', '2000', 'Default warranty kilometers for automotive profile', 0, 'current', 0),
			10 => array('REPAIRPLUS_ALLOW_EXPIRED_WARRANTY', 'chaine', '1', 'Allow opening post-delivery orders when warranty has expired', 0, 'current', 0),
			11 => array('REPAIRPLUS_WARRANTY_CLAIM_FOOTER_TEXT', 'chaine', 'Comprobante de atención pos-entrega / garantía.', 'Footer terms printed on warranty / post-delivery ticket', 0, 'current', 0),
		);

		if (!isModEnabled("repairplus")) {
			$conf->repairplus = new stdClass();
			$conf->repairplus->enabled = 0;
		}

		$this->tabs = array();
		$this->tabs[] = array('data' => 'thirdparty:+repairplus_orders:RppTabCustomerRepairs:repairplus@repairplus:$user->hasRight("repairplus", "order", "read"):/repairplus/order_list.php?socid=__ID__');

		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		// Permissions
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero.sprintf("%02d", 1);
		$this->rights[$r][1] = 'Ver órdenes de servicio de reparación';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'order';
		$this->rights[$r][5] = 'read';
		$r++;
		$this->rights[$r][0] = $this->numero.sprintf("%02d", 2);
		$this->rights[$r][1] = 'Crear, modificar, anexar repuestos y facturar órdenes de reparación';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'order';
		$this->rights[$r][5] = 'write';
		$r++;
		$this->rights[$r][0] = $this->numero.sprintf("%02d", 3);
		$this->rights[$r][1] = 'Eliminar órdenes de servicio de reparación';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'order';
		$this->rights[$r][5] = 'delete';
		$r++;

		// Menus: Top menu + Left menu under Commercial
		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=commercial',
			'type' => 'left',
			'titre' => 'RppMenuTitle',
			'prefix' => img_picto('', 'fa-tools', 'class="pictofixedwidth"'),
			'mainmenu' => 'commercial',
			'leftmenu' => 'repairplus',
			'url' => '/repairplus/order_list.php',
			'langs' => 'repairplus@repairplus',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("repairplus")',
			'perms' => '$user->hasRight("repairplus", "order", "read")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=commercial,fk_leftmenu=repairplus',
			'type' => 'left',
			'titre' => 'RppMenuNewOrder',
			'mainmenu' => 'commercial',
			'leftmenu' => 'repairplus_new',
			'url' => '/repairplus/order_card.php?action=create',
			'langs' => 'repairplus@repairplus',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("repairplus")',
			'perms' => '$user->hasRight("repairplus", "order", "write")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=commercial,fk_leftmenu=repairplus',
			'type' => 'left',
			'titre' => 'RppMenuListOrders',
			'mainmenu' => 'commercial',
			'leftmenu' => 'repairplus_list',
			'url' => '/repairplus/order_list.php',
			'langs' => 'repairplus@repairplus',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("repairplus")',
			'perms' => '$user->hasRight("repairplus", "order", "read")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=commercial,fk_leftmenu=repairplus',
			'type' => 'left',
			'titre' => 'RppMenuWarrantyReport',
			'mainmenu' => 'commercial',
			'leftmenu' => 'repairplus_warranty_report',
			'url' => '/repairplus/warranty_report.php',
			'langs' => 'repairplus@repairplus',
			'position' => 1100 + $r,
			'enabled' => 'isModEnabled("repairplus")',
			'perms' => '$user->hasRight("repairplus", "order", "read")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int<-1,1> 1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		$result = $this->_load_tables('/repairplus/sql/');
		if ($result < 0) {
			return -1;
		}

		$this->remove($options);

		$sql = array();

		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled. The data of the module is kept.
	 *
	 * @param string $options Options when disabling module ('', 'noboxes')
	 * @return int<-1,1> 1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
