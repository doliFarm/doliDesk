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
 * \file    htdocs/custom/dolidesk/contacts.php
 * \ingroup dolidesk
 * \brief   One list of companies, organisations and people, with one search box, roles and data to complete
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
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
dol_include_once('/dolidesk/lib/dolidesk_contacts.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_card.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('companies', 'commercial', 'categories', 'dolidesk@dolidesk'));

// Parameters
$action = GETPOST('action', 'aZ09');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'dolideskcontactlist';
$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$sortfield = GETPOST('sortfield', 'aZ09comma');
$sortorder = GETPOST('sortorder', 'aZ09comma');
$page = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT('page');
if (empty($page) || $page < 0 || GETPOST('button_search', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
	$page = 0;
}
$offset = $limit * $page;
$sortable = array('name' => 'u.name', 'town' => 'u.town', 'kind' => 'u.kind', 'updated' => 'u.updated');
if (!isset($sortable[$sortfield])) {
	$sortfield = 'name';
}
if (!in_array(strtolower($sortorder), array('asc', 'desc'), true)) {
	$sortorder = ($sortfield == 'updated' ? 'DESC' : 'ASC');
}

$filters = array(
	'search_all' => GETPOST('search_all', 'alphanohtml'),
	'type' => GETPOST('search_type', 'aZ09'),
	'role' => GETPOST('search_role', 'aZ09'),
	'sale' => GETPOSTINT('search_sale'),
	'town' => GETPOST('search_town', 'alphanohtml'),
	'issue' => GETPOST('search_issue', 'aZ09'),
	'status' => GETPOST('search_status', 'aZ09') === 'all' ? 'all' : 'active',
);
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
	$filters = array('search_all' => '', 'type' => '', 'role' => '', 'sale' => 0, 'town' => '', 'issue' => '', 'status' => 'active');
}

// Access control: third parties or contacts
if (!$user->hasRight('societe', 'lire') && !$user->hasRight('societe', 'contact', 'lire')) {
	accessforbidden();
}
if (!isModEnabled('societe')) {
	accessforbidden('Module not enabled');
}

// Roles added by other modules (e.g. "Managed farm" of doliFarm): code => label and ids of the third parties
$hookmanager->initHooks(array('dolideskcontactlist'));
$hookroles = array();
$parameters = array();
$reshook = $hookmanager->executeHooks('dolideskContactRoles', $parameters, $hookroles, $action);
if ($reshook >= 0 && is_array($hookmanager->resArray)) {
	foreach ($hookmanager->resArray as $code => $def) {
		if (preg_match('/^[a-z0-9_]+$/', (string) $code) && is_array($def) && isset($def['label'])) {
			$hookroles[$code] = array('label' => (string) $def['label'], 'socids' => array_map('intval', (array) ($def['socids'] ?? array())));
		}
	}
}

$sqlbase = dolideskContactsSql($db, $user, $filters, $hookroles);
$issues = dolideskContactIssues();


/*
 * Actions
 */

// Export of the filtered list (CSV, separator ";", UTF-8 with BOM for spreadsheets)
if ($action == 'exportcsv' && $sqlbase !== '') {
	if (!$user->hasRight('societe', 'export')) {
		accessforbidden();
	}
	$resql = $db->query($sqlbase.$db->order($sortable[$sortfield].', u.firstname', $sortorder));
	if (!$resql) {
		dol_print_error($db);
		exit;
	}
	$rows = array();
	while ($obj = $db->fetch_object($resql)) {
		$rows[] = $obj;
	}
	$roles = dolideskContactRoles($db, $langs, $rows, $hookroles);
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="contacts_'.dol_print_date(dol_now(), 'dayrfc').'.csv"');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	fputcsv($out, array($langs->transnoentities('Type'), $langs->transnoentities('Name'), $langs->transnoentities('DoliDeskRoles'), $langs->transnoentities('VATIntra'), $langs->transnoentities('ProfId4IT'), $langs->transnoentities('Email'), $langs->transnoentities('Phone'), $langs->transnoentities('Town'), $langs->transnoentities('Company'), $langs->transnoentities('PostOrFunction'), $langs->transnoentities('DoliDeskData'), $langs->transnoentities('DateModification')), ';', '"', '');
	foreach ($rows as $obj) {
		$dataissues = array();
		foreach ($issues as $code => $label) {
			if (!empty($obj->{'iss_'.$code})) {
				$dataissues[] = $langs->transnoentities($label);
			}
		}
		fputcsv($out, array(
			$langs->transnoentities($obj->kind == 'c' ? 'DoliDeskCompany' : 'DoliDeskPerson'),
			trim(($obj->kind == 'p' ? $obj->firstname.' ' : '').$obj->name),
			implode(', ', $roles[$obj->kind.$obj->id] ?? array()),
			(string) $obj->vat, (string) $obj->cf, (string) $obj->email, (string) $obj->phone, (string) $obj->town,
			(string) $obj->socname, (string) $obj->job, implode(', ', $dataissues),
			dol_print_date($db->jdate($obj->updated), 'dayhour'),
		), ';', '"', '');
	}
	fclose($out);
	exit;
}


/*
 * View
 */

$form = new Form($db);
$title = $langs->trans('DoliDeskContacts');

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolidesk page-contacts');

$nbtotal = 0;
$rows = array();
if ($sqlbase !== '') {
	$resql = $db->query("SELECT COUNT(*) as nb FROM (".$sqlbase.") as cnt");
	if ($resql && ($obj = $db->fetch_object($resql))) {
		$nbtotal = (int) $obj->nb;
	}
	if ($offset > $nbtotal) {
		$page = 0;
		$offset = 0;
	}
	$resql = $db->query($sqlbase.$db->order($sortable[$sortfield].', u.firstname', $sortorder).$db->plimit($limit, $offset));
	if (!$resql) {
		dol_print_error($db);
	}
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$rows[] = $obj;
	}
}
$roles = dolideskContactRoles($db, $langs, $rows, $hookroles);
$socids = array();
foreach ($rows as $obj) {
	if ($obj->kind == 'c') {
		$socids[] = (int) $obj->id;
	}
}
$links = dolideskContactLinks($db, $socids);

