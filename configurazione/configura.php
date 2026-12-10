<?php
/**
 * Configura un helpdesk di prova in GLPI: azienda, gruppi, categorie, orari, SLA, regole, guide e ticket inventati.
 * Usa le classi di GLPI, così valgono gli stessi controlli dell'interfaccia.
 * Si esegue una volta sola su un'installazione vuota: vedi README.
 */

use Glpi\Kernel\Kernel;

require '/var/www/glpi/vendor/autoload.php';
$kernel = new Kernel(); // GLPI lo cerca come variabile globale
$kernel->boot();

const AZIENDA = 'Arredi Esempio Srl';

// Sessione dell'amministratore
$admin = new User();
$admin->getFromDBbyName('glpi');
$auth = new Auth();
$auth->auth_succeded = true;
$auth->user = $admin;
Session::init($auth, true);

if (countElementsInTable('glpi_slms') > 0) {
    exit("Già configurato: nessuna modifica.\n");
}

/** Aggiunge un elemento e si ferma al primo errore. */
function aggiungi(string $classe, array $dati): int
{
    $o = new $classe();
    $id = $o->add($dati);
    if (!$id) {
        fwrite(STDERR, "Errore: $classe " . json_encode($dati, JSON_UNESCAPED_UNICODE) . "\n" . json_encode($_SESSION['MESSAGE_AFTER_REDIRECT'] ?? []) . "\n");
        exit(1);
    }
    return (int) $id;
}

function adesso(string $quando): void
{
    $_SESSION['glpi_currenttime'] = $quando;
}

// GLPI parte con cruscotti di simulazione: si spengono, altrimenti i numeri mostrati non sono quelli dei ticket
Config::setConfigurationValues('core', ['language' => 'it_IT', 'date_format' => 1, 'is_demo_dashboards' => 0]);
(new Entity())->update(['id' => 0, 'name' => AZIENDA]);

// --- Orario d'ufficio: gli SLA contano solo queste ore
$calendario = aggiungi('Calendar', ['name' => "Orario d'ufficio", 'entities_id' => 0, 'is_recursive' => 1]);
for ($g = 1; $g <= 5; $g++) {
    aggiungi('CalendarSegment', ['calendars_id' => $calendario, 'day' => $g, 'begin' => '08:30:00', 'end' => '12:30:00']);
    aggiungi('CalendarSegment', ['calendars_id' => $calendario, 'day' => $g, 'begin' => '13:30:00', 'end' => '17:30:00']);
}

// --- Gruppi e persone (inventate)
$gruppi = [];
foreach (['Primo livello' => 'Riceve, classifica e risolve le richieste semplici.', 'Applicativi' => 'ERP e CRM: errori, configurazioni, migliorie.'] as $nome => $nota) {
    $gruppi[$nome] = aggiungi('Group', ['name' => $nome, 'comment' => $nota, 'entities_id' => 0, 'is_recursive' => 1, 'is_assign' => 1, 'is_requester' => 0]);
}
$profili = ['Technician' => 6, 'Self-Service' => 1];
$persone = [];
foreach ([
    ['l.ferri', 'Ferri', 'Lia', 'Technician', 'Primo livello'],
    ['d.nardi', 'Nardi', 'Dario', 'Technician', 'Applicativi'],
    ['s.conti', 'Conti', 'Sara', 'Self-Service', null],
    ['m.galli', 'Galli', 'Mauro', 'Self-Service', null],
    ['e.riva', 'Riva', 'Elena', 'Self-Service', null],
] as [$login, $cognome, $nome, $profilo, $gruppo]) {
    // Senza password: sono persone di scena, non devono poter entrare
    $persone[$login] = aggiungi('User', ['name' => $login, 'realname' => $cognome, 'firstname' => $nome, 'language' => 'it_IT', 'profiles_id' => $profili[$profilo], '_profiles_id' => $profili[$profilo], '_entities_id' => 0, '_is_recursive' => 1]);
    if ($gruppo) {
        aggiungi('Group_User', ['users_id' => $persone[$login], 'groups_id' => $gruppi[$gruppo]]);
    }
}

