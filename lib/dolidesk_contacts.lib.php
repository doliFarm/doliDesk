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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_contacts.lib.php
 * \ingroup dolidesk
 * \brief   One list of third parties (companies, organisations) and contacts (people): query, roles, data to complete
 *
 * The list reads the standard tables of Dolibarr (llx_societe, llx_socpeople) with the same rules of their lists: entity,
 * third parties of the sales representative when the user cannot see all of them, private contacts of other users hidden.
 */

/**
 * Data to complete that the list can show and filter
 *
 * @return	array<string,string>	Code => translation key
 */
function dolideskContactIssues()
{
	return array(
		'vat' => 'DoliDeskIssueVat',
		'pec' => 'DoliDeskIssuePec',
		'referent' => 'DoliDeskIssueReferent',
		'reach' => 'DoliDeskIssueReach',
		'duplicate' => 'DoliDeskIssueDuplicate',
	);
}

/**
 * Categories usable as roles: customers/prospects (type 2), suppliers (type 1), contacts (type 4)
 *
 * @param	DoliDB	$db		Database handler
 * @return	array<int,array{label:string,type:int}>	Id => label and type
 */
function dolideskContactCategories($db)
{
	$out = array();
	if (!isModEnabled('category')) {
		return $out;
	}
	$sql = "SELECT rowid, label, type FROM ".$db->prefix()."categorie";
	$sql .= " WHERE type IN (1, 2, 4) AND entity IN (".getEntity('category').")";
	$sql .= " ORDER BY type, label";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[(int) $obj->rowid] = array('label' => (string) $obj->label, 'type' => (int) $obj->type);
	}
	return $out;
}

/**
 * Query of the list: union of the third parties and of the contacts, with the same columns
 *
 * Columns: kind ('c' company, 'p' person), id, name, firstname, alias, vat, cf, email, phone, town, job, socid, socname,
 * client, fournisseur, active, updated, iss_vat, iss_pec, iss_referent, iss_reach, iss_duplicate.
 *
 * @param	DoliDB					$db			Database handler
 * @param	User					$user		Current user
 * @param	array<string,mixed>		$filters	search_all, type (company|person), role, sale (user id), town, issue, status (active|all)
 * @param	array<string,array{label:string,socids:int[]}>	$hookroles	Roles added by other modules (third parties only)
 * @return	string									SQL without ORDER BY, '' when the user can see nothing
 */
