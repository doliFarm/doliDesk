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
 * \file    htdocs/custom/dolidesk/stock.php
 * \ingroup dolidesk
 * \brief   Stock and lots in one page: by lot, by product, by warehouse; counters of the anomalies.
 *
 * Other modules add data with the hook dolideskStockInfo (context dolideskstock), in $this->results:
 * 'lot_status' => array("<product>|<lot>" => code), 'status_labels' => array(code => array(label, css)),
 * 'warehouse_note' => array(<warehouse> => text), 'to_regularize' => array(array('label', 'url', 'product', 'qty', 'reason', 'actions' => html))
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
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
dol_include_once('/dolidesk/lib/dolidesk_stock.lib.php');
dol_include_once('/dolidesk/lib/dolidesk_product.lib.php');
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';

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

$langs->loadLangs(array('products', 'stocks', 'productbatch', 'dolidesk@dolidesk'));

if (!isModEnabled('stock') || !$user->hasRight('stock', 'lire')) {
	accessforbidden();
}

// Parameters
$view = GETPOST('view', 'aZ09');
if (!in_array($view, array('lot', 'product', 'warehouse'), true)) {
	$view = (isModEnabled('productbatch') ? 'lot' : 'product');
}
$filters = array(
	'warehouse' => max(0, GETPOSTINT('search_warehouse')),	// -1 = all the warehouses
	'nature' => GETPOST('search_nature', 'alpha'),
	'typology' => GETPOST('search_typology', 'aZ09'),
	'search' => GETPOST('search_all', 'alphanohtml'),
);
$search_status = GETPOST('search_status', 'aZ09');
// Stock at a past date (end of that day): empty or today = the stock of today
$search_date = GETPOST('search_date', 'alpha');
$atdate = 0;
if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $search_date, $reg) && checkdate((int) $reg[2], (int) $reg[3], (int) $reg[1])) {
	$atdate = dol_mktime(23, 59, 59, (int) $reg[2], (int) $reg[3], (int) $reg[1]);
	if ($atdate >= dol_mktime(0, 0, 0, (int) dol_print_date(dol_now(), '%m'), (int) dol_print_date(dol_now(), '%d'), (int) dol_print_date(dol_now(), '%Y'))) {
		$atdate = 0;
	}
}
if (!$atdate) {
	$search_date = '';
}
$show = GETPOST('show', 'aZ09');	// expiring, noorigin, below, negative
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
	$filters = array('warehouse' => 0, 'nature' => '', 'typology' => '', 'search' => '');
	$search_status = '';
	$search_date = '';
	$atdate = 0;
	$show = '';
}
if ($atdate) {
	$show = '';	// The counters speak of today
}
// Typology of the products (extrafield of doliDesk): replaces the nature of Dolibarr in the filters
$extrafields = new ExtraFields($db);
$extrafields->fetch_name_optionals_label('product');
$typologies = (isset($extrafields->attributes['product']['label']['dolidesk_typology']) ? dolideskTypologies() : array());
if (!isset($typologies[$filters['typology']])) {
	$filters['typology'] = '';
}
$limit = GETPOSTINT('limit') ? GETPOSTINT('limit') : $conf->liste_limit;
$page = max(0, GETPOSTINT('page'));
$canmove = ($user->hasRight('stock', 'mouvement', 'creer') && !$atdate);

$hookmanager->initHooks(array('dolideskstock'));


/*
 * Data
 */

$rows = ($atdate ? dolideskStockRowsAtDate($db, $view, $filters, $atdate) : dolideskStockRows($db, $view, $filters));
$counters = dolideskStockCounters($db);