// --- Categorie: poche e per applicativo, così il richiedente sa scegliere
$categorie = [];
foreach ([
    'ERP' => ['Ordini e acquisti', 'Fatturazione', 'Magazzino'],
    'CRM' => ['Clienti e contatti', 'Offerte'],
    'Accessi' => ['Password e account', 'Permessi'],
    'Postazione' => ['Computer', 'Stampanti'],
    'Migliorie' => [],
] as $madre => $figlie) {
    $categorie[$madre] = aggiungi('ITILCategory', ['name' => $madre, 'entities_id' => 0, 'is_recursive' => 1]);
    foreach ($figlie as $figlia) {
        $categorie[$figlia] = aggiungi('ITILCategory', ['name' => $figlia, 'itilcategories_id' => $categorie[$madre], 'entities_id' => 0, 'is_recursive' => 1]);
    }
}

// --- Tempi di risposta per priorità
$slm = aggiungi('SLM', ['name' => 'Assistenza interna', 'entities_id' => 0, 'is_recursive' => 1, 'use_ticket_calendar' => 0, 'calendars_id' => $calendario]);
$livelli = [5 => ['Molto alta', 1, 4], 4 => ['Alta', 2, 8], 3 => ['Media', 4, 24], 2 => ['Bassa', 8, 40]]; // ore lavorative: presa in carico, soluzione
$sla = [];
foreach ($livelli as $priorita => [$nome, $presa, $soluzione]) {
    foreach ([SLM::TTO => ['presa in carico', $presa, 'slas_id_tto'], SLM::TTR => ['soluzione', $soluzione, 'slas_id_ttr']] as $tipo => [$cosa, $ore, $campo]) {
        $sla[$priorita][$campo] = aggiungi('SLA', ['name' => "$nome: $cosa in $ore " . ($ore === 1 ? 'ora' : 'ore'), 'slms_id' => $slm, 'type' => $tipo, 'number_time' => $ore, 'definition_time' => 'hour', 'entities_id' => 0, 'is_recursive' => 1]);
    }
}

// --- Regole: chi se ne occupa e con quali tempi lo decide la classificazione, non chi apre il ticket
function regola(string $nome, array $criteri, array $azioni): void
{
    $id = aggiungi('RuleTicket', ['name' => $nome, 'sub_type' => 'RuleTicket', 'match' => 'AND', 'is_active' => 1, 'entities_id' => 0, 'is_recursive' => 1, 'condition' => 1]);
    foreach ($criteri as [$criterio, $condizione, $valore]) {
        aggiungi('RuleCriteria', ['rules_id' => $id, 'criteria' => $criterio, 'condition' => $condizione, 'pattern' => $valore]);
    }
    foreach ($azioni as $campo => $valore) {
        // takeintoaccount_delay_stat: lo smistamento automatico al gruppo non vale come presa in carico
        $tipo = $campo === 'takeintoaccount_delay_stat' ? 'do_not_compute' : 'assign';
        aggiungi('RuleAction', ['rules_id' => $id, 'action_type' => $tipo, 'field' => $campo, 'value' => $valore]);
    }
}
foreach (['ERP' => 'Applicativi', 'CRM' => 'Applicativi', 'Migliorie' => 'Applicativi', 'Accessi' => 'Primo livello', 'Postazione' => 'Primo livello'] as $cat => $gruppo) {
    regola("$cat → $gruppo", [['itilcategories_id', Rule::PATTERN_UNDER, $categorie[$cat]]], ['_groups_id_assign' => $gruppi[$gruppo], 'takeintoaccount_delay_stat' => 1]);
}
foreach ($livelli as $priorita => [$nome]) {
    regola("Priorità $nome: tempi", [['priority', Rule::PATTERN_IS, $priorita]], $sla[$priorita]);
}

