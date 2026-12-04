# CHANGELOG DOLIDESK FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 0.1.0 (in development)

- Skeleton of the module: descriptor, setup page with the status of the standard modules used and of the modules of the doliFarm suite, about page from the README.
- Third parties: button "Fill from VAT number" next to the VAT number in the card (VIES REST service of the European Commission, called only when the user presses the button): name, address, zip, town and province fill the empty fields.
- Third parties: fields PEC (certified email) and SDI recipient code of the Italian e-invoicing (extrafields `dolidesk_pec`, `dolidesk_sdi`). The SDI code is saved in capitals without spaces; a wrong PEC or SDI code cancels the save (card, API, import).
- Taken over from doliFarm 1.16 (where the fields were `dolifarm_pec` and `dolifarm_sdi`): doliFarm 1.17.0 moves the values to the new fields by itself.
- Simple names of the areas (option, on by default): top menus "Contacts" for the third parties and "Logistics" for products, stock and shipments; the contacts of the companies become "People" (Italian, English, French, Spanish).
- Completed translations (option, on by default): 49 Italian texts of stock, shipments, lots and receptions left in English by Dolibarr; the page "New shipment" opened without an order explains where shipments are created and links to the orders to ship.
- The texts are rows of the standard translation overrides (Setup > Translation): a key already changed by the administrator is left as it is; turning an option off or disabling the module removes only the texts of doliDesk still unchanged.
- Contacts: one list of companies, organisations and people (`contacts.php`), at the top of the left menu of the area of the third parties with "To complete" and "Possible duplicates". One search box (name, VAT number, tax code, email, phone, contact person), filters by type, role (customer, prospect, supplier, tags/categories, roles of other modules), sales representative, town, data to complete, closed. Column "Data": no VAT number/tax code, no PEC, no contact person, no email or phone, possible duplicate (same VAT number, tax code or name; for people same email or name). Export CSV with the right "Export third parties". Same visibility rules as the lists of Dolibarr.
- Add contact (`newcontact.php`, button in the list and entry of the left menu): company or organisation in four steps (country and VAT number with "Fill from VAT number", data with the fields filled from VIES in green, roles, optional contact person) or a person. Check of duplicates while typing and when saving: same VAT number (with or without the country code), same tax code, similar name; for people same email or same name. Same VAT number or tax code stop the save until "Create anyway". "Save" or "Save and open the full card".
- Roles: tree "Roles" in the customer tags, created at the first activation with Partner, Consultant, Public body; the standard option "a third party can have customer tags even if not customer or prospect" is turned on, so that any third party can have a role. Other modules add their roles with `dolideskRolesEnsure()`.
- Third parties: field "VIES check" (date of the check of the VAT number, read only), written by the page "Add contact".
- Hook `dolideskContactRoles` (context `dolideskcontactlist`): other modules add roles to the list (e.g. "Managed farm" of doliFarm).
- Hooks of the card of the third parties checked on the list of contexts of the page.
- Licence GPL v3 or later.
- Provisional module id 500040, to replace with the reserved id before the publication on DoliStore.