// Data of the other modules (organic status of the lots, notes of the warehouses, rows to regularize)
$lots = array();
$warehouses = array();
foreach ($rows as $row) {
	if ($view == 'lot') {
		$lots[] = array((int) $row->fk_product, (string) $row->batch, (int) $row->fk_entrepot);
	}
	if (!empty($row->fk_entrepot)) {
		$warehouses[(int) $row->fk_entrepot] = (int) $row->fk_entrepot;
	}
}
$parameters = array('view' => $view, 'lots' => $lots, 'warehouses' => array_values($warehouses));
$hookdata = array();
$reshook = $hookmanager->executeHooks('dolideskStockInfo', $parameters, $hookdata, $view);
$info = array_merge(array('lot_status' => array(), 'status_labels' => array(), 'warehouse_note' => array(), 'to_regularize' => array()), (array) $hookmanager->resArray);
$hasstatus = !empty($info['status_labels']);
$statustitle = $info['status_title'] ?? '';
$statustitle = (is_array($statustitle) ? (string) reset($statustitle) : (string) $statustitle);
if ($statustitle === '') {
	$statustitle = $langs->trans('DoliDeskLotStatus');
}
$hasregularize = array_key_exists('to_regularize', (array) $hookmanager->resArray);

// Filters that need the data of the rows
$expirylimit = dol_time_plus_duree(dol_now(), dolideskLotExpiryDays(), 'd');
$origins = array();
if ($view == 'lot') {
	$origins = dolideskLotOrigins($db, $lots);
}
$filtered = array();
foreach ($rows as $row) {
	$key = ((int) $row->fk_product).'|'.((string) ($row->batch ?? ''));
	$row->status = (string) ($info['lot_status'][$key] ?? '');
	$row->expiry = 0;
	if ($view == 'lot') {
		$dates = array_filter(array($db->jdate($row->eatby), $db->jdate($row->sellby)));
		$row->expiry = ($dates ? min($dates) : 0);
	}
	if ($search_status !== '' && $row->status !== $search_status) {
		continue;
	}
	if ($show == 'expiring' && !($view == 'lot' && $row->expiry && $row->expiry <= $expirylimit && $row->qty > 0)) {
		continue;
	}
	if ($show == 'noorigin' && !($view == 'lot' && (string) $row->batch !== '' && $row->qty > 0 && !isset($origins[$key]))) {
		continue;
	}
	if ($show == 'below' && !($view == 'product' && (float) $row->seuil_stock_alerte > 0 && (float) $row->qty < (float) $row->seuil_stock_alerte)) {
		continue;
	}
	if ($show == 'negative' && !((float) $row->qty < 0)) {
		continue;
	}
	$filtered[] = $row;
}
$nbtotal = count($filtered);
if ($page * $limit >= $nbtotal) {
	$page = 0;
}
$pagerows = array_slice($filtered, $page * $limit, $limit);

// Expected stock (view by product, stock of today, all the warehouses): orders of Dolibarr and the other modules
$forecast = array();
$showforecast = ($view == 'product' && !$atdate && empty($filters['warehouse']));
if ($showforecast) {
	$stock = array();
	foreach ($pagerows as $row) {
		$stock[(int) $row->fk_product] = (float) $row->qty;
	}
	$forecast = dolideskStockForecast($db, $hookmanager, $stock);
}

// Units
$units = array();
$resql = $db->query("SELECT rowid, short_label FROM ".$db->prefix()."c_units");
while ($resql && ($obj = $db->fetch_object($resql))) {
	$units[(int) $obj->rowid] = (string) $obj->short_label;
}


/*
 * View
 */

$form = new Form($db);
$title = $langs->trans('DoliDeskStockTitle');

llxHeader('', $title, '', '', 0, 0, array('/dolidesk/js/dolidesk.js?v='.filemtime(__DIR__.'/js/dolidesk.js')), array('/dolidesk/css/dolidesk.css?v='.filemtime(__DIR__.'/css/dolidesk.css')), '', 'mod-dolidesk page-stock dolidesk-look');


// Header as in the list of contacts: title, subtitle, links and main button "New product"
print '<div class="dd-header"><div>';
print '<h1>'.dol_escape_htmltag($title).'</h1>';
print '<p>'.$langs->trans('DoliDeskStockIntro').'</p>';
print '</div><div class="dd-actions">';
print '<a class="dd-link-secondary" href="'.dol_buildpath('/dolidesk/movements.php', 1).'">'.img_picto('', 'fa-exchange-alt', 'class="pictofixedwidth"').$langs->trans('Movements').'</a>';
if (dolideskSimpleProductOn() && ($user->hasRight('produit', 'creer') || $user->hasRight('service', 'creer'))) {
	print '<a class="dd-button" href="'.dol_buildpath('/dolidesk/newproduct.php', 1).'">+ '.$langs->trans('DoliDeskNewProduct').'</a>';
}
print '</div></div>';

