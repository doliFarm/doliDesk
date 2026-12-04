<?php
/* Copyright (C) 2023		Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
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
 * \file    htdocs/custom/dolidesk/core/triggers/interface_99_modDoliDesk_DoliDeskTriggers.class.php
 * \ingroup dolidesk
 * \brief   Triggers of DoliDesk: check of the PEC and SDI recipient code of the third parties
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';


/**
 *  Class of triggers for DoliDesk module
 */
class InterfaceDoliDeskTriggers extends DolibarrTriggers
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->family = "crm";
		$this->description = "DoliDesk triggers: check of the PEC address and of the SDI recipient code of the third parties.";
		$this->version = '0.1.0';
		$this->picto = 'fa-address-book';
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 * All functions "runTrigger" are triggered if the file is inside the directory core/triggers
	 *
	 * @param string 		$action 	Event action code
	 * @param CommonObject 	$object 	Object
	 * @param User 			$user 		Object user
	 * @param Translate 	$langs 		Object langs
	 * @param Conf 			$conf 		Object conf
	 * @return int              		Return integer <0 if KO, 0 if no triggered ran, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!isModEnabled('dolidesk')) {
			return 0; // If module is not enabled, we do nothing
		}

		switch ($action) {
			case 'COMPANY_CREATE':
			case 'COMPANY_MODIFY':
				// PEC and SDI recipient code: a wrong value cancels the save (card, API, import)
				dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');
				$langs->load('dolidesk@dolidesk');
				$error = dolideskCheckPecSdi($object, $langs);
				if ($error !== '') {
					$this->error = $error;
					$this->errors[] = $error;
					return -1;
				}
				return 1;
			default:
				return 0;
		}
	}
}
