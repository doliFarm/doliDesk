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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_card.lib.php
 * \ingroup dolidesk
 * \brief   Simple card of a contact (company, organisation or person): links, side boxes, shared contacts
 */

/**
 * Whether the simple card is on (option of the setup, on by default)
 *
 * @return	bool
 */
function dolideskSimpleCardOn()
{
	return isModEnabled('dolidesk') && getDolGlobalString('DOLIDESK_SIMPLE_CARD', '1') === '1';
}

/**
 * Url of the card of a contact: the simple card when it is on, else the card of Dolibarr
 *
 * @param	string	$kind	'c' company or organisation, 'p' person
 * @param	int		$id		Id of the third party or of the contact
 * @return	string			Url
 */
function dolideskCardUrl($kind, $id)
{
	if (dolideskSimpleCardOn()) {
		return dol_buildpath('/dolidesk/card.php', 1).'?'.($kind == 'c' ? 'socid' : 'id').'='.((int) $id);
	}
	return DOL_URL_ROOT.($kind == 'c' ? '/societe/card.php?socid=' : '/contact/card.php?id=').((int) $id);
}

/**
 * Link with picto to the card of a contact
 *
 * @param	string	$kind	'c' or 'p'
 * @param	int		$id		Id
 * @param	string	$label	Name shown
 * @return	string			HTML
 */
function dolideskCardLink($kind, $id, $label)
{
	return '<a href="'.dol_escape_htmltag(dolideskCardUrl($kind, $id)).'">'.img_picto('', ($kind == 'c' ? 'company' : 'contact'), 'class="pictofixedwidth"').dol_escape_htmltag($label).'</a>';
}

/**
 * One box of the side column
 *
 * @param	string											$title	Title
 * @param	string											$picto	Picto
 * @param	array<int,array{label:string,url?:string,value?:string}>	$lines	Lines
 * @return	string													HTML
 */
function dolideskCardBox($title, $picto, $lines)
{
	$out = '<div class="div-table-responsive-no-min dolidesk-box">';
	$out .= '<table class="noborder centpercent">';
	$out .= '<tr class="liste_titre"><th colspan="2">'.img_picto('', $picto, 'class="pictofixedwidth"').dol_escape_htmltag($title).'</th></tr>';
	foreach ($lines as $line) {
		$label = (empty($line['url']) ? dol_escape_htmltag($line['label']) : '<a href="'.dol_escape_htmltag($line['url']).'">'.dol_escape_htmltag($line['label']).'</a>');
		$out .= '<tr class="oddeven"><td>'.$label.'</td><td class="right nowraponall">'.($line['value'] ?? '').'</td></tr>';
	}
	if (empty($lines)) {
		$out .= '<tr class="oddeven"><td colspan="2"><span class="opacitymedium">'.dol_escape_htmltag($GLOBALS['langs']->trans('None')).'</span></td></tr>';
	}
	$out .= '</table></div>';
	return $out;
}

/**
 * Commercial box: open orders, invoices to collect, supplier invoices to pay, documents
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	Current user
 * @param	Translate	$langs	Languages
 * @param	Societe		$soc	Third party
 * @return	array<int,array{label:string,url?:string,value?:string}>
 */
