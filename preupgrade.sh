#!/bin/bash
# Fensterbilanz - preupgrade
# command <ZUFALLSKENNUNG> <NAME> <FOLDER> <VERSION> <BASEFOLDER> <TEMPFOLDER>
#
# Die Reihenfolge des Installers ist (gemessen an plugininstall.pl):
#   :857  preupgrade
#   :886  purge_installation   <- raeumt config/plugins/<ordner>/ UND
#                                 data/plugins/<ordner>/ ab (:1629, :1631)
#   :1316 postinstall
#   :1341 postupgrade
#
# WAS HIER GERETTET WIRD, MUSS NEBEN DEN ORDNER - NICHT HINEIN.
# Und nicht nach /tmp, das auf dem LoxBerry fluechtig ist.
#
# BIS 0.12.6 WURDE NUR DIE KONFIGURATION GERETTET. Das war zu wenig:
# purge_installation loescht data/plugins/<ordner>/ bei JEDEM Upgrade, nicht
# nur bei der Deinstallation - die Bedingung "$option eq 'all'" steht erst
# zwoelf Zeilen spaeter und deckt andere Pfade. Damit gingen bei jedem
# Update verloren: die Tagesbilanz, die Aufheizkonstante (die eine Saison
# braucht), die PV-Gegenprobe und die Messwerte. postupgrade.sh hat
# gleichzeitig gemeldet, sie blieben erhalten - es argumentierte nur ueber
# das, was es SELBST loescht, und da hatte es recht; der Ordner war zu
# diesem Zeitpunkt aber laengst weg.
#
# ACHTUNG: $1 ist NICHT der Arbeitsordner, sondern eine zehnstellige
# Zufallskennung aus &generate(10). Der absolute Arbeitsordner steht im
# fuenften Argument. Deshalb wird hier ausschliesslich mit $3 und $5
# gearbeitet.
# [upgrade_daten] Argumente des Installers festhalten - unten sichert der gemeinsame Baustein
# [upgrade_daten] upgrade_daten.sh (neben diesem Skript) den ganzen Datenordner.
UPGD_ORDNER="$3"; UPGD_WURZEL="$5"
[ -f "$(dirname "$0")/upgrade_daten.sh" ] || { echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - das Paket ist unvollstaendig, nichts angefasst."; exit 2; }
# [upgrade_daten] Einstellungen und Dienstmerker festhalten; nach einem abgebrochenen Update zuerst dessen Stand herstellen.
. "$(dirname "$0")/upgrade_daten.sh" && upgrade_daten_anfang "$UPGD_ORDNER" "$UPGD_WURZEL" "$(dirname "$0")"

ARGV3=$3
ARGV5=$5
PFOLDER="${ARGV3:-fensterbilanz}"
# 05.11.2026: ein Ordnername mit "/" oder "." waere ein Pfad hinaus (dieselbe Formel wie MGiSmart und Govee).
case "$PFOLDER" in
    ''|.|..|*/*) echo "<FAIL> Unbrauchbarer Ordnername '$PFOLDER' - nichts angefasst."; exit 2 ;;
esac

# ---------- Die Wurzel: GELESEN, nicht geraten ----------
#
# Bis 0.12.9 stand hier BASE="${ARGV5:-$LBHOMEDIR}" und dahinter der feste
# Rueckfall $SELF/../.. - aus einem Archiv in einem fremden Baum (config/plugins
# und data/plugins, aber kein LoxBerry) ueberschrieb das Skript dort die
# Sicherung und legte Rettungsdateien an (in WSL gemessen,
# Pruefung-Beschattung_Fensterbilanz-0.12.10, Faelle W1, W2). Eine
# LoxBerry-Wurzel traegt immer config/system/general.json (Regeln/06).
# $5 und $LBHOMEDIR gelten mit config/plugins UND data/plugins darunter.
# Ohne Wurzel: <WARNING>, nichts anlegen, nichts sichern, Rueckgabe 1. Die
# Funktion steht in allen vier Hakenskripten wortgleich; Bauart Raumklima
# 0.11.11, Skoda-Connect-NG 0.9.24.
fb_wurzel_suchen() {
    fb_v=$(cd "$(dirname "$(readlink -f "$0")")" 2>/dev/null && pwd -P)
    fb_i=0
    while [ -n "$fb_v" ] && [ "$fb_v" != "/" ] && [ "$fb_i" -lt 8 ]; do
        if [ -d "$fb_v/config/plugins" ] && [ -d "$fb_v/data/plugins" ] \
           && [ -f "$fb_v/config/system/general.json" ]; then
            echo "$fb_v"
            return 0
        fi
        fb_v=$(dirname "$fb_v")
        fb_i=$((fb_i + 1))
    done
    return 1
}
BASE="${ARGV5:-}"
if [ -z "$BASE" ] || [ ! -d "$BASE/config/plugins" ] || [ ! -d "$BASE/data/plugins" ]; then
    if [ -n "${LBHOMEDIR:-}" ] && [ -d "$LBHOMEDIR/config/plugins" ] && [ -d "$LBHOMEDIR/data/plugins" ]; then
        BASE="$LBHOMEDIR"
    else
        BASE=$(fb_wurzel_suchen) || BASE=""
    fi
fi
# Gruppe 36 (0.12.20, T1-B, Entscheidung 2): JEDER Abbruch dieses Skripts ist <FAIL> mit exit 2. Der Installer
# (plugininstall.pl :852-874 am Geraet) haelt nur bei einer Rueckgabe groesser 1 VOR purge_installation an; exit 1
# wurde nur notiert, danach raeumte er config/plugins/<ordner>/ und data/plugins/<ordner>/ ab (Pruefbericht T1-B,
# Probe t1b: Konfiguration danach {}). Mit exit 2 bricht das Update ab, und die installierte Fassung bleibt.
# Dieser Zweig ist am Geraet unerreichbar ($5 kommt immer) - exit 2 zum Gleichklang.
if [ -z "$BASE" ]; then
    echo "<FAIL> Das Wurzelverzeichnis des LoxBerry liess sich nicht bestimmen:"
    echo "<FAIL> weder das fuenfte Argument noch \$LBHOMEDIR noch der eigene"
    echo "<FAIL> Ablageort fuehrten auf einen Ordner mit config/plugins,"
    echo "<FAIL> data/plugins und config/system/general.json."
    echo "<FAIL> Es wurde NICHTS gesichert - das Update bricht ab, die installierte Fassung bleibt."
    exit 2
fi

# ---------- INHALT statt GROESSE ----------
#
# Rueckgabe 0 = traegt Inhalt, 1 = traegt keinen, 2 = NICHT PRUEFBAR (kein
# php). Art "token": lesbares JSON-Objekt mit nicht leerem Wortzeichen;
# "json": lesbares JSON-Objekt; "eingerichtet": Standort oder mindestens ein
# Fenster. Wortgleich in preupgrade.sh und postinstall.sh - ein Hakenskript
# kann sich nichts aus dem Plugin-Ordner holen, den es gerade erst auspackt.
# Bauart rk_inhalt() aus Raumklima 0.11.11.
fb_inhalt() {   # $1 Datei, $2 Art: token | json | eingerichtet
    [ -s "$1" ] || return 1
    command -v php >/dev/null 2>&1 || return 2
    php -r '
        $d = json_decode((string) @file_get_contents($argv[1]), true);
        if (!is_array($d)) { exit(1); }
        $art = isset($argv[2]) ? $argv[2] : "";
        if ($art === "token") {
            exit((isset($d["aktionstoken"]) && is_string($d["aktionstoken"])
                  && trim($d["aktionstoken"]) !== "") ? 0 : 1);
        }
        if ($art === "eingerichtet") {
            $b = isset($d["breite"]) && is_numeric($d["breite"]) ? abs((float) $d["breite"]) : 0.0;
            $l = isset($d["laenge"]) && is_numeric($d["laenge"]) ? abs((float) $d["laenge"]) : 0.0;
            $f = 0;
            if (isset($d["fenster"]) && is_array($d["fenster"])) {
                foreach ($d["fenster"] as $z) {
                    if (is_array($z) && isset($z["kuerzel"]) && trim((string) $z["kuerzel"]) !== "") { $f++; }
                }
            }
            exit(($b > 0.001 || $l > 0.001 || $f > 0) ? 0 : 1);
        }
        exit(0);
    ' -- "$1" "$2" 2>/dev/null
    fb_rc=$?
    [ "$fb_rc" = 0 ] || [ "$fb_rc" = 1 ] || return 2
    return "$fb_rc"
}

# ---------- I3: Rettungen aus einem FRUEHEREN Lauf ----------
#
# Seit 0.12.11 (Entscheidung Nr. 1 vom 29.09.2026): liegt die Marke VOR
# diesem Lauf nicht, stammen liegende Rettungen und ihr Stempel aus einem
# frueheren, nicht abgeschlossenen Vorgang. Sie gehen nach <name>.alt, bevor
# neu gerettet wird - sonst spielte postinstall.sh einen alten Bestand ein,
# sobald hier nichts Neues zu retten war (in WSL gemessen, Installer-Pruefer
# U6: lernen.json ALTBESTAND). Liegt die Marke schon, ist dies der zweite
# Versuch desselben Updates (Fall U7): dann bleiben die Rettungen, denn der
# Datenordner, aus dem sie stammen, ist womoeglich schon abgeraeumt.
if [ ! -f "$BASE/data/plugins/$PFOLDER.upgrade_laeuft" ]; then
    ALT_R=""
    FEST_R=""
    for R in "$BASE"/data/plugins/"$PFOLDER".rettung.*.json "$BASE/data/plugins/$PFOLDER.rettung.zeit"; do
        [ -f "$R" ] || continue
        rm -f "${R:?}.alt" 2>/dev/null
        if mv -f "$R" "$R.alt" 2>/dev/null; then ALT_R="$ALT_R $R.alt"; else FEST_R="$FEST_R $R"; fi
    done
    if [ -n "$ALT_R" ] || [ -n "$FEST_R" ]; then
        T="<WARNING> Rettungen aus einem frueheren, nicht abgeschlossenen Vorgang werden nicht eingespielt."
        [ -n "$ALT_R" ] && T="$T Beiseitegelegt:$ALT_R (die Deinstallation raeumt sie ab)."
        [ -n "$FEST_R" ] && T="$T Nicht zu verschieben, bitte von Hand entfernen:$FEST_R"
        echo "$T"
    fi
fi

# ---------- 0. Die Marke "Aktualisierung laeuft", als ERSTES ----------
#
# Zwischen dem Kopieren der neuen Dateien und postinstall.sh liegt fast eine
# Minute (Regeln/06, am Geraet gemessen). purge_installation hat
# data/plugins/<ordner>/ dann schon geleert; ein Messwert aus Loxone ueber
# den Endpunkt oder der Fuenf-Minuten-Takt legten eine frische bilanz.json
# an, und postinstall.sh verwarf daraufhin die Rettung (in WSL gemessen,
# Pruefung-Beschattung_Fensterbilanz-0.12.10, Faelle Z2-Z5). Solange die
# Marke gilt, rechnet und schreibt das Plugin nichts (fb_upgrade_laeuft() in
# webfrontend/html/fb_lib.php); postinstall.sh entfernt sie, uninstall raeumt
# sie weg. Sie liegt NEBEN dem Datenordner, sonst loeschte purge_installation
# sie mit. Inhalt: die Unixzeit.
MARKE="$BASE/data/plugins/$PFOLDER.upgrade_laeuft"
# Gruppe 36 (0.12.20, T1-B): ohne Marke haelt preinstall.sh das Update fuer eine Neuinstallation - .backup.json und
# die Rettungen gingen nach .alt, postinstall.sh spielte nichts zurueck, die Konfiguration stuende auf {} (Probe t1b,
# Fall data/plugins 0555). Bis 0.12.19 folgten hier nur zwei <WARNING>, und das Update lief weiter.
if date +%s > "$MARKE" 2>/dev/null && [ -s "$MARKE" ]; then
    echo "<INFO> Marke gesetzt: das Plugin rechnet bis zum Ende der Aktualisierung nicht."
else
    echo "<FAIL> Die Marke $MARKE liess sich nicht anlegen - das Update bricht ab, die installierte Fassung bleibt."
    echo "<FAIL> Ohne Marke hielte die Installation das Update fuer eine Neuinstallation: Konfiguration, Wortzeichen"
    echo "<FAIL> und Messreihen waeren danach weg. Bitte die Rechte unter $BASE/data/plugins pruefen."
    exit 2
fi
# ---------- Update-Schutz (05.11.2026, Bauart Govee 0.9.34) ----------
# plugininstall.pl bricht nur bei Rueckgabewert >1 vor purge_installation ab. Die Kopie entsteht als <Ziel>.neu.<pid>, traegt 0600,
# BEVOR Inhalt hineinkommt, wird mit cmp verglichen und erst dann per mv an ihren Platz gestellt: eine heile Sicherung bleibt heil.
zs_hinlegen() {   # $1 Quelle, $2 Ziel
    [ -d "$2" ] && return 1
    zs_neu="$2.neu.$$"
    rm -f "$zs_neu" 2>/dev/null
    if { : > "$zs_neu"; } 2>/dev/null && chmod 600 "$zs_neu" 2>/dev/null \
       && cp "$1" "$zs_neu" 2>/dev/null && cmp -s "$1" "$zs_neu" \
       && mv -f "$zs_neu" "$2" 2>/dev/null; then
        return 0
    fi
    rm -f "$zs_neu" 2>/dev/null
    return 1
}

# Gruppe 3 / MQTT (0.12.19): die Befehlsbruecke vor dem Austausch der Dateien anhalten. Die Marke liegt schon -
# der Waechter im Minutentakt (cron.01min) startet sie bis postinstall.sh nicht neu. Bis 0.12.18 gab es keine
# Bruecke (dann fehlt die Datei). Muster: Bewaesserung 0.9.44.
BBSH="$BASE/bin/plugins/$PFOLDER/befehlsbruecke.sh"
if [ -f "$BBSH" ]; then
    echo "<INFO> Befehlsbruecke: $(timeout 40 bash "$BBSH" stop 2>&1 | head -n 1)"
fi

FEHLER=0

# ---------- 1. Die Konfiguration ----------
#
# [ -f ] ist die schwaechste denkbare Bedingung: eine abgeschnittene oder
# leere fensterbilanz.json wuerde damit eine gute .backup.json
# ueberschreiben. Geprueft wird deshalb der INHALT - die Datei muss ein
# Aktionstoken tragen, sonst ist sie als Sicherung wertlos. Seit 0.12.10 mit
# json_decode (fb_inhalt): das grep bis 0.12.9 liess eine abgeschnittene Datei
# durch, solange die Zeile mit dem Wortzeichen noch darin stand. Ohne php
# bleibt es beim grep.
CF="$BASE/config/plugins/$PFOLDER/fensterbilanz.json"
BK="$BASE/config/plugins/$PFOLDER.backup.json"
fb_inhalt "$CF" token
CF_RC=$?
if [ "$CF_RC" = 2 ] && [ -s "$CF" ] && grep -q '"aktionstoken"[[:space:]]*:[[:space:]]*"[^"]\{1,\}"' "$CF"; then
    CF_RC=0
fi
if [ "$CF_RC" = 0 ]; then
    if zs_hinlegen "$CF" "$BK"; then
        chmod 600 "$BK" 2>/dev/null
        echo "<OK> Konfiguration gesichert."
    else
        echo "<FAIL> Die Konfiguration liess sich NICHT sichern ($CF -> $BK)."
        echo "<FAIL> Ein Update wuerde jetzt Wortzeichen und Einstellungen verlieren."
        FEHLER=1
    fi
elif [ -f "$CF" ] && [ -f "$BK" ]; then
    echo "<INFO> Die Konfiguration traegt kein Wortzeichen - die vorhandene"
    echo "<INFO> Sicherung bleibt unangetastet."
elif [ -f "$CF" ]; then
    # I7 (Durchgang 30.09.2026): keine Sicherung da. Bis 0.12.10 stand hier
    # "die vorhandene Sicherung bleibt unangetastet" - es gab keine, und nach
    # dem Update fehlte das Wortzeichen, ohne dass es jemand sagte (in WSL
    # gemessen, Installer-Pruefer U4b). Die beschaedigte Datei, aus der sich
    # das Wortzeichen vielleicht noch lesen laesst, kommt NEBEN den Ordner
    # (purge_installation raeumt ihn gleich ab); 0600, weil sie es tragen
    # kann; chmod NACH cp -p. uninstall raeumt sie ab.
    KAPUTT="$BASE/config/plugins/$PFOLDER.kaputt.json"
    if cp -p "$CF" "$KAPUTT" 2>/dev/null; then
        chmod 600 "$KAPUTT" 2>/dev/null
        WO="Sie liegt als $KAPUTT neben dem Ordner."
    else
        WO="Sie liess sich nicht beiseitelegen."
    fi
    echo "<WARNING> Die Konfiguration ist unlesbar oder traegt kein Wortzeichen, und eine Sicherung gibt"
    echo "<WARNING> es nicht. Nach dem Update fehlen Wortzeichen und Einstellungen: beim naechsten"
    echo "<WARNING> Oeffnen entsteht ein neues Wortzeichen, und die im Miniserver eingetragenen Adressen"
    echo "<WARNING> werden ungueltig. $WO"
fi

# ---------- 2. Was ueber Tage und Wochen entstanden ist ----------
#
# Diese vier lassen sich nicht nachrechnen. Sie werden NEBEN den Datenordner
# gelegt, weil der Ordner selbst gleich abgeraeumt wird; postinstall.sh holt
# sie zurueck, uninstall raeumt sie mit ab.
#
# Seit 0.12.10 nach INHALT (ein lesbares JSON-Objekt, fb_inhalt) statt nach
# Groesse, und mit einem STEMPEL daneben: <ordner>.rettung.zeit traegt die
# Unixzeit dieser Rettung und die Namen der Dateien, die sie gerettet hat.
# postinstall.sh spielt nur ein, was im Stempel steht und hoechstens eine
# Stunde alt ist - eine Rettung aus einem abgebrochenen Update vor Tagen legte
# sonst alte Werte ueber eine frische Installation (Regeln/06, Ergaenzung vom
# 17.09.2026; Fall Z14). Eine unlesbare Datei ueberschreibt eine aeltere
# Rettung nicht.
PDATA="$BASE/data/plugins/$PFOLDER"
STEMPEL="$BASE/data/plugins/$PFOLDER.rettung.zeit"
GERETTET=0
NAMEN=""
# Gruppe 36 (0.12.20, E3): gescheiterte Rettungen eigens gezaehlt - nach einem <FAIL> steht unten kein "Es lagen keine
# Messreihen vor" mehr (Pruefbericht E3: beides stand bis 0.12.19 im Rechtefall untereinander).
MR_FEHL=0
for N in bilanz lernen pv messwerte; do
    Q="$PDATA/$N.json"
    Z="$BASE/data/plugins/$PFOLDER.rettung.$N.json"
    [ -e "$Q" ] || continue
    fb_inhalt "$Q" json
    Q_RC=$?
    if [ "$Q_RC" = 2 ] && [ -s "$Q" ]; then Q_RC=0; fi    # ohne php wie bis 0.12.9
    if [ "$Q_RC" = 0 ]; then
        if zs_hinlegen "$Q" "$Z"; then
            chmod 644 "$Z" 2>/dev/null
            GERETTET=$((GERETTET+1))
            NAMEN="$NAMEN $N"
        else
            # Gruppe 36 (0.12.20, E-E7, Entscheidung 2): auch das bricht ab - die Lernkurve braucht eine Saison.
            echo "<FAIL> Messreihe $N.json liess sich nicht retten - das Update bricht deshalb ab."
            FEHLER=1
            MR_FEHL=$((MR_FEHL+1))
        fi
    else
        echo "<WARNING> $N.json ist leer oder unlesbar und wurde nicht gerettet."
    fi
done
if [ "$GERETTET" -gt 0 ]; then
    if printf '%s%s\n' "$(date +%s 2>/dev/null)" "$NAMEN" > "$STEMPEL" 2>/dev/null; then
        echo "<OK> $GERETTET Datei(en) mit Messreihen gerettet (Tagesbilanz, Lernkurve, PV, Messwerte)."
    else
        echo "<WARNING> $GERETTET Datei(en) gerettet, aber der Stempel $STEMPEL liess sich nicht"
        echo "<WARNING> schreiben - postinstall.sh spielt sie dann nicht selbst ein."
    fi
elif [ "$MR_FEHL" -eq 0 ]; then
    echo "<INFO> Es lagen keine Messreihen vor, die zu retten waeren."
fi

# ---------- 3. Die Projektdatei des Anwenders ----------
#
# Sie wird NICHT gerettet - sie ist bis zu vier Megabyte gross, und sie
# liegt auf dem PC des Anwenders ohnehin vor. Aber sie wird GENANNT, damit
# niemand hinterher sucht.
FREMD=$(find "$PDATA" -maxdepth 2 -iname '*.Loxone' 2>/dev/null)
if [ -n "$FREMD" ]; then
    echo "<INFO> Diese Projektdatei(en) liegen im Datenordner und ueberstehen das"
    echo "<INFO> Update NICHT - der Installer raeumt den Ordner ab:"
    echo "$FREMD" | sed 's/^/<INFO>    /'
    echo "<INFO> Sie liegen auf dem PC weiterhin vor. Ein Ablageort, der ein"
    echo "<INFO> Update uebersteht, steht im Reiter Einstellungen."
fi

# Gruppe 36 (0.12.20, T1-B, E3): exit 2 statt exit 1, VOR purge_installation - das Update bricht ab, nichts ist
# verloren. Die Marke geht wieder weg (sonst rechnete das Plugin bis zu einer Stunde nicht, und der Waechter startete
# die eben angehaltene Befehlsbruecke nicht); der Minutentakt startet die Bruecke danach selbst. Ein <OK> gibt es nur
# am Ende des Erfolgswegs.
if [ "$FEHLER" -ne 0 ]; then
    rm -f "$MARKE" 2>/dev/null
    echo "<FAIL> preupgrade bricht das Update ab (siehe oben) - vor dem Abraeumen, die installierte Fassung bleibt"
    echo "<FAIL> unveraendert. Die Marke ist wieder entfernt; die Befehlsbruecke startet der Minutentakt neu."
    exit 2
fi
echo "<OK> preupgrade abgeschlossen."
# befehle/ ueberlebt das Update bewusst nicht: die Befehlsbruecke legt den Ordner samt Optionsdatei beim
# Start neu an (Regeln/06, Entscheidung des Hausherrn 15.11.2026). Alles andere im Datenordner traegt der
# Baustein unten ueber das Update.
UPGD_OHNE="befehle"
# [upgrade_daten] Gemeinsamer Baustein (Werkzeuge/gemeinsam/upgrade_daten.sh): den ganzen Datenordner
# [upgrade_daten] neben den Ordner sichern; misslingt das, bricht die Aktualisierung mit Rueckgabe 2 ab.
if [ -f "$(dirname "$0")/upgrade_daten.sh" ] && . "$(dirname "$0")/upgrade_daten.sh"; then
    upgrade_daten_sichern "$UPGD_ORDNER" "$UPGD_WURZEL" || exit 2
else
    echo "<FAIL> Der Baustein upgrade_daten.sh fehlt neben $(basename "$0") - die Aktualisierung wird abgebrochen,"
    echo "<FAIL> die bisherige Fassung bleibt installiert."
    exit 2
fi
exit 0
