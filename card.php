<?php
/* Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>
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
 * \file    htdocs/custom/dolidesk/card.php
 * \ingroup dolidesk
 * \brief   Simple card of a contact: a company or organisation (socid) or a person (id). The data are the standard third
 *          parties and contacts of Dolibarr; the rare fields stay in the full card of Dolibarr.
 *
 * Other modules add boxes in the side column with the hook dolideskContactCardBoxes (context dolideskcontactcard):
 * $this->results[<code>] = array('title' => ..., 'picto' => ..., 'position' => 10, 'lines' => array(array('label' => ..., 'url' => ..., 'value' => ...)))
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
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
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
dol_include_once('/dolidesk/lib/dolidesk_card.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_contacts.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_roles.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Pages of doliDesk: only with the module on
if (!isModEnabled('dolidesk')) {
	accessforbidden('Module not enabled');
}

$langs->loadLangs(array('companies', 'categories', 'bills', 'errors', 'dolidesk@dolidesk'));

// Parameters
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$socid = GETPOSTINT('socid');
$id = GETPOSTINT('id');
$kind = ($socid > 0 ? 'c' : 'p');

if (!isModEnabled('societe') || ($socid <= 0 && $id <= 0)) {
	accessforbidden();
}
// Access control: the same rules of the cards of Dolibarr
if ($kind == 'c') {
	$result = restrictedArea($user, 'societe', $socid, '&societe', '', 'fk_soc', 'rowid', 0);
	$canedit = $user->hasRight('societe', 'creer');
} else {
	$result = restrictedArea($user, 'contact', $id, 'socpeople&societe', '', '', 'rowid', 0);
	$canedit = $user->hasRight('societe', 'contact', 'creer');
}

$soc = new Societe($db);
$contact = new Contact($db);
if ($kind == 'c') {
	if ($soc->fetch($socid) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	$object = $soc;
} else {
	if ($contact->fetch($id) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	// A private contact is shown only to its author
	if (!empty($contact->priv) && (int) $contact->user_creation_id !== (int) $user->id) {
		accessforbidden();
	}
	if ($contact->socid > 0) {
		$soc->fetch($contact->socid);
	}
	$object = $contact;
}
$selfurl = $_SERVER['PHP_SELF'].'?'.($kind == 'c' ? 'socid='.((int) $soc->id) : 'id='.((int) $contact->id));
$fullurl = ($kind == 'c' ? DOL_URL_ROOT.'/societe/card.php?socid='.((int) $soc->id) : DOL_URL_ROOT.'/contact/card.php?id='.((int) $contact->id));

$extrafields = new ExtraFields($db);
$extrafields->fetch_name_optionals_label('societe');
$haspec = isset($extrafields->attributes['societe']['label']['dolidesk_pec']);
$hasviesdate = isset($extrafields->attributes['societe']['label']['dolidesk_vies_date']);
$isit = ($kind == 'c' && $soc->country_code == 'IT');

// Roles: tags of the tree "Roles" for the companies, tags of the contacts for the people
$roles = array();
if (isModEnabled('category')) {
	if ($kind == 'c') {
		$roles = dolideskRoles($db);
	} else {
		foreach (dolideskContactCategories($db) as $catid => $def) {
			if ($def['type'] == 4) {
				$roles[$catid] = $def['label'];
			}
		}
	}
}
$cattype = ($kind == 'c' ? Categorie::TYPE_CUSTOMER : Categorie::TYPE_CONTACT);

$hookmanager->initHooks(array('dolideskcontactcard'));


/*
 * Actions
 */

$error = 0;
$role = GETPOST('role', 'aZ09');

