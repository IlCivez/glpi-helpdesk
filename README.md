# Helpdesk di prova con GLPI

Configurazione di [GLPI](https://github.com/glpi-project/glpi), software libero per l'assistenza informatica, per un'azienda inventata: **Arredi Esempio Srl**, che usa un ERP e un CRM.

**[Apri la demo](https://ilcivez.github.io/glpi-helpdesk/)**: le pagine vere di questa installazione, in sola lettura, senza accesso.

Il problema di partenza: le richieste arrivano senza classificazione, nessuno sa chi se ne occupa ed entro quando. Qui basta scegliere la categoria e indicare l'urgenza; gruppo e scadenze li assegnano le regole.

![Elenco delle chiamate aperte, ordinate per scadenza](immagini/ticket.webp)

## Cosa è configurato

| Parte | Scelta | Perché |
|---|---|---|
| Categorie | 5 aree (ERP, CRM, Accessi, Postazione, Migliorie) e 9 voci | Poche e con i nomi usati in ufficio: chi chiede sa dove cliccare |
| Gruppi | Primo livello, Applicativi | Accessi e postazioni si risolvono subito; ERP e CRM vanno a chi li conosce |
| Tempi | Presa in carico e soluzione per 4 priorità | Da 1 e 4 ore (molto alta) a 8 e 40 ore (bassa) |
| Orario | Lunedì–venerdì, 8:30–12:30 e 13:30–17:30 | Le scadenze contano solo le ore d'ufficio |
| Regole | 5 per il gruppo, 4 per i tempi | Lo smistamento non dipende da chi apre la richiesta |
| Guide | 3 articoli | Rispondono ai casi che si ripetono, prima del ticket |

![Tempi di presa in carico e soluzione](immagini/sla.webp)

## Due cose che si sbagliano facilmente

- **La presa in carico risultava sempre immediata.** GLPI conta anche l'assegnazione automatica al gruppo. Le regole ora la escludono: vale solo quando se ne occupa una persona.
- **Il cruscotto parte con dati di simulazione.** Su un'installazione nuova mostra 1.500 chiamate che non esistono. La configurazione spegne la simulazione.

![Cruscotto con i dati dei ticket di prova](immagini/cruscotto.webp)

## Cosa si legge dai ticket di prova

I 20 ticket sono inventati. Di 14 risolti, 13 rispettano i tempi; uno no, per un pezzo da sostituire. Al momento delle immagini dei 6 aperti 3 avevano superato il tempo di soluzione e altri 2 quello di presa in carico.

## Provarlo davvero

La demo è una copia statica delle pagine (cartella `docs`): si naviga, ma non si possono aprire o modificare chiamate. Per usare GLPI:

Serve Docker. Solo sul proprio computer: le password del file `docker-compose.yml` sono di prova.

```sh
docker compose up -d
# attendere che http://127.0.0.1:8091 mostri la pagina di accesso
docker compose cp configurazione/configura.php glpi:/tmp/configura.php
docker compose exec glpi php /tmp/configura.php
```

Si entra con l'utente iniziale di GLPI, `glpi`. Cambiare subito la sua password e disattivare gli altri account iniziali:

```sh
docker compose exec glpi php bin/console user:reset_password glpi
docker compose exec glpi php bin/console user:disable tech
```

Lo script si esegue una volta sola; se trova la configurazione già presente si ferma. Le date dei ticket sono calcolate dal giorno in cui si lancia.

## Limiti

- È una prova, non un servizio usato da un'azienda.
- Non sono configurate le email né l'accesso con gli account aziendali.
- Provato con GLPI 12.0.3.

## Crediti

GLPI è di [Teclib' e dei suoi collaboratori](https://github.com/glpi-project/glpi), con licenza GPL-3.0. Questo repository contiene la configurazione e, in `docs`, una copia delle pagine e degli stili di GLPI 12.0.3, modificata l'11 dicembre 2026 per la sola lettura: menu ridotto, moduli e pulsanti spenti. Anche questi sono GPL-3.0. Configurazione e demo realizzate con agenti IA.
