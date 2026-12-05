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
 * \file    htdocs/custom/dolidesk/lib/dolidesk_i18n.lib.php
 * \ingroup dolidesk
 * \brief   Simple names of the areas and completed translations, written in the standard translation overrides of Dolibarr
 *
 * The language files of Dolibarr are not changed: the texts are rows of the table llx_overwrite_trans (Setup > Translation),
 * where the administrator can change or delete them. A key already replaced by the administrator is left as it is. doliDesk
 * remembers the rows it added (constant DOLIDESK_I18N_ADDED) and, when an option or the module is disabled, deletes only
 * those rows still holding its own text.
 */

/**
 * Groups of texts: option constant => language => key => text
 *
 * @return	array<string,array<string,array<string,string>>>
 */
function dolideskI18nGroups()
{
	// Page "New shipment" without an order: the core message points to the orders still to ship (relative link from /expedition/)
	$ordersurl = '../commande/list.php?search_status=-2&leftmenu=orders&mainmenu=commercial';

	return array(
		// Simple names of the areas: "Contacts" for the third parties (the people become "People"), "Logistics" for products
		'DOLIDESK_SIMPLE_NAMES' => array(
			'it_IT' => array(
				'ThirdParties' => 'Contatti',
				'Contacts' => 'Persone/indirizzi',
				'ContactsAddresses' => 'Persone/indirizzi',
				'ContactsAddressesExt' => 'Persone/indirizzi condivisi',
				'Contact' => 'Persona/indirizzo',
				'NewContact' => 'Nuova persona',
				'NewContactAddress' => 'Nuova persona/indirizzo',
				'ContactCategoriesShort' => 'Tag/categorie persone',
				'TMenuProducts' => 'Logistica',
				// Manufacturing (MRP): "Lavorazioni", orders "di lavorazione" (Italian only)
				'TMenuMRP' => 'Lavorazioni',
				'Mrp' => 'Ordini di lavorazione',
				'MOs' => 'Ordini di lavorazione',
				'ManufacturingOrder' => 'Ordine di lavorazione',
				'MenuMRP' => 'Ordini di lavorazione',
				'ListOfManufacturingOrders' => 'Ordini di lavorazione',
				'NewMO' => 'Nuovo ordine di lavorazione',
				'CreateMO' => 'Crea ordine di lavorazione',
				'DeleteMo' => 'Elimina ordine di lavorazione',
				'ConfirmDeleteMo' => 'Sei sicuro di voler eliminare questo ordine di lavorazione?',
				'ConfirmCloneMo' => 'Vuoi davvero clonare l\'ordine di lavorazione %s?',
				'ConfirmValidateMo' => 'Sei sicuro di voler convalidare questo ordine di lavorazione?',
				'LatestMOModified' => 'Ultimi %s ordini di lavorazione modificati',
				'BoxTitleLatestModifiedMos' => 'Ultimi %s ordini di lavorazione modificati',
				'SearchIntoMO' => 'Ordini di lavorazione',
				'ConsumptionAndProductionInMos' => 'Ordini di lavorazione: righe di consumo e di produzione',
				'GoOnTabProductionToProduceFirst' => 'È necessario prima aver avviato la produzione per chiudere un ordine di lavorazione (vedere la scheda "%s"). Ma puoi annullarlo.',
				'ErrorAVirtualProductCantBeUsedIntoABomOrMo' => 'Un kit non può essere utilizzato in una distinta base o in un ordine di lavorazione',
				'NumberOfUnitsMos' => 'Numero di unità da produrre negli ordini di lavorazione',
				'ListMOAssociatedProject' => 'Elenco degli ordini di lavorazione relativi al progetto',
				'ConfirmValidateBom' => 'Vuoi convalidare la distinta base con il riferimento <strong>%s</strong>? Potrai usarla per creare nuovi ordini di lavorazione.',
				'ConfirmCloseBom' => 'Vuoi davvero disattivare questa distinta base? Non sarà più possibile usarla per creare nuovi ordini di lavorazione.',
				'ConfirmReopenBom' => 'Sei sicuro di voler riaprire questa distinta base? Potrai usarla per creare nuovi ordini di lavorazione.',
				'Delays_MAIN_DELAY_MRP' => 'Ordine di lavorazione in corso',
			),
			'en_US' => array(
				'ThirdParties' => 'Contacts',
				'Contacts' => 'People/Addresses',
				'ContactsAddresses' => 'People/Addresses',
				'ContactsAddressesExt' => 'Shared people/addresses',
				'Contact' => 'Person/Address',
				'NewContact' => 'New person',
				'NewContactAddress' => 'New person/address',
				'ContactCategoriesShort' => 'People tags/categories',
				'TMenuProducts' => 'Logistics',
			),
			'fr_FR' => array(
				'ThirdParties' => 'Contacts',
				'Contacts' => 'Personnes/Adresses',
				'ContactsAddresses' => 'Personnes/Adresses',
				'ContactsAddressesExt' => 'Personnes/adresses partagées',
				'Contact' => 'Personne/Adresse',
				'NewContact' => 'Nouvelle personne',
				'NewContactAddress' => 'Nouvelle personne/adresse',
				'ContactCategoriesShort' => 'Tags/catégories personnes',
				'TMenuProducts' => 'Logistique',
			),
			'es_ES' => array(
				'ThirdParties' => 'Contactos',
				'Contacts' => 'Personas/Direcciones',
				'ContactsAddresses' => 'Personas/Direcciones',
				'ContactsAddressesExt' => 'Personas/direcciones compartidas',
				'Contact' => 'Persona/Dirección',
				'NewContact' => 'Nueva persona',
				'NewContactAddress' => 'Nueva persona/dirección',
				'ContactCategoriesShort' => 'Etiquetas/categorías personas',
				'TMenuProducts' => 'Logística',
			),
		),
		// Texts of stock, shipments, lots and receptions left in English in the Italian files of Dolibarr, and a clearer
		// message on the page "New shipment" opened without an order
		'DOLIDESK_FIX_TRANSLATIONS' => array(
			'it_IT' => array(
				'ShipmentCreationIsDoneFromOrder' => 'Le spedizioni si creano dall\'ordine cliente: aprire l\'ordine convalidato e usare "Crea spedizione". <a href="'.$ordersurl.'">Ordini da spedire</a>',
				'CreateSimpleShipment' => 'L\'amministratore può comunque attivare le spedizioni semplici, senza ordine, nelle impostazioni del modulo Spedizioni.',
				'WarehouseDestination' => 'Magazzino di destinazione',
				'ProductValuesAndMovements' => 'Valori e movimenti del prodotto',
				'Stocktransfer' => 'Trasferimento di magazzino',
				'ListStockTransferProject' => 'Trasferimenti di magazzino collegati al progetto',
				'StockDiffPhysicTeoric' => 'Motivo della differenza tra scorta fisica e virtuale',
				'SelectProductWithNotNullQty' => 'Selezionare almeno un prodotto con quantità diversa da zero e un fornitore',
				'RecordMovement' => 'Registra il trasferimento',
				'ProductStockWarehouseCreated' => 'Soglia di allerta e scorta ottimale create',
				'ProductStockWarehouseUpdated' => 'Soglia di allerta e scorta ottimale aggiornate',
				'ProductStockWarehouseDeleted' => 'Soglia di allerta e scorta ottimale eliminate',
				'AddNewProductStockWarehouse' => 'Imposta soglia di allerta e scorta ottimale',
				'InventoryDate' => 'Data dell\'inventario',
				'DateInventory' => 'Data dell\'inventario',
				'inventoryCreate' => 'Crea nuovo',
				'inventorySelectWarehouse' => 'Scelta del magazzino',
				'inventoryErrorQtyAdd' => 'Errore: una quantità è minore di zero',
				'inventoryWarningProductAlreadyExists' => 'Questo prodotto è già nell\'elenco',
				'SelectFournisseur' => 'Filtro fornitore',
				'OnlyProdsInStock' => 'Non aggiungere prodotti senza scorte',
				'CreateDeliveryOrder' => 'Genera la ricevuta di consegna',
				'SetDeliveryDate' => 'Imposta la data di consegna prevista',
				'ValidateDeliveryReceiptConfirm' => 'Convalidare questa ricevuta di consegna?',
				'DeleteDeliveryReceiptConfirm' => 'Eliminare la ricevuta di consegna <b>%s</b>?',
				'NameAndSignature' => 'Nome e firma:',
				'Recipient' => 'Destinatario della consegna',
				'ErrorStockIsNotEnough' => 'Scorte insufficienti',
				'NonExistentOrder' => 'Ordine inesistente',
				'NoShipmentLineChangeDetected' => 'Nessuna modifica alle righe della spedizione.',
				'ErrorBatchesNeedStockManagement' => 'Errore: un prodotto gestito a lotti deve essere gestito anche a magazzino.',
				'BatchInformationNotfound' => 'Informazioni sul lotto non trovate',
				'SupplierCard' => 'Scheda fornitore',
				'NoPriceDefinedForThisSupplier' => 'Nessun prezzo/quantità per questo fornitore e prodotto',
				'NoSupplierPriceDefinedForThisProduct' => 'Nessun prezzo fornitore per questo prodotto',
				'SuppliersPricesOfProductsOrServices' => 'Prezzi fornitore (di prodotti o servizi)',
				'ProductSupplierDescription' => 'Descrizione del prodotto per il fornitore',
				'PackagingForThisProduct' => 'Arrotonda le quantità al multiplo superiore',
				'QtyRecalculatedWithPackaging' => 'La quantità della riga è stata ricalcolata secondo i multipli della confezione',
				'PMPValue' => 'Costo medio ponderato',
				'AmountUsedToUpdateWAP' => 'Importo unitario per aggiornare il costo medio ponderato',
				'DeleteCustomerPrice' => 'Elimina il prezzo del cliente',
				'ConfirmDeleteCustomerPrice' => 'Eliminare questo prezzo specifico del cliente?',
				'ForceDeleteChildPriceSoc' => 'Elimina questo prezzo anche nelle filiali del cliente',
				'DeleteReception' => 'Elimina la ricezione',
				'ReceptionSentByEMail' => 'Ricezione inviata per email',
				'ReceptionValidated' => 'Ricezione convalidata',
				'DateReception' => 'Data della ricezione',
				'SetReceptionDate' => 'Imposta la data della ricezione',
			),
			'en_US' => array(
				'ShipmentCreationIsDoneFromOrder' => 'Shipments are created from the sales order: open the validated order and use "Create shipment". <a href="'.$ordersurl.'">Orders to ship</a>',
			),
			'fr_FR' => array(
				'ShipmentCreationIsDoneFromOrder' => 'Les expéditions se créent depuis la commande client : ouvrir la commande validée et utiliser « Créer expédition ». <a href="'.$ordersurl.'">Commandes à expédier</a>',
			),
			'es_ES' => array(
				'ShipmentCreationIsDoneFromOrder' => 'Los envíos se crean desde el pedido de cliente: abrir el pedido validado y usar "Crear envío". <a href="'.$ordersurl.'">Pedidos por enviar</a>',
			),
		),
	);
}

