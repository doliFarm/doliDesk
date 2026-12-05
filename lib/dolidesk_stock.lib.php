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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_stock.lib.php
 * \ingroup dolidesk
 * \brief   Stock and lots in one page, reasons of the manual movements, orders to ship
 *
 * The quantities are the ones of Dolibarr (tables of the stock and of the lots), written only by the movements.
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

/**
 * Days before the expiry of a lot to show it as "expiring" (setup, 30 by default)
 *
 * @return	int
 */
function dolideskLotExpiryDays()
{
	return max(1, getDolGlobalInt('DOLIDESK_LOT_EXPIRY_DAYS', 30));
}

/**
 * Reasons of a manual movement of stock (correction or transfer)
 *
 * @return	array<string,string>	Code => key of translation
 */
function dolideskStockReasons()
{
	return array(
		'inventory' => 'DoliDeskReasonInventory',
		'waste' => 'DoliDeskReasonWaste',
		'entryerror' => 'DoliDeskReasonEntryError',
		'sample' => 'DoliDeskReasonSample',
		'ownuse' => 'DoliDeskReasonOwnUse',
		'move' => 'DoliDeskReasonMove',
		'purchase' => 'DoliDeskReasonPurchase',
		'other' => 'DoliDeskReasonOther',
	);
}

/**
 * Whether the reason of the manual movements is mandatory (option of the setup, on by default)
 *
 * @return	bool
 */
function dolideskStockReasonOn()
{
	return isModEnabled('dolidesk') && isModEnabled('stock') && getDolGlobalString('DOLIDESK_STOCK_REASON', '1') === '1';
}

/**
 * Rows of the page "Stock and lots"
 *
 * @param	DoliDB					$db			Database handler
 * @param	string					$view		'lot', 'product' or 'warehouse'
 * @param	array<string,mixed>		$filters	warehouse (id), nature ('0' raw material, '1' manufactured), typology (code of doliDesk), search (text)
 * @return	array<int,object>					Rows (all; the page filters further and pages them)
 */
