# doliDesk per [Dolibarr ERP & CRM](https://www.dolibarr.org)

doliDesk aggiunge **pagine semplici sopra gli oggetti standard di Dolibarr**: contatti (terzi e persone) e logistica (prodotti, scorte, lotti, spedizioni). L'obiettivo è avere meno menu, meno campi al primo inserimento e meno dati da scrivere a mano, senza cambiare il funzionamento di Dolibarr.

- **Nessuna copia dei dati, nessuna modifica al core.** Le pagine leggono e scrivono gli oggetti standard di Dolibarr con i loro permessi. Ogni pagina rimanda alla pagina completa di Dolibarr, che resta disponibile.
- **Funziona da solo**, con i soli moduli standard di Dolibarr.
- **Integrazione facoltativa con la suite doliFarm** (fascicolo aziendale, piani di produzione, tracciabilità dei lotti): quando quei moduli sono attivi, aggiungono le loro sezioni alle pagine di doliDesk.

## Funzioni

Già disponibili:

- **Compila dalla P.IVA**: nella scheda di un terzo, un pulsante accanto alla partita IVA chiede al servizio VIES della Commissione europea nome e indirizzo e compila i campi vuoti (indirizzo, CAP, comune, provincia).
- **Campi della fatturazione elettronica** sui terzi: PEC e codice destinatario SDI, controllati prima del salvataggio.
- **Nomi semplici**: "Contatti" e "Logistica" nel menu superiore, "Persone" per i contatti delle aziende, e i testi di magazzino e spedizioni che Dolibarr lascia in inglese. Sono traduzioni sovrascritte standard, modificabili dall'amministratore, e ogni gruppo si può spegnere nelle impostazioni.

- **Contatti in un solo elenco**: aziende, enti e persone con una ricerca unica, filtri per ruolo (cliente, potenziale, fornitore, tag), commerciale e comune, i dati da completare e i possibili duplicati, esportazione CSV.

- **Menu di sinistra**: le voci di doliDesk ("Elenco contatti", da completare, duplicati, importa/esporta) si aggiungono in cima al menu di sinistra standard di Dolibarr, le cui voci non cambiano.
- **Prodotti per tipologia**: creazione guidata che chiede che cos'è il prodotto e mostra solo i campi pertinenti; i campi avanzati della scheda di Dolibarr ripiegati.
- **Scorte e lotti**: una pagina con le viste per lotto, prodotto e magazzino, scadenze, origine dei lotti e contatori di ciò che richiede attenzione; movimenti manuali con causale obbligatoria; elenco degli ordini da spedire.
- **Scheda semplice**: una pagina corta per azienda o persona con ruoli, recapiti, referenti, riquadri commerciali e ultime attività; la scheda completa di Dolibarr è a un clic. Gli altri moduli possono aggiungere i loro riquadri.
- **Aggiungi contatto**: una pagina guidata breve per un'azienda (partita IVA e dati da VIES, possibili duplicati, ruoli, referente) o una persona.
- **Ruoli come tag**: un albero "Ruoli" nei tag dei terzi (Partner, Consulente, Ente pubblico; gli altri moduli aggiungono i loro), utilizzabile su qualsiasi terzo.

Nelle prossime versioni:

- Scheda semplice del contatto con ruoli, persone, recapiti e collegamento alla scheda completa.
- Scorte e lotti in una sola pagina (per prodotto, per lotto, per magazzino), ordini da spedire, rettifiche manuali con causale.

## Requisiti

- Dolibarr 23 o 24.
- PHP 8.2 o successivo.

## Installazione

Dal file zip: *Home > Impostazioni > Moduli > Installa un modulo esterno*, poi attivare **doliDesk** in *Home > Impostazioni > Moduli*.

Da git, dentro la cartella `htdocs/custom` (il nome della cartella deve essere minuscolo):

```sh
git clone git@github.com:doliFarm/doliDesk.git dolidesk
```

## Privacy

doliDesk non chiama da solo nessun servizio esterno. Il servizio VIES della Commissione europea viene chiamato solo quando un utente preme il pulsante per compilare un contatto dalla partita IVA.

## Licenza

GPLv3 o (a scelta) qualsiasi versione successiva. Vedere il file `COPYING`.

## Autore

[doliFarm.com](https://www.dolifarm.com) – info@dolifarm.com