// Totals of companies and people (whole list, without filters)
$totals = array('c' => 0, 'p' => 0);
$sqlall = dolideskContactsSql($db, $user, array('status' => 'active'), $hookroles);
if ($sqlall !== '') {
	$resql = $db->query("SELECT u.kind, COUNT(*) as nb FROM (".$sqlall.") as u GROUP BY u.kind");
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$totals[$obj->kind] = (int) $obj->nb;
	}
}

$param = '';
if ($limit > 0 && $limit != $conf->liste_limit) {
	$param .= '&limit='.((int) $limit);
}
foreach (array('search_all' => 'search_all', 'type' => 'search_type', 'role' => 'search_role', 'sale' => 'search_sale', 'town' => 'search_town', 'issue' => 'search_issue', 'status' => 'search_status') as $key => $name) {
	if (!empty($filters[$key]) && !($key == 'status' && $filters[$key] == 'active')) {
		$param .= '&'.$name.'='.urlencode((string) $filters[$key]);
	}
}

// Buttons: add a contact (guided page: company from the VAT number, duplicates, roles, contact person; or a person)
$newbuttons = '';
if ($user->hasRight('societe', 'creer') || $user->hasRight('societe', 'contact', 'creer')) {
	$newbuttons .= dolGetButtonTitle($langs->trans('DoliDeskAddContact'), '', 'fa fa-plus-circle', dol_buildpath('/dolidesk/newcontact.php', 1));
}
if ($user->hasRight('societe', 'export') && $nbtotal > 0) {
	$newbuttons .= dolGetButtonTitle($langs->trans('DoliDeskExportCsv'), '', 'fa fa-file-csv', $_SERVER['PHP_SELF'].'?action=exportcsv&token='.newToken().'&sortfield='.urlencode($sortfield).'&sortorder='.urlencode($sortorder).$param);
}

print '<form method="POST" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="contextpage" value="'.dol_escape_htmltag($contextpage).'">';
print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';
print '<input type="hidden" name="page" value="'.((int) $page).'">';