function dolideskContactsSql($db, $user, $filters, $hookroles = array())
{
	$withcompanies = $user->hasRight('societe', 'lire') && ($filters['type'] ?? '') !== 'person';
	$withpeople = $user->hasRight('societe', 'contact', 'lire') && ($filters['type'] ?? '') !== 'company';
	$seeall = $user->hasRight('societe', 'client', 'voir');
	$extsocid = (int) $user->socid;
	$search = trim((string) ($filters['search_all'] ?? ''));
	$role = (string) ($filters['role'] ?? '');
	$sale = (int) ($filters['sale'] ?? 0);
	$town = trim((string) ($filters['town'] ?? ''));
	$issue = (string) ($filters['issue'] ?? '');
	$onlyactive = (($filters['status'] ?? 'active') !== 'all');
	$prefix = $db->prefix();

	// Role filter: flags and categories of third parties apply to companies, categories of contacts to people
	$rolecompany = '';
	$roleperson = '';
	if ($role !== '') {
		$rolecompany = ' AND 1 = 0';
		$roleperson = ' AND 1 = 0';
		if ($role == 'customer') {
			$rolecompany = ' AND s.client IN (1, 3)';
		} elseif ($role == 'prospect') {
			$rolecompany = ' AND s.client IN (2, 3)';
		} elseif ($role == 'supplier') {
			$rolecompany = ' AND s.fournisseur = 1';
		} elseif (preg_match('/^cat_(\d+)$/', $role, $reg)) {
			// One role per name: the tags with the same name in the trees of customers, suppliers and contacts
			$categories = dolideskContactCategories($db);
			$catid = (int) $reg[1];
			if (isset($categories[$catid])) {
				$name = dol_strtolower(trim($categories[$catid]['label']));
				$bytype = array(1 => array(), 2 => array(), 4 => array());
				foreach ($categories as $id => $def) {
					if (dol_strtolower(trim($def['label'])) === $name) {
						$bytype[$def['type']][] = (int) $id;
					}
				}
				$exists = array();
				if (!empty($bytype[2])) {
					$exists[] = "EXISTS (SELECT 1 FROM ".$prefix."categorie_societe as cs WHERE cs.fk_soc = s.rowid AND cs.fk_categorie IN (".implode(',', $bytype[2])."))";
				}
				if (!empty($bytype[1])) {
					$exists[] = "EXISTS (SELECT 1 FROM ".$prefix."categorie_fournisseur as cf WHERE cf.fk_soc = s.rowid AND cf.fk_categorie IN (".implode(',', $bytype[1])."))";
				}
				if (!empty($exists)) {
					$rolecompany = ' AND ('.implode(' OR ', $exists).')';
				}
				if (!empty($bytype[4])) {
					$roleperson = " AND EXISTS (SELECT 1 FROM ".$prefix."categorie_contact as cc WHERE cc.fk_socpeople = p.rowid AND cc.fk_categorie IN (".implode(',', $bytype[4])."))";
				}
			}
		} elseif (preg_match('/^hook_([a-z0-9_]+)$/', $role, $reg) && isset($hookroles[$reg[1]])) {
			$ids = array_map('intval', (array) $hookroles[$reg[1]]['socids']);
			$rolecompany = ' AND s.rowid IN ('.(empty($ids) ? '0' : implode(',', $ids)).')';
		}
	}

	$parts = array();
	if ($withcompanies) {
		$haspec = false;
		$resql = $db->DDLDescTable($prefix.'societe_extrafields', 'dolidesk_pec');
		if ($resql && $db->num_rows($resql) > 0) {
			$haspec = true;
		}
		$notprivate = "COALESCE(t.code, '') <> 'TE_PRIVATE'";
		$sql = "SELECT 'c' as kind, s.rowid as id, s.nom as name, '' as firstname, s.name_alias as alias, s.tva_intra as vat, s.idprof4 as cf,";
		$sql .= " s.email as email, COALESCE(NULLIF(s.phone, ''), s.phone_mobile) as phone, s.town as town, '' as job, s.rowid as socid, '' as socname,";
		$sql .= " s.client as client, s.fournisseur as fournisseur, s.status as active, s.tms as updated,";
		$sql .= " CASE WHEN COALESCE(s.tva_intra, '') = '' AND COALESCE(s.idprof4, '') = '' AND ".$notprivate." THEN 1 ELSE 0 END as iss_vat,";
		if ($haspec) {
			$sql .= " CASE WHEN co.code = 'IT' AND COALESCE(s.tva_intra, '') <> '' AND COALESCE(ef.dolidesk_pec, '') = '' THEN 1 ELSE 0 END as iss_pec,";
		} else {
			$sql .= " 0 as iss_pec,";
		}
		$sql .= " CASE WHEN ".$notprivate." AND NOT EXISTS (SELECT 1 FROM ".$prefix."socpeople as p2 WHERE p2.fk_soc = s.rowid AND p2.statut = 1) THEN 1 ELSE 0 END as iss_referent,";
		$sql .= " CASE WHEN COALESCE(s.email, '') = '' AND COALESCE(s.phone, '') = '' AND COALESCE(s.phone_mobile, '') = '' THEN 1 ELSE 0 END as iss_reach,";
		$sql .= " CASE WHEN EXISTS (SELECT 1 FROM ".$prefix."societe as s2 WHERE s2.rowid <> s.rowid AND s2.entity IN (".getEntity('societe').")";
		$sql .= " AND ((COALESCE(s.tva_intra, '') <> '' AND REPLACE(UPPER(s2.tva_intra), ' ', '') = REPLACE(UPPER(s.tva_intra), ' ', ''))";
		$sql .= " OR (COALESCE(s.idprof4, '') <> '' AND UPPER(s2.idprof4) = UPPER(s.idprof4))";
		$sql .= " OR LOWER(TRIM(s2.nom)) = LOWER(TRIM(s.nom)))) THEN 1 ELSE 0 END as iss_duplicate";
		$sql .= " FROM ".$prefix."societe as s";
		$sql .= " LEFT JOIN ".$prefix."c_typent as t ON t.id = s.fk_typent";
		$sql .= " LEFT JOIN ".$prefix."c_country as co ON co.rowid = s.fk_pays";
		if ($haspec) {
			$sql .= " LEFT JOIN ".$prefix."societe_extrafields as ef ON ef.fk_object = s.rowid";
		}
		$sql .= " WHERE s.entity IN (".getEntity('societe').")";
		if ($extsocid > 0) {
			$sql .= " AND s.rowid = ".$extsocid;
		}
		if (!$seeall) {
			$sql .= " AND EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as sc WHERE sc.fk_soc = s.rowid AND sc.fk_user = ".((int) $user->id).")";
		}
		if ($onlyactive) {
			$sql .= " AND s.status = 1";
		}
		if ($search !== '') {
			$fields = array('s.nom', 's.name_alias', 's.tva_intra', 's.idprof4', 's.email', 's.phone', 's.phone_mobile', 's.code_client', 's.code_fournisseur');
			$sql .= " AND (".natural_search($fields, $search, 0, 1);
			$sql .= " OR EXISTS (SELECT 1 FROM ".$prefix."socpeople as pr WHERE pr.fk_soc = s.rowid".natural_search(array('pr.lastname', 'pr.firstname', 'pr.email'), $search)."))";
		}
		if ($sale > 0) {
			$sql .= " AND EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as ss WHERE ss.fk_soc = s.rowid AND ss.fk_user = ".$sale.")";
		}
		if ($town !== '') {
			$sql .= natural_search('s.town', $town);
		}
		$sql .= $rolecompany;
		$parts[] = $sql;
	}
	if ($withpeople) {
		$sql = "SELECT 'p' as kind, p.rowid as id, p.lastname as name, p.firstname as firstname, '' as alias, '' as vat, '' as cf,";
		$sql .= " p.email as email, COALESCE(NULLIF(p.phone_mobile, ''), NULLIF(p.phone, ''), p.phone_perso) as phone, COALESCE(NULLIF(p.town, ''), s.town) as town,";
		$sql .= " p.poste as job, p.fk_soc as socid, s.nom as socname, 0 as client, 0 as fournisseur, p.statut as active, p.tms as updated,";
		$sql .= " 0 as iss_vat, 0 as iss_pec, 0 as iss_referent,";
		$sql .= " CASE WHEN COALESCE(p.email, '') = '' AND COALESCE(p.phone, '') = '' AND COALESCE(p.phone_mobile, '') = '' AND COALESCE(p.phone_perso, '') = '' THEN 1 ELSE 0 END as iss_reach,";
		$sql .= " CASE WHEN EXISTS (SELECT 1 FROM ".$prefix."socpeople as p2 WHERE p2.rowid <> p.rowid AND p2.entity IN (".getEntity('contact').")";
		$sql .= " AND ((COALESCE(p.email, '') <> '' AND LOWER(p2.email) = LOWER(p.email))";
		$sql .= " OR (LOWER(TRIM(p2.lastname)) = LOWER(TRIM(p.lastname)) AND LOWER(TRIM(COALESCE(p2.firstname, ''))) = LOWER(TRIM(COALESCE(p.firstname, '')))))) THEN 1 ELSE 0 END as iss_duplicate";
		$sql .= " FROM ".$prefix."socpeople as p";
		$sql .= " LEFT JOIN ".$prefix."societe as s ON s.rowid = p.fk_soc";
		$sql .= " WHERE p.entity IN (".getEntity('contact').")";
		$sql .= " AND (p.priv = 0 OR p.fk_user_creat = ".((int) $user->id).")";
		if ($extsocid > 0) {
			$sql .= " AND p.fk_soc = ".$extsocid;
		}
		if (!$seeall) {
			$sql .= " AND (p.fk_soc IS NULL OR EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ".((int) $user->id)."))";
		}
		if ($onlyactive) {
			$sql .= " AND p.statut = 1";
		}
		if ($search !== '') {
			$sql .= natural_search(array('p.lastname', 'p.firstname', 'p.email', 'p.phone', 'p.phone_mobile', 'p.phone_perso', 'p.poste', 's.nom'), $search);
		}
		if ($sale > 0) {
			$sql .= " AND EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as ss WHERE ss.fk_soc = p.fk_soc AND ss.fk_user = ".$sale.")";
		}
		if ($town !== '') {
			$sql .= natural_search(array('p.town', 's.town'), $town);
		}
		$sql .= $roleperson;
		$parts[] = $sql;
	}
	if (empty($parts)) {
		return '';
	}

	$sql = "SELECT u.* FROM (".implode(" UNION ALL ", $parts).") as u WHERE 1 = 1";
	if ($issue == 'any') {
		$sql .= " AND (u.iss_vat + u.iss_pec + u.iss_referent + u.iss_reach) > 0";
	} elseif (array_key_exists($issue, dolideskContactIssues())) {
		$sql .= " AND u.iss_".$issue." = 1";
	}
	return $sql;
}

