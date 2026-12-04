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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_roles.lib.php
 * \ingroup dolidesk
 * \brief   Roles of the third parties as tags/categories of Dolibarr: a tree "Roles" in the customer tags
 *
 * Dolibarr shows the customer tags only on customers and prospects, unless the standard option
 * THIRDPARTY_CAN_HAVE_CUSTOMER_CATEGORY_EVEN_IF_NOT_CUSTOMER_PROSPECT is on: doliDesk turns it on, so that a role can be given
 * to any third party (an organisation that is neither customer nor supplier, for example). Other modules can add their roles
 * to the tree with dolideskRolesEnsure().
 */

/**
 * Tree "Roles" in the customer tags: created when missing, then the roles given are added when missing (same label, any case)
 *
 * @param	DoliDB		$db		Database handler
 * @param	User		$user	User creating the tags
 * @param	string[]	$labels	Labels of the roles to add under the tree
 * @return	int					Id of the tree, 0 if the module Tags/categories is disabled, <0 if KO
 */
function dolideskRolesEnsure($db, $user, $labels = array())
{
	global $conf, $langs;

	if (!isModEnabled('category')) {
		return 0;
	}
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	// A tag can be given to any third party, not only to customers and prospects (standard option of Dolibarr)
	if (!getDolGlobalString('THIRDPARTY_CAN_HAVE_CUSTOMER_CATEGORY_EVEN_IF_NOT_CUSTOMER_PROSPECT')) {
		dolibarr_set_const($db, 'THIRDPARTY_CAN_HAVE_CUSTOMER_CATEGORY_EVEN_IF_NOT_CUSTOMER_PROSPECT', '1', 'chaine', 0, '', $conf->entity);
	}

	$rootid = getDolGlobalInt('DOLIDESK_ROLES_CATEGORY');
	$root = new Categorie($db);
	if ($rootid <= 0 || $root->fetch($rootid) <= 0 || (int) $root->type !== (int) $root->MAP_ID[Categorie::TYPE_CUSTOMER]) {
		$langs->load('dolidesk@dolidesk');
		$root = new Categorie($db);
		$root->label = $langs->transnoentities('DoliDeskRolesTree');
		$root->type = Categorie::TYPE_CUSTOMER;
		$root->fk_parent = 0;
		$root->description = $langs->transnoentities('DoliDeskRolesTreeDesc');
		$rootid = $root->create($user);
		if ($rootid == -4) {	// Same label already there (tree deleted from the setup but tag kept): use it
			$sql = "SELECT rowid FROM ".$db->prefix()."categorie WHERE type = ".((int) $root->MAP_ID[Categorie::TYPE_CUSTOMER])." AND fk_parent = 0";
			$sql .= " AND label = '".$db->escape($root->label)."' AND entity IN (".getEntity('category').")";
			$resql = $db->query($sql);
			$obj = ($resql ? $db->fetch_object($resql) : null);
			$rootid = ($obj ? (int) $obj->rowid : -1);
		}
		if ($rootid <= 0) {
			dol_syslog('dolideskRolesEnsure: '.$root->error, LOG_ERR);
			return -1;
		}
		dolibarr_set_const($db, 'DOLIDESK_ROLES_CATEGORY', (string) $rootid, 'chaine', 0, '', $conf->entity);
	}

	$existing = array_map('dol_strtolower', dolideskRoles($db, $rootid));
	foreach ($labels as $label) {
		$label = trim((string) $label);
		if ($label === '' || in_array(dol_strtolower($label), $existing, true)) {
			continue;
		}
		$cat = new Categorie($db);
		$cat->label = $label;
		$cat->type = Categorie::TYPE_CUSTOMER;
		$cat->fk_parent = $rootid;
		if ($cat->create($user) <= 0) {
			dol_syslog('dolideskRolesEnsure: '.$label.' '.$cat->error, LOG_ERR);
			return -1;
		}
		$existing[] = dol_strtolower($label);
	}
	return $rootid;
}

/**
 * Roles of the tree (tags directly under "Roles")
 *
 * @param	DoliDB	$db		Database handler
 * @param	int		$rootid	Id of the tree, 0 for the one of the setup
 * @return	array<int,string>	Id => label
 */
function dolideskRoles($db, $rootid = 0)
{
	$rootid = ($rootid > 0 ? $rootid : getDolGlobalInt('DOLIDESK_ROLES_CATEGORY'));
	$out = array();
	if ($rootid <= 0 || !isModEnabled('category')) {
		return $out;
	}
	$sql = "SELECT rowid, label FROM ".$db->prefix()."categorie WHERE fk_parent = ".((int) $rootid);
	$sql .= " AND type = 2 AND entity IN (".getEntity('category').") ORDER BY label";
	$resql = $db->query($sql);
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$out[(int) $obj->rowid] = (string) $obj->label;
	}
	return $out;
}
