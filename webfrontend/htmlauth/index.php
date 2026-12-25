<?php
/**
 * Fensterbilanz - Bedienoberflaeche
 *
 * Reiter: Einstellungen | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Diese Datei ist NUR Oberflaeche. Gerechnet wird in fb_rechnen()
 * (webfrontend/html/fb_lib.php), angestossen aus cron/cron.05min ueber
 * bin/fb_lauf.php und aus dem Endpunkt webfrontend/html/index.php.
 *
 * Praefix 'fb_', weil LBWeb::lbheader() SDK-Globale setzt.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 *
 * DREI DINGE, DIE HIER BEWUSST SO GEBAUT SIND
 * -------------------------------------------
 * 1. JEDER REITER HAT SEINEN EIGENEN SPEICHER-HANDLER, und im Reiter
 *    Einstellungen sogar zwei - einen fuer Standort und Modell, einen fuer
 *    die Fenstertabelle. Ein gemeinsamer Handler loescht stillschweigend
 *    jeden Schluessel, den das gerade abgeschickte Formular nicht
 *    mitschickt; bei Haken tut das schon isset() von allein.
 * 2. EIN WACHPOSTEN GEGEN FREMDE FORMULARE, vor allen Handlern. htmlauth/
 *    schuetzt gegen den unangemeldeten Aufruf - nicht dagegen, dass der
 *    Browser eines angemeldeten Bedieners ein Formular abschickt, das auf
 *    einer fremden Seite steht.
 * 3. REITERLEISTE, POSITIVLISTE UND KNOPFKLASSEN STEHEN AUSGESCHRIEBEN.
 *    Erzeugt man sie in einer Schleife, findet hausstandard_pruefen.py
 *    nichts und setzt die Spalte auf "-" - und ein Strich sammelt sich beim
 *    Ueberfliegen wie ein Haken ein. Dagegen steht keine Hoffnung, sondern
 *    die Kongruenzprobe im Reiter Test.
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('f_aktiv' => 1, 'f_azimut' => 1, 'f_blend_h' => 1, 'f_blend_w' => 1, 'f_dach_h' => 1, 'f_dach_t' => 1,
    'f_daemmen' => 1, 'f_fh' => 1, 'f_flaeche' => 1, 'f_gwert' => 1, 'f_horizont' => 1, 'f_kuerzel' => 1, 'f_loeschen' => 1,
    'f_name' => 1, 'f_neigung' => 1, 'f_raum' => 1, 'f_raumwerte' => 1, 'f_traegheit' => 1, 'p_wahl' => 1, 'r_qm' => 1,
    'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1, 'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1,
    'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/* Die Bibliothek liegt im UNANGEMELDETEN Bereich, weil der Endpunkt sie
 * ebenso braucht. Der Weg dorthin sieht im Archiv anders aus als
 * installiert - deshalb eine Kandidatenliste und keine Rechnung mit einer
 * festen Zahl von "..". Genau daran ist in diesem Haus ein Plugin mit einem
 * leeren HTTP 500 gescheitert, den ausser dem Miniserver niemand sah.
 *
 * Welche Lage gilt, entscheidet seit 0.12.10 der eigene Ablageort, nicht die
 * Reihenfolge der Versuche: liegt diese Datei unter .../plugins/<ordner>, ist
 * sie installiert, sonst liegt sie in einem ausgepackten Archiv. Bis 0.12.9
 * wurden drei Kandidaten der Reihe nach probiert, der zweite VOR der eigenen
 * Bibliothek - aus einem Archiv unter / war das
 * /html/plugins/htmlauth/fb_lib.php ab der Laufwerkswurzel, und was dort lag,
 * lief als Bibliothek (in WSL gemessen, Pruefung-Beschattung_Fensterbilanz-
 * 0.12.10, Fall T2). Bauart ZendureSolarFlow 0.9.26. */