// Roles: flags customer, prospect, supplier and tags, with one click
if (in_array($action, array('addrole', 'delrole', 'becomecustomer'), true) && $canedit) {
	$add = ($action != 'delrole');
	if (in_array($role, array('customer', 'prospect', 'supplier'), true) || $action == 'becomecustomer') {
		if ($kind == 'c') {
			if ($action == 'becomecustomer') {
				$soc->client = 1;
			} elseif ($role == 'customer') {
				$soc->client = ($add ? ((int) $soc->client | 1) : ((int) $soc->client & 2));
			} elseif ($role == 'prospect') {
				$soc->client = ($add ? ((int) $soc->client | 2) : ((int) $soc->client & 1));
			} else {
				$soc->fournisseur = ($add ? 1 : 0);
			}
			// A new customer or supplier gets its code as in the card of Dolibarr
			$modcodeclient = ($soc->client && (string) $soc->code_client === '');
			$modcodesupplier = ($soc->fournisseur && (string) $soc->code_fournisseur === '');
			if ($modcodeclient) {
				$soc->code_client = 'auto';
			}
			if ($modcodesupplier) {
				$soc->code_fournisseur = 'auto';
			}
			if ($soc->update($soc->id, $user, 1, (int) $modcodeclient, (int) $modcodesupplier) < 0) {
				setEventMessages($soc->error, $soc->errors, 'errors');
				$error++;
			}
		}
	} elseif ((int) $role > 0 && isset($roles[(int) $role])) {
		$cat = new Categorie($db);
		if ($cat->fetch((int) $role) > 0) {
			$res = ($add ? $cat->add_type($object, $cattype) : $cat->del_type($object, $cattype));
			if ($res < 0 && !($add && $cat->error == 'DB_ERROR_RECORD_ALREADY_EXISTS')) {
				setEventMessages($cat->error, $cat->errors, 'errors');
				$error++;
			}
		}
	}
	if (!$error) {
		header('Location: '.$selfurl);
		exit;
	}
}

// Short edit form: contact details only (the other fields in the full card of Dolibarr)
if ($action == 'update' && $canedit && !GETPOST('cancel', 'alpha')) {
	if ($kind == 'c') {
		$soc->address = GETPOST('address', 'restricthtml');
		$soc->zip = GETPOST('zip', 'alphanohtml');
		$soc->town = GETPOST('town', 'alphanohtml');
		$soc->state_id = GETPOSTINT('state_id');
		$soc->email = trim(GETPOST('email', 'alphanohtml'));
		$soc->phone = GETPOST('phone', 'alphanohtml');
		$soc->url = GETPOST('url', 'alphanohtml');
		if ($haspec && $isit) {
			$soc->array_options['options_dolidesk_pec'] = trim(GETPOST('pec', 'alphanohtml'));
			$soc->array_options['options_dolidesk_sdi'] = dolideskSdiNormalize(GETPOST('sdi', 'alphanohtml'));
		}
		$formaterrors = dolideskCheckFormats(array(
			array('zip', $langs->transnoentities('Zip'), (string) $soc->zip),
			array('email', $langs->transnoentities('Email'), (string) $soc->email),
			array('phone', $langs->transnoentities('Phone'), (string) $soc->phone),
			array('email', $langs->transnoentities('DoliDeskPec'), (string) ($soc->array_options['options_dolidesk_pec'] ?? '')),
		), (string) $soc->country_code);
		if ($formaterrors) {
			setEventMessages('', $formaterrors, 'errors');
			$error++;
		}
		if (!$error && $soc->update($soc->id, $user) < 0) {
			setEventMessages($soc->error, $soc->errors, 'errors');
			$error++;
		}
	} else {
		$contact->poste = GETPOST('poste', 'alphanohtml');
		$contact->email = trim(GETPOST('email', 'alphanohtml'));
		$contact->phone_pro = GETPOST('phone_pro', 'alphanohtml');
		$contact->phone_mobile = GETPOST('phone_mobile', 'alphanohtml');
		$formaterrors = dolideskCheckFormats(array(
			array('email', $langs->transnoentities('Email'), (string) $contact->email),
			array('phone', $langs->transnoentities('PhonePro'), (string) $contact->phone_pro),
			array('phone', $langs->transnoentities('PhoneMobile'), (string) $contact->phone_mobile),
		));
		if ($formaterrors) {
			setEventMessages('', $formaterrors, 'errors');
			$error++;
		}
		if (!$error && $contact->update($contact->id, $user) < 0) {
			setEventMessages($contact->error, $contact->errors, 'errors');
			$error++;
		}
	}
	if (!$error) {
		setEventMessages($langs->trans('RecordSaved'), null, 'mesgs');
		header('Location: '.$selfurl);
		exit;
	}
	$action = 'edit';
}

