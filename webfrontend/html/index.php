<?php
/**
 * Fensterbilanz - der Endpunkt fuer den Miniserver
 *
 * Liegt im unangemeldeten Bereich, damit Loxone ihn ohne Zugangsdaten
 * erreicht, und ist deshalb durch ein Wortzeichen geschuetzt. Verglichen
 * wird mit hash_equals, also in gleichbleibender Zeit - ein einfaches ==
 * liesse sich ueber die Antwortzeit Zeichen fuer Zeichen erraten.
 *
 *   ?token=<TOKEN>&aktion=status                 alle Werte als Textzeilen
 *   ?token=<TOKEN>&aktion=json                   dasselbe als JSON, mit Begruendung
 *   ?token=<TOKEN>&aktion=fenster&k=<Kuerzel>    nur ein Fenster
 *   ?token=<TOKEN>&aktion=melden&wert=<Name>&v=<Zahl>   einen Messwert abliefern
 *   ?token=<TOKEN>&selftest=1                    Selbsttest, loest nichts aus
 *
 * Gruppe 36 (0.12.20, Pruefbericht E4, E-E9, E-E10; Regeln/03 :275, Regeln/07 :497): der Selbsttest antwortet in
 * Hausform - SELFTEST;OK=1;TOKEN=OK, falsches Token HTTP 403 SELFTEST;OK=0;ERR=TOKEN, keines eingerichtet HTTP 403
 * SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET, je mit Schlusszeile #EOF. Nur selftest=1 zaehlt. Ein falsches Token
 * sonst: HTTP 403 FENSTERBILANZ;OK=0;ERR=TOKEN (bis 0.12.19 FEHLER;OK=0;GRUND=TOKEN). Der Schalter endpunkt_ein
 * (Neuinstallation aus, Update an) sperrt alle Aktionen mit HTTP 403 FENSTERBILANZ;OK=0;ERR=ENDPUNKT_AUS - der
 * Selbsttest bleibt erreichbar, er liefert keine Werte.
 *
 * WARUM AUCH DIE ABFRAGENDEN AUFRUFE EIN TOKEN VERLANGEN: in der Antwort
 * stehen Raumtemperaturen und Sollwerte. Das ist kein Betriebsgeheimnis,
 * aber es sagt jedem im Heimnetz, ob jemand zu Hause ist und wie er wohnt.
 *
 * WARUM 'melden' SCHREIBEN DARF: der Hausstandard sagt, ein Aufruf, der
 * etwas ausloest, verlangt ein Token - nicht, dass er nichts tun darf.
 *
 * Genau unterschieden wird zwischen VOR und NACH der Tokenpruefung, und der
 * Unterschied steht hier ausgeschrieben, weil ein zu pauschaler Satz an
 * dieser Stelle eine Fehlerquelle waere:
 *
 *   VOR der Pruefung wird ausschliesslich fb_config(FALSE) aufgerufen. Diese
 *   Form legt keinen Ordner an, schreibt nichts zurueck und stellt nichts aus
 *   der Zweitschrift wieder her. Ein abgewiesener Aufruf hinterlaesst deshalb
 *   KEINE Datei, auch keine harmlose - gemessen an einer leeren Attrappe.
 *
 *   NACH einer bestandenen Pruefung darf 'melden' schreiben: den Messwert,
 *   den gerechneten Stand und das Protokoll. Und ueber fb_lauf() auch eine
 *   fehlende Konfiguration vervollstaendigen - dasselbe, was der Cron-Lauf
 *   ohnehin tut. Wer das Wortzeichen kennt, ist kein Fremder.
 *
 * UND ER SCHALTET NICHTS. Es gibt keine Aktion, die einen Rollladen bewegt.
 * Das Plugin liefert ein Urteil, Loxone entscheidet.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen();
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/fb_lib.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$fb_cfg  = fb_config(false);          // NUR lesen - siehe Kopf
/* C1 (Durchgang 30.09.2026): das gespeicherte Wortzeichen gilt nur als
 * brauchbare Zeichenkette (fb_token_gueltig()). Bis 0.12.10 stand hier
 * (string) - ein Wortzeichen als Liste wurde zu der Zeichenkette, die PHP aus
 * Listen macht, und ?token=<diese Zeichenkette> bekam HTTP 200 (gemessen unter
 * 7.4 und 8.5, Code-Pruefer Nr. 1). Ein unbrauchbares gilt wie keines: 403. */