/**
 * Rows added by doliDesk in the current entity
 *
 * @return	array<int,string>	"lang|key"
 */
function dolideskI18nAdded()
{
	$added = json_decode(getDolGlobalString('DOLIDESK_I18N_ADDED', '[]'), true);
	return is_array($added) ? array_values(array_filter($added, 'is_string')) : array();
}

/**
 * Save the list of the rows added by doliDesk
 *
 * @param	DoliDB				$db		Database handler
 * @param	array<int,string>	$added	"lang|key"
 * @return	void
 */
function dolideskI18nSaveAdded($db, $added)
{
	global $conf;

	if (empty($added)) {
		dolibarr_del_const($db, 'DOLIDESK_I18N_ADDED', $conf->entity);
	} else {
		dolibarr_set_const($db, 'DOLIDESK_I18N_ADDED', json_encode(array_values(array_unique($added))), 'chaine', 0, '', $conf->entity);
	}
}

/**
 * Write the texts of a group in the translation overrides, only for the keys not already replaced
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$group	Option constant of the group
 * @return	int				Number of rows added, <0 if KO
 */
function dolideskI18nApply($db, $group)
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$groups = dolideskI18nGroups();
	if (empty($groups[$group])) {
		return 0;
	}
	$added = dolideskI18nAdded();
	$nb = 0;
	foreach ($groups[$group] as $lang => $texts) {
		foreach ($texts as $key => $value) {
			$sql = "SELECT rowid FROM ".$db->prefix()."overwrite_trans";
			$sql .= " WHERE transkey = '".$db->escape($key)."' AND lang = '".$db->escape($lang)."' AND entity IN (0, ".((int) $conf->entity).")";
			$resql = $db->query($sql);
			if (!$resql) {
				return -1;
			}
			if ($db->num_rows($resql)) {
				continue;	// Already replaced by the administrator, by another module or by a previous activation
			}
			$sql = "INSERT INTO ".$db->prefix()."overwrite_trans (entity, lang, transkey, transvalue)";
			$sql .= " VALUES (".((int) $conf->entity).", '".$db->escape($lang)."', '".$db->escape($key)."', '".$db->escape($value)."')";
			if (!$db->query($sql)) {
				return -1;
			}
			$added[] = $lang.'|'.$key;
			$nb++;
		}
	}
	if ($nb) {
		dolideskI18nSaveAdded($db, $added);
	}
	// The overrides are read only when this option is on (Setup > Translation turns it on too)
	if (!getDolGlobalInt('MAIN_ENABLE_OVERWRITE_TRANSLATION')) {
		dolibarr_set_const($db, 'MAIN_ENABLE_OVERWRITE_TRANSLATION', '1', 'chaine', 0, '', $conf->entity);
	}
	return $nb;
}

