<?php
/**
 * Fensterbilanz - der Lauf aus dem Cron
 *
 * Rechnet das Urteil je Fenster, legt es in stand.json ab und schickt es an
 * das MQTT-Gateway. Aufgerufen aus cron/cron.05min; ein zweiter Weg fuehrt
 * ueber den Endpunkt, wenn Loxone einen neuen Messwert abliefert.
 *
 * Aufruf von Hand (das gehoert nach jeder Installation einmal gemacht) -
 * ueber die Umgebungsvariable und nicht ueber einen abgeschriebenen
 * Systempfad, damit hier kein fest verdrahteter Pfad steht:
 *     php $LBHOMEDIR/bin/plugins/fensterbilanz/fb_lauf.php
 *     echo $?
 *
 * WARUM DIE BIBLIOTHEK UEBER EINE KANDIDATENLISTE GESUCHT WIRD
 * -----------------------------------------------------------
 * Im entpackten Archiv liegen bin/ und webfrontend/ nebeneinander,
 * installiert liegen sie in getrennten Baeumen:
 *
 *     Archiv       bin/                     webfrontend/html/
 *     installiert  bin/plugins/<ordner>/    webfrontend/html/plugins/<ordner>/
 *
 * Ein require mit einer festen Zahl von ".." geht deshalb NUR im Archiv
 * auf. Installiert stirbt das Skript in der ersten Zeile - und weil der
 * Cron nach /dev/null schreibt, merkt das niemand. Genau daran ist in
 * diesem Haus ein Hintergrunddienst ueber acht Fassungen kein einziges Mal
 * gelaufen.
 *
 * Findet keiner der Kandidaten etwas, wird auf die FEHLERAUSGABE
 * geschrieben, welche Datei wo gesucht wurde, und mit Rueckgabewert 1
 * beendet - nicht stillschweigend weitergelaufen.
 *
 * WELCHE LAGE GILT, ENTSCHEIDET SEIT 0.12.10 DER EIGENE ABLAGEORT: liegt
 * diese Datei unter .../plugins/<ordner>, ist sie installiert, sonst liegt
 * sie in einem ausgepackten Archiv - je genau ein Kandidat. Bis 0.12.9 wurden
 * drei der Reihe nach probiert, der zweite VOR der eigenen Bibliothek: aus
 * einem Archiv unter / war das /webfrontend/html/plugins/bin/fb_lib.php ab
 * der Laufwerkswurzel, und was dort lag, lief als Bibliothek (in WSL
 * gemessen, Pruefung-Beschattung_Fensterbilanz-0.12.10, Fall T3). Der erste
 * nahm $LBHOMEDIR, gleich wo diese Datei lag. Bauart htmlauth/index.php aus
 * ZendureSolarFlow 0.9.26.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

if (basename(dirname(__DIR__)) === 'plugins') {
    $fb_kandidaten = array(dirname(dirname(dirname(__DIR__)))
                     . '/webfrontend/html/plugins/' . basename(__DIR__) . '/fb_lib.php');
} else {
    $fb_kandidaten = array(dirname(__DIR__) . '/webfrontend/html/fb_lib.php');
}

$fb_lib = '';
foreach ($fb_kandidaten as $fb_k) {
    if (is_file($fb_k)) { $fb_lib = $fb_k; break; }
}
if ($fb_lib === '') {
    fwrite(STDERR, "Fensterbilanz: fb_lib.php wurde nicht gefunden. Gesucht wurde unter:\n");
    foreach ($fb_kandidaten as $fb_k) { fwrite(STDERR, '  ' . $fb_k . "\n"); }
    exit(1);
}
require_once $fb_lib;

$fb_argumente = isset($argv) ? $argv : array();

/* Gruppe 36 (0.12.20, Pruefbericht T3-B; Entwurf 4.4): Positivliste der Schalter. Bis 0.12.19 lief jeder unbekannte
 * Schalter als gewoehnlicher Lauf - --help, --status und der Tippfehler --selftest rechneten neu und sendeten (Probe
 * t3bc). Jetzt: eine Hilfezeile auf die Fehlerausgabe und Rueckgabe 2, wie die Befehlsbruecke (bb_haupt()).
 * --praefix=<p> gilt nur zusammen mit --mqtt-leeren. */
$fb_erlaubt = array('--selbsttest', '--zeile', '--mqtt-leeren', '--jetzt', '--haus-lesen');   // --haus-lesen: 0.12.37 (E1)
foreach (array_slice($fb_argumente, 1) as $fb_a) {
    $fb_a = (string) $fb_a;
    if (strpos($fb_a, '--praefix=') === 0 && in_array('--mqtt-leeren', $fb_argumente, true)) { continue; }
    if (!in_array($fb_a, $fb_erlaubt, true)) {
        fwrite(STDERR, 'Unbekannter Schalter: ' . $fb_a . ' - erlaubt: --selbsttest, --zeile, --jetzt, --haus-lesen, '
            . "--mqtt-leeren [--praefix=<p>]\n");
        exit(2);
    }
}

/* Gruppe 36 (0.12.20, E-E8): nicht als root. Ein Handaufruf als root legte root-eigene Dateien unter data/ an
 * (stand.json, bilanz.json, Sperren), die der Takt als loxberry danach nicht mehr schreiben kann. Ausnahme ist der
 * Selbsttest: er schreibt nur in einen eigenen Ordner unter sys_get_temp_dir(). */
if (!in_array('--selbsttest', $fb_argumente, true) && function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "Fensterbilanz: fb_lauf.php nicht als root starten - als loxberry aufrufen "
        . "(sudo -u loxberry php .../fb_lauf.php). Es wurde nichts gerechnet und nichts geschrieben.\n");
    exit(2);
}

/* --------------------------------------------------------------------
 * Selbsttest: rechnet ohne Anlage, ohne Netz und ohne Messwerte von
 * aussen. Er faehrt den Rechenkern mit hinterlegten Faellen und
 * vergleicht mit dem, was herauskommen MUSS.
 *
 * Geeicht wird er dadurch, dass jeder Fall eine Aussage prueft, die sich
 * durch Zurueckbauen brechen laesst - nicht dadurch, dass er gruen ist.
 * -------------------------------------------------------------------- */
if (in_array('--selbsttest', $fb_argumente, true)) {
    define('FB_OHNE_LOG', 1);
    exit(fb_selbsttest());
}

if (in_array('--zeile', $fb_argumente, true)) {
    echo fb_zeile(fb_stand());
    exit(0);
}

/* Die Deinstallation leert hierueber die zurueckbehaltenen MQTT-Themen der
 * Linie (uninstall/uninstall, mit timeout -k 5 60). Rueckgabe 0-2 siehe
 * fb_mqtt_leeren(); ohne Wurzel oder aus einem Archiv 1. */
if (in_array('--mqtt-leeren', $fb_argumente, true)) {
    fb_keine_wurzel_abbruch('fb_lauf.php --mqtt-leeren');
    /* M4 (Durchgang 30.09.2026): --praefix=<p> leert ein anderes Praefix
     * als das eingestellte - die Deinstallation ruft damit das zuletzt
     * verlassene (mqtt_praefix_alt). Geprueft wird es in
     * fb_mqtt_leeren_unter(). */
    $fb_pr = null;
    foreach ($fb_argumente as $fb_a) {
        if (strpos((string) $fb_a, '--praefix=') === 0) { $fb_pr = substr((string) $fb_a, 10); }
    }
    exit(fb_mqtt_leeren(3, 1000000, $fb_pr));
}

/* Ohne Wurzel oder aus einem Archiv heraus nichts rechnen, nichts senden,
 * nichts schreiben (Faelle A1-A3, T5). --zeile oben liest nur, der Selbsttest
 * schreibt nur Proben in einen eigenen Ordner unter sys_get_temp_dir() -
 * beide bleiben erlaubt. */
fb_keine_wurzel_abbruch('fb_lauf.php');

if (fb_upgrade_laeuft()) {
    echo "Eine Aktualisierung laeuft - es wird nicht gerechnet, bis postinstall.sh fertig ist.\n";
    exit(0);
}

/* 0.12.37 (Erweiterung E1): der abgekoppelte Leser fuer haus/pv - gestartet von fb_haus_pv_leser_starten(), hoechstens
 * einer (eigene Sperre), bis zu 65 s am Broker; der Takt wartet nie darauf. */
if (in_array('--haus-lesen', $fb_argumente, true)) {
    echo fb_haus_pv_leser_lauf() . "\n";
    exit(0);
}

/* 0.12.31 (Nachtpruefung 12.11.2026): die beiden Meldungen des Rechenlaufs tragen Datum und Uhrzeit. cron/cron.05min
 * haengt die Fehlerausgabe an log/plugins/<ordner>/cron.err an und beruehrt die Datei jede Minute (touch) - ihr
 * Zeitstempel sagt deshalb nichts. Am Geraet stand dort eine Zeile "Es fehlen gueltige Messwerte" vom 07.11.2026,
 * waehrend alle Messwerte hoechstens 287 s alt waren; der Reiter Protokoll zeigte sie ohne Zeit wie einen
 * gegenwaertigen Fehler. Form wie fb_log(): "[JJJJ-MM-TT hh:mm:ss] Text". */
function fb_lauf_fehlerzeile($text)
{
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n");
}

$fb_erzwingen = in_array('--jetzt', $fb_argumente, true);
list($fb_gerechnet, $fb_stand, $fb_warum) = fb_lauf($fb_erzwingen);
/* 0.12.37 (E1): mit pv_haus_ein den Leser fuer haus/pv anstossen - abgekoppelt, ohne zu warten; aus = nichts. */
if ($fb_warum !== 'aktualisierung') { fb_haus_pv_leser_starten(); }

if (!$fb_gerechnet) {
    /* Gruppe 3 / MQTT (0.12.19, Entwurf fb 2.2 a, E5): auch ohne Rechnung das Lebenszeichen (status/ok, status/ts,
     * status/zaehler) - sonst hinge die Ausfallerkennung in Loxone am einstellbaren Rechentakt (bis 3600 s). Nicht
     * waehrend einer Aktualisierung. */
    if ($fb_warum === 'takt' || $fb_warum === 'sperre') {
        fb_lebenszeichen_senden(fb_config(), $fb_stand);
        /* 0.12.37 (C1): was Endpunkt oder Befehlsbruecke hingelegt haben, spricht der Sender - angestossen hier. */
        fb_ansage_anstossen();
    }
    /* C6 (Durchgang 30.09.2026): der wahre Grund. Bis 0.12.10 stand hier auch
     * bei --jetzt "innerhalb des Rechentakts", waehrend die Sperre belegt war
     * (gemessen, Code-Pruefer Nr. 8). */
    if ($fb_warum === 'sperre') {
        echo "Ein anderer Lauf haelt gerade die Sperre (lauf.lock) - es wurde nicht neu gerechnet;\n"
           . "der naechste Takt rechnet.\n";
    } elseif ($fb_warum === 'aktualisierung') {
        echo "Eine Aktualisierung laeuft - es wird nicht gerechnet, bis postinstall.sh fertig ist.\n";
    } else {
        echo "Der letzte Lauf liegt noch innerhalb des Rechentakts - es wurde nicht neu gerechnet.\n";
    }
    exit(0);
}
fb_ansage_anstossen();     // 0.12.37 (C1): die Flanken prueft fb_lauf() selbst; hier nur den Sender anstossen
if ($fb_stand['meldung'] === 'KEIN_STANDORT') {
    fb_lauf_fehlerzeile("Es ist kein Standort eingetragen (Reiter Einstellungen). "
        . "Ohne Breite und Laenge gibt es keinen Sonnenstand.");
    exit(1);
}
printf("%d von %d Fenstern wollen Beschattung. Sonne %.1f Grad hoch, Azimut %.1f Grad.\n",
    (int) $fb_stand['beschatten_anzahl'], (int) $fb_stand['anzahl'],
    (float) $fb_stand['sonne_hoehe'], (float) $fb_stand['sonne_azimut']);
if (!empty($fb_stand['fehlend'])) {
    fb_lauf_fehlerzeile('Es fehlen gueltige Messwerte: ' . implode(', ', $fb_stand['fehlend']));
    exit(1);
}
exit(0);


/**
 * Der Selbsttest des Rechenkerns.
 *
 * Jeder Fall ist so gebaut, dass er eine EINZELNE Aussage prueft und rot
 * wird, wenn man diese Aussage im Quelltext zurueckbaut. Ein Fall, der
 * immer gruen ist, prueft nichts.
 */
