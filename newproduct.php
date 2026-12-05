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
 * \file    htdocs/custom/dolidesk/newproduct.php
 * \ingroup dolidesk
 * \brief   Guided creation of a product: first the typology, then only the fields that fit it. The other fields stay
 *          in the card of Dolibarr ("Save and open the full card").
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
require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
dol_include_once('/dolidesk/lib/dolidesk_product.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */

// Pages of doliDesk: only with the module on
if (!isModEnabled('dolidesk')) {
	accessforbidden('Module not enabled');
}

$langs->loadLangs(array('products', 'stocks', 'productbatch', 'other', 'errors', 'dolidesk@dolidesk'));

$typologies = dolideskTypologies();
$typology = GETPOST('typology', 'aZ09');
if (!isset($typologies[$typology])) {
	$typology = '';
}
// Products and services have their own permissions in Dolibarr
$canproduct = (isModEnabled('product') && $user->hasRight('produit', 'creer'));
$canservice = (isModEnabled('service') && $user->hasRight('service', 'creer'));
if (!$canproduct && !$canservice) {
	accessforbidden();
}
foreach (array_keys($typologies) as $code) {
	if (($code == 'service' && !$canservice) || ($code != 'service' && !$canproduct)) {
		unset($typologies[$code]);
	}
}
if ($typology !== '' && !isset($typologies[$typology])) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$v = array();
foreach (array('ref', 'label', 'description', 'price', 'tva_tx', 'seuil_stock_alerte', 'desiredstock') as $field) {
	$v[$field] = trim(GETPOST($field, $field == 'description' ? 'restricthtml' : 'alphanohtml'));
}
$fkunit = GETPOSTINT('fk_unit');
$fkwarehouse = GETPOSTINT('fk_default_warehouse');
$defaults = dolideskTypologyDefaults($typology !== '' ? $typology : 'finished');
$tosell = ($action ? GETPOSTINT('tosell') : $defaults['tosell']);
$tobuy = ($action ? GETPOSTINT('tobuy') : $defaults['tobuy']);
$batch = ($action ? GETPOSTINT('status_batch') : $defaults['batch']);

$extrafields = new ExtraFields($db);
$extrafields->fetch_name_optionals_label('product');
$hastypology = isset($extrafields->attributes['product']['label']['dolidesk_typology']);

// Numbering of the references of Dolibarr: free or automatic
$modcode = null;
$module = getDolGlobalString('PRODUCT_CODEPRODUCT_ADDON', 'mod_codeproduct_leopard');
if (substr($module, -4) == '.php') {
	$module = substr($module, 0, -4);
}
if (dol_include_once('/core/modules/product/'.$module.'.php') && class_exists($module)) {
	$modcode = new $module();
}
$refauto = (is_object($modcode) && !empty($modcode->code_auto));


/*
 * Actions
 */

if (GETPOST('cancel', 'alpha')) {
	header('Location: '.dol_buildpath('/dolidesk/stock.php', 1));
	exit;
}

if ($action == 'add' && $typology !== '') {
	$error = 0;
	$type = $defaults['type'];
	$object = new Product($db);
	$object->type = $type;
	if ($v['label'] === '') {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('Label')), null, 'errors');
		$error++;
	}
	$ref = $v['ref'];
	if ($ref === '' && $refauto) {
		$ref = (string) $modcode->getNextValue($object, $type);
	}
	if ($ref === '') {
		setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('Ref')), null, 'errors');
		$error++;
	}
	if (!$error) {
		$object->entity = $conf->entity;
		$object->ref = $ref;
		$object->label = $v['label'];
		$object->description = $v['description'];
		$object->status = $tosell ? 1 : 0;
		$object->status_buy = $tobuy ? 1 : 0;
		$object->price_base_type = 'HT';
		$object->price = (float) price2num($v['price'] !== '' ? $v['price'] : 0, 'MU');
		$object->price_min = 0;
		$vat = $v['tva_tx'];
		$object->default_vat_code = (preg_match('/\((.*)\)/', $vat, $reg) ? $reg[1] : null);
		$object->tva_tx = (float) price2num(preg_replace('/\s*\(.*\)/', '', $vat));
		$object->fk_unit = ($fkunit > 0 ? $fkunit : null);
		if ($type == Product::TYPE_PRODUCT) {
			$object->finished = $defaults['finished'];
			$object->status_batch = ($batch && isModEnabled('productbatch') && isModEnabled('stock')) ? 1 : 0;
			$object->seuil_stock_alerte = (float) price2num($v['seuil_stock_alerte'] !== '' ? $v['seuil_stock_alerte'] : 0);
			$object->desiredstock = (float) price2num($v['desiredstock'] !== '' ? $v['desiredstock'] : 0);
			$object->fk_default_warehouse = ($fkwarehouse > 0 ? $fkwarehouse : 0);
		}
		if ($hastypology) {
			$object->array_options['options_dolidesk_typology'] = $typology;
		}
		$id = $object->create($user);
		if ($id > 0) {
			setEventMessages($langs->trans('DoliDeskProductAdded', $object->ref), null, 'mesgs');
			if (GETPOST('saveanother', 'alpha') !== '') {
				header('Location: '.dol_buildpath('/dolidesk/newproduct.php', 1).'?typology='.urlencode($typology));
			} else {
				header('Location: '.DOL_URL_ROOT.'/product/card.php?id='.((int) $id).(GETPOST('saveopen', 'alpha') !== '' ? '&action=edit&token='.newToken() : ''));
			}
			exit;
		}
		setEventMessages($object->error == 'ErrorProductAlreadyExists' ? $langs->trans('ErrorProductAlreadyExists', $object->ref) : $langs->trans($object->error), $object->errors, 'errors');
	}
}


