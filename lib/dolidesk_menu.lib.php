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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_menu.lib.php
 * \ingroup dolidesk
 * \brief   Simple left menu of the area of the third parties: the pages of doliDesk first, the menu of Dolibarr in "Full view"
 *
 * The menu of Dolibarr is not changed: the hook menuLeftMenuItems receives the entries before they are shown and doliDesk
 * returns them in another order. On the pages of doliDesk the full view shows three links; on the pages of Dolibarr it holds
 * all the entries of Dolibarr and of the other modules, one level lower, so that nothing is lost.
 */

/**
 * Whether the simple menu is on (option of the setup, on by default)
 *
 * @return	bool
 */
function dolideskSimpleMenuOn()
{
	return isModEnabled('dolidesk') && getDolGlobalString('DOLIDESK_SIMPLE_MENU', '1') === '1';
}

/**
 * One entry of the left menu, with the keys of Menu::add()
 *
 * @param	string	$url		Url, relative to the root of Dolibarr
 * @param	string	$title		Title (translated)
 * @param	int		$level		Level (0 = block)
 * @param	int		$enabled	1 shown, 0 not allowed
 * @param	string	$leftmenu	Code of the entry
 * @param	string	$prefix		Picto of a block
 * @return	array<string,mixed>
 */
function dolideskMenuEntry($url, $title, $level, $enabled = 1, $leftmenu = '', $prefix = '')
{
	return array('url' => $url, 'titre' => $title, 'level' => $level, 'enabled' => $enabled, 'target' => '', 'mainmenu' => 'companies',
		'leftmenu' => $leftmenu, 'position' => 0, 'id' => '', 'idsel' => '', 'classname' => '', 'prefix' => $prefix);
}

/**
 * Left menu of the area of the third parties in the order of the simple pages
 *
 * @param	DoliDB							$db		Database handler
 * @param	User							$user	Current user
 * @param	Translate						$langs	Languages
 * @param	array<int,array<string,mixed>>	$menu	Entries of Dolibarr and of the modules
 * @return	array<int,array<string,mixed>>			Entries to show
 */
function dolideskSimpleMenu($db, $user, $langs, $menu)
{
	$langs->load('dolidesk@dolidesk');
	$cansee = (int) ($user->hasRight('societe', 'lire') || $user->hasRight('societe', 'contact', 'lire'));
	$cancreate = (int) ($user->hasRight('societe', 'creer') || $user->hasRight('societe', 'contact', 'creer'));
	$ondolidesk = (strpos((string) ($_SERVER['PHP_SELF'] ?? ''), '/dolidesk/') !== false);

	// Numbers of the entries "To complete" and "Possible duplicates"
	$counts = array('any' => 0, 'duplicate' => 0);
	if ($cansee) {
		dol_include_once('/dolidesk/lib/dolidesk_contacts.lib.php');
		foreach (array_keys($counts) as $issue) {
			$sql = dolideskContactsSql($db, $user, array('issue' => $issue));
			$resql = ($sql !== '' ? $db->query("SELECT COUNT(*) as nb FROM (".$sql.") as cnt") : false);
			if ($resql && ($obj = $db->fetch_object($resql))) {
				$counts[$issue] = (int) $obj->nb;
			}
		}
	}

	$out = array();
	$out[] = dolideskMenuEntry('/dolidesk/contacts.php', $langs->trans('DoliDeskMenuContactList'), 0, $cansee, 'dolidesk_contacts', img_picto('', 'contact', 'class="paddingright pictofixedwidth"'));
	$out[] = dolideskMenuEntry('/dolidesk/newcontact.php', $langs->trans('DoliDeskAddContact'), 1, $cancreate, 'dolidesk_contacts_new');
	$out[] = dolideskMenuEntry('/dolidesk/contacts.php?search_issue=any', $langs->trans('DoliDeskToComplete').($counts['any'] ? ' ('.$counts['any'].')' : ''), 1, $cansee, 'dolidesk_contacts_tocomplete');
	$out[] = dolideskMenuEntry('/dolidesk/contacts.php?search_issue=duplicate', $langs->trans('DoliDeskDuplicates').($counts['duplicate'] ? ' ('.$counts['duplicate'].')' : ''), 1, $cansee, 'dolidesk_contacts_duplicates');
	if (isModEnabled('import') || isModEnabled('export')) {
		$url = (isModEnabled('import') ? '/imports/index.php?leftmenu=import&mainmenu=tools' : '/exports/index.php?leftmenu=export&mainmenu=tools');
		$out[] = dolideskMenuEntry($url, $langs->trans('DoliDeskMenuImportExport'), 1, (int) ($user->hasRight('import', 'run') || $user->hasRight('export', 'lire')), 'dolidesk_contacts_impexp');
	}

	// Full view of Dolibarr
	$out[] = dolideskMenuEntry('/societe/index.php?leftmenu=thirdparties', $langs->trans('DoliDeskMenuFullView'), 0, $cansee, 'dolidesk_fullview', img_picto('', 'company', 'class="paddingright pictofixedwidth"'));
	if ($ondolidesk) {
		$out[] = dolideskMenuEntry('/societe/list.php?leftmenu=thirdparties', $langs->trans('DoliDeskMenuAllThirdParties'), 1, (int) $user->hasRight('societe', 'lire'), 'thirdparties');
		$out[] = dolideskMenuEntry('/contact/list.php?leftmenu=contacts', $langs->trans('DoliDeskMenuPeople'), 1, (int) $user->hasRight('societe', 'contact', 'lire'), 'contacts');
		if (isModEnabled('category')) {
			$out[] = dolideskMenuEntry('/categories/categorie_list.php?leftmenu=cat&type=2', $langs->trans('DoliDeskMenuTagsRoles'), 1, (int) $user->hasRight('categorie', 'lire'), 'cat');
		}
	} else {
		// Entries of Dolibarr and of the other modules, one level lower (those of doliDesk are already above)
		foreach ($menu as $entry) {
			if (!is_array($entry) || strpos((string) ($entry['url'] ?? ''), '/dolidesk/') !== false) {
				continue;
			}
			// Same names of the blocks of Dolibarr as on the pages of doliDesk ("Third party" alone was not clear)
			if (empty($entry['level']) && in_array($entry['leftmenu'] ?? '', array('thirdparties', 'contacts'), true)) {
				$entry['titre'] = $langs->trans($entry['leftmenu'] === 'thirdparties' ? 'DoliDeskMenuAllThirdParties' : 'DoliDeskMenuPeople');
			}
			$entry['level'] = (int) ($entry['level'] ?? 0) + 1;
			$entry['prefix'] = '';
			$out[] = $entry;
		}
	}
	// Dolibarr sorts the entries by position after the hook: the positions keep this order
	foreach ($out as $i => $entry) {
		$out[$i]['position'] = $i + 1;
	}
	return $out;
}