function dolideskStockRows($db, $view, $filters)
{
	$p = $db->prefix();
	$where = " WHERE e.entity IN (".getEntity('stock').") AND pr.entity IN (".getEntity('product').")";
	if (!empty($filters['warehouse'])) {
		$where .= " AND ps.fk_entrepot = ".((int) $filters['warehouse']);
	}
	if (isset($filters['nature']) && $filters['nature'] !== '') {
		$where .= " AND pr.finished = ".((int) $filters['nature']);
	}
	if (!empty($filters['typology'])) {
		$where .= " AND EXISTS (SELECT 1 FROM ".$db->prefix()."product_extrafields as pe WHERE pe.fk_object = pr.rowid AND pe.dolidesk_typology = '".$db->escape((string) $filters['typology'])."')";
	}
	$search = trim((string) ($filters['search'] ?? ''));

	if ($view == 'lot') {
		$sql = "SELECT pb.rowid as id, pb.batch, pb.qty, ps.fk_product, ps.fk_entrepot, pr.ref as pref, pr.label as plabel, pr.fk_unit, pr.tobatch,";
		$sql .= " e.ref as wref, e.lieu as wlabel, pl.rowid as lotid, pl.eatby, pl.sellby";
		$sql .= " FROM ".$p."product_batch as pb";
		$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.rowid = pb.fk_product_stock";
		$sql .= " INNER JOIN ".$p."product as pr ON pr.rowid = ps.fk_product";
		$sql .= " INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot";
		$sql .= " LEFT JOIN ".$p."product_lot as pl ON pl.fk_product = ps.fk_product AND pl.batch = pb.batch AND pl.entity IN (".getEntity('product_lot').")";
		$sql .= $where." AND pb.qty <> 0";
		if ($search !== '') {
			$sql .= natural_search(array('pr.ref', 'pr.label', 'pb.batch'), $search);
		}
		$sql .= " ORDER BY pr.label, pb.batch, e.ref";
		// Products with stock but without lots (not managed by lot): one row each, without lot
		$sql2 = "SELECT ps.rowid as id, '' as batch, ps.reel as qty, ps.fk_product, ps.fk_entrepot, pr.ref as pref, pr.label as plabel, pr.fk_unit, pr.tobatch,";
		$sql2 .= " e.ref as wref, e.lieu as wlabel, NULL as lotid, NULL as eatby, NULL as sellby";
		$sql2 .= " FROM ".$p."product_stock as ps";
		$sql2 .= " INNER JOIN ".$p."product as pr ON pr.rowid = ps.fk_product";
		$sql2 .= " INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot";
		$sql2 .= $where." AND ps.reel <> 0 AND pr.tobatch = 0";
		if ($search !== '') {
			$sql2 .= natural_search(array('pr.ref', 'pr.label'), $search);
		}
		$queries = array($sql, $sql2);
	} elseif ($view == 'product') {
		$sql = "SELECT pr.rowid as id, pr.rowid as fk_product, pr.ref as pref, pr.label as plabel, pr.fk_unit, pr.tobatch, pr.seuil_stock_alerte, pr.desiredstock,";
		$sql .= " SUM(ps.reel) as qty, COUNT(DISTINCT ps.fk_entrepot) as nbwarehouses,";
		$sql .= " (SELECT COUNT(*) FROM ".$p."product_batch as pb2 INNER JOIN ".$p."product_stock as ps2 ON ps2.rowid = pb2.fk_product_stock WHERE ps2.fk_product = pr.rowid AND pb2.qty <> 0) as nblots";
		$sql .= " FROM ".$p."product as pr";
		$sql .= " INNER JOIN ".$p."product_stock as ps ON ps.fk_product = pr.rowid";
		$sql .= " INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot";
		$sql .= $where;
		if ($search !== '') {
			$sql .= natural_search(array('pr.ref', 'pr.label'), $search);
		}
		$sql .= " GROUP BY pr.rowid, pr.ref, pr.label, pr.fk_unit, pr.tobatch, pr.seuil_stock_alerte, pr.desiredstock";
		$sql .= " HAVING SUM(ps.reel) <> 0 OR MAX(pr.seuil_stock_alerte) > 0";
		$sql .= " ORDER BY pr.label";
		// Products with an alert threshold and no stock at all are below the threshold too
		$sql2 = "SELECT pr.rowid as id, pr.rowid as fk_product, pr.ref as pref, pr.label as plabel, pr.fk_unit, pr.tobatch, pr.seuil_stock_alerte, pr.desiredstock,";
		$sql2 .= " 0 as qty, 0 as nbwarehouses, 0 as nblots FROM ".$p."product as pr";
		$sql2 .= " WHERE pr.entity IN (".getEntity('product').") AND pr.fk_product_type = 0 AND pr.tosell + pr.tobuy > 0 AND pr.seuil_stock_alerte > 0";
		$sql2 .= " AND NOT EXISTS (SELECT 1 FROM ".$p."product_stock as ps WHERE ps.fk_product = pr.rowid)";
		if (isset($filters['nature']) && $filters['nature'] !== '') {
			$sql2 .= " AND pr.finished = ".((int) $filters['nature']);
		}
		if (!empty($filters['typology'])) {
			$sql2 .= " AND EXISTS (SELECT 1 FROM ".$db->prefix()."product_extrafields as pe WHERE pe.fk_object = pr.rowid AND pe.dolidesk_typology = '".$db->escape((string) $filters['typology'])."')";
		}
		if ($search !== '') {
			$sql2 .= natural_search(array('pr.ref', 'pr.label'), $search);
		}
		$queries = array($sql);
		if (empty($filters['warehouse'])) {
			$queries[] = $sql2;
		}
	} else {
		$sql = "SELECT ps.rowid as id, ps.fk_product, ps.fk_entrepot, ps.reel as qty, pr.ref as pref, pr.label as plabel, pr.fk_unit, pr.tobatch,";
		$sql .= " e.ref as wref, e.lieu as wlabel,";
		$sql .= " (SELECT COUNT(*) FROM ".$p."product_batch as pb2 WHERE pb2.fk_product_stock = ps.rowid AND pb2.qty <> 0) as nblots";
		$sql .= " FROM ".$p."product_stock as ps";
		$sql .= " INNER JOIN ".$p."product as pr ON pr.rowid = ps.fk_product";
		$sql .= " INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot";
		$sql .= $where." AND ps.reel <> 0";
		if ($search !== '') {
			$sql .= natural_search(array('pr.ref', 'pr.label', 'e.ref', 'e.lieu'), $search);
		}
		$sql .= " ORDER BY e.ref, pr.label";
		$queries = array($sql);
	}
	$rows = array();
	foreach ($queries as $q) {
		$resql = $db->query($q);
		if (!$resql) {
			dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
			continue;
		}
		while ($obj = $db->fetch_object($resql)) {
			$rows[] = $obj;
		}
	}
	return $rows;
}