/* 0.12.41 (Entscheidung des Hausherrn 24.11.2026, Punkt 2 und 11): ein formwidriges, nicht leeres Wortzeichen gilt
 * weiter (gemeldet ueber fb_lade_beanstandungen()); Liste und Zahl gelten weiter wie keines (C1). */
$fb_soll = (is_string($fb_cfg['aktionstoken']) && trim($fb_cfg['aktionstoken']) !== '') ? $fb_cfg['aktionstoken'] : '';
/* is_string() VOR dem Cast, an JEDEM Parameter dieser Datei.
 *
 * Ein Feldparameter (?token[]=x) wird von (string) zu "array" - unter PHP 8
 * mit einer Warnung. Die steht dann VOR den Kopfzeilen, und
 * http_response_code(403) laeuft ins Leere: die abgewiesene Anfrage geht als
 * HTTP 200 mit Warntext hinaus. Gemessen unter 8.4 mit display_errors=On. */
$fb_ist  = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';

/* Der leere Fall VOR dem Vergleich: hash_equals('', '') ist true, und der
 * Endpunkt stuende sonst genau auf der Anlage offen, bei der noch nie
 * jemand die Oberflaeche geoeffnet hat. */
/* Gruppe 36 (0.12.20): nur selftest=1 ist der Selbsttest (bis 0.12.19 genuegte isset(), auch ?selftest=0). */
$fb_selftest = (isset($_GET['selftest']) && is_string($_GET['selftest']) && $_GET['selftest'] === '1');
if ($fb_soll === '') {
    http_response_code(403);
    if ($fb_selftest) {
        echo "SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET\n";
        echo "#EOF\n";
        exit;
    }
    echo "FEHLER;OK=0;GRUND=KEIN_TOKEN_GESETZT\n";
    echo "Die Plugin-Oberflaeche wurde noch nie geoeffnet - es gibt noch kein Wortzeichen.\n";
    exit;
}
if (!hash_equals($fb_soll, $fb_ist)) {
    http_response_code(403);
    /* Gruppe 36 (0.12.20, E-E9): Hausform mit Linienwort wie Smartmeter 2.8.13; der Selbsttest bekommt seine eigene. */
    echo $fb_selftest ? "SELFTEST;OK=0;ERR=TOKEN\n" : "FENSTERBILANZ;OK=0;ERR=TOKEN\n";
    echo "#EOF\n";
    /* HIER WIRD ABSICHTLICH NICHT PROTOKOLLIERT, und das ist eine
     * Entscheidung, keine Luecke.
     *
     * Der Wachposten gegen fremde Formulare schreibt eine Zeile, wenn er
     * etwas abweist - er steht im ANGEMELDETEN Bereich, dort darf
     * geschrieben werden. Hier ist es umgekehrt: eine Zeile je abgewiesenem
     * Aufruf hiesse, dass jeder im Heimnetz ohne jeden Ausweis Ordner
     * anlegen und die Protokolldatei fuellen kann - und log/plugins liegt
     * auf einer Ramdisk. Die Eigenschaft "ein abgewiesener Aufruf
     * hinterlaesst keine Datei" ist mehr wert als die Zeile. Wer die
     * Versuche sehen will, findet sie im Zugriffsprotokoll des Webservers. */
    exit;
}