// Data from VIES again: the differences are shown and applied only after the confirmation
$viesdiff = array();
if (in_array($action, array('vies', 'confirm_vies'), true) && $kind == 'c' && $canedit) {
	$vies = dolideskViesLookup($db, (string) $soc->tva_intra, (int) $soc->country_id, $langs);
	if (empty($vies['valid'])) {
		setEventMessages($vies['message'] !== '' ? $vies['message'] : $langs->trans('DoliDeskViesUnavailable'), null, 'errors');
		$action = '';
	} else {
		foreach (array('name' => 'ThirdPartyName', 'address' => 'Address', 'zip' => 'Zip', 'town' => 'Town') as $field => $label) {
			if ((string) $vies[$field] !== '' && trim((string) $soc->$field) !== trim((string) $vies[$field])) {
				$viesdiff[$field] = array('label' => $langs->trans($label), 'old' => (string) $soc->$field, 'new' => (string) $vies[$field]);
			}
		}
		if (!empty($vies['state_id']) && (int) $vies['state_id'] !== (int) $soc->state_id) {
			$viesdiff['state_id'] = array('label' => $langs->trans('State'), 'old' => (string) $soc->state, 'new' => getState((int) $vies['state_id']));
		}
		if ($action == 'confirm_vies' && $confirm == 'yes') {
			foreach (array_keys($viesdiff) as $field) {
				$soc->$field = ($field == 'state_id' ? (int) $vies['state_id'] : (string) $vies[$field]);
			}
			if ($hasviesdate) {
				$soc->array_options['options_dolidesk_vies_date'] = dol_now();
			}
			if ($soc->update($soc->id, $user) < 0) {
				setEventMessages($soc->error, $soc->errors, 'errors');
			} else {
				setEventMessages($langs->trans($viesdiff ? 'DoliDeskViesUpdated' : 'DoliDeskViesSame'), null, 'mesgs');
				header('Location: '.$selfurl);
				exit;
			}
		}
	}
}


/*
 * View
 */

$form = new Form($db);
$formcompany = new FormCompany($db);
$title = ($kind == 'c' ? $soc->name : $contact->getFullName($langs));

llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-card dolidesk-look');


// Confirmation of the data from VIES
if ($action == 'vies') {
	if ($viesdiff) {
		$text = $langs->trans('DoliDeskViesConfirm').'<br><br><table class="noborder centpercent"><tr class="liste_titre"><th></th><th>'.$langs->trans('DoliDeskNow').'</th><th>VIES</th></tr>';
		foreach ($viesdiff as $diff) {
			$text .= '<tr class="oddeven"><td>'.dol_escape_htmltag($diff['label']).'</td><td>'.dol_escape_htmltag($diff['old']).'</td><td><strong>'.dol_escape_htmltag($diff['new']).'</strong></td></tr>';
		}
		$text .= '</table>';
	} else {
		$text = $langs->trans('DoliDeskViesNoChange');
	}
	print $form->formconfirm($selfurl, $langs->trans('DoliDeskViesRefresh'), $text, 'confirm_vies', '', 'yes', 1, 0, 600);
}

// Back to the list and arrows previous/next in the order of the last list opened (all the contacts by name otherwise)
$navkey = $kind.((int) $object->id);
$navkeys = (isset($_SESSION['dolidesk_contacts_nav']) && is_array($_SESSION['dolidesk_contacts_nav']) ? $_SESSION['dolidesk_contacts_nav'] : array());
if (!in_array($navkey, $navkeys, true)) {
	$navkeys = dolideskContactKeys($db, dolideskContactsSql($db, $user, array('status' => 'all')).$db->order('u.name, u.firstname', 'ASC'));
}
$navpos = array_search($navkey, $navkeys, true);
// "Back to list" next to the arrows, as in the cards of Dolibarr: the list with its last filters
$backurl = dol_buildpath('/dolidesk/contacts.php', 1).(!empty($_SESSION['dolidesk_contacts_query']) ? '?'.$_SESSION['dolidesk_contacts_query'] : '');
print '<div class="dd-topbar">';
print '<a class="dd-back" href="'.dol_escape_htmltag($backurl).'">'.$langs->trans('BackToList').'</a>';
if ($navpos !== false && count($navkeys) > 1) {
	$navlink = function ($key, $label, $arrow) use ($langs) {
		if ($key === null) {
			return '<span class="dd-nav-arrow dd-nav-off" aria-hidden="true">'.$arrow.'</span>';
		}
		return '<a class="dd-nav-arrow" href="'.dol_escape_htmltag(dolideskCardUrl($key[0], (int) substr($key, 1))).'" title="'.dol_escape_htmltag($langs->trans($label)).'" aria-label="'.dol_escape_htmltag($langs->trans($label)).'">'.$arrow.'</a>';
	};
	print '<div class="dd-nav">';
	print $navlink($navkeys[$navpos - 1] ?? null, 'Previous', '&lsaquo;');
	print '<span class="dd-nav-count">'.($navpos + 1).' / '.count($navkeys).'</span>';
	print $navlink($navkeys[$navpos + 1] ?? null, 'Next', '&rsaquo;');
	print '</div>';
}
print '</div>';