/**
 * Roles shown for the rows of a page: flags, categories and roles of other modules
 *
 * @param	DoliDB	$db			Database handler
 * @param	Translate	$langs	Languages
 * @param	array<int,object>	$rows	Rows of the list
 * @param	array<string,array{label:string,socids:int[]}>	$hookroles	Roles added by other modules
 * @return	array<string,array<string,string>>	"c<id>" or "p<id>" => array(label => tone of the chip: blue, orange, green, purple or empty)
 */
function dolideskContactRoles($db, $langs, $rows, $hookroles = array())
{
	$out = array();
	$socids = array();
	$contactids = array();
	foreach ($rows as $row) {
		$k = $row->kind.$row->id;
		$out[$k] = array();
		if ($row->kind == 'c') {
			$socids[] = (int) $row->id;
			if (in_array((int) $row->client, array(1, 3))) {
				$out[$k][$langs->trans('Customer')] = 'blue';
			}
			if (in_array((int) $row->client, array(2, 3))) {
				$out[$k][$langs->trans('Prospect')] = 'blue';
			}
			if ((int) $row->fournisseur == 1) {
				$out[$k][$langs->trans('Supplier')] = 'orange';
			}
			foreach ($hookroles as $def) {
				if (in_array((int) $row->id, array_map('intval', (array) $def['socids']), true)) {
					$out[$k][(string) $def['label']] = 'green';
				}
			}
		} else {
			$contactids[] = (int) $row->id;
		}
	}
	if (isModEnabled('category')) {
		$queries = array();
		if ($socids) {
			$queries[] = array('c', 'purple', "SELECT cs.fk_soc as id, c.label FROM ".$db->prefix()."categorie_societe as cs INNER JOIN ".$db->prefix()."categorie as c ON c.rowid = cs.fk_categorie WHERE cs.fk_soc IN (".implode(',', $socids).")");
			$queries[] = array('c', 'orange', "SELECT cf.fk_soc as id, c.label FROM ".$db->prefix()."categorie_fournisseur as cf INNER JOIN ".$db->prefix()."categorie as c ON c.rowid = cf.fk_categorie WHERE cf.fk_soc IN (".implode(',', $socids).")");
		}
		if ($contactids) {
			$queries[] = array('p', '', "SELECT cc.fk_socpeople as id, c.label FROM ".$db->prefix()."categorie_contact as cc INNER JOIN ".$db->prefix()."categorie as c ON c.rowid = cc.fk_categorie WHERE cc.fk_socpeople IN (".implode(',', $contactids).")");
		}
		foreach ($queries as $q) {
			$resql = $db->query($q[2]." ORDER BY c.label");
			while ($resql && ($obj = $db->fetch_object($resql))) {
				$k = $q[0].((int) $obj->id);
				if (!isset($out[$k][(string) $obj->label])) {
					$out[$k][(string) $obj->label] = $q[1];
				}
			}
		}
	}
	return $out;
}