/**
 * Delete the rows added by doliDesk for a group (or for all groups) that still hold the text of doliDesk.
 * A row changed by the administrator stays, and doliDesk forgets it.
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$group	Option constant of the group, '' for all groups
 * @return	int				Number of rows deleted, <0 if KO
 */
function dolideskI18nRemove($db, $group = '')
{
	global $conf;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	$groups = dolideskI18nGroups();
	$added = dolideskI18nAdded();
	$keep = array();
	$nb = 0;
	foreach ($added as $item) {
		list($lang, $key) = array_pad(explode('|', $item, 2), 2, '');
		$value = null;
		foreach ($groups as $code => $langs) {
			if (($group === '' || $group === $code) && isset($langs[$lang][$key])) {
				$value = $langs[$lang][$key];
			}
		}
		if ($value === null) {
			$keep[] = $item;	// Row of another group
			continue;
		}
		$sql = "DELETE FROM ".$db->prefix()."overwrite_trans";
		$sql .= " WHERE transkey = '".$db->escape($key)."' AND lang = '".$db->escape($lang)."' AND entity = ".((int) $conf->entity);
		$sql .= " AND transvalue = '".$db->escape($value)."'";
		$resql = $db->query($sql);
		if (!$resql) {
			return -1;
		}
		$nb += $db->affected_rows($resql);
	}
	dolideskI18nSaveAdded($db, $keep);
	return $nb;
}

/**
 * Number of rows of a group added by doliDesk and still present
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$group	Option constant of the group
 * @return	int
 */
function dolideskI18nCount($db, $group)
{
	global $conf;

	$groups = dolideskI18nGroups();
	$nb = 0;
	foreach (dolideskI18nAdded() as $item) {
		list($lang, $key) = array_pad(explode('|', $item, 2), 2, '');
		if (!isset($groups[$group][$lang][$key])) {
			continue;
		}
		$sql = "SELECT rowid FROM ".$db->prefix()."overwrite_trans WHERE transkey = '".$db->escape($key)."' AND lang = '".$db->escape($lang)."'";
		$sql .= " AND entity = ".((int) $conf->entity)." AND transvalue = '".$db->escape($groups[$group][$lang][$key])."'";
		$resql = $db->query($sql);
		if ($resql && $db->num_rows($resql)) {
			$nb++;
		}
	}
	return $nb;
}
