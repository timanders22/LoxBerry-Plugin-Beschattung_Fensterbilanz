# LoxBerry-Plugin „Beschattung Fensterbilanz"

Version 0.12.46

Ein Urteil je Fenster: **ist der Sonneneintrag durchs Glas gerade erwünscht?**
Eine Zahl von −100 (unbedingt beschatten) bis +100 (Sonne hereinlassen), dazu
ein Digitalwert für die einfache Verdrahtung — über MQTT und über einen
tokengeschützten HTTP-Endpunkt.

**Das Plugin schaltet nichts.** Es ersetzt den `AutoJalousie`-Baustein nicht.
Es liefert die eine Größe, die Loxone fehlt, und hängt an dessen Eingang
`AutoShade`.

## Neu in 0.12.46

- **Beschattungsempfehlung kommt nach einer Messlücke nicht noch einmal:** Fehlen Messwerte, etwa nach einem Stromausfall, merkt sich das Plugin die schon gemeldete Empfehlung bis zum Ende des Tages. Bisher ging dieselbe Meldung erneut hinaus, sobald die Werte wiederkamen.
- **Überholte Empfehlungen werden nicht mehr gesendet:** Verlangt ein Fenster keine Beschattung mehr, bevor Ansage und Nachricht hinausgegangen sind, entfallen beide.
- Die Meldung, dass der Strahlungsgeber von der Ertragsprognose abweicht, wiederholt sich nicht mehr, wenn zwischendurch zu wenige Vergleichstage vorliegen.
- **Ansagen und SignalBot:** Steht dieselbe Meldung mehrfach in der Warteliste, geht sie nur einmal hinaus. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen.
- **Healthcheck bei voller oder gesperrter Speicherkarte:** Lassen sich Daten- oder Konfigurationsordner des Plugins nicht beschreiben, nennt der Healthcheck das jetzt als Warnung.

## Neu in 0.12.45

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: ob der Lauf im Hintergrund rechnet, ob aus Loxone noch Messwerte kommen und welche fehlen, ob der Standort eingetragen ist und was die eingeschalteten Gegenproben für Strahlung und Stellung melden. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 0.12.44

- Der gelbe Kasten über den Reitern zeigt bei ungültigen Angaben zur Sprachausgabe jetzt den Stand, der wirklich gilt (die Ansage ist aus).
- Der gelbe Kasten und *Einstellungen zurückspielen* nennen jetzt den Grund, aus dem eine Angabe zur Sprachausgabe nicht gilt.
- Das Entfernungsskript erkennt das LoxBerry-Verzeichnis nur noch an, wenn darin `config/system/general.json` liegt.
- **Neuer Reiter „Schaubild“:** Er zeigt die Sonnenbahn von heute mit den Fassaden, die Stunden mit direkter Sonne je Fassade und den Wärmestrom je Fenster. Einschaltschwelle, Ausschaltschwelle und Tagesgrenze lassen sich dort einstellen; geschaltet wird aus dem Schaubild nichts.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 0.12.43

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 0.12.41

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php`.
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Trägt die Konfigurationsdatei einen ungültigen Wert, rechnet das Plugin weiter mit einem gültigen, sagt es aber jetzt. Ein gelber Kasten über den Reitern nennt jetzt jedes Feld mit gespeichertem und verwendetem Wert, die Selbstprüfung im Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 0.12.40 geschah das still – Grenzen wurden geklemmt, Zeichen aus dem MQTT-Thema entfernt –, und ein Aktionstoken falscher Form wurde durch ein neues ersetzt. Ein vorhandenes Aktionstoken bleibt jetzt, wie es ist (gemeldet, wenn seine Form nicht stimmt). Das Vervollständigen trägt nur noch fehlende Einstellungen nach und lässt die gespeicherten Werte stehen. Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert, und die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Token und Zugangsdaten erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Wortzeichen in falscher Form (Entscheidung des Hausherrn 24.11.2026):** Ein gespeichertes Wortzeichen, das nicht die übliche Form hat, gilt jetzt auch am unangemeldeten Endpunkt weiter und wird im gelben Kasten, im Reiter *Test* und im Protokoll genannt, ohne seinen Wert zu zeigen. Bis 0.12.40 antwortete der Endpunkt darauf mit „kein Wortzeichen eingerichtet“. Die Selbstprüfung des Endpunkts im Reiter *Test* fragt jetzt mit diesem Wortzeichen.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.

## Neu in 0.12.40

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 0.12.39

- **Geändert – Raumnamen unter `haus/sonne/raum/` nach der gemeinsamen Namensregel (Entscheidung des Hausherrn 22.11.2026):** Der Name entsteht jetzt wie in allen Plugins: klein, Umlaute ausgeschrieben, jede Folge anderer Zeichen außer a–z, 0–9, `_` und `-` wird ein einziges `_`, ein `_` am Anfang und am Ende fällt weg, höchstens 40 Zeichen. Bisher wurde jedes Zeichen einzeln ersetzt. **Ein Raumname mit mehreren Leer- oder Sonderzeichen hintereinander oder mit solchen Zeichen am Anfang oder Ende ändert sich deshalb** (Beispiel: „Küche  2“ war `kueche__2`, ist jetzt `kueche_2`). Die Themen unter `haus/sonne/` gehen nicht zurückbehalten hinaus; unter dem alten Namen bleibt nichts stehen. Wer den Namen in einem anderen Plugin (etwa Raumklima) oder in Loxone eingetragen hat, trägt den neuen ein. Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4); am Gerät nicht gemessen.

## Neu in 0.12.38

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 0.12.37

- **Behoben – Sprachansagen bei Messwerten über MQTT oder HTTP:** Ob ein Fenster neu beschattet werden will, prüft das Plugin jetzt nach jeder Rechnung, gleich auf welchem Weg sie angestoßen wurde. Bis 0.12.36 geschah das nur im Takt alle fünf Minuten. Kamen die Messwerte über die Befehlsbrücke oder den HTTP-Endpunkt, rechnete meist dieser Weg, der Takt danach nicht mehr (Rechentakt), und die Ansage kam spät oder gar nicht; ein Wechsel 0 → 1 → 0 zwischen zwei Takten ging ganz verloren. Aus Endpunkt und Befehlsbrücke wird der Anlass nur in die Warteliste gelegt – dort wird nichts gesprochen, nichts in die Konfiguration geschrieben und auf nichts gewartet; den Sender stößt der nächste Takt an. Nachtruhe, Sperren und Schalter der Ansageregeln gelten unverändert, und derselbe Wechsel wird nicht zweimal angesagt. Gemessen in einer Nachstellung auf dem Arbeitsrechner (PHP 7.4 und 8.4, WSL); am Gerät nicht gemessen.
- **Behoben – Lücken in der Fensterliste schließen:** Beim Zusammenrücken wandern jetzt alle Tageswerte je Fenster mit – die Beschattungsdauer (Reiter Test, Tagesbericht) und die Tagesspitze wie bisher schon die Wattstunden – und ebenso der Merker der Sprachansagen. Bis 0.12.36 blieb die Beschattungsdauer auf den alten Zeilennummern und wurde damit dem falschen Fenster zugeschrieben; die Tagesspitze eines entfernten Fensters konnte an seinem Nachfolger hängen bleiben. Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4).
- **Behoben – Projektdatei aus dem Ablageordner bei knappem Arbeitsspeicher:** Reicht `memory_limit` nicht, wird die Datei jetzt nicht gelesen, und die Meldung sagt, wie viel gebraucht würde. Bis 0.12.36 kam die Meldung, gelesen wurde trotzdem; brach PHP dann ab, war auch die Meldung weg. Die Schwelle ist gemessen statt geschätzt: Lesen und Zerlegen brauchen etwa das 1,4-Fache der Dateigröße zusätzlich zu dem, was die Seite schon belegt (Projektdatei von 4,4 MB, PHP 7.4 und 8.4); gerechnet wird mit dem Doppelten. Bisher galt das Vierfache der Datei, und eine Datei, die sich lesen ließ, bekam trotzdem die Warnung. Gemessen auf dem Arbeitsrechner; am Gerät nicht gemessen.
- **Behoben – Einstellungen der Sprachansagen unter der Sperre:** Speichern der Sprachansagen, die Übernahme des Sprechtokens aus Alexa-NG oder Chromecast4lox und das Vervollständigen der Konfiguration beim Öffnen der Seite schreiben jetzt unter derselben Sperre wie alle übrigen Formulare. Bis 0.12.36 konnte eine gleichzeitig gespeicherte Änderung eines anderen Formulars dabei verloren gehen. Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4).
- **Behoben – Zwischenspeicher der Ansage-Eingaben:** Nach einer Beanstandung legt das Plugin die Eingaben über eine Nebendatei ab, die vor dem Inhalt die Rechte 0600 bekommt, und ersetzt die Datei erst dann. Bis 0.12.36 entstand sie mit den Rechten der umask und bekam 0600 erst danach. Die Sprechtoken für Alexa und Google legt der Zwischenspeicher laut Quelltext wie bisher nicht ab. Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4).
- **Behoben – Auszugsskript für die Projektdatei:** `fensterbilanz_auszug.ps1` liest Richtung, Toleranz und Neigung jetzt nur noch innerhalb des eigenen Bausteins, bis zu dessen Ende – dieselbe Regel wie das Plugin beim Lesen der Projektdatei. Bis 0.12.36 reichte der Abschnitt bis zum nächsten Rollladenbaustein, und ein Dachfenster, dessen Neigung an einem Eingang hängt, konnte die Zahl eines fremden Bausteins dahinter bekommen. Gemessen mit PowerShell auf dem Arbeitsrechner an einer nachgebildeten Datei und an der Referenzdatei mit allen drei Bausteintypen (dort gleiches Ergebnis wie bisher).
- **Behoben – Installation und Deinstallation:** `postinstall.sh`, `postupgrade.sh` und die Deinstallation weisen jetzt wie `preupgrade.sh` einen Ordnernamen ab, der leer ist, `.` oder `..` lautet oder einen Schrägstrich enthält; die Deinstallation zusätzlich `system`. Bis 0.12.36 hätte ein solcher Name Rechte und Dateien außerhalb des Plugins geändert und gelöscht – den Ordnernamen gibt der Installer vor, im üblichen Ablauf trat das nie ein. `postinstall.sh` spielt Konfiguration und Messreihen bei einer Aktualisierung jetzt über eine Nebendatei zurück (Rechte 0600 vor dem Inhalt, Vergleich, dann umbenennen) wie `preupgrade.sh` beim Sichern. Bis 0.12.36 kopierte es direkt an den Platz; brach die Kopie ab, lag dort eine halbe Datei. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Neu – PV-Prognose aus haus/pv (ab Werk aus):** Für die Gegenprobe des Strahlungsgebers kann das Plugin die Ertragsprognose jetzt direkt aus dem Haus-Thema `haus/pv` lesen (Anbieter: Weatherdata ab 0.9.10, Abschnitt PV-Prognose), statt sie über einen virtuellen Ausgang `pv_prognose` aus Loxone zu bekommen. Verwendet wird die Leistung der laufenden Stunde je kWp, und nur, wenn der Zähler des Anbieters live kam, `ok` = 1 ist und das Datum von heute stammt. Ein abgekoppelter Leser fragt alle fünf Minuten höchstens 65 Sekunden lang; der Takt wartet nicht darauf. Haken im Reiter Einstellungen, Abschnitt Gegenprobe; der Reiter Test zeigt die letzte Lesung. Gemessen mit einer Broker-Attrappe auf dem Arbeitsrechner; mit einem echten Broker und Weatherdata nicht gemessen.
- **Neu – Sonnenlast je Raum unter haus/sonne/raum/ (ab Werk aus):** Für Klimageräte und andere Plugins sendet die Fensterbilanz je Raum die Leistung der Sonne durchs Glas (`…/watt`), davon im Raum nach dem Rollladen (`…/watt_rein`), in der Vorausschau (`…/watt30`) und die Wärmemenge des Tages (`…/wh_heute`), dazu die Liste `haus/sonne/raeume`. Flüchtig wie der Rest von `haus/sonne`, das Lebenszeichen bleibt `haus/sonne/ts`; wirkt nur mit dem Haken für `haus/sonne` und mit MQTT. Haken im Reiter MQTT. Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4); mit einem Abnehmer nicht gemessen.
- **Berichtigt – Abschnitt 0.12.36:** Dort stand „ruht jetzt alle 2 Takte“; richtig ist „ruhen jetzt beide Takte“ (Minutentakt und Takt alle fünf Minuten). Am Verhalten ändert sich nichts.
- **Geprüft, nicht geändert:** Beim Sichern der Einstellungen überlappen sich zwei Ausschnitte des Dateikopfs um einen Eintrag. Gemessen: kein Eintrag doppelt in der Datei, keiner verloren, die Reihenfolge bleibt; deshalb unverändert.

## Neu in 0.12.36

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruhen jetzt beide Takte (Minutentakt, Takt alle fünf Minuten), bevor irgendetwas angelegt wird. Bis 0.12.35 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postinstall.sh` und legte im Datenordner `befehle/` neu an. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 0.12.35

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 0.12.34

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 0.12.33 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 0.12.33 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 0.12.33

- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul 1.1.0 und sind in allen Plugins dieser Reihe gleich.
- **Gemeinsames Sicherungsmodul 1.2.0:** Das Modul kann jetzt, was einzelne Plugins dieser Reihe bisher selbst darum herum gebaut haben (Entscheidung „Einheitlichkeit“). Bekommt eine Einstellung beim Zurückspielen die Werkseinstellung, weil die Sicherung aus einer Fassung stammt, die sie noch nicht kannte, nennt die Meldung jetzt ihren Namen.
- **Gemeinsames Sicherungsmodul 1.2.1:** Ein Vermerk, der nie aus einer Sicherungsdatei kommt (etwa, dass ein Sprechtoken aus einem Nachbar-Plugin übernommen wurde), behält beim Zurückspielen seinen geltenden Wert. An diesem Plugin ändert sich dadurch nichts; es setzte den Vermerk schon bisher selbst wieder ein.
- **Gemeinsames Sicherungsmodul 1.2.2:** Fehlt eine Einstellung in der Sicherung und setzt das Plugin ihren Wert nach einer eigenen Übergangsregel (etwa aus einer verwandten Einstellung derselben Sicherung), bleibt dieser Wert beim Zurückspielen, und die Meldung nennt ihn als nach einer Übergangsregel abgeleitet – nicht als Werkseinstellung und nicht als bisherigen Wert. An diesem Plugin ändert sich dadurch nichts.
- **Verhalten geändert – fehlende Einstellung behält ihren Wert:** Fehlt in einer Sicherung einer älteren Fassung eine der Einstellungen `mqtt_praefix_alt`, `sonne_teilen` oder `befehle_mqtt_ein`, behält sie beim Zurückspielen den geltenden Wert statt der Werkseinstellung und wird in der Meldung genannt – wie die übrigen später hinzugekommenen Einstellungen und wie in den anderen Plugins dieser Reihe (Entscheidung „Ja, behalten“).
- Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt; am Gerät nicht gemessen.

## Neu in 0.12.32

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe im Reiter *Einstellungen* arbeiten jetzt mit demselben Sicherungsmodul wie die übrigen Plugins dieser Reihe. Für den Anwender ändert sich:
  - Die Sicherungsdatei nennt im Kopf jetzt auch die Fassung (`_fassung`). Eine Datei ohne das Kennzeichen `_plugin` wird als Ganzes abgewiesen; es ändert sich dann nichts. Sicherungen dieses Plugins ab 0.12.7 tragen es und werden weiter angenommen. Sicherungen von 0.12.4 bis 0.12.6 hatten keinen Kopf; sie lassen sich von einer fremden Datei nicht sicher unterscheiden und werden seit dieser Fassung abgewiesen (bis 0.12.31 wurden sie angenommen).
  - Eine Einstellung, die diese Fassung nicht kennt, wird jetzt auch in den Blöcken (Sprachausgabe, Ansageregeln, Ansageanlässe, je Fensterzeile) nicht übernommen und mit ihrem Namen gemeldet; die übrigen Einstellungen werden zurückgespielt. Bis 0.12.31 wies ein solcher Name in einem Block die ganze Datei ab. Oben in der Datei galt das schon.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Wortzeichen.
  - Die Zeile „Sicherung“ im Reiter *Test* prüft die neuen Regeln mit 13 Fällen, darunter eine Datei ohne und eine mit fremdem Kennzeichen.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, und alle Beanstandungen werden genannt. Das Wortzeichen gehört in die Datei, die Sprechtoken nicht. Nach dem Zurückspielen zieht die Zweitschrift mit, das Plugin rechnet sofort neu, und die Meldung sagt es.
- Gemessen mit einem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen aller 28 Vorfassungen von 0.12.4 bis 0.12.31; am Gerät nicht gemessen.

## Neu in 0.12.31

- **Fehlerausgabe des Takts mit Uhrzeit:** Die beiden Meldungen des Rechenlaufs in `cron.err` („Es fehlen gültige Messwerte …“, „Es ist kein Standort eingetragen …“) beginnen jetzt mit Datum und Uhrzeit, wie die Zeilen des Protokolls. Bis 0.12.30 standen sie ohne Zeit da; weil der Takt die Datei jede Minute berührt, sagte auch ihr Dateidatum nichts. Eine alte Meldung sah im Reiter *Protokoll* deshalb aus wie ein gegenwärtiger Fehler. Eine Zeile ohne Zeit stammt aus einer früheren Fassung oder aus einem PHP-Abbruch. Am Rechnen und an den Werten ändert sich nichts.

