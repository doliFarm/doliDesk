# doliDesk for [Dolibarr ERP & CRM](https://www.dolibarr.org)

doliDesk adds **simple pages over the standard objects of Dolibarr**: contacts (third parties and people) and logistics (products, stock, lots, shipments). The aim is fewer menus, fewer fields at first entry and less manual typing, without changing how Dolibarr works.

- **No copy of data, no core change.** The pages read and write the standard objects of Dolibarr with their own permissions. Every page links to the full Dolibarr page, which stays available.
- **Works alone**, with the standard modules of Dolibarr only.
- **Optional integration with the doliFarm suite** (farm dossier, production plans, traceability of lots): when those modules are enabled, they add their sections to the pages of doliDesk.

## Features

Available now:

- **Fill from VAT number**: in the card of a third party, a button next to the EU VAT number asks the VIES service of the European Commission for the name and address and fills the empty fields (street, zip, town, province).
- **Italian e-invoicing fields** on the third parties: PEC address and SDI recipient code, checked before saving.
- **Simple names**: "Contacts" and "Logistics" in the top menu, "People" for the contacts of the companies, and the Italian texts of stock and shipments that Dolibarr leaves in English. They are standard translation overrides, which the administrator can change, and each group can be turned off in the setup.

- **Contacts in one list**: companies, organisations and people with one search box, filters by role (customer, prospect, supplier, tags), sales representative and town, the data still to complete and the possible duplicates, export CSV.

- **Left menu**: the entries of doliDesk ("List of contacts", to complete, duplicates, import/export) are added at the top of the standard left menu of Dolibarr, whose entries do not change.
- **Products by typology**: a guided creation that asks what the product is and shows only the fields that fit it; the advanced fields of the card of Dolibarr folded.
- **Stock and lots**: one page with views by lot, product and warehouse, expiries, origins of the lots and counters of what needs attention; manual movements with a mandatory reason; a list of the orders to ship.
- **Simple card**: one short page per company or person with roles, contact details, contact people, commercial boxes and the last events; the full card of Dolibarr is one click away. Other modules can add their boxes.
- **Add contact**: a short guided page for a company (VAT number and data from VIES, possible duplicates, roles, contact person) or a person.
- **Roles as tags**: a tree "Roles" in the tags of the third parties (Partner, Consultant, Public body; other modules add their own), usable on any third party.

Coming in the next versions:

- Simple card of a contact with roles, people, addresses and links to the full card.
- Stock and lots in one page (by product, by lot, by warehouse), orders to ship, manual corrections with a reason.

## Requirements

- Dolibarr 23 or 24.
- PHP 8.2 or later.

## Installation

From the zip file: *Home > Setup > Modules > Deploy an external module*, then enable **doliDesk** in *Home > Setup > Modules*.

From git, inside the folder `htdocs/custom` (the folder name must be lower case):

```sh
git clone git@github.com:doliFarm/doliDesk.git dolidesk
```

## Privacy

doliDesk calls no external service by itself. The VIES service of the European Commission is called only when a user presses the button to fill a contact from its VAT number.

## Licence

GPLv3 or (at your option) any later version. See the file `COPYING`.

## Author

[doliFarm.com](https://www.dolifarm.com) – info@dolifarm.com
