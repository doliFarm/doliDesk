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
require_once '../lib/dolidesk_i18n.lib.php';
require_once '../lib/dolidesk_palette.lib.php';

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
$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$i18ngroups = array(
	'DOLIDESK_SIMPLE_NAMES' => array('DoliDeskSimpleNames', 'DoliDeskSimpleNamesHelp'),
	'DOLIDESK_FIX_TRANSLATIONS' => array('DoliDeskFixTranslations', 'DoliDeskFixTranslationsHelp'),
);


/*
 * Actions
 */

// Option on: the texts are written in the translation overrides; off: the texts of doliDesk not changed by the administrator are deleted
if (in_array($action, array('i18non', 'i18noff'), true)) {
	$group = GETPOST('group', 'aZ09');
	if (isset($i18ngroups[$group])) {
		$db->begin();
		$on = ($action == 'i18non');
		$res = dolibarr_set_const($db, $group, ($on ? '1' : '0'), 'chaine', 0, '', $conf->entity);
		$nb = ($res > 0 ? ($on ? dolideskI18nApply($db, $group) : dolideskI18nRemove($db, $group)) : -1);
		if ($nb >= 0) {
			$db->commit();
			setEventMessages($langs->trans($on ? 'DoliDeskLabelsAdded' : 'DoliDeskLabelsRemoved', $nb), null, 'mesgs');
		} else {
			$db->rollback();
			setEventMessages($db->lasterror(), null, 'errors');
		}
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
// Palette of the colours of the pages of doliDesk and of the suite, and colour of the top bar of Dolibarr
if ($action == 'setpalette') {
	if (dolideskPaletteSave($db, GETPOST('palette', 'aZ09'), GETPOSTINT('palette_topbar') > 0) > 0) {
		setEventMessages($langs->trans('DoliDeskPaletteSaved'), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('Error').' '.$db->lasterror(), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
// Days before the expiry of a lot to show it as expiring on the page "Stock and lots"
if ($action == 'setexpirydays') {
	$days = max(1, min(365, GETPOSTINT('DOLIDESK_LOT_EXPIRY_DAYS')));
	if (dolibarr_set_const($db, 'DOLIDESK_LOT_EXPIRY_DAYS', (string) $days, 'chaine', 0, '', $conf->entity) > 0) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	} else {
		setEventMessages($db->lasterror(), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
// Simple menu and simple card of the contacts: only settings, the menu and the cards of Dolibarr are not changed
$simpleoptions = array('hidemenu' => 'DOLIDESK_HIDE_CORE_CONTACT_MENU', 'hidestockmenu' => 'DOLIDESK_HIDE_CORE_STOCK_MENU', 'card' => 'DOLIDESK_SIMPLE_CARD', 'reason' => 'DOLIDESK_STOCK_REASON', 'product' => 'DOLIDESK_SIMPLE_PRODUCT');
$option = GETPOST('option', 'aZ09');
if (in_array($action, array('simpleon', 'simpleoff'), true) && isset($simpleoptions[$option])) {
	if (dolibarr_set_const($db, $simpleoptions[$option], ($action == 'simpleon' ? '1' : '0'), 'chaine', 0, '', $conf->entity) > 0) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	} else {
		setEventMessages($db->lasterror(), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}


/*
 * View
 */

$help_url = '';
$title = "DoliDeskSetup";

llxHeader('', $langs->trans($title), $help_url, '', 0, 0, '', array('/dolidesk/css/dolidesk.css'), '', 'mod-dolidesk page-admin_setup');

// Subheader
$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans("BackToModuleList"), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans("BackToModuleList").'</span></a>';

print load_fiche_titre($langs->trans($title), $linkback, 'title_setup');

// Configuration header
$head = dolideskAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans($title), -1, 'fa-address-book');

print '<span class="opacitymedium">'.$langs->trans("DoliDeskSetupPage").'</span><br><br>';

// Colours: three palettes, with a preview of the button, the chip and the header of a table
$palettecode = dolideskPaletteCode();
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="setpalette">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("DoliDeskPalette").'</td></tr>';
print '<tr class="oddeven"><td>';
print '<span class="opacitymedium small">'.$langs->trans("DoliDeskPaletteHelp").'</span>';
print '<div class="dolidesk-palettes">';
foreach (dolideskPalettes() as $code => $p) {
	print '<label class="dolidesk-palette'.($code == $palettecode ? ' selected' : '').'">';
	print '<span class="dolidesk-palette-name"><input type="radio" name="palette" value="'.$code.'"'.($code == $palettecode ? ' checked' : '').'>'.$langs->trans($p['label']).'</span>';
	print '<span class="dolidesk-palette-top" style="background: '.$p['top'].';"></span>';
	print '<span class="dolidesk-palette-head" style="background: '.$p['head'].'; color: '.$p['headtext'].';">'.$langs->trans("DoliDeskPaletteHeader").'</span>';
	print '<span class="dolidesk-palette-row"><span class="dolidesk-palette-button" style="background: '.$p['main'].';">+ '.$langs->trans("New").'</span>';
	print '<span class="dolidesk-palette-chip" style="background: '.$p['main'].';">'.$langs->trans("All").'</span>';
	print '<span class="dolidesk-palette-chip" style="border-color: '.$p['main'].'; color: '.$p['main'].'; background: #ffffff;">'.$langs->trans("Draft").'</span></span>';
	print '</label>';
}
print '</div>';
print '<label class="dolidesk-palette-topbar"><input type="checkbox" name="palette_topbar" value="1"'.(getDolGlobalInt('DOLIDESK_PALETTE_TOPBAR') ? ' checked' : '').'> '.$langs->trans("DoliDeskPaletteTopbar").'</label>';
print '<br><span class="opacitymedium small">'.$langs->trans("DoliDeskPaletteTopbarHelp").'</span>';
print '<div class="margintoponly"><input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans("Save")).'"></div>';
print '</td></tr>';
print '</table>';
print '</div>';
print '</form>';
print '<script>
$(function () {
	$(".dolidesk-palette input[type=radio]").on("change", function () {
		$(".dolidesk-palette").removeClass("selected");
		$(this).closest(".dolidesk-palette").addClass("selected");
	});
});
</script>';
print '<br>';

// Names of the areas and translations
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans("DoliDeskLabels").'</td>';
print '<td class="center">'.$langs->trans("DoliDeskLabelsInUse").'</td>';
print '<td class="center">'.$langs->trans("Status").'</td>';
print '</tr>';
foreach ($i18ngroups as $group => $def) {
	$on = (getDolGlobalString($group, '1') === '1');
	print '<tr class="oddeven">';
	print '<td>'.$langs->trans($def[0]).'<br><span class="opacitymedium small">'.$langs->trans($def[1]).'</span></td>';
	print '<td class="center">'.dolideskI18nCount($db, $group).'</td>';
	print '<td class="center"><a class="reposition" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action='.($on ? 'i18noff' : 'i18non').'&group='.$group.'&token='.newToken()).'">';
	print ($on ? img_picto($langs->trans("Enabled"), 'switch_on') : img_picto($langs->trans("Disabled"), 'switch_off'));
	print '</a></td>';
	print '</tr>';
}
foreach (array('hidemenu' => array('DOLIDESK_HIDE_CORE_CONTACT_MENU', 'DoliDeskHideCoreContactMenu'), 'hidestockmenu' => array('DOLIDESK_HIDE_CORE_STOCK_MENU', 'DoliDeskHideCoreStockMenu'), 'card' => array('DOLIDESK_SIMPLE_CARD', 'DoliDeskSimpleCard'), 'reason' => array('DOLIDESK_STOCK_REASON', 'DoliDeskStockReasonOption'), 'product' => array('DOLIDESK_SIMPLE_PRODUCT', 'DoliDeskSimpleProduct')) as $option => $def) {
	$on = (getDolGlobalString($def[0], '1') === '1');
	print '<tr class="oddeven">';
	print '<td>'.$langs->trans($def[1]).'<br><span class="opacitymedium small">'.$langs->trans($def[1].'Help').'</span></td>';
	print '<td class="center"></td>';
	print '<td class="center"><a class="reposition" href="'.dol_escape_htmltag($_SERVER['PHP_SELF'].'?action='.($on ? 'simpleoff' : 'simpleon').'&option='.$option.'&token='.newToken()).'">';
	print ($on ? img_picto($langs->trans("Enabled"), 'switch_on') : img_picto($langs->trans("Disabled"), 'switch_off'));
	print '</a></td>';
	print '</tr>';
}
print '</table>';
print '</div>';
print '<span class="opacitymedium">'.$langs->trans("DoliDeskLabelsNote", '<a href="'.DOL_URL_ROOT.'/admin/translation.php?mode=overwrite">'.$langs->trans("Translation").'</a>').'</span><br><br>';

// Stock and lots
if (isModEnabled('stock')) {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="setexpirydays">';
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans("DoliDeskStockTitle").'</td><td class="right"></td></tr>';
	print '<tr class="oddeven"><td><label for="DOLIDESK_LOT_EXPIRY_DAYS">'.$langs->trans("DoliDeskLotExpiryDaysOption").'</label></td>';
	print '<td class="right nowraponall"><input type="number" min="1" max="365" class="maxwidth75" name="DOLIDESK_LOT_EXPIRY_DAYS" id="DOLIDESK_LOT_EXPIRY_DAYS" value="'.getDolGlobalInt('DOLIDESK_LOT_EXPIRY_DAYS', 30).'"> ';
	print '<input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans("Save")).'"></td></tr>';
	print '</table>';
	print '</div>';
	print '</form><br>';
}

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
