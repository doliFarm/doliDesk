<?php
/* Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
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
 * \file    htdocs/custom/dolidesk/class/actions_dolidesk.class.php
 * \ingroup dolidesk
 * \brief   Hooks of DoliDesk on the pages of Dolibarr
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Class ActionsDoliDesk
 */
class ActionsDoliDesk extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var string[] Errors
	 */
	public $errors = array();

	/**
	 * @var mixed[] Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var ?string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int Priority of hook (50 is used if value is not defined)
	 */
	public $priority;

	/**
	 * Constructor
	 *
	 * @param	DoliDB	$db	Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Before the actions of a page:
	 * - card of a third party: SDI recipient code saved in capitals without spaces;
	 * - stock of a product and list of movements: a manual correction or transfer needs a reason, written at the start of
	 *   the label of the movement; without it the form is shown again with a message.
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context' (contexts of the page)
	 * @param	?CommonObject		$object			Third party, product or warehouse
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int										0
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$contexts = explode(':', (string) ($parameters['context'] ?? ''));
		if (in_array('thirdpartycard', $contexts, true) && in_array($action, array('add', 'update'), true) && GETPOSTISSET('options_dolidesk_sdi')) {
			dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');
			$_POST['options_dolidesk_sdi'] = dolideskSdiNormalize(GETPOST('options_dolidesk_sdi', 'alphanohtml'));
			return 0;
		}
		if (array_intersect(array('stockproductcard', 'stockmovementlist'), $contexts) && in_array($action, array('correct_stock', 'transfert_stock'), true) && !GETPOST('cancel', 'alpha')) {
			dol_include_once('/dolidesk/lib/dolidesk_stock.lib.php');
			if (!dolideskStockReasonOn()) {
				return 0;
			}
			$langs->load('dolidesk@dolidesk');
			$reasons = dolideskStockReasons();
			$reason = GETPOST('dolidesk_reason', 'aZ09');
			if (!isset($reasons[$reason])) {
				setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('DoliDeskReason')), null, 'errors');
				$action = ($action == 'correct_stock' ? 'correction' : 'transfert');
				return 0;
			}
			$prefix = $langs->transnoentitiesnoconv($reasons[$reason]).': ';
			$label = trim(GETPOST('label', 'alphanohtml'));
			if (strpos($label, $prefix) !== 0) {
				$_POST['label'] = dol_trunc($prefix.$label, 255, 'right', 'UTF-8', 1);
			}
		}
		return 0;
	}

	/**
	 * Footer of the pages:
	 * - stock of a product and list of movements: the field "Reason" in the forms of correction and transfer of Dolibarr;
	 * - card of a product (create, edit): the advanced fields folded according to the typology.
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context'
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function printCommonFooter($parameters, &$object, &$action, $hookmanager)
	{
		global $langs;

		$contexts = explode(':', (string) ($parameters['context'] ?? ''));
		// Card of a product, create and edit: advanced fields and fields that do not fit the typology folded
		if (in_array('productcard', $contexts, true) && in_array((string) $action, array('create', 'edit'), true)) {
			dol_include_once('/dolidesk/lib/dolidesk_product.lib.php');
			if (dolideskSimpleProductOn()) {
				$langs->load('dolidesk@dolidesk');
				print dolideskProductFoldScript($langs, dolideskTypologyFoldFields($this->db));
			}
			return 0;
		}
		if (!array_intersect(array('stockproductcard', 'stockmovementlist'), $contexts) || !in_array((string) $action, array('correction', 'transfert'), true)) {
			return 0;
		}
		dol_include_once('/dolidesk/lib/dolidesk_stock.lib.php');
		if (!dolideskStockReasonOn()) {
			return 0;
		}
		$langs->load('dolidesk@dolidesk');
		print dolideskStockReasonScript($langs);
		return 0;
	}

	/**
	 * Card of a third party, create and edit forms: button "Fill from VAT number" (VIES) next to the VAT number
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context' (contexts of the page)
	 * @param	?CommonObject		$object			Third party
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int										0
	 */
	public function formObjectOptions($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		if (!in_array('thirdpartycard', explode(':', (string) ($parameters['context'] ?? '')), true) || !in_array($action, array('create', 'edit', 'add', 'update'), true) || !$user->hasRight('societe', 'creer')) {
			return 0;
		}
		dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');
		$this->resprints = dolideskViesFormScript();
		return 0;
	}

	/**
	 * Cards of a third party and of a contact of Dolibarr: button "Simple view" to the simple card of doliDesk
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context'
	 * @param	CommonObject		$object			Third party or contact
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		$contexts = explode(':', (string) ($parameters['context'] ?? ''));
		$kind = (in_array('thirdpartycard', $contexts, true) ? 'c' : (in_array('contactcard', $contexts, true) ? 'p' : ''));
		if ($kind === '' || !is_object($object) || empty($object->id) || !in_array((string) $action, array('', 'view'), true)) {
			return 0;
		}
		if (($kind == 'c' && !($object instanceof Societe)) || ($kind == 'p' && !($object instanceof Contact))) {
			return 0;
		}
		dol_include_once('/dolidesk/lib/dolidesk_card.lib.php');
		if (!dolideskSimpleCardOn()) {
			return 0;
		}
		global $langs;
		$langs->load('dolidesk@dolidesk');
		print dolGetButtonAction('', $langs->trans('DoliDeskSimpleView'), 'default', dolideskCardUrl($kind, (int) $object->id), '', true);
		return 0;
	}

	/**
	 * Left menu of the area of the third parties: the simple pages first, the menu of Dolibarr in "Full view"
	 *
	 * @param	array<string,mixed>				$parameters		Hook metadatas, with 'mainmenu'
	 * @param	array<int,array<string,mixed>>	$object			Entries of the left menu
	 * @param	?string							$action			Current action
	 * @param	HookManager						$hookmanager	Hook manager
	 * @return	int												0 if nothing to do, 1 to replace the entries by $this->results
	 */
	public function menuLeftMenuItems($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->results = array();	// With 0, Dolibarr would add the results of a previous hook as a menu entry
		if (($parameters['mainmenu'] ?? '') !== 'companies' || !is_array($object) || !($user instanceof User)) {
			return 0;
		}
		dol_include_once('/dolidesk/lib/dolidesk_menu.lib.php');
		if (!dolideskSimpleMenuOn()) {
			return 0;
		}
		$this->results = dolideskSimpleMenu($this->db, $user, $langs, $object);
		return 1;
	}

	/**
	 * Before the header of a page: the top menu "Contacts" (area of the third parties of Dolibarr, opened without leftmenu)
	 * opens the page of the third parties of Dolibarr with the block "Third parties" of the left menu open
	 * (leftmenu=thirdparties). A user who reads only the contact persons opens the one list of contacts of doliDesk.
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas
	 * @param	mixed				$object			Not used
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int									0
	 */
	public function llxHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || headers_sent() || !($user instanceof User) || !empty($parameters['disablehead'])) {
			return 0;
		}
		$self = (string) ($_SERVER['PHP_SELF'] ?? '');
		if (substr($self, -strlen('/societe/index.php')) !== '/societe/index.php' || GETPOST('leftmenu', 'aZ09') !== '' || GETPOST('dol_openinpopup', 'aZ09')) {
			return 0;
		}
		if ($user->hasRight('societe', 'lire')) {
			header('Location: '.DOL_URL_ROOT.'/societe/index.php?mainmenu=companies&leftmenu=thirdparties');
			exit;
		}
		dol_include_once('/dolidesk/lib/dolidesk_menu.lib.php');
		if (dolideskSimpleMenuOn() && $user->hasRight('societe', 'contact', 'lire')) {
			header('Location: '.dol_buildpath('/dolidesk/contacts.php', 1).'?mainmenu=companies');
			exit;
		}
		return 0;
	}
}
