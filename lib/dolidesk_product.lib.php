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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_product.lib.php
 * \ingroup dolidesk
 * \brief   Typology of the products: what a product is (input, raw material, semi-finished, finished, packaging,
 *          service), the default values of a new product and the fields of the card of Dolibarr folded under
 *          "Advanced data".
 */

/**
 * Typologies of the products, in the order of the choice: code => array(label key, help key, picto)
 *
 * @return array<string,array{0:string,1:string,2:string}>
 */
function dolideskTypologies()
{
	return array(
		'input' => array('DoliDeskTypologyInput', 'DoliDeskTypologyInputHelp', 'fa-flask'),
		'raw' => array('DoliDeskTypologyRaw', 'DoliDeskTypologyRawHelp', 'fa-seedling'),
		'semi' => array('DoliDeskTypologySemi', 'DoliDeskTypologySemiHelp', 'fa-cogs'),
		'finished' => array('DoliDeskTypologyFinished', 'DoliDeskTypologyFinishedHelp', 'fa-wine-bottle'),
		'packaging' => array('DoliDeskTypologyPackaging', 'DoliDeskTypologyPackagingHelp', 'fa-box-open'),
		'service' => array('DoliDeskTypologyService', 'DoliDeskTypologyServiceHelp', 'fa-concierge-bell'),
	);
}

/**
 * Simple card of the products (guided creation, folding of the card of Dolibarr): on by default
 *
 * @return bool
 */
function dolideskSimpleProductOn()
{
	return (getDolGlobalString('DOLIDESK_SIMPLE_PRODUCT', '1') === '1');
}

/**
 * Default values of a new product of a typology
 *
 * @param	string	$typology	Code of the typology
 * @return	array{type:int,tosell:int,tobuy:int,finished:int,batch:int}
 */
function dolideskTypologyDefaults($typology)
{
	$defaults = array(
		'input' => array('type' => 0, 'tosell' => 0, 'tobuy' => 1, 'finished' => 0, 'batch' => 1),
		'raw' => array('type' => 0, 'tosell' => 1, 'tobuy' => 0, 'finished' => 0, 'batch' => 1),
		'semi' => array('type' => 0, 'tosell' => 0, 'tobuy' => 0, 'finished' => 1, 'batch' => 1),
		'finished' => array('type' => 0, 'tosell' => 1, 'tobuy' => 0, 'finished' => 1, 'batch' => 1),
		'packaging' => array('type' => 0, 'tosell' => 0, 'tobuy' => 1, 'finished' => 0, 'batch' => 0),
		'service' => array('type' => 1, 'tosell' => 1, 'tobuy' => 0, 'finished' => -1, 'batch' => 0),
	);
	return $defaults[$typology] ?? $defaults['finished'];
}

/**
 * Fields of the card of Dolibarr folded under "Advanced data" for every typology: customs, accounting, sizes,
 * barcode, url and the other fields that a farm rarely fills
 *
 * @return string[]	Names of the inputs
 */
function dolideskAdvancedProductFields()
{
	return array(
		'customcode', 'country_id', 'state_id',
		'accountancy_code_sell', 'accountancy_code_sell_intra', 'accountancy_code_sell_export',
		'accountancy_code_buy', 'accountancy_code_buy_intra', 'accountancy_code_buy_export',
		'net_measure', 'weight', 'size', 'sizewidth', 'sizeheight', 'surface', 'volume',
		'url', 'barcode', 'barcode_type_code', 'mandatoryperiod', 'qc_frequency', 'lifetime', 'batch_mask', 'price_min',
	);
}

/**
 * Fields folded by typology, added by other modules with the hook dolideskProductFields (context dolideskproduct):
 * $this->results['fold'] = array(<typology> => array(<names of the inputs>))
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<string,string[]>
 */
function dolideskTypologyFoldFields($db)
{
	$hm = new HookManager($db);
	$hm->initHooks(array('dolideskproduct'));
	$parameters = array('typologies' => array_keys(dolideskTypologies()));
	$object = null;
	$action = '';
	$hm->executeHooks('dolideskProductFields', $parameters, $object, $action);
	$fold = array();
	foreach ((array) ($hm->resArray['fold'] ?? array()) as $typology => $names) {
		$fold[(string) $typology] = array_values(array_unique(array_map('strval', (array) $names)));
	}
	return $fold;
}

/**
 * Script of the card of Dolibarr (create and edit): the rows of the advanced fields, and of the fields of other modules
 * that do not fit the typology chosen, are folded under a link "Advanced data (n)" at the end of their table. The fields
 * stay in the form, so their values are kept.
 *
 * @param	Translate				$langs		Languages
 * @param	array<string,string[]>	$fold		Fields folded by typology
 * @return	string							HTML script
 */
function dolideskProductFoldScript($langs, $fold)
{
	$labels = array('show' => $langs->trans('DoliDeskShowAdvanced'), 'hide' => $langs->trans('DoliDeskHideAdvanced'));
	return '<script>
jQuery(function($) {
	var always = '.json_encode(dolideskAdvancedProductFields()).';
	var bytype = '.json_encode((object) $fold).';
	var labels = '.json_encode($labels).';
	var form = $("form").has("input[name=action][value=add], input[name=action][value=update]").filter(function() { return $(this).find("input[name=label]").length > 0; }).first();
	if (!form.length) { return; }
	function rowOf(name) {
		var el = form.find("[name=\'" + name + "\']");
		return el.length ? el.first().closest("tr") : $();
	}
	function apply() {
		var typology = form.find("[name=options_dolidesk_typology]").val() || "";
		var names = always.concat(bytype[typology] || []);
		form.find("tr.dolidesk-folded").removeClass("dolidesk-folded").show();
		form.find("tr.dolidesk-advtoggle").remove();
		var tables = [];
		$.each(names, function(i, name) {
			var tr = rowOf(name);
			if (!tr.length || tr.hasClass("dolidesk-folded")) { return; }
			tr.addClass("dolidesk-folded").hide();
			var table = tr.closest("table")[0];
			if (tables.indexOf(table) < 0) { tables.push(table); }
		});
		$.each(tables, function(i, table) {
			var rows = $(table).find("tr.dolidesk-folded");
			var link = $("<a href=\"#\">").text(labels.show + " (" + rows.length + ")");
			link.on("click", function(e) {
				e.preventDefault();
				var open = rows.first().is(":visible");
				rows.toggle(!open);
				link.text((open ? labels.show : labels.hide) + " (" + rows.length + ")");
			});
			var cols = Math.max(1, $(table).find("tr").first().children().length);
			$(table).children("tbody").length ? $(table).children("tbody").last().append($("<tr class=\"dolidesk-advtoggle\">").append($("<td colspan=\"" + cols + "\">").append(link))) : $(table).append($("<tr class=\"dolidesk-advtoggle\">").append($("<td colspan=\"" + cols + "\">").append(link)));
		});
	}
	apply();
	form.on("change", "[name=options_dolidesk_typology]", apply);
});
</script>';
}
