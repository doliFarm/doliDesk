<?php
/* Copyright (C) 2004-2018	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2018-2019	Nicolas ZABOURI				<info@inovea-conseil.com>
 * Copyright (C) 2019-2024	Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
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
 * 	\defgroup   dolidesk     Module DoliDesk
 *  \brief      DoliDesk module descriptor: simple pages over the standard objects of Dolibarr
 *
 *  \file       htdocs/custom/dolidesk/core/modules/modDoliDesk.class.php
 *  \ingroup    dolidesk
 *  \brief      Description and activation file for module DoliDesk
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';


/**
 *  Description and activation class for module DoliDesk
 */
class modDoliDesk extends DolibarrModules
{
	/**
	 * Condition of the fields PEC and SDI recipient code, shared with doliFarm (same text as in doliFarm)
	 */
	const PECSDI_ENABLED = 'isModEnabled("dolifarm") || isModEnabled("dolidesk")';

	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Id for module (must be unique).
		// Id of the doliFarm suite (500001 doliFarm, 500002 doliAgroPass, 500003 doliTrace, 500004 doliDesk, 500030 doliField),
		// range for internal use: to replace with an id reserved on https://wiki.dolibarr.org/index.php/List_of_modules_id
		// before the publication on DoliStore
		$this->numero = 500004;

		// Key text used to identify module (for permissions, menus, etc...)
		$this->rights_class = 'dolidesk';

		// Family can be 'base' (core modules),'crm','financial','hr','projects','products','ecm','technic' (transverse modules),'interface' (link with external tools),'other','...'
		$this->family = "doliFARM";

		// Module position in the family on 2 digits ('01', '10', '20', ...)
		$this->module_position = '90';

		// Module label (no space allowed), used if translation string 'ModuleDoliDeskName' not found
		$this->name = preg_replace('/^mod/i', '', get_class($this));

		// Module description, used if translation string 'ModuleDoliDeskDesc' not found
		$this->description = "Simple pages for contacts and logistics over the standard objects of Dolibarr";
		// Used only if file README.md and README-LL.md not found.
		$this->descriptionlong = "Simple pages for contacts and logistics over the standard objects of Dolibarr";

		// Author
		$this->editor_name = 'doliFarm.com';
		$this->editor_url = 'https://www.dolifarm.com';		// Must be an external online web site
		$this->editor_squarred_logo = '';

		// Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated', 'experimental_deprecated' or a version string like 'x.y.z'
		$this->version = '0.1.0';