/* Der Selbsttest beantwortet die Tokenfrage, ohne etwas auszuloesen. */
if ($fb_selftest) {
    $fb_s = fb_stand();
    $fb_m = fb_messwerte();
    echo "SELFTEST;OK=1;TOKEN=OK\n";
    echo 'Plugin-Ordner      : ' . fb_paths()['plugin'] . "\n";
    echo 'PHP                : ' . PHP_VERSION . "\n";
    echo 'Standort gesetzt   : ' . ((abs((float) $fb_cfg['breite']) > 0.001
          || abs((float) $fb_cfg['laenge']) > 0.001) ? 'ja' : 'nein') . "\n";
    echo 'Fenster eingerichtet: ' . count(fb_fenster(false)) . "\n";
    echo 'Messwerte abgelegt : ' . count($fb_m) . "\n";
    echo 'Letzter Lauf       : ' . (isset($fb_s['ts']) && $fb_s['ts']
          ? date('Y-m-d H:i:s', (int) $fb_s['ts']) : 'noch nie') . "\n";
    echo 'Werteliste         : ' . (isset($fb_s['felder']) ? count($fb_s['felder']) : 0)
          . " Felder\n";
    echo 'Endpunkt (Aktionen): ' . (empty($fb_cfg['endpunkt_ein']) ? 'aus' : 'an') . "\n";
    echo "#EOF\n";
    exit;
}

/* Gruppe 36 (0.12.20, E-E10): der Schalter endpunkt_ein. Neuinstallation aus (die Werte gehen ueber das MQTT-Gateway
 * V2), eine bestehende Anlage behaelt ihn beim Update (postupgrade.sh: fehlt = an). Nach der Tokenpruefung: ein
 * falsches Token bekommt weiter dieselbe Abweisung wie sonst. */
if (empty($fb_cfg['endpunkt_ein'])) {
    http_response_code(403);
    echo "FENSTERBILANZ;OK=0;ERR=ENDPUNKT_AUS\n";
    echo "#EOF\n";
    exit;
}

$fb_aktion = (isset($_GET['aktion']) && is_string($_GET['aktion']))
    ? strtolower($_GET['aktion']) : 'status';
if (!in_array($fb_aktion, array('status', 'json', 'fenster', 'melden'), true)) {
    http_response_code(400);
    echo "FEHLER;OK=0;GRUND=AKTION_UNBEKANNT\n";
    echo "Erlaubt sind: status, json, fenster, melden\n";
    exit;
}

/* ---------------- Einen Messwert entgegennehmen ---------------- */
if ($fb_aktion === 'melden') {
    /* WAEHREND EINER AKTUALISIERUNG WIRD NICHTS ANGENOMMEN.
     *
     * In der Luecke zwischen purge_installation und postinstall.sh schrieb
     * ein einziger Messwert messwerte.json neu und rechnete eine frische
     * bilanz.json - postinstall.sh hielt das Ziel danach fuer belegt und
     * verwarf die gerettete Tagesbilanz (in WSL gemessen,
     * Pruefung-Beschattung_Fensterbilanz-0.12.10, Faelle Z2, Z3). 503 und
     * nicht 200: der Wert ist NICHT angenommen - wie jede andere Abweisung
     * hier ohne OK=1. Siehe fb_upgrade_laeuft(). */
    $fb_name = (isset($_GET['wert']) && is_string($_GET['wert']))
        ? strtolower($_GET['wert']) : '';
    $fb_v    = (isset($_GET['v']) && is_string($_GET['v'])) ? $_GET['v'] : '';
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 3.2): Aktualisierungspruefung, Annahme und Rechnung stehen in
     * fb_melden_ausfuehren() - derselben Funktion, die die Befehlsbruecke fuer die MQTT-Befehle ruft. Die
     * Antworten dieses Endpunkts sind woertlich dieselben wie bis 0.12.18. */
    list($fb_ok, $fb_grund, $fb_gerechnet) = fb_melden_ausfuehren($fb_name, $fb_v, 'http', $fb_cfg);
    if (!$fb_ok && $fb_grund === 'AKTUALISIERUNG') {
        http_response_code(503);
        echo "FEHLER;OK=0;GRUND=AKTUALISIERUNG\n";
        echo "Das Plugin wird gerade aktualisiert - der Wert wurde nicht angenommen.\n";
        exit;
    }
    if (!$fb_ok) {
        /* Abweisen und MELDEN, nicht stillschweigend zurechtbiegen. Ein
         * Endpunkt, der jede Eingabe mit OK=1 quittiert, laesst den
         * Anwender in dem Glauben, seine virtuellen Ausgaenge saessen
         * richtig - und die Werte kaemen nie an. */
        http_response_code(400);
        echo 'FEHLER;OK=0;GRUND=' . $fb_grund . "\n";
        if ($fb_grund === 'WERT_AUSSERHALB') {
            echo "Der Wert liegt ausserhalb dessen, was fuer diese Groesse moeglich ist.\n";
        }
        if ($fb_grund === 'NAME_UNBEKANNT') {
            /* Sagen, was erlaubt WAERE. Ein blosses "unbekannt" schickt den
             * Anwender in die Suche; die Liste beantwortet die Frage sofort -
             * und sie zeigt zugleich, welche Raumschluessel eingerichtet
             * sind. */
            echo "Erlaubt sind zurzeit: " . implode(', ', fb_messwertnamen($fb_cfg)) . "\n";
        }
        exit;
    }
    /* Gerechnet hat fb_melden_ausfuehren() schon - im Rechentakt (fb_lauf(false, false), legt nichts an). */
    echo 'OK=1;WERT=' . $fb_name . ';GERECHNET=' . ($fb_gerechnet ? 1 : 0) . "\n";
    exit;
}

