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
 * \file    htdocs/custom/dolidesk/movements.php
 * \ingroup dolidesk
 * \brief   Movements of stock with the look of the list of contacts: entries and exits, the most recent first, search
 *          while typing, kind and period as chips (read only: movements are made by the pages and classes of Dolibarr)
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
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

$langs->loadLangs(array('stocks', 'products', 'productbatch', 'dolidesk@dolidesk'));

if (!isModEnabled('stock') || !$user->hasRight('stock', 'mouvement', 'lire')) {
	accessforbidden();
}

$filters = array(
	'search' => trim(GETPOST('search_all', 'alphanohtml')),
	'kind' => GETPOST('search_kind', 'aZ09'),			// in, out
	'period' => GETPOSTINT('search_period'),			// days, 0 = all
	'warehouse' => max(0, GETPOSTINT('search_warehouse')),
);
if (!in_array($filters['kind'], array('in', 'out'), true)) {
	$filters['kind'] = '';
}
if (!in_array($filters['period'], array(7, 30, 90, 365), true)) {
	$filters['period'] = 0;
}
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
	$filters = array('search' => '', 'kind' => '', 'period' => 0, 'warehouse' => 0);
}
$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$page = max(0, GETPOSTINT('page'));
if (GETPOST('button_search', 'alpha')) {
	$page = 0;
}
$offset = $limit * $page;

// Movements of the warehouses of the entity, the most recent first (read only: they change only with the pages of Dolibarr)
$prefix = $db->prefix();
$sqlfrom = " FROM ".$prefix."stock_mouvement as sm";
$sqlfrom .= " INNER JOIN ".$prefix."entrepot as e ON e.rowid = sm.fk_entrepot";
$sqlfrom .= " INNER JOIN ".$prefix."product as p ON p.rowid = sm.fk_product";
$sqlfrom .= " LEFT JOIN ".$prefix."user as u ON u.rowid = sm.fk_user_author";
$sqlfrom .= " WHERE e.entity IN (".getEntity('stock').")";
if ($filters['search'] !== '') {
	$like = $db->escape($db->escapeforlike($filters['search']));
	$sqlfrom .= " AND (p.ref LIKE '%".$like."%' OR p.label LIKE '%".$like."%' OR sm.batch LIKE '%".$like."%'";
	$sqlfrom .= " OR sm.label LIKE '%".$like."%' OR sm.inventorycode LIKE '%".$like."%')";
}
if ($filters['kind'] == 'in') {
	$sqlfrom .= " AND sm.value > 0";
} elseif ($filters['kind'] == 'out') {
	$sqlfrom .= " AND sm.value < 0";
}
if ($filters['period'] > 0) {
	$sqlfrom .= " AND sm.datem >= '".$db->idate(dol_time_plus_duree(dol_now(), -$filters['period'], 'd'))."'";
}
if ($filters['warehouse'] > 0) {
	$sqlfrom .= " AND sm.fk_entrepot = ".((int) $filters['warehouse']);
}
$nbtotal = 0;
$resql = $db->query("SELECT COUNT(*) as nb".$sqlfrom);
if ($resql && ($obj = $db->fetch_object($resql))) {
	$nbtotal = (int) $obj->nb;
}
if ($offset > $nbtotal) {
	$page = 0;
	$offset = 0;
}
$rows = array();
$sql = "SELECT sm.rowid, sm.datem, sm.fk_product, sm.fk_entrepot, sm.value, sm.batch, sm.label, sm.inventorycode, sm.origintype, sm.fk_origin,";
$sql .= " p.ref as pref, p.label as plabel, p.fk_unit, e.ref as wref, u.firstname, u.lastname, u.login";
$sql .= $sqlfrom." ORDER BY sm.datem DESC, sm.rowid DESC".$db->plimit($limit, $offset);
$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
}
while ($resql && ($obj = $db->fetch_object($resql))) {
	$rows[] = $obj;
}
$units = array();
$resql = $db->query("SELECT rowid, short_label FROM ".$prefix."c_units WHERE active = 1");
while ($resql && ($obj = $db->fetch_object($resql))) {
	$units[(int) $obj->rowid] = (string) $obj->short_label;
}


/*
 * View
 */

$form = new Form($db);
$title = $langs->trans('DoliDeskMenuMovements');
llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-movements dolidesk-look');

// Header as in the list of contacts: title, subtitle, link to the full list of Dolibarr
print '<div class="dd-header"><div>';
print '<h1>'.dol_escape_htmltag($title).'</h1>';
print '<p>'.$langs->trans('DoliDeskMovementsIntro').'</p>';
print '</div><div class="dd-actions">';
print '<a class="dd-link-secondary" href="'.DOL_URL_ROOT.'/product/stock/movement_list.php">'.$langs->trans('DoliDeskFullList').' &rarr;</a>';
print '</div></div>';

