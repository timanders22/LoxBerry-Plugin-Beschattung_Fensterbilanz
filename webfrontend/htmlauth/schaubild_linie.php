<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('fb_config')) {
    foreach (array(dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/fb_lib.php', dirname(__DIR__) . '/html/fb_lib.php') as $fb_k) {
        if (is_file($fb_k)) { require_once $fb_k; break; }
    }
    unset($fb_k);
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('fb_schaubild')) {

/** Sonnenbahn des Tages mit den Fassaden am Rand und die Zeiten mit direkter Sonne je Fassade. */
function fb_schaubild_tag(array $c, array $stand, $jetzt)
{
    $L = array('t' => 'fb_t');
    $heute = strtotime('today 00:00', $jetzt);
    $morgen = strtotime('tomorrow 00:00', $jetzt);
    $ohne = abs((float) $c['breite']) < 0.001 && abs((float) $c['laenge']) < 0.001;
    $plan = array('art' => 'plan', 'id' => 'sonne', 'titel' => fb_t('BILD.T_SONNE'), 'text' => fb_t('BILD.X_SONNE'), 'kompass' => 1, 'punkte' => array(), 'flaechen' => array(), 'linien' => array(),
        'leer' => fb_t($ohne ? 'BILD.LEER_ORT' : 'BILD.LEER_FENSTER'));
    $leiste = array('art' => 'zeitleiste', 'id' => 'tag', 'titel' => fb_t('BILD.T_TAG'), 'text' => fb_t('BILD.X_TAG'), 'von' => $heute, 'bis' => $morgen, 'jetzt' => $jetzt, 'spuren' => array(),
        'legende' => array('warn' => fb_t('BILD.L_SONNE')), 'leer' => $plan['leer']);
    if ($ohne) { return array($plan, $leiste); }
    $bahn = array();
    $vor = false;
    $spuren = array();
    $namen = array();
    for ($t = $heute; $t < $morgen; $t += 600) {
        $s = fb_sonnenstand($t, $c['breite'], $c['laenge']);
        $auf = $s['hoehe'] > 0;
        if ($auf) { $bahn[$vor ? count($bahn) - 1 : count($bahn)][] = array(round($s['azimut'], 1), round(1 - $s['hoehe'] / 90, 3)); }
        $vor = $auf;
        if (!$auf && $namen) { continue; }
        foreach (fb_sonne_fassaden($c, array('ts' => $t, 'sonne_hoehe' => $s['hoehe'])) as $az => $f) {
            $namen[$az] = $f['fenster'];
            if (!$f['wirkt']) { continue; }
            $n = isset($spuren[$az]) ? count($spuren[$az]) : 0;
            if ($n && $spuren[$az][$n - 1]['bis'] === $t) { $spuren[$az][$n - 1]['bis'] = $t + 600; }
            else { $spuren[$az][] = array('von' => $t, 'bis' => $t + 600, 'art' => 'warn'); }
        }
    }
    if (!$namen) { return array($plan, $leiste); }
    $zu = array();
    foreach (isset($stand['fenster']) && is_array($stand['fenster']) ? $stand['fenster'] : array() as $e) { if (!empty($e['beschatten'])) { $zu[(string) $e['kuerzel']] = 1; } }
    $da = fb_sonnenstand($jetzt, $c['breite'], $c['laenge']);
    $wirkt = fb_sonne_fassaden($c, array('ts' => $jetzt, 'sonne_hoehe' => $da['hoehe']));
    $ort = function (array $s) use ($L) { return sprintf(fb_t('BILD.ORT'), schaubild_zahl($s['azimut'], 0, $L), schaubild_zahl($s['hoehe'], 0, $L)); };
    $plan['punkte'][] = array('name' => fb_t('BILD.SONNE'), 'x' => $da['hoehe'] > 0 ? $da['azimut'] : null, 'y' => $da['hoehe'] > 0 ? 1 - $da['hoehe'] / 90 : null, 'sonne' => 1,
        'text' => $da['hoehe'] > 0 ? $ort($da) : fb_t('BILD.UNTEN'));
    for ($t = $heute + 3 * 3600; $t < $morgen; $t += 3 * 3600) {
        $s = fb_sonnenstand($t, $c['breite'], $c['laenge']);
        if ($s['hoehe'] <= 0 || abs($t - $jetzt) < 3600) { continue; }
        $plan['punkte'][] = array('name' => date('H:i', $t), 'x' => $s['azimut'], 'y' => 1 - $s['hoehe'] / 90, 'art' => 'grau', 'text' => $ort($s));
    }
    foreach ($bahn as $b) { $plan['linien'][] = array('art' => 'plan', 'punkte' => $b); }
    foreach ($namen as $az => $fenster) {
        $ecken = array();
        for ($i = -12; $i <= 12; $i += 3) { $ecken[] = array($az + $i, 1); }
        for ($i = 12; $i >= -12; $i -= 3) { $ecken[] = array($az + $i, 0.88); }
        $dicht = array_values(array_filter($fenster, function ($k) use ($zu) { return isset($zu[$k]); }));
        $an = !empty($wirkt[$az]['wirkt']);
        $plan['flaechen'][] = array('name' => $az . '°', 'art' => $dicht ? 'ernst' : ($an ? 'warn' : 'grau'), 'ecken' => $ecken, 'ort' => array($az, 0.94));
        $plan['punkte'][] = array('name' => sprintf(fb_t('BILD.FASSADE'), $az), 'x' => null, 'y' => null,
            'text' => implode(', ', $fenster) . ': ' . fb_t($an ? 'BILD.AN' : 'BILD.SCHATTEN') . ($dicht ? '; ' . sprintf(fb_t('BILD.DICHT'), implode(', ', $dicht)) : ''));
        $leiste['spuren'][] = array('name' => fb_liste_kurz($fenster, 3), 'unter' => $az . '°', 'strecken' => isset($spuren[$az]) ? array_map(function ($x) {
            return $x + array('text' => sprintf(fb_t('BILD.STRECKE'), date('H:i', $x['von']), date('H:i', $x['bis'])));
        }, $spuren[$az]) : array());
    }
    return array($plan, $leiste);
}

function fb_schaubild()
{
    $c = fb_config(false);
    $stand = fb_stand();
    $L = array('t' => 'fb_t');
    $balken = array();
    foreach (isset($stand['fenster']) && is_array($stand['fenster']) ? $stand['fenster'] : array() as $e) {
        if ($e['grund'] === 'abgeschaltet') { continue; }
        $da = $e['grund'] !== 'keine_daten' && (!isset($stand['strahlung']) || $stand['strahlung'] >= 0);
        $teile = array();
        if ($da) { $teile[] = sprintf(fb_t('BILD.URTEIL'), (int) $e['urteil']); }
        $teile[] = sprintf(fb_t('BILD.HEUTE'), schaubild_zahl($e['wh'] / 1000, 1, $L));
        if (!empty($e['beschatten'])) { $teile[] = fb_t('BILD.VERLANGT'); }
        $balken[] = array('name' => $e['kuerzel'], 'text' => ($e['name'] !== '' ? $e['name'] : $e['kuerzel']) . ' (' . implode(', ', $teile) . ')', 'wert' => $da ? (int) $e['watt'] : null, 'art' => !empty($e['beschatten']) ? 'ernst' : '');
    }
    $fehlt = isset($stand['fehlend']) && is_array($stand['fehlend']) ? $stand['fehlend'] : array();
    $regler = array();
    foreach (array('schwelle_ein', 'schwelle_aus', 'tagesgrenze') as $k) {
        $z = fb_zahlfelder()[$k];
        $regler[] = array('id' => $k, 'einstellung' => true, 'art' => 'ganz', 'name' => fb_t('BILD.B_' . strtoupper($k)), 'hilfe' => fb_t('BILD.H_' . strtoupper($k)), 'min' => $z[0], 'max' => $z[1], 'einheit' => $k === 'tagesgrenze' ? '°C' : '', 'wert' => (int) $c[$k]);
    }
    list($plan, $leiste) = fb_schaubild_tag($c, $stand, time());
    return array('stand' => !empty($stand['ts']) ? (int) $stand['ts'] : null, 'alt_ab' => 900, 'hinweis' => $fehlt ? sprintf(fb_t('BILD.X_FEHLT'), implode(', ', $fehlt)) : '',
        'teile' => array($plan, $leiste,
            array('art' => 'balken', 'id' => 'waerme', 'titel' => fb_t('BILD.T_WAERME'), 'text' => fb_t('BILD.X_WAERME'), 'einheit' => 'W', 'balken' => $balken, 'leer' => fb_t('BILD.LEER_WAERME'))),
        'regler' => $regler);
}

/** Eine Einstellung aus dem Schaubild: dieselbe Pruefung, derselbe Speicherweg und dieselbe Neurechnung wie im Formular. */
function fb_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('schwelle_ein', 'schwelle_aus', 'tagesgrenze'), true)) { return fb_t('BILD.F_WERT'); }
    $z = fb_zahlfelder()[$id];
    list($zahl, $grund) = fb_zahl_pruefen((string) $wert, $z[0], $z[1], $z[2]);
    if ($grund !== '') { return fb_t('BILD.F_WERT'); }
    $sperre = fb_config_sperre();
    $c = fb_config();
    $c[$id] = (int) $zahl;
    $satz = (int) $c['schwelle_aus'] >= (int) $c['schwelle_ein'] ? sprintf(fb_t('FEHLER.SCHWELLEN'), (int) $c['schwelle_aus'], (int) $c['schwelle_ein']) : '';
    if ($satz === '' && !fb_config_speichern(fb_config_richten($c))) { $satz = fb_t('FEHLER.SPEICHERN'); }
    fb_config_freigeben($sperre);
    if ($satz !== '') { return html_entity_decode(strip_tags($satz), ENT_QUOTES, 'UTF-8'); }
    fb_lauf(true);
    return true;
}

function fb_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'fb_t',
        'titel' => 'Fensterbilanz',
        'bild' => 'fb_schaubild',
        'cfg' => function () { return fb_config(false); },
        'speichern' => function ($block) {
            $sperre = fb_config_sperre();
            $c = fb_config();
            $c['schaubild'] = $block;
            $ok = fb_config_speichern($c);
            fb_config_freigeben($sperre);
            return $ok ? true : fb_t('FEHLER.SPEICHERN');
        },
        'einstellen' => 'fb_schaubild_einstellen',
    );
    return $L;
}

}
return fb_schaubild_linie();