// Counters
$cards = array(
	'expiring' => array($langs->trans('DoliDeskLotsExpiring', dolideskLotExpiryDays()), $counters['expiring'], 'lot'),
	'regularize' => array($langs->trans('DoliDeskToRegularize'), count($info['to_regularize']), ''),
	'below' => array($langs->trans('DoliDeskBelowThreshold'), $counters['below'], 'product'),
	'noorigin' => array($langs->trans('DoliDeskLotsWithoutOrigin'), $counters['noorigin'], 'lot'),
	'negative' => array($langs->trans('DoliDeskNegativeStock'), $counters['negative'], 'warehouse'),
);
print ($atdate ? '' : '<div class="dd-counters">');
foreach ($atdate ? array() : $cards as $code => $card) {
	// Rows to regularize: only when a module provides them (doliFarm with doliTrace)
	if ($code == 'regularize' && !$hasregularize) {
		continue;
	}
	if (in_array($code, array('expiring', 'noorigin'), true) && !isModEnabled('productbatch')) {
		continue;
	}
	$url = ($code == 'regularize' ? '#dolidesk-regularize' : $_SERVER['PHP_SELF'].'?view='.$card[2].'&show='.$code);
	print '<a class="dd-card dd-counter'.($card[1] ? ' dd-counter-warn' : '').($show == $code ? ' dd-on' : '').'" href="'.dol_escape_htmltag($url).'">';
	print '<span class="dd-counter-label">'.dol_escape_htmltag($card[0]).'</span><span class="dd-counter-nb">'.((int) $card[1]).'</span></a>';
}
print ($atdate ? '' : '</div>');

// Rows to regularize (treatments over the stock): they do not block the register, they stay visible until a purchase or a correction
if (!empty($info['to_regularize']) && !$atdate) {
	print '<div id="dolidesk-regularize" class="dd-card dd-section">';
	print '<div class="dd-section-head"><h2>'.img_warning().' '.$langs->trans('DoliDeskToRegularize').'</h2></div>';
	print '<div class="dd-table-wrap"><table class="dd-table dd-compact"><colgroup><col style="width: 30%"><col style="width: 25%"><col style="width: 30%"><col style="width: 15%"></colgroup><tbody>';
	foreach ($info['to_regularize'] as $reg) {
		print '<tr class="dd-neg">';
		print '<td>'.(!empty($reg['url']) ? '<a href="'.dol_escape_htmltag($reg['url']).'">'.dol_escape_htmltag((string) $reg['label']).'</a>' : dol_escape_htmltag((string) $reg['label'])).'</td>';
		print '<td>'.dol_escape_htmltag((string) ($reg['product'] ?? '')).'</td>';
		print '<td>'.dol_escape_htmltag((string) ($reg['reason'] ?? '')).'</td>';
		print '<td class="right nowraponall">'.($reg['actions'] ?? '').'</td>';
		print '</tr>';
	}
	print '</tbody></table></div>';
	print '<div class="dd-note">'.$langs->trans('DoliDeskToRegularizeHelp').'</div>';
	print '</div>';
}