// Header: identification, buttons, roles
$sub = array($langs->trans($kind == 'c' ? 'DoliDeskCompany' : 'DoliDeskPerson'));
if ($kind == 'c') {
	if ((string) $soc->tva_intra !== '') {
		$sub[] = $langs->trans('VATIntraShort').' '.dol_escape_htmltag($soc->tva_intra);
	}
	if ($isit && (string) $soc->idprof4 !== '' && $soc->idprof4 !== $soc->tva_intra) {
		$sub[] = $langs->trans('DoliDeskTaxCodeShort').' '.dol_escape_htmltag($soc->idprof4);
	}
	if ((string) $soc->town !== '') {
		$sub[] = dol_escape_htmltag($soc->town.((string) $soc->state_code !== '' ? ' ('.$soc->state_code.')' : ''));
	}
	$links = dolideskContactLinks($db, array($soc->id));
	if (!empty($links['sales'][$soc->id])) {
		$sub[] = $langs->trans('SalesRepresentatives').': '.dol_escape_htmltag(implode(', ', $links['sales'][$soc->id]));
	}
	if (!$soc->status) {
		$sub[] = '<span class="badge badge-status8">'.$langs->trans('ActivityCeased').'</span>';
	}
} else {
	if ($soc->id > 0) {
		$sub[] = dolideskCardLink('c', $soc->id, $soc->name);
	}
	if ((string) $contact->poste !== '') {
		$sub[] = dol_escape_htmltag($contact->poste);
	}
	if (!$contact->statut) {
		$sub[] = '<span class="badge badge-status8">'.$langs->trans('Disabled').'</span>';
	}
}
$token = '&token='.newToken();
print '<div class="dd-header dd-header-card"><div>';
print '<h1>'.dol_escape_htmltag($title).'</h1>';
print '<p>'.implode(' &middot; ', $sub).'</p>';
print '</div><div class="dd-actions">';
print '<a class="dd-link-secondary" href="'.dol_escape_htmltag($fullurl).'">'.$langs->trans('DoliDeskFullCard').' &rarr;</a>';
if ($kind == 'c' && $canedit && (int) $soc->client == 2) {
	print '<a class="dd-button dd-button-light" href="'.dol_escape_htmltag($selfurl.'&action=becomecustomer'.$token).'">'.$langs->trans('DoliDeskBecomeCustomer').'</a>';
}
if ($canedit && $action != 'edit') {
	print '<a class="dd-button" href="'.dol_escape_htmltag($selfurl.'&action=edit'.$token).'">'.$langs->trans('Modify').'</a>';
}
print '</div></div>';