## Neu in 0.12.30

- **Hilfe zur geografischen Breite:** Das erste Beispiel nennt jetzt Berlin (52,5) statt einer süddeutschen Stadt; Hamburg und Zürich bleiben. Am Verhalten des Plugins ändert sich nichts.

## Neu in 0.12.29

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 0.12.28

- Projektdatei einlesen: Neben der „Automatikbeschattung“ (`AutoJalousie`) liest das Plugin jetzt auch die „Automatikbeschattung Integriert“ (`Jalousiemotor`) und die „Dachfenster Beschattung“ (`ShadeRoof`). Die Richtung kommt aus `Dir`, die angezeigte Toleranz aus `DirTol` bzw. beim Dachfenster aus `DirTol1`. Beim Dachfenster wird zusätzlich die Neigung aus `Tilt` übernommen; Loxone zählt sie wie das Plugin (0 = waagerecht, 90 = senkrecht). Ist `Tilt` nicht ablesbar, bleibt die Neigung auf der Vorgabe des Plugins, und die Tabelle sagt es.
- Die Einlese-Tabelle zeigt je Zeile den Typ des Bausteins mit seiner Bezeichnung aus Loxone Config.
- Je Zeile gibt es einen Haken „übernehmen“, ab Werk gesetzt. Wer einen Baustein nicht auswerten will, etwa eine Markise, nimmt den Haken heraus; diese Zeile wird dann nicht übernommen. Wer nichts ändert, bekommt wie bisher alle Zeilen.
- Das Auslese-Skript für den Auszug (Weg 1) liest dieselben drei Typen und gibt für die beiden neuen den Typ und beim Dachfenster `Tilt` mit. Neigung und Hinweise entstehen wie beim Lesen der Datei im Plugin, sodass beide Wege dieselbe Liste ergeben. Wer Weg 1 mit den neuen Typen nutzen will, lädt das Skript im Reiter Einstellungen neu herunter.
- Eine Projektdatei oder ein Auszug, die nur Automatikbeschattungen enthalten, ergeben dieselbe Liste wie in 0.12.27.

## Neu in 0.12.27

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 0.12.26

- Fenster: Unter der Fenstertabelle steht ein Link zum Azimut-Werkzeug (azimut.polka-umwelt.de). Dort das Haus im Luftbild suchen und mit „Orthogonales Messen“ an der Hauswand entlang klicken. Das Werkzeug zählt 0 = Süden (Osten negativ, Westen positiv); das Feld Richtung zählt 0 = Norden im Uhrzeigersinn. Der Hilfetext sagt die Umrechnung: 180 dazuzählen (−35 wird 145, 120 wird 300).
- Standort: Unter dem Feld „Geografische Breite in Grad (Nord positiv)“ steht ein Link zu einer Karte (mapatlas.eu). Dort die Adresse eingeben und die Zahlen unter „Dezimalgrad“ kopieren. Beide Zahlen dürfen auch zusammen ins Feld „Geografische Breite in Grad (Nord positiv)“ kopiert werden („50.123, 8.456“, getrennt durch Komma, Semikolon, Schrägstrich oder Leerzeichen, Dezimalpunkt); das Plugin teilt sie beim Speichern auf, wenn das Feld Längengrad leer ist oder schon die zweite Zahl trägt. Eine einzelne Zahl mit Komma („51,3“) wird nicht aufgeteilt.

## Neu in 0.12.25

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Tagesbilanz:** Strahlung hinter dem geschlossenen Rollladen zählt nicht mehr als Wärmeeintrag. Das wirkt auf Protokoll und Lernkurve; auf die Beschattung nur mit einem Gewicht `gewicht_bilanz` über 0.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 0.12.24

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 0.12.23

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 0.12.22

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** ein Fenster verlangt Beschattung (je Fenster beim Eintritt, nie im Takt) und der Strahlungsgeber weicht auffällig von der Ertragsprognose ab, jeder Anlass mit eigenem Haken. Das Plugin sagt nur an, es fährt nichts.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.


## Neu in 0.12.21

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung an Rechnung, MQTT oder Befehlen:

* **Selbsttest MQTT-Gateway V2:** Die Selbstprüfung im Reiter *Test* hat eine neue Zeile „MQTT-Gateway V2: Datenpunkte
  angehakt“. Sie liest `config/system/subscriptions.json` und nennt jedes Thema der Hakenliste, das im Gateway nicht
  angehakt ist, und jedes, dem „Noncached“ fehlt. Unter Gateway V1 oder bei ausgeschaltetem MQTT „trifft nicht zu“.
* **Noncached:** Die Hakenliste (Reiter *Einbindung in Loxone*, Schritt 2) hat eine Spalte *Noncached*. Nötig ist es
  nur für `status/ok` und `status/befehle`: beide kommen meist mit gleichem Wert, und Gateway V2 unterdrückt einen
  gleichen Wert – ohne den Haken fehlten sie nach einem Neustart des Miniservers. Bis 0.12.20 stand dort „kein Thema
  braucht Noncached“, während die Bausteinliste für `status_ok` schon „Noncached“ verlangte.
* Unverändert: Befehlsbrücke 1.0.2 (seit 0.12.20); ein Sprachmodul hat diese Linie nicht.

## Neu in 0.12.20

**Ehrliche Meldung, sicheres Update (Gruppe 36).**

* **Eine Liste für Sperre und Meldung:** Was ein Lauf wirklich braucht, sperrt die Rechnung **und** steht in `fehlend`,
  `ok`, `meldung` und im Reiter Test. Die Außentemperatur ist nur nachts bei eingeschalteter Nachtdämmung Pflicht, der
  Tageshöchstwert morgen erst ab der Vorabend-Stunde, die PV-Prognose nie (fehlt sie, ruht nur die Gegenprobe). Bis
  0.12.19 konnte ein fehlender Zusatzwert die Beschattung still sperren, während `status/ok` 1 meldete.
* **Update bricht sauber ab:** Lässt sich die Marke, die Konfiguration oder eine Messreihe vor dem Update nicht sichern,
  meldet `preupgrade.sh` `<FAIL>` und beendet sich mit Rückgabe 2 – **vor** dem Abräumen; die installierte Fassung bleibt.
  Die Meldungen widersprechen sich nicht mehr.
* **Zurückspielen einer Sicherung** schaltet die Befehlsbrücke sofort, führt die Abodatei nach und räumt bei einem
  Präfixwechsel unter dem bisherigen Präfix ab (mit Nachlesen beim Broker), wie das Speichern im Reiter *MQTT*.
* **`fb_lauf.php` nimmt nur bekannte Schalter** (`--selbsttest`, `--zeile`, `--jetzt`, `--mqtt-leeren [--praefix=…]`);
  alles andere endet mit einer Hilfezeile und Rückgabe 2. Als root startet nur noch der Selbsttest.
* **HTTP-Endpunkt:** Selbsttest in Hausform (`SELFTEST;OK=1;TOKEN=OK`), Tokenfehler `FENSTERBILANZ;OK=0;ERR=TOKEN`, neuer
  Schalter „HTTP-Endpunkt beantworten“ – bei einer Neuinstallation aus, eine bestehende Anlage behält ihn eingeschaltet.
* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung, Fensterbilanz ist erster Träger): Die Vorlagen der MQTT-Befehle
  haben jetzt **CRLF** wie die Ausfuhren der Loxone Config; der Inhalt ist gleich, ein Neuimport ist nicht nötig. Wer eine
  alte Vorlagendatei mit einer neuen vergleicht, sieht trotzdem „alles geändert“ – das sind nur die Zeilenenden.
* **Reiter Test** prüft alle drei Vorlagen (wohlgeformt, LF gleich CRLF, Tabulator, Zahl der Befehle). **Reiter
  Logdateien** zeigt zusätzlich die Liste des LoxBerry-Protokollsystems. Je Reiter steht eine Farblegende oben.

## Neu in 0.12.19

**Umstellung auf MQTT (Gruppe 3).** Musterprojekt und Reiter *Einbindung in Loxone* nutzen nur noch MQTT; der
HTTP-Weg bleibt für bestehende Anlagen unverändert (zugeklappt unter „Bestehende Anlagen“).

* **Messwerte über MQTT:** Loxone schickt Strahlung, Prognosen, Außen- und Raumwerte und die Stellung als
  `publish fenster/befehl/messwert/…` an den UDP-Eingang des MQTT-Gateways; die gemeinsame **Befehlsbrücke**
  (`bin/befehlsbruecke.php`, Stammfassung) gibt sie an dieselbe Prüfung wie der Endpunkt
  (`fb_melden_ausfuehren()`). Neuer Haken **„Befehle über MQTT annehmen“** im Reiter *MQTT*, **ab Werk aus** –
  ohne ihn kommen über MQTT keine Messwerte an. Kein zweiter Haken (kein Befehl schaltet etwas), Sperrzeit 0 s
  (ein wiederholter Wert ist der Frischebeleg). Wächter der Brücke in der neuen `cron/cron.01min`; die Vorlage
  „Fensterbilanz MQTT-Befehle“ (Knopf in Schritt 4) baut die Befehle mit den eingerichteten Räumen und Fenstern.