// Filters in a card as in the list of contacts: search (refreshed while typing), view as chips, the other filters
$baseurl = $_SERVER['PHP_SELF'].'?search_date='.urlencode($search_date).'&search_warehouse='.((int) $filters['warehouse']).'&search_nature='.urlencode((string) $filters['nature']).'&search_typology='.urlencode((string) $filters['typology']).'&search_status='.urlencode($search_status).'&search_all='.urlencode((string) $filters['search']);
$views = array();
if (isModEnabled('productbatch')) {
	$views['lot'] = $langs->trans('DoliDeskByLot');
}
$views['product'] = $langs->trans('DoliDeskByProduct');
$views['warehouse'] = $langs->trans('DoliDeskByWarehouse');
print '<form method="GET" id="searchFormList" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="view" value="'.dol_escape_htmltag($view).'">';
if ($show !== '') {
	print '<input type="hidden" name="show" value="'.dol_escape_htmltag($show).'">';
}
print '<div class="dd-card dd-filters">';
print '<label class="dd-search">'.$langs->trans('DoliDeskSearchStock');
print '<input type="search" name="search_all" id="dd-search-all" data-results="dd-results" value="'.dol_escape_htmltag((string) $filters['search']).'" autofocus></label>';
print '<div class="dd-chips">';
print '<span class="dd-chips-label">'.$langs->trans('DoliDeskView').'</span>';
foreach ($views as $code => $label) {
	print '<a class="dd-chip'.($view == $code ? ' dd-on' : '').'" href="'.dol_escape_htmltag($baseurl.'&view='.$code).'">'.dol_escape_htmltag($label).'</a>';
}
if ($show !== '') {
	print '<span class="dd-gap"></span>';
	print '<a class="dd-chip dd-on" href="'.dol_escape_htmltag($baseurl.'&view='.$view).'" title="'.dol_escape_htmltag($langs->trans('RemoveFilter')).'">'.dol_escape_htmltag($cards[$show][0] ?? $show).' &times;</a>';
}
print '</div>';
print '<div class="dd-more-filters">';
// Date in the past: the stock of the end of that day
print '<span>'.$langs->trans('DoliDeskAtDate').' <input type="date" name="search_date" class="flat" value="'.dol_escape_htmltag($search_date).'" max="'.dol_print_date(dol_time_plus_duree(dol_now(), -1, 'd'), '%Y-%m-%d').'"></span>';
// Warehouses as a simple select like the other filters: name and place, sub-warehouses under their parent
print '<span>'.$langs->trans('Warehouse').' <select name="search_warehouse" class="flat"><option value="">'.$langs->trans('DoliDeskAllWarehouses').'</option>';
foreach (dolideskWarehouseOptions($db) as $wid => $wlabel) {
	print '<option value="'.((int) $wid).'"'.($filters['warehouse'] == $wid ? ' selected' : '').'>'.dol_escape_htmltag($wlabel).'</option>';
}
print '</select></span>';
if ($hasstatus) {
	print '<span>'.dol_escape_htmltag($statustitle).' <select name="search_status" class="flat"><option value="">'.$langs->trans('All').'</option>';
	foreach ($info['status_labels'] as $code => $def) {
		print '<option value="'.dol_escape_htmltag((string) $code).'"'.($search_status === (string) $code ? ' selected' : '').'>'.dol_escape_htmltag((string) $def[0]).'</option>';
	}
	print '</select></span>';
}
if ($typologies) {
	print '<span>'.$langs->trans('DoliDeskTypology').' <select name="search_typology" class="flat"><option value="">'.$langs->trans('All').'</option>';
	foreach ($typologies as $code => $def) {
		print '<option value="'.$code.'"'.($filters['typology'] === $code ? ' selected' : '').'>'.$langs->trans($def[0]).'</option>';
	}
	print '</select></span>';
} else {
	print '<span>'.$langs->trans('Nature').' <select name="search_nature" class="flat"><option value="">'.$langs->trans('All').'</option>';
	print '<option value="0"'.($filters['nature'] === '0' ? ' selected' : '').'>'.$langs->trans('RowMaterial').'</option>';
	print '<option value="1"'.($filters['nature'] === '1' ? ' selected' : '').'>'.$langs->trans('Finished').'</option>';
	print '</select></span>';
}
print '<button type="submit" class="dd-chip dd-on" name="button_search" value="1">'.$langs->trans('Search').'</button>';
print '<a href="'.$_SERVER['PHP_SELF'].'?view='.urlencode($view).'&button_removefilter=1">'.$langs->trans('RemoveFilter').'</a>';
print '</div>';
print '</div>';
print '</form>';