function dolideskCardCommercial($db, $user, $langs, $soc)
{
	global $conf;

	$lines = array();
	$socid = (int) $soc->id;
	$count = function ($sql) use ($db) {
		$resql = $db->query($sql);
		$obj = ($resql ? $db->fetch_object($resql) : null);
		return array((int) ($obj->nb ?? 0), (float) ($obj->amount ?? 0));
	};
	if (isModEnabled('propal') && $user->hasRight('propal', 'read') && $soc->client) {
		list($nb) = $count("SELECT COUNT(*) as nb FROM ".$db->prefix()."propal WHERE fk_soc = ".$socid." AND fk_statut = 1 AND entity IN (".getEntity('propal').")");
		$lines[] = array('label' => $langs->trans('DoliDeskOpenProposals'), 'url' => DOL_URL_ROOT.'/comm/propal/list.php?socid='.$socid.'&search_status=1', 'value' => (string) $nb);
	}
	if (isModEnabled('order') && $user->hasRight('commande', 'lire') && $soc->client) {
		list($nb) = $count("SELECT COUNT(*) as nb FROM ".$db->prefix()."commande WHERE fk_soc = ".$socid." AND fk_statut IN (1, 2) AND entity IN (".getEntity('commande').")");
		$lines[] = array('label' => $langs->trans('DoliDeskOpenOrders'), 'url' => DOL_URL_ROOT.'/commande/list.php?socid='.$socid.'&search_status=-2', 'value' => (string) $nb);
	}
	if (isModEnabled('invoice') && $user->hasRight('facture', 'lire') && $soc->client) {
		list($nb, $amount) = $count("SELECT COUNT(*) as nb, SUM(total_ttc) as amount FROM ".$db->prefix()."facture WHERE fk_soc = ".$socid." AND fk_statut = 1 AND paye = 0 AND entity IN (".getEntity('invoice').")");
		$lines[] = array('label' => $langs->trans('DoliDeskInvoicesToCollect'), 'url' => DOL_URL_ROOT.'/compta/facture/list.php?socid='.$socid.'&search_status=1', 'value' => $nb.($nb ? ' · '.price($amount, 0, $langs, 1, -1, -1, $conf->currency) : ''));
	}
	if (isModEnabled('supplier_invoice') && $user->hasRight('fournisseur', 'facture', 'lire') && $soc->fournisseur) {
		list($nb, $amount) = $count("SELECT COUNT(*) as nb, SUM(total_ttc) as amount FROM ".$db->prefix()."facture_fourn WHERE fk_soc = ".$socid." AND fk_statut = 1 AND paye = 0 AND entity IN (".getEntity('facture_fourn').")");
		$lines[] = array('label' => $langs->trans('DoliDeskSupplierInvoicesToPay'), 'url' => DOL_URL_ROOT.'/fourn/facture/list.php?socid='.$socid.'&search_status=1', 'value' => $nb.($nb ? ' · '.price($amount, 0, $langs, 1, -1, -1, $conf->currency) : ''));
	}
	// Documents of the third party
	$dir = ($conf->societe->multidir_output[$soc->entity ?: $conf->entity] ?? '').'/'.$socid;
	$nbfiles = 0;
	if (is_dir($dir)) {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$nbfiles = count(dol_dir_list($dir, 'files', 0, '', '(\.meta|_preview.*\.png)$'));
	}
	$lines[] = array('label' => $langs->trans('Documents'), 'url' => DOL_URL_ROOT.'/societe/document.php?socid='.$socid, 'value' => (string) $nbfiles);
	return $lines;
}

/**
 * Last events of the agenda of a third party or of a person
 *
 * @param	DoliDB		$db			Database handler
 * @param	User		$user		Current user
 * @param	int			$socid		Id of the third party (0 for a person)
 * @param	int			$contactid	Id of the person (0 for a third party)
 * @param	int			$limit		Number of events
 * @return	array<int,array{label:string,url?:string,value?:string}>
 */