function fb_selbsttest()
{
    $fehler = array();
    $geprueft = 0;

    $pruefe = function ($name, $bedingung, $gemessen) use (&$fehler, &$geprueft) {
        $geprueft++;
        if (!$bedingung) { $fehler[] = $name . ' -> ' . $gemessen; }
    };

    /* --- 1. Sonnenstand gegen bekannte Punkte ---
     * Die Sollwerte stammen NICHT aus dieser Umsetzung, sondern aus einer
     * zweiten, unabhaengigen Rechnung nach dem PSA-Algorithmus
     * (Blanco-Muriel u.a. 2001). Zwei Umsetzungen desselben Verfahrens
     * wuerden denselben Denkfehler zweimal machen; genau das hat die
     * Eichung beim Bau gezeigt - der Azimut war an der Nord-Sued-Achse
     * gespiegelt, waehrend die Hoehe auf 0,007 Grad stimmte. */
    /* Der Ort ist bewusst nur auf eine Nachkommastelle genau: 48,2 / 11,6 ist
 * eine Rasterzelle von rund zehn Kilometern, kein Haus. Fuenf Stellen
 * waeren metergenau gewesen - fuer eine Eichung ohne Nutzen und in einem
 * veroeffentlichten Plugin eine Ortsangabe, die niemanden angeht.
 *
 * Die Sollwerte unten bleiben davon unberuehrt, und das ist nachgerechnet:
 * gegen eine unabhaengige PSA-Umsetzung weicht der Sonnenstand hier um
 * hoechstens 0,008 Grad in der Hoehe und 0,015 Grad im Azimut ab. Die
 * Schranken der Eichung liegen bei 0,05 und 0,10 Grad - also drei- bis
 * siebenfacher Abstand. */
$ort = array(48.2, 11.6);
    $faelle = array(
        // Unix-Zeit (UTC),           Hoehe,    Azimut
        array(1787472000.0,           35.125,   115.126),  // 23.08.2026 08:00 UTC
        array(1782057600.0,           29.609,   272.903),  // 21.06.2026 16:00 UTC
        array(1797850800.0,           18.311,   177.200),  // 21.12.2026 11:00 UTC
    );
    foreach ($faelle as $i => $f) {
        $s = fb_sonnenstand($f[0], $ort[0], $ort[1]);
        $dh = abs($s['hoehe_geo'] - $f[1]);
        $da = abs($s['azimut'] - $f[2]);
        if ($da > 180) { $da = 360 - $da; }
        $pruefe('Sonnenstand Fall ' . ($i + 1) . ' Hoehe', $dh < 0.05,
                sprintf('%.3f statt %.3f', $s['hoehe_geo'], $f[1]));
        $pruefe('Sonnenstand Fall ' . ($i + 1) . ' Azimut', $da < 0.10,
                sprintf('%.3f statt %.3f', $s['azimut'], $f[2]));
    }

    /* --- 2. Die Kernaussage der Skizze ---
     *
     * Der Ausgangsfall ist an dieser Anlage GEMESSEN, am 23.08.2026 um
     * 10:00 MESZ: 662 W/m2 Solarstrahlung, 19,5 Grad Aussenluft, 32,7 Grad
     * im EG-Wohnzimmer, Beschattungsgrenze der Raumregler 25 Grad. Alle 15
     * Raumregler meldeten Beschattungsbedarf, gefahren wurde kein einziger
     * Rollladen - weil die Freigabe die Aussenluft fragte.
     *
     * ANGENOMMEN und nicht gemessen ist allein der erwartete
     * Tageshoechstwert. Er steht in der Skizze nicht mit einer Zahl; fuer
     * die Pruefung sind 27 Grad angesetzt, ein gewoehnlicher Wert fuer
     * einen solchen Augusttag. Die Aussage des Falls haengt nicht an der
     * genauen Zahl, sondern daran, dass sie ueber der Tagesgrenze liegt.
     *
     * Der Vergleichsfall aendert AUSSCHLIESSLICH die Tagesprognose. Sonne,
     * Fenster und Aussenluft bleiben gleich - sonst pruefte der Fall die
     * Aussenluft und nicht die Jahreszeit. */
    $cfg = fb_config_richten(array_merge(fb_vorgaben(), array(
        'breite' => $ort[0], 'laenge' => $ort[1],
        'fenster' => array(0 => array_merge(fb_fenster_vorgabe(), array(
            'kuerzel' => 'WOZI', 'name' => 'Wohnzimmer', 'azimut' => 106,
            'neigung' => 90, 'flaeche' => 4.0, 'gwert' => 60,
            'raum' => 'wozi', 'raumwerte' => 1,
        ))),
    )));
    $t0 = 1787472000;    // 23.08.2026 08:00 UTC = 10:00 MESZ
    $mess_august = array(
        'strahlung'   => array('v' => 662,  't' => $t0),   // gemessen
        'aussen'      => array('v' => 19.5, 't' => $t0),   // gemessen
        'prognose'    => array('v' => 27.0, 't' => $t0),   // angenommen, siehe oben
        'ist.wozi'    => array('v' => 32.7, 't' => $t0),   // gemessen
        'grenze.wozi' => array('v' => 25.0, 't' => $t0),   // TShadeHeat, gemessen
    );
    $stand_a = fb_rechnen($cfg, $mess_august, $t0, array());
    $wozi_a = $stand_a['fenster']['1'];

    /* September, Raum inzwischen abgekuehlt auf 24,5 Grad: der Eintrag ist
     * willkommen, das Urteil muss POSITIV sein. */
    $mess_sept = $mess_august;
    $mess_sept['prognose']['v'] = 16.0;
    $mess_sept['ist.wozi']['v'] = 24.5;
    $stand_s = fb_rechnen($cfg, $mess_sept, $t0, array());
    $wozi_s = $stand_s['fenster']['1'];

    /* September, Raum NOCH WARM (26 Grad, also ueber seiner Grenze): der
     * Satz des Anwenders lautet "auch wenn die Raeume noch warm sind".
     * Beschattet werden darf hier nicht - eingeladen aber auch nicht. */
    $mess_sept_warm = $mess_sept;
    $mess_sept_warm['ist.wozi']['v'] = 26.0;
    $stand_sw = fb_rechnen($cfg, $mess_sept_warm, $t0, array());
    $wozi_sw = $stand_sw['fenster']['1'];

    $pruefe('August: Eintrag unerwuenscht', $wozi_a['urteil'] < 0,
            'Urteil ' . $wozi_a['urteil']);
    $pruefe('August: Beschattung verlangt', $wozi_a['beschatten'] === 1,
            'beschatten=' . $wozi_a['beschatten'] . ', Urteil ' . $wozi_a['urteil']);
    $pruefe('August: Grund nennt Raum UND Tag', $wozi_a['grund'] === 'raum_und_tag',
            $wozi_a['grund']);
    $pruefe('September: Eintrag erwuenscht', $wozi_s['urteil'] > 0,
            'Urteil ' . $wozi_s['urteil']);
    $pruefe('September: keine Beschattung', $wozi_s['beschatten'] === 0,
            'beschatten=' . $wozi_s['beschatten'] . ', Urteil ' . $wozi_s['urteil']);
    $pruefe('September mit warmem Raum: keine Beschattung',
            $wozi_sw['beschatten'] === 0,
            'beschatten=' . $wozi_sw['beschatten'] . ', Urteil ' . $wozi_sw['urteil']);
    $pruefe('September mit warmem Raum: auch keine Einladung',
            $wozi_sw['urteil'] <= 0,
            'Urteil ' . $wozi_sw['urteil']);
    $pruefe('September milder als August', $wozi_s['urteil'] > $wozi_a['urteil'],
            $wozi_s['urteil'] . ' gegen ' . $wozi_a['urteil']);
    /* HIER STAND EINE ZEILE, DIE NICHTS GEMESSEN HAT.
     *
     * Sie verglich drei Literale des Pruefstuecks miteinander ("ist die
     * Aussenluft in allen drei Faellen dieselbe?") und rief keine einzige
     * Funktion des Plugins auf. Durch keine Aenderung am Rechenkern haette
     * sie rot werden koennen - sie zaehlte aber als eine der Pruefungen mit.
     * Eine Zeile, die immer gruen ist, ist keine Pruefung, sondern eine
     * Verzierung. An ihre Stelle tritt die Messung darunter: sie aendert
     * ALLEIN die Prognose und haelt das Ergebnis dagegen. */

    /* Und die Gegenprobe zur Behauptung "die Prognose treibt das Urteil":
     * am AUGUSTFALL wird AUSSCHLIESSLICH die Prognose getauscht, sonst
     * nichts - derselbe warme Raum, dieselbe Sonne, dieselbe Aussenluft.
     *
     * Diese Zeile steht hier, weil die Eichung sie verlangt hat: baut man
     * den Tagesteil auf die Aussenluft um statt auf die Prognose, blieben
     * die Faelle oben gruen, weil sie noch andere Werte mitaendern. Ein
     * Pruefstueck, das zwei Dinge auf einmal aendert, misst keines von
     * beiden. */
    $nur_prognose = $mess_august;
    $nur_prognose['prognose']['v'] = 16.0;
    $stand_np = fb_rechnen($cfg, $nur_prognose, $t0, array());
    $pruefe('Allein die Prognose hebt das Urteil deutlich',
            ($stand_np['fenster']['1']['urteil'] - $wozi_a['urteil']) >= 40,
            $wozi_a['urteil'] . ' -> ' . $stand_np['fenster']['1']['urteil']);

    /* --- 3. Fail closed: fehlt ein Messwert, gibt es kein Urteil ---
     *
     * DREI FAELLE, UND ZWAR MIT ABSICHT. Der Fall "Strahlung fehlt" allein
     * hat bei der Eichung NICHT angeschlagen: nimmt man die Abfrage
     * heraus, kommt trotzdem 0 heraus, weil ohne Strahlung auch das
     * Gewicht des Eintrags null ist. Er hat also eine richtige Aussage
     * geprueft, aber nicht die Sperre. Die beiden anderen Faelle tun es -
     * dort stuende ohne Sperre eine Beschattungsforderung aus halben
     * Daten. */
    foreach (array('strahlung', 'prognose', 'ist.wozi') as $weg) {
        $ohne = $mess_august;
        unset($ohne[$weg]);
        $so = fb_rechnen($cfg, $ohne, $t0, array());
        $pruefe('Ohne ' . $weg . ' kein Urteil',
                $so['fenster']['1']['urteil'] === 0
                && $so['fenster']['1']['beschatten'] === 0
                && $so['ok'] === 0
                && $so['fenster']['1']['grund'] === 'keine_daten',
                'Urteil ' . $so['fenster']['1']['urteil']
                . ', beschatten ' . $so['fenster']['1']['beschatten']
                . ', ok ' . $so['ok'] . ', Grund ' . $so['fenster']['1']['grund']);
        $pruefe('Fehlender Wert ' . $weg . ' wird benannt',
                in_array($weg, $so['fehlend'], true),
                implode(',', $so['fehlend']));
    }

    /* --- 4. Ein zu alter Messwert zaehlt nicht mehr --- */
    $alt = $mess_august;
    $alt['strahlung']['t'] = $t0 - 100000;
    $stand_alt = fb_rechnen($cfg, $alt, $t0, array());
    $pruefe('Zu alter Messwert wird verworfen',
            in_array('strahlung', $stand_alt['fehlend'], true),
            implode(',', $stand_alt['fehlend']));

    /* --- 5. Die Hysterese haelt --- */
    $grenz = $cfg;
    $mess_grenz = $mess_august;
    /* Ein Fall, der WIRKLICH im Zweifelsbereich liegt: Raum genau auf
     * seiner Grenze (Raumteil 0), Tagesprognose 22,1 Grad. Damit ist
     * n = 0,6 * (20 - 22,1) / 6 = -0,21 und das Urteil -21 - zwischen der
     * Ausschaltschwelle 15 und der Einschaltschwelle 30. */
    $mess_grenz['prognose']['v'] = 22.1;
    $mess_grenz['ist.wozi']['v'] = 25.0;
    $frisch = fb_rechnen($grenz, $mess_grenz, $t0, array());
    $lief   = fb_rechnen($grenz, $mess_grenz, $t0,
                         array('fenster' => array('1' => array('beschatten' => 1))));
    $u = $frisch['fenster']['1']['urteil'];
    if ($u <= -$cfg['schwelle_aus'] && $u > -$cfg['schwelle_ein']) {
        $pruefe('Hysterese: aus dem Stand nicht ein', $frisch['fenster']['1']['beschatten'] === 0,
                'Urteil ' . $u);
        $pruefe('Hysterese: laufend bleibt an', $lief['fenster']['1']['beschatten'] === 1,
                'Urteil ' . $u);
    } else {
        /* Der Fall liegt nicht im Zweifelsbereich - dann prueft er nichts,
         * und das wird GESAGT statt als Haken gezaehlt. */
        echo "Hinweis: der Hysteresefall liegt bei Urteil $u ausserhalb des "
           . "Zweifelsbereichs und wurde nicht gewertet.\n";
    }

    /* --- 6. Ein abgeschaltetes Fenster verlangt nie Beschattung --- */
    $aus = $cfg;
    $aus['fenster'][0]['aktiv'] = 0;
    $stand_aus = fb_rechnen($aus, $mess_august, $t0, array());
    $pruefe('Abgeschaltetes Fenster bleibt still',
            $stand_aus['fenster']['1']['beschatten'] === 0
            && $stand_aus['fenster']['1']['grund'] === 'abgeschaltet',
            $stand_aus['fenster']['1']['grund']);

    /* --- 7. Der Verschattungshorizont wirkt --- */
    $mitschatten = $cfg;
    $mitschatten['fenster'][0]['horizont'] = '0:60, 360:60';   // rundum 60 Grad Hindernis
    $stand_v = fb_rechnen($mitschatten, $mess_august, $t0, array());
    $pruefe('Horizont nimmt die Direktstrahlung weg',
            $stand_v['fenster']['1']['glas'] < $wozi_a['glas'],
            $stand_v['fenster']['1']['glas'] . ' statt unter ' . $wozi_a['glas']);
    $pruefe('Himmelslicht bleibt trotz Verschattung',
            $stand_v['fenster']['1']['glas'] > 0,
            (string) $stand_v['fenster']['1']['glas']);

    /* --- 8. Streifender Einfall bringt weniger als senkrechter --- */
    $schraeg = $cfg;
    $schraeg['fenster'][0]['azimut'] = 196;    // Sonne stand bei 115 Grad
    $stand_sch = fb_rechnen($schraeg, $mess_august, $t0, array());
    $pruefe('Streifender Einfall bringt weniger Watt',
            $stand_sch['fenster']['1']['watt'] < $wozi_a['watt'],
            $stand_sch['fenster']['1']['watt'] . ' gegen ' . $wozi_a['watt']);

    /* --- 8b. Ein NORDfenster verlangt keine Beschattung ---
     *
     * Diese Zeile ist die Eichung zu einer Korrektur, die erst der erste
     * Vollversuch mit 25 Fenstern gefunden hat: Himmelsdiffus und
     * Bodenreflex stehen an JEDEM Fenster und waren am 23.08.2026 zusammen
     * 121 W/m2. Wog man sie mit, kam ein Nordfenster auf ein Urteil von
     * -39 und verlangte Beschattung - um zehn Uhr, ohne einen Sonnenstrahl.
     *
     * Der Fall wird rot, sobald das Gewicht wieder aus der gesamten
     * Strahlung statt aus dem direkten Anteil gebildet wird. */
    $nord = $cfg;
    $nord['fenster'][0]['azimut'] = 14;      // NNO, wie die Nordfenster der Anlage
    $stand_n = fb_rechnen($nord, $mess_august, $t0, array());
    $wozi_n = $stand_n['fenster']['1'];
    $pruefe('Nordfenster verlangt keine Beschattung',
            $wozi_n['beschatten'] === 0 && $wozi_n['urteil'] === 0,
            'beschatten=' . $wozi_n['beschatten'] . ', Urteil ' . $wozi_n['urteil']);
    $pruefe('Nordfenster nennt den richtigen Grund',
            $wozi_n['grund'] === 'nicht_am_glas', $wozi_n['grund']);
    $pruefe('Nordfenster weist trotzdem Streulicht aus',
            $wozi_n['glas'] > 0,
            (string) $wozi_n['glas'] . ' W/m2 - die Anzeige darf den Diffusanteil nicht verlieren');

    /* ==================================================================
     * 8c. DER STRAHLUNGSTEIL, gegen Handrechnung.
     *
     * Jeder dieser Faelle ist eine EINZELNE Aussage mit einem Sollwert, der
     * sich von Hand nachrechnen laesst. Nimmt man die zugehoerige Zeile im
     * Quelltext heraus, wird genau dieser Fall rot - das ist der Unterschied
     * zu den Faellen darueber, die alle nur das Urteil ansehen und deshalb
     * gegen einen Fehler in der Physik blind waren.
     * ================================================================== */

    /* Erbs-Korrelation bei kt = 0,5. Von Hand:
     *   0,9511 - 0,1604*0,5 + 4,388*0,25 - 16,638*0,125 + 12,336*0,0625
     *   = 0,9511 - 0,0802 + 1,0970 - 2,07975 + 0,7710 = 0,65915 */
    $t_erbs = $t0;
    $h_erbs = fb_sonnenstand($t_erbs, $ort[0], $ort[1])['hoehe_geo'];
    $e0 = fb_extraterrestrisch($t_erbs, $h_erbs);
    list($dni_e, $dif_e, $ok_e) = fb_strahlungsteilung(0.5 * $e0, $h_erbs, $t_erbs);
    $kd = $dif_e / (0.5 * $e0);
    $pruefe('Erbs bei kt=0,5 ergibt kd=0,65915', abs($kd - 0.65915) < 0.0005,
            sprintf('%.5f', $kd));

    /* Bei sehr klarem Himmel (kt > 0,8) ist kd fest 0,165. */
    list($dni_k, $dif_k, ) = fb_strahlungsteilung(0.9 * $e0, $h_erbs, $t_erbs);
    $pruefe('Erbs oberhalb kt=0,8 ergibt kd=0,165',
            abs($dif_k / (0.9 * $e0) - 0.165) < 0.0005,
            sprintf('%.5f', $dif_k / (0.9 * $e0)));

    /* ASHRAE-Korrekturglied. Von Hand: 1 - 0,10*(1/0,5 - 1) = 0,90. */
    $pruefe('ASHRAE bei cos(theta)=0,5 und b0=0,10 ergibt 0,90',
            abs(fb_glasdurchlass(0.5, 0.10) - 0.90) < 1e-9,
            sprintf('%.6f', fb_glasdurchlass(0.5, 0.10)));
    $pruefe('ASHRAE bei senkrechtem Einfall ergibt 1,00',
            abs(fb_glasdurchlass(1.0, 0.10) - 1.0) < 1e-9,
            sprintf('%.6f', fb_glasdurchlass(1.0, 0.10)));
    $pruefe('ASHRAE unten bei 0 abgeschnitten',
            fb_glasdurchlass(0.02, 0.10) === 0.0,
            sprintf('%.6f', fb_glasdurchlass(0.02, 0.10)));

    /* Isotropes Modell, senkrechtes Fenster: Himmel zur Haelfte, Boden zur
     * Haelfte mal Albedo. Von Hand mit diffus 100, global 200, Albedo 0,25:
     * 100*0,5 + 200*0,25*0,5 = 50 + 25 = 75. */
    $iso = fb_fensterstrahlung(0.0, 100.0, 200.0, -1.0, 90, 0.25, 0.10, false);
    $pruefe('Isotrop am senkrechten Fenster: 50 Himmel + 25 Boden',
            abs($iso['diffus'] - 50.0) < 1e-9 && abs($iso['boden'] - 25.0) < 1e-9,
            sprintf('diffus=%.2f boden=%.2f', $iso['diffus'], $iso['boden']));

    /* Waagerechte Flaeche: ganzer Himmel, kein Boden. */
    $iso0 = fb_fensterstrahlung(0.0, 100.0, 200.0, -1.0, 0, 0.25, 0.10, false);
    $pruefe('Isotrop an der Waagerechten: 100 Himmel, 0 Boden',
            abs($iso0['diffus'] - 100.0) < 1e-9 && abs($iso0['boden']) < 1e-9,
            sprintf('diffus=%.2f boden=%.2f', $iso0['diffus'], $iso0['boden']));

    /* Der Direktanteil geht mit dem Kosinus des Einfallswinkels ein.
     * Von Hand: 1000 * 0,5 * IAM(0,5) = 1000 * 0,5 * 0,9 = 450. */
    $dir = fb_fensterstrahlung(1000.0, 0.0, 0.0, 0.5, 90, 0.0, 0.10, false);
    $pruefe('Direktanteil = DNI * cos(theta) * IAM', abs($dir['direkt'] - 450.0) < 1e-6,
            sprintf('%.3f', $dir['direkt']));

    /* Refraktion am Horizont. Von Hand: 1735 Bogensekunden = 0,481944 Grad. */
    $pruefe('Refraktion bei 0 Grad ergibt 0,4819 Grad',
            abs(fb_refraktion(0.0) - 1735.0 / 3600.0) < 1e-9,
            sprintf('%.6f', fb_refraktion(0.0)));

    /* Einfallswinkel: Sonne genau senkrecht auf ein senkrechtes Fenster. */
    $pruefe('Einfall 0 Grad bei Sonne im Fensterazimut und Hoehe 0',
            abs(fb_cos_einfall(180, 0, 180, 90) - 1.0) < 1e-9,
            sprintf('%.6f', fb_cos_einfall(180, 0, 180, 90)));
    $pruefe('Waagerechte Flaeche: Einfall haengt nicht vom Azimut ab',
            abs(fb_cos_einfall(37, 35, 180, 0) - fb_cos_einfall(211, 35, 180, 0)) < 1e-9,
            sprintf('%.6f gegen %.6f', fb_cos_einfall(37, 35, 180, 0),
                    fb_cos_einfall(211, 35, 180, 0)));

    /* --- 8d. JEDER EINSTELLWERT MUSS WIRKEN.
     *
     * Ein Wert, den die Oberflaeche anbietet und die Rechnung ignoriert, ist
     * ein Bedienelement ohne Wirkung. Im Mutationslauf blieben albedo,
     * iam_b0, e_ref, spreizung_tag, spreizung_raum, traegheit, flaeche und
     * gwert allesamt unbemerkt, wenn man sie fest verdrahtete. */
    /* MITTLERER FALL, kein Anschlag.
     *
     * Der Augustfall taugt dafuer NICHT: dort sind Raumteil und Tagesteil
     * beide bei -1, das Urteil steht auf -100, und eine Verschiebung der
     * Gewichte oder der Traegheit aendert daran nichts mehr. Ein
     * Pruefstueck, das die Wirkung eines Stellwerts messen soll, muss in
     * dessen Wirkungsbereich liegen - sonst ist es gruen, weil es nichts
     * misst, oder rot, weil es das Falsche misst.
     *
     * Hier: Raum 25,5 Grad gegen Grenze 25,0 (Raumteil -0,25) und
     * Tagesprognose 21 Grad gegen Tagesgrenze 20 (Tagesteil -0,167). */
    $mess_mild = $mess_august;
    $mess_mild['ist.wozi']['v'] = 25.5;
    $mess_mild['prognose']['v'] = 21.0;
    $grund_urteil = fb_rechnen($cfg, $mess_mild, $t0, array())['fenster']['1'];
    $stellen = array(
        'albedo'         => 80,
        'iam_b0'         => 45,
        'e_ref'          => 1000,
        'spreizung_tag'  => 20,
        'spreizung_raum' => 100,
        'gewicht_raum'   => 100,
        'gewicht_tag'    => 0,
    );
    foreach ($stellen as $schluessel => $wert) {
        $c = $cfg; $c[$schluessel] = $wert; $c = fb_config_richten($c);
        $e = fb_rechnen($c, $mess_mild, $t0, array())['fenster']['1'];
        $pruefe('Einstellwert ' . $schluessel . ' wirkt',
                $e['urteil'] !== $grund_urteil['urteil']
                || $e['glas'] !== $grund_urteil['glas'],
                'Urteil ' . $e['urteil'] . ' / Glas ' . $e['glas']
                . ' - unveraendert gegenueber ' . $grund_urteil['urteil']
                . ' / ' . $grund_urteil['glas']);
    }
    /* WELCHES Gewicht auf WELCHEN Teil wirkt, wird absolut geprueft.
     *
     * Der Vergleich mit dem Ausgangsfall darueber genuegt dafuer NICHT: wer
     * die beiden Gewichte im Quelltext vertauscht, verschiebt auch den
     * Ausgangsfall, und beide Seiten wandern gemeinsam. Ein Rueckbau blieb
     * deshalb unbemerkt.
     *
     * Im mittleren Fall ist der Raumteil (-0,25) staerker negativ als der
     * Tagesteil (-0,167). Wer allein auf den Raum gewichtet, muss also ein
     * DEUTLICHER negatives Urteil bekommen als wer allein auf den Tag
     * gewichtet. Vertauscht man die beiden im Code, kehrt sich das um. */
    $c_raum = $cfg; $c_raum['gewicht_raum'] = 100; $c_raum['gewicht_tag'] = 0;
    $c_tag  = $cfg; $c_tag['gewicht_raum'] = 0;   $c_tag['gewicht_tag'] = 100;
    $u_raum = fb_rechnen(fb_config_richten($c_raum), $mess_mild, $t0, array())['fenster']['1']['urteil'];
    $u_tag  = fb_rechnen(fb_config_richten($c_tag), $mess_mild, $t0, array())['fenster']['1']['urteil'];
    $pruefe('Das Raumgewicht wirkt auf den Raumteil, nicht auf den Tagesteil',
            $u_raum < $u_tag,
            'nur Raum: ' . $u_raum . ', nur Tag: ' . $u_tag
            . ' - erwartet war "nur Raum" deutlicher negativ');

    $pruefe('Der mittlere Fall liegt wirklich in der Mitte',
            $grund_urteil['urteil'] < 0 && $grund_urteil['urteil'] > -60,
            'Urteil ' . $grund_urteil['urteil'] . ' - am Anschlag misst der Block nichts');
    foreach (array('flaeche' => 12.0, 'gwert' => 20, 'traegheit' => 50) as $schluessel => $wert) {
        $c = $cfg; $c['fenster'][0][$schluessel] = $wert; $c = fb_config_richten($c);
        $e = fb_rechnen($c, $mess_mild, $t0, array())['fenster']['1'];
        $pruefe('Fensterwert ' . $schluessel . ' wirkt',
                $e['watt'] !== $grund_urteil['watt']
                || $e['urteil'] !== $grund_urteil['urteil'],
                'Watt ' . $e['watt'] . ' / Urteil ' . $e['urteil']);
    }

    /* --- 8e. Ein unmoeglicher Strahlungswert wird VERWORFEN, nicht geklemmt.
     * 662 W/m2 bei knapp zwei Grad Sonnenhoehe sind physikalisch nicht
     * moeglich; vorher ergaben sie nach dem Klemmen 1470 W/m2 am Glas. */
    $t_frueh = $t0 - 3 * 3600 - 25 * 60;
    $h_frueh = fb_sonnenstand($t_frueh, $ort[0], $ort[1])['hoehe_geo'];
    list(, , $moeglich) = fb_strahlungsteilung(662.0, $h_frueh, $t_frueh);
    $pruefe('Unmoegliche Strahlung wird als ungueltig gemeldet', $moeglich === false,
            sprintf('Hoehe %.2f Grad, E0 %.1f, moeglich=%s', $h_frueh,
                    fb_extraterrestrisch($t_frueh, $h_frueh),
                    var_export($moeglich, true)));
    $mess_frueh = $mess_august;
    foreach ($mess_frueh as $k => $v) { $mess_frueh[$k]['t'] = $t_frueh; }
    $s_frueh = fb_rechnen($cfg, $mess_frueh, $t_frueh, array());
    $pruefe('Unmoegliche Strahlung fuehrt zu keinem Urteil',
            $s_frueh['ok'] === 0 && $s_frueh['fenster']['1']['urteil'] === 0
            && $s_frueh['fenster']['1']['beschatten'] === 0,
            'ok=' . $s_frueh['ok'] . ' urteil=' . $s_frueh['fenster']['1']['urteil']);
    /* Gegenprobe: ein PLAUSIBLER Wert zur selben Zeit geht durch. */
    $mess_plaus = $mess_frueh;
    $mess_plaus['strahlung']['v'] = 15.0;
    list(, , $moeglich2) = fb_strahlungsteilung(15.0, $h_frueh, $t_frueh);
    $pruefe('Plausible Strahlung bei flacher Sonne geht durch', $moeglich2 === true,
            var_export($moeglich2, true));

    /* --- 8f. Urteil 0 heisst nie beschatten, auch bei Ausschaltschwelle 0.
     *
     * DIE STRAHLUNG MUSS HIER 0 SEIN, und das ist der ganze Punkt der Zeile.
     * In der ersten Fassung stand hier der Augustwert von 662 W/m2, nur auf
     * 22 Uhr umdatiert - und damit griff schon die Plausibilitaetsschranke:
     * der Wert galt als unmoeglich, der Grund lautete 'keine_daten', und die
     * Hysterese wurde nie erreicht. Die Zeile war gruen und mass die falsche
     * Sperre. Mit 0 W/m2 sind die Daten gueltig, das Urteil ist 0, weil
     * keine Sonne da ist - und genau dann muss die Schutzzeile greifen. */
    $c0 = $cfg; $c0['schwelle_aus'] = 0; $c0 = fb_config_richten($c0);
    $t_nacht = $t0 + 43200;
    $nacht = $mess_august;
    foreach ($nacht as $k => $v) { $nacht[$k]['t'] = $t_nacht; }
    $nacht['strahlung']['v'] = 0.0;
    $s_nacht = fb_rechnen($c0, $nacht, $t_nacht,
                          array('fenster' => array('1' => array('beschatten' => 1))));
    $pruefe('Der Nachtfall hat gueltige Daten - sonst misst er die falsche Sperre',
            $s_nacht['ok'] === 1 && $s_nacht['fenster']['1']['grund'] !== 'keine_daten',
            'ok=' . $s_nacht['ok'] . ' grund=' . $s_nacht['fenster']['1']['grund']
            . ' fehlend=' . implode(',', $s_nacht['fehlend']));
    $pruefe('Nachts keine Beschattung, auch mit Ausschaltschwelle 0',
            $s_nacht['fenster']['1']['beschatten'] === 0,
            'urteil=' . $s_nacht['fenster']['1']['urteil']
            . ' beschatten=' . $s_nacht['fenster']['1']['beschatten']
            . ' sonne=' . $s_nacht['sonne_hoehe']);

    /* --- 8g. Ein Stempel aus der Zukunft ist kein frischer Wert. */
    list($w_zk, ) = fb_messwert(array('x' => array('v' => 42, 't' => $t0 + 100000000)),
                               'x', 900, $t0);
    $pruefe('Stempel aus der Zukunft wird verworfen', $w_zk === null,
            var_export($w_zk, true));

    /* --- 8h. Ein veralteter Stand geht nicht mit OK=1 hinaus. */
    $s_alt = fb_rechnen($cfg, $mess_august, $t0, array());
    $s_alt['felder'] = fb_felderwerte($s_alt);
    $s_alt['ts'] = time() - 3 * 86400;
    $z_alt = fb_zeile($s_alt, 900);
    $z_frisch = $s_alt; $z_frisch['ts'] = time();
    $pruefe('Drei Tage alter Stand meldet OK=0',
            strpos($z_alt, ';OK=0;') !== false
            && strpos($z_alt, 'WOZIBESCHATTEN=0') !== false,
            trim(strtok($z_alt, "\n")));
    $pruefe('Frischer Stand meldet weiterhin OK=1',
            strpos(fb_zeile($z_frisch, 900), ';OK=1;') !== false,
            trim(strtok(fb_zeile($z_frisch, 900), "\n")));

    /* --- 8h2. a1 (Verbesserungsbau 01.10.2026): ein Stand aus der Zukunft
     * ist keine Aussage - ab 5 s Vorlauf OK=0 und HERZ=-1, darunter frisch. */
    $z_zk = $s_alt; $z_zk['ts'] = time() + 60;
    $z_nah = $s_alt; $z_nah['ts'] = time() + 3;
    $zl_zk = fb_zeile($z_zk, 900);
    $zl_nah = fb_zeile($z_nah, 900);
    $pruefe('Stand 60 s aus der Zukunft meldet OK=0 und HERZ=-1',
            strpos($zl_zk, ';OK=0;') !== false && preg_match('/;HERZ=-1(;|\n)/', $zl_zk) === 1
            && strpos($zl_zk, 'WOZIBESCHATTEN=0') !== false,
            trim(strtok($zl_zk, "\n")));
    $pruefe('Stand 3 s aus der Zukunft gilt als frisch (Toleranz 5 s)',
            strpos($zl_nah, ';OK=1;') !== false,
            trim(strtok($zl_nah, "\n")));

    /* --- 8i. Der Verschattungshorizont mit deutschem Dezimalkomma. */
    list($p_komma, $u_komma) = fb_horizont_lesen('80,5:22,5');
    $pruefe('Dezimalkomma ergibt EINEN Punkt und keinen erfundenen',
            count($p_komma) === 1 && abs($p_komma[0][0] - 80.5) < 1e-9
            && count($u_komma) === 0,
            json_encode($p_komma) . ' / unlesbar ' . json_encode($u_komma));
    list($p_liste, $u_liste) = fb_horizont_lesen('80:22, 110,5:14, 160:6');
    $pruefe('Dezimalkomma in einer Liste bleibt eine Liste aus drei Punkten',
            count($p_liste) === 3 && abs($p_liste[1][0] - 110.5) < 1e-9
            && count($u_liste) === 0,
            json_encode($p_liste));

    /* --- 8j. AUSSERHALB DER STUETZPUNKTE GILT DER NAECHSTE PUNKT.
     *
     * Bis 0.12.6 stand hier die umgekehrte Erwartung ("liegt zwischen den
     * Nachbarpunkten"), also der Beleg fuer eine Interpolation ueber die
     * Naht. Der Kopf von fb_horizont_hoehe(), beide Hilfedateien und der
     * Text in der Oberflaeche sagen aber "der jeweils naechste Punkt" zu -
     * und eine Interpolation ist das nicht. Gemessen an dieser Eingabe:
     * bei Azimut 270 kam 12,29 Grad heraus, obwohl ueber Westen NICHTS
     * eingetragen ist; ein Westfenster galt dadurch bei tiefer Abendsonne
     * als verschattet und bekam keine Beschattung.
     *
     * Drei Zeilen statt einer: die Naht hat zwei Seiten und eine Mitte. */
    list($p_naht, ) = fb_horizont_lesen('80:22, 110:14, 160:6');
    $pruefe('Ausserhalb gilt der naechste Punkt - vor dem ersten',
            abs(fb_horizont_hoehe($p_naht, 350) - 22.0) < 1e-9,
            sprintf('%.2f statt 22 (80 Grad ist 90 entfernt, 160 Grad 170)',
                    fb_horizont_hoehe($p_naht, 350)));
    $pruefe('Ausserhalb gilt der naechste Punkt - hinter dem letzten',
            abs(fb_horizont_hoehe($p_naht, 200) - 6.0) < 1e-9,
            sprintf('%.2f statt 6', fb_horizont_hoehe($p_naht, 200)));
    /* Und es wird NICHT interpoliert: eine Interpolation laege bei 270
     * Grad zwischen 6 und 22, also weder auf dem einen noch auf dem
     * anderen Stuetzpunkt. */
    $pruefe('Ausserhalb wird NICHT ueber die Naht interpoliert',
            abs(fb_horizont_hoehe($p_naht, 270) - 6.0) < 1e-9
            || abs(fb_horizont_hoehe($p_naht, 270) - 22.0) < 1e-9,
            sprintf('%.2f - das ist ein Zwischenwert und damit ein '
                    . 'erfundenes Hindernis', fb_horizont_hoehe($p_naht, 270)));
    /* Und ZWISCHEN zwei Stuetzpunkten wird gerade interpoliert. Von Hand:
     * zwischen 80:22 und 110:14 liegt Azimut 95 genau in der Mitte, also
     * bei 18 Grad. Ohne diese Zeile blieb ein Rueckbau der Interpolation
     * auf eine Stufe unbemerkt - die Nahtzeile darueber trifft einen
     * anderen Zweig. */
    $pruefe('Horizont zwischen zwei Stuetzpunkten wird gerade interpoliert',
            abs(fb_horizont_hoehe($p_naht, 95) - 18.0) < 1e-9,
            sprintf('%.4f statt 18', fb_horizont_hoehe($p_naht, 95)));
    $pruefe('Horizont trifft einen Stuetzpunkt genau',
            abs(fb_horizont_hoehe($p_naht, 110) - 14.0) < 1e-9,
            sprintf('%.4f statt 14', fb_horizont_hoehe($p_naht, 110)));

    /* --- 8k. Ein Messwertname mit angehaengtem Zeilenumbruch wird abgewiesen.
     * Ohne den Modifier D passt $ in PHP auch vor einem solchen Umbruch. */
    list($ok_nl, $grund_nl) = fb_messwert_setzen("aussen\n", '42', $cfg);
    $pruefe('Messwertname mit Zeilenumbruch wird abgewiesen',
            $ok_nl === false && $grund_nl === 'NAME_UNGUELTIG', (string) $grund_nl);
    list($ok_arr, $grund_arr) = fb_messwert_setzen(array('a'), '42', $cfg);
    $pruefe('Feldparameter als Messwertname wird abgewiesen',
            $ok_arr === false && $grund_arr === 'PARAMETER_UNGUELTIG', (string) $grund_arr);
    list($ok_frei, $grund_frei) = fb_messwert_setzen('voelligfrei', '42', $cfg);
    $pruefe('Unbekannter Messwertname wird abgewiesen',
            $ok_frei === false && $grund_frei === 'NAME_UNBEKANNT', (string) $grund_frei);
    list($ok_inf, $grund_inf) = fb_messwert_setzen('strahlung', '1e999', $cfg);
    $pruefe('Nicht darstellbare Zahl wird als solche gemeldet',
            $ok_inf === false && $grund_inf === 'WERT_UNMOEGLICH', (string) $grund_inf);
    $pruefe('Ein erwarteter Name steht in der Liste',
            in_array('grenze.wozi', fb_messwertnamen($cfg), true),
            implode(', ', fb_messwertnamen($cfg)));

    /* ==================================================================
     * 8m. DIE NEUERUNGEN DER 0.10.0
     *
     * Jede Zeile hier prueft EINE Aussage und wird rot, wenn man die
     * zugehoerige Stelle im Quelltext zurueckbaut. Die Reihenfolge folgt
     * der Vorschlagsliste.
     * ================================================================== */

    /* --- 11. Das anisotrope Himmelsmodell (HDKR) ---
     *
     * Es hat zwei Eigenschaften, an denen es sich OHNE eine abgeschriebene
     * Koeffiziententabelle pruefen laesst - und genau deshalb ist es hier
     * eingebaut und nicht Perez:
     *
     *   bedeckter Himmel  -> exakt das isotrope Modell
     *   waagerechte Flaeche -> Himmel und Kranz ergeben genau die
     *                          Diffusstrahlung
     */
    $h_hd = fb_sonnenstand($t0, $ort[0], $ort[1])['hoehe_geo'];
    list($dni_hd, $dif_hd, ) = fb_strahlungsteilung(662, $h_hd, $t0);
    $i_bed = fb_fensterstrahlung(0.0, 300.0, 300.0, 0.5, 90, 0.2, 0.10, false, 'isotrop', $h_hd, $t0);
    $h_bed = fb_fensterstrahlung(0.0, 300.0, 300.0, 0.5, 90, 0.2, 0.10, false, 'hdkr', $h_hd, $t0);
    $pruefe('HDKR geht bei bedecktem Himmel in das isotrope Modell ueber',
            abs($i_bed['gesamt'] - $h_bed['gesamt']) < 1e-9,
            sprintf('%.6f gegen %.6f', $i_bed['gesamt'], $h_bed['gesamt']));

    $ct_w = sin(deg2rad($h_hd));
    $h_waag = fb_fensterstrahlung($dni_hd, $dif_hd, 662, $ct_w, 0, 0.2, 0.0, false,
                                  'hdkr', $h_hd, $t0);
    $pruefe('HDKR an der Waagerechten: Himmel und Kranz ergeben die Diffusstrahlung',
            abs(($h_waag['diffus'] + $h_waag['kranz']) - $dif_hd) < 1e-9,
            sprintf('%.6f statt %.6f', $h_waag['diffus'] + $h_waag['kranz'], $dif_hd));

    $ct_hd = fb_cos_einfall(115.126, $h_hd, 106, 90);
    $i_klar = fb_fensterstrahlung($dni_hd, $dif_hd, 662, $ct_hd, 90, 0.2, 0.10, false,
                                  'isotrop', $h_hd, $t0);
    $h_klar = fb_fensterstrahlung($dni_hd, $dif_hd, 662, $ct_hd, 90, 0.2, 0.10, false,
                                  'hdkr', $h_hd, $t0);
    $pruefe('HDKR liefert bei klarem Himmel MEHR als isotrop',
            $h_klar['gesamt'] > $i_klar['gesamt'],
            sprintf('%.1f gegen %.1f', $h_klar['gesamt'], $i_klar['gesamt']));
    $h_versch = fb_fensterstrahlung($dni_hd, $dif_hd, 662, $ct_hd, 90, 0.2, 0.10, true,
                                    'hdkr', $h_hd, $t0);
    $pruefe('Verschattung nimmt auch den Sonnenkranz weg, nicht nur den Direktanteil',
            $h_versch['kranz'] == 0.0 && $h_versch['direkt'] == 0.0 && $h_versch['gesamt'] > 0.0,
            sprintf('direkt=%.1f kranz=%.1f gesamt=%.1f', $h_versch['direkt'],
                    $h_versch['kranz'], $h_versch['gesamt']));

    /* Ein ganzer Tag ueber drei Neigungen und vier Richtungen: nichts darf
     * unendlich oder negativ werden. */
    $schlecht = 0; $punkte_hd = 0;
    for ($mm = 0; $mm <= 1440; $mm += 15) {
        $tt = $t0 - 8 * 3600 + $mm * 60;
        $ss = fb_sonnenstand($tt, $ort[0], $ort[1]);
        $gg = max(0.0, 0.72 * fb_extraterrestrisch($tt, $ss['hoehe_geo']));
        list($d1, $d2, ) = fb_strahlungsteilung($gg, $ss['hoehe_geo'], $tt);
        foreach (array(0, 45, 90) as $neig) {
            foreach (array(14, 106, 194, 284) as $az) {
                $cc = fb_cos_einfall($ss['azimut'], $ss['hoehe_geo'], $az, $neig);
                $rr = fb_fensterstrahlung($d1, $d2, $gg, $cc, $neig, 0.2, 0.10, false,
                                          'hdkr', $ss['hoehe_geo'], $tt);
                $punkte_hd++;
                foreach ($rr as $vv) { if (!is_finite($vv) || $vv < -1e-9) { $schlecht++; } }
            }
        }
    }
    $pruefe('HDKR ueber einen ganzen Tag ohne unbrauchbare Werte',
            $schlecht === 0, $schlecht . ' Ausreisser in ' . $punkte_hd . ' Faellen');

    /* --- 14. Glaettung der Strahlung --- */
    $cfg_gl = $cfg; $cfg_gl['glaettung'] = 300; $cfg_gl = fb_config_richten($cfg_gl);
    $m_gl = array('strahlung' => array('v' => 900, 't' => $t0, 'reihe' => array(
        array($t0 - 4000, 5),      // ausserhalb des Fensters - zaehlt nicht
        array($t0 - 240, 100), array($t0 - 120, 500), array($t0, 900))));
    $g1 = fb_messwerte_glaetten($cfg_gl, $m_gl, $t0);
    $pruefe('Glaettung mittelt nur die Punkte im Zeitfenster',
            abs($g1['strahlung']['v'] - 500.0) < 1e-9 && $g1['strahlung']['geglaettet'] === 3,
            sprintf('%.1f aus %d Punkten', $g1['strahlung']['v'],
                    (int) $g1['strahlung']['geglaettet']));
    $cfg_gl0 = $cfg; $cfg_gl0['glaettung'] = 0; $cfg_gl0 = fb_config_richten($cfg_gl0);
    $pruefe('Glaettung 0 laesst den Messwert unangetastet',
            fb_messwerte_glaetten($cfg_gl0, $m_gl, $t0)['strahlung']['v'] == 900,
            (string) fb_messwerte_glaetten($cfg_gl0, $m_gl, $t0)['strahlung']['v']);

    /* --- 1. Vorausschau: dieselbe Rechnung, verschobene Zeit --- */
    $s_jetzt   = fb_rechnen($cfg, $mess_august, $t0, array());
    $s_spaeter = fb_rechnen($cfg, fb_messwerte_verschieben($mess_august, 1800),
                            $t0 + 1800, array());
    /* Und die Gegenprobe zu genau dieser Verschiebung: OHNE sie sind die
     * Messwerte in der Vorausschau ueber dem Hoechstalter, und das Urteil
     * faellt lautlos auf 0. */
    $s_ohne = fb_rechnen($cfg, $mess_august, $t0 + 1800, array());
    $pruefe('Ohne verschobene Stempel verliert die Vorausschau ihre Messwerte',
            $s_ohne['ok'] === 0 && $s_spaeter['ok'] === 1,
            'mit Verschiebung ok=' . $s_spaeter['ok'] . ', ohne ok=' . $s_ohne['ok']);
    $pruefe('Die Vorausschau steht auf einem anderen Sonnenstand',
            abs($s_spaeter['sonne_azimut'] - $s_jetzt['sonne_azimut']) > 3.0,
            sprintf('%.2f gegen %.2f Grad', $s_jetzt['sonne_azimut'],
                    $s_spaeter['sonne_azimut']));
    $pruefe('Die Vorausschau benutzt DIESELBEN Messwerte',
            $s_spaeter['strahlung'] === $s_jetzt['strahlung'],
            $s_jetzt['strahlung'] . ' gegen ' . $s_spaeter['strahlung']);

    /* --- 5. Tagesbilanz --- */
    $bil = fb_bilanz_leer('2026-08-23');
    $bil['letzte'] = $t0 - 3600;                       // eine Stunde her
    $stand_b = fb_rechnen($cfg, $mess_august, $t0, array());
    $watt_b = (int) $stand_b['fenster']['1']['watt'];
    // 0.12.25 (FB-3): diese Faelle rechnen mit offenem Rollladen; hinter dem geschlossenen zaehlt die Strahlung nicht.
    $stand_zu = $stand_b;
    foreach (array_keys($stand_b['fenster']) as $fb_k) {
        $stand_b['fenster'][$fb_k]['beschatten'] = 0;
        $stand_b['fenster'][$fb_k]['stellung'] = -1;
        $stand_zu['fenster'][$fb_k]['beschatten'] = 1;
        $stand_zu['fenster'][$fb_k]['stellung'] = -1;
    }
    $bil_zu = fb_bilanz_fortschreiben($cfg, $stand_zu, $bil, $mess_august, $t0);
    $pruefe('Hinter dem geschlossenen Rollladen zaehlt die Strahlung nicht (FB-3)',
            abs($bil_zu['fenster']['1']) < 0.001 && $bil_zu['zu_s']['1'] === 900,
            sprintf('%.1f Wh, zu %d s', $bil_zu['fenster']['1'], $bil_zu['zu_s']['1']));
    $bil2 = fb_bilanz_fortschreiben($cfg, $stand_b, $bil, $mess_august, $t0);
    $pruefe('Die Tagesbilanz wird mit dem Deckel von 900 s fortgeschrieben',
            abs($bil2['fenster']['1'] - $watt_b * 0.25) < 0.5,
            sprintf('%.1f Wh bei %d W - erwartet %.1f (900 s, nicht 3600 s)',
                    $bil2['fenster']['1'], $watt_b, $watt_b * 0.25));
    $bil3 = fb_bilanz_fortschreiben($cfg, $stand_b, $bil2, $mess_august, $t0 + 300);
    $pruefe('Fuenf Minuten spaeter kommen genau fuenf Minuten dazu',
            abs($bil3['fenster']['1'] - ($bil2['fenster']['1'] + $watt_b / 12.0)) < 0.5,
            sprintf('%.1f nach %.1f', $bil3['fenster']['1'], $bil2['fenster']['1']));
    $pruefe('Der Raum bekommt die Summe seiner Fenster',
            isset($bil3['raeume']['wozi']) && $bil3['raeume']['wozi'] > 0,
            json_encode(array_keys($bil3['raeume'])));
    $bil4 = fb_tageswechsel($cfg, $bil3, $t0 + 86400);
    $pruefe('Der Tageswechsel setzt die Bilanz zurueck',
            $bil4['fenster'] === array() && $bil4['datum'] !== $bil3['datum'],
            $bil3['datum'] . ' -> ' . $bil4['datum']);

    /* Und der Bilanzterm wirkt: ein voller Raum bekommt ein schlechteres
     * Urteil als ein leerer, sonst gleiche Lage. */
    $cfg_bil = $cfg;
    $cfg_bil['gewicht_bilanz'] = 100; $cfg_bil['gewicht_raum'] = 0;
    $cfg_bil['gewicht_tag'] = 0; $cfg_bil['bilanz_voll_qm'] = 150;
    $cfg_bil['raumflaechen'] = array('wozi' => 20.0);      // 20 m2 * 150 = 3000 Wh
    $cfg_bil = fb_config_richten($cfg_bil);
    $leer_u = fb_rechnen($cfg_bil, $mess_august, $t0, array(),
                         array('raeume' => array('wozi' => 0)))['fenster']['1']['urteil'];
    $voll_u = fb_rechnen($cfg_bil, $mess_august, $t0, array(),
                         array('raeume' => array('wozi' => 3000)))['fenster']['1']['urteil'];
    $pruefe('Ein voller Raum bekommt ein schlechteres Urteil als ein leerer',
            $voll_u < $leer_u, 'leer ' . $leer_u . ', voll ' . $voll_u);

    /* --- Die Schwelle haengt an der RAUMGROESSE ---
     *
     * Bis 0.10.0 stand dort eine feste Zahl je Raum: das 5-Quadratmeter-Bad
     * und das 25-Quadratmeter-Wohnzimmer galten bei derselben
     * Wattstundenzahl als voll. Dieselben 1500 Wh muessen das kleine Zimmer
     * fuellen und das grosse noch lange nicht. */
    $cfg_klein = $cfg_bil; $cfg_klein['raumflaechen'] = array('wozi' => 5.0);
    $cfg_klein = fb_config_richten($cfg_klein);
    $cfg_gross = $cfg_bil; $cfg_gross['raumflaechen'] = array('wozi' => 25.0);
    $cfg_gross = fb_config_richten($cfg_gross);
    $bil_1500 = array('raeume' => array('wozi' => 1500));
    $u_klein = fb_rechnen($cfg_klein, $mess_august, $t0, array(), $bil_1500)['fenster']['1']['urteil'];
    $u_gross = fb_rechnen($cfg_gross, $mess_august, $t0, array(), $bil_1500)['fenster']['1']['urteil'];
    $pruefe('Dieselben Wattstunden fuellen den kleinen Raum staerker als den grossen',
            $u_klein < $u_gross,
            '5 m2 -> ' . $u_klein . ', 25 m2 -> ' . $u_gross);

    /* Und eine unbekannte Flaeche wird ANGENOMMEN, nicht als null gelesen -
     * sonst waere jeder Raum ohne Eintrag sofort voll. */
    $cfg_ohne = $cfg_bil; $cfg_ohne['raumflaechen'] = array();
    $cfg_ohne['raumflaeche_vorgabe'] = 20;
    $cfg_ohne = fb_config_richten($cfg_ohne);
    list($qm_a, $geschaetzt_a) = fb_raumflaeche($cfg_ohne, 'wozi');
    $pruefe('Ein Raum ohne eingetragene Flaeche bekommt die Annahme, nicht null',
            abs($qm_a - 20.0) < 0.001 && $geschaetzt_a === true,
            $qm_a . ' m2, geschaetzt=' . var_export($geschaetzt_a, true));
    list($qm_b, $geschaetzt_b) = fb_raumflaeche($cfg_gross, 'wozi');
    $pruefe('Eine eingetragene Flaeche gilt als bekannt und nicht als Annahme',
            abs($qm_b - 25.0) < 0.001 && $geschaetzt_b === false,
            $qm_b . ' m2, geschaetzt=' . var_export($geschaetzt_b, true));
    $stand_ohne = fb_rechnen($cfg_ohne, $mess_august, $t0, array(), $bil_1500);
    $pruefe('Der Begruendungssatz nennt eine angenommene Flaeche als solche',
            /* O16: der Satz kommt seit 0.12.11 aus der Sprachdatei. */
            strpos($stand_ohne['fenster']['1']['begruendung'], fb_t('FB_SATZ.GESCHAETZT')) !== false,
            $stand_ohne['fenster']['1']['begruendung']);

    /* --- Die Vorgabeflaeche wird gemeldet ---
     *
     * Sie faellt im Betrieb nie auf, weil das Urteil nicht an ihr haengt.
     * Genau deshalb muss sie jemand melden. */
    $cfg_fl = fb_config_richten($cfg);
    $vorgabe_fl = fb_fenster_vorgabe();
    $cfg_fl['fenster'][0]['flaeche'] = $vorgabe_fl['flaeche'];
    $cfg_fl['fenster'][0]['aktiv'] = 1;
    $cfg_fl = fb_config_richten($cfg_fl);
    $pruefe('Ein Fenster auf der Vorgabeflaeche wird gemeldet',
            in_array($cfg_fl['fenster'][0]['kuerzel'], fb_flaeche_vorgabe($cfg_fl), true),
            implode(',', fb_flaeche_vorgabe($cfg_fl)));
    $cfg_fl2 = $cfg_fl;
    $cfg_fl2['fenster'][0]['flaeche'] = (float) $vorgabe_fl['flaeche'] + 1.0;
    $cfg_fl2 = fb_config_richten($cfg_fl2);
    $pruefe('Ein Fenster mit eigener Flaeche wird nicht gemeldet',
            !in_array($cfg_fl2['fenster'][0]['kuerzel'], fb_flaeche_vorgabe($cfg_fl2), true),
            implode(',', fb_flaeche_vorgabe($cfg_fl2)));

    /* --- Die Grenzen der Absendung, als Zahl statt als Text ---
     *
     * ini_get() liefert "2M" und nicht 2097152. Ohne diese Umrechnung
     * koennte die Oberflaeche die Werte nur anzeigen und nicht die Frage
     * beantworten, auf die es ankommt: reicht das fuer DIESE Datei? */
    $pruefe('2M werden zu 2097152 Byte', fb_ini_byte('2M') === 2097152, fb_ini_byte('2M'));
    $pruefe('8M werden zu 8388608 Byte', fb_ini_byte('8M') === 8388608, fb_ini_byte('8M'));
    $pruefe('512K werden zu 524288 Byte', fb_ini_byte('512K') === 524288, fb_ini_byte('512K'));
    $pruefe('1G wird zu 1073741824 Byte', fb_ini_byte('1G') === 1073741824, fb_ini_byte('1G'));
    /* -1 heisst UNBEGRENZT und nicht "minus ein Byte". Ohne diesen Fall
     * haette ein memory_limit von -1 - eine durchaus uebliche Einstellung -
     * als kleinster denkbarer Wert gegolten, und die Oberflaeche haette
     * ausgerechnet dort gewarnt, wo gar keine Grenze besteht. */
    $pruefe('-1 heisst unbegrenzt und nicht negativ',
            fb_ini_byte('-1') === PHP_INT_MAX, fb_ini_byte('-1'));
    $pruefe('Eine blanke Zahl bleibt, was sie ist', fb_ini_byte('1024') === 1024,
            fb_ini_byte('1024'));

    /* --- Die abgelegte Datei wird gefunden - und nur sie ---
     *
     * Der zweite Weg liest aus einem Ordner statt aus einer Absendung.
     * Geprueft wird beides: dass eine abgelegte .Loxone-Datei auftaucht,
     * und dass alles andere es NICHT tut. Der Pfad kommt nie aus dem
     * Formular; was nicht in der frisch gelesenen Liste steht, gibt es
     * nicht - und genau das misst die dritte Zeile. */
    /* Gearbeitet wird in einem EIGENEN Ordner unter dem Systemtemp, nicht
     * im Datenordner des Plugins: eine Pruefung, die dafuer eine LoxBerry-
     * Umgebung braucht, prueft die Umgebung mit - und legt auf jedem
     * anderen Rechner Ordner an, die dort nichts zu suchen haben. */
    $ordner_t = sys_get_temp_dir() . '/fb_selbsttest_' . getmypid();
    @mkdir($ordner_t, 0700, true);
    $probe_lox = $ordner_t . '/__probe.Loxone';
    $probe_txt = $ordner_t . '/__probe.txt';
    $liste_t = array($ordner_t);
    if (is_dir($ordner_t)
        && @file_put_contents($probe_lox, '<C Type="AutoJalousie"></C>') !== false
        && @file_put_contents($probe_txt, 'kein Projekt') !== false) {
        /* Und eine Ebene tiefer - "scp" und die Windows-Freigabe legen die
         * Datei gern in einem Unterordner ab, und eine Suche, die nur die
         * oberste Ebene sieht, findet sie dann nicht. */
        @mkdir($ordner_t . '/unterordner', 0700, true);
        @file_put_contents($ordner_t . '/unterordner/__tief.Loxone', '<C Type="AutoJalousie"></C>');
        $namen_g = array();
        $rel_g = array();
        foreach (fb_projekt_dateien(60, $liste_t) as $g) {
            $namen_g[] = $g['name'];
            $rel_g[] = $g['rel'];
        }
        $pruefe('Eine Datei im Unterordner wird auch gefunden',
                in_array('unterordner/__tief.Loxone', $rel_g, true), implode(', ', $rel_g));
        $pruefe('Sie wird ueber ihren Pfad in der Wurzel wiedergefunden',
                fb_projekt_datei_finden(0, 'unterordner/__tief.Loxone', $liste_t) !== null,
                'gefunden');
        $pruefe('Ihr blosser Name genuegt dafuer NICHT',
                fb_projekt_datei_finden(0, '__tief.Loxone', $liste_t) === null,
                'abgewiesen');
        $pruefe('Eine abgelegte .Loxone-Datei wird gefunden',
                in_array('__probe.Loxone', $namen_g, true),
                implode(', ', $namen_g));
        $pruefe('Eine Datei mit anderer Endung wird uebergangen',
                !in_array('__probe.txt', $namen_g, true), implode(', ', $namen_g));
        $treffer_t = fb_projekt_datei_finden(0, '__probe.Loxone', $liste_t);
        $pruefe('Die gefundene Datei laesst sich ueber Ordner und Namen wiederholen',
                $treffer_t !== null && $treffer_t['pfad'] === $probe_lox,
                $treffer_t === null ? 'nicht gefunden' : $treffer_t['pfad']);
        /* DIE WICHTIGSTE ZEILE DIESES ABSCHNITTS.
         *
         * Ein Name mit ../ darf nicht dazu fuehren, dass etwas ausserhalb
         * der Ordnerliste gelesen wird. Er kommt gar nicht erst in die
         * Naehe eines Dateizugriffs, weil er in der frisch gelesenen Liste
         * nicht vorkommt - aber gemessen gehoert es trotzdem. */
        $pruefe('Ein Name mit Pfadanteil wird nicht gefunden',
                fb_projekt_datei_finden(0, '../__probe.Loxone', $liste_t) === null
                && fb_projekt_datei_finden(0, '/etc/passwd', $liste_t) === null,
                'beide abgewiesen');
        $pruefe('Ein Name aus dem falschen Ordner wird nicht gefunden',
                fb_projekt_datei_finden(99, '__probe.Loxone', $liste_t) === null,
                'abgewiesen');
        @unlink($ordner_t . '/unterordner/__tief.Loxone');
        @rmdir($ordner_t . '/unterordner');
        @unlink($probe_lox);
        @unlink($probe_txt);
        @rmdir($ordner_t);
        $pruefe('Der Probeordner ist wieder weg', !is_dir($ordner_t), 'aufgeraeumt');
    } else {
        @unlink($probe_lox);
        @unlink($probe_txt);
        @rmdir($ordner_t);
        $pruefe('Ein Probeordner unter dem Systemtemp laesst sich anlegen',
                false, $ordner_t);
    }

    /* --- Der empfohlene Ablageordner ist NICHT der eigene Datenordner ---
     *
     * Der Datenordner ist der einzige der ganzen Liste, den das Plugin
     * selbst wieder loescht - die Deinstallation raeumt ihn mitsamt Inhalt
     * weg. Solange es einen anderen beschreibbaren Ordner gibt, zeigt die
     * Anleitung dorthin. Das ist kein Schoenheitsfehler: auf der Anlage,
     * fuer die dieses Plugin gebaut ist, ist genau so eine per scp
     * kopierte Projektdatei verschwunden, und die Seite meldete danach nur,
     * es liege nichts da. */
    $basis_a = sys_get_temp_dir() . '/fb_ablage_' . getmypid();
    $eigen_a = $basis_a . '/data/plugins/fensterbilanz';
    $ander_a = $basis_a . '/data';
    @mkdir($eigen_a, 0700, true);
    if (is_dir($eigen_a) && is_writable($eigen_a) && is_writable($ander_a)) {
        /* Lage 1: es gibt einen zweiten beschreibbaren Ordner. Dann darf
         * NICHT der eigene Datenordner empfohlen werden - er wird bei der
         * Deinstallation mitsamt Inhalt geloescht. */
        list($a1, $b1) = fb_ablageordner(array($eigen_a, $ander_a), $eigen_a);
        $pruefe('Mit einem zweiten Ordner wird nicht der eigene Datenordner empfohlen',
                $a1 === $ander_a && $b1 === true, $a1 . ' bleibt=' . var_export($b1, true));
        /* Lage 2: es gibt keinen anderen. Dann bleibt der Datenordner - und
         * es muss GESAGT werden, dass er eine Deinstallation nicht
         * ueberlebt. Stillschweigend waere schlimmer als gar kein Vorschlag. */
        list($a2, $b2) = fb_ablageordner(array($eigen_a), $eigen_a);
        $pruefe('Ohne Ausweichordner bleibt der Datenordner - mit Warnung',
                $a2 === $eigen_a && $b2 === false, $a2 . ' bleibt=' . var_export($b2, true));
        /* Lage 3: ein Ordner, den es nicht gibt, wird nicht empfohlen. */
        list($a3, $b3) = fb_ablageordner(array($eigen_a, $basis_a . '/gibtsnicht'), $eigen_a);
        $pruefe('Ein nicht vorhandener Ordner wird nicht empfohlen',
                $a3 === $eigen_a && $b3 === false, $a3);
        @rmdir($eigen_a);
        @rmdir($basis_a . '/data/plugins');
        @rmdir($basis_a . '/data');
        @rmdir($basis_a);
    } else {
        @rmdir($eigen_a);
        @rmdir($basis_a . '/data/plugins');
        @rmdir($basis_a . '/data');
        @rmdir($basis_a);
        $pruefe('Ein Probeordner unter dem Systemtemp laesst sich anlegen', false, $basis_a);
    }
    /* Und im BETRIEB: was empfohlen wird, muss auch durchsucht werden. */
    list($ablage_t) = fb_ablageordner();
    $pruefe('Der empfohlene Ordner steht auch in der Suchliste',
            in_array($ablage_t, fb_projekt_ordner(), true), $ablage_t);

    /* Und die Ordnerliste des BETRIEBS - dass der eigene Datenordner darin
     * an erster Stelle steht, ist keine Kosmetik: die Anleitung in der
     * Oberflaeche nennt genau diesen ersten Eintrag als Ablageort. */
    $ordnerliste_t = fb_projekt_ordner();
    $pruefe('Die Suche beginnt im Datenordner des Plugins',
            isset($ordnerliste_t[0])
            && rtrim(str_replace('\\', '/', $ordnerliste_t[0]), '/')
               === rtrim(str_replace('\\', '/', fb_paths()['datadir']), '/'),
            isset($ordnerliste_t[0]) ? $ordnerliste_t[0] : 'leer');

    /* --- Der Dachueberstand ---
     *
     * Er verschattet von OBEN und damit genau umgekehrt zum Horizont. Die
     * Zahlen hier stehen so in der Hilfe; laufen sie auseinander, ist
     * entweder die Hilfe falsch oder die Rechnung.
     *
     * 80 cm Auskragung, 30 cm ueber einem 140 cm hohen Suedfenster. */
    $pruefe('Bei 15 Grad Sonnenhoehe erreicht der Schatten das Fenster nicht',
            abs(fb_dach_anteil(15, 180, 180, 80, 30, 140)) < 0.001,
            round(fb_dach_anteil(15, 180, 180, 80, 30, 140) * 100, 1) . ' Prozent');
    $pruefe('Bei 45 Grad liegen rund 36 Prozent im Schatten',
            abs(fb_dach_anteil(45, 180, 180, 80, 30, 140) - 0.357) < 0.01,
            round(fb_dach_anteil(45, 180, 180, 80, 30, 140) * 100, 1) . ' Prozent');
    $pruefe('Bei 60 Grad liegen rund 78 Prozent im Schatten',
            abs(fb_dach_anteil(60, 180, 180, 80, 30, 140) - 0.775) < 0.02,
            round(fb_dach_anteil(60, 180, 180, 80, 30, 140) * 100, 1) . ' Prozent');
    /* DIE ENTSCHEIDENDE EIGENSCHAFT: hoehere Sonne, mehr Schatten. Genau
     * umgekehrt zum Horizont - und wer das verwechselt, baut die
     * Verschattung falsch herum ein. */
    $pruefe('Je hoeher die Sonne, desto mehr Schatten - anders als beim Horizont',
            fb_dach_anteil(60, 180, 180, 80, 30, 140)
            > fb_dach_anteil(30, 180, 180, 80, 30, 140),
            round(fb_dach_anteil(30, 180, 180, 80, 30, 140), 3) . ' -> '
            . round(fb_dach_anteil(60, 180, 180, 80, 30, 140), 3));
    /* Seitlich stehende Sonne wirft einen TIEFEREN Schatten - der
     * Profilwinkel ist steiler als die Sonnenhoehe. */
    $pruefe('Seitlich stehende Sonne verschattet staerker',
            fb_dach_anteil(45, 225, 180, 80, 30, 140)
            > fb_dach_anteil(45, 180, 180, 80, 30, 140),
            round(fb_dach_anteil(45, 180, 180, 80, 30, 140), 3) . ' -> '
            . round(fb_dach_anteil(45, 225, 180, 80, 30, 140), 3));
    $pruefe('Ohne Auskragung verschattet nichts',
            fb_dach_anteil(60, 180, 180, 0, 30, 140) === 0.0, 'null');
    $pruefe('Steht die Sonne hinter dem Fenster, verschattet der Ueberstand nichts',
            fb_dach_anteil(45, 10, 180, 80, 30, 140) === 0.0, 'null');
    $pruefe('Unter dem Horizont gibt es keinen Schatten',
            fb_dach_anteil(-5, 180, 180, 80, 30, 140) === 0.0, 'null');
    $pruefe('Der Anteil bleibt zwischen 0 und 1',
            fb_dach_anteil(85, 180, 180, 300, 0, 20) <= 1.0
            && fb_dach_anteil(85, 180, 180, 300, 0, 20) >= 0.0,
            fb_dach_anteil(85, 180, 180, 300, 0, 20));
    /* Und die WIRKUNG im Rechenkern: derselbe Fall einmal mit und einmal
     * ohne Ueberstand - die Wattzahl muss kleiner werden. */
    $cfg_dach = fb_config_richten($cfg);
    $cfg_dach['fenster'][0]['dach_tiefe'] = 80;
    $cfg_dach['fenster'][0]['dach_hoehe'] = 30;
    $cfg_dach['fenster'][0]['fenster_hoehe'] = 140;
    $cfg_dach = fb_config_richten($cfg_dach);
    $ohne_d = fb_rechnen($cfg, $mess_august, $t0, array())['fenster']['1'];
    $mit_d  = fb_rechnen($cfg_dach, $mess_august, $t0, array())['fenster']['1'];
    $pruefe('Ein Dachueberstand senkt die Wattzahl am Glas',
            $mit_d['watt'] < $ohne_d['watt'] && $mit_d['watt'] > 0,
            $ohne_d['watt'] . ' W ohne, ' . $mit_d['watt'] . ' W mit Ueberstand');
    $pruefe('Und der Begruendungssatz nennt ihn',
            strpos($mit_d['begruendung'], sprintf(fb_t('FB_SATZ.DACH'), (int) $mit_d['dach'])) !== false,
            $mit_d['begruendung']);

    /* --- Der Horizontrechner ---
     *
     * Gerechnet wird der Fall, den ein Anwender in der Hilfe liest: ein
     * Haus 12 m hoch, 13 m geradeaus, mittig vor einem Suedfenster. Die 39
     * Grad in der Mitte stehen dort als Beispiel - stimmen sie hier nicht,
     * ist entweder die Hilfe falsch oder die Rechnung. */
    list($ht, $hm, $hw) = fb_horizont_rechnen(12, 1.5, 13, 0, 30, 180);
    $pruefe('Der Rechner trifft das Beispiel aus der Hilfe (39 Grad)',
            abs($hw['hoehe_mitte'] - 38.9) < 0.15, $hw['hoehe_mitte'] . ' Grad');
    $pruefe('Die Mitte steht hoeher als die Kante - sie ist naeher',
            $hw['hoehe_mitte'] > $hw['hoehe_kante'],
            $hw['hoehe_mitte'] . ' gegen ' . $hw['hoehe_kante']);
    $pruefe('Die Stuetzpunkte lassen sich wieder einlesen',
            count(fb_horizont_lesen($ht)[0]) === 5 && !fb_horizont_lesen($ht)[1], $ht);
    /* DIE BEIDEN NULLPUNKTE.
     *
     * Ohne sie gilt ausserhalb der jeweils naechste Punkt weiter - das Haus
     * reichte rechnerisch bis zum Horizont und naehme dem Fenster den
     * ganzen Tag. Sie zu vergessen ist der wahrscheinlichste Fehler beim
     * Eintragen von Hand; genau deshalb setzt der Rechner sie. */
    list($hp) = fb_horizont_lesen($ht);
    $pruefe('Der Rechner setzt die Nullpunkte an den Raendern',
            abs(fb_horizont_hoehe($hp, 180)) > 30.0
            && abs(fb_horizont_hoehe($hp, 0)) < 0.001,
            'bei 180 Grad ' . round(fb_horizont_hoehe($hp, 180), 1)
            . ', bei 0 Grad ' . round(fb_horizont_hoehe($hp, 0), 1));

    /* Zweites Beispiel aus der Hilfe: 13 m hoch, 18 m Luftlinie, 25 Grad
     * links. In der Draufsicht sind das 16,3 m geradeaus und 7,6 m
     * seitlich - und dieselben 33 Grad. */
    list($ht2, $hm2, $hw2) = fb_horizont_rechnen(13, 1.5, 16.3, -7.6, 15, 180);
    $pruefe('Der Rechner trifft auch das zweite Beispiel (33 Grad)',
            abs($hw2['hoehe_mitte'] - 32.6) < 0.2, $hw2['hoehe_mitte'] . ' Grad');
    $pruefe('Und die Luftlinie stimmt mit den 18 m der Hilfe ueberein',
            abs($hw2['weite_mitte'] - 18.0) < 0.1, $hw2['weite_mitte'] . ' m');
    $pruefe('Ein Hindernis links liegt im Azimut UNTER der Fensterrichtung',
            fb_horizont_lesen($ht2)[0][1][0] < 180.0, $ht2);

    /* Ueber Norden hinweg: die Reihe laeuft von 3xx nach 0xx. Das
     * Einlesen und die Auswertung muessen das aushalten - sonst waere der
     * Rechner fuer jedes Nordfenster eine Falle. */
    list($ht3) = fb_horizont_rechnen(10, 1.5, 12, 0, 20, 0);
    list($hp3, $hu3) = fb_horizont_lesen($ht3);
    $pruefe('Ein Hindernis vor einem Nordfenster laeuft ueber 0 Grad',
            !$hu3 && fb_horizont_hoehe($hp3, 0) > 30.0
            && fb_horizont_hoehe($hp3, 350) > 25.0
            && abs(fb_horizont_hoehe($hp3, 180)) < 0.001,
            $ht3 . ' | bei 350 Grad ' . round(fb_horizont_hoehe($hp3, 350), 1));

    /* Und was der Rechner NICHT tut. */
    list($ht4, $hm4) = fb_horizont_rechnen(1.0, 1.5, 10, 0, 5, 180);
    $pruefe('Ein Hindernis unter der Fensteroberkante ergibt nichts',
            $ht4 === '' && in_array('ZU_NIEDRIG', $hm4, true), implode(',', $hm4));
    list($ht5, $hm5) = fb_horizont_rechnen(10, 1.5, 0, 0, 5, 180);
    $pruefe('Ohne Entfernung wird nicht gerechnet, sondern gemeldet',
            $ht5 === '' && in_array('ABSTAND', $hm5, true), implode(',', $hm5));
    list($ht6, $hm6) = fb_horizont_rechnen(10, 1.5, 1.0, 0, 0, 180);
    $pruefe('Ein sehr steiles Hindernis wird gemeldet',
            in_array('SEHR_HOCH', $hm6, true), implode(',', $hm6));

    /* --- Der eingefuegte Auszug ---
     *
     * DIE EINE FRAGE, DIE ZAEHLT: liefert er dasselbe wie die Datei? Zwei
     * Wege, die verschiedene Kuerzel ergeben, waeren schlimmer als ein Weg
     * weniger - in Loxone haengen die virtuellen Eingaenge an genau diesen
     * Namen. Deshalb werden hier beide Wege mit DEMSELBEN Inhalt gefahren
     * und Zeichen fuer Zeichen verglichen. */
    $xml_a = '<C Type="AutoJalousie" Title="Rollladen EG Wohnzimmer Fenster">'
           . '<Co K="Dir" Def="194"/><Co K="DirTol" Def="85"/></C>'
           . '<C Type="AutoJalousie" Title="Rollläden OG Schlafzimmer Tür">'
           . '<Co K="Dir" Def="14"/></C>'
           . '<C Type="Place" Title="EG Wohnzimmer" Sqm="25"/>'
           . '<C Type="Place" Title="OG Schlafzimmer" Sqm="19"/>';
    $json_a = '{"fensterbilanz":1,"quelle":"probe.Loxone","fenster":['
            . '{"titel":"Rollladen EG Wohnzimmer Fenster","dir":194,"dirtol":85},'
            . '{"titel":"Rollläden OG Schlafzimmer Tür","dir":14,"dirtol":null}],'
            . '"raeume":[{"titel":"EG Wohnzimmer","qm":25},'
            . '{"titel":"OG Schlafzimmer","qm":19}]}';
    list($l_datei, $f_datei) = fb_projekt_lesen($xml_a);
    list($r_datei, $m_datei) = fb_projekt_raeume($xml_a);
    list($l_ausz, $f_ausz, $r_ausz, $m_ausz) = fb_auszug_lesen($json_a);
    $pruefe('Der Auszug ergibt dieselbe Fensterliste wie die Datei',
            json_encode($l_datei) === json_encode($l_ausz),
            'Datei ' . json_encode($l_datei) . ' | Auszug ' . json_encode($l_ausz));
    $pruefe('Der Auszug ergibt dieselben Raumflaechen wie die Datei',
            json_encode($r_datei) === json_encode($r_ausz),
            'Datei ' . json_encode($r_datei) . ' | Auszug ' . json_encode($r_ausz));
    $pruefe('Und der Umlaut ueberlebt beide Wege',
            isset($l_ausz[1]) && strpos($l_ausz[1]['titel'], 'Rollläden') === 0
            && $l_ausz[1]['raum'] === 'og_schlaf',
            isset($l_ausz[1]) ? $l_ausz[1]['titel'] . ' -> ' . $l_ausz[1]['raum'] : 'fehlt');

    /* Ein Baustein ohne ablesbare Richtung wird GEMELDET, nicht geraten -
     * auf beiden Wegen gleich. Eine erfundene 180 saehe aus wie eine
     * abgelesene, und das Fenster wuerde ein halbes Jahr lang falsch
     * beschattet. */
    list($l_o, $f_o, $r_o, $m_o) = fb_auszug_lesen(
        '{"fensterbilanz":1,"fenster":[{"titel":"Ohne Richtung","dir":null},'
        . '{"titel":"Mit Richtung","dir":90}]}');
    $pruefe('Ein Auszugseintrag ohne Richtung wird gemeldet und uebergangen',
            count($l_o) === 1 && in_array('Ohne Richtung', $f_o, true),
            count($l_o) . ' Fenster, gemeldet: ' . implode(',', $f_o));

    /* Und was NICHT gelesen werden darf. Jede dieser Zeilen steht fuer eine
     * Zwischenablage, die etwas anderes enthielt, als der Anwender dachte. */
    /* Geprueft wird der GRUND, nicht nur das Abweisen. Sonst faellt es
     * nicht auf, wenn zufaelliger Text aus der Zwischenablage als "kein
     * Fenster im Auszug" gemeldet wird - der Anwender sucht dann am
     * falschen Ende. Gefunden hat diese Luecke die Eichung: die Ruecknahme
     * der Kopfzeilenpruefung blieb gruen. */
    foreach (array(
        array('AUSZUG_LEER',         '   '),
        array('AUSZUG_UNBEKANNT',    'irgendein Text aus der Zwischenablage'),
        array('AUSZUG_UNBEKANNT',    '{"etwas":"anderes"}'),
        array('AUSZUG_UNBEKANNT',    '[1,2,3]'),
        array('AUSZUG_ZU_NEU',       '{"fensterbilanz":2,"fenster":[{"titel":"A","dir":1}]}'),
        array('AUSZUG_OHNE_FENSTER', '{"fensterbilanz":1,"fenster":[]}'),
    ) as $fall) {
        list($erwartet, $text) = $fall;
        list($l_x, $f_x, $r_x, $m_x) = fb_auszug_lesen($text);
        $pruefe('Abgewiesen mit dem richtigen Grund: ' . $erwartet,
                $l_x === array() && isset($f_x[0]) && $f_x[0] === $erwartet,
                'gemeldet: ' . implode(',', $f_x));
    }

    /* DIE VERDRAHTUNG SELBST.
     *
     * Dass Datei und Auszug dasselbe liefern, beweist nicht, dass sie das
     * Richtige liefern: eine gemeinsame Funktion irrt fuer beide gleich.
     * Also wird nachgesehen, ob in der Liste wirklich das steht, was die
     * Namensregeln sagen. Auch das hat die Eichung gefunden - die
     * Ruecknahme "Kuerzel anders bilden" blieb gruen. */
    /* KEIN ECHTER NAME AUS DER ANLAGE.
     *
     * Hier stand bis 0.12.8 der Vorname eines Bewohners - er ging damit in
     * fuenf veroeffentlichte Fassungen hinaus. Das Freigabetor hat ihn
     * nicht gefunden, weil er in der Wortliste des Anonymitaetswaechters
     * fehlte; ein Waechter findet nur, was seine Liste kennt.
     *
     * Der Titel ist fuer die Pruefung austauschbar - verglichen wird die
     * Liste gegen fb_kuerzel_vorschlag() und fb_raum_vorschlag(), nicht
     * gegen eine feste Zeichenkette. Gleiche Gestalt ist trotzdem noetig:
     * mehrere Woerter, ein Umlaut und ein Raumname, der lang genug ist,
     * damit die Abschneidung des Raumschluessels geprueft wird. */
    $titel_v = 'Rollläden OG Schlafzimmer Suedwest Fenster';
    list($l_v) = fb_projekt_liste_bauen(array(array($titel_v, 194, 85)));
    $pruefe('Das Kuerzel in der Liste kommt aus fb_kuerzel_vorschlag()',
            isset($l_v[0]) && $l_v[0]['kuerzel'] === fb_kuerzel_vorschlag($titel_v),
            (isset($l_v[0]) ? $l_v[0]['kuerzel'] : 'fehlt')
            . ' gegen ' . fb_kuerzel_vorschlag($titel_v));
    $pruefe('Der Raumschluessel in der Liste kommt aus fb_raum_vorschlag()',
            isset($l_v[0]) && $l_v[0]['raum'] === fb_raum_vorschlag($titel_v),
            (isset($l_v[0]) ? $l_v[0]['raum'] : 'fehlt')
            . ' gegen ' . fb_raum_vorschlag($titel_v));

    /* Ein halber Auszug - beim Einfuegen abgeschnitten - ist kein gueltiges
     * JSON und muss deshalb ebenso abgewiesen werden. Gemessen, weil
     * abgeschnittene Zwischenablagen der wahrscheinlichste Fehlerfall
     * ueberhaupt sind. */
    list($l_h, $f_h) = fb_auszug_lesen(substr($json_a, 0, (int) (strlen($json_a) / 2)));
    $pruefe('Abgewiesen: ein abgeschnittener Auszug', $l_h === array() && $f_h !== array(),
            implode(',', $f_h));

    /* --- Die Raumflaechen aus der Projektdatei ---
     *
     * Nachgestellt, nicht mit der echten Datei: der Selbsttest laeuft auch
     * dort, wo keine Projektdatei liegt. Die Zeile mit dem doppelten
     * Schluessel ist der Fall aus der echten Anlage ("KG Vorrat Ost" und
     * "KG Vorrat Nord" ergeben beide kg_vorrat). */
    $xml_p = '<C Type="Place" Title="EG Wohnzimmer" Sqm="25"/>'
           . '<C Type="Place" Title="OG Duschbad" Sqm="8"/>'
           . '<C Type="Place" Title="Zentral"/>'
           . '<C Type="Place" Title="KG Vorrat Ost" Sqm="8"/>'
           . '<C Type="Place" Title="KG Vorrat Nord" Sqm="5"/>';
    list($rf_p, $rf_doppelt) = fb_projekt_raeume($xml_p);
    $pruefe('Die Raumflaechen werden aus der Projektdatei gelesen',
            isset($rf_p['eg_wohnzi']) && abs($rf_p['eg_wohnzi'] - 25.0) < 0.001
            && isset($rf_p['og_duschb']) && abs($rf_p['og_duschb'] - 8.0) < 0.001,
            implode(' ', array_map(function ($k, $v) { return $k . '=' . $v; },
                                   array_keys($rf_p), $rf_p)));
    $pruefe('Ein Raum ohne Sqm wird uebergangen und nicht als null gelesen',
            !isset($rf_p['zentra']), implode(',', array_keys($rf_p)));
    $pruefe('Zwei Raeume mit demselben Schluessel werden gemeldet, nicht geraten',
            isset($rf_doppelt['kg_vorrat']) && !isset($rf_p['kg_vorrat']),
            'doppelt=' . implode(',', array_keys($rf_doppelt)));

    /* --- 13. Der Vorabendteil greift erst ab seiner Stunde --- */
    $cfg_vb = $cfg;
    $cfg_vb['gewicht_morgen'] = 100; $cfg_vb['gewicht_raum'] = 0; $cfg_vb['gewicht_tag'] = 0;
    $cfg_vb['vorabend_ab'] = 16;
    $cfg_vb = fb_config_richten($cfg_vb);
    $mess_vb = $mess_august;
    $mess_vb['prognose1'] = array('v' => 5.0, 't' => $t0);     // morgen wird kalt
    /* 10:00 MESZ - vor der Stunde. Die Zeitpunkte werden ueber die ORTSZEIT
     * bestimmt, deshalb wird hier mit date() gerechnet und nicht mit gmdate. */
    $frueh = fb_rechnen($cfg_vb, $mess_vb, $t0, array());
    $pruefe('Vor der Vorabendstunde bleibt der Morgenteil aussen vor',
            (int) $frueh['vorabend'] === 0, 'Stunde ' . date('G', $t0));
    /* Denselben Tag um 18:00 Ortszeit. */
    $t_abend = mktime(18, 0, 0, (int) date('n', $t0), (int) date('j', $t0),
                      (int) date('Y', $t0));
    $mess_vb2 = $mess_vb;
    foreach ($mess_vb2 as $k => $v) { $mess_vb2[$k]['t'] = $t_abend; }
    $abend = fb_rechnen($cfg_vb, $mess_vb2, $t_abend, array());
    $pruefe('Ab der Vorabendstunde zaehlt die Prognose fuer morgen mit',
            (int) $abend['vorabend'] === 1 && (int) $abend['morgen'] > 0,
            'vorabend=' . $abend['vorabend'] . ' morgen=' . $abend['morgen']);

    /* --- 8. Blendschutz --- */
    $cfg_bl = $cfg;
    $cfg_bl['fenster'][0]['blend_hoehe'] = 25;
    $cfg_bl['fenster'][0]['blend_winkel'] = 40;
    $cfg_bl['fenster'][0]['azimut'] = 260;         // Westfenster
    $cfg_bl = fb_config_richten($cfg_bl);
    /* Abendsonne: tief und fast senkrecht auf das Westfenster. */
    $t_blend = $t0 + 9 * 3600;
    $mess_bl = $mess_august;
    foreach ($mess_bl as $k => $v) { $mess_bl[$k]['t'] = $t_blend; }
    $mess_bl['strahlung']['v'] = 300;
    $s_bl = fb_rechnen($cfg_bl, $mess_bl, $t_blend, array());
    $sonne_bl = fb_sonnenstand($t_blend, $ort[0], $ort[1]);
    $pruefe('Blendschutz meldet bei tiefer Sonne im Fenster',
            (int) $s_bl['fenster']['1']['blendung'] === 1,
            sprintf('Sonne %.1f Grad hoch, Azimut %.1f, Einfall %d, blendung=%d',
                    $sonne_bl['hoehe'], $sonne_bl['azimut'],
                    (int) $s_bl['fenster']['1']['einfall'],
                    (int) $s_bl['fenster']['1']['blendung']));
    $cfg_bl0 = $cfg_bl; $cfg_bl0['fenster'][0]['blend_hoehe'] = 0;
    $cfg_bl0 = fb_config_richten($cfg_bl0);
    $pruefe('Blendschutz auf 0 meldet nie',
            (int) fb_rechnen($cfg_bl0, $mess_bl, $t_blend, array())['fenster']['1']['blendung'] === 0,
            'abgeschaltet');
    $pruefe('Blendschutz aendert das Urteil NICHT',
            $s_bl['fenster']['1']['urteil']
            === fb_rechnen($cfg_bl0, $mess_bl, $t_blend, array())['fenster']['1']['urteil'],
            'mit ' . $s_bl['fenster']['1']['urteil'] . ', ohne '
            . fb_rechnen($cfg_bl0, $mess_bl, $t_blend, array())['fenster']['1']['urteil']);

    /* --- 9. Nachtdaemmung --- */
    $cfg_dm = $cfg;
    $cfg_dm['daemmen_ein'] = 1; $cfg_dm['daemm_grenze'] = 5;
    $cfg_dm = fb_config_richten($cfg_dm);
    $t_nacht2 = $t0 + 43200;                        // 22:00 MESZ
    $mess_dm = array(
        'strahlung' => array('v' => 0.0,  't' => $t_nacht2),
        'prognose'  => array('v' => 8.0,  't' => $t_nacht2),   // kalter Tag: will Waerme
        'aussen'    => array('v' => 1.0,  't' => $t_nacht2),   // frostig
        'ist.wozi'    => array('v' => 21.0, 't' => $t_nacht2),
        'grenze.wozi' => array('v' => 25.0, 't' => $t_nacht2),
    );
    $s_dm = fb_rechnen($cfg_dm, $mess_dm, $t_nacht2, array());
    $pruefe('Nachtdaemmung meldet bei kalter Nacht und kaltem Tag',
            (int) $s_dm['fenster']['1']['daemmen'] === 1,
            'daemmen=' . $s_dm['fenster']['1']['daemmen']
            . ' sonne=' . $s_dm['sonne_hoehe']);
    $mess_dm2 = $mess_dm; $mess_dm2['aussen']['v'] = 18.0;
    $pruefe('In einer lauen Nacht wird nicht gedaemmt',
            (int) fb_rechnen($cfg_dm, $mess_dm2, $t_nacht2, array())['fenster']['1']['daemmen'] === 0,
            'Aussenluft 18 Grad');
    $mess_dm3 = $mess_dm; $mess_dm3['prognose']['v'] = 30.0;
    $pruefe('Vor einem heissen Tag wird nachts nicht gedaemmt',
            (int) fb_rechnen($cfg_dm, $mess_dm3, $t_nacht2, array())['fenster']['1']['daemmen'] === 0,
            'Tagesprognose 30 Grad');
    $cfg_dm0 = $cfg_dm; $cfg_dm0['daemmen_ein'] = 0; $cfg_dm0 = fb_config_richten($cfg_dm0);
    $pruefe('Abgeschaltete Nachtdaemmung meldet nie',
            (int) fb_rechnen($cfg_dm0, $mess_dm, $t_nacht2, array())['fenster']['1']['daemmen'] === 0,
            'abgeschaltet');

    /* --- 7. Rueckmeldung der Stellung --- */
    $cfg_st = $cfg;
    $cfg_st['stellung_ein'] = 1; $cfg_st['stellung_zu'] = 70; $cfg_st['stellung_frist'] = 900;
    $cfg_st = fb_config_richten($cfg_st);
    $mess_st = $mess_august;
    $mess_st['stellung.wozi'] = array('v' => 0, 't' => $t0);   // offen, obwohl beschattet
    $s_st1 = fb_rechnen($cfg_st, $mess_st, $t0, array());
    $pruefe('Eine Abweichung wird erkannt, aber noch nicht gemeldet',
            (int) $s_st1['fenster']['1']['gefahren'] === 0
            && (int) $s_st1['nicht_gefahren'] === 0,
            'gefahren=' . $s_st1['fenster']['1']['gefahren']
            . ' gemeldet=' . (int) $s_st1['nicht_gefahren']);
    $mess_st2 = $mess_st;
    foreach ($mess_st2 as $k => $v) { $mess_st2[$k]['t'] = $t0 + 1000; }
    $s_st2 = fb_rechnen($cfg_st, $mess_st2, $t0 + 1000, $s_st1);
    $pruefe('Nach der Frist wird die Abweichung gemeldet',
            (int) $s_st2['nicht_gefahren'] === 1,
            'nicht_gefahren=' . $s_st2['nicht_gefahren']);
    $mess_st3 = $mess_st;
    $mess_st3['stellung.wozi'] = array('v' => 100, 't' => $t0);
    $pruefe('Ein gefahrener Rollladen wird nicht beanstandet',
            (int) fb_rechnen($cfg_st, $mess_st3, $t0, array())['fenster']['1']['gefahren'] === 1,
            'Stellung 100 Prozent');
    $s_st0 = fb_rechnen($cfg, $mess_st, $t0, array());
    $pruefe('Ohne eingeschaltete Auswertung bleibt die Stellung unbekannt',
            (int) $s_st0['fenster']['1']['gefahren'] === -1,
            'gefahren=' . $s_st0['fenster']['1']['gefahren']);

    /* --- 7a. Gewertet wird nur eine Forderung (0.12.17) ---
     * Verlangt ist ein geschlossener Rollladen bei beschatten = 1 ODER
     * daemmen = 1. Ohne Forderung: -1, nichts gemeldet, nichts gezaehlt,
     * abweicht_seit 0. Bis 0.12.16 galt ein ohne Forderung geschlossener
     * Rollladen jede Nacht als "passt nicht", und die Nachtdaemmung wurde
     * nicht gewertet. */
    $sv = function ($s) {
        $e = $s['fenster']['1'];
        return 'beschatten=' . $e['beschatten'] . ' daemmen=' . $e['daemmen']
             . ' stellung=' . $e['stellung'] . ' gefahren=' . $e['gefahren']
             . ' gemeldet=' . (empty($e['gemeldet']) ? 0 : 1)
             . ' abweicht_seit=' . (isset($e['abweicht_seit']) ? (int) $e['abweicht_seit'] : 0)
             . ' nicht_gefahren=' . (int) $s['nicht_gefahren'];
    };
    $mit_stellung = function ($mess, $t, $stellung) {
        foreach ($mess as $k => $v) { $mess[$k]['t'] = $t; }
        $mess['stellung.wozi'] = array('v' => $stellung, 't' => $t);
        return $mess;
    };
    $cfg_sd = $cfg_dm;                      // Nachtdaemmung an (5 Grad), Stellung an
    $cfg_sd['stellung_ein'] = 1; $cfg_sd['stellung_zu'] = 70; $cfg_sd['stellung_frist'] = 900;
    $cfg_sd = fb_config_richten($cfg_sd);

    // a) nichts verlangt (Nacht, Daemmung aus), Rollladen zu, ueber die Frist
    $s_a1 = fb_rechnen($cfg_st, $mit_stellung($mess_dm, $t_nacht2, 100), $t_nacht2, array());
    $s_a2 = fb_rechnen($cfg_st, $mit_stellung($mess_dm, $t_nacht2 + 1000, 100), $t_nacht2 + 1000, $s_a1);
    $e_a = $s_a2['fenster']['1'];
    $pruefe('Stellung a: nichts verlangt, Rollladen zu - keine Aussage, nichts gemeldet',
            (int) $e_a['beschatten'] === 0 && (int) $e_a['daemmen'] === 0
            && (int) $e_a['gefahren'] === -1 && empty($e_a['gemeldet'])
            && empty($e_a['abweicht_seit']) && (int) $s_a2['nicht_gefahren'] === 0,
            $sv($s_a2));

    // b) Beschattung verlangt, Rollladen offen, nach der Frist (Stand s_st2 oben)
    $e_b = $s_st2['fenster']['1'];
    $pruefe('Stellung b: Beschattung verlangt, offen, nach der Frist - 0, gemeldet, gezaehlt',
            (int) $e_b['beschatten'] === 1 && (int) $e_b['gefahren'] === 0
            && !empty($e_b['gemeldet']) && (int) $s_st2['nicht_gefahren'] === 1,
            $sv($s_st2));

    // c) Nachtdaemmung verlangt, Rollladen offen, nach der Frist
    $s_c1 = fb_rechnen($cfg_sd, $mit_stellung($mess_dm, $t_nacht2, 0), $t_nacht2, array());
    $s_c2 = fb_rechnen($cfg_sd, $mit_stellung($mess_dm, $t_nacht2 + 1000, 0), $t_nacht2 + 1000, $s_c1);
    $e_c = $s_c2['fenster']['1'];
    $pruefe('Stellung c: Nachtdaemmung verlangt, offen, nach der Frist - 0, gemeldet, gezaehlt',
            (int) $e_c['beschatten'] === 0 && (int) $e_c['daemmen'] === 1
            && (int) $e_c['gefahren'] === 0 && !empty($e_c['gemeldet'])
            && (int) $s_c2['nicht_gefahren'] === 1,
            $sv($s_c2));

    // d) Nachtdaemmung verlangt, Rollladen zu
    $s_d = fb_rechnen($cfg_sd, $mit_stellung($mess_dm, $t_nacht2, 100), $t_nacht2, array());
    $pruefe('Stellung d: Nachtdaemmung verlangt, Rollladen zu - 1',
            (int) $s_d['fenster']['1']['daemmen'] === 1
            && (int) $s_d['fenster']['1']['gefahren'] === 1 && (int) $s_d['nicht_gefahren'] === 0,
            $sv($s_d));

    // e) Wechsel von "verlangt, abweichend" (s_st1 oben) auf "nicht verlangt"
    $s_e2 = fb_rechnen($cfg_st, $mit_stellung($mess_dm, $t_nacht2, 100), $t_nacht2, $s_st1);
    $e_e = $s_e2['fenster']['1'];
    $pruefe('Stellung e: Wechsel auf nicht verlangt setzt die Abweichungszeit zurueck',
            (int) $s_st1['fenster']['1']['gefahren'] === 0
            && (int) $s_st1['fenster']['1']['abweicht_seit'] === $t0
            && (int) $e_e['gefahren'] === -1 && empty($e_e['abweicht_seit'])
            && empty($e_e['gemeldet']) && (int) $s_e2['nicht_gefahren'] === 0,
            $sv($s_e2));

    // e2) am naechsten Morgen wieder verlangt und offen: die Frist beginnt von vorn
    $t_morgen = $t0 + 86400;
    $s_e3 = fb_rechnen($cfg_st, $mit_stellung($mess_august, $t_morgen, 0), $t_morgen, $s_e2);
    $e_e3 = $s_e3['fenster']['1'];
    $pruefe('Stellung e2: wieder verlangt - die Frist beginnt von vorn',
            (int) $e_e3['beschatten'] === 1 && (int) $e_e3['gefahren'] === 0
            && isset($e_e3['abweicht_seit']) && (int) $e_e3['abweicht_seit'] === $t_morgen
            && empty($e_e3['gemeldet']) && (int) $s_e3['nicht_gefahren'] === 0,
            $sv($s_e3));

    // f) Stellung unbekannt (Auswertung an, nichts gemeldet), Beschattung verlangt
    $s_f = fb_rechnen($cfg_st, $mess_august, $t0, array());
    $pruefe('Stellung f: Stellung unbekannt - weiter -1',
            (int) $s_f['fenster']['1']['beschatten'] === 1
            && (int) $s_f['fenster']['1']['stellung'] === -1
            && (int) $s_f['fenster']['1']['gefahren'] === -1 && (int) $s_f['nicht_gefahren'] === 0,
            $sv($s_f));

    /* --- 2. Die Fensterliste aus einer Projektdatei ---
     *
     * Das Pruefstueck ist hier absichtlich klein und selbstgebaut: es prueft
     * das LESEN, nicht die Projektdatei dieser Anlage. Enthalten sind genau
     * die drei Faelle, auf die es ankommt - ein gewoehnlicher Baustein, zwei
     * Bausteine, aus deren Namen dasselbe Kuerzel wuerde, und einer ohne
     * ablesbare Richtung. */
    $xml = '<?xml version="1.0" encoding="utf-8"?><ControlList>'
         . '<C Type="AutoJalousie" Title="Rollladen EG Flur Fenster">'
         . '<Co K="Type" Def="1" U="a"/><Co K="Dir" Def="104" U="b"/>'
         . '<Co K="DirTol" Def="85" U="c"/>'
         . '<C Type="Sonstiges" Title="Kind"><Co K="Dir" Def="999" U="d"/></C>'
         . '</C>'
         . '<C Type="AutoJalousie" Title="Rollladen EG Esszimmer Tuer">'
         . '<Co K="Dir" Def="198" U="e"/></C>'
         . '<C Type="AutoJalousie" Title="Rollladen EG Esszimmer Tuer">'
         . '<Co K="Dir" Def="194" U="f"/></C>'
         . '<C Type="AutoJalousie" Title="Ohne Richtung">'
         . '<Co K="Dir" U="g"/></C>'
         . '</ControlList>';
    list($liste_p, $fehler_p) = fb_projekt_lesen($xml);
    $pruefe('Drei von vier Bausteinen sind lesbar',
            count($liste_p) === 3 && count($fehler_p) === 1,
            count($liste_p) . ' gelesen, ' . count($fehler_p) . ' gemeldet');
    $pruefe('Die Richtung des ersten Bausteins ist 104 und nicht die des Kindelements',
            count($liste_p) > 0 && (int) $liste_p[0]['azimut'] === 104,
            count($liste_p) > 0 ? (string) $liste_p[0]['azimut'] : '-');
    $kuerzel_p = array();
    foreach ($liste_p as $x) { $kuerzel_p[] = $x['kuerzel']; }
    $pruefe('Zwei gleichnamige Bausteine bekommen VERSCHIEDENE Kuerzel',
            count($kuerzel_p) === count(array_unique($kuerzel_p)),
            implode(', ', $kuerzel_p));
    $pruefe('Ein Baustein ohne ablesbare Richtung wird gemeldet und nicht geraten',
            in_array('Ohne Richtung', $fehler_p, true), implode(', ', $fehler_p));
    /* 0.12.28 (Issue 1): Automatikbeschattung Integriert und Dachfenster
     * Beschattung werden mitgelesen, in der Reihenfolge der Datei; beim
     * Dachfenster kommt die Neigung aus Tilt, und ein fehlendes Tilt wird
     * gemeldet statt geraten. */
    $xml_n = '<C Type="ShadeRoof" Title="Fenster B"><Co K="Dir" Def="68"/>'
           . '<Co K="Tilt" Def="23"/><Co K="DirTol1" Def="85"/><Co K="DirTol2" Def="60"/></C>'
           . '<C Type="Jalousiemotor" Title="Fenster A"><Co K="Dir" Def="248"/>'
           . '<Co K="DirTol" Def="85"/><Co K="DirTol2" Def="60"/></C>'
           . '<C Type="ShadeRoof" Title="Fenster C"><Co K="Dir" Def="100"/><Co K="Tilt"/></C>';
    list($liste_n, $fehler_n) = fb_projekt_lesen($xml_n);
    $pruefe('Dachfenster Beschattung und Automatikbeschattung Integriert werden gelesen',
            count($liste_n) === 3 && !$fehler_n
            && $liste_n[0]['typ'] === 'ShadeRoof' && (int) $liste_n[0]['azimut'] === 68
            && (int) $liste_n[0]['dirtol'] === 85 && $liste_n[0]['neigung'] === 23
            && $liste_n[1]['typ'] === 'Jalousiemotor' && (int) $liste_n[1]['azimut'] === 248
            && (int) $liste_n[1]['dirtol'] === 85,
            json_encode($liste_n));
    $pruefe('Ein Dachfenster ohne ablesbares Tilt bekommt keine geratene Neigung',
            isset($liste_n[2]) && $liste_n[2]['neigung'] === null
            && $liste_n[2]['neigung_hinweis'] === 'FEHLT',
            isset($liste_n[2]) ? json_encode($liste_n[2]) : 'fehlt');
    /* --- Der vorzeitige Rueckweg traegt die Zaehler mit ---
     *
     * Ohne Standort steigt fb_rechnen() sofort aus. Wer danach 'anzahl'
     * oder 'beschatten_anzahl' liest, bekam bis 0.10.0 eine PHP-Meldung
     * statt einer Zahl - und zwar genau auf einer frisch installierten
     * Anlage, auf der der Standort noch fehlt und schon ein Messwert
     * hereinkommt. Gefunden hat das der Endpunkttest, nicht das Lesen.
     *
     * Der Sonnenstand darf dabei ausdruecklich NICHT mitkommen: 0 Grad
     * Hoehe ist kein fehlender Wert, sondern ein Sonnenaufgang. */
    $cfg_ohne_ort = fb_config_richten(fb_vorgaben());
    $cfg_ohne_ort['breite'] = 0.0;
    $cfg_ohne_ort['laenge'] = 0.0;
    $s_ohne = fb_rechnen($cfg_ohne_ort, array(), 1787486400);
    $pruefe('Ohne Standort wird das auch gemeldet',
            $s_ohne['meldung'] === 'KEIN_STANDORT', $s_ohne['meldung']);
    $pruefe('Ohne Standort tragen die Zaehler trotzdem eine Zahl',
            isset($s_ohne['anzahl']) && isset($s_ohne['beschatten_anzahl'])
            && (int) $s_ohne['anzahl'] === 0
            && (int) $s_ohne['beschatten_anzahl'] === 0,
            'anzahl=' . (isset($s_ohne['anzahl']) ? $s_ohne['anzahl'] : 'FEHLT')
            . ' beschatten=' . (isset($s_ohne['beschatten_anzahl'])
                                ? $s_ohne['beschatten_anzahl'] : 'FEHLT'));
    $pruefe('Ohne Standort steht KEIN Sonnenstand da',
            !isset($s_ohne['sonne_hoehe']) && !isset($s_ohne['sonne_azimut']),
            isset($s_ohne['sonne_hoehe']) ? 'sonne_hoehe=' . $s_ohne['sonne_hoehe'] : 'nicht gesetzt');

    /* Und der Haken, der beim Uebernehmen einmal fehlte: ein Vorschlag mit
     * Raumschluessel muss die Raumwerte auch einschalten. Sonst rechnet das
     * Plugin fuer jedes uebernommene Fenster ohne Raumteil weiter - und
     * meldet dabei NICHTS, weil kein Messwert fehlt. */
    $cfg_leer = fb_config_richten(array_merge(fb_vorgaben(), array('fenster' => array())));
    $pruefe('Eine leere Fensterzeile hat die Raumwerte zu Recht aus',
            (int) $cfg_leer['fenster'][0]['raumwerte'] === 0
            && $cfg_leer['fenster'][0]['raum'] === '',
            'raumwerte=' . $cfg_leer['fenster'][0]['raumwerte']);
    $cfg_mit = $cfg_leer;
    $cfg_mit['fenster'][0]['kuerzel']   = 'PROBE';
    $cfg_mit['fenster'][0]['raum']      = 'probe';
    $cfg_mit['fenster'][0]['raumwerte'] = 1;
    $cfg_mit = fb_config_richten($cfg_mit);
    $pruefe('Mit Raumschluessel bleiben die Raumwerte an',
            (int) $cfg_mit['fenster'][0]['raumwerte'] === 1,
            'raumwerte=' . $cfg_mit['fenster'][0]['raumwerte']);

    $pruefe('Zwei Fenster desselben Zimmers bekommen denselben Raumschluessel',
            count($liste_p) === 3 && $liste_p[1]['raum'] === $liste_p[2]['raum'],
            count($liste_p) === 3 ? ($liste_p[1]['raum'] . ' / ' . $liste_p[2]['raum']) : '-');

    /* --- 6. Die Aufheizkonstante ---
     * Ausgeglichen wird durch den Ursprung. Bei genau proportionalen Daten
     * muss die Steigung exakt getroffen und die Streuung null werden. */
    $lern = array('wozi' => array(
        array('d' => '1', 'wh' => 1000, 'dt' => 1.5),
        array('d' => '2', 'wh' => 2000, 'dt' => 3.0),
        array('d' => '3', 'wh' => 4000, 'dt' => 6.0)));
    list($ln, $lk, $ls, $lr) = fb_lernkurve('wozi', $lern);
    $pruefe('Die Aufheizkonstante trifft eine saubere Gerade genau',
            $ln === 3 && abs($lk - 1.5) < 1e-9 && $ls < 1e-9,
            sprintf('n=%d k=%.4f Streuung=%.4f', $ln, $lk, $ls));
    $lern2 = $lern;
    $lern2['wozi'][] = array('d' => '4', 'wh' => 1000, 'dt' => 6.0);   // Ausreisser
    list($ln2, $lk2, $ls2, ) = fb_lernkurve('wozi', $lern2);
    $pruefe('Ein Ausreisser erhoeht die Streuung sichtbar',
            $ls2 > $ls && $ln2 === 4, sprintf('Streuung %.3f bei n=%d', $ls2, $ln2));
    $pruefe('Ohne Daten meldet die Lernkurve null Tage',
            fb_lernkurve('gibtsnicht', $lern)[0] === 0, 'n=0');

    /* --- 12. Die Gegenprobe gegen die Ertragsprognose --- */
    $cfg_pv = $cfg; $cfg_pv['pv_gegenprobe'] = 1; $cfg_pv['pv_abweichung'] = 25;
    $cfg_pv = fb_config_richten($cfg_pv);
    $tage_pv = array('tage' => array());
    for ($i = 0; $i < 10; $i++) {
        $tage_pv['tage'][] = array('d' => (string) $i, 's' => 1000, 'p' => 1000);
    }
    $pv1 = fb_pv_pruefen($cfg_pv, $tage_pv);
    $pruefe('Gleichlaufende Reihen ergeben keine Abweichung',
            $pv1['tage'] === 10 && $pv1['abweichung'] === 0 && $pv1['warnt'] === 0,
            sprintf('tage=%d abw=%d', $pv1['tage'], $pv1['abweichung']));
    for ($i = 10; $i < 15; $i++) {
        $tage_pv['tage'][] = array('d' => (string) $i, 's' => 500, 'p' => 1000);
    }
    $pv2 = fb_pv_pruefen($cfg_pv, $tage_pv);
    $pruefe('Ein halbierter Geber wird als 50 Prozent Abweichung gemeldet',
            $pv2['abweichung'] === -50 && $pv2['warnt'] === 1,
            sprintf('abw=%d warnt=%d', $pv2['abweichung'], $pv2['warnt']));
    $pruefe('Unter zehn Tagen wird gar nichts behauptet',
            fb_pv_pruefen($cfg_pv, array('tage' => array(
                array('d' => '1', 's' => 1, 'p' => 9))))['abweichung'] === 0,
            'zu wenig Tage');
    $pruefe('Der Median trifft die Mitte',
            abs(fb_median(array(1, 3, 7, 9)) - 5.0) < 1e-9
            && abs(fb_median(array(4, 1, 9)) - 4.0) < 1e-9,
            sprintf('%.1f und %.1f', fb_median(array(1, 3, 7, 9)), fb_median(array(4, 1, 9))));

    /* --- 10. Der Tagesbericht --- */
    $bil_b = fb_bilanz_leer('2026-08-23');
    $bil_b['fenster'] = array('1' => 4200.0);
    $bil_b['zu_s'] = array('1' => 15600);
    $bil_b['spitze'] = array('1' => array('w' => 953, 't' => $t0));
    $bil_b['strahlung'] = 5100.0;
    $bericht = fb_bericht_text($cfg, $bil_b, $stand_b);
    $pruefe('Der Tagesbericht nennt Menge, Dauer und Spitze',
            strpos($bericht, '4.2 kWh') !== false && strpos($bericht, '953 W') !== false
            /* O16: die Dauer steht im Satz der Sprachdatei - in jeder Sprache. */
            && strpos($bericht, sprintf(fb_t('FB_SATZ.B_LAENGSTE'),
                   isset($stand_b['fenster']['1']['kuerzel']) ? $stand_b['fenster']['1']['kuerzel'] : '#1',
                   4, 20)) !== false,
            substr($bericht, 0, 120));

    /* --- 3. Das Bild des Verschattungshorizonts --- */
    $cfg_svg = $cfg; $cfg_svg['fenster'][0]['horizont'] = '60:5, 95:28, 130:12, 200:0';
    $cfg_svg = fb_config_richten($cfg_svg);
    $svg = fb_horizont_svg($cfg_svg['fenster'][0], $cfg_svg, $t0);
    $vorher_svg = libxml_use_internal_errors(true);
    $svg_ok = simplexml_load_string($svg) !== false;
    libxml_clear_errors();
    libxml_use_internal_errors($vorher_svg);
    $pruefe('Das Horizontbild ist wohlgeformtes SVG', $svg_ok, strlen($svg) . ' Bytes');
    $pruefe('Das Horizontbild zeigt Sonnenbahn, Horizont und Fensterrichtung',
            substr_count($svg, '<polyline') >= 2 && strpos($svg, '<polygon') !== false,
            substr_count($svg, '<polyline') . ' Linienzuege');

    /* --- Die Felder haengen an der Konfiguration --- */
    $cfg_f0 = $cfg;
    $cfg_f0['vorschau'] = 0; $cfg_f0['daemmen_ein'] = 0; $cfg_f0['stellung_ein'] = 0;
    $cfg_f0['fenster'][0]['blend_hoehe'] = 0;
    $cfg_f0 = fb_config_richten($cfg_f0);
    $cfg_f1 = $cfg_f0;
    $cfg_f1['vorschau'] = 1800; $cfg_f1['daemmen_ein'] = 1; $cfg_f1['stellung_ein'] = 1;
    $cfg_f1['fenster'][0]['blend_hoehe'] = 25;
    $cfg_f1 = fb_config_richten($cfg_f1);
    $pruefe('Abgeschaltete Funktionen erzeugen keine virtuellen Eingaenge',
            !isset(fb_felder($cfg_f0)['URTEIL30']) && !isset(fb_felder($cfg_f0)['DAEMMEN'])
            && !isset(fb_felder($cfg_f0)['GEFAHREN']) && !isset(fb_felder($cfg_f0)['BLENDUNG']),
            implode(', ', array_keys(fb_felder($cfg_f0))));
    $pruefe('Eingeschaltete Funktionen erzeugen ihre virtuellen Eingaenge',
            isset(fb_felder($cfg_f1)['URTEIL30']) && isset(fb_felder($cfg_f1)['DAEMMEN'])
            && isset(fb_felder($cfg_f1)['GEFAHREN']) && isset(fb_felder($cfg_f1)['BLENDUNG']),
            implode(', ', array_keys(fb_felder($cfg_f1))));
    $pruefe('Die Werteliste folgt derselben Feldliste',
            count(array_diff(
                array_map(function ($k) { return 'WOZI' . $k; }, array_keys(fb_felder($cfg_f1))),
                array_keys(fb_felderwerte(fb_rechnen($cfg_f1, $mess_august, $t0, array()), $cfg_f1))
            )) === 0,
            'Feldliste und Werteliste decken sich');

    /* --- Pflicht haengt an der Konfiguration --- */
    $pruefe('prognose1 ist erst Pflicht, wenn der Vorabendteil laeuft',
            !in_array('prognose1', fb_messgroessen_pflicht($cfg), true)
            && in_array('prognose1', fb_messgroessen_pflicht($cfg_vb), true),
            implode(', ', fb_messgroessen_pflicht($cfg_vb)));
    $pruefe('aussen ist erst Pflicht, wenn die Nachtdaemmung laeuft',
            !in_array('aussen', fb_messgroessen_pflicht($cfg), true)
            && in_array('aussen', fb_messgroessen_pflicht($cfg_dm), true),
            implode(', ', fb_messgroessen_pflicht($cfg_dm)));

    /* --- 9. Ein unlesbarer Horizontpunkt wird abgewiesen, nicht geraten --- */
    list($punkte, $unlesbar) = fb_horizont_lesen('80:22, unfug, 110:14');
    $pruefe('Unlesbarer Stuetzpunkt wird abgewiesen',
            count($punkte) === 2 && count($unlesbar) === 1,
            count($punkte) . ' gute, ' . count($unlesbar) . ' schlechte');

    /* --- G3. Gruppe 3 / MQTT (0.12.19): -999/-1, status/ok, Gateway-Namen, Namenstabelle, Befehle ---
     * Die Sollwerte stehen hier ausgeschrieben - die 27 Namen und 8 Befehle der Musterprojekt-Seiten
     * (Musterprojekt/baustein_listen.txt, Stand 19.10.2026) -, nicht aus der Funktion abgeleitet. */
    $s_g3 = $s_alt;
    unset($s_g3['sonne_hoehe'], $s_g3['sonne_azimut']);
    $s_g3['prognose'] = -99;
    $s_g3['felder'] = fb_felderwerte($s_g3);
    $s_g3['ts'] = time();
    $z_g3 = fb_zeile($s_g3, 900);
    $pruefe('Ohne Sonnenstand und Rechnung: Statuszeile SONNE_H=-999, SONNE_AZ=-1, SAISON=-999',
            strpos($z_g3, ';SONNE_H=-999;') !== false && strpos($z_g3, ';SONNE_AZ=-1;') !== false
            && strpos($z_g3, ';SAISON=-999;') !== false,
            trim(strtok($z_g3, "\n")));
    $z_g3a = $s_g3; $z_g3a['ts'] = time() - 3 * 86400;
    $zl_g3a = fb_zeile($z_g3a, 900);
    $pruefe('Veralteter Stand: SONNE_H=-999, SONNE_AZ=-1, SAISON=-999 statt 0',
            strpos($zl_g3a, ';SONNE_H=-999;') !== false && strpos($zl_g3a, ';SONNE_AZ=-1;') !== false
            && strpos($zl_g3a, ';SAISON=-999;') !== false,
            trim(strtok($zl_g3a, "\n")));
    $m_g3 = fb_mqtt_nachrichten(fb_config_richten(fb_vorgaben()), $s_g3, 7);
    $pruefe('MQTT ohne Sonnenstand: sonne_hoehe -999, sonne_azimut -1, saison -999, status/zaehler 7',
            isset($m_g3['sonne_hoehe'], $m_g3['sonne_azimut'], $m_g3['saison'], $m_g3['status/zaehler'])
            && $m_g3['sonne_hoehe'] === -999 && $m_g3['sonne_azimut'] === -1 && $m_g3['saison'] === -999
            && $m_g3['status/zaehler'] === 7,
            json_encode(array_intersect_key($m_g3, array_flip(array('sonne_hoehe', 'sonne_azimut', 'saison',
                                                                   'status/ok', 'status/zaehler')))));
    $st_frisch = $s_alt; $st_frisch['ts'] = time(); $st_frisch['ok'] = 1;
    $st_alt3 = $st_frisch; $st_alt3['ts'] = time() - 3 * 86400;
    $st_nok = $st_frisch; $st_nok['ok'] = 0;
    $st_zk = $st_frisch; $st_zk['ts'] = time() + 60;
    $st_901 = $st_frisch; $st_901['ts'] = time() - 901;
    $pruefe('status/ok: frisch und ok 1; drei Tage alt, ok 0, 60 s Zukunft, 901 s alt je 0',
            fb_status_ok($st_frisch, 900) === 1 && fb_status_ok($st_alt3, 900) === 0
            && fb_status_ok($st_nok, 900) === 0 && fb_status_ok($st_zk, 900) === 0
            && fb_status_ok($st_901, 86400) === 0,
            fb_status_ok($st_frisch, 900) . fb_status_ok($st_alt3, 900) . fb_status_ok($st_nok, 900)
            . fb_status_ok($st_zk, 900) . fb_status_ok($st_901, 86400));
    $pruefe('status/ok und OK der Statuszeile sagen dasselbe (frisch 1, alt 0)',
            (strpos(fb_zeile($st_frisch + array('felder' => fb_felderwerte($st_frisch)), 900), ';OK=1;') !== false)
            === (fb_status_ok($st_frisch, 900) === 1)
            && (strpos(fb_zeile($st_alt3 + array('felder' => fb_felderwerte($st_alt3)), 900), ';OK=0;') !== false)
            === (fb_status_ok($st_alt3, 900) === 0),
            'frisch ' . fb_status_ok($st_frisch, 900) . ', alt ' . fb_status_ok($st_alt3, 900));
    $pruefe('Gateway-Namen: Kuerzel behaelt die Schreibweise, "/" wird "_"',
            fb_mqtt_gateway_name('WZ/urteil', array('mqtt_topic' => 'fenster')) === 'fenster_WZ_urteil'
            && fb_mqtt_gateway_name('status/zaehler', array('mqtt_topic' => 'fenster')) === 'fenster_status_zaehler'
            && fb_mqtt_gateway_name('status/ok', array('mqtt_topic' => 'haus/fb')) === 'haus_fb_status_ok',
            fb_mqtt_gateway_name('WZ/urteil', array('mqtt_topic' => 'fenster')));
    $cfg_mp = fb_vorgaben();
    $cfg_mp['fenster'] = array(array('kuerzel' => 'WZ', 'name' => 'Wohnzimmer', 'raum' => 'wohnzimmer',
                                     'raumwerte' => 1, 'aktiv' => 1, 'azimut' => 180, 'blend_hoehe' => 20,
                                     'daemmen' => 1));
    $cfg_mp['vorschau'] = 1800; $cfg_mp['daemmen_ein'] = 1; $cfg_mp['stellung_ein'] = 1;
    $cfg_mp['pv_gegenprobe'] = 1; $cfg_mp['bericht_ein'] = 1; $cfg_mp['mqtt_topic'] = 'fenster';
    $cfg_mp = fb_config_richten($cfg_mp);
    $muster_soll = array('fenster_status_ok', 'fenster_status_zaehler', 'fenster_WZ_beschatten30',
        'fenster_WZ_blendung', 'fenster_WZ_daemmen', 'fenster_WZ_gefahren', 'fenster_WZ_beschatten',
        'fenster_WZ_grund', 'fenster_saison', 'fenster_wh_tag', 'fenster_fenster_anzahl',
        'fenster_beschatten_anzahl', 'fenster_beschatten30_anzahl', 'fenster_blendung_anzahl',
        'fenster_daemmen_anzahl', 'fenster_nicht_gefahren', 'fenster_sonne_hoehe', 'fenster_sonne_azimut',
        'fenster_strahlung', 'fenster_WZ_urteil', 'fenster_WZ_watt', 'fenster_WZ_glas', 'fenster_WZ_wh',
        'fenster_WZ_urteil30', 'fenster_WZ_begruendung', 'fenster_bericht', 'fenster_pv_abweichung');
    $nt_mp = fb_mqtt_namen($cfg_mp);
    $haken_mp = array(); $muster_ist = array();
    foreach ($nt_mp as $e_mp) {
        if ($e_mp['haken']) { $haken_mp[] = $e_mp['name']; }
        if ($e_mp['muster']) { $muster_ist[] = $e_mp['name']; }
    }
    $pruefe('Namenstabelle Musterprojekt: 28 Haken, die 27 Namen der Musterseiten, dazu status/befehle',
            count($haken_mp) === 28 && count($muster_ist) === 27 && !array_diff($muster_soll, $muster_ist)
            && !array_diff($muster_ist, $muster_soll) && in_array('fenster_status_befehle', $haken_mp, true),
            count($haken_mp) . ' Haken, ' . count($muster_ist) . ' Musternamen; fehlt '
            . implode(',', array_diff($muster_soll, $muster_ist)) . '; zuviel '
            . implode(',', array_diff($muster_ist, $muster_soll)));
    list(, $nt_tab, $nt_send) = fb_mqtt_namen_pruefen($cfg_mp);
    $pruefe('Namenstabelle und Themenliste decken sich (Musterkonfiguration)', !$nt_tab && !$nt_send,
            'nur Tabelle ' . implode(',', $nt_tab) . '; nur Liste ' . implode(',', $nt_send));
    /* Nachtwelle N3 (0.12.21): Selbsttest Gateway V2 gegen subscriptions.json - der reine Abgleich an der
     * Musterkonfiguration: vollstaendig / ein Haken fehlt / Noncached fehlt / Noncached zu viel (Fehler mit Thema), dazu das
     * Lesen der Datei. Noncached genau status/ok und status/befehle (fb_mqtt_noncached()). */
    $v2_abo = array();
    $v2_nc = array();
    foreach ($nt_mp as $e_mp) {
        if (!$e_mp['haken']) { continue; }
        $v2_abo[fb_mqtt_thema('fenster/' . $e_mp['thema'])] = (bool) $e_mp['noncached'];
        if ($e_mp['noncached']) { $v2_nc[] = $e_mp['thema']; }
    }
    sort($v2_nc);
    $v2_a = fb_mqtt_v2_abgleich($nt_mp, $v2_abo, 'fenster');
    $v2_x = $v2_abo; unset($v2_x['fenster/WZ/grund']);
    $v2_b = fb_mqtt_v2_abgleich($nt_mp, $v2_x, 'fenster');
    $v2_x = $v2_abo; $v2_x['fenster/status/ok'] = false;
    $v2_c = fb_mqtt_v2_abgleich($nt_mp, $v2_x, 'fenster');
    $v2_x = $v2_abo; $v2_x['fenster/WZ/grund'] = true;
    $v2_d = fb_mqtt_v2_abgleich($nt_mp, $v2_x, 'fenster');
    $pruefe('Gateway V2: Abgleich vollstaendig / Haken fehlt / Noncached fehlt / Noncached zu viel',
            $v2_a[0] === true && $v2_a[3] === 28 && $v2_a[4] === 28 && $v2_a[5] === 2
            && $v2_nc === array('status/befehle', 'status/ok')
            && $v2_b[0] === false && $v2_b[1] === array('fenster/WZ/grund') && !$v2_b[2]
            && $v2_c[0] === false && !$v2_c[1] && $v2_c[2] === array('fenster/status/ok')
            && $v2_d[0] === false && $v2_d[6] === array('fenster/WZ/grund'),
            json_encode(array($v2_a, $v2_b[1], $v2_c[2], $v2_d[0], $v2_nc)));
    $v2_e = fb_mqtt_v2_abos(array('Subscriptions' => array(array('Id' => 'fenster/status/ok', 'Noncached' => 'true'),
        array('Id' => 'fenster/x', 'Noncached' => false), array('id' => 'fenster/y'), 'kaputt',
        array('Noncached' => 1), array('Id' => 'fenster/z', 'Noncached' => array(1)))));
    $pruefe('Gateway V2: subscriptions.json lesen (Id/id, Noncached als Text/Wahrheitswert, kaputte Eintraege)',
            $v2_e === array('fenster/status/ok' => true, 'fenster/x' => false, 'fenster/y' => false, 'fenster/z' => false)
            && fb_mqtt_v2_abos('x') === null && fb_mqtt_v2_abos(array()) === array(),
            json_encode($v2_e));
    $bef_soll = array(
        'fenster/befehl/messwert/strahlung <v.0>', 'fenster/befehl/messwert/prognose <v.1>',
        'fenster/befehl/messwert/aussen <v.1>', 'fenster/befehl/messwert/prognose1 <v.1>',
        'fenster/befehl/messwert/pv_prognose <v.0>', 'fenster/befehl/messwert/ist/wohnzimmer <v.1>',
        'fenster/befehl/messwert/grenze/wohnzimmer <v.1>', 'fenster/befehl/messwert/stellung/wz <v.0>');
    $bef_ist = array();
    foreach (fb_befehl_namen($cfg_mp) as $b_mp) { $bef_ist[] = $b_mp['thema'] . ' ' . $b_mp['format']; }
    sort($bef_soll); sort($bef_ist);
    $pruefe('Befehle der Musterkonfiguration = die 8 Befehle der Musterseiten (Thema und Format)',
            $bef_soll === $bef_ist, implode(' | ', $bef_ist));

    /* --- G36. Gruppe 36 (0.12.20, Entscheidung 1 / T2-A): EINE Liste fuer Sperre, fehlend, ok und meldung ---
     * Die Faelle B, B3, C, C3 und D des Pruefberichts und des Entwurfs (Proben t2a.php, probe_t2a_g36.php). Geeicht
     * durch Zurueckbauen: mit der alten fehlend-Zeile (feste Pflichtspalte) werden B3 und C3 rot, mit der alten Sperre
     * (fb_messgroessen_pflicht()) B, C und D. */
    $g36_f = array_merge(fb_fenster_vorgabe(), array('kuerzel' => 'WZ', 'name' => 'Wohnzimmer Sued', 'azimut' => 194,
        'raumwerte' => 0, 'flaeche' => 3.0, 'daemmen' => 1));
    $g36_cfg = function ($extra) use ($ort, $g36_f) {
        return fb_config_richten(array_merge(fb_vorgaben(), array('breite' => $ort[0], 'laenge' => $ort[1],
            'fenster' => array($g36_f)), $extra));
    };
    $g36_mw = function ($w, $t) {
        $m = array();
        foreach ($w as $k => $v) { $m[$k] = array('v' => $v, 't' => $t); }
        return $m;
    };
    $g36_zeig = function ($st) {
        $e = reset($st['fenster']);
        return 'ok=' . (int) $st['ok'] . ' meldung=' . $st['meldung'] . ' fehlend=[' . implode(',', $st['fehlend'])
             . '] grund=' . (is_array($e) ? $e['grund'] : '-');
    };
    $g36_grund = function ($st) { $e = reset($st['fenster']); return is_array($e) ? (string) $e['grund'] : ''; };
    /* Die Uhrzeiten gelten in Europe/Berlin, gleich welche Zeitzone das PHP mitbringt (env -i: UTC). Sonst laege
     * 17 Uhr bei 13 Grad Sonnenhoehe, und 800 W/m2 waeren dort zu Recht unmoeglich (gemessen in WSL, 28.10.2026).
     * Die Zone wird nach den Faellen zurueckgestellt. */
    $g36_tz = date_default_timezone_get();
    date_default_timezone_set('Europe/Berlin');
    $g36_mittag = mktime(13, 0, 0, 7, 15, 2026);
    $g36_zehn = mktime(10, 0, 0, 7, 15, 2026);
    $g36_siebzehn = mktime(17, 0, 0, 7, 15, 2026);
    $g36_nacht = mktime(23, 0, 0, 1, 15, 2026);
    $g36_b = array('strahlung' => 800, 'prognose' => 31);
    $g36_sB = fb_rechnen($g36_cfg(array('daemmen_ein' => 1)), $g36_mw($g36_b, $g36_mittag), $g36_mittag);
    $pruefe('T2-A B: Nachtdaemmung an, tags ohne Aussentemperatur - es wird gerechnet (ok=1)',
            (int) $g36_sB['ok'] === 1 && !$g36_sB['fehlend'] && $g36_grund($g36_sB) !== 'keine_daten', $g36_zeig($g36_sB));
    $g36_sB3 = fb_rechnen($g36_cfg(array('daemmen_ein' => 1)),
        $g36_mw(array('strahlung' => 0, 'prognose' => 2), $g36_nacht), $g36_nacht);
    $pruefe('T2-A B3: Nachtdaemmung an, nachts ohne Aussentemperatur - ok=0, MESSWERTE_FEHLEN [aussen]',
            (int) $g36_sB3['ok'] === 0 && $g36_sB3['meldung'] === 'MESSWERTE_FEHLEN'
            && $g36_sB3['fehlend'] === array('aussen'), $g36_zeig($g36_sB3));
    $g36_sC = fb_rechnen($g36_cfg(array('gewicht_morgen' => 20)), $g36_mw($g36_b, $g36_zehn), $g36_zehn);
    $pruefe('T2-A C: Vorabendteil mit Gewicht, 10 Uhr ohne Prognose morgen - es wird gerechnet (ok=1)',
            (int) $g36_sC['ok'] === 1 && !$g36_sC['fehlend'] && $g36_grund($g36_sC) !== 'keine_daten', $g36_zeig($g36_sC));
    $g36_sC3 = fb_rechnen($g36_cfg(array('gewicht_morgen' => 20)), $g36_mw($g36_b, $g36_siebzehn), $g36_siebzehn);
    $pruefe('T2-A C3: Vorabendteil mit Gewicht, 17 Uhr ohne Prognose morgen - ok=0, MESSWERTE_FEHLEN [prognose1]',
            (int) $g36_sC3['ok'] === 0 && $g36_sC3['meldung'] === 'MESSWERTE_FEHLEN'
            && $g36_sC3['fehlend'] === array('prognose1'), $g36_zeig($g36_sC3));
    $g36_sD = fb_rechnen($g36_cfg(array('pv_gegenprobe' => 1)), $g36_mw($g36_b, $g36_mittag), $g36_mittag);
    $pruefe('T2-A D: PV-Gegenprobe an, ohne PV-Prognose - es wird gerechnet (ok=1, pv_prognose nie Pflicht)',
            (int) $g36_sD['ok'] === 1 && !$g36_sD['fehlend'] && $g36_grund($g36_sD) !== 'keine_daten', $g36_zeig($g36_sD));
    date_default_timezone_set($g36_tz);
    /* Gruppe 36 (0.12.20, T2-C; Entwurf 4.8): fb_mqtt_themen($cfg) folgt der UEBERGEBENEN Konfiguration - hier
     * Nachtdaemmung und Blendschutz an, gespeichert ist keine (oder eine andere). Bis 0.12.19 entschied die Platte. */
    $g36_fb = $g36_f; $g36_fb['blend_hoehe'] = 20;
    $g36_cb = fb_config_richten(array_merge(fb_vorgaben(), array('breite' => $ort[0], 'laenge' => $ort[1],
        'fenster' => array($g36_fb), 'daemmen_ein' => 1)));
    $g36_c0 = fb_config_richten(array_merge(fb_vorgaben(), array('breite' => $ort[0], 'laenge' => $ort[1],
        'fenster' => array($g36_f), 'daemmen_ein' => 0)));
    $g36_tb = fb_mqtt_themen($g36_cb);
    $g36_t0 = fb_mqtt_themen($g36_c0);
    $g36_nb = fb_mqtt_nachrichten($g36_cb, fb_rechnen($g36_cb, $g36_mw($g36_b, $g36_mittag), $g36_mittag), 1);
    $pruefe('fb_mqtt_themen($cfg) und fb_mqtt_nachrichten() folgen der uebergebenen Konfiguration',
            isset($g36_tb['daemmen_anzahl'], $g36_tb['blendung_anzahl'], $g36_nb['daemmen_anzahl'],
                  $g36_nb['blendung_anzahl'])
            && !isset($g36_t0['daemmen_anzahl']) && !isset($g36_t0['blendung_anzahl'])
            && fb_mqtt_themen_fuer($g36_cb) === $g36_tb,
            'mit: ' . implode(',', array_keys(array_diff_key($g36_tb, $g36_t0))) . '; Nachricht daemmen_anzahl '
            . (isset($g36_nb['daemmen_anzahl']) ? 'ja' : 'nein'));

    /* --- 10. Die Vorlage ist wohlgeformtes XML --- */
    $xml = fb_xml_virtual_in_http(
        array('title' => 'Pruef"ung mit Umlaut ae', 'address' => 'http://x/y?a=1&b=2'),
        array(array('title' => 'FB_X', 'comment' => 'a "b" & c', 'check' => '\i;X=\i\v',
                    'min' => -100, 'max' => 100, 'unit' => '<v.0> W')));
    $vorher = libxml_use_internal_errors(true);
    $ok = simplexml_load_string($xml) !== false;
    libxml_use_internal_errors($vorher);
    $pruefe('Vorlage wohlgeformt trotz Anfuehrungszeichen und Umlaut', $ok,
            $ok ? '' : 'simplexml_load_string() hat abgelehnt');

    /* DIE SCHLUSSZEILE STEHT IN DER HAUSFORM, UND SIE STEHT ZULETZT.
     *
     * Bis 0.12.6 schrieb der Selbsttest "Selbsttest bestanden: 191
     * Pruefungen." und im Fehlerfall "N von M Pruefungen sind
     * durchgefallen:". Werkzeuge/freigabe_pruefen.py erkennt aber nur
     *     N Faelle geprueft, M Fehlschlaege
     * oder Zeilen, die mit [OK]/[FEHL]/[INFO] beginnen. Das Freigabetor
     * meldete deshalb "[FEHL] Selbsttest - keine auswertbare Ausgabe",
     * obwohl der Selbsttest durchlief. Im Fehlerfall haette es dasselbe
     * gemeldet: die richtige Farbe aus dem falschen Grund, und ohne die
     * Zahl der Fehlschlaege.
     *
     * Vor der Umstellung gemessen: die alte Zeile wird NIRGENDS
     * ausgewertet. Die beiden Verbraucher lesen den RUECKGABEWERT -
     * postinstall.sh:69 zeigt die letzte Zeile nur an, fb_test.php
     * urteilt ueber $rc === 0. Deshalb bewegt sich diese Seite.
     *
     * Die Zusammenfassung steht jetzt auch im Fehlerfall ZULETZT: beide
     * Verbraucher zeigen die letzte Zeile, und das war dort bisher die
     * zuletzt durchgefallene Pruefung statt einer Summe. */
    if ($fehler) {
        foreach ($fehler as $f) { echo '  - ' . $f . "\n"; }
        echo 'Selbsttest: ' . $geprueft . ' Faelle geprueft, '
           . count($fehler) . " Fehlschlaege.\n";
        return 1;
    }
    echo 'Selbsttest bestanden: ' . $geprueft
       . " Faelle geprueft, 0 Fehlschlaege.\n";
    return 0;
}