/**
 * Warehouses for the filter: open ones, each parent followed by its sub-warehouses, label "ref (place)"
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<int,string>	Id => label
 */
function dolideskWarehouseOptions($db)
{
	$all = array();
	$sql = "SELECT rowid, ref, lieu, fk_parent FROM ".$db->prefix()."entrepot";
	$sql .= " WHERE entity IN (".getEntity('stock').") AND statut > 0 ORDER BY ref";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$all[(int) $obj->rowid] = array('label' => (string) $obj->ref.((string) $obj->lieu !== '' ? ' ('.$obj->lieu.')' : ''), 'parent' => (int) $obj->fk_parent);
	}
	$out = array();
	$add = function ($parent, $level) use (&$add, &$out, $all) {
		foreach ($all as $id => $def) {
			// A sub-warehouse whose parent is closed is shown at the first level
			$top = ($parent == 0 && ($def['parent'] == 0 || !isset($all[$def['parent']])));
			if ($top || ($parent > 0 && $def['parent'] == $parent)) {
				$out[$id] = str_repeat('— ', $level).$def['label'];
				if ($level < 5) {
					$add($id, $level + 1);
				}
			}
		}
	};
	$add(0, 0);
	return $out;
}

/**
 * Origin of lots: the first entry in stock of the lot that has an origin (purchase, production, harvest...)
 *
 * @param	DoliDB										$db		Database handler
 * @param	array<int,array{0:int,1:string}>			$lots	Product and lot
 * @return	array<string,array{type:string,id:int,date:int}>	"product|lot" => origin
 */
function dolideskLotOrigins($db, $lots)
{
	$out = array();
	$byproduct = array();
	foreach ($lots as $lot) {
		if ((string) $lot[1] !== '') {
			$byproduct[(int) $lot[0]][] = "'".$db->escape((string) $lot[1])."'";
		}
	}
	foreach ($byproduct as $productid => $batches) {
		foreach (array_chunk(array_unique($batches), 200) as $chunk) {
			$sql = "SELECT sm.batch, sm.origintype, sm.fk_origin, sm.datem FROM ".$db->prefix()."stock_mouvement as sm";
			$sql .= " WHERE sm.fk_product = ".((int) $productid)." AND sm.batch IN (".implode(',', $chunk).") AND sm.value > 0";
			$sql .= " AND sm.origintype IS NOT NULL AND sm.origintype <> '' AND sm.fk_origin > 0";
			$sql .= " ORDER BY sm.datem, sm.rowid";
			$resql = $db->query($sql);
			while ($resql && ($obj = $db->fetch_object($resql))) {
				$key = $productid.'|'.$obj->batch;
				if (!isset($out[$key])) {
					$out[$key] = array('type' => (string) $obj->origintype, 'id' => (int) $obj->fk_origin, 'date' => (int) $db->jdate($obj->datem));
				}
			}
		}
	}
	return $out;
}

/**
 * Label and link of the origin of a lot
 *
 * @param	DoliDB										$db		Database handler
 * @param	Translate									$langs	Languages
 * @param	array{type:string,id:int,date:int}			$origin	Origin (dolideskLotOrigins())
 * @return	string												HTML
 */
