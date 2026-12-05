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

// Pages of doliDesk: only with the module on
if (!isModEnabled('dolidesk')) {
	accessforbidden('Module not enabled');
}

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
// Empty values of the selects of Dolibarr
if ($filters['sale'] < 0) {
	$filters['sale'] = 0;
}
if ($filters['issue'] === '-1') {
	$filters['issue'] = '';
}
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
			implode(', ', array_keys($roles[$obj->kind.$obj->id] ?? array())),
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

llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-contacts dolidesk-look');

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
	// Order of the whole list (all the pages), for the arrows previous/next of the simple card
	$_SESSION['dolidesk_contacts_query'] = http_build_query(array_filter(array('search_all' => $filters['search_all'], 'search_type' => $filters['type'], 'search_role' => $filters['role'], 'search_sale' => ($filters['sale'] > 0 ? $filters['sale'] : ''), 'search_town' => $filters['town'], 'search_issue' => $filters['issue'], 'search_status' => ($filters['status'] == 'all' ? 'all' : ''), 'sortfield' => $sortfield, 'sortorder' => $sortorder, 'page' => ($page > 0 ? $page : '')), 'strlen'));
	$_SESSION['dolidesk_contacts_nav'] = dolideskContactKeys($db, $sqlbase.$db->order($sortable[$sortfield].', u.firstname', $sortorder));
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

// Header: title, totals, main button "Add contact" (guided page) and export of the filtered list
print '<div class="dd-header"><div>';
print '<h1>'.dol_escape_htmltag($title).'</h1>';
print '<p>'.$langs->trans('DoliDeskContactsIntro', $totals['c'], $totals['p']).'</p>';
print '</div><div class="dd-actions">';
if ($user->hasRight('societe', 'export') && $nbtotal > 0) {
	print '<a class="dd-link-secondary" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action=exportcsv&token='.newToken().'&sortfield='.urlencode($sortfield).'&sortorder='.urlencode($sortorder).$param).'">'.img_picto('', 'fa-file-csv', 'class="pictofixedwidth"').$langs->trans('DoliDeskExportCsv').'</a>';
}
if ($user->hasRight('societe', 'creer') || $user->hasRight('societe', 'contact', 'creer')) {
	print '<a class="dd-button" href="'.dol_buildpath('/dolidesk/newcontact.php', 1).'">+ '.$langs->trans('DoliDeskAddContact').'</a>';
}
print '</div></div>';

// Filters: search, then type and role as chips; sales representative, town, data and closed ones under "+ ..."
$roleoptions = array('customer' => array($langs->trans('Customer'), 'blue'), 'prospect' => array($langs->trans('Prospect'), 'blue'), 'supplier' => array($langs->trans('Supplier'), 'orange'));
foreach ($hookroles as $code => $def) {
	$roleoptions['hook_'.$code] = array($def['label'], 'green');
}
// Categories (the root of the tree "Roles" is not a role): one chip per name, also when the name is in the trees of
// customers, suppliers and contacts (customer and supplier are already filters); the filter takes all of them
$categories = dolideskContactCategories($db);
unset($categories[getDolGlobalInt('DOLIDESK_ROLES_CATEGORY')]);
$rolegroups = array();
foreach ($categories as $catid => $def) {
	$key = dol_strtolower(trim($def['label']));
	if (!isset($rolegroups[$key])) {
		$rolegroups[$key] = array('label' => $def['label'], 'ids' => array());
	}
	$rolegroups[$key]['ids'][] = (int) $catid;
}
foreach ($rolegroups as $group) {
	$code = 'cat_'.$group['ids'][0];
	// A link with the id of another tag of the same name (e.g. from the menu) turns on the same chip
	if (preg_match('/^cat_(\d+)$/', $filters['role'], $reg) && in_array((int) $reg[1], $group['ids'], true)) {
		$code = $filters['role'];
	}
	$roleoptions[$code] = array($group['label'], '');
}
$issueoptions = array('any' => $langs->trans('DoliDeskToComplete'));
foreach ($issues as $code => $label) {
	$issueoptions[$code] = $langs->trans($label);
}
$moreopen = ($filters['sale'] || $filters['town'] !== '' || $filters['issue'] !== '' || $filters['status'] == 'all');

