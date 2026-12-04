<?php
/* Copyright (C) 2025		Frédéric France				<frederic.france@free.fr>
 * Copyright (C) 2026		Luigi Grillo - doliFarm.com	<info@dolifarm.com>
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
 * \file    htdocs/custom/dolidesk/lib/dolidesk.lib.php
 * \ingroup dolidesk
 * \brief   Library files with common functions for DoliDesk
 */

/**
 * Prepare admin pages header
 *
 * @return array<array{string,string,string}>
 */
function dolideskAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("dolidesk@dolidesk");

	$h = 0;
	$head = array();

	$head[$h][0] = dolBuildUrl(dol_buildpath("/dolidesk/admin/setup.php", 1));
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dolBuildUrl(dol_buildpath("/dolidesk/admin/about.php", 1));
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	// Show more tabs from modules
	complete_head_from_modules($conf, $langs, null, $head, $h, 'dolidesk@dolidesk');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'dolidesk@dolidesk', 'remove');

	return $head;
}

/**
 * Modules of the doliFarm suite that add their sections to the pages of doliDesk, with their status
 *
 * @return array<string,array{label:string,enabled:bool}>	Module code => label and status
 */
function dolideskSuiteModules()
{
	$out = array();
	foreach (array('dolifarm' => 'doliFarm', 'dolitrace' => 'doliTrace', 'dolifield' => 'doliField') as $code => $label) {
		$out[$code] = array('label' => $label, 'enabled' => isModEnabled($code));
	}
	return $out;
}
