<?php
require_once __DIR__ . '/sprachausgabe.php';     // Stamm, fuer die Vorgaben der Sprachansagen schon beim ersten Lesen der Konfiguration
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 0.12.41)
require_once __DIR__ . '/sicherung.php';         // 0.12.32: gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php)
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 0.12.41, Regeln/07)
/**
 * Fensterbilanz - gemeinsame Bibliothek
 *
 * Liegt unter webfrontend/html/, weil der Miniserver-Endpunkt sie ebenso
 * braucht wie die Oberflaeche. html/ und htmlauth/ liegen auf dem
 * installierten LoxBerry in GETRENNTEN Baeumen; ein require aus html/ nach
 * htmlauth/ zeigt dort ins Leere und endet mit einem leeren HTTP 500, den
 * ausser dem Miniserver niemand sieht.
 *
 * Praefix 'fb_', weil LBWeb::lbheader() SDK-Globale setzt.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 *
 * WAS DIESES PLUGIN TUT UND WAS NICHT
 * -----------------------------------
 * Es faellt je Fenster ein Urteil darueber, ob der Sonneneintrag durch das
 * Glas gerade erwuenscht ist - eine Zahl von -100 (unbedingt beschatten) bis
 * +100 (Sonne hereinlassen) und ein Digitalwert daneben.
 *
 * ES SCHALTET NICHTS. Kein Rollladen wird von hier gefahren. Der Wert geht
 * nach Loxone, und dort entscheidet der AutoJalousie-Baustein, der die
 * Winkel- und Lamellenrechnung ohnehin besser kann. Ein Plugin, das
 * Rolllaeden faehrt, ist bei einem Netzausfall eine Gefahr und bei einem
 * eigenen Fehler nicht abschaltbar.
 *
 * ES MISST NICHTS SELBST. Strahlung, Aussentemperatur, Raumtemperaturen und
 * die Tagesprognose kommen aus dem Miniserver herein, ueber den
 * tokengeschuetzten Endpunkt. Eine zweite Wetterquelle waere nur eine dritte
 * Meinung.
 *
 * FAIL CLOSED HEISST HIER: KEIN URTEIL. Fehlt ein Messwert oder ist er zu
 * alt, wird nicht geraten. Dann steht OK auf 0, das Urteil auf 0 und
 * BESCHATTEN auf 0 - und in Loxone greift wieder die eigene Freigabe des
 * AutoJalousie. Ein Plugin, das bei fehlenden Daten "beschatten" sagt,
 * verdunkelt das Haus, sobald ein Kabel wackelt.
 */

/**
 * Den LoxBerry-Wurzelordner suchen, ohne einen Systempfad hinzuschreiben.
 *
 * Aufwaerts, bis ein Verzeichnis nachweislich eine LoxBerry-Wurzel IST: es
 * traegt config/plugins, data/plugins UND config/system/general.json
 * (Regeln/06). Bis 0.12.9 genuegten config/plugins und webfrontend - beides
 * hinterlaesst jeder Pruefstand, und ein Archiv in einem solchen Baum nahm
 * ihn als Wurzel (in WSL gemessen, Pruefung-Beschattung_Fensterbilanz-0.12.10,
 * Fall W6). Bauart bw_wurzel_suchen() aus Beschattungswaechter 0.9.21.
 *
 * Mit Praefix und ohne function_exists(): unter dem alten, allgemeinen Namen
 * lb_wurzel_ermitteln() haette die gleichnamige Funktion eines anderen
 * Plugins gegolten, samt deren Regel.
 */
function fb_wurzel_suchen()
{
    $v = __DIR__;
    for ($i = 0; $i < 8 && $v !== '' && $v !== dirname($v); $i++) {
        if (is_dir($v . '/config/plugins') && is_dir($v . '/data/plugins')
            && is_file($v . '/config/system/general.json')) {
            return $v;
        }
        $v = dirname($v);
    }
    return '';
}

/**
 * Die Wurzel: erst LBHOMEDIR, dann die Suche - und danach nichts mehr.
 *
 * Ein gesetztes LBHOMEDIR gilt mit config/plugins UND data/plugins darunter;
 * general.json wird dort nicht verlangt, damit die Attrappen der Pruefkette
 * (Werkzeuge/lb) weiter tragen. Bis 0.12.9 genuegte is_dir() - ein LBHOMEDIR
 * auf einen beliebigen Ordner war Wurzel (Fall W7). Rueckgabe '' heisst
 * "keine Wurzel". Bauart bw_lbhome() aus Beschattungswaechter 0.9.21.
 */
function fb_lbhome()
{
    $h = getenv('LBHOMEDIR');
    if (is_string($h) && $h !== '' && is_dir($h . '/config/plugins') && is_dir($h . '/data/plugins')) {
        return rtrim($h, '/');
    }
    return fb_wurzel_suchen();
}

require_once __DIR__ . '/fb_sonne.php';
require_once __DIR__ . '/gesund.php';

if (!function_exists('fb_e')) {
    function fb_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
function fb_x($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

/* So viele Fensterzeilen fuehrt die Oberflaeche. Die Anlage, fuer die dieses
 * Plugin entstanden ist, hat 25 beschattbare Fenster; 30 laesst Luft, ohne
 * die Seite unbedienbar lang zu machen. Wer mehr braucht, erhoeht die Zahl -
 * bestehende Zeilen behalten dabei ihre Nummer, denn gezaehlt wird nach der
 * ZEILE und nicht nach den belegten Zeilen. */
define('FB_FENSTER', 30);
/* Wie weit darf ein Zeitstempel in der Zukunft liegen, ehe er als falsch
 * gilt? Ein paar Sekunden Vorlauf sind normal (zwei Uhren, ein Netz), mehr
 * als fuenf Minuten sind es nicht. Dieselbe Schranke gilt fuer Messwerte
 * (fb_messwert) und seit 0.12.7 auch fuer den eigenen Stand. */
if (!defined('FB_UHRSPRUNG')) { define('FB_UHRSPRUNG', 300); }
/* a1 (Verbesserungsbau 01.10.2026): fuer den EIGENEN Stand gilt eine
 * engere Schranke. Beide Stempel stammen von derselben Uhr - der Lauf
 * schreibt ts, der Endpunkt liest time() -, ein Vorlauf von mehr als ein
 * paar Sekunden ist also ein Uhrsprung und keine Laufzeit im Netz. Ein
 * solcher Stand ist KEINE AUSSAGE (OK=0), nicht "frisch". 5 s wie
 * Pumpenwacht 1.0.5 (pw_felder(), in WSL rund 1 s Ruecksprung gemessen). */
if (!defined('FB_ZUKUNFT_TOLERANZ')) { define('FB_ZUKUNFT_TOLERANZ', 5); }
/* Punkte der Strahlungsreihe. Muss die groesste einstellbare
 * Glaettungsdauer bei minuetlicher Meldung tragen (3600 s). */
if (!defined('FB_REIHE_MAX')) { define('FB_REIHE_MAX', 60); }
/* Abstand zwischen zwei UDP-Datagrammen an das Gateway, in Mikrosekunden.
 * Regeln/07 hat ihn mit 90 Datagrammen geeicht: ohne Pause kamen 0, 0 und 6
 * von 90 an, mit 5 ms alle 90, mit 50 ms nur 40. */
if (!defined('FB_MQTT_ABSTAND')) { define('FB_MQTT_ABSTAND', 5000); }
/* Der Takt des Rueckhalt-Laufs in Sekunden (cron/cron.05min). Entscheidung
 * Nr. 4 vom 29.09.2026: OK=0, sobald der Stand aelter ist als das Dreifache
 * davon (C4, fb_zeile()). */
if (!defined('FB_TAKT')) { define('FB_TAKT', 300); }

/**
 * Die Pfade. $neu = true wirft den gemerkten Stand weg.
 *
 * Das Geruest in REGELN_2 holt die Pfade nach dem Einbinden des SDK ein
 * zweites Mal, weil loxberry_system.php die Umgebung veraendern kann. Ohne
 * den Schalter waere dieser zweite Aufruf wirkungslos.
 *
 * ARCHIVMODUS. Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek dort
 * installiert liegt (<Wurzel>/webfrontend/html/plugins/<ordner>, physisch
 * verglichen) oder der Aufrufer Wurzel UND Ordner ausdruecklich nennt
 * ($LBHOMEDIR und $LBPPLUGINDIR - so arbeiten die Deinstallation und die
 * Pruefwerkzeuge mit ihrer Attrappe). Sonst ist das ein ausgepacktes Archiv
 * oder ein Pruefordner, und alles bleibt in dessen eigenem Ordner; 'home' ist
 * dann leer und 'archiv' nennt die gefundene Wurzel. Bis 0.12.9 nahm ein
 * Archiv $LBHOMEDIR (am Geraet steht es in /etc/environment) und den festen
 * Namen: fb_lauf.php --jetzt aus dem Archiv schrieb stand.json der Anlage und
 * sendete an deren Gateway, der Endpunkt nahm deren Wortzeichen an (in WSL
 * gemessen, Pruefung-Beschattung_Fensterbilanz-0.12.10, Faelle A1-A6).
 * Bauart bw_paths() aus Beschattungswaechter 0.9.21.
 */
function fb_paths($neu = false)
{
    static $p = null;
    if ($p !== null && !$neu) { return $p; }
    /* Von LBPPLUGINDIR zaehlt nur der letzte Pfadteil, und die Namen, die
     * nachweislich kein Pluginordner sind, gelten auch dort nicht. */
    $lbp = basename(rtrim((string) getenv('LBPPLUGINDIR'), '/'));
    $lbp_gilt = ($lbp !== '' && !in_array($lbp, array('.', '/', 'html', 'htmlauth', 'plugins', 'bin'), true));
    $dir = $lbp_gilt ? $lbp : basename(dirname(__FILE__));
    if ($dir === '' || $dir === '.' || $dir === '/' || $dir === 'html' || $dir === 'htmlauth'
        || $dir === 'plugins' || $dir === 'bin') {
        $dir = 'fensterbilanz';
    }
    $home = fb_lbhome();
    $gefunden = $home;
    if ($home !== '') {
        $soll = @realpath($home . '/webfrontend/html/plugins/' . basename(__DIR__));
        $ist = @realpath(__DIR__);
        $installiert = ($soll !== false && $ist !== false && $soll === $ist);
        $ausdruecklich = $lbp_gilt && $home === rtrim((string) getenv('LBHOMEDIR'), '/');
        if (!$installiert && !$ausdruecklich) { $home = ''; }
    }
    $basis = $home !== '' ? $home : dirname(dirname(__DIR__));
    $p = array(
        'home'      => $home,
        /* Die gefundene Wurzel, wenn diese Datei NICHT darin installiert
         * liegt (Archivmodus) - fuer die Meldung; sonst leer. */
        'archiv'    => $home === '' ? $gefunden : '',
        /* Die Marke "Aktualisierung laeuft" liegt NEBEN dem Datenordner:
         * purge_installation raeumt den Ordner beim Upgrade ab. */
        'marke'     => $home !== '' ? $home . '/data/plugins/' . $dir . '.upgrade_laeuft' : '',
        'plugin'    => $dir,
        'configdir' => $basis . '/config/plugins/' . $dir,
        'config'    => $basis . '/config/plugins/' . $dir . '/fensterbilanz.json',
        'sicherung' => $basis . '/config/plugins/' . $dir . '.backup.json',
        'datadir'   => $basis . '/data/plugins/' . $dir,
        'stand'     => $basis . '/data/plugins/' . $dir . '/stand.json',
        'messwerte' => $basis . '/data/plugins/' . $dir . '/messwerte.json',
        /* Diese drei und messwerte.json werden ueber ein Update GERETTET:
         * in ihnen steckt alles, was ueber Tage und Wochen zusammengetragen
         * wurde und sich nicht nachrechnen laesst.
         *
         * Bis 0.12.6 stand hier "sie ueberleben ein Update mit Absicht
         * (postupgrade.sh loescht sie NICHT)". Der zweite Halbsatz war
         * wahr, der erste nicht: purge_installation raeumt
         * data/plugins/<ordner>/ bei JEDEM Upgrade ab, und zwar bevor
         * postinstall und postupgrade ueberhaupt laufen. Seit 0.12.7 legt
         * preupgrade.sh sie neben den Ordner und postinstall.sh holt sie
         * zurueck - erst dadurch stimmt der Satz. */
        'bilanz'    => $basis . '/data/plugins/' . $dir . '/bilanz.json',
        'lernen'    => $basis . '/data/plugins/' . $dir . '/lernen.json',
        'pv'        => $basis . '/data/plugins/' . $dir . '/pv.json',
        'logdir'    => $basis . '/log/plugins/' . $dir,
        'log'       => $basis . '/log/plugins/' . $dir . '/fensterbilanz.log',
        'lauflog'   => $basis . '/log/plugins/' . $dir . '/lauf.out',
        'bindir'    => $basis . '/bin/plugins/' . $dir,
    );
    return $p;
}

/**
 * Fuer bin/fb_lauf.php: ohne Wurzel oder aus einem Archiv heraus nichts tun,
 * eine Meldung auf stderr, Rueckgabewert 1 - VOR allem, was rechnet, sendet
 * oder schreibt. Bauart bw_keine_wurzel_abbruch() aus Beschattungswaechter
 * 0.9.21 (dort aus Spotpreis-Tibber 0.9.19).
 */
function fb_keine_wurzel_abbruch($programm)
{
    $p = fb_paths();
    if ($p['home'] !== '') {
        return;
    }
    if ($p['archiv'] !== '') {
        fwrite(STDERR, $programm . ': Diese Datei liegt nicht in der Installation unter '
            . $p['archiv'] . "\n"
            . '(ausgepacktes Archiv oder Pruefordner). Damit nichts in die Anlage kommt,' . "\n"
            . 'wurde nichts gesendet und nichts geschrieben.' . "\n"
            . 'Abhilfe: das Programm aus ' . $p['archiv'] . '/bin/plugins/<ordner> aufrufen' . "\n"
            . 'oder LBHOMEDIR und LBPPLUGINDIR ausdruecklich setzen.' . "\n");
        exit(1);
    }
    fwrite(STDERR, $programm . ': Es wurde kein LoxBerry-Wurzelverzeichnis gefunden.' . "\n"
        . '$LBHOMEDIR ist nicht gesetzt, und oberhalb von ' . __DIR__ . ' traegt kein' . "\n"
        . 'Verzeichnis config/plugins, data/plugins und config/system/general.json.' . "\n"
        . 'Es wurde nichts gesendet und nichts geschrieben.' . "\n");
    exit(1);
}

/**
 * Laeuft gerade eine Aktualisierung?
 *
 * Zwischen dem Kopieren der neuen Dateien und postinstall.sh liegt fast eine
 * Minute (Regeln/06, am Geraet gemessen). purge_installation hat
 * data/plugins/<ordner>/ dann schon geleert, und der Fuenf-Minuten-Takt wie
 * jeder Messwert aus Loxone ueber den Endpunkt schrieben eine frische
 * bilanz.json bzw. messwerte.json hinein - postinstall.sh hielt das Ziel
 * danach fuer belegt, holte die Rettung nicht zurueck und loeschte sie: die
 * Tagesbilanz war weg (in WSL gemessen, Pruefung-Beschattung_Fensterbilanz-
 * 0.12.10, Faelle Z2-Z5). preupgrade.sh legt deshalb als Erstes die Marke
 * data/plugins/<ordner>.upgrade_laeuft mit der Unixzeit an; postinstall.sh
 * entfernt sie, uninstall/uninstall raeumt sie weg.
 *
 * Sie gilt, wenn ihr Inhalt eine Zahl ist und hoechstens 3600 s zurueck bzw.
 * 300 s voraus liegt (eine nachgestellte Uhr; Bauart Sprachsteuerung 0.11.9,
 * Govee 0.9.20). Aelter, weiter voraus oder keine Zahl: sie gilt nicht - eine
 * abgebrochene Installation darf das Plugin nicht fuer immer stilllegen. Der
 * Inhalt wird nur mit preg_match geprueft und nie ausgewertet. Ohne lesbare
 * Uhr gilt eine liegende Marke (der Schutz faellt geschlossen aus).
 */
function fb_upgrade_laeuft()
{
    $p = fb_paths();
    if ($p['marke'] === '' || !is_file($p['marke'])) { return false; }
    $jetzt = time();
    if (!is_int($jetzt) || $jetzt <= 0) { return true; }
    $seit = trim((string) @file_get_contents($p['marke']));
    if (!preg_match('/^[0-9]{1,12}$/', $seit)) { return false; }
    $alter = $jetzt - (int) $seit;
    return $alter >= -300 && $alter < 3600;
}

/* ==================================================================
 * Konfiguration
 * ================================================================== */

function fb_fenster_vorgabe()
{
    return array(
        'kuerzel'   => '',
        'name'      => '',
        'aktiv'     => 1,
        'azimut'    => 180,     // Grad von Nord im Uhrzeigersinn, wie Loxone Dir
        'neigung'   => 90,      // 90 = senkrechtes Fenster
        'flaeche'   => 1.5,     // Glasflaeche in m2
        'gwert'     => 60,      // g-Wert der Verglasung in Prozent
        'horizont'  => '',      // Stuetzpunkte "80:22, 110:14"
        'raum'      => '',      // Schluessel der Raumwerte
        'raumwerte' => 1,       // Raumwerte ueberhaupt verwenden?
        'traegheit' => 0,       // Zehntelkelvin Zuschlag wegen Speichermasse
        /* Blendschutz - eine EIGENE Aussage, die nicht ins Urteil einfliesst.
         * Tief stehende Sonne blendet auch im Januar, wenn die Waerme
         * hochwillkommen ist. Wer beides in eine Zahl mischt, kann hinterher
         * nicht mehr sagen, warum ein Fenster zu ist. 0 = abgeschaltet. */
        /* ---- Dachueberstand ----
         * Das haeufigste Verschattungselement am Haus - und eines, das der
         * Verschattungshorizont nicht abbilden kann: der Horizont nimmt die
         * Sonne weg, wenn sie TIEF steht, ein Ueberstand, wenn sie HOCH
         * steht. Alles in Zentimetern, weil ein Zollstock keine Meter mit
         * Nachkommastellen anzeigt.
         *
         * 0 fuer die Auskragung heisst "kein Ueberstand" und schaltet die
         * ganze Rechnung ab. */
        'dach_tiefe'   => 0,      // Auskragung in cm
        'dach_hoehe'   => 30,     // cm zwischen Ueberstand und Fensteroberkante
        'fenster_hoehe' => 140,   // Hoehe des Fensters in cm
        'blend_hoehe'  => 0,    // Grad Sonnenhoehe, darunter blendet es
        'blend_winkel' => 40,   // Grad Einfallswinkel, darunter blendet es
        /* Nachtdaemmung: soll dieses Fenster nachts geschlossen werden? */
        'daemmen'      => 1,
    );
}

/**
 * Die Vorgabewerte. Diese Liste ist die EINZIGE Quelle - fb_config() merkt
 * sie ein, fb_cfg_vervollstaendigen() schreibt sie einmalig in die Datei,
 * und der Reiter Test zaehlt beide gegeneinander.
 *
 * Standort: die Vorgabe ist bewusst der Nullpunkt und nicht ein Ort. Ein
 * eingetragener Ort, den niemand gewaehlt hat, waere von einem gewaehlten
 * nicht zu unterscheiden - und ein Sonnenstand fuer den falschen Ort sieht
 * genauso richtig aus wie einer fuer den richtigen. Ohne Standort rechnet
 * das Plugin nicht und sagt das.
 */
function fb_vorgaben()
{
    return fb_ansage_vorgaben() + array(
        'fenster'        => array(),
        'breite'         => 0.0,   // Grad Nord
        'laenge'         => 0.0,   // Grad Ost
        'albedo'         => 20,    // Bodenreflex in Prozent
        'iam_b0'         => 10,    // ASHRAE-Beiwert * 100 (0,10 = klares Zweischeibenglas)
        'e_ref'          => 250,   // W/m2 am Glas, ab hier zaehlt das Urteil voll
        /* Tagesgrenze: der ERWARTETE TAGESHOECHSTWERT, ab dem der
         * Sonneneintrag Last statt Gewinn ist.
         *
         * Nicht zu verwechseln mit der Heizgrenztemperatur der Bauphysik
         * (ueblich 15 Grad C). Die bezieht sich auf das TAGESMITTEL; wir
         * bekommen aus Weather4Loxone aber den Hoechstwert, und der liegt
         * in der Uebergangszeit rund 5 K darueber. 20 ist also dieselbe
         * Aussage, nur in der Groesse gemessen, die wirklich vorliegt.
         *
         * WARUM DIESE GROESSE UND NICHT DIE AUSSENLUFT: am 23.08.2026
         * standen 19,5 Grad draussen und 32,7 Grad im Wohnzimmer. Die
         * Aussenluft haette "hereinlassen" gesagt, der Tag wurde 28 Grad.
         * Genau daran ist die Freigabe in Loxone gescheitert - nicht weil
         * sie kaputt war, sondern weil sie die falsche Groesse fragte. */
        'tagesgrenze'    => 20,    // Grad C erwarteter Tageshoechstwert
        'spreizung_tag'  => 6,     // Kelvin, ueber die der Tagesteil von +1 auf -1 laeuft
        'spreizung_raum' => 20,    // ZEHNTELkelvin, dasselbe fuer den Raumteil
        'gewicht_raum'   => 40,    // Prozent
        'gewicht_tag'    => 60,    // Prozent
        'schwelle_ein'   => 30,    // Urteil <= -30  ->  beschatten
        'schwelle_aus'   => 15,    // Urteil >= -15  ->  wieder freigeben
        'hoechstalter'   => 900,   // Sekunden, aeltere Messwerte gelten nicht mehr
        'rechentakt'     => 60,    // Sekunden Mindestabstand zweier Rechnungen

        /* ---- Vorausschau ----
         * Der AutoJalousie-Baustein hat eine Verzoegerung (AutoShadeTime),
         * damit eine einzelne Wolke nichts ausloest. Ein Plugin, das nur den
         * Augenblick meldet, beschattet dadurch systematisch ZU SPAET. Der
         * Sonnenstand ist reine Rechnung - eine zweite Rechnung fuer den
         * Zeitpunkt in einer halben Stunde kostet nichts und braucht KEINE
         * Wettervorhersage. 0 schaltet die Vorausschau ab. */
        'vorschau'       => 1800,  // Sekunden

        /* ---- Himmelsmodell ----
         * 'isotrop' oder 'hdkr'. Ab Werk das einfachere: es ist das, gegen
         * das alles andere geeicht ist. HDKR bringt den Sonnenkranz und die
         * Horizontaufhellung und lohnt erst, wenn die Aufheizkonstante
         * gemessen ist - vorher misst man Modell gegen Modell. */
        'himmelsmodell'  => 'isotrop',

        /* ---- Glaettung der Strahlung ----
         * Der Klarheitsindex springt bei durchziehenden Wolken erheblich.
         * Geglaettet wird die STRAHLUNG und nicht das Urteil: eine Wolke
         * soll die Rechnung nicht durcheinanderbringen, aber ein echter
         * Wetterwechsel soll ankommen. 0 schaltet ab. */
        'glaettung'      => 300,   // Sekunden gleitendes Mittel

        /* ---- Tagesbilanz je Raum ----
         * Wie viel Waerme hat dieser Raum heute schon geschluckt? Ein
         * Zimmer, das seit acht Uhr 3 kWh aufgenommen hat, ist voll, auch
         * wenn das Thermometer erst 24 Grad zeigt.
         *
         * AB WERK AUS (Gewicht 0). Der Anwender soll die Wattstundenzahl
         * erst eine Woche lang ANSEHEN, bevor er sie ins Urteil laesst -
         * sonst aendert eine Groesse das Verhalten, die er noch nie
         * gesehen hat. */
        'gewicht_bilanz' => 0,     // Prozent

        /* WATTSTUNDEN JE QUADRATMETER, NICHT JE RAUM.
         *
         * Bis 0.10.0 stand hier eine feste Zahl je Raum - 3000 Wh, ob
         * 5-Quadratmeter-Duschbad oder 25-Quadratmeter-Wohnzimmer. Das ist
         * physikalisch unsinnig: was einen Raum aufheizt, haengt an seiner
         * Masse, und die waechst mit der Grundflaeche. Das kleine Bad war
         * damit viel zu spaet voll und das grosse Zimmer viel zu frueh.
         *
         * 150 Wh/m2 mal 20 m2 sind dieselben 3000 Wh wie bisher - fuer den
         * mittelgrossen Raum aendert sich also nichts. Der Schluessel heisst
         * bewusst ANDERS als vorher: eine alte Zahl wie 3000 wuerde hier als
         * 3000 Wh/m2 gelesen und damit den Bilanzteil stillschweigend
         * abschalten. Ein umbenannter Schluessel faellt auf die Vorgabe
         * zurueck, und das ist die harmlose Richtung. */
        'bilanz_voll_qm' => 150,   // Wh je m2 Grundflaeche, ab denen der Raum voll ist

        /* Die Grundflaechen je Raum, in m2. Sie kommen aus der Projektdatei
         * (dort <C Type="Place" ... Sqm="25">) oder von Hand. */
        'raumflaechen'   => array(),

        /* Und was gilt fuer einen Raum, dessen Flaeche niemand kennt? NICHT
         * null - dann waere der Raum sofort voll und der Bilanzteil stuende
         * dauerhaft auf -1, ohne dass es jemand merkt. Ein mittlerer Wert
         * ist die ehrlichere Annahme, und der Begruendungssatz sagt dazu,
         * dass geschaetzt wurde. */
        'raumflaeche_vorgabe' => 20,   // m2

        /* ---- Vorabend: die Prognose fuer MORGEN ----
         * Wird morgen kuehler, darf die letzte Sonnenstunde heute herein.
         * Wird morgen heisser, ist jedes Watt von heute Abend eines zu
         * viel. Greift erst ab der eingestellten Stunde. AB WERK AUS. */
        'gewicht_morgen' => 0,     // Prozent
        'vorabend_ab'    => 16,    // Stunde

        /* ---- Nachtdaemmung ----
         * Ein geschlossener Rollladen ist nachts ein Waermeschutz. Dieselbe
         * Energiebilanz, nur mit umgekehrtem Vorzeichen und ohne Sonne.
         * AB WERK AUS - sie faehrt Rolllaeden, und das gehoert bewusst
         * eingeschaltet. */
        'daemmen_ein'    => 0,
        'daemm_grenze'   => 5,     // Grad C Aussenluft

        /* ---- Rueckmeldung der Stellung ----
         * Das Plugin liefert ein Urteil und sieht sonst nie, was Loxone
         * daraus gemacht hat. Genau daran ist der Vorfall entstanden, aus
         * dem dieses Plugin kommt. AB WERK AUS, weil es je Fenster einen
         * weiteren virtuellen Ausgang verlangt. */
        'stellung_ein'   => 0,
        'stellung_zu'    => 70,    // Prozent, ab hier gilt der Rollladen als gefahren
        'stellung_frist' => 900,   // Sekunden, bevor eine Abweichung gemeldet wird

        /* ---- Tagesbericht ----
         * Einmal am Abend eine Zeile, die das Plugin ueber Wochen bewertbar
         * macht. Kostet nichts und aendert nichts - deshalb ab Werk an. */
        'bericht_ein'    => 1,
        'bericht_stunde' => 22,

        /* ---- Gegenprobe gegen die PV-Ertragsprognose ----
         * KEINE zweite Wetterquelle: der gerechnete Wert bleibt der
         * gemessene. Weicht die gemeldete Strahlung ueber Tage systematisch
         * von der Prognose ab, ist wahrscheinlich der Geber verschmutzt -
         * dann wird gewarnt und nichts geaendert. AB WERK AUS. */
        'pv_gegenprobe'  => 0,
        'pv_abweichung'  => 25,    // Prozent
        /* 0.12.37 (Erweiterung E1): die Ertragsprognose nicht ueber Loxone (pv_prognose), sondern direkt aus dem
         * Haus-Thema haus/pv (Anbieter Weatherdata ab 0.9.10, Regeln/07): jetzt_w / kwp, also Watt je kWp - dieselbe
         * Groessenordnung wie W/m2. Gelesen vom abgekoppelten Leser (fb_haus_pv_leser_lauf()), nur bei live
         * empfangenem Zaehler, ok = 1 und datum = heute. AB WERK AUS; wirkt nur mit pv_gegenprobe. */
        'pv_haus_ein'    => 0,

        /* ---- Aufheizkonstante lernen ----
         * Je Raum den gerechneten Tageseintrag gegen die gemessene
         * Temperaturaenderung halten. Sammelt nur, greift nie ins Urteil
         * ein. AB WERK AUS. */
        'lernen_ein'     => 0,

        'mqtt_ein'       => 1,
        'mqtt_topic'     => 'fenster',
        /* Gruppe 3 / MQTT (0.12.19, Entwurf fb E11): Haken "Befehle ueber MQTT annehmen" der gemeinsamen
         * Befehlsbruecke - die Messwerte aus Loxone kommen damit ueber MQTT herein. AB WERK AUS (Hausstandard,
         * gemeinsam E13); einen zweiten Haken gibt es nicht, weil kein Befehl etwas schaltet. */
        'befehle_mqtt_ein' => 0,
        /* Gruppe 36 (0.12.20, Pruefbericht E4, E-E10): der HTTP-Endpunkt (webfrontend/html/index.php) hat einen
         * Schalter. Bei einer NEUINSTALLATION aus - die Werte gehen ueber das MQTT-Gateway V2 (Haken darueber). Eine
         * bestehende Anlage bekommt beim Update 1 (postupgrade.sh: fehlt = an), ihr HTTP-Weg bleibt. Aus heisst
         * HTTP 403 FENSTERBILANZ;OK=0;ERR=ENDPUNKT_AUS; der Selbsttest ?selftest=1 bleibt erreichbar. */
        'endpunkt_ein'   => 0,
        'aktionstoken'   => '',
        /* M4 (Durchgang 30.09.2026): das zuletzt verlassene Themenpraefix.
         * Beim Praefixwechsel werden die zurueckbehaltenen Themen darunter
         * sofort abgeraeumt; der UDP-Eingang des Gateways verwirft aber unter
         * Last, und die Deinstallation leert dieses Praefix deshalb ein
         * zweites Mal. Leer heisst: kein anderes Praefix war in Gebrauch.
         * Kein Schalter, keine Wirkung auf die Rechnung - nur ein Vermerk
         * (Bauart BatterieBMS 0.9.30). */
        'mqtt_praefix_alt' => '',
        /* Sonne-1 (Verbesserungsbau 01.10.2026, D): Sonnenstand und "Sonne
         * wirkt je Fassade" fuer andere Plugins (Beschattungswaechter) unter
         * haus/sonne/, fluechtig. AB WERK AUS - das Verhalten einer
         * eingerichteten Anlage aendert sich durch das Update nicht. Wirkt
         * nur mit mqtt_ein. Siehe fb_sonne_nachrichten(). */
        'sonne_teilen'   => 0,
        /* 0.12.37 (Erweiterung E2): je Raum die Sonnenlast fuer Klimageraete und andere Abnehmer unter
         * haus/sonne/raum/<raum>/ - jetzt durchs Glas, davon im Raum, in der Vorausschau und als Waermemenge des
         * Tages (fb_sonne_raeume()). AB WERK AUS; wirkt nur mit sonne_teilen und mqtt_ein, fluechtig wie der Rest von
         * haus/sonne, das Lebenszeichen bleibt haus/sonne/ts. */
        'sonne_raeume_ein' => 0,
    );
}

/**
 * Die Messwerte, die von aussen hereinkommen muessen.
 *
 * Schluessel => array(Pflicht, Einheit, Sprachschluessel).
 * Raumwerte kommen zusaetzlich unter 'ist.<raum>' und 'grenze.<raum>' herein;
 * sie stehen nicht in dieser Liste, weil ihre Namen aus der
 * Fensterkonfiguration stammen.
 */
function fb_messgroessen()
{
    return array(
        /* PFLICHT heisst: ohne diesen Wert gibt es KEIN Urteil. Die Spalte
         * ist die einzige Quelle dafuer - fb_rechnen() leitet die Sperre
         * daraus ab und fuehrt keine zweite Liste. Bis zum ersten Prueflauf
         * gab es zwei, und sie liefen auseinander: 'aussen' stand hier als
         * Pflicht, fehlte aber in der Sperre. Ergebnis war ein Fenster mit
         * OK=0 und trotzdem BESCHATTEN=1 - genau der Zustand, den der
         * Dateikopf ausschliesst.
         *
         * 'aussen' ist deshalb jetzt KEINE Pflicht mehr: die Groesse geht
         * nicht in das Urteil ein, sie steht nur in der Begruendung. Wer
         * einen ausgefallenen Aussenfuehler hat, soll deswegen nicht die
         * Beschattung verlieren.
         *
         * 'prognose1' (Hoechstwert von morgen) stand in der Fassung 0.9.0
         * schon einmal hier und wurde WIEDER ENTFERNT: der Wert wurde
         * entgegengenommen, abgelegt und nie benutzt, und ein Bedienelement
         * ohne Wirkung ist schlimmer als keines. Jetzt steht er wieder da,
         * aber erst, seit der Vorabend-Term ihn tatsaechlich liest. Die
         * Reihenfolge war Absicht: erst die Wirkung, dann die Eingabe. */
        /* Die vierte und fuenfte Spalte sind die GRENZEN, in denen ein
         * hereingereichter Wert ueberhaupt moeglich ist. Was darueber
         * hinausgeht, wird abgewiesen und gemeldet, nicht zurechtgebogen -
         * dieselbe Haltung wie bei jeder anderen Eingabe dieses Plugins.
         * Sie sind GEWAEHLT und nicht gemessen: 1600 W/m2 liegt ueber allem,
         * was auf der Erdoberflaeche waagerecht ankommt, und -60 bis +80
         * Grad umschliesst jede bewohnte Stelle mit reichlich Luft. */
        'strahlung'   => array(1, 'W/m2', 'FB_MESS.STRAHLUNG', 0.0, 1600.0),
        'prognose'    => array(1, 'C',    'FB_MESS.PROGNOSE', -60.0, 80.0),
        'aussen'      => array(0, 'C',    'FB_MESS.AUSSEN', -60.0, 80.0),
        /* Freiwillig, solange die zugehoerige Funktion abgeschaltet ist -
         * fb_messgroessen_pflicht() sieht nach, was WIRKLICH gebraucht wird.
         * Eine feste Pflichtspalte waere hier falsch: sie haengt an der
         * Konfiguration, nicht an der Groesse. */
        'prognose1'   => array(0, 'C',    'FB_MESS.PROGNOSE1', -60.0, 80.0),
        'pv_prognose' => array(0, 'W/m2', 'FB_MESS.PV', 0.0, 1600.0),
    );
}

/**
 * Welche Messgroessen sind bei DIESER Konfiguration Pflicht?
 *
 * 'prognose1' wird erst gebraucht, wenn der Vorabend-Term eingeschaltet ist;
 * 'aussen' erst, wenn die Nachtdaemmung laeuft; 'pv_prognose' seit 0.12.20 nie
 * (Gruppe 36). Was in EINEM Lauf gebraucht wird, sagt fb_messgroessen_noetig(). Eine feste Spalte in fb_messgroessen() haette
 * entweder zu viel verlangt oder zu wenig - und beides faellt erst auf, wenn
 * jemand eine Funktion einschaltet.
 */
function fb_messgroessen_pflicht($cfg)
{
    $pflicht = array();
    foreach (fb_messgroessen() as $name => $info) {
        if ($info[0]) { $pflicht[] = $name; }
    }
    if ((int) $cfg['gewicht_morgen'] > 0) { $pflicht[] = 'prognose1'; }
    if (!empty($cfg['daemmen_ein']))      { $pflicht[] = 'aussen'; }
    /* Gruppe 36 (0.12.20, Entscheidung 1): pv_prognose ist NIE Pflicht - sie greift nie ins Urteil ein (Vorgabe
     * pv_gegenprobe, H_PV_GEGENPROBE). Fehlt sie, ruht die Gegenprobe, und der Reiter Test sagt es. */
    return array_values(array_unique($pflicht));
}

/**
 * Gruppe 36 (0.12.20, T2-A, Entscheidung 1 Vorschlag 1; Entwurf 4.1): die Messgroessen, die in DIESEM Lauf gebraucht
 * werden - EINE Liste fuer die Sperre, fuer fehlend/ok/meldung (fb_rechnen()) und fuer den Reiter Test
 * (fb_probe_messwerte()). Bis 0.12.19 sperrte die Konfigurationsliste (fb_messgroessen_pflicht()), gemeldet wurde aber
 * nur die feste Pflichtspalte: ein fehlender Zusatzwert nahm still die Beschattung (ok=1, meldung leer, alle Fenster
 * keine_daten; Pruefbericht T2-A, Probe t2a.php).
 *   immer:     die Pflichtspalte von fb_messgroessen() (strahlung, prognose);
 *   prognose1: wenn der Vorabendteil ein Gewicht hat UND die Stunde >= vorabend_ab ist (vorher wird er nie gelesen);
 *   aussen:    wenn die Nachtdaemmung an ist UND die Sonne nicht ueber dem Horizont steht (dieselbe Bedingung wie die
 *              Daemmung in fb_rechnen());
 *   pv_prognose nie.
 * fb_messgroessen_pflicht() bleibt die KONFIGURATIONSSICHT (Spalte "Pflicht" der Befehle, Reiter Einbindung).
 */
function fb_messgroessen_noetig($cfg, $jetzt, $sonne_hoehe)
{
    $noetig = array();
    foreach (fb_messgroessen() as $name => $info) {
        if ($info[0]) { $noetig[] = $name; }
    }
    if ((int) $cfg['gewicht_morgen'] > 0 && (int) date('G', (int) $jetzt) >= (int) $cfg['vorabend_ab']) {
        $noetig[] = 'prognose1';
    }
    if (!empty($cfg['daemmen_ein']) && $sonne_hoehe !== null && (float) $sonne_hoehe <= 0.0) {
        $noetig[] = 'aussen';
    }
    return $noetig;
}

/**
 * Die Grundflaeche eines Raumes in m2 - und ob sie bekannt ist.
 *
 * Rueckgabe: array(Flaeche, geschaetzt). Das zweite Feld ist der Grund,
 * warum diese Funktion ueberhaupt existiert und nicht einfach ein
 * Array-Zugriff ist: eine geschaetzte Flaeche und eine gemessene sehen im
 * Ergebnis gleich aus, und der Begruendungssatz soll sie unterscheiden
 * koennen. Wer das nicht trennt, baut genau die stille Annahme ein, gegen
 * die dieses Plugin sonst durchgehend gebaut ist.
 */
function fb_raumflaeche($cfg, $raum)
{
    $raum = (string) $raum;
    if ($raum !== '' && isset($cfg['raumflaechen'][$raum])
        && (float) $cfg['raumflaechen'][$raum] > 0.0) {
        return array((float) $cfg['raumflaechen'][$raum], false);
    }
    return array(max(1.0, (float) $cfg['raumflaeche_vorgabe']), true);
}

/**
 * Welche Fensterzeilen stehen noch auf der VORGABEFLAECHE?
 *
 * Die Glasflaeche geht nicht in das Urteil ein - deshalb faellt eine
 * vergessene Flaeche im Betrieb nie auf. Sie bestimmt aber jede Wattzahl,
 * jede Wattstunde und damit die gemessene Aufheizkonstante. Ein Haus voller
 * 1,5-m2-Fenster liefert eine Konstante, die aussieht wie eine Messung und
 * keine ist.
 *
 * Verglichen wird gegen fb_fenster_vorgabe() und nicht gegen eine hier
 * hingeschriebene 1.5 - sonst waeren es zwei Wahrheiten, sobald jemand die
 * Vorgabe aendert.
 *
 * Rueckgabe: Liste der Kuerzel, aufsteigend nach Zeilennummer.
 */
function fb_flaeche_vorgabe($cfg = null)
{
    if ($cfg === null) { $cfg = fb_config(false); }
    $vorgabe = fb_fenster_vorgabe();
    $offen = array();
    foreach ((isset($cfg['fenster']) ? $cfg['fenster'] : array()) as $f) {
        if ((string) $f['kuerzel'] === '' || empty($f['aktiv'])) { continue; }
        if (abs((float) $f['flaeche'] - (float) $vorgabe['flaeche']) < 0.001) {
            $offen[] = (string) $f['kuerzel'];
        }
    }
    return $offen;
}

/** Die Grenzen fuer Raumwerte - sie stehen nicht in fb_messgroessen(), weil
 *  ihre Namen aus der Fensterkonfiguration stammen. */
function fb_raumgrenzen() { return array(-60.0, 80.0); }

/** Zahlencodes fuer Loxone. Dieselbe Zuordnung wie in der Sprachdatei. */
function fb_grund_nr()
{
    return array(
        'zu_wenig_sonne' => 0,
        'nicht_am_glas'  => 1,
        'verschattet'    => 2,
        'erwuenscht'     => 3,
        'raum_zu_warm'   => 4,
        'tag_zu_warm'    => 5,
        'raum_und_tag'   => 6,
        'abgeschaltet'   => 7,
        'raum_voll'      => 10,
        'morgen_zu_warm' => 11,
        'keine_daten'    => 9,
    );
}

/**
 * Eine JSON-Datei lesen. Rueckgabe: array(Daten, Zustand).
 *
 * Zustand ist 'ok', 'fehlt' oder 'kaputt'. Die Unterscheidung ist wichtig:
 * eine abgeschnittene Datei - Stromausfall mitten im Schreiben - ergibt
 * json_decode() === null. Wer daraus ein leeres Feld macht, schreibt
 * stillschweigend die Werkseinstellung zurueck und nimmt die noch heile
 * Zweitschrift gleich mit.
 */
function fb_json_lesen_geprueft($pfad)
{
    if (!is_file($pfad)) { return array(array(), 'fehlt'); }
    $roh = @file_get_contents($pfad);
    if ($roh === false) { return array(array(), 'kaputt'); }
    if (trim($roh) === '') { return array(array(), 'fehlt'); }
    $d = json_decode($roh, true);
    if (!is_array($d)) { return array(array(), 'kaputt'); }
    return array($d, 'ok');
}

/** Die bequeme Form fuer alles, wo ein leerer Stand kein Fehler ist. */
function fb_json_lesen($pfad)
{
    list($d, $z) = fb_json_lesen_geprueft($pfad);
    return $z === 'ok' ? $d : array();
}

/**
 * C3 (Durchgang 30.09.2026): eine LANGZEITDATEI lesen - bilanz.json,
 * lernen.json, pv.json. Rueckgabe array(Daten, Zustand) wie
 * fb_json_lesen_geprueft().
 *
 * Ist sie unlesbar (abgeschnitten, Stromausfall beim Schreiben), wird sie als
 * <name>.kaputt beiseitegelegt (liegt dort schon eine, mit Zeitstempel
 * dahinter) und EINMAL protokolliert; der Aufrufer schreibt dann keinen
 * kurzen Bestand darueber. Bis 0.12.10 las fb_json_lesen() sie als leer, und
 * der naechste Tageswechsel schrieb eine lernen.json mit einem Tag ueber die
 * mit 100 Tagen - ohne Datei und ohne Zeile (gemessen, Code-Pruefer Nr. 4).
 */
function fb_langzeit_lesen($pfad)
{
    list($d, $z) = fb_json_lesen_geprueft($pfad);
    if ($z !== 'kaputt') { return array($d, $z); }
    $ziel = $pfad . '.kaputt';
    if (file_exists($ziel)) { $ziel .= '.' . date('Ymd_His'); }
    $weg = @rename($pfad, $ziel);
    fb_log_wenn_neu('kaputt_' . basename($pfad), sprintf('%s war unlesbar (abgeschnitten?) und %s. '
        . 'Es wird nicht mit einem leeren Bestand darueber weitergeschrieben; der alte Inhalt '
        . 'laesst sich aus der beiseitegelegten Datei von Hand retten.', basename($pfad),
        $weg ? 'liegt jetzt als ' . basename($ziel) . ' daneben'
             : 'liess sich NICHT beiseitelegen'));
    return array(array(), 'kaputt');
}

/**
 * Erst in eine Nebendatei, dann umbenennen.
 *
 * Die Nebendatei traegt Prozessnummer und einen Zufallsanteil: Cron-Lauf,
 * Endpunkt und Oberflaeche koennen im selben Augenblick schreiben, und zwei
 * Schreiber in derselben .tmp ergaeben eine Mischung aus zwei Dokumenten,
 * also keines.
 *
 * Die Rechte werden VOR dem Inhalt gesetzt: sonst steht die Konfiguration
 * samt Wortzeichen fuer die Dauer des Schreibens mit den Rechten der umask
 * da. Verglichen wird die geschriebene Laenge, nicht gegen false - eine
 * abgebrochene Schreibung ist genauso kaputt wie gar keine, meldet sich aber
 * nicht als Fehler.
 */
function fb_json_schreiben($pfad, $daten, $rechte = null)
{
    $ordner = dirname($pfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return false; }
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    $tmp = $pfad . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
    $fh = @fopen($tmp, 'c');
    if ($fh === false) { return false; }
    if ($rechte !== null) { @chmod($tmp, $rechte); }
    $geschrieben = ftruncate($fh, 0) ? fwrite($fh, $json) : false;
    fflush($fh);
    fclose($fh);
    if ($geschrieben === false || $geschrieben !== strlen($json)) { @unlink($tmp); return false; }
    if (!@rename($tmp, $pfad)) { @unlink($tmp); return false; }
    return true;
}

/**
 * Traegt ein Konfigurationsstand INHALT? Inhalt heisst hier: ein lesbares
 * Objekt mit einem Wortzeichen - ohne das Wortzeichen ist eine Konfiguration
 * fuer den Miniserver wertlos, und es laesst sich nicht nachrechnen.
 * Dieselbe Regel wie preupgrade.sh und postinstall.sh (fb_inhalt ... token).
 */
function fb_hat_inhalt($d)
{
    return is_array($d) && isset($d['aktionstoken']) && is_string($d['aktionstoken'])
        && trim($d['aktionstoken']) !== '';
}

/**
 * Ist das ein brauchbares Wortzeichen? (C1, Durchgang 30.09.2026)
 *
 * Eine ZEICHENKETTE aus 1 bis 64 Buchstaben, Ziffern, Punkten, Unter- und
 * Bindestrichen - so weit, wie Wortzeichen im Bestand aussehen, und nur, was
 * ohne Kodierung in eine Adresse passt (Regeln/05: das Muster richtet sich
 * nach dem Bestand, nie enger). Ausgenommen ist die Zeichenkette, die PHP aus
 * einer Liste macht: sie ist oeffentlich bekannt.
 *
 * Bis 0.12.10 nahm eine zurueckgespielte Sicherung ein Wortzeichen als Liste
 * an; der Endpunkt wandelte es mit (string) um und liess danach jeden mit
 * dieser oeffentlich bekannten Zeichenkette herein, das Formularmerkmal hing
 * am selben Wort (gemessen, Code-Pruefer Nr. 1, Oberflaeche-Pruefer Nr. 1).
 */
function fb_token_gueltig($t)
{
    return is_string($t) && $t !== 'Array'
        && preg_match('/^[A-Za-z0-9_.\-]{1,64}\z/', $t) === 1;
}

/**
 * Hat fb_token() in diesem Aufruf ein Wortzeichen erzeugt? '' nein, 'neu'
 * (es gab keines), 'ersetzt' (es gab eines, das unbrauchbar war). Die
 * Oberflaeche zeigt es an - bis 0.12.10 stand es nur im Protokoll
 * (Code-Pruefer Nr. 2).
 */
function fb_token_gewuerfelt($setzen = null)
{
    static $w = '';
    if ($setzen !== null) { $w = (string) $setzen; }
    return $w;
}

/**
 * Die Zahlenfelder der Konfiguration: Schluessel => array(von, bis,
 * Nachkommastellen, Sprachschluessel der Beschriftung).
 *
 * EINE Tabelle fuer das Formular "Standort und Modell" und fuer das
 * Zurueckspielen einer Sicherung (C1): bis 0.12.10 stand sie nur im
 * Formular, und die Rueckspielung nahm jeden Wert (breite als Liste -> 1 Grad
 * Nord, tagesgrenze 999 -> still 35; gemessen, Oberflaeche-Pruefer Nr. 1).
 */
function fb_zahlfelder()
{
    return array(
        'breite'         => array(-90, 90, 5, 'EINST.L_BREITE'),
        'laenge'         => array(-180, 180, 5, 'EINST.L_LAENGE'),
        'tagesgrenze'    => array(10, 35, 0, 'EINST.L_TAGESGRENZE'),
        'spreizung_tag'  => array(1, 20, 0, 'EINST.L_SPREIZUNG_TAG'),
        'spreizung_raum' => array(5, 100, 0, 'EINST.L_SPREIZUNG_RAUM'),
        'gewicht_raum'   => array(0, 100, 0, 'EINST.L_GEWICHT_RAUM'),
        'gewicht_tag'    => array(0, 100, 0, 'EINST.L_GEWICHT_TAG'),
        'schwelle_ein'   => array(1, 100, 0, 'EINST.L_SCHWELLE_EIN'),
        'schwelle_aus'   => array(0, 99, 0, 'EINST.L_SCHWELLE_AUS'),
        'e_ref'          => array(50, 1000, 0, 'EINST.L_E_REF'),
        'albedo'         => array(0, 90, 0, 'EINST.L_ALBEDO'),
        'iam_b0'         => array(0, 50, 0, 'EINST.L_IAM'),
        'hoechstalter'   => array(60, 86400, 0, 'EINST.L_HOECHSTALTER'),
        'rechentakt'     => array(10, 3600, 0, 'EINST.L_RECHENTAKT'),
        'vorschau'       => array(0, 10800, 0, 'EINST.L_VORSCHAU'),
        'glaettung'      => array(0, 3600, 0, 'EINST.L_GLAETTUNG'),
        'gewicht_bilanz' => array(0, 100, 0, 'EINST.L_GEWICHT_BILANZ'),
        'bilanz_voll_qm' => array(10, 2000, 0, 'EINST.L_BILANZ_VOLL'),
        'raumflaeche_vorgabe' => array(1, 1000, 0, 'EINST.L_RAUMFLAECHE_VORGABE'),
        'gewicht_morgen' => array(0, 100, 0, 'EINST.L_GEWICHT_MORGEN'),
        'vorabend_ab'    => array(0, 23, 0, 'EINST.L_VORABEND_AB'),
        'daemm_grenze'   => array(-30, 25, 0, 'EINST.L_DAEMM_GRENZE'),
        'stellung_zu'    => array(1, 100, 0, 'EINST.L_STELLUNG_ZU'),
        'stellung_frist' => array(60, 86400, 0, 'EINST.L_STELLUNG_FRIST'),
        'bericht_stunde' => array(0, 23, 0, 'EINST.L_BERICHT_STUNDE'),
        'pv_abweichung'  => array(5, 90, 0, 'EINST.L_PV_ABWEICHUNG'),
    );
}

/** Dasselbe je Fensterzeile: Feld => array(von, bis, Nachkommastellen, Beschriftung). */
function fb_fenster_zahlfelder()
{
    return array(
        'azimut'        => array(0, 359, 0, 'EINST.L_AZIMUT'),
        'neigung'       => array(0, 90, 0, 'EINST.L_NEIGUNG'),
        'flaeche'       => array(0.1, 30.0, 2, 'EINST.L_FLAECHE'),
        'gwert'         => array(5, 95, 0, 'EINST.L_GWERT'),
        'traegheit'     => array(0, 50, 0, 'EINST.L_TRAEGHEIT'),
        'dach_tiefe'    => array(0, 300, 0, 'EINST.L_DACH_TIEFE'),
        'dach_hoehe'    => array(0, 300, 0, 'EINST.L_DACH_HOEHE'),
        'fenster_hoehe' => array(20, 400, 0, 'EINST.L_FENSTER_HOEHE'),
        'blend_hoehe'   => array(0, 60, 0, 'EINST.L_BLEND_HOEHE'),
        'blend_winkel'  => array(5, 89, 0, 'EINST.L_BLEND_WINKEL'),
    );
}

/** Die Haken der Konfiguration (0 oder 1). */
function fb_haken_felder()
{
    return array('daemmen_ein', 'stellung_ein', 'bericht_ein', 'pv_gegenprobe',
                 'lernen_ein', 'mqtt_ein', 'sonne_teilen', 'befehle_mqtt_ein', 'endpunkt_ein',
                 'pv_haus_ein', 'sonne_raeume_ein');   // 0.12.37 (E1, E2)
}

function fb_haken_ok($w)
{
    return $w === 0 || $w === 1 || $w === true || $w === false || $w === '0' || $w === '1';
}

/**
 * Eine Zahl PRUEFEN, nicht zurechtbiegen - fuer Formular und Sicherung.
 *
 * Rueckgabe array(Wert|null, Grund). Grund '' heisst gueltig, sonst 'zahl'
 * (keine Zahl), 'ganz' (Nachkommastellen, wo eine ganze Zahl verlangt ist),
 * 'stellen' (mehr Nachkommastellen als erlaubt) oder 'bereich'. Bis 0.12.10
 * rundete das Formular still (tagesgrenze 20.6 -> 21, f_flaeche 1.234 ->
 * 1.23; gemessen, Oberflaeche-Pruefer Nr. 5).
 */
function fb_zahl_pruefen($w, $von, $bis, $nachkomma = 0)
{
    if (is_int($w) || is_float($w)) {
        $f = (float) $w;
    } elseif (is_string($w)) {
        $s = str_replace(',', '.', trim($w));
        if ($s === '' || !is_numeric($s)) { return array(null, 'zahl'); }
        $f = (float) $s;
    } else {
        return array(null, 'zahl');
    }
    if (!is_finite($f)) { return array(null, 'zahl'); }
    $n = (int) $nachkomma;
    if (abs($f - round($f, $n)) > 1e-9 * max(1.0, abs($f))) {
        return array(null, $n === 0 ? 'ganz' : 'stellen');
    }
    if ($f < $von || $f > $bis) { return array(null, 'bereich'); }
    return array($n > 0 ? round($f, $n) : (int) round($f), '');
}

/** Ein Wert fuer eine Meldung: Skalare als Text (gekuerzt), alles andere als Art. */
function fb_sich_zeigen($w)
{
    if (is_bool($w)) { return $w ? 'true' : 'false'; }
    if ($w === null) { return 'null'; }
    if (is_scalar($w)) {
        $s = (string) $w;
        return strlen($s) > 40 ? substr($s, 0, 40) . '...' : $s;
    }
    return '[' . gettype($w) . ']';
}

/**
 * Ist das ein brauchbares MQTT-Themenpraefix? Kleinbuchstaben, Ziffern,
 * Binde- und Unterstrich, Ebenen durch GENAU einen Schraegstrich getrennt,
 * keiner am Rand (M9: "haus//fb" wurde bis 0.12.10 angenommen, angezeigt als
 * haus//fb/..., gesendet als haus/fb/...; MQTT-Pruefer B9).
 */
function fb_thema_gueltig($t)
{
    return is_string($t) && preg_match('#^[a-z0-9_\-]+(?:/[a-z0-9_\-]+)*\z#', $t) === 1;
}

/**
 * Die Konfiguration lesen.
 *
 * $erzeugen = false bedeutet: NUR lesen. Kein mkdir, kein Zurueckschreiben,
 * kein Beiseitelegen. Der unangemeldete Endpunkt ruft ausschliesslich so
 * auf - wer sich nicht ausweisen kann, legt nichts an, auch nichts
 * Harmloses.
 */
function fb_config($erzeugen = true)
{
    $p = fb_paths();
    list($roh, $zustand) = fb_json_lesen_geprueft($p['config']);

    if ($zustand === 'kaputt') {
        if ($erzeugen) {
            @rename($p['config'], $p['config'] . '.kaputt');
            fb_log('Die Konfiguration war unlesbar und liegt jetzt als '
                 . basename($p['config']) . '.kaputt daneben.');
        }
        $zustand = 'fehlt';
        $roh = array();
    }

    /* NACH INHALT, NICHT NACH LESBARKEIT. Eine lesbare Konfiguration ohne
     * Wortzeichen - postinstall.sh legt '{}' an, wenn die Rueckholung
     * scheitert - galt bis 0.12.9 als heil: die Zweitschrift MIT Wortzeichen
     * wurde nie gefragt, fb_token() wuerfelte ein neues, und
     * fb_config_speichern() ueberschrieb damit auch die Zweitschrift (in WSL
     * gemessen, Pruefung-Beschattung_Fensterbilanz-0.12.10, Fall Z20).
     * Traegt die Zweitschrift ein Wortzeichen und die Konfiguration keines,
     * gilt die Zweitschrift; der verdraengte Stand bleibt als .kaputt (0600)
     * liegen. Bauart sp_zweitschrift_ziehen() aus Sprachsteuerung 0.11.7. */
    if ($zustand === 'ok' && !fb_hat_inhalt($roh)) {
        list($sicher, $zs) = fb_json_lesen_geprueft($p['sicherung']);
        if ($zs === 'ok' && fb_hat_inhalt($sicher)) {
            if ($erzeugen) {
                $weg = $p['config'] . '.kaputt';
                if (@copy($p['config'], $weg)) { @chmod($weg, 0600); }
                if (fb_json_schreiben($p['config'], $sicher, 0600)) {
                    fb_log('Die Konfiguration trug kein Wortzeichen, die Zweitschrift traegt eines - '
                         . 'sie ist zurueckgespielt. Der verdraengte Stand liegt als '
                         . basename($weg) . ' daneben.');
                }
            }
            $roh = $sicher;
        }
    }

    if ($zustand === 'fehlt') {
        list($sicher, $zs) = fb_json_lesen_geprueft($p['sicherung']);
        if ($zs === 'ok') {
            $roh = $sicher;
            if ($erzeugen) {
                if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
                fb_json_schreiben($p['config'], $roh, 0600);
                fb_log('Konfiguration aus der Zweitschrift wiederhergestellt.');
            }
        }
    }

    $cfg = array_merge(fb_vorgaben(), is_array($roh) ? $roh : array());
    return fb_config_richten($cfg);
}

/**
 * Die Werte in ihre Grenzen bringen.
 *
 * Steht getrennt vom Lesen, weil der Speicher-Handler dieselbe Begrenzung
 * braucht - zwei Kopien waeren zwei Wahrheiten.
 */
function fb_config_richten($cfg)
{
    if (!isset($cfg['fenster']) || !is_array($cfg['fenster'])) { $cfg['fenster'] = array(); }
    for ($i = 0; $i < FB_FENSTER; $i++) {
        $f = isset($cfg['fenster'][$i]) && is_array($cfg['fenster'][$i])
             ? $cfg['fenster'][$i] : array();
        $f += fb_fenster_vorgabe();
        $f['kuerzel']   = fb_kuerzel_richten($f['kuerzel']);
        $f['name']      = trim((string) $f['name']);
        $f['raum']      = fb_raumschluessel_richten($f['raum']);
        $f['horizont']  = trim((string) $f['horizont']);
        $f['aktiv']     = empty($f['aktiv']) ? 0 : 1;
        $f['raumwerte'] = empty($f['raumwerte']) ? 0 : 1;
        /* Raumwerte ohne Raumschluessel sind ein Haken ohne Wirkung. Bis
         * zum ersten Prueflauf blieb er stehen: der Speicher-Handler meldete
         * ihn zwar, blockierte aber nicht, und danach rechnete das Plugin
         * dauerhaft OHNE Raumteil - mit OK=1 und ohne dass es irgendwo
         * ausser im Begruendungssatz stand. Jetzt ist die Konfiguration
         * eindeutig: kein Raum, kein Haken. */
        if ($f['raum'] === '') { $f['raumwerte'] = 0; }
        $f['azimut']    = (int) fb_klemme((int) $f['azimut'], 0, 359);
        $f['neigung']   = (int) fb_klemme((int) $f['neigung'], 0, 90);
        $f['flaeche']   = round(fb_klemme((float) $f['flaeche'], 0.1, 30.0), 2);
        $f['gwert']     = (int) fb_klemme((int) $f['gwert'], 5, 95);
        $f['traegheit'] = (int) fb_klemme((int) $f['traegheit'], 0, 50);
        $f['dach_tiefe']    = (int) fb_klemme((int) $f['dach_tiefe'], 0, 300);
        $f['dach_hoehe']    = (int) fb_klemme((int) $f['dach_hoehe'], 0, 300);
        $f['fenster_hoehe'] = (int) fb_klemme((int) $f['fenster_hoehe'], 20, 400);
        $f['blend_hoehe']  = (int) fb_klemme((int) $f['blend_hoehe'], 0, 60);
        $f['blend_winkel'] = (int) fb_klemme((int) $f['blend_winkel'], 5, 89);
        $f['daemmen']      = empty($f['daemmen']) ? 0 : 1;
        $cfg['fenster'][$i] = $f;
    }
    $cfg['breite']         = round(fb_klemme((float) $cfg['breite'], -90.0, 90.0), 5);
    $cfg['laenge']         = round(fb_klemme((float) $cfg['laenge'], -180.0, 180.0), 5);
    $cfg['albedo']         = (int) fb_klemme((int) $cfg['albedo'], 0, 90);
    $cfg['iam_b0']         = (int) fb_klemme((int) $cfg['iam_b0'], 0, 50);
    $cfg['e_ref']          = (int) fb_klemme((int) $cfg['e_ref'], 50, 1000);
    $cfg['tagesgrenze']    = (int) fb_klemme((int) $cfg['tagesgrenze'], 10, 35);
    $cfg['spreizung_tag']  = (int) fb_klemme((int) $cfg['spreizung_tag'], 1, 20);
    $cfg['spreizung_raum'] = (int) fb_klemme((int) $cfg['spreizung_raum'], 5, 100);
    $cfg['gewicht_raum']   = (int) fb_klemme((int) $cfg['gewicht_raum'], 0, 100);
    $cfg['gewicht_tag']    = (int) fb_klemme((int) $cfg['gewicht_tag'], 0, 100);
    $cfg['schwelle_ein']   = (int) fb_klemme((int) $cfg['schwelle_ein'], 1, 100);
    $cfg['schwelle_aus']   = (int) fb_klemme((int) $cfg['schwelle_aus'], 0, 99);
    $cfg['hoechstalter']   = (int) fb_klemme((int) $cfg['hoechstalter'], 60, 86400);
    $cfg['rechentakt']     = (int) fb_klemme((int) $cfg['rechentakt'], 10, 3600);
    $cfg['vorschau']       = (int) fb_klemme((int) $cfg['vorschau'], 0, 10800);
    $cfg['glaettung']      = (int) fb_klemme((int) $cfg['glaettung'], 0, 3600);
    $cfg['gewicht_bilanz'] = (int) fb_klemme((int) $cfg['gewicht_bilanz'], 0, 100);
    $cfg['bilanz_voll_qm'] = (int) fb_klemme((int) $cfg['bilanz_voll_qm'], 10, 2000);
    $cfg['raumflaeche_vorgabe'] = (int) fb_klemme((int) $cfg['raumflaeche_vorgabe'], 1, 1000);
    /* Die Raumflaechen werden hier genauso gerichtet wie jede andere
     * Eingabe: Schluessel durch dieselbe Siebfunktion wie der Raumschluessel
     * am Fenster - sonst zeigt eine Flaeche auf einen Raum, den es nicht
     * gibt, und niemand sieht es. Eine Flaeche 0 heisst "unbekannt" und
     * wird geloescht statt gespeichert. */
    $rf = array();
    if (isset($cfg['raumflaechen']) && is_array($cfg['raumflaechen'])) {
        foreach ($cfg['raumflaechen'] as $r => $q) {
            $r = fb_raumschluessel_richten($r);
            if ($r === '') { continue; }
            $q = round(fb_klemme((float) $q, 0.0, 1000.0), 1);
            if ($q <= 0.0) { continue; }
            $rf[$r] = $q;
        }
    }
    ksort($rf);
    $cfg['raumflaechen'] = $rf;
    $cfg['gewicht_morgen'] = (int) fb_klemme((int) $cfg['gewicht_morgen'], 0, 100);
    $cfg['vorabend_ab']    = (int) fb_klemme((int) $cfg['vorabend_ab'], 0, 23);
    $cfg['daemmen_ein']    = empty($cfg['daemmen_ein']) ? 0 : 1;
    $cfg['daemm_grenze']   = (int) fb_klemme((int) $cfg['daemm_grenze'], -30, 25);
    $cfg['stellung_ein']   = empty($cfg['stellung_ein']) ? 0 : 1;
    $cfg['stellung_zu']    = (int) fb_klemme((int) $cfg['stellung_zu'], 1, 100);
    $cfg['stellung_frist'] = (int) fb_klemme((int) $cfg['stellung_frist'], 60, 86400);
    $cfg['bericht_ein']    = empty($cfg['bericht_ein']) ? 0 : 1;
    $cfg['bericht_stunde'] = (int) fb_klemme((int) $cfg['bericht_stunde'], 0, 23);
    $cfg['pv_gegenprobe']  = empty($cfg['pv_gegenprobe']) ? 0 : 1;
    $cfg['pv_abweichung']  = (int) fb_klemme((int) $cfg['pv_abweichung'], 5, 90);
    $cfg['lernen_ein']     = empty($cfg['lernen_ein']) ? 0 : 1;
    $cfg['himmelsmodell']  = in_array((string) $cfg['himmelsmodell'],
                                      array('isotrop', 'hdkr'), true)
                             ? (string) $cfg['himmelsmodell'] : 'isotrop';
    $cfg['mqtt_ein']       = empty($cfg['mqtt_ein']) ? 0 : 1;
    $cfg['befehle_mqtt_ein'] = empty($cfg['befehle_mqtt_ein']) ? 0 : 1;   // Gruppe 3 / MQTT
    $cfg['endpunkt_ein']   = empty($cfg['endpunkt_ein']) ? 0 : 1;   // Gruppe 36 (0.12.20)
    $cfg['sonne_teilen']   = empty($cfg['sonne_teilen']) ? 0 : 1;   // Sonne-1
    $cfg['pv_haus_ein']    = empty($cfg['pv_haus_ein']) ? 0 : 1;    // 0.12.37 (E1)
    $cfg['sonne_raeume_ein'] = empty($cfg['sonne_raeume_ein']) ? 0 : 1;   // 0.12.37 (E2)
    $t = preg_replace('#[^a-z0-9_/\-]#', '', strtolower(is_string($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : ''));
    /* M9 (Durchgang 30.09.2026): doppelte Schraegstriche zusammenziehen wie
     * fb_mqtt_thema() beim Senden - sonst zeigte die Oberflaeche haus//fb/...,
     * gesendet wurde unter haus/fb/... (gemessen, MQTT-Pruefer B9). Das
     * Formular und die Sicherung weisen ein solches Praefix vorher ab; das
     * hier ist die zweite Linie fuer eine von Hand geaenderte Datei. */
    $t = preg_replace('#/+#', '/', $t);
    $cfg['mqtt_topic'] = trim($t, '/') !== '' ? trim($t, '/') : 'fenster';
    $cfg['mqtt_praefix_alt'] = (isset($cfg['mqtt_praefix_alt']) && fb_thema_gueltig($cfg['mqtt_praefix_alt'])
                                && $cfg['mqtt_praefix_alt'] !== $cfg['mqtt_topic'])
                               ? $cfg['mqtt_praefix_alt'] : '';
    /* Die Ausschaltschwelle muss unter der Einschaltschwelle liegen, sonst
     * gibt es keine Hysterese, sondern ein Flattern am Schwellwert. Hier
     * wird NICHT zurechtgebogen, sondern angeglichen und im Reiter Test
     * gemeldet - der Speicher-Handler weist die Eingabe schon vorher ab. */
    if ($cfg['schwelle_aus'] >= $cfg['schwelle_ein']) {
        $cfg['schwelle_aus'] = max(0, $cfg['schwelle_ein'] - 1);
    }

    /* DIE LISTE WIRD GEKAPPT - die Schleife oben SETZT nur die Indizes
     * 0 bis FB_FENSTER-1, sie entfernt nichts.
     *
     * Bis 0.12.6 blieben Eintraege ab Index 30 unberuehrt liegen: ohne
     * gesaeubertes Kuerzel, ohne geklemmten Azimut, ohne geklemmte
     * Neigung. fb_rechnen(), fb_fenster() und fb_bilanz_fortschreiben()
     * laufen aber ueber die GANZE Liste. Gemessen an einer Sicherung mit
     * 40 Zeilen: Zeile 35 behielt das Kuerzel "A;OK=1" und wurde
     * mitgerechnet - daraus wurden die Feldnamen "A;OK=1URTEIL" und so
     * fort, also Semikolon und Gleichheitszeichen mitten in der
     * Statuszeile, an der Loxone seine Suchtexte ansetzt. Hereingekommen
     * ist die Zeile ueber das Zurueckspielen einer Sicherung; das
     * Formular hat sie nie zugelassen. */
    $cfg['fenster'] = array_slice($cfg['fenster'], 0, FB_FENSTER);

    /* KUERZEL SIND EINDEUTIG - und zwar auf JEDEM Weg.
     *
     * Der Speicher-Handler beanstandet ein doppeltes Kuerzel seit jeher
     * (FEHLER.KUERZEL_DOPPELT). Die Rueckspielung tat es nicht, und die
     * Wirkung war still: fb_felderwerte() und fb_mqtt_nachrichten()
     * schreiben je Kuerzel EINEN Satz Felder, das zweite Fenster
     * ueberschreibt also das erste. Gemessen an zwei Fenstern mit dem
     * Kuerzel WOZI - Sued 1406 W mit Urteil -100, Nord 435 W mit Urteil 0:
     * an den Miniserver ging 435 und 0. Das Fenster, das Beschattung
     * verlangte, war unsichtbar, und keine Zeile hat es gesagt.
     *
     * Geleert wird das ZWEITE Vorkommen, nicht das erste: die obere Zeile
     * ist die aeltere, und ein Fenster ohne Kuerzel ist ohnehin nicht
     * aktiv (fb_fenster() ueberspringt es). Gemeldet wird es dort, wo ein
     * Mensch hinsieht - im Reiter Test und beim Speichern. */
    $gesehen = array();
    foreach ($cfg['fenster'] as $i => $f) {
        $k = isset($f['kuerzel']) ? (string) $f['kuerzel'] : '';
        if ($k === '') { continue; }
        $gross = strtoupper($k);
        if (isset($gesehen[$gross])) {
            $cfg['fenster'][$i]['kuerzel'] = '';
            $cfg['fenster'][$i]['aktiv'] = 0;
        } else {
            $gesehen[$gross] = $i;
        }
    }
    return $cfg;
}

/**
 * Das Kuerzel eines Fensters - es wird zum Namen des virtuellen Eingangs
 * und zum MQTT-Zweig. Erlaubt sind Buchstaben, Ziffern und der
 * Unterstrich; alles andere wird ENTFERNT und nicht ersetzt, damit aus
 * "EG Wohnzimmer" nicht "EG_Wohnzimmer" mit stillschweigend anderer
 * Bedeutung wird. Der Handler meldet, wenn dabei etwas wegfaellt.
 */
function fb_kuerzel_richten($s)
{
    return substr(preg_replace('/[^A-Za-z0-9_]/', '', (string) $s), 0, 16);
}

/** Der Raumschluessel steht in Messwertnamen wie 'ist.wohnen'. */
function fb_raumschluessel_richten($s)
{
    return substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string) $s)), 0, 20);
}

/**
 * Speichern - und die Zweitschrift aus DENSELBEN Daten schreiben.
 *
 * Zuerst schreiben, dann zuruecklesen - und nur, wenn das gelingt, die
 * Zweitschrift erneuern. Wer die frisch geschriebene Datei ueber die
 * Sicherung kopiert, reisst bei einer beschaedigten Konfiguration die noch
 * heile Sicherung mit.
 */
/**
 * Die Sperre um LESEN, AENDERN und SCHREIBEN der Konfiguration.
 *
 * fb_config_speichern() allein genuegt nicht. Der Ablauf in jedem
 * Speicher-Handler ist: Konfiguration lesen, einen Teil aendern, ganz
 * zurueckschreiben. Laufen zwei Handler gleichzeitig - zwei Reiter im
 * Browser, zwei Bediener -, liest der zweite den Stand VOR der Aenderung des
 * ersten und schreibt sie damit weg. Gemessen an zwei parallelen Formularen
 * (Modell und MQTT): in sechs von acht Durchgaengen ging eine der beiden
 * Aenderungen verloren, und BEIDE Seiten meldeten "gespeichert".
 *
 * Die Sperre gehoert deshalb um den ganzen Vorgang und nicht nur um das
 * Schreiben. Der Aufrufer holt sie vor fb_config() und gibt sie nach
 * fb_config_speichern() zurueck.
 *
 * NICHT verschachteln: flock() auf zwei Griffen derselben Datei im selben
 * Prozess blockiert sich selbst. Deshalb benutzt auch fb_token() genau
 * diese Sperre und keine zweite.
 */
function fb_config_sperre()
{
    /* 0.12.37 (fremder Pruefer C2): verschachtelt aufrufbar. Haelt DIESER Vorgang die Sperre schon, kommt ein Merkzeichen
     * (true) zurueck statt eines zweiten Griffs - flock() auf einem zweiten Griff derselben Datei blockierte sich
     * selbst. Damit duerfen fb_ansage_post(), fb_ansage_token_pflegen() und fb_cfg_vervollstaendigen() die Sperre
     * nehmen, auch wenn ein Rufer (etwa das Sicherungsmodul) sie schon haelt. */
    if (!empty($GLOBALS['fb_config_sperre_tiefe'])) {
        $GLOBALS['fb_config_sperre_tiefe']++;
        return true;
    }
    $p = fb_paths();
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true)
        && !is_dir($p['datadir'])) {
        return null;
    }
    $fp = @fopen($p['datadir'] . '/config.lock', 'c+');
    if ($fp === false) { return null; }
    if (!@flock($fp, LOCK_EX)) { fclose($fp); return null; }
    $GLOBALS['fb_config_sperre_tiefe'] = 1;
    return $fp;
}

/** Die Gegenstelle zu fb_config_sperre(). Vertraegt auch null und das Merkzeichen true (0.12.37). */
function fb_config_freigeben($fp)
{
    if ($fp === true) {
        if (!empty($GLOBALS['fb_config_sperre_tiefe'])) { $GLOBALS['fb_config_sperre_tiefe']--; }
        return;
    }
    if ($fp) { @flock($fp, LOCK_UN); fclose($fp); $GLOBALS['fb_config_sperre_tiefe'] = 0; }
}

function fb_config_speichern($cfg, $lade_behalten = true)
{
    $p = fb_paths();
    /* 0.12.41 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld, das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten Wert. Nicht beim
     * Zurueckspielen, beim Vervollstaendigen (schreibt Dateiwerte) und beim Knopf "Angezeigte Werte uebernehmen". */
    if ($lade_behalten && is_array($cfg)) { $cfg = fb_lade_behalten($cfg); }
    if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0700, true); }
    if (!fb_json_schreiben($p['config'], $cfg, 0600)) { return false; }
    list($zurueck, $zustand) = fb_json_lesen_geprueft($p['config']);
    if ($zustand !== 'ok') {
        fb_log('Die Konfiguration liess sich nach dem Schreiben nicht zuruecklesen. '
             . 'Die Zweitschrift bleibt unangetastet.');
        return false;
    }
    fb_json_schreiben($p['sicherung'], $zurueck, 0600);
    return true;
}

/**
 * Die Konfiguration VERVOLLSTAENDIGEN, nicht nur ergaenzen.
 *
 * Ergaenzen heisst: beim Lesen tritt fuer einen fehlenden Schluessel seine
 * Vorgabe ein - die Datei bleibt lueckenhaft, und "fehlt" ist von "steht
 * auf dem Vorgabewert" nicht mehr zu unterscheiden. Vervollstaendigen
 * heisst: der fehlende Schluessel wird EINMAL mit seiner Vorgabe
 * hineingeschrieben.
 *
 * Verglichen wird gegen die ROHE Datei, nicht gegen die schon gemergte
 * Konfiguration - sonst faende die Pruefung nie etwas. array_key_exists()
 * und nicht isset(): isset() haelt einen leeren Wert fuer nicht vorhanden
 * und wuerde eine bewusst geleerte Angabe bei jedem Lauf zurueckschreiben.
 *
 * NUR aus dem angemeldeten Bereich aufrufen - die Funktion schreibt.
 * Rueckgabe: die Namen der Schluessel, die gefehlt haben.
 */
/* ==================================================================
 * Lade-Beanstandungen (0.12.41; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * fb_config_richten() bringt eine von Hand verbogene Datei fuer den Betrieb in ihre Grenzen (Zeichen entfernt,
 * geklemmt, angeglichen, ein doppeltes Kuerzel abgeschaltet). Das bleibt - aber jede solche Ersetzung wird gemeldet
 * (Reiter Test rot, Seite gelb, einmal ins Protokoll) und nie in die Datei zurueckgeschrieben.
 * ================================================================== */

/** Die rohen Werte der Konfigurationsdatei (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function fb_lade_roh()
{
    list($roh, $zustand) = fb_json_lesen_geprueft(fb_paths()['config']);
    return ($zustand === 'ok' && is_array($roh)) ? $roh : null;
}

/** Die Beschreibung fuer die Lade-Beanstandungen; geheim sind die Sprechtoken (aktionstoken immer). $maskiert = false
 *  fuer die Selbstpruefung (Text, maskiert bei der Ausgabe). */
function fb_lade_b($maskiert = true)
{
    $b = fb_sicherung_beschreibung();
    $b['geheim'] = array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim());
    $b['e'] = $maskiert ? 'fb_e' : function ($s) { return (string) $s; };
    return $b;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function fb_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = fb_tts($cfg); }
    return $cfg;
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst fb_config(false)). */
function fb_lade_beanstandungen($cfg = null, $maskiert = true)
{
    $d = fb_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(fb_lade_b($maskiert), $d, fb_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function fb_lade_behalten(array $cfg)
{
    $d = fb_lade_roh();
    if ($d === null) { return $cfg; }
    $v = fb_lade_verwendet();
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(fb_lade_b(false), $d, $v));
    return $cfg;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function fb_lade_melden(array $beanst)
{
    $d = fb_paths()['datadir'];
    if ($d === '' || !is_dir($d)) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) {
        fb_log(sicherung_lade_protokollzeile($beanst));
    }
}

function fb_cfg_vervollstaendigen()
{
    $p = fb_paths();
    list($roh, $zustand) = fb_json_lesen_geprueft($p['config']);
    if ($zustand !== 'ok') { $roh = array(); }
    $fehlten = array();
    foreach (fb_vorgaben() as $k => $v) {
        if (!array_key_exists($k, $roh)) { $fehlten[] = $k; }
    }
    if ($fehlten) {
        /* Gleiche Bauart wie C2 (0.12.37): lesen und schreiben unter der Sperre - die Seite ruft das bei jedem Oeffnen,
         * auch waehrend ein anderes Formular speichert. */
        $fp = fb_config_sperre();
        $cfg = fb_config();
        /* 0.12.41 (Lade-Beanstandungen, Regeln/05 "Vervollstaendigen, Bauform Docker NG"): geschrieben werden die
         * WERTE AUS DER DATEI plus die fehlenden Schluessel (mit dem Wert, den fb_config() liefert); bis 0.12.40 die
         * ganze gerichtete Konfiguration - ein doppeltes Kuerzel schaltete dabei ein Fenster still aus. */
        $fb_neu = is_array($roh) ? $roh : array();
        foreach ($fehlten as $fb_k) { $fb_neu[$fb_k] = array_key_exists($fb_k, $cfg) ? $cfg[$fb_k] : fb_vorgaben()[$fb_k]; }
        fb_config_speichern($fb_neu, false);
        fb_config_freigeben($fp);
        fb_log('Konfiguration vervollstaendigt: ' . implode(', ', $fehlten));
    }
    return $fehlten;
}

/**
 * Die belegten Fenster - Schluessel ist die ZEILENNUMMER, nicht die
 * laufende Nummer der belegten Zeilen.
 *
 * Warum das wichtig ist: der Rechenkern und die Oberflaeche muessen
 * dieselbe Nummer meinen. Zaehlt eine Seite nach der Zeile und die andere
 * nach den belegten Zeilen, genuegt eine leere Zeile dazwischen, und der
 * virtuelle Eingang eines Fensters zeigt den Wert eines anderen - ohne
 * Fehler, ohne Meldung, nur mit falschen Werten.
 */
function fb_fenster($erzeugen = true)
{
    $out = array();
    $nr = 0;
    foreach (fb_config($erzeugen)['fenster'] as $f) {
        $nr++;
        if ($f['kuerzel'] === '') { continue; }
        $f['nr'] = $nr;
        $out[$nr] = $f;
    }
    return $out;
}

function fb_token_erzeugen($laenge = 24)
{
    $z = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) { $t .= $z[random_int(0, strlen($z) - 1)]; }
    return $t;
}

/**
 * Das Aktionstoken holen, bei Bedarf erzeugen - hinter einer Dateisperre.
 *
 * NUR aus dem angemeldeten Bereich aufrufen: die Funktion schreibt. Der
 * Endpunkt liest das Token aus fb_config(false) und erzeugt keines.
 *
 * Ohne Sperre koennen zwei gleichzeitige Aufrufe je ein eigenes Token
 * erzeugen und nacheinander speichern. Der zuerst angezeigte Wert waere
 * dann schon ueberholt, und die daraus gebaute Loxone-Vorlage truege ein
 * Token, das nicht mehr gilt.
 */
function fb_token()
{
    /* C1 (Durchgang 30.09.2026): geprueft wird mit fb_token_gueltig(), nicht
     * mit (string). Ein Wortzeichen als Liste wurde bis 0.12.10 zu der
     * Zeichenkette, die PHP aus Listen macht, und galt (unter PHP 8 mit
     * Warnung). Ein unbrauchbares wird jetzt ersetzt - und das wird auf der
     * Seite GESAGT (fb_token_gewuerfelt()), nicht nur protokolliert. */
    $cfg = fb_config();
    if (fb_token_gueltig($cfg['aktionstoken'])) { return $cfg['aktionstoken']; }
    /* 0.12.41 (Lade-Beanstandungen, Regeln/05): ein vorhandenes Token in falscher Form bleibt und wird gemeldet
     * (fb_lade_beanstandungen()); bis 0.12.40 wurde es hier ersetzt ('ersetzt') - jede Adresse in Loxone bekam 403. */
    if (is_string($cfg['aktionstoken']) && trim($cfg['aktionstoken']) !== '') { return $cfg['aktionstoken']; }
    $fp = fb_config_sperre();
    if ($fp === null) {
        $war = $cfg['aktionstoken'];
        $cfg['aktionstoken'] = fb_token_erzeugen();
        fb_config_speichern($cfg);
        fb_token_gewuerfelt(($war === '' || $war === null) ? 'neu' : 'ersetzt');
        return (string) $cfg['aktionstoken'];
    }
    $cfg = fb_config();                     // zweiter Blick unter der Sperre
    /* 0.12.41 (Punkt 2 und 11, 24.11.2026): dieselbe Bedingung wie oben - ein inzwischen geschriebenes formwidriges,
     * nicht leeres Wortzeichen bleibt. */
    if (!is_string($cfg['aktionstoken']) || trim($cfg['aktionstoken']) === '') {
        $war = $cfg['aktionstoken'];
        $cfg['aktionstoken'] = fb_token_erzeugen();
        fb_config_speichern($cfg);
        fb_token_gewuerfelt(($war === '' || $war === null) ? 'neu' : 'ersetzt');
        /* EIN NEUES WORTZEICHEN WIRD GEMELDET.
         *
         * Bis 0.12.6 geschah das stumm. Beim ersten Aufruf einer frischen
         * Anlage ist das richtig - aber derselbe Weg wird auch begangen,
         * wenn eine zurueckgespielte Sicherung ein leeres Wortzeichen
         * mitbringt. Dann wechselt es, und JEDE im Miniserver eingetragene
         * Adresse wird stumm ungueltig; gesucht wird der Fehler danach in
         * Loxone. Eine Zeile kostet nichts und beantwortet die Frage. */
        fb_log('Es wurde ein neues Wortzeichen erzeugt. Die Adressen im '
             . 'Reiter "Einbindung in Loxone" haben sich damit geaendert - '
             . 'wer sie im Miniserver eingetragen hat, muss sie dort '
             . 'nachziehen.');
    }
    fb_config_freigeben($fp);
    return (string) $cfg['aktionstoken'];
}

/**
 * O1 (Durchgang 30.09.2026): die Einmalmeldung fuer "POST -> 303 -> GET".
 *
 * Regeln/04: jeder POST-Handler endet mit einer Umleitung; das Ergebnis reist
 * in data/plugins/<ordner>/einmalmeldung.json (0600), wird beim naechsten
 * GET gelesen und sofort geloescht, und gilt hoechstens 120 s. Bis 0.12.10
 * antwortete jeder POST mit 200, und F5 wiederholte ihn - "Horizont
 * eintragen" haengte dieselben Punkte zweimal und dreimal an (gemessen,
 * Code-Pruefer Nr. 9, Oberflaeche-Pruefer Nr. 3). Bauart BYD Autos 0.9.19.
 */
function fb_einmal_schreiben($daten)
{
    $p = fb_paths();
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true) && !is_dir($p['datadir'])) {
        return false;
    }
    $daten['zeit'] = time();
    return fb_json_schreiben($p['datadir'] . '/einmalmeldung.json', $daten, 0600);
}

/* ==================================================================
 * X-2 (Verbesserungsbau 01.10.2026; Regeln/04 "Nach einer Beanstandung
 * stehen die eingetippten Werte wieder im Formular")
 *
 * Nur nach einer Beanstandung, nur das eine Formular und nur seine Felder.
 * Array-Felder der Tabellen heissen "<name>.<schluessel>" (f_azimut.3,
 * r_qm.wohnen). Geheimnisse haben in diesen Formularen kein Feld.
 * ================================================================== */

/** Die Felder je Formular: array(text => [...], haken => [...], zeilen => bool). */
function fb_eingabe_felder($form)
{
    $felder = array(
        'modell' => array(
            'text'  => array_merge(array_keys(fb_zahlfelder()), array('himmelsmodell')),
            'haken' => array('daemmen_ein', 'stellung_ein', 'bericht_ein', 'pv_gegenprobe', 'lernen_ein', 'pv_haus_ein'),
        ),
        'fenster' => array(
            'text'  => array('f_kuerzel', 'f_name', 'f_azimut', 'f_neigung', 'f_flaeche', 'f_gwert',
                             'f_raum', 'f_traegheit', 'f_horizont', 'f_dach_t', 'f_dach_h', 'f_fh',
                             'f_blend_h', 'f_blend_w'),
            'haken' => array('f_aktiv', 'f_raumwerte', 'f_daemmen'),
        ),
        'raeume' => array('text' => array('r_qm'), 'haken' => array()),
        /* 0.12.28: die Haken "uebernehmen" der Einlese-Tabelle (p_wahl.<zeile>). */
        'vorschlag' => array('text' => array(), 'haken' => array('p_wahl')),
        'mqtt' => array('text' => array('mqtt_topic'), 'haken' => array('mqtt_ein', 'sonne_teilen', 'befehle_mqtt_ein', 'endpunkt_ein', 'sonne_raeume_ein')),
        'rechner' => array(
            'text'  => array('h_zeile', 'h_hoehe', 'h_fenster', 'h_vor', 'h_seit', 'h_breite'),
            'haken' => array('h_ersetzen'),
        ),
    );
    return isset($felder[$form]) ? $felder[$form] : null;
}

/** Ist $wert als mitreisende Eingabe brauchbar (Text, UTF-8, hoechstens 256 Byte)? */
function fb_eingabe_brauchbar($wert)
{
    return is_string($wert) && strlen($wert) <= 256 && preg_match('//u', $wert) === 1;
}

/** Ist $schluessel ein Feld des Formulars $form ("name" oder "name.zeile")? */
function fb_eingabe_schluessel_ok($form, $schluessel)
{
    $f = fb_eingabe_felder($form);
    if ($f === null || !is_string($schluessel)) { return false; }
    if ($form === 'fenster') {
        if (preg_match('/^([a-z_]+)\.([0-9]{1,2})\z/', $schluessel, $m) !== 1) { return false; }
        return (int) $m[2] < FB_FENSTER && in_array($m[1], array_merge($f['text'], $f['haken']), true);
    }
    if ($form === 'raeume') {
        return preg_match('/^r_qm\.[a-z0-9_]{1,20}\z/', $schluessel) === 1;
    }
    if ($form === 'vorschlag') {
        return preg_match('/^p_wahl\.[0-9]{1,3}\z/', $schluessel) === 1;
    }
    return in_array($schluessel, array_merge($f['text'], $f['haken']), true);
}

/**
 * Die eingetippten Werte eines Formulars aus $_POST, fuer die Einmalmeldung.
 * Ein Wert, der kein gueltiges UTF-8 ist oder laenger als 256 Byte, reist
 * nicht mit - das Feld zeigt dann den gespeicherten Stand.
 */
function fb_eingaben_sammeln($form, $beanstandet)
{
    $f = fb_eingabe_felder($form);
    if ($f === null) { return null; }
    $werte = array();
    if ($form === 'fenster') {
        for ($i = 0; $i < FB_FENSTER; $i++) {
            foreach ($f['text'] as $n) {
                $a = isset($_POST[$n]) && is_array($_POST[$n]) ? $_POST[$n] : array();
                if (isset($a[$i]) && fb_eingabe_brauchbar($a[$i])) { $werte[$n . '.' . $i] = $a[$i]; }
            }
            foreach ($f['haken'] as $n) {
                $a = isset($_POST[$n]) && is_array($_POST[$n]) ? $_POST[$n] : array();
                $werte[$n . '.' . $i] = !empty($a[$i]) ? '1' : '';
            }
        }
    } elseif ($form === 'raeume') {
        $a = isset($_POST['r_qm']) && is_array($_POST['r_qm']) ? $_POST['r_qm'] : array();
        $n = 0;
        foreach ($a as $r => $q) {
            if (++$n > 60) { break; }
            $s = 'r_qm.' . (string) $r;
            if (fb_eingabe_schluessel_ok('raeume', $s) && fb_eingabe_brauchbar($q)) { $werte[$s] = $q; }
        }
    } elseif ($form === 'vorschlag') {
        /* Die Zeilenzahl kommt aus dem gespeicherten Vorschlag, nicht aus dem
         * Formular: ein abgewaehlter Haken wird nicht mitgeschickt. */
        $v = fb_json_lesen(fb_paths()['datadir'] . '/vorschlag.json');
        $n = (is_array($v) && isset($v['liste']) && is_array($v['liste']))
             ? min(count($v['liste']), 1000) : 0;
        $a = isset($_POST['p_wahl']) && is_array($_POST['p_wahl']) ? $_POST['p_wahl'] : array();
        for ($i = 0; $i < $n; $i++) {
            $werte['p_wahl.' . $i] = !empty($a[$i]) ? '1' : '';
        }
    } else {
        foreach ($f['text'] as $n) {
            if (isset($_POST[$n]) && fb_eingabe_brauchbar($_POST[$n])) { $werte[$n] = $_POST[$n]; }
        }
        foreach ($f['haken'] as $n) { $werte[$n] = !empty($_POST[$n]) ? '1' : ''; }
    }
    $bean = array();
    foreach ($beanstandet as $b) {
        if (fb_eingabe_schluessel_ok($form, (string) $b)) { $bean[] = (string) $b; }
    }
    return array('form' => $form, 'werte' => $werte, 'beanstandet' => array_values(array_unique($bean)));
}

/** Die Eingaben aus der Einmalmeldung annehmen (nur bekannte Felder, nur Text). */
function fb_eingaben_setzen($roh = null)
{
    static $ein = array('form' => '', 'werte' => array(), 'beanstandet' => array());
    if ($roh === null) { return $ein; }
    if (!is_array($roh) || !isset($roh['form']) || !is_string($roh['form'])
        || fb_eingabe_felder($roh['form']) === null) {
        return $ein;
    }
    $werte = array();
    if (isset($roh['werte']) && is_array($roh['werte'])) {
        foreach ($roh['werte'] as $k => $v) {
            if (fb_eingabe_schluessel_ok($roh['form'], (string) $k) && fb_eingabe_brauchbar($v)) {
                $werte[(string) $k] = $v;
            }
        }
    }
    $bean = array();
    if (isset($roh['beanstandet']) && is_array($roh['beanstandet'])) {
        foreach ($roh['beanstandet'] as $b) {
            if (is_string($b) && fb_eingabe_schluessel_ok($roh['form'], $b)) { $bean[] = $b; }
        }
    }
    if ($bean || $werte) {
        $ein = array('form' => $roh['form'], 'werte' => $werte, 'beanstandet' => $bean);
    }
    return $ein;
}

/** Welches Formular zeigt gerade Eingaben ('' = keines)? */
function fb_eingaben_aktiv()
{
    $ein = fb_eingaben_setzen();
    return $ein['form'];
}

/** Wert eines Textfelds: die Eingabe nach einer Beanstandung, sonst der gespeicherte. */
function fb_eingabe($form, $feld, $gespeichert)
{
    $ein = fb_eingaben_setzen();
    if ($ein['form'] === $form && array_key_exists($feld, $ein['werte'])) { return $ein['werte'][$feld]; }
    return $gespeichert;
}

/** Haken: nach einer Beanstandung der abgeschickte Stand, sonst der gespeicherte. */
function fb_eingabe_an($form, $feld, $gespeichert)
{
    $ein = fb_eingaben_setzen();
    if ($ein['form'] === $form && array_key_exists($feld, $ein['werte'])) { return $ein['werte'][$feld] === '1'; }
    return (bool) $gespeichert;
}

/** Das beanstandete Feld wird rot umrandet (Klasse sm-beanstandet). */
function fb_markierung($form, $feld)
{
    $ein = fb_eingaben_setzen();
    return ($ein['form'] === $form && in_array($feld, $ein['beanstandet'], true))
        ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

/** Der Satz ueber dem Formular, dessen Eingaben gerade zurueckgekommen sind. */
function fb_eingaben_hinweis($form)
{
    return fb_eingaben_aktiv() === $form
        ? '<div class="sm-warnung">' . fb_t('ALLG.EINGABEN_ZURUECK') . '</div>' : '';
}

function fb_einmal_lesen()
{
    $f = fb_paths()['datadir'] . '/einmalmeldung.json';
    if (!is_file($f)) { return null; }
    list($d, $z) = fb_json_lesen_geprueft($f);
    @unlink($f);
    if ($z !== 'ok' || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) { return null; }
    $aus = array();
    foreach (array('meldungen', 'fehler', 'hinweise', 'ergaenzt') as $k) {
        $aus[$k] = array();
        if (isset($d[$k]) && is_array($d[$k])) {
            foreach ($d[$k] as $m) { if (is_string($m)) { $aus[$k][] = $m; } }
        }
    }
    $aus['ausgabe'] = isset($d['ausgabe']) && is_string($d['ausgabe']) ? $d['ausgabe'] : '';
    /* X-2: die Eingaben eines beanstandeten Formulars - geprueft wird beim
     * Annehmen (fb_eingaben_setzen()). */
    $aus['eingaben'] = (isset($d['eingaben']) && is_array($d['eingaben'])) ? $d['eingaben'] : null;
    $aus['formular'] = array();
    if (isset($d['formular']) && is_array($d['formular'])) {
        foreach ($d['formular'] as $k => $v) {
            if (is_string($k) && is_string($v) && preg_match('/^h_[a-z]+\z/', $k)) { $aus['formular'][$k] = $v; }
        }
    }
    $aus['rechner'] = null;
    if (isset($d['rechner']['text'], $d['rechner']['kuerzel'], $d['rechner']['zeile'], $d['rechner']['werte'])
        && is_string($d['rechner']['text']) && is_string($d['rechner']['kuerzel'])
        && is_int($d['rechner']['zeile']) && is_array($d['rechner']['werte'])) {
        $w = array();
        foreach (array('ueber', 'weite_mitte', 'hoehe_mitte', 'hoehe_kante') as $k) {
            $w[$k] = (isset($d['rechner']['werte'][$k]) && is_numeric($d['rechner']['werte'][$k]))
                     ? (float) $d['rechner']['werte'][$k] : 0.0;
        }
        $aus['rechner'] = array('text' => $d['rechner']['text'], 'kuerzel' => $d['rechner']['kuerzel'],
                                'zeile' => $d['rechner']['zeile'], 'werte' => $w);
    }
    return $aus;
}

/**
 * Das Merkmal gegen Formulare, die auf fremden Seiten stehen.
 *
 * htmlauth/ schuetzt gegen den unangemeldeten Aufruf - NICHT dagegen, dass
 * der Browser eines angemeldeten Bedieners ein Formular abschickt, das
 * woanders steht; die Anmeldung geht dabei automatisch mit, SameSite greift
 * nicht. Abgeleitet, nicht gespeichert: es gibt damit keinen zweiten Wert,
 * der auseinanderlaufen kann. Fail closed - ohne Aktionstoken kein Merkmal.
 */
function fb_formtoken()
{
    /* C1: nur ein brauchbares Wortzeichen traegt ein Merkmal - ein Merkmal
     * aus der Zeichenkette einer Liste waere oeffentlich berechenbar
     * (gemessen, Code-Pruefer Nr. 1: ein POST mit diesem Merkmal leerte das
     * Protokoll). */
    $t = fb_config()['aktionstoken'];
    /* 0.12.41 (Lade-Beanstandungen, Regeln/05, Entscheidung 2 des Hausherrn 24.11.2026): ein vorhandenes Token falscher
     * Form gilt weiter (fb_token()) - also traegt es auch das Merkmal; bis 0.12.40 nur ein formgueltiges. Nur Text. */
    if (!is_string($t) || trim($t) === '') { return ''; }
    return hash_hmac('sha256', 'formular-v1', $t);
}

/* ==================================================================
 * Messwerte
 * ================================================================== */

function fb_messwerte()
{
    /* GEPRUEFT lesen, nicht bequem.
     *
     * Hier stand fb_json_lesen(), das eine beschaedigte Datei stillschweigend
     * als leer zurueckgibt. Gemessen: zwoelf abgelegte Messwerte, Datei mit
     * Muell ueberschrieben, ein einziger melden-Aufruf - danach stand nur
     * noch der eine gerade gemeldete Wert darin, ohne einen einzigen
     * Protokolleintrag darueber. Bei der Konfiguration macht dieses Plugin
     * es an derselben Stelle richtig; hier fehlte es. */
    $p = fb_paths();
    list($d, $zustand) = fb_json_lesen_geprueft($p['messwerte']);
    if ($zustand === 'kaputt') {
        @rename($p['messwerte'], $p['messwerte'] . '.kaputt');
        fb_log('Die Messwertdatei war unlesbar und liegt jetzt als '
             . basename($p['messwerte']) . '.kaputt daneben. Die Werte treffen '
             . 'wieder ein, sobald Loxone das naechste Mal sendet.');
        return array();
    }
    return $d;
}

/**
 * Die Messwertnamen, die dieses Plugin ueberhaupt gebrauchen kann.
 *
 * Alles andere wird abgewiesen. Das ist nicht Pedanterie, sondern eine
 * Grenze: bis zum ersten Prueflauf nahm der Endpunkt JEDEN Namen an, der
 * ins Muster passte - auch einen aus 5000 Buchstaben und auch frei
 * erfundene. Zwanzig solche Meldungen blaehten die Datei von 716 Byte auf
 * 101 707 Byte auf, und jede weitere Meldung liest und schreibt sie ganz.
 *
 * Zweitens macht die Liste einen Tippfehler sichtbar: wer in Loxone
 * 'ist.wohnzimer' schreibt, bekommt eine Fehlermeldung statt eines
 * stillen OK und einer Beschattung, die nie kommt.
 */
function fb_messwertnamen($cfg)
{
    $namen = array_keys(fb_messgroessen());
    foreach ((isset($cfg['fenster']) ? $cfg['fenster'] : array()) as $f) {
        if (isset($f['raum']) && $f['raum'] !== '' && !empty($f['raumwerte'])) {
            $namen[] = 'ist.' . $f['raum'];
            $namen[] = 'grenze.' . $f['raum'];
        }
        /* Die Rueckmeldung der Rollladenstellung - je Fenster eine, und nur
         * wenn die Auswertung ueberhaupt eingeschaltet ist. */
        if (!empty($cfg['stellung_ein']) && isset($f['kuerzel']) && $f['kuerzel'] !== '') {
            $namen[] = 'stellung.' . strtolower($f['kuerzel']);
        }
    }
    return array_values(array_unique($namen));
}

/**
 * Einen hereingereichten Messwert ablegen.
 *
 * Jeder Wert traegt seinen EIGENEN Zeitstempel. Eine gemeinsame Zeit fuer
 * alle waere die Behauptung, alles sei gleich frisch - und ein seit einer
 * Stunde stehengebliebener Raumfuehler saehe dann genauso aus wie ein
 * gerade gemeldeter.
 *
 * Rueckgabe: array(ok, Meldung). Ein Name, der nicht ins Muster passt, wird
 * ABGEWIESEN und nicht zurechtgebogen.
 */
function fb_messwert_setzen($name, $wert, $cfg = null, $ts = null)
{
    /* is_string() VOR dem Cast. Ein Feldparameter (wert[]=a) wird von
     * (string) zu "array" - unter PHP 8 mit einer Warnung, die VOR den
     * Kopfzeilen steht und http_response_code() unwirksam macht, unter 7.4
     * lautlos. Gemessen unter beiden Fassungen: der Endpunkt antwortete mit
     * OK=1 und legte einen Messwert namens "array" ab. */
    if (!is_string($name) || !is_string($wert)) {
        return array(false, 'PARAMETER_UNGUELTIG');
    }
    /* Der Modifier D ist der ganze Unterschied.
     *
     * OHNE ihn passt $ in PHP auch VOR einem abschliessenden Zeilenumbruch.
     * Gemessen: "wert=aussen%0A" wurde angenommen, der Wert landete unter
     * dem Schluessel "aussen\n", den der Rechenkern nie liest - und die
     * Antwortzeile an den Miniserver zerfiel in zwei Zeilen. Quittiert
     * wurde das mit OK=1, also genau mit der Erfolgsmeldung, vor der der
     * Kommentar im Endpunkt warnt. */
    if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)?$/D', $name)) {
        return array(false, 'NAME_UNGUELTIG');
    }
    if ($cfg === null) { $cfg = fb_config(false); }
    if (!in_array($name, fb_messwertnamen($cfg), true)) {
        return array(false, 'NAME_UNBEKANNT');
    }
    $roh = str_replace(',', '.', trim($wert));
    if ($roh === '' || !is_numeric($roh)) {
        return array(false, 'WERT_KEINE_ZAHL');
    }
    /* is_finite() nach der Umwandlung: "1e999" ist numerisch, ergibt aber
     * INF, und daran scheitert json_encode(). Vorher meldete der Endpunkt
     * dafuer GRUND=SCHREIBEN - und schickte den Anwender ins Dateisystem,
     * wo alles in Ordnung war. */
    if (!is_finite((float) $roh)) {
        return array(false, 'WERT_UNMOEGLICH');
    }
    /* Und in die Grenzen der Groesse. Ein Strahlungswert von 99999 W/m2 oder
     * eine Raumtemperatur von 900 Grad ist keine Messung, sondern ein
     * falsch verdrahteter Ausgang - und er wuerde hier ein Urteil erzeugen,
     * das richtig aussieht. */
    $gr = fb_messgroessen();
    if (isset($gr[$name][3])) { $von = $gr[$name][3]; $bis = $gr[$name][4]; }
    elseif (strpos($name, 'stellung.') === 0) { $von = 0.0; $bis = 100.0; }
    else { list($von, $bis) = fb_raumgrenzen(); }
    if ((float) $roh < $von || (float) $roh > $bis) {
        return array(false, 'WERT_AUSSERHALB');
    }
    $p = fb_paths();
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true) && !is_dir($p['datadir'])) {
        return array(false, 'ORDNER');
    }
    /* Unter einer Dateisperre lesen, aendern, schreiben. Ohne sie
     * ueberschreiben zwei gleichzeitig gemeldete Werte einander: Loxone
     * schickt bei einem Wetterwechsel mehrere virtuelle Ausgaenge in
     * derselben Sekunde los, und der zweite Schreiber haette den ersten
     * noch nicht gesehen. */
    $sperre = @fopen($p['datadir'] . '/messwerte.lock', 'c+');
    if ($sperre !== false) { @flock($sperre, LOCK_EX); }
    $m = fb_messwerte();
    $zeit = $ts === null ? time() : (int) $ts;
    $neu = array('v' => (float) $roh, 't' => $zeit);
    /* Fuer die Strahlung wird eine kurze Reihe mitgefuehrt - sie ist die
     * Grundlage der Glaettung.
     *
     * BIS 0.12.6 WAREN ES ZWANZIG PUNKTE, mit der Begruendung "bei einem
     * Meldeabstand von einer Minute sind das zwanzig Minuten, und laenger
     * glaettet niemand". Die Konfiguration erlaubt aber ausdruecklich bis
     * zu einer Stunde (fb_config_richten: glaettung 0..3600), und
     * fb_messwerte_glaetten() filtert nur nach Zeit, nicht nach Anzahl -
     * wer 1800 einstellte, bekam stillschweigend 20 Minuten. Sechzig
     * Punkte decken den einstellbaren Bereich bei minuetlicher Meldung ab;
     * aeltere fallen heraus, die Datei waechst also nicht. */
    if ($name === 'strahlung') {
        $reihe = array();
        if (isset($m[$name]['reihe']) && is_array($m[$name]['reihe'])) {
            $reihe = $m[$name]['reihe'];
        }
        $reihe[] = array($zeit, (float) $roh);
        if (count($reihe) > FB_REIHE_MAX) {
            $reihe = array_slice($reihe, -FB_REIHE_MAX);
        }
        $neu['reihe'] = $reihe;
    }
    $m[$name] = $neu;
    /* Beim Schreiben aufraeumen: Namen, die zur heutigen Konfiguration nicht
     * mehr gehoeren, fliegen hinaus. Sonst bleibt ein umbenannter
     * Raumschluessel fuer immer in der Datei stehen, und die Selbstpruefung
     * zaehlt Werte mit, die niemand mehr liest. */
    $erlaubt = fb_messwertnamen($cfg);
    $weg = array();
    foreach (array_keys($m) as $k) {
        if (!in_array($k, $erlaubt, true)) { unset($m[$k]); $weg[] = $k; }
    }
    if ($weg) {
        fb_log_wenn_neu('messwerte_aufgeraeumt', count($weg)
            . ' Messwert(e) gehoeren nicht mehr zur Konfiguration und wurden '
            . 'entfernt: ' . fb_liste_kurz($weg));
    }
    $ok = fb_json_schreiben($p['messwerte'], $m, 0644);
    if ($sperre !== false) { @flock($sperre, LOCK_UN); fclose($sperre); }
    return array($ok, $ok ? 'OK' : 'SCHREIBEN');
}

/**
 * Einen Messwert holen, wenn er frisch genug ist.
 *
 * Rueckgabe: array(wert, alter) - wert === null heisst "nicht vorhanden
 * oder zu alt". Es gibt bewusst keinen Rueckfallwert: eine Zahl, die
 * niemand gemessen hat, ist von einer gemessenen nicht zu unterscheiden,
 * sobald sie erst einmal in Loxone steht.
 */
function fb_messwert($m, $name, $hoechstalter, $jetzt)
{
    if (!isset($m[$name]) || !is_array($m[$name]) || !isset($m[$name]['v'])) {
        return array(null, -1);
    }
    $alter = (int) $jetzt - (int) (isset($m[$name]['t']) ? $m[$name]['t'] : 0);
    /* EIN STEMPEL AUS DER ZUKUNFT IST KEIN TAUFRISCHER WERT.
     *
     * Hier stand zuerst nur "if ($alter < 0) { $alter = 0; }". Damit galt
     * jeder Wert mit einem Stempel in der Zukunft als null Sekunden alt -
     * unbegrenzt lange. Der praktische Fall ist kein Angriff, sondern ein
     * LoxBerry ohne Batterieuhr: er startet mit einer alten Systemzeit,
     * bevor die Netzzeit greift, und alle abgelegten Werte sehen dann
     * beliebig frisch aus. Gemessen mit einem Stempel 100 Millionen
     * Sekunden voraus: Alter 0, Wert gueltig.
     *
     * Ein paar Sekunden Vorlauf sind normal (zwei Uhren, ein Netz); mehr
     * als fuenf Minuten sind es nicht. Darueber wird der Wert verworfen
     * statt geglaubt - fail closed. */
    if ($alter < -300) { return array(null, $alter); }
    if ($alter < 0) { $alter = 0; }
    if ($alter > (int) $hoechstalter) { return array(null, $alter); }
    return array((float) $m[$name]['v'], $alter);
}

/* ==================================================================
 * Zustand und Protokoll
 * ================================================================== */

function fb_stand() { return fb_json_lesen(fb_paths()['stand']); }

/**
 * Alter des gerechneten Standes in Sekunden, -1 wenn es keinen gibt.
 *
 * EIN STEMPEL AUS DER ZUKUNFT GILT ALS "NOCH NIE GERECHNET".
 *
 * Bis 0.12.6 stand hier max(0, ...). Ein Stand mit einem Stempel in der
 * Zukunft war damit "null Sekunden alt" - unbegrenzt lange. Fuer
 * MESSWERTE ist dieselbe Gefahr seit jeher behandelt (fb_messwert(),
 * Schranke -300); fuer den eigenen Zustand fehlte sie. Der praktische
 * Fall ist kein Angriff, sondern eine Uhr, die zurueckgestellt wird.
 */
function fb_alter()
{
    $s = fb_stand();
    if (!isset($s['ts']) || (int) $s['ts'] <= 0) { return -1; }
    $alter = time() - (int) $s['ts'];
    /* a1 (Verbesserungsbau 01.10.2026): ab FB_ZUKUNFT_TOLERANZ (5 s) Vorlauf
     * ist der Stand keine Aussage - bis 0.12.12 erst ab 300 s. Wie weit er
     * voraus ist, sagt fb_stand_voraus(). */
    if ($alter < -FB_ZUKUNFT_TOLERANZ) { return -1; }
    return max(0, $alter);
}

/**
 * a1 (Verbesserungsbau 01.10.2026): wie viele Sekunden liegt der Stand in der
 * Zukunft - 0, wenn er es nicht (oder nur innerhalb der Toleranz von
 * FB_ZUKUNFT_TOLERANZ) tut. Ein solcher Stand gilt als "keine Aussage":
 * fb_zeile() liefert OK=0, der Reiter Test und die Kachel nennen den Vorlauf.
 */
function fb_stand_voraus($stand)
{
    if (!is_array($stand) || !isset($stand['ts']) || (int) $stand['ts'] <= 0) { return 0; }
    $roh = time() - (int) $stand['ts'];
    return ($roh < -FB_ZUKUNFT_TOLERANZ) ? -$roh : 0;
}

function fb_log($text)
{
    if (defined('FB_OHNE_LOG')) { return; }
    $p = fb_paths();
    if (!is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
    /* log/plugins liegt auf einer Ramdisk - eine unbegrenzt wachsende Datei
     * frisst Arbeitsspeicher, nicht Plattenplatz. */
    clearstatcache(true, $p['log']);
    if (is_file($p['log']) && filesize($p['log']) > 512000) {
        $rest = array_slice(file($p['log'], FILE_IGNORE_NEW_LINES) ?: array(), -400);
        @file_put_contents($p['log'], implode("\n", $rest) . "\n");
    }
    @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND);
}

/**
 * Nur schreiben, wenn sich die Aussage geaendert hat.
 *
 * Der Cron laeuft alle fuenf Minuten. Eine Zeile je Lauf ergaebe 288
 * gleichlautende Zeilen am Tag, und die eine, die etwas bedeutet, ginge
 * darin unter.
 */
function fb_log_wenn_neu($schluessel, $text)
{
    $p = fb_paths();
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    $merk = $p['datadir'] . '/letzte_meldung.json';
    /* DER MERKER GEHOERT ZURUECKGESETZT, SOBALD DAS PROTOKOLL FORT IST.
     *
     * Er liegt unter data/ und ueberlebt damit alles; die Protokolldatei
     * liegt unter log/plugins und damit auf einer Ramdisk. Nach "Protokoll
     * leeren" oder einem Neustart unterdrueckte die Bremse deshalb
     * ausgerechnet die ERSTE Zeile in der leeren Datei - also die eine
     * Meldung, die den Anwender interessiert. Gemessen: dritter Lauf nach
     * dem Leeren, Protokoll blieb bei null Zeilen. */
    /* Der Zwischenspeicher von stat() muss vorher weg, sonst kehrt sich die
     * Absicht um. fb_log_wenn_neu() wird in EINEM Lauf von fb_lauf.php an
     * zwoelf Stellen gerufen. Sieht filesize() beim ersten Mal die leere
     * Datei, merkt PHP sich diese Null fuer den ganzen Prozess - auch nachdem
     * fb_log() geschrieben hat. Der Merker wuerde dann bei JEDEM weiteren
     * Aufruf geloescht, und die Wiederholungssperre, um die es dieser
     * Funktion einzig geht, waere fuer den ganzen Lauf ausser Kraft. */
    clearstatcache(true, $p['log']);
    if (!is_file($p['log']) || filesize($p['log']) === 0) {
        @unlink($merk);
    }
    $alt = fb_json_lesen($merk);
    if (isset($alt[$schluessel]) && $alt[$schluessel] === $text) { return; }
    $alt[$schluessel] = $text;
    fb_json_schreiben($merk, $alt, 0644);
    fb_log($text);
}

/**
 * Die letzten Zeilen einer Datei, neueste zuerst - rueckwaerts mit fseek.
 * Gemessen an 12.000 Zeilen: file() 0,37 ms und 2 MB, exec("tail") 2,17 ms,
 * fseek 0,05 ms und 0 kB. Ein Prozessstart kostet mehr, als das Einlesen je
 * gespart hat.
 *
 * Erst fragen, dann oeffnen: vor dem ersten Lauf gibt es die Datei nicht,
 * und ein @fopen darauf erzeugt trotzdem einen Fehler - das @ schaltet die
 * Ausgabe ab, nicht den Fehler-Aufnehmer.
 */
function fb_log_ende($datei, $anzahl = 400, $block = 8192)
{
    if (!is_file($datei)) { return array(); }
    $fp = @fopen($datei, 'rb');
    if ($fp === false) { return array(); }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $puffer = '';
    $zeilen = array();
    while ($pos > 0 && count($zeilen) <= $anzahl) {
        $lese = (int) min($block, $pos);
        $pos -= $lese;
        fseek($fp, $pos, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
        $zeilen = explode("\n", $puffer);
    }
    fclose($fp);
    $zeilen = array_values(array_filter(array_map('rtrim', $zeilen), 'strlen'));
    return array_slice(array_reverse($zeilen), 0, $anzahl);
}

/* ==================================================================
 * Der Rechenkern
 * ================================================================== */

/**
 * Das Urteil fuer alle Fenster rechnen.
 *
 * Diese Funktion fasst KEINE Datei an. Sie bekommt Konfiguration,
 * Messwerte, Zeitpunkt und den vorherigen Stand herein und gibt den neuen
 * Stand zurueck. Genau deshalb laesst sie sich im Reiter Test mit
 * ausgedachten Werten fahren, ohne dass irgendwo etwas kaputtgeht - und
 * genau deshalb misst der Selbsttest wirklich die Rechnung und nicht die
 * Umgebung.
 *
 * DIE RECHNUNG IN VIER SCHRITTEN
 *
 * 1. Geometrie. Sonnenstand aus Ort und Zeit, daraus der Einfallswinkel auf
 *    das Glas. Bei streifendem Einfall spiegelt das Glas den groessten Teil
 *    weg - ein Winkelbereich allein bildet das nicht ab.
 * 2. Verschattung. Steht die Sonne unter dem eingetragenen Horizont, faellt
 *    der DIREKTE Anteil weg. Der Himmel scheint trotzdem herein.
 * 3. Waermebedarf. Zwei Teile: will der RAUM Waerme (Soll gegen Ist), und
 *    will der TAG Waerme (Heizgrenze gegen Tageshoechstwert). Beide laufen
 *    stetig von +1 nach -1 und werden gewichtet addiert.
 *
 *    Das ist der Kern der Sache. Im Juli ist der Eintrag Last, selbst bei
 *    19 Grad Aussenluft am Morgen - denn der Tag wird 28. Im September ist
 *    er willkommen, auch wenn der Raum noch warm ist - denn der Tag wird
 *    16. Die Aussenluft im Augenblick beantwortet diese Frage NICHT; das
 *    ist der Grund, aus dem eine reine Schaltbedingung hier scheitert.
 * 4. Urteil. Der Waermebedarf mal dem Gewicht des Eintrags: wo keine Sonne
 *    aufs Glas faellt, gibt es nichts zu entscheiden, und das Urteil ist 0.
 */
function fb_rechnen($cfg, $messwerte, $jetzt, $vorher = array(), $bilanz = array())
{
    /* DIE ZAEHLER STEHEN HIER OBEN UND NICHT ERST WEITER UNTEN.
     *
     * Sonst fehlen sie auf jedem vorzeitigen Rueckweg - und den gibt es:
     * ohne Standort steigt die Funktion gleich hier aus. Ein Aufrufer, der
     * $stand['anzahl'] liest, bekam dann eine PHP-Meldung statt einer Zahl.
     * Gefunden hat das der Endpunkttest auf einer FRISCHEN Anlage, also
     * genau in der Lage, in der jeder Anwender einmal ist: Plugin
     * installiert, Standort noch nicht eingetragen, erster Messwert kommt
     * schon herein.
     *
     * Null ist hier keine Notluege, sondern die Wahrheit: es wurde kein
     * Fenster gerechnet, also wollen null Fenster Beschattung. Anders als
     * beim Sonnenstand - der ist ohne Standort nicht null, sondern
     * unbekannt, und deshalb steht er auch weiterhin nicht hier. */
    $stand = array(
        'ts'                => (int) $jetzt,
        'ok'                => 0,
        'fenster'           => array(),
        'fehlend'           => array(),
        'meldung'           => '',
        'anzahl'            => 0,
        'beschatten_anzahl' => 0,
    );

    /* --- Standort. Ohne ihn wird nicht gerechnet und nicht geraten. --- */
    if (abs((float) $cfg['breite']) < 0.001 && abs((float) $cfg['laenge']) < 0.001) {
        $stand['meldung'] = 'KEIN_STANDORT';
        return $stand;
    }

    $sonne = fb_sonnenstand($jetzt, $cfg['breite'], $cfg['laenge']);
    $stand['sonne_hoehe']  = round($sonne['hoehe'], 2);
    $stand['sonne_azimut'] = round($sonne['azimut'], 2);

    /* --- Messwerte einsammeln. Fehlt einer, wird er benannt. --- */
    /* --- Die Strahlung glaetten, BEVOR irgendetwas mit ihr gerechnet wird.
     *
     * Der Klarheitsindex springt bei durchziehenden Wolken erheblich; ohne
     * Glaettung nimmt eine einzelne Wolke die Beschattung zurueck und die
     * naechste bringt sie wieder. Geglaettet wird die STRAHLUNG und nicht
     * das Urteil - die Hysterese weiter unten ist etwas anderes: sie
     * verhindert das Flattern an der Schwelle, nicht das Flattern der
     * Messgroesse.
     *
     * Es steht hier und nicht in fb_lauf(), damit jeder Weg dieselbe Zahl
     * sieht: der Cron, der Endpunkt und jede Probe im Reiter Test. */
    $messwerte = fb_messwerte_glaetten($cfg, $messwerte, $jetzt);

    $ha = (int) $cfg['hoechstalter'];
    $fehlend = array();
    $werte = array();
    /* Gruppe 36 (0.12.20, T2-A): fehlend, ok, meldung UND die Sperre unten aus derselben Liste. */
    $noetig = fb_messgroessen_noetig($cfg, $jetzt, $sonne['hoehe']);
    foreach (fb_messgroessen() as $name => $info) {
        list($w, $alter) = fb_messwert($messwerte, $name, $ha, $jetzt);
        $werte[$name] = $w;
        if ($w === null && in_array($name, $noetig, true)) { $fehlend[] = $name; }
    }
    $stand['aussen']    = $werte['aussen'] === null ? -99 : round($werte['aussen'], 1);
    $stand['prognose']  = $werte['prognose'] === null ? -99 : round($werte['prognose'], 1);

    /* --- Der Tagesteil des Waermebedarfs. --- */
    $n_tag = null;
    if ($werte['prognose'] !== null) {
        $n_tag = fb_klemme(((float) $cfg['tagesgrenze'] - $werte['prognose'])
                           / max(1.0, (float) $cfg['spreizung_tag']), -1.0, 1.0);
    }
    $stand['saison'] = $n_tag === null ? 0 : (int) round(100 * $n_tag);

    /* --- Der Vorabendteil: was wird MORGEN? ---
     *
     * Er greift erst ab der eingestellten Stunde, und das ist der ganze
     * Witz daran. Am Vormittag sagt die Prognose fuer morgen nichts ueber
     * die Frage, ob diese Sonne jetzt erwuenscht ist - das Haus hat bis
     * dahin eine Nacht Zeit. Am spaeten Nachmittag dagegen bleibt die
     * Waerme bis morgen frueh im Haus: wird es kuehler, ist sie willkommen;
     * wird es heisser, ist sie eine Last, weil das Haus ueber Nacht nicht
     * mehr auskuehlt.
     *
     * Die Stunde wird aus der ORTSZEIT genommen und nicht aus UTC - hier
     * geht es um den Feierabend des Bewohners, nicht um Astronomie. */
    $n_morgen = null;
    $stunde = (int) date('G', (int) $jetzt);
    $vorabend = ($stunde >= (int) $cfg['vorabend_ab']);
    if ($vorabend && $werte['prognose1'] !== null) {
        $n_morgen = fb_klemme(((float) $cfg['tagesgrenze'] - $werte['prognose1'])
                              / max(1.0, (float) $cfg['spreizung_tag']), -1.0, 1.0);
    }
    $stand['vorabend'] = $vorabend ? 1 : 0;
    $stand['morgen']   = $n_morgen === null ? 0 : (int) round(100 * $n_morgen);

    /* --- Strahlung aufteilen - und einen unmoeglichen Wert VERWERFEN. ---
     *
     * fb_strahlungsteilung() sagt im dritten Rueckgabewert, ob der Messwert
     * ueberhaupt moeglich war. Ist er es nicht, wird er behandelt wie ein
     * fehlender: kein Urteil, OK auf 0, und der Grund steht im Protokoll.
     * Vorher wurde ein solcher Wert stillschweigend auf das physikalische
     * Maximum geklemmt - und ergab damit das denkbar sicherste Urteil aus
     * der denkbar schlechtesten Angabe. */
    $dni = 0.0; $diffus = 0.0; $global = 0.0;
    if ($werte['strahlung'] !== null) {
        $global = max(0.0, $werte['strahlung']);
        list($dni, $diffus, $strahlung_moeglich)
            = fb_strahlungsteilung($global, $sonne['hoehe_geo'], $jetzt);
        if (!$strahlung_moeglich) {
            $stand['verworfen'] = array('strahlung' => round($global, 1),
                'hoehe' => round($sonne['hoehe_geo'], 2),
                'grenze' => round(fb_extraterrestrisch($jetzt, $sonne['hoehe_geo']), 1));
            $werte['strahlung'] = null;
            $global = 0.0; $dni = 0.0; $diffus = 0.0;
            $fehlend[] = 'strahlung';
        }
    }
    $stand['strahlung'] = $werte['strahlung'] === null ? -1 : round($werte['strahlung'], 1);
    $stand['dni']    = round($dni, 1);
    $stand['diffus'] = round($diffus, 1);

    /* Die Sperre wird aus der PFLICHTSPALTE von fb_messgroessen() gebildet,
     * nicht aus einer zweiten Aufzaehlung. Wer dort eine Groesse auf Pflicht
     * setzt, bekommt die Sperre ohne weiteres Zutun - und die beiden Listen
     * koennen nicht mehr auseinanderlaufen. */
    $pflicht_fehlt = false;
    foreach ($noetig as $fb_n) {     // Gruppe 36 (0.12.20, T2-A): dieselbe Liste wie fehlend
        if (!isset($werte[$fb_n]) || $werte[$fb_n] === null) { $pflicht_fehlt = true; }
    }

    /* Vier Teile, vier Gewichte. Ein Teil, fuer den keine Zahl vorliegt -
     * etwa der Vorabend am Vormittag -, zaehlt NICHT mit; sein Gewicht faellt
     * aus der Summe heraus. Sonst zoege eine fehlende Groesse das Urteil
     * stillschweigend gegen null, und das saehe aus wie "ausgeglichen"
     * statt wie "nicht bekannt". */
    $gr = (float) $cfg['gewicht_raum'];
    $gt = (float) $cfg['gewicht_tag'];
    $gb = (float) $cfg['gewicht_bilanz'];
    $gm = (float) $cfg['gewicht_morgen'];

    $grund_nr = fb_grund_nr();
    $anzahl_beschatten = 0;
    $anzahl_fenster = 0;
    $anzahl_blendung = 0;
    $anzahl_daemmen = 0;
    $anzahl_nicht_gefahren = 0;
    $wh_gesamt = 0.0;
    $modell = (string) $cfg['himmelsmodell'];

    $nr = 0;
    foreach ($cfg['fenster'] as $f) {
        $nr++;
        if ($f['kuerzel'] === '') { continue; }
        $anzahl_fenster++;

        $vor = isset($vorher['fenster'][(string) $nr]) && is_array($vorher['fenster'][(string) $nr])
             ? $vorher['fenster'][(string) $nr] : array();
        $war_beschattet = !empty($vor['beschatten']);

        $e = array(
            'nr'       => $nr,
            'kuerzel'  => $f['kuerzel'],
            'name'     => $f['name'],
            'urteil'   => 0,
            'beschatten' => 0,
            'grundnr'  => $grund_nr['zu_wenig_sonne'],
            'grund'    => 'zu_wenig_sonne',
            'watt'     => 0,
            'glas'     => 0,
            'kranz'    => 0,
            'einfall'  => -1,
            'blendung' => 0,
            'daemmen'  => 0,
            'wh'       => isset($bilanz['fenster'][(string) $nr])
                          ? (int) round($bilanz['fenster'][(string) $nr]) : 0,
            'stellung' => -1,
            'gefahren' => -1,
            'begruendung' => '',
        );
        $wh_gesamt += $e['wh'];

        if (empty($f['aktiv'])) {
            $e['grund'] = 'abgeschaltet';
            $e['grundnr'] = $grund_nr['abgeschaltet'];
            $stand['fenster'][(string) $nr] = $e;
            continue;
        }

        /* --- Geometrie --- */
        $cos_theta = fb_cos_einfall($sonne['azimut'], $sonne['hoehe_geo'],
                                    $f['azimut'], $f['neigung']);
        $e['einfall'] = $cos_theta > 0 ? (int) round(rad2deg(acos(min(1.0, $cos_theta)))) : -1;

        list($punkte, $unlesbar) = fb_horizont_lesen($f['horizont']);
        $hindernis = count($punkte) > 0 ? fb_horizont_hoehe($punkte, $sonne['azimut']) : -90.0;
        $verschattet = ($sonne['hoehe_geo'] <= $hindernis);

        /* DER DACHUEBERSTAND.
         *
         * Er verschattet von OBEN und damit genau umgekehrt zum Horizont:
         * die hohe Sommersonne bleibt draussen, die tiefe Wintersonne kommt
         * herein. Genau dafuer baut man ihn. Zurueck kommt der Anteil des
         * Fensters, der im Schatten liegt - der Rest der direkten Strahlung
         * geht durch. */
        $dach_anteil = fb_dach_anteil($sonne['hoehe_geo'], $sonne['azimut'],
                                      $f['azimut'], $f['dach_tiefe'],
                                      $f['dach_hoehe'], $f['fenster_hoehe'],
                                      $f['neigung']);
        $e['dach'] = (int) round($dach_anteil * 100.0);
        $strahlen = fb_fensterstrahlung($dni, $diffus, $global, $cos_theta, $f['neigung'],
                                        $cfg['albedo'] / 100.0, $cfg['iam_b0'] / 100.0,
                                        $verschattet, $modell, $sonne['hoehe_geo'], $jetzt,
                                        1.0 - $dach_anteil);
        $glas = $strahlen['gesamt'];
        $e['glas'] = (int) round($glas);
        $e['kranz'] = (int) round($strahlen['kranz']);
        $e['watt'] = (int) round($glas * (float) $f['flaeche'] * ((int) $f['gwert'] / 100.0));

        /* --- Blendschutz: eine EIGENE Aussage ---
         *
         * Sie geht mit Absicht NICHT in das Urteil ein. Tief stehende Sonne
         * blendet auch im Januar, wenn die Waerme hochwillkommen ist; wer
         * beides in eine Zahl mischt, kann hinterher nicht mehr sagen, warum
         * ein Fenster zu ist. In Loxone gehoert dieser Wert deshalb an einen
         * ANDEREN Eingang als die Waermefreigabe.
         *
         * Gerechnet wird sie auch dann, wenn Messwerte fehlen - sie braucht
         * nur die Geometrie und die Strahlung. */
        if ((int) $f['blend_hoehe'] > 0 && !$verschattet && $cos_theta > 0.0
            && $sonne['hoehe'] > 0.0
            && $sonne['hoehe'] <= (float) $f['blend_hoehe']
            && $e['einfall'] >= 0 && $e['einfall'] <= (int) $f['blend_winkel']
            && ($strahlen['direkt'] + $strahlen['kranz']) > 50.0) {
            $e['blendung'] = 1;
            $anzahl_blendung++;
        }

        /* --- Nachtdaemmung: dieselbe Bilanz, nachts und ohne Sonne ---
         *
         * Ein geschlossener Rollladen ist nachts ein Waermeschutz. Verlangt
         * wird dreierlei: die Sonne ist unten, es ist kalt genug, und der
         * Tag will ueberhaupt Waerme. Der dritte Punkt ist der wichtige - in
         * einer lauen Augustnacht bringt ein geschlossener Rollladen nichts
         * ausser einem dunklen Zimmer. */
        if (!empty($cfg['daemmen_ein']) && !empty($f['daemmen'])
            && $sonne['hoehe'] <= 0.0
            && $werte['aussen'] !== null
            && $werte['aussen'] <= (float) $cfg['daemm_grenze']
            && $n_tag !== null && $n_tag > 0.0) {
            $e['daemmen'] = 1;
            $anzahl_daemmen++;
        }

        /* --- Was hat Loxone daraus gemacht? ---
         * Die Rueckmeldung wird HIER nur eingesammelt; verglichen wird sie
         * weiter unten, wenn das Urteil feststeht. */
        if (!empty($cfg['stellung_ein'])) {
            list($st, $st_alter) = fb_messwert($messwerte,
                'stellung.' . strtolower($f['kuerzel']), $ha, $jetzt);
            if ($st !== null) { $e['stellung'] = (int) round($st); }
        }

        /* --- Der Raumteil des Waermebedarfs ---
         *
         * Bezugsgroesse ist die BESCHATTUNGSGRENZE des Raumes, nicht sein
         * Heizsollwert. In Loxone ist das der Parameter TShadeHeat des
         * Raumreglers - in dieser Anlage 25 Grad -, also die Temperatur, ab
         * der der Raum keine weitere Sonne mehr will.
         *
         * Der Unterschied ist nicht akademisch. Ein Schlafzimmer mit 22 Grad
         * Heizsollwert waere im Sommer dauernd "zu warm" und wuerde jede
         * Sonne abweisen, auch im Oktober. Deshalb heisst der Messwert
         * 'grenze.<raum>' und nicht 'soll.<raum>': ein Name, den man
         * verwechseln kann, wird verwechselt.
         */
        $n_raum = null;
        $raum_ist = null; $raum_grenze = null;
        if (!empty($f['raumwerte']) && $f['raum'] !== '') {
            list($raum_ist, $a1)    = fb_messwert($messwerte, 'ist.' . $f['raum'], $ha, $jetzt);
            list($raum_grenze, $a2) = fb_messwert($messwerte, 'grenze.' . $f['raum'], $ha, $jetzt);
            if ($raum_ist === null) { $fehlend[] = 'ist.' . $f['raum']; }
            if ($raum_grenze === null) { $fehlend[] = 'grenze.' . $f['raum']; }
            if ($raum_ist !== null && $raum_grenze !== null) {
                /* Die Traegheit hebt die Grenze an: ein massives Zimmer
                 * vertraegt eine Stunde Sonne, ein Dachzimmer nicht. Sie
                 * verschiebt also den Punkt, ab dem es dem Raum zu warm
                 * wird - sie erfindet keine Temperatur. */
                $grenze = $raum_grenze + ((int) $f['traegheit']) / 10.0;
                $n_raum = fb_klemme(($grenze - $raum_ist)
                                    / max(0.1, (float) $cfg['spreizung_raum'] / 10.0), -1.0, 1.0);
            }
        }

        /* --- Fehlt etwas Notwendiges, gibt es kein Urteil --- */
        $daten_fehlen = ($pflicht_fehlt || $n_tag === null
                         || (!empty($f['raumwerte']) && $f['raum'] !== '' && $n_raum === null));
        if ($daten_fehlen) {
            $e['grund'] = 'keine_daten';
            $e['grundnr'] = $grund_nr['keine_daten'];
            $e['begruendung'] = fb_t('FB_SATZ.KEINE_DATEN');     // O16
            $stand['fenster'][(string) $nr] = $e;
            continue;
        }

        /* --- Der Waermebedarf ---
         *
         * Zwei Teile, gewichtet addiert und nicht miteinander verundet. Ein
         * UND liesse den Raum die Jahreszeit ueberstimmen (dann waere im
         * September alles zu), ein ODER umgekehrt (dann bliebe im August
         * alles offen). Die Summe ist stetig, und der Anwender kann die
         * Gewichtung verschieben, ohne den Bauplan zu aendern. */
        /* --- Der Tagesbilanzteil: wie viel hat der Raum heute schon? ---
         *
         * Nicht die Temperatur, sondern die WAERMEMENGE. Ein Zimmer, das
         * seit acht Uhr drei Kilowattstunden aufgenommen hat, ist voll -
         * auch wenn das Thermometer noch 24 Grad zeigt, denn die Wand ist
         * warm und gibt das abends wieder ab. Genau diese Groesse fehlt
         * einer Momentaufnahme.
         *
         * Bei einem leeren Raum ist der Teil +1 (nimm ruhig), bei einem
         * vollen -1. */
        $n_bilanz = null;
        if ($gb > 0.0 && !empty($f['raumwerte']) && $f['raum'] !== ''
            && isset($bilanz['raeume'][$f['raum']])) {
            /* DIE SCHWELLE HAENGT AN DER RAUMGROESSE.
             *
             * 3000 Wh sind fuer ein 5-Quadratmeter-Duschbad eine andere
             * Aussage als fuer ein 25-Quadratmeter-Wohnzimmer - im ersten
             * Fall laengst zu viel, im zweiten kaum der halbe Tag. Deshalb
             * steht in der Einstellung jetzt eine Zahl JE QUADRATMETER, und
             * die Flaeche kommt aus der Projektdatei. */
            list($qm, $geschaetzt) = fb_raumflaeche($cfg, $f['raum']);
            $voll = max(1.0, (float) $cfg['bilanz_voll_qm'] * $qm);
            $n_bilanz = fb_klemme(1.0 - 2.0 * ((float) $bilanz['raeume'][$f['raum']] / $voll),
                                  -1.0, 1.0);
            $e['raum_qm'] = round($qm, 1);
            $e['raum_qm_geschaetzt'] = $geschaetzt ? 1 : 0;
        }

        /* Vier Teile, gewichtet addiert. Wer keine Zahl hat, faellt samt
         * seinem Gewicht heraus - siehe die Begruendung weiter oben. */
        $teile = array();
        if ($n_raum   !== null) { $teile[] = array($gr, $n_raum); }
        if ($n_tag    !== null) { $teile[] = array($gt, $n_tag); }
        if ($n_bilanz !== null) { $teile[] = array($gb, $n_bilanz); }
        if ($n_morgen !== null) { $teile[] = array($gm, $n_morgen); }
        $summe = 0.0; $gsumme = 0.0;
        foreach ($teile as $t) { $summe += $t[0] * $t[1]; $gsumme += $t[0]; }
        if ($gsumme <= 0.0) {
            /* Alle Gewichte auf null: dann bleibt der Tagesteil als
             * Rueckfall, und wenn auch der fehlt, gibt es kein Urteil. */
            $n = $n_tag === null ? 0.0 : $n_tag;
        } else {
            $n = fb_klemme($summe / $gsumme, -1.0, 1.0);
        }
        /* EINE HARTE OBERGRENZE: ein Raum, der ueber seiner
         * Beschattungsgrenze liegt, bekommt nie ein positives Urteil.
         * "Lass Sonne in das 26 Grad warme Zimmer, es wird ja ein kuehler
         * Tag" ist ein Satz, den niemand hoeren will - und die gewichtete
         * Summe kann ihn sonst sagen. Beschattung folgt daraus NICHT; das
         * Urteil steht dann auf 0, also auf "keine Meinung". */
        if ($n_raum !== null && $n_raum < 0.0 && $n > 0.0) { $n = 0.0; }

        /* --- Das Gewicht des Eintrags ---
         *
         * Gewogen wird der DIREKTE Anteil, nicht die gesamte Strahlung am
         * Glas. Das ist eine Korrektur aus dem ersten Vollversuch mit 25
         * Fenstern, und sie ist wichtig genug, um sie hier auszuschreiben:
         *
         * Himmelsdiffus und Bodenreflex stehen an JEDEM Fenster, den ganzen
         * Tag, und sie sind an allen Fenstern fast gleich gross. Am
         * 23.08.2026 waren das 121 W/m2. Bei einer Bezugsstrahlung von 250
         * ergab das allein schon ein halbes Gewicht - und damit meldeten
         * die fuenf NORDfenster, auf die um zehn Uhr keine Sonne faellt,
         * ein Urteil von -39 und verlangten Beschattung. Das ist keine
         * Kleinigkeit: der Anwender liest daran ab, dass das Plugin nicht
         * versteht, wo die Sonne steht.
         *
         * Der direkte Anteil dagegen ist genau das, was dieses Fenster von
         * den anderen unterscheidet - und genau das, was der
         * AutoJalousie-Baustein hinter uns wegnimmt. Steht die Sonne nicht
         * am Glas oder ist sie verschattet, ist er null, und das Urteil ist
         * 0: keine Meinung.
         *
         * Was dabei NICHT verlorengeht: die Anzeige. 'glas' und 'watt'
         * fuehren weiter die gesamte Strahlung samt Diffusanteil - das ist
         * die ehrliche physikalische Zahl, und sie steht auch in der
         * Begruendung. Nur das GEWICHT des Urteils haengt am direkten Teil.
         */
        $s = fb_klemme($strahlen['direkt'] / max(1.0, (float) $cfg['e_ref']), 0.0, 1.0);
        $e['urteil'] = (int) round(100.0 * $n * $s);

        /* --- Hysterese. Ohne sie flattert der Rollladen am Schwellwert. --- */
        if ($war_beschattet) {
            $e['beschatten'] = ($e['urteil'] <= -(int) $cfg['schwelle_aus']) ? 1 : 0;
        } else {
            $e['beschatten'] = ($e['urteil'] <= -(int) $cfg['schwelle_ein']) ? 1 : 0;
        }
        /* URTEIL 0 HEISST "KEINE MEINUNG" UND NIE "BESCHATTEN".
         *
         * Steht die Ausschaltschwelle auf 0 - und das ist ein zulaessiger
         * Wert -, lautet die Haltebedingung oben "urteil <= 0". Damit rastet
         * eine einmal begonnene Beschattung dauerhaft ein: nachts ist das
         * Urteil 0, weil die Sonne weg ist, und der Rollladen bliebe die
         * ganze Nacht und alle Folgetage unten. Gemessen ueber zwei Tage in
         * Fuenfminutenschritten: eingeschaltet nach 280 Minuten, wieder
         * ausgeschaltet nie.
         *
         * Die eine Zeile ist der robuste Weg: bei Urteil 0 lautet der Grund
         * ohnehin immer 'nicht_am_glas', 'zu_wenig_sonne' oder
         * 'keine_daten'. Aus keinem davon folgt eine Beschattung. */
        if ($e['urteil'] === 0) { $e['beschatten'] = 0; }
        if ($e['beschatten']) { $anzahl_beschatten++; }

        /* --- Der Grund, und zwar der beherrschende ---
         * Die Reihenfolge ist die der Ausschlusskraft: was gar nicht am
         * Glas ankommt, braucht keine Bewertung. Erst danach wird gefragt,
         * WER dagegen ist. */
        $raum_dagegen = ($n_raum !== null && $n_raum < 0.0);
        $tag_dagegen  = ($n_tag !== null && $n_tag < 0.0);
        $bilanz_dagegen = ($n_bilanz !== null && $n_bilanz < 0.0);
        if ($cos_theta <= 0.0 || $sonne['hoehe'] <= 0.0) {
            $e['grund'] = 'nicht_am_glas';
        } elseif ($verschattet && $strahlen['direkt'] <= 0.0) {
            $e['grund'] = 'verschattet';
        } elseif ($s < 0.05) {
            $e['grund'] = 'zu_wenig_sonne';
        } elseif ($e['urteil'] > 0) {
            $e['grund'] = 'erwuenscht';
        } elseif ($raum_dagegen && $tag_dagegen) {
            $e['grund'] = 'raum_und_tag';
        } elseif ($raum_dagegen) {
            $e['grund'] = 'raum_zu_warm';
        } elseif ($tag_dagegen) {
            $e['grund'] = 'tag_zu_warm';
        } elseif ($bilanz_dagegen) {
            $e['grund'] = 'raum_voll';
        } elseif ($n_morgen !== null && $n_morgen < 0.0) {
            $e['grund'] = 'morgen_zu_warm';
        } else {
            /* Urteil 0, und niemand ist dagegen: dann ist der Eintrag zu
             * klein, um eine Meinung zu rechtfertigen. */
            $e['grund'] = 'zu_wenig_sonne';
        }
        $e['grundnr'] = $grund_nr[$e['grund']];

        /* --- Die Zeile, die das Urteil in einem Satz begruendet ---
         * Wer nicht sieht, WARUM ein Fenster beschattet wird, schaltet das
         * Plugin nach der ersten Ueberraschung ab. Deshalb steht sie nicht
         * in der Hilfe, sondern neben dem Wert. */
        /* --- Forderung gegen Wirklichkeit ---
         *
         * Erst jetzt, wo das Urteil feststeht, laesst sich sagen, ob Loxone
         * getan hat, was das Plugin verlangt. Gemeldet wird erst nach einer
         * Frist: ein Rollladen braucht seine Zeit, und der AutoJalousie hat
         * seine eigene Verzoegerung.
         *
         * GEWERTET WIRD NUR EINE FORDERUNG (0.12.17, 14.10.2026). Verlangt
         * ist ein geschlossener Rollladen, wenn beschatten = 1 ODER
         * daemmen = 1 ist. 'daemmen' steht oben schon fest und ist nur 1,
         * wenn die Nachtdaemmung eingeschaltet ist und fuer dieses Fenster
         * gilt. Bis 0.12.16 hiess es hier gefahren = (beschatten === zu):
         * ein Rollladen, der ohne Forderung zu war - jede Nacht, bei
         * Blendung, von Hand -, galt nach der Frist als "passt nicht", stand
         * im Protokoll und in NICHT_GEFAHREN; ein offener Rollladen bei
         * verlangter Nachtdaemmung galt als "passt". Ist nichts verlangt,
         * gibt es keine Aussage (-1), die Abweichungszeit beginnt von vorn,
         * gemeldet und gezaehlt wird nichts.
         *
         * -1 heisst damit: Stellung unbekannt, "Stellung auswerten" aus,
         * oder nichts verlangt. Der Wertebereich bleibt -1..1. */
        if (!empty($cfg['stellung_ein']) && $e['stellung'] >= 0) {
            $zu = ((int) $e['stellung'] >= (int) $cfg['stellung_zu']) ? 1 : 0;
            $verlangt = ((int) $e['beschatten'] === 1 || (int) $e['daemmen'] === 1);
            $e['gefahren'] = $verlangt ? $zu : -1;
            if (!$verlangt) { $e['abweicht_seit'] = 0; }
            if ($e['gefahren'] === 0) {
                /* Seit wann weicht es ab? Der Zeitpunkt kommt aus dem
                 * vorigen Stand und wandert mit, solange die Abweichung
                 * besteht. */
                $seit = isset($vor['abweicht_seit']) && (int) $vor['abweicht_seit'] > 0
                        && isset($vor['gefahren']) && (int) $vor['gefahren'] === 0
                      ? (int) $vor['abweicht_seit'] : (int) $jetzt;
                $e['abweicht_seit'] = $seit;
                if (($jetzt - $seit) >= (int) $cfg['stellung_frist']) {
                    $anzahl_nicht_gefahren++;
                    $e['gemeldet'] = 1;
                }
            }
        }

        $e['begruendung'] = fb_begruendung($e, $sonne, $n_raum, $n_tag,
                                           $raum_ist, $raum_grenze, $werte, $verschattet,
                                           count($punkte) > 0, $n_bilanz, $n_morgen);
        if ($unlesbar) {
            $e['begruendung'] .= ' ' . sprintf(fb_t('FB_SATZ.HORIZONT_UNLESBAR'), count($unlesbar));
        }
        $stand['fenster'][(string) $nr] = $e;
    }

    $stand['fehlend'] = array_values(array_unique($fehlend));
    $stand['anzahl']  = $anzahl_fenster;
    $stand['beschatten_anzahl'] = $anzahl_beschatten;
    $stand['blendung_anzahl']   = $anzahl_blendung;
    $stand['daemmen_anzahl']    = $anzahl_daemmen;
    $stand['nicht_gefahren']    = $anzahl_nicht_gefahren;
    $stand['wh_tag']            = (int) round($wh_gesamt);
    $stand['ok'] = (count($stand['fehlend']) === 0 && $anzahl_fenster > 0) ? 1 : 0;
    if ($stand['fehlend']) { $stand['meldung'] = 'MESSWERTE_FEHLEN'; }
    elseif ($anzahl_fenster === 0) { $stand['meldung'] = 'KEIN_FENSTER'; }
    return $stand;
}

/**
 * Ein Satz, der das Urteil erklaert - aus der Sprachdatei (Abschnitt
 * FB_SATZ), in der Sprache des LoxBerry.
 *
 * O16 (Durchgang 30.09.2026): bis 0.12.10 stand der Satz deutsch und in
 * Umschrift im Quelltext; die englische Oberflaeche zeigte ihn so, und die
 * deutsche zeigte "gueltige" und "ueber" (gemessen, Oberflaeche-Pruefer
 * Nr. 16). Er wandert weiter unveraendert nach MQTT - in der Sprache, in der
 * er gerechnet wurde (Cron: Base.Lang aus general.json, siehe fb_sprache()).
 */
function fb_begruendung($e, $sonne, $n_raum, $n_tag, $raum_ist, $raum_grenze,
                        $werte, $verschattet, $horizont_da,
                        $n_bilanz = null, $n_morgen = null)
{
    $t = array();
    $t[] = sprintf(fb_t('FB_SATZ.SONNE'),
                   (int) round($sonne['hoehe']), (int) round($sonne['azimut']));
    if ($e['einfall'] >= 0) {
        $t[] = sprintf(fb_t('FB_SATZ.EINFALL'), (int) $e['einfall']);
    } else {
        $t[] = fb_t('FB_SATZ.HINTER');
    }
    if (!empty($e['dach'])) {
        /* Nur nennen, wenn er auch wirkt - ein Satzteil "0 Prozent
         * verschattet" bei jedem Fenster den ganzen Winter waere Laerm. */
        $t[] = sprintf(fb_t('FB_SATZ.DACH'), (int) $e['dach']);
    }
    if ($verschattet) {
        $t[] = fb_t('FB_SATZ.HORIZONT');
    } elseif (!$horizont_da) {
        $t[] = fb_t('FB_SATZ.KEIN_HORIZONT');
    }
    $t[] = sprintf(fb_t('FB_SATZ.GLAS'), (int) $e['glas'], (int) $e['watt']);
    if ($raum_ist !== null && $raum_grenze !== null) {
        $t[] = sprintf(fb_t('FB_SATZ.RAUM'), $raum_ist, $raum_grenze);
    } else {
        $t[] = fb_t('FB_SATZ.OHNE_RAUM');
    }
    if ($werte['prognose'] !== null) {
        $t[] = sprintf(fb_t('FB_SATZ.PROGNOSE'), $werte['prognose']);
    }
    if ($n_bilanz !== null) {
        $t[] = sprintf(fb_t('FB_SATZ.BILANZ'), (int) $e['wh']);
        /* DIE RAUMFLAECHE GEHOERT IN DEN SATZ.
         *
         * Der Bilanzteil misst Wattstunden je Quadratmeter Grundflaeche.
         * Steht dort eine geschaetzte Flaeche, ist das Urteil um genau den
         * Faktor daneben, um den die Schaetzung danebenliegt - und ohne
         * diesen Halbsatz saehe eine geschaetzte Flaeche im Ergebnis
         * genauso aus wie eine aus der Projektdatei gelesene. */
        if (isset($e['raum_qm'])) {
            $t[] = sprintf(fb_t('FB_SATZ.RAUM_QM'), (float) $e['raum_qm'])
                 . (empty($e['raum_qm_geschaetzt']) ? '' : ' (' . fb_t('FB_SATZ.GESCHAETZT') . ')');
        }
    }
    if ($n_morgen !== null && $werte['prognose1'] !== null) {
        $t[] = sprintf(fb_t('FB_SATZ.MORGEN'), $werte['prognose1']);
    }
    if (!empty($e['blendung'])) { $t[] = fb_t('FB_SATZ.BLENDET'); }
    if (!empty($e['daemmen']))  { $t[] = fb_t('FB_SATZ.DAEMMUNG'); }
    if (isset($e['gefahren']) && (int) $e['gefahren'] === 0 && !empty($e['gemeldet'])) {
        $t[] = sprintf(fb_t('FB_SATZ.STELLUNG'), (int) $e['stellung']);
    }
    $t[] = sprintf(fb_t('FB_SATZ.URTEIL'), (int) $e['urteil']);
    return implode('; ', $t) . '.';
}

/**
 * Einen Lauf ausfuehren: rechnen, ablegen, senden.
 *
 * $erzwingen = true uebergeht den Rechentakt (fuer den Knopf im Reiter
 * Test). Rueckgabe: array(gerechnet, Stand).
 *
 * Der Rechentakt ist kein Schoenheitsmittel: Loxone schickt bei einem
 * Wetterwechsel ein Dutzend virtueller Ausgaenge in derselben Sekunde los,
 * und jeder davon landet im Endpunkt. Ohne Mindestabstand rechnete das
 * Plugin ein Dutzend Mal und schickte ein Dutzend MQTT-Salven.
 */
function fb_lauf($erzwingen = false, $erzeugen = true)
{
    /* $erzeugen = false: die Konfiguration wird NUR gelesen. Der Endpunkt
     * ruft ausschliesslich so auf.
     *
     * Der Grund ist gemessen: mit $erzeugen = true legte ein einziger
     * melden-Aufruf bei beschaedigter Konfiguration eine .kaputt-Datei an
     * und stellte aus der Zweitschrift wieder her. Das ist an sich
     * richtiges Verhalten - aber es gehoert in den angemeldeten Bereich und
     * in den Cron, nicht in einen HTTP-Aufruf aus dem Heimnetz. Damit gilt
     * jetzt ohne Ausnahme: der Endpunkt schreibt in data/ und log/, nie in
     * config/. */
    $p = fb_paths();
    /* Waehrend einer Aktualisierung nichts rechnen und nichts schreiben -
     * weder aus dem Takt noch aus dem Endpunkt noch aus der Oberflaeche;
     * siehe fb_upgrade_laeuft(). Vor fb_config(): auch die Konfiguration
     * bleibt, wie sie ist. fb_log() und nicht fb_log_wenn_neu(): dessen
     * Merker liegt im Datenordner und legte ihn in der Luecke wieder an. */
    if (fb_upgrade_laeuft()) {
        fb_log('Eine Aktualisierung laeuft (Marke ' . basename($p['marke'])
             . ') - dieser Lauf setzt aus.');
        /* C6 (Durchgang 30.09.2026): das dritte Feld nennt den Grund, aus dem
         * nicht gerechnet wurde - 'aktualisierung', 'takt' oder 'sperre';
         * leer, wenn gerechnet wurde. Bis 0.12.10 meldete die Oberflaeche
         * "es wurde sofort neu gerechnet", auch wenn die Sperre belegt war
         * (gemessen, Code-Pruefer Nr. 8). */
        return array(false, fb_stand(), 'aktualisierung');
    }
    $cfg = fb_config($erzeugen);
    $vorher = fb_stand();
    $jetzt = time();
    /* M8: die Abodatei nachfuehren - nur aus Cron und Oberflaeche
     * ($erzeugen), der Endpunkt schreibt nie nach config/. */
    if ($erzeugen && $p['home'] !== '') { fb_abo_datei($cfg['mqtt_topic'], true); }

    /* EIN STAND AUS DER ZUKUNFT DARF DEN LAUF NICHT ANHALTEN.
     *
     * Bis 0.12.6 wurde die Differenz roh verglichen. Steht in stand.json
     * ein Stempel, der in der Zukunft liegt - eine Uhr, die
     * zurueckgestellt wird, genuegt dafuer -, ist ($jetzt - ts) negativ
     * und damit DAUERHAFT kleiner als der Rechentakt. Gemessen an einem
     * nachgestellten LoxBerry: drei Laeufe hintereinander, null gerechnet,
     * und zwar ohne eine Zeile im Protokoll; nur der Knopf im Reiter Test
     * ($erzwingen = true) kam noch durch. Der Cron ruft mit
     * $erzwingen = false und haette nie wieder gerechnet.
     *
     * Fuer MESSWERTE ist dieselbe Gefahr seit jeher behandelt
     * (fb_messwert, Schranke FB_UHRSPRUNG) - hier fehlte sie. Jetzt gilt
     * dieselbe Schranke, und der Fall wird EINMAL gemeldet: ein Plugin,
     * das seinen eigenen Zustand verwirft, sagt es. */
    $abstand = isset($vorher['ts']) ? ($jetzt - (int) $vorher['ts']) : null;
    if ($abstand !== null && $abstand < -FB_UHRSPRUNG) {
        fb_log_wenn_neu('uhrsprung', sprintf(
            'Der gespeicherte Stand traegt einen Zeitstempel aus der Zukunft '
            . '(%s, also %d Sekunden voraus). Er wird verworfen und neu '
            . 'gerechnet. Wenn das wiederkehrt, geht die Uhr des LoxBerry '
            . 'falsch - dann stimmt auch der Tageswechsel der Bilanz nicht.',
            date('Y-m-d H:i:s', (int) $vorher['ts']), -$abstand));
        $vorher = array();
        $abstand = null;
    }
    /* a1 (Verbesserungsbau 01.10.2026): liegt der Stand mehr als
     * FB_ZUKUNFT_TOLERANZ (5 s) in der Zukunft, gilt er am Endpunkt als keine
     * Aussage (fb_zeile(): OK=0). Dann wird SOFORT neu gerechnet, nicht erst,
     * wenn die Uhr den Stempel eingeholt hat - bis 0.12.12 hielt die
     * Rechentaktbremse einen Stand bis 300 s voraus fest. Der vorige Stand
     * bleibt fuer die Hysterese erhalten (verworfen wird er wie bisher erst
     * ab FB_UHRSPRUNG, Block darueber). */
    if ($abstand !== null && $abstand < -FB_ZUKUNFT_TOLERANZ) {
        fb_log_wenn_neu('zukunft', sprintf(
            'Der gespeicherte Stand liegt %d Sekunden in der Zukunft (%s) - er gilt '
            . 'als keine Aussage (OK=0) und wird sofort neu gerechnet. Kehrt das '
            . 'wieder, springt die Uhr des LoxBerry.',
            -$abstand, date('Y-m-d H:i:s', (int) $vorher['ts'])));
        $abstand = null;
    }
    if (!$erzwingen && $abstand !== null
        && $abstand < (int) $cfg['rechentakt']) {
        return array(false, $vorher, 'takt');
    }

    /* EINE SPERRE UM DEN GANZEN LAUF.
     *
     * Der Cron und ein melden-Aufruf koennen sich ueberholen: beide lesen
     * bilanz.json, beide rechnen dieselbe Spanne an, der zweite Schreiber
     * gewinnt - die Wattstunden einer Spanne gehen verloren, und es gehen
     * zwei MQTT-Salven mit verschiedenem Inhalt hinaus. Die
     * Rechentaktbremse oben ist ein Lesen-und-Vergleichen, also nicht
     * unteilbar.
     *
     * Nicht blockierend: wer die Sperre nicht bekommt, kehrt genauso um wie
     * bei der Rechentaktbremse. Ein wartender Cron-Lauf waere schlechter -
     * er staute sich hinter einem haengenden Endpunktaufruf.
     *
     * EIGENE Sperrdatei, nicht die der Konfiguration: flock() auf zwei
     * Griffen derselben Datei im selben Prozess blockiert sich selbst, und
     * fb_config_speichern() greift innerhalb dieses Laufs auf config.lock. */
    $sperre = null;
    if (is_dir($p['datadir']) || @mkdir($p['datadir'], 0775, true) || is_dir($p['datadir'])) {
        $sperre = @fopen($p['datadir'] . '/lauf.lock', 'c+');
    }
    if ($sperre !== false && $sperre !== null) {
        if (!@flock($sperre, LOCK_EX | LOCK_NB)) {
            fclose($sperre);
            return array(false, $vorher, 'sperre');
        }
    } else {
        $sperre = null;
    }

    $messwerte = fb_messwerte();

    /* Erst der Tageswechsel, dann die Rechnung: sonst schriebe der erste
     * Lauf nach Mitternacht die Wattstunden von gestern fort. */
    /* C3: die Tagesbilanz streng lesen - eine abgeschnittene geht nach
     * bilanz.json.kaputt, mit einer Zeile, statt still als leer zu gelten. */
    list($bilanz_roh, ) = fb_langzeit_lesen($p['bilanz']);
    $bilanz = fb_tageswechsel($cfg, $bilanz_roh, $jetzt);

    $stand = fb_rechnen($cfg, $messwerte, $jetzt, $vorher, $bilanz);

    /* --- Die Vorausschau ---
     * Dieselbe Rechnung noch einmal, nur mit verschobener Zeit. Die
     * Messwerte bleiben stehen; es wandert allein die Geometrie. Das ist
     * ausdruecklich KEINE Wettervorhersage - die Wolken in einer halben
     * Stunde kennt niemand -, aber es ist genau die Groesse, die dem
     * AutoJalousie-Baustein fehlt: der hat eine Einschaltverzoegerung, und
     * ohne Vorausschau faehrt der Rollladen erst, wenn die Sonne schon eine
     * halbe Stunde im Zimmer steht. */
    if ((int) $cfg['vorschau'] > 0) {
        /* Die Stempel wandern mit - siehe fb_messwerte_verschieben(). */
        $spaeter = fb_rechnen($cfg,
                              fb_messwerte_verschieben($messwerte, (int) $cfg['vorschau']),
                              $jetzt + (int) $cfg['vorschau'], $vorher, $bilanz);
        foreach (array_keys($stand['fenster']) as $nr) {
            /* 0.12.37 (E2): die Leistung durchs Glas in der Vorausschau - fuer haus/sonne/raum/<raum>/watt30. */
            $stand['fenster'][$nr]['watt30'] =
                isset($spaeter['fenster'][$nr]['watt'])
                ? (int) $spaeter['fenster'][$nr]['watt'] : 0;
            $stand['fenster'][$nr]['urteil30'] =
                isset($spaeter['fenster'][$nr]['urteil'])
                ? (int) $spaeter['fenster'][$nr]['urteil'] : 0;
            $stand['fenster'][$nr]['beschatten30'] =
                isset($spaeter['fenster'][$nr]['beschatten'])
                ? (int) $spaeter['fenster'][$nr]['beschatten'] : 0;
        }
        $stand['beschatten30_anzahl'] = (int) $spaeter['beschatten_anzahl'];
        /* Der Sonnenstand wird NUR uebernommen, wenn er wirklich gerechnet
         * wurde. Ohne Standort gibt es keinen - und eine 0 an dieser Stelle
         * waere kein fehlender Wert, sondern ein falscher: 0 Grad Hoehe ist
         * ein Sonnenaufgang. Ein nicht gesetzter Schluessel ist ehrlicher,
         * und jede Stelle, die ihn liest, prueft ohnehin mit isset(). */
        if (isset($spaeter['sonne_hoehe'])) {
            $stand['sonne_hoehe30']  = $spaeter['sonne_hoehe'];
            $stand['sonne_azimut30'] = $spaeter['sonne_azimut'];
        }
    }

    /* Jetzt erst fortschreiben - die Wattzahlen dieses Laufes gelten fuer
     * das Stueck Zeit, das seit dem letzten vergangen ist. */
    $bilanz = fb_bilanz_fortschreiben($cfg, $stand, $bilanz, $messwerte, $jetzt);
    foreach (array_keys($stand['fenster']) as $nr) {
        $stand['fenster'][$nr]['wh'] = isset($bilanz['fenster'][$nr])
            ? (int) round($bilanz['fenster'][$nr]) : 0;
    }
    $stand['wh_tag'] = (int) round(array_sum($bilanz['fenster']));

    $stand['felder'] = fb_felderwerte($stand, $cfg);
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    fb_json_schreiben($p['stand'], $stand, 0644);
    fb_json_schreiben($p['bilanz'], $bilanz, 0644);

    fb_tagesbericht($cfg, $bilanz, $stand, $jetzt);
    fb_pv_warnen($cfg);

    if ($stand['meldung'] === 'KEIN_STANDORT') {
        fb_log_wenn_neu('lauf', 'Es ist kein Standort eingetragen - ohne Breite und Laenge '
            . 'laesst sich kein Sonnenstand rechnen. Reiter Einstellungen.');
    } elseif ($stand['meldung'] === 'KEIN_FENSTER') {
        fb_log_wenn_neu('lauf', 'Es ist kein Fenster eingerichtet.');
    } elseif ($stand['fehlend']) {
        fb_log_wenn_neu('lauf', 'Es fehlen gueltige Messwerte: '
            . implode(', ', $stand['fehlend']) . ' - es wird nichts geraten.');
    } else {
        fb_log_wenn_neu('lauf', sprintf('%d von %d Fenstern wollen Beschattung '
            . '(Sonne %d Grad hoch, %d Grad Azimut, %d W/m2).',
            (int) $stand['beschatten_anzahl'], (int) $stand['anzahl'],
            (int) round($stand['sonne_hoehe']), (int) round($stand['sonne_azimut']),
            (int) round($stand['strahlung'])));
    }
    if (!empty($cfg['stellung_ein']) && (int) $stand['nicht_gefahren'] > 0) {
        $namen = array();
        foreach ($stand['fenster'] as $e) {
            if (!empty($e['gemeldet'])) {
                $namen[] = $e['kuerzel'] . ' (' . (int) $e['stellung'] . '%)';
            }
        }
        fb_log_wenn_neu('stellung', sprintf(
            '%d Fenster stehen anders, als das Urteil verlangt: %s. '
            . 'Entweder greift die Freigabe in Loxone nicht, oder der '
            . 'Rollladen kommt nicht durch.',
            (int) $stand['nicht_gefahren'], fb_liste_kurz($namen)));
    }

    fb_mqtt_senden($cfg, $stand);
    /* 0.12.37 (fremder Pruefer C1): die Flanken der Sprachansagen nach JEDER Rechnung und unter der Laufsperre - bis
     * 0.12.36 nur im Cron (bin/fb_lauf.php). Kamen die Messwerte ueber Endpunkt oder Befehlsbruecke, rechnete meist
     * dieser Weg; der Cron stieg danach am Rechentakt aus, und eine Flanke kam spaet oder nie (nachgestellt,
     * Pruefung-Beschattung_Fensterbilanz-0.12.37, Zeilen C1). Der Merker wird hier fortgeschrieben, also sagt kein
     * zweiter Weg dieselbe Flanke noch einmal an. Aus dem Endpunkt ($erzeugen = false) wird nur hingelegt. */
    fb_ansage_takt($stand, $jetzt, (bool) $erzeugen);
    if ($sperre !== null) { @flock($sperre, LOCK_UN); fclose($sperre); }
    return array(true, $stand, '');
}

/**
 * C6: der Satz fuer "es wurde NICHT sofort gerechnet" - nach dem Grund aus
 * fb_lauf(). Leer, wenn gerechnet wurde.
 */
function fb_lauf_grund_text($grund)
{
    if ($grund === 'sperre')         { return fb_t('ALLG.NICHT_GERECHNET_SPERRE'); }
    if ($grund === 'aktualisierung') { return fb_t('ALLG.NICHT_GERECHNET_UPDATE'); }
    if ($grund === 'takt')           { return fb_t('ALLG.NICHT_GERECHNET_TAKT'); }
    return '';
}

/* ==================================================================
 * MQTT
 * ================================================================== */

/**
 * Zustand des LoxBerry-Gateways.
 *
 * Gelesen werden drei Dinge aus DEMSELBEN Block: ob es eingerichtet ist, ob
 * es von selbst startet (Schluessel Gatewayautostart - Mqtt.Autostart gibt
 * es NICHT, das war die Fehlerquelle in vier Plugins dieses Hauses) und in
 * welcher FASSUNG es laeuft. Die Fassung entscheidet, ob der Anwender ein
 * Abonnement von Hand eintragen muss: unter V2 schaltet der LoxBerry-Kern
 * die Knoepfe auf der Abonnement-Seite ab.
 *
 * 0 bei 'fassung' heisst "nicht lesbar" und wird NICHT auf 1 vorbelegt -
 * "unbekannt" und "Fassung 1" sind verschiedene Aussagen.
 */
function fb_mqtt_zustand()
{
    $p = fb_paths();
    $leer = array('gefunden' => 0, 'autostart' => 0, 'udpport' => 0, 'fassung' => 0);
    if ($p['home'] === '') { return $leer; }
    $gen = fb_json_lesen($p['home'] . '/config/system/general.json');
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $leer; }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross])) { return $m[$gross]; }
        return isset($m[$klein]) ? $m[$klein] : '';
    };
    return array(
        'gefunden'  => 1,
        'autostart' => gesund_autostart($hol('Gatewayautostart', 'gatewayautostart')) ? 1 : 0,
        'udpport'   => (int) $hol('Udpinport', 'udpinport'),
        'fassung'   => (int) $hol('Gatewayversion', 'gatewayversion'),
    );
}

/**
 * Ein Thema fuer das Gateway. Das Gateway liest die UDP-Zeile als drei
 * Teile - Verb, Thema, Rest -, getrennt an Leerzeichen. Ein Leerzeichen IM
 * Thema verschiebt alles dahinter.
 */
function fb_mqtt_thema($thema)
{
    $t = preg_replace('#[^A-Za-z0-9_/\-]#', '_', (string) $thema);
    return trim(preg_replace('#/+#', '/', $t), '/');
}

/**
 * Eine Nutzlast fuer das Gateway. Zeilenumbrueche muessen weg: das Gateway
 * liest zeilenweise, und ein Umbruch macht aus einer Nachricht zwei - die
 * zweite beginnt nicht mit 'publish' und wird verworfen. Das ist hier keine
 * Theorie: die Begruendung je Fenster ist ein zusammengesetzter Satz.
 */
function fb_mqtt_wert_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $wert));
}

/**
 * Die Themen, die das Plugin veroeffentlicht - EINE Quelle fuer die
 * Tabelle im Reiter MQTT und fuer das Senden. Zwei getrennt gepflegte
 * Listen sind zwei Wahrheiten; genau daran ist das Ferien-Plugin einmal
 * vorbeigelaufen, weil beide Listen zufaellig gleich lang waren.
 */
/**
 * Geht dieses Thema ZURUECKBEHALTEN hinaus?
 *
 * Hausstandard seit 03.09.2026 (Regeln/07): Zustaende retained, Messwerte
 * mit Zeitbezug nicht, das Lebenszeichen nie. Am 06.09.2026 am laufenden
 * Gateway gemessen, dass "retain <thema> <wert>" denselben UDP-Weg nimmt wie
 * "publish" (mqttgateway.pl, sub udpin, Zeilen 224-228 und 353-357).
 *
 * BIS 0.12.8 GING ALLES FLUECHTIG HINAUS. Am 16.09.2026 am Geraet gemessen:
 * `mosquitto_sub -t 'fenster/#' --retained-only` lieferte 0 Themen, waehrend
 * derselbe Broker 2456 zurueckbehaltene Themen anderer Linien fuehrte. Nach
 * einem Neustart des Miniservers oder des Gateways stand damit bis zum
 * naechsten Cron-Lauf - bis zu fuenf Minuten - kein einziger Wert da.
 *
 * DIE ENTSCHEIDUNG FAELLT JE THEMENSTAMM, nicht je Aufruf. Wer sie am
 * Aufruf trifft, macht entweder das Lebenszeichen retained (falsch) oder die
 * Zustaende fluechtig (auch falsch) - so geschehen bei ACTiKamera vor 1.9.19.
 *
 * Die Einordnung im Einzelnen, weil sie sich nicht von selbst versteht:
 *
 * RETAINED BLEIBT SEIT 0.12.11 NUR EINES:
 *   fenster_anzahl
 *       Die Zahl der eingerichteten Fenster - eine Einstellung. Sie aendert
 *       sich nur, wenn jemand die Konfiguration aendert.
 *   bericht
 *       FLUECHTIG seit 0.12.11 (M7, Entscheidung Nr. 3 und Frage 14 vom
 *       29./30.09.2026): der Tagesbericht ist ein Tageswert, und Tages- und
 *       Monatswerte gehen nie zurueckbehalten hinaus. 0.12.9 bis 0.12.10
 *       sendeten ihn retained; der Altwert wird ueber 'altlast' abgeraeumt.
 *       Ohne Bericht geht '-' hinaus, nie eine leere Nutzlast (Nr. 5).
 *
 *   <kuerzel>/urteil, /beschatten, /grund, /begruendung, /urteil30,
 *   /beschatten30, /blendung, /daemmen, /gefahren, dazu beschatten_anzahl,
 *   beschatten30_anzahl, blendung_anzahl, daemmen_anzahl, nicht_gefahren
 *       FLUECHTIG seit 0.12.10, bis 0.12.9 retained. Das Urteil folgt aus
 *       Sonnenstand und Einstrahlung und wird allein durch die Uhr falsch -
 *       nach Sonnenuntergang stuende zurueckbehalten "beschatten" im Broker
 *       (Regeln/07, Abschnitt 3, Anwendung vom 24.09.2026; entschieden fuer
 *       diese Linie am 25.09.2026). Die Zaehlungen sind Summen daraus.
 *   pv_abweichung
 *       FLUECHTIG seit 0.12.10: "die letzten fuenf Tage gegen die Wochen
 *       davor" - der Bezug wandert mit der Uhr.
 *
 *   strahlung, sonne_hoehe, sonne_azimut, <kuerzel>/watt, <kuerzel>/glas
 *       Messwerte mit Zeitbezug. Zurueckbehalten saehe eine Stunde alte
 *       Einstrahlung aus wie die von jetzt.
 *   herz, ts
 *       Das Lebenszeichen, und zwar beide Haelften. "herz" ist eine Dauer,
 *       "ts" sagt nur "ich lief gerade" - ein Lebenszeichen-Zeitstempel
 *       geht nie retained hinaus, sonst stuende im Broker eine Zeit ohne
 *       den Zaehler, der sie widerlegen koennte. (Ein INHALTLICHER
 *       Zeitstempel duerfte es; dieser ist keiner.)
 *   ok, saison, wh_tag, <kuerzel>/wh
 *       FLUECHTIG seit 0.12.10, bis 0.12.9 retained (Regeln/07, Abschnitt 3,
 *       Entscheidungen vom 18., 19. und 24.09.2026). ok sagt, was der Lauf
 *       ueber seine EIGENEN Eingaenge feststellt (alle Messwerte lesbar,
 *       mindestens ein Fenster) - eine Aussage des Dienstes ueber sich
 *       selbst; stirbt der Lauf, stuende zurueckbehalten fuer immer "in
 *       Ordnung" im Broker. saison (Waermebedarf des Tages aus der
 *       Tagesprognose), wh_tag und <kuerzel>/wh (Wattstunden des Tages)
 *       werden allein durch die Uhr falsch: nach Mitternacht zeigte ein
 *       zurueckbehaltener Wert den Vortag als heute. Die Altwerte raeumt
 *       fb_mqtt_senden() ab (fb_mqtt_altlast()), die Deinstallation leert
 *       sie mit (fb_mqtt_leeren()).
 *
 * Ein Thema ohne Eintrag geht fluechtig hinaus - was hier niemand
 * eingeordnet hat, soll nicht auf Dauer im Broker stehenbleiben.
 *
 * Die Tabelle steht in fb_mqtt_tabelle(): die Deinstallation braucht
 * dieselben Namen, und zwei Listen waeren zwei Wahrheiten.
 */
function fb_mqtt_retained($schluessel)
{
    static $t = null;
    if ($t === null) {
        $t = array();
        foreach (fb_mqtt_tabelle() as $name => $liste) { $t[$name] = array_flip($liste); }
    }
    $s = (string) $schluessel;
    /* Ein Fensterthema heisst <kuerzel>/<feld>. Entschieden wird ueber das
     * FELD, nicht ueber das Kuerzel - sonst brauchte die Tabelle je Anlage
     * einen eigenen Eintrag. */
    $strich = strrpos($s, '/');
    if ($strich !== false) {
        return isset($t['retained_je_fenster'][substr($s, $strich + 1)]);
    }
    return isset($t['retained'][$s]);
}

/**
 * Die Einordnung aller Themen, an EINER Stelle (siehe fb_mqtt_retained()).
 *
 * 'altlast' und 'altlast_je_fenster' sind die Themen, die 0.12.9 - die erste
 * Fassung mit Retain; bis 0.12.8 ging alles fluechtig hinaus - zurueckbehalten
 * gesendet hat und die seit 0.12.10 fluechtig gehen. Ihr Altwert bleibt im
 * Broker stehen, bis ihn jemand mit leerer retain-Nutzlast loescht.
 */
function fb_mqtt_tabelle()
{
    return array(
        'fluechtig'           => array('herz', 'ts', 'strahlung', 'sonne_hoehe', 'sonne_azimut',
                                       'ok', 'saison', 'wh_tag',
                                       'beschatten_anzahl', 'beschatten30_anzahl', 'blendung_anzahl',
                                       'daemmen_anzahl', 'nicht_gefahren', 'pv_abweichung', 'bericht',
                                       /* Gruppe 3 / MQTT (0.12.19): das Lebenszeichen, nie retained. */
                                       'status/ok', 'status/ts', 'status/zaehler'),
        'fluechtig_je_fenster' => array('watt', 'glas', 'wh',
                                       'urteil', 'beschatten', 'grund', 'begruendung', 'urteil30',
                                       'beschatten30', 'blendung', 'daemmen', 'gefahren'),
        'retained'            => array('fenster_anzahl'),
        'retained_je_fenster' => array(),
        'altlast'             => array('ok', 'wh_tag', 'saison',
                                       'beschatten_anzahl', 'beschatten30_anzahl', 'blendung_anzahl',
                                       'daemmen_anzahl', 'nicht_gefahren', 'pv_abweichung', 'bericht'),
        'altlast_je_fenster'  => array('wh', 'urteil', 'beschatten', 'grund', 'begruendung', 'urteil30',
                                       'beschatten30', 'blendung', 'daemmen', 'gefahren'),
    );
}

/**
 * Die Altthemen dieser Anlage (ohne Praefix): die festen und je Fenster mit
 * Kuerzel dessen 'wh' - genau die Namen, unter denen fb_mqtt_nachrichten()
 * in DIESEM Lauf einen gueltigen Wert schickt. Ein Fenster, das es nicht mehr
 * gibt, steht hier nicht: eine leere Nachricht ohne Wert dahinter kaeme am
 * Miniserver als leerer Wert an (Regeln/07); solche Reste leert die
 * Deinstallation (fb_mqtt_leeren()).
 */
function fb_mqtt_altlast_liste($cfg)
{
    $tab = fb_mqtt_tabelle();
    $l = $tab['altlast'];
    $fenster = (isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array();
    foreach ($fenster as $f) {
        $k = (is_array($f) && isset($f['kuerzel'])) ? (string) $f['kuerzel'] : '';
        if ($k === '') { continue; }
        foreach ($tab['altlast_je_fenster'] as $feld) { $l[] = $k . '/' . $feld; }
    }
    return array_values(array_unique($l));
}

/**
 * M6 (Durchgang 30.09.2026): die Filter '+/<feld>' (ohne Praefix) fuer die
 * Felder, die eine fruehere Fassung je Fenster zurueckbehalten gesendet hat -
 * dieselben wie in fb_mqtt_leer_themen(). Damit findet auch das Abraeumen im
 * Betrieb die Reste eines Fensters, das es nicht mehr gibt.
 */
function fb_mqtt_altlast_muster()
{
    $m = array();
    foreach (fb_mqtt_tabelle()['altlast_je_fenster'] as $feld) { $m[] = '+/' . $feld; }
    return $m;
}

/** Passt ein Thema auf einen Abonnementfilter? Genau oder mit '+' fuer eine Ebene. */
function fb_mqtt_filter_passt($filter, $thema)
{
    if ($filter === $thema) { return true; }
    if (strpos($filter, '+') === false) { return false; }
    $f = explode('/', $filter);
    $t = explode('/', $thema);
    if (count($f) !== count($t)) { return false; }
    foreach ($f as $i => $teil) {
        if ($teil !== '+' && $teil !== $t[$i]) { return false; }
    }
    return true;
}

/**
 * Den Broker fragen, welche Themen er zurueckbehaelt - in EINER Verbindung,
 * ein SUBSCRIBE mit allen Filtern ($filter: volle Themen, auch mit '+').
 *
 * Rueckgabe array('lage' => 'ok'|'unbekannt', 'belegt' => array(thema => true)).
 * 'ok' heisst: der Broker hat die Anmeldung (CONNACK 0) und JEDEN Filter
 * (SUBACK-Rueckgabe unter 0x80) bestaetigt; was dann nicht unter 'belegt'
 * steht, ist leer. 'unbekannt': er war nicht zu fragen (keine Wurzel, keine
 * general.json, keine Verbindung, Anmeldung abgewiesen, Filter abgelehnt,
 * keine Antwort) - das heisst nie "nichts belegt" und traegt nie einen Merker
 * (Muster 11 der Nachlese; Faelle R14, R16).
 *
 * Warum ueberhaupt fragen: gesendet wird ueber den UDP-Eingang des Gateways,
 * und dort meldet sendto() auch fuer ein verworfenes Datagramm Erfolg
 * (Regeln/07, "Ein Absender merkt nichts davon", Nachtrag vom 19.09.2026).
 * Belegt ist ein Abraeumen erst, wenn der Broker selbst sagt, dass nichts mehr
 * dasteht - am EMPFANGENEN Paket mit Retain-Merkmal und nicht leerer Nutzlast.
 *
 * MQTT 3.1.1 von Hand, nur CONNECT, SUBSCRIBE (QoS 0) und DISCONNECT, ohne
 * fremde Bibliothek; Bauart bw_mqtt_behalten_liste() aus Beschattungswaechter
 * 0.9.21. Die Anmeldung nimmt Brokeruser/Brokerpass aus der general.json
 * (Regeln/07, Abschnitt 2); das Kennwort steht nur im CONNECT-Paket, nie in
 * einem Protokoll und nie auf einer Kommandozeile.
 */
function fb_mqtt_behalten_liste(array $filter)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array());
    $soll = array();
    foreach ($filter as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) {
        $aus['lage'] = 'ok';
        return $aus;
    }
    $nur_genau = true;
    foreach (array_keys($soll) as $f) {
        if (strpos($f, '+') !== false) { $nur_genau = false; }
    }
    $p = fb_paths();
    if ($p['home'] === '') { return $aus; }
    $gen = fb_json_lesen($p['home'] . '/config/system/general.json');
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $aus; }
    $hol = function ($k) use ($m) {
        return (isset($m[$k]) && is_scalar($m[$k])) ? (string) $m[$k] : '';
    };
    $host = trim($hol('Brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser');
    $kennwort = $hol('Brokerpass');

    $errno = 0;
    $errstr = '';
    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    /* Genau $n Bytes lesen oder null - bei Zeitablauf und Verbindungsende. */
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 0.12.21 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    /* Ein Paket: array(kopfbyte, rumpf) oder null. */
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0;
        $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };

    $flags = 0x02;                                  // saubere Sitzung
    $nutz = $zk('fbrueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        // Ein Kennwort ohne Benutzer laesst MQTT 3.1.1 nicht zu.
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) !== false) {
        $ack = $paket();
        /* CONNACK: Art 2, zweites Byte ist der Rueckgabecode; nur 0 ist eine
         * Anmeldung. 5 (nicht berechtigt) heisst "nicht zu fragen". */
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach (array_keys($soll) as $t) { $sub .= $zk($t) . chr(0); }
            @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $abgelehnt = false;
            $ende = microtime(true) + 3.0;
            while (microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }           // Zeitablauf: nichts mehr gekommen
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    /* Je Filter ein Rueckgabebyte hinter der Paketkennung;
                       0x80 heisst abgelehnt. */
                    $rc = (string) substr($pk[1], 2);
                    if (strlen($rc) !== count($soll)) { $abgelehnt = true; }
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt = true;
                    // Zurueckbehaltenes kommt unmittelbar nach dem SUBACK.
                    $ende = min($ende, microtime(true) + 1.0);
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    // Am empfangenen Paket: nur mit gesetztem Retain-Merkmal.
                    if (($pk[0] & 1) && $wert !== '') {
                        foreach (array_keys($soll) as $f) {
                            if (fb_mqtt_filter_passt($f, $t)) { $aus['belegt'][$t] = true; break; }
                        }
                        if ($nur_genau && count($aus['belegt']) === count($soll)) { break; }
                    }
                }
            }
            if ($bestaetigt && !$abgelehnt) {
                $aus['lage'] = 'ok';
            } else {
                $aus['belegt'] = array();
            }
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/**
 * Welche Altwerte muessen in diesem Lauf noch abgeraeumt werden?
 *
 * Rueckgabe array('lage' => 'erledigt'|'belegt'|'unbekannt',
 *                 'themen' => array(<thema ohne praefix>, ...)).
 *
 * Je Lauf, bis der Merker liegt: den Broker nach allen Altthemen fragen;
 * keines belegt -> Merker schreiben, nichts abraeumen ('erledigt'); einige
 * belegt -> genau diese ('belegt'), kein Merker, der naechste Lauf fragt
 * wieder; nicht zu fragen -> alle ('unbekannt'), KEIN Merker - dann raeumt
 * jeder Lauf ab, unmittelbar vor dem gueltigen Wert. Der Merker entsteht NUR
 * aus der Antwort des Brokers, nie aus dem Senden (Regeln/07 Nachtrag
 * 19.09.2026; Faelle R10, R13).
 *
 * Der Merker traegt "leer-bestaetigt <praefix>: <Themenliste>": ein anderes
 * Praefix oder eine andere Fensterliste gilt nicht (Fall R18). Er liegt im
 * Datenordner; purge_installation raeumt ihn bei jedem Update mit ab, dann
 * wird einmal nachgefragt. Bauart bw_mqtt_altlast() aus Beschattungswaechter
 * 0.9.21.
 */
function fb_mqtt_altlast($praefix, array $liste, array $muster = array())
{
    /* Rueckgabe seit 0.12.11 zusaetzlich 'extra': volle Themen, die ueber
     * die Filter $muster ('+/<feld>', M6) gefunden wurden und zu keinem Thema
     * dieses Laufs gehoeren - Reste entfernter oder umbenannter Fenster und
     * abgeschalteter Zweige. Sie bekommen eine leere retain-Nutzlast ohne
     * Wert dahinter; bis 0.12.10 blieben sie stehen, und der Merker entstand
     * trotzdem (gemessen, MQTT-Pruefer B6: GONE/beschatten 1 nach zehn
     * Laeufen). Der Merker entsteht weiter NUR, wenn der Broker fuer die
     * Liste UND die Filter nichts mehr meldet. */
    $praefix = (string) $praefix;
    $p = fb_paths();
    $merker = $p['datadir'] . '/retain_altlast_bestaetigt';
    $kennung = 'leer-bestaetigt ' . $praefix . ': ' . implode(' ', $liste);
    if (is_file($merker) && trim((string) @file_get_contents($merker)) === $kennung) {
        return array('lage' => 'erledigt', 'themen' => array(), 'extra' => array());
    }
    /* M5 (Durchgang 30.09.2026): war der Broker nicht zu fragen, gehen die
     * Altthemen hoechstens EINMAL JE STUNDE leer hinaus. Bis 0.12.10 in jedem
     * Lauf - 26 leere Datagramme vor 39 Werten, bei 25 Fenstern 180 von 417,
     * ohne Ende (gemessen, MQTT-Pruefer B5); der UDP-Eingang verwirft unter
     * Last, und das trifft alle Linien. Der Vermerk sagt nur "zuletzt
     * versucht um"; der Merker "erledigt" haengt weiter allein an der
     * Antwort des Brokers. */
    $versuch = $p['datadir'] . '/retain_altlast_versuch';
    $vz = is_file($versuch) ? trim((string) @file_get_contents($versuch)) : '';
    if (preg_match('/^([0-9]{1,12}) (.*)\z/s', $vz, $vm) && $vm[2] === $kennung) {
        $seit = time() - (int) $vm[1];
        if ($seit >= -300 && $seit < 3600) {
            return array('lage' => 'pause', 'themen' => array(), 'extra' => array());
        }
    }
    $voll = array();
    $zurueck = array();
    foreach ($liste as $t) {
        $v = fb_mqtt_thema($praefix . '/' . $t);
        $voll[] = $v;
        $zurueck[$v] = $t;
    }
    $filter_m = array();
    foreach ($muster as $m) { $filter_m[] = fb_mqtt_thema($praefix) . '/' . $m; }   // '+' nicht saeubern
    $f = fb_mqtt_behalten_liste(array_merge($voll, $filter_m));
    if ($f['lage'] === 'ok') { @unlink($versuch); }
    if ($f['lage'] === 'ok' && !$f['belegt']) {
        if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
        if (@file_put_contents($merker, $kennung . "\n") !== false) {
            fb_log('MQTT: unter ' . $praefix . '/ steht keiner der frueher zurueckbehaltenen Werte '
                 . 'mehr im Broker (' . implode(', ', $liste) . '; vom Broker bestaetigt).');
        }
        return array('lage' => 'erledigt', 'themen' => array(), 'extra' => array());
    }
    if ($f['lage'] === 'ok') {
        $t = array();
        $extra = array();
        foreach (array_keys($f['belegt']) as $v) {
            if (isset($zurueck[$v])) { $t[] = $zurueck[$v]; } else { $extra[] = $v; }
        }
        fb_log_wenn_neu('altlast', 'MQTT: im Broker stehen noch zurueckbehaltene Altwerte unter '
            . $praefix . '/ (' . implode(', ', array_merge($t, $extra)) . ') - sie gehen mit leerer '
            . 'Nutzlast hinaus, die Themen dieses Laufs unmittelbar vor dem gueltigen Wert; der '
            . 'naechste Lauf fragt wieder nach.');
        return array('lage' => 'belegt', 'themen' => $t, 'extra' => $extra);
    }
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    @file_put_contents($versuch, time() . ' ' . $kennung . "\n");
    fb_log_wenn_neu('altlast', 'MQTT: der Broker liess sich nicht befragen (Brokerhost, '
        . 'Brokerport und Zugangsdaten in general.json) - die frueher zurueckbehaltenen Werte unter '
        . $praefix . '/ gehen deshalb hoechstens einmal je Stunde mit leerer Nutzlast unmittelbar '
        . 'vor dem gueltigen Wert hinaus; ob sie danach fort sind, ist nicht nachgeprueft. Siehe README.');
    return array('lage' => 'unbekannt', 'themen' => $liste, 'extra' => array());
}

/**
 * Die Themen, die die Deinstallation leert: jedes, das eine veroeffentlichte
 * Fassung je retained gesendet hat (0.12.9 und spaeter) - die festen und je
 * Fenster der Konfiguration, dazu als Filter '+/<feld>' die Fenster, die es
 * nicht mehr gibt (umbenannt oder geloescht). Was nie retained ging (herz,
 * ts, strahlung ...), bleibt unberuehrt.
 *
 * Rueckgabe array(genau, muster), beide ohne Praefix.
 */
function fb_mqtt_leer_themen($cfg)
{
    $tab = fb_mqtt_tabelle();
    $genau = array_merge($tab['retained'], $tab['altlast']);
    $je = array_values(array_unique(array_merge($tab['retained_je_fenster'], $tab['altlast_je_fenster'])));
    $fenster = (isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array();
    foreach ($fenster as $f) {
        $k = (is_array($f) && isset($f['kuerzel'])) ? (string) $f['kuerzel'] : '';
        if ($k === '') { continue; }
        foreach ($je as $feld) { $genau[] = $k . '/' . $feld; }
    }
    $muster = array();
    foreach ($je as $feld) { $muster[] = '+/' . $feld; }
    return array(array_values(array_unique($genau)), $muster);
}

/**
 * Die zurueckbehaltenen Themen leeren - fuer uninstall/uninstall
 * (fb_lauf.php --mqtt-leeren). Schreibt kein Protokoll und legt nichts an.
 *
 * Geloescht wird ueber den UDP-Eingang des Gateways, "retain <thema> " mit
 * leerer Nutzlast. VOR der ersten Runde und nach jeder wird der Broker
 * gefragt (fb_mqtt_behalten_liste()); hinaus geht nur, was dort noch steht,
 * hoechstens $runden Runden. Ist der Broker nicht zu fragen, gehen die Themen
 * der eingerichteten Fenster in jeder Runde hinaus, und die Ausgabe sagt, dass
 * nicht nachgelesen wurde - der Eingang verwirft unter Last Datagramme
 * (Regeln/07), ein blosses Senden ist kein Beleg. Bis 0.12.9 raeumte die
 * Deinstallation den Broker gar nicht ab (Fall U1). Bauart bw_mqtt_leeren()
 * aus Beschattungswaechter 0.9.21.
 *
 * Rueckgabe 0 geleert oder nicht nachpruefbar, 1 es steht noch etwas bzw.
 * der Eingang war nicht erreichbar, 2 nicht moeglich.
 */
function fb_mqtt_leeren($runden = 3, $pause_us = 1000000, $praefix = null, $cfg = null)
{
    $e = fb_mqtt_leeren_unter($runden, $pause_us, $praefix, $cfg);
    foreach ($e['zeilen'] as $z) { echo $z . "\n"; }
    return $e['rc'];
}

/**
 * M4 (Durchgang 30.09.2026): das Leeren fuer ein BELIEBIGES Praefix und eine
 * mitgegebene Konfiguration - fuer den Praefixwechsel und das Abschalten im
 * Reiter MQTT und fuer das zuletzt verlassene Praefix bei der
 * Deinstallation. Ablauf, Meldungen und Rueckgabe wie fb_mqtt_leeren(); die
 * Zeilen kommen als Liste zurueck, dazu 'art' fuer die Oberflaeche:
 * 'leer' (nichts stand da), 'geleert' (nachgelesen, fort), 'rest' (steht
 * noch), 'ungeprueft' (gesendet, nicht nachgelesen), 'kein_port',
 * 'udp_weg', 'ungueltig' (Praefix unbrauchbar).
 */
function fb_mqtt_leeren_unter($runden = 3, $pause_us = 1000000, $praefix = null, $cfg = null)
{
    $aus = array('rc' => 2, 'art' => 'ungueltig', 'zeilen' => array(), 'offen' => array());
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    $w = ($praefix === null) ? (string) $cfg['mqtt_topic'] : (string) $praefix;
    if (!fb_thema_gueltig($w)) {
        $aus['zeilen'][] = '<WARNING> MQTT: das Praefix "' . $w . '" ist kein gueltiges Thema - nichts geleert.';
        return $aus;
    }
    $z = fb_mqtt_zustand();
    if ($z['udpport'] < 1 || $z['udpport'] > 65535) {
        $aus['art'] = 'kein_port';
        $aus['zeilen'][] = '<INFO> MQTT: in der general.json steht kein UDP-Eingangsport des Gateways - '
           . 'zurueckbehaltene Themen unter ' . $w . '/ wurden nicht geleert.';
        return $aus;
    }
    list($genau, $muster) = fb_mqtt_leer_themen($cfg);
    $g = array();
    foreach ($genau as $t) { $g[] = fb_mqtt_thema($w . '/' . $t); }
    $m = array();
    foreach ($muster as $t) { $m[] = $w . '/' . $t; }     // '+' nicht durch fb_mqtt_thema()
    $f = fb_mqtt_behalten_liste(array_merge($g, $m));
    $nachgelesen = ($f['lage'] === 'ok');
    $offen = $nachgelesen ? array_keys($f['belegt']) : $g;
    if ($nachgelesen && !$offen) {
        $aus['rc'] = 0;
        $aus['art'] = 'leer';
        $aus['zeilen'][] = '<OK> MQTT: der Broker bestaetigt: unter ' . $w . '/ steht keines der Themen dieses '
           . 'Plugins zurueckbehalten - nichts zu leeren.';
        return $aus;
    }
    $eno = 0;
    $etxt = '';
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) $z['udpport'], $eno, $etxt, 2);
    if (!$fp) {
        $aus['rc'] = 1;
        $aus['art'] = 'udp_weg';
        $aus['zeilen'][] = '<WARNING> MQTT: der UDP-Eingang des Gateways ist nicht erreichbar (Port '
           . (int) $z['udpport'] . ') - zurueckbehaltene Themen unter ' . $w
           . '/ wurden nicht geleert.';
        return $aus;
    }
    $zu_leeren = count($offen);
    $datagramme = 0;
    $gelaufen = 0;
    for ($r = 1; $r <= max(1, (int) $runden) && $offen; $r++) {
        if ($r > 1) { usleep((int) $pause_us); }
        $gelaufen = $r;
        $erste = true;
        foreach ($offen as $t) {
            if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
            // Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: die
            // Form, die das Gateway als Loeschung liest (Regeln/07,
            // Nachtrag 19.09.2026).
            if (@fwrite($fp, 'retain ' . $t . ' ') !== false) { $datagramme++; }
        }
        usleep(300000);     // dem Gateway Zeit bis zum Broker lassen
        $f = fb_mqtt_behalten_liste($offen);
        if ($f['lage'] === 'ok') {
            $nachgelesen = true;
            $offen = array_keys($f['belegt']);
        } else {
            $nachgelesen = false;
        }
    }
    fclose($fp);
    $aus['zeilen'][] = '<INFO> MQTT: ' . $zu_leeren . ' Themen unter ' . $w . '/ mit leerer Nutzlast an den '
       . 'UDP-Eingang ' . (int) $z['udpport'] . ' des Gateways gesendet (' . $gelaufen
       . ' Runde(n), ' . $datagramme . ' Datagramme).';
    $aus['offen'] = $offen;
    if ($nachgelesen && !$offen) {
        $aus['rc'] = 0;
        $aus['art'] = 'geleert';
        $aus['zeilen'][] = '<OK> MQTT: der Broker bestaetigt: keines davon steht mehr zurueckbehalten.';
        return $aus;
    }
    if ($nachgelesen) {
        $aus['rc'] = 1;
        $aus['art'] = 'rest';
        $aus['zeilen'][] = '<WARNING> MQTT: ' . count($offen) . ' Themen stehen noch zurueckbehalten im Broker ('
           . implode(', ', array_slice($offen, 0, 5)) . (count($offen) > 5 ? ', ...' : '')
           . '). Von Hand: mosquitto_pub -r -n -t <thema> (mit den Broker-Zugangsdaten).';
        return $aus;
    }
    $aus['rc'] = 0;
    $aus['art'] = 'ungeprueft';
    $aus['zeilen'][] = '<INFO> MQTT: der Broker liess sich nicht befragen - nicht nachgelesen. Der UDP-Eingang '
       . 'verwirft unter Last Datagramme, und Fenster, die es nicht mehr gibt, sind ohne '
       . 'Rueckfrage nicht zu finden; was stehen bleibt, laesst sich mit '
       . 'mosquitto_pub -r -n -t <thema> von Hand loeschen.';
    return $aus;
}

/**
 * M4: aus dem Reiter MQTT abraeumen (Praefixwechsel, Abschalten). Die
 * Zeilen gehen ins Protokoll, die Seite bekommt einen Satz nach 'art'.
 * Rueckgabe: der Satz fuer die Seite.
 */
function fb_mqtt_abraeumen($praefix, $cfg, $anlass)
{
    $e = fb_mqtt_leeren_unter(2, 300000, $praefix, $cfg);
    $zeilen = array();
    foreach ($e['zeilen'] as $z) { $zeilen[] = trim(preg_replace('/^<[A-Z]+>\s*/', '', $z)); }
    fb_log('MQTT abraeumen (' . $anlass . ', ' . $praefix . '/): ' . implode(' / ', $zeilen));
    $schluessel = array('leer' => 'MQTT.RAEUMEN_LEER', 'geleert' => 'MQTT.RAEUMEN_GELEERT',
                        'rest' => 'MQTT.RAEUMEN_REST', 'ungeprueft' => 'MQTT.RAEUMEN_UNGEPRUEFT',
                        'kein_port' => 'MQTT.RAEUMEN_NICHT', 'udp_weg' => 'MQTT.RAEUMEN_NICHT',
                        'ungueltig' => 'MQTT.RAEUMEN_NICHT');
    return sprintf(fb_t($schluessel[$e['art']]), $praefix, count($e['offen']));
}

/**
 * M8 (Durchgang 30.09.2026): die Abodatei des MQTT-Gateways,
 * config/plugins/<ordner>/mqtt_subscriptions.cfg, mit einer Zeile
 * "<praefix>/#".
 *
 * Das Gateway V1 liest diese Datei jedes installierten Plugins und abonniert
 * daraus (Regeln/07, am Geraet belegt 13.09.2026, Midea2Lox). Bis 0.12.10
 * lieferte die Linie keine; unter V1 kam ohne Handeintrag nichts an, nach
 * einem Praefixwechsel auch mit dem alten nicht (MQTT-Pruefer B8). Das Archiv
 * bringt "fenster/#" mit; beim Speichern des Praefixes und im Lauf
 * (angemeldet bzw. Cron, nie aus dem Endpunkt) wird sie nachgefuehrt, NUR
 * wenn sie abweicht (Bauart Einspeisebremse 0.9.20, BatterieBMS 0.9.30). Ob
 * Gateway V2 sie liest, ist NICHT gemessen.
 *
 * Rueckgabe array(pfad, steht das Praefix darin?).
 */
function fb_abo_datei($praefix, $schreiben = false)
{
    $p = fb_paths();
    $pfad = $p['configdir'] . '/mqtt_subscriptions.cfg';
    $pr = fb_thema_gueltig($praefix) ? $praefix : 'fenster';
    $soll = $pr . '/#';
    $roh = is_readable($pfad) ? (string) @file_get_contents($pfad) : '';
    $da = in_array($soll, array_map('trim', preg_split('/\r?\n/', $roh)), true);
    if ($schreiben && $p['home'] !== '' && $roh !== $soll . "\n" && is_dir($p['configdir'])) {
        $tmp = $pfad . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
        $inhalt = $soll . "\n";
        $ok = (@file_put_contents($tmp, $inhalt) === strlen($inhalt));
        if ($ok) { @chmod($tmp, 0644); $ok = @rename($tmp, $pfad); }
        if (!$ok) { @unlink($tmp); }
        if ($ok) {
            fb_log('MQTT: Abodatei des Gateways gesetzt: ' . $soll . ' (' . $pfad . ').');
            $da = true;
        } else {
            fb_log_wenn_neu('abo_datei', 'MQTT: die Abodatei ' . $pfad . ' liess sich nicht '
                . 'schreiben - unter Gateway V1 muss das Abo ' . $soll . ' von Hand eingetragen werden.');
        }
    }
    return array($pfad, $da);
}

function fb_mqtt_themen($cfg = null)
{
    $t = array(
        'ok'                 => 'FB_MQTT.OK',
        'herz'               => 'FB_MQTT.HERZ',
        'ts'                 => 'FB_MQTT.TS',
        'fenster_anzahl'     => 'FB_MQTT.FENSTER',
        'beschatten_anzahl'  => 'FB_MQTT.BESCHATTEN_ANZAHL',
        'sonne_hoehe'        => 'FB_MQTT.SONNE_HOEHE',
        'sonne_azimut'       => 'FB_MQTT.SONNE_AZIMUT',
        'saison'             => 'FB_MQTT.SAISON',
        'strahlung'          => 'FB_MQTT.STRAHLUNG',
        'wh_tag'             => 'FB_MQTT.WH_TAG',
        '<kuerzel>/urteil'      => 'FB_MQTT.F_URTEIL',
        '<kuerzel>/beschatten'  => 'FB_MQTT.F_BESCHATTEN',
        '<kuerzel>/grund'       => 'FB_MQTT.F_GRUND',
        '<kuerzel>/watt'        => 'FB_MQTT.F_WATT',
        '<kuerzel>/glas'        => 'FB_MQTT.F_GLAS',
        '<kuerzel>/wh'          => 'FB_MQTT.F_WH',
        '<kuerzel>/begruendung' => 'FB_MQTT.F_BEGRUENDUNG',
        /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.2 a): das Lebenszeichen nach Regeln/07 - in jedem Lauf,
         * nie retained (fb_mqtt_tabelle()). ok, herz und ts oben bleiben fuer bestehende Anlagen (E14). */
        'status/ok'             => 'FB_MQTT.STATUS_OK',
        'status/ts'             => 'FB_MQTT.STATUS_TS',
        'status/zaehler'        => 'FB_MQTT.STATUS_ZAEHLER',
    );
    /* Gruppe 36 (0.12.20, Pruefbericht T2-C): die Zweige nach der UEBERGEBENEN Konfiguration; ohne sie die
     * gespeicherte. Bis 0.12.19 las diese Funktion immer fb_config(false), und fb_mqtt_themen_fuer() fuehrte die Zweige
     * ein zweites Mal von Hand. */
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    if ((int) $cfg['vorschau'] > 0) {
        $t['beschatten30_anzahl']  = 'FB_MQTT.BESCHATTEN30';
        $t['<kuerzel>/urteil30']     = 'FB_MQTT.F_URTEIL30';
        $t['<kuerzel>/beschatten30'] = 'FB_MQTT.F_BESCHATTEN30';
    }
    $blendet = false;
    foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $fe) {
        if (is_array($fe) && isset($fe['blend_hoehe']) && (int) $fe['blend_hoehe'] > 0) { $blendet = true; break; }
    }
    if ($blendet) {
        $t['blendung_anzahl'] = 'FB_MQTT.BLENDUNG';
        $t['<kuerzel>/blendung'] = 'FB_MQTT.F_BLENDUNG';
    }
    if (!empty($cfg['daemmen_ein'])) {
        $t['daemmen_anzahl'] = 'FB_MQTT.DAEMMEN';
        $t['<kuerzel>/daemmen'] = 'FB_MQTT.F_DAEMMEN';
    }
    if (!empty($cfg['stellung_ein'])) {
        $t['nicht_gefahren'] = 'FB_MQTT.NICHT_GEFAHREN';
        $t['<kuerzel>/gefahren'] = 'FB_MQTT.F_GEFAHREN';
    }
    if (!empty($cfg['pv_gegenprobe'])) { $t['pv_abweichung'] = 'FB_MQTT.PV_ABW'; }
    if (!empty($cfg['bericht_ein']))   { $t['bericht'] = 'FB_MQTT.BERICHT'; }
    return $t;
}

/**
 * Die Nachrichten dieses Standes.
 *
 * ACHTUNG, hier stand einmal "dieselbe Quelle wie die Themenliste" - und das
 * war schlicht unwahr: fb_mqtt_themen() und diese Funktion sind zwei von
 * Hand gefuehrte Listen. Sie decken sich heute, und genau so faengt jedes
 * Auseinanderlaufen an. Ein Satz, der eine Kopplung behauptet, die es nicht
 * gibt, ist schlimmer als gar keiner - er verhindert, dass jemand nachsieht.
 *
 * Zusammengehalten werden die beiden jetzt von fb_mqtt_kongruent(), und die
 * Zeile steht im Reiter Test.
 */
/** M3: die Zahl der eingerichteten Fenster - aus der Konfiguration, nicht aus der Rechnung. */
function fb_fenster_zahl($cfg)
{
    $n = 0;
    foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
        if (is_array($f) && isset($f['kuerzel']) && (string) $f['kuerzel'] !== '') { $n++; }
    }
    return $n;
}

/**
 * M3: wurde der Tagesteil (saison) in diesem Stand wirklich gerechnet? Ohne
 * Standort oder ohne gueltige Prognose nicht - fb_rechnen() legt dann
 * prognose -99 ab bzw. rechnet gar nicht.
 */
function fb_saison_gerechnet($stand)
{
    return isset($stand['saison'], $stand['prognose']) && (float) $stand['prognose'] > -99.0;
}

/** M3: die Themen, die in diesem Stand nicht gerechnet wurden und deshalb fehlen. */
function fb_mqtt_ungerechnet($stand)
{
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3, ENTSCHEIDUNGEN Gruppe 3): seit 0.12.19 gehen sonne_hoehe und
     * saison ohne Rechnung mit -999, sonne_azimut mit -1 hinaus (fb_mqtt_nachrichten()) - es fehlt kein Thema
     * mehr. Die Funktion bleibt fuer die Kongruenzprobe (fb_mqtt_kongruent()). */
    return array();
}

function fb_mqtt_nachrichten($cfg, $stand, $zaehler = null)
{
    $m = array(
        'ok'                => isset($stand['ok']) ? (int) $stand['ok'] : 0,
        /* herz wird HIER gerechnet und nirgends sonst. Bis zum ersten
         * Durchlauf stand hier eine 0, die der Sender hinterher ersetzte -
         * wer die Liste einzeln aufrief (etwa fuer eine Probe), bekam
         * damit eine Zahl, die nie stimmte. Eine Groesse, zwei Stellen. */
        'herz'              => (isset($stand['ts']) && (int) $stand['ts'] > 0)
                               ? (int) floor((time() - (int) $stand['ts']) / 60) : -1,
        'ts'                => isset($stand['ts']) ? (int) $stand['ts'] : 0,
        /* M3 (Durchgang 30.09.2026): aus der KONFIGURATION gezaehlt. Bis
         * 0.12.10 kam die Zahl aus der Rechnung und stand ohne Standort
         * retained auf 0, obwohl drei Fenster eingerichtet waren (gemessen,
         * MQTT-Pruefer B3, L6). */
        'fenster_anzahl'    => fb_fenster_zahl($cfg),
        'beschatten_anzahl' => isset($stand['beschatten_anzahl']) ? (int) $stand['beschatten_anzahl'] : 0,
    );
    /* M3: was nicht gerechnet wurde, ist keine erfundene 0 - Sonnenhoehe 0 hiesse Horizont, saison 0
     * "neutral" (MQTT-Pruefer B3). Bis 0.12.18 ging es deshalb gar nicht hinaus, und in Loxone blieb der
     * letzte Wert stehen. Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3, E7; ENTSCHEIDUNGEN Gruppe 3 "fehlende Werte
     * mit Vorzeichen senden -999"): sonne_hoehe und saison -999 (-1 Grad ist ein echter Sonnenstand, -1 ein
     * echter Waermebedarf), sonne_azimut -1 (Bereich 0 ... 360) - dieselben Zahlen wie die Statuszeile. */
    if (isset($stand['sonne_hoehe'])) {
        $m['sonne_hoehe']  = $stand['sonne_hoehe'];
        $m['sonne_azimut'] = isset($stand['sonne_azimut']) ? $stand['sonne_azimut'] : -1;
    } else {
        $m['sonne_hoehe']  = -999;
        $m['sonne_azimut'] = -1;
    }
    $m['saison'] = fb_saison_gerechnet($stand) ? (int) $stand['saison'] : -999;
    $m['strahlung'] = isset($stand['strahlung']) ? $stand['strahlung'] : -1;
    $m['wh_tag']    = isset($stand['wh_tag']) ? (int) $stand['wh_tag'] : 0;
    /* Welche Zweige es gibt, entscheidet DIESELBE Funktion, die auch die
     * Tabelle im Reiter MQTT fuellt - sonst laufen Anleitung und Wirklichkeit
     * auseinander. Die Kongruenzprobe im Reiter Test haelt beide gegeneinander. Seit 0.12.20 mit derselben $cfg
     * (Gruppe 36, T2-C). */
    $themen = fb_mqtt_themen($cfg);
    if (isset($themen['beschatten30_anzahl'])) {
        $m['beschatten30_anzahl'] = isset($stand['beschatten30_anzahl'])
            ? (int) $stand['beschatten30_anzahl'] : 0;
    }
    if (isset($themen['blendung_anzahl'])) {
        $m['blendung_anzahl'] = isset($stand['blendung_anzahl'])
            ? (int) $stand['blendung_anzahl'] : 0;
    }
    if (isset($themen['daemmen_anzahl'])) {
        $m['daemmen_anzahl'] = isset($stand['daemmen_anzahl'])
            ? (int) $stand['daemmen_anzahl'] : 0;
    }
    if (isset($themen['nicht_gefahren'])) {
        $m['nicht_gefahren'] = isset($stand['nicht_gefahren'])
            ? (int) $stand['nicht_gefahren'] : 0;
    }
    if (isset($themen['pv_abweichung'])) {
        $pv = fb_pv_pruefen($cfg);
        $m['pv_abweichung'] = (int) $pv['abweichung'];
    }
    if (isset($themen['bericht'])) {
        /* Der Bericht wird von fb_tagesbericht() gesendet, wenn er ENTSTEHT.
         * Hier geht der zuletzt geschriebene mit, damit ein Abonnent, der
         * spaeter dazukommt, ihn ueberhaupt sieht. */
        $b = fb_json_lesen(fb_paths()['bilanz']);
        /* M1 (Entscheidung Nr. 5): ohne Bericht '-', nie eine leere Nutzlast.
         * Bis 0.12.10 ging bis zur Berichtsstunde in jedem Lauf "publish
         * fenster/bericht " leer hinaus (gemessen, MQTT-Pruefer B1). */
        $m['bericht'] = (isset($b['letzter_bericht']) && is_string($b['letzter_bericht'])
                         && trim($b['letzter_bericht']) !== '') ? $b['letzter_bericht'] : '-';
    }
    foreach ((isset($stand['fenster']) ? $stand['fenster'] : array()) as $e) {
        $k = $e['kuerzel'];
        if ($k === '') { continue; }
        $m[$k . '/urteil']      = (int) $e['urteil'];
        $m[$k . '/beschatten']  = (int) $e['beschatten'];
        $m[$k . '/grund']       = (int) $e['grundnr'];
        $m[$k . '/watt']        = (int) $e['watt'];
        $m[$k . '/glas']        = (int) $e['glas'];
        $m[$k . '/wh']          = (int) $e['wh'];
        /* M2 (Nr. 5): ein abgeschaltetes Fenster hat keine Begruendung - es
         * geht '-' hinaus statt einer leeren Nutzlast (MQTT-Pruefer B2). */
        $m[$k . '/begruendung'] = ((string) $e['begruendung'] !== '') ? (string) $e['begruendung'] : '-';
        if (isset($themen['<kuerzel>/urteil30'])) {
            $m[$k . '/urteil30']     = isset($e['urteil30']) ? (int) $e['urteil30'] : 0;
            $m[$k . '/beschatten30'] = isset($e['beschatten30']) ? (int) $e['beschatten30'] : 0;
        }
        if (isset($themen['<kuerzel>/blendung'])) { $m[$k . '/blendung'] = (int) $e['blendung']; }
        if (isset($themen['<kuerzel>/daemmen']))  { $m[$k . '/daemmen']  = (int) $e['daemmen']; }
        if (isset($themen['<kuerzel>/gefahren'])) { $m[$k . '/gefahren'] = (int) $e['gefahren']; }
    }
    /* Gruppe 3 / MQTT (0.12.19): das Lebenszeichen als letztes. $zaehler kommt von fb_mqtt_senden()
     * (fb_lebenszeichen_naechster()); ohne Angabe - Kongruenzprobe, Reiter - steht der gespeicherte. */
    foreach (fb_lebenszeichen_nachrichten($cfg, $stand,
                 $zaehler === null ? fb_lebenszeichen_lesen() : $zaehler) as $lk => $lv) {
        $m[$lk] = $lv;
    }
    return $m;
}

/**
 * Ueber den UDP-Eingang des Gateways senden.
 *
 * function_exists() VOR socket_create(): ein vorangestelltes @ unterdrueckt
 * Meldungen, faengt aber keinen "Call to undefined function" - das ist ein
 * toedlicher Fehler, und der Cron-Lauf waere an dieser Zeile ohne Eintrag
 * im Protokoll gestorben. Ein LoxBerry ohne php-sockets ist kein Sonderfall.
 */
function fb_mqtt_senden($cfg, $stand)
{
    if (empty($cfg['mqtt_ein'])) { return 0; }
    $z = fb_mqtt_zustand();
    if ($z['udpport'] < 1 || $z['udpport'] > 65535) {
        fb_log_wenn_neu('mqtt', 'Kein brauchbarer UDP-Eingangsport in der general.json - '
            . 'ist das MQTT-Gateway eingerichtet?');
        return 0;
    }
    if (!function_exists('socket_create')) {
        fb_log_wenn_neu('mqtt', 'Die PHP-Erweiterung sockets fehlt - ohne sie laesst sich '
            . 'das MQTT-Gateway nicht ueber UDP ansprechen. Der HTTP-Weg ist nicht betroffen.');
        return 0;
    }
    $praefix = (string) $cfg['mqtt_topic'];
    fb_praefix_haus_melden($cfg);   // 0.12.41: Praefix im gemeinsamen Bereich? melden, nicht anhalten
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.2 a): der Zaehler des Lebenszeichens eins weiter. Laesst er sich
     * nicht schreiben, geht kein Lebenszeichen hinaus (kein erfundener Zaehler) - Loxone meldet es dann. */
    $zaehler = fb_lebenszeichen_naechster();
    $nachrichten = fb_mqtt_nachrichten($cfg, $stand, $zaehler === null ? 0 : $zaehler);
    if ($zaehler === null) {
        unset($nachrichten['status/ok'], $nachrichten['status/ts'], $nachrichten['status/zaehler']);
        fb_log_wenn_neu('lebenszeichen', 'Lebenszeichen: der Zaehler liess sich nicht schreiben ('
            . fb_paths()['datadir'] . '/lebenszeichen.json) - es geht keines hinaus.');
    }
    /* DIE ALTWERTE AUS 0.12.9 ABRAEUMEN.
     *
     * Die Themen aus fb_mqtt_tabelle()['altlast*'] gehen seit 0.12.10
     * fluechtig hinaus (fb_mqtt_retained()). Eine Umstellung loescht nichts: der alte
     * Wert stuende im Broker weiter und kaeme nach jedem Neustart von Broker
     * oder Gateway wieder. Was der Broker noch haelt (oder alles, wenn er
     * nicht zu fragen war), bekommt eine leere retain-Nutzlast UNMITTELBAR
     * vor seinem gueltigen Wert - als Nachbardatagramm, damit Loxone keinen
     * leeren Wert stehen sieht (Fall R9). Nur Themen, die in diesem Lauf
     * einen Wert haben - und nur nach ihnen wird der Broker gefragt: ein
     * Altwert eines abgeschalteten Zweigs (etwa blendung) bekaeme hier keinen
     * Wert dahinter, stuende also nach jeder Rueckfrage wieder da, und der
     * Merker entstuende nie. Solche Reste leert die Deinstallation. */
    $weg = array();
    $liste = array();
    foreach (fb_mqtt_altlast_liste($cfg) as $t) {
        if (isset($nachrichten[$t])) { $liste[] = $t; }
    }
    $alt = fb_mqtt_altlast($praefix, $liste, fb_mqtt_altlast_muster());
    foreach ($alt['themen'] as $t) { $weg[$t] = true; }
    $s = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
    if (!$s) {
        fb_log_wenn_neu('mqtt', 'UDP-Socket liess sich nicht anlegen.');
        return 0;
    }
    $gesendet = 0;
    $zurueckbehalten = 0;
    $geraeumt = 0;
    $erste = true;
    foreach ($nachrichten as $k => $v) {
        if (isset($weg[$k])) {
            /* Ein Leerzeichen hinter dem Thema, sonst keine Nutzlast: genau
             * die Form, die das Gateway als Loeschung liest (Regeln/07,
             * Nachtrag 19.09.2026: mqttgateway.pl:281, :311-315, :357). */
            $leer = 'retain ' . fb_mqtt_thema($praefix . '/' . $k) . ' ';
            if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
            if (@socket_sendto($s, $leer, strlen($leer), 0, '127.0.0.1', $z['udpport']) !== false) {
                $geraeumt++;
            }
        }
        $wert = fb_mqtt_wert_saeubern($v);
        /* EIN LEERER WERT GEHT NIE ZURUECKBEHALTEN HINAUS.
         *
         * Eine leere Nutzlast LOESCHT ein zurueckbehaltenes Thema im Broker
         * (mqttgateway.pl, sub udpin: "Delete $udptopic from memory because
         * of empty message"). Der Tagesbericht ist den groessten Teil des
         * Tages leer - ohne diese Zeile loeschte er sich jedes Mal selbst
         * und der Sinn des Retains waere dahin. */
        $retain = fb_mqtt_retained($k) && $wert !== '';
        $msg = ($retain ? 'retain ' : 'publish ')
             . fb_mqtt_thema($praefix . '/' . $k) . ' ' . $wert;
        /* EIN ABSTAND ZWISCHEN DEN DATAGRAMMEN.
         *
         * Der UDP-Eingang des Gateways verliert unter Last, und ein STOSS
         * trifft ihn haerter als ein Strom: am 16.09.2026 an dieser Anlage
         * gemessen kamen von 253 gesendeten Werten 221 an - 32 verloren
         * (12,6 %). Regeln/07 eicht den Abstand mit 90 Datagrammen: ohne
         * Pause kamen 0, 0 und 6 von 90 an, mit 5 ms alle 90.
         *
         * 5000 Mikrosekunden mal 253 Themen sind rund 1,3 Sekunden je Lauf.
         * Das ist bei einem Fuenf-Minuten-Takt nicht der Rede wert, und der
         * Lauf haelt dabei die eigene Sperre - ein zweiter Lauf wartet
         * nicht, er kehrt um.
         *
         * Vor dem ERSTEN Datagramm wird nicht gewartet. */
        if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
        if (@socket_sendto($s, $msg, strlen($msg), 0, '127.0.0.1', $z['udpport']) !== false) {
            $gesendet++;
            if ($retain) { $zurueckbehalten++; }
        }
    }
    /* Sonne-1 (Verbesserungsbau 01.10.2026, D, ab Werk aus): Sonnenstand und
     * "Sonne wirkt je Fassade" unter haus/sonne/, OHNE Praefix, immer
     * FLUECHTIG (publish) - ein Messwert mit Zeitbezug. Ohne Standort ist die
     * Liste leer, und es geht nichts hinaus. Gleicher Abstand wie oben. */
    $sonne_n = 0;
    if (!empty($cfg['sonne_teilen'])) {
        foreach (fb_sonne_nachrichten($cfg, $stand) as $t => $v) {
            $msg = 'publish ' . fb_mqtt_thema($t) . ' ' . fb_mqtt_wert_saeubern($v);
            if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
            if (@socket_sendto($s, $msg, strlen($msg), 0, '127.0.0.1', $z['udpport']) !== false) {
                $sonne_n++;
            }
        }
    }
    /* M6: Reste, die zu keinem Thema dieses Laufs gehoeren (entfernte
     * Fenster, abgeschaltete Zweige) - leere retain-Nutzlast, kein Wert
     * dahinter. Sie stehen unter keinem Eingang, den das Plugin noch
     * bedient. */
    foreach ($alt['extra'] as $t) {
        $leer = 'retain ' . $t . ' ';
        if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
        if (@socket_sendto($s, $leer, strlen($leer), 0, '127.0.0.1', $z['udpport']) !== false) {
            $geraeumt++;
        }
    }
    socket_close($s);
    /* "gesendet", nicht "uebermittelt": sendto() meldet auch fuer ein
     * verworfenes Datagramm Erfolg (Regeln/07, am Geraet gemessen: 400
     * gesendet, 396 verworfen, 0 Fehler). Diese Zahl sagt, was das Plugin
     * versucht hat - nicht, was angekommen ist. */
    fb_log_wenn_neu('mqtt_zahl', $gesendet . ' von ' . count($nachrichten)
        . ' Werten an das Gateway gesendet (Port ' . $z['udpport'] . '), davon '
        . $zurueckbehalten . ' zurueckbehalten'
        . ($geraeumt > 0 ? ', dazu ' . $geraeumt . ' Altwert(e) mit leerer Nutzlast' : '')
        . ($sonne_n > 0 ? ', dazu ' . $sonne_n . ' fluechtig unter haus/sonne/ (Sonne-1)' : '') . '.');
    return $gesendet;
}

/* ==================================================================
 * Sonne-1 (Verbesserungsbau 01.10.2026, D, ab Werk aus)
 *
 * Die Fensterbilanz rechnet den Sonnenstand ohnehin. Andere Plugins - zuerst
 * der Beschattungswaechter - sollen ihn nicht ein zweites Mal rechnen,
 * sondern lesen: Azimut, Elevation und je Fassade, ob die direkte Sonne
 * gerade ein Fenster dieser Fassade erreicht. Kopplung nur ueber MQTT, nie
 * ueber Dateien (vb_RAHMEN.md, D-Punkte).
 * ================================================================== */

/** Der Themenstamm - fest, ohne Praefix der Linie (Haus-Themen, Regeln/07). */
function fb_sonne_stamm() { return 'haus/sonne'; }

/**
 * Die Themen fuer die Tabelle im Reiter MQTT - dieselben Namen, die
 * fb_sonne_nachrichten() sendet (<azimut> steht fuer jede Fassade).
 */
function fb_sonne_themen($mit_raeumen = true)
{
    $s = fb_sonne_stamm();
    $t = array(
        $s . '/azimut'                 => 'MQTT.S1_T_AZIMUT',
        $s . '/elevation'              => 'MQTT.S1_T_ELEVATION',
        $s . '/fassaden'               => 'MQTT.S1_T_FASSADEN',
        $s . '/fassade/<azimut>/wirkt' => 'MQTT.S1_T_WIRKT',
    );
    /* 0.12.37 (E2): die Raumthemen - in der Tabelle immer, in der Probe nur mit sonne_raeume_ein. */
    if ($mit_raeumen) {
        $t[$s . '/raeume']                = 'MQTT.S2_T_RAEUME';
        $t[$s . '/raum/<raum>/watt']      = 'MQTT.S2_T_WATT';
        $t[$s . '/raum/<raum>/watt_rein'] = 'MQTT.S2_T_WATT_REIN';
        $t[$s . '/raum/<raum>/watt30']    = 'MQTT.S2_T_WATT30';
        $t[$s . '/raum/<raum>/wh_heute']  = 'MQTT.S2_T_WH';
    }
    $t[$s . '/ts'] = 'MQTT.S1_T_TS';
    return $t;
}

/**
 * 0.12.37 (E2): ein Raumschluessel als <raum> nach der gemeinsamen Namensregel (Regeln/07 Nr. 15, Entscheidung des Hausherrn 22.11.2026), wie
 * ew_haus_name() (Ecowitt-Weiche), hausName() (Zigbee2MqttNG) und klima_name() (BLE-Scanner NG): klein, ae/oe/ue/ss,
 * jede Folge anderer Zeichen ausser a-z, 0-9, _ und - wird ein _, _ am Rand faellt weg, hoechstens 40 Zeichen
 * (danach rechts kein _);
 * zaehler und anbieter sind reserviert. '' = unbrauchbar. Bis 0.12.38 wurde jedes Zeichen einzeln ersetzt.
 */
function fb_sonne_raumname($raum)
{
    $t = str_replace(array("\u{00E4}", "\u{00F6}", "\u{00FC}", "\u{00DF}", "\u{00C4}", "\u{00D6}", "\u{00DC}"),
                     array('ae', 'oe', 'ue', 'ss', 'ae', 'oe', 'ue'), (string) $raum);
    $t = preg_replace('/[^a-z0-9_-]+/', '_', strtolower($t));
    $t = rtrim(substr(trim((string) $t, '_'), 0, 40), '_');
    return ($t === '' || in_array($t, array('zaehler', 'anbieter'), true)) ? '' : $t;
}

/**
 * 0.12.37 (E2): je Raum die Sonnenlast aus dem Stand - alle AKTIVEN Fenster mit Kuerzel und Raum. watt = Leistung durchs
 * Glas ohne Rollladen (W), watt_rein = davon im Raum nach Rollladen (gemeldete Stellung, sonst Befehl - dieselbe Regel
 * wie die Tagesbilanz, fb_bilanz_wh()), watt30 = Leistung durchs Glas in der Vorausschau (-1 ohne Vorausschau),
 * wh_heute = Waermemenge des Tages in den Raum (Wh). Zwei Raumschluessel mit demselben <raum> gehen nicht hinaus
 * (melden, nicht waehlen). Rueckgabe array(<raum> => Werte, nach Namen sortiert; Liste der nicht gesendeten Schluessel).
 */
function fb_sonne_raeume($cfg, $stand)
{
    if (!is_array($stand) || !isset($stand['fenster']) || !is_array($stand['fenster'])) { return array(array(), array()); }
    $vor = (int) $cfg['vorschau'] > 0;
    $raeume = array();
    $quelle = array();
    $weg = array();
    $nr = 0;
    foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
        $nr++;
        if (!is_array($f) || (string) $f['kuerzel'] === '' || empty($f['aktiv']) || (string) $f['raum'] === '') { continue; }
        if (!isset($stand['fenster'][(string) $nr]) || !is_array($stand['fenster'][(string) $nr])) { continue; }
        $n = fb_sonne_raumname($f['raum']);
        if ($n === '') { $weg[(string) $f['raum']] = true; continue; }
        if (isset($quelle[$n]) && $quelle[$n] !== (string) $f['raum']) { $weg[$n] = true; continue; }
        $quelle[$n] = (string) $f['raum'];
        $e = $stand['fenster'][(string) $nr];
        if (!isset($raeume[$n])) { $raeume[$n] = array('watt' => 0, 'watt_rein' => 0, 'watt30' => $vor ? 0 : -1, 'wh_heute' => 0); }
        $raeume[$n]['watt'] += (int) (isset($e['watt']) ? $e['watt'] : 0);
        $raeume[$n]['watt_rein'] += (int) round(fb_bilanz_wh($cfg, $e + array('watt' => 0), 1.0));
        if ($vor) { $raeume[$n]['watt30'] += (int) (isset($e['watt30']) ? $e['watt30'] : 0); }
        $raeume[$n]['wh_heute'] += (int) (isset($e['wh']) ? $e['wh'] : 0);
    }
    foreach (array_keys($weg) as $d) { unset($raeume[$d]); }
    ksort($raeume);
    return array($raeume, array_keys($weg));
}

/**
 * Je Fassade: wirkt die direkte Sonne gerade? Eine Fassade ist die Menge der
 * AKTIVEN Fenster mit Kuerzel und gleicher Ausrichtung (Azimut in ganzen
 * Grad, 0-359). Sie "wirkt", sobald mindestens eines ihrer Fenster direkte
 * Sonne bekommt - dieselben drei Bedingungen, die fb_rechnen() fuer den
 * direkten Anteil stellt: die Sonne steht vor der Glasebene (cos > 0) und
 * ueber dem Horizont, nicht hinter dem eingetragenen Verschattungshorizont,
 * und der Dachueberstand verschattet das Fenster nicht ganz. Die Wolken
 * zaehlen NICHT: das ist reine Geometrie zum Zeitpunkt des Standes - ob es
 * gerade hell genug ist, misst der Abnehmer selbst (etwa sonne_min im
 * Beschattungswaechter).
 *
 * Rueckgabe: array(<azimut> => array('wirkt' => 0|1, 'fenster' => Kuerzel[])),
 * nach Azimut sortiert; leer ohne Sonnenstand (kein Standort).
 */
function fb_sonne_fassaden($cfg, $stand)
{
    if (!is_array($stand) || !isset($stand['sonne_hoehe'], $stand['ts']) || (int) $stand['ts'] <= 0) {
        return array();
    }
    $s = fb_sonnenstand((int) $stand['ts'], $cfg['breite'], $cfg['laenge']);
    $aus = array();
    foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
        if (!is_array($f) || !isset($f['kuerzel']) || (string) $f['kuerzel'] === '' || empty($f['aktiv'])) {
            continue;
        }
        $az = (((int) $f['azimut']) % 360 + 360) % 360;
        $cos = fb_cos_einfall($s['azimut'], $s['hoehe_geo'], $f['azimut'], $f['neigung']);
        list($punkte, ) = fb_horizont_lesen($f['horizont']);
        $hindernis = count($punkte) > 0 ? fb_horizont_hoehe($punkte, $s['azimut']) : -90.0;
        $dach = fb_dach_anteil($s['hoehe_geo'], $s['azimut'], $f['azimut'], $f['dach_tiefe'],
                               $f['dach_hoehe'], $f['fenster_hoehe'], $f['neigung']);
        $wirkt = ($cos > 0.0 && $s['hoehe'] > 0.0 && $s['hoehe_geo'] > $hindernis && $dach < 0.999) ? 1 : 0;
        if (!isset($aus[$az])) { $aus[$az] = array('wirkt' => 0, 'fenster' => array()); }
        $aus[$az]['fenster'][] = (string) $f['kuerzel'];
        if ($wirkt) { $aus[$az]['wirkt'] = 1; }
    }
    ksort($aus);
    return $aus;
}

/**
 * Die Nachrichten von Sonne-1 fuer DIESEN Stand, volle Themen => Wert, in
 * Sendereihenfolge (ts zuletzt: wer ts sieht, hat den Satz davor).
 * Leer ohne Sonnenstand - dann geht nichts hinaus, keine erfundene 0.
 */
function fb_sonne_nachrichten($cfg, $stand)
{
    if (!is_array($stand) || !isset($stand['sonne_hoehe'], $stand['sonne_azimut'], $stand['ts'])
        || (int) $stand['ts'] <= 0) {
        return array();
    }
    $s = fb_sonne_stamm();
    $fa = fb_sonne_fassaden($cfg, $stand);
    $m = array(
        $s . '/azimut'    => round((float) $stand['sonne_azimut'], 2),
        $s . '/elevation' => round((float) $stand['sonne_hoehe'], 2),
        $s . '/fassaden'  => $fa ? implode(',', array_keys($fa)) : '-',
    );
    foreach ($fa as $az => $d) {
        $m[$s . '/fassade/' . $az . '/wirkt'] = (int) $d['wirkt'];
    }
    /* 0.12.37 (E2, ab Werk aus): die Raumthemen vor ts - wer ts sieht, hat auch sie. */
    if (!empty($cfg['sonne_raeume_ein'])) {
        list($ra, ) = fb_sonne_raeume($cfg, $stand);
        $m[$s . '/raeume'] = $ra ? implode(',', array_keys($ra)) : '-';
        foreach ($ra as $n => $d) {
            foreach (array('watt', 'watt_rein', 'watt30', 'wh_heute') as $k) {
                $m[$s . '/raum/' . $n . '/' . $k] = (int) $d[$k];
            }
        }
    }
    $m[$s . '/ts'] = (int) $stand['ts'];
    return $m;
}

/* ==================================================================
 * Felder fuer Loxone
 * ================================================================== */

/**
 * Die Felder je Fenster: Einheit, Minimum, Maximum, Sprachschluessel.
 *
 * MINIMUM UND MAXIMUM SIND KEIN SCHMUCK. Loxone kappt einen Wert auf die
 * Grenzen des virtuellen Eingangs, und zwar STILL. Am 22.08.2026 hat diese
 * Anlage genau daran einen Schaden gehabt: ein zu enger Bereich machte aus
 * einer Restzeit eine 0, und 0 hiess dort "sofort losfahren".
 *
 * URTEIL geht bis -100 hinunter. Stuende hier 0 als Untergrenze, kaeme in
 * Loxone von jedem zu beschattenden Fenster eine 0 an - also genau der
 * Wert, der "keine Meinung" bedeutet.
 */
function fb_felder($cfg = null)
{
    /* DIE FELDLISTE HAENGT AN DER KONFIGURATION.
     *
     * Bei 25 Fenstern kostet jedes zusaetzliche Feld 25 virtuelle Eingaenge
     * in Loxone. Wer die Nachtdaemmung nicht benutzt, soll ihre Eingaenge
     * auch nicht anlegen muessen - und vor allem soll die Vorlage nicht
     * Werte versprechen, die dauerhaft auf 0 stehen.
     *
     * Alle Stellen, die Felder aufzaehlen - Werteliste, Statuszeile,
     * Vorlage, Tabelle im Reiter Loxone und die Kongruenzprobe -, gehen
     * durch DIESE Funktion. Zwei Listen waeren zwei Wahrheiten. */
    if ($cfg === null) { $cfg = fb_config(false); }
    $f = array(
        'URTEIL'     => array('',      -100, 100,  'FB_FELD.URTEIL'),
        'BESCHATTEN' => array('',       0,   1,    'FB_FELD.BESCHATTEN'),
        'GRUND'      => array('',       0,   11,   'FB_FELD.GRUND'),
        /* Die Obergrenze passt zur groesstmoeglichen Eingabe: 30 m2 Glas
         * mal 95 Prozent g-Wert mal rund 1400 W/m2 sind knapp 40 000 W.
         * Mit 9999 schnitt Loxone ab etwa zwoelf Quadratmetern lautlos ab -
         * und ein abgeschnittener Wert sieht aus wie ein gemessener. */
        'WATT'       => array('W',      0,   45000, 'FB_FELD.WATT'),
        /* WH ist die Groesse, nach der dieses Plugin heisst. Sie steht
         * immer in der Vorlage, auch wenn der Bilanzterm abgeschaltet ist -
         * ansehen soll man sie von Anfang an, benutzen erst dann, wenn man
         * sie kennt. */
        /* O15 (Durchgang 30.09.2026): 30 m2 Glas mal 95 Prozent g-Wert mal
         * rund 5 kWh/m2 am Tag sind etwa 142 500 Wh - mit 99999 kappte Loxone
         * den Tageswert eines grossen Fensters still (Oberflaeche-Pruefer
         * Nr. 15, gerechnet). 500 000 laesst Reserve. */
        'WH'         => array('Wh',     0,   500000, 'FB_FELD.WH'),
        /* GLAS - die Leistung, die gerade durch die Scheibe kommt.
         *
         * Sie ging bis 0.12.6 ueber MQTT hinaus (<kuerzel>/glas), fehlte
         * aber im HTTP-Weg. Zwei Wege desselben Plugins trugen damit
         * verschiedene Groessen: wer nur die Statuszeile benutzt, bekam die
         * W/m2 am Glas nie, obwohl das Plugin sie rechnet und in der
         * Tabelle anzeigt. Die Obergrenze ist dieselbe wie bei STRAHLUNG. */
        'GLAS'       => array('W/m2',   0,   1600, 'FB_FELD.GLAS'),
    );
    if ((int) $cfg['vorschau'] > 0) {
        $f['URTEIL30']     = array('',  -100, 100, 'FB_FELD.URTEIL30');
        $f['BESCHATTEN30'] = array('',   0,   1,   'FB_FELD.BESCHATTEN30');
    }
    $blendet = false;
    foreach ((isset($cfg['fenster']) ? $cfg['fenster'] : array()) as $fe) {
        if ((int) $fe['blend_hoehe'] > 0) { $blendet = true; break; }
    }
    if ($blendet) {
        $f['BLENDUNG'] = array('', 0, 1, 'FB_FELD.BLENDUNG');
    }
    if (!empty($cfg['daemmen_ein'])) {
        $f['DAEMMEN'] = array('', 0, 1, 'FB_FELD.DAEMMEN');
    }
    if (!empty($cfg['stellung_ein'])) {
        /* -1 heisst "keine Aussage" - keine Rueckmeldung oder (seit 0.12.17)
         * nichts verlangt, weder Beschattung noch Nachtdaemmung - und ist
         * etwas anderes als 0 ("steht falsch"). Deshalb MinVal -1 - sonst
         * machte Loxone aus dem einen stillschweigend das andere. */
        $f['GEFAHREN'] = array('', -1, 1, 'FB_FELD.GEFAHREN');
    }
    return $f;
}

/**
 * Die Summenfelder.
 *
 * HERZ geht bis -1 hinunter: -1 heisst "noch nie gerechnet" und ist etwas
 * anderes als 0 ("gerade eben gerechnet"). Ohne MinVal="-1" machte Loxone
 * aus dem einen stillschweigend das andere, und ein Plugin, das nie
 * gelaufen ist, saehe im Baustein aus wie ein kerngesundes.
 */
function fb_summenfelder($cfg = null)
{
    if ($cfg === null) { $cfg = fb_config(false); }
    $f = array(
        'OK'         => array('',      0,   1,          'FB_FELD.OK'),
        /* 43200 Minuten sind 30 Tage. Mit 1440 haette Loxone einen laenger
         * stehenden Lauf auf "einen Tag" gekappt - und damit ausgerechnet
         * die Zahl beschnitten, an der ein Ausfall zu erkennen ist. */
        'HERZ'       => array('min',  -1,   43200,      'FB_FELD.HERZ'),
        'FENSTER'    => array('',      0,   99,         'FB_FELD.FENSTER'),
        'BESCHATTEN' => array('',      0,   99,         'FB_FELD.S_BESCHATTEN'),
        /* O16: das Gradzeichen statt des deutschen Worts - es steht in der
         * Tabelle beider Sprachen und als Unit in der Vorlage. */
        /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3 d): ohne Standort bzw. ohne Rechnung -999 (SONNE_H,
         * SAISON) und -1 (SONNE_AZ) - die Untergrenze traegt sie, sonst kappte Loxone still. Bestehende
         * HTTP-Eingaenge mit altem MinVal kappen -999 auf -90 bzw. -100 (README). */
        'SONNE_H'    => array('°', -999, 90,         'FB_FELD.SONNE_H'),
        'SONNE_AZ'   => array('°',  -1,  360,        'FB_FELD.SONNE_AZ'),
        'SAISON'     => array('',     -999, 100,        'FB_FELD.SAISON'),
        /* 1600 wie die Annahmegrenze in fb_messgroessen(). Bis 0.12.6
         * standen hier 1400, waehrend der Endpunkt bis 1600 annahm - und
         * Loxone kappt still auf MaxVal. Zwei Grenzen fuer dieselbe
         * Groesse sind zwei Wahrheiten; die weitere gewinnt, weil ein
         * gekappter Wert wie ein gemessener aussieht. */
        'STRAHLUNG'  => array('W/m2', -1,   1600,       'FB_FELD.STRAHLUNG'),
        'TS'         => array('',      0,   4102444800, 'FB_FELD.TS'),
        'WH_TAG'     => array('Wh',    0,   999999,     'FB_FELD.WH_TAG'),
    );
    if ((int) $cfg['vorschau'] > 0) {
        $f['BESCHATTEN30'] = array('', 0, 99, 'FB_FELD.S_BESCHATTEN30');
    }
    $blendet = false;
    foreach ((isset($cfg['fenster']) ? $cfg['fenster'] : array()) as $fe) {
        if ((int) $fe['blend_hoehe'] > 0) { $blendet = true; break; }
    }
    if ($blendet) { $f['BLENDUNG'] = array('', 0, 99, 'FB_FELD.S_BLENDUNG'); }
    if (!empty($cfg['daemmen_ein'])) { $f['DAEMMEN'] = array('', 0, 99, 'FB_FELD.S_DAEMMEN'); }
    if (!empty($cfg['stellung_ein'])) {
        $f['NICHT_GEFAHREN'] = array('', 0, 99, 'FB_FELD.S_NICHT_GEFAHREN');
    }
    if (!empty($cfg['pv_gegenprobe'])) {
        $f['PV_ABW'] = array('%', -100, 100, 'FB_FELD.PV_ABW');
    }
    return $f;
}

/**
 * Die Werteliste, aus der BEIDE Ausgabewege schoepfen.
 *
 * Bis hier hatte jeder Weg seine eigene Rechnung - der HTTP-Weg eine und
 * MQTT eine andere. Sie liefen auseinander, ohne dass es auffiel, weil
 * niemand beide gleichzeitig ansieht. Jetzt gibt es eine Liste; der Reiter
 * Test haelt sie gegen die Vorlage.
 */
function fb_felderwerte($stand, $cfg = null)
{
    if ($cfg === null) { $cfg = fb_config(false); }
    $w = array(
        'OK'         => isset($stand['ok']) ? (int) $stand['ok'] : 0,
        /* M3: dieselben Regeln wie fb_mqtt_nachrichten(). Nicht Gerechnetes
         * steht als '-' in der Zeile (fb_zeile() gibt Nichtzahlen als Strich
         * aus), nicht als erfundene 0. */
        'FENSTER'    => fb_fenster_zahl($cfg),
        'BESCHATTEN' => isset($stand['beschatten_anzahl']) ? (int) $stand['beschatten_anzahl'] : 0,
        /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3 a/b): -999 bzw. -1 statt '-', dieselben Zahlen wie MQTT. */
        'SONNE_H'    => isset($stand['sonne_hoehe']) ? round($stand['sonne_hoehe'], 1) : -999,
        'SONNE_AZ'   => isset($stand['sonne_azimut']) ? round($stand['sonne_azimut'], 1) : -1,
        'SAISON'     => fb_saison_gerechnet($stand) ? (int) $stand['saison'] : -999,
        'STRAHLUNG'  => isset($stand['strahlung']) ? $stand['strahlung'] : -1,
        'TS'         => isset($stand['ts']) ? (int) $stand['ts'] : 0,
        'WH_TAG'     => isset($stand['wh_tag']) ? (int) $stand['wh_tag'] : 0,
    );
    $summen = fb_summenfelder($cfg);
    if (isset($summen['BESCHATTEN30'])) {
        $w['BESCHATTEN30'] = isset($stand['beschatten30_anzahl'])
            ? (int) $stand['beschatten30_anzahl'] : 0;
    }
    if (isset($summen['BLENDUNG'])) {
        $w['BLENDUNG'] = isset($stand['blendung_anzahl']) ? (int) $stand['blendung_anzahl'] : 0;
    }
    if (isset($summen['DAEMMEN'])) {
        $w['DAEMMEN'] = isset($stand['daemmen_anzahl']) ? (int) $stand['daemmen_anzahl'] : 0;
    }
    if (isset($summen['NICHT_GEFAHREN'])) {
        $w['NICHT_GEFAHREN'] = isset($stand['nicht_gefahren'])
            ? (int) $stand['nicht_gefahren'] : 0;
    }
    if (isset($summen['PV_ABW'])) {
        $pv = fb_pv_pruefen($cfg);
        $w['PV_ABW'] = (int) $pv['abweichung'];
    }
    $felder = fb_felder($cfg);
    foreach ((isset($stand['fenster']) ? $stand['fenster'] : array()) as $e) {
        $k = strtoupper($e['kuerzel']);
        if ($k === '') { continue; }
        foreach (array_keys($felder) as $feld) {
            $quelle = strtolower($feld);
            $w[$k . $feld] = isset($e[$quelle]) ? (int) $e[$quelle] : 0;
        }
        $w[$k . 'GRUND'] = (int) $e['grundnr'];      // heisst im Stand anders
    }
    return $w;
}

/**
 * Traegt die Themenliste genau die Themen, die auch gesendet werden?
 *
 * Rueckgabe: array(ok, Text). Die Themenliste fuehrt die Fensterzweige mit
 * dem Platzhalter <kuerzel>; hier wird er je eingerichtetem Fenster
 * eingesetzt und beides gegeneinander gehalten.
 */
function fb_mqtt_kongruent()
{
    $stand = fb_stand();
    if (!isset($stand['fenster'])) {
        return array(null, fb_klartext('TEST.P_KEINE_MESSUNG'));
    }
    $soll = array();
    foreach (fb_mqtt_themen() as $thema => $schluessel) {
        if (strpos($thema, '<kuerzel>') === false) { $soll[] = $thema; continue; }
        foreach (fb_fenster() as $f) {
            $soll[] = str_replace('<kuerzel>', $f['kuerzel'], $thema);
        }
    }
    $ist = array_keys(fb_mqtt_nachrichten(fb_config(false), $stand));
    /* M3: was in diesem Stand nicht gerechnet wurde, geht nicht hinaus -
     * das ist kein Auseinanderlaufen der Listen. */
    $soll = array_values(array_diff($soll, fb_mqtt_ungerechnet($stand)));
    sort($soll); sort($ist);
    $fehlt = array_diff($soll, $ist);
    $zuviel = array_diff($ist, $soll);
    if (!$fehlt && !$zuviel) {
        return array(true, sprintf(fb_klartext('TEST.P_MQTT_OK'), count($soll)));
    }
    return array(false, sprintf(fb_klartext('TEST.P_MQTT_ABW'),
        fb_liste_kurz($fehlt), fb_liste_kurz($zuviel)));
}

function fb_klartext($schluessel)
{
    return trim(strip_tags(html_entity_decode(fb_t($schluessel), ENT_QUOTES, 'UTF-8')));
}

/**
 * Eine Namensliste kurz halten - und die Zahl der Uebrigen NENNEN.
 *
 * Bei 25 Fenstern in 13 Raeumen zaehlt die Selbstpruefung 33 Messwerte auf.
 * Die volle Liste in einer Zeile ist unlesbar, und was man nicht liest, ist
 * so gut wie nicht gemeldet. Abgeschnitten wird deshalb sichtbar, nie still:
 * die Zahl der weggelassenen Namen steht dabei, und die vollstaendige Liste
 * findet sich im Knopf "Eingetroffene Messwerte".
 */
function fb_liste_kurz($namen, $hoechstens = 6)
{
    $namen = array_values($namen);
    if (!$namen) { return '-'; }
    if (count($namen) <= $hoechstens) { return implode(', ', $namen); }
    /* Das Leerzeichen steht HIER und nicht in der Sprachdatei: fb_klartext()
     * trimmt, und ein fuehrendes Leerzeichen im .ini-Wert ueberlebt das
     * nicht. Beim ersten Durchlauf klebte deshalb "und 27 weitere"
     * unmittelbar am letzten Namen. */
    return implode(', ', array_slice($namen, 0, $hoechstens)) . ' '
         . sprintf(fb_klartext('TEST.UND_WEITERE'), count($namen) - $hoechstens);
}

/** Ohne das Attribut Unit steht am virtuellen Eingang eine nackte Zahl. */
function fb_einheit($e)
{
    return $e === '' ? '<v.0>' : ('<v.0> ' . $e);
}

/**
 * O14 (Durchgang 30.09.2026): der Rechner, unter dem der Miniserver diesen
 * LoxBerry erreicht - fuer Adresstabelle und Vorlagen.
 *
 * Wird die Oberflaeche ueber eine Rueckschleife aufgerufen (127.*, localhost,
 * ::1), stand bis 0.12.10 genau diese in Vorlage und Tabelle (gemessen,
 * Oberflaeche-Pruefer Nr. 14) - im Miniserver zeigt sie auf den Miniserver
 * selbst. Dann gilt der Rechnername (Regeln/07, Raumklima 0.11.8); ein Port
 * bleibt stehen. Die Bauliste nannte "die Adresse aus general.json": die
 * general.json des Geraets traegt keinen Netzwerkblock (gemessen,
 * Geraet/2026-09-28/10_general_schluessel.json).
 */
function fb_host()
{
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:\[\]]/', '', (string) $_SERVER['HTTP_HOST']) : '';
    $nur = $host;
    $port = '';
    if (preg_match('/^(\[[^\]]*\])(:\d+)?\z/', $host, $m)) {
        $nur = trim($m[1], '[]');
        $port = isset($m[2]) ? $m[2] : '';
    } elseif (substr_count($host, ':') === 1) {
        list($nur, $pz) = explode(':', $host, 2);
        $port = preg_match('/^\d+\z/', $pz) ? ':' . $pz : '';
    }
    $klein = strtolower($nur);
    if ($host === '' || $klein === 'localhost' || strpos($klein, '127.') === 0
        || $klein === '::1' || $klein === '0:0:0:0:0:0:0:1') {
        $name = gethostname();
        return ((is_string($name) && $name !== '') ? $name : 'loxberry') . $port;
    }
    return $host;
}

function fb_endpunkt()
{
    $p = fb_paths();
    return 'http://' . fb_host() . '/plugins/' . $p['plugin'] . '/index.php';
}

/**
 * Der gemeinsame Anfang jeder Melde-Adresse.
 *
 * EINE Quelle fuer beide Seiten. Bis 0.12.6 stand dieselbe Adresse zweimal
 * woertlich im Code: einmal in der Tabelle des Reiters "Einbindung in
 * Loxone" und einmal in fb_vorlage_out(). Sie stimmten ueberein - aber wer
 * einen Parameternamen aendert, macht damit stumm eine der beiden falsch,
 * und keine Pruefzeile haelt sie gegeneinander.
 *
 * Ohne Maskierung. Wer sie in HTML ausgibt, schickt sie durch fb_e();
 * wer sie in eine XML-Vorlage schreibt, durch fb_x().
 */
function fb_melde_basis()
{
    return '/plugins/' . fb_paths()['plugin'] . '/index.php?token=' . fb_token()
         . '&aktion=melden&wert=';
}

/** Der Titel eines virtuellen Eingangs - je Fenster, nicht als Platzhalter. */
function fb_titel($f, $feld)
{
    return 'FB_' . strtoupper($f['kuerzel']) . '_' . $feld;
}

/**
 * Das Suchmuster eines Feldes.
 *
 * Mit fuehrendem Semikolon: ohne es faende das Muster OK= auch die Stelle
 * WOHNZIMMEROK= in einer spaeteren Zeile. Heute ginge das gut, weil die
 * Summenzeile zuerst kommt - aber das ist eine Wette auf die Reihenfolge,
 * und es kostet nichts, sie zu vermeiden.
 */
function fb_muster($feld)
{
    return '\i;' . $feld . '=\i\v';
}

/**
 * Der geprueefte PHP-Nachbau des LoxoneTemplateBuilder.
 *
 * Attributreihenfolge, CRLF als Zeilenende und der Tabulator vor den
 * Kindelementen entsprechen den Ausfuhren aus Loxone Config vom 12.08.2026.
 * templateType 2 ist der HTTP-Eingang.
 */
function fb_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualInHttp ';
    $o .= 'HintText="" ';
    $o .= 'Title="' . fb_x($kopf['title']) . '" ';
    $o .= 'Comment="' . fb_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . fb_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . fb_x(isset($kopf['polling']) ? $kopf['polling'] : '60') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . fb_x($c['title']) . '" ';
        $o .= 'Comment="' . fb_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'Check="' . fb_x(isset($c['check']) ? $c['check'] : ' ') . '" ';
        $o .= 'Signed="true" ';
        $o .= 'Analog="true" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . fb_x(isset($c['min']) ? $c['min'] : '0') . '" ';
        $o .= 'MaxVal="' . fb_x(isset($c['max']) ? $c['max'] : '100') . '" ';
        $o .= 'Unit="' . fb_x(isset($c['unit']) ? $c['unit'] : '<v.0>') . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Der virtuelle AUSGANG - damit Loxone die Messwerte hereinreicht.
 *
 * templateType 3. Die lange Attributreihenfolge stammt aus einer echten
 * Ausfuhr; ein ANALOGER Befehl traegt vier Attribute mehr als ein
 * digitaler (SourceValLow bis DestValHigh), und CmdOnMethod="GET" steht
 * auch dann da, wenn die Adresse gar kein HTTP spricht. Wer daraus zwei
 * Bauformen macht, weicht vom Original ab - das hat dieses Haus schon eine
 * Ausfuhr gekostet.
 */
function fb_xml_virtual_out($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut ';
    $o .= 'HintText="" ';
    $o .= 'Title="' . fb_x($kopf['title']) . '" ';
    $o .= 'Comment="' . fb_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . fb_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'CmdInit="" ';
    $o .= 'CloseAfterSend="false" ';
    $o .= 'CmdSep=""';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . fb_x($c['title']) . '" ';
        $o .= 'Comment="' . fb_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'CmdOnMethod="GET" ';
        $o .= 'CmdOffMethod="GET" ';
        $o .= 'CmdOn="' . fb_x($c['cmd']) . '" ';
        $o .= 'CmdOnHTTP="" ';
        $o .= 'CmdOnPost="" ';
        $o .= 'CmdOff="" ';
        $o .= 'CmdOffHTTP="" ';
        $o .= 'CmdOffPost="" ';
        $o .= 'CmdAnswer="" ';
        $o .= 'Analog="true" ';
        $o .= 'Repeat="0" ';
        $o .= 'RepeatRate="0" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/**
 * O13 (Durchgang 30.09.2026): der Kachelname eines Befehls, hoechstens 40
 * Zeichen. Der Comment eines virtuellen Eingangs wird in Loxone Config zum
 * Namen der Kachel; bis 0.12.10 stand dort der ganze Erklaersatz - 22 von 26
 * ueber 40 Zeichen, der laengste 103 (gemessen, Oberflaeche-Pruefer Nr. 13).
 * Die Kurznamen stehen im Abschnitt FB_KACHEL der Sprachdatei, deckungsgleich
 * mit FB_FELD und FB_MESS (Bauart Raumklima 0.11.8, Regeln/07); der lange
 * Satz bleibt der Tabelle der Oberflaeche. Vorsatz ist der Fenstername, wenn
 * er passt, sonst das Kuerzel. Abgeschnitten wird nur als letzte Linie.
 */
function fb_kachel($schluessel, $vorsatz = '')
{
    $teile = explode('.', (string) $schluessel, 2);
    $k = 'FB_KACHEL.' . ($teile[0] === 'FB_MESS' ? 'M_' : '') . (isset($teile[1]) ? $teile[1] : '');
    $kurz = fb_klartext($k);
    if ($kurz === $k) { $kurz = fb_klartext($schluessel); }
    $s = trim($vorsatz . ' ' . $kurz);
    if (preg_match('/^.{0,40}/us', $s, $m)) { return rtrim($m[0]); }
    return substr($s, 0, 40);
}

/** O13: der Vorsatz je Fenster - der Name, wenn Name und Kurzname zusammen passen. */
function fb_kachel_vorsatz($f, $schluessel)
{
    $name = trim((string) $f['name']);
    if ($name !== '' && preg_match_all('/./us', $name . ' ' . fb_kachel($schluessel)) <= 40) {
        return $name;
    }
    return (string) $f['kuerzel'];
}

/** Die Vorlage der virtuellen EINGAENGE. Rueckgabe: array(Name, Inhalt). */
function fb_vorlage()
{
    $cfg = fb_config(false);
    $cmds = array();
    foreach (fb_summenfelder($cfg) as $feld => $info) {
        $cmds[] = array(
            'title'   => 'FB_' . $feld,
            'comment' => fb_kachel($info[3]),
            'check'   => fb_muster($feld),
            'min'     => $info[1],
            'max'     => $info[2],
            'unit'    => fb_einheit($info[0]),
        );
    }
    foreach (fb_fenster() as $f) {
        foreach (fb_felder($cfg) as $feld => $info) {
            $cmds[] = array(
                'title'   => fb_titel($f, $feld),
                'comment' => fb_kachel($info[3], fb_kachel_vorsatz($f, $info[3])),
                'check'   => fb_muster(strtoupper($f['kuerzel']) . $feld),
                'min'     => $info[1],
                'max'     => $info[2],
                'unit'    => fb_einheit($info[0]),
            );
        }
    }
    $adresse = fb_endpunkt() . '?token=' . fb_token() . '&aktion=status';
    return array('VI_FENSTERBILANZ.xml', fb_xml_virtual_in_http(array(
        'title'   => 'Fensterbilanz',
        'address' => $adresse,
        'polling' => '60',
        'comment' => sprintf(fb_klartext('FB_XML.KOPF'), date('d.m.Y')),
    ), $cmds));
}

/**
 * Die Vorlage der virtuellen AUSGAENGE - der Weg, auf dem die Messwerte
 * hereinkommen. Ohne sie muesste der Anwender je Wert einen Ausgang von
 * Hand anlegen; bei 25 Fenstern in 15 Raeumen sind das ueber dreissig.
 */
/**
 * Das Format eines Messwerts im Befehl der Ausgangs-Vorlage - EINE Quelle fuer
 * fb_vorlage_out() und die Tabelle im Reiter (Schritt 3, Spalte "Befehl bei EIN").
 *
 * 0.12.16 (Entwurf Welle 12 fb, Entscheidung 4 vom 13./14.10.2026): Temperaturen
 * mit einer Nachkommastelle. Bis 0.12.15 ging jede Groesse mit <v.0> hinaus, und
 * Loxone rundete 24,6 Grad auf 25 - bei 2 K Spreizung des Raumteils ein Viertel
 * des Bereichs. Temperatur heisst: Einheit 'C' in fb_messgroessen() (prognose,
 * prognose1, aussen) sowie ist.<raum> und grenze.<raum>. Strahlung, PV-Prognose und
 * Stellung bleiben ganzzahlig. fb_messwert_setzen() nahm Nachkommastellen (Punkt
 * oder Komma) schon vorher an - nur die Vorlage aendert sich; wer sie frueher
 * importiert hat, erzeugt und importiert sie neu.
 */
function fb_vorlage_format($name)
{
    $art = strpos($name, '.') === false ? $name : substr($name, 0, strpos($name, '.'));
    if ($art === 'ist' || $art === 'grenze') { return '<v.1>'; }
    $gr = fb_messgroessen();
    return (isset($gr[$art]) && $gr[$art][1] === 'C') ? '<v.1>' : '<v.0>';
}

function fb_vorlage_out()
{
    $basis = fb_melde_basis();
    $cmds = array();
    foreach (fb_messgroessen() as $name => $info) {
        $cmds[] = array(
            'title'   => 'FB_SET_' . strtoupper($name),
            'comment' => fb_kachel($info[2]),       // O13, die Einheit haengt Loxone an
            'cmd'     => $basis . $name . '&v=' . fb_vorlage_format($name),
        );
    }
    /* Die Rueckmeldung der Stellung - je Fenster ein Ausgang, und nur wenn
     * die Auswertung eingeschaltet ist. Ohne sie waeren es 25 virtuelle
     * Ausgaenge, die niemand braucht. */
    $cfg_out = fb_config(false);
    if (!empty($cfg_out['stellung_ein'])) {
        foreach (fb_fenster() as $f) {
            $cmds[] = array(
                'title'   => 'FB_SET_STELLUNG_' . strtoupper($f['kuerzel']),
                'comment' => fb_kachel('FB_MESS.STELLUNG', fb_kachel_vorsatz($f, 'FB_MESS.STELLUNG')),
                'cmd'     => $basis . 'stellung.' . strtolower($f['kuerzel']) . '&v='
                       . fb_vorlage_format('stellung.' . strtolower($f['kuerzel'])),
            );
        }
    }
    $raeume = array();
    foreach (fb_fenster() as $f) {
        if ($f['raum'] === '' || empty($f['raumwerte'])) { continue; }
        $raeume[$f['raum']] = isset($raeume[$f['raum']]) ? $raeume[$f['raum']] : $f['name'];
    }
    ksort($raeume);
    foreach ($raeume as $raum => $bezeichnung) {
        $cmds[] = array(
            'title'   => 'FB_SET_IST_' . strtoupper($raum),
            'comment' => fb_kachel('FB_MESS.RAUM_IST', $raum),
            'cmd'     => $basis . 'ist.' . $raum . '&v=' . fb_vorlage_format('ist.' . $raum),
        );
        $cmds[] = array(
            'title'   => 'FB_SET_GRENZE_' . strtoupper($raum),
            'comment' => fb_kachel('FB_MESS.RAUM_GRENZE', $raum),
            'cmd'     => $basis . 'grenze.' . $raum . '&v=' . fb_vorlage_format('grenze.' . $raum),
        );
    }
    return array('VQ_FENSTERBILANZ.xml', fb_xml_virtual_out(array(
        'title'   => 'Fensterbilanz Messwerte',
        'address' => 'http://' . fb_host(),     // O14
        'comment' => sprintf(fb_klartext('FB_XML.KOPF_OUT'), date('d.m.Y')),
    ), $cmds));
}

/**
 * Die Statuszeile fuer den Miniserver.
 *
 * Sie rechnet NICHTS nach, sondern gibt die Werteliste aus, die der Lauf in
 * stand.json abgelegt hat. Nur HERZ entsteht hier, weil es im Augenblick
 * der Frage gerechnet werden muss - in der Datei stuende sonst dauernd 0.
 *
 * Fehlt die Werteliste, ist noch nie gerechnet worden. Dann geht eine
 * ehrliche Zeile mit OK=0 und HERZ=-1 hinaus und keine zusammengeratene.
 */
function fb_zeile($stand, $hoechstalter = null)
{
    $f = isset($stand['felder']) && is_array($stand['felder']) ? $stand['felder'] : null;
    /* Ein Stempel aus der Zukunft gilt als "noch nie gerechnet" - dieselbe
     * Schranke wie bei den Messwerten und in fb_alter(). Bis 0.12.6 klemmte
     * hier max(0, ...) und machte aus einem Stand von 2036 einen, der null
     * Sekunden alt ist: die Altersschranke unten griff dann nie. */
    $alter = -1;
    if (isset($stand['ts']) && (int) $stand['ts'] > 0) {
        $roh = time() - (int) $stand['ts'];
        /* a1 (Verbesserungsbau 01.10.2026): Toleranz 5 s statt 300 s. */
        $alter = ($roh < -FB_ZUKUNFT_TOLERANZ) ? -1 : max(0, $roh);
    }
    $herz = $alter < 0 ? -1 : (int) floor($alter / 60);
    if ($f === null) {
        /* Die leere Zeile wird aus DERSELBEN Feldliste gebaut wie die
         * gefuellte. Bis 0.9.0 stand sie hier ausgeschrieben - und waere bei
         * jedem neuen Summenfeld stillschweigend zu kurz geworden. */
        $o = 'FENSTERBILANZ';
        foreach (array_keys(fb_summenfelder(fb_config(false))) as $feld) {
            if ($feld === 'HERZ')           { $o .= ';HERZ=-1'; }
            elseif ($feld === 'STRAHLUNG')  { $o .= ';STRAHLUNG=-1'; }
            /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3 c): keine erfundene 0 (Horizont, "ausgeglichen"). */
            elseif ($feld === 'SONNE_H' || $feld === 'SAISON') { $o .= ';' . $feld . '=-999'; }
            elseif ($feld === 'SONNE_AZ')   { $o .= ';SONNE_AZ=-1'; }
            else                            { $o .= ';' . $feld . '=0'; }
        }
        return $o . "\n";
    }

    /* EIN ALTER STAND IST KEIN GUELTIGER STAND.
     *
     * Bis zum ersten Prueflauf sah diese Funktion nur nach, OB eine
     * Werteliste da ist - nicht, wie alt sie ist. Steht der Cron still,
     * ging deshalb tagelang dieselbe Zeile mit OK=1 hinaus, samt
     * BESCHATTEN=1. In Loxone sieht das aus wie ein gesundes Plugin, und
     * die Rolllaeden stuenden fuer immer so, wie sie zuletzt standen -
     * gemessen an einem drei Tage alten Stand.
     *
     * Ueberschritten wird dieselbe Grenze, die auch fuer die Messwerte
     * gilt: der Anwender hat dort einmal gesagt, wie lange er einer Zahl
     * traut. Zwei Grenzen fuer dieselbe Frage waeren zwei Wahrheiten.
     * HERZ geht weiterhin mit dem ECHTEN Alter hinaus - sonst waere die
     * Ausfallerkennung in Loxone blind. */
    $cfg = fb_config(false);
    if ($hoechstalter === null) {
        $hoechstalter = (int) $cfg['hoechstalter'];
    }
    /* C4 (Durchgang 30.09.2026, Entscheidung Nr. 4): die Grenze fuer den
     * STAND ist hoechstens das Dreifache des Takts (900 s). Das
     * Messwert-Hoechstalter darf sie enger machen, nie weiter. Bis 0.12.10
     * galt allein hoechstalter (bis 86400): ein zwei Stunden alter Stand ging
     * mit OK=1 und BESCHATTEN=1 hinaus (gemessen, Code-Pruefer Nr. 7). */
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb E6): die Grenze steht seit 0.12.19 in fb_status_alter_gilt() -
     * dieselbe Funktion gibt <praefix>/status/ok ihre Altersgrenze (eine Wahrheit fuer HTTP und MQTT). */
    /* a1 (Verbesserungsbau 01.10.2026): ein Alter von -1 - Stand mehr als
     * FB_ZUKUNFT_TOLERANZ in der Zukunft oder ohne Stempel - ist KEINE
     * AUSSAGE und geht wie ein veralteter Stand hinaus (OK=0, Urteile 0,
     * HERZ=-1). Bis 0.12.12 stand hier nur "$alter > $grenze"; -1 ist nie
     * groesser, und ein Stand aus 2036 ging mit OK=1 und BESCHATTEN=1 hinaus. */
    if (!fb_status_alter_gilt($stand, $hoechstalter)) {
        $o = 'FENSTERBILANZ';
        foreach (fb_summenfelder($cfg) as $feld => $info) {
            if ($feld === 'HERZ')          { $o .= ';HERZ=' . $herz; }
            elseif ($feld === 'TS')        { $o .= ';TS=' . (isset($stand['ts']) ? (int) $stand['ts'] : 0); }
            elseif ($feld === 'FENSTER')   { $o .= ';FENSTER=' . (isset($f['FENSTER']) ? (int) $f['FENSTER'] : 0); }
            elseif ($feld === 'STRAHLUNG') { $o .= ';STRAHLUNG=-1'; }
            /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.3 c): keine erfundene 0 (Horizont, "ausgeglichen"). */
            elseif ($feld === 'SONNE_H' || $feld === 'SAISON') { $o .= ';' . $feld . '=-999'; }
            elseif ($feld === 'SONNE_AZ')  { $o .= ';SONNE_AZ=-1'; }
            else                           { $o .= ';' . $feld . '=0'; }
        }
        $o .= "\n";
        foreach ((isset($stand['fenster']) ? $stand['fenster'] : array()) as $e) {
            $k = strtoupper($e['kuerzel']);
            if ($k === '') { continue; }
            $o .= 'F' . $k;
            foreach (array_keys(fb_felder($cfg)) as $feld) {
                $o .= ';' . $k . $feld . '=0';
            }
            $o .= "\n";
        }
        return $o;
    }
    $w = function ($k) use ($f) {
        return isset($f[$k]) && is_numeric($f[$k]) ? (string) (0 + $f[$k]) : '-';
    };
    $o = 'FENSTERBILANZ';
    foreach (array_keys(fb_summenfelder($cfg)) as $feld) {
        $o .= ';' . $feld . '=' . ($feld === 'HERZ' ? (string) $herz : $w($feld));
    }
    $o .= "\n";
    foreach ((isset($stand['fenster']) ? $stand['fenster'] : array()) as $e) {
        $k = strtoupper($e['kuerzel']);
        if ($k === '') { continue; }
        $o .= 'F' . $k;
        foreach (array_keys(fb_felder($cfg)) as $feld) {
            $o .= ';' . $k . $feld . '=' . $w($k . $feld);
        }
        $o .= "\n";
    }
    return $o;
}

/**
 * Traegt die Vorlage genau die Felder, die der Lauf auch liefert?
 *
 * Rueckgabe: array(ok, Text). Der Reiter Test haelt damit die beiden
 * Listen gegeneinander, die sonst unabhaengig voneinander gepflegt wuerden.
 */
function fb_felder_kongruent()
{
    $stand = fb_stand();
    if (!isset($stand['felder']) || !is_array($stand['felder'])) {
        return array(null, fb_klartext('TEST.P_KEINE_MESSUNG'));
    }
    $cfg = fb_config(false);
    $soll = array();
    foreach (array_keys(fb_summenfelder($cfg)) as $feld) {
        if ($feld !== 'HERZ') { $soll[] = $feld; }   // HERZ rechnet der Endpunkt
    }
    foreach (fb_fenster() as $f) {
        foreach (array_keys(fb_felder($cfg)) as $feld) {
            $soll[] = strtoupper($f['kuerzel']) . $feld;
        }
    }
    $ist = array_keys($stand['felder']);
    sort($soll);
    sort($ist);
    $fehlt = array_diff($soll, $ist);
    $zuviel = array_diff($ist, $soll);
    if (!$fehlt && !$zuviel) {
        return array(true, sprintf(fb_klartext('TEST.P_FELDER_OK'), count($soll)));
    }
    return array(false, sprintf(fb_klartext('TEST.P_FELDER_ABW'),
        fb_liste_kurz($fehlt), fb_liste_kurz($zuviel)));
}

/* ==================================================================
 * Glaettung, Tagesbilanz, Lernkurve, Gegenprobe, Bericht
 *
 * Alles in diesem Abschnitt ist mit 0.10.0 dazugekommen. Die drei
 * Datendateien bilanz.json, lernen.json und pv.json werden ueber ein
 * Update gerettet (preupgrade.sh legt sie daneben, postinstall.sh holt sie
 * zurueck): in ihnen steckt, was ueber Tage und Wochen zusammengetragen
 * wurde und sich nicht nachrechnen laesst.
 * ================================================================== */

/**
 * Die Strahlung ueber ein Zeitfenster mitteln.
 *
 * Rein: es wird eine KOPIE der Messwerte zurueckgegeben, nichts geschrieben.
 * Gemittelt wird arithmetisch ueber alle Punkte der Reihe, die innerhalb des
 * Fensters liegen - der juengste ist immer dabei, auch wenn das Fenster
 * kuerzer ist als der Meldeabstand. Sonst faellt bei einer Anlage, die nur
 * alle zehn Minuten sendet, die Glaettung stillschweigend auf null zurueck.
 *
 * Der Zeitstempel bleibt der des juengsten Punktes: eine geglaettete Zahl
 * ist nicht aelter als ihre neueste Zutat.
 */
function fb_messwerte_glaetten($cfg, $messwerte, $jetzt)
{
    $fenster = (int) $cfg['glaettung'];
    if ($fenster <= 0) { return $messwerte; }
    if (!isset($messwerte['strahlung']['reihe'])
        || !is_array($messwerte['strahlung']['reihe'])) {
        return $messwerte;
    }
    /* DER JUENGSTE PUNKT IST IMMER DABEI - und bis 0.12.6 war er es nicht.
     *
     * Der Docblock darueber sagt es seit der ersten Fassung zu. Der Code
     * uebersprang aber jeden Punkt, der aelter war als das Fenster - auch
     * den juengsten. Gemessen: Fenster 300 s, Meldeabstand 600 s ->
     * $anzahl blieb 0, die Funktion gab die Messwerte unveraendert
     * zurueck, und zwar OHNE den Schluessel 'geglaettet'. Der Anwender
     * hatte die Glaettung eingeschaltet, sie griff nie, und nichts sagte
     * es ihm. Genau der Zustand, den der Docblock als behoben beschrieb.
     *
     * 'geglaettet' wird jetzt IMMER gesetzt - 1 heisst "nur der juengste
     * Punkt, also nicht wirklich geglaettet". Ein fehlender Schluessel
     * waere wieder eine stille Antwort. */
    $summe = 0.0; $anzahl = 0;
    $juengster = null;
    foreach ($messwerte['strahlung']['reihe'] as $punkt) {
        if (!is_array($punkt) || count($punkt) < 2) { continue; }
        if ((int) $punkt[0] > $jetzt) { continue; }     // Stempel aus der Zukunft
        if ($juengster === null || (int) $punkt[0] > (int) $juengster[0]) {
            $juengster = $punkt;
        }
        if (($jetzt - (int) $punkt[0]) > $fenster) { continue; }
        $summe += (float) $punkt[1];
        $anzahl++;
    }
    if ($anzahl === 0) {
        if ($juengster === null) { return $messwerte; }
        $summe = (float) $juengster[1];
        $anzahl = 1;
    }
    $messwerte['strahlung']['v'] = $summe / $anzahl;
    $messwerte['strahlung']['geglaettet'] = $anzahl;
    return $messwerte;
}

/**
 * Alle Messwerte um eine Spanne in die Zukunft schieben.
 *
 * Gebraucht fuer die Vorausschau: dort wandert die GEOMETRIE, die Messwerte
 * bleiben, was sie sind. Ohne diese Verschiebung waeren sie beim Blick eine
 * halbe Stunde voraus genau eine halbe Stunde aelter - und damit ueber dem
 * Hoechstalter. Die Vorausschau haette dann durchweg "keine Daten" gemeldet,
 * ohne dass irgendwo ein Fehler auftaucht: ein Urteil 0 sieht aus wie ein
 * Fenster, an dem nichts los ist.
 *
 * Es ist eine Kopie; die abgelegten Messwerte bleiben unangetastet.
 */
function fb_messwerte_verschieben($messwerte, $delta)
{
    $delta = (int) $delta;
    if ($delta === 0) { return $messwerte; }
    foreach ($messwerte as $name => $e) {
        if (!is_array($e)) { continue; }
        if (isset($e['t'])) { $messwerte[$name]['t'] = (int) $e['t'] + $delta; }
        if (isset($e['reihe']) && is_array($e['reihe'])) {
            foreach ($e['reihe'] as $i => $punkt) {
                if (is_array($punkt) && count($punkt) >= 2) {
                    $messwerte[$name]['reihe'][$i][0] = (int) $punkt[0] + $delta;
                }
            }
        }
    }
    return $messwerte;
}

/** Der leere Tagesstand - eine Quelle, damit kein Schluessel fehlt. */
function fb_bilanz_leer($datum)
{
    return array(
        'datum'     => $datum,
        'letzte'    => 0,
        'fenster'   => array(),   // Wh durchs Glas, je Fensternummer
        'raeume'    => array(),   // Wh in den Raum, je Raumschluessel
        'minmax'    => array(),   // je Raum die tiefste und hoechste Temperatur
        'zu_s'      => array(),   // Sekunden Beschattungsforderung, je Fenster
        'spitze'    => array(),   // hoechste Wattzahl des Tages, je Fenster
        'strahlung' => 0.0,       // Wh/m2 waagerecht
        'pv'        => 0.0,       // Wh/m2 aus der Ertragsprognose
        'bericht'   => '',        // Datum des zuletzt geschriebenen Berichts
    );
}

/**
 * Den Tageswechsel abwickeln: archivieren, was der Tag ergeben hat, und
 * zuruecksetzen.
 *
 * Gerechnet wird mit der ORTSZEIT - ein Tag endet dort, wo der Bewohner
 * schlafen geht, nicht um 01:00 oder 02:00 nach Weltzeit.
 */
function fb_tageswechsel($cfg, $bilanz, $jetzt)
{
    $heute = date('Y-m-d', (int) $jetzt);
    if (!is_array($bilanz) || !isset($bilanz['datum'])) {
        return fb_bilanz_leer($heute);
    }
    $bilanz = array_merge(fb_bilanz_leer($heute), $bilanz);
    if ($bilanz['datum'] === $heute) { return $bilanz; }
    /* C8 (Durchgang 30.09.2026): gewechselt wird nur, wenn das Datum
     * VORLAEUFT. Springt die Uhr ueber Mitternacht zurueck (Neustart ohne
     * Batterieuhr, Zeitkorrektur), schrieb der Wechsel bis 0.12.10 einen
     * Zwanzig-Minuten-Tag als Lerntag und setzte die Tagesbilanz auf 0
     * (gemessen am Funktionsersatz, Code-Pruefer Nr. 10). Y-m-d laesst sich
     * als Zeichenkette vergleichen. */
    if (preg_match('/^\d{4}-\d{2}-\d{2}\z/', (string) $bilanz['datum'])
        && strcmp($heute, (string) $bilanz['datum']) < 0) {
        fb_log_wenn_neu('uhrsprung_bilanz', sprintf('Die Uhr steht hinter dem Datum der '
            . 'Tagesbilanz (%s, jetzt %s). Es wird kein Tageswechsel geschrieben und nichts '
            . 'zurueckgesetzt, bis die Uhr das Datum wieder erreicht.',
            (string) $bilanz['datum'], $heute));
        return $bilanz;
    }

    /* Der Tag ist vorbei. Was er ergeben hat, wandert in die beiden
     * Langzeitdateien - und zwar NUR hier, einmal am Tag. */
    if (!empty($cfg['lernen_ein'])) { fb_lernen_ablegen($bilanz); }
    if (!empty($cfg['pv_gegenprobe'])) { fb_pv_ablegen($bilanz); }
    fb_log(sprintf('Tageswechsel: %s abgeschlossen mit %d Wh durch alle Fenster.',
                   $bilanz['datum'], (int) round(array_sum($bilanz['fenster']))));
    return fb_bilanz_leer($heute);
}

/**
 * Die Tagesbilanz um das Stueck Zeit seit dem letzten Lauf fortschreiben.
 *
 * Der Abstand wird GEDECKELT. Nach einem Neustart oder einem Ausfall liegt
 * der letzte Lauf womoeglich Stunden zurueck; wer dann die aktuelle
 * Wattzahl mit dieser Spanne multipliziert, traegt eine Kilowattstunde ein,
 * die es nie gegeben hat. Ein Deckel von einer Viertelstunde ist grosszuegig
 * gegenueber dem Fuenfminutentakt und schneidet den Unfug sauber ab.
 */
function fb_bilanz_wh($cfg, $e, $stunden)
{
    /* 0.12.25 (FB-3): watt ist die Strahlung auf das Glas ohne Rollladen. Hinter dem geschlossenen Rollladen kam sie nicht
     * in den Raum; bis 0.12.24 zaehlte sie weiter: der Raum galt als voll, Protokoll und Lernkurve lagen um die Rollladenzeit
     * zu hoch. Massgeblich ist die gemeldete Stellung, ohne sie der Befehl. */
    $st = isset($e['stellung']) ? (int) $e['stellung'] : -1;
    $zu = (!empty($cfg['stellung_ein']) && $st >= 0) ? ($st >= (int) $cfg['stellung_zu']) : !empty($e['beschatten']);
    return $zu ? 0.0 : (float) $e['watt'] * $stunden;
}

function fb_bilanz_fortschreiben($cfg, $stand, $bilanz, $messwerte, $jetzt)
{
    $letzte = (int) $bilanz['letzte'];
    $dt = ($letzte > 0 && $jetzt > $letzte) ? min($jetzt - $letzte, 900) : 0;
    $bilanz['letzte'] = (int) $jetzt;
    if ($dt <= 0) { return $bilanz; }

    $stunden = $dt / 3600.0;
    $ha = (int) $cfg['hoechstalter'];

    foreach ((isset($stand['fenster']) ? $stand['fenster'] : array()) as $nr => $e) {
        $wh = fb_bilanz_wh($cfg, $e, $stunden);
        $bilanz['fenster'][$nr] = (isset($bilanz['fenster'][$nr])
            ? (float) $bilanz['fenster'][$nr] : 0.0) + $wh;
        if (!empty($e['beschatten'])) {
            $bilanz['zu_s'][$nr] = (isset($bilanz['zu_s'][$nr])
                ? (int) $bilanz['zu_s'][$nr] : 0) + $dt;
        }
        if (!isset($bilanz['spitze'][$nr]) || (int) $e['watt'] > (int) $bilanz['spitze'][$nr]['w']) {
            $bilanz['spitze'][$nr] = array('w' => (int) $e['watt'], 't' => (int) $jetzt);
        }
    }

    /* Je Raum die Summe seiner Fenster - und die Spanne der Temperatur, die
     * spaeter die Lernkurve traegt. */
    $nr = 0;
    foreach ($cfg['fenster'] as $f) {
        $nr++;
        if ($f['kuerzel'] === '' || $f['raum'] === '') { continue; }
        if (!isset($stand['fenster'][(string) $nr])) { continue; }
        $wh = fb_bilanz_wh($cfg, $stand['fenster'][(string) $nr], $stunden);
        $bilanz['raeume'][$f['raum']] = (isset($bilanz['raeume'][$f['raum']])
            ? (float) $bilanz['raeume'][$f['raum']] : 0.0) + $wh;
    }
    foreach ($cfg['fenster'] as $f) {
        if ($f['raum'] === '' || empty($f['raumwerte'])) { continue; }
        list($ist, ) = fb_messwert($messwerte, 'ist.' . $f['raum'], $ha, $jetzt);
        if ($ist === null) { continue; }
        if (!isset($bilanz['minmax'][$f['raum']])) {
            $bilanz['minmax'][$f['raum']] = array('min' => $ist, 'max' => $ist);
        } else {
            $bilanz['minmax'][$f['raum']]['min'] = min($bilanz['minmax'][$f['raum']]['min'], $ist);
            $bilanz['minmax'][$f['raum']]['max'] = max($bilanz['minmax'][$f['raum']]['max'], $ist);
        }
    }

    list($str, ) = fb_messwert($messwerte, 'strahlung', $ha, $jetzt);
    if ($str !== null) { $bilanz['strahlung'] += $str * $stunden; }
    /* 0.12.37 (E1): mit pv_haus_ein kommt die Prognose aus haus/pv (fb_haus_pv_wert()), ein pv_prognose aus Loxone
     * zaehlt dann nicht - zwei Quellen in einer Tagessumme waeren ein Vergleich ohne Massstab. */
    if (!empty($cfg['pv_haus_ein'])) {
        $pv = fb_haus_pv_wert($ha, $jetzt);
    } else {
        list($pv, ) = fb_messwert($messwerte, 'pv_prognose', $ha, $jetzt);
    }
    if ($pv !== null) { $bilanz['pv'] += $pv * $stunden; }

    return $bilanz;
}

/* ==================================================================
 * Die Aufheizkonstante je Raum
 * ================================================================== */

/**
 * Einen abgeschlossenen Tag in lernen.json ablegen.
 *
 * Aufgeschrieben wird das Wertepaar (Waermeeintrag in Wh, Temperaturspanne
 * des Tages in Kelvin). Tage ohne nennenswerten Eintrag fallen heraus - sie
 * traegen zur Steigung nichts bei und verwaesserten nur die Streuung.
 *
 * WAS HIER NICHT GEFILTERT WIRD, und das gehoert gesagt: geluefteten Tagen,
 * Heiztagen und Tagen mit offener Tuer sieht diese Rechnung nichts an. Sie
 * erhoehen die Streuung, nicht die Steigung. Deshalb steht neben jeder
 * Konstanten die Zahl der Tage UND die Streuung - eine Konstante aus fuenf
 * Tagen ist keine, und das muss man sehen koennen.
 */
function fb_lernen_ablegen($bilanz)
{
    $p = fb_paths();
    /* C3: streng lesen; ist die Datei kaputt, wird dieser Tag ausgelassen
     * statt eine Reihe mit einem einzigen Tag darueberzuschreiben. */
    list($daten, $zustand) = fb_langzeit_lesen($p['lernen']);
    if ($zustand === 'kaputt') { return false; }
    foreach ((isset($bilanz['raeume']) ? $bilanz['raeume'] : array()) as $raum => $wh) {
        if ((float) $wh < 200.0) { continue; }
        if (!isset($bilanz['minmax'][$raum])) { continue; }
        $spanne = (float) $bilanz['minmax'][$raum]['max']
                - (float) $bilanz['minmax'][$raum]['min'];
        if ($spanne < 0.0) { continue; }
        if (!isset($daten[$raum]) || !is_array($daten[$raum])) { $daten[$raum] = array(); }
        $daten[$raum][] = array('d' => $bilanz['datum'],
                                'wh' => round((float) $wh, 1),
                                'dt' => round($spanne, 2));
        /* Ein Jahr reicht: was drei Winter alt ist, sagt ueber dieses Haus
         * nichts mehr, das nicht auch in den letzten 365 Tagen steht. */
        if (count($daten[$raum]) > 365) {
            $daten[$raum] = array_slice($daten[$raum], -365);
        }
    }
    fb_json_schreiben($p['lernen'], $daten, 0644);
}

/**
 * Die Aufheizkonstante eines Raumes aus den gesammelten Tagen.
 *
 * Ausgeglichen wird durch den URSPRUNG: ohne Waerme keine Erwaermung. Das
 * ist nicht nur physikalisch richtig, es spart auch den zweiten Parameter -
 * und mit zwei Parametern braucht man deutlich mehr Tage, bevor die Zahlen
 * etwas bedeuten.
 *
 * Rueckgabe: array(tage, kelvin_je_kwh, streuung, bestimmtheit).
 * tage = 0 heisst: nichts gesammelt.
 */
function fb_lernkurve($raum, $daten = null)
{
    /* $daten laesst sich uebergeben - dann fasst diese Funktion keine Datei
     * an. Nur so laesst sich im Selbsttest eine Zeile darueber schreiben,
     * und eine Rechnung ohne Pruefzeile ist eine Behauptung. */
    if ($daten === null) { $daten = fb_json_lesen(fb_paths()['lernen']); }
    $reihe = isset($daten[$raum]) && is_array($daten[$raum]) ? $daten[$raum] : array();
    $n = count($reihe);
    if ($n === 0) { return array(0, 0.0, 0.0, 0.0); }
    $sxy = 0.0; $sxx = 0.0; $syy = 0.0; $sy = 0.0;
    foreach ($reihe as $t) {
        $x = (float) $t['wh'] / 1000.0;      // kWh
        $y = (float) $t['dt'];               // Kelvin
        $sxy += $x * $y; $sxx += $x * $x; $syy += $y * $y; $sy += $y;
    }
    if ($sxx <= 0.0) { return array($n, 0.0, 0.0, 0.0); }
    $k = $sxy / $sxx;
    $rest = 0.0;
    foreach ($reihe as $t) {
        $x = (float) $t['wh'] / 1000.0;
        $rest += pow((float) $t['dt'] - $k * $x, 2);
    }
    $streuung = $n > 0 ? sqrt($rest / $n) : 0.0;
    $bestimmtheit = $syy > 0.0 ? max(0.0, 1.0 - $rest / $syy) : 0.0;
    return array($n, $k, $streuung, $bestimmtheit);
}

/* ==================================================================
 * Die Gegenprobe gegen die PV-Ertragsprognose
 * ================================================================== */

function fb_pv_ablegen($bilanz)
{
    if ((float) $bilanz['strahlung'] <= 0.0 || (float) $bilanz['pv'] <= 0.0) { return; }
    $p = fb_paths();
    /* C3: wie fb_lernen_ablegen(). */
    list($daten, $zustand) = fb_langzeit_lesen($p['pv']);
    if ($zustand === 'kaputt') { return false; }
    if (!isset($daten['tage']) || !is_array($daten['tage'])) { $daten['tage'] = array(); }
    $daten['tage'][] = array('d' => $bilanz['datum'],
                             's' => round((float) $bilanz['strahlung'], 1),
                             'p' => round((float) $bilanz['pv'], 1));
    if (count($daten['tage']) > 60) { $daten['tage'] = array_slice($daten['tage'], -60); }
    fb_json_schreiben($p['pv'], $daten, 0644);
}

/**
 * Laeuft die gemeldete Strahlung von der Ertragsprognose weg?
 *
 * DAS IST KEINE ZWEITE WETTERQUELLE. Der gerechnete Wert bleibt der
 * gemessene; hier wird nur verglichen. Weicht das Verhaeltnis der letzten
 * fuenf Tage deutlich von dem der Wochen davor ab, ist wahrscheinlich der
 * Strahlungsgeber verschmutzt, verschattet oder verstellt - und das merkt
 * man sonst erst, wenn im Sommer die Beschattung ausbleibt.
 *
 * Verglichen wird ueber den MEDIAN und nicht ueber den Mittelwert: ein
 * einzelner Tag mit Schnee auf dem Geber soll das Ergebnis nicht kippen.
 *
 * Rueckgabe: array(tage, abweichung, warnt, text).
 */
function fb_pv_pruefen($cfg, $daten = null)
{
    $leer = array('tage' => 0, 'abweichung' => 0, 'warnt' => 0, 'text' => '');
    if (empty($cfg['pv_gegenprobe'])) { return $leer; }
    /* Auch hier: uebergebbar, damit der Selbsttest sie fahren kann. */
    if ($daten === null) { $daten = fb_json_lesen(fb_paths()['pv']); }
    $tage = isset($daten['tage']) && is_array($daten['tage']) ? $daten['tage'] : array();
    $q = array();
    foreach ($tage as $t) {
        if ((float) $t['p'] <= 0.0) { continue; }
        $q[] = (float) $t['s'] / (float) $t['p'];
    }
    $n = count($q);
    $leer['tage'] = $n;
    if ($n < 10) { return $leer; }
    $jung = array_slice($q, -5);
    $alt  = array_slice($q, 0, $n - 5);
    $mj = fb_median($jung);
    $ma = fb_median($alt);
    if ($ma <= 0.0) { return $leer; }
    $abw = (int) round(($mj / $ma - 1.0) * 100.0);
    return array('tage' => $n, 'abweichung' => $abw,
                 'warnt' => (abs($abw) > (int) $cfg['pv_abweichung']) ? 1 : 0,
                 'text' => '');
}

/** Der Median einer Zahlenreihe. Bei gerader Anzahl das Mittel der beiden. */
function fb_median($reihe)
{
    $r = array_values($reihe);
    sort($r);
    $n = count($r);
    if ($n === 0) { return 0.0; }
    $m = (int) floor($n / 2);
    return ($n % 2) ? (float) $r[$m] : ((float) $r[$m - 1] + (float) $r[$m]) / 2.0;
}

/** Die Schluessel der Sprachansagen in der Hauptkonfiguration. */
function fb_ansage_schluessel()
{
    return array('tts', 'ansage_regeln', 'ansage_haken', 'meldung', 'ansage_token_herkunft', 'ansage_aus_datei', 'schaubild');
}

/** Die Vorgaben: nie gesetzt = ab Werk EIN. Ein gespeicherter Block bleibt, auch 'aus'. */
function fb_ansage_vorgaben()
{
    return array('tts' => ansage_werk_block(), 'ansage_regeln' => ansage_regeln_vorgaben(), 'ansage_haken' => array('beschatten' => 1, 'geber' => 1), 'meldung' => meld_vorgaben(fb_meld_haken_vorgabe(), fb_meld_haken_vorgabe()), 'ansage_token_herkunft' => array(), 'ansage_aus_datei' => 0, 'schaubild' => schaubild_vorgaben());
}

/** Der Satz, warum ein Schluessel der Sprachansagen nicht gilt (nie ein Wert); ohne Kennung des Moduls der allgemeine Satz. */
function fb_ansage_warum($k, $w)
{
    $g = '';
    if ($k === 'tts' && is_array($w)) { ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, fb_ansage_modi()); }
    if ($k === 'ansage_regeln' && is_array($w)) { ansage_regeln_wert($w, $g); }
    if ($g === '') { return fb_t('ANSAGEPLUGIN.M_FEHL'); }
    $t = ansage_kennung_text($g, fb_ansage_k());
    return strpos($t, $k . '.') === 0 ? $t : $k . ': ' . $t;
}

/** Wertpruefung fuer die Sprachansagen: null = nicht meine Schluessel, sonst tauglich ja/nein. */
function fb_ansage_wert($k, $w)
{
    if (!in_array((string) $k, fb_ansage_schluessel(), true)) { return null; }
    if ((string) $k === 'meldung') { return !meld_block_pruefen($w, fb_ansage_anlaesse()); }     // 0.12.41
    if ((string) $k === 'schaubild') { return !schaubild_block_pruefen($w); }
    $g = '';
    switch ((string) $k) {
        case 'tts':
            return is_array($w) && ansage_wert_pruefen($w, $g, fb_ansage_modi()) !== null;
        case 'ansage_regeln':
            return is_array($w) && ansage_regeln_wert($w, $g) !== null;
        case 'ansage_haken':
            if (!is_array($w)) { return false; }
            foreach ($w as $a => $v) {
                if (!array_key_exists($a, array('beschatten' => 1, 'geber' => 1)) || !in_array($v, array(0, 1, '0', '1'), true)) { return false; }
            }
            return true;
        case 'ansage_token_herkunft':
            return is_array($w);
        case 'ansage_aus_datei':
            return in_array($w, array(0, 1, '0', '1'), true);
    }
    return false;
}

/* 0.12.32: fb_ansage_fuer_sicherung() und fb_ansage_sicherung_vor() sind in die Beschreibung fuer das gemeinsame
 * Sicherungsmodul gewandert: nie ein Sprechtoken und nie der Herkunftsvermerk in der Datei (fb_sicherung_beschreibung(),
 * 'sichern' und 'nie_aus_datei'), der Block tts vor der Pruefung in fb_sicherung_vorbehandeln(), fehlende Ansage-Schluessel
 * behalten den geltenden Wert ('fehlt' => 'behalten'), Vermerk und Herkunft setzt der Handler fb_zurueck. */

/**
 * Die Hauptkonfiguration. Liegt eine ansage.json aus einer Probe vom 01.11., wird sie EINMAL uebernommen (Vermerk ansage_aus_datei) und bleibt liegen.
 */
function fb_ansage_cfg()
{
    $c = fb_config();
    if (empty($c['ansage_aus_datei'])) {
        $f = rtrim(fb_paths()['configdir'], '/') . '/ansage.json';
        if (is_file($f)) {
            /* Gleiche Bauart wie C2 (0.12.37): die einmalige Uebernahme unter der Sperre, mit zweitem Blick. */
            $fp = fb_config_sperre();
            $c = fb_config();
            if (empty($c['ansage_aus_datei'])) {
                $d = json_decode((string) @file_get_contents($f), true);
                if (is_array($d)) {
                    foreach (array('tts', 'ansage_regeln', 'ansage_haken', 'ansage_token_herkunft') as $k) {
                        if (array_key_exists($k, $d) && fb_ansage_wert($k, $d[$k]) === true) { $c[$k] = $d[$k]; }
                    }
                }
                $c['ansage_aus_datei'] = 1;
                fb_ansage_cfg_schreiben($c);
            }
            fb_config_freigeben($fp);
        }
    }
    return $c;
}

function fb_ansage_cfg_schreiben(array $cfg)
{
    return fb_config_speichern($cfg);
}

/** Die Ausgabearten dieser Linie. */
function fb_ansage_modi()
{
    return array_values(array_diff(ansage_modi(), array('audioserver')));
}

/** Der Block tts: gespeichert bleibt, auch 'aus'; ungueltig gilt als 'aus'. */
function fb_tts($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    return ansage_block_oder_aus(isset($cfg['tts']) ? $cfg['tts'] : ansage_werk_block(), fb_ansage_modi());
}

/** Der Kontext des Moduls. */
function fb_ansage_k()
{
    $d = fb_paths()['datadir'];
    return array(
        'port' => ansage_webport(ansage_lbhome() . '/config/system/general.json'),
        'home' => ansage_lbhome(),
        'kopf' => array('User-Agent: LoxBerry Fensterbilanz'),
        'ordner' => @is_dir($d) ? $d : '',
        't' => function ($s) { return fb_t($s); },
        'werk' => ansage_werk_modus(),
    );
}

/** Die Anlaesse: Name => Beschriftung. */
function fb_ansage_anlaesse()
{
    return array('beschatten' => fb_t('ANSAGEPLUGIN.L_BESCHATTEN'), 'geber' => fb_t('ANSAGEPLUGIN.L_GEBER'));
}

/** Ist der Haken dieses Anlasses gesetzt? Fehlt er, gilt die Vorgabe der Linie. */
/** 0.12.41: Will die Ansage ODER die Meldung an SignalBot diesen Anlass? So legt die Erkennung ihn fuer beide Wege hin;
 * fb_ansage_senden() trennt sie wieder (fb_meld_nur_ansage()). */
function fb_ansage_anlass_an($a, $cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    return fb_ansage_anlass_sprache($a, $cfg) || meld_anlass_an(fb_meld_block($cfg), (string) $a);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? (bis 0.12.41 hiess das fb_ansage_anlass_an()) */
function fb_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $h = (isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken'])) ? $cfg['ansage_haken'] : array();
    $v = array('beschatten' => 1, 'geber' => 1);
    return !empty(array_key_exists($a, $h) ? $h[$a] : (isset($v[$a]) ? $v[$a] : 0));
}

/** Die Eingaben nach einer Beanstandung bis zur naechsten Seite aufheben, nie ein Sprechtoken. */
function fb_ansage_eingaben($setzen = null)
{
    $f = fb_paths()['datadir'] . '/ansage_eingaben.json';
    if (is_array($setzen)) {
        /* 0.12.37 (fremder Pruefer C4): ueber fb_json_schreiben() - Nebendatei, 0600 VOR dem Inhalt, rename. Bis
         * 0.12.36 entstand die Datei mit den Rechten der umask, bekam 0600 erst danach und wurde an Ort und Stelle
         * ueberschrieben. */
        fb_json_schreiben($f, $setzen, 0600);
        return $setzen;
    }
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($d) && $d) { fb_json_schreiben($f, new stdClass(), 0600); return $d; }
    return array();
}

/** Das Formular lesen und speichern: array(gelungen, Fehlertexte, Hinweise).
 *  0.12.37 (fremder Pruefer C2): unter fb_config_sperre() wie alle uebrigen Speicher-Handler. Bis 0.12.36 las und
 *  schrieb dieser Weg die Konfiguration ohne Sperre; speicherte ein zweites Formular zugleich, ging eine der beiden
 *  Aenderungen verloren (gemessen, Pruefung-Beschattung_Fensterbilanz-0.12.37, Zeile C2b). */
function fb_ansage_post(array $post)
{
    $fp = fb_config_sperre();
    $r = fb_ansage_post_innen($post);
    fb_config_freigeben($fp);
    return $r;
}

function fb_ansage_post_innen(array $post)
{
    $cfg = fb_ansage_cfg();
    $k = fb_ansage_k();
    $m = array();
    $b = array();
    $h = array();
    $neu = ansage_formular_lesen($post, fb_tts($cfg), $m, $b, array('modi' => fb_ansage_modi(), 'ziele' => true, 'token_vor_ort' => true, 'aus_gewinnt' => true), $k, $h);
    list($r, $hk) = ansage_regeln_formular($post, fb_ansage_regeln($cfg), fb_ansage_anlaesse(), $m, $b, $k);
    // 0.12.41: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das ganze Formular an, wie die Regeln)
    $meld = meld_formular_lesen($post, array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, fb_ansage_anlaesse(), $m, $b, fb_meld_k(), fb_meld_haken_vorgabe());
    if ($m) {
        $t = array();
        foreach ($m as $x) { $t[] = $x['text']; }
        $e = array('_bean' => array_values($b));
        foreach ($post as $n => $w) {
            if (strncmp((string) $n, 'tts_', 4) === 0 || strncmp((string) $n, 'ansage_', 7) === 0 || strncmp((string) $n, 'meld_', 5) === 0) {
                if ((string) $n !== 'tts_alexa_token' && (string) $n !== 'tts_google_token') { $e[$n] = $w; }
            }
        }
        fb_ansage_eingaben($e);
        return array(false, $t, array());
    }
    $cfg['tts'] = $neu;
    // 0.12.25: ein eingetipptes oder geloeschtes Sprechtoken ist nicht mehr vom Nachbarn; bis 0.12.24 ueberschrieb es der naechste Abgleich.
    $cfg['ansage_token_herkunft'] = ansage_token_herkunft_formular($post, isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array());
    $cfg['ansage_regeln'] = $r;
    $cfg['ansage_haken'] = $hk;
    $cfg['meldung'] = $meld;
    $t = array();
    foreach ($h as $x) { $t[] = $x['text']; }
    return array(fb_ansage_cfg_schreiben($cfg), array(), $t);
}

/** Der Abschnitt im Reiter Einstellungen, eigenes Formular. $felder: die versteckten Felder (Formularmerkmal, Reiter). Nach einer Beanstandung traegt er das Eingetippte. */
function fb_ansage_form_html($felder)
{
    $cfg = fb_ansage_cfg();
    $k = fb_ansage_k();
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $ein = fb_ansage_eingaben();
    $bean = isset($ein['_bean']) && is_array($ein['_bean']) ? $ein['_bean'] : array();
    $h = array(
        'w' => function ($n, $g) use ($ein) { return (isset($ein[$n]) && is_string($ein[$n])) ? $ein[$n] : $g; },
        'm' => function ($n) use ($bean) { return in_array($n, $bean, true) ? ' class="sm-beanstandet"' : ''; },
        'c' => function ($n, $g) use ($ein) { return $ein ? !empty($ein[$n]) : (bool) $g; },
    );
    $o = array();
    $o[] = '<h2>' . $e(fb_t('ANSAGEPLUGIN.H')) . '</h2>';
    $o[] = '<form action="index.php" method="post" autocomplete="off">' . $felder;
    $o[] = ansage_formular_html(fb_tts($cfg), $h + array('modi' => fb_ansage_modi(), 'ziele' => true, 'ziele_post' => isset($ein['tts_ziel_art']) ? $ein : null), $k);
    $o[] = ansage_regeln_html(fb_ansage_regeln($cfg), isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken']) ? $cfg['ansage_haken'] : array('beschatten' => 1, 'geber' => 1), fb_ansage_anlaesse(), $h + array('token_vor_ort' => true), $k);
    // 0.12.41: Statusmeldungen an SignalBot (gemeinsames Modul meldung.php), im selben Formular
    $o[] = '<h3>' . $e(fb_t('SIGNALMELDUNG.TITEL')) . '</h3>';
    $o[] = meld_formular_html(fb_meld_block($cfg), fb_ansage_anlaesse(), $h, fb_meld_k());
    list(, $meld_lage) = meld_pruefzeile(fb_meld_block($cfg), fb_meld_bean($cfg), fb_meld_k());
    $o[] = '<div class="sm-hilfe">' . $e(fb_t('SIGNALMELDUNG.F_TEST') . ' ' . $meld_lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_speichern" value="1">' . $e(fb_t('ANSAGEPLUGIN.K_SPEICHERN')) . '</button>';
    $o[] = '<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1">' . $e(fb_t('ANSAGEPLUGIN.K_TEST')) . '</button></div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">' . $e(fb_t('SIGNALMELDUNG.K_TEST')) . '</button></div>';     // 0.12.41
    $o[] = '</form>';
    $o[] = fb_ansage_lage_html($cfg);
    return implode("\n", $o) . "\n";
}

/** Die Testansage (der Knopf spricht immer). Rueckgabe: array(gesendet, Grund). */
function fb_ansage_test()
{
    $k = fb_ansage_k();
    fb_ansage_token_pflegen();
    $r = ansage_testansage(fb_ansage_vor_ort(), $k);
    fb_log('Testansage: ' . ansage_kurz($r));
    return array($r['stand'] === 1, $r['stand'] === 1 ? '' : ansage_kennung_text($r['kennung'], $k));
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (0.12.22, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('FB_ANSAGE_HOECHSTALTER')) { define('FB_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function fb_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function fb_ansage_warte($fn)
{
    $d = fb_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function fb_ansage_legen(array $l, $jetzt = null, $starten = true)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    fb_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    return $starten ? fb_ansage_sender_starten() : 'hingelegt';
}

/** 0.12.37 (C1): den Sender abgekoppelt starten (wartet auf nichts). Rueckgabe gestartet | kein_start. */
function fb_ansage_sender_starten()
{
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; fb_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** 0.12.37 (C1): liegt etwas in der Warteliste, den Sender anstossen - aus dem Takt, auch wenn er selbst nicht rechnet.
 *  Ohne Warteliste wird keine angelegt. Rueckgabe nichts | gestartet | kein_start. */
function fb_ansage_anstossen()
{
    if (!is_file(fb_paths()['datadir'] . '/ansage_warte.json')) { return 'nichts'; }
    $n = fb_ansage_warte(function ($alt) { return array($alt, count($alt)); });
    return ((int) $n > 0) ? fb_ansage_sender_starten() : 'nichts';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function fb_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    list($neu, $her2, $g) = ansage_token_abgleich(fb_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), fb_ansage_k());
    if (!$g) { return false; }
    /* 0.12.37 (fremder Pruefer C2): Lesen, Abgleich und Schreiben unter fb_config_sperre(). Bis 0.12.36 wurde ohne
     * Sperre neu gelesen und das Ergebnis des ersten Abgleichs daraufgeschrieben. */
    $fp = fb_config_sperre();
    $cfg = fb_ansage_cfg();
    list($neu, $her2, $g) = ansage_token_abgleich(fb_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), fb_ansage_k());
    if (!$g) { fb_config_freigeben($fp); return false; }
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    $ok = fb_ansage_cfg_schreiben($cfg);
    fb_config_freigeben($fp);
    if (!$ok) { return false; }
    fb_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function fb_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(fb_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), fb_ansage_k()), fb_ansage_regeln($cfg), fb_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function fb_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $t = fb_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(fb_ansage_vor_ort($cfg), fb_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function fb_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $k = fb_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(fb_tts($cfg), fb_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function fb_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function fb_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = fb_ansage_cfg();
    $k = fb_ansage_k();
    $t = $tts === null ? fb_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, fb_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function fb_ansage_senden($jetzt = null, $noch = 20)
{
    $d = fb_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = fb_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= FB_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = fb_ansage_cfg();
        fb_ansage_token_pflegen($conf);
        $conf = fb_ansage_cfg();
        fb_meld_senden($frisch, $conf);     // 0.12.41: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = fb_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, fb_tts($conf), fb_ansage_regeln($conf), fb_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { fb_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            fb_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && fb_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { fb_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/**
 * Aus bin/fb_lauf.php nach einem gerechneten Lauf: die Flanken. Der Merker haelt je Fenster den letzten Stand und die PV-Warnung. Der erste Lauf ohne Merker spricht nicht
 * (sonst kaeme nach jedem Update alles auf einmal). Ohne Aussage (keine_daten) bleibt der Merker desselben Tages stehen. Endet ein Anlass, bevor er
 * gesendet ist, faellt er aus der Warteliste. Wechselt nur, was die Ansage betrifft; Stellung und Rueckwerte bleiben unberuehrt. Rueckgabe: Zahl der hingelegten Anlaesse.
 */
function fb_ansage_takt($stand, $jetzt = null, $anstossen = true)
{
    if (!is_array($stand) || !isset($stand['fenster']) || !is_array($stand['fenster'])) { return 0; }
    /* 0.12.37 (fremder Pruefer C1): fb_lauf() ruft das nach JEDER Rechnung. $anstossen = false kommt aus dem Endpunkt
     * und der Befehlsbruecke (fb_lauf(.., false)): nur lesen (fb_config(false)), Flanken merken, Anlaesse in die
     * Warteliste legen - kein Sprechtoken pflegen, kein Sender, nichts nach config/. Den Sender stoesst der naechste
     * Takt an (fb_ansage_anstossen() in bin/fb_lauf.php). */
    $cfg = $anstossen ? fb_ansage_cfg() : fb_config(false);
    $f = fb_paths()['datadir'] . '/ansage_flanken.json';
    $alt = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $erstes = !is_array($alt);
    $alt = $erstes ? array() : $alt;
    $tag = date('Y-m-d', $jetzt === null ? time() : (int) $jetzt);
    $heute = !isset($alt['tag']) || $alt['tag'] === $tag;
    $neu = array('fenster' => array(), 'pv' => 0, 'tag' => $tag);
    $l = array();
    $weg = array();
    foreach ($stand['fenster'] as $nr => $e) {
        $war = $heute && !empty($alt['fenster'][(string) $nr]);
        if (is_array($e) && isset($e['grund']) && $e['grund'] === 'keine_daten') {
            $neu['fenster'][(string) $nr] = $war ? 1 : 0;
            continue;
        }
        $b = (is_array($e) && !empty($e['beschatten'])) ? 1 : 0;
        $neu['fenster'][(string) $nr] = $b;
        if ($war && $b === 0) { $weg[] = 'beschatten|' . $nr; }
        if (!$erstes && $b === 1 && !$war && fb_ansage_anlass_an('beschatten', $cfg)) {
            $n = (is_array($e) && isset($e['kuerzel']) && (string) $e['kuerzel'] !== '') ? (string) $e['kuerzel'] : (string) $nr;
            $l[] = array('schluessel' => 'beschatten|' . $nr, 'text' => sprintf(fb_t('ANSAGEPLUGIN.SATZ_BESCHATTEN'), $n));
        }
    }
    $main = $anstossen ? fb_config() : fb_config(false);
    if (!empty($main['pv_gegenprobe'])) {
        $pv = fb_pv_pruefen($main);
        $neu['pv'] = $pv['tage'] < 10 ? (empty($alt['pv']) ? 0 : 1) : (empty($pv['warnt']) ? 0 : 1);
        if (!$erstes && $neu['pv'] === 1 && empty($alt['pv']) && fb_ansage_anlass_an('geber', $cfg)) {
            $l[] = array('schluessel' => 'geber', 'text' => fb_t('ANSAGEPLUGIN.SATZ_GEBER'));
        }
    }
    if ($neu['pv'] === 0 && !empty($alt['pv'])) { $weg[] = 'geber'; }
    @file_put_contents($f, (string) json_encode($neu));
    if ($weg && is_file(fb_paths()['datadir'] . '/ansage_warte.json')) {
        fb_ansage_warte(function ($w) use ($weg) {
            return array(array_values(array_filter($w, function ($x) use ($weg) {
                return !(is_array($x) && isset($x['schluessel']) && in_array($x['schluessel'], $weg, true));
            })), null);
        });
    }
    if ($l) {
        if ($anstossen) {
            fb_ansage_token_pflegen($cfg);
            fb_ansage_legen($l, $jetzt);
        } else {
            fb_ansage_legen($l, $jetzt, false);
        }
    }
    return count($l);
}

/* ==================================================================
 * 0.12.37 (Erweiterung E1, ab Werk aus): die PV-Prognose aus haus/pv
 *
 * Anbieter ist Weatherdata (ab 0.9.10, Haken haus_pv_ein, Regeln/07): haus/pv/jetzt_w, haus/pv/kwp und haus/pv/datum
 * retained, haus/pv/ok und haus/pv/zaehler/weatherdata jede Minute, nie retained. Ein Abnehmer verwendet die Werte
 * nur bei live empfangenem Zaehler, ok = 1 und datum = heute. Gelesen wird von einem abgekoppelten Leser
 * (bin/fb_lauf.php --haus-lesen, eigene Sperre haus_pv.lock, bis 65 s am Broker), den der Takt alle fuenf Minuten
 * anstoesst und auf den er nie wartet - Bauart des abgekoppelten Lesers im Abfahrts-Assistenten (1.6.32). Abgelegt
 * wird in <Daten>/haus_pv.json; die Tagesbilanz liest von dort (fb_haus_pv_wert()). Unter haus/ schreibt die
 * Fensterbilanz dafuer nichts.
 * ================================================================== */

/** Die Datei des Lesers. */
function fb_haus_pv_datei() { return fb_paths()['datadir'] . '/haus_pv.json'; }

/** Die gelesenen Themen. */
function fb_haus_pv_themen()
{
    return array('haus/pv/jetzt_w', 'haus/pv/kwp', 'haus/pv/datum', 'haus/pv/ok', 'haus/pv/zaehler/weatherdata');
}

/**
 * Eine kurze Lesesitzung am Broker: abonniert $themen (QoS 0) und wartet, bis jedes Thema aus $warten einmal LIVE (ohne
 * Retain-Merkmal) kam, hoechstens $fenster Sekunden. Anmeldung wie fb_mqtt_behalten_liste() (Brokeruser/Brokerpass aus
 * general.json, nur im CONNECT-Paket, nie in einem Protokoll). Rueckgabe array('lage' => ok | kein_broker | abgelehnt |
 * unvollstaendig, 'werte' => Thema => letzter Wert, 'live' => Thema => letzter live empfangener Wert).
 */
function fb_haus_sitzung_lesen(array $themen, array $warten, $fenster)
{
    $aus = array('lage' => 'kein_broker', 'werte' => array(), 'live' => array());
    $p = fb_paths();
    if ($p['home'] === '' || !$themen) { return $aus; }
    $gen = fb_json_lesen($p['home'] . '/config/system/general.json');
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $aus; }
    $hol = function ($k) use ($m) { return (isset($m[$k]) && is_scalar($m[$k])) ? (string) $m[$k] : ''; };
    $host = trim($hol('Brokerhost'));
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $hol('Brokerport');
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = $hol('Brokeruser');
    $kennwort = $hol('Brokerpass');
    $errno = 0;
    $errstr = '';
    $s = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 3);
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);
    $ende = microtime(true) + max(1.0, (float) $fenster);
    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    /* Genau $n Bytes oder null (Verbindungsende, Frist). $erstes: kommt beim ersten Byte nichts, false. */
    $lies = function ($n, $erstes = false) use ($s, &$ende) {
        $d = '';
        $bis = min($ende, microtime(true) + 5.0);
        while (strlen($d) < $n) {
            if (microtime(true) >= $bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                if (feof($s)) { return null; }
                if ($erstes && $d === '') { return false; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    $paket = function () use ($lies) {
        $k = $lies(1, true);
        if ($k === false || $k === null) { return $k; }
        $n = 0;
        $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };
    $flags = 0x02;
    $nutz = $zk('fbhaus' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 120);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    $aus['lage'] = 'abgelehnt';
    if (@fwrite($s, chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz) !== false) {
        $ack = false;
        while ($ack === false && microtime(true) < $ende) { $ack = $paket(); }
        if (is_array($ack) && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach ($themen as $t) { $sub .= $zk((string) $t) . chr(0); }
            @fwrite($s, chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $fertig = false;
            while (!$fertig && microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }
                if ($pk === false) { continue; }
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    $rc = (string) substr($pk[1], 2);
                    $nein = strlen($rc) !== count($themen);
                    for ($i = 0; $i < strlen($rc); $i++) { if (ord($rc[$i]) >= 0x80) { $nein = true; } }
                    if ($nein) { break; }
                    $bestaetigt = true;
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = (string) substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    $aus['werte'][$t] = $wert;
                    if (!($pk[0] & 1)) { $aus['live'][$t] = $wert; }
                    $fertig = true;
                    foreach ($warten as $w) { if (!array_key_exists($w, $aus['live'])) { $fertig = false; } }
                }
            }
            $aus['lage'] = !$bestaetigt ? 'abgelehnt' : ($fertig ? 'ok' : 'unvollstaendig');
        }
        @fwrite($s, chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/** Rein: aus einer Sitzung die Lage und den Wert (Watt je kWp). Lage ok | schweigt | ohne_prognose | datum | ungueltig
 *  | kein_broker | abgelehnt. */
function fb_haus_pv_auswerten(array $erg, $jetzt)
{
    $r = array('lage' => '', 'wert' => null, 'jetzt_w' => null, 'kwp' => null);
    $w = isset($erg['werte']) && is_array($erg['werte']) ? $erg['werte'] : array();
    $l = isset($erg['live']) && is_array($erg['live']) ? $erg['live'] : array();
    $lage = isset($erg['lage']) ? (string) $erg['lage'] : '';
    if ($lage === 'kein_broker' || $lage === 'abgelehnt') { $r['lage'] = $lage; return $r; }
    if (!array_key_exists('haus/pv/zaehler/weatherdata', $l)) { $r['lage'] = 'schweigt'; return $r; }
    if (!array_key_exists('haus/pv/ok', $l) || trim((string) $l['haus/pv/ok']) !== '1') { $r['lage'] = 'ohne_prognose'; return $r; }
    if (!isset($w['haus/pv/datum']) || trim((string) $w['haus/pv/datum']) !== date('Ymd', (int) $jetzt)) {
        $r['lage'] = 'datum';
        return $r;
    }
    $jw = isset($w['haus/pv/jetzt_w']) ? trim((string) $w['haus/pv/jetzt_w']) : '';
    $kp = isset($w['haus/pv/kwp']) ? trim((string) $w['haus/pv/kwp']) : '';
    if (!preg_match('/^\d+(\.\d+)?\z/', $jw) || !preg_match('/^\d+(\.\d+)?\z/', $kp) || (float) $kp <= 0.0
        || (float) $jw / (float) $kp > 1600.0) {
        $r['lage'] = 'ungueltig';
        return $r;
    }
    return array('lage' => 'ok', 'wert' => round((float) $jw / (float) $kp, 1), 'jetzt_w' => (float) $jw, 'kwp' => (float) $kp);
}

/** Der abgekoppelte Leser selbst (bin/fb_lauf.php --haus-lesen): eigene Sperre, sonst still beenden. Rueckgabe laeuft |
 *  aus | Lage. */
function fb_haus_pv_leser_lauf($fenster = 65)
{
    $p = fb_paths();
    if (!is_dir($p['datadir'])) { return 'aus'; }
    $fh = @fopen($p['datadir'] . '/haus_pv.lock', 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) {
        if ($fh !== false) { fclose($fh); }
        return 'laeuft';
    }
    $cfg = fb_config(false);
    $lage = 'aus';
    if (!empty($cfg['pv_haus_ein']) && !empty($cfg['pv_gegenprobe'])) {
        $erg = fb_haus_sitzung_lesen(fb_haus_pv_themen(), array('haus/pv/zaehler/weatherdata', 'haus/pv/ok'), $fenster);
        $jetzt = time();
        $r = fb_haus_pv_auswerten($erg, $jetzt);
        $cfg = fb_config(false);     // bis zu 65 s spaeter: ein inzwischen abgeschalteter Haken gilt
        if (!empty($cfg['pv_haus_ein']) && !empty($cfg['pv_gegenprobe'])) {
            fb_json_schreiben(fb_haus_pv_datei(), array('zeit' => $jetzt, 'lage' => $r['lage'], 'wert' => $r['wert'],
                'jetzt_w' => $r['jetzt_w'], 'kwp' => $r['kwp']), 0644);
            fb_log_wenn_neu('haus_pv', 'Haus-Thema haus/pv: ' . $r['lage']
                . ($r['lage'] === 'ok' ? ' - die Gegenprobe rechnet mit der PV-Prognose aus haus/pv.'
                                       : ' - die Gegenprobe zaehlt keine PV-Prognose, bis wieder eine gueltige kommt.'));
            $lage = $r['lage'];
        }
    }
    if ($lage === 'aus' && is_file(fb_haus_pv_datei())) { @unlink(fb_haus_pv_datei()); }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $lage;
}

/** Aus dem Takt: hoechstens einen Leser abgekoppelt starten, nie darauf warten. Rueckgabe aus | laeuft | gestartet |
 *  kein_start. Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2 (wie fb_ansage_sender_starten()). */
function fb_haus_pv_leser_starten()
{
    $cfg = fb_config(false);
    $p = fb_paths();
    if (empty($cfg['pv_haus_ein']) || empty($cfg['pv_gegenprobe'])) {
        if (is_file(fb_haus_pv_datei())) { @unlink(fb_haus_pv_datei()); }
        return 'aus';
    }
    if (!is_dir($p['datadir'])) { return 'kein_start'; }
    $fh = @fopen($p['datadir'] . '/haus_pv.lock', 'c');
    if ($fh === false) { return 'kein_start'; }
    if (!flock($fh, LOCK_EX | LOCK_NB)) { fclose($fh); return 'laeuft'; }
    flock($fh, LOCK_UN);
    fclose($fh);
    $skript = $p['bindir'] . '/fb_lauf.php';
    if (!is_file($skript)) { $skript = dirname(dirname(__DIR__)) . '/bin/fb_lauf.php'; }
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' ' . escapeshellarg($skript) . ' --haus-lesen';
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Der Wert fuer die Tagesbilanz: Watt je kWp aus der letzten gueltigen Lesung, hoechstens $hoechstalter alt; sonst null. */
function fb_haus_pv_wert($hoechstalter, $jetzt)
{
    $d = fb_json_lesen(fb_haus_pv_datei());
    if (!is_array($d) || !isset($d['lage'], $d['zeit'], $d['wert']) || $d['lage'] !== 'ok' || !is_numeric($d['wert'])) {
        return null;
    }
    $alter = (int) $jetzt - (int) $d['zeit'];
    if ($alter < -300 || $alter > (int) $hoechstalter) { return null; }
    return (float) $d['wert'];
}

/** Die Warnung ins Protokoll - hoechstens einmal, solange sie gleich bleibt. */
function fb_pv_warnen($cfg)
{
    if (empty($cfg['pv_gegenprobe'])) { return; }
    $pv = fb_pv_pruefen($cfg);
    if ($pv['tage'] < 10) { return; }
    if (!$pv['warnt']) {
        fb_log_wenn_neu('pv', sprintf('Gegenprobe gegen die Ertragsprognose: %d Prozent '
            . 'Abweichung ueber %d Tage - unauffaellig.', $pv['abweichung'], $pv['tage']));
        return;
    }
    fb_log_wenn_neu('pv', sprintf('Die gemeldete Strahlung weicht seit fuenf Tagen um %d '
        . 'Prozent von der Ertragsprognose ab (%d Tage im Vergleich). Das ist keine '
        . 'Aussage ueber das Wetter, sondern ueber den Geber: verschmutzt, verschattet '
        . 'oder verstellt. Gerechnet wird unveraendert mit dem gemessenen Wert.',
        $pv['abweichung'], $pv['tage']));
}

/* ==================================================================
 * Der Tagesbericht
 * ================================================================== */

/**
 * Einmal am Abend eine Zeile, die den Tag zusammenfasst.
 *
 * Sie kostet nichts und aendert nichts - und sie ist das Einzige, woran
 * sich ueber Wochen ablesen laesst, ob Tagesgrenze und Gewichte passen,
 * ohne dass jemand eine Statistik aufschlaegt.
 *
 * Geschrieben wird HOECHSTENS EINMAL je Tag; der Merker steht in der
 * Tagesbilanz und wird beim Tageswechsel mit zurueckgesetzt.
 */
function fb_tagesbericht($cfg, &$bilanz, $stand, $jetzt)
{
    if (empty($cfg['bericht_ein'])) { return false; }
    $heute = date('Y-m-d', (int) $jetzt);
    if ((string) $bilanz['bericht'] === $heute) { return false; }
    if ((int) date('G', (int) $jetzt) < (int) $cfg['bericht_stunde']) { return false; }

    $text = fb_bericht_text($cfg, $bilanz, $stand);
    fb_log($text);
    $bilanz['bericht'] = $heute;
    $bilanz['letzter_bericht'] = $text;
    fb_json_schreiben(fb_paths()['bilanz'], $bilanz, 0644);
    fb_mqtt_text($cfg, 'bericht', $text);
    return true;
}

/** Den Berichtstext bauen - getrennt, damit der Reiter Test ihn zeigen kann. */
function fb_bericht_text($cfg, $bilanz, $stand)
{
    $wh = array_sum(isset($bilanz['fenster']) ? $bilanz['fenster'] : array());
    $laengste = array('nr' => '', 's' => 0);
    foreach ((isset($bilanz['zu_s']) ? $bilanz['zu_s'] : array()) as $nr => $sek) {
        if ((int) $sek > $laengste['s']) { $laengste = array('nr' => $nr, 's' => (int) $sek); }
    }
    $spitze = array('nr' => '', 'w' => 0, 't' => 0);
    foreach ((isset($bilanz['spitze']) ? $bilanz['spitze'] : array()) as $nr => $sp) {
        if ((int) $sp['w'] > $spitze['w']) {
            $spitze = array('nr' => $nr, 'w' => (int) $sp['w'], 't' => (int) $sp['t']);
        }
    }
    $name = function ($nr) use ($stand) {
        return isset($stand['fenster'][(string) $nr])
            ? $stand['fenster'][(string) $nr]['kuerzel'] : ('#' . $nr);
    };
    /* O16 (Durchgang 30.09.2026): aus der Sprachdatei (FB_SATZ.B_*), nicht
     * mehr deutsch in Umschrift im Quelltext. */
    $t = sprintf(fb_t('FB_SATZ.B_KOPF'),
                 (string) $bilanz['datum'], $wh / 1000.0,
                 isset($stand['anzahl']) ? (int) $stand['anzahl'] : 0);
    $zu = 0;
    foreach ((isset($bilanz['zu_s']) ? $bilanz['zu_s'] : array()) as $sek) {
        if ((int) $sek > 0) { $zu++; }
    }
    $t .= ' ' . sprintf(fb_t('FB_SATZ.B_BESCHATTET'), $zu);
    if ($laengste['s'] > 0) {
        $t .= ' ' . sprintf(fb_t('FB_SATZ.B_LAENGSTE'),
                      $name($laengste['nr']), (int) floor($laengste['s'] / 3600),
                      (int) floor(($laengste['s'] % 3600) / 60));
    }
    if ($spitze['w'] > 0) {
        $t .= ' ' . sprintf(fb_t('FB_SATZ.B_SPITZE'),
                      $name($spitze['nr']), $spitze['w'], date('H:i', $spitze['t']));
    }
    if ((float) $bilanz['strahlung'] > 0.0) {
        $t .= ' ' . sprintf(fb_t('FB_SATZ.B_STRAHLUNG'),
                      (float) $bilanz['strahlung'] / 1000.0);
    }
    return $t;
}

/* ==================================================================
 * Die Fensterliste aus einer Loxone-Projektdatei
 * ================================================================== */

/**
 * Alle AutoJalousie-Bausteine einer Projektdatei heraussuchen.
 *
 * Gemessen am 23.08.2026 an der Projektdatei dieser Anlage: die Datei ist
 * reines UTF-8-XML mit BOM und CRLF, und die Ausrichtung steht als
 *
 *     <C Type="AutoJalousie" Title="Rollladen EG Kueche Fenster" ...>
 *         <Co K="Dir" Def="106" .../>
 *         <Co K="DirTol" Def="90" .../>
 *
 * WARUM NICHT MIT simplexml: die Datei ist mehrere Megabyte gross und
 * enthaelt zehntausende Objekte; ein DOM davon kostet ein Vielfaches an
 * Arbeitsspeicher, und der LoxBerry ist ein kleiner Rechner. Gesucht wird
 * deshalb ueber die Bausteingrenzen, aber MIT Tiefenzaehlung - ein
 * AutoJalousie enthaelt eigene Kindelemente, und ein naives Fenster von
 * n Zeichen faende die Parameter des naechsten Bausteins mit.
 *
 * Rueckgabe: array(liste, fehler). Ein Baustein ohne ablesbares Dir kommt
 * MIT dem Vermerk in die Fehlerliste und nicht mit einer geratenen Zahl in
 * die Liste.
 *
 * SEIT 0.12.28 DREI TYPEN (Issue 1 an timanders22/LoxBerry-Plugin-
 * Beschattung_Fensterbilanz, Auszuege aus einer echten Projektdatei):
 *
 *     AutoJalousie   "Automatikbeschattung"            Dir, DirTol
 *     Jalousiemotor  "Automatikbeschattung Integriert" Dir, DirTol
 *     ShadeRoof      "Dachfenster Beschattung"         Dir, DirTol1, Tilt
 *
 * Die Bausteine werden in der Reihenfolge ihres Vorkommens in der Datei
 * gelesen, mit derselben Tiefenzaehlung. Die Toleranz (Loxone: Dts,
 * "Richtungstoleranz bei Sonneneintritt") wird nur angezeigt und nicht
 * gerechnet; DirTol2 (Dte, Sonnenaustritt) liest das Plugin deshalb bei
 * keinem der drei Typen. Tilt ist laut Loxone-Dokumentation der
 * "Dachfenster Beschattung" (Parameter Pi) die Dach- oder Fensterneigung,
 * 0 = horizontal, 90 = vertikal, 0...90, Vorgabe 30 - also dieselbe
 * Zaehlung wie das Feld neigung dieses Plugins.
 *
 * Ein AutoJalousie ergibt genau den Eintrag wie bis 0.12.27 (drei Felder).
 * Nur die beiden neuen Typen tragen ein viertes Feld mit 'typ' und beim
 * ShadeRoof 'neigung' (null, wenn nicht ablesbar) samt 'neigung_hinweis'.
 */
function fb_projekt_lesen($inhalt)
{
    $roh = array();
    $fehler = array();
    $inhalt = (string) $inhalt;
    /* Der Schluessel KEIN_AUTOJALOUSIE bleibt: er heisst seit 0.12.28 "keiner
     * der drei Typen". */
    if (strpos($inhalt, '<C Type="AutoJalousie"') === false
        && strpos($inhalt, '<C Type="Jalousiemotor"') === false
        && strpos($inhalt, '<C Type="ShadeRoof"') === false) {
        return array(array(), array('KEIN_AUTOJALOUSIE'));
    }
    $laenge = strlen($inhalt);
    preg_match_all('/<C Type="(AutoJalousie|Jalousiemotor|ShadeRoof)"/', $inhalt,
                   $anfaenge, PREG_OFFSET_CAPTURE);
    foreach ($anfaenge[0] as $nr => $anfang) {
        $start = (int) $anfang[1];
        $typ = (string) $anfaenge[1][$nr][0];
        /* Das Ende des Bausteins ueber Tiefenzaehlung finden. */
        $i = $start;
        $tiefe = 0;
        $ende = -1;
        while ($i < $laenge) {
            $auf = strpos($inhalt, '<C ', $i);
            $zu  = strpos($inhalt, '</C>', $i);
            if ($zu === false) { break; }
            if ($auf !== false && $auf < $zu) {
                $tagende = strpos($inhalt, '>', $auf);
                if ($tagende === false) { break; }
                /* Ein selbstschliessendes <C .../> zaehlt nicht mit. */
                if ($inhalt[$tagende - 1] !== '/') { $tiefe++; }
                $i = $tagende + 1;
                continue;
            }
            $tiefe--;
            $i = $zu + 4;
            if ($tiefe <= 0) { $ende = $zu; break; }
        }
        if ($ende < 0) { $fehler[] = 'BAUSTEIN_UNVOLLSTAENDIG'; continue; }
        $blk = substr($inhalt, $start, $ende - $start);

        $titel = '';
        if (preg_match('/\sTitle="([^"]*)"/', substr($blk, 0, 600), $m)) {
            $titel = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        if ($titel === '' && preg_match('/\sDesc="([^"]*)"/', substr($blk, 0, 600), $m)) {
            $titel = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
        }
        $dir = null; $dirtol = null;
        if (preg_match('/<Co\s[^>]*K="Dir"[^>]*\sDef="(-?\d+(?:\.\d+)?)"/', $blk, $m)) {
            $dir = (int) round((float) $m[1]);
        }
        /* Beim ShadeRoof heisst die Toleranz bei Sonneneintritt DirTol1. */
        $k_tol = ($typ === 'ShadeRoof') ? 'DirTol1' : 'DirTol';
        if (preg_match('/<Co\s[^>]*K="' . $k_tol . '"[^>]*\sDef="(-?\d+(?:\.\d+)?)"/', $blk, $m)) {
            $dirtol = (int) round((float) $m[1]);
        }
        /* Ein Baustein, dessen Dir an einem Eingang haengt statt an einer
         * Konstanten, hat hier keine ablesbare Zahl. Er wird mit null
         * weitergereicht und in fb_projekt_liste_bauen() GEMELDET - eine
         * erfundene 180 saehe aus wie eine abgelesene. */
        if ($typ === 'AutoJalousie') {
            $roh[] = array($titel, $dir, $dirtol);
            continue;
        }
        $tilt_roh = null;
        if ($typ === 'ShadeRoof'
            && preg_match('/<Co\s[^>]*K="Tilt"[^>]*\sDef="(-?\d+(?:\.\d+)?)"/', $blk, $m)) {
            $tilt_roh = (string) $m[1];
        }
        $roh[] = array($titel, $dir, $dirtol, fb_projekt_zusatz($typ, $tilt_roh));
    }
    return fb_projekt_liste_bauen($roh, $fehler);
}

/**
 * Das vierte Feld eines Jalousiemotor- oder ShadeRoof-Eintrags (0.12.28).
 *
 * EINE Stelle fuer BEIDE Wege - Projektdatei und eingefuegter Auszug -,
 * damit dasselbe Dachfenster auf beiden Wegen dieselbe Neigung bekommt.
 *
 * Die Neigung wird GELESEN oder GEMELDET, nicht geraten: fehlt Tilt (ohne
 * Def haengt der Parameter in der Projektdatei an einem Eingang), ist er
 * keine Zahl oder liegt er ausserhalb 0...90, bleibt die Zeile beim
 * Uebernehmen auf der Vorgabe des Plugins, und die Tabelle sagt es.
 *
 * $tilt_roh: der Def-Wert von Tilt als Zeichenkette, oder null.
 */
function fb_projekt_zusatz($typ, $tilt_roh)
{
    $zusatz = array('typ' => (string) $typ);
    if ($typ !== 'ShadeRoof') { return $zusatz; }
    $zusatz['neigung'] = null;
    $zusatz['neigung_hinweis'] = 'FEHLT';
    $zusatz['tilt'] = '';
    if (is_string($tilt_roh) && preg_match('/^-?\d+(?:\.\d+)?\z/', $tilt_roh) === 1) {
        $tilt = (float) $tilt_roh;
        $zusatz['tilt'] = $tilt_roh;
        if ($tilt < 0.0 || $tilt > 90.0) {
            $zusatz['neigung_hinweis'] = 'BEREICH';
        } else {
            $zusatz['neigung'] = (int) round($tilt);
            $zusatz['neigung_hinweis'] =
                ((float) $zusatz['neigung'] == $tilt) ? '' : 'GERUNDET';
        }
    }
    return $zusatz;
}

/**
 * Was steht in diesem Feld ab Werk?
 *
 * "Was muss ich hier eintragen?" ist die haeufigste Frage an eine
 * Einstellungsseite. Die ehrlichste Antwort steht schon im Programm - der
 * Vorgabewert -, und sie gehoert neben das Feld statt in eine Anleitung,
 * die niemand daneben aufschlaegt.
 *
 * Gelesen wird aus fb_vorgaben(), nicht abgeschrieben: eine abgeschriebene
 * Zahl waere beim naechsten Aendern der Vorgabe still falsch, und "still
 * falsch" ist die schlechteste Sorte.
 */
function fb_abwerk($schluessel)
{
    $v = fb_vorgaben();
    if (!isset($v[$schluessel])) { return ''; }
    $w = $v[$schluessel];
    if (is_array($w) || is_bool($w)) { return ''; }
    /* Kommazahlen ohne Nachkommastellen sehen als "20" besser aus als als
     * "20.0" - gemeint ist dasselbe. */
    if (is_float($w) && $w == (int) $w) { $w = (int) $w; }
    return sprintf(fb_t('EINST.AB_WERK'), (string) $w);
}

/**
 * Der Vorlagenordner des Plugins - dort, wo auch die Sprachdateien liegen.
 *
 * Im Archiv und im installierten Zustand ist das nicht derselbe Pfad,
 * deshalb eine Kandidatenliste statt einer festen Zeile.
 */
function fb_langdir_wurzel()
{
    $p = fb_paths();
    /* Wie fb_langdir(): installiert der eigene Vorlagenordner, sonst der des
     * eigenen Archivs. dirname(__DIR__) . '/templates' ist seit 0.12.10 weg -
     * installiert hiess das webfrontend/html/plugins/templates, also der
     * Ordner eines Plugins namens "templates". */
    $k = array();
    if ($p['home'] !== '') {
        $k[] = $p['home'] . '/templates/plugins/' . $p['plugin'];
    }
    $k[] = dirname(dirname(__DIR__)) . '/templates';
    foreach ($k as $d) {
        if (is_dir($d)) { return $d; }
    }
    return $k[count($k) - 1];
}

/**
 * Einen eingefuegten AUSZUG lesen.
 *
 * DER DRITTE WEG - und der einzige, der ohne die Datei auf dem LoxBerry
 * auskommt.
 *
 * Die Projektdatei ist knapp vier Megabyte gross. Was dieses Plugin daraus
 * braucht, sind ein paar Kilobyte: je Rollladenbaustein ein Titel und eine
 * Himmelsrichtung, je Raum ein Titel und eine Grundflaeche. Wer diesen
 * Auszug auf dem eigenen Rechner erzeugt - das Skript dazu gibt es im
 * Reiter Einstellungen zum Herunterladen - und hier einfuegt, kommt an
 * jeder Absendegrenze und an jedem Dateimanager vorbei.
 *
 * Die NAMENSREGELN bleiben hier: was aus einem Bausteinnamen als Kuerzel
 * und als Raumschluessel wird, entscheidet fb_projekt_liste_bauen() - fuer
 * beide Wege dieselbe Stelle. Der Auszug traegt nur, was in der Datei
 * stand.
 *
 * Rueckgabe: array(liste, fehler, raeume, mehrfach). Ein leerer erster
 * Eintrag heisst: nichts brauchbar, und $fehler sagt warum.
 */
function fb_auszug_lesen($text)
{
    $text = trim((string) $text);
    if ($text === '') { return array(array(), array('AUSZUG_LEER'), array(), array()); }
    $d = json_decode($text, true);
    if (!is_array($d) || !isset($d['fensterbilanz'])) {
        return array(array(), array('AUSZUG_UNBEKANNT'), array(), array());
    }
    /* Die Fassung des Auszugs steht drin, damit ein alter Auszug nicht
     * stillschweigend halb gelesen wird. Groesser als bekannt heisst:
     * melden, nicht raten. */
    if ((int) $d['fensterbilanz'] > 1) {
        return array(array(), array('AUSZUG_ZU_NEU'), array(), array());
    }
    $roh_f = array();
    $fehler_t = array();
    if (isset($d['fenster']) && is_array($d['fenster'])) {
        foreach ($d['fenster'] as $f) {
            if (!is_array($f) || !isset($f['titel'])) { continue; }
            $dir = (isset($f['dir']) && $f['dir'] !== null && $f['dir'] !== '')
                   ? (int) round((float) $f['dir']) : null;
            $e = array((string) $f['titel'], $dir,
                       isset($f['dirtol']) ? (int) $f['dirtol'] : null);
            /* 0.12.28: ein Eintrag OHNE typ ist ein AutoJalousie und bleibt
             * dreifeldrig wie bis 0.12.27. Jalousiemotor und ShadeRoof
             * bekommen ihr viertes Feld aus derselben Stelle wie beim Lesen
             * der Datei (fb_projekt_zusatz()). Ein unbekannter Typ wird
             * gemeldet und nicht als Automatikbeschattung genommen. */
            if (isset($f['typ'])) {
                $typ_a = is_string($f['typ']) ? $f['typ'] : '';
                if ($typ_a !== 'Jalousiemotor' && $typ_a !== 'ShadeRoof') {
                    $t_a = (string) $f['titel'];
                    $fehler_t[] = ($t_a !== '' ? $t_a : 'ohne Titel') . ' (Typ ' . $typ_a . ')';
                    continue;
                }
                $tilt_a = null;
                if (isset($f['tilt']) && (is_string($f['tilt']) || is_int($f['tilt']) || is_float($f['tilt']))) {
                    $tilt_a = (string) $f['tilt'];
                }
                $e[] = fb_projekt_zusatz($typ_a, $tilt_a);
            }
            $roh_f[] = $e;
        }
    }
    $roh_r = array();
    if (isset($d['raeume']) && is_array($d['raeume'])) {
        foreach ($d['raeume'] as $r) {
            if (!is_array($r) || !isset($r['titel'])) { continue; }
            $roh_r[] = array((string) $r['titel'],
                             isset($r['qm']) ? (float) $r['qm'] : 0.0);
        }
    }
    if (!$roh_f) { return array(array(), array('AUSZUG_OHNE_FENSTER'), array(), array()); }
    list($liste, $fehler) = fb_projekt_liste_bauen($roh_f, $fehler_t);
    list($raeume, $mehrfach) = fb_projekt_raeume_bauen($roh_r);
    return array($liste, $fehler, $raeume, $mehrfach);
}

/**
 * Aus Titel und Himmelsrichtung die Vorschlagsliste bauen.
 *
 * Steht getrennt vom Lesen, weil es ZWEI Wege hierher gibt: die
 * Projektdatei und der eingefuegte Auszug. Die Namensregeln - was aus einem
 * Bausteinnamen als Kuerzel und als Raumschluessel wird - duerfen nur an
 * einer Stelle stehen; zwei Kopien liefen auseinander, und dann hiesse
 * dasselbe Fenster je nach Weg anders. Genau daran haengen die virtuellen
 * Eingaenge in Loxone.
 *
 * $roh: Liste aus array(Titel, Dir, DirTol).
 */
function fb_projekt_liste_bauen($roh, $fehler = array())
{
    $liste = array();
    foreach ($roh as $e) {
        $titel = (string) $e[0];
        $dir = $e[1];
        if ($dir === null) {
            $fehler[] = ($titel !== '' ? $titel : 'ohne Titel');
            continue;
        }
        $dir = (int) $dir;
        $liste[] = array(
            'titel'   => $titel,
            'azimut'  => (($dir % 360) + 360) % 360,
            'dirtol'  => isset($e[2]) ? $e[2] : null,
            'kuerzel' => fb_kuerzel_vorschlag($titel),
            'raum'    => fb_raum_vorschlag($titel),
        );
        /* 0.12.28: Typ und Neigung der beiden neuen Bausteintypen. Ein
         * AutoJalousie traegt kein viertes Feld - sein Eintrag bleibt
         * Zeichen fuer Zeichen der von 0.12.27. */
        if (isset($e[3]) && is_array($e[3])) {
            $j = count($liste) - 1;
            foreach ($e[3] as $zk => $zw) { $liste[$j][(string) $zk] = $zw; }
        }
    }

    /* GLEICHE KUERZEL AUSEINANDERZIEHEN.
     *
     * Zwei Bausteine koennen denselben Namen tragen, und aus zwei Namen
     * kann dieselbe Kurzform werden. Beides ergaebe zwei virtuelle Eingaenge
     * mit demselben Titel und zwei MQTT-Themen, die einander ueberschreiben -
     * die Oberflaeche weist das beim Speichern ab, aber ein Vorschlag, den
     * man nicht speichern kann, ist keiner. Angehaengt wird eine Ziffer, und
     * die Laengengrenze wird dabei eingehalten. */
    $gesehen = array();
    foreach ($liste as $i => $x) {
        $k = $x['kuerzel'];
        if ($k === '') { $k = 'FENSTER'; }
        if (isset($gesehen[$k])) {
            $n = 2;
            while (isset($gesehen[substr($k, 0, 15) . $n]) && $n < 10) { $n++; }
            $k = substr($k, 0, 15) . $n;
        }
        $gesehen[$k] = true;
        $liste[$i]['kuerzel'] = $k;
    }
    return array($liste, $fehler);
}

/**
 * Eine Datei lesen, ohne dass eine Warnung als Befund liegenbleibt.
 *
 * Das vorangestellte @ unterdrueckt die AUSGABE einer Warnung, nicht den
 * Fehler selbst: ein gesetzter Fehlerbehandler bekommt sie weiterhin zu
 * sehen. Genau das ist hier der Regelfall - eine Datei, die inzwischen weg
 * ist oder nicht gelesen werden darf, ist eine Lage, die das Plugin sauber
 * behandelt und ordentlich meldet, und trotzdem stand die Warnung danach im
 * Pruefstand als Befund da.
 *
 * Ein Rueckgabewert false bleibt false - unterdrueckt wird die Meldung,
 * nicht die Aussage.
 */
function fb_holen_datei($pfad)
{
    set_error_handler(function () { return true; });
    $inhalt = file_get_contents($pfad);
    restore_error_handler();
    return $inhalt;
}

/**
 * Eine Groessenangabe aus der php.ini in Byte umrechnen.
 *
 * ini_get() liefert "2M", "8M", "512K" oder "-1" - also gerade NICHT eine
 * Zahl, mit der sich rechnen laesst. Ohne diese Umrechnung koennte die
 * Oberflaeche nur den Text anzeigen und nicht die Frage beantworten, auf
 * die es ankommt: reicht das fuer DIESE Datei?
 *
 * -1 heisst "unbegrenzt" und wird als PHP_INT_MAX zurueckgegeben.
 */
function fb_ini_byte($wert)
{
    $wert = trim((string) $wert);
    if ($wert === '') { return 0; }
    if ($wert === '-1') { return PHP_INT_MAX; }
    $zahl = (float) $wert;
    $letzt = strtolower(substr($wert, -1));
    if ($letzt === 'g') { $zahl *= 1024 * 1024 * 1024; }
    elseif ($letzt === 'm') { $zahl *= 1024 * 1024; }
    elseif ($letzt === 'k') { $zahl *= 1024; }
    return (int) $zahl;
}

/**
 * Was laesst dieses PHP bei einer Absendung durch?
 *
 * WARUM DAS HIER STEHT UND NICHT NUR IN DER FEHLERMELDUNG:
 *
 * Die Grenzen werden erst dann sichtbar, wenn eine Absendung schon
 * gescheitert ist - PHP weist die Datei ab, BEVOR eine Zeile dieses Plugins
 * laeuft. Der Anwender laedt also erst eine Datei hoch, wartet, und
 * erfaehrt danach, dass es nie haette klappen koennen. Diese Werte gehoeren
 * deshalb VOR das Formular.
 *
 * Und das Plugin kann sie nicht selbst anheben: upload_max_filesize und
 * post_max_size sind PHP_INI_PERDIR. Gemessen mit PHP 7.4.33 und 8.4.24
 * gibt ini_set() fuer beide false zurueck und der Wert bleibt stehen.
 * Selbst wenn es ginge, waere es zu spaet - die Absendung ist beim ersten
 * Befehl des Skripts bereits abgewiesen.
 *
 * Rueckgabe je Groesse: array(Text, Byte).
 */
function fb_grenzen()
{
    $g = array();
    foreach (array('upload_max_filesize', 'post_max_size', 'memory_limit') as $k) {
        $t = (string) ini_get($k);
        $g[$k] = array($t, fb_ini_byte($t));
    }
    /* Die kleinere der beiden ersten entscheidet: eine Absendung, die
     * post_max_size sprengt, wird abgewiesen, auch wenn die Datei allein
     * unter upload_max_filesize bliebe. */
    $g['grenze'] = min($g['upload_max_filesize'][1], $g['post_max_size'][1]);
    return $g;
}

/**
 * Liegt die .user.ini des Plugins, und greift sie?
 *
 * Das Plugin legt in seinem htmlauth-Verzeichnis eine .user.ini ab, die
 * upload_max_filesize und post_max_size fuer GENAU DIESES Verzeichnis
 * anhebt. Ob das etwas bewirkt, haengt daran, wie PHP hier laeuft: bei
 * CGI/FastCGI/FPM wird sie gelesen, als Apache-Modul uebergangen. Das laesst
 * sich nicht vorhersagen - also wird es gemessen und gesagt.
 *
 * Rueckgabe: array(liegt_da, greift, Pfad). "greift" ist true, wenn die
 * tatsaechlich geltende Grenze mindestens so gross ist wie die, die in der
 * Datei steht - das ist der einzige Beweis, den es von innen gibt.
 */
function fb_user_ini()
{
    /* Die Datei gehoert neben die Oberflaeche, nicht neben diese
     * Bibliothek: .user.ini wirkt auf das Verzeichnis des AUSGEFUEHRTEN
     * Skripts, und abgesendet wird an htmlauth/index.php. Im installierten
     * Zustand liegen html/ und htmlauth/ in getrennten Baeumen.
     *
     * Welche Lage gilt, entscheidet seit 0.12.10 der eigene Ablageort (liegt
     * diese Datei unter .../plugins/<ordner>, ist sie installiert). Bis 0.12.9
     * stand dirname(__DIR__) . '/htmlauth/.user.ini' als ERSTER Kandidat -
     * installiert ist das webfrontend/html/plugins/htmlauth/, der Ordner
     * eines Plugins namens "htmlauth". */
    $p = fb_paths();
    if (basename(dirname(__DIR__)) === 'plugins') {
        $kandidaten = $p['home'] !== ''
            ? array($p['home'] . '/webfrontend/htmlauth/plugins/' . $p['plugin'] . '/.user.ini')
            : array();
    } else {
        $kandidaten = array(dirname(__DIR__) . '/htmlauth/.user.ini');
    }
    $pfad = '';
    foreach ($kandidaten as $k) {
        if (is_file($k)) { $pfad = $k; break; }
    }
    if ($pfad === '') { return array(false, false, ''); }
    /* Was steht drin - und was gilt wirklich? */
    $soll = 0;
    $roh = fb_holen_datei($pfad);
    if ($roh !== false && preg_match('/^\s*upload_max_filesize\s*=\s*(\S+)/mi', $roh, $m)) {
        $soll = fb_ini_byte($m[1]);
    }
    $ist = fb_ini_byte((string) ini_get('upload_max_filesize'));
    return array(true, $soll > 0 && $ist >= $soll, $pfad);
}

/**
 * In welchen Ordnern wird nach einer abgelegten Projektdatei gesucht?
 *
 * DER WEG AN DER ABSENDUNG VORBEI.
 *
 * Eine .Loxone-Datei ist in dieser Anlage 3 bis 4 MB gross, und die Vorgabe
 * von PHP fuer upload_max_filesize ist 2M. Der Weg ueber das Formular
 * scheitert damit auf den meisten Anlagen, und das Plugin kann daran
 * nichts aendern (siehe fb_grenzen()). Wer die Datei stattdessen auf den
 * LoxBerry LEGT - ueber die Windows-Freigabe, mit WinSCP oder scp -, an dem
 * kommt keine dieser Grenzen mehr vor: file_get_contents() liest sie
 * geradewegs.
 *
 * Gesucht wird in einer FESTEN Liste. Ein Pfad aus dem Formular waere
 * bequemer und waere ein Leseloch: die Oberflaeche liegt zwar im
 * angemeldeten Bereich, aber ein Eingabefeld, in das man /etc/shadow
 * schreiben kann, gehoert nicht in ein Beschattungsplugin.
 */
function fb_projekt_ordner()
{
    $p = fb_paths();
    $basis = $p['home'] !== '' ? $p['home'] : dirname(dirname(__DIR__));
    /* MEHRERE WURZELN, weil die Datei auf verschiedenen Wegen hereinkommt
     * und jeder Weg woanders endet:
     *
     *   data/plugins/fensterbilanz  - der Datenordner des Plugins. Er wird
     *                                 bei JEDEM Update abgeraeumt; deshalb
     *                                 zeigt die Anleitung NICHT mehr
     *                                 dorthin, und fb_ablageordner() geht
     *                                 ihm ausdruecklich aus dem Weg.
     *   data/                       - was ueber die Windows-Freigabe kommt
     *   /tmp                        - was Werkzeuge dort ablegen
     *   /media, /mnt                - USB-Stick, eingehaengte Freigabe
     *
     * Diese Liste und die Zeile mit $o unten sind DIESELBE Aussage. Bis
     * 0.12.6 stand hier noch /home/loxberry, das der Code laengst nicht
     * mehr durchsuchte - ein Kommentar, der einen aelteren Stand
     * beschreibt als der Code zwanzig Zeilen weiter.
     *
     * Der LoxBerry-Dateimanager scheidet als Weg oft aus: er haengt an
     * denselben PHP-Grenzen wie jede andere Absendung. Gemessen: eine
     * Absendung ueber post_max_size laesst $_FILES und $_POST LEER, und ein
     * Skript, das dort etwas erwartet, tut daraufhin schlicht nichts. */
    /* KEIN BENUTZERVERZEICHNIS.
     *
     * Der erste Entwurf hatte das Heimatverzeichnis des Benutzers
     * loxberry ausgeschrieben - auf der Anlage, fuer die dieses Plugin
     * gebaut ist, gibt es dieses Verzeichnis gar nicht, und fuer den
     * Zwischenspeicher unter der LoxBerry-Wurzel galt dasselbe. Zwei von
     * sechs Wurzeln waren Zierde; aufgefallen ist es erst, als die Seite
     * je Ordner ausgab, was sie dort vorfindet. (Die Pfade stehen hier
     * absichtlich nicht mehr woertlich - auch ein Kommentar traegt keine
     * harten Systempfade.)
     *
     * Der zweite Entwurf hat das Heimatverzeichnis gemessen statt geraten -
     * und war damit noch schlechter dran: auf einem LoxBerry kann es die
     * Installationswurzel selbst sein, also der ganze Baum. Zwei Ebenen
     * tief durch alles zu laufen kostet Zeit, und zwar bei JEDEM Aufruf der
     * Einstellungsseite. Gemessen im Pruefstand: die Vollprobe lief in die
     * Zeitschranke.
     *
     * Die Anleitung nennt ohnehin einen vollstaendigen Zielpfad. Wer ihn
     * abschreibt, landet nicht im Heimatverzeichnis. */
    $o = array($p['datadir'], $basis . '/data',
               (string) sys_get_temp_dir(), '/tmp', '/media', '/mnt');
    /* Doppelte herausnehmen, ohne die Reihenfolge zu verlieren: der eigene
     * Datenordner MUSS oben stehen, weil die Anleitung in der Oberflaeche
     * genau auf den ersten Eintrag zeigt.
     *
     * Verglichen wird der geschriebene Pfad und NICHT realpath(). Der erste
     * Entwurf nahm realpath() und liess damit jeden Ordner fallen, den es
     * noch nicht gibt - und der Datenordner ist vor der ersten Installation
     * genau so einer. Die Folge waere gewesen: die Oberflaeche nennt
     * .../data als Ablageort, gesucht wird aber zuerst woanders. Gefunden
     * hat das der Selbsttest, weil er nachsieht, ob beide dasselbe sagen.
     *
     * Ein Ordner, den es nicht gibt, kostet nichts: fb_projekt_dateien()
     * ueberspringt ihn. */
    $raus = array();
    foreach ($o as $d) {
        $d = (string) $d;
        $k = rtrim(str_replace('\\', '/', $d), '/');
        if ($d === '' || $k === '' || isset($raus[$k])) { continue; }
        $raus[$k] = $d;
    }
    return array_values($raus);
}

/**
 * Welcher Ordner wird zum ABLEGEN empfohlen?
 *
 * Nicht einfach der erste der Suchliste. Der erste ist der Datenordner des
 * Plugins - und der ist der einzige der ganzen Liste, den das Plugin selbst
 * wieder loescht: die Deinstallation raeumt ihn mitsamt Inhalt weg, und
 * viele Anwender deinstallieren vor einer Neuinstallation. Wer seine
 * Projektdatei dorthin gelegt hat, findet sie danach nicht mehr, und die
 * Seite sagt nur noch, es liege nichts da. Genau so ist es passiert.
 *
 * Empfohlen wird deshalb der erste Ordner, der DREI Bedingungen erfuellt:
 * es gibt ihn, es laesst sich hineinschreiben, und ein Update oder eine
 * Deinstallation dieses Plugins fasst ihn nicht an. Gibt es keinen solchen,
 * bleibt der Datenordner - dann aber mit dem Hinweis, was ihm zustoesst.
 *
 * Rueckgabe: array(Pfad, ueberlebt_deinstallation).
 */
function fb_ablageordner($ordner = null, $eigener = null)
{
    /* Beide Argumente sind AUSSCHLIESSLICH fuer den Selbsttest da; die
     * Oberflaeche ruft immer ohne auf. Ohne sie kam der Selbsttest an der
     * entscheidenden Verzweigung gar nicht vorbei - im Pruefstand gibt es
     * weder den Datenordner noch verlaesslich einen zweiten beschreibbaren
     * Ordner, und beide Ruecknahmen blieben deshalb gruen. */
    $p = fb_paths();
    if ($ordner === null || !is_array($ordner)) { $ordner = fb_projekt_ordner(); }
    if ($eigener === null) { $eigener = $p['datadir']; }
    $eigen = rtrim(str_replace('\\', '/', $eigener), '/');
    foreach ($ordner as $d) {
        if (rtrim(str_replace('\\', '/', $d), '/') === $eigen) { continue; }
        if (is_dir($d) && is_writable($d)) { return array($d, true); }
    }
    return array($eigener, false);
}

/**
 * Die abgelegten Projektdateien auflisten.
 *
 * Rueckgabe: Liste aus array(ordner, name, pfad, groesse, zeit), die
 * neueste zuerst. Der PFAD wird hier gebaut und kommt nie aus dem Formular
 * - das Formular nennt nur Ordnernummer und Dateinamen, und beides wird
 * gegen diese Liste gehalten.
 */
function fb_projekt_dateien($hoechstens = 60, $ordner = null)
{
    /* $ordner ist AUSSCHLIESSLICH fuer den Selbsttest da und wird von
     * keinem Handler gesetzt - die Oberflaeche ruft immer ohne auf. Der
     * Grund fuer das Argument: eine Pruefung, die dafuer in den echten
     * Datenordner schreiben muss, prueft die Umgebung mit und legt auf
     * jedem Rechner ohne LoxBerry Ordner an, die dort nichts zu suchen
     * haben. Gemessen: sie hat C:\data\plugins\fensterbilanz erzeugt. */
    $liste = array();
    if ($ordner === null || !is_array($ordner)) { $ordner = fb_projekt_ordner(); }
    /* ZWEI EBENEN TIEF, und nicht weiter.
     *
     * Tief genug fuer die Faelle, die wirklich vorkommen - ein Unterordner
     * "Loxone" im Benutzerverzeichnis, ein USB-Stick unter /media/<name>.
     * Und flach genug, dass die Seite nicht steht: /media und das
     * Datenverzeichnis koennen viel enthalten, und diese Suche laeuft bei
     * JEDEM Aufruf der Einstellungsseite. Die Schranke ist gewaehlt und
     * nicht gemessen; sie begrenzt den Aufwand, nie das Ergebnis einer
     * Rechnung. */
    /* ZWEI SCHRANKEN, und beide begrenzen nur den AUFWAND.
     *
     * Die Zahl der Verzeichnisse allein genuegt nicht: ein einzelnes
     * Verzeichnis mit zehntausend Eintraegen kostet mehr Zeit als
     * vierhundert kleine. Deshalb zusaetzlich eine Uhr. Was danach nicht
     * gefunden ist, wird nicht mehr gesucht - die Seite bleibt bedienbar,
     * und der Weg ueber den Auszug steht ohnehin daneben. */
    $besucht = 0;
    $schluss = microtime(true) + 1.0;
    foreach ($ordner as $nr => $d) {
        $warten = array(array($d, 0));
        while ($warten) {
            list($jetzt_d, $tiefe) = array_shift($warten);
            if ($besucht++ > 400 || microtime(true) > $schluss) { break 2; }
            if (!is_dir($jetzt_d) || !is_readable($jetzt_d)) { continue; }
            $eintraege = @scandir($jetzt_d);
            if (!is_array($eintraege)) { continue; }
            foreach ($eintraege as $name) {
                if ($name === '.' || $name === '..' || $name[0] === '.') { continue; }
                $voll = $jetzt_d . '/' . $name;
                /* Verknuepfungen werden NICHT verfolgt - weder als Ordner
                 * noch als Datei. Eine Verknuepfung koennte aus der Wurzel
                 * herausfuehren, und dann waere die Wurzelliste nur noch
                 * Zierde. */
                if (is_link($voll)) { continue; }
                if (is_dir($voll)) {
                    if ($tiefe < 2) { $warten[] = array($voll, $tiefe + 1); }
                    continue;
                }
                if (!preg_match('/\.loxone$/i', $name)) { continue; }
                if (!is_file($voll) || !is_readable($voll)) { continue; }
                $liste[] = array(
                    'ordner'  => $nr,
                    'ordnerpfad' => $d,
                    /* Der Pfad INNERHALB der Wurzel - das ist es, was das
                     * Formular nennt, und nur er wird wiedergefunden. */
                    'rel'     => ltrim(substr($voll, strlen($d)), '/'),
                    'name'    => $name,
                    'pfad'    => $voll,
                    'groesse' => (int) filesize($voll),
                    'zeit'    => (int) filemtime($voll),
                );
            }
        }
    }
    usort($liste, function ($a, $b) {
        if ($a['zeit'] === $b['zeit']) { return strcmp($a['name'], $b['name']); }
        return $b['zeit'] - $a['zeit'];
    });
    return array_slice($liste, 0, $hoechstens);
}

/**
 * Eine abgelegte Datei anhand von Ordnernummer und Namen wiederfinden.
 *
 * Der Pfad wird NEU aus fb_projekt_dateien() geholt und nicht aus dem
 * Formular uebernommen. Damit ist es gleichgueltig, was im Formular steht:
 * was nicht in der frisch gelesenen Liste vorkommt, gibt es nicht.
 */
function fb_projekt_datei_finden($ordner, $rel, $ordnerliste = null)
{
    foreach (fb_projekt_dateien(60, $ordnerliste) as $d) {
        if ((int) $d['ordner'] === (int) $ordner && $d['rel'] === (string) $rel) {
            return $d;
        }
    }
    return null;
}

/**
 * Die GRUNDFLAECHEN der Raeume aus der Projektdatei lesen.
 *
 * Die Fensterflaeche steht NICHT in der Projektdatei - gemessen an der
 * Ausfuhr vom 23.08.2026 traegt der AutoJalousie-Baustein Dir, DirTol,
 * DirTol2, Width und Space, und Width/Space sind bei allen 25 Rolllaeden
 * derselben Anlage identisch (70 und 60). Das sind Lamellenbreite und
 * -abstand in Millimetern, keine Fenstermasse; 25 verschiedene Fenster
 * koennen keine identischen Masse haben.
 *
 * Was sehr wohl darin steht, ist die Grundflaeche der RAEUME:
 * <C Type="Place" Title="EG Wohnzimmer" Sqm="25"/>. Sie ist die Groesse,
 * die dem Bilanzteil bisher gefehlt hat.
 *
 * Rueckgabe: array(Flaechen, Doppelte). Flaechen ist raumschluessel => m2,
 * Doppelte sind Titel, die auf denselben Schluessel fallen - deren Flaeche
 * wird NICHT uebernommen. "KG Vorrat Ost" und "KG Vorrat Nord" ergeben
 * beide kg_vorrat; eine der beiden Flaechen stillschweigend zu nehmen waere
 * geraten, und geraten wird hier nicht.
 */
function fb_projekt_raeume($inhalt)
{
    $roh = array();
    if (!preg_match_all('/<C\s[^>]*Type="Place"[^>]*>/', (string) $inhalt, $mm)) {
        return array(array(), array());
    }
    foreach ($mm[0] as $tag) {
        if (!preg_match('/\sTitle="([^"]*)"/', $tag, $t)) { continue; }
        /* Ohne Sqm ist der Raum hier nicht vorhanden, nicht null gross.
         * "Zentral" und "Nicht zugeordnet" sind genau solche Faelle. */
        if (!preg_match('/\sSqm="(\d+(?:\.\d+)?)"/', $tag, $q)) { continue; }
        $qm = (float) $q[1];
        if ($qm <= 0.0) { continue; }
        $titel = html_entity_decode($t[1], ENT_QUOTES, 'UTF-8');
        /* DERSELBE WEG wie beim Fenster: fb_raum_vorschlag() macht aus dem
         * Bausteinnamen den Raumschluessel, und nur wenn beide Seiten
         * denselben Weg gehen, treffen sie sich. Gemessen an der echten
         * Datei: 15 von 16 Fensterraeumen finden so ihren Place. */
        $roh[] = array($titel, $qm);
    }
    return fb_projekt_raeume_bauen($roh);
}

/**
 * Aus Titel und Grundflaeche die Raumliste bauen - fuer BEIDE Wege.
 *
 * $roh: Liste aus array(Titel, m2).
 */
function fb_projekt_raeume_bauen($roh)
{
    $flaechen = array();
    $mehrfach = array();
    $titel_zu = array();
    foreach ($roh as $e) {
        $titel = (string) $e[0];
        $qm = (float) $e[1];
        if ($qm <= 0.0) { continue; }
        $r = fb_raum_vorschlag($titel);
        if ($r === '') { continue; }
        if (isset($titel_zu[$r]) && abs($flaechen[$r] - $qm) > 0.05) {
            $mehrfach[$r] = array($titel_zu[$r], $titel);
            continue;
        }
        $titel_zu[$r] = $titel;
        $flaechen[$r] = round($qm, 1);
    }
    foreach (array_keys($mehrfach) as $r) { unset($flaechen[$r]); }
    ksort($flaechen);
    return array($flaechen, $mehrfach);
}

/**
 * Ein Kuerzel aus dem Bausteinnamen VORSCHLAGEN.
 *
 * Vorschlagen, nicht setzen: die Namen in einer Projektdatei sind
 * gewachsen, und was hier herauskommt, gehoert angesehen. Weggeschnitten
 * werden nur die Woerter, die in jedem zweiten Namen stehen und deshalb
 * nichts unterscheiden.
 */
function fb_kuerzel_vorschlag($titel)
{
    /* ZUERST umschreiben, DANN streichen.
     *
     * Die Streichliste stand zuerst auf den Originalwoertern - und traf
     * damit "Rollladen", aber nicht "Rollläden". In der Projektdatei dieser
     * Anlage heissen die Doppelfenster in der Mehrzahl; aus zwei
     * verschiedenen Fenstern wurde dadurch zweimal dasselbe Kuerzel.
     * Umgeschrieben wird deshalb vorher, und die Liste steht in ASCII. */
    $t = strtr((string) $titel, array(
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
        'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue'));
    $t = strtoupper($t);
    $t = preg_replace('/[^A-Z0-9]+/', ' ', $t);
    $streichen = array('ROLLLAEDEN', 'ROLLLADEN', 'ROLLAEDEN', 'ROLLADEN',
                       'JALOUSIEN', 'JALOUSIE', 'RAFFSTORES', 'RAFFSTORE',
                       'BESCHATTUNG', 'MARKISEN', 'MARKISE', 'VERSCHATTUNG');
    $worte = array();
    foreach (preg_split('/\s+/', trim($t)) as $w) {
        if ($w === '') { continue; }
        if (in_array($w, $streichen, true)) { continue; }
        /* Jedes Wort auf sechs Zeichen kuerzen, statt am Ende abzuschneiden.
         * "EG ESSZIMMER TUER" wird so zu EG_ESSZIM_TUER und nicht zu
         * EG_ESSZIMMER_TUE - das unterscheidende Wort steht hinten. */
        $worte[] = substr($w, 0, 6);
    }
    $k = trim(implode('_', $worte), '_');
    return substr($k, 0, 16);
}

/** Ein Raumschluessel aus dem Bausteinnamen - ohne das, was das Fenster
 *  benennt statt den Raum. */
function fb_raum_vorschlag($titel)
{
    /* Vom Kuerzel wird abgeschnitten, was das FENSTER benennt und nicht den
     * Raum. Zwei Fenster desselben Zimmers bekommen dadurch denselben
     * Raumschluessel - und genau so ist es gemeint: sie teilen sich die
     * Temperatur und die Tagesbilanz. */
    $t = fb_kuerzel_vorschlag($titel);
    for ($i = 0; $i < 3; $i++) {
        $vorher = $t;
        $t = preg_replace('/_(FENSTE|FENSTER|TUER|TUERE|TUR|LINKS|RECHTS|MITTE|'
                        . 'NORD|SUED|OST|WEST|GROSS|KLEIN|\d+)$/', '', $t);
        if ($t === $vorher) { break; }
    }
    return fb_raumschluessel_richten(strtolower($t));
}

/* ==================================================================
 * Das Bild des Verschattungshorizonts
 * ================================================================== */

/**
 * Sonnenbahn, Horizont und Fensterrichtung als SVG.
 *
 * Der Horizont wird als Zahlenreihe eingetragen ("80:22, 110:14"). Ob diese
 * Zahlen zu dem passen, was man aus dem Fenster sieht, sagt einem eine
 * Zahlenreihe nicht - ein Bild in einer Sekunde.
 *
 * Gezeichnet wird der Tagesbogen von HEUTE, weil das der Tag ist, an dem
 * der Anwender am Fenster steht und vergleicht.
 *
 * Alles wird ueber fb_x() maskiert; die Beschriftungen kommen aus Zahlen
 * und aus dem Kuerzel, und ein Kuerzel ist bereits auf Buchstaben und
 * Ziffern gefiltert.
 */
function fb_horizont_svg($f, $cfg, $jetzt = null, $breite = 640, $hoehe = 220)
{
    if ($jetzt === null) { $jetzt = time(); }
    $lb = 34; $rb = 8; $ob = 10; $ub = 20;          // Raender
    $iw = $breite - $lb - $rb;
    $ih = $hoehe - $ob - $ub;
    $x = function ($az) use ($lb, $iw) { return $lb + $iw * ($az / 360.0); };
    $y = function ($h) use ($ob, $ih) { return $ob + $ih * (1.0 - fb_klemme($h, 0, 90) / 90.0); };

    $o = '<svg viewBox="0 0 ' . (int) $breite . ' ' . (int) $hoehe . '" width="100%" '
       . 'height="' . (int) $hoehe . '" xmlns="http://www.w3.org/2000/svg" '
       . 'role="img" aria-label="Sonnenbahn und Horizont">';
    $o .= '<rect x="' . $lb . '" y="' . $ob . '" width="' . $iw . '" height="' . $ih
        . '" fill="#f7fbff" stroke="#ccc"/>';

    /* Gitter: alle 45 Grad Azimut, alle 30 Grad Hoehe. */
    foreach (array(0, 45, 90, 135, 180, 225, 270, 315, 360) as $az) {
        $o .= '<line x1="' . round($x($az), 1) . '" y1="' . $ob . '" x2="' . round($x($az), 1)
            . '" y2="' . ($ob + $ih) . '" stroke="#e3e3e3"/>';
    }
    foreach (array(0, 30, 60, 90) as $h) {
        $o .= '<line x1="' . $lb . '" y1="' . round($y($h), 1) . '" x2="' . ($lb + $iw)
            . '" y2="' . round($y($h), 1) . '" stroke="#e3e3e3"/>'
            . '<text x="4" y="' . round($y($h) + 4, 1) . '" font-size="10" fill="#666">'
            . $h . '&#176;</text>';
    }
    foreach (array(0 => 'N', 90 => 'O', 180 => 'S', 270 => 'W', 360 => 'N') as $az => $bez) {
        $o .= '<text x="' . round($x($az) - 4, 1) . '" y="' . ($ob + $ih + 14)
            . '" font-size="10" fill="#666">' . $bez . '</text>';
    }

    /* Der Sichtbereich des Fensters: plus/minus 90 Grad um seine Richtung.
     * Weiter herum sieht ein senkrechtes Fenster nicht. */
    $a0 = ((int) $f['azimut'] - 90 + 360) % 360;
    $a1 = ((int) $f['azimut'] + 90) % 360;
    $bereiche = ($a0 < $a1) ? array(array($a0, $a1))
                            : array(array($a0, 360), array(0, $a1));
    foreach ($bereiche as $b) {
        $o .= '<rect x="' . round($x($b[0]), 1) . '" y="' . $ob . '" width="'
            . round($x($b[1]) - $x($b[0]), 1) . '" height="' . $ih
            . '" fill="#6dac20" opacity="0.08"/>';
    }
    $o .= '<line x1="' . round($x((int) $f['azimut']), 1) . '" y1="' . $ob . '" x2="'
        . round($x((int) $f['azimut']), 1) . '" y2="' . ($ob + $ih)
        . '" stroke="#6dac20" stroke-width="2" stroke-dasharray="4 3"/>';

    /* Der Horizont. */
    list($punkte, ) = fb_horizont_lesen($f['horizont']);
    if (count($punkte) > 0) {
        $pfad = '';
        for ($az = 0; $az <= 360; $az += 3) {
            $pfad .= round($x($az), 1) . ',' . round($y(fb_horizont_hoehe($punkte, $az)), 1) . ' ';
        }
        $o .= '<polygon points="' . trim($pfad) . ' ' . round($x(360), 1) . ','
            . ($ob + $ih) . ' ' . $lb . ',' . ($ob + $ih)
            . '" fill="#546e7a" opacity="0.35"/>';
        $o .= '<polyline points="' . trim($pfad) . '" fill="none" stroke="#546e7a" stroke-width="2"/>';
        foreach ($punkte as $pt) {
            $o .= '<circle cx="' . round($x($pt[0]), 1) . '" cy="' . round($y($pt[1]), 1)
                . '" r="3" fill="#546e7a"/>';
        }
    }

    /* Die Sonnenbahn von heute, alle zehn Minuten. */
    $mitternacht = mktime(0, 0, 0, (int) date('n', $jetzt), (int) date('j', $jetzt),
                          (int) date('Y', $jetzt));
    $bahn = '';
    for ($min = 0; $min <= 1440; $min += 10) {
        $s = fb_sonnenstand($mitternacht + $min * 60, $cfg['breite'], $cfg['laenge']);
        if ($s['hoehe'] < 0) { continue; }
        $bahn .= round($x($s['azimut']), 1) . ',' . round($y($s['hoehe']), 1) . ' ';
    }
    if ($bahn !== '') {
        $o .= '<polyline points="' . trim($bahn) . '" fill="none" stroke="#ffb300" stroke-width="2"/>';
    }

    /* Und wo sie gerade steht. */
    $jetztstand = fb_sonnenstand($jetzt, $cfg['breite'], $cfg['laenge']);
    if ($jetztstand['hoehe'] > 0) {
        $o .= '<circle cx="' . round($x($jetztstand['azimut']), 1) . '" cy="'
            . round($y($jetztstand['hoehe']), 1) . '" r="5" fill="#ffd54f" stroke="#e0620d"/>';
    }
    $o .= '</svg>';
    return $o;
}

/* ==================================================================
 * b1 (Verbesserungsbau 01.10.2026): das Schaubild der Baustein-Liste
 * ================================================================== */

/**
 * Die Verbindungen der Baustein-Liste (Reiter Loxone, Schritt 6) - EINE Quelle
 * fuer das Bild und fuer jede Probe, die es nachzaehlt.
 *
 * Je Kante: array(von, nach, invertiert). Die Knoten heissen wie die
 * Nummern der Tabelle ('3' ... '22'); 'herz', 'ts', 'ok', 'beschatten', 'zusatz',
 * 'freigabe' und 'daemmen' sind die Eingaenge von aussen. Welle Bild 4 (0.12.15): die
 * Liste ist die des Musterprojekts - FB_HERZ geht direkt an den Schwellwertschalter #3;
 * bis 0.12.14 rechnete eine Formel #2 das Alter aus FB_TS ('ts' -> '2' -> '3').
 * Welle Bild 12 FB (0.12.16, Entwurf Welle 12 fb, Entscheidung 6): erste Seite der
 * Vollausstattung - #4 bekommt I1 von #19 (#3 ODER Abrufwaechter #16-#18 auf FB_TS)
 * statt von #3; #7 bekommt I2 von #15 (Vorausschau #10/#11 und Blendung #12/#13 ueber
 * #14, an dessen I2 der bisherige Freigabeweg haengt); #8 EndDown (Config Cc) kommt
 * von der Nachtdaemmung #20-#22. Die Kaesten '15' und '22' fassen #11-#15 bzw.
 * #21/#22 zusammen; deren invertierte Eingaenge (#4 an #11, #13, #21) nennt der Text
 * unter dem Bild. Die zwei invertierten Eingaenge sind der
 * Kern der Liste: FB_OK geht NEGIERT ins ODER #4, und #4 geht NEGIERT ins
 * UND #6. Wer einen davon verliert, gibt die Beschattung nur frei, solange
 * das Plugin ausgefallen ist (Befund O6, Durchgang 30.09.2026).
 */
function fb_bausteine_kanten()
{
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 9): #3 (Schwellwertschalter an FB_HERZ) und #19 (ODER) entfallen; der
     * Ausgang E der Analogwertvalidierung #18 am Lebenszeichen geht direkt an #4 (und an den Status #2, der nicht im
     * Schaubild steht). */
    return array(
        array('ts', '18', false),
        array('18', '4', false),
        array('ok', '4', true),
        array('4', '5', false),
        array('4', '6', true),
        array('beschatten', '6', false),
        array('6', '7', false),
        array('zusatz', '15', false),
        array('freigabe', '15', false),
        array('15', '7', false),
        array('7', '8', false),
        array('daemmen', '22', false),
        array('22', '8', false),
    );
}

/**
 * Die Baustein-Logik #3 bis #22 als SVG - statisch, ohne Bibliothek, ohne
 * Skript. Beschriftung aus der Sprachdatei ([LOX] SB_*, "|" trennt zwei
 * Zeilen), maskiert ueber fb_x(). Ein Kreis am Eingang heisst "invertiert".
 */
function fb_bausteine_svg()
{
    /* Knoten: x, y, Breite, Hoehe, Schluessel, Art (ein = Eingang von aussen). */
    $k = array(
        'ts'         => array(10, 56, 150, 36, 'LOX.SB_TS', 'ein'),
        '18'         => array(190, 56, 150, 36, 'LOX.SB_18', 'bs'),
        'ok'         => array(10, 110, 150, 36, 'LOX.SB_OK', 'ein'),
        '4'          => array(515, 30, 160, 50, 'LOX.SB_4', 'bs'),
        '5'          => array(700, 0, 150, 36, 'LOX.SB_5', 'bs'),
        'beschatten' => array(10, 165, 150, 36, 'LOX.SB_BESCHATTEN', 'ein'),
        '6'          => array(515, 160, 150, 45, 'LOX.SB_6', 'bs'),
        '7'          => array(700, 175, 150, 45, 'LOX.SB_7', 'bs'),
        'zusatz'     => array(10, 225, 150, 36, 'LOX.SB_ZUSATZ', 'ein'),
        '15'         => array(190, 225, 290, 45, 'LOX.SB_15', 'bs'),
        'freigabe'   => array(10, 285, 150, 36, 'LOX.SB_FREIGABE', 'ein'),
        '8'          => array(700, 260, 150, 45, 'LOX.SB_8', 'ziel'),
        'daemmen'    => array(10, 345, 150, 36, 'LOX.SB_DAEMMEN', 'ein'),
        '22'         => array(190, 340, 290, 45, 'LOX.SB_22', 'bs'),
    );
    /* Linienzuege je Kante: Stuetzpunkte, der letzte liegt AM Rand des Ziels;
     * bei einem invertierten Eingang sitzt davor der Kreis. */
    $wege = array(
        'ts-18'        => array(array(160, 74), array(190, 74)),
        /* Gruppe 3 / MQTT (0.12.19): #18 direkt an #4, an der Kante ok-4 (senkrecht bei x 495) vorbei. */
        '18-4'         => array(array(340, 74), array(480, 74), array(480, 45), array(515, 45)),
        'ok-4'         => array(array(160, 128), array(495, 128), array(495, 70), array(507, 70)),
        '4-5'          => array(array(675, 45), array(688, 45), array(688, 18), array(700, 18)),
        '4-6'          => array(array(590, 80), array(590, 152)),
        'beschatten-6' => array(array(160, 183), array(515, 183)),
        '6-7'          => array(array(665, 190), array(700, 190)),
        'zusatz-15'    => array(array(160, 243), array(190, 243)),
        'freigabe-15'  => array(array(160, 303), array(335, 303), array(335, 270)),
        '15-7'         => array(array(480, 247), array(690, 247), array(690, 210), array(700, 210)),
        '7-8'          => array(array(775, 220), array(775, 260)),
        'daemmen-22'   => array(array(160, 363), array(190, 363)),
        '22-8'         => array(array(480, 363), array(775, 363), array(775, 305)),
    );
    /* Nicht fb_klartext(): das dekodiert VOR strip_tags, und aus
     * "&lt;Praefix&gt;" wuerde ein Tag, das verschwindet. Hier erst die
     * Auszeichnung weg, dann die Entitaeten auf, dann fb_x(). */
    $txt = function ($schl) {
        return trim(html_entity_decode(strip_tags(fb_t($schl)), ENT_QUOTES, 'UTF-8'));
    };
    $farbe = array('ein' => array('#eef3e6', '#6dac20'), 'bs' => array('#ffffff', '#546e7a'),
                   'opt' => array('#fafafa', '#9e9e9e'), 'ziel' => array('#fdf4ec', '#e0620d'));
    $o = '<svg viewBox="0 0 860 390" width="100%" style="max-width:860px" '
       . 'xmlns="http://www.w3.org/2000/svg" role="img" aria-label="'
       . fb_x($txt('LOX.SB_TITEL')) . '">';
    $o .= '<defs><marker id="fbSbPfeil" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" '
        . 'markerHeight="7" orient="auto"><path d="M0,0 L10,5 L0,10 z" fill="#546e7a"/></marker></defs>';
    foreach ($k as $name => $b) {
        list($x, $y, $w, $h, $schl, $art) = $b;
        $o .= '<rect data-knoten="' . fb_x($name) . '" x="' . $x . '" y="' . $y . '" width="' . $w
            . '" height="' . $h . '" rx="6" fill="' . $farbe[$art][0] . '" stroke="' . $farbe[$art][1]
            . '" stroke-width="1.5"' . ($art === 'opt' ? ' stroke-dasharray="4 3"' : '') . '/>';
        $zeilen = explode('|', $txt($schl));
        $n = count($zeilen);
        foreach ($zeilen as $i => $z) {
            $ty = $y + $h / 2.0 + ($i - ($n - 1) / 2.0) * 14 + 4;
            $o .= '<text x="' . ($x + $w / 2) . '" y="' . round($ty, 1) . '" font-size="11" '
                . 'text-anchor="middle" fill="#333"' . ($i === 0 && $art !== 'ein' ? ' font-weight="bold"' : '')
                . '>' . fb_x(trim($z)) . '</text>';
        }
    }
    foreach (fb_bausteine_kanten() as $kante) {
        list($von, $nach, $nicht) = $kante;
        $id = $von . '-' . $nach;
        if (!isset($wege[$id])) { continue; }
        $pkt = array();
        foreach ($wege[$id] as $p) { $pkt[] = $p[0] . ',' . $p[1]; }
        $o .= '<polyline data-kante="' . fb_x($id) . '"' . ($nicht ? ' data-nicht="1"' : '')
            . ' points="' . implode(' ', $pkt) . '" fill="none" stroke="#546e7a" stroke-width="1.6"'
            . ($nicht ? '' : ' marker-end="url(#fbSbPfeil)"') . '/>';
        if ($nicht) {
            /* Der Kreis sitzt zwischen dem letzten Stuetzpunkt und dem Ziel. */
            $ende = $wege[$id][count($wege[$id]) - 1];
            $vor = $wege[$id][count($wege[$id]) - 2];
            $cx = $ende[0] + ($ende[0] > $vor[0] ? 4 : ($ende[0] < $vor[0] ? -4 : 0));
            $cy = $ende[1] + ($ende[1] > $vor[1] ? 4 : ($ende[1] < $vor[1] ? -4 : 0));
            $o .= '<circle data-nicht-an="' . fb_x($id) . '" cx="' . $cx . '" cy="' . $cy
                . '" r="4" fill="#ffffff" stroke="#b00000" stroke-width="2"/>';
            $o .= '<text x="' . ($cx + ($ende[0] === $vor[0] ? 10 : -30)) . '" y="'
                . ($cy + ($ende[0] === $vor[0] ? -8 : -8)) . '" font-size="10" fill="#b00000" '
                . 'font-weight="bold">' . fb_x($txt('LOX.SB_NICHT')) . '</text>';
        }
    }
    $o .= '</svg>';
    return $o;
}

/**
 * Einen Text ueber MQTT senden - fuer den Tagesbericht.
 *
 * Getrennt von fb_mqtt_senden(), weil der Bericht hoechstens einmal am Tag
 * kommt und nicht zum Stand gehoert.
 */
function fb_mqtt_text($cfg, $zweig, $text)
{
    if (empty($cfg['mqtt_ein'])) { return false; }
    $z = fb_mqtt_zustand();
    if ($z['udpport'] < 1 || $z['udpport'] > 65535) { return false; }
    if (!function_exists('socket_create')) { return false; }
    $s = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
    if (!$s) { return false; }
    /* Dieselbe Tabelle wie in fb_mqtt_senden() - zwei Entscheidungen
     * waeren zwei Wahrheiten. Und auch hier: ein leerer Text geht nie
     * zurueckbehalten hinaus, er loeschte sonst das Thema. */
    $wert = fb_mqtt_wert_saeubern($text);
    $retain = fb_mqtt_retained($zweig) && $wert !== '';
    $msg = ($retain ? 'retain ' : 'publish ')
         . fb_mqtt_thema($cfg['mqtt_topic'] . '/' . $zweig) . ' ' . $wert;
    $ok = @socket_sendto($s, $msg, strlen($msg), 0, '127.0.0.1', $z['udpport']) !== false;
    socket_close($s);
    return $ok;
}

/* ==================================================================
 * Sprache - Englisch ist die Rueckfallebene, nicht Deutsch
 * ================================================================== */

function fb_sprache()
{
    $s = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $s = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $s = getenv('LBLANG');
    } else {
        /* O16 (Durchgang 30.09.2026): Begruendung und Tagesbericht entstehen
         * seit 0.12.11 aus der Sprachdatei - auch im Cron-Lauf, der das SDK
         * nicht laedt. Dort gilt die Sprache des LoxBerry aus general.json
         * (Base.Lang, am Geraet vorhanden: Geraet/2026-09-28/
         * 10_general_schluessel.json); ohne sie bleibt es bei Deutsch. */
        $p = fb_paths();
        if ($p['home'] !== '') {
            $gen = fb_json_lesen($p['home'] . '/config/system/general.json');
            if (isset($gen['Base']['Lang']) && is_string($gen['Base']['Lang'])) { $s = $gen['Base']['Lang']; }
        }
    }
    $s = strtolower(substr((string) $s, 0, 2));
    return in_array($s, array('de', 'en'), true) ? $s : 'en';
}

/**
 * Der Ordner mit den Sprachdateien.
 *
 * Gesucht wird der Ordner, der wirklich eine language_de.ini enthaelt -
 * nicht ein anderer, aus dem man auf ihn schliessen koennte. Genau daran
 * ist ein anderes Plugin gescheitert: dort wurde vom Konfigurations- auf
 * den Vorlagenordner geschlossen, und die ganze Oberflaeche stand
 * unbeschriftet da, ohne dass irgendwo ein Fehler auftauchte.
 */
function fb_langdir()
{
    static $gefunden = null;
    if ($gefunden !== null) { return $gefunden; }
    $p = fb_paths();
    /* Zwei Orte, beide aus der eigenen Lage: installiert der Vorlagenordner
     * dieses Plugins, sonst der des eigenen Archivs. Bis 0.12.9 standen hier
     * dazu der feste Name fensterbilanz (eine Zweitinstallation las die Texte
     * der ersten) und dirname(dirname(dirname(__DIR__))) - aus einem Archiv
     * direkt unter / war das /templates/lang ab der Laufwerkswurzel, und was
     * dort lag, beschriftete die Oberflaeche (in WSL gemessen,
     * Pruefung-Beschattung_Fensterbilanz-0.12.10, Fall T1; Bauart zd_t() aus
     * ZendureSolarFlow 0.9.26). */
    $k = array();
    if ($p['home'] !== '') {
        $k[] = $p['home'] . '/templates/plugins/' . $p['plugin'] . '/lang';
    }
    $k[] = dirname(dirname(__DIR__)) . '/templates/lang';
    foreach ($k as $d) {
        if (is_file($d . '/language_de.ini') || is_file($d . '/language_en.ini')) {
            $gefunden = $d;
            return $gefunden;
        }
    }
    $gefunden = '';
    return $gefunden;
}

function fb_sprache_fehlt() { return fb_langdir() === ''; }

function fb_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        $pfad = fb_langdir();
        $texte = $pfad !== ''
            ? @parse_ini_file($pfad . '/language_' . fb_sprache() . '.ini', true, INI_SCANNER_RAW)
            : array();
        if (!is_array($texte)) { $texte = array(); }
        $rueck = $pfad !== ''
            ? @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW) : array();
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) { $texte[$ab][$s] = trim((string) $w, '"'); }
        }
    }
    $teile = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$teile[0]][$teile[1]]) ? $texte[$teile[0]][$teile[1]] : $schluessel;
}


/**
 * Eine Sicherungsdatei einlesen - und dabei NICHTS durchgehen lassen.
 *
 * Der wichtigste Punkt: eine halb gueltige Datei ueberschreibt GAR NICHTS.
 * Wer eine Sicherung zurueckspielt, will entweder den ganzen Stand oder
 * gar keinen - eine zur Haelfte uebernommene Konfiguration ist schlimmer
 * als die alte, und man sieht es ihr nicht an.
 *
 * Unbekannte Schluessel sind eine Beanstandung, kein stiller Verlust: sie
 * stammen aus einer anderen Fassung oder einem anderen Plugin.
 *
 * Rueckgabe: array(Konfiguration|null, Beanstandungen[], uebernommene Werte).
 */
function fb_sicherung_lesen($roh, &$namen = null, &$r = null, $jetzt = null)
{
    /* 0.12.32: Lesen und Pruefen macht das gemeinsame Sicherungsmodul (sicherung_lesen(), Beschreibung
     * fb_sicherung_beschreibung(); Auftrag des Hausherrn 12.11.2026). Was bis 0.12.31 hier stand und
     * bleibt: der Kopf _plugin erkennt die eigene Datei (O18), ein unbekannter Schluessel oben wird
     * uebergangen und genannt, jeder Wert geht durch fb_sicherung_wert() (C1), dieselben
     * Querpruefungen wie der Speicher-Handler, fehlende Schluessel sind eine Beanstandung ausser den
     * freiwilligen, eine halb gueltige Datei aendert GAR NICHTS, ein leeres Wortzeichen behaelt das
     * geltende. Was sich aendert (Entscheidungen des Hausherrn 12.11.2026):
     *   - Eine Datei OHNE den Kopf _plugin wird abgewiesen (bis 0.12.31: gelesen und bei Unbekanntem
     *     beanstandet). Sicherungen bis 0.12.6 trugen keinen Kopf; sie sind von einer fremden Datei nicht
     *     sicher zu unterscheiden.
     *   - Ein unbekannter Schluessel IN EINEM BLOCK (tts, ansage_regeln, ansage_haken, eine Zeile der
     *     Fensterliste) wird verworfen und genannt; bis 0.12.31 wies er die ganze Datei ab.
     *   - Ein leerer Wert ueberschreibt keinen bestehenden (bis 0.12.31 nur beim Wortzeichen).
     * Rueckgabe wie bisher: array(Konfiguration|null, Beanstandungen[], uebernommene Werte,
     * array('token_leer' => bool, 'uebergangen' => Liste)); das volle Ergebnis steht in $r.
     * X-3: $namen sammelt die NAMEN der beanstandeten Schluessel - nie Werte. */
    $namen = array();
    $b = fb_sicherung_beschreibung($namen);
    $r = sicherung_lesen($b, (string) $roh, is_array($jetzt) ? $jetzt : fb_config());
    $mangel = array();
    foreach ($r['beanstandet'] as $x) {
        if ($x['text'] !== '') { $mangel[] = $x['text']; }
        if ($x['name'] === '_plugin' || $x['name'] === '-') { $namen[] = '-'; }
    }
    $namen = array_values(array_unique($namen));
    $info = array('token_leer' => in_array('aktionstoken', $r['leer_behalten'], true),
                  'uebergangen' => $r['verworfen']);
    return array($r['ok'] ? $r['neu'] : null, $mangel, (int) $r['anzahl'], $info);
}

/**
 * 0.12.32: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul.
 *
 * Bloecke und ihre Unterschluessel (gemessen 12.11.2026 an fb_vorgaben(), fb_fenster_vorgabe(),
 * fb_ansage_vorgaben() und fb_ansage_wert()): tts die Schluessel von ansage_werk_block() und die
 * Sprechtoken (ein gesichertes Sprechtoken weist die Pruefung ab), je weiterem Ziel
 * art/wo/laut/sprache/ein, ansage_regeln die von ansage_regeln_vorgaben(), ansage_haken
 * beschatten/geber, je Fenster die von fb_fenster_vorgabe() - einander zugeordnet ueber das Kuerzel.
 * raumflaechen traegt Raumnamen als Schluessel (dynamisch) und bleibt der Pruefung ueberlassen.
 * $namen sammelt die Namen beanstandeter Schluessel (X-3), nie Werte.
 */
function fb_sicherung_beschreibung(&$namen = null)
{
    if (!is_array($namen)) { $namen = array(); }
    $tts = array_merge(array_keys(ansage_werk_block()), ansage_geheim());
    $schluessel = array(
        'tts' => sicherung_block($tts, array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))))
                 + array('fehlt' => 'behalten', 'sichern' => 'ansage_sicherung_bereinigen'),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())) + array('fehlt' => 'behalten'),
        'ansage_haken' => sicherung_block(array('beschatten', 'geber')) + array('fehlt' => 'behalten'),
        'meldung'      => meld_sicherung_knoten(fb_ansage_anlaesse(), fb_meld_k()),     // 0.12.41
        'schaubild'    => schaubild_sicherung_knoten(array('t' => 'fb_t')),
        'fenster' => sicherung_liste(array_keys(fb_fenster_vorgabe()), 'kuerzel'),
        'raumflaechen' => sicherung_offen(),
        /* Gruppe 36 (0.12.20): eine Sicherung bis 0.12.19 kennt endpunkt_ein nicht - der geltende Wert
         * bleibt, eine alte Sicherung schaltet den HTTP-Weg nicht ab. */
        'endpunkt_ein' => array('fehlt' => 'behalten'),
    );
    /* Was aeltere Fassungen nicht kannten (fb_sicherung_freiwillig()): fehlt es, behaelt es den geltenden Wert
     * und wird genannt. Bis 0.12.33 mit Modul 1.2.0 galt fuer mqtt_praefix_alt, sonne_teilen und
     * befehle_mqtt_ein die Vorgabe (Entscheidung des Hausherrn 12.11.2026 "Ja, behalten", einheitlich mit
     * den uebrigen Linien). */
    foreach (array_diff(fb_sicherung_freiwillig(), array('endpunkt_ein')) as $f) {
        $schluessel[$f] = array('fehlt' => 'behalten');
    }
    return array(
        'kennzeichen' => 'LoxBerry-Plugin-Beschattung_Fensterbilanz',
        'hinweis' => fb_klartext('EINST.SICH_KOPF'),
        'home' => (string) fb_paths()['home'], 'ordner' => (string) fb_paths()['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => fb_vorgaben(),
        'schluessel' => $schluessel,
        /* 0.12.22: der Herkunftsvermerk der Sprechtoken und der Vermerk ansage_aus_datei kommen nie aus
         * einer Datei; das Zurueckspielen setzt sie aus dem geltenden Stand (index.php, fb_zurueck). */
        'nie_aus_datei' => array('ansage_token_herkunft', 'ansage_aus_datei'),
        'pruefen' => function ($k, $w) use (&$namen) {
            $n_k = array();
            $wm = fb_sicherung_wert($k, $w, $n_k);
            if (!$wm) { return ''; }
            foreach ($n_k ? $n_k : array($k) as $nk) { $namen[] = $nk; }
            return $wm;
        },
        'vorbehandeln' => 'fb_sicherung_vorbehandeln',
        'quer' => function ($neu, $r) use (&$namen) {
            /* Dieselben Querpruefungen wie der Speicher-Handler - erst, wenn jeder Wert fuer sich taugt. */
            if ($r['beanstandet']) { return array(); }
            $aus = array();
            if ((int) $neu['schwelle_aus'] >= (int) $neu['schwelle_ein']) {
                $aus[] = array('schwelle_ein', sprintf(fb_t('FEHLER.SCHWELLEN'), (int) $neu['schwelle_aus'], (int) $neu['schwelle_ein']));
                $namen[] = 'schwelle_ein';
                $namen[] = 'schwelle_aus';
            }
            if ((int) $neu['gewicht_raum'] + (int) $neu['gewicht_tag'] === 0) {
                $aus[] = array('gewicht_raum', fb_t('FEHLER.GEWICHTE_NULL'));
                $namen[] = 'gewicht_raum';
                $namen[] = 'gewicht_tag';
            }
            return $aus;
        },
        't' => 'fb_t',
        'e' => 'fb_e',
    );
}

/**
 * 0.12.32: Der Block tts vor der Pruefung - was bis 0.12.31 fb_ansage_sicherung_vor() an der rohen Datei
 * tat, jetzt nach dem Verwerfen unbekannter Unterschluessel: ein Block mit Sprechtoken oder mit einem
 * unzulaessigen Wert wird unbrauchbar gemacht (die Wertpruefung nennt ihn), sonst vervollstaendigt, und die
 * geltenden Sprechtoken bleiben. Fehlt der Block, behaelt das Modul den geltenden ('fehlt' => 'behalten').
 */
function fb_sicherung_vorbehandeln($bereit, $jetzt)
{
    if (!array_key_exists('tts', $bereit)) { return $bereit; }
    $j = fb_ansage_cfg();
    $jt = isset($j['tts']) && is_array($j['tts']) ? $j['tts'] : array();
    $g = '';
    $p = is_array($bereit['tts']) ? ansage_wert_pruefen($bereit['tts'], $g, fb_ansage_modi()) : null;
    if (!is_array($bereit['tts']) || ansage_sicherung_mangel($bereit['tts']) || $p === null) {
        $bereit['tts'] = 'ABGEWIESEN';
    } else {
        list($tv) = ansage_vervollstaendigen($p, 'aus');
        $bereit['tts'] = ansage_sicherung_tokens_behalten($tv, $jt);
    }
    return $bereit;
}

/**
 * X-3 (Verbesserungsbau 01.10.2026): die Sicherung, wie "Einstellungen
 * sichern" sie liefert - ein lesbarer Kopf (_hinweis, _plugin, _stand) und die
 * volle Konfiguration samt Wortzeichen. Eine Quelle fuer den Knopf und fuer
 * fb_rueckspiel_altwerte().
 */
function fb_sicherung_bauen()
{
    /* 0.12.32: Kopf und Inhalt baut das gemeinsame Sicherungsmodul (sicherung_bauen()). Der Kopf traegt
     * jetzt auch _fassung (Entscheidung des Hausherrn 12.11.2026) - gelesen aus der Plugin-Datenbank bzw.
     * der plugin.cfg, also keine fuenfte Stelle neben den vier, die Werkzeuge/fassung_setzen.py pflegt.
     * Nie ein Sprechtoken, nie der Herkunftsvermerk (0.12.22; Beschreibung: 'sichern', 'nie_aus_datei').
     * Die Warnung _warnung setzt der Handler fb_sichern wie bisher (fb_rueckspiel_altwerte()). */
    $d = sicherung_bauen(fb_sicherung_beschreibung(), fb_config());
    unset($d['_warnung']);
    return $d;
}

/**
 * X-3 (Verbesserungsbau 01.10.2026): wuerde die EIGENE Sicherung beim
 * Zurueckspielen abgewiesen? Sie geht durch DIESELBE Pruefung wie das
 * Zurueckspielen (fb_sicherung_lesen()). Rueckgabe: die Namen der Schluessel
 * mit Mangel (leer = besteht) - nie Werte. Der Name traegt bewusst kein
 * "sicherung" (Kettenwerkzeug, siehe BAUBERICHT).
 */
function fb_rueckspiel_altwerte($aus = null)
{
    if (!is_array($aus)) { $aus = fb_sicherung_bauen(); }
    $js = json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($js === false) { return array('-'); }
    $namen = array();
    list($neu, , , ) = fb_sicherung_lesen($js, $namen);
    return $neu === null ? $namen : array();
}

/**
 * Schluessel, die in einer Sicherung fehlen duerfen: reine Vermerke ohne
 * Wirkung auf den Betrieb, die aeltere Fassungen nicht kannten
 * (mqtt_praefix_alt seit 0.12.11, M4). Sie bleiben dann auf ihrer Vorgabe.
 */
function fb_sicherung_freiwillig()
{
    /* Sonne-1 (Verbesserungsbau 01.10.2026): 'sonne_teilen' kennen Sicherungen
     * bis 0.12.12 nicht. Gruppe 3 / MQTT (0.12.19): 'befehle_mqtt_ein' kennen Sicherungen bis 0.12.18
     * nicht. Fehlt einer davon, behaelt er seit 0.12.33 (Modul 1.2.1) den geltenden Wert; bis dahin galt die
     * Vorgabe 0 (Entscheidung des Hausherrn 12.11.2026 "Ja, behalten"). */
    /* Gruppe 36 (0.12.20): 'endpunkt_ein' kennen Sicherungen bis 0.12.19 nicht. Fehlt er, behaelt das Zurueckspielen
     * den geltenden Wert (htmlauth/index.php, fb_zurueck) - eine alte Sicherung schaltet den HTTP-Weg nicht ab. */
    /* 0.12.37 (E1, E2): 'pv_haus_ein' und 'sonne_raeume_ein' kennen Sicherungen bis 0.12.36 nicht. */
    return array('mqtt_praefix_alt', 'sonne_teilen', 'befehle_mqtt_ein', 'endpunkt_ein', 'pv_haus_ein', 'sonne_raeume_ein');
}

/**
 * Einen Wert der Sicherung pruefen - mit denselben Regeln wie das Formular.
 * Rueckgabe: Liste der Beanstandungen (leer = gueltig).
 */
function fb_sicherung_wert($k, $w, &$namen = null)
{
    $fb_aw = fb_ansage_wert($k, $w);     // 0.12.22
    if ($fb_aw !== null) { return $fb_aw ? array() : array(in_array($k, array('ansage_haken', 'ansage_aus_datei'), true) ? sprintf(fb_t('EINST.SICH_W_HAKEN'), $k) : fb_ansage_warum((string) $k, $w)); }
    if (!is_array($namen)) { $namen = array(); }     // X-3: Namen, nie Werte
    $zf = fb_zahlfelder();
    if (isset($zf[$k])) {
        list(, $grund) = fb_zahl_pruefen($w, $zf[$k][0], $zf[$k][1], $zf[$k][2]);
        return $grund === '' ? array() : array(fb_sich_zahlmeldung($k, $w, $grund, $zf[$k]));
    }
    if (in_array($k, fb_haken_felder(), true)) {
        return fb_haken_ok($w) ? array() : array(sprintf(fb_t('EINST.SICH_W_HAKEN'), $k));
    }
    switch ($k) {
        case 'aktionstoken':
            return ($w === '' || fb_token_gueltig($w)) ? array() : array(fb_t('EINST.SICH_W_TOKEN'));
        case 'mqtt_topic':
            /* 0.12.41: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular. */
            if (fb_thema_gueltig($w) && hb_bereich($w) !== '') {
                return array($k . ': ' . sprintf(fb_t('HAUSBEREICH.SICH_W'), hb_bereich($w)));
            }
            return fb_thema_gueltig($w) ? array() : array(sprintf(fb_t('EINST.SICH_W_THEMA'), $k));
        case 'mqtt_praefix_alt':
            return ($w === '' || fb_thema_gueltig($w)) ? array()
                : array(sprintf(fb_t('EINST.SICH_W_THEMA'), $k));
        case 'himmelsmodell':
            return (is_string($w) && in_array($w, array('isotrop', 'hdkr'), true)) ? array()
                : array(sprintf(fb_t('EINST.SICH_W_AUSWAHL'), $k, fb_sich_zeigen($w), 'isotrop, hdkr'));
        case 'raumflaechen':
            if (!is_array($w)) { return array(sprintf(fb_t('EINST.SICH_W_LISTE'), $k)); }
            $m = array();
            foreach ($w as $r => $q) {
                if (preg_match('/^[a-z0-9_]{1,20}\z/', (string) $r) !== 1) {
                    $m[] = sprintf(fb_t('EINST.SICH_W_TEXT'), $k . '.' . fb_sich_zeigen($r));
                    $namen[] = $k;
                    continue;
                }
                list(, $grund) = fb_zahl_pruefen($q, 0.1, 1000.0, 1);
                if ($grund !== '') {
                    $namen[] = $k . '.' . $r;
                    $m[] = fb_sich_zahlmeldung($k . '.' . $r, $q, $grund,
                                               array(0.1, 1000, 1, 'EINST.L_RAUMFLAECHE'));
                }
            }
            return $m;
        case 'fenster':
            return fb_sicherung_fenster($w, $namen);
    }
    return array();
}

/** Die Meldung zu einer abgewiesenen Zahl der Sicherung. */
function fb_sich_zahlmeldung($k, $w, $grund, $feld)
{
    if ($grund === 'ganz') { return sprintf(fb_t('EINST.SICH_W_GANZ'), $k, fb_sich_zeigen($w)); }
    if ($grund === 'stellen') {
        return sprintf(fb_t('EINST.SICH_W_STELLEN'), $k, fb_sich_zeigen($w), (int) $feld[2]);
    }
    if ($grund === 'bereich') {
        return sprintf(fb_t('EINST.SICH_W_BEREICH'), $k, fb_sich_zeigen($w), $feld[0], $feld[1]);
    }
    return sprintf(fb_t('EINST.SICH_W_ZAHL'), $k, fb_sich_zeigen($w));
}

/**
 * Die Fensterliste der Sicherung: eine Liste von Zeilen, jede mit den Feldern
 * aus fb_fenster_vorgabe() und denselben Regeln wie die Fenstertabelle.
 * Fehlende Felder einer Zeile treten auf ihre Vorgabe (fb_config_richten()),
 * unbekannte werden beanstandet. Ein doppeltes Kuerzel wird beanstandet wie
 * im Formular - bis 0.12.10 leerte fb_config_richten() es still.
 */
function fb_sicherung_fenster($w, &$namen = null)
{
    if (!is_array($namen)) { $namen = array(); }     // X-3: Namen, nie Werte
    if (!is_array($w)) { $namen[] = 'fenster'; return array(sprintf(fb_t('EINST.SICH_W_LISTE'), 'fenster')); }
    $m = array();
    if (count($w) > FB_FENSTER) {
        $m[] = sprintf(fb_t('EINST.SICH_W_ZUVIELE'), count($w), FB_FENSTER);
        $namen[] = 'fenster';
    }
    $vorgabe = fb_fenster_vorgabe();
    $zf = fb_fenster_zahlfelder();
    $gesehen = array();
    foreach ($w as $i => $f) {
        if (!is_int($i) || $i < 0 || $i >= FB_FENSTER) {
            $m[] = sprintf(fb_t('EINST.SICH_W_ZEILE'), 0,
                           sprintf(fb_t('EINST.SICH_FREMD'), 'fenster.' . fb_sich_zeigen($i)));
            $namen[] = 'fenster';
            continue;
        }
        $nr = $i + 1;
        if (!is_array($f)) {
            $m[] = sprintf(fb_t('EINST.SICH_W_ZEILE'), $nr, sprintf(fb_t('EINST.SICH_W_LISTE'), 'fenster'));
            $namen[] = 'fenster.' . $nr;
            continue;
        }
        foreach ($f as $fk => $fw) {
            $fk = (string) $fk;
            $z = '';
            if (!array_key_exists($fk, $vorgabe)) {
                $z = sprintf(fb_t('EINST.SICH_FREMD'), $fk);
            } elseif (isset($zf[$fk])) {
                list(, $grund) = fb_zahl_pruefen($fw, $zf[$fk][0], $zf[$fk][1], $zf[$fk][2]);
                if ($grund !== '') { $z = fb_sich_zahlmeldung($fk, $fw, $grund, $zf[$fk]); }
            } elseif (in_array($fk, array('aktiv', 'raumwerte', 'daemmen'), true)) {
                if (!fb_haken_ok($fw)) { $z = sprintf(fb_t('EINST.SICH_W_HAKEN'), $fk); }
            } elseif ($fk === 'kuerzel') {
                if (!is_string($fw) || preg_match('/^[A-Za-z0-9_]{0,16}\z/', $fw) !== 1) {
                    $z = sprintf(fb_t('EINST.SICH_W_TEXT'), $fk);
                }
            } elseif ($fk === 'raum') {
                if (!is_string($fw) || preg_match('/^[a-z0-9_]{0,20}\z/', $fw) !== 1) {
                    $z = sprintf(fb_t('EINST.SICH_W_TEXT'), $fk);
                }
            } elseif (!is_string($fw) || preg_match('/[\x00-\x1F\x7F"\']/', $fw) === 1) {
                // name, horizont: Text ohne Steuer- und Anfuehrungszeichen
                $z = sprintf(fb_t('EINST.SICH_W_TEXT'), $fk);
            }
            if ($z !== '') { $m[] = sprintf(fb_t('EINST.SICH_W_ZEILE'), $nr, $z); $namen[] = 'fenster.' . $nr . '.' . $fk; }
        }
        if (isset($f['kuerzel']) && is_string($f['kuerzel']) && $f['kuerzel'] !== '') {
            $gross = strtoupper($f['kuerzel']);
            if (isset($gesehen[$gross])) {
                $m[] = sprintf(fb_t('EINST.SICH_W_DOPPELT'), $nr, $f['kuerzel'], $gesehen[$gross]);
                $namen[] = 'fenster.' . $nr . '.kuerzel';
            } else {
                $gesehen[$gross] = $nr;
            }
        }
    }
    return $m;
}

/* ==================================================================
 * Gruppe 3 / MQTT (0.12.19; Musterprojekt/entwurf_gruppe3_fb.txt, ENTSCHEIDUNGEN_GRUPPE3_MQTT.md Punkt 3)
 *
 * Werte gehen ueber das MQTT-Gateway in einfache Virtuelle Eingaenge (Name = Name, den das Gateway vergibt), nicht
 * mehr in eine Importvorlage (Nachtrag 2 Gruppe 1, Regeln/07 R2_078). Die Messwerte aus Loxone kommen ueber die
 * gemeinsame Befehlsbruecke (bin/befehlsbruecke.php, Tabelle bin/befehle_zuordnung.php) an DIESELBE Funktion wie der
 * HTTP-Endpunkt (fb_melden_ausfuehren()). Der HTTP-Weg bleibt fuer bestehende Anlagen unveraendert.
 * Neu dazu das Lebenszeichen <praefix>/status/ok|ts|zaehler in jedem Lauf (fb_mqtt_senden()) und in jedem
 * Cron-Lauf, der nicht rechnet (bin/fb_lauf.php -> fb_lebenszeichen_senden()).
 * ================================================================== */

/**
 * Einen Messwert annehmen und, wenn der Rechentakt es erlaubt, rechnen - der Rumpf des Endpunkts
 * (webfrontend/html/index.php, aktion=melden) bis 0.12.19, unveraendert herausgezogen, damit HTTP-Weg und
 * Befehlsbruecke dieselbe Pruefung durchlaufen (Entwurf fb 3.2). $name kommt klein geschrieben (der Endpunkt
 * schreibt ihn klein, die Bruecke bildet ihn aus kleinen Ebenen), $quelle 'http' oder 'mqtt' (nur fuer die Lesbarkeit
 * des Aufrufs; geprueft wird gleich). Schreibt nie nach config/ (fb_config(false), fb_lauf(false, false)).
 * Rueckgabe array(ok, Grund, gerechnet): Grund 'AKTUALISIERUNG' waehrend einer Aktualisierung (nichts angenommen),
 * sonst der Grund aus fb_messwert_setzen() (NAME_UNBEKANNT, WERT_AUSSERHALB ...), bei Erfolg 'OK'.
 */
function fb_melden_ausfuehren($name, $wert, $quelle = 'http', $cfg = null)
{
    if (fb_upgrade_laeuft()) {
        return array(false, 'AKTUALISIERUNG', false);
    }
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    list($ok, $grund) = fb_messwert_setzen($name, $wert, $cfg);
    if (!$ok) {
        return array(false, $grund, false);
    }
    /* Nach der Annahme rechnen - aber nur, wenn der Rechentakt es erlaubt. Loxone schickt bei einem Wetterwechsel
     * ein Dutzend Werte in derselben Sekunde los; ohne den Mindestabstand rechnete das Plugin ein Dutzend Mal und
     * schickte ein Dutzend MQTT-Salven. */
    list($gerechnet, ) = fb_lauf(false, false);   // legt nichts an
    return array(true, 'OK', (bool) $gerechnet);
}

/**
 * Gilt der Stand nach seinem Alter? Dieselbe Grenze wie seit 0.12.11 in fb_zeile() (C4): hoechstens das Dreifache
 * des Takts (900 s), das Messwert-Hoechstalter darf sie enger machen. Ein Stand mehr als FB_ZUKUNFT_TOLERANZ in der
 * Zukunft oder ohne Stempel gilt nicht (a1). EINE Funktion fuer die Statuszeile (HTTP) und status/ok (MQTT).
 */
function fb_status_alter_gilt($stand, $hoechstalter)
{
    if (!is_array($stand) || !isset($stand['ts']) || (int) $stand['ts'] <= 0) { return false; }
    $roh = time() - (int) $stand['ts'];
    if ($roh < -FB_ZUKUNFT_TOLERANZ) { return false; }
    return max(0, $roh) <= min((int) $hoechstalter, 3 * FB_TAKT);
}

/**
 * <praefix>/status/ok (Entwurf fb 2.2 a, E6): dieselbe Frage wie OK der Statuszeile - der Stand sagt ok (alle
 * Pflicht-Messwerte frisch, mindestens ein Fenster) UND er gilt nach seinem Alter. Rueckgabe 1 oder 0.
 */
function fb_status_ok($stand, $hoechstalter)
{
    return (is_array($stand) && !empty($stand['ok']) && fb_status_alter_gilt($stand, $hoechstalter)) ? 1 : 0;
}

/** Der Zaehler des Lebenszeichens, nur gelesen (Reiter Test, Kongruenzprobe); -1, solange es keinen gibt. */
function fb_lebenszeichen_lesen()
{
    $d = fb_json_lesen(fb_paths()['datadir'] . '/lebenszeichen.json');
    return (isset($d['zaehler']) && is_int($d['zaehler']) && $d['zaehler'] >= 0 && $d['zaehler'] <= 999)
        ? $d['zaehler'] : -1;
}

/**
 * Den Zaehler des Lebenszeichens eins weiter (0 ... 999, dann wieder 0) und zurueckgeben - unter einer EIGENEN
 * Sperre (lebenszeichen.lock), nicht lauf.lock: sonst blockierte der Cron einen Lauf aus dem Endpunkt (Entwurf fb
 * 2.2 a). Rueckgabe null, wenn der Datenordner nicht anzulegen oder die Datei nicht zu schreiben ist - dann geht kein
 * Lebenszeichen hinaus, und Loxone meldet es (Analogwertvalidierung), statt einen erfundenen Zaehler zu sehen.
 */
function fb_lebenszeichen_naechster()
{
    $p = fb_paths();
    if (!is_dir($p['datadir']) && !@mkdir($p['datadir'], 0775, true) && !is_dir($p['datadir'])) { return null; }
    $fp = @fopen($p['datadir'] . '/lebenszeichen.lock', 'c+');
    if ($fp !== false) { @flock($fp, LOCK_EX); }
    $d = fb_json_lesen($p['datadir'] . '/lebenszeichen.json');
    $n = (isset($d['zaehler']) && is_int($d['zaehler']) && $d['zaehler'] >= 0 && $d['zaehler'] <= 999)
        ? ($d['zaehler'] + 1) % 1000 : 0;
    $ok = fb_json_schreiben($p['datadir'] . '/lebenszeichen.json', array('zaehler' => $n, 'ts' => time()), 0644);
    if ($fp !== false) { @flock($fp, LOCK_UN); fclose($fp); }
    return $ok ? $n : null;
}

/**
 * Nur das Lebenszeichen senden (status/ok, status/ts, status/zaehler) - fuer den Cron-Lauf, der wegen des
 * Rechentakts oder einer belegten Sperre NICHT rechnet (bin/fb_lauf.php; Entwurf fb 2.2 a, E5). Damit kommt es
 * spaetestens alle 300 s, auch wenn der Rechentakt groesser eingestellt ist. Gleiche UDP-Form wie fb_mqtt_senden(),
 * nie retained. Rueckgabe: Zahl der gesendeten Datagramme.
 */
function fb_lebenszeichen_senden($cfg, $stand)
{
    if (empty($cfg['mqtt_ein'])) { return 0; }
    $z = fb_mqtt_zustand();
    if ($z['udpport'] < 1 || $z['udpport'] > 65535 || !function_exists('socket_create')) { return 0; }
    $zaehler = fb_lebenszeichen_naechster();
    if ($zaehler === null) {
        fb_log_wenn_neu('lebenszeichen', 'Lebenszeichen: der Zaehler liess sich nicht schreiben ('
            . fb_paths()['datadir'] . '/lebenszeichen.json) - es geht keines hinaus.');
        return 0;
    }
    $s = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
    if (!$s) { return 0; }
    $praefix = (string) $cfg['mqtt_topic'];
    $n = 0;
    $erste = true;
    foreach (fb_lebenszeichen_nachrichten($cfg, $stand, $zaehler) as $k => $v) {
        $msg = 'publish ' . fb_mqtt_thema($praefix . '/' . $k) . ' ' . fb_mqtt_wert_saeubern($v);
        if ($erste) { $erste = false; } else { usleep(FB_MQTT_ABSTAND); }
        if (@socket_sendto($s, $msg, strlen($msg), 0, '127.0.0.1', $z['udpport']) !== false) { $n++; }
    }
    socket_close($s);
    return $n;
}

/** Die drei Themen des Lebenszeichens - EINE Quelle fuer fb_mqtt_nachrichten() und fb_lebenszeichen_senden(). */
function fb_lebenszeichen_nachrichten($cfg, $stand, $zaehler)
{
    return array(
        'status/ok'      => fb_status_ok($stand, isset($cfg['hoechstalter']) ? (int) $cfg['hoechstalter'] : 900),
        'status/ts'      => time(),
        'status/zaehler' => (int) $zaehler,
    );
}

/**
 * Der Name, den das MQTT-Gateway (V1 und V2) dem Thema <praefix>/<thema> gibt: "/", Leerzeichen und "%" werden "_"
 * (Regeln/07, Gedaechtnis mqtt-gateway-v2-verhalten); gebaut aus fb_mqtt_thema() wie beim Senden. Das Kuerzel behaelt
 * seine Schreibweise: fenster/WZ/urteil -> fenster_WZ_urteil.
 */
function fb_mqtt_gateway_name($thema, $cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    return str_replace(array('/', ' ', '%'), '_', fb_mqtt_thema((string) $cfg['mqtt_topic'] . '/' . $thema));
}

/**
 * Die Namenstabelle (Entwurf fb 2.4) - EINE Liste fuer die Namenstabelle (Reiter Einbindung, Schritt 3), die
 * Hakenliste fuer Gateway V2 (Schritt 2) und die Selbstpruefung. Welche Zweige es gibt, entscheidet fb_mqtt_themen()
 * (dieselbe Funktion, die Senden und Reiter MQTT speist); hier steht nur die Reihenfolge und die Bedeutung.
 * Je Eintrag array('thema' (ohne Praefix, Kuerzel eingesetzt), 'name' (Gateway), 'bedeutung' (Sprachschluessel),
 * 'bereich', 'art' zahl|text, 'gruppe' global|fenster|bestand, 'fenster' (Name oder ''), 'haken' (V2-Hakenliste),
 * 'quelle' dienst|bruecke, 'muster' (steht auf einer Seite des Musterprojekts)).
 * Musterprojekt mit einem Fenster und allen Zweigen: 16 + 12 = 28 Haken, 27 davon auf den Seiten (status/befehle
 * wahlweise). "Bestand" (ok, herz, ts, status/ts) geht weiter hinaus, steht aber nicht in der Hakenliste.
 * Seit 0.12.21 (Nachtwelle N3) traegt jeder Eintrag 'noncached' (aus fb_mqtt_noncached(), nur bei Haken) - die
 * Spalte Noncached der Hakenliste und der Selbsttest gegen subscriptions.json lesen ihn hier.
 */
function fb_mqtt_namen($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    $themen = fb_mqtt_themen_fuer($cfg);
    $summe = fb_summenfelder($cfg);
    $felder = fb_felder($cfg);
    $bereich = function ($info) {
        return $info[1] . ' … ' . $info[2] . ($info[0] !== '' ? ' ' . $info[0] : '');
    };
    $aus = array();
    $neu = function ($thema, $schl, $ber, $art, $gruppe, $fenster, $quelle) use (&$aus, $cfg) {
        $aus[] = array('thema' => $thema, 'name' => fb_mqtt_gateway_name($thema, $cfg), 'bedeutung' => $schl,
                       'bereich' => $ber, 'art' => $art, 'gruppe' => $gruppe, 'fenster' => $fenster,
                       'haken' => $gruppe !== 'bestand', 'quelle' => $quelle,
                       'muster' => $gruppe !== 'bestand' && $quelle !== 'bruecke',
                       'noncached' => $gruppe !== 'bestand' && in_array($thema, fb_mqtt_noncached(), true));
    };
    $neu('status/ok', 'FB_MQTT.STATUS_OK', '0/1', 'zahl', 'global', '', 'dienst');
    $neu('status/zaehler', 'FB_MQTT.STATUS_ZAEHLER', '0 … 999', 'zahl', 'global', '', 'dienst');
    $neu('status/befehle', 'FB_MQTT.STATUS_BEFEHLE', '1 / 0 / -1', 'zahl', 'global', '', 'bruecke');
    /* Thema => Feld der Statuszeile (fb_summenfelder()), aus dem Einheit und Bereich kommen - eine Quelle mit der
     * HTTP-Vorlage. */
    foreach (array('fenster_anzahl' => 'FENSTER', 'beschatten_anzahl' => 'BESCHATTEN',
                   'beschatten30_anzahl' => 'BESCHATTEN30', 'blendung_anzahl' => 'BLENDUNG',
                   'daemmen_anzahl' => 'DAEMMEN', 'nicht_gefahren' => 'NICHT_GEFAHREN',
                   'sonne_hoehe' => 'SONNE_H', 'sonne_azimut' => 'SONNE_AZ', 'saison' => 'SAISON',
                   'strahlung' => 'STRAHLUNG', 'wh_tag' => 'WH_TAG', 'pv_abweichung' => 'PV_ABW') as $t => $feld) {
        if (!isset($themen[$t])) { continue; }
        $neu($t, $themen[$t], isset($summe[$feld]) ? $bereich($summe[$feld]) : '', 'zahl', 'global', '', 'dienst');
    }
    if (isset($themen['bericht'])) {
        $neu('bericht', $themen['bericht'], 'Text, „-“ ohne', 'text', 'global', '', 'dienst');
    }
    $je = array('urteil' => 'URTEIL', 'beschatten' => 'BESCHATTEN', 'grund' => 'GRUND', 'watt' => 'WATT',
                'glas' => 'GLAS', 'wh' => 'WH', 'urteil30' => 'URTEIL30', 'beschatten30' => 'BESCHATTEN30',
                'blendung' => 'BLENDUNG', 'daemmen' => 'DAEMMEN', 'gefahren' => 'GEFAHREN');
    foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
        $k = (is_array($f) && isset($f['kuerzel'])) ? (string) $f['kuerzel'] : '';
        if ($k === '') { continue; }
        $wer = trim((string) $f['name']) !== '' ? trim((string) $f['name']) : $k;
        foreach ($je as $t => $feld) {
            if (!isset($themen['<kuerzel>/' . $t])) { continue; }
            $neu($k . '/' . $t, $themen['<kuerzel>/' . $t], isset($felder[$feld]) ? $bereich($felder[$feld]) : '',
                 'zahl', 'fenster', $wer, 'dienst');
        }
        if (isset($themen['<kuerzel>/begruendung'])) {
            $neu($k . '/begruendung', $themen['<kuerzel>/begruendung'], 'Text, „-“ ohne', 'text', 'fenster', $wer,
                 'dienst');
        }
    }
    foreach (array('ok' => '0/1', 'herz' => '-1 … 43200 min', 'ts' => 's', 'status/ts' => 's') as $t => $ber) {
        if (!isset($themen[$t])) { continue; }
        $neu($t, $themen[$t], $ber, 'zahl', 'bestand', '', 'dienst');
    }
    return $aus;
}

/**
 * fb_mqtt_themen() fuer eine BESTIMMTE Konfiguration: dieselbe Liste, aber die Zweige nach $cfg statt nach der
 * gespeicherten Konfiguration (fb_mqtt_themen() liest fb_config(false)). Fuer die Namenstabelle und den Selbsttest.
 */
function fb_mqtt_themen_fuer($cfg)
{
    /* Gruppe 36 (0.12.20, T2-C): nur noch ein Name fuer fb_mqtt_themen($cfg) - die Zweige stehen an EINER Stelle. */
    return fb_mqtt_themen($cfg);
}

/**
 * Selbstpruefung "Namenstabelle" (Entwurf fb 2.4, Gegenstueck zu fb_mqtt_kongruent()): jeder Name der Tabelle gehoert
 * zu einem Thema der Themenliste (fb_mqtt_themen_fuer(), dieselbe Quelle wie das Senden), und jedes Thema der Liste
 * steht in der Tabelle - je eingerichtetem Fenster eingesetzt. status/befehle sendet die Bruecke und zaehlt nicht.
 * Rueckgabe array(Zahl der Namen, nur in der Tabelle[], nur in der Themenliste[]).
 */
function fb_mqtt_namen_pruefen($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    $namen = fb_mqtt_namen($cfg);
    $soll = array();
    foreach (fb_mqtt_themen_fuer($cfg) as $thema => $schl) {
        if (strpos($thema, '<kuerzel>') === false) { $soll[] = $thema; continue; }
        foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
            if (is_array($f) && isset($f['kuerzel']) && (string) $f['kuerzel'] !== '') {
                $soll[] = str_replace('<kuerzel>', (string) $f['kuerzel'], $thema);
            }
        }
    }
    $ist = array();
    foreach ($namen as $e) {
        if ($e['quelle'] === 'dienst') { $ist[] = $e['thema']; }
    }
    return array(count($namen), array_values(array_diff($ist, $soll)), array_values(array_diff($soll, $ist)));
}

/**
 * Nachtwelle N3 (0.12.21): die Themen, die unter MQTT-Gateway V2 "Noncached" brauchen - EINE Quelle fuer die
 * Namenstabelle (fb_mqtt_namen(), Feld 'noncached'), die Spalte Noncached der Hakenliste (Reiter Einbindung, Schritt 2)
 * und den Selbsttest gegen subscriptions.json. status/ok kommt mit jedem Lauf mit meist gleichem Wert, status/befehle
 * schickt der Waechter der Befehlsbruecke jede Minute mit gleichem Wert. Gateway V2 unterdrueckt einen gleichen Wert
 * (Dedup) - ohne "Noncached" fehlten beide nach einem Neustart des Miniservers, bis sie sich aendern (wie Govee E6,
 * Robonect E9). status/zaehler aendert sich bei jedem Lauf und braucht es nicht; die Zustaende der Fenster bringt der
 * reconnect beim Systemstart des Musterprojekts.
 */
function fb_mqtt_noncached()
{
    return array('status/ok', 'status/befehle');
}

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function fb_mqtt_v2_abos($daten)
{
    return gesund_abos($daten);
}

/**
 * Nachtwelle N3 (0.12.21): Soll gegen Ist (Rein). Soll sind die Eintraege der Namenstabelle mit 'haken' - dieselbe
 * Liste wie die Hakenliste im Reiter Einbindung, Schritt 2 -, das Thema voll mit Praefix wie beim Senden
 * (fb_mqtt_thema()). Fehlt ein Thema in den Abos, steht es in fehlt[]; braucht es "Noncached" und hat es nicht, steht
 * es in ohne_nc[].
 * Traegt ein Datenpunkt ohne Noncached-Bedarf "Noncached", steht er in nc_zuviel[] und ist ein Fehler
 * (Hausform wie MGiSmart 1.1.28 mg_v2_haken_abgleich(), Vereinheitlichung 29.10.2026).
 * Rueckgabe array(ok bool, fehlt[], ohne_nc[], angehakt, soll, davon Noncached, nc_zuviel[]).
 */
function fb_mqtt_v2_abgleich(array $namen, array $abo, $praefix)
{
    $soll = array_map(function ($s) { $s['name'] = $s['thema']; return $s; }, fb_mqtt_v2_soll($namen, $praefix));
    list($gut, $fehlt, $ohne, $zuviel, $da, $n) = gesund_haken_abgleich($soll, $abo);
    return array($gut === 1, $fehlt, $ohne, $da, $n, count(array_filter(array_column($soll, 'noncached'))), $zuviel);
}

/** Die Themen, die im Gateway V2 einen Haken brauchen: array(thema, name, noncached). */
function fb_mqtt_v2_soll(array $namen, $praefix)
{
    $aus = array();
    foreach ($namen as $e) {
        if (empty($e['haken'])) { continue; }
        $t = fb_mqtt_thema((string) $praefix . '/' . $e['thema']);
        $aus[] = array('thema' => $t, 'name' => $e['name'], 'noncached' => !empty($e['noncached']));
    }
    return $aus;
}

/**
 * Nachtwelle N3 (0.12.21): die Zeile "MQTT-Gateway V2: Datenpunkte angehakt" der Selbstpruefung (Reiter Test).
 * Liest nur: general.json (Gatewayversion, fb_mqtt_zustand()) und config/system/subscriptions.json. Rueckgabe
 * array(true|false|null, Text): true = alle Datenpunkte der Hakenliste angehakt und die Noncached-Themen so markiert;
 * false = es fehlt etwas (die Themen werden genannt); null = trifft nicht zu (Gateway V1, MQTT im Plugin aus) oder
 * nicht feststellbar (Fassung oder Datei nicht lesbar).
 */
function fb_mqtt_v2_haken_lage($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    $m = fb_mqtt_zustand();
    $p = fb_paths();
    if ((int) $m['fassung'] === 0 || $p['home'] === '') { return array(null, fb_klartext('TEST.A_V2_UNKLAR')); }
    if ((int) $m['fassung'] < 2) { return array(null, fb_klartext('TEST.A_V2_V1')); }
    if (empty($cfg['mqtt_ein'])) { return array(null, fb_klartext('TEST.A_V2_MQTT_AUS')); }
    list($d, $zustand) = fb_json_lesen_geprueft($p['home'] . '/config/system/subscriptions.json');
    $abo = $zustand === 'ok' ? fb_mqtt_v2_abos($d) : null;
    if ($abo === null) {
        return array(null, sprintf(fb_klartext('TEST.A_V2_UNKLAR_DATEI'), 'config/system/subscriptions.json'));
    }
    list($ok, $fehlt, $ohne, $da, $soll, $nc, $zuviel) = fb_mqtt_v2_abgleich(fb_mqtt_namen($cfg), $abo, (string) $cfg['mqtt_topic']);
    if ($soll === 0) { return array(null, fb_klartext('TEST.A_V2_LEER')); }   // leere Hakenliste: kein Urteil
    if ($ok) { return array(true, sprintf(fb_klartext('TEST.A_V2_OK'), $soll, $nc)); }
    return array(false, sprintf(fb_klartext('TEST.A_V2_FEHLT'), $da, $soll, fb_liste_kurz($fehlt, 8),
                                fb_liste_kurz($ohne, 8))
        . ($zuviel ? ' ' . sprintf(fb_klartext('TEST.A_V2_NC_ZUVIEL'), fb_liste_kurz($zuviel, 8)) : ''));
}

/** Die Fakten fuer den Healthcheck (gesund.php); schreibt nichts. */
function fb_gesund_lage()
{
    $cfg = fb_config(false);
    $bereit = (bool) fb_fenster(false);
    $b = array($bereit ? null : gesund_b_einrichten(fb_klartext('ALLG.FENSTER')));
    if ($bereit) {
        $ort = abs((float) $cfg['breite']) >= 0.001 || abs((float) $cfg['laenge']) >= 0.001;
        $b[] = gesund_b_fehlt($ort ? array() : array(fb_klartext('EINST.L_BREITE'), fb_klartext('EINST.L_LAENGE')));
        $lauf = gesund_b_alter('LAUF', fb_alter(), max(900, 3 * (int) $cfg['rechentakt']));
        $b[] = $lauf;
        if ($ort && ($lauf === null || $lauf[0] === 6)) { $b = array_merge($b, fb_gesund_werte($cfg, $lauf === null ? fb_stand() : array())); }
    }
    $mqtt = !empty($cfg['mqtt_ein']);
    return array('bereit' => $bereit, 'befunde' => $b, 'gut' => gesund_gut('WERTE', fb_messwerte_alter()),
        'mqtt' => $mqtt ? 'udp' : '', 'haken' => $mqtt ? fb_mqtt_v2_soll(fb_mqtt_namen($cfg), $cfg['mqtt_topic']) : null);
}

/** Alter des juengsten gemeldeten Messwerts in s, -1 = keiner. */
function fb_messwerte_alter()
{
    $t = 0;
    foreach (fb_json_lesen(fb_paths()['messwerte']) as $w) {
        if (is_array($w) && isset($w['t'])) { $t = max($t, (int) $w['t']); }
    }
    return $t > 0 ? max(0, time() - $t) : -1;
}

/** Die Befunde zu den Messwerten aus Loxone und zu den eingeschalteten Gegenproben. */
function fb_gesund_werte($cfg, $stand)
{
    $ha = (int) $cfg['hoechstalter'];
    $werte = gesund_b_alter('WERTE', fb_messwerte_alter(), max(3600, 3 * $ha), $ha);
    $b = array($werte);
    $seit = gesund_laufzeit();
    if ($werte === null) {
        $fehlt = array_diff(isset($stand['fehlend']) && is_array($stand['fehlend']) ? $stand['fehlend'] : array(),
            isset($stand['verworfen']) ? array('strahlung') : array());
        $groessen = fb_messgroessen();
        $namen = array();
        foreach ($fehlt as $n) { $namen[] = isset($groessen[$n]) ? fb_klartext($groessen[$n][2]) : $n; }
        if ($namen) { $b[] = array($seit >= 0 && $seit <= $ha ? 6 : 4, sprintf(fb_klartext('GESUND.MESSWERTE'), gesund_aufzaehlung($namen))); }
    }
    if (isset($stand['verworfen'])) { $b[] = array(6, fb_klartext('GESUND.VERWORFEN')); }
    $pv = fb_pv_pruefen($cfg);
    if ($pv['warnt']) { $b[] = array(4, sprintf(fb_klartext('GESUND.PV'), $pv['abweichung'])); }
    $n = !empty($cfg['stellung_ein']) && isset($stand['nicht_gefahren']) ? (int) $stand['nicht_gefahren'] : 0;
    if ($n > 0) { $b[] = array(6, sprintf(fb_klartext('GESUND.STELLUNG'), $n)); }
    return $b;
}

/**
 * Die Messwert-Befehle der Bruecke mit konkreten Namen (Entwurf fb 3.3, E13): je Name aus fb_messwertnamen() ein
 * Befehl <praefix>/befehl/messwert/<groesse> bzw. .../ist/<raum>, .../grenze/<raum>, .../stellung/<kuerzel klein>.
 * Format aus fb_vorlage_format() (<v.0> ganz, <v.1> mit einer Nachkommastelle) - dieselbe Quelle wie die
 * HTTP-Vorlage. Titel fest deutsch (Sprachregel 13.10.2026), Form "Fensterbilanz <Messgroesse> (MQTT)".
 * Rueckgabe: Liste array('messwert' (Name wie im HTTP-Weg), 'befehl' (ohne Praefix), 'thema', 'titel', 'format',
 * 'kachel' (Sprachschluessel), 'pflicht' (bei dieser Konfiguration noetig)).
 */
function fb_befehl_namen($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    $groessen = array('strahlung' => array("Globalstrahlung", 'BEFEHL.K_STRAHLUNG'),
                      'prognose' => array("Tagesh\u{f6}chstwert heute", 'BEFEHL.K_PROGNOSE'),
                      'aussen' => array("Au\u{df}entemperatur", 'BEFEHL.K_AUSSEN'),
                      'prognose1' => array("Tagesh\u{f6}chstwert morgen", 'BEFEHL.K_PROGNOSE1'),
                      'pv_prognose' => array("PV-Prognose", 'BEFEHL.K_PV'));
    $pflicht = fb_messgroessen_pflicht($cfg);
    $aus = array();
    foreach (fb_messwertnamen($cfg) as $n) {
        $teile = explode('.', $n, 2);
        if (count($teile) === 1) {
            if (!isset($groessen[$n])) { continue; }
            $befehl = 'messwert/' . $n;
            $titel = 'Fensterbilanz ' . $groessen[$n][0] . ' (MQTT)';
            $kachel = $groessen[$n][1];
            $muss = in_array($n, $pflicht, true);
        } else {
            $befehl = 'messwert/' . $teile[0] . '/' . $teile[1];
            $wort = array('ist' => 'Raumtemperatur', 'grenze' => 'Beschattungsgrenze', 'stellung' => 'Stellung');
            if (!isset($wort[$teile[0]])) { continue; }
            /* Im Titel das Kuerzel so, wie es eingerichtet ist (WZ), nicht klein wie im Thema (wz). */
            $wer = $teile[1];
            if ($teile[0] === 'stellung') {
                foreach ((isset($cfg['fenster']) && is_array($cfg['fenster'])) ? $cfg['fenster'] : array() as $f) {
                    if (is_array($f) && isset($f['kuerzel']) && strtolower((string) $f['kuerzel']) === $teile[1]) {
                        $wer = (string) $f['kuerzel'];
                        break;
                    }
                }
            }
            $titel = 'Fensterbilanz ' . $wort[$teile[0]] . ' ' . $wer . ' (MQTT)';
            $kachel = 'BEFEHL.K_' . strtoupper($teile[0]);
            $muss = $teile[0] !== 'stellung';
        }
        $aus[] = array('messwert' => $n, 'befehl' => $befehl,
                       'thema' => fb_mqtt_thema((string) $cfg['mqtt_topic'] . '/befehl/' . $befehl),
                       'titel' => $titel, 'format' => fb_vorlage_format($n), 'kachel' => $kachel, 'pflicht' => $muss);
    }
    return $aus;
}

/**
 * Die Befehlsbruecke als Bibliothek laden (BB_NUR_LADEN; Stammfassung Werkzeuge/gemeinsam/befehlsbruecke.php,
 * byte-gleich unter bin/). Installiert liegt sie unter bin/plugins/<ordner>/, in einem Arbeitsordner unter bin/ neben
 * webfrontend/. Rueckgabe true, wenn bb_waechter() danach da ist. Muster bw_bruecke_laden() (Bewaesserung 0.9.44).
 */
function fb_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $p = fb_paths();
    $kand = array();
    if ($p['home'] !== '') { $kand[] = $p['bindir'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) {
            if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
            require_once $k;
            return function_exists('bb_waechter');
        }
    }
    return false;
}

/** Die Befehlsliste der Bruecke (bb_liste()). Rueckgabe array(Liste oder null, Fehlertext). */
function fb_bruecke_liste()
{
    if (!fb_bruecke_laden()) { return array(null, fb_t('BEFEHL.T_NICHT_DA')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(null, $fehler); }
    $GLOBALS['bb_zuordnung'] = $z;
    list($fehl) = bb_zuordnung_pruefen($z);
    if ($fehl) { return array(null, $fehl[0]); }
    return array(bb_liste($z, bb_einstellungen($z)), '');
}

/**
 * Die Bruecke sofort schalten (Reiter MQTT, nach dem Speichern; wie bw_bruecke_schalten()). Soll sie laufen (Haken
 * "Befehle ueber MQTT annehmen" und MQTT an): befehlsbruecke.sh start - startet nur nach --soll, nie als root, nie
 * waehrend eines Updates, nie zweimal. Soll sie nicht laufen und laeuft sie: stop. Grund: der Waechter startet nach
 * einem Start hoechstens alle 600 s neu (Neustart-Bremse der Stammfassung).
 * Rueckgabe array(rc oder null = nichts zu tun, 'start'|'stop'|'', Ausgabe).
 */
function fb_bruecke_schalten($cfg = null)
{
    if (!is_array($cfg)) { $cfg = fb_config(false); }
    if (!fb_bruecke_laden()) { return array(1, '', fb_t('BEFEHL.T_NICHT_DA')); }
    $p = bb_pfade();
    if (!$p) { return array(1, '', 'keine LoxBerry-Installation erkannt'); }
    if (!empty($cfg['befehle_mqtt_ein']) && !empty($cfg['mqtt_ein'])) {
        list($rc, $aus) = bb_sh($p, 'start');
        return array($rc, 'start', $aus);
    }
    if (!bb_dienste()) { return array(null, '', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    return array($rc, 'stop', $aus);
}

/**
 * Lage der Befehlsbruecke fuer den Reiter Test und den Reiter MQTT (Entwurf gemeinsam 2.11). Gemessen wird das
 * Erzeugnis wie im Waechter: Dienst laeuft (argumentweise), zustand.json juenger als 180 s, Abo steht.
 * Rueckgabe array(ok true/false/null, Text) - null heisst "aus" (Haken) und zaehlt nicht als bestanden.
 */
function fb_bruecke_lage()
{
    if (!fb_bruecke_laden()) { return array(false, fb_t('BEFEHL.T_NICHT_DA')); }
    list($soll, $grund) = bb_soll_ermitteln();
    if ($soll === 1) { return array(null, fb_t('BEFEHL.T_AUS')); }
    if ($soll !== 0) { return array(false, sprintf(fb_t('BEFEHL.T_DEFEKT'), $grund)); }
    $zu = bb_zustand_lesen();
    $pids = bb_dienste();
    $alter = (is_array($zu) && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if ($pids && $alter !== null && $alter <= BB_WACHE_GRENZE && !empty($zu['abo'])) {
        $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
        $txt = sprintf(fb_t('BEFEHL.T_LAEUFT'), implode(' ', $pids),
            is_string($zu['abo']) ? $zu['abo'] : fb_config(false)['mqtt_topic'] . '/befehl/#',
            isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0);
        $lz = isset($zu['letzter']) && is_array($zu['letzter']) ? $zu['letzter'] : null;
        if ($lz !== null && isset($lz['name'])) {
            $txt .= ' ' . sprintf(fb_t('BEFEHL.T_LETZTER'), (string) $lz['name'],
                isset($lz['ergebnis']) ? (string) $lz['ergebnis'] : '-',
                isset($lz['zeit']) ? max(0, time() - (int) $lz['zeit']) : 0);
        } else {
            $txt .= ' ' . fb_t('BEFEHL.T_KEINER');
        }
        return array(true, $txt);
    }
    $wie = !$pids ? 'kein Dienst' : ($alter === null ? 'kein Zustand' : ($alter > BB_WACHE_GRENZE
        ? 'Zustand ' . $alter . ' s alt' : 'ohne Abo' . (is_array($zu) && !empty($zu['fehler']) ? ': ' . $zu['fehler'] : '')));
    return array(false, sprintf(fb_t('BEFEHL.T_STEHT'), $wie));
}

/**
 * Die Vorlage der MQTT-Befehle (Entwurf fb 3.3, E13): eigener Ausgang "Fensterbilanz MQTT-Befehle" an
 * /dev/udp/<LoxBerry>/<Udpinport>, je Messwert dieser Einrichtung ein analoger Befehl mit Titel aus fb_befehl_namen()
 * und Befehl bei Analogwert "publish <praefix>/befehl/messwert/... <v.0|v.1>". Gebaut aus fb_messwertnamen() mit den
 * konkreten Raeumen und Fenstern - bb_vorlage() der Stammfassung legt fuer ein Muster ({raum}) nur einen Kommentar an.
 * Befehlszeile in der Form von bb_vorlage_befehl() (Analog, SourceValHigh/DestValHigh 10 wie eine Config-Ausfuhr).
 * Kein Wortzeichen: der Weg ist durch den Haken "Befehle ueber MQTT annehmen" geschuetzt.
 * Rueckgabe array(Name, Inhalt) oder array(Name, '') (Bruecke nicht ladbar). Seit 0.12.20 mit CRLF (Gruppe 36).
 */
function fb_vorlage_befehle()
{
    list($l) = fb_bruecke_liste();
    if ($l === null) { return array('VQ_fensterbilanz_mqtt.xml', ''); }
    $cfg = fb_config(false);
    $h = fb_host();
    if (substr_count($h, ':') === 1) { $h = substr($h, 0, strpos($h, ':')); }
    $bp = bb_pfade();
    $port = $bp ? bb_broker($bp)['udpin'] : 11884;
    if (!$bp) {
        $m = fb_mqtt_zustand();
        if (!empty($m['udpport'])) { $port = (int) $m['udpport']; }
    }
    $x = array('<?xml version="1.0" encoding="utf-8"?>');
    $x[] = '<VirtualOut HintText="" Title="' . bb_xml('Fensterbilanz MQTT-Befehle') . '" Comment="'
         . bb_xml(fb_klartext('BEFEHL.VQ_KOPF_KOMMENTAR')) . '" Address="'
         . bb_xml('/dev/udp/' . $h . '/' . (int) $port) . '" CmdInit="" CloseAfterSend="true" CmdSep="">';
    $x[] = "\t" . '<Info templateType="3" minVersion="17010727"/>';
    foreach (fb_befehl_namen($cfg) as $b) {
        $x[] = bb_vorlage_befehl($b['titel'], fb_kachel($b['kachel']),
            'publish ' . $b['thema'] . ' ' . $b['format'], '', true);
    }
    $x[] = '</VirtualOut>';
    /* Gruppe 36 (0.12.20, Entscheidung 5): CRLF wie die _Test.xml-Ausfuhren der Loxone Config (Regeln/07) und wie
     * bb_vorlage() der Stammfassung 1.0.2. Inhalt sonst byte-gleich; XML liest CRLF und LF gleich, ein Neuimport ist
     * nicht noetig. Der Reiter Test prueft LF == CRLF fuer alle drei Vorlagen. */
    return array('VQ_fensterbilanz_mqtt.xml', implode("\r\n", $x) . "\r\n");
}

/**
 * 0.12.41 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function fb_pruef_praefix_haus($cfg)
{
    $p = (isset($cfg['mqtt_topic']) && (string) $cfg['mqtt_topic'] !== '' ? (string) $cfg['mqtt_topic'] : 'fenster');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_ein']))) {
            return array(-1, sprintf(fb_t('HAUSBEREICH.A_AUS'), strval($p), strval($b)));
        }
        return array(0, sprintf(fb_t('HAUSBEREICH.A_NEIN'), strval($p), strval($b)));
    }
    return array(1, sprintf(fb_t('HAUSBEREICH.A_JA'), strval($p)));
}

/**
 * 0.12.41: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function fb_praefix_haus_melden($cfg, $merk = null)
{
    $p = (isset($cfg['mqtt_topic']) && (string) $cfg['mqtt_topic'] !== '' ? (string) $cfg['mqtt_topic'] : 'fenster');
    if ($merk === null) {
        $merk = fb_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        fb_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('fb_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (0.12.41, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23.11.2026 ("haus/meldung (Empfehlung)", "Wie empfohlen"): dieselben
 * Anlaesse wie die Ansage, eigener Haken je Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung legt
 * einen Anlass hin, wenn Ansage ODER Meldung ihn will (fb_ansage_anlass_an()); der Sender trennt die Wege wieder.
 */

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function fb_meld_haken_vorgabe()
{
    return array('beschatten' => 1, 'geber' => 1);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function fb_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    list($b) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, fb_ansage_anlaesse(), fb_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function fb_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    list(, $f) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, fb_ansage_anlaesse(), fb_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function fb_meld_k()
{
    return fb_ansage_k();
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function fb_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $anl = fb_ansage_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !fb_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function fb_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = fb_ansage_cfg(); }
    $b = fb_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, fb_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        fb_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function fb_meld_test()
{
    $r = meld_testmeldung(fb_meld_k());
    fb_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}
}