print '<form method="GET" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="sortfield" value="'.dol_escape_htmltag($sortfield).'">';
print '<input type="hidden" name="sortorder" value="'.dol_escape_htmltag($sortorder).'">';
print '<input type="hidden" name="search_type" id="search_type" value="'.dol_escape_htmltag($filters['type']).'">';
print '<input type="hidden" name="search_role" id="search_role" value="'.dol_escape_htmltag($filters['role']).'">';
if ($limit != $conf->liste_limit) {
	print '<input type="hidden" name="limit" value="'.((int) $limit).'">';
}
print '<div class="dd-card dd-filters">';
print '<label class="dd-search">'.$langs->trans('DoliDeskSearchLabel');
print '<input type="search" name="search_all" id="dd-search-all" data-results="dd-results" value="'.dol_escape_htmltag($filters['search_all']).'" placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskSearchExample')).'" autofocus></label>';
print '<div class="dd-chips">';
print '<span class="dd-chips-label">'.$langs->trans('Type').'</span>';
foreach (array('' => $langs->trans('All'), 'company' => $langs->trans('DoliDeskCompanies'), 'person' => $langs->trans('DoliDeskPeople')) as $code => $label) {
	print '<button type="button" class="dd-chip'.($filters['type'] === $code ? ' dd-on' : '').'" data-field="search_type" data-value="'.$code.'">'.dol_escape_htmltag($label).'</button>';
}
print '<span class="dd-gap"></span>';
print '<span class="dd-chips-label">'.$langs->trans('DoliDeskRole').'</span>';
foreach ($roleoptions as $code => $def) {
	print '<button type="button" class="dd-chip'.($filters['role'] === (string) $code ? ' dd-on' : '').'" data-field="search_role" data-value="'.dol_escape_htmltag((string) $code).'">'.dol_escape_htmltag($def[0]).'</button>';
}
print '<button type="button" class="dd-chip dd-more" data-target="dd-more-filters">+ '.$langs->trans('DoliDeskMoreFilters').'</button>';
print '</div>';
print '<div id="dd-more-filters" class="dd-more-filters'.($moreopen ? '' : ' dd-hidden').'">';
if ($user->hasRight('societe', 'client', 'voir')) {
	print '<span>'.$langs->trans('DoliDeskTechnician').' '.$form->select_dolusers($filters['sale'] > 0 ? $filters['sale'] : -1, 'search_sale', $langs->trans('DoliDeskAllSales'), null, 0, '', '', '0', 0, 0, '', 0, '', 'minwidth150').'</span>';
}
print '<span>'.$langs->trans('Town').' <input type="text" class="maxwidth150" name="search_town" value="'.dol_escape_htmltag($filters['town']).'"></span>';
print '<span>'.$langs->trans('DoliDeskData').' '.$form->selectarray('search_issue', $issueoptions, $filters['issue'], $langs->trans('DoliDeskAllData'), 0, 0, '', 0, 0, 0, '', 'minwidth150').'</span>';
print '<label><input type="checkbox" name="search_status" value="all"'.($filters['status'] == 'all' ? ' checked' : '').'> '.$langs->trans('DoliDeskIncludeClosed').'</label>';
print '<button type="submit" class="dd-chip dd-on" name="button_search" value="1">'.$langs->trans('Search').'</button>';
print '<a href="'.$_SERVER['PHP_SELF'].'?button_removefilter=1">'.$langs->trans('RemoveFilter').'</a>';
print '</div>';
print '</div>';
print '</form>';

// Table
$sorturl = function ($field, $label) use ($param, $sortfield, $sortorder) {
	$order = ($sortfield == $field && strtoupper($sortorder) == 'ASC' ? 'DESC' : 'ASC');
	$arrow = ($sortfield == $field ? (strtoupper($sortorder) == 'ASC' ? ' &#9650;' : ' &#9660;') : '');
	return '<a href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?sortfield='.$field.'&sortorder='.$order.$param).'">'.$label.$arrow.'</a>';
};
// Results: refreshed while typing in the search (js/dolidesk.js), without reloading the page
print '<div id="dd-results">';
print '<div class="dd-card dd-table-wrap">';
print '<table class="dd-table">';
print '<colgroup><col style="width: 21%"><col style="width: 16%"><col style="width: 13%"><col style="width: 19%"><col style="width: 10%"><col style="width: 10%"><col style="width: 11%"></colgroup>';
print '<thead><tr>';
print '<th>'.$sorturl('name', $langs->trans('Name')).'</th>';
print '<th>'.$langs->trans('DoliDeskRoles').'</th>';
print '<th>'.$langs->trans('DoliDeskVatOrCf').'</th>';
print '<th>'.$langs->trans('DoliDeskReferentOrCompany').'</th>';
print '<th>'.$sorturl('town', $langs->trans('Town')).'</th>';
print '<th>'.$langs->trans('DoliDeskTechnician').'</th>';
print '<th>'.$langs->trans('DoliDeskData').'</th>';
print '</tr></thead><tbody>';

