<?php
/* Copyright (C) 2004-2017	Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2024		Frédéric France				<frederic.france@free.fr>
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
 * \file    htdocs/custom/dolidesk/admin/setup.php
 * \ingroup dolidesk
 * \brief   Setup page of module DoliDesk: standard modules used by the simple pages and modules of the doliFarm suite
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
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once '../lib/dolidesk.lib.php';

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Translations
$langs->loadLangs(array("admin", "dolidesk@dolidesk"));

// Access control
if (!$user->admin) {
	accessforbidden();
}

// Parameters
$backtopage = GETPOST('backtopage', 'alpha');


/*
 * Actions
 */

// None yet: the options arrive with the next phases


/*
 * View
 */

$help_url = '';
$title = "DoliDeskSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', '', '', 'mod-dolidesk page-admin_setup');

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = dolideskAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, 'fa-address-book');

print '<span class="opacitymedium">'.$langs->trans("DoliDeskSetupPage").'</span><br><br>';

// Standard modules used by the simple pages
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("DoliDeskStandardModules").'</td>';
print '<td>'.$langs->trans("DoliDeskUsedFor").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '</tr>';
$standardmodules = array(
	'societe' => array('Module1Name', 'DoliDeskUsedForContacts'),
	'categorie' => array('Module1780Name', 'DoliDeskUsedForRoles'),
	'product' => array('Module50Name', 'DoliDeskUsedForProducts'),
	'stock' => array('Module52Name', 'DoliDeskUsedForStock'),
	'productbatch' => array('Module39000Name', 'DoliDeskUsedForLots'),
	'expedition' => array('Module80Name', 'DoliDeskUsedForShipments'),
);
foreach ($standardmodules as $code => $def) {
	print '<tr class="oddeven">';
	print '<td>'.$langs->trans($def[0]).'</td>';
	print '<td>'.$langs->trans($def[1]).'</td>';
	print '<td class="center">'.(isModEnabled($code) ? img_picto($langs->trans("Enabled"), 'switch_on') : img_picto($langs->trans("Disabled"), 'switch_off')).'</td>';
	print '</tr>';
}
print '</table>';
print '</div>';

print '<br>';

// Modules of the doliFarm suite: optional, they add their sections to the pages of doliDesk
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("DoliDeskSuiteModules").'</td>';
print '<td>'.$langs->trans("DoliDeskUsedFor").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '</tr>';
$suiteusage = array(
	'dolifarm' => 'DoliDeskUsedForDoliFarm',
	'dolitrace' => 'DoliDeskUsedForDoliTrace',
	'dolifield' => 'DoliDeskUsedForDoliField',
);
foreach (dolideskSuiteModules() as $code => $def) {
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($def['label']).'</td>';
	print '<td>'.$langs->trans($suiteusage[$code]).'</td>';
	print '<td class="center">'.($def['enabled'] ? img_picto($langs->trans("Enabled"), 'switch_on') : '<span class="opacitymedium">'.$langs->trans("DoliDeskNotInstalledOrDisabled").'</span>').'</td>';
	print '</tr>';
}
print '</table>';
print '</div>';

print '<br><span class="opacitymedium">'.$langs->trans("DoliDeskSuiteOptional").'</span>';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