/*
 * View
 */

$form = new Form($db);
$formproduct = new FormProduct($db);
$title = $langs->trans('DoliDeskNewProduct');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolidesk page-newproduct');

$linkback = '<a href="'.dol_buildpath('/dolidesk/stock.php', 1).'">'.img_picto('', 'back', 'class="pictofixedwidth"').$langs->trans('DoliDeskBackToStock').'</a>';
print load_fiche_titre($title, $linkback, 'product');

print '<style>
.dolidesk-typologies { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 8px 0 16px; }
.dolidesk-typology { display: block; border: 1px solid var(--colortopbordertitle1, #ccc); border-radius: 8px; padding: 10px 14px; cursor: pointer; }
.dolidesk-typology input { margin-right: 6px; }
.dolidesk-typology.selected { box-shadow: 0 0 0 2px var(--colortextlink, #0a66c2) inset; }
.dolidesk-typology .help { display: block; margin-top: 4px; }
</style>';

print '<form method="POST" id="dolidesk-newproduct" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="add">';

// 1. Typology
print load_fiche_titre('1. '.$langs->trans('DoliDeskWhatIsIt'), '', '');
print '<div class="dolidesk-typologies">';
foreach ($typologies as $code => $def) {
	$def2 = dolideskTypologyDefaults($code);
	print '<label class="dolidesk-typology'.($typology === $code ? ' selected' : '').'" data-type="'.$def2['type'].'" data-tosell="'.$def2['tosell'].'" data-tobuy="'.$def2['tobuy'].'" data-batch="'.$def2['batch'].'">';
	print '<input type="radio" name="typology" value="'.$code.'"'.($typology === $code ? ' checked' : '').' required>';
	print '<span class="fa '.$def[2].' pictofixedwidth"></span><strong>'.$langs->trans($def[0]).'</strong>';
	print '<span class="help opacitymedium small">'.$langs->trans($def[1]).'</span>';
	print '</label>';
}
print '</div>';

// 2. Data that fit the typology
print load_fiche_titre('2. '.$langs->trans('DoliDeskStepData'), '', '');
print '<table class="border centpercent tableforfieldcreate">';
print '<tr><td class="titlefieldcreate'.($refauto ? '' : ' fieldrequired').'"><label for="ref">'.$langs->trans('Ref').'</label></td><td>';
print '<input type="text" class="maxwidth200" name="ref" id="ref" maxlength="128" value="'.dol_escape_htmltag($v['ref']).'"'.($refauto ? ' placeholder="'.dol_escape_htmltag($langs->trans('DoliDeskRefAuto')).'"' : '').'></td></tr>';
print '<tr><td class="titlefieldcreate fieldrequired"><label for="label">'.$langs->trans('Label').'</label></td><td><input type="text" class="minwidth300" name="label" id="label" value="'.dol_escape_htmltag($v['label']).'"></td></tr>';
print '<tr><td class="titlefieldcreate tdtop"><label for="description">'.$langs->trans('Description').'</label></td><td><textarea name="description" id="description" class="quatrevingtpercent" rows="2">'.dol_escape_htmltag($v['description']).'</textarea></td></tr>';
if (getDolGlobalString('PRODUCT_USE_UNITS')) {
	print '<tr><td class="titlefieldcreate">'.$langs->trans('DefaultUnitToShow').'</td><td>'.$form->selectUnits($fkunit, 'fk_unit', 1).'</td></tr>';
}
print '<tr><td class="titlefieldcreate">'.$langs->trans('DoliDeskUse').'</td><td>';
print '<label class="marginrightonly"><input type="checkbox" name="tosell" id="tosell" value="1"'.($tosell ? ' checked' : '').'> '.$langs->trans('ProductStatusOnSell').'</label> ';
print '<label><input type="checkbox" name="tobuy" id="tobuy" value="1"'.($tobuy ? ' checked' : '').'> '.$langs->trans('ProductStatusOnBuy').'</label>';
print '</td></tr>';
print '<tr class="dolidesk-sell"><td class="titlefieldcreate"><label for="price">'.$langs->trans('SellingPrice').'</label></td><td>';
print '<input type="text" class="maxwidth100" name="price" id="price" value="'.dol_escape_htmltag($v['price']).'"> '.$langs->trans('HT').' &nbsp; ';
print $langs->trans('VATRate').' '.$form->load_tva('tva_tx', $v['tva_tx'] !== '' ? $v['tva_tx'] : -1, $mysoc, $mysoc, 0, 0, '', false, 1);
print '</td></tr>';
if (isModEnabled('stock')) {
	if (isModEnabled('productbatch')) {
		print '<tr class="dolidesk-stock"><td class="titlefieldcreate">'.$langs->trans('ManageLotSerial').'</td><td><label><input type="checkbox" name="status_batch" id="status_batch" value="1"'.($batch ? ' checked' : '').'> '.$langs->trans('DoliDeskBatchHelp').'</label></td></tr>';
	}
	print '<tr class="dolidesk-stock"><td class="titlefieldcreate">'.$langs->trans('DefaultWarehouse').'</td><td>'.$formproduct->selectWarehouses($fkwarehouse ?: '', 'fk_default_warehouse', 'warehouseopen', 1, 0, 0, '', 0, 0, array(), 'minwidth200').'</td></tr>';
	print '<tr class="dolidesk-stock"><td class="titlefieldcreate"><label for="seuil_stock_alerte">'.$langs->trans('StockLimit').'</label></td><td>';
	print '<input type="text" class="maxwidth75" name="seuil_stock_alerte" id="seuil_stock_alerte" value="'.dol_escape_htmltag($v['seuil_stock_alerte']).'"> &nbsp; ';
	print '<label for="desiredstock">'.$langs->trans('DesiredStock').'</label> <input type="text" class="maxwidth75" name="desiredstock" id="desiredstock" value="'.dol_escape_htmltag($v['desiredstock']).'">';
	print '<div class="opacitymedium small">'.$langs->trans('DoliDeskStockLimitHelp').'</div></td></tr>';
}
print '</table>';
print '<div class="opacitymedium small">'.$langs->trans('DoliDeskNewProductHelp').'</div>';

print '<div class="center margintoponly">';
print '<input type="submit" class="button button-save" name="save" value="'.dol_escape_htmltag($langs->trans('Save')).'"> ';
print '<input type="submit" class="button" name="saveanother" value="'.dol_escape_htmltag($langs->trans('DoliDeskSaveAndAddAnother')).'"> ';
print '<input type="submit" class="button" name="saveopen" value="'.dol_escape_htmltag($langs->trans('DoliDeskSaveAndOpen')).'"> ';
print '<input type="submit" class="button button-cancel" name="cancel" value="'.dol_escape_htmltag($langs->trans('Cancel')).'" formnovalidate>';
print '</div>';
print '</form>';

// Script: the choice of the typology sets the defaults and shows only the rows that fit it
print '<script>
jQuery(function($) {
	var touched = '.json_encode($action !== '').';
	function apply(card, setdefaults) {
		$(".dolidesk-typology").removeClass("selected");
		if (!card.length) { $(".dolidesk-stock, .dolidesk-sell").show(); return; }
		card.addClass("selected");
		var service = (card.data("type") == 1);
		$(".dolidesk-stock").toggle(!service);
		if (setdefaults) {
			$("#tosell").prop("checked", card.data("tosell") == 1);
			$("#tobuy").prop("checked", card.data("tobuy") == 1);
			$("#status_batch").prop("checked", card.data("batch") == 1);
		}
		$(".dolidesk-sell").toggle($("#tosell").is(":checked"));
	}
	$("input[name=typology]").on("change", function() { apply($(this).closest(".dolidesk-typology"), true); });
	$("#tosell").on("change", function() { $(".dolidesk-sell").toggle($(this).is(":checked")); });
	apply($("input[name=typology]:checked").closest(".dolidesk-typology"), !touched);
});
</script>';

llxFooter();
$db->close();