// --- Guide per i casi che si ripetono
foreach ([
    ['Password dimenticata: cosa fare', '<p>1. Nella pagina di accesso scegli «Password dimenticata».</p><p>2. Se l\'email non arriva entro 10 minuti, apri una richiesta in <b>Accessi &gt; Password e account</b>.</p><p>L\'assistenza non chiede mai la password.</p>'],
    ['Fattura bloccata nell\'ERP: controlli prima di aprire un ticket', '<p>1. Il cliente ha partita IVA e codice destinatario?</p><p>2. Ogni riga ha l\'aliquota IVA?</p><p>3. La data è nell\'esercizio aperto?</p><p>Se i tre controlli sono a posto, apri un ticket in <b>ERP &gt; Fatturazione</b> con il numero del documento.</p>'],
    ['Come si sceglie la priorità', '<p><b>Molto alta</b>: più persone ferme. <b>Alta</b>: una persona ferma. <b>Media</b>: si lavora con un\'alternativa. <b>Bassa</b>: domanda o miglioria.</p>'],
] as [$titolo, $testo]) {
    aggiungi('KnowbaseItem', ['name' => $titolo, 'answer' => $testo, 'is_faq' => 1, 'users_id' => $admin->getID(), '_visibility' => ['_type' => 'Entity', 'entities_id' => 0, 'is_recursive' => 1]]);
}

// --- Ticket inventati: [giorni lavorativi fa, ora, richiedente, categoria, priorità, tipo, titolo, testo, ore alla presa in carico, ore alla soluzione, soluzione]
// Ore null = non ancora successo.
$i = Ticket::INCIDENT_TYPE;
$r = Ticket::DEMAND_TYPE;
$ticket = [
    [19, '09:05', 's.conti', 'Fatturazione', 4, $i, 'Fattura rifiutata: codice destinatario mancante', 'La fattura 214 non parte.', 1, 3, 'Codice destinatario aggiunto nella scheda del cliente; fattura inviata di nuovo.'],
    [18, '10:20', 'm.galli', 'Stampanti', 3, $i, 'La stampante del magazzino stampa righe bianche', 'Succede sulle etichette.', 2, 5, 'Testina pulita ed etichette di prova corrette.'],
    [17, '08:45', 'e.riva', 'Password e account', 3, $r, 'Nuovo account per una collega', 'Inizia lunedì in ufficio acquisti.', 1, 4, 'Account creato con i permessi del profilo Acquisti.'],
    [16, '14:10', 's.conti', 'Ordini e acquisti', 3, $i, 'Ordine duplicato dopo il salvataggio', 'Due ordini identici con numeri diversi.', 3, 20, 'Doppio clic sul pulsante Salva. Secondo ordine annullato; segnalato al fornitore dell\'ERP.'],
    [15, '09:30', 'm.galli', 'Magazzino', 5, $i, 'Nessuno riesce a registrare i carichi', 'Il magazzino è fermo.', 1, 3, 'Sessione bloccata chiusa; carichi registrati.'],
    [13, '11:00', 'e.riva', 'Clienti e contatti', 2, $r, 'Unire due schede dello stesso cliente', 'Ci sono due schede per Falegnameria Prova.', 5, 22, 'Schede unite dopo conferma del commerciale.'],
    [12, '15:00', 's.conti', 'Permessi', 3, $r, 'Accesso in sola lettura ai listini', 'Mi serve per le offerte.', 2, 9, 'Permesso assegnato dopo l\'ok del responsabile.'],
    [11, '08:50', 'm.galli', 'Computer', 4, $i, 'Il computer del banco non si accende', 'Nessuna luce.', 1, 14, 'Alimentatore sostituito. Nel frattempo usato il portatile di scorta.'],
    [10, '10:05', 'e.riva', 'Offerte', 3, $i, 'Lo sconto non compare nella stampa dell\'offerta', 'A video è giusto, nel PDF manca.', 2, 12, 'Campo sconto aggiunto al modello di stampa e provato su tre offerte.'],
    [9, '16:20', 's.conti', 'Fatturazione', 4, $i, 'IVA sbagliata su una nota di credito', 'Propone 22% invece di 10%.', 1, 6, 'Aliquota corretta nella scheda articolo.'],
    [8, '09:15', 'm.galli', 'Password e account', 3, $i, 'Account bloccato dopo troppi tentativi', 'Non entro nell\'ERP.', 1, 2, 'Account sbloccato dopo verifica dell\'identità.'],
    [7, '11:40', 'e.riva', 'Migliorie', 2, $r, 'Esportare le offerte perse con il motivo', 'Servirebbe ogni mese.', 4, 30, 'Filtro salvato nel CRM con esportazione in Excel.'],
    [6, '08:40', 's.conti', 'Ordini e acquisti', 3, $i, 'Il fornitore non compare nella ricerca', 'È presente in anagrafica.', 2, 7, 'Il fornitore era segnato come non attivo: riattivato.'],
    [5, '13:45', 'm.galli', 'Magazzino', 4, $i, 'Giacenza negativa dopo un reso', 'Articolo A-104.', 1, 5, 'Causale del reso corretta e giacenza ricalcolata.'],
    [4, '10:30', 'e.riva', 'Offerte', 3, $i, 'Offerta non collegata al cliente', 'Dopo l\'importazione da Excel.', 3, null, null],
    [3, '09:10', 's.conti', 'Permessi', 3, $r, 'Accesso al CRM per il nuovo commerciale', 'Profilo Vendite.', 2, null, null],
    [2, '14:30', 'm.galli', 'Stampanti', 2, $r, 'Nuova stampante per le etichette', 'Quella attuale è lenta.', 6, null, null],
    [1, '08:55', 's.conti', 'Fatturazione', 4, $i, 'Totale diverso tra ordine e fattura', 'Differenza di 2 centesimi.', 1, null, null],
    [1, '16:00', 'e.riva', 'Clienti e contatti', 3, $i, 'Email del cliente non aggiornata nel CRM', 'Nell\'ERP è giusta.', null, null, null],
    [0, '08:35', 'm.galli', 'Magazzino', 3, $i, 'Codice a barre non letto dal palmare', 'Solo sugli articoli nuovi.', null, null, null],
];

