# CHANGELOG DOLIDESK FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 0.1.0 (in development)

- Skeleton of the module: descriptor, setup page with the status of the standard modules used and of the modules of the doliFarm suite, about page from the README.
- Third parties: button "Fill from VAT number" next to the VAT number in the card (VIES REST service of the European Commission, called only when the user presses the button): name, address, zip, town and province fill the empty fields.
- Third parties: fields PEC (certified email) and SDI recipient code of the Italian e-invoicing (extrafields `dolidesk_pec`, `dolidesk_sdi`). The SDI code is saved in capitals without spaces; a wrong PEC or SDI code cancels the save (card, API, import).
- Taken over from doliFarm 1.16 (where the fields were `dolifarm_pec` and `dolifarm_sdi`): doliFarm 1.17.0 moves the values to the new fields by itself.
- Licence GPL v3 or later.
- Provisional module id 500040, to replace with the reserved id before the publication on DoliStore.