$fb_gefunden = false;
if (basename(dirname(__DIR__)) === 'plugins') {
    $fb_kandidaten = array(dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/fb_lib.php');
} else {
    $fb_kandidaten = array(dirname(__DIR__) . '/html/fb_lib.php');
}
foreach ($fb_kandidaten as $fb_kandidat) {
    if (is_file($fb_kandidat)) { require_once $fb_kandidat; $fb_gefunden = true; break; }
}
if (!$fb_gefunden) {
    echo '<p><b>Fehler:</b> fb_lib.php wurde nicht gefunden. Bitte das Plugin neu installieren.</p>';
    exit;
}
require_once __DIR__ . '/fb_test.php';

$fb_p = fb_paths();
if ($fb_p['home'] !== '' && is_file($fb_p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $fb_p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $fb_p['home'] . '/libs/phplib/loxberry_web.php';
    $fb_p = fb_paths(true);      // nach dem Einbinden neu holen, siehe Geruest
}

/* Die Reiter, ausgeschrieben. Positivliste, Leiste und die id der Bereiche
 * tragen dieselben Namen - dass sie auseinanderlaufen KOENNEN, ist der
 * Preis dafuer, dass das Pruefwerkzeug sie ueberhaupt sieht. */
$fb_reiter = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');
$fb_tab = 'tab-settings';
if (isset($_POST['activetab']) && is_string($_POST['activetab'])
    && in_array($_POST['activetab'], $fb_reiter, true)) {
    $fb_tab = $_POST['activetab'];
} elseif (isset($_GET['form']) && is_string($_GET['form'])
          && in_array('tab-' . $_GET['form'], $fb_reiter, true)) {
    $fb_tab = 'tab-' . $_GET['form'];
}

$fb_meldungen = array();
$fb_fehler = array();
$fb_testausgabe = '';
/* X-2 (Verbesserungsbau 01.10.2026): welches Formular, welche Felder
 * beanstandet wurden - daraus reisen die Eingaben mit der Einmalmeldung. */
$fb_eingaben_form = '';
$fb_beanstandet = array();
$fb_post = (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') === 'POST';
/* O1: war es ein POST? Bleibt wahr, auch wenn der Wachposten ihn abweist -
 * auch die Abweisung endet mit einer Umleitung. */
$fb_post_roh = $fb_post;

/* ---------------- Wachposten gegen fremde Formulare ----------------
 * EINE Pruefung, VOR allen Handlern. Einen einzelnen Handler kann man beim
 * Erweitern vergessen, einen Wachposten am Eingang nicht.
 *
 * fb_token() steht davor, damit auf einer frischen Anlage ueberhaupt ein
 * Merkmal entstehen kann. Das ist der angemeldete Bereich - hier darf
 * geschrieben werden; der Endpunkt tut es ausdruecklich nicht. */
fb_token();
$fb_merkmal = fb_formtoken();
/* C1 (Durchgang 30.09.2026): ein neu erzeugtes Wortzeichen wird auf der Seite
 * gesagt, nicht nur protokolliert (Code-Pruefer Nr. 2). */
$fb_hinweise = array();
if (fb_token_gewuerfelt() === 'ersetzt') {
    $fb_hinweise[] = fb_t('LOX.TOKEN_ERSETZT');
} elseif (fb_token_gewuerfelt() === 'neu') {
    $fb_hinweise[] = fb_t('LOX.TOKEN_ERZEUGT');
}
if ($fb_post) {
    /* is_string() VOR dem Cast: ein Feldparameter (fmt[]=x) wuerde von
     * (string) zu "array" - unter PHP 8 mit einer Warnung, die die Seite
     * vor dem Kopf beginnen laesst. */
    $fb_mit = (isset($_POST['fmt']) && is_string($_POST['fmt'])) ? $_POST['fmt'] : '';
    if ($fb_merkmal === '' || !hash_equals($fb_merkmal, $fb_mit)) {
        $fb_post = false;
        $fb_fehler[] = fb_t('FEHLER.FREMDES_FORMULAR');
        fb_log('Ein Formular ohne gueltiges Merkmal wurde abgewiesen.');
    }
}

$fb_sb = require __DIR__ . '/schaubild_linie.php';
$fb_sb_felder = '<input data-role="none" type="hidden" name="fmt" value="' . fb_e($fb_merkmal) . '"><input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';

/* Die Konfiguration einmal vervollstaendigen. Steht hier und nicht im
 * Endpunkt, weil sie schreibt. */
$fb_ergaenzt = fb_cfg_vervollstaendigen();

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
/* ---------------- Vorlagen herunterladen ---------------- */
/* Das Auslese-Skript zum Herunterladen.
 *
 * Es liegt im Vorlagenordner und nicht unter html/: dort waere es ohne
 * Anmeldung abrufbar. Es enthaelt zwar kein Geheimnis, aber der Grundsatz
 * gilt trotzdem - was zum Plugin gehoert, geht durch den angemeldeten
 * Bereich. */
if ($fb_post && isset($_POST['auszug_skript'])) {
    $fb_skript = fb_langdir_wurzel() . '/fensterbilanz_auszug.ps1';
    $fb_inhalt_s = is_file($fb_skript) ? fb_holen_datei($fb_skript) : false;
    if ($fb_inhalt_s === false) {
        $fb_fehler[] = fb_t('PROJEKT.SKRIPT_FEHLT');
        $fb_tab = 'tab-settings';
    } else {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        header('Content-Disposition: attachment; filename="fensterbilanz_auszug.ps1"');
        echo $fb_inhalt_s;
        exit;
    }
}

/* Der eingefuegte Auszug.
 *
 * Ein paar Kilobyte Text in einem Formularfeld - daran scheitert keine
 * Absendegrenze, kein Dateimanager und keine Freigabe. Ausgewertet wird er
 * mit denselben Namensregeln wie die Datei selbst. */
if ($fb_post && isset($_POST['auszug_lesen'])) {
    $fb_tab = 'tab-settings';
    $fb_text_a = isset($_POST['auszug']) && is_string($_POST['auszug']) ? $_POST['auszug'] : '';
    list($fb_l_a, $fb_f_a, $fb_r_a, $fb_m_a) = fb_auszug_lesen($fb_text_a);
    if (!$fb_l_a) {
        $fb_grund_a = isset($fb_f_a[0]) ? (string) $fb_f_a[0] : 'AUSZUG_UNBEKANNT';
        $fb_fehler[] = fb_t('PROJEKT.' . (in_array($fb_grund_a, array('AUSZUG_LEER',
            'AUSZUG_UNBEKANNT', 'AUSZUG_ZU_NEU', 'AUSZUG_OHNE_FENSTER'), true)
            ? $fb_grund_a : 'AUSZUG_UNBEKANNT'));
    } else {
        fb_json_schreiben($fb_p['datadir'] . '/vorschlag.json',
            array('zeit' => time(), 'liste' => $fb_l_a,
                  'unlesbar' => $fb_f_a, 'raeume' => $fb_r_a), 0644);
        $fb_meldungen[] = sprintf(fb_t('PROJEKT.AUSZUG_GELESEN'),
            count($fb_l_a), count($fb_r_a), round(strlen($fb_text_a) / 1024.0, 1));
        if ($fb_m_a) {
            $fb_namen_a = array();
            foreach ($fb_m_a as $fb_tt) { $fb_namen_a[] = $fb_tt[0] . ' / ' . $fb_tt[1]; }
            $fb_fehler[] = sprintf(fb_t('PROJEKT.RAEUME_DOPPELT'), fb_liste_kurz($fb_namen_a));
        }
        if ($fb_f_a) {
            $fb_fehler[] = sprintf(fb_t('PROJEKT.UNLESBAR'), fb_liste_kurz($fb_f_a));
        }
    }
}

if ($fb_post && isset($_POST['vorlage'])) {
    $fb_welche = is_string($_POST['vorlage']) ? $_POST['vorlage'] : '';
    /* Gruppe 3 / MQTT (0.12.19): vq_mqtt = die Befehle ueber die Befehlsbruecke (fb_vorlage_befehle()). */
    if ($fb_welche === 'vq_mqtt') {
        list($fb_name, $fb_inhalt) = fb_vorlage_befehle();
    } else {
        list($fb_name, $fb_inhalt) = ($fb_welche === 'vq') ? fb_vorlage_out() : fb_vorlage();
    }
    if ($fb_inhalt === '') {
        $fb_fehler[] = fb_t($fb_welche === 'vq_mqtt' ? 'BEFEHL.FEHLER_VORLAGE' : 'LOX.FEHLER_VORLAGE');
        $fb_tab = 'tab-loxone';
    } else {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/x-download');
        // Anfuehrungszeichen um den Dateinamen: ohne sie bricht jeder Name
        // mit einem Leerzeichen darin.
        header('Content-Disposition: attachment; filename="' . $fb_name . '"');
        echo $fb_inhalt;
        exit;
    }
}

/* Zwei Helfer, die beide Speicher-Handler brauchen. */
$fb_sauber = function ($s) {
    /* Nur Steuerzeichen und Anfuehrungszeichen entfernen - ein hartes
     * preg_replace auf eine Positivliste zerstoert eingefuegte Werte. */
    return trim(preg_replace('/[\x00-\x1F\x7F"\']/', '', is_string($s) ? $s : ''));
};
/* Der ROHE Wert, nur getrimmt.
 *
 * Er wird gebraucht, um das Zurechtbiegen zu MELDEN. Bis zum ersten
 * Prueflauf wurde gegen den bereits gesaeuberten Wert verglichen - und
 * damit fiel jedes entfernte Anfuehrungszeichen unter den Tisch: aus
 * "EG'Wohn" wurde stillschweigend "EGWohn", waehrend "EG Wohn" ordentlich
 * beanstandet wurde. Dieselbe Eingabeart, zweierlei Verhalten. */
$fb_roh = function ($name, $i) {
    $a = isset($_POST[$name]) ? (array) $_POST[$name] : array();
    return (isset($a[$i]) && is_string($a[$i])) ? trim($a[$i]) : '';
};
$fb_zahl = function ($roh, $von, $bis, $bez, $nachkomma = 0) use (&$fb_fehler) {
    /* Eine Zahl PRUEFEN statt sie stillschweigend zurechtzubiegen. Ein
     * leeres Feld gibt null zurueck - dann bleibt der bisherige Wert
     * stehen, und es gibt keine Beanstandung.
     *
     * O5 (Durchgang 30.09.2026): auch nicht RUNDEN. Bis 0.12.10 wurde aus
     * 20.6 still 21 und aus 1.234 still 1.23 (gemessen, Oberflaeche-Pruefer
     * Nr. 5). Dieselbe Pruefung wie beim Zurueckspielen (fb_zahl_pruefen). */
    $roh = is_string($roh) ? trim($roh) : '';
    if ($roh === '') { return null; }
    list($w, $grund) = fb_zahl_pruefen($roh, $von, $bis, $nachkomma);
    if ($grund === 'zahl') {
        $fb_fehler[] = sprintf(fb_t('FEHLER.KEINE_ZAHL'), $bez, $roh);
    } elseif ($grund === 'ganz') {
        $fb_fehler[] = sprintf(fb_t('FEHLER.KEINE_GANZZAHL'), $bez, $roh);
    } elseif ($grund === 'stellen') {
        $fb_fehler[] = sprintf(fb_t('FEHLER.NACHKOMMA'), $bez, $roh, (int) $nachkomma);
    } elseif ($grund === 'bereich') {
        $fb_fehler[] = sprintf(fb_t('FEHLER.AUSSERHALB'), $bez, $roh, $von, $bis);
    }
    return $w;
};

/* ---------------- Speichern: Standort und Modell ---------------- */
if ($fb_post && isset($_POST['speichern_modell'])) {
    // 0.12.26: beide Zahlen aus der Karte zusammen ins Feld Breitengrad kopiert ("50.123, 8.456") - hier aufteilen,
    // wenn Laengengrad leer ist oder schon die zweite Zahl traegt. Eine Kommazahl allein ("51,3") bleibt eine Zahl.
    if (isset($_POST['breite']) && is_string($_POST['breite'])
        && !preg_match('/^\s*-?\d+,\d+\s*\z/', $_POST['breite'])
        && preg_match('/^\s*(-?\d{1,3}(?:\.\d+)?)\s*[,;\/ ]\s*(-?\d{1,3}(?:\.\d+)?)\s*\z/', $_POST['breite'], $fb_pm)
        && (!isset($_POST['laenge']) || !is_string($_POST['laenge']) || trim($_POST['laenge']) === ''
            || str_replace(',', '.', trim($_POST['laenge'])) === $fb_pm[2])) {
        $_POST['breite'] = $fb_pm[1]; $_POST['laenge'] = $fb_pm[2];
    }
    /* SPERRE UM LESEN, AENDERN UND SCHREIBEN.
     *
     * Ohne sie geht bei zwei gleichzeitigen Speichervorgaengen eine der
     * beiden Aenderungen verloren, und beide Seiten melden Erfolg - gemessen
     * an zwei parallelen Formularen, sechs Verluste in acht Durchgaengen.
     * Die Sperre wird VOR fb_config() geholt und erst NACH dem Schreiben
     * zurueckgegeben. */
    $fb_sperre = fb_config_sperre();
    $fb_cfg = fb_config();
    $fb_vorher = $fb_cfg;          // fuer den Vergleich, siehe unten
    /* Die Tabelle steht seit 0.12.11 in fb_zahlfelder() - dieselbe, mit der
     * das Zurueckspielen einer Sicherung prueft (C1). */
    foreach (fb_zahlfelder() as $fb_k => $fb_d) {
        $fb_n0 = count($fb_fehler);
        $w = $fb_zahl(isset($_POST[$fb_k]) ? $_POST[$fb_k] : '',
                      $fb_d[0], $fb_d[1], fb_t($fb_d[3]), $fb_d[2]);
        if ($w !== null) { $fb_cfg[$fb_k] = $w; }
        if (count($fb_fehler) > $fb_n0) { $fb_beanstandet[] = $fb_k; }   // X-2
    }
    /* Die Haken. isset() genuegt hier, weil sie in DIESEM Formular stehen -
     * jeder Reiter hat seinen eigenen Handler, und ein Haken aus einem
     * fremden Formular kann diesen hier nicht zuruecksetzen. */
    foreach (array('daemmen_ein', 'stellung_ein', 'bericht_ein',
                   'pv_gegenprobe', 'lernen_ein', 'pv_haus_ein') as $fb_h) {   // pv_haus_ein: 0.12.37 (E1)
        $fb_cfg[$fb_h] = !empty($_POST[$fb_h]) ? 1 : 0;
    }
    $fb_modell = (isset($_POST['himmelsmodell']) && is_string($_POST['himmelsmodell']))
        ? $_POST['himmelsmodell'] : '';
    if (in_array($fb_modell, array('isotrop', 'hdkr'), true)) {
        $fb_cfg['himmelsmodell'] = $fb_modell;
    } elseif ($fb_modell !== '') {
        $fb_fehler[] = sprintf(fb_t('FEHLER.MODELL'), $fb_modell);
        $fb_beanstandet[] = 'himmelsmodell';
    }

    /* Beanstanden, nicht zurechtbiegen: eine Ausschaltschwelle ueber der
     * Einschaltschwelle waere keine Hysterese, sondern ein Flattern. */
    if ((int) $fb_cfg['schwelle_aus'] >= (int) $fb_cfg['schwelle_ein']) {
        $fb_fehler[] = sprintf(fb_t('FEHLER.SCHWELLEN'),
                               (int) $fb_cfg['schwelle_aus'], (int) $fb_cfg['schwelle_ein']);
        $fb_beanstandet[] = 'schwelle_ein';
        $fb_beanstandet[] = 'schwelle_aus';
    }
    if ((int) $fb_cfg['gewicht_raum'] + (int) $fb_cfg['gewicht_tag'] === 0) {
        $fb_fehler[] = fb_t('FEHLER.GEWICHTE_NULL');
        $fb_beanstandet[] = 'gewicht_raum';
        $fb_beanstandet[] = 'gewicht_tag';
    }
    /* ENTSCHEIDUNG 16 (Verbesserungsbau 01.10.2026): BEI EINER BEANSTANDUNG
     * WIRD NICHTS GESPEICHERT - auch nicht die uebrigen Felder. Die
     * eingetippten Werte kommen per X-2 zurueck ins Formular, das
     * beanstandete Feld ist markiert. Der Grund fuer das Teilspeichern
     * unten ("alles neu tippen") entfaellt damit. Bis 0.12.12 stand hier:
     *
     * BEANSTANDEN, ABER SPEICHERN, WAS IN ORDNUNG IST.
     *
     * Hier stand ein "if (!$fb_fehler)" um das Speichern. Wirkung, gemessen:
     * ein einziger Wert ausserhalb seiner Grenzen - etwa der Glas-Beiwert
     * auf 99 statt hoechstens 50 - verwarf ALLE vierzehn Felder dieses
     * Formulars, auch die dreizehn richtigen. Der Meldungstext daneben
     * versprach dabei, dass "der bisherige Wert" stehen bleibe: gemeint war
     * einer, stehen blieben alle.
     *
     * Der Fensterhandler weiter unten macht es seit jeher richtig und
     * schreibt das Prinzip sogar als Kommentar hin. Zwei Handler derselben
     * Seite mit zwei Haltungen sind einer zu viel.
     *
     * Moeglich ist das, weil $fb_zahl() bei einer Beanstandung null
     * zurueckgibt und der bisherige Wert dann unangetastet bleibt - das
     * Feld wird also uebergangen, nicht zurechtgebogen. */
    if ($fb_fehler) {
        $fb_eingaben_form = 'modell';
        $fb_fehler[] = fb_t('ALLG.NICHTS_GESPEICHERT');
    } else {
        $fb_neu_cfg = fb_config_richten($fb_cfg);
        if (fb_config_speichern($fb_neu_cfg)) {
            fb_config_freigeben($fb_sperre); $fb_sperre = null;
            $fb_meldungen[] = fb_t('ALLG.GESPEICHERT');
            fb_log('Standort und Modellwerte gespeichert.');
            /* Neu rechnen, aber NUR wenn sich wirklich etwas geaendert hat.
             *
             * Der Anwender soll die Wirkung seiner Aenderung sehen, ohne
             * fuenf Minuten zu warten - das ist der Grund fuer den Aufruf.
             * Ein unveraendert abgeschicktes Formular ist aber keine
             * Aenderung, und ein Lauf ohne Anlass schreibt stand.json neu
             * und schickt eine MQTT-Salve. Gefunden hat das der
             * Wirkungstest: er meldete, dass ein unveraendertes Speichern
             * den Sonnenazimut in stand.json verschiebt. */
            if ($fb_neu_cfg !== $fb_vorher) { fb_lauf(true); }
        } else {
            $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
        }
    }
    fb_config_freigeben($fb_sperre);
    $fb_tab = 'tab-settings';
}

/* ---------------- Speichern: die Fenster ----------------
 * Fasst NUR die Fenstertabelle an. Standort, Modellwerte und MQTT haben
 * ihre eigenen Formulare und ihre eigenen Handler. */
if ($fb_post && isset($_POST['speichern_fenster'])) {
    $fb_sperre = fb_config_sperre();      // Begruendung beim Modell-Handler
    $fb_cfg = fb_config();
    $fb_vorher = $fb_cfg;          // fuer den Vergleich, siehe unten
    $fb_feld = function ($name, $i) use ($fb_sauber) {
        $a = isset($_POST[$name]) ? (array) $_POST[$name] : array();
        return isset($a[$i]) ? $fb_sauber($a[$i]) : '';
    };
    $fb_neu = array();
    $fb_geleert = array();
    $fb_kuerzel_gesehen = array();
    /* Nur EIN Fall blockiert das Speichern, und er wird hier als Merker
     * gefuehrt - nicht durch Nachsehen im Meldungstext. Ein Blockieren, das
     * an einer Zeichenkette haengt, faellt beim naechsten Uebersetzen
     * lautlos aus. */
    $fb_blockiert = false;
    for ($fb_i = 0; $fb_i < FB_FENSTER; $fb_i++) {
        $f = fb_fenster_vorgabe();
        $roh_kuerzel  = $fb_roh('f_kuerzel', $fb_i);
        $f['kuerzel'] = fb_kuerzel_richten($roh_kuerzel);
        $f['name']    = $fb_feld('f_name', $fb_i);
        $roh_raum     = $fb_roh('f_raum', $fb_i);
        $f['raum']    = fb_raumschluessel_richten($roh_raum);
        $f['horizont'] = $fb_feld('f_horizont', $fb_i);
        $f['aktiv']     = !empty($_POST['f_aktiv'][$fb_i]) ? 1 : 0;
        $f['raumwerte'] = !empty($_POST['f_raumwerte'][$fb_i]) ? 1 : 0;
        $f['daemmen']   = !empty($_POST['f_daemmen'][$fb_i]) ? 1 : 0;

        $bez = fb_t('EINST.FENSTER') . ' ' . ($fb_i + 1);
        /* Grenzen aus fb_fenster_zahlfelder() - dieselben wie beim
         * Zurueckspielen (C1); hier nur die Namen der Formularfelder. */
        $fb_postname = array('azimut' => 'f_azimut', 'neigung' => 'f_neigung',
            'flaeche' => 'f_flaeche', 'gwert' => 'f_gwert', 'traegheit' => 'f_traegheit',
            'dach_tiefe' => 'f_dach_t', 'dach_hoehe' => 'f_dach_h', 'fenster_hoehe' => 'f_fh',
            'blend_hoehe' => 'f_blend_h', 'blend_winkel' => 'f_blend_w');
        foreach (fb_fenster_zahlfelder() as $fb_f => $fb_d) {
            $fb_vor_n = count($fb_fehler);
            $w = $fb_zahl($fb_feld($fb_postname[$fb_f], $fb_i), $fb_d[0], $fb_d[1],
                          $bez . ' / ' . fb_t($fb_d[3]), $fb_d[2]);
            if (count($fb_fehler) > $fb_vor_n) { $fb_beanstandet[] = $fb_postname[$fb_f] . '.' . $fb_i; }   // X-2
            if ($w !== null) {
                $f[$fb_f] = $w;
            } elseif (count($fb_fehler) > $fb_vor_n && isset($fb_cfg['fenster'][$fb_i][$fb_f])) {
                /* O5: ABGEWIESEN heisst "der bisherige Wert bleibt stehen", wie
                 * die Meldung sagt. Bis 0.12.10 trat in der Fenstertabelle
                 * stattdessen die Vorgabe ein - bei einer gerundeten Eingabe
                 * fiel das nicht auf, bei einer abgewiesenen waere es eine
                 * stille Aenderung. */
                $f[$fb_f] = $fb_cfg['fenster'][$fb_i][$fb_f];
            }
        }

        $leer = ($f['kuerzel'] === '' && $f['name'] === '' && $roh_raum === '');
        if (!$leer) {
            /* O5: entfernte Anfuehrungs- oder Steuerzeichen im NAMEN werden
             * gemeldet wie beim Kuerzel. Bis 0.12.10 wurde aus Wohnzimmer
             * "Sued" still Wohnzimmer Sued (gemessen, Oberflaeche-Pruefer
             * Nr. 5). Gespeichert wird der gesaeuberte Name. */
            $fb_name_roh = $fb_roh('f_name', $fb_i);
            if ($fb_name_roh !== $f['name']) {
                $fb_fehler[] = sprintf(fb_t('FEHLER.NAME_GEAENDERT'), $fb_i + 1,
                                       $fb_name_roh, $f['name']);
                $fb_beanstandet[] = 'f_name.' . $fb_i;
            }
            if ($f['kuerzel'] === '') {
                $fb_fehler[] = sprintf(fb_t('FEHLER.KUERZEL_FEHLT'), $fb_i + 1);
                $fb_beanstandet[] = 'f_kuerzel.' . $fb_i;
            } elseif ($f['kuerzel'] !== $roh_kuerzel) {
                $fb_beanstandet[] = 'f_kuerzel.' . $fb_i;
                /* MELDEN, nicht stillschweigend uebernehmen: aus dem
                 * Kuerzel wird der Name eines virtuellen Eingangs und ein
                 * MQTT-Zweig. Wer nicht erfaehrt, dass Zeichen weggefallen
                 * sind, sucht den Wert spaeter unter dem falschen Namen. */
                $fb_fehler[] = sprintf(fb_t('FEHLER.KUERZEL_GEAENDERT'),
                                       $fb_i + 1, $roh_kuerzel, $f['kuerzel']);
            }
            if ($f['kuerzel'] !== '') {
                if (isset($fb_kuerzel_gesehen[strtoupper($f['kuerzel'])])) {
                    /* Zwei gleiche Kuerzel ergaeben zwei virtuelle Eingaenge
                     * mit demselben Titel und zwei MQTT-Themen, die einander
                     * ueberschreiben - lautlos. */
                    $fb_fehler[] = sprintf(fb_t('FEHLER.KUERZEL_DOPPELT'),
                                           $fb_i + 1, $f['kuerzel'],
                                           $fb_kuerzel_gesehen[strtoupper($f['kuerzel'])]);
                    $fb_blockiert = true;
                    $fb_beanstandet[] = 'f_kuerzel.' . $fb_i;
                } else {
                    $fb_kuerzel_gesehen[strtoupper($f['kuerzel'])] = $fb_i + 1;
                }
            }
            if (!empty($_POST['f_raumwerte'][$fb_i]) && $f['raum'] === '') {
                $fb_fehler[] = sprintf(fb_t('FEHLER.RAUM_FEHLT'), $fb_i + 1);
                $fb_beanstandet[] = 'f_raum.' . $fb_i;
            }
            /* Auch der Raumschluessel wird zurechtgerueckt - und das wurde
             * bis zum ersten Prueflauf gar nicht gemeldet. Aus ihm entsteht
             * der Messwertname 'ist.<raum>' und der Titel des virtuellen
             * Ausgangs; wer nicht erfaehrt, dass "Bad Zwei" zu "badzwei"
             * geworden ist, traegt in Loxone den falschen Namen ein. */
            if ($f['raum'] !== '' && $f['raum'] !== $roh_raum) {
                $fb_fehler[] = sprintf(fb_t('FEHLER.RAUM_GEAENDERT'),
                                       $fb_i + 1, $roh_raum, $f['raum']);
                $fb_beanstandet[] = 'f_raum.' . $fb_i;
            }
            list($fb_punkte, $fb_unlesbar) = fb_horizont_lesen($f['horizont']);
            if ($fb_unlesbar) {
                $fb_fehler[] = sprintf(fb_t('FEHLER.HORIZONT'), $fb_i + 1,
                                       implode(' | ', $fb_unlesbar));
                $fb_beanstandet[] = 'f_horizont.' . $fb_i;
            }
        }
        /* ZEILE LEEREN.
         *
         * Aus der Projektdatei kommt nicht nur, was ein Fenster ist: in
         * dieser Anlage stand eine "Beamerleinwand" unter den
         * AutoJalousie-Bausteinen. Sie gehoert wieder heraus, und ohne
         * diesen Haken ginge das nur, indem man jedes Feld der Zeile von
         * Hand leert - und dabei eines uebersieht.
         *
         * Geleert wird auf die VORGABE, nicht auf leere Zeichenketten:
         * eine Zeile mit Azimut 0 und Flaeche 0 waere etwas anderes als
         * eine unbenutzte. Und gemeldet wird es, mit Namen - ein Haken,
         * der lautlos eine Zeile wegnimmt, ist ein Loeschwerkzeug ohne
         * Quittung. */
        if (!empty($_POST['f_loeschen'][$fb_i])) {
            if ($f['kuerzel'] !== '') { $fb_geleert[] = $f['kuerzel']; }
            $f = fb_fenster_vorgabe();
        }
        $fb_neu[$fb_i] = $f;
    }
    /* ENTSCHEIDUNG 16 (Verbesserungsbau 01.10.2026): bei JEDER Beanstandung
     * wird nichts gespeichert. Bis 0.12.12 wurde gespeichert, was in Ordnung
     * war ("sonst tippt der Benutzer wegen einer Zeile alles noch einmal"),
     * blockiert nur bei einem doppelten Kuerzel. Das Neutippen erspart jetzt
     * X-2: die eingetippte Tabelle kommt zurueck, das beanstandete Feld ist
     * markiert. */
    if ($fb_fehler || $fb_blockiert) {
        $fb_eingaben_form = 'fenster';
        $fb_fehler[] = fb_t('ALLG.NICHTS_GESPEICHERT');
    } else {
        $fb_cfg['fenster'] = $fb_neu;
        $fb_neu_cfg = fb_config_richten($fb_cfg);
        if (fb_config_speichern($fb_neu_cfg)) {
            fb_config_freigeben($fb_sperre); $fb_sperre = null;
            $fb_meldungen[] = fb_t('ALLG.GESPEICHERT');
            if ($fb_geleert) {
                $fb_meldungen[] = sprintf(fb_t('EINST.GELEERT'),
                    count($fb_geleert), fb_liste_kurz($fb_geleert));
                fb_log('Fensterzeilen geleert: ' . implode(', ', $fb_geleert));
            }
            fb_log('Fensterliste gespeichert (' . count(fb_fenster()) . ' belegte Zeilen).');
            /* Nur bei einer echten Aenderung neu rechnen - Begruendung beim
             * Modell-Handler weiter oben. */
            if ($fb_neu_cfg !== $fb_vorher) { fb_lauf(true); }
        } else {
            $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
        }
    }
    fb_config_freigeben($fb_sperre);
    $fb_tab = 'tab-settings';
}

/* ---------------- Luecken in der Fensterliste schliessen ----------------
 *
 * Die Zeilennummer ist mehr als eine Ordnungszahl: die Tagesbilanz merkt
 * sich die Wattstunden JE NUMMER. Wuerde man nur die Zeilen verschieben,
 * lieferte der Tagesbericht am Abend die Wattstunden des falschen Fensters.
 * Deshalb wandert die Bilanz mit.
 *
 * Die Namen in Loxone bleiben unberuehrt - die virtuellen Eingaenge heissen
 * nach dem Kuerzel und nicht nach der Zeile.
 */
if ($fb_post && isset($_POST['luecken_schliessen'])) {
    $fb_tab = 'tab-settings';
    $fb_sperre = fb_config_sperre();
    $fb_cfg_l = fb_config();
    $fb_alt_l = array();
    $fb_neu_l = array();
    foreach ($fb_cfg_l['fenster'] as $fb_li => $fb_lf) {
        if ($fb_lf['kuerzel'] !== '') {
            $fb_alt_l[] = $fb_li;          // wo es stand
            $fb_neu_l[] = $fb_lf;          // was dort stand
        }
    }
    $fb_luecken = 0;
    foreach ($fb_alt_l as $fb_neu_nr => $fb_alt_nr) {
        if ($fb_alt_nr !== $fb_neu_nr) { $fb_luecken++; }
    }
    if ($fb_luecken === 0) {
        $fb_meldungen[] = fb_t('EINST.LUECKEN_KEINE');
    } else {
        for ($fb_li = 0; $fb_li < FB_FENSTER; $fb_li++) {
            $fb_cfg_l['fenster'][$fb_li] = isset($fb_neu_l[$fb_li])
                ? $fb_neu_l[$fb_li] : fb_fenster_vorgabe();
        }
        $fb_neu_cfg_l = fb_config_richten($fb_cfg_l);
        if (fb_config_speichern($fb_neu_cfg_l)) {
            fb_config_freigeben($fb_sperre); $fb_sperre = null;
            /* DIE TAGESBILANZ MIT UMSCHREIBEN.
             *
             * Sie ist nach Zeilennummer abgelegt. Ohne diesen Schritt
             * traegt nach dem Zusammenruecken jedes Fenster die
             * Wattstunden seines Nachbarn - und niemand merkt es, weil
             * beide Zahlen plausibel aussehen. */
            $fb_bil_l = fb_json_lesen($fb_p['bilanz']);
            if (isset($fb_bil_l['fenster']) && is_array($fb_bil_l['fenster'])) {
                /* 0.12.37 (fremder Pruefer B1): ALLE Spalten je Fensternummer wandern mit - fenster (Wh), zu_s
                 * (Sekunden Beschattung, gelesen vom Reiter Test und vom Tagesbericht) und spitze. Bis 0.12.36 blieb
                 * zu_s auf den alten Nummern, und spitze blieb ganz stehen, wenn kein verbliebenes Fenster eine trug.
                 * Was keinem verbliebenen Fenster gehoert, faellt weg; eine Spalte ohne Eintrag wird leer, nicht alt. */
                foreach (array('fenster', 'zu_s', 'spitze') as $fb_sp) {
                    $fb_alt_sp = (isset($fb_bil_l[$fb_sp]) && is_array($fb_bil_l[$fb_sp])) ? $fb_bil_l[$fb_sp] : array();
                    $fb_neu_sp = array();
                    foreach ($fb_alt_l as $fb_neu_nr => $fb_alt_nr) {
                        /* Die Bilanz zaehlt ab 1, die Konfiguration ab 0. */
                        $fb_a = (string) ($fb_alt_nr + 1);
                        if (isset($fb_alt_sp[$fb_a])) { $fb_neu_sp[(string) ($fb_neu_nr + 1)] = $fb_alt_sp[$fb_a]; }
                    }
                    $fb_bil_l[$fb_sp] = $fb_neu_sp;
                }
                fb_json_schreiben($fb_p['bilanz'], $fb_bil_l, 0644);
            }
            /* Gleiche Bauart (0.12.37, B1): der Flankenmerker der Sprachansagen haelt den letzten Stand je
             * Fensternummer. Ohne Umschreiben saehe der naechste Lauf eine Flanke 0 -> 1, wo nur eine Zeile
             * gewandert ist, und kuendigte eine Beschattung an, die es nicht neu gibt. */
            $fb_fl_d = $fb_p['datadir'] . '/ansage_flanken.json';
            $fb_fl = is_file($fb_fl_d) ? json_decode((string) @file_get_contents($fb_fl_d), true) : null;
            if (is_array($fb_fl) && isset($fb_fl['fenster']) && is_array($fb_fl['fenster'])) {
                $fb_fl_n = array();
                foreach ($fb_alt_l as $fb_neu_nr => $fb_alt_nr) {
                    $fb_a = (string) ($fb_alt_nr + 1);
                    if (isset($fb_fl['fenster'][$fb_a])) { $fb_fl_n[(string) ($fb_neu_nr + 1)] = $fb_fl['fenster'][$fb_a]; }
                }
                $fb_fl['fenster'] = $fb_fl_n;
                fb_json_schreiben($fb_fl_d, $fb_fl, 0644);
            }
            $fb_meldungen[] = sprintf(fb_t('EINST.LUECKEN_ZU'),
                $fb_luecken, count($fb_alt_l));
            fb_log('Luecken in der Fensterliste geschlossen: '
                 . $fb_luecken . ' Zeilen verschoben.');
            fb_lauf(true);
        } else {
            $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
        }
    }
    fb_config_freigeben($fb_sperre);
}

/* ---------------- Der Horizontrechner ----------------
 *
 * Fuenf Zahlen aus einer Draufsicht, heraus kommen die Stuetzpunkte. Der
 * Knopf "Berechnen" zeigt nur; erst der zweite Knopf traegt ein. Gerechnet
 * wird dabei BEIDE Male neu aus den Formularfeldern und nicht aus einem
 * versteckten Feld - was der Anwender sieht, ist dann garantiert das, was
 * eingetragen wird.
 */
$fb_rechner = null;
if ($fb_post && (isset($_POST['horizont_rechnen']) || isset($_POST['horizont_eintragen']))) {
    $fb_tab = 'tab-settings';
    /* ABWEISEN UND MELDEN, nicht stillschweigend zurechtbiegen.
     *
     * Bis 0.12.6 gab dieser Leser bei jeder unbrauchbaren Eingabe den
     * Vorgabewert zurueck, ohne ein Wort - als einzige Stelle dieser
     * Datei; alle anderen Zahlenfelder laufen durch $fb_zahl(), das
     * beanstandet. Ein Tippfehler in "Fensterhoehe" ergab damit
     * kommentarlos 1,5 m, und der eingetragene Horizont war falsch. */
    $fb_rz_maengel = array();
    $fb_rz = function ($name, $vorgabe, $von, $bis, $titel) use (&$fb_rz_maengel, &$fb_beanstandet) {
        if (!isset($_POST[$name]) || !is_string($_POST[$name])) { return $vorgabe; }
        $roh = trim(str_replace(',', '.', $_POST[$name]));
        if ($roh === '') { return $vorgabe; }
        if (!is_numeric($roh)) {
            $fb_rz_maengel[] = sprintf(fb_t('FEHLER.KEINE_ZAHL'), $titel, $roh);
            $fb_beanstandet[] = $name;     // X-2
            return null;
        }
        $wert = (float) $roh;
        if ($wert < $von || $wert > $bis) {
            $fb_rz_maengel[] = sprintf(fb_t('FEHLER.AUSSERHALB'), $titel, $roh, $von, $bis);
            $fb_beanstandet[] = $name;     // X-2
            return null;
        }
        return $wert;
    };
    $fb_zeile_r = isset($_POST['h_zeile']) && is_string($_POST['h_zeile'])
                  ? (int) $_POST['h_zeile'] : -1;
    $fb_cfg_r = fb_config();
    $fb_az_r = ($fb_zeile_r >= 0 && $fb_zeile_r < FB_FENSTER)
               ? (int) $fb_cfg_r['fenster'][$fb_zeile_r]['azimut'] : -1;
    if ($fb_az_r < 0 || $fb_cfg_r['fenster'][$fb_zeile_r]['kuerzel'] === '') {
        $fb_fehler[] = fb_t('EINST.R_KEIN_FENSTER');
        $fb_beanstandet[] = 'h_zeile';
        $fb_eingaben_form = 'rechner';
    } else {
        /* Grenzen wie an den uebrigen Zahlenfeldern: Hoehen und Abstaende
         * in Metern, und was ausserhalb liegt, wird GENANNT. */
        $fb_r_hoehe   = $fb_rz('h_hoehe',   0.0, 0.0, 200.0, fb_klartext('EINST.R_F_HOEHE'));
        $fb_r_fenster = $fb_rz('h_fenster', 1.5, 0.0, 100.0, fb_klartext('EINST.R_F_FENSTER'));
        $fb_r_vor     = $fb_rz('h_vor',     0.0, 0.0, 1000.0, fb_klartext('EINST.R_F_VOR'));
        $fb_r_seit    = $fb_rz('h_seit',    0.0, -1000.0, 1000.0, fb_klartext('EINST.R_F_SEIT'));
        $fb_r_breite  = $fb_rz('h_breite',  0.0, 0.0, 1000.0, fb_klartext('EINST.R_F_BREITE'));
        if ($fb_rz_maengel) {
            /* ALLE Beanstandungen, und gerechnet wird gar nicht. */
            foreach ($fb_rz_maengel as $fb_mm) { $fb_fehler[] = $fb_mm; }
            $fb_r_text = ''; $fb_r_meld = array(); $fb_r_werte = array();
        } else {
            list($fb_r_text, $fb_r_meld, $fb_r_werte) = fb_horizont_rechnen(
                $fb_r_hoehe, $fb_r_fenster, $fb_r_vor,
                $fb_r_seit, $fb_r_breite, $fb_az_r);
        }
        if ($fb_rz_maengel) { $fb_eingaben_form = 'rechner'; }   // X-2
        foreach ($fb_r_meld as $fb_mm) {
            if ($fb_mm === 'ABSTAND')    { $fb_fehler[] = fb_t('EINST.R_ABSTAND');
                                           $fb_beanstandet[] = 'h_vor'; $fb_eingaben_form = 'rechner'; }
            if ($fb_mm === 'ZU_NIEDRIG') { $fb_meldungen[] = fb_t('EINST.R_ZU_NIEDRIG'); }
            if ($fb_mm === 'SEHR_HOCH')  { $fb_meldungen[] = fb_t('EINST.R_SEHR_HOCH'); }
            if ($fb_mm === 'OHNE_BREITE'){ $fb_meldungen[] = fb_t('EINST.R_OHNE_BREITE'); }
        }
        if ($fb_r_text !== '') {
            $fb_rechner = array('text' => $fb_r_text, 'werte' => $fb_r_werte,
                                'zeile' => $fb_zeile_r,
                                'kuerzel' => $fb_cfg_r['fenster'][$fb_zeile_r]['kuerzel']);
            if (isset($_POST['horizont_eintragen'])) {
                $fb_sperre = fb_config_sperre();
                $fb_cfg_e = fb_config();
                $fb_alt_h = trim((string) $fb_cfg_e['fenster'][$fb_zeile_r]['horizont']);
                /* ANHAENGEN, nicht ersetzen - ausser der Anwender will es.
                 * Ein Fenster kann mehrere Hindernisse haben, und ein
                 * Rechner, der die vorige Eingabe stillschweigend
                 * ueberschreibt, ist keine Hilfe, sondern eine Falle. */
                $fb_ersetzen = !empty($_POST['h_ersetzen']) || $fb_alt_h === '';
                /* C7 (Durchgang 30.09.2026): beim ANHAENGEN nur die Punkte,
                 * die noch nicht im Horizont stehen. Bis 0.12.10 haengte jede
                 * Wiederholung derselben Absendung dieselben Punkte noch einmal
                 * an (gemessen, Code-Pruefer Nr. 9, Oberflaeche-Pruefer Nr. 3). */
                $fb_anhang = $fb_r_text;
                if (!$fb_ersetzen) {
                    list($fb_alt_pkt, ) = fb_horizont_lesen($fb_alt_h);
                    $fb_da = array();
                    foreach ($fb_alt_pkt as $fb_ap) {
                        $fb_da[sprintf('%.2f:%.2f', $fb_ap[0], $fb_ap[1])] = true;
                    }
                    $fb_neu_teile = array();
                    foreach (explode(',', $fb_r_text) as $fb_teil) {
                        $fb_teil = trim($fb_teil);
                        list($fb_tp, ) = fb_horizont_lesen($fb_teil);
                        if (count($fb_tp) === 1
                            && isset($fb_da[sprintf('%.2f:%.2f', $fb_tp[0][0], $fb_tp[0][1])])) {
                            continue;
                        }
                        $fb_neu_teile[] = $fb_teil;
                    }
                    $fb_anhang = implode(', ', $fb_neu_teile);
                }
                $fb_cfg_e['fenster'][$fb_zeile_r]['horizont'] = $fb_ersetzen
                    ? $fb_r_text : ($fb_anhang === '' ? $fb_alt_h : ($fb_alt_h . ', ' . $fb_anhang));
                $fb_neu_r = fb_config_richten($fb_cfg_e);
                if (!$fb_ersetzen && $fb_anhang === '') {
                    $fb_meldungen[] = sprintf(fb_t('EINST.R_SCHON_DA'), $fb_zeile_r + 1,
                        $fb_rechner['kuerzel']);
                } elseif (fb_config_speichern($fb_neu_r)) {
                    fb_config_freigeben($fb_sperre); $fb_sperre = null;
                    $fb_meldungen[] = sprintf(
                        fb_t($fb_ersetzen ? 'EINST.R_GESETZT' : 'EINST.R_ANGEHAENGT'),
                        $fb_zeile_r + 1, $fb_rechner['kuerzel'],
                        $fb_neu_r['fenster'][$fb_zeile_r]['horizont']);
                    fb_log('Horizont fuer ' . $fb_rechner['kuerzel'] . ' aus dem Rechner: '
                         . $fb_neu_r['fenster'][$fb_zeile_r]['horizont']);
                    fb_lauf(true);
                } else {
                    $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
                }
                fb_config_freigeben($fb_sperre);
            }
        }
    }
}

/* ---------------- Speichern: die Raumflaechen ----------------
 *
 * Eigenes Formular, eigener Handler - wie bei allem anderen auch. Die
 * Raumflaeche gehoert weder zum Fenster (mehrere Fenster teilen sich einen
 * Raum) noch zum Modell (sie ist eine Eigenschaft des Hauses), und ein
 * gemeinsames Formular haette bedeutet, dass ein Tippfehler in der einen
 * Tabelle die andere mit abweist.
 *
 * Angeboten werden nur die Raeume, die auch BENUTZT werden. Eine Liste
 * aller 23 Raeume aus der Projektdatei waere laenger und weniger nuetzlich:
 * eine Flaeche fuer die Garage aendert an keinem Urteil etwas. */
if ($fb_post && isset($_POST['speichern_raeume'])) {
    $fb_sperre = fb_config_sperre();
    $fb_cfg = fb_config();
    $fb_vorher = $fb_cfg;
    $fb_raeume_neu = array();
    $fb_roh_qm = isset($_POST['r_qm']) ? (array) $_POST['r_qm'] : array();
    foreach ($fb_roh_qm as $fb_rr => $fb_qq) {
        $fb_rr = fb_raumschluessel_richten(is_string($fb_rr) ? $fb_rr : '');
        if ($fb_rr === '') { continue; }
        $fb_qq = is_string($fb_qq) ? trim($fb_qq) : '';
        /* LEER heisst "unbekannt" und ist etwas anderes als 0. Wer das Feld
         * leert, will die Vorgabe zurueck - und die Begruendungszeile sagt
         * dann wieder "geschaetzt". Eine 0 dagegen waere ein Raum ohne
         * Ausdehnung, und der waere sofort voll. */
        if ($fb_qq === '') { continue; }
        $fb_w = $fb_zahl($fb_qq, 0.1, 1000.0,
                         fb_t('EINST.L_RAUMFLAECHE') . ' ' . $fb_rr, 1);
        if ($fb_w === null) { $fb_beanstandet[] = 'r_qm.' . $fb_rr; }   // X-2 (leer ist oben uebergangen)
        if ($fb_w !== null) { $fb_raeume_neu[$fb_rr] = $fb_w; }
        elseif (isset($fb_cfg['raumflaechen'][$fb_rr])) {
            /* O5: abgewiesen - die bisherige Flaeche bleibt, wie die Meldung sagt. */
            $fb_raeume_neu[$fb_rr] = $fb_cfg['raumflaechen'][$fb_rr];
        }
    }
    $fb_cfg['raumflaechen'] = $fb_raeume_neu;
    $fb_neu_cfg = fb_config_richten($fb_cfg);
    if ($fb_fehler) {
        /* Entscheidung 16 (Verbesserungsbau 01.10.2026): nichts speichern. */
        $fb_eingaben_form = 'raeume';
        $fb_fehler[] = fb_t('ALLG.NICHTS_GESPEICHERT');
    } elseif (fb_config_speichern($fb_neu_cfg)) {
        fb_config_freigeben($fb_sperre); $fb_sperre = null;
        $fb_meldungen[] = fb_t('ALLG.GESPEICHERT');
        fb_log('Raumflaechen gespeichert (' . count($fb_neu_cfg['raumflaechen']) . ' Raeume).');
        if ($fb_neu_cfg !== $fb_vorher) { fb_lauf(true); }
    } else {
        $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
    }
    fb_config_freigeben($fb_sperre);
    $fb_tab = 'tab-settings';
}

/* ---------------- Fensterliste aus einer Projektdatei ----------------
 *
 * Die Ausrichtung aller Fenster steht bereits in der .Loxone-Datei, in Dir
 * und DirTol der AutoJalousie-Bausteine. Sie noch einmal von Hand
 * einzutippen ist nicht nur Arbeit, es ist eine Fehlerquelle: eine
 * vertauschte Ziffer im Azimut ist von aussen unsichtbar und verschiebt die
 * Beschattung eines Fensters um Stunden.
 *
 * VORGESCHLAGEN wird, nicht gesetzt. Die gelesene Liste landet in einer
 * Zwischendatei, wird angezeigt, und erst ein zweiter Knopf uebernimmt sie -
 * und auch dann nur in LEERE Zeilen. Wer schon Fenster eingerichtet hat,
 * verliert sie nicht. */
/* EIN Auswerter fuer BEIDE Wege.
 *
 * Die Datei kommt entweder ueber die Absendung oder aus einem Ordner auf
 * dem LoxBerry. Was danach mit ihrem Inhalt geschieht, ist beide Male
 * dasselbe - und gehoert deshalb an EINE Stelle. Zwei Kopien liefen
 * auseinander, sobald am Einlesen etwas geaendert wird, und der seltener
 * benutzte Weg faellt dabei monatelang nicht auf. */
$fb_projekt_auswerten = function ($inhalt) use (&$fb_meldungen, &$fb_fehler, $fb_p) {
    if ($inhalt === false || $inhalt === '') {
        $fb_fehler[] = fb_t('PROJEKT.LEER');
        return;
    }
    list($liste_p, $fehler_p) = fb_projekt_lesen($inhalt);
    /* Die Grundflaechen der Raeume kommen aus demselben Lesevorgang. Sie
     * sind NICHT die Fensterflaeche - die steht nirgends in der Datei -,
     * sondern die Groesse, an der der Bilanzteil haengt. */
    list($raum_p, $raum_doppelt) = fb_projekt_raeume($inhalt);
    if (!$liste_p) {
        $fb_fehler[] = sprintf(fb_t('PROJEKT.NICHTS'), fb_liste_kurz($fehler_p));
        return;
    }
    fb_json_schreiben($fb_p['datadir'] . '/vorschlag.json',
        array('zeit' => time(), 'liste' => $liste_p,
              'unlesbar' => $fehler_p, 'raeume' => $raum_p), 0644);
    $fb_meldungen[] = sprintf(fb_t('PROJEKT.GELESEN'),
        count($liste_p), count($fehler_p));
    if ($raum_p) {
        $fb_meldungen[] = sprintf(fb_t('PROJEKT.RAEUME_GELESEN'), count($raum_p));
    }
    if ($raum_doppelt) {
        /* MELDEN, NICHT WAEHLEN. "KG Vorrat Ost" und "KG Vorrat Nord"
         * ergeben denselben Raumschluessel; welche der beiden Flaechen
         * gemeint ist, weiss nur der Anwender. */
        $namen_d = array();
        foreach ($raum_doppelt as $rr => $tt) { $namen_d[] = $tt[0] . ' / ' . $tt[1]; }
        $fb_fehler[] = sprintf(fb_t('PROJEKT.RAEUME_DOPPELT'), fb_liste_kurz($namen_d));
    }
    if ($fehler_p) {
        $fb_fehler[] = sprintf(fb_t('PROJEKT.UNLESBAR'), fb_liste_kurz($fehler_p));
    }
};

/* ---------------- Der Weg AN DER ABSENDUNG VORBEI ----------------
 *
 * Der Anlass ist gemessen: PHP nimmt ab Werk 2 MB je Datei an, eine
 * .Loxone-Datei dieser Anlage ist 3 bis 4 MB gross, und das Plugin kann die
 * Grenze NICHT anheben - ini_set() gibt fuer upload_max_filesize und
 * post_max_size false zurueck (gemessen mit PHP 7.4.33 und 8.4.24). Selbst
 * wenn es ginge, waere es zu spaet: PHP weist die Absendung ab, bevor die
 * erste Zeile dieses Plugins laeuft.
 *
 * Wer die Datei stattdessen auf den LoxBerry LEGT, an dem kommt keine
 * dieser Grenzen mehr vor. Der Pfad wird dabei nie aus dem Formular
 * uebernommen: das Formular nennt Ordnernummer und Dateinamen, und beides
 * wird gegen die frisch gelesene Liste gehalten. Ein freies Pfadfeld waere
 * bequemer und waere ein Leseloch. */
if ($fb_post && isset($_POST['projekt_datei'])) {
    $fb_tab = 'tab-settings';
    $fb_o = isset($_POST['d_ordner']) && is_string($_POST['d_ordner'])
            ? (int) $_POST['d_ordner'] : -1;
    $fb_n = isset($_POST['d_name']) && is_string($_POST['d_name']) ? $_POST['d_name'] : '';
    /* $fb_n ist der Pfad INNERHALB der Wurzel, nicht nur der Dateiname:
     * gesucht wird zwei Ebenen tief, und zwei Unterordner duerfen dieselbe
     * Datei tragen. Gehalten wird er trotzdem nur gegen die frisch gelesene
     * Liste - was dort nicht vorkommt, gibt es nicht. */
    $fb_d = ($fb_n === '') ? null : fb_projekt_datei_finden($fb_o, $fb_n);
    if ($fb_d === null) {
        $fb_fehler[] = fb_t('PROJEKT.DATEI_WEG');
    } else {
        /* memory_limit ist die EINZIGE Grenze, die auf diesem Weg noch gilt:
         * die Datei wird als Zeichenkette gelesen. Sie vorher zu pruefen ist
         * ehrlicher, als PHP mitten im Lesen abbrechen zu lassen - ein
         * Abbruch dort sieht aus wie eine kaputte Datei.
         *
         * 0.12.37 (fremder Pruefer B2): bis 0.12.36 stand hier nur die Meldung, gelesen wurde trotzdem - und brach
         * PHP dann ab, sah niemand die Meldung (die Seite starb mit). Und der Faktor 4 war gewaehlt, nicht gemessen.
         * Gemessen an der Projektdatei dieser Anlage (4,4 MB, PHP 7.4.33 und 8.4.27): Lesen und Zerlegen kosten das
         * 1,4-Fache der Dateigroesse zusaetzlich zu dem, was die Seite schon belegt. Gerechnet wird deshalb mit dem
         * belegten Speicher (memory_get_usage(true): daran misst PHP die Grenze) plus dem Doppelten der Datei; reicht
         * das nicht, wird NICHT gelesen und es gesagt. */
        $fb_gr = fb_grenzen();
        $fb_bedarf = memory_get_usage(true) + 2 * (int) $fb_d['groesse'];
        $fb_inhalt = false;
        if ($fb_gr['memory_limit'][1] < $fb_bedarf) {
            $fb_fehler[] = sprintf(fb_t('PROJEKT.SPEICHER'),
                $fb_d['name'], $fb_d['groesse'] / 1048576.0,
                $fb_gr['memory_limit'][0], $fb_bedarf / 1048576.0);
        } elseif (($fb_inhalt = fb_holen_datei($fb_d['pfad'])) === false) {
            $fb_fehler[] = sprintf(fb_t('PROJEKT.NICHT_LESBAR'), $fb_d['pfad']);
        } else {
            $fb_meldungen[] = sprintf(fb_t('PROJEKT.AUS_ORDNER'),
                $fb_d['name'], $fb_d['ordnerpfad'], $fb_d['groesse'] / 1048576.0);
            $fb_projekt_auswerten($fb_inhalt);
        }
    }
}

if ($fb_post && isset($_POST['projekt_lesen'])) {
    $fb_tab = 'tab-settings';
    if (!isset($_FILES['projekt']) || !is_array($_FILES['projekt'])) {
        $fb_fehler[] = fb_t('PROJEKT.KEINE_DATEI');
    } elseif ((int) $_FILES['projekt']['error'] !== UPLOAD_ERR_OK) {
        /* Den Grund NENNEN - und den AUSWEG gleich mit. Eine Projektdatei
         * ist mehrere Megabyte gross, und die Vorgabe von PHP fuer
         * upload_max_filesize ist 2M; das ist der wahrscheinlichste Fall.
         * Ohne die Zahlen sucht der Anwender an der falschen Stelle, und
         * ohne den Ordner haelt er die Sache fuer erledigt, sobald er
         * merkt, dass er dafuer an die php.ini muesste. */
        list($fb_ord_a) = fb_ablageordner();
        $fb_fehler[] = sprintf(fb_t('PROJEKT.UPLOAD_FEHLER'),
            (int) $_FILES['projekt']['error'],
            (string) ini_get('upload_max_filesize'),
            (string) ini_get('post_max_size'), $fb_ord_a);
    } else {
        $fb_roh_projekt = fb_holen_datei($_FILES['projekt']['tmp_name']);
        $fb_projekt_auswerten($fb_roh_projekt);
    }
}

if ($fb_post && isset($_POST['projekt_uebernehmen'])) {
    $fb_tab = 'tab-settings';
    $fb_sperre = fb_config_sperre();
    $fb_v = fb_json_lesen($fb_p['datadir'] . '/vorschlag.json');
    $fb_cfg = fb_config();
    /* DIE AUSWAHL (0.12.28, Issue 1): je Zeile ein Haken "uebernehmen", ab
     * Werk gesetzt. Kommt das Formular ohne das Merkmal p_auswahl (eine
     * Seite von 0.12.27, die vor dem Update geoeffnet war), gilt wie bisher
     * die ganze Liste. Mit Merkmal wird alles geprueft, bevor etwas
     * geschieht: der Vorschlag muss derselbe sein, den die Tabelle zeigte
     * (p_zeit), jede genannte Zeile muss es geben, und mindestens eine muss
     * angehakt sein - sonst wird NICHTS uebernommen und gemeldet. */
    $fb_wahl = null;
    $fb_abgewaehlt = 0;
    $fb_fehler_vor_wahl = count($fb_fehler);
    if (!empty($fb_v['liste']) && isset($_POST['p_auswahl'])) {
        $fb_wahl_roh = isset($_POST['p_wahl']) && is_array($_POST['p_wahl']) ? $_POST['p_wahl'] : array();
        $fb_zeit_roh = isset($_POST['p_zeit']) && is_string($_POST['p_zeit']) ? $_POST['p_zeit'] : '';
        $fb_n_v = count($fb_v['liste']);
        $fb_wahl_fremd = array();
        $fb_wahl = array();
        foreach ($fb_wahl_roh as $fb_wk => $fb_ww) {
            $fb_wk = (string) $fb_wk;
            if (preg_match('/^[0-9]{1,4}\z/', $fb_wk) !== 1 || (int) $fb_wk >= $fb_n_v
                || !is_string($fb_ww) || $fb_ww !== '1') {
                $fb_wahl_fremd[] = $fb_wk;
                continue;
            }
            $fb_wahl[(int) $fb_wk] = true;
        }
        $fb_v_zeit = isset($fb_v['zeit']) ? (string) (int) $fb_v['zeit'] : '';
        if ($fb_zeit_roh === '' || $fb_zeit_roh !== $fb_v_zeit) {
            $fb_fehler[] = fb_t('PROJEKT.VORSCHLAG_ANDERS');
        } else {
            if ($fb_wahl_fremd) {
                $fb_fehler[] = sprintf(fb_t('PROJEKT.WAHL_UNBEKANNT'), fb_liste_kurz($fb_wahl_fremd));
            }
            if (!$fb_wahl) {
                $fb_fehler[] = fb_t('PROJEKT.NICHTS_GEWAEHLT');
            }
            if (count($fb_fehler) > $fb_fehler_vor_wahl) { $fb_eingaben_form = 'vorschlag'; }   // X-2
        }
        $fb_abgewaehlt = $fb_n_v - count($fb_wahl);
    }
    if (empty($fb_v['liste'])) {
        $fb_fehler[] = fb_t('PROJEKT.NICHTS_ZU_UEBERNEHMEN');
    } elseif (count($fb_fehler) > $fb_fehler_vor_wahl) {
        $fb_fehler[] = fb_t('PROJEKT.NICHTS_UEBERNOMMEN');
    } else {
        /* Nur in LEERE Zeilen schreiben, und nur Kuerzel, die es noch nicht
         * gibt. Ein Uebernehmen, das bestehende Zeilen ueberschreibt, waere
         * ein Loeschwerkzeug mit Nebenwirkung. */
        $fb_belegt = array();
        foreach ($fb_cfg['fenster'] as $fb_ff) {
            if ($fb_ff['kuerzel'] !== '') { $fb_belegt[strtoupper($fb_ff['kuerzel'])] = true; }
        }
        $fb_gesetzt = 0; $fb_uebersprungen = 0;
        foreach ($fb_v['liste'] as $fb_xi => $fb_x) {
            /* Abgewaehlte Zeilen zaehlen nicht als uebersprungen: sie
             * stehen in einer eigenen Meldung (PROJEKT.ABGEWAEHLT). */
            if ($fb_wahl !== null && !isset($fb_wahl[(int) $fb_xi])) { continue; }
            $fb_k = fb_kuerzel_richten($fb_x['kuerzel']);
            if ($fb_k === '' || isset($fb_belegt[strtoupper($fb_k)])) {
                $fb_uebersprungen++;
                continue;
            }
            $fb_frei = -1;
            for ($fb_i = 0; $fb_i < FB_FENSTER; $fb_i++) {
                if ($fb_cfg['fenster'][$fb_i]['kuerzel'] === '') { $fb_frei = $fb_i; break; }
            }
            if ($fb_frei < 0) { $fb_uebersprungen++; continue; }
            $fb_cfg['fenster'][$fb_frei]['kuerzel'] = $fb_k;
            $fb_cfg['fenster'][$fb_frei]['name']    = (string) $fb_x['titel'];
            $fb_cfg['fenster'][$fb_frei]['azimut']  = (int) $fb_x['azimut'];
            $fb_cfg['fenster'][$fb_frei]['raum']    = fb_raumschluessel_richten($fb_x['raum']);
            /* 0.12.28: die Neigung einer Dachfenster Beschattung (Tilt).
             * Fehlt sie im Vorschlag (null), bleibt die Zeile auf ihrem Wert;
             * die Tabelle hat das vor dem Uebernehmen gesagt. */
            if (isset($fb_x['neigung']) && is_int($fb_x['neigung'])
                && $fb_x['neigung'] >= 0 && $fb_x['neigung'] <= 90) {
                $fb_cfg['fenster'][$fb_frei]['neigung'] = $fb_x['neigung'];
            }
            /* UND DEN HAKEN MITSETZEN.
             *
             * Ohne diese Zeile blieb er auf 0 - und das war ein stiller
             * Fehler der schlimmsten Sorte. Eine LEERE Fensterzeile hat
             * keinen Raum, und fb_config_richten() setzt deshalb ihren
             * Haken zu Recht auf 0. Das Uebernehmen trug danach den Raum
             * ein, den Haken aber nicht - und das Urteil rechnete fuer alle
             * 25 Fenster ohne Raumwerte weiter. Gemeldet wurde dabei
             * NICHTS: es fehlte ja kein Messwert, OK stand auf 1, und nur
             * der Begruendungssatz sagte leise "ohne Raumwerte gerechnet".
             *
             * Gefunden hat das der erste Vollversuch mit der echten
             * Projektdatei, nicht das Lesen. */
            $fb_cfg['fenster'][$fb_frei]['raumwerte'] =
                (fb_raumschluessel_richten($fb_x['raum']) !== '') ? 1 : 0;
            $fb_belegt[strtoupper($fb_k)] = true;
            $fb_gesetzt++;
        }
        /* DIE RAUMFLAECHEN, und zwar nur fuer Raeume, die auch benutzt
         * werden - und nur dort, wo noch keine steht.
         *
         * Nicht ueberschreiben ist hier wichtiger als vollstaendig sein:
         * wer eine Flaeche von Hand korrigiert hat, weil das Zimmer eine
         * Dachschraege hat, soll sie beim naechsten Einlesen nicht wieder
         * verlieren. Das zweite Uebernehmen aendert deshalb nichts mehr -
         * genau wie bei den Fensterzeilen. */
        $fb_qm_gesetzt = 0;
        if (!empty($fb_v['raeume']) && is_array($fb_v['raeume'])) {
            $fb_benutzt = array();
            foreach ($fb_cfg['fenster'] as $fb_ff) {
                if ($fb_ff['raum'] !== '') { $fb_benutzt[$fb_ff['raum']] = true; }
            }
            foreach ($fb_v['raeume'] as $fb_rr => $fb_qq) {
                $fb_rr = fb_raumschluessel_richten($fb_rr);
                if ($fb_rr === '' || !isset($fb_benutzt[$fb_rr])) { continue; }
                if (isset($fb_cfg['raumflaechen'][$fb_rr])
                    && (float) $fb_cfg['raumflaechen'][$fb_rr] > 0.0) { continue; }
                $fb_cfg['raumflaechen'][$fb_rr] = (float) $fb_qq;
                $fb_qm_gesetzt++;
            }
        }
        if ($fb_gesetzt > 0 && fb_config_speichern(fb_config_richten($fb_cfg))) {
            $fb_meldungen[] = sprintf(fb_t('PROJEKT.UEBERNOMMEN'),
                $fb_gesetzt, $fb_uebersprungen);
            if ($fb_abgewaehlt > 0) {
                $fb_meldungen[] = sprintf(fb_t('PROJEKT.ABGEWAEHLT'), $fb_abgewaehlt);
            }
            if ($fb_qm_gesetzt > 0) {
                $fb_meldungen[] = sprintf(fb_t('PROJEKT.RAEUME_UEBERNOMMEN'), $fb_qm_gesetzt);
            }
            fb_log('Fensterliste aus einer Projektdatei uebernommen: '
                 . $fb_gesetzt . ' Zeilen.');
            @unlink($fb_p['datadir'] . '/vorschlag.json');
        } elseif ($fb_gesetzt === 0) {
            $fb_fehler[] = sprintf(fb_t('PROJEKT.NICHTS_NEU'), $fb_uebersprungen);
        } else {
            $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
        }
    }
    fb_config_freigeben($fb_sperre);
}

/* ---------------- Was waere wenn: rechnen ohne zu speichern ----------------
 *
 * Wer die Tagesgrenze von 20 auf 22 setzen will, musste bisher SPEICHERN -
 * und damit die laufende Anlage veraendern -, um zu sehen, was daraus wird.
 * Hier wird mit den tatsaechlichen Messwerten gerechnet und NICHTS
 * geschrieben. */
if ($fb_post && isset($_POST['wasware'])) {
    $fb_tab = 'tab-test';
    $fb_probe_cfg = fb_config();
    foreach (array('tagesgrenze', 'spreizung_tag', 'spreizung_raum', 'gewicht_raum',
                   'gewicht_tag', 'gewicht_bilanz', 'bilanz_voll_qm', 'gewicht_morgen',
                   'schwelle_ein', 'schwelle_aus', 'e_ref') as $fb_k) {
        if (isset($_POST['w_' . $fb_k]) && is_string($_POST['w_' . $fb_k])
            && trim($_POST['w_' . $fb_k]) !== ''
            && is_numeric(str_replace(',', '.', trim($_POST['w_' . $fb_k])))) {
            $fb_probe_cfg[$fb_k] = (int) round((float) str_replace(',', '.',
                trim($_POST['w_' . $fb_k])));
        }
    }
    if (isset($_POST['w_himmelsmodell']) && is_string($_POST['w_himmelsmodell'])
        && in_array($_POST['w_himmelsmodell'], array('isotrop', 'hdkr'), true)) {
        $fb_probe_cfg['himmelsmodell'] = $_POST['w_himmelsmodell'];
    }
    $fb_probe_cfg = fb_config_richten($fb_probe_cfg);
    $fb_testausgabe = fb_test_wasware($fb_probe_cfg);
}

/* ---------------- Speichern: MQTT ---------------- */
/* 0.12.22: Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 0.12.41: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ($fb_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($fb_sb_ok, $fb_sb_satz) = schaubild_absenden($fb_sb, $_POST);
    if ($fb_sb_ok) { $fb_meldungen[] = fb_e($fb_sb_satz); } else { $fb_fehler[] = fb_e($fb_sb_satz); }
    $fb_tab = 'tab-schaubild';
}
if ($fb_post && isset($_POST['meld_test'])) {
    list($fb_at, $fb_ag) = fb_meld_test();
    if ($fb_at) { $fb_meldungen[] = fb_t('SIGNALMELDUNG.T_OK'); } else { $fb_fehler[] = $fb_ag; }
    $fb_tab = 'tab-settings';
}
if ($fb_post && isset($_POST['ansage_test'])) {
    list($fb_at, $fb_ag) = fb_ansage_test();
    if ($fb_at) { $fb_meldungen[] = fb_t('ANSAGEPLUGIN.M_TEST_OK'); } else { $fb_fehler[] = fb_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $fb_ag; }
    $fb_tab = 'tab-settings';
}
if ($fb_post && isset($_POST['ansage_speichern'])) {
    list($fb_ao, $fb_af, $fb_ah) = fb_ansage_post($_POST);
    foreach ($fb_af as $fb_ax) { $fb_fehler[] = $fb_ax; }
    if ($fb_ao && !$fb_af) { $fb_meldungen[] = fb_t('ANSAGEPLUGIN.M_OK'); foreach ($fb_ah as $fb_ax) { $fb_meldungen[] = $fb_ax; } }
    elseif (!$fb_af) { $fb_fehler[] = fb_t('ANSAGEPLUGIN.M_FEHL'); }
    $fb_tab = 'tab-settings';
}
if ($fb_post && isset($_POST['speichern_mqtt'])) {
    $fb_sperre = fb_config_sperre();      // Begruendung beim Modell-Handler
    $fb_cfg = fb_config();
    /* M4: Praefix und Schalter VOR dem Speichern - fuer das Abraeumen. */
    $fb_mqtt_vorher = $fb_cfg;
    $fb_cfg['mqtt_ein'] = !empty($_POST['mqtt_ein']) ? 1 : 0;
    /* Sonne-1 (Verbesserungsbau 01.10.2026): im selben Formular, ab Werk aus. */
    $fb_cfg['sonne_teilen'] = !empty($_POST['sonne_teilen']) ? 1 : 0;
    /* 0.12.37 (Erweiterung E2): die Raumthemen unter haus/sonne/raum/, im selben Formular, ab Werk aus. */
    $fb_cfg['sonne_raeume_ein'] = !empty($_POST['sonne_raeume_ein']) ? 1 : 0;
    /* Gruppe 3 / MQTT (0.12.19): der Haken der Befehlsbruecke, im selben Formular, ab Werk aus. */
    $fb_cfg['befehle_mqtt_ein'] = !empty($_POST['befehle_mqtt_ein']) ? 1 : 0;
    /* Gruppe 36 (0.12.20, E-E10): der Schalter des HTTP-Endpunkts, im selben Formular. */
    $fb_cfg['endpunkt_ein'] = !empty($_POST['endpunkt_ein']) ? 1 : 0;
    /* Gegen den ROHEN Wert pruefen, nicht gegen den gesaeuberten. Sonst
     * wird "haus fenster" beanstandet und "haus\"fenster" stillschweigend
     * zu "hausfenster" - dieselbe Eingabeart, zweierlei Verhalten.
     *
     * O5/M9 (Durchgang 30.09.2026): das Thema wird nicht mehr umgeschrieben.
     * Bis 0.12.10 wurde aus "Haus/Fenster" still "haus/fenster" und aus
     * "/haus/fenster/" still "haus/fenster" (gemessen, Oberflaeche-Pruefer
     * Nr. 5), und "haus//fb" ging durch (MQTT-Pruefer B9). Jetzt: abweisen
     * und sagen, warum. */
    $fb_thema_roh = (isset($_POST['mqtt_topic']) && is_string($_POST['mqtt_topic']))
        ? trim($_POST['mqtt_topic']) : '';
    $fb_thema = $fb_thema_roh;
    $fb_n0 = count($fb_fehler);
    if ($fb_thema === '') {
        /* EIN LEERES FELD LOESCHT NICHTS.
         *
         * Bis 0.12.6 setzte ein leeres Feld das Thema still auf "fenster"
         * zurueck - und die Seite meldete "Die Einstellungen wurden
         * gespeichert". Wer sein Thema "haus/fenster" versehentlich
         * leerte, verschob damit SAEMTLICHE MQTT-Themen; im Miniserver kam
         * danach an keinem virtuellen Eingang mehr etwas an, und die
         * Oberflaeche hatte Erfolg gemeldet. Dieselbe Eingabeart wurde
         * zwei Zeilen weiter unten sehr wohl beanstandet. */
        $fb_fehler[] = fb_t('FEHLER.THEMA_LEER');
    } elseif (preg_match('/[A-Z]/', $fb_thema)) {
        $fb_fehler[] = sprintf(fb_t('FEHLER.THEMA_GROSS'), $fb_thema);
    } elseif (!preg_match('#^[a-z0-9_\-/]+$#D', $fb_thema)) {
        // Ein Thema mit + oder # ist ein Filtermuster und als Ziel unbrauchbar.
        $fb_fehler[] = sprintf(fb_t('FEHLER.THEMA'), $fb_thema);
    } elseif (!fb_thema_gueltig($fb_thema)) {
        $fb_fehler[] = sprintf(fb_t('FEHLER.THEMA_FORM'), $fb_thema);
    } elseif (hb_bereich($fb_thema) !== '' && $fb_thema !== (string) fb_config()['mqtt_topic']) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
        // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
        /* 0.12.41 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
         * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
         * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
        $fb_fehler[] = sprintf(fb_t('HAUSBEREICH.FEHLER'), $fb_thema, hb_bereich($fb_thema));
    } else {
        $fb_cfg['mqtt_topic'] = $fb_thema;
    }
    if (count($fb_fehler) > $fb_n0) { $fb_beanstandet[] = 'mqtt_topic'; }   // X-2
    $fb_p_alt = (string) $fb_mqtt_vorher['mqtt_topic'];
    if ($fb_cfg['mqtt_topic'] !== $fb_p_alt) { $fb_cfg['mqtt_praefix_alt'] = $fb_p_alt; }
    /* ENTSCHEIDUNG 16 (Verbesserungsbau 01.10.2026): bei einer Beanstandung
     * wird NICHTS gespeichert, auch nicht der Haken "MQTT einschalten" -
     * X-2 bringt ihn samt dem eingetippten Thema zurueck ins Formular. Bis
     * 0.12.12 stand hier "Auch hier wird gespeichert, was in Ordnung ist"
     * (der Haken ging mit, das Thema blieb auf dem alten Wert). Ohne
     * Speichern gibt es auch kein Abraeumen und keine neue Abodatei. */
    $fb_ok_m = $fb_fehler ? false : fb_config_speichern($fb_cfg);
    fb_config_freigeben($fb_sperre);
    if ($fb_fehler) {
        $fb_eingaben_form = 'mqtt';
        $fb_fehler[] = fb_t('ALLG.NICHTS_GESPEICHERT');
    } elseif ($fb_ok_m) {
        $fb_meldungen[] = fb_t('ALLG.GESPEICHERT');
        fb_log('MQTT-Einstellungen gespeichert.');
        /* M8: die Abodatei auf das Praefix nachfuehren. */
        fb_abo_datei($fb_cfg['mqtt_topic'], true);
        /* Gruppe 3 / MQTT (0.12.19): die Befehlsbruecke sofort schalten (fb_bruecke_schalten()) - der Waechter im
         * Minutentakt startet nach einem Start hoechstens alle 600 s neu. */
        list($fb_brc, $fb_bart, $fb_baus) = fb_bruecke_schalten($fb_cfg);
        if ($fb_bart === 'start') {
            $fb_meldungen[] = $fb_brc === 0 ? fb_t('BEFEHL.M_EIN') : sprintf(fb_t('BEFEHL.M_START_FEHL'), $fb_baus);
        } elseif ($fb_bart === 'stop') {
            $fb_meldungen[] = $fb_brc === 0 ? fb_t('BEFEHL.M_AUS') : sprintf(fb_t('BEFEHL.M_STOP_FEHL'), $fb_baus);
        } elseif ($fb_brc === 1) {
            $fb_meldungen[] = sprintf(fb_t('BEFEHL.M_START_FEHL'), $fb_baus);
        }
        /* M4 (Durchgang 30.09.2026): beim Praefixwechsel und beim Abschalten
         * die zurueckbehaltenen Themen unter dem BISHERIGEN Praefix abraeumen
         * und beim Broker nachlesen. Bis 0.12.10 blieben sie stehen, auch
         * ueber die Deinstallation (gemessen, MQTT-Pruefer B4). Ausserhalb
         * der Sperre: es kann einige Sekunden dauern. */
        if (!empty($fb_mqtt_vorher['mqtt_ein'])) {
            if ($fb_cfg['mqtt_topic'] !== $fb_p_alt) {
                $fb_meldungen[] = fb_mqtt_abraeumen($fb_p_alt, $fb_mqtt_vorher, 'Praefixwechsel');
            } elseif (empty($fb_cfg['mqtt_ein'])) {
                $fb_meldungen[] = fb_mqtt_abraeumen($fb_p_alt, $fb_mqtt_vorher, 'MQTT abgeschaltet');
            }
        }
    } else {
        $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
    }
    $fb_tab = 'tab-mqtt';
}

/* ---------------- Neues Wortzeichen ---------------- */
if ($fb_post && isset($_POST['token_neu'])) {
    $fb_sperre = fb_config_sperre();      // Begruendung beim Modell-Handler
    $fb_cfg = fb_config();
    $fb_cfg['aktionstoken'] = fb_token_erzeugen();
    /* O4 (Durchgang 30.09.2026): die Meldung haengt am Rueckgabewert. Bis
     * 0.12.10 stand "Ein neues Wortzeichen wurde erzeugt" auch dann da, wenn
     * die Datei schreibgeschuetzt war und sich nichts aenderte (gemessen,
     * Oberflaeche-Pruefer Nr. 4). */
    $fb_ok_t = fb_config_speichern($fb_cfg);
    fb_config_freigeben($fb_sperre);
    $fb_merkmal = fb_formtoken();   // das Merkmal haengt daran und wechselt mit
    if ($fb_ok_t) {
        $fb_meldungen[] = fb_t('LOX.TOKEN_NEU_OK');
        fb_log('Neues Wortzeichen erzeugt.');
    } else {
        $fb_fehler[] = fb_t('LOX.TOKEN_NEU_FEHLER');
        fb_log('Ein neues Wortzeichen liess sich nicht schreiben - das bisherige gilt weiter.');
    }
    $fb_tab = 'tab-loxone';
}

/* ---------------- Protokoll leeren ---------------- */
if ($fb_post && isset($_POST['log_leeren'])) {
    $fb_tab = 'tab-log';
    if (empty($_POST['log_bestaetigt'])) {
        /* O17 (Durchgang 30.09.2026): ein loeschender Knopf braucht einen
         * Bestaetigungshaken (Regeln/04); ohne ihn geschieht nichts. */
        $fb_fehler[] = fb_t('LOG.NICHT_BESTAETIGT');
    } else {
        /* O4: "geleert" nur, wenn die Datei danach leer ist. Bis 0.12.10
         * stand die Meldung auch ueber einer schreibgeschuetzten Datei mit
         * unveraenderten 215 Byte (gemessen, Oberflaeche-Pruefer Nr. 4). */
        $fb_leer_ok = (@file_put_contents($fb_p['log'], '') !== false);
        clearstatcache(true, $fb_p['log']);
        if ($fb_leer_ok && is_file($fb_p['log']) && filesize($fb_p['log']) === 0) {
            /* Den Merker der Wiederholungsbremse mit wegraeumen. Sonst
             * schweigt die naechste Ursachenmeldung, weil sie "schon einmal
             * dagestanden hat" - in einer Datei, die es nicht mehr gibt. */
            @unlink($fb_p['datadir'] . '/letzte_meldung.json');
            fb_log('Protokoll geleert.');
            $fb_meldungen[] = fb_t('LOG.GELEERT');
        } else {
            $fb_fehler[] = sprintf(fb_t('LOG.NICHT_GELEERT'), $fb_p['log']);
        }
    }
}

/* ---------------- Test ---------------- */
if ($fb_post && isset($_POST['test'])) {
    $fb_testausgabe = fb_test_ausfuehren(
        is_string($_POST['test']) ? $_POST['test'] : '');
    $fb_tab = 'tab-test';
}

/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - samt Aktionstoken. Ohne ihn
 * stuenden nach dem Zurueckspielen alle Felder richtig, und das Plugin
 * kaeme trotzdem nicht an die Anlage; die Datei waere wertlos. Damit
 * traegt sie ein Geheimnis, und der Hinweis am Knopf sagt das.
 *
 * Der Datei wird ein lesbarer Kopf vorangestellt: von welchem Plugin, von
 * wann, von welcher Fassung - und der Satz, dass sie ein Geheimnis
 * enthaelt. Bis 0.12.6 stand das nur in der Oberflaeche, nicht in der
 * Datei, die der Anwender weiterreicht. Die Schluessel beginnen mit einem
 * Unterstrich, und fb_sicherung_lesen() ueberspringt genau diese - sonst
 * waere die eigene Sicherung beim Zurueckspielen "fremd". */
if ($fb_post && isset($_POST['fb_sichern'])) {
    /* 0.12.32: der Kopf traegt _plugin und _fassung (gemeinsames Sicherungsmodul); die Fassung kommt aus
     * der Plugin-Datenbank bzw. der plugin.cfg - keine fuenfte Stelle im Code neben plugin.cfg,
     * release.cfg, prerelease.cfg und der README, die Werkzeuge/fassung_setzen.py pflegt. */
    $fb_aus = fb_sicherung_bauen();
    /* X-3 (Verbesserungsbau 01.10.2026): wuerde das eigene Zurueckspielen
     * diese Datei abweisen, sagt es der Kopf "_warnung" - nur NAMEN, nie
     * Werte. Die Sicherung wird trotzdem vollstaendig geliefert (Bauart EVCC,
     * Entscheidung 13). "_" am Anfang: fb_sicherung_lesen() ueberspringt ihn. */
    $fb_alt_s = fb_rueckspiel_altwerte($fb_aus);
    if ($fb_alt_s) {
        $fb_aus = array_merge(array_slice($fb_aus, 0, 4, true),
            array('_warnung' => sprintf(fb_klartext('EINST.SICH_WARN_KOPF'), implode(', ', $fb_alt_s))),
            array_slice($fb_aus, 3, null, true));
    }
    $fb_js = json_encode($fb_aus,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($fb_js !== false) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="beschattung_fensterbilanz_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $fb_js;
        exit;
    }
    $fb_fehler[] = fb_t('EINST.SICH_SCHREIBFEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * DIESER HANDLER STAND BIS 0.12.6 HINTER DEM BLOCK, DER DIE ANZEIGEWERTE
 * HOLT. Das war an drei Stellen falsch, alle drei ueber HTTP gemessen:
 *
 *   1. Die Seite zeigte danach den ALTEN Stand. In der Datei stand
 *      albedo=66 und das Fenster der Anlage B, im Formular albedo=20 und
 *      das Fenster der Anlage A - darueber die Meldung "Einstellungen
 *      zurueckgespielt". Auf einem frischen zweiten LoxBerry heisst das:
 *      25 wiederhergestellte Fenster, und die Tabelle ist leer.
 *   2. Das Formularmerkmal blieb das alte. Es haengt per HMAC am
 *      Aktionstoken, und genau das hat sich gerade geaendert; der naechste
 *      Klick wurde als fremdes Formular abgewiesen - gemessen.
 *   3. Es wurde nicht neu gerechnet. Bis zum naechsten Cron-Lauf stand in
 *      stand.json das Urteil der alten Fensterliste.
 *
 * 0.12.33: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang(), Modul 1.1.0, Entscheidung des
 * Hausherrn 12.11.2026) - in jeder Linie gleich: zuerst der Haken zurueck_ok (ohne ihn wird nichts gelesen und
 * nichts geaendert), dann is_uploaded_file() (sonst liesse sich jede Datei des Servers unterschieben) und die
 * Groessengrenze des Moduls; erst danach wird die Datei gelesen. */
if ($fb_post && isset($_POST['fb_zurueck'])) {
    $fb_tab = 'tab-settings';
    list($fb_s_inhalt, $fb_ab) = sicherung_eingang(fb_sicherung_beschreibung(), $_POST, $_FILES, 'fb_sicherung');
    if ($fb_ab !== null) {
        $fb_m = sicherung_meldungen(fb_sicherung_beschreibung(), $fb_ab);
        foreach ($fb_m['fehler'] as $fb_x) { $fb_fehler[] = $fb_x; }
    } else {
        /* 0.12.32: das gemeinsame Sicherungsmodul (sicherung_zurueckspielen()) liest UNTER DER SPERRE,
         * prueft, verwirft Unbekanntes mit Namen, laesst leere Werte den bisherigen stehen (auch das
         * Wortzeichen, C1) und aendert bei einer Beanstandung GAR NICHTS - alle Beanstandungen, nicht nur
         * die erste. Die Schritte dieser Linie davor und danach stehen in den Rueckrufen, dieselben wie bis
         * 0.12.31: unter der Sperre durch fb_config_richten() (wie an den fuenf anderen schreibenden
         * Handlern), der verlassene Praefix wird vermerkt, danach Formularmerkmal, Abodatei,
         * Befehlsbruecke, Abraeumen und Neurechnen - und die Meldung sagt, was geschah (C6). */
        $fb_b = fb_sicherung_beschreibung();
        $fb_b['sperre'] = 'fb_config_sperre';
        $fb_b['freigeben'] = 'fb_config_freigeben';
        $fb_b['jetzt'] = 'fb_config';
        $fb_b['vorbereiten'] = function ($neu, $vorher) {
            /* 0.12.22: Herkunft der Sprechtoken und der Vermerk ansage_aus_datei kommen nie aus der Datei. */
            $j = fb_ansage_cfg();
            $neu['ansage_token_herkunft'] = isset($j['ansage_token_herkunft']) && is_array($j['ansage_token_herkunft'])
                ? $j['ansage_token_herkunft'] : array();
            $neu['ansage_aus_datei'] = 1;
            $neu = fb_config_richten($neu);
            /* T1-A: wechselt der Praefix bei eingeschaltetem MQTT, wird der verlassene vermerkt
             * (mqtt_praefix_alt, wie speichern_mqtt) - die Deinstallation leert ihn ein zweites Mal. */
            if (!empty($vorher['mqtt_ein']) && $neu['mqtt_topic'] !== (string) $vorher['mqtt_topic']) {
                $neu['mqtt_praefix_alt'] = (string) $vorher['mqtt_topic'];
            }
            return $neu;
        };
        // 0.12.41: die Werte einer Sicherung sind ausdruecklich - kein "Dateiwert behalten" (Regeln/05)
        $fb_b['speichern'] = function ($neu) { return fb_config_speichern($neu, false); };
        $fb_b['zweitschrift'] = function () { $p = fb_paths(); return array($p['config'], $p['sicherung']); };
        $fb_b['nachziehen'] = function ($neu, $vorher) use (&$fb_merkmal) {
            $h = array();
            /* Das Merkmal haengt am Aktionstoken und wechselt mit ihm - wortgleich zum Handler token_neu. */
            $fb_merkmal = fb_formtoken();
            /* Gruppe 36 (0.12.20, T1-A): Abodatei, Befehlsbruecke sofort schalten, bei Praefixwechsel bzw.
             * abgeschaltetem MQTT unter dem BISHERIGEN Praefix abraeumen. Ausserhalb der Sperre. */
            fb_abo_datei($neu['mqtt_topic'], true);
            list($brc, $bart, $baus) = fb_bruecke_schalten($neu);
            if ($bart === 'start') {
                $h[] = $brc === 0 ? fb_t('BEFEHL.M_EIN') : sprintf(fb_t('BEFEHL.M_START_FEHL'), $baus);
            } elseif ($bart === 'stop') {
                $h[] = $brc === 0 ? fb_t('BEFEHL.M_AUS') : sprintf(fb_t('BEFEHL.M_STOP_FEHL'), $baus);
            } elseif ($brc === 1) {
                $h[] = sprintf(fb_t('BEFEHL.M_START_FEHL'), $baus);
            }
            $p_alt = (string) $vorher['mqtt_topic'];
            if (!empty($vorher['mqtt_ein'])) {
                if ($neu['mqtt_topic'] !== $p_alt) {
                    $h[] = fb_mqtt_abraeumen($p_alt, $vorher, 'Zurueckspielen');
                } elseif (empty($neu['mqtt_ein'])) {
                    $h[] = fb_mqtt_abraeumen($p_alt, $vorher, 'Zurueckspielen, MQTT aus');
                }
            }
            /* Und der Dienst wird nachgezogen: sonst stuende bis zum naechsten Cron-Lauf das Urteil der
             * alten Fensterliste da. C6: gemeldet wird, was geschah (Code-Pruefer Nr. 8). */
            list($g_s, , $warum_s) = fb_lauf(true);
            $h[] = $g_s ? fb_t('EINST.SICH_GERECHNET') : fb_t('ALLG.NICHT_GERECHNET') . ' ' . fb_lauf_grund_text($warum_s);
            return $h;
        };
        $fb_b['log'] = function ($z) { fb_log($z); };
        $fb_r = sicherung_zurueckspielen($fb_b, $fb_s_inhalt);
        $fb_m = sicherung_meldungen($fb_b, $fb_r);
        foreach ($fb_m['fehler'] as $fb_x) { $fb_fehler[] = $fb_x; }
        foreach ($fb_m['hinweise'] as $fb_x) { $fb_meldungen[] = $fb_x; }
    }
}

/* ---------------- O1: nach jedem POST umleiten ----------------
 * Regeln/04 (Klasse 4): jeder POST-Handler endet mit 303, das Ergebnis reist
 * als Einmalmeldung (fb_einmal_schreiben()). Die Downloads (Vorlagen,
 * Auslese-Skript, Sicherung) liefern vorher selbst und enden mit exit. Laesst
 * sich die Einmalmeldung nicht schreiben, wird wie bis 0.12.10 gleich
 * angezeigt - lieber ein F5-Risiko als eine verschluckte Meldung. */
$fb_formwerte = array();
foreach (array('h_zeile', 'h_hoehe', 'h_fenster', 'h_vor', 'h_seit', 'h_breite', 'h_ersetzen') as $fb_fk) {
    if ($fb_rechner !== null && isset($_POST[$fb_fk]) && is_string($_POST[$fb_fk])) {
        $fb_formwerte[$fb_fk] = $_POST[$fb_fk];
    }
}
/* 0.12.41: Lade-Beanstandungen - angezeigte Werte uebernehmen, nur mit Haken (Entscheidung des Hausherrn 24.11.2026,
 * "Haken im gelben Kasten"); ohne ihn bleibt die Datei byte-gleich. Unter der Konfigurationssperre, geschrieben ohne
 * "Dateiwert behalten". $fb_post ist nach dem Wachposten nur bei gueltigem Merkmal gesetzt. */
if ($fb_post && sicherung_lade_eingang($_POST) !== '') {
    $fb_ladeb = fb_lade_b(false);
    if (sicherung_lade_eingang($_POST) !== 'ja') {
        $fb_fehler[] = sicherung_t('K_LADE_HAKEN_FEHLT', $fb_ladeb);
    } else {
        $fb_lsp = fb_config_sperre();
        $fb_ld = fb_lade_roh();
        $fb_lv = fb_lade_verwendet();
        $fb_un = array();
        if ($fb_ld !== null) {
            list($fb_lneu, $fb_un) = sicherung_lade_uebernehmen_stand($fb_ld, $fb_lv, sicherung_lade_beanstandungen($fb_ladeb, $fb_ld, $fb_lv));
            if ($fb_un && !fb_config_speichern($fb_lneu, false)) {
                $fb_fehler[] = fb_t('FEHLER.SPEICHERN');
                $fb_un = array();
            }
        }
        fb_config_freigeben($fb_lsp);
        if ($fb_un) {
            fb_log('Lade-Beanstandungen: angezeigte Werte uebernommen: ' . implode(', ', array_map('sicherung_name', $fb_un)));
            $fb_meldungen[] = sprintf(sicherung_t('K_LADE_UEBERNOMMEN', $fb_ladeb), implode(', ', $fb_un));
        }
    }
}
/* X-2: nur nach einer Beanstandung, nur das beanstandete Formular. */
$fb_eingaben = ($fb_post && $fb_eingaben_form !== '')
    ? fb_eingaben_sammeln($fb_eingaben_form, $fb_beanstandet) : null;
if ($fb_post_roh) {
    if (fb_einmal_schreiben(array('meldungen' => $fb_meldungen, 'fehler' => $fb_fehler,
            'hinweise' => $fb_hinweise, 'ergaenzt' => $fb_ergaenzt, 'ausgabe' => $fb_testausgabe,
            'rechner' => $fb_rechner, 'formular' => $fb_formwerte, 'eingaben' => $fb_eingaben))) {
        header('Location: index.php?form=' . rawurlencode(substr($fb_tab, 4)), true, 303);
        exit;
    }
    /* X-2: liess sich die Einmalmeldung nicht schreiben, wird gleich
     * angezeigt (siehe oben) - die Eingaben gelten dann fuer diese Seite. */
    if ($fb_eingaben !== null) { fb_eingaben_setzen($fb_eingaben); }
} else {
    schaubild_abruf($fb_sb, $fb_sb_felder);
    $fb_einmal = fb_einmal_lesen();
    if ($fb_einmal !== null) {
        $fb_meldungen = $fb_einmal['meldungen'];
        $fb_fehler = $fb_einmal['fehler'];
        $fb_hinweise = array_merge($fb_einmal['hinweise'], $fb_hinweise);
        $fb_ergaenzt = array_merge($fb_einmal['ergaenzt'], $fb_ergaenzt);
        $fb_testausgabe = $fb_einmal['ausgabe'];
        $fb_rechner = $fb_einmal['rechner'];
        $fb_formwerte = $fb_einmal['formular'];
        fb_eingaben_setzen($fb_einmal['eingaben']);   // X-2
    }
}

/* ================= Werte fuer die Anzeige ================= */
$fb_cfg = fb_config();
$fb_stand = fb_stand();
$fb_liste = fb_fenster();
$fb_mqtt = fb_mqtt_zustand();
$fb_messwerte = fb_messwerte();
$fb_logzeilen = fb_log_ende($fb_p['log'], 400);
$fb_grund_nr = fb_grund_nr();
$fb_vorschlag = fb_json_lesen($fb_p['datadir'] . '/vorschlag.json');
$fb_ohne_standort = (abs((float) $fb_cfg['breite']) < 0.001
                     && abs((float) $fb_cfg['laenge']) < 0.001);

$fb_rahmen = class_exists('LBWeb', false);


if ($fb_rahmen) {
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel(fb_t('ALLG.TITEL'), __DIR__), 'https://wiki.loxberry.de/', 'help.html');
}

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
/* Bedienelemente werden von jQuery Mobile umgebaut und bekommen einen eigenen
   Behaelter. Begrenzt man das Feld selbst, bleibt der Behaelter breit - man
   sieht ein schmales Feld in einem breiten weissen Kasten. Und beim
   Auswahlfeld liegt das unsichtbare <select> ueber dem Knopf und faengt die
   Klicks ab; wer es gestaltet, schiebt es weg. Deshalb wird ausschliesslich
   der Behaelter begrenzt. */
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
/* Eine Tabelle mit Eingabefeldern oder mit mehr als sechs Spalten kommt in
   einen eigenen Rollbehaelter. Ohne ihn ist auf einem schmalen Schirm die
   letzte Spalte unerreichbar - nicht bloss unbequem. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
/* EIN ROLLBALKEN, DER KLEBEN BLEIBT.
 *
 * Der eine am Tabellenende genuegt nicht: wer in Zeile 3 einer
 * dreissigzeiligen Tabelle arbeitet, musste ans Ende rollen, dort nach
 * rechts schieben und wieder nach oben - und das bei jeder Spalte neu.
 *
 * Ein Balken alle fuenf Zeilen waere der naheliegende Gedanke und
 * funktioniert nicht: er saesse INNERHALB des Rollbehaelters und wanderte
 * beim Schieben mit, liefe also genau dann aus dem Bild, wenn man ihn
 * braucht. Dieser hier klebt statt dessen am unteren Bildschirmrand,
 * solange die Tabelle zu sehen ist - erreichbar aus jeder Zeile.
 *
 * Er wird von fbRollbalken() mit der Tabelle gekoppelt und erscheint nur,
 * wenn es ueberhaupt etwas zu schieben gibt. */
.sm-rollen-unten {
  position: -webkit-sticky; position: sticky; bottom: 0; z-index: 5;
  overflow-x: auto; overflow-y: hidden;
  background: rgba(255,255,255,0.92);
  border-top: 1px solid rgba(0,0,0,0.12);
  margin: 0 0 10px 0;
}
.sm-rollen-unten > div { height: 1px; }

/* DER EIGENE ROLLBALKEN DES BEHAELTERS WIRD AUSGEBLENDET.
 *
 * Sonst stehen zwei uebereinander - einer vom Behaelter, einer vom
 * klebenden Balken. Geschoben wird weiterhin: mit dem Rad, mit dem Finger
 * und ueber den klebenden Balken. Nur der doppelte Strich ist weg. */
.sm-breit.sm-hat-balken { scrollbar-width: none; -ms-overflow-style: none; }
.sm-breit.sm-hat-balken::-webkit-scrollbar { width: 0; height: 0; }

/* DIE ERSTE SPALTE BLEIBT STEHEN.
 *
 * Beim Schieben nach rechts verschwindet sonst die Zeilennummer - und
 * damit die einzige Angabe, an der man erkennt, welches Fenster man
 * gerade bearbeitet. Eine zweite Nummernspalte am Ende waere die
 * Notloesung; eine stehenbleibende erste Spalte ist die richtige.
 *
 * Der Hintergrund muss deckend sein, sonst scheint der Text der
 * Nachbarspalten beim Schieben durch. */
.sm-breit .sm-tbl th:first-child,
.sm-breit .sm-tbl td:first-child {
  position: -webkit-sticky; position: sticky; left: 0; z-index: 3;
  background: #fff;
  box-shadow: 1px 0 0 rgba(0,0,0,0.10);
}
.sm-breit .sm-tbl th:first-child { z-index: 4; background: #eef3e6; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; white-space: pre-wrap; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
/* LoxBerry bringt jQuery Mobile mit. Das formatiert JEDES <button> mit eigenem
   Hintergrund UND eigenen Hover-Regeln. Ohne !important steht weisse Schrift
   auf hellgrauem Grund - und beim Ueberfahren weiss auf weiss. Die
   Hover-Farben unten sind kein Feinschliff, sondern Pflicht: fehlen sie, kommt
   der Hover-Zustand vom Rahmen und ist unlesbar. */
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
/* Statuskacheln — bewusst ein anderer Name als sm-knopfreihe.
   Beide zu verwechseln hat am 26.07.2026 die Statusanzeige zerlegt. */
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }

.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
/* Eigene Hover- und Fokusfarben je Gruppe - sonst uebernimmt der Rahmen. */
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
/* Reiterinhalte: nur der aktive ist sichtbar.
   Ohne diese zwei Zeilen stehen alle fuenf Reiter untereinander.
   MIT ihnen und OHNE serverseitiges sm-active ist die Seite dagegen
   vollstaendig leer, sobald das Skript nicht laeuft. Die Klasse gehoert
   deshalb schon ins ausgelieferte HTML, siehe die Reiterleiste unten. */
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
/* Eigene Zutat (X-2, Verbesserungsbau 01.10.2026), nicht aus der Vorlage:
   das beanstandete Feld nach einer Rueckgabe der Eingaben. */
.sm-wrap .sm-beanstandet { outline: 2px solid #b00000; outline-offset: 1px; background: #fff5f5; }
.sm-aus { color: #b00000; font-weight: 700; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. Die Raute im SVG wird
   als %23 geschrieben: eine rohe Raute beendet in einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* Nachgetragene Definition: benutzt, aber in der Vorlage nicht gesetzt -
   wortgleich aus der Referenzimplementierung uebernommen. */
.sm-log { background: #1e1e1e; color: #ddd; font-family: monospace; font-size: 0.82em;
  padding: 10px; border-radius: 6px; max-height: 460px; overflow: auto; white-space: pre-wrap; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 12 FB (0.12.16): Abschnitte, Schritte und Hinweise je Baustein-Liste. */
.sm-wrap h4.sm-h4 { color: #4f7d17; font-size: 0.98em; font-weight: 700; margin: 22px 0 4px;
    padding-top: 10px; border-top: 1px solid #e0e0e0; }
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
</style>
<script>
/* Jeder breiten Tabelle einen Rollbalken NACH OBEN geben.
 *
 * Angehaengt wird nur dort, wo wirklich mehr Inhalt als Platz ist -
 * ein Balken ueber einer Tabelle, die ohnehin passt, waere Zierde. Die
 * Breite wird bei jeder Groessenaenderung neu genommen, sonst stimmt sie
 * nach dem Drehen eines Tablets nicht mehr. */
function fbRollbalken() {
  var kaesten = document.querySelectorAll('.sm-breit');
  for (var i = 0; i < kaesten.length; i++) {
    var kasten = kaesten[i];
    var bar = kasten.nextElementSibling;
    var neu = false;
    if (!bar || bar.className !== 'sm-rollen-unten') {
      bar = document.createElement('div');
      bar.className = 'sm-rollen-unten';
      bar.appendChild(document.createElement('div'));
      neu = true;
    }
    if (kasten.scrollWidth <= kasten.clientWidth + 1) {
      if (!neu && bar.parentNode) { bar.parentNode.removeChild(bar); }
      kasten.className = kasten.className.replace(' sm-hat-balken', '');
      continue;
    }
    bar.firstChild.style.width = kasten.scrollWidth + 'px';
    /* Erst jetzt den eigenen Rollbalken des Behaelters ausblenden - vorher
     * waere die Tabelle ohne Bedienung, falls dieses Skript nicht laeuft. */
    if (kasten.className.indexOf('sm-hat-balken') < 0) {
      kasten.className += ' sm-hat-balken';
    }
    if (neu) {
      /* Hinter den Behaelter, nicht davor: nur so kann er unten kleben
       * bleiben, solange die Tabelle im Bild ist. */
      kasten.parentNode.insertBefore(bar, kasten.nextSibling);
      (function (o, k) {
        var sperre = false;
        o.addEventListener('scroll', function () {
          if (sperre) { return; } sperre = true; k.scrollLeft = o.scrollLeft; sperre = false;
        });
        k.addEventListener('scroll', function () {
          if (sperre) { return; } sperre = true; o.scrollLeft = k.scrollLeft; sperre = false;
        });
      })(bar, kasten);
    }
  }
}
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', fbRollbalken);
} else { fbRollbalken(); }
window.addEventListener('resize', fbRollbalken);
</script>

<div class="sm-wrap">

<?php if (fb_sprache_fehlt()) { ?>
<!-- Bewusst fest im Quelltext: wenn diese Meldung noetig ist, kann fb_t()
     nichts uebersetzen. -->
<div class="sm-warnung"><b>Die Sprachdateien wurden nicht gefunden.</b>
  Unten stehen deshalb nur die Schl&uuml;ssel statt der Texte. Erwartet werden sie unter
  <span class="sm-mono">&lt;LoxBerry&gt;/templates/plugins/<?= fb_e($fb_p['plugin']) ?>/lang/</span>.
  Meist hilft ein erneutes Installieren des Plugins.</div>
<?php } ?>

<?php if ($fb_meldungen) { ?>
<div class="sm-hinweis"><?= implode('<br>', array_map('fb_e', $fb_meldungen)) ?></div>
<?php } ?>
<?php if ($fb_fehler) { ?>
<div class="sm-warnung"><b><?= fb_e(fb_t('ALLG.BEANSTANDUNG')) ?></b><br><?= implode('<br>', array_map('fb_e', $fb_fehler)) ?></div>
<?php } ?>
<?php if ($fb_hinweise) { ?>
<div class="sm-warnung"><?= implode('<br>', array_map('fb_e', $fb_hinweise)) ?></div>
<?php } ?>
<?php if ($fb_ergaenzt) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('ALLG.ERGAENZT'), fb_e(implode(', ', $fb_ergaenzt))) ?></div>
<?php } ?>
<?php /* 0.12.41: Lade-Beanstandungen (Regeln/05) - gelber Kasten; einmal je Aenderung ins Protokoll. */
$fb_lade = fb_lade_beanstandungen();
fb_lade_melden($fb_lade); ?>

<?= sicherung_lade_kasten(fb_lade_b(true), isset($fb_lade) ? $fb_lade : fb_lade_beanstandungen(),
        '<input data-role="none" type="hidden" name="fmt" value="' . fb_e($fb_merkmal) . '"><input data-role="none" type="hidden" name="activetab" value="' . fb_e($fb_tab) . '">') ?>
<div class="sm-kacheln">
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.LETZTER_LAUF')) ?>
    <b class="<?= fb_alter() >= 0 && fb_alter() < 900 ? 'sm-an' : 'sm-aus' ?>"><?= fb_alter() < 0 ? '&ndash;' : (int) floor(fb_alter() / 60) ?></b>
    <span class="sm-hilfe"><?= fb_alter() < 0 ? fb_e(fb_stand_voraus($fb_stand) > 0 ? sprintf(fb_t('ALLG.ZUKUNFT'), fb_stand_voraus($fb_stand)) : fb_t('ALLG.NIE')) : fb_e(fb_t('ALLG.MINUTEN_HER')) ?></span>
  </div>
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.FENSTER')) ?>
    <b><?= count($fb_liste) ?></b>
    <span class="sm-hilfe"><?= fb_e(fb_t('ALLG.EINGERICHTET')) ?></span>
  </div>
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.BESCHATTEN')) ?>
    <b><?= isset($fb_stand['beschatten_anzahl']) ? (int) $fb_stand['beschatten_anzahl'] : 0 ?></b>
    <span class="sm-hilfe"><?= fb_e(fb_t('ALLG.GERADE')) ?></span>
  </div>
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.SONNE')) ?>
    <b><?= isset($fb_stand['sonne_hoehe']) ? (int) round($fb_stand['sonne_hoehe']) : 0 ?>&deg;</b>
    <span class="sm-hilfe"><?= isset($fb_stand['sonne_azimut']) ? fb_e(sprintf(fb_t('ALLG.AZIMUT'), (int) round($fb_stand['sonne_azimut']))) : '&ndash;' ?></span>
  </div>
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.STRAHLUNG')) ?>
    <b><?= isset($fb_stand['strahlung']) && $fb_stand['strahlung'] >= 0 ? (int) round($fb_stand['strahlung']) : '&ndash;' ?></b>
    <span class="sm-hilfe">W/m&sup2;</span>
  </div>
  <div class="sm-kachel"><?= fb_e(fb_t('ALLG.SAISON')) ?>
    <b class="<?= isset($fb_stand['saison']) && (int) $fb_stand['saison'] < 0 ? 'sm-aus' : 'sm-an' ?>"><?= isset($fb_stand['saison']) ? (int) $fb_stand['saison'] : 0 ?></b>
    <span class="sm-hilfe"><?= fb_e(fb_t('ALLG.SAISON_HILFE')) ?></span>
  </div>
</div>

<!-- Reiterleiste: echte Links, JavaScript faengt den Klick ab. So bleibt jeder
     Reiter verlinkbar und die Seite ohne Skript bedienbar. Welcher Reiter
     offen ist, entscheidet der SERVER. Ausgeschrieben, nicht erzeugt. -->
<div class="sm-tabs">
	<a class="sm-tab<?= $fb_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?= fb_e(fb_t('REITER.EINSTELLUNGEN')) ?></a>
	<a class="sm-tab<?= $fb_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?= fb_e(fb_t('SCHAUBILD.REITER')) ?></a>
	<a class="sm-tab<?= $fb_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt">MQTT</a>
	<a class="sm-tab<?= $fb_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?= fb_e(fb_t('REITER.LOXONE')) ?></a>
	<a class="sm-tab<?= $fb_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?= fb_e(fb_t('REITER.TEST')) ?></a>
	<a class="sm-tab<?= $fb_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?= fb_e(fb_t('REITER.LOG')) ?></a>
</div>

<!-- ================= Reiter: Einstellungen ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= fb_t('EINST.WAS_IST_DAS') ?></div>
<?php /* Gruppe 36 (0.12.20, Regeln/04): EINE gesammelte Legende oben im Reiter - genau die Farben der
   Knoepfe dieses Reiters (lesen, technisch, schaltend). Bis 0.12.19 stand je Knopfreihe eine eigene. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= fb_t('LEGENDE.LESEN_PROJEKT') ?></span>
<span><i class="sm-punkt sm-b-lesen"></i> <?= fb_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= fb_t('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_SPEICHERN') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_PROJEKT') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.SICH_ZURUECK') ?></span>
</div>

<h2><?= fb_e(fb_t('EINST.H_LAGE')) ?></h2>
<div class="sm-step"><?= fb_t('EINST.LAGE_ERKLAERUNG') ?></div>

<?php if ($fb_ohne_standort) { ?>
<div class="sm-warnung"><?= fb_t('EINST.KEIN_STANDORT') ?></div>
<?php } ?>
<?php if (!empty($fb_stand['fehlend'])) { ?>
<div class="sm-warnung"><?= sprintf(fb_t('EINST.MESSWERTE_FEHLEN'),
      fb_e(implode(', ', $fb_stand['fehlend'])), (int) $fb_cfg['hoechstalter']) ?></div>
<?php } ?>

<?php if (!empty($fb_stand['fenster'])) { ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('TAB.KUERZEL')) ?></th><th><?= fb_e(fb_t('TAB.NAME')) ?></th>
    <th><?= fb_e(fb_t('TAB.URTEIL')) ?></th>
<?php if ((int) $fb_cfg['vorschau'] > 0) { ?>
    <th><?= fb_e(sprintf(fb_t('TAB.URTEIL30'), (int) round($fb_cfg['vorschau'] / 60))) ?></th>
<?php } ?>
    <th><?= fb_e(fb_t('TAB.BESCHATTEN')) ?></th>
    <th><?= fb_e(fb_t('TAB.GRUND')) ?></th><th><?= fb_e(fb_t('TAB.GLAS')) ?></th>
    <th><?= fb_e(fb_t('TAB.WATT')) ?></th><th><?= fb_e(fb_t('TAB.WH')) ?></th>
    <th><?= fb_e(fb_t('TAB.BEGRUENDUNG')) ?></th></tr>
<?php foreach ($fb_stand['fenster'] as $fb_nr => $fb_ee) { ?>
<tr>
  <td><span class="sm-mono"><?= fb_e($fb_ee['kuerzel']) ?></span></td>
  <td><?= fb_e($fb_ee['name']) ?></td>
  <td><b class="<?= (int) $fb_ee['urteil'] < 0 ? 'sm-aus' : 'sm-an' ?>"><?= (int) $fb_ee['urteil'] > 0 ? '+' : '' ?><?= (int) $fb_ee['urteil'] ?></b></td>
<?php if ((int) $fb_cfg['vorschau'] > 0) { ?>
  <td><?= isset($fb_ee['urteil30']) ? ((int) $fb_ee['urteil30'] > 0 ? '+' : '') . (int) $fb_ee['urteil30'] : '&ndash;' ?><?= !empty($fb_ee['beschatten30']) ? ' *' : '' ?></td>
<?php } ?>
  <td><?= $fb_ee['beschatten'] ? '<b class="sm-aus">' . fb_e(fb_t('ALLG.JA')) . '</b>' : fb_e(fb_t('ALLG.NEIN')) ?>
<?php if (!empty($fb_ee['blendung'])) { ?><br><span class="sm-hilfe"><?= fb_e(fb_t('TAB.BLENDET')) ?></span><?php } ?>
<?php if (!empty($fb_ee['daemmen'])) { ?><br><span class="sm-hilfe"><?= fb_e(fb_t('TAB.DAEMMT')) ?></span><?php } ?>
<?php if (isset($fb_ee['gefahren']) && (int) $fb_ee['gefahren'] === 0) { ?><br><span class="sm-aus"><?= fb_e(sprintf(fb_t('TAB.NICHT_GEFAHREN'), (int) $fb_ee['stellung'])) ?></span><?php } ?>
  </td>
  <td><?= fb_e(fb_t('GRUND.' . strtoupper($fb_ee['grund']))) ?>
      <br><span class="sm-hilfe"><?= (int) $fb_ee['grundnr'] ?></span></td>
  <td><?= (int) $fb_ee['glas'] ?></td>
  <td><?= (int) $fb_ee['watt'] ?></td>
  <td><?= isset($fb_ee['wh']) ? (int) $fb_ee['wh'] : 0 ?></td>
  <td><span class="sm-hilfe"><?= fb_e($fb_ee['begruendung']) ?></span></td>
</tr>
<?php } ?>
</table>
</div>
<?php } else { ?>
<div class="sm-hinweis"><?= fb_t('EINST.NOCH_NICHTS') ?></div>
<?php } ?>

<h2><?= fb_e(fb_t('EINST.H_ORT')) ?></h2>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-step"><?= fb_t('EINST.ORT_ERKLAERUNG') ?></div>
<?= fb_eingaben_hinweis('modell') ?>
<div class="sm-feld">
  <label for="fb_breite"><?= fb_e(fb_t('EINST.L_BREITE')) ?></label>
  <input data-role="none" type="text" id="fb_breite" name="breite" value="<?= fb_e(fb_eingabe('modell', 'breite', $fb_cfg['breite'])) ?>"<?= fb_markierung('modell', 'breite') ?>>
  <p class="sm-hilfe"><?= fb_t('EINST.H_BREITE') ?></p>
  <p class="sm-hilfe"><a href="<?= fb_e('https://mapatlas.eu/' . (fb_sprache() === 'de' ? 'de' : 'en') . '/tools/coordinates') ?>" target="_blank" rel="noopener"><?= fb_e(fb_t('EINST.KARTE')) ?></a>. <?= fb_e(fb_t('EINST.KARTE_ZUSAMMEN')) ?></p>
</div>
<div class="sm-feld">
  <label for="fb_laenge"><?= fb_e(fb_t('EINST.L_LAENGE')) ?></label>
  <input data-role="none" type="text" id="fb_laenge" name="laenge" value="<?= fb_e(fb_eingabe('modell', 'laenge', $fb_cfg['laenge'])) ?>"<?= fb_markierung('modell', 'laenge') ?>>
  <p class="sm-hilfe"><?= fb_t('EINST.H_ORT') ?></p>
</div>

<h2><?= fb_e(fb_t('EINST.H_MODELL')) ?></h2>
<div class="sm-step"><?= fb_t('EINST.MODELL_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label for="fb_tagesgrenze"><?= fb_e(fb_t('EINST.L_TAGESGRENZE')) ?></label>
  <input data-role="none" type="text" id="fb_tagesgrenze" name="tagesgrenze" value="<?= fb_e(fb_eingabe('modell', 'tagesgrenze', (int) $fb_cfg['tagesgrenze'])) ?>"<?= fb_markierung('modell', 'tagesgrenze') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('tagesgrenze')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_TAGESGRENZE') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_spreizung_tag"><?= fb_e(fb_t('EINST.L_SPREIZUNG_TAG')) ?></label>
  <input data-role="none" type="text" id="fb_spreizung_tag" name="spreizung_tag" value="<?= fb_e(fb_eingabe('modell', 'spreizung_tag', (int) $fb_cfg['spreizung_tag'])) ?>"<?= fb_markierung('modell', 'spreizung_tag') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('spreizung_tag')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_SPREIZUNG_TAG') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_spreizung_raum"><?= fb_e(fb_t('EINST.L_SPREIZUNG_RAUM')) ?></label>
  <input data-role="none" type="text" id="fb_spreizung_raum" name="spreizung_raum" value="<?= fb_e(fb_eingabe('modell', 'spreizung_raum', (int) $fb_cfg['spreizung_raum'])) ?>"<?= fb_markierung('modell', 'spreizung_raum') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('spreizung_raum')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_SPREIZUNG') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_gewicht_raum"><?= fb_e(fb_t('EINST.L_GEWICHT_RAUM')) ?></label>
  <input data-role="none" type="text" id="fb_gewicht_raum" name="gewicht_raum" value="<?= fb_e(fb_eingabe('modell', 'gewicht_raum', (int) $fb_cfg['gewicht_raum'])) ?>"<?= fb_markierung('modell', 'gewicht_raum') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('gewicht_raum')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_GEWICHT_RAUM') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_gewicht_tag"><?= fb_e(fb_t('EINST.L_GEWICHT_TAG')) ?></label>
  <input data-role="none" type="text" id="fb_gewicht_tag" name="gewicht_tag" value="<?= fb_e(fb_eingabe('modell', 'gewicht_tag', (int) $fb_cfg['gewicht_tag'])) ?>"<?= fb_markierung('modell', 'gewicht_tag') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('gewicht_tag')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_GEWICHTE') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_schwelle_ein"><?= fb_e(fb_t('EINST.L_SCHWELLE_EIN')) ?></label>
  <input data-role="none" type="text" id="fb_schwelle_ein" name="schwelle_ein" value="<?= fb_e(fb_eingabe('modell', 'schwelle_ein', (int) $fb_cfg['schwelle_ein'])) ?>"<?= fb_markierung('modell', 'schwelle_ein') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('schwelle_ein')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_SCHWELLE_EIN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_schwelle_aus"><?= fb_e(fb_t('EINST.L_SCHWELLE_AUS')) ?></label>
  <input data-role="none" type="text" id="fb_schwelle_aus" name="schwelle_aus" value="<?= fb_e(fb_eingabe('modell', 'schwelle_aus', (int) $fb_cfg['schwelle_aus'])) ?>"<?= fb_markierung('modell', 'schwelle_aus') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('schwelle_aus')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_SCHWELLEN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_e_ref"><?= fb_e(fb_t('EINST.L_E_REF')) ?></label>
  <input data-role="none" type="text" id="fb_e_ref" name="e_ref" value="<?= fb_e(fb_eingabe('modell', 'e_ref', (int) $fb_cfg['e_ref'])) ?>"<?= fb_markierung('modell', 'e_ref') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('e_ref')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_E_REF') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_albedo"><?= fb_e(fb_t('EINST.L_ALBEDO')) ?></label>
  <input data-role="none" type="text" id="fb_albedo" name="albedo" value="<?= fb_e(fb_eingabe('modell', 'albedo', (int) $fb_cfg['albedo'])) ?>"<?= fb_markierung('modell', 'albedo') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('albedo')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_ALBEDO') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_iam"><?= fb_e(fb_t('EINST.L_IAM')) ?></label>
  <input data-role="none" type="text" id="fb_iam" name="iam_b0" value="<?= fb_e(fb_eingabe('modell', 'iam_b0', (int) $fb_cfg['iam_b0'])) ?>"<?= fb_markierung('modell', 'iam_b0') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('iam_b0')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_IAM') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_hoechstalter"><?= fb_e(fb_t('EINST.L_HOECHSTALTER')) ?></label>
  <input data-role="none" type="text" id="fb_hoechstalter" name="hoechstalter" value="<?= fb_e(fb_eingabe('modell', 'hoechstalter', (int) $fb_cfg['hoechstalter'])) ?>"<?= fb_markierung('modell', 'hoechstalter') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('hoechstalter')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_HOECHSTALTER') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_rechentakt"><?= fb_e(fb_t('EINST.L_RECHENTAKT')) ?></label>
  <input data-role="none" type="text" id="fb_rechentakt" name="rechentakt" value="<?= fb_e(fb_eingabe('modell', 'rechentakt', (int) $fb_cfg['rechentakt'])) ?>"<?= fb_markierung('modell', 'rechentakt') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('rechentakt')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_RECHENTAKT') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_glaettung"><?= fb_e(fb_t('EINST.L_GLAETTUNG')) ?></label>
  <input data-role="none" type="text" id="fb_glaettung" name="glaettung" value="<?= fb_e(fb_eingabe('modell', 'glaettung', (int) $fb_cfg['glaettung'])) ?>"<?= fb_markierung('modell', 'glaettung') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('glaettung')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_GLAETTUNG') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_himmel"><?= fb_e(fb_t('EINST.L_HIMMELSMODELL')) ?></label>
  <?php $fb_hm = fb_eingabe('modell', 'himmelsmodell', $fb_cfg['himmelsmodell']); ?>
  <select data-role="none" id="fb_himmel" name="himmelsmodell"<?= fb_markierung('modell', 'himmelsmodell') ?>>
    <option value="isotrop"<?= $fb_hm === 'isotrop' ? ' selected' : '' ?>><?= fb_e(fb_t('EINST.MODELL_ISOTROP')) ?></option>
    <option value="hdkr"<?= $fb_hm === 'hdkr' ? ' selected' : '' ?>><?= fb_e(fb_t('EINST.MODELL_HDKR')) ?></option>
  </select>
  <p class="sm-hilfe"><?= fb_t('EINST.H_HIMMELSMODELL') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_VORSCHAU')) ?></h3>
<div class="sm-feld">
  <label for="fb_vorschau"><?= fb_e(fb_t('EINST.L_VORSCHAU')) ?></label>
  <input data-role="none" type="text" id="fb_vorschau" name="vorschau" value="<?= fb_e(fb_eingabe('modell', 'vorschau', (int) $fb_cfg['vorschau'])) ?>"<?= fb_markierung('modell', 'vorschau') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('vorschau')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_VORSCHAU') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_BILANZ')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.BILANZ_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label for="fb_gewicht_bilanz"><?= fb_e(fb_t('EINST.L_GEWICHT_BILANZ')) ?></label>
  <input data-role="none" type="text" id="fb_gewicht_bilanz" name="gewicht_bilanz" value="<?= fb_e(fb_eingabe('modell', 'gewicht_bilanz', (int) $fb_cfg['gewicht_bilanz'])) ?>"<?= fb_markierung('modell', 'gewicht_bilanz') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('gewicht_bilanz')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_GEWICHT_BILANZ') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_bilanz_voll"><?= fb_e(fb_t('EINST.L_BILANZ_VOLL')) ?></label>
  <input data-role="none" type="text" id="fb_bilanz_voll" name="bilanz_voll_qm" value="<?= fb_e(fb_eingabe('modell', 'bilanz_voll_qm', (int) $fb_cfg['bilanz_voll_qm'])) ?>"<?= fb_markierung('modell', 'bilanz_voll_qm') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('bilanz_voll_qm')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_BILANZ_VOLL') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_raumflaeche_vorgabe"><?= fb_e(fb_t('EINST.L_RAUMFLAECHE_VORGABE')) ?></label>
  <input data-role="none" type="text" id="fb_raumflaeche_vorgabe" name="raumflaeche_vorgabe" value="<?= fb_e(fb_eingabe('modell', 'raumflaeche_vorgabe', (int) $fb_cfg['raumflaeche_vorgabe'])) ?>"<?= fb_markierung('modell', 'raumflaeche_vorgabe') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('raumflaeche_vorgabe')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_RAUMFLAECHE_VORGABE') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="lernen_ein" value="1"<?= fb_eingabe_an('modell', 'lernen_ein', $fb_cfg['lernen_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_LERNEN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_LERNEN') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_VORABEND')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.VORABEND_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label for="fb_gewicht_morgen"><?= fb_e(fb_t('EINST.L_GEWICHT_MORGEN')) ?></label>
  <input data-role="none" type="text" id="fb_gewicht_morgen" name="gewicht_morgen" value="<?= fb_e(fb_eingabe('modell', 'gewicht_morgen', (int) $fb_cfg['gewicht_morgen'])) ?>"<?= fb_markierung('modell', 'gewicht_morgen') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('gewicht_morgen')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_GEWICHT_MORGEN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_vorabend_ab"><?= fb_e(fb_t('EINST.L_VORABEND_AB')) ?></label>
  <input data-role="none" type="text" id="fb_vorabend_ab" name="vorabend_ab" value="<?= fb_e(fb_eingabe('modell', 'vorabend_ab', (int) $fb_cfg['vorabend_ab'])) ?>"<?= fb_markierung('modell', 'vorabend_ab') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('vorabend_ab')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_VORABEND_AB') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_DAEMMEN')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.DAEMMEN_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="daemmen_ein" value="1"<?= fb_eingabe_an('modell', 'daemmen_ein', $fb_cfg['daemmen_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_DAEMMEN_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_DAEMMEN_EIN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_daemm_grenze"><?= fb_e(fb_t('EINST.L_DAEMM_GRENZE')) ?></label>
  <input data-role="none" type="text" id="fb_daemm_grenze" name="daemm_grenze" value="<?= fb_e(fb_eingabe('modell', 'daemm_grenze', (int) $fb_cfg['daemm_grenze'])) ?>"<?= fb_markierung('modell', 'daemm_grenze') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('daemm_grenze')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_DAEMM_GRENZE') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_STELLUNG')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.STELLUNG_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="stellung_ein" value="1"<?= fb_eingabe_an('modell', 'stellung_ein', $fb_cfg['stellung_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_STELLUNG_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_STELLUNG_EIN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_stellung_zu"><?= fb_e(fb_t('EINST.L_STELLUNG_ZU')) ?></label>
  <input data-role="none" type="text" id="fb_stellung_zu" name="stellung_zu" value="<?= fb_e(fb_eingabe('modell', 'stellung_zu', (int) $fb_cfg['stellung_zu'])) ?>"<?= fb_markierung('modell', 'stellung_zu') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('stellung_zu')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_STELLUNG_ZU') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_stellung_frist"><?= fb_e(fb_t('EINST.L_STELLUNG_FRIST')) ?></label>
  <input data-role="none" type="text" id="fb_stellung_frist" name="stellung_frist" value="<?= fb_e(fb_eingabe('modell', 'stellung_frist', (int) $fb_cfg['stellung_frist'])) ?>"<?= fb_markierung('modell', 'stellung_frist') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('stellung_frist')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_STELLUNG_FRIST') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_BERICHT')) ?></h3>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="bericht_ein" value="1"<?= fb_eingabe_an('modell', 'bericht_ein', $fb_cfg['bericht_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_BERICHT_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_BERICHT') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_bericht_stunde"><?= fb_e(fb_t('EINST.L_BERICHT_STUNDE')) ?></label>
  <input data-role="none" type="text" id="fb_bericht_stunde" name="bericht_stunde" value="<?= fb_e(fb_eingabe('modell', 'bericht_stunde', (int) $fb_cfg['bericht_stunde'])) ?>"<?= fb_markierung('modell', 'bericht_stunde') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('bericht_stunde')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_BERICHT_STUNDE') ?></p>
</div>

<h3><?= fb_e(fb_t('EINST.H_PV')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.PV_ERKLAERUNG') ?></div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="pv_gegenprobe" value="1"<?= fb_eingabe_an('modell', 'pv_gegenprobe', $fb_cfg['pv_gegenprobe']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_PV_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_PV_GEGENPROBE') ?></p>
</div>
<?php /* 0.12.37 (Erweiterung E1): die PV-Prognose aus haus/pv, ab Werk aus. */ ?>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="pv_haus_ein" value="1"<?= fb_eingabe_an('modell', 'pv_haus_ein', $fb_cfg['pv_haus_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.L_PV_HAUS')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_PV_HAUS') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_pv_abweichung"><?= fb_e(fb_t('EINST.L_PV_ABWEICHUNG')) ?></label>
  <input data-role="none" type="text" id="fb_pv_abweichung" name="pv_abweichung" value="<?= fb_e(fb_eingabe('modell', 'pv_abweichung', (int) $fb_cfg['pv_abweichung'])) ?>"<?= fb_markierung('modell', 'pv_abweichung') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('pv_abweichung')) ?></span>
  <p class="sm-hilfe"><?= fb_t('EINST.H_PV_ABWEICHUNG') ?></p>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_modell" value="1"><?= fb_e(fb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<h2><?= fb_e(fb_t('EINST.H_FENSTER')) ?></h2>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-step"><?= fb_t('EINST.FENSTER_ERKLAERUNG') ?></div>
<?= fb_eingaben_hinweis('fenster') ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th>#</th><th><?= fb_e(fb_t('EINST.L_KUERZEL')) ?></th><th><?= fb_e(fb_t('EINST.L_NAME')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_AZIMUT')) ?></th><th><?= fb_e(fb_t('EINST.L_NEIGUNG')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_FLAECHE')) ?></th><th><?= fb_e(fb_t('EINST.L_GWERT')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_RAUM')) ?></th><th><?= fb_e(fb_t('EINST.L_TRAEGHEIT')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_HORIZONT')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_DACH')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_BLEND_HOEHE')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_AKTIV')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_LOESCHEN')) ?></th></tr>
<?php for ($fb_i = 0; $fb_i < FB_FENSTER; $fb_i++) { $f = $fb_cfg['fenster'][$fb_i]; ?>
<tr>
  <td><?= $fb_i + 1 ?></td>
<?php /* X-2 (Verbesserungsbau 01.10.2026): nach einer Beanstandung stehen
       die eingetippten Werte der ganzen Tabelle da, das beanstandete Feld ist
       markiert; sonst die gespeicherten. $fb_zw/$fb_zm/$fb_zh kuerzen nur ab. */
      $fb_zw = function ($feld, $gespeichert) use ($fb_i) { return fb_e(fb_eingabe('fenster', $feld . '.' . $fb_i, $gespeichert)); };
      $fb_zm = function ($feld) use ($fb_i) { return fb_markierung('fenster', $feld . '.' . $fb_i); };
      $fb_zh = function ($feld, $gespeichert) use ($fb_i) { return fb_eingabe_an('fenster', $feld . '.' . $fb_i, $gespeichert) ? ' checked' : ''; }; ?>
  <td><input data-role="none" type="text" size="8" name="f_kuerzel[<?= $fb_i ?>]" value="<?= $fb_zw('f_kuerzel', $f['kuerzel']) ?>"<?= $fb_zm('f_kuerzel') ?>></td>
  <td><input data-role="none" type="text" size="18" name="f_name[<?= $fb_i ?>]" value="<?= $fb_zw('f_name', $f['name']) ?>"<?= $fb_zm('f_name') ?>></td>
  <td><input data-role="none" type="text" size="4" name="f_azimut[<?= $fb_i ?>]" value="<?= $fb_zw('f_azimut', (int) $f['azimut']) ?>"<?= $fb_zm('f_azimut') ?>></td>
  <td><input data-role="none" type="text" size="3" name="f_neigung[<?= $fb_i ?>]" value="<?= $fb_zw('f_neigung', (int) $f['neigung']) ?>"<?= $fb_zm('f_neigung') ?>></td>
  <td><input data-role="none" type="text" size="4" name="f_flaeche[<?= $fb_i ?>]" value="<?= $fb_zw('f_flaeche', $f['flaeche']) ?>"<?= $fb_zm('f_flaeche') ?>></td>
  <td><input data-role="none" type="text" size="3" name="f_gwert[<?= $fb_i ?>]" value="<?= $fb_zw('f_gwert', (int) $f['gwert']) ?>"<?= $fb_zm('f_gwert') ?>></td>
  <td><input data-role="none" type="text" size="10" name="f_raum[<?= $fb_i ?>]" value="<?= $fb_zw('f_raum', $f['raum']) ?>"<?= $fb_zm('f_raum') ?>>
      <br><label class="sm-hilfe"><input data-role="none" type="checkbox" name="f_raumwerte[<?= $fb_i ?>]" value="1"<?= $fb_zh('f_raumwerte', $f['raumwerte']) ?>> <?= fb_e(fb_t('EINST.L_RAUMWERTE')) ?></label></td>
  <td><input data-role="none" type="text" size="3" name="f_traegheit[<?= $fb_i ?>]" value="<?= $fb_zw('f_traegheit', (int) $f['traegheit']) ?>"<?= $fb_zm('f_traegheit') ?>></td>
  <td><input data-role="none" type="text" size="20" name="f_horizont[<?= $fb_i ?>]" value="<?= $fb_zw('f_horizont', $f['horizont']) ?>"<?= $fb_zm('f_horizont') ?>></td>
  <td><input data-role="none" type="text" size="3" name="f_dach_t[<?= $fb_i ?>]" value="<?= $fb_zw('f_dach_t', (int) $f['dach_tiefe']) ?>"<?= $fb_zm('f_dach_t') ?>>
      <input data-role="none" type="text" size="3" name="f_dach_h[<?= $fb_i ?>]" value="<?= $fb_zw('f_dach_h', (int) $f['dach_hoehe']) ?>"<?= $fb_zm('f_dach_h') ?>>
      <input data-role="none" type="text" size="3" name="f_fh[<?= $fb_i ?>]" value="<?= $fb_zw('f_fh', (int) $f['fenster_hoehe']) ?>"<?= $fb_zm('f_fh') ?>></td>
  <td><input data-role="none" type="text" size="3" name="f_blend_h[<?= $fb_i ?>]" value="<?= $fb_zw('f_blend_h', (int) $f['blend_hoehe']) ?>"<?= $fb_zm('f_blend_h') ?>>
      <input data-role="none" type="text" size="3" name="f_blend_w[<?= $fb_i ?>]" value="<?= $fb_zw('f_blend_w', (int) $f['blend_winkel']) ?>"<?= $fb_zm('f_blend_w') ?>></td>
  <td><input data-role="none" type="checkbox" name="f_aktiv[<?= $fb_i ?>]" value="1"<?= $fb_zh('f_aktiv', $f['aktiv']) ?>>
      <br><label class="sm-hilfe"><input data-role="none" type="checkbox" name="f_daemmen[<?= $fb_i ?>]" value="1"<?= $fb_zh('f_daemmen', $f['daemmen']) ?>> <?= fb_e(fb_t('EINST.L_DAEMMEN')) ?></label></td>
  <td><?php if ($f['kuerzel'] !== '') { ?>
      <input data-role="none" type="checkbox" name="f_loeschen[<?= $fb_i ?>]" value="1">
      <?php } else { ?><span class="sm-hilfe">&ndash;</span><?php } ?></td>
</tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><a href="https://azimut.polka-umwelt.de/" target="_blank" rel="noopener"><?= fb_e(fb_t('EINST.AZIMUT_LINK')) ?></a>. <?= fb_e(fb_t('EINST.AZIMUT_UMRECHNEN')) ?></p>
<p class="sm-hilfe"><?= fb_t('EINST.FELDER_HILFE') ?></p>
<?php
/* DER HINWEIS AUF DIE VORGABEFLAECHE.
 *
 * Die Glasflaeche geht NICHT in das Urteil ein - deshalb faellt eine
 * vergessene Flaeche im Betrieb nie auf. Sie bestimmt aber jede Wattzahl,
 * jede Wattstunde und damit die gemessene Aufheizkonstante. Ein Haus voller
 * 1,5-Quadratmeter-Fenster liefert eine Konstante, die aussieht wie eine
 * Messung und keine ist. Deshalb steht der Hinweis hier und nicht nur in
 * der Hilfe: an der Stelle, an der man ihn beheben kann. */
$fb_ohne_flaeche = fb_flaeche_vorgabe($fb_cfg);
if ($fb_ohne_flaeche) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('EINST.FLAECHE_VORGABE'),
    count($fb_ohne_flaeche), fb_e(fb_liste_kurz($fb_ohne_flaeche))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_fenster" value="1"><?= fb_e(fb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<?php
/* Der Knopf steht in einem EIGENEN Formular - nicht im Fensterformular.
 * Sonst schickte er dessen Felder mit, und das Zusammenruecken traefe auf
 * Werte, die der Anwender vielleicht gerade halb geaendert hat. */
$fb_luecke_da = false;
$fb_gesehen_leer = false;
foreach ($fb_cfg['fenster'] as $fb_lf) {
    if ($fb_lf['kuerzel'] === '') { $fb_gesehen_leer = true; }
    elseif ($fb_gesehen_leer) { $fb_luecke_da = true; break; }
}
if ($fb_luecke_da) { ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-hinweis"><?= fb_t('EINST.LUECKEN_ERKLAERUNG') ?></div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="luecken_schliessen" value="1"><?= fb_e(fb_t('EINST.K_LUECKEN')) ?></button>
</div>
</form>
<?php } ?>

<?php
/* VIER ERKLAERUNGEN ZUM AUFKLAPPEN - UND SIE STEHEN AUSSERHALB DES
 * FORMULARS.
 *
 * Beim ersten Anlauf standen sie mittendrin, und darin steckt der
 * Horizontrechner mit seinem EIGENEN Formular. Verschachtelte Formulare
 * sind in HTML nicht erlaubt: der Browser schliesst das aeussere beim
 * inneren <form>, und der Speichern-Knopf der Fenstertabelle schickte
 * deren Felder danach nicht mehr mit. Gemeldet wurde das als "Haken
 * gesetzt, gespeichert, nichts passiert" - betroffen war aber JEDE
 * Aenderung an der Tabelle, nicht nur das Loeschen.
 *
 * Aufgefallen ist es keiner Pruefung, weil die Vollprobe das Formular
 * selbst zusammenbaut und abschickt. Sie kann alles messen - ausser der
 * Frage, ob ein Browser diese Felder ueberhaupt zusammen abschicken
 * WUERDE. Genau dafuer gibt es jetzt eine eigene Zeile. */ ?>
<?php
/* DREI ERKLAERUNGEN ZUM AUFKLAPPEN.
 *
 * Sie stehen hier und nicht in der Hilfeseite, weil man sie GENAU DANN
 * braucht, wenn man in der Zeile darueber eine Zahl eintragen soll -
 * und nicht in einem anderen Reiter. Aufgeklappt wird nur, was gerade
 * fehlt; zugeklappt kosten sie eine Zeile. */ ?>
<details><summary><?= fb_e(fb_t('EINST.W_GWERT')) ?></summary>
<div class="sm-step"><?= fb_t('EINST.W_GWERT_TEXT') ?></div>
</details>
<details<?= $fb_rechner !== null ? ' open' : '' ?>><summary><?= fb_e(fb_t('EINST.W_HORIZONT')) ?></summary>
<div class="sm-step"><?= fb_t('EINST.W_HORIZONT_TEXT') ?></div>

<h3><?= fb_e(fb_t('EINST.R_H')) ?></h3>
<div class="sm-step"><?= fb_t('EINST.R_ERKLAERUNG') ?></div>
<?php
$fb_r_alt = function ($name, $vorgabe) use ($fb_formwerte) {
    /* X-2: nach einer Beanstandung die eingetippte Eingabe. */
    return fb_eingabe('rechner', $name, isset($fb_formwerte[$name]) ? $fb_formwerte[$name] : $vorgabe);
};
$fb_r_liste = array();
foreach ($fb_cfg['fenster'] as $fb_ri => $fb_rf) {
    if ($fb_rf['kuerzel'] !== '') { $fb_r_liste[$fb_ri] = $fb_rf; }
}
if (!$fb_r_liste) { ?>
<div class="sm-hinweis"><?= fb_t('EINST.R_KEIN_FENSTER') ?></div>
<?php } else { ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<?= fb_eingaben_hinweis('rechner') ?>
<div class="sm-feld">
  <label for="fb_h_zeile"><?= fb_e(fb_t('EINST.R_L_ZEILE')) ?></label>
  <select data-role="none" id="fb_h_zeile" name="h_zeile"<?= fb_markierung('rechner', 'h_zeile') ?>>
<?php foreach ($fb_r_liste as $fb_ri => $fb_rf) { ?>
    <option value="<?= (int) $fb_ri ?>"<?= ((string) $fb_r_alt('h_zeile', '') !== '' && (int) $fb_r_alt('h_zeile', '') === (int) $fb_ri) ? ' selected' : '' ?>><?= fb_e(sprintf('%d. %s (%s, %d°)', $fb_ri + 1, $fb_rf['kuerzel'],
        $fb_rf['name'] !== '' ? $fb_rf['name'] : '-', (int) $fb_rf['azimut'])) ?></option>
<?php } ?>
  </select>
</div>
<div class="sm-feld">
  <label for="fb_h_hoehe"><?= fb_e(fb_t('EINST.R_L_HOEHE')) ?></label>
  <input data-role="none" type="text" id="fb_h_hoehe" name="h_hoehe"<?= fb_markierung('rechner', 'h_hoehe') ?> value="<?= fb_e($fb_r_alt('h_hoehe', '')) ?>">
</div>
<div class="sm-feld">
  <label for="fb_h_fenster"><?= fb_e(fb_t('EINST.R_L_FENSTER')) ?></label>
  <input data-role="none" type="text" id="fb_h_fenster" name="h_fenster"<?= fb_markierung('rechner', 'h_fenster') ?> value="<?= fb_e($fb_r_alt('h_fenster', '1.5')) ?>">
</div>
<div class="sm-feld">
  <label for="fb_h_vor"><?= fb_e(fb_t('EINST.R_L_VOR')) ?></label>
  <input data-role="none" type="text" id="fb_h_vor" name="h_vor"<?= fb_markierung('rechner', 'h_vor') ?> value="<?= fb_e($fb_r_alt('h_vor', '')) ?>">
</div>
<div class="sm-feld">
  <label for="fb_h_seit"><?= fb_e(fb_t('EINST.R_L_SEIT')) ?></label>
  <input data-role="none" type="text" id="fb_h_seit" name="h_seit"<?= fb_markierung('rechner', 'h_seit') ?> value="<?= fb_e($fb_r_alt('h_seit', '0')) ?>">
</div>
<div class="sm-feld">
  <label for="fb_h_breite"><?= fb_e(fb_t('EINST.R_L_BREITE')) ?></label>
  <input data-role="none" type="text" id="fb_h_breite" name="h_breite"<?= fb_markierung('rechner', 'h_breite') ?> value="<?= fb_e($fb_r_alt('h_breite', '')) ?>">
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="h_ersetzen" value="1"<?= fb_eingabe_an('rechner', 'h_ersetzen', !empty($fb_formwerte['h_ersetzen'])) ? ' checked' : '' ?>> <?= fb_e(fb_t('EINST.R_L_ERSETZEN')) ?></label>
</div>
<?php if ($fb_rechner !== null) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('EINST.R_ERGEBNIS'),
    fb_e($fb_rechner['kuerzel']),
    $fb_rechner['werte']['ueber'], $fb_rechner['werte']['weite_mitte'],
    $fb_rechner['werte']['hoehe_mitte'], $fb_rechner['werte']['hoehe_kante'],
    fb_e($fb_rechner['text'])) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="horizont_rechnen" value="1"><?= fb_e(fb_t('EINST.R_K_RECHNEN')) ?></button>
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="horizont_eintragen" value="1"><?= fb_e(fb_t('EINST.R_K_EINTRAGEN')) ?></button>
</div>
</form>
<?php } ?>
</details>
<details><summary><?= fb_e(fb_t('EINST.W_DACH')) ?></summary>
<div class="sm-step"><?= fb_t('EINST.W_DACH_TEXT') ?></div>
</details>
<details><summary><?= fb_e(fb_t('EINST.W_BLENDUNG')) ?></summary>
<div class="sm-step"><?= fb_t('EINST.W_BLENDUNG_TEXT') ?></div>
</details>
<details><summary><?= fb_e(fb_t('EINST.W_TRAEGHEIT')) ?></summary>
<div class="sm-step"><?= fb_t('EINST.W_TRAEGHEIT_TEXT') ?></div>
</details>

<h2><?= fb_e(fb_t('EINST.H_RAEUME')) ?></h2>
<div class="sm-step"><?= fb_t('EINST.RAEUME_ERKLAERUNG') ?></div>
<?php
/* Nur die Raeume, die auch benutzt werden - in der Reihenfolge, in der sie
 * in der Fenstertabelle zum ersten Mal vorkommen. Alphabetisch waere
 * ordentlicher und unbrauchbarer: man sucht den Raum dort, wo man ihn
 * eingetragen hat. */
$fb_raeume_benutzt = array();
foreach ($fb_cfg['fenster'] as $fb_ff) {
    if ($fb_ff['kuerzel'] === '' || $fb_ff['raum'] === '') { continue; }
    if (!isset($fb_raeume_benutzt[$fb_ff['raum']])) {
        $fb_raeume_benutzt[$fb_ff['raum']] = array();
    }
    $fb_raeume_benutzt[$fb_ff['raum']][] = $fb_ff['kuerzel'];
}
if (!$fb_raeume_benutzt) { ?>
<div class="sm-hinweis"><?= fb_t('EINST.RAEUME_KEINE') ?></div>
<?php } else { ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<?= fb_eingaben_hinweis('raeume') ?>
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('EINST.L_RAUM')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_RAUMFLAECHE')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_RAUM_FENSTER')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_RAUM_SCHWELLE')) ?></th></tr>
<?php foreach ($fb_raeume_benutzt as $fb_r => $fb_kk) {
    list($fb_qm, $fb_geschaetzt) = fb_raumflaeche($fb_cfg, $fb_r); ?>
<tr>
  <td><span class="sm-mono"><?= fb_e($fb_r) ?></span></td>
  <td><input data-role="none" type="text" size="5" name="r_qm[<?= fb_e($fb_r) ?>]"
             value="<?= fb_e(fb_eingabe('raeume', 'r_qm.' . $fb_r, $fb_geschaetzt ? '' : $fb_qm)) ?>"<?= fb_markierung('raeume', 'r_qm.' . $fb_r) ?>>
      <?php if ($fb_geschaetzt) { ?><span class="sm-hilfe"><?= sprintf(fb_e(fb_t('EINST.RAUM_GESCHAETZT')), $fb_qm) ?></span><?php } ?></td>
  <td class="sm-hilfe"><?= fb_e(fb_liste_kurz($fb_kk)) ?></td>
  <td class="sm-hilfe"><?= (int) round((float) $fb_cfg['bilanz_voll_qm'] * $fb_qm) ?> Wh</td>
</tr>
<?php } ?>
</table>
<p class="sm-hilfe"><?= fb_t('EINST.RAEUME_HILFE') ?></p>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_raeume" value="1"><?= fb_e(fb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>
<?php } ?>

<h2><?= fb_e(fb_t('EINST.H_BILD')) ?></h2>
<div class="sm-step"><?= fb_t('EINST.BILD_ERKLAERUNG') ?></div>
<?php if ($fb_ohne_standort) { ?>
<div class="sm-warnung"><?= fb_t('EINST.KEIN_STANDORT') ?></div>
<?php } elseif (!$fb_liste) { ?>
<div class="sm-hinweis"><?= fb_t('LOX.KEINE_FENSTER') ?></div>
<?php } else { ?>
<?php foreach ($fb_liste as $fb_nr => $fb_f) { ?>
<details>
  <summary><span class="sm-mono"><?= fb_e($fb_f['kuerzel']) ?></span>
    &mdash; <?= fb_e($fb_f['name'] !== '' ? $fb_f['name'] : fb_t('EINST.FENSTER')) ?>
    (<?= (int) $fb_f['azimut'] ?>&#176;<?= $fb_f['horizont'] !== '' ? '' : ', ' . fb_e(fb_t('EINST.OHNE_HORIZONT')) ?>)</summary>
  <div class="sm-breit"><?= fb_horizont_svg($fb_f, $fb_cfg) ?></div>
</details>
<?php } ?>
<p class="sm-hilfe"><?= fb_t('EINST.BILD_LEGENDE') ?></p>
<?php } ?>

<h2><?= fb_e(fb_t('PROJEKT.H')) ?></h2>
<div class="sm-step"><?= fb_t('PROJEKT.ERKLAERUNG') ?></div>
<?php
/* DIE GRENZEN STEHEN VOR DEM FORMULAR, NICHT IN DER FEHLERMELDUNG.
 *
 * PHP weist eine zu grosse Absendung ab, BEVOR eine Zeile dieses Plugins
 * laeuft. Wer die Grenzen erst hinterher erfaehrt, hat eine
 * Vier-Megabyte-Datei hochgeladen und danach gelesen, dass es nie haette
 * klappen koennen. Angezeigt wird deshalb vorher - und zwar mit der
 * Antwort auf die Frage, die zaehlt: reicht das fuer eine Projektdatei?
 *
 * Anheben kann das Plugin sie nicht: upload_max_filesize und post_max_size
 * sind PHP_INI_PERDIR, ini_set() gibt fuer beide false zurueck. */
$fb_gr = fb_grenzen();
$fb_dateien = fb_projekt_dateien();
$fb_ordner  = fb_projekt_ordner();
/* NICHT der erste der Suchliste - siehe fb_ablageordner(). */
list($fb_ablage, $fb_ablage_bleibt) = fb_ablageordner();
/* Drei Megabyte als Massstab: die kleinste .Loxone-Datei dieser Anlage ist
 * knapp darueber. Die Zahl ist GEWAEHLT und nicht gemessen - sie entscheidet
 * nur, ob gewarnt wird, nie, ob gelesen wird. */
$fb_reicht = $fb_gr['grenze'] >= 3 * 1048576;
?>
<div class="<?= $fb_reicht ? 'sm-hinweis' : 'sm-warnung' ?>">
<?= sprintf(fb_t($fb_reicht ? 'PROJEKT.GRENZEN_OK' : 'PROJEKT.GRENZEN_ENG'),
    fb_e($fb_gr['upload_max_filesize'][0]), fb_e($fb_gr['post_max_size'][0]),
    fb_e($fb_ablage)) ?>
</div>

<h3><?= fb_e(fb_t('PROJEKT.H_AUSZUG')) ?></h3>
<div class="sm-step"><?= fb_t('PROJEKT.AUSZUG_ERKLAERUNG') ?></div>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="auszug_skript" value="1"><?= fb_e(fb_t('PROJEKT.K_SKRIPT')) ?></button>
</div>
</form>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-feld">
  <label for="fb_auszug"><?= fb_e(fb_t('PROJEKT.L_AUSZUG')) ?></label>
  <textarea data-role="none" id="fb_auszug" name="auszug" rows="4" cols="80" spellcheck="false"></textarea>
  <p class="sm-hilfe"><?= fb_t('PROJEKT.H_AUSZUG_FELD') ?></p>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="auszug_lesen" value="1"><?= fb_e(fb_t('PROJEKT.K_AUSZUG')) ?></button>
</div>
</form>

<h3><?= fb_e(fb_t('PROJEKT.H_ORDNER')) ?></h3>
<div class="sm-step"><?= sprintf(fb_t('PROJEKT.ORDNER_ERKLAERUNG'), fb_e($fb_ablage)) ?></div>
<?php if (!$fb_ablage_bleibt) { ?>
<div class="sm-warnung"><?= sprintf(fb_t('PROJEKT.ORDNER_FLUECHTIG'), fb_e($fb_ablage)) ?></div>
<?php } ?>
<?php
/* EIN BEFEHL ZUM ABSCHREIBEN, mit dem Namen, unter dem der Anwender
 * gerade hier ist. Der LoxBerry-Dateimanager scheidet als Weg oft aus - er
 * haengt an denselben PHP-Grenzen wie jede andere Absendung -, und wer
 * dann "nehmen Sie halt scp" liest, sucht als naechstes die Adresse.
 *
 * HTTP_HOST ist eine Angabe des Browsers und wird deshalb wie jede fremde
 * Zeichenkette behandelt: nur Buchstaben, Ziffern, Punkt, Doppelpunkt und
 * Bindestrich bleiben stehen. */
$fb_host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])
           ? preg_replace('/[^A-Za-z0-9.:\-]/', '', $_SERVER['HTTP_HOST']) : '';
if ($fb_host === '') { $fb_host = 'loxberry'; }
$fb_host = preg_replace('/:\d+$/', '', $fb_host);
?>
<div class="sm-hinweis"><?= sprintf(fb_t('PROJEKT.ORDNER_BEFEHL'),
    fb_e($fb_host), fb_e($fb_ablage)) ?></div>
<p class="sm-hilfe"><?= sprintf(fb_t('PROJEKT.ORDNER_WURZELN'),
    fb_e(implode('   ', $fb_ordner))) ?></p>
<?php if (!$fb_dateien) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('PROJEKT.ORDNER_LEER'),
    fb_e(implode(', ', $fb_ordner))) ?></div>