print_barre_liste($title, $page, $_SERVER['PHP_SELF'], $param, $sortfield, $sortorder, '', count($rows), $nbtotal, 'contact', 0, $newbuttons, '', $limit, 0, 0, 1);

print '<div class="opacitymedium marginbottomonly">'.$langs->trans('DoliDeskContactsIntro', $totals['c'], $totals['p']).'</div>';

// Filters
$typeoptions = array('company' => $langs->trans('DoliDeskCompanies'), 'person' => $langs->trans('DoliDeskPeople'));
$roleoptions = array('customer' => $langs->trans('Customer'), 'prospect' => $langs->trans('Prospect'), 'supplier' => $langs->trans('Supplier'));
foreach ($hookroles as $code => $def) {
	$roleoptions['hook_'.$code] = $def['label'];
}
$cattypes = array(2 => 'CustomersProspectsCategoriesShort', 1 => 'SuppliersCategoriesShort', 4 => 'ContactCategoriesShort');
foreach (dolideskContactCategories($db) as $catid => $def) {
	$roleoptions['cat_'.$catid] = $def['label'].' ('.$langs->trans($cattypes[$def['type']]).')';
}
$issueoptions = array('any' => $langs->trans('DoliDeskToComplete'));
foreach ($issues as $code => $label) {
	$issueoptions[$code] = $langs->trans($label);
}

