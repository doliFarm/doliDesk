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
 * \file    lib/dolidesk_palette.lib.php
 * \ingroup dolidesk
 * \brief   Palettes of colours of the pages of doliDesk and of the doliFarm suite: buttons, links, chips, headers of the
 *          tables and titles of the boxes. The colours are CSS variables (--dd-* of doliDesk, --df-* of doliFarm):
 *          css/dolidesk_palette.css.php prints the ones of the chosen palette; without doliDesk the suite stays green.
 */

/**
 * Palettes: main colour (buttons, links, chips), dark (hover), light (selected), background and text of the headers,
 * top bar of Dolibarr (optional). White on the main colour and the text on the header have a contrast above 4.5.
 *
 * @return	array<string,array{label:string,main:string,dark:string,light:string,head:string,headtext:string,top:string}>
 */
function dolideskPalettes()
{
	return array(
		'green' => array('label' => 'DoliDeskPaletteGreen', 'main' => '#2e6b3f', 'dark' => '#1f4c2c', 'light' => '#e7f0e8', 'head' => '#f0f3ee', 'headtext' => '#33403a', 'top' => '#24412f'),
		'ochre' => array('label' => 'DoliDeskPaletteOchre', 'main' => '#8a5e0c', 'dark' => '#6b4808', 'light' => '#f7eedb', 'head' => '#f4ead3', 'headtext' => '#5c4210', 'top' => '#4a3816'),
		'earth' => array('label' => 'DoliDeskPaletteEarth', 'main' => '#8a4f33', 'dark' => '#6a3a24', 'light' => '#f4e7df', 'head' => '#efe2d8', 'headtext' => '#5a3424', 'top' => '#4a2c20'),
	);
}

/**
 * Code of the chosen palette
 *
 * @return	string
 */
function dolideskPaletteCode()
{
	$code = getDolGlobalString('DOLIDESK_PALETTE', 'green');
	return isset(dolideskPalettes()[$code]) ? $code : 'green';
}

/**
 * CSS of a palette: the variables of doliDesk and of the doliFarm suite on their pages
 *
 * @param	string	$code	Code of the palette
 * @return	string			CSS
 */
function dolideskPaletteCss($code)
{
	$palettes = dolideskPalettes();
	$p = $palettes[$code] ?? $palettes['green'];
	$out = "/* Palette ".$code." of doliDesk */\n";
	$out .= "html body.dolidesk-look {\n";
	$out .= "\t--dd-green: ".$p['main'].";\n\t--dd-green-dark: ".$p['dark'].";\n\t--dd-green-light: ".$p['light'].";\n";
	$out .= "\t--dd-head: ".$p['head'].";\n\t--dd-head-text: ".$p['headtext'].";\n}\n";
	$out .= "html body.mod-dolifarm, html body.mod-dolitrace, html body.mod-dolifield {\n";
	$out .= "\t--df-green: ".$p['main'].";\n\t--df-green-dark: ".$p['dark'].";\n\t--df-green-light: ".$p['light'].";\n";
	$out .= "\t--df-head: ".$p['head'].";\n\t--df-head-text: ".$p['headtext'].";\n}\n";
	// Left menu of Logistics: shipping (orders to ship, shipments) after a separator, below stock and lots
	$out .= ".menu_contenu:has(> a.vsmenu[href*=\"/dolidesk/shipping.php\"]) {\n";
	$out .= "\tmargin-top: 8px;\n\tpadding-top: 6px;\n\tborder-top: 1px solid rgba(128, 128, 128, 0.4);\n}\n";
	return $out;
}

/**
 * Colour "r,g,b" of the theme of Dolibarr from "#rrggbb"
 *
 * @param	string	$hex	Colour
 * @return	string
 */
function dolideskPaletteRgb($hex)
{
	$hex = ltrim($hex, '#');
	return hexdec(substr($hex, 0, 2)).','.hexdec(substr($hex, 2, 2)).','.hexdec(substr($hex, 4, 2));
}

/**
 * Save the palette and, when asked, the colour of the top bar of Dolibarr (setting of the theme, Setup > Display).
 * The colour of the top bar set before is kept, to give it back when the option is turned off.
 *
 * @param	DoliDB	$db			Database handler
 * @param	string	$code		Code of the palette
 * @param	bool	$topbar		True to give the top bar the colour of the palette
 * @return	int					>0 if OK, <0 if KO
 */
function dolideskPaletteSave($db, $code, $topbar)
{
	global $conf;

	$palettes = dolideskPalettes();
	if (!isset($palettes[$code])) {
		return -1;
	}
	$res = dolibarr_set_const($db, 'DOLIDESK_PALETTE', $code, 'chaine', 0, '', $conf->entity);
	$wason = getDolGlobalInt('DOLIDESK_PALETTE_TOPBAR');
	if ($topbar) {
		if (!$wason) {
			// Colour of the theme before doliDesk ('' = the one of the theme)
			$res = min($res, dolibarr_set_const($db, 'DOLIDESK_TOPBAR_BEFORE', getDolGlobalString('THEME_ELDY_TOPMENU_BACK1'), 'chaine', 0, '', $conf->entity));
		}
		$res = min($res, dolibarr_set_const($db, 'THEME_ELDY_TOPMENU_BACK1', dolideskPaletteRgb($palettes[$code]['top']), 'chaine', 0, '', $conf->entity));
		$res = min($res, dolibarr_set_const($db, 'DOLIDESK_PALETTE_TOPBAR', '1', 'chaine', 0, '', $conf->entity));
	} elseif ($wason) {
		$before = getDolGlobalString('DOLIDESK_TOPBAR_BEFORE');
		if ($before !== '') {
			$res = min($res, dolibarr_set_const($db, 'THEME_ELDY_TOPMENU_BACK1', $before, 'chaine', 0, '', $conf->entity));
		} else {
			dolibarr_del_const($db, 'THEME_ELDY_TOPMENU_BACK1', $conf->entity);
		}
		dolibarr_del_const($db, 'DOLIDESK_TOPBAR_BEFORE', $conf->entity);
		$res = min($res, dolibarr_set_const($db, 'DOLIDESK_PALETTE_TOPBAR', '0', 'chaine', 0, '', $conf->entity));
	}
	return $res;
}