/**
 * People of the companies of a page (active contacts, first ones by name) and sales representatives
 *
 * @param	DoliDB	$db			Database handler
 * @param	int[]	$socids		Ids of the third parties
 * @param	int		$max		Maximum number of people per company
 * @return	array{people:array<int,array<int,array{id:int,name:string,job:string}>>,sales:array<int,string[]>}
 */
function dolideskContactLinks($db, $socids, $max = 2)
{
	$out = array('people' => array(), 'sales' => array());
	$socids = array_values(array_filter(array_map('intval', $socids)));
	if (empty($socids)) {
		return $out;
	}
	$sql = "SELECT p.rowid, p.fk_soc, p.lastname, p.firstname, p.poste FROM ".$db->prefix()."socpeople as p";
	$sql .= " WHERE p.fk_soc IN (".implode(',', $socids).") AND p.statut = 1 AND p.priv = 0";
	$sql .= " ORDER BY p.fk_soc, p.lastname, p.firstname";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$socid = (int) $obj->fk_soc;
		if (count($out['people'][$socid] ?? array()) < $max) {
			$out['people'][$socid][] = array('id' => (int) $obj->rowid, 'name' => trim($obj->firstname.' '.$obj->lastname), 'job' => (string) $obj->poste);
		}
	}
	$sql = "SELECT sc.fk_soc, u.firstname, u.lastname, u.login FROM ".$db->prefix()."societe_commerciaux as sc";
	$sql .= " INNER JOIN ".$db->prefix()."user as u ON u.rowid = sc.fk_user";
	$sql .= " WHERE sc.fk_soc IN (".implode(',', $socids).") ORDER BY u.lastname";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$name = trim($obj->firstname.' '.$obj->lastname);
		$out['sales'][(int) $obj->fk_soc][] = ($name !== '' ? $name : (string) $obj->login);
	}
	return $out;
}