foreach ($rows as $obj) {
	$key = $obj->kind.$obj->id;
	print '<tr'.(empty($obj->active) ? ' class="dd-inactive"' : '').'>';
	// Name: link to the simple card (or to the card of Dolibarr when the simple card is off), kind below
	$name = ($obj->kind == 'c' ? (string) $obj->name : trim($obj->firstname.' '.$obj->name));
	$url = (dolideskSimpleCardOn() ? dolideskCardUrl($obj->kind, (int) $obj->id) : ($obj->kind == 'c' ? DOL_URL_ROOT.'/societe/card.php?socid='.((int) $obj->id) : DOL_URL_ROOT.'/contact/card.php?id='.((int) $obj->id)));
	print '<td><a class="dd-name" href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag($name).'</a>';
	if ($obj->kind == 'c' && (string) $obj->alias !== '') {
		print ' <span class="dd-sub">('.dol_escape_htmltag($obj->alias).')</span>';
	}
	print '<br><span class="dd-sub">'.$langs->trans($obj->kind == 'c' ? 'DoliDeskCompany' : 'DoliDeskPerson').(empty($obj->active) ? ' &middot; '.$langs->trans('DoliDeskClosed') : '').'</span></td>';
	// Roles
	print '<td>';
	foreach ($roles[$key] ?? array() as $label => $tone) {
		print '<span class="dd-role'.($tone !== '' ? ' dd-'.$tone : '').'">'.dol_escape_htmltag($label).'</span>';
	}
	print '</td>';
	// VAT number or tax code
	print '<td class="dd-num">'.dol_escape_htmltag($obj->vat !== '' && $obj->vat !== null ? $obj->vat : (string) $obj->cf).'</td>';
	// People of the company, or company and job of the person
	print '<td>';
	if ($obj->kind == 'c') {
		$names = array();
		foreach ($links['people'][(int) $obj->id] ?? array() as $person) {
			$names[] = '<a href="'.dol_escape_htmltag(dolideskCardUrl('p', (int) $person['id'])).'">'.dol_escape_htmltag($person['name']).'</a>'.($person['job'] !== '' ? ' <span class="dd-sub">('.dol_escape_htmltag($person['job']).')</span>' : '');
		}
		print ($names ? implode(', ', $names) : '<span class="dd-sub">&mdash;</span>');
	} elseif ((int) $obj->socid > 0) {
		print '<a href="'.dol_escape_htmltag(dolideskCardUrl('c', (int) $obj->socid)).'">'.dol_escape_htmltag((string) $obj->socname).'</a>';
		if ((string) $obj->job !== '') {
			print ' <span class="dd-sub">('.dol_escape_htmltag($obj->job).')</span>';
		}
	} else {
		print '<span class="dd-sub">&mdash;</span>';
	}
	print '</td>';
	print '<td>'.dol_escape_htmltag((string) $obj->town).'</td>';
	$sales = $links['sales'][(int) $obj->id] ?? array();
	print '<td>'.($obj->kind == 'c' && $sales ? dol_escape_htmltag(implode(', ', $sales)) : '<span class="dd-sub">&mdash;</span>').'</td>';
	// Data to complete
	$dataissues = array();
	foreach ($issues as $code => $label) {
		if (!empty($obj->{'iss_'.$code})) {
			$dataissues[] = $langs->trans($label);
		}
	}
	print '<td>'.($dataissues ? '<span class="dd-warn">'.dol_escape_htmltag(implode(', ', $dataissues)).'</span>' : '<span class="dd-ok">'.$langs->trans('DoliDeskDataComplete').'</span>').'</td>';
	print '</tr>';
}
if (empty($rows)) {
	print '<tr><td colspan="7"><span class="dd-sub">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</tbody></table>';
print '</div>';

// Pages
if ($nbtotal > $limit) {
	print '<div class="dd-pager">';
	print_barre_liste('', $page, $_SERVER['PHP_SELF'], '&sortfield='.urlencode($sortfield).'&sortorder='.urlencode($sortorder).$param, $sortfield, $sortorder, '', count($rows), $nbtotal, '', 0, '', '', $limit, 1, 0, 1);
	print '</div>';
}
print '</div>';

llxFooter();
$db->close();