* **Lebenszeichen:** neu `fenster/status/ok`, `status/ts`, `status/zaehler` in jedem Lauf – auch wenn der
  Rechentakt die Rechnung überspringt –, nie zurückbehalten. `status/ok` folgt derselben Regel wie `OK` der
  Statuszeile. Die Ausfallerkennung in Loxone ist eine Analogwertvalidierung an `fenster_status_zaehler`
  (Tmc 1500 s); `ok`, `herz` und `ts` gehen für bestehende Anlagen weiter hinaus.
* **Fehlende Werte mit Vorzeichen** gehen als **−999** hinaus statt gar nicht (MQTT) bzw. als `-` oder 0 (HTTP):
  `sonne_hoehe` und `saison`; `sonne_azimut` ohne Standort als −1. Die HTTP-Vorlage trägt dafür MinVal −999
  bzw. −1. **Bestehende virtuelle HTTP-Eingänge mit altem MinVal kappen −999 auf −90 bzw. −100** – wer das
  auswertet, erzeugt die Vorlage neu oder stellt MinVal von Hand um. `pv_abweichung` bleibt 0 vor dem zehnten
  Tag.
* **Reiter *Einbindung in Loxone*:** Schritte 1–7 für MQTT – Gateway V1/V2 mit Hakenliste, Namenstabelle der
  Virtuellen Eingänge mit Kopierknopf (keine Importvorlage für Werte), Befehle mit „Zuletzt eingetroffen“; die drei
  Baustein-Tabellen wortgleich zum Musterprojekt (33, 27 und 25 Zeilen, #3 und #19 entfallen). Die Bilder der drei
  Seiten folgen nach dem Anordnen im Musterprojekt.
* **Texte berichtigt:** keine Empfehlung mehr, das Alter in Loxone aus `ts` zu rechnen; das Gateway legt Eingänge
  nicht selbst an; „V2 nicht gemessen“ ersetzt durch die Hakenliste.

## Neu in 0.12.18

**Einbindung in Loxone:** Eingang En der Analogwertvalidierung (#18 „Abruf Fensterbilanz steht“ auf der Seite
„Fensterbilanz“) nicht negieren (Hinweis in Schritt 7 des Kastens und neues Bild). Config legt den Eingang
negiert an; die Konstante 1 (#17) kam dann als 0 an, und ohne diese Korrektur löste die Ausfallmeldung nie
aus. Wer die Seite schon gebaut hat: im Eigenschaftsfenster der Analogwertvalidierung unter Parameter den
Haken bei „En“ entfernen. Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.12.17

**Verhaltensänderung: der Stellungsvergleich wertet nur noch, wenn das Plugin etwas verlangt.**

* Bisher verglich das Plugin die gemeldete Stellung allein mit „beschatten“. Ein geschlossener
  Rollladen ohne Beschattungswunsch – jede Nacht, bei Blendung, von Hand – galt als „passt nicht“:
  nach der Frist stand er im Protokoll, in `FB_NICHT_GEFAHREN` und im Reiter Test als Abweichung.
  **Nachts gibt es diesen Fehlalarm nicht mehr.**
* Verlangt ist ein geschlossener Rollladen jetzt, wenn `beschatten` = 1 **oder** `daemmen` = 1 ist
  (Nachtdämmung eingeschaltet und für das Fenster gewählt). Dann ist `GEFAHREN` 1 (zu) oder 0 (nicht
  zu); Frist, Meldung und Zählung wie bisher. Neu gewertet wird damit auch die Nachtdämmung: bleibt
  ein Fenster, das gedämmt werden soll, über die Frist offen, wird es gemeldet.
* Ist nichts verlangt, steht `GEFAHREN` auf −1, die Abweichungszeit beginnt von vorn, gemeldet und
  gezählt wird nichts. **−1 heißt jetzt auch „nichts verlangt“**, nicht mehr nur „keine Rückmeldung“
  (Stellung unbekannt oder „Stellung auswerten“ aus). Der Wertebereich bleibt −1 bis 1; Vorlagen,
  Namen und MinVal/MaxVal sind unverändert, ein neuer Import ist nicht nötig.
* Reiter Einbindung in Loxone: #26 und #31 der ersten Liste und #8 der dritten Liste wortgleich aus
  dem Musterprojekt. Wer den Status „Rollladen Wohnzimmer“ (#31) schon angelegt hat, trägt die Zeilen
  `V1 = -1` und `V1 = 0` (ohne V3) neu ein. Hinweise, Hilfe, die Beschreibungen im Reiter MQTT und
  der Text zu „Stellung auswerten“ beschreiben die neue Regel.
* Selbsttest: sieben neue Fälle. Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.12.16

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) mit drei Bildern und
Schritt-für-Schritt-Anleitung.

* **Reiter Einbindung in Loxone, Schritt 6:** drei Baustein-Listen statt einer (79 statt 9 Zeilen) –
  „Freigabe, Nachtdämmung und Rollladen-Kontrolle“ (Freigabe mit Vorausschau und Blendung,
  Abrufwächter auf `FB_TS`, Nachtdämmung schließt über `EndDown`/Cc, Stellung zurück an das Plugin,
  Meldung „Rollladen folgt nicht“), „Messwerte an das Plugin“ (Strahlung, Tageshöchstwerte, Außen-,
  Raumtemperatur, Beschattungsgrenze und PV-Prognose im Sendetakt: Impulsgeber 300 s und Formel
  `I1+I2/100`) und „Werte und Meldungen“ (alle übrigen Werte, Begründungssatz und Tagesbericht als
  Virtuelle Texteingänge, Meldung „Strahlungsgeber auffällig“) –, je mit Kasten „So übernehmen Sie
  diese Seite“, Hinweisen und dem Bild der Seite aus dem Musterprojekt. Die Tabellen zeigen das
  Beispielfenster des Musterprojekts (Kürzel `WZ`, Name Wohnzimmer, Raum `wohnzimmer`). Das Schaubild
  unter der ersten Liste zeigt die neue Kette.
* **Vorlage „Fensterbilanz Messwerte“:** die fünf Temperaturen (`prognose`, `prognose1`, `aussen`,
  `ist.<raum>`, `grenze.<raum>`) gehen mit einer Nachkommastelle hinaus (`<v.1>` statt `<v.0>`);
  Strahlung, PV-Prognose und Stellung bleiben ganzzahlig. Bisher rundete Loxone 24,6 °C auf 25. **Neue
  Vorlage = neuer Import:** Vorlage im Reiter neu erzeugen, den alten Virtuellen Ausgang in Loxone
  Config löschen und neu importieren. Das Plugin nahm Nachkommastellen schon vorher an.
* **Textberichtigungen:** #1 nennt die Vorlage aus Schritt 4 (nicht 3); #2 und #9 tragen ihre
  Statuszeilen, #5 den Meldetext; #7 nennt den Weg über #14/#15; #8 nennt Himmelsrichtung, Cc und Pos.
  Der Blendschutz-Text im Reiter Einstellungen sagt jetzt, wohin der Wert in Loxone gehört: an einen
  eigenen ODER-Zweig vor Sps, nicht an So (So schaltet die Automatik für den Tag ab). Der Hinweis zur
  Statistik nennt `FB_WZ_URTEIL` und `FB_WZ_WATT`; Schritt 3 und die Hilfe nennen den Sendetakt.
* Der Stellungsvergleich des Plugins ist unverändert: `FB_NICHT_GEFAHREN` und das Protokoll zählen
  weiter auch nachts geschlossene Rollläden; die Meldung in Loxone fragt deshalb zusätzlich
  `FB_WZ_BESCHATTEN`.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.12.15

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei; die Baustein-Liste ist die dort in Loxone Config gebaute.

* Unter der Baustein-Liste steht das Bild der Seite „Fensterbilanz“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* **Baustein-Liste neu (9 statt 12 Zeilen):** eine Zeile = ein Baustein, nur die Hauptvariante, so
  wie im Musterprojekt gebaut und verbunden. #1 ist der virtuelle HTTP-Eingang aus der Vorlage. Die
  Ausfallerkennung ist ein Schwellwertschalter direkt an `FB_HERZ` (#3, Ein 15 / Aus 10 Minuten);
  über MQTT, wo `FB_HERZ` immer 0 ist, rechnet man das Alter wie bisher mit einer Formel aus der
  Loxone-Zeit und `FB_TS` – das steht jetzt als Hinweis unter der Tabelle. Die Statistik ist kein
  eigener Baustein, sondern eine Eigenschaft der Eingänge `FB_<kuerzel>_URTEIL` und
  `FB_<kuerzel>_WATT` (Hinweis). Der virtuelle Ausgang „Fensterbilanz Messwerte“ kommt aus der
  Vorlage in Schritt 3 und steht nicht mehr in der Liste. Die Kette #4, #6, #7, #8 (zwei negierte
  Eingänge, AutoShade) ist unverändert.
* Das Schaubild unter der Liste zeigt jetzt #3 bis #8 mit `FB_HERZ` am Schwellwertschalter.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.12.14

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: `I1 = Ausgang von #3, I2 = FB_OK (negiert)` statt „Ausgang von #3 und der
  invertierte FB_OK“, `Ausgang der einzigen Quelle (#4)` an der Benachrichtigung, `AutoShade = Ausgang
  von #7` an der AutoJalousie, an den Statusbausteinen `V1 = …`. Was aus der eigenen Anlage kommt
  (aktuelle Zeit, bisheriger Freigabeweg), bleibt in Worten. Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.12.13

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen, vor „Wie es gerade steht“.
* Die Statuskacheln über den Reitern stehen schon und bleiben unverändert.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

---

## Woraus es entstanden ist

Am 23.08.2026 um 10:00 Uhr, gemessen in einer laufenden Anlage:

| | |
| --- | --- |
| Solarstrahlung | 662 W/m² |
| Außentemperatur | 19,5 °C |
| EG Wohnzimmer | **32,7 °C** bei 28 °C Soll |
| Alle 15 Raumregler | melden Beschattungsbedarf |
| Gefahrene Rollläden | **keiner** |

Die Freigabe verlangte *Außenluft ≥ 23 °C*. Sie war nicht kaputt — sie fragte
**die falsche Größe**. Das Problem ist der Sonneneintrag durchs Glas, gefragt
wurde die Lufttemperatur.

Die eigentliche Regel lautet in einem Satz:

> Im Juli und August ist der Eintrag unerwünscht, selbst bei 19 °C draußen.
> Im September ist er willkommen, weil es draußen kälter wird — auch wenn die
> Räume noch warm sind.

Das ist keine Schaltbedingung, das ist eine Energiebilanz. Genau dort hört die
Loxone-Logik auf und ein Plugin fängt an.

---

## Was gerechnet wird

Je Fenster und Lauf:

1. **Geometrie** — Sonnenstand aus Ort und Zeit (NOAA-Verfahren, reine
   Rechnung, kein Dienst und kein Netz), daraus der Einfallswinkel auf das
   Glas. Bei streifendem Einfall spiegelt das Glas den größten Teil weg
   (ASHRAE-Korrekturglied).
2. **Verschattungshorizont** — je Fenster eine Handvoll Stützpunkte
   „ab Azimut X steht ein Hindernis Y Grad hoch". Steht die Sonne darunter,
   fällt der **direkte** Anteil weg; das Himmelslicht bleibt.
3. **Wärmebedarf** — bis zu vier Teile, jeder stetig von +1 nach −1 und
   gewichtet addiert:
   * der **Raum** gegen seine Beschattungsgrenze (in Loxone `TShadeHeat`,
     nicht der Heizsollwert),
   * der erwartete **Tageshöchstwert** gegen die Tagesgrenze,
   * die **Tagesbilanz** des Raums, in Wattstunden **je Quadratmeter
     Grundfläche** — *ab Werk aus*,
   * die Prognose für **morgen**, ab einer einstellbaren Stunde — *ab Werk
     aus*.
4. **Urteil** — Wärmebedarf mal Gewicht des Eintrags. Das Gewicht folgt der
   **direkten** Strahlung aufs Glas: ein Nordfenster bekommt Himmelslicht,
   aber nichts, worüber zu entscheiden wäre, und sein Urteil bleibt 0.

**Die Glasfläche steht nicht im Urteil.** Ein kleines und ein großes Südfenster
wollen zur selben Zeit dasselbe — gerechnet wird in Watt je Quadratmeter. Die
Fläche bestimmt dafür jede Wattzahl, jede Wattstunde und die gemessene
Aufheizkonstante; und sobald die Tagesbilanz ein Gewicht hat, wirkt sie über
den Tag doch auf das Urteil. Sie gehört also je Fenster eingetragen, auch wenn
ihr Fehlen im Betrieb nie auffällt — und genau deshalb sagen es die
Fensterliste und der Reiter *Test* von sich aus, solange dort noch die Vorgabe
steht.

Dazu je Fenster **ein Satz, der das Urteil begründet** — mit Sonnenhöhe,
Einfallswinkel, Watt am Glas, Raumtemperatur und Tagesprognose. Wer nicht
sieht, *warum* ein Fenster beschattet wird, schaltet das Plugin nach der ersten
Überraschung ab.

**Vorausschau.** Dieselbe Rechnung läuft ein zweites Mal für den Zeitpunkt in
einer halben Stunde. Es wandert allein die Geometrie, die Messwerte bleiben,
wie sie sind — das braucht **keine Wettervorhersage**. Damit lässt sich in
Loxone vorausschauend freigeben, statt der Sonne hinterherzufahren.

**Drei getrennte Aussagen** neben dem Urteil, die bewusst *nicht* hineingemischt
werden — wer sie zusammenwirft, kann hinterher nicht mehr sagen, warum ein
Fenster zu ist:

| Wert | Bedeutung |
| --- | --- |
| `BLENDUNG` | tief stehende Sonne blendet — auch im Januar, wenn die Wärme willkommen ist |
| `DAEMMEN` | nachts kalt, der Tag will Wärme: der geschlossene Rollladen ist Wärmeschutz |
| `GEFAHREN` | hat Loxone die Forderung überhaupt umgesetzt? Gewertet nur, wenn Beschattung oder Nachtdämmung verlangt ist; −1 = keine Aussage |

---

## Was hereinkommen muss

Das Plugin misst nichts selbst. Die Werte kommen als **MQTT-Befehle** aus Loxone
(`publish <präfix>/befehl/messwert/<name> <wert>`, Befehlsbrücke, Haken „Befehle über MQTT
annehmen“) – bei bestehenden Anlagen weiter über **einen virtuellen Ausgang** an den
HTTP-Endpunkt. Befehle und Vorlagen nennt der Reiter *Einbindung in Loxone*. Der Name im
MQTT-Befehl hat statt des Punkts eine Ebene: `ist.<raum>` wird `messwert/ist/<raum>`.

| Schlüssel | Nötig | Bedeutung |
| --- | --- | --- |
| `strahlung` | immer | Globalstrahlung auf die Waagerechte in W/m² |
| `prognose` | immer | erwarteter Tageshöchstwert — **die Größe, die alles trägt** |
| `ist.<raum>` | je Raum | Raumtemperatur |
| `grenze.<raum>` | je Raum | Beschattungsgrenze des Raums (`TShadeHeat`) |
| `aussen` | nachts mit Nachtdämmung | Außentemperatur; sonst freiwillig, steht dann in der Begründung |
| `prognose1` | mit Vorabendteil, ab der Vorabend-Stunde | erwarteter Tageshöchstwert **morgen** |
| `pv_prognose` | nie (nur für die PV-Gegenprobe) | Ertragsprognose als Vergleichsgröße zur Strahlung; fehlt sie, ruht die Gegenprobe |
| `stellung.<kürzel>` | mit Rückmeldung | Rollladenstellung des Fensters in Prozent |

Was nicht eingeschaltet ist, wird auch nicht verlangt und erzeugt in Loxone
keinen einzigen Eingang.

Die Temperaturen gehen mit einer Nachkommastelle hinaus (`<v.1>`), Strahlung, PV-Prognose und
Stellung ganzzahlig. Loxone sendet einen Virtuellen Ausgang nur bei Wertänderung – deshalb gehört
ein Sendetakt dazu (Impulsgeber 300 s und Formel `I1+I2/100`, Reiter *Einbindung in Loxone*,
Schritt 6), sonst veraltet ein ruhiger Wert nach dem Höchstalter.

**Fail closed:** fehlt ein nötiger Wert oder ist er älter als das eingestellte
Höchstalter, wird nicht geraten. Urteil 0, Beschatten 0, `FB_OK` auf 0 — und in
Loxone greift wieder die eigene Freigabe des `AutoJalousie`. Dasselbe gilt für
einen **unmöglichen** Wert: 662 W/m² bei zwei Grad Sonnenhöhe sind kein
Messwert, sondern ein Defekt, und werden verworfen statt geklemmt.

---

## Was hinausgeht

**Über MQTT** (Regelweg), Präfix einstellbar, ab Werk `fenster`:

    fenster/status/ok             Daten gültig (wie OK der Statuszeile), jeder Lauf
    fenster/status/zaehler        Lebenszeichen 0 … 999, jeder Lauf (für die Ausfallerkennung)
    fenster/status/ts             Zeitpunkt des Lebenszeichens (nur Diagnose)
    fenster/sonne_hoehe           Sonnenhöhe, −999 ohne Standort
    fenster/ok                    Daten gültig (Bestand)
    fenster/herz                  Minuten seit dem letzten Lauf, −1 = noch nie
    fenster/saison                Wärmebedarf des Tages, +100 bis −100
    fenster/wh_tag                Wärmeeintrag des Tages über alle Fenster
    fenster/<kuerzel>/urteil      −100 … +100
    fenster/<kuerzel>/beschatten  0/1
    fenster/<kuerzel>/grund       Zahl, siehe Reiter MQTT
    fenster/<kuerzel>/watt        Wärme durch dieses Glas
    fenster/<kuerzel>/wh          Wattstunden dieses Fensters heute
    fenster/<kuerzel>/begruendung ein Satz (Text)

Ist die Vorausschau, die Blendung, die Nachtdämmung, die Stellungsrückmeldung,
die PV-Gegenprobe oder der Tagesbericht eingeschaltet, kommen die zugehörigen
Themen hinzu — welche genau, zeigt der Reiter *MQTT*, und der Reiter *Test*
hält die Liste gegen das, was tatsächlich gesendet wird.

Zurückbehalten (retained) geht seit 0.12.11 nur `fenster_anzahl` (eine
Einstellung). Alles andere geht flüchtig hinaus, auch `bericht` (ein
Tageswert) und die Urteile je Fenster (siehe unten).

**Sonnenstand für andere Plugins (Sonne-1), ab Werk aus.** Mit dem Haken
*Sonnenstand und „Sonne wirkt je Fassade“ unter haus/sonne/ senden* im Reiter
*MQTT* gehen in jedem Lauf zusätzlich, **ohne Präfix** und **flüchtig**, hinaus:

    haus/sonne/azimut                  Grad von Nord im Uhrzeigersinn, 2 Nachkommastellen
    haus/sonne/elevation               Sonnenhöhe mit Refraktion, Grad (nachts negativ)
    haus/sonne/fassaden                Ausrichtungen der aktiven Fenster, z. B. 90,180,270 (- ohne)
    haus/sonne/fassade/<azimut>/wirkt  1 = direkte Sonne erreicht ein Fenster dieser Fassade
    haus/sonne/ts                      Zeitpunkt der Rechnung (Unix-Sekunden), als letztes

Quelle ist die Fensterbilanz selbst; gedacht ist das für den
Beschattungswächter, der den Sonnenstand dann nicht zweimal rechnet. „Wirkt“
ist reine Geometrie (vor der Glasebene, über dem Horizont, nicht hinter dem
Verschattungshorizont, Dachüberstand verschattet nicht ganz) — ob Wolken
davor sind, misst der Abnehmer selbst. Ohne Standort oder mit ausgeschaltetem
MQTT geht nichts hinaus. Nichts davon ist zurückbehalten, es bleibt also auch
nichts im Broker stehen, wenn der Haken wieder aus ist.

**Über HTTP**, tokengeschützt, mit denselben Werten:

    /plugins/fensterbilanz/index.php?token=<TOKEN>&aktion=status
    /plugins/fensterbilanz/index.php?token=<TOKEN>&aktion=json
    /plugins/fensterbilanz/index.php?token=<TOKEN>&aktion=fenster&k=<K>
    /plugins/fensterbilanz/index.php?token=<TOKEN>&selftest=1

Der Selbsttest antwortet seit 0.12.20 in Hausform: `SELFTEST;OK=1;TOKEN=OK`, bei falschem Token HTTP 403
`SELFTEST;OK=0;ERR=TOKEN`, ohne eingerichtetes Token HTTP 403 `SELFTEST;OK=0;ERR=KEIN_TOKEN_EINGERICHTET`. Der Schalter
**„HTTP-Endpunkt beantworten“** (Reiter *MQTT*) ist bei einer Neuinstallation aus; dann antworten die Aktionen mit HTTP 403
`FENSTERBILANZ;OK=0;ERR=ENDPUNKT_AUS`, der Selbsttest bleibt erreichbar.

Auch die abfragenden Aufrufe verlangen ein Wortzeichen: in der Antwort stehen
Raumtemperaturen, und die sagen jedem im Heimnetz, ob jemand zu Hause ist.

Ein Stand, dessen Zeitstempel mehr als **5 Sekunden in der Zukunft** liegt
(die Uhr des LoxBerry ist zurückgesprungen), ist keine Aussage: die
Statuszeile trägt dann `OK=0`, alle Urteile 0 und `HERZ=-1`, und der nächste
Lauf rechnet sofort neu.

---

## Einrichten in vier Schritten

1. **Standort** eintragen (Reiter *Einstellungen*). Ohne geografische Breite
   und Länge wird nichts gerechnet — und nichts geraten.
2. **Fensterliste aus der Projektdatei einlesen.** Der Knopf im Reiter
   *Einstellungen* liest eine hochgeladene `.Loxone`-Datei, sucht alle
   `AutoJalousie`-Bausteine und schlägt Kürzel, Himmelsrichtung und Raum vor.
   Übernommen wird nur in **leere** Zeilen; Fläche, g-Wert und
   Verschattungshorizont ergänzt man von Hand. Wer lieber tippt, kann das
   weiterhin — die Zeilen lassen sich vollständig von Hand füllen.
   Die **Glasflächen** stehen nicht in der Projektdatei und müssen von Hand
   dazu — der `AutoJalousie`-Baustein führt die Richtung und die
   Lamellenmaße, keine Fenstermaße. Die **Grundflächen der Räume** stehen
   sehr wohl darin und werden mit übernommen.

   Dafür gibt es **drei Wege**, und der empfohlene braucht die Datei gar
   nicht erst auf dem LoxBerry:

   * **Einen Auszug einfügen.** Die Projektdatei ist knapp 4 MB — was das
     Plugin daraus braucht, sind rund **2,5 kB**: je Rollladenbaustein ein
     Titel und eine Himmelsrichtung, je Raum ein Titel und eine
     Grundfläche. Das mitgelieferte PowerShell-Skript liest genau das auf
     dem eigenen Rechner aus und legt es in die Zwischenablage; im Reiter
     *Einstellungen* einfügen, Knopf drücken. **Kommt an jeder
     Absendegrenze und an jedem Dateimanager vorbei.** Die Namensregeln
     bleiben dabei im Plugin, damit alle Wege dieselben Kürzel ergeben.
   * **Datei auf den LoxBerry legen** — über die Windows-Freigabe, mit
     WinSCP oder per `scp`. Sie steht dann im Reiter *Einstellungen* zur
     Auswahl. **Ohne Größenbeschränkung**, weil nichts abgesendet wird.
     **Nicht nach `data/plugins/fensterbilanz/`**: dieses Verzeichnis wird
     bei jedem Update und bei der Deinstallation abgeräumt, und die Datei
     ist dann lautlos weg. Den Ablageort, der beides übersteht, nennt der
     Reiter *Einstellungen* mit vollem Pfad.
   * **Datei über den Browser absenden** — bequemer, scheitert aber meist:
     PHP nimmt ab Werk 2 MB je Datei an, eine Projektdatei ist 3 bis 4 MB
     groß. **Das Plugin kann diese Grenze nicht anheben** —
     `upload_max_filesize` und `post_max_size` gelten je Verzeichnis, und
     PHP wertet sie aus, bevor eine Zeile des Plugins läuft; `ini_set()`
     gibt für beide eine Fehlanzeige zurück (gemessen mit PHP 7.4.33 und
     8.4.24). Die Oberfläche zeigt die beiden Werte deshalb **vor** dem
     Formular an, nicht erst in der Fehlermeldung.
3. **MQTT einbinden:** im Reiter *MQTT* „Befehle über MQTT annehmen“ anhaken, dann im
   Reiter *Einbindung in Loxone* den Schritten 1–4 folgen – Virtuelle Eingänge nach der
   Namenstabelle anlegen, die Messwerte als MQTT-Befehle schicken; **ohne sie rechnet das
   Plugin nichts.** (Bestehende Anlagen: die beiden HTTP-Vorlagen, zugeklappt.)
4. **Selbstprüfung** im Reiter *Test*. Sie beantwortet ohne Loxone, ob die
   Einrichtung trägt — von der Sprachdatei über den eigenen Endpunkt bis zum
   Rechenkern.

Die Bausteine der drei Baustein-Listen aus dem Reiter *Einbindung in Loxone* stehen fertig verbunden auf
den Seiten „Fensterbilanz“, „Fensterbilanz Messwerte“ und „Fensterbilanz Werte“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt), einer gemeinsamen Projektdatei
mit allen Plugin-Seiten und Vorlagen (Fenster „Wohnzimmer“, Kürzel `WZ`, Raum `wohnzimmer`).

Beanstandet ein Formular eine Eingabe, wird **nichts** gespeichert, auch nicht
die übrigen Felder; die eingetippten Werte stehen danach wieder im Formular,
das beanstandete Feld ist rot umrandet. *Einstellungen sichern* warnt gelb,
wenn ein gespeicherter Wert das Zurückspielen der eigenen Sicherung nicht
bestehen würde, und liefert die Datei trotzdem vollständig.

Zum Prüfen der Einrichtung gibt es Bilder statt Zahlenkolonnen:

* **Sonnenbahn und Horizont** je Fenster (Reiter *Einstellungen*). Wo die
  graue Fläche die Bahn überdeckt, fällt an diesem Fenster keine direkte Sonne
  ein. Passt das Bild nicht zu dem, was man aus dem Fenster sieht, stimmt eine
  Himmelsrichtung oder ein Horizont nicht.
* **Tagesgang** (Reiter *Test*): stundenweise, welches Fenster wann Sonne hat.
* **Was wäre, wenn** (Reiter *Test*): das ganze Modell durchprobieren, **ohne
  zu speichern**. Gerechnet wird mit den tatsächlichen Messwerten von jetzt,
  daneben steht der Stand aus der gespeicherten Einstellung.

---

## Was über die Zeit dazukommt

Vier Dateien werden über ein Update gerettet — in ihnen steht, was sich
nicht nachrechnen lässt:

| Datei | Inhalt |
| --- | --- |
| `bilanz.json` | die Wattstunden des laufenden Tages, je Fenster und je Raum |
| `lernen.json` | je Raum und Tag: Wärmeeintrag gegen gemessene Temperaturspanne |
| `pv.json` | Tagessummen von gemeldeter Strahlung und Ertragsprognose |
| `messwerte.json` | was zuletzt aus dem Miniserver hereinkam |

**Wie das geht, und warum es bis 0.12.6 nicht ging.** Der LoxBerry-Installer
räumt `data/plugins/<ordner>/` bei **jedem** Upgrade ab, nicht nur bei der
Deinstallation — `purge_installation` in `plugininstall.pl` löscht das
Verzeichnis, bevor `postinstall` und `postupgrade` überhaupt laufen. Bis
0.12.6 stand an vier Stellen geschrieben, die drei Dateien überstünden ein
Update; sie überstanden es nicht, und `postupgrade.sh` meldete es bei jedem
Update ausdrücklich als gelungen. Seit 0.12.7 legt `preupgrade.sh` sie
**neben** den Ordner (`data/plugins/<ordner>.rettung.<name>.json`), und
`postinstall.sh` holt sie zurück; `postupgrade.sh` zählt nach und sagt, wie
viele wieder da sind.

`stand.json` wird weiterhin bewusst verworfen: ändert sich sein Aufbau
zwischen zwei Fassungen, zeigte die Oberfläche sonst bis zum nächsten Lauf
alte Felder. Der nächste Cron-Lauf ist höchstens fünf Minuten entfernt.

Wann ein Raum als **voll** gilt, steht als Zahl **je Quadratmeter
Grundfläche** — 150 Wh/m² sind für ein 5-m²-Bad 750 Wh und für ein
25-m²-Wohnzimmer 3750 Wh. Eine feste Zahl je Raum wäre für das kleine Bad viel
zu hoch und für das große Zimmer zu niedrig, denn was einen Raum aufheizt,
hängt an seiner Masse. Die Grundflächen kommen aus der Projektdatei; wo keine
bekannt ist, wird eine angenommen, und der Begründungssatz des Fensters sagt
dann „geschätzt".

Daraus entstehen drei Dinge, die ein Modell allein nicht liefert:

* **Die Aufheizkonstante je Raum** in Kelvin je Kilowattstunde, an dieser
  Anlage gemessen. Ausgeglichen wird durch den Ursprung — ohne Wärme keine
  Erwärmung. Angezeigt wird sie **mit der Zahl der Tage und der Streuung**:
  eine Konstante aus fünf Tagen ist keine, und das soll man sehen. Stehen
  dabei noch Fenster auf der Vorgabefläche, sagt der Reiter *Test* das
  **vor** der Zahl — sie fällt aus dem gerechneten Wärmeeintrag und wäre um
  denselben Faktor daneben.
* **Der Tagesbericht**, einmal am Abend: wie viel Sonne hereinkam, wie viele
  Fenster beschattet waren, welches am längsten, wo die Spitze lag.
* **Die Gegenprobe gegen die PV-Ertragsprognose.** Keine zweite Wetterquelle —
  der gerechnete Wert bleibt der gemessene. Läuft die gemeldete Strahlung über
  Tage von der Prognose weg, ist wahrscheinlich der Geber verschmutzt,
  verschattet oder verstellt. Gewarnt wird, eingegriffen nicht.

---

## Genauigkeit, ehrlich

Der Sonnenstand ist auf ein Hundertstel Grad genau, **geeicht gegen eine
zweite, unabhängige Rechnung** (PSA-Algorithmus nach Blanco-Muriel u. a. 2001)
an 73 Punkten über vier Jahreszeiten. Die Eichung hat beim Bau einen echten
Fehler gefunden: der Azimut war an der Nord-Süd-Achse gespiegelt, während die
Sonnenhöhe auf 0,007 Grad stimmte — jedes Ostfenster wäre mit einem
Westfenster vertauscht worden.

Alles Übrige ist **Modell, nicht Messung**, und die Quellen stehen im
Quelltext:

* Aufteilung in direkte und diffuse Strahlung: Erbs, Klein und Duffie (1982)
* Strahlung auf die geneigte Fläche: wahlweise das isotrope Modell nach Liu
  und Jordan oder **HDKR** (Hay, Davies, Klucher, Reindl) mit Sonnenkranz und
  Horizontaufhellung
* Einfallswinkelabhängigkeit des Glases: ASHRAE, `1 − b0 · (1/cos θ − 1)`

**Warum HDKR und nicht Perez.** Perez wäre genauer, verlangt aber eine Tabelle
mit achtundvierzig veröffentlichten Koeffizienten. Die hätte hier aus dem
Gedächtnis hingeschrieben werden müssen, ohne sie gegen eine zweite Quelle
halten zu können — und eine falsche Ziffer darin sähe genauso aus wie eine
richtige. HDKR kommt ohne eine einzige abgeschriebene Zahl aus und hat zwei
Eigenschaften, an denen es sich prüfen lässt: bei bedecktem Himmel geht es
**exakt** in das isotrope Modell über, und auf einer waagerechten Fläche
ergeben Himmel und Sonnenkranz zusammen **genau** die Diffusstrahlung. Beides
prüft der Selbsttest.

Für die Frage „will ich diese Wärme?" reicht das bei weitem — für eine
Ertragsprognose nicht.

---

## Voraussetzungen

* LoxBerry ab 3.0.0 (das Plugin liest `config/system/general.json`)
* PHP 7.4 oder 8.x — beides wird unterstützt und beides ist geprüft
* Für den MQTT-Weg: die PHP-Erweiterung `sockets` und ein eingerichtetes
  MQTT-Gateway. Fehlt eines von beidem, sagt das der Reiter *Test*, und der
  HTTP-Weg läuft davon unberührt weiter.
* Zum Einlesen einer Projektdatei: `upload_max_filesize` und `post_max_size`
  müssen größer sein als die Datei (meist 3 bis 6 MB). Reicht es nicht, nennt
  die Meldung beide Werte im Klartext.

Keine Python-Umgebung, keine Zusatzpakete, keine Internetverbindung im
Betrieb.

## Fassung 0.12.5 — der Stat-Zwischenspeicher
Die Protokollkappung (512 000 Byte) stand in
`webfrontend/html/fb_lib.php:1053`. PHP merkt sich aber die Antworten von
`stat()`: innerhalb **eines** Prozesses sieht `filesize()` die erste Größe
und danach nie wieder eine neue — `file_put_contents(…, FILE_APPEND)` macht
den Eintrag nicht ungültig. Die Kappung fällt dann still aus.

Gemessen am 29.08.2026, 20 000 Zeilen im selben Prozess:

| | ohne `clearstatcache` | mit |
|---|---|---|
| PHP 7.4.33 | 1 220 000 Byte, **nicht gekappt** | 220 332 Byte, gekappt |
| PHP 8.4.24 | 220 332 Byte, gekappt | 220 332 Byte, gekappt |

Die beiden PHP-Fassungen verhalten sich also verschieden — und LoxBerry 3.x
fährt 7.4. Wer nur unter 8.4 misst, sieht den Fehler nie. Folgen hatte das
hier nicht: die Aufrufer sind kurzlebig, und ein **frischer** Prozess kappt
richtig. Eine Funktion darf aber nicht davon abhängen, wer sie wie oft ruft.

Abhilfe: `clearstatcache(true, …)` **vor** dem Tor; der zweite Parameter
beschränkt das Leeren auf diese eine Datei. Dasselbe Muster tragen Robonect,
Saugroboter, SignalBot, Octopus, Sprachsteuerung und WärmepumpeCloud schon
länger — es ist am 29.08.2026 im ganzen Bestand nachgezogen worden.

## Fassung 0.12.12

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an
Attrappen unter PHP 7.4, 8.3 und 8.5; nicht am Gerät. Der Lernbestand blieb in
jeder Probe byte-gleich.

* Ein Stand mehr als 5 s aus der Zukunft (Uhrsprung) gilt als keine Aussage
  (`OK=0`, `HERZ=-1`) und wird sofort neu gerechnet.
* Reiter Loxone zeigt ein Schaubild der Bausteine #2–#8.
* **Neu, ab Werk aus: Sonnenstand für andere Plugins.** Unter `haus/sonne/` gehen
  Azimut, Elevation und je Fassade „Sonne wirkt“ hinaus (flüchtig), wenn
  „Werte über MQTT senden“ an ist.
* **Bei einer Beanstandung wird nichts gespeichert** – auch nicht die übrigen
  Felder (bis 0.12.11 wurde der Rest gespeichert, auch zurechtgerückte Kürzel und
  Namen). Die eingetippten Werte kommen markiert zurück. „Einstellungen sichern“
  warnt, wenn die eigene Sicherung beim Zurückspielen abgewiesen würde.
* Berichtigt: Die Adresse je Fenster heißt `&aktion=fenster&k=<K>`.

## Fassung 0.12.11 — Sicherung geprüft, ehrliche Werte, Lernbestand geschützt

Durchgang vom 30.09.2026 mit vier Prüfern (Code, Oberfläche, Installer, MQTT).
Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Fensterbilanz_BEFUNDE_UND_VERBESSERUNGEN.md`.

**Bitte beide Loxone-Vorlagen neu erzeugen und importieren.** Die Kommentare
sind auf 40 Zeichen gekürzt, `WH` hat einen größeren Bereich, und bei Aufruf
über 127.0.0.1 steht jetzt der Rechnername in der Adresse. Loxone Config legt
beim Import neu an und überschreibt nichts.

**Baustein-Liste berichtigt.** Zeile #5 verundete die Freigabe mit „Fensterbilanz
unbrauchbar“ – die Beschattung wäre nur bei ausgefallenem Plugin freigegeben
worden. Richtig ist: `FB_<kürzel>_BESCHATTEN` UND NICHT unbrauchbar, das Ergebnis
ODER die bisherige Freigabe. Wer die Liste nachgebaut hat, prüft diese Zeile.
Die Ausfallerkennung hängt jetzt am Zeitstempel, nicht an `FB_HERZ` (über MQTT
immer 0), mit einer Schwelle von 15 Minuten.

**Sicherung.** Beim Zurückspielen wird jeder Wert geprüft wie im Formular.
Bis 0.12.10 nahm der Endpunkt nach einer Sicherung mit einer Liste als Token
`token=Array` an, `fenster: "kaputt"` löschte alle Fenster, und ein leeres Token
wurde still neu gewürfelt.

**Ehrliche Werte**

* `OK=0`, sobald der Stand älter als das Dreifache des Takts ist (15 Minuten),
  auch wenn das Höchstalter höher eingestellt ist. Ohne jeden Stand antwortet
  der Endpunkt mit 503.
* Ohne Standort gehen Sonnenhöhe und -richtung nicht mehr als 0 hinaus, und
  `fenster_anzahl` zählt die eingerichteten Fenster.
* Keine leeren Nachrichten mehr (`begruendung`, `bericht` ohne Text: `-`).
* `bericht` geht flüchtig hinaus (ein Tageswert); zurückbehalten bleibt nur
  `fenster_anzahl`.
* Beim Präfixwechsel und beim Abschalten von MQTT räumt das Plugin die alten
  Themen ab und liest über den Broker nach. Die Abodatei
  `mqtt_subscriptions.cfg` führt es selbst.

**Lernbestand geschützt.** Eine abgeschnittene `lernen.json`, `pv.json` oder
`bilanz.json` wird nicht mehr still durch einen kurzen Bestand ersetzt,
sondern als `.kaputt` beiseitegelegt, mit einer Zeile im Protokoll. Ein
Rücksprung der Uhr schreibt keinen Lerntag. Bei einem Update kommen die
Rettungen nach der Upgrade-Marke zurück, nicht mehr nach dem Alter eines
Zeitstempels – bis 0.12.10 fehlte der Lernbestand nach einem Update, das länger
als eine Stunde dauerte.

**Oberfläche und Installation**

* Jedes Absenden endet mit einer Umleitung; F5 hängt keine Horizontpunkte
  doppelt an.
* Eingaben werden abgewiesen statt gerundet.
* Eine Neuinstallation spielt keine alte Zweitschrift mehr ein (`preinstall.sh`,
  `.alt`); der Abschluss sagt dann „Installation abgeschlossen“.
* Die Fehlerausgabe des Takts landet in `cron.err`.

## Fassung 0.12.10 — Retain, Aktualisierung, Deinstallation

**MQTT.** `ok` sagt, was das Plugin über seine eigenen Eingänge feststellt;
zurückbehalten stünde es nach dem Ende des Plugins für immer als „in Ordnung"
im Broker. Die Urteile je Fenster (`urteil`, `beschatten`, `grund`,
`begruendung`, `urteil30`, `beschatten30`, `blendung`, `daemmen`,
`gefahren`), ihre Zählungen (`*_anzahl` außer `fenster_anzahl`,
`nicht_gefahren`), `saison`, `wh_tag`, `<kuerzel>/wh` und `pv_abweichung`
werden allein durch die Uhr falsch — nach Sonnenuntergang stünde sonst
„beschatten" im Broker. Sie alle gehen jetzt flüchtig hinaus; nach einem
Neustart von Broker oder Gateway fehlen sie bis zum nächsten Rechenlauf
(höchstens fünf Minuten). Retained bleiben `fenster_anzahl` und `bericht`
(siehe oben). Den
Altwert aus 0.12.9 räumt das Plugin mit einer leeren Nachricht unmittelbar
vor dem gültigen Wert ab und fragt dafür den Broker (Brokerhost, -port,
-benutzer und -kennwort aus der LoxBerry-Konfiguration), ob noch etwas
dasteht; erst wenn er „nichts mehr" bestätigt, hört es damit auf (Merker
`data/plugins/<ordner>/retain_altlast_bestaetigt`). **Grenze:** ist der Broker
nicht zu fragen oder lehnt er die Anmeldung bzw. das Abonnement ab, räumt
jeder Lauf ab — der Miniserver sieht dann bei diesen Werten je Lauf für
einige Millisekunden einen leeren Wert vor dem gültigen. Altwerte eines
abgeschalteten Zweigs (etwa `blendung`) räumt erst die Deinstallation ab.

**Deinstallation.** Sie leert jetzt die zurückbehaltenen Themen des Plugins,
auch die von Fenstern, die es nicht mehr gibt (gefunden über die Rückfrage
beim Broker), höchstens drei Runden, und bricht nach 60 s bzw. 65 s hart ab,
statt hängen zu bleiben.

**Aktualisierung.** Zwischen dem Kopieren der neuen Dateien und dem
Zurückholen der geretteten Messreihen liegt fast eine Minute. Ein Messwert
aus Loxone oder der Fünf-Minuten-Takt legten in dieser Zeit eine frische
Tagesbilanz an, und die gerettete ging verloren. Jetzt rechnet und schreibt
das Plugin während einer Aktualisierung nichts (der Endpunkt antwortet mit
`GRUND=AKTUALISIERUNG`); zurückgeholt wird, was aus dieser Aktualisierung
stammt, auch über ein belegtes Ziel — eine Rettung aus einem abgebrochenen
Update von früher bleibt mit einer Warnung liegen. Nach einem Update steht
am Ende „Aktualisierung abgeschlossen" statt der Anleitung für die
Erstinstallation, sofern Standort oder Fenster eingetragen sind.

**Wurzel und Archiv.** Als LoxBerry gilt nur ein Ordner mit
`config/system/general.json`; ohne ihn warnen die Installationsskripte und
tun nichts. Aus einem ausgepackten Archiv heraus rechnet, sendet und
schreibt das Plugin nichts in eine installierte Anlage, und es sucht keine
Dateien mehr ab der Laufwerkswurzel. Eine Konfiguration ohne Wortzeichen wird
aus der Zweitschrift geheilt, wenn diese eines trägt.

Gemessen in WSL an Attrappen (UDP-Eingang und Broker), nicht am Gerät:
`Pruefung-Beschattung_Fensterbilanz-0.12.10/`.

## Lizenz

MIT, siehe `LICENSE`.