/**
 * Name of a company without the legal form and the usual words, for the comparison of possible duplicates
 *
 * @param	string	$name	Name
 * @return	string			Normalised name (lower case, letters and digits, single spaces)
 */
function dolideskNormaliseName($name)
{
	$name = dol_strtolower(dol_string_unaccent((string) $name));
	$name = (string) preg_replace('/[^a-z0-9]+/', ' ', $name);
	$common = array('s', 'r', 'l', 'p', 'a', 'n', 'c', 'srl', 'spa', 'sas', 'snc', 'ss', 'semplice', 'societa', 'agricola', 'azienda', 'az', 'agr', 'soc', 'coop', 'cooperativa', 'ditta', 'di', 'la', 'il', 'e');
	$words = array_diff(explode(' ', trim((string) preg_replace('/\s+/', ' ', $name))), $common);
	return trim(implode(' ', $words));
}

/**
 * Existing third parties or contacts that look like the one being added
 *
 * Companies: same VAT number (with or without the country code), same tax code, or a similar name. People: same email or same
 * first and last name. Only the records the user can see (entity, sales representative, private contacts).
 *
 * @param	DoliDB	$db			Database handler
 * @param	User	$user		Current user
 * @param	string	$kind		'company' or 'person'
 * @param	array<string,string>	$data	vat, cf, name (company); email, lastname, firstname (person)
 * @return	array<int,array{id:int,name:string,town:string,url:string,reason:string,exact:bool}>
 */