// Table
$param = '&view='.$view.'&search_date='.urlencode($search_date).'&search_warehouse='.((int) $filters['warehouse']).'&search_nature='.urlencode((string) $filters['nature']).'&search_typology='.urlencode((string) $filters['typology']).'&search_status='.urlencode($search_status).'&search_all='.urlencode((string) $filters['search']).'&show='.urlencode($show);
// Results: refreshed while typing in the search (js/dolidesk.js)
print '<div id="dd-results">';
if ($atdate) {
	print '<div class="dd-alert">'.img_picto('', 'fa-history', 'class="pictofixedwidth"').$langs->trans('DoliDeskStockAtDateNote', dol_print_date($atdate, 'day')).'</div>';
}
print '<div class="dd-card dd-table-wrap">';
print '<table class="dd-table dd-compact">';
$unit = function ($row) use ($units) {
	return (!empty($row->fk_unit) && isset($units[(int) $row->fk_unit]) ? ' '.dol_escape_htmltag($units[(int) $row->fk_unit]) : '');
};
$productlink = function ($row) {
	return '<a href="'.DOL_URL_ROOT.'/product/stock/product.php?id='.((int) $row->fk_product).'">'.img_picto('', 'product', 'class="pictofixedwidth"').dol_escape_htmltag((string) $row->plabel).'</a> <span class="opacitymedium">'.dol_escape_htmltag((string) $row->pref).'</span>';
};
$warehouselink = function ($row) use ($info) {
	$out = '<a href="'.DOL_URL_ROOT.'/product/stock/card.php?id='.((int) $row->fk_entrepot).'">'.img_picto('', 'stock', 'class="pictofixedwidth"').dol_escape_htmltag((string) $row->wref).'</a>';
	if (!empty($info['warehouse_note'][(int) $row->fk_entrepot])) {
		$out .= '<br><span class="opacitymedium small">'.dol_escape_htmltag((string) $info['warehouse_note'][(int) $row->fk_entrepot]).'</span>';
	}
	return $out;
};
$statusbadge = function ($row) use ($info) {
	if ($row->status === '' || !isset($info['status_labels'][$row->status])) {
		return '<span class="opacitymedium">&mdash;</span>';
	}
	$def = $info['status_labels'][$row->status];
	return '<span class="badge '.dol_escape_htmltag((string) ($def[1] ?? 'badge-secondary')).'">'.dol_escape_htmltag((string) $def[0]).'</span>';
};
$correct = function ($row, $pdluoid = 0) use ($canmove, $langs) {
	if (!$canmove || empty($row->fk_entrepot)) {
		return '';
	}
	$url = DOL_URL_ROOT.'/product/stock/product.php?id='.((int) $row->fk_product).'&action=correction&token='.newToken().'&dwid='.((int) $row->fk_entrepot).($pdluoid ? '&pdluoid='.((int) $pdluoid).'&batch_number='.urlencode((string) $row->batch) : '');
	return '<a class="editfielda" href="'.dol_escape_htmltag($url).'" title="'.dol_escape_htmltag($langs->trans('DoliDeskCorrectWithReason')).'">'.img_picto($langs->trans('DoliDeskCorrectWithReason'), 'edit').'</a>';
};