// Roles as chips (colours of the list of contacts); "+ role" adds one of the missing ones
$chips = '';
$missing = array();
if ($kind == 'c') {
	$flags = array('customer' => in_array((int) $soc->client, array(1, 3), true), 'prospect' => in_array((int) $soc->client, array(2, 3), true), 'supplier' => ((int) $soc->fournisseur == 1));
	foreach (array('customer' => 'Customer', 'prospect' => 'Prospect', 'supplier' => 'Supplier') as $code => $label) {
		if ($flags[$code]) {
			$chips .= dolideskCardChip($langs->trans($label), ($canedit ? $selfurl.'&action=delrole&role='.$code.$token : ''), ($code == 'supplier' ? 'orange' : 'blue'));
		} else {
			$missing[$code] = $langs->trans($label);
		}
	}
	// Roles added by other modules (not removable here)
	$hookroles = array();
	$parameters = array('socids' => array((int) $soc->id));
	$reshook = $hookmanager->executeHooks('dolideskContactRoles', $parameters, $hookroles, $action);
	foreach ((array) $hookmanager->resArray as $def) {
		if (is_array($def) && in_array((int) $soc->id, array_map('intval', (array) ($def['socids'] ?? array())), true)) {
			$chips .= dolideskCardChip((string) $def['label'], '', 'green');
		}
	}
}
$assigned = array();
if (isModEnabled('category')) {
	$cat = new Categorie($db);
	$types = ($kind == 'c' ? array(Categorie::TYPE_CUSTOMER, Categorie::TYPE_SUPPLIER) : array(Categorie::TYPE_CONTACT));
	foreach ($types as $type) {
		$list = $cat->containing($object->id, $type, 'object');
		foreach ((is_array($list) ? $list : array()) as $c) {
			$assigned[(int) $c->id] = true;
			$canremove = ($canedit && isset($roles[(int) $c->id]) && $type == $cattype);
			$tone = ($type == Categorie::TYPE_CUSTOMER ? 'purple' : ($type == Categorie::TYPE_SUPPLIER ? 'orange' : ''));
			$chips .= dolideskCardChip((string) $c->label, ($canremove ? $selfurl.'&action=delrole&role='.((int) $c->id).$token : ''), $tone);
		}
	}
	foreach ($roles as $catid => $label) {
		if (empty($assigned[$catid])) {
			$missing[(string) $catid] = $label;
		}
	}
}
print '<div class="dd-roles">'.$chips;
if ($canedit && $missing) {
	print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'" class="inline-block">';
	print '<input type="hidden" name="'.($kind == 'c' ? 'socid' : 'id').'" value="'.((int) $object->id).'">';
	print '<input type="hidden" name="action" value="addrole">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<select name="role" id="dolidesk-addrole" class="dd-chip-select" onchange="if (this.value) { this.form.submit(); }">';
	print '<option value="">+ '.dol_escape_htmltag($langs->trans('DoliDeskAddRole')).'</option>';
	foreach ($missing as $code => $label) {
		print '<option value="'.dol_escape_htmltag((string) $code).'">'.dol_escape_htmltag($label).'</option>';
	}
	print '</select>';
	print '</form>';
}
print '</div>';

print '<div class="dd-cols">';
print '<div class="dd-main">';