function dolideskFindDuplicates($db, $user, $kind, $data)
{
	global $langs;

	$out = array();
	$prefix = $db->prefix();
	$seeall = $user->hasRight('societe', 'client', 'voir');
	if ($kind == 'company') {
		if (!$user->hasRight('societe', 'lire')) {
			return $out;
		}
		$conds = array();
		$vat = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['vat'] ?? '')));
		$vatnumber = (string) preg_replace('/^[A-Z]{2}(?=[0-9])/', '', $vat);
		if (strlen($vatnumber) >= 5) {
			// Same number with or without the country code
			$conds['vat'] = "UPPER(REPLACE(s.tva_intra, ' ', '')) IN ('".$db->escape($vatnumber)."', '".$db->escape($vat)."')";
			$conds['vat'] .= " OR UPPER(REPLACE(s.tva_intra, ' ', '')) LIKE '__".$db->escape($db->escapeforlike($vatnumber))."'";
		}
		$cf = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['cf'] ?? '')));
		if (strlen($cf) >= 5) {
			$conds['cf'] = "UPPER(REPLACE(s.idprof4, ' ', '')) = '".$db->escape($cf)."'";
		}
		$norm = dolideskNormaliseName($data['name'] ?? '');
		$longest = '';
		foreach (explode(' ', $norm) as $w) {
			if (strlen($w) > strlen($longest)) {
				$longest = $w;
			}
		}
		if (strlen($longest) >= 3) {
			$conds['name'] = "LOWER(s.nom) LIKE '%".$db->escape($db->escapeforlike($longest))."%'";
		}
		if (empty($conds)) {
			return $out;
		}
		$sql = "SELECT s.rowid, s.nom, s.town, s.tva_intra, s.idprof4 FROM ".$prefix."societe as s";
		$sql .= " WHERE s.entity IN (".getEntity('societe').") AND ((".implode(") OR (", $conds)."))";
		if (!$seeall) {
			$sql .= " AND EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as sc WHERE sc.fk_soc = s.rowid AND sc.fk_user = ".((int) $user->id).")";
		}
		$sql .= " ORDER BY s.nom".$db->plimit(50);
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$ovat = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $obj->tva_intra));
			$reason = '';
			$exact = false;
			if (isset($conds['vat']) && $ovat !== '' && preg_replace('/^[A-Z]{2}(?=[0-9])/', '', $ovat) === $vatnumber) {
				$reason = $langs->transnoentities('DoliDeskDupSameVat');
				$exact = true;
			} elseif (isset($conds['cf']) && strtoupper(str_replace(' ', '', (string) $obj->idprof4)) === $cf) {
				$reason = $langs->transnoentities('DoliDeskDupSameCf');
				$exact = true;
			} elseif ($norm !== '') {
				$onorm = dolideskNormaliseName($obj->nom);
				similar_text($norm, $onorm, $percent);
				if ($onorm === $norm || $percent >= 80 || ($onorm !== '' && (str_contains($onorm, $norm) || str_contains($norm, $onorm)))) {
					$reason = $langs->transnoentities('DoliDeskDupSimilarName');
				}
			}
			if ($reason !== '') {
				$out[] = array('id' => (int) $obj->rowid, 'name' => (string) $obj->nom, 'town' => (string) $obj->town, 'url' => DOL_URL_ROOT.'/societe/card.php?socid='.((int) $obj->rowid), 'reason' => $reason, 'exact' => $exact);
			}
		}
	} else {
		if (!$user->hasRight('societe', 'contact', 'lire')) {
			return $out;
		}
		$conds = array();
		$email = trim((string) ($data['email'] ?? ''));
		if ($email !== '' && isValidEmail($email)) {
			$conds['email'] = "LOWER(p.email) = '".$db->escape(dol_strtolower($email))."'";
		}
		$lastname = trim((string) ($data['lastname'] ?? ''));
		$firstname = trim((string) ($data['firstname'] ?? ''));
		if ($lastname !== '') {
			$conds['name'] = "LOWER(TRIM(p.lastname)) = '".$db->escape(dol_strtolower($lastname))."' AND LOWER(TRIM(COALESCE(p.firstname, ''))) = '".$db->escape(dol_strtolower($firstname))."'";
		}
		if (empty($conds)) {
			return $out;
		}
		$sql = "SELECT p.rowid, p.lastname, p.firstname, p.email, s.nom as socname, COALESCE(NULLIF(p.town, ''), s.town) as town FROM ".$prefix."socpeople as p";
		$sql .= " LEFT JOIN ".$prefix."societe as s ON s.rowid = p.fk_soc";
		$sql .= " WHERE p.entity IN (".getEntity('contact').") AND (p.priv = 0 OR p.fk_user_creat = ".((int) $user->id).")";
		$sql .= " AND ((".implode(") OR (", $conds)."))";
		if (!$seeall) {
			$sql .= " AND (p.fk_soc IS NULL OR EXISTS (SELECT 1 FROM ".$prefix."societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ".((int) $user->id)."))";
		}
		$sql .= " ORDER BY p.lastname".$db->plimit(20);
		$resql = $db->query($sql);
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$same = ($email !== '' && dol_strtolower((string) $obj->email) === dol_strtolower($email));
			$out[] = array(
				'id' => (int) $obj->rowid,
				'name' => trim($obj->firstname.' '.$obj->lastname).((string) $obj->socname !== '' ? ' ('.$obj->socname.')' : ''),
				'town' => (string) $obj->town,
				'url' => DOL_URL_ROOT.'/contact/card.php?id='.((int) $obj->rowid),
				'reason' => $langs->transnoentities($same ? 'DoliDeskDupSameEmail' : 'DoliDeskDupSameName'),
				'exact' => $same,
			);
		}
	}
	return array_slice($out, 0, 10);
}