if ($view == 'lot') {
	print ($hasstatus ? '<colgroup><col style="width: 14%"><col style="width: 21%"><col style="width: 15%"><col style="width: 8%"><col style="width: 10%"><col style="width: 10%"><col style="width: 19%"><col style="width: 3%"></colgroup>' : '<colgroup><col style="width: 15%"><col style="width: 23%"><col style="width: 16%"><col style="width: 10%"><col style="width: 11%"><col style="width: 22%"><col style="width: 3%"></colgroup>');
	print '<thead><tr><th>'.$langs->trans('Batch').'</th><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('Warehouse').'</th>';
	if ($hasstatus) {
		print '<th>'.dol_escape_htmltag($statustitle).'</th>';
	}
	print '<th class="right">'.$langs->trans('Quantity').'</th><th>'.$langs->trans('DoliDeskExpiry').'</th><th>'.$langs->trans('DoliDeskOrigin').'</th><th></th></tr></thead><tbody>';
	foreach ($pagerows as $row) {
		$key = ((int) $row->fk_product).'|'.$row->batch;
		print '<tr'.((float) $row->qty < 0 ? ' class="dd-neg"' : '').'>';
		if ((string) $row->batch !== '') {
			print '<td class="nowraponall">'.(!empty($row->lotid) ? '<a href="'.DOL_URL_ROOT.'/product/stock/productlot_card.php?id='.((int) $row->lotid).'">'.img_picto('', 'lot', 'class="pictofixedwidth"').dol_escape_htmltag($row->batch).'</a>' : dol_escape_htmltag($row->batch)).'</td>';
		} else {
			print '<td><span class="opacitymedium">'.$langs->trans('DoliDeskNoLot').'</span></td>';
		}
		print '<td>'.$productlink($row).'</td>';
		print '<td>'.$warehouselink($row).'</td>';
		if ($hasstatus) {
			print '<td>'.$statusbadge($row).'</td>';
		}
		print '<td class="right nowraponall'.((float) $row->qty < 0 ? ' error' : '').'">'.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row).'</td>';
		print '<td class="nowraponall">';
		if ($row->expiry) {
			$days = (int) floor(($row->expiry - dol_now()) / 86400);
			$css = ($row->expiry < dol_now() ? 'error' : ($row->expiry <= $expirylimit ? 'warning' : ''));
			print '<span class="'.$css.'">'.dol_print_date($row->expiry, 'day').($row->expiry <= $expirylimit ? ' &middot; '.$langs->trans('DoliDeskDays', $days) : '').'</span>';
		} else {
			print '<span class="opacitymedium">&mdash;</span>';
		}
		print '</td>';
		print '<td>';
		if (isset($origins[$key])) {
			print dolideskLotOriginHtml($db, $langs, $origins[$key]);
		} elseif ((string) $row->batch !== '') {
			print '<span class="warning">'.$langs->trans('DoliDeskNoOrigin').'</span>';
		}
		print '</td>';
		print '<td class="right">'.$correct($row, (string) $row->batch !== '' ? (int) $row->id : 0).'</td>';
		print '</tr>';
	}
	$colspan = ($hasstatus ? 8 : 7);
} elseif ($view == 'product') {
	$widths = array(30, 12, 13, 13, 10, 7, 15);
	if ($showforecast) {
		$widths = array(26, 11, 13, 11, 11, 9, 6, 13);
	}
	if (!isModEnabled('productbatch')) {
		$widths[0] += $widths[count($widths) - 2];
		array_splice($widths, count($widths) - 2, 1);
	}
	print '<colgroup>';
	foreach ($widths as $width) {
		print '<col style="width: '.$width.'%">';
	}
	print '</colgroup>';
	print '<thead><tr><th>'.$langs->trans('Product').'</th><th class="right">'.$langs->trans('Stock').'</th>';
	if ($showforecast) {
		print '<th class="right">'.$form->textwithpicto($langs->trans('DoliDeskExpected'), $langs->trans('DoliDeskExpectedHelp')).'</th>';
	}
	print '<th class="right">'.$langs->trans('StockLimitShort').'</th>';
	print '<th class="right">'.$langs->trans('DesiredStock').'</th><th class="center">'.$langs->trans('Warehouses').'</th>';
	if (isModEnabled('productbatch')) {
		print '<th class="center">'.$langs->trans('DoliDeskLots').'</th>';
	}
	print '<th></th></tr></thead><tbody>';
	foreach ($pagerows as $row) {
		$below = ((float) $row->seuil_stock_alerte > 0 && (float) $row->qty < (float) $row->seuil_stock_alerte);
		print '<tr'.((float) $row->qty < 0 ? ' class="dd-neg"' : '').'>';
		print '<td>'.$productlink($row).'</td>';
		print '<td class="right nowraponall'.((float) $row->qty < 0 ? ' error' : '').'">'.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row).'</td>';
		if ($showforecast) {
			$fc = $forecast[(int) $row->fk_product] ?? array('qty' => (float) $row->qty, 'items' => array());
			print '<td class="right nowraponall">';
			if ($fc['items']) {
				$tip = '<b>'.$langs->trans('DoliDeskExpected').'</b><br>'.$langs->trans('Stock').': '.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row);
				foreach ($fc['items'] as $item) {
					$tip .= '<br>'.($item['qty'] > 0 ? '+' : '').price($item['qty'], 0, $langs, 0, -1, -1).$unit($row).' &middot; '.$item['label'].($item['date'] ? ' &middot; '.dol_print_date($item['date'], 'day') : '');
				}
				$css = ($fc['qty'] < 0 ? 'error' : ((float) $row->seuil_stock_alerte > 0 && $fc['qty'] < (float) $row->seuil_stock_alerte ? 'warning' : ''));
				print $form->textwithpicto('<span class="'.$css.'">'.price($fc['qty'], 0, $langs, 0, -1, -1).$unit($row).'</span>', $tip, 1, 'info', '', 0, 3);
			} else {
				print '<span class="dd-sub">'.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row).'</span>';
			}
			print '</td>';
		}
		print '<td class="right">'.((float) $row->seuil_stock_alerte > 0 ? price((float) $row->seuil_stock_alerte, 0, $langs, 0, -1, -1) : '').'</td>';
		print '<td class="right">'.((float) $row->desiredstock > 0 ? price((float) $row->desiredstock, 0, $langs, 0, -1, -1) : '').'</td>';
		print '<td class="center">'.((int) $row->nbwarehouses).'</td>';
		if (isModEnabled('productbatch')) {
			print '<td class="center">'.($row->tobatch ? '<a href="'.$_SERVER['PHP_SELF'].'?view=lot&search_all='.urlencode((string) $row->pref).'">'.((int) $row->nblots).'</a>' : '').'</td>';
		}
		print '<td class="right nowraponall">'.($below ? '<span class="badge badge-warning">'.$langs->trans('DoliDeskBelowThreshold').'</span>' : '');
		if ($below && isModEnabled('supplier_order') && $user->hasRight('fournisseur', 'commande', 'creer')) {
			print ' <a href="'.DOL_URL_ROOT.'/product/stock/replenish.php?search_ref='.urlencode((string) $row->pref).'">'.$langs->trans('DoliDeskReorder').'</a>';
		}
		print '</td>';
		print '</tr>';
	}
	$colspan = (isModEnabled('productbatch') ? 7 : 6) + ($showforecast ? 1 : 0);
} else {
	print (isModEnabled('productbatch') ? '<colgroup><col style="width: 30%"><col style="width: 40%"><col style="width: 14%"><col style="width: 8%"><col style="width: 8%"></colgroup>' : '<colgroup><col style="width: 34%"><col style="width: 44%"><col style="width: 14%"><col style="width: 8%"></colgroup>');
	print '<thead><tr><th>'.$langs->trans('Warehouse').'</th><th>'.$langs->trans('Product').'</th><th class="right">'.$langs->trans('Stock').'</th>';
	if (isModEnabled('productbatch')) {
		print '<th class="center">'.$langs->trans('DoliDeskLots').'</th>';
	}
	print '<th></th></tr></thead><tbody>';
	foreach ($pagerows as $row) {
		print '<tr'.((float) $row->qty < 0 ? ' class="dd-neg"' : '').'>';
		print '<td>'.$warehouselink($row).'</td>';
		print '<td>'.$productlink($row).'</td>';
		print '<td class="right nowraponall'.((float) $row->qty < 0 ? ' error' : '').'">'.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row).'</td>';
		if (isModEnabled('productbatch')) {
			print '<td class="center">'.($row->tobatch ? '<a href="'.$_SERVER['PHP_SELF'].'?view=lot&search_warehouse='.((int) $row->fk_entrepot).'&search_all='.urlencode((string) $row->pref).'">'.((int) $row->nblots).'</a>' : '').'</td>';
		}
		print '<td class="right">'.($row->tobatch ? '' : $correct($row)).'</td>';
		print '</tr>';
	}
	$colspan = (isModEnabled('productbatch') ? 5 : 4);
}
if (empty($pagerows)) {
	print '<tr><td colspan="'.$colspan.'"><span class="dd-sub">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</tbody></table>';
print '</div>';
if ($nbtotal > $limit) {
	print '<div class="dd-pager">';
	print_barre_liste('', $page, $_SERVER['PHP_SELF'], $param, '', '', '', count($pagerows), $nbtotal, '', 0, '', '', $limit, 1, 0, 1);
	print '</div>';
}
print '</div>';

llxFooter();
$db->close();
