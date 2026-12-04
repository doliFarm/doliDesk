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
	 * Card of a third party, before its actions: SDI recipient code saved in capitals without spaces
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadatas, with 'context' (contexts of the page)
	 * @param	?CommonObject		$object			Third party
	 * @param	?string				$action			Current action
	 * @param	HookManager			$hookmanager	Hook manager
	 * @return	int										0
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		if (!in_array('thirdpartycard', explode(':', (string) ($parameters['context'] ?? '')), true) || !in_array($action, array('add', 'update'), true) || !GETPOSTISSET('options_dolidesk_sdi')) {
			return 0;
		}
		dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');
		$_POST['options_dolidesk_sdi'] = dolideskSdiNormalize(GETPOST('options_dolidesk_sdi', 'alphanohtml'));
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
}