<?php
/* WARUM NICHTS GEFUNDEN WURDE - je Ordner nachgesehen.
 *
 * "Es liegt nichts da" ist die eine moegliche Antwort. Die anderen sind:
 * den Ordner gibt es nicht, er ist fuer den Webserver nicht lesbar, oder er
 * ist voller Dateien mit anderer Endung. Ohne diese Auskunft raet man
 * herum - und genau das ist einmal passiert: die Datei lag nachweislich
 * da, und die Seite sagte nur, es liege nichts da. */
?>
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('PROJEKT.D_ORDNER')) ?></th><th><?= fb_e(fb_t('PROJEKT.D_LAGE')) ?></th>
    <th><?= fb_e(fb_t('PROJEKT.D_INHALT')) ?></th></tr>
<?php foreach ($fb_ordner as $fb_dn) {
    $fb_da = @is_dir($fb_dn);
    $fb_les = $fb_da ? @is_readable($fb_dn) : false;
    $fb_eintr = $fb_les ? @scandir($fb_dn) : false;
    $fb_anz = is_array($fb_eintr) ? max(0, count($fb_eintr) - 2) : -1;
    $fb_lox = 0;
    if (is_array($fb_eintr)) {
        foreach ($fb_eintr as $fb_en) {
            if (preg_match('/\.loxone$/i', $fb_en)) { $fb_lox++; }
        }
    }
    $fb_lage = !$fb_da ? fb_t('PROJEKT.D_FEHLT')
             : (!$fb_les ? fb_t('PROJEKT.D_GESPERRT')
             : ($fb_anz < 0 ? fb_t('PROJEKT.D_UNLESBAR') : fb_t('PROJEKT.D_OK'))); ?>
<tr>
  <td class="sm-mono"><?= fb_e($fb_dn) ?></td>
  <td><?= $fb_lage ?></td>
  <td class="sm-hilfe"><?= $fb_anz < 0 ? '&ndash;'
      : fb_e(sprintf(fb_t('PROJEKT.D_ZAHLEN'), $fb_anz, $fb_lox)) ?></td>
</tr>
<?php } ?>
</table>
<p class="sm-hilfe"><?= sprintf(fb_t('PROJEKT.D_FUSS'),
    fb_e(function_exists('posix_getpwuid') && function_exists('posix_geteuid')
         ? (string) @posix_getpwuid(@posix_geteuid())['name'] : '?')) ?></p>
