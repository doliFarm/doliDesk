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
 * \file    htdocs/custom/dolidesk/newcontact.php
 * \ingroup dolidesk
 * \brief   Add a contact in a few steps: company or organisation from the VAT number (VIES), check of duplicates, roles and
 *          contact person; or a person. The records are the standard third parties and contacts of Dolibarr.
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
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
dol_include_once('/dolidesk/lib/dolidesk_contacts.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_roles.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_vies.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */

// Pages of doliDesk: only with the module on
if (!isModEnabled('dolidesk')) {
	accessforbidden('Module not enabled');
}

$langs->loadLangs(array('companies', 'categories', 'errors', 'dolidesk@dolidesk'));

$cancompany = $user->hasRight('societe', 'creer');
$canperson = $user->hasRight('societe', 'contact', 'creer');
if (!isModEnabled('societe') || (!$cancompany && !$canperson)) {
	accessforbidden();
}

// Parameters
$action = GETPOST('action', 'aZ09');
$kind = GETPOST('kind', 'aZ09');
if (!in_array($kind, array('company', 'person'), true)) {
	$kind = ($cancompany ? 'company' : 'person');
}
if (($kind == 'company' && !$cancompany) || ($kind == 'person' && !$canperson)) {
	accessforbidden();
}
$countryid = GETPOSTISSET('country_id') ? GETPOSTINT('country_id') : (int) $mysoc->country_id;
$countrycode = getCountry($countryid, '2');
$v = array();	// Values of the form
foreach (array('name', 'vat', 'cf', 'address', 'zip', 'town', 'email', 'phone', 'pec', 'sdi', 'ref_firstname', 'ref_lastname', 'ref_job', 'ref_email', 'ref_phone', 'firstname', 'lastname', 'job') as $field) {
	$v[$field] = trim(GETPOST($field, $field == 'address' ? 'restricthtml' : 'alphanohtml'));
}
$stateid = GETPOSTINT('state_id');
$socid = GETPOSTINT('socid');
$flags = GETPOST('flags', 'array:aZ09');
$roleids = array_map('intval', GETPOST('roles', 'array:int'));
$viesok = GETPOSTINT('vies_ok');
$dupconfirm = GETPOSTINT('dupconfirm');
$backtopage = GETPOST('backtopage', 'localurl');

$extrafields = new ExtraFields($db);
$extrafields->fetch_name_optionals_label('societe');
$haspec = isset($extrafields->attributes['societe']['label']['dolidesk_pec']);
$hasviesdate = isset($extrafields->attributes['societe']['label']['dolidesk_vies_date']);
$roles = dolideskRoles($db);
$contactcategories = array();
foreach (dolideskContactCategories($db) as $catid => $def) {
	if ($def['type'] == 4) {
		$contactcategories[$catid] = $def['label'];
	}
}
$duplicates = array();


/*
 * Actions
 */

if (GETPOST('cancel', 'alpha')) {
	header('Location: '.($backtopage !== '' ? $backtopage : dol_buildpath('/dolidesk/contacts.php', 1)));
	exit;
}

if ($action == 'add') {
	$error = 0;
	$openfull = (GETPOST('saveopen', 'alpha') !== '');
	if ($kind == 'company') {
		if ($v['name'] === '') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('ThirdPartyName')), null, 'errors');
			$error++;
		}
		// Same VAT number or tax code: stop unless the user confirmed "Create anyway"
		if (!$error && !$dupconfirm) {
			foreach (dolideskFindDuplicates($db, $user, 'company', array('vat' => $v['vat'], 'cf' => $v['cf'], 'name' => $v['name'])) as $dup) {
				if ($dup['exact']) {
					$duplicates[] = $dup;
				}
			}
			if ($duplicates) {
				setEventMessages($langs->trans('DoliDeskDupStop'), null, 'warnings');
				$error++;
			}
		}
		if (!$error) {
			$db->begin();
			$soc = new Societe($db);
			$soc->name = $v['name'];
			$soc->address = $v['address'];
			$soc->zip = $v['zip'];
			$soc->town = $v['town'];
			$soc->state_id = $stateid;
			$soc->country_id = $countryid;
			$soc->tva_intra = $v['vat'];
			$soc->idprof4 = ($countrycode == 'IT' ? $v['cf'] : '');
			$soc->email = $v['email'];
			$soc->phone = $v['phone'];
			$soc->status = 1;
			$soc->client = (in_array('customer', $flags, true) ? 1 : 0) + (in_array('prospect', $flags, true) ? 2 : 0);
			$soc->fournisseur = (in_array('supplier', $flags, true) ? 1 : 0);
			$soc->code_client = ($soc->client ? 'auto' : '');
			$soc->code_fournisseur = ($soc->fournisseur ? 'auto' : '');
			if ($haspec && $countrycode == 'IT') {
				$soc->array_options['options_dolidesk_pec'] = $v['pec'];
				$soc->array_options['options_dolidesk_sdi'] = dolideskSdiNormalize($v['sdi']);
			}
			if ($hasviesdate && $viesok) {
				$soc->array_options['options_dolidesk_vies_date'] = dol_now();
			}
			$newid = $soc->create($user);
			if ($newid <= 0) {
				setEventMessages($soc->error, $soc->errors, 'errors');
				$error++;
			}
			// A user who cannot see all third parties becomes the sales representative, otherwise he would not see it
			if (!$error && !$user->hasRight('societe', 'client', 'voir') && $soc->setSalesRep(array($user->id)) < 0) {
				setEventMessages($soc->error, $soc->errors, 'errors');
				$error++;
			}
			$chosen = array_values(array_intersect($roleids, array_keys($roles)));
			if (!$error && $chosen && $soc->setCategories($chosen, 'customer', false) < 0) {
				setEventMessages($soc->error, $soc->errors, 'errors');
				$error++;
			}
			// Contact person (optional)
			if (!$error && $v['ref_lastname'] !== '' && $canperson) {
				$person = new Contact($db);
				$person->socid = $soc->id;
				$person->lastname = $v['ref_lastname'];
				$person->firstname = $v['ref_firstname'];
				$person->poste = $v['ref_job'];
				$person->email = $v['ref_email'];
				$person->phone_mobile = $v['ref_phone'];
				$person->statut = 1;
				$person->priv = 0;
				if ($person->create($user) <= 0) {
					setEventMessages($person->error, $person->errors, 'errors');
					$error++;
				}
			}
			if ($error) {
				$db->rollback();
			} else {
				$db->commit();
				setEventMessages($langs->trans('DoliDeskContactAdded', $soc->name), null, 'mesgs');
				header('Location: '.($openfull ? DOL_URL_ROOT.'/societe/card.php?socid='.((int) $soc->id) : ($backtopage !== '' ? $backtopage : dol_buildpath('/dolidesk/contacts.php', 1))));
				exit;
			}
		}
	} else {
		if ($v['lastname'] === '') {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('Lastname')), null, 'errors');
			$error++;
		}
		if (!$error && !$dupconfirm) {
			foreach (dolideskFindDuplicates($db, $user, 'person', array('email' => $v['email'], 'lastname' => $v['lastname'], 'firstname' => $v['firstname'])) as $dup) {
				$duplicates[] = $dup;
			}
			if ($duplicates) {
				setEventMessages($langs->trans('DoliDeskDupStop'), null, 'warnings');
				$error++;
			}
		}
		if (!$error) {
			$db->begin();
			$person = new Contact($db);
			$person->socid = ($socid > 0 ? $socid : 0);
			$person->lastname = $v['lastname'];
			$person->firstname = $v['firstname'];
			$person->poste = $v['job'];
			$person->email = $v['email'];
			$person->phone_mobile = $v['phone'];
			$person->statut = 1;
			$person->priv = 0;
			$newid = $person->create($user);
			if ($newid <= 0) {
				setEventMessages($person->error, $person->errors, 'errors');
				$error++;
			}
			$chosen = array_values(array_intersect($roleids, array_keys($contactcategories)));
			if (!$error && $chosen && $person->setCategories($chosen, false) < 0) {
				setEventMessages($person->error, $person->errors, 'errors');
				$error++;
			}
			if ($error) {
				$db->rollback();
			} else {
				$db->commit();
				setEventMessages($langs->trans('DoliDeskContactAdded', trim($person->firstname.' '.$person->lastname)), null, 'mesgs');
				header('Location: '.($openfull ? DOL_URL_ROOT.'/contact/card.php?id='.((int) $person->id) : ($backtopage !== '' ? $backtopage : dol_buildpath('/dolidesk/contacts.php', 1))));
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
$title = $langs->trans('DoliDeskAddContact');

llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-newcontact dolidesk-look');

$linkback = '<a href="'.dol_buildpath('/dolidesk/contacts.php', 1).'">'.img_picto('', 'back', 'class="pictofixedwidth"').$langs->trans('DoliDeskBackToContacts').'</a>';
print load_fiche_titre($title, $linkback, 'contact');

// Company/organisation or person, as tabs
$head = array();
if ($cancompany) {
	$head[] = array($_SERVER['PHP_SELF'].'?kind=company', img_picto('', 'company', 'class="pictofixedwidth"').$langs->trans('DoliDeskCompany'), 'company');
}
if ($canperson) {
	$head[] = array($_SERVER['PHP_SELF'].'?kind=person', img_picto('', 'contact', 'class="pictofixedwidth"').$langs->trans('DoliDeskPerson'), 'person');
}
print dol_get_fiche_head($head, $kind, '', -1, '');

print '<form method="POST" id="dolidesk-newcontact" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="add">';
print '<input type="hidden" name="kind" value="'.dol_escape_htmltag($kind).'">';
print '<input type="hidden" name="vies_ok" id="vies_ok" value="'.((int) $viesok).'">';
print '<input type="hidden" name="dupconfirm" id="dupconfirm" value="'.((int) $dupconfirm).'">';
print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'">';

// Existing records found when saving
$dupbox = '<div id="dolidesk-dups" class="warning'.(empty($duplicates) ? ' hidden' : '').'">';
foreach ($duplicates as $dup) {
	$dupbox .= '<div>'.img_warning().' '.dol_escape_htmltag($dup['reason']).': <a href="'.dol_escape_htmltag($dup['url']).'">'.dol_escape_htmltag($dup['name']).'</a>'.($dup['town'] !== '' ? ' ('.dol_escape_htmltag($dup['town']).')' : '').'</div>';
}
$dupbox .= '<div class="margintoponly"><a class="butActionSmall" href="#" id="dolidesk-dupconfirm">'.$langs->trans('DoliDeskCreateAnyway').'</a></div>';
$dupbox .= '</div>';

if ($kind == 'company') {
	// 1. Identify
	print load_fiche_titre('1. '.$langs->trans('DoliDeskStepIdentify'), '', '');
	print '<table class="border centpercent tableforfieldcreate">';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('Country').'</td><td>'.$form->select_country($countryid, 'country_id', '', 0, 'minwidth300').'</td></tr>';
	print '<tr><td class="titlefieldcreate"><label for="vat">'.$langs->trans('VATIntra').'</label></td><td>';
	print '<input type="text" class="minwidth200" name="vat" id="vat" value="'.dol_escape_htmltag($v['vat']).'"> ';
	print '<button type="button" class="button smallpaddingimp" id="dolidesk-vies">'.img_picto('', 'search', 'class="pictofixedwidth"').$langs->trans('DoliDeskViesFill').'</button> ';
	print '<span id="dolidesk-vies-msg" class="opacitymedium"></span>';
	print '<div class="opacitymedium small">'.$langs->trans('DoliDeskNoVatHelp').'</div>';
	print '</td></tr>';
	if ($countrycode == 'IT') {
		print dolideskFormRow($langs->trans('ProfId4IT'), 'cf', $v['cf'], ' maxlength="16"');
	}
	print '</table>';
	print $dupbox;

	// 2. Data
	print load_fiche_titre('2. '.$langs->trans('DoliDeskStepData'), '<span id="dolidesk-source" class="opacitymedium'.($viesok ? '' : ' hidden').'">'.$langs->trans('DoliDeskSourceVies', dol_print_date(dol_now(), 'day')).'</span>', '');
	print '<table class="border centpercent tableforfieldcreate">';
	print dolideskFormRow($langs->trans('ThirdPartyName'), 'name', $v['name'], '', true);
	print '<tr><td class="titlefieldcreate"><label for="address">'.$langs->trans('Address').'</label></td><td><textarea name="address" id="address" class="quatrevingtpercent" rows="2">'.dol_escape_htmltag($v['address']).'</textarea></td></tr>';
	print '<tr><td class="titlefieldcreate"><label for="zip">'.$langs->trans('Zip').' / '.$langs->trans('Town').'</label></td><td>';
	print '<input type="text" class="maxwidth100" name="zip" id="zip" value="'.dol_escape_htmltag($v['zip']).'"> ';
	print '<input type="text" class="minwidth200" name="town" id="town" value="'.dol_escape_htmltag($v['town']).'"></td></tr>';
	print '<tr><td class="titlefieldcreate">'.$langs->trans('State').'</td><td>'.$formcompany->select_state($stateid, $countryid, 'state_id').'</td></tr>';
	print dolideskFormRow($langs->trans('Email'), 'email', $v['email']);
	print dolideskFormRow($langs->trans('Phone'), 'phone', $v['phone']);
	if ($haspec && $countrycode == 'IT') {
		print dolideskFormRow($langs->trans('DoliDeskPec'), 'pec', $v['pec']);
		print dolideskFormRow($langs->trans('DoliDeskSdi'), 'sdi', $v['sdi'], ' maxlength="7"', false, 'maxwidth100');
	}
	print '</table>';
	print '<div class="opacitymedium small">'.$langs->trans('DoliDeskViesFilledHelp').'</div>';

	// 3. Roles
	print load_fiche_titre('3. '.$langs->trans('DoliDeskRoles'), '', '');
	print '<div class="dolidesk-roles">';
	foreach (array('customer' => 'Customer', 'prospect' => 'Prospect', 'supplier' => 'Supplier') as $code => $label) {
		print '<label class="marginrightonly nowraponall"><input type="checkbox" name="flags[]" value="'.$code.'"'.(in_array($code, $flags, true) ? ' checked' : '').'> '.$langs->trans($label).'</label> ';
	}
	foreach ($roles as $catid => $label) {
		print '<label class="marginrightonly nowraponall"><input type="checkbox" name="roles[]" value="'.((int) $catid).'"'.(in_array($catid, $roleids, true) ? ' checked' : '').'> '.dol_escape_htmltag($label).'</label> ';
	}
	print '<div class="opacitymedium small">'.$langs->trans('DoliDeskRolesHelp').'</div>';
	print '</div>';

	// 4. Contact person (optional)
	if ($canperson) {
		print load_fiche_titre('4. '.$langs->trans('DoliDeskStepReferent').' <span class="opacitymedium">('.$langs->trans('DoliDeskOptional').')</span>', '', '');
		print '<table class="border centpercent tableforfieldcreate">';
		print dolideskFormRow($langs->trans('Firstname'), 'ref_firstname', $v['ref_firstname']);
		print dolideskFormRow($langs->trans('Lastname'), 'ref_lastname', $v['ref_lastname']);
		print dolideskFormRow($langs->trans('PostOrFunction'), 'ref_job', $v['ref_job'], ' placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskJobPlaceholder')).'"');
		print dolideskFormRow($langs->trans('Email'), 'ref_email', $v['ref_email']);
		print dolideskFormRow($langs->trans('Phone'), 'ref_phone', $v['ref_phone']);
		print '</table>';
		print '<div id="dolidesk-refdups" class="warning hidden"></div>';
	}
} else {
	print '<table class="border centpercent tableforfieldcreate">';
	print dolideskFormRow($langs->trans('Firstname'), 'firstname', $v['firstname']);
	print dolideskFormRow($langs->trans('Lastname'), 'lastname', $v['lastname'], '', true);
	print '<tr><td class="titlefieldcreate">'.$langs->trans('Company').'</td><td>'.$form->select_company($socid, 'socid', '', 1, 0, 0, array(), 0, 'minwidth300').'</td></tr>';
	print dolideskFormRow($langs->trans('PostOrFunction'), 'job', $v['job'], ' placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskJobPlaceholder')).'"');
	print dolideskFormRow($langs->trans('Email'), 'email', $v['email']);
	print dolideskFormRow($langs->trans('Phone'), 'phone', $v['phone']);
	print '</table>';
	print $dupbox;
	if ($contactcategories) {
		print load_fiche_titre($langs->trans('DoliDeskRoles'), '', '');
		foreach ($contactcategories as $catid => $label) {
			print '<label class="marginrightonly nowraponall"><input type="checkbox" name="roles[]" value="'.((int) $catid).'"'.(in_array($catid, $roleids, true) ? ' checked' : '').'> '.dol_escape_htmltag($label).'</label> ';
		}
	}
}

