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
 * \file    htdocs/custom/dolidesk/shipping.php
 * \ingroup dolidesk
 * \brief   Customer orders to ship: validated orders with products still to ship; "Prepare shipment" opens the page of
 *          Dolibarr that creates the shipment from the order (lines, quantities and lots already filled)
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
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/dolidesk/lib/dolidesk_stock.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

// Pages of doliDesk: only with the module on
if (!isModEnabled('dolidesk')) {
	accessforbidden('Module not enabled');
}

$langs->loadLangs(array('orders', 'sendings', 'companies', 'dolidesk@dolidesk'));

if (!isModEnabled('order') || !isModEnabled('shipping') || !$user->hasRight('commande', 'lire') || !$user->hasRight('expedition', 'lire')) {
	accessforbidden();
}
$cancreate = $user->hasRight('expedition', 'creer');
$search = GETPOST('search_all', 'alphanohtml');
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
	$search = '';
}

$rows = dolideskOrdersToShip($db, $user, $search);


/*
 * View
 */

$form = new Form($db);
$title = $langs->trans('DoliDeskOrdersToShip');
llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-shipping dolidesk-look');

// Header and search as in the list of contacts; "Back to list" on the right goes back to Stock and lots
print '<div class="dd-topbar"><a class="dd-back" href="'.dol_buildpath('/dolidesk/stock.php', 1).'">'.$langs->trans('BackToList').'</a></div>';
print '<div class="dd-header"><div>';
print '<h1>'.dol_escape_htmltag($title).'</h1>';
print '<p>'.$langs->trans('DoliDeskOrdersToShipIntro').'</p>';
print '</div><div class="dd-actions">';
print '<a class="dd-link-secondary" href="'.DOL_URL_ROOT.'/expedition/list.php">'.img_picto('', 'fa-truck', 'class="pictofixedwidth"').$langs->trans('Shipments').'</a>';
print '</div></div>';

print '<form method="GET" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<div class="dd-card dd-filters">';
print '<label class="dd-search">'.$langs->trans('DoliDeskSearchOrder');
print '<input type="search" name="search_all" id="dd-search-all" data-results="dd-results" value="'.dol_escape_htmltag($search).'" autofocus></label>';
print '</div>';
print '</form>';

print '<div id="dd-results">';
print '<div class="dd-card dd-table-wrap">';
print '<table class="dd-table dd-compact">';
print '<colgroup><col style="width: 16%"><col style="width: 24%"><col style="width: 12%"><col style="width: 11%"><col style="width: 11%"><col style="width: 11%"><col style="width: 15%"></colgroup>';
print '<thead><tr><th>'.$langs->trans('Order').'</th><th>'.$langs->trans('Customer').'</th><th class="center">'.$langs->trans('DeliveryDate').'</th>';
print '<th class="right">'.$langs->trans('QtyOrdered').'</th><th class="right">'.$langs->trans('QtyShipped').'</th><th class="right">'.$langs->trans('DoliDeskQtyToShip').'</th><th></th></tr></thead><tbody>';
$order = new Commande($db);
$soc = new Societe($db);
$now = dol_now();
foreach ($rows as $row) {
	$order->id = (int) $row->id;
	$order->ref = (string) $row->ref;
	$order->ref_client = (string) $row->ref_client;
	$order->statut = (int) $row->fk_statut;
	$order->status = (int) $row->fk_statut;
	$soc->id = (int) $row->fk_soc;
	$soc->name = (string) $row->socname;
	$delivery = $db->jdate($row->delivery_date);
	print '<tr>';
	print '<td class="nowraponall">'.$order->getNomUrl(1).((string) $row->ref_client !== '' ? '<br><span class="opacitymedium small">'.dol_escape_htmltag($row->ref_client).'</span>' : '').'</td>';
	print '<td>'.$soc->getNomUrl(1).'</td>';
	print '<td class="center nowraponall">'.($delivery ? '<span class="'.($delivery < $now ? 'error' : '').'">'.dol_print_date($delivery, 'day').'</span>' : '<span class="opacitymedium">&mdash;</span>').'</td>';
	print '<td class="right">'.price((float) $row->ordered, 0, $langs, 0, -1, -1).'</td>';
	print '<td class="right">'.price((float) $row->shipped, 0, $langs, 0, -1, -1).'</td>';
	print '<td class="right"><strong>'.price((float) $row->ordered - (float) $row->shipped, 0, $langs, 0, -1, -1).'</strong></td>';
	print '<td class="right nowraponall">';
	if ($cancreate) {
		print '<a class="dd-button dd-button-light dd-button-small" href="'.DOL_URL_ROOT.'/expedition/shipment.php?id='.((int) $row->id).'">'.$langs->trans('DoliDeskPrepareShipment').'</a>';
	}
	print '</td>';
	print '</tr>';
}
if (empty($rows)) {
	print '<tr><td colspan="7"><span class="dd-sub">'.$langs->trans('DoliDeskNothingToShip').'</span></td></tr>';
}
print '</tbody></table>';
print '</div>';
print '</div>';

llxFooter();
$db->close();