// Contact details, read or short edit form
print '<div class="dd-card dd-section">';
print '<div class="dd-section-head"><h2>'.$langs->trans('DoliDeskContactDetails').'</h2></div>';
if ($action == 'edit' && $canedit) {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="'.($kind == 'c' ? 'socid' : 'id').'" value="'.((int) $object->id).'">';
	print '<table class="dd-fields dd-fields-edit">';
	if ($kind == 'c') {
		print '<tr><td class="titlefieldcreate"><label for="address">'.$langs->trans('Address').'</label></td><td><textarea name="address" id="address" class="quatrevingtpercent" rows="2">'.dol_escape_htmltag((string) $soc->address).'</textarea></td></tr>';
		print '<tr><td class="titlefieldcreate"><label for="zip">'.$langs->trans('Zip').' / '.$langs->trans('Town').'</label></td><td>';
		print '<input type="text" class="dd-zip" name="zip" id="zip" value="'.dol_escape_htmltag((string) $soc->zip).'"'.dolideskFormatAttr('zip', (string) $soc->country_code).'><span class="dd-sep">/</span>';
		print '<input type="text" class="minwidth200" name="town" id="town" value="'.dol_escape_htmltag((string) $soc->town).'"></td></tr>';
		print '<tr><td class="titlefieldcreate">'.$langs->trans('State').'</td><td>'.$formcompany->select_state((int) $soc->state_id, (int) $soc->country_id, 'state_id').'</td></tr>';
		print dolideskFormRow($langs->trans('Email'), 'email', (string) $soc->email, dolideskFormatAttr('email'));
		print dolideskFormRow($langs->trans('Phone'), 'phone', (string) $soc->phone, dolideskFormatAttr('phone'));
		print dolideskFormRow($langs->trans('Web'), 'url', (string) $soc->url);
		if ($haspec && $isit) {
			print dolideskFormRow($langs->trans('DoliDeskPec'), 'pec', (string) ($soc->array_options['options_dolidesk_pec'] ?? ''), dolideskFormatAttr('email'));
			print dolideskFormRow($langs->trans('DoliDeskSdi'), 'sdi', (string) ($soc->array_options['options_dolidesk_sdi'] ?? ''), ' maxlength="7"', false, 'maxwidth100');
		}
	} else {
		print dolideskFormRow($langs->trans('PostOrFunction'), 'poste', (string) $contact->poste);
		print dolideskFormRow($langs->trans('Email'), 'email', (string) $contact->email, dolideskFormatAttr('email'));
		print dolideskFormRow($langs->trans('PhonePro'), 'phone_pro', (string) $contact->phone_pro, dolideskFormatAttr('phone'));
		print dolideskFormRow($langs->trans('PhoneMobile'), 'phone_mobile', (string) $contact->phone_mobile, dolideskFormatAttr('phone'));
	}
	print '</table>';
	print '<div class="dd-form-actions">';
	print '<input type="submit" class="dd-button" value="'.dol_escape_htmltag($langs->trans('Save')).'">';
	print '<input type="submit" class="dd-button dd-button-light" name="cancel" value="'.dol_escape_htmltag($langs->trans('Cancel')).'">';
	print '</div>';
	print '<div class="dd-note">'.$langs->trans('DoliDeskEditHelp').'</div>';
	print '</form>';
} else {
	print '<table class="dd-fields">';
	$row = function ($label, $value) {
		return '<tr><th>'.$label.'</th><td>'.($value !== '' ? $value : '<span class="dd-sub">&mdash;</span>').'</td></tr>';
	};
	if ($kind == 'c') {
		$address = dol_format_address($soc, 1, ', ', $langs);
		print $row($langs->trans('DoliDeskSeat'), dol_escape_htmltag(str_replace("\n", ', ', $address)));
		print $row($langs->trans('Email'), (string) $soc->email !== '' ? dol_print_email($soc->email, 0, $soc->id, 1) : '');
		if ($haspec && $isit) {
			$pec = (string) ($soc->array_options['options_dolidesk_pec'] ?? '');
			print $row($langs->trans('DoliDeskPec'), $pec !== '' ? dol_print_email($pec, 0, 0, 1) : '');
			print $row($langs->trans('DoliDeskSdi'), dol_escape_htmltag((string) ($soc->array_options['options_dolidesk_sdi'] ?? '')));
		}
		print $row($langs->trans('Phone'), (string) $soc->phone !== '' ? dol_print_phone($soc->phone, $soc->country_code, 0, $soc->id, 'AC_TEL') : '');
		print $row($langs->trans('Web'), (string) $soc->url !== '' ? dol_print_url($soc->url, '_blank', 0, 1) : '');
	} else {
		print $row($langs->trans('Email'), (string) $contact->email !== '' ? dol_print_email($contact->email, $contact->id, $contact->socid, 1) : '');
		print $row($langs->trans('PhonePro'), (string) $contact->phone_pro !== '' ? dol_print_phone($contact->phone_pro, $contact->country_code, $contact->id, $contact->socid, 'AC_TEL') : '');
		print $row($langs->trans('PhoneMobile'), (string) $contact->phone_mobile !== '' ? dol_print_phone($contact->phone_mobile, $contact->country_code, $contact->id, $contact->socid, 'AC_TEL') : '');
		$address = dol_format_address($contact, 1, ', ', $langs);
		print $row($langs->trans('Address'), dol_escape_htmltag(str_replace("\n", ', ', $address)));
	}
	print '</table>';
	// Source of the data: VIES
	if ($kind == 'c' && (string) $soc->tva_intra !== '') {
		$viesdate = ($hasviesdate ? ($soc->array_options['options_dolidesk_vies_date'] ?? '') : '');
		$note = ($viesdate !== '' && $viesdate !== null ? $langs->trans('DoliDeskViesDateNote', dol_print_date(is_numeric($viesdate) ? (int) $viesdate : $db->jdate($viesdate), 'day')) : $langs->trans('DoliDeskViesNever'));
		if ($canedit) {
			$note .= ' <a href="'.dol_escape_htmltag($selfurl.'&action=vies'.$token).'">'.$langs->trans('DoliDeskViesRefresh').'</a>';
		}
		print '<div class="dd-note">'.$note.'</div>';
	}
}
print '</div>';