print '<div class="center margintoponly">';
print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans('Save')).'"> ';
print '<input type="submit" class="button" name="saveopen" value="'.dol_escape_htmltag($langs->trans('DoliDeskSaveAndOpen')).'"> ';
print '<input type="submit" class="button button-cancel" name="cancel" value="'.dol_escape_htmltag($langs->trans('Cancel')).'" formnovalidate>';
print '</div>';
print dol_get_fiche_end();
print '</form>';

// Script: VIES, check of duplicates while typing, country change
$urlvies = dol_buildpath('/dolidesk/ajax/vies.php', 1);
$urldups = dol_buildpath('/dolidesk/ajax/duplicates.php', 1);
print '<script>
jQuery(function($) {
	var kind = '.json_encode($kind).';
	function showDups(box, matches, withconfirm) {
		box.empty();
		if (!matches.length) { box.addClass("hidden"); return; }
		var exact = false;
		$.each(matches, function(i, m) {
			exact = exact || m.exact;
			var row = $("<div>").text(m.reason + ": ");
			row.append($("<a>").attr("href", m.url).attr("target", "_blank").text(m.name));
			if (m.town) { row.append(document.createTextNode(" (" + m.town + ")")); }
			box.append(row);
		});
		if (withconfirm) {
			box.append($("<div class=\"margintoponly\">").append($("<a class=\"butActionSmall\" href=\"#\">").text('.json_encode($langs->trans('DoliDeskCreateAnyway')).').on("click", function(e) { e.preventDefault(); $("#dupconfirm").val(1); box.addClass("hidden"); })));
			if (exact || kind == "person") { $("#dupconfirm").val(0); }
		}
		box.removeClass("hidden");
	}
	function checkDups() {
		var data = {kind: kind};
		if (kind == "company") { data.vat = $("#vat").val(); data.cf = $("#cf").val() || ""; data.name = $("#name").val(); }
		else { data.email = $("#email").val(); data.lastname = $("#lastname").val(); data.firstname = $("#firstname").val(); }
		$.getJSON('.json_encode($urldups).', data).done(function(r) { showDups($("#dolidesk-dups"), r.matches || [], true); });
	}
	function checkRefDups() {
		if (!$("#ref_lastname").val() && !$("#ref_email").val()) { $("#dolidesk-refdups").addClass("hidden"); return; }
		$.getJSON('.json_encode($urldups).', {kind: "person", email: $("#ref_email").val(), lastname: $("#ref_lastname").val(), firstname: $("#ref_firstname").val()}).done(function(r) {
			var box = $("#dolidesk-refdups");
			showDups(box, r.matches || [], false);
			if ((r.matches || []).length) { box.prepend($("<div>").text('.json_encode($langs->trans('DoliDeskRefExists')).')); }
		});
	}
	$("#dolidesk-dupconfirm").on("click", function(e) { e.preventDefault(); $("#dupconfirm").val(1); $("#dolidesk-dups").addClass("hidden"); });
	$("#vat, #cf, #name, #email, #lastname, #firstname").on("change", checkDups);
	$("#ref_lastname, #ref_firstname, #ref_email").on("change", checkRefDups);
	// The fields of the province and of the tax code depend on the country: the page is reloaded with the values typed
	$("#selectcountry_id").on("change", function() {
		$("#dolidesk-newcontact input[name=action]").val("refresh");
		$("#dolidesk-newcontact").submit();
	});
	$("#dolidesk-vies").on("click", function() {
		var msg = $("#dolidesk-vies-msg");
		msg.removeClass("ok error").text('.json_encode($langs->trans('DoliDeskViesWait')).');
		$.getJSON('.json_encode($urlvies).', {vat: $("#vat").val(), country_id: $("#selectcountry_id").val()}).done(function(r) {
			msg.text(r.message || "");
			if (!r.valid) { msg.addClass("error"); checkDups(); return; }
			msg.addClass("ok");
			$("#vies_ok").val(1);
			$("#dolidesk-source").removeClass("hidden");
			var map = {name: r.name, address: r.address, zip: r.zip, town: r.town};
			$.each(map, function(id, val) {
				var el = $("#" + id);
				if (val && !el.val()) { el.val(val).css("background-color", "var(--colorbackgreen, #e6f4ea)"); }
			});
			if (r.state_id && !$("#state_id").val()) { $("#state_id").val(r.state_id).trigger("change"); }
			checkDups();
		}).fail(function() { msg.addClass("error").text('.json_encode($langs->trans('DoliDeskViesUnavailable')).'); });
	});
});
</script>';

llxFooter();
$db->close();