<?php } else { ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-feld">
  <label for="fb_d_name"><?= fb_e(fb_t('PROJEKT.L_ORDNERDATEI')) ?></label>
  <select data-role="none" id="fb_d_name" name="d_name" onchange="fbOrdnerSetzen(this)">
<?php foreach ($fb_dateien as $fb_nr => $fb_dd) { ?>
    <option value="<?= fb_e($fb_dd['rel']) ?>" data-ordner="<?= (int) $fb_dd['ordner'] ?>"<?= $fb_nr === 0 ? ' selected' : '' ?>><?= fb_e(sprintf('%s  (%.1f MB, %s)',
        $fb_dd['pfad'], $fb_dd['groesse'] / 1048576.0,
        date('d.m.Y H:i', $fb_dd['zeit']))) ?></option>
<?php } ?>
  </select>
  <input data-role="none" type="hidden" id="fb_d_ordner" name="d_ordner" value="<?= (int) $fb_dateien[0]['ordner'] ?>">
  <p class="sm-hilfe"><?= sprintf(fb_t('PROJEKT.H_ORDNERDATEI'), count($fb_dateien)) ?></p>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="projekt_datei" value="1"><?= fb_e(fb_t('PROJEKT.K_ORDNER')) ?></button>
</div>
</form>
<script>
/* Die Ordnernummer wandert in ein verstecktes Feld mit. Sie kommt aus der
 * Liste, die der Server selbst gelesen hat, und wird dort auch wieder
 * dagegen gehalten - ohne dieses Skript stuende schlicht die Nummer der
 * zuerst angebotenen Datei darin, und der Server faende die gewaehlte
 * Datei im falschen Ordner nicht. Das ist die sichere Richtung. */
function fbOrdnerSetzen(sel) {
  var o = sel.options[sel.selectedIndex].getAttribute('data-ordner');
  document.getElementById('fb_d_ordner').value = o;
}
</script>
<?php } ?>