print '<div class="liste_titre liste_titre_bydiv centpercent">';
print '<div class="divsearchfield">'.img_picto('', 'search', 'class="pictofixedwidth"').'<input type="text" class="minwidth300" name="search_all" value="'.dol_escape_htmltag($filters['search_all']).'" placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskSearchPlaceholder')).'" autofocus></div>';
print '<div class="divsearchfield">'.$form->selectarray('search_type', $typeoptions, $filters['type'], $langs->trans('DoliDeskAllTypes'), 0, 0, '', 0, 0, 0, '', 'minwidth150').'</div>';
print '<div class="divsearchfield">'.$form->selectarray('search_role', $roleoptions, $filters['role'], $langs->trans('DoliDeskAllRoles'), 0, 0, '', 0, 0, 0, '', 'minwidth200').'</div>';
if ($user->hasRight('societe', 'client', 'voir')) {
	print '<div class="divsearchfield">'.$form->select_dolusers($filters['sale'], 'search_sale', $langs->trans('DoliDeskAllSales'), null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth150').'</div>';
}
print '<div class="divsearchfield"><input type="text" class="maxwidth150" name="search_town" value="'.dol_escape_htmltag($filters['town']).'" placeholder="'.dol_escape_htmltag($langs->trans('Town')).'"></div>';
print '<div class="divsearchfield">'.$form->selectarray('search_issue', $issueoptions, $filters['issue'], $langs->trans('DoliDeskAllData'), 0, 0, '', 0, 0, 0, '', 'minwidth150').'</div>';
print '<div class="divsearchfield"><label><input type="checkbox" name="search_status" value="all"'.($filters['status'] == 'all' ? ' checked' : '').'> '.$langs->trans('DoliDeskIncludeClosed').'</label></div>';
print '<div class="divsearchfield">'.$form->showFilterButtons().'</div>';
print '</div>';

print '<div class="div-table-responsive">';
print '<table class="tagtable nobottomiftotal liste">';
print '<tr class="liste_titre">';
print_liste_field_titre('Name', $_SERVER['PHP_SELF'], 'name', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DoliDeskRoles', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DoliDeskVatOrCf', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DoliDeskReferentOrCompany', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DoliDeskReach', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Town', $_SERVER['PHP_SELF'], 'town', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('SalesRepresentatives', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DoliDeskData', $_SERVER['PHP_SELF'], '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('DateModificationShort', $_SERVER['PHP_SELF'], 'updated', '', $param, '', $sortfield, $sortorder, 'center ');
print '</tr>';

$company = new Societe($db);
$contact = new Contact($db);
foreach ($rows as $obj) {
	$key = $obj->kind.$obj->id;
	print '<tr class="oddeven'.(empty($obj->active) ? ' opacitymedium' : '').'">';
	// Name: link to the simple card (or to the card of Dolibarr when the simple card is off)
	print '<td class="tdoverflowmax250">';
	if ($obj->kind == 'c') {
		$company->id = (int) $obj->id;
		$company->name = (string) $obj->name;
		$company->name_alias = (string) $obj->alias;
		$company->client = (int) $obj->client;
		$company->fournisseur = (int) $obj->fournisseur;
		$company->status = (int) $obj->active;
		print (dolideskSimpleCardOn() ? dolideskCardLink('c', (int) $obj->id, (string) $obj->name) : $company->getNomUrl(1));
		print ' <span class="badge badge-secondary">'.$langs->trans('DoliDeskCompany').'</span>';
	} else {
		$contact->id = (int) $obj->id;
		$contact->lastname = (string) $obj->name;
		$contact->firstname = (string) $obj->firstname;
		$contact->statut = (int) $obj->active;
		print (dolideskSimpleCardOn() ? dolideskCardLink('p', (int) $obj->id, trim($obj->firstname.' '.$obj->name)) : $contact->getNomUrl(1));
		print ' <span class="badge badge-info">'.$langs->trans('DoliDeskPerson').'</span>';
	}
	print '</td>';
	// Roles
	print '<td class="tdoverflowmax200">';
	foreach ($roles[$key] ?? array() as $label) {
		print '<span class="badge badge-status4 marginrightonly">'.dol_escape_htmltag($label).'</span>';
	}
	print '</td>';
	// VAT number or tax code
	print '<td class="nowraponall">'.dol_escape_htmltag($obj->vat !== '' && $obj->vat !== null ? $obj->vat : (string) $obj->cf).'</td>';
	// People of the company, or company and job of the person
	print '<td class="tdoverflowmax250">';
	if ($obj->kind == 'c') {
		$people = $links['people'][(int) $obj->id] ?? array();
		$names = array();
		foreach ($people as $person) {
			$names[] = '<a href="'.dol_escape_htmltag(dolideskCardUrl('p', (int) $person['id'])).'">'.dol_escape_htmltag($person['name']).'</a>'.($person['job'] !== '' ? ' <span class="opacitymedium">('.dol_escape_htmltag($person['job']).')</span>' : '');
		}
		print implode(', ', $names);
	} elseif ((int) $obj->socid > 0) {
		print '<a href="'.dol_escape_htmltag(dolideskCardUrl('c', (int) $obj->socid)).'">'.dol_escape_htmltag((string) $obj->socname).'</a>';
		if ((string) $obj->job !== '') {
			print ' <span class="opacitymedium">('.dol_escape_htmltag($obj->job).')</span>';
		}
	}
	print '</td>';
	// Email and phone
	print '<td class="tdoverflowmax200">';
	if ((string) $obj->email !== '') {
		print dol_print_email($obj->email, 0, 0, 1, 0, 1, 1).' ';
	}
	if ((string) $obj->phone !== '') {
		print dol_print_phone($obj->phone, '', 0, 0, 'AC_TEL', ' ', 'phone');
	}
	print '</td>';
	print '<td class="tdoverflowmax150">'.dol_escape_htmltag((string) $obj->town).'</td>';
	print '<td class="tdoverflowmax150">'.dol_escape_htmltag(implode(', ', $links['sales'][(int) $obj->id] ?? array())).'</td>';
	// Data to complete
	print '<td>';
	$dataissues = 0;
	foreach ($issues as $code => $label) {
		if (!empty($obj->{'iss_'.$code})) {
			print '<span class="badge badge-'.($code == 'duplicate' ? 'danger' : 'warning').' marginrightonly">'.$langs->trans($label).'</span>';
			$dataissues++;
		}
	}
	if (!$dataissues) {
		print '<span class="opacitymedium">'.$langs->trans('DoliDeskDataComplete').'</span>';
	}
	print '</td>';
	print '<td class="center nowraponall">'.dol_print_date($db->jdate($obj->updated), 'day').'</td>';
	print '</tr>';
}
if (empty($rows)) {
	print '<tr class="oddeven"><td colspan="9"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</table>';
print '</div>';
print '</form>';

print '<div class="opacitymedium margintoponly">'.$langs->trans('DoliDeskContactsNote').'</div>';

llxFooter();
$db->close();