// Filters: search (refreshed while typing), kind and period as chips, warehouse
$param = '&search_all='.urlencode($filters['search']).'&search_kind='.urlencode($filters['kind']).'&search_period='.((int) $filters['period']).'&search_warehouse='.((int) $filters['warehouse']);
print '<form method="GET" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="search_kind" id="search_kind" value="'.dol_escape_htmltag($filters['kind']).'">';
print '<input type="hidden" name="search_period" id="search_period" value="'.((int) $filters['period']).'">';
print '<div class="dd-card dd-filters">';
print '<label class="dd-search">'.$langs->trans('DoliDeskSearchMovement');
print '<input type="search" name="search_all" id="dd-search-all" data-results="dd-results" value="'.dol_escape_htmltag($filters['search']).'" autofocus></label>';
print '<div class="dd-chips">';
print '<span class="dd-chips-label">'.$langs->trans('Type').'</span>';
foreach (array('' => $langs->trans('All'), 'in' => $langs->trans('DoliDeskMovementIn'), 'out' => $langs->trans('DoliDeskMovementOut')) as $code => $label) {
	print '<button type="button" class="dd-chip'.($filters['kind'] === $code ? ' dd-on' : '').'" data-field="search_kind" data-value="'.$code.'">'.dol_escape_htmltag($label).'</button>';
}
print '<span class="dd-gap"></span>';
print '<span class="dd-chips-label">'.$langs->trans('Period').'</span>';
foreach (array(0 => $langs->trans('All'), 7 => $langs->trans('DoliDeskLastDays', 7), 30 => $langs->trans('DoliDeskLastDays', 30), 90 => $langs->trans('DoliDeskLastDays', 90), 365 => $langs->trans('DoliDeskLastYear')) as $days => $label) {
	print '<button type="button" class="dd-chip'.($filters['period'] == $days ? ' dd-on' : '').'" data-field="search_period" data-value="'.$days.'">'.dol_escape_htmltag($label).'</button>';
}
print '</div>';
print '<div class="dd-more-filters">';
print '<span>'.$langs->trans('Warehouse').' <select name="search_warehouse" class="flat" onchange="this.form.submit()"><option value="">'.$langs->trans('DoliDeskAllWarehouses').'</option>';
foreach (dolideskWarehouseOptions($db) as $wid => $wlabel) {
	print '<option value="'.((int) $wid).'"'.($filters['warehouse'] == $wid ? ' selected' : '').'>'.dol_escape_htmltag($wlabel).'</option>';
}
print '</select></span>';
print '<a href="'.$_SERVER['PHP_SELF'].'?button_removefilter=1">'.$langs->trans('RemoveFilter').'</a>';
print '</div>';
print '</div>';
print '</form>';

// Results: refreshed while typing in the search (js/dolidesk.js)
$origins = array();
$originhtml = function ($row) use ($db, &$origins) {
	if ((string) $row->origintype === '' || (int) $row->fk_origin <= 0) {
		return '';
	}
	$key = $row->origintype.'|'.$row->fk_origin;
	if (!isset($origins[$key])) {
		$object = fetchObjectByElement((int) $row->fk_origin, (string) $row->origintype);
		$origins[$key] = (is_object($object) && !empty($object->id) && method_exists($object, 'getNomUrl') ? $object->getNomUrl(1) : dol_escape_htmltag(preg_replace('/@.*$/', '', (string) $row->origintype).' #'.$row->fk_origin));
	}
	return $origins[$key];
};
print '<div id="dd-results">';
print '<div class="dd-card dd-table-wrap">';
print '<table class="dd-table dd-compact">';
print '<colgroup><col style="width: 12%"><col style="width: 22%"><col style="width: 12%"><col style="width: 13%"><col style="width: 10%"><col style="width: 20%"><col style="width: 11%"></colgroup>';
print '<thead><tr><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('Batch').'</th><th>'.$langs->trans('Warehouse').'</th>';
print '<th class="right">'.$langs->trans('Quantity').'</th><th>'.$langs->trans('DoliDeskMovementReason').'</th><th>'.$langs->trans('Author').'</th></tr></thead><tbody>';
foreach ($rows as $row) {
	$qty = (float) $row->value;
	$unit = (!empty($row->fk_unit) && isset($units[(int) $row->fk_unit]) ? ' '.dol_escape_htmltag($units[(int) $row->fk_unit]) : '');
	print '<tr>';
	print '<td class="nowraponall">'.dol_print_date($db->jdate($row->datem), 'day').'<br><span class="dd-sub">'.dol_print_date($db->jdate($row->datem), 'hour').'</span></td>';
	print '<td><a href="'.DOL_URL_ROOT.'/product/stock/product.php?id='.((int) $row->fk_product).'">'.dol_escape_htmltag((string) $row->plabel).'</a><br><span class="dd-sub">'.dol_escape_htmltag((string) $row->pref).'</span></td>';
	print '<td>'.((string) $row->batch !== '' ? dol_escape_htmltag((string) $row->batch) : '<span class="dd-sub">&mdash;</span>').'</td>';
	print '<td><a href="'.DOL_URL_ROOT.'/product/stock/card.php?id='.((int) $row->fk_entrepot).'">'.dol_escape_htmltag((string) $row->wref).'</a></td>';
	print '<td class="right nowraponall"><span class="'.($qty < 0 ? 'dd-warn' : 'dd-ok').'"><strong>'.($qty > 0 ? '+' : '').price($qty, 0, $langs, 0, -1, -1).'</strong>'.$unit.'</span></td>';
	$reason = dol_escape_htmltag((string) $row->label);
	$origin = $originhtml($row);
	print '<td>'.($reason !== '' ? $reason : '<span class="dd-sub">&mdash;</span>').($origin !== '' ? '<br><span class="dd-sub">'.$origin.'</span>' : '').'</td>';
	print '<td>'.dol_escape_htmltag(trim($row->firstname.' '.$row->lastname) !== '' ? trim($row->firstname.' '.$row->lastname) : (string) $row->login).'</td>';
	print '</tr>';
}
if (empty($rows)) {
	print '<tr><td colspan="7"><span class="dd-sub">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</tbody></table>';
print '</div>';
if ($nbtotal > $limit) {
	print '<div class="dd-pager">';
	print_barre_liste('', $page, $_SERVER['PHP_SELF'], $param, '', '', '', count($rows), $nbtotal, '', 0, '', '', $limit, 1, 0, 1);
	print '</div>';
}
print '</div>';

llxFooter();
$db->close();