<h3><?= fb_e(fb_t('PROJEKT.H_ABSENDEN')) ?></h3>
<form action="index.php" method="post" enctype="multipart/form-data">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-feld">
  <label for="fb_projekt"><?= fb_e(fb_t('PROJEKT.L_DATEI')) ?></label>
  <input data-role="none" type="file" id="fb_projekt" name="projekt" accept=".Loxone,.loxone,.xml">
  <p class="sm-hilfe"><?= sprintf(fb_t('PROJEKT.H_DATEI'),
      fb_e($fb_gr['upload_max_filesize'][0]), fb_e($fb_gr['post_max_size'][0])) ?></p>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="projekt_lesen" value="1"><?= fb_e(fb_t('PROJEKT.K_LESEN')) ?></button>
</div>
</form>

<?php if (!empty($fb_vorschlag['liste'])) { ?>
<h3><?= fb_e(sprintf(fb_t('PROJEKT.H_VORSCHLAG'), count($fb_vorschlag['liste']))) ?></h3>
<?= fb_eingaben_hinweis('vorschlag') ?>
<?php /* 0.12.28 (Issue 1): je Zeile ein Haken "uebernehmen", ab Werk gesetzt,
       und der Typ des Bausteins wortgleich mit Loxone Config. Die Tabelle
       steht deshalb im Formular des Knopfes. */
$fb_typ_text = array('AutoJalousie' => 'PROJEKT.TYP_AUTOJALOUSIE',
    'Jalousiemotor' => 'PROJEKT.TYP_JALOUSIEMOTOR', 'ShadeRoof' => 'PROJEKT.TYP_SHADEROOF');
$fb_neig_vorgabe = (int) fb_fenster_vorgabe()['neigung']; ?>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<input data-role="none" type="hidden" name="p_auswahl" value="1">
<input data-role="none" type="hidden" name="p_zeit" value="<?= isset($fb_vorschlag['zeit']) ? (int) $fb_vorschlag['zeit'] : 0 ?>">
<p class="sm-hilfe"><?= fb_e(fb_t('PROJEKT.H_WAHL')) ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('PROJEKT.SP_WAHL')) ?></th><th><?= fb_e(fb_t('EINST.L_KUERZEL')) ?></th><th><?= fb_e(fb_t('EINST.L_AZIMUT')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_RAUM')) ?></th><th><?= fb_e(fb_t('PROJEKT.SP_BAUSTEIN')) ?></th><th><?= fb_e(fb_t('PROJEKT.SP_TYP')) ?></th></tr>
<?php foreach ($fb_vorschlag['liste'] as $fb_xi => $fb_x) {
    $fb_xt = (isset($fb_x['typ']) && isset($fb_typ_text[$fb_x['typ']])) ? $fb_x['typ'] : 'AutoJalousie';
    $fb_xh = '';
    if ($fb_xt === 'ShadeRoof') {
        $fb_xn = isset($fb_x['neigung_hinweis']) ? (string) $fb_x['neigung_hinweis'] : 'FEHLT';
        $fb_xr = isset($fb_x['tilt']) ? (string) $fb_x['tilt'] : '';
        if ($fb_xn === '' && isset($fb_x['neigung']) && $fb_x['neigung'] !== null) {
            $fb_xh = sprintf(fb_t('PROJEKT.NEIGUNG_GELESEN'), (int) $fb_x['neigung']);
        } elseif ($fb_xn === 'GERUNDET' && isset($fb_x['neigung']) && $fb_x['neigung'] !== null) {
            $fb_xh = sprintf(fb_t('PROJEKT.NEIGUNG_GERUNDET'), $fb_xr, (int) $fb_x['neigung']);
        } elseif ($fb_xn === 'BEREICH') {
            $fb_xh = sprintf(fb_t('PROJEKT.NEIGUNG_BEREICH'), $fb_xr, $fb_neig_vorgabe);
        } else {
            $fb_xh = sprintf(fb_t('PROJEKT.NEIGUNG_FEHLT'), $fb_neig_vorgabe);
        }
    } ?>
<tr><td><input data-role="none" type="checkbox" name="p_wahl[<?= (int) $fb_xi ?>]" value="1"<?= fb_eingabe_an('vorschlag', 'p_wahl.' . (int) $fb_xi, true) ? ' checked' : '' ?>></td>
    <td><span class="sm-mono"><?= fb_e($fb_x['kuerzel']) ?></span></td>
    <td><?= (int) $fb_x['azimut'] ?>&#176;<?= $fb_x['dirtol'] !== null ? ' &plusmn;' . (int) $fb_x['dirtol'] . '&#176;' : '' ?></td>
    <td><span class="sm-mono"><?= fb_e($fb_x['raum']) ?></span></td>
    <td><?= fb_e($fb_x['titel']) ?></td>
    <td><?= fb_e(fb_t($fb_typ_text[$fb_xt])) ?><?= $fb_xh !== '' ? '<br><span class="sm-hilfe">' . fb_e($fb_xh) . '</span>' : '' ?></td></tr>
<?php } ?>
</table>
</div>
<div class="sm-knopfreihe">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="projekt_uebernehmen" value="1"><?= fb_e(fb_t('PROJEKT.K_UEBERNEHMEN')) ?></button>
</div>
</form>
<?php } ?>