// Contact people of the company
if ($kind == 'c') {
	$addref = '';
	if ($user->hasRight('societe', 'contact', 'creer')) {
		$addref = '<a href="'.dol_escape_htmltag(dol_buildpath('/dolidesk/newcontact.php', 1).'?kind=person&socid='.((int) $soc->id).'&backtopage='.urlencode($selfurl)).'">'.img_picto('', 'add', 'class="pictofixedwidth"').$langs->trans('DoliDeskAddReferent').'</a>';
	}
	print '<div class="dd-card dd-section">';
	print '<div class="dd-section-head"><h2>'.$langs->trans('DoliDeskReferents').'</h2>'.$addref.'</div>';
	$people = array();
	$sql = "SELECT p.rowid, p.firstname, p.lastname, p.poste, p.email, p.phone, p.phone_mobile, p.priv, p.fk_user_creat FROM ".$db->prefix()."socpeople as p";
	$sql .= " WHERE p.fk_soc = ".((int) $soc->id)." AND p.statut = 1 AND (p.priv = 0 OR p.fk_user_creat = ".((int) $user->id).")";
	$sql .= " ORDER BY p.lastname, p.firstname";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$obj->socname = '';
		$people[] = $obj;
	}
	$shared = dolideskCardSharedPeople($db, (int) $soc->id);
	$ids = array();
	foreach (array_merge($people, $shared) as $p) {
		$ids[] = (int) $p->rowid;
	}
	$others = dolideskCardOtherCompanies($db, $ids, (int) $soc->id);
	print '<div class="dd-table-wrap">';
	print '<table class="dd-table">';
	print '<colgroup><col style="width: 28%"><col style="width: 22%"><col style="width: 28%"><col style="width: 22%"></colgroup>';
	print '<thead><tr><th>'.$langs->trans('DoliDeskPerson').'</th><th>'.$langs->trans('PostOrFunction').'</th><th>'.$langs->trans('DoliDeskContactDetails').'</th><th>'.$langs->trans('DoliDeskAlsoIn').'</th></tr></thead><tbody>';
	foreach (array_merge($people, $shared) as $p) {
		print '<tr>';
		print '<td><a class="dd-name" href="'.dol_escape_htmltag(dolideskCardUrl('p', (int) $p->rowid)).'">'.dol_escape_htmltag(trim($p->firstname.' '.$p->lastname)).'</a></td>';
		print '<td>'.dol_escape_htmltag((string) $p->poste).'</td>';
		$det = array();
		if ((string) $p->email !== '') {
			$det[] = dol_print_email($p->email, (int) $p->rowid, (int) $soc->id, 1);
		}
		$phone = ((string) $p->phone_mobile !== '' ? $p->phone_mobile : (string) $p->phone);
		if ($phone !== '') {
			$det[] = dol_print_phone($phone, $soc->country_code, (int) $p->rowid, (int) $soc->id, 'AC_TEL');
		}
		print '<td>'.($det ? implode('<br>', $det) : '<span class="dd-sub">&mdash;</span>').'</td>';
		$also = array();
		if ((string) $p->socname !== '') {
			$also[] = dol_escape_htmltag($p->socname);
		}
		foreach ($others[(int) $p->rowid] ?? array() as $o) {
			$also[] = dolideskCardLink('c', $o['id'], $o['name']);
		}
		print '<td>'.($also ? implode(', ', $also) : '<span class="dd-sub">&mdash;</span>').'</td>';
		print '</tr>';
	}
	if (empty($people) && empty($shared)) {
		print '<tr><td colspan="4"><span class="dd-sub">'.$langs->trans('DoliDeskNoReferent').'</span></td></tr>';
	}
	print '</tbody></table>';
	print '</div>';
	print '</div>';

	// Advanced administrative data, read only
	$adv = array();
	if ((string) $soc->forme_juridique_code !== '' && (int) $soc->forme_juridique_code > 0) {
		$adv[$langs->trans('JuridicalStatus')] = dol_escape_htmltag(getFormeJuridiqueLabel($soc->forme_juridique_code));
	}
	for ($k = 1; $k <= 6; $k++) {
		$val = (string) $soc->{'idprof'.$k};
		if ($val !== '' && !($isit && $k == 4)) {
			$adv[$langs->transcountry('ProfId'.$k, $soc->country_code)] = dol_escape_htmltag($val);
		}
	}
	if ((string) $soc->capital !== '' && $soc->capital !== null) {
		$adv[$langs->trans('Capital')] = price((float) $soc->capital, 0, $langs, 1, -1, -1, $conf->currency);
	}
	$adv[$langs->trans('VATIsUsed')] = yn($soc->tva_assuj);
	if ($soc->client) {
		$adv[$langs->trans('CustomerCode')] = dol_escape_htmltag((string) $soc->code_client);
		if ($soc->cond_reglement_id) {
			$adv[$langs->trans('PaymentConditions')] = $form->form_conditions_reglement('', (string) $soc->cond_reglement_id, 'none', 0, '', -1, -1, 1);
		}
		if ($soc->mode_reglement_id) {
			$adv[$langs->trans('PaymentMode')] = $form->form_modes_reglement('', (string) $soc->mode_reglement_id, 'none', '', 1, 0, '', 1);
		}
		if ((string) $soc->code_compta_client !== '') {
			$adv[$langs->trans('CustomerAccountancyCode')] = dol_escape_htmltag((string) $soc->code_compta_client);
		}
	}
	if ($soc->fournisseur) {
		$adv[$langs->trans('SupplierCode')] = dol_escape_htmltag((string) $soc->code_fournisseur);
		if ((string) $soc->code_compta_fournisseur !== '') {
			$adv[$langs->trans('SupplierAccountancyCode')] = dol_escape_htmltag((string) $soc->code_compta_fournisseur);
		}
	}
	print '<details class="dd-card dd-section dd-advanced">';
	print '<summary>'.$langs->trans('DoliDeskAdvancedData').'</summary>';
	print '<table class="dd-fields">';
	foreach ($adv as $label => $value) {
		print '<tr><th>'.$label.'</th><td>'.$value.'</td></tr>';
	}
	print '</table>';
	print '<div class="dd-note">'.$langs->trans('DoliDeskAdvancedHelp', '<a href="'.dol_escape_htmltag($fullurl.'&action=edit').'">'.$langs->trans('DoliDeskFullCard').'</a>').'</div>';
	print '</details>';
}