function dolideskCardActivities($db, $user, $socid, $contactid, $limit = 5)
{
	$lines = array();
	if (!isModEnabled('agenda') || !$user->hasRight('agenda', 'myactions', 'read')) {
		return $lines;
	}
	$sql = "SELECT a.id, a.label, a.datep FROM ".$db->prefix()."actioncomm as a";
	$sql .= " WHERE a.entity IN (".getEntity('agenda').")";
	if ($socid > 0) {
		$sql .= " AND a.fk_soc = ".((int) $socid);
	} else {
		$sql .= " AND (a.fk_contact = ".((int) $contactid)." OR EXISTS (SELECT 1 FROM ".$db->prefix()."actioncomm_resources as r WHERE r.fk_actioncomm = a.id AND r.element_type = 'socpeople' AND r.fk_element = ".((int) $contactid)."))";
	}
	if (!$user->hasRight('agenda', 'allactions', 'read')) {
		$sql .= " AND (a.fk_user_author = ".((int) $user->id)." OR a.fk_user_action = ".((int) $user->id).")";
	}
	$sql .= " ORDER BY a.datep DESC".$db->plimit($limit);
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$lines[] = array('label' => (string) $obj->label, 'url' => DOL_URL_ROOT.'/comm/action/card.php?id='.((int) $obj->id), 'value' => dol_print_date($db->jdate($obj->datep), 'day'));
	}
	return $lines;
}

/**
 * Other companies where people appear as contacts (table of the contacts shared between third parties)
 *
 * @param	DoliDB	$db			Database handler
 * @param	int[]	$contactids	Ids of the people
 * @param	int		$exceptsocid	Company not to list (the one of the card)
 * @return	array<int,array<int,array{id:int,name:string}>>	Id of the person => companies
 */
function dolideskCardOtherCompanies($db, $contactids, $exceptsocid = 0)
{
	$out = array();
	$contactids = array_values(array_filter(array_map('intval', $contactids)));
	if (empty($contactids)) {
		return $out;
	}
	$sql = "SELECT sc.fk_socpeople, s.rowid, s.nom FROM ".$db->prefix()."societe_contacts as sc";
	$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = sc.fk_soc";
	$sql .= " WHERE sc.fk_socpeople IN (".implode(',', $contactids).") AND sc.fk_soc <> ".((int) $exceptsocid);
	$sql .= " AND s.entity IN (".getEntity('societe').") ORDER BY s.nom";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[(int) $obj->fk_socpeople][(int) $obj->rowid] = array('id' => (int) $obj->rowid, 'name' => (string) $obj->nom);
	}
	return $out;
}

/**
 * People of other companies linked to a company as contacts (table of the contacts shared between third parties)
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$socid	Id of the company
 * @return	array<int,object>	Rows with rowid, firstname, lastname, poste, email, phone, phone_mobile, fk_soc, socname
 */
function dolideskCardSharedPeople($db, $socid)
{
	$out = array();
	$sql = "SELECT p.rowid, p.firstname, p.lastname, p.poste, p.email, p.phone, p.phone_mobile, p.fk_soc, s.nom as socname";
	$sql .= " FROM ".$db->prefix()."societe_contacts as sc";
	$sql .= " INNER JOIN ".$db->prefix()."socpeople as p ON p.rowid = sc.fk_socpeople";
	$sql .= " LEFT JOIN ".$db->prefix()."societe as s ON s.rowid = p.fk_soc";
	$sql .= " WHERE sc.fk_soc = ".((int) $socid)." AND (p.fk_soc IS NULL OR p.fk_soc <> ".((int) $socid).") AND p.statut = 1";
	$sql .= " ORDER BY p.lastname, p.firstname";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[] = $obj;
	}
	return $out;
}

/**
 * Role chip of the header, with the link to remove it
 *
 * @param	string	$label	Label
 * @param	string	$delurl	Url to remove the role ('' when it cannot be removed)
 * @param	string	$css	Class of the badge
 * @return	string			HTML
 */
function dolideskCardChip($label, $delurl = '', $css = 'badge-status4')
{
	$out = '<span class="badge '.$css.' marginrightonly dolidesk-chip">'.dol_escape_htmltag($label);
	if ($delurl !== '') {
		$out .= ' <a href="'.dol_escape_htmltag($delurl).'" class="dolidesk-chip-del" title="'.dol_escape_htmltag($GLOBALS['langs']->trans('Delete')).'">&times;</a>';
	}
	return $out.'</span>';
}