<?= fb_ansage_form_html('<input data-role="none" type="hidden" name="fmt" value="' . fb_e($fb_merkmal) . '"><input data-role="none" type="hidden" name="activetab" value="tab-settings">') ?>
<h2><?= fb_e(fb_t('EINST.H_SICHERUNG')) ?></h2>
<div class="sm-hinweis"><?= fb_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= fb_t('EINST.SICH_WARNUNG') ?></div>
<?php /* X-3 (Verbesserungsbau 01.10.2026): gespeicherte Werte, die das eigene
       Zurueckspielen abweisen wuerde - dieselbe Pruefung, nur Namen. */
$fb_alt_w = fb_rueckspiel_altwerte();
if ($fb_alt_w) { ?>
<div class="sm-warnung" id="fb_sich_altwerte"><?= sprintf(fb_t('EINST.SICH_ALTWERTE'), fb_e(implode(', ', $fb_alt_w))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="fb_sichern" value="1"><?= fb_e(fb_t('EINST.K_SICHERN')) ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <input data-role="none" type="file" name="fb_sicherung" accept=".json">
    <?= sicherung_haken_zeile(fb_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="fb_zurueck" value="1"><?= fb_e(fb_t('EINST.K_ZURUECK')) ?></button>
  </form>
</div>
</div>

<!-- ================= Reiter: Schaubild ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= fb_e(fb_t('SCHAUBILD.REITER')) ?></h2>
<?= schaubild_reiter_html($fb_sb, $fb_sb_felder) ?>
</div>

<!-- ================= Reiter: MQTT ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">
<h2>MQTT</h2>
<div class="sm-step"><?= fb_t('MQTT.ERKLAERUNG') ?></div>
<?php /* Gruppe 36 (0.12.20, Regeln/04): EINE gesammelte Legende oben im Reiter - genau die Farben der
   Knoepfe dieses Reiters (lesen, technisch, schaltend). Bis 0.12.19 stand je Knopfreihe eine eigene. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_SPEICHERN') ?></span>
</div>
<?php if (!$fb_mqtt['gefunden']) { ?>
<div class="sm-warnung"><?= fb_t('MQTT.NICHT_GEFUNDEN') ?></div>
<?php } elseif (!$fb_mqtt['autostart']) { ?>
<div class="sm-warnung"><?= fb_t('MQTT.KEIN_AUTOSTART') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('MQTT.LAEUFT'), fb_e((string) $fb_mqtt['udpport'])) ?></div>
<?php } ?>

<h3><?= fb_e(fb_t('MQTT.H_ABO')) ?></h3>
<?php if ((int) $fb_mqtt['fassung'] >= 2) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('MQTT.ABO_V2'), fb_e($fb_cfg['mqtt_topic'])) ?></div>
<?php } elseif ((int) $fb_mqtt['fassung'] === 1) { ?>
<div class="sm-warnung"><?= sprintf(fb_t('MQTT.ABO_V1'), fb_e($fb_cfg['mqtt_topic'])) ?></div>
<?php } else { ?>
<div class="sm-warnung"><?= sprintf(fb_t('MQTT.ABO_V1'), fb_e($fb_cfg['mqtt_topic'])) ?></div>
<div class="sm-hinweis"><?= sprintf(fb_t('MQTT.ABO_V2'), fb_e($fb_cfg['mqtt_topic'])) ?></div>
<div class="sm-hilfe"><?= fb_t('MQTT.ABO_UNBEKANNT') ?></div>
<?php } ?>

<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<?= fb_eingaben_hinweis('mqtt') ?>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="mqtt_ein" value="1"<?= fb_eingabe_an('mqtt', 'mqtt_ein', $fb_cfg['mqtt_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('MQTT.EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('EINST.H_MQTT_EIN') ?></p>
</div>
<div class="sm-feld">
  <label for="fb_thema"><?= fb_e(fb_t('MQTT.THEMA')) ?></label>
  <input data-role="none" type="text" id="fb_thema" name="mqtt_topic" value="<?= fb_e(fb_eingabe('mqtt', 'mqtt_topic', $fb_cfg['mqtt_topic'])) ?>"<?= fb_markierung('mqtt', 'mqtt_topic') ?>>
  <span class="sm-hilfe"><?= fb_e(fb_abwerk('mqtt_topic')) ?></span>
  <p class="sm-hilfe"><?= fb_t('MQTT.THEMA_HILFE') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="sonne_teilen" value="1"<?= fb_eingabe_an('mqtt', 'sonne_teilen', $fb_cfg['sonne_teilen']) ? ' checked' : '' ?>> <?= fb_e(fb_t('MQTT.S1_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('MQTT.S1_HILFE') ?></p>
</div>
<?php /* 0.12.37 (Erweiterung E2): Sonnenlast je Raum, ab Werk aus. */ ?>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="sonne_raeume_ein" value="1"<?= fb_eingabe_an('mqtt', 'sonne_raeume_ein', $fb_cfg['sonne_raeume_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('MQTT.S2_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('MQTT.S2_HILFE') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1"<?= fb_eingabe_an('mqtt', 'befehle_mqtt_ein', $fb_cfg['befehle_mqtt_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('MQTT.BEFEHLE_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('MQTT.BEFEHLE_HILFE') ?></p>
</div>
<?php /* Gruppe 36 (0.12.20, E-E10): der Schalter des HTTP-Endpunkts (Bestandsweg). */ ?>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="endpunkt_ein" value="1"<?= fb_eingabe_an('mqtt', 'endpunkt_ein', $fb_cfg['endpunkt_ein']) ? ' checked' : '' ?>> <?= fb_e(fb_t('MQTT.ENDPUNKT_EIN')) ?></label>
  <p class="sm-hilfe"><?= fb_t('MQTT.ENDPUNKT_HILFE') ?></p>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern_mqtt" value="1"><?= fb_e(fb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<?php /* Gruppe 3 / MQTT (0.12.19): die Lage der Befehlsbruecke - gemessen wie im Waechter (fb_bruecke_lage()). */
list($fb_bl_ok, $fb_bl_txt) = fb_bruecke_lage(); ?>
<div class="<?= $fb_bl_ok === true ? 'sm-hinweis' : ($fb_bl_ok === null ? 'sm-step' : 'sm-warnung') ?>" id="fb-bruecke-lage"><b><?= fb_e(fb_t('BEFEHL.T_H')) ?>:</b> <?= fb_e($fb_bl_txt) ?></div>

<h3><?= fb_e(fb_t('MQTT.H_THEMEN')) ?></h3>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('MQTT.SP_THEMA')) ?></th>
    <th><?= fb_e(fb_t('MQTT.SP_BEDEUTUNG')) ?></th>
    <th><?= fb_e(fb_t('MQTT.SP_RETAIN')) ?></th></tr>
<?php foreach (fb_mqtt_themen() as $fb_k => $fb_schl) {
    /* Dieselbe Funktion, die auch sendet - eine zweite Tabelle hier waere
     * eine zweite Wahrheit, und sie liefe beim naechsten neuen Thema
     * auseinander. Der Platzhalter <kuerzel> traegt keinen Schraegstrich
     * weniger als ein echtes Thema, fb_mqtt_retained() entscheidet also
     * auch fuer ihn richtig. */
    $fb_ret = fb_mqtt_retained($fb_k); ?>
<tr><td><span class="sm-mono"><?= fb_e($fb_cfg['mqtt_topic'] . '/' . $fb_k) ?></span></td>
    <td><?= fb_e(fb_t($fb_schl)) ?><?= in_array($fb_k, array('ok', 'herz', 'ts', 'status/ts'), true) ? ' <span class="sm-hilfe">(' . fb_e(fb_t('MQTT.BESTAND')) . ')</span>' : '' ?></td>
    <td><?= fb_e(fb_t($fb_ret ? 'MQTT.RETAIN_JA' : 'MQTT.RETAIN_NEIN')) ?></td></tr>
<?php } ?>
<tr><td colspan="3" class="sm-hilfe"><?= fb_t('MQTT.RETAIN_ERKLAERUNG') ?></td></tr>
</table>
</div>
<p class="sm-hilfe"><?= fb_e(fb_t('MQTT.BESTAND_H')) ?></p>
<p class="sm-hilfe"><?= fb_t('MQTT.KUERZEL_HILFE') ?></p>

<?php /* Sonne-1 (Verbesserungsbau 01.10.2026): die Haus-Themen - dieselbe
       Liste, die fb_sonne_nachrichten() sendet (fb_sonne_themen()). */ ?>
<h3><?= fb_e(fb_t('MQTT.S1_H')) ?></h3>
<div class="<?= !empty($fb_cfg['sonne_teilen']) ? 'sm-hinweis' : 'sm-step' ?>"><?= fb_t(!empty($fb_cfg['sonne_teilen'])
    ? (!empty($fb_cfg['mqtt_ein']) ? 'MQTT.S1_AN' : 'MQTT.S1_AN_OHNE_MQTT') : 'MQTT.S1_AUS') ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('MQTT.SP_THEMA')) ?></th>
    <th><?= fb_e(fb_t('MQTT.SP_BEDEUTUNG')) ?></th>
    <th><?= fb_e(fb_t('MQTT.SP_RETAIN')) ?></th></tr>
<?php foreach (fb_sonne_themen() as $fb_k => $fb_schl) { ?>
<tr><td><span class="sm-mono"><?= fb_e($fb_k) ?></span></td>
    <td><?= fb_t($fb_schl) ?></td>
    <td><?= fb_e(fb_t('MQTT.RETAIN_NEIN')) ?></td></tr>
<?php } ?>
</table>
</div>

<!-- Dieser Wert traegt Auszeichnung (<span class='sm-mono'>) und geht deshalb
     ROH hinaus. Durch fb_e() gejagt las der Bediener die Auszeichnung
     woertlich in der Ueberschrift - gemessen am gerenderten HTML. -->
<h3><?= fb_t('MQTT.H_GRUND') ?></h3>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('MQTT.SP_ZAHL')) ?></th><th><?= fb_e(fb_t('MQTT.SP_BEDEUTUNG')) ?></th></tr>
<?php foreach ($fb_grund_nr as $fb_g => $fb_n) { ?>
<tr><td><span class="sm-mono"><?= (int) $fb_n ?></span></td>
    <td><?= fb_e(fb_t('GRUND.' . strtoupper($fb_g))) ?></td></tr>
<?php } ?>
</table>
</div>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<h2><?= fb_e(fb_t('LOX.H')) ?></h2>
<?php /* Gruppe 36 (0.12.20, Regeln/04): EINE gesammelte Legende oben im Reiter - genau die Farben der
   Knoepfe dieses Reiters (lesen, technisch, schaltend). Bis 0.12.19 stand je Knopfreihe eine eigene. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?= fb_t('LEGENDE.TECHNIK_XML') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_TOKEN') ?></span>
</div>
<?php
/* Gruppe 3 / MQTT (0.12.19; Musterprojekt/entwurf_gruppe3_fb.txt 2.5 und 3.3, Nachtrag 2 Gruppe 1): MQTT ist der Weg
 * des Musterprojekts (Schritte 1-7); der bisherige HTTP-Weg steht unten zugeklappt unter "Bestehende Anlagen". Alle
 * Namen kommen aus derselben Rechnung wie das Senden (fb_mqtt_gateway_name(), fb_mqtt_themen()); Namenstabelle und
 * Hakenliste aus fb_mqtt_namen(), die Befehle aus fb_befehl_namen() (Bruecke: bin/befehle_zuordnung.php). */
$fb_eb_pf = (string) $fb_cfg['mqtt_topic'];
$fb_eb_gw = isset($fb_mqtt['fassung']) ? (int) $fb_mqtt['fassung'] : 0;
$fb_eb_nt = fb_mqtt_namen($fb_cfg);
$fb_eb_bef = fb_befehl_namen($fb_cfg);
list($fb_eb_bl, $fb_eb_bl_fehl) = fb_bruecke_liste(); ?>
<div class="sm-step" id="eb-mqtt">
<h3><?= fb_e(fb_t('LOX.MQ_S1_TITEL')) ?></h3>
<p class="sm-hilfe"><?= fb_e(fb_t('LOX.MQ_S1_TEXT')) ?></p>
<?php if (!empty($fb_cfg['mqtt_ein'])) { ?>
<p class="sm-hilfe" id="eb-mqtt-ein"><?= fb_e(sprintf(fb_t('LOX.MQ_S1_EIN'), $fb_eb_pf)) ?></p>
<?php } else { ?>
<div class="sm-warnung" id="eb-mqtt-aus"><b><?= fb_e(fb_t('LOX.MQ_S1_AUS')) ?></b></div>
<?php } ?>
</div>

<div class="sm-step" id="eb-gateway">
<h3><?= fb_e(fb_t('LOX.MQ_S2_TITEL')) ?></h3>
<?php if ($fb_eb_gw < 2) { ?>
<div class="sm-warnung"><?= sprintf(fb_t('LOX.S2_V1'), fb_e($fb_eb_pf)) ?></div>
<?php } ?>
<?php if ($fb_eb_gw <= 0 || $fb_eb_gw >= 2) {
    $fb_eb_haken = array();
    $fb_eb_seite = 0;
    foreach ($fb_eb_nt as $fb_e3) {
        if (!$fb_e3['haken']) { continue; }
        $fb_eb_haken[] = $fb_e3;
        if ($fb_e3['muster']) { $fb_eb_seite++; }
    } ?>
<p class="sm-hilfe" id="eb-v2"><?= sprintf(fb_t('LOX.S2_V2'), fb_e($fb_eb_pf)) ?></p>
<div class="sm-breit"><table class="sm-tbl" id="eb-hakenliste">
<tr><th>#</th><th><?= fb_e(fb_t('LOX.HAKEN_SP_THEMA')) ?></th><th><?= fb_e(fb_t('LOX.HAKEN_SP_NAME')) ?></th><th><?= fb_e(fb_t('LOX.HAKEN_SP_SEITE')) ?></th><th><?= fb_e(fb_t('LOX.HAKEN_SP_NC')) ?></th></tr>
<?php foreach ($fb_eb_haken as $fb_hi => $fb_h) { ?>
<tr><td><?= (int) $fb_hi + 1 ?></td><td><span class="sm-mono"><?= fb_e(fb_mqtt_thema($fb_eb_pf . '/' . $fb_h['thema'])) ?></span></td><td><span class="sm-mono"><?= fb_e($fb_h['name']) ?></span></td><td><?= $fb_h['muster'] ? fb_e(fb_t('LOX.HAKEN_JA')) : '&ndash;' ?></td><td><?= !empty($fb_h['noncached']) ? fb_e(fb_t('LOX.HAKEN_JA')) : '&ndash;' ?></td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= fb_e(sprintf(fb_t('LOX.HAKEN_ZAHL'), count($fb_eb_haken), $fb_eb_seite)) ?> <?= fb_e(fb_t('LOX.HAKEN_RESET')) ?></p>
<?php } ?>
<?php if ($fb_eb_gw <= 0) { ?>
<p class="sm-hilfe"><?= fb_t('MQTT.ABO_UNBEKANNT') ?></p>
<?php } ?>
<p class="sm-hilfe" id="eb-reconnect"><?= fb_e(fb_t('LOX.RECONNECT')) ?></p>
</div>

<?php /* Keine Importvorlage fuer die Werte (Entscheidung des Hausherrn 19.10.2026): je Zahl ein Virtueller Eingang,
   fuer die Texte ein Virtueller Texteingang, Name exakt (Kopierknopf). Der Kopierknopf braucht kein
   navigator.clipboard (LoxBerry laeuft ueber http, dort fehlt es): er markiert den Namen in einem Hilfsfeld und
   kopiert mit execCommand; geht beides nicht, steht danach der Name auf dem Knopf (Muster Bewaesserung 0.9.44). */ ?>
<div class="sm-step" id="eb-eingaenge">
<h3><?= fb_e(fb_t('LOX.MQ_S3_TITEL')) ?></h3>
<p class="sm-hilfe"><?= fb_e(fb_t('LOX.MQ_S3_TEXT')) ?></p>
<ul class="sm-hilfe">
<li><?= fb_e(fb_t('LOX.MQ_S3_DIGITAL')) ?></li>
<li><?= fb_e(fb_t('LOX.MQ_S3_RECHTE')) ?></li>
<li><?= fb_e(fb_t('LOX.MQ_S3_MUSTER')) ?></li>
<li><?= fb_e(fb_t('LOX.MQ_S3_FENSTER')) ?></li>
</ul>
<?php if (!$fb_liste) { ?>
<p class="sm-hilfe"><?= fb_e(fb_t('LOX.NT_KEIN_FENSTER')) ?></p>
<?php } ?>
<div class="sm-breit"><table class="sm-tbl" id="eb-namen">
<tr><th><?= fb_e(fb_t('LOX.NT_NAME')) ?></th><th><?= fb_e(fb_t('LOX.NT_BEDEUTUNG')) ?></th><th><?= fb_e(fb_t('LOX.NT_BEREICH')) ?></th><th><?= fb_e(fb_t('LOX.NT_ART')) ?></th></tr>
<?php foreach ($fb_eb_nt as $fb_ne) { if ($fb_ne['gruppe'] === 'bestand') { continue; } ?>
<tr><td style="white-space:nowrap"><span class="sm-mono"><?= fb_e($fb_ne['name']) ?></span> <button data-role="none" type="button" class="sm-kopier" data-name="<?= fb_e($fb_ne['name']) ?>" title="<?= fb_e(fb_t('LOX.NT_KOPIEREN')) ?>"><?= fb_e(fb_t('LOX.NT_KOPIEREN')) ?></button></td>
<td><?= $fb_ne['fenster'] !== '' ? fb_e($fb_ne['fenster']) . ': ' : '' ?><?= fb_e(fb_klartext($fb_ne['bedeutung'])) ?><?php if ($fb_ne['muster']) { ?> <span class="sm-hilfe">(<?= fb_e(fb_t('LOX.NT_SEITE')) ?>)</span><?php } ?></td>
<td class="sm-hilfe"><?= fb_e($fb_ne['bereich']) ?></td>
<td><?= fb_e(fb_t($fb_ne['art'] === 'text' ? 'LOX.NT_TEXT' : 'LOX.NT_ZAHL')) ?></td></tr>
<?php } ?>
</table></div>
<details>
<summary><?= fb_e(fb_t('LOX.NT_BESTAND_TITEL')) ?></summary>
<p class="sm-hilfe"><?= fb_e(fb_t('LOX.NT_BESTAND_TEXT')) ?></p>
<div class="sm-breit"><table class="sm-tbl" id="eb-namen-bestand">
<tr><th><?= fb_e(fb_t('LOX.NT_NAME')) ?></th><th><?= fb_e(fb_t('LOX.NT_BEDEUTUNG')) ?></th><th><?= fb_e(fb_t('LOX.NT_BEREICH')) ?></th></tr>
<?php foreach ($fb_eb_nt as $fb_ne) { if ($fb_ne['gruppe'] !== 'bestand') { continue; } ?>
<tr><td><span class="sm-mono"><?= fb_e($fb_ne['name']) ?></span></td><td><?= fb_e(fb_klartext($fb_ne['bedeutung'])) ?></td><td class="sm-hilfe"><?= fb_e($fb_ne['bereich']) ?></td></tr>
<?php } ?>
</table></div>
</details>
<script>
(function () {
  var knoepfe = document.querySelectorAll('#eb-namen button.sm-kopier');
  for (var i = 0; i < knoepfe.length; i++) {
    knoepfe[i].addEventListener('click', function () {
      var f = document.createElement('textarea');
      f.value = this.getAttribute('data-name');
      f.setAttribute('readonly', '');
      f.style.position = 'absolute'; f.style.left = '-9999px';
      document.body.appendChild(f);
      f.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      document.body.removeChild(f);
      this.textContent = ok ? '✓' : this.getAttribute('data-name');
    });
  }
})();
</script>
</div>

<?php /* Schritt 4: die Messwerte ueber die Befehlsbruecke (Entwurf fb 3.3, E13) - je Messwert dieser Einrichtung ein
   Befehl mit konkretem Namen; Spalte "Zuletzt eingetroffen" aus derselben Ablage wie der HTTP-Weg (messwerte.json):
   sie zeigt, was angenommen wurde, gleich auf welchem Weg. */ ?>
<div class="sm-step" id="eb-befehle">
<h3><?= fb_e(fb_t('BEFEHL.TITEL')) ?></h3>
<?php if ($fb_eb_bl === null) { ?>
<div class="sm-warnung"><?= fb_e(sprintf(fb_t('BEFEHL.NICHT_LADBAR'), $fb_eb_bl_fehl)) ?></div>
<?php } else {
    $fb_eb_bp = function_exists('bb_pfade') ? bb_pfade() : array();
    $fb_eb_port = $fb_eb_bp ? bb_broker($fb_eb_bp)['udpin'] : (!empty($fb_mqtt['udpport']) ? (int) $fb_mqtt['udpport'] : 11884); ?>
<p class="sm-hilfe"><?= fb_e(sprintf(fb_t('BEFEHL.TEXT'), (int) $fb_eb_port)) ?></p>
<div class="<?= !empty($fb_cfg['befehle_mqtt_ein']) ? 'sm-hinweis' : 'sm-warnung' ?>" id="eb-befehle-haken"><?= fb_e(fb_t(!empty($fb_cfg['befehle_mqtt_ein']) ? 'BEFEHL.HAKEN_AN' : 'BEFEHL.HAKEN_AUS')) ?></div>
<div class="sm-breit"><table class="sm-tbl" id="eb-befehlsliste">
<tr><th><?= fb_e(fb_t('BEFEHL.SP_TITEL')) ?></th><th><?= fb_e(fb_t('BEFEHL.SP_BEFEHL')) ?></th><th><?= fb_e(fb_t('BEFEHL.SP_BEDEUTUNG')) ?></th><th><?= fb_e(fb_t('LOX.SP_EINGETROFFEN')) ?></th></tr>
<?php foreach ($fb_eb_bef as $fb_eb_b) { $fb_eb_mw = $fb_eb_b['messwert']; ?>
<tr><td><?= fb_e($fb_eb_b['titel']) ?></td>
<td><span class="sm-mono"><?= fb_e('publish ' . $fb_eb_b['thema'] . ' ' . $fb_eb_b['format']) ?></span></td>
<td><?= fb_e(fb_klartext($fb_eb_b['kachel'])) ?><?= $fb_eb_b['pflicht'] ? '' : ' (' . fb_e(fb_t('LOX.OPTIONAL')) . ')' ?></td>
<td><?php if (isset($fb_messwerte[$fb_eb_mw]['t'])) {
        echo fb_e(sprintf(fb_t('LOX.VOR_SEKUNDEN'), max(0, time() - (int) $fb_messwerte[$fb_eb_mw]['t']),
             (string) $fb_messwerte[$fb_eb_mw]['v']));
    } else { echo '<b class="sm-aus">' . fb_e(fb_t('LOX.NIE_EINGETROFFEN')) . '</b>'; } ?></td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= fb_e(fb_t('BEFEHL.SPERRE')) ?></p>
<?php /* Gruppe 36 (0.12.20, T2-A): die Spalte zeigt die Konfigurationssicht; zeitweise Pflicht steht hier. */ ?>
<p class="sm-hilfe" id="eb-zeitweise"><?= fb_e(sprintf(fb_t('BEFEHL.ZEITWEISE'), (int) $fb_cfg['vorabend_ab'])) ?></p>
<p class="sm-hilfe"><?= sprintf(fb_t('BEFEHL.QUITTUNG_H'), fb_e($fb_eb_bl['lebenszeichen'])) ?></p>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="vq_mqtt"><?= fb_e(fb_t('BEFEHL.K_VORLAGE')) ?></button>
  </form>
</div>
<p class="sm-hilfe"><?= fb_t('BEFEHL.VORLAGE_H') ?></p>
<?php } ?>
</div>

<h3><?= fb_e(fb_t('LOX.H_AUSFALL')) ?></h3>
<div class="sm-step" id="eb-ausfall"><?= sprintf(fb_t('LOX.AUSFALL_TEXT'), fb_e(fb_mqtt_gateway_name('status/zaehler', $fb_cfg)), fb_e(fb_mqtt_gateway_name('status/ok', $fb_cfg))) ?></div>

<h3><?= fb_e(fb_t('LOX.H_BAUSTEINE')) ?></h3>
<?php /* Welle Bild 12 FB (0.12.16; Hausherr 11.10.2026: Vollausstattung, ein absoluter Laie soll das
       Maximum leicht uebernehmen koennen; Entwurf Welle 12 fb, Entscheidungen 1-16 wie empfohlen):
       drei Seiten aus dem LoxBerry-Plugins Musterprojekt, dort in Loxone Config gebaut und mit
       leitungen_setzen.py verbunden (Musterprojekt/baustein_listen.txt, Abschnitte "Fensterbilanz" 31,
       "Fensterbilanz Messwerte" 23, "Fensterbilanz Werte" 25 Zeilen, wortgleich mit dem Beispielfenster
       WZ/Wohnzimmer/wohnzimmer). Je Seite: Ueberschrift, Kasten "So uebernehmen Sie diese Seite",
       Tabelle (ein HTML-Wert je Sprache wie seit 0.12.15), Hinweise, auf der ersten Seite das
       Schaubild, Bild, Link - alle immer sichtbar. Bis 0.12.15 stand hier eine Tabelle mit 9 Zeilen.
       Gruppe 3 / MQTT (0.12.19): die Tabellen wortgleich zur Liste vom 19.10.2026 (33, 27, 25 Zeilen; Gateway-Namen
       statt FB_-Titel, Befehle am Ausgang "LoxBerry MQTT-Gateway"); Kaesten und Hinweise auf den MQTT-Weg (Entwurf
       fb 2.5 S6); BAUSTEINE_HERZ entfaellt mit #3, SEITE2_S7 und SEITE2_N4 neu. */
$fb_bs_seiten = array(
    array('kopf' => 'LOX.SEITE1_H', 'seite' => 'Fensterbilanz', 'bild' => 'einbindung_loxone.png', 'tabelle' => 'LOX.BAUSTEINE',
          'schaubild' => true,
          'schritte' => array('LOX.SEITE1_S1', 'LOX.SEITE1_S2', 'LOX.SEITE1_S3', 'LOX.SEITE1_S4', 'LOX.SEITE1_S5', 'LOX.SEITE1_S6', 'LOX.SEITE1_S7', 'LOX.SEITE1_S8', 'LOX.SEITE1_S9', 'LOX.SEITE1_S10'),
          'hinweise' => array('LOX.BAUSTEINE_ERL', 'LOX.SEITE1_N1', 'LOX.SEITE1_N2', 'LOX.SEITE1_N3', 'LOX.SEITE1_N4', 'LOX.SEITE1_N5')),
    array('kopf' => 'LOX.SEITE2_H', 'seite' => 'Fensterbilanz Messwerte', 'bild' => 'einbindung_loxone_messwerte.png', 'tabelle' => 'LOX.BAUSTEINE_MESSWERTE',
          'schaubild' => false,
          'schritte' => array('LOX.SEITE2_S1', 'LOX.SEITE2_S2', 'LOX.SEITE2_S3', 'LOX.SEITE2_S4', 'LOX.SEITE2_S5', 'LOX.SEITE2_S6', 'LOX.SEITE2_S7'),
          'hinweise' => array('LOX.SEITE2_N1', 'LOX.SEITE2_N2', 'LOX.SEITE2_N3', 'LOX.SEITE2_N4')),
    array('kopf' => 'LOX.SEITE3_H', 'seite' => 'Fensterbilanz Werte', 'bild' => 'einbindung_loxone_werte.png', 'tabelle' => 'LOX.BAUSTEINE_WERTE',
          'schaubild' => false,
          'schritte' => array('LOX.SEITE3_S1', 'LOX.SEITE3_S2', 'LOX.SEITE3_S3', 'LOX.SEITE3_S4'),
          'hinweise' => array('LOX.BAUSTEINE_STATISTIK', 'LOX.SEITE3_N1')),
); ?>
<p class="sm-hilfe"><?= fb_t('LOX.BAUSTEINE_VORTEXT') ?></p>
<?php foreach ($fb_bs_seiten as $fb_bs) { ?>
<h4 class="sm-h4"><?= fb_e(fb_t($fb_bs['kopf'])) ?></h4>
<div class="sm-hinweis"><b><?= fb_e(fb_t('LOX.SCHRITTE_TITEL')) ?></b>
<ol class="sm-schritte">
<?php foreach ($fb_bs['schritte'] as $fb_bs_x) { ?>
<li><?= fb_t($fb_bs_x) ?></li>
<?php } ?>
</ol></div>
<div class="sm-breit"><?= fb_t($fb_bs['tabelle']) ?></div>
<div class="sm-warnung"><b><?= fb_e(fb_t('LOX.HINWEISE_TITEL')) ?></b>
<ul class="sm-schritte">
<?php foreach ($fb_bs['hinweise'] as $fb_bs_x) { ?>
<li><?= fb_t($fb_bs_x) ?></li>
<?php } ?>
</ul></div>
<?php if ($fb_bs['schaubild']) {
    /* b1 (Verbesserungsbau 01.10.2026): dieselbe Verknuepfung als Bild - statisches SVG aus
       fb_bausteine_svg(), keine Bibliothek, kein Skript. Seit 0.12.16 unter der ersten Tabelle. */ ?>
<p class="sm-hilfe"><b><?= fb_e(fb_t('LOX.SB_H')) ?></b></p>
<div class="sm-breit" id="fb_schaubild"><?= fb_bausteine_svg() ?></div>
<p class="sm-hilfe"><?= fb_t('LOX.SB_ERKLAERUNG') ?></p>
<?php } ?>
<figure class="sm-bild">
<img src="<?= fb_e($fb_bs['bild']) ?>" alt="<?= fb_e(fb_t('LOX.BILD_ALT')) ?>" loading="lazy">
<figcaption><?= fb_e(sprintf(fb_t('LOX.BILD_UNTERSCHRIFT'), $fb_bs['seite'])) ?></figcaption>
</figure>
<p class="sm-hilfe"><?= fb_t('LOX.MUSTERPROJEKT') ?></p>
<?php } ?>

<h3><?= fb_e(fb_t('LOX.H_GEGENPROBE')) ?></h3>
<div class="sm-step" id="eb-gegenprobe"><?= sprintf(fb_t('LOX.GEGENPROBE_TEXT'), fb_e(fb_mqtt_gateway_name('status/zaehler', $fb_cfg))) ?></div>

<?php /* Gruppe 3 / MQTT (0.12.19): der bisherige Weg ueber HTTP, zugeklappt - fuer bestehende Anlagen unveraendert
   (Messwert-Ausgaenge, Adressen mit Wortzeichen, virtuelle HTTP-Eingaenge, Vorlagen, Wortzeichen). */ ?>
<details id="eb-http">
<summary><?= fb_e(fb_t('LOX.HTTP_TITEL')) ?></summary>
<p class="sm-hilfe"><?= fb_e(fb_t('LOX.HTTP_TEXT')) ?></p>

<h3><?= fb_e(fb_t('LOX.H_MESSWERTE')) ?></h3>
<div class="sm-step"><?= fb_t('LOX.MESSWERTE_TEXT') ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('LOX.SP_TITEL')) ?></th><th><?= fb_e(fb_t('LOX.SP_BEFEHL')) ?></th>
    <th><?= fb_e(fb_t('LOX.SP_BEDEUTUNG')) ?></th><th><?= fb_e(fb_t('LOX.SP_EINGETROFFEN')) ?></th></tr>
<?php
/* DIESELBE Quelle wie die erzeugte Vorlage - siehe fb_melde_basis(). */
$fb_basis = fb_e(fb_melde_basis());
foreach (fb_messgroessen() as $fb_name => $fb_info) { ?>
<tr><td><span class="sm-mono">FB_SET_<?= fb_e(strtoupper($fb_name)) ?></span></td>
    <td><span class="sm-mono"><?= $fb_basis . fb_e($fb_name) ?>&amp;v=<?= fb_e(fb_vorlage_format($fb_name)) ?></span></td>
    <td><?= fb_e(fb_t($fb_info[2])) ?><?= $fb_info[0] ? '' : ' (' . fb_e(fb_t('LOX.OPTIONAL')) . ')' ?></td>
    <td><?php if (isset($fb_messwerte[$fb_name]['t'])) {
            echo fb_e(sprintf(fb_t('LOX.VOR_SEKUNDEN'),
                 max(0, time() - (int) $fb_messwerte[$fb_name]['t']),
                 (string) $fb_messwerte[$fb_name]['v']));
        } else { echo '<b class="sm-aus">' . fb_e(fb_t('LOX.NIE_EINGETROFFEN')) . '</b>'; } ?></td></tr>
<?php }
$fb_raeume = array();
foreach ($fb_liste as $fb_f) {
    if ($fb_f['raum'] === '' || empty($fb_f['raumwerte'])) { continue; }
    $fb_raeume[$fb_f['raum']] = true;
}
ksort($fb_raeume);
foreach (array_keys($fb_raeume) as $fb_raum) {
    foreach (array('ist' => 'FB_MESS.RAUM_IST', 'grenze' => 'FB_MESS.RAUM_GRENZE') as $fb_art => $fb_schl) {
        $fb_schluessel = $fb_art . '.' . $fb_raum; ?>
<tr><td><span class="sm-mono">FB_SET_<?= fb_e(strtoupper($fb_art)) ?>_<?= fb_e(strtoupper($fb_raum)) ?></span></td>
    <td><span class="sm-mono"><?= $fb_basis . fb_e($fb_schluessel) ?>&amp;v=<?= fb_e(fb_vorlage_format($fb_schluessel)) ?></span></td>
    <td><?= fb_e(fb_t($fb_schl)) ?>: <?= fb_e($fb_raum) ?></td>
    <td><?php if (isset($fb_messwerte[$fb_schluessel]['t'])) {
            echo fb_e(sprintf(fb_t('LOX.VOR_SEKUNDEN'),
                 max(0, time() - (int) $fb_messwerte[$fb_schluessel]['t']),
                 (string) $fb_messwerte[$fb_schluessel]['v']));
        } else { echo '<b class="sm-aus">' . fb_e(fb_t('LOX.NIE_EINGETROFFEN')) . '</b>'; } ?></td></tr>
<?php } }
/* DIE STELLUNGSRUECKMELDUNG - unter derselben Bedingung wie in
 * fb_vorlage_out(). Bis 0.12.6 stand sie nur in der erzeugten Vorlage;
 * die Tabelle daneben liess sie aus, obwohl beide dieselbe Anleitung
 * sind. */
if (!empty($fb_cfg['stellung_ein'])) {
    foreach ($fb_liste as $fb_f) {
        if ($fb_f['kuerzel'] === '') { continue; }
        $fb_schluessel = 'stellung.' . strtolower($fb_f['kuerzel']); ?>
<tr><td><span class="sm-mono">FB_SET_STELLUNG_<?= fb_e(strtoupper($fb_f['kuerzel'])) ?></span></td>
    <td><span class="sm-mono"><?= $fb_basis . fb_e($fb_schluessel) ?>&amp;v=<?= fb_e(fb_vorlage_format($fb_schluessel)) ?></span></td>
    <td><?= fb_e(fb_t('FB_MESS.STELLUNG')) ?>: <?= fb_e($fb_f['kuerzel']) ?>
        (<?= fb_e(fb_t('LOX.OPTIONAL')) ?>)</td>
    <td><?php if (isset($fb_messwerte[$fb_schluessel]['t'])) {
            echo fb_e(sprintf(fb_t('LOX.VOR_SEKUNDEN'),
                 max(0, time() - (int) $fb_messwerte[$fb_schluessel]['t']),
                 (string) $fb_messwerte[$fb_schluessel]['v']));
        } else { echo '<b class="sm-aus">' . fb_e(fb_t('LOX.NIE_EINGETROFFEN')) . '</b>'; } ?></td></tr>
<?php }
} ?>
</table>
</div>
<?php if (!$fb_raeume) { ?>
<div class="sm-hinweis"><?= sprintf(fb_t('LOX.KEINE_RAEUME'), count(fb_messgroessen())) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="vq"><?= fb_e(fb_t('LOX.K_VQ')) ?></button>
  </form>
</div>

<h3><?= fb_e(fb_t('LOX.H_ADRESSE')) ?></h3>
<?php /* Ein vorhandenes Kuerzel statt eines Platzhalters: die Adresse
     soll abschreibbar sein, nicht erklaerungsbeduerftig.
     O12 (Durchgang 30.09.2026): die Zeilen stehen in einer Liste, und der
     Hilfetext nennt ihre Zahl aus dieser Liste - bis 0.12.10 stand "alle
     drei" ueber vier Adressen (Oberflaeche-Pruefer Nr. 12). */
$fb_bsp = '';
foreach ($fb_liste as $fb_f) { if ($fb_f['kuerzel'] !== '') { $fb_bsp = $fb_f['kuerzel']; break; } }
if ($fb_bsp === '') { $fb_bsp = fb_klartext('LOX.Z_FENSTER_BSP'); }
$fb_adressen = array(
    'LOX.Z_STATUS'   => fb_endpunkt() . '?token=' . fb_token() . '&aktion=status',
    'LOX.Z_JSON'     => fb_endpunkt() . '?token=' . fb_token() . '&aktion=json',
    'LOX.Z_FENSTER'  => fb_endpunkt() . '?token=' . fb_token() . '&aktion=fenster&k=' . $fb_bsp,
    'LOX.Z_SELFTEST' => fb_endpunkt() . '?token=' . fb_token() . '&selftest=1',
); ?>
<p class="sm-hilfe"><?= sprintf(fb_t('LOX.ADRESSE_HILFE'), count($fb_adressen)) ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('LOX.SP_ZWECK')) ?></th><th><?= fb_e(fb_t('LOX.SP_ADRESSE')) ?></th></tr>
<?php foreach ($fb_adressen as $fb_zweck => $fb_adr) { ?>
<tr><td><?= fb_e(fb_t($fb_zweck)) ?></td><td><span class="sm-mono"><?= fb_e($fb_adr) ?></span></td></tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= fb_t('LOX.TOKEN_HINWEIS') ?></p>

<h3><?= fb_e(fb_t('LOX.H_FELDER')) ?></h3>
<p class="sm-hilfe"><?= sprintf(fb_t('LOX.FELDER_HILFE'), count(fb_felder()), count(fb_summenfelder())) ?></p>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('LOX.SP_TITEL')) ?></th><th><?= fb_e(fb_t('LOX.SP_EINHEIT')) ?></th>
    <th><?= fb_e(fb_t('LOX.SP_BEREICH')) ?></th><th><?= fb_e(fb_t('LOX.SP_BEDEUTUNG')) ?></th></tr>
<?php foreach (fb_summenfelder() as $fb_feld => $fb_info) { ?>
<tr><td><span class="sm-mono">FB_<?= fb_e($fb_feld) ?></span></td>
    <td><?= $fb_info[0] !== '' ? fb_e($fb_info[0]) : '&ndash;' ?></td>
    <td><span class="sm-mono"><?= (int) $fb_info[1] ?> &hellip; <?= (int) $fb_info[2] ?></span></td>
    <td><?= fb_e(fb_t($fb_info[3])) ?></td></tr>
<?php } ?>
<?php foreach ($fb_liste as $fb_f) {
        foreach (fb_felder() as $fb_feld => $fb_info) { ?>
<tr><td><span class="sm-mono"><?= fb_e(fb_titel($fb_f, $fb_feld)) ?></span></td>
    <td><?= $fb_info[0] !== '' ? fb_e($fb_info[0]) : '&ndash;' ?></td>
    <td><span class="sm-mono"><?= (int) $fb_info[1] ?> &hellip; <?= (int) $fb_info[2] ?></span></td>
    <td><?= fb_e($fb_f['name'] !== '' ? $fb_f['name'] : $fb_f['kuerzel']) ?>: <?= fb_e(fb_t($fb_info[3])) ?></td></tr>
<?php   }
      } ?>
</table>
</div>
<?php if (!$fb_liste) { ?>
<div class="sm-warnung"><?= fb_t('LOX.KEINE_FENSTER') ?></div>
<?php } ?>

<h3><?= fb_e(fb_t('LOX.H_ALLES')) ?></h3>
<div class="sm-step"><?= fb_t('LOX.ALLES_TEXT') ?></div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="vi"><?= fb_e(fb_t('LOX.K_VI')) ?></button>
  </form>
</div>

<h3><?= fb_e(fb_t('LOX.HTTP_AUSFALL_H')) ?></h3>
<div class="sm-step"><?= fb_t('LOX.HTTP_AUSFALL') ?></div>

<h3><?= fb_e(fb_t('LOX.H_TOKEN')) ?></h3>
<div class="sm-step"><?= fb_t('LOX.TOKEN_TEXT') ?></div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="token_neu" value="1"><?= fb_e(fb_t('LOX.K_TOKEN_NEU')) ?></button>
  </form>
</div>
</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<h2><?= fb_e(fb_t('TEST.H')) ?></h2>
<div class="sm-step"><?= fb_t('TEST.ERKLAERUNG') ?></div>
<?php /* Gruppe 36 (0.12.20, Regeln/04): EINE gesammelte Legende oben im Reiter - genau die Farben der
   Knoepfe dieses Reiters (lesen, technisch, schaltend). Bis 0.12.19 stand je Knopfreihe eine eigene. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= fb_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-lesen"></i> <?= fb_t('LEGENDE.LESEN_WASWARE') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= fb_t('LEGENDE.TECHNIK') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_RECHNEN') ?></span>
</div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="selbstpruefung"><?= fb_e(fb_t('TEST.K_SELBSTPRUEFUNG')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="sonne"><?= fb_e(fb_t('TEST.K_SONNE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="tagesgang"><?= fb_e(fb_t('TEST.K_TAGESGANG')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="selbsttest"><?= fb_e(fb_t('TEST.K_SELBSTTEST')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="zeile"><?= fb_e(fb_t('TEST.K_ZEILE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="messwerte"><?= fb_e(fb_t('TEST.K_MESSWERTE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="vorlage"><?= fb_e(fb_t('TEST.K_VORLAGE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="endpunkt"><?= fb_e(fb_t('TEST.K_ENDPUNKT')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="bilanz"><?= fb_e(fb_t('TEST.K_BILANZ')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="bericht"><?= fb_e(fb_t('TEST.K_BERICHT')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="lernkurve"><?= fb_e(fb_t('TEST.K_LERNKURVE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test" value="pv"><?= fb_e(fb_t('TEST.K_PV')) ?></button>
  </form>
</div>

<h3><?= fb_e(fb_t('TEST.H_WASWARE')) ?></h3>
<div class="sm-step"><?= fb_t('TEST.WASWARE_ERKLAERUNG') ?></div>
<form action="index.php" method="post">
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= fb_e(fb_t('EINST.L_TAGESGRENZE')) ?></th><th><?= fb_e(fb_t('EINST.L_SPREIZUNG_TAG')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_SPREIZUNG_RAUM')) ?></th><th><?= fb_e(fb_t('EINST.L_GEWICHT_RAUM')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_GEWICHT_TAG')) ?></th><th><?= fb_e(fb_t('EINST.L_GEWICHT_BILANZ')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_BILANZ_VOLL')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_GEWICHT_MORGEN')) ?></th><th><?= fb_e(fb_t('EINST.L_SCHWELLE_EIN')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_SCHWELLE_AUS')) ?></th><th><?= fb_e(fb_t('EINST.L_E_REF')) ?></th>
    <th><?= fb_e(fb_t('EINST.L_HIMMELSMODELL')) ?></th></tr>
<tr>
  <td><input data-role="none" type="text" size="4" name="w_tagesgrenze" value="<?= (int) $fb_cfg['tagesgrenze'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_spreizung_tag" value="<?= (int) $fb_cfg['spreizung_tag'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_spreizung_raum" value="<?= (int) $fb_cfg['spreizung_raum'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_gewicht_raum" value="<?= (int) $fb_cfg['gewicht_raum'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_gewicht_tag" value="<?= (int) $fb_cfg['gewicht_tag'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_gewicht_bilanz" value="<?= (int) $fb_cfg['gewicht_bilanz'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_bilanz_voll_qm" value="<?= (int) $fb_cfg['bilanz_voll_qm'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_gewicht_morgen" value="<?= (int) $fb_cfg['gewicht_morgen'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_schwelle_ein" value="<?= (int) $fb_cfg['schwelle_ein'] ?>"></td>
  <td><input data-role="none" type="text" size="4" name="w_schwelle_aus" value="<?= (int) $fb_cfg['schwelle_aus'] ?>"></td>
  <td><input data-role="none" type="text" size="5" name="w_e_ref" value="<?= (int) $fb_cfg['e_ref'] ?>"></td>
  <td><select data-role="none" name="w_himmelsmodell">
    <option value="isotrop"<?= $fb_cfg['himmelsmodell'] === 'isotrop' ? ' selected' : '' ?>><?= fb_e(fb_t('EINST.MODELL_ISOTROP')) ?></option>
    <option value="hdkr"<?= $fb_cfg['himmelsmodell'] === 'hdkr' ? ' selected' : '' ?>><?= fb_e(fb_t('EINST.MODELL_HDKR')) ?></option>
  </select></td>
</tr>
</table>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="wasware" value="1"><?= fb_e(fb_t('TEST.K_WASWARE')) ?></button>
</div>
</form>

<h3><?= fb_e(fb_t('TEST.H_RECHNEN')) ?></h3>
<p class="sm-hilfe"><?= fb_t('TEST.RECHNEN_ERKLAERUNG') ?></p>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="test" value="rechnen"><?= fb_e(fb_t('TEST.K_RECHNEN')) ?></button>
  </form>
</div>
<?php if ($fb_testausgabe !== '') { ?>
<div class="sm-pre"><?= fb_e($fb_testausgabe) ?></div>
<?php } elseif ($fb_tab === 'tab-test') {
    list($fb_sb_ok, $fb_sb_satz) = schaubild_pruefzeile($fb_sb); ?>
<div class="sm-pre"><?= fb_e(fb_pruefzeile(fb_klartext('SCHAUBILD.PRUEFUNG'), $fb_sb_ok, $fb_sb_satz)) ?></div>
<?php } ?>
</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-seite<?= $fb_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<h2><?= fb_e(fb_t('LOG.H')) ?></h2>
<?php /* Gruppe 36 (0.12.20, Regeln/04): EINE gesammelte Legende oben im Reiter - genau die Farben der
   Knoepfe dieses Reiters (lesen, technisch, schaltend). Bis 0.12.19 stand je Knopfreihe eine eigene. */ ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= fb_t('LEGENDE.AKTION_LOG') ?></span>
</div>
<p class="sm-hilfe"><?= fb_t('LOG.ERKLAERUNG') ?>&#32;
<span class="sm-mono"><?= fb_e($fb_p['log']) ?></span></p>
<?php if ($fb_logzeilen) { ?>
<div class="sm-log"><?= fb_e(implode("\n", $fb_logzeilen)) ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= fb_t('LOG.LEER') ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="activetab" value="tab-log">
    <input data-role="none" type="hidden" name="fmt" value="<?= fb_e($fb_merkmal) ?>">
    <label><input data-role="none" type="checkbox" name="log_bestaetigt" value="1"> <?= fb_e(fb_t('LOG.BESTAETIGEN')) ?></label>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="log_leeren" value="1"><?= fb_e(fb_t('LOG.K_LEEREN')) ?></button>
  </form>
</div>
<?php
/* I8 (Durchgang 30.09.2026): die Fehlerausgabe des Takts. cron/cron.05min
 * lenkt sie seit 0.12.11 nach log/plugins/<ordner>/cron.err (Hausstandard,
 * Regeln/06, Bauform Docker NG 1.3.7); gezeigt wird sie, sobald etwas darin
 * steht. */
$fb_cronerr = $fb_p['logdir'] . '/cron.err';
clearstatcache(true, $fb_cronerr);
if (is_file($fb_cronerr) && filesize($fb_cronerr) > 0) { ?>
<h3><?= fb_e(fb_t('LOG.H_CRONERR')) ?></h3>
<p class="sm-hilfe"><?= fb_t('LOG.CRONERR_ERKLAERUNG') ?> <span class="sm-mono"><?= fb_e($fb_cronerr) ?></span></p>
<div class="sm-log"><?= fb_e(implode("\n", fb_log_ende($fb_cronerr, 100))) ?></div>
<?php } ?>
<?php /* Gruppe 36 (0.12.20, Pruefbericht T1-D 3; Regeln/04 :168): die Logdateien des LoxBerry-Protokollsystems
   (LoxBerry::Web::loglist_html()) - unter dem eigenen Protokoll, das seinen Knopf "Protokoll leeren" behaelt. */
if (class_exists('LBWeb', false) && method_exists('LBWeb', 'loglist_html')) { ?>
<h3><?= fb_e(fb_t('LOG.H_LOXBERRY')) ?></h3>
<?php echo LBWeb::loglist_html(); ?>
<?php } ?>
</div>

</div><!-- /sm-wrap -->

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		r.addEventListener('click', function (e) { e.preventDefault(); zeige(r.dataset.ziel); });
	});
	// Der Server hat sm-active bereits gesetzt; dieser Aufruf richtet nur die
	// versteckten activetab-Felder aus und ist ansonsten wirkungslos.
	zeige(<?= json_encode($fb_tab) ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($fb_rahmen) {
    LBWeb::lbfooter();
}
