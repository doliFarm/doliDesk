# doliDesk – indicazioni per Claude

Modulo esterno Dolibarr con **pagine semplici sopra gli oggetti standard** (terzi, contatti, prodotti, scorte, lotti, spedizioni). Nasce dagli audit 03 CONTATTI e 04 LOGISTICA della suite doliFarm; piano di lavoro in `../dolifarm/docs/piano_dolidesk.md`. Destinato anche alla pubblicazione gratuita su DoliStore.

## Regole fondamentali

- **Il core di Dolibarr non si modifica mai.** Tutto passa da hook, trigger, pagine e file del modulo.
- **Nessuna tabella doppia:** le pagine leggono e scrivono gli oggetti standard (`Societe`, `Contact`, `Product`, `MouvementStock`, `Expedition`, ...) con le loro classi. Ogni pagina rimanda alla pagina completa di Dolibarr.
- **Funziona da solo.** Il codice che usa doliFarm, doliTrace o doliField è protetto con `isModEnabled()`; meglio ancora, le parti agricole le forniscono quei moduli tramite gli hook di doliDesk. doliDesk non legge le tabelle della suite.
- **doliFarm non dipende da doliDesk:** deve funzionare anche senza.
- **Permessi:** quelli dei moduli standard (`societe`, `produit`, `stock`, `expedition`, `categorie`), controllati su ogni pagina.
- Il nome della cartella è `dolidesk`, tutto minuscolo.

## Pubblicazione su DoliStore

- Licenza **GPL v3 o successiva** (`COPYING`). Intestazioni: i file derivati dal modello di ModuleBuilder mantengono i copyright degli autori di Dolibarr e aggiungono `Copyright (C) 2026 Luigi Grillo - doliFarm.com <info@dolifarm.com>`; i file nuovi hanno solo questa riga, sempre con testo GPL v3+.
- **ID 500004**, nella numerazione della suite doliFarm (500001 doliFarm, 500002 doliAgroPass, 500003 doliTrace, 500030 doliField), famiglia "doliFARM" come gli altri moduli della suite (deciso il 05/12/2026). È nella fascia per uso interno: va bene per la VPS, ma per DoliStore serve un ID riservato sulla pagina wiki "List of modules id".
- `langs/en_US` **completa** (obbligatoria); anche it_IT, fr_FR, es_ES. Chiavi in inglese con prefisso `DoliDesk`; nei valori niente `%` isolato.
- Nessuna chiamata esterna tranne VIES, solo su richiesta dell'utente. Niente statistiche, niente "phone home". Scritture solo in `DOL_DATA_ROOT`.
- README.md e ChangeLog.md in inglese; README-it.md in italiano.

## Compatibilità

- Dolibarr **23 e 24** (`need_dolibarr_version` 23), PHP **8.2 o successivo**, provato su 8.4 nel Docker `C:\dolibarr\docker-php8` (http://localhost:8089).
- Niente deprecazioni PHP 8.x: proprietà dichiarate, niente `null` alle funzioni native, nullable espliciti.
- SQL semplice e portabile (MySQL 8 / MariaDB), nomi in minuscolo, script idempotenti e non distruttivi.

## Convenzioni di codice

- Stile Dolibarr: tab, `GETPOST()`/`GETPOSTINT()`, `$db->escape()` e `(int)`, `$user->hasRight()`, `getDolGlobalString()`/`getDolGlobalInt()`, `dolibarr_set_const()`, `dol_syslog()`, token CSRF sui form, `restrictedArea()` o controllo equivalente.
- Verifica della sintassi (Git Bash): `cd /c/dolibarr/docker-php8 && MSYS_NO_PATHCONV=1 docker compose exec -T web php -l /var/www/html/custom/dolidesk/<file>`.
- Controllo di stile con il ruleset di Dolibarr 24 prima di ogni commit: strumenti in `C:\dolibarr\tools\codesniffer`, copiati nel container con `docker compose cp "C:/dolibarr/tools/codesniffer" web:/opt/` (da ripetere se il container viene ricreato), poi `MSYS_NO_PATHCONV=1 docker compose exec -T web php /opt/codesniffer/phpcs.phar --standard=/opt/codesniffer/ruleset-custom.xml /var/www/html/custom/dolidesk`. `ruleset-custom.xml` = regole ufficiali senza l'esclusione di `htdocs/custom`.
- Niente file di debug, niente scritture in `/tmp`.

## Git

- Lavoro su `develop`; `main` = versioni rilasciate. Tag `vX.Y.Z` allineati a `$this->version` e `ChangeLog.md`. Fine riga LF (`.gitattributes`).
- `docs/` è escluso da git.