function dolideskLotOriginHtml($db, $langs, $origin)
{
	static $cache = array();
	$key = $origin['type'].'|'.$origin['id'];
	if (isset($cache[$key])) {
		return $cache[$key];
	}
	$kinds = array('order_supplier' => 'DoliDeskOriginPurchase', 'supplier_order' => 'DoliDeskOriginPurchase', 'reception' => 'DoliDeskOriginPurchase',
		'invoice_supplier' => 'DoliDeskOriginPurchase', 'mo' => 'DoliDeskOriginProduction', 'mrp_mo' => 'DoliDeskOriginProduction');
	$kind = (isset($kinds[$origin['type']]) ? $langs->trans($kinds[$origin['type']]).' ' : '');
	$link = '';
	$object = fetchObjectByElement($origin['id'], $origin['type']);
	if (is_object($object) && !empty($object->id) && method_exists($object, 'getNomUrl')) {
		$link = $object->getNomUrl(1);
	} else {
		// The record of origin no longer exists
		$link = dol_escape_htmltag(preg_replace('/@.*$/', '', $origin['type']).' #'.$origin['id']);
	}
	$cache[$key] = $kind.$link.' <span class="opacitymedium">'.dol_print_date($origin['date'], 'day').'</span>';
	return $cache[$key];
}

/**
 * Counters of the page "Stock and lots"
 *
 * @param	DoliDB	$db		Database handler
 * @return	array{expiring:int,below:int,noorigin:int,negative:int}
 */
function dolideskStockCounters($db)
{
	$p = $db->prefix();
	$out = array('expiring' => 0, 'below' => 0, 'noorigin' => 0, 'negative' => 0);
	$limit = dol_time_plus_duree(dol_now(), dolideskLotExpiryDays(), 'd');
	$base = " FROM ".$p."product_batch as pb INNER JOIN ".$p."product_stock as ps ON ps.rowid = pb.fk_product_stock";
	$base .= " INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot AND e.entity IN (".getEntity('stock').")";
	$queries = array();
	$sql = "SELECT COUNT(*) as nb".$base." INNER JOIN ".$p."product_lot as pl ON pl.fk_product = ps.fk_product AND pl.batch = pb.batch AND pl.entity IN (".getEntity('product_lot').")";
	$sql .= " WHERE pb.qty > 0 AND ((pl.eatby IS NOT NULL AND pl.eatby <= '".$db->idate($limit)."') OR (pl.sellby IS NOT NULL AND pl.sellby <= '".$db->idate($limit)."'))";
	$queries['expiring'] = $sql;
	$sql = "SELECT COUNT(*) as nb".$base." WHERE pb.qty > 0 AND NOT EXISTS (SELECT 1 FROM ".$p."stock_mouvement as sm WHERE sm.fk_product = ps.fk_product AND sm.batch = pb.batch";
	$sql .= " AND sm.value > 0 AND sm.origintype IS NOT NULL AND sm.origintype <> '' AND sm.fk_origin > 0)";
	$queries['noorigin'] = $sql;
	$queries['negative'] = "SELECT COUNT(*) as nb FROM ".$p."product_stock as ps INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot AND e.entity IN (".getEntity('stock').") WHERE ps.reel < 0";
	$sql = "SELECT COUNT(*) as nb FROM ".$p."product as pr WHERE pr.entity IN (".getEntity('product').") AND pr.fk_product_type = 0 AND pr.seuil_stock_alerte > 0";
	$sql .= " AND COALESCE((SELECT SUM(ps.reel) FROM ".$p."product_stock as ps INNER JOIN ".$p."entrepot as e ON e.rowid = ps.fk_entrepot AND e.entity IN (".getEntity('stock').") WHERE ps.fk_product = pr.rowid), 0) < pr.seuil_stock_alerte";
	$queries['below'] = $sql;
	foreach ($queries as $code => $sql) {
		$resql = $db->query($sql);
		if ($resql && ($obj = $db->fetch_object($resql))) {
			$out[$code] = (int) $obj->nb;
		}
	}
	return $out;
}