		// Key used in llx_const table to save module status enabled/disabled
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);

		// Font awesome picto of the module
		$this->picto = 'fa-address-book';

		// Features supported by module
		$this->module_parts = array(
			'triggers' => 1,	// Check of PEC and SDI recipient code of the third parties
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(
				'/dolidesk/css/dolidesk_palette.css.php',	// Colours of the chosen palette on the pages of doliDesk and of the suite
			),
			'js' => array(),
			'hooks' => array(
				'thirdpartycard',	// Card of a third party: fill from the VAT number (VIES), SDI code in capitals; button "Simple view"
				'contactcard',		// Card of a contact: button "Simple view"
				'productcard',		// Card of a product: advanced fields folded according to the typology
				'stockproductcard',	// Stock of a product: reason of the manual corrections and transfers
				'stockmovementlist',	// List of the movements: reason of the manual corrections and transfers
				'leftblock',		// Left menu of the area of the third parties: blocks "Third party" and "Contacts/addresses" of Dolibarr hidden
				'main',				// Every page: top menu "Logistics" without " | Services" (simple names)
			),
			'moduleforexternal' => 0,
			'websitetemplates' => 0,
			'captcha' => 0
		);

		// Data directories to create when module is enabled
		$this->dirs = array();

		// Config pages
		$this->config_page_url = array("setup.php@dolidesk");

		// Dependencies: none, doliDesk works with the standard modules of Dolibarr only
		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();

		// The language file dedicated to the module
		$this->langfiles = array("dolidesk@dolidesk");

		// Prerequisites
		$this->phpmin = array(8, 2); // Minimum version of PHP required by module
		$this->need_dolibarr_version = array(23, 0); // Minimum version of Dolibarr required by module (tested on 23 and 24)
		$this->need_javascript_ajax = 0;

		// Messages at activation
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		// Constants: options of the setup, on by default, kept when the module is disabled (the choice of the administrator stays)
		$this->const = array(
			1 => array('DOLIDESK_SIMPLE_NAMES', 'chaine', '1', 'Simple names of the areas: Contacts, People, Logistics', 0, 'current', 0),
			2 => array('DOLIDESK_FIX_TRANSLATIONS', 'chaine', '1', 'Translations of stock, shipments and lots completed', 0, 'current', 0),
			4 => array('DOLIDESK_SIMPLE_CARD', 'chaine', '1', 'Simple card of the contacts', 0, 'current', 0),
			5 => array('DOLIDESK_STOCK_REASON', 'chaine', '1', 'Reason mandatory for the manual movements of stock', 0, 'current', 0),
			6 => array('DOLIDESK_LOT_EXPIRY_DAYS', 'chaine', '30', 'Days before the expiry of a lot to show it as expiring', 0, 'current', 0),
			8 => array('DOLIDESK_HIDE_CORE_STOCK_MENU', 'chaine', '1', 'Blocks of Dolibarr of the left menu of the logistics hidden', 0, 'current', 0),
			3 => array('DOLIDESK_HIDE_CORE_CONTACT_MENU', 'chaine', '1', 'Blocks Third party and Contacts/addresses of the left menu hidden', 0, 'current', 0),
			7 => array('DOLIDESK_SIMPLE_PRODUCT', 'chaine', '1', 'Guided creation of the products and folding of the advanced fields', 0, 'current', 0),
			9 => array('DOLIDESK_PALETTE', 'chaine', 'green', 'Palette of the colours of the pages of doliDesk and of the suite', 0, 'current', 0),
		);

		if (!isModEnabled("dolidesk")) {
			$conf->dolidesk = new stdClass();
			$conf->dolidesk->enabled = 0;
		}

		// New tabs
		$this->tabs = array();

		// Dictionaries
		$this->dictionaries = array();

		// Boxes/Widgets
		$this->boxes = array();

		// Cronjobs
		$this->cronjobs = array();

		// Permissions: doliDesk uses the permissions of the standard modules (third parties, products, stock, shipments)
		$this->rights = array();

		// Menus: entries at the top of the left menu of the area of the third parties. The entries of Dolibarr have position 0,
		// so a negative position puts these first; the entries of Dolibarr stay below.
		$this->menu = array();
		$r = 0;
		$permcontacts = '$user->hasRight("societe", "lire") || $user->hasRight("societe", "contact", "lire")';
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies',
			'type' => 'left',
			'titre' => 'DoliDeskMenuContactList',
			'prefix' => img_picto('', 'contact', 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu' => 'companies',
			'leftmenu' => 'dolidesk_contacts',
			'url' => '/dolidesk/contacts.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => -100,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("societe")',
			'perms' => $permcontacts,
			'target' => '',
			'user' => 0,
		);
		// "Add contact" first (1), then the filters of the list (10-19; other modules add theirs here, e.g. doliFarm 12-13),
		// then "To complete" (21)
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies,fk_leftmenu=dolidesk_contacts',
			'type' => 'left',
			'titre' => 'DoliDeskMenuPeople',
			'mainmenu' => 'companies',
			'leftmenu' => 'dolidesk_contacts_people',
			'url' => '/dolidesk/contacts.php?search_type=person',
			'langs' => 'dolidesk@dolidesk',
			'position' => 10,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("societe")',
			'perms' => $permcontacts,
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies,fk_leftmenu=dolidesk_contacts',
			'type' => 'left',
			'titre' => 'DoliDeskMenuCompanies',
			'mainmenu' => 'companies',
			'leftmenu' => 'dolidesk_contacts_companies',
			'url' => '/dolidesk/contacts.php?search_type=company',
			'langs' => 'dolidesk@dolidesk',
			'position' => 11,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("societe")',
			'perms' => $permcontacts,
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies,fk_leftmenu=dolidesk_contacts',
			'type' => 'left',
			'titre' => 'DoliDeskAddContact',
			'mainmenu' => 'companies',
			'leftmenu' => 'dolidesk_contacts_new',
			'url' => '/dolidesk/newcontact.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => 1,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("societe")',
			'perms' => '$user->hasRight("societe", "creer") || $user->hasRight("societe", "contact", "creer")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=companies,fk_leftmenu=dolidesk_contacts',
			'type' => 'left',
			'titre' => 'DoliDeskToComplete',
			'mainmenu' => 'companies',
			'leftmenu' => 'dolidesk_contacts_tocomplete',
			'url' => '/dolidesk/contacts.php?search_issue=any',
			'langs' => 'dolidesk@dolidesk',
			'position' => 21,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("societe")',
			'perms' => $permcontacts,
			'target' => '',
			'user' => 0,
		);
		// Logistics: stock and lots in one page, orders to ship (area of the products of Dolibarr)
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products',
			'type' => 'left',
			'titre' => 'DoliDeskStockTitle',
			'prefix' => img_picto('', 'stock', 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock',
			'url' => '/dolidesk/stock.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => -100,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskNewProduct',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_new',
			'url' => '/dolidesk/newproduct.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => 1,
			'enabled' => 'isModEnabled("dolidesk") && (isModEnabled("product") || isModEnabled("service")) && getDolGlobalString("DOLIDESK_SIMPLE_PRODUCT", "1") === "1"',
			'perms' => '$user->hasRight("produit", "creer") || $user->hasRight("service", "creer")',
			'target' => '',
			'user' => 0,
		);
		// "New product" first (1), then the views and filters of the page (10-19), then orders and shipments (20+)
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskByLot',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_lot',
			'url' => '/dolidesk/stock.php?view=lot',
			'langs' => 'dolidesk@dolidesk',
			'position' => 10,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock") && isModEnabled("productbatch")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskByProduct',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_product',
			'url' => '/dolidesk/stock.php?view=product',
			'langs' => 'dolidesk@dolidesk',
			'position' => 11,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskByWarehouse',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_warehouse',
			'url' => '/dolidesk/stock.php?view=warehouse',
			'langs' => 'dolidesk@dolidesk',
			'position' => 12,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskMenuExpiring',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_expiring',
			'url' => '/dolidesk/stock.php?view=lot&show=expiring',
			'langs' => 'dolidesk@dolidesk',
			'position' => 13,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock") && isModEnabled("productbatch")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskBelowThreshold',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_below',
			'url' => '/dolidesk/stock.php?view=product&show=below',
			'langs' => 'dolidesk@dolidesk',
			'position' => 14,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock")',
			'perms' => '$user->hasRight("stock", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskMenuMovements',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_movements',
			'url' => '/dolidesk/movements.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => 15,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("stock")',
			'perms' => '$user->hasRight("stock", "mouvement", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskOrdersToShip',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_toship',
			'url' => '/dolidesk/shipping.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => 21,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("order") && isModEnabled("shipping")',
			'perms' => '$user->hasRight("commande", "lire") && $user->hasRight("expedition", "lire")',
			'target' => '',
			'user' => 0,
		);
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=products,fk_leftmenu=dolidesk_stock',
			'type' => 'left',
			'titre' => 'DoliDeskMenuShipments',
			'mainmenu' => 'products',
			'leftmenu' => 'dolidesk_stock_shipments',
			'url' => '/expedition/list.php',
			'langs' => 'dolidesk@dolidesk',
			'position' => 22,
			'enabled' => 'isModEnabled("dolidesk") && isModEnabled("shipping")',
			'perms' => '$user->hasRight("expedition", "lire")',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 *  Function called when module is enabled.
	 *  The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *  It also creates data directories
	 *
	 *  @param      string  $options    Options when enabling module ('', 'noboxes')
	 *  @return     int<-1,1>          	1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		// Third parties: PEC address and SDI recipient code of the Italian e-invoicing (Dolibarr has no field for them).
		// PEC and SDI are shared with doliFarm, which creates the same fields: shown when one of the two modules is enabled.
		// addExtraField() does nothing when the field already exists: the activation can run again.
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		$fields = array(
			array('dolidesk_pec', 'DoliDeskPec', 'mail', 990, '255', 'DoliDeskPecHelp', '1'),
			array('dolidesk_sdi', 'DoliDeskSdi', 'varchar', 991, '7', 'DoliDeskSdiHelp', '1'),
			// Date of the check of the VAT number on VIES, written by the page "Add contact": shown, not editable
			array('dolidesk_vies_date', 'DoliDeskViesDate', 'datetime', 992, '', 'DoliDeskViesDateHelp', '5'),
		);
		foreach ($fields as $def) {
			$enabled = ($def[0] == 'dolidesk_vies_date' ? 'isModEnabled("dolidesk")' : self::PECSDI_ENABLED);
			$result = $extrafields->addExtraField($def[0], $def[1], $def[2], $def[3], $def[4], 'thirdparty', 0, 0, '', '', 1, '', $def[6], $def[5], '', '', 'dolidesk@dolidesk', $enabled);
			if ($result < 0) {
				$this->error = $extrafields->error;
				return -1;
			}
		}
		// Fields created before by doliFarm or by doliDesk 0.1.0: shared condition, labels from the translations of doliDesk
		if ($this->pecSdiSetOwner('dolidesk@dolidesk') < 0) {
			return -1;
		}
		// Products: typology (what the product is), which decides the defaults and the fields shown
		if (isModEnabled('product') || isModEnabled('service')) {
			dol_include_once('/dolidesk/lib/dolidesk_product.lib.php');
			$typologies = array();
			foreach (dolideskTypologies() as $code => $def) {
				$typologies[$code] = $def[0];
			}
			$result = $extrafields->addExtraField('dolidesk_typology', 'DoliDeskTypology', 'select', 980, '', 'product', 0, 0, '', array('options' => $typologies), 1, '', '1', 'DoliDeskTypologyHelp', '', '', 'dolidesk@dolidesk', 'isModEnabled("dolidesk")');
			if ($result < 0) {
				$this->error = $extrafields->error;
				return -1;
			}
		}

		// Permissions
		$this->remove($options);
		// remove() gives the labels of PEC and SDI to doliFarm when it is enabled: back to doliDesk, which is being enabled
		$this->pecSdiSetOwner('dolidesk@dolidesk');

		$sql = array();

		$result = $this->_init($sql, $options);
		if ($result <= 0) {
			return $result;
		}

		// Roles of the third parties: tree "Roles" in the customer tags, created at the first activation with general roles
		// (other modules add their own). A tree deleted by the administrator is created again only if the setting is lost.
		dol_include_once('/dolidesk/lib/dolidesk_roles.lib.php');
		if (isModEnabled('category')) {
			include_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
			$tree = new Categorie($this->db);
			if (getDolGlobalInt('DOLIDESK_ROLES_CATEGORY') <= 0 || $tree->fetch(getDolGlobalInt('DOLIDESK_ROLES_CATEGORY')) <= 0) {
				global $user, $langs;
				$langs->load('dolidesk@dolidesk');
				$labels = array($langs->transnoentities('DoliDeskRolePartner'), $langs->transnoentities('DoliDeskRoleConsultant'), $langs->transnoentities('DoliDeskRolePublicBody'));
				if (dolideskRolesEnsure($this->db, $user, $labels) < 0) {
					$this->error = 'Roles tree';
					return -1;
				}
			}
		}

		// Simple names and completed translations, per the options of the setup (on at the first activation)
		dol_include_once('/dolidesk/lib/dolidesk_i18n.lib.php');
		foreach (array_keys(dolideskI18nGroups()) as $group) {
			if (getDolGlobalString($group, '1') === '1' && dolideskI18nApply($this->db, $group) < 0) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}
		return $result;
	}

	/**
	 *	Function called when module is disabled.
	 *	Remove from database constants, boxes and permissions from Dolibarr database.
	 *	Data directories are not deleted
	 *
	 *	@param	string		$options	Options when enabling module ('', 'noboxes')
	 *	@return	int<-1,1>				1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		// PEC and SDI stay visible with doliFarm: the labels of the shared fields from its translation file
		if (isModEnabled('dolifarm')) {
			$this->pecSdiSetOwner('dolifarm@dolifarm');
		}

		// Texts added in the translation overrides and not changed by the administrator
		dol_include_once('/dolidesk/lib/dolidesk_i18n.lib.php');
		dolideskI18nRemove($this->db);

		$sql = array();
		return $this->_remove($sql, $options);
	}

	/**
	 * Fields PEC and SDI recipient code, shared with doliFarm: shown with doliDesk or doliFarm, labels from the given file
	 *
	 * @param	string	$langfile	Translation file of the labels: 'dolidesk@dolidesk' or 'dolifarm@dolifarm'
	 * @return	int					1 if OK, -1 if KO
	 */
	private function pecSdiSetOwner($langfile)
	{
		$sql = "UPDATE ".$this->db->prefix()."extrafields SET enabled = '".$this->db->escape(self::PECSDI_ENABLED)."', langs = '".$this->db->escape($langfile)."'";
		$sql .= " WHERE elementtype = 'societe' AND name IN ('dolidesk_pec', 'dolidesk_sdi')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			dol_syslog('modDoliDesk::pecSdiSetOwner: '.$this->error, LOG_ERR);
			return -1;
		}
		return 1;
	}
}