$cal = new Calendar();
$cal->getFromDB($calendario);
$dopo = fn(string $da, float $ore): string => $cal->computeEndDate($da, (int) ($ore * HOUR_TIMESTAMP));
$oggi = new DateTimeImmutable('today');
while ((int) $oggi->format('N') > 5) {
    $oggi = $oggi->modify('-1 day');
}
foreach ($ticket as [$giorni, $ora, $chi, $cat, $priorita, $tipo, $titolo, $testo, $presa, $chiusura, $soluzione]) {
    $aperto = ($giorni ? $oggi->modify("-$giorni weekdays") : $oggi)->format('Y-m-d') . " $ora:00";
    adesso($aperto);
    $id = aggiungi('Ticket', ['name' => $titolo, 'content' => "<p>$testo</p>", 'date' => $aperto, 'entities_id' => 0, 'type' => $tipo, 'itilcategories_id' => $categorie[$cat], 'urgency' => $priorita, 'impact' => $priorita, 'priority' => $priorita, '_users_id_requester' => $persone[$chi], '_disablenotif' => true]);
    if ($presa !== null) {
        adesso($dopo($aperto, $presa));
        $t = new Ticket();
        $t->getFromDB($id);
        $tecnico = $t->isGroup(CommonITILActor::ASSIGN, $gruppi['Applicativi']) ? 'd.nardi' : 'l.ferri';
        aggiungi('Ticket_User', ['tickets_id' => $id, 'users_id' => $persone[$tecnico], 'type' => CommonITILActor::ASSIGN, '_disablenotif' => true]);
    }
    if ($chiusura !== null) {
        adesso($dopo($aperto, $chiusura));
        aggiungi('ITILSolution', ['itemtype' => 'Ticket', 'items_id' => $id, 'content' => "<p>$soluzione</p>", '_disablenotif' => true]);
    }
}
echo 'Fatto: ', count($ticket), " ticket, ", count($categorie), " categorie, ", count($sla) * 2, " SLA.\n";