/**
 * Row of a creation form with a text input
 *
 * @param	string	$label		Label (translated)
 * @param	string	$name		Name and id of the field
 * @param	string	$value		Value
 * @param	string	$more		More attributes of the input
 * @param	bool	$required	Required field
 * @param	string	$morecss	CSS class of the input
 * @return	string				HTML
 */
function dolideskFormRow($label, $name, $value, $more = '', $required = false, $morecss = 'minwidth300')
{
	$out = '<tr><td class="titlefieldcreate'.($required ? ' fieldrequired' : '').'"><label for="'.$name.'">'.$label.'</label></td>';
	$out .= '<td><input type="text" class="'.$morecss.'" name="'.$name.'" id="'.$name.'" value="'.dol_escape_htmltag($value).'"'.$more.'></td></tr>';
	return $out;
}

/**
 * Keys of the rows of a list in its order ("c<id>" company, "p<id>" person), for the arrows previous/next of the card
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$sql	Query of dolideskContactsSql() with its ORDER BY
 * @param	int		$max	Maximum number of keys
 * @return	string[]		Keys
 */
function dolideskContactKeys($db, $sql, $max = 5000)
{
	$out = array();
	if ($sql === '') {
		return $out;
	}
	$resql = $db->query($sql.$db->plimit($max, 0));
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[] = $obj->kind.((int) $obj->id);
	}
	return $out;
}

/**
 * Attributes of an input checked while typing (js/dolidesk.js): kind of value, message and mobile keyboard
 *
 * @param	string	$format			zip, email or phone
 * @param	string	$countrycode	Country of the address (zip)
 * @return	string					Attributes, with a leading space
 */
function dolideskFormatAttr($format, $countrycode = '')
{
	global $langs;

	$msg = array('zip' => ($countrycode == 'IT' ? 'DoliDeskBadZipIt' : 'DoliDeskBadZip'), 'email' => 'DoliDeskBadEmail', 'phone' => 'DoliDeskBadPhone');
	$mode = array('zip' => ($countrycode == 'IT' ? 'numeric' : 'text'), 'email' => 'email', 'phone' => 'tel');
	return ' data-dd-format="'.$format.'" data-dd-country="'.dol_escape_htmltag($countrycode).'" data-dd-msg="'.dol_escape_htmltag($langs->transnoentities($msg[$format])).'" inputmode="'.$mode[$format].'"';
}

/**
 * Check of the formats of the values typed: zip code (5 digits in Italy), email, phone (digits, spaces, "+" at the start)
 *
 * @param	array<int,array{0:string,1:string,2:string}>	$fields			Format (zip, email, phone), label, value
 * @param	string											$countrycode	Country of the address (zip)
 * @return	string[]														Error messages, empty if all is right
 */
function dolideskCheckFormats($fields, $countrycode = '')
{
	global $langs;

	$errors = array();
	foreach ($fields as $field) {
		list($format, $label, $value) = $field;
		$value = trim($value);
		if ($value === '') {
			continue;
		}
		$ok = true;
		$msg = '';
		if ($format == 'zip') {
			$ok = (bool) preg_match($countrycode == 'IT' ? '/^\d{5}$/' : '/^[A-Za-z0-9][A-Za-z0-9 \-]{1,9}$/', $value);
			$msg = ($countrycode == 'IT' ? 'DoliDeskBadZipIt' : 'DoliDeskBadZip');
		} elseif ($format == 'email') {
			$ok = (bool) isValidEmail($value);
			$msg = 'DoliDeskBadEmail';
		} elseif ($format == 'phone') {
			$digits = strlen((string) preg_replace('/\D/', '', $value));
			$ok = (preg_match('/^\+?[0-9 ().\/-]+$/', $value) && $digits >= 6 && $digits <= 15);
			$msg = 'DoliDeskBadPhone';
		}
		if (!$ok) {
			$errors[] = $label.': '.$langs->trans($msg).' ('.dol_escape_htmltag($value).')';
		}
	}
	return $errors;
}