print '</div>';

// Side column: boxes of the other modules, commercial, other companies of a person, last events
print '<div class="dd-side">';
$boxes = array();
$parameters = array('socid' => ($kind == 'c' ? (int) $soc->id : 0), 'contactid' => ($kind == 'p' ? (int) $contact->id : 0));
$reshook = $hookmanager->executeHooks('dolideskContactCardBoxes', $parameters, $object, $action);
foreach ((array) $hookmanager->resArray as $code => $box) {
	if (is_array($box) && !empty($box['title'])) {
		$boxes[] = array('position' => (int) ($box['position'] ?? 50), 'title' => (string) $box['title'], 'picto' => (string) ($box['picto'] ?? 'generic'), 'lines' => (array) ($box['lines'] ?? array()));
	}
}
if ($kind == 'c') {
	$boxes[] = array('position' => 100, 'title' => $langs->trans('DoliDeskCommercial'), 'picto' => 'commercial', 'lines' => dolideskCardCommercial($db, $user, $langs, $soc));
} else {
	$lines = array();
	foreach (dolideskCardOtherCompanies($db, array($contact->id), (int) $contact->socid)[(int) $contact->id] ?? array() as $o) {
		$lines[] = array('label' => $o['name'], 'url' => dolideskCardUrl('c', $o['id']));
	}
	if ($lines) {
		$boxes[] = array('position' => 100, 'title' => $langs->trans('DoliDeskAlsoIn'), 'picto' => 'company', 'lines' => $lines);
	}
}
if (isModEnabled('agenda')) {
	$boxes[] = array('position' => 200, 'title' => $langs->trans('DoliDeskLastEvents'), 'picto' => 'action', 'lines' => dolideskCardActivities($db, $user, ($kind == 'c' ? (int) $soc->id : 0), ($kind == 'p' ? (int) $contact->id : 0)));
}
usort($boxes, function ($a, $b) {
	return $a['position'] <=> $b['position'];
});
foreach ($boxes as $box) {
	print dolideskCardBox($box['title'], $box['picto'], $box['lines']);
}
print '</div>';

print '</div>';

llxFooter();
$db->close();