$fb_stand = fb_stand();

/* C5 (Durchgang 30.09.2026, Regeln/07 "Faellt die Quelle ganz aus"): ohne
 * JEDEN Stand - es wurde noch nie gerechnet - antwortet der Endpunkt mit 503
 * und dem Grund in der Zeile, nicht mit 200 und OK=0. Bis 0.12.10 sah eine
 * nie gelaufene Anlage in Loxone aus wie "kein Beschattungsbedarf" (gemessen,
 * Code-Pruefer Nr. 6). Ein VERALTETER Stand bleibt 200 mit OK=0 (fb_zeile()). */
if (!isset($fb_stand['felder']) || !is_array($fb_stand['felder'])) {
    http_response_code(503);
    if ($fb_aktion === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array('ok' => 0, 'grund' => 'KEIN_STAND',
            'text' => 'Es wurde noch nie gerechnet.')) . "\n";
        exit;
    }
    echo "FEHLER;OK=0;GRUND=KEIN_STAND\n";
    echo "Es wurde noch nie gerechnet - der erste Lauf kommt mit dem naechsten Takt oder dem naechsten Messwert.\n";
    exit;
}

if ($fb_aktion === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    /* Das Alter gehoert in die Antwort, aber nicht in die Datei: es ist im
     * Augenblick der Frage zu rechnen, sonst waere es immer null. */
    $fb_stand['alter_stand'] = fb_alter();
    $fb_stand['messwerte'] = fb_messwerte();
    $j = json_encode($fb_stand, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($j === false) {
        /* json_encode gibt bei ungueltigem UTF-8 false zurueck. Ungeprueft
         * waere die Antwort eine leere Seite mit Status 200 - und eine leere
         * Antwort mit Erfolgsmeldung ist das Schlechteste, was eine
         * Schnittstelle liefern kann: die Gegenstelle haelt sie fuer gueltig. */
        http_response_code(500);
        echo json_encode(array('ok' => 0, 'fehler' => json_last_error_msg()));
        exit;
    }
    echo $j;
    exit;
}

if ($fb_aktion === 'fenster') {
    $fb_k = (isset($_GET['k']) && is_string($_GET['k']))
        ? strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $_GET['k'])) : '';
    foreach ((isset($fb_stand['fenster']) ? $fb_stand['fenster'] : array()) as $fb_e) {
        if (strtoupper($fb_e['kuerzel']) === $fb_k && $fb_k !== '') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($fb_e, JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
    http_response_code(404);
    echo "FEHLER;OK=0;GRUND=FENSTER_UNBEKANNT\n";
    exit;
}

echo fb_zeile($fb_stand);
