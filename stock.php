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
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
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
	'warehouse' => GETPOSTINT('search_warehouse'),
	'nature' => GETPOST('search_nature', 'alpha'),
	'typology' => GETPOST('search_typology', 'aZ09'),
	'search' => GETPOST('search_all', 'alphanohtml'),
);
$search_status = GETPOST('search_status', 'aZ09');
$show = GETPOST('show', 'aZ09');	// expiring, noorigin, below, negative
if (GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
	$filters = array('warehouse' => 0, 'nature' => '', 'typology' => '', 'search' => '');
	$search_status = '';
	$show = '';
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
$canmove = $user->hasRight('stock', 'mouvement', 'creer');

$hookmanager->initHooks(array('dolideskstock'));


/*
 * Data
 */

$rows = dolideskStockRows($db, $view, $filters);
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
$formproduct = new FormProduct($db);
$title = $langs->trans('DoliDeskStockTitle');

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolidesk page-stock');

print '<style>
.dolidesk-counters { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin: 8px 0 16px; }
.dolidesk-counter { display: block; border: 1px solid var(--colortopbordertitle1, #ddd); border-radius: 8px; padding: 10px 14px; text-decoration: none; }
.dolidesk-counter .nb { font-size: 1.6em; font-weight: bold; display: block; }
.dolidesk-counter.warn .nb { color: #8a4b0b; }
.dolidesk-counter.active { box-shadow: 0 0 0 2px #8a4b0b inset; }
tr.dolidesk-negative td { background: #fdf6ec; }
</style>';

$buttons = '';
if (dolideskSimpleProductOn() && ($user->hasRight('produit', 'creer') || $user->hasRight('service', 'creer'))) {
	$buttons .= dolGetButtonTitle($langs->trans('DoliDeskNewProduct'), '', 'fa fa-plus-circle', dol_buildpath('/dolidesk/newproduct.php', 1), '', 1);
}
$buttons .= dolGetButtonTitle($langs->trans('StockAtDate'), '', 'fa fa-calendar-alt', DOL_URL_ROOT.'/product/stock/stockatdate.php', '', 1);
$buttons .= dolGetButtonTitle($langs->trans('Movements'), '', 'fa fa-exchange-alt', DOL_URL_ROOT.'/product/stock/movement_list.php', '', 1);
if (isModEnabled('order') && isModEnabled('shipping')) {
	$buttons .= dolGetButtonTitle($langs->trans('DoliDeskOrdersToShip'), '', 'fa fa-truck', dol_buildpath('/dolidesk/shipping.php', 1), '', (int) $user->hasRight('expedition', 'lire'));
}
print load_fiche_titre($title, $buttons, 'stock');
print '<div class="opacitymedium">'.$langs->trans('DoliDeskStockIntro').'</div>';

// Counters
$cards = array(
	'expiring' => array($langs->trans('DoliDeskLotsExpiring', dolideskLotExpiryDays()), $counters['expiring'], 'lot'),
	'regularize' => array($langs->trans('DoliDeskToRegularize'), count($info['to_regularize']), ''),
	'below' => array($langs->trans('DoliDeskBelowThreshold'), $counters['below'], 'product'),
	'noorigin' => array($langs->trans('DoliDeskLotsWithoutOrigin'), $counters['noorigin'], 'lot'),
	'negative' => array($langs->trans('DoliDeskNegativeStock'), $counters['negative'], 'warehouse'),
);
print '<div class="dolidesk-counters">';
foreach ($cards as $code => $card) {
	// Rows to regularize: only when a module provides them (doliFarm with doliTrace)
	if ($code == 'regularize' && !$hasregularize) {
		continue;
	}
	if (in_array($code, array('expiring', 'noorigin'), true) && !isModEnabled('productbatch')) {
		continue;
	}
	$url = ($code == 'regularize' ? '#dolidesk-regularize' : $_SERVER['PHP_SELF'].'?view='.$card[2].'&show='.$code);
	print '<a class="dolidesk-counter'.($card[1] ? ' warn' : '').($show == $code ? ' active' : '').'" href="'.dol_escape_htmltag($url).'">';
	print '<span class="opacitymedium">'.dol_escape_htmltag($card[0]).'</span><span class="nb">'.((int) $card[1]).'</span></a>';
}
print '</div>';

// Rows to regularize (treatments over the stock): they do not block the register, they stay visible until a purchase or a correction
if (!empty($info['to_regularize'])) {
	print '<div id="dolidesk-regularize" class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre"><th colspan="4">'.img_warning().' '.$langs->trans('DoliDeskToRegularize').'</th></tr>';
	foreach ($info['to_regularize'] as $reg) {
		print '<tr class="oddeven dolidesk-negative">';
		print '<td>'.(!empty($reg['url']) ? '<a href="'.dol_escape_htmltag($reg['url']).'">'.dol_escape_htmltag((string) $reg['label']).'</a>' : dol_escape_htmltag((string) $reg['label'])).'</td>';
		print '<td>'.dol_escape_htmltag((string) ($reg['product'] ?? '')).'</td>';
		print '<td>'.dol_escape_htmltag((string) ($reg['reason'] ?? '')).'</td>';
		print '<td class="right nowraponall">'.($reg['actions'] ?? '').'</td>';
		print '</tr>';
	}
	print '</table>';
	print '<div class="opacitymedium small">'.$langs->trans('DoliDeskToRegularizeHelp').'</div>';
	print '</div><br>';
}

// Views
$head = array();
$baseurl = $_SERVER['PHP_SELF'].'?search_warehouse='.((int) $filters['warehouse']).'&search_nature='.urlencode((string) $filters['nature']).'&search_typology='.urlencode((string) $filters['typology']).'&search_status='.urlencode($search_status).'&search_all='.urlencode((string) $filters['search']);
if (isModEnabled('productbatch')) {
	$head[] = array($baseurl.'&view=lot', $langs->trans('DoliDeskByLot'), 'lot');
}
$head[] = array($baseurl.'&view=product', $langs->trans('DoliDeskByProduct'), 'product');
$head[] = array($baseurl.'&view=warehouse', $langs->trans('DoliDeskByWarehouse'), 'warehouse');
print dol_get_fiche_head($head, $view, '', -1, '');

// Filters
print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="view" value="'.dol_escape_htmltag($view).'">';
print '<div class="divsearchfield">'.$langs->trans('Warehouse').' '.$formproduct->selectWarehouses($filters['warehouse'] ?: '', 'search_warehouse', '', 1, 0, 0, '', 0, 0, array(), 'minwidth200').'</div>';
if ($hasstatus) {
	print '<div class="divsearchfield">'.dol_escape_htmltag($statustitle).' <select name="search_status" class="flat"><option value="">&nbsp;</option>';
	foreach ($info['status_labels'] as $code => $def) {
		print '<option value="'.dol_escape_htmltag((string) $code).'"'.($search_status === (string) $code ? ' selected' : '').'>'.dol_escape_htmltag((string) $def[0]).'</option>';
	}
	print '</select></div>';
}
if ($typologies) {
	print '<div class="divsearchfield">'.$langs->trans('DoliDeskTypology').' <select name="search_typology" class="flat"><option value="">&nbsp;</option>';
	foreach ($typologies as $code => $def) {
		print '<option value="'.$code.'"'.($filters['typology'] === $code ? ' selected' : '').'>'.$langs->trans($def[0]).'</option>';
	}
	print '</select></div>';
} else {
	print '<div class="divsearchfield">'.$langs->trans('Nature').' <select name="search_nature" class="flat"><option value="">&nbsp;</option>';
	print '<option value="0"'.($filters['nature'] === '0' ? ' selected' : '').'>'.$langs->trans('RowMaterial').'</option>';
	print '<option value="1"'.($filters['nature'] === '1' ? ' selected' : '').'>'.$langs->trans('Finished').'</option>';
	print '</select></div>';
}
print '<div class="divsearchfield"><input type="search" name="search_all" class="minwidth200" placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskSearchStock')).'" value="'.dol_escape_htmltag((string) $filters['search']).'"></div>';
if ($show !== '') {
	print '<input type="hidden" name="show" value="'.dol_escape_htmltag($show).'">';
	print '<div class="divsearchfield"><span class="badge badge-warning">'.dol_escape_htmltag($cards[$show][0] ?? $show).'</span></div>';
}
print '<div class="divsearchfield">'.$form->showFilterButtons().'</div>';
print '</form>';
print '<div class="clearboth"></div>';

// Table
$param = '&view='.$view.'&search_warehouse='.((int) $filters['warehouse']).'&search_nature='.urlencode((string) $filters['nature']).'&search_typology='.urlencode((string) $filters['typology']).'&search_status='.urlencode($search_status).'&search_all='.urlencode((string) $filters['search']).'&show='.urlencode($show);
print_barre_liste('', $page, $_SERVER['PHP_SELF'], $param, '', '', '', count($pagerows), $nbtotal, '', 0, '', '', $limit, 0, 0, 1);
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent liste">';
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
	print '<tr class="liste_titre"><th>'.$langs->trans('Batch').'</th><th>'.$langs->trans('Product').'</th><th>'.$langs->trans('Warehouse').'</th>';
	if ($hasstatus) {
		print '<th>'.dol_escape_htmltag($statustitle).'</th>';
	}
	print '<th class="right">'.$langs->trans('Quantity').'</th><th>'.$langs->trans('DoliDeskExpiry').'</th><th>'.$langs->trans('DoliDeskOrigin').'</th><th></th></tr>';
	foreach ($pagerows as $row) {
		$key = ((int) $row->fk_product).'|'.$row->batch;
		print '<tr class="oddeven'.((float) $row->qty < 0 ? ' dolidesk-negative' : '').'">';
		if ((string) $row->batch !== '') {
			print '<td class="nowraponall">'.(!empty($row->lotid) ? '<a href="'.DOL_URL_ROOT.'/product/stock/productlot_card.php?id='.((int) $row->lotid).'">'.img_picto('', 'lot', 'class="pictofixedwidth"').dol_escape_htmltag($row->batch).'</a>' : dol_escape_htmltag($row->batch)).'</td>';
		} else {
			print '<td><span class="opacitymedium">'.$langs->trans('DoliDeskNoLot').'</span></td>';
		}
		print '<td class="tdoverflowmax250">'.$productlink($row).'</td>';
		print '<td class="tdoverflowmax200">'.$warehouselink($row).'</td>';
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
		print '<td class="tdoverflowmax300">';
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
	print '<tr class="liste_titre"><th>'.$langs->trans('Product').'</th><th class="right">'.$langs->trans('Stock').'</th><th class="right">'.$langs->trans('StockLimitShort').'</th>';
	print '<th class="right">'.$langs->trans('DesiredStock').'</th><th class="center">'.$langs->trans('Warehouses').'</th>';
	if (isModEnabled('productbatch')) {
		print '<th class="center">'.$langs->trans('DoliDeskLots').'</th>';
	}
	print '<th></th></tr>';
	foreach ($pagerows as $row) {
		$below = ((float) $row->seuil_stock_alerte > 0 && (float) $row->qty < (float) $row->seuil_stock_alerte);
		print '<tr class="oddeven'.((float) $row->qty < 0 ? ' dolidesk-negative' : '').'">';
		print '<td class="tdoverflowmax300">'.$productlink($row).'</td>';
		print '<td class="right nowraponall'.((float) $row->qty < 0 ? ' error' : '').'">'.price((float) $row->qty, 0, $langs, 0, -1, -1).$unit($row).'</td>';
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
	$colspan = (isModEnabled('productbatch') ? 7 : 6);
} else {
	print '<tr class="liste_titre"><th>'.$langs->trans('Warehouse').'</th><th>'.$langs->trans('Product').'</th><th class="right">'.$langs->trans('Stock').'</th>';
	if (isModEnabled('productbatch')) {
		print '<th class="center">'.$langs->trans('DoliDeskLots').'</th>';
	}
	print '<th></th></tr>';
	foreach ($pagerows as $row) {
		print '<tr class="oddeven'.((float) $row->qty < 0 ? ' dolidesk-negative' : '').'">';
		print '<td class="tdoverflowmax200">'.$warehouselink($row).'</td>';
		print '<td class="tdoverflowmax300">'.$productlink($row).'</td>';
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
	print '<tr class="oddeven"><td colspan="'.$colspan.'"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}
print '</table>';
print '</div>';
print dol_get_fiche_end();

print '<div class="opacitymedium margintoponly">'.$langs->trans('DoliDeskStockNote').'</div>';

llxFooter();
$db->close();