/**
 * Customer orders to ship: validated orders with products still to ship (shipments validated or closed)
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	Current user
 * @param	string		$search	Text to search (reference, customer)
 * @return	array<int,object>	Rows: id, ref, ref_client, fk_soc, socname, date_commande, delivery_date, ordered, shipped, fk_statut
 */
function dolideskOrdersToShip($db, $user, $search = '')
{
	$p = $db->prefix();
	$rows = array();
	$sql = "SELECT c.rowid as id, c.ref, c.ref_client, c.fk_soc, s.nom as socname, c.date_commande, c.date_livraison as delivery_date, c.fk_statut,";
	$sql .= " SUM(cd.qty) as ordered,";
	$sql .= " COALESCE((SELECT SUM(ed.qty) FROM ".$p."expeditiondet as ed INNER JOIN ".$p."expedition as ex ON ex.rowid = ed.fk_expedition";
	$sql .= " WHERE ed.fk_elementdet IN (SELECT cd2.rowid FROM ".$p."commandedet as cd2 WHERE cd2.fk_commande = c.rowid) AND ex.fk_statut > 0), 0) as shipped";
	$sql .= " FROM ".$p."commande as c";
	$sql .= " INNER JOIN ".$p."societe as s ON s.rowid = c.fk_soc";
	$sql .= " INNER JOIN ".$p."commandedet as cd ON cd.fk_commande = c.rowid AND cd.product_type = 0 AND cd.fk_product > 0";
	$sql .= " WHERE c.entity IN (".getEntity('commande').") AND c.fk_statut IN (1, 2)";
	if (!$user->hasRight('societe', 'client', 'voir')) {
		$sql .= " AND EXISTS (SELECT 1 FROM ".$p."societe_commerciaux as sc WHERE sc.fk_soc = c.fk_soc AND sc.fk_user = ".((int) $user->id).")";
	}
	if (trim($search) !== '') {
		$sql .= natural_search(array('c.ref', 'c.ref_client', 's.nom'), $search);
	}
	$sql .= " GROUP BY c.rowid, c.ref, c.ref_client, c.fk_soc, s.nom, c.date_commande, c.date_livraison, c.fk_statut";
	$sql .= " ORDER BY c.date_livraison IS NULL, c.date_livraison, c.date_commande";
	$resql = $db->query($sql);
	if (!$resql) {
		dol_syslog(__FUNCTION__.' '.$db->lasterror(), LOG_ERR);
		return $rows;
	}
	while ($obj = $db->fetch_object($resql)) {
		if ((float) $obj->shipped < (float) $obj->ordered) {
			$rows[] = $obj;
		}
	}
	return $rows;
}

/**
 * Script that adds the reason to the forms of correction and transfer of stock of Dolibarr
 *
 * @param	Translate	$langs	Languages
 * @return	string				HTML
 */
function dolideskStockReasonScript($langs)
{
	$options = '<option value="">'.dol_escape_htmltag($langs->trans('DoliDeskReasonChoose')).'</option>';
	$chosen = GETPOST('dolidesk_reason', 'aZ09');
	foreach (dolideskStockReasons() as $code => $key) {
		$options .= '<option value="'.$code.'"'.($chosen == $code ? ' selected' : '').'>'.dol_escape_htmltag($langs->trans($key)).'</option>';
	}
	$html = '<tr><td><span class="fieldrequired">'.dol_escape_htmltag($langs->trans('DoliDeskReason')).'</span></td><td colspan="3"><select name="dolidesk_reason" id="dolidesk_reason" class="flat minwidth200" required>'.$options.'</select></td></tr>';
	return '<script>
jQuery(function($) {
	$("form").has("input[name=action][value=correct_stock], input[name=action][value=transfert_stock]").each(function() {
		var label = $(this).find("input[name=label]").first();
		if (!label.length || $(this).find("#dolidesk_reason").length) { return; }
		label.closest("tr").before('.json_encode($html).');
	});
});
</script>';
}
