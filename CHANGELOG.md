# Changelog - Sitzungsverwaltung

Alle wichtigen Änderungen am Projekt werden in dieser Datei dokumentiert.

Das Format basiert auf [Keep a Changelog](https://keepachangelog.com/de/1.0.0/).

## [Unreleased]

### Fixed (Behoben)

#### Antrag-Entwurf im Browser ging bei fehlgeschlagenem Speichern verloren; Error-Log entrümpelt (2026-12-03)

- `antrag_bearbeiten.php`: Der lokal gesicherte Entwurf (localStorage, alle 30 s) wurde schon beim **Klick** auf „Speichern“/„Verbindlich einstellen“ gelöscht – scheiterte der Request danach (abgelaufene Session, Netzfehler, Serverfehler), war der Text unwiederbringlich weg. Jetzt wird der Entwurf erst gelöscht, wenn der Server das Speichern bestätigt hat. Außerdem wird er nicht mehr nach 2 Stunden beim Seitenaufruf verworfen, sondern 30 Tage aufbewahrt (die Rückfrage nennt das Alter in Minuten bzw. Stunden).
- Error-Log: DEBUG-Zeilen entfernt, die bei jedem Speichern bzw. Aufruf geschrieben wurden (`speichereAntrag` 8 Zeilen, `antrag_auto_abstimmung.php`, `process_opinion.php`, `mail()`-Header-Dump in `mail_functions.php`, EDIT-/MOVE-TOP-Diagnosezeilen in `process_agenda.php`). Echte Fehlermeldungen bleiben erhalten.

### Added (Neu)

#### Referentenliste als eigenständige Anwendung wieder im Repository (2026-11-29)

- Das Verzeichnis `referenten/` (MinD-Referentenliste, Mensa-spezifisch, gehört nicht zu KONA) wurde aus der Git-Geschichte (Stand vor dem Entfernen am 30.11.2025) wiederhergestellt und als **Standalone-Anwendung** eingerichtet: eigene `config.php` (Vorlage `config.php.example`, nicht in Git), `includes/bootstrap.php`, Einrichtungsseite `setup.php` (Verbindungstest, Tabellen anlegen), Tabellenpräfix und Anmeldeart über die Konfiguration; keine Abhängigkeit von einer config.php außerhalb des Ordners.
- Behobene Fehler, die den Start verhinderten: Konfigurationsdatei `../../config.php` existierte nicht; SQL der Referentenliste verwendete Tabellenalias `Refpool`/`Refname` ohne Alias (SQL-Fehler); das Formular sandte `steuer=0` statt 11 (Speichern passierte nie); neue Angebote wurden mit `aktiv=0` gespeichert (kamen nie in die Liste); `.htaccess` mit `php_flag` und Apache-2.2-Syntax (HTTP 500 bei PHP-FPM/Apache 2.4) vereinfacht; ohne Mitgliedsnummer jetzt klare Meldung statt Datenbankfehler. Die `.htaccess` wurde ganz entfernt (löste auf aktive.mensa.de einen HTTP 500 aus, vermutlich wegen eingeschränktem AllowOverride); `config.php` bleibt als PHP-Datei ausgeführt und wird nicht angezeigt.
- Referentenliste: Aussehen an KONA angepasst (Farben, Schrift, kompakte Kopfzeile mit Mitgliedsnummer, Karten-Layout, Buttons, Tabelle, Fußzeile); weiterhin eigenständig in `referenten/css/referenten.css`. `.htaccess` enthält jetzt `Session on` (sonst blieb die SSO-Anmeldung in einer Schleife) (2026-11-29).
- Referentenliste: Dark Mode (Umschalter 🌓 in der Kopfzeile, Zustand im Browser gemerkt, sonst Systemeinstellung) (2026-11-29).
- Referentenliste überarbeitet: Logo in der Titelleiste, Fußzeile ohne Kurz-URL, Smartphone (Text zuerst, gedrängte Kacheln ohne E-Mail-Button), Details im Formular funktionieren (Modal in der Fußzeile), kompaktere Eingabefelder, Akkordeon je Angebot, "Deine Daten" nur oben bei neuem Mitglied sonst als Akkordeon unten, Region/Max. Entfernung unter Inhalt, Geburtsjahr (optional); Liste mit Stichwortsuche, Sortierung auf-/abwärts per Klick auf die Überschrift (auch Entfernung), ohne E-Mail-Button, ohne horizontales Scrollen; Admin-Funktionen (REF_ADMINS in config.php): Bearbeiten/(De-)Aktivieren/Löschen in Liste und Details, Rundmail an Referenten mit aktiven/deaktivierten/ohne Vorträge(n) (2026-11-29).
- Referentenliste: hell unterlegter Einleitungskasten über "Meine Angebote" und "Referentenliste"; Seitenleiste mit Verweis auf die Liste entfernt, Texte den Rubriken zugeordnet (2026-11-29).
- Referentenliste: Angebote aktive zuerst, dann deaktivierte, jeweils alphabetisch; "Meine Angebote"/"Meine Daten"; Hinweistext hinter "Neues Angebot"; Schrift der Listeneinleitung angeglichen; Fußzeile "Diese Seiten sind ..." (2026-11-29).
- Referentenliste: Betreff und Text der Rundmail stehen als `REF_MAIL_BETREFF`/`REF_MAIL_TEXT` in der `config.php` (ohne Eintrag gilt die Vorgabe; im Formular weiter änderbar) (2026-11-29).
- Referentenliste: Hinweis auf der Rundmail-Seite, dass der Standardtext in `config.php` angepasst wird; deaktivierte Themen rot statt durchgestrichen; `setup.php` prüft vorhandene Tabellen auf fehlende Spalten und ergänzt sie auf Wunsch (für bestehende Tabellen `Refname`/`Refpool` mit `REF_TABLE_PREFIX` leer) (2026-11-29).
- Referentenliste: Admin-Filter "Aktive / Deaktivierte / Alle" (Deaktivierte = nur aktiv=0); Angebote ohne passenden Eintrag in Refname bleiben in der Liste sichtbar (LEFT/RIGHT JOIN); `setup.php` mit Datenprüfung (Verteilung aktiv, Angebote ohne Referent) (2026-11-29).
- Referentenliste, Rundmail: "deaktivierte Vorträge" = Referenten mit mindestens einem Angebot mit aktiv=0 (vorher nur Referenten, bei denen alle Angebote deaktiviert waren); "aktive" entsprechend; der Mailtext {THEMEN} listet die zum Filter passenden Angebote (2026-11-30).
- Referentenliste, Rundmail: Referenten ohne Vorträge können in der Auswahl gelöscht werden (nur Personen ohne Angebot, mit Rückfrage; Personen mit Angeboten werden nie gelöscht) (2026-11-30).
- Referentenliste: Fußzeile wie in KONA (Copyright-Zeile, Impressum, Datenschutz) über das HTML-Feld `REF_FOOTER_HTML` in `config.php` (Vorgabe: Text aus der Mensa-Variante von KONA); bisherige Fußzeilentexte entfernt (2026-11-30).
- Referentenliste: Mitgliederabgleich per LDAP (Admin-Menü): Referenten, die im Mitglieder-LDAP nicht (mehr) gefunden werden, auflisten; Auswahl deaktivieren oder samt Angeboten löschen; eigene `REF_LDAP_*`-Einstellungen in `config.php` (eigenständig, ohne KONA-Dateien) (2026-11-30).
- Abstimmung: Protokolltext "Votum-Speichern" bezeichnet Votum 4 jetzt als "Rückverweis" und 6 als "Befangen" (vorher fälschlich 4 = Befangen); die Auswertung war nicht betroffen (2026-12-01).
- Fix: Protokoll im Status "protocol_ready" ließ sich nicht speichern (Änderungen gingen verloren, danach Hinweis "nicht gespeicherte Anmerkung(en) wiederhergestellt"): Das TODO-Formular je TOP war als eigenes `<form>` im Hauptformular verschachtelt, dadurch schloss der Browser das Hauptformular nach dem ersten TOP und der Speichern-Knopf sowie die Protokolltexte der weiteren TOPs gehörten zu keinem Formular. TODO-Felder nutzen jetzt wie im Status "ended" das Hauptformular (Feldnamen mit TOP-Nummer, Knopf `quick_todo_create`); zuvor hätte das verschachtelte Formular außerdem den falschen TOP (Nummer 1) verknüpft (2026-12-01).
- Projektbewertung: In die Ergebnisansicht (Nutzen − Aufwand, Mittelwerte, Anzahl) fließen nur noch Bewertungen ein, bei denen Aufwand UND Nutzen angegeben sind; Teilbewertungen bleiben in den Einzeldaten/CSV sichtbar, zählen aber nicht in der Auswertung (2026-12-02).
- Getestet mit MariaDB 10.11 und PHP 8.3: Einrichtung, neues Angebot, Bearbeiten, Liste, Detailansicht.

#### Projektbewertung nach Aufwand und Nutzen (2026-11-22, temporäres Feature)

- Neu: Tab „📊 Projekte bewerten“ (`tab_projektbewertung.php`, `process_projektbewertung.php`, `projektbewertung_helper.php`). Pro Projekt (ID, Gruppe, Stichwort, Beschreibung) bewertet jede freigeschaltete Person Aufwand und Nutzen auf einer Skala 1 bis 7 und kann kommentieren; leere Felder werden nicht gewertet, Eingaben sind bis zum Stichtag (4.12.) änderbar. Danach zeigt der Tab statt der Eingabemaske eine Ergebnistabelle (Mittelwerte, Nutzen − Aufwand, absteigend sortiert).
- Import der Projektliste aus Excel (.xlsx, ohne Zusatzbibliothek) oder CSV; CSV-Export der Einzeldaten ohne Mitgliedsnummer (Bewerter pseudonymisiert). Tabellen `svprojekt_items`, `svprojekt_ratings` werden automatisch angelegt; Runde, Stichtag und Freigabe über Konstanten (`PB_RUNDE`, `PB_STICHTAG`, `PB_FREIGABE_ALLE`) steuerbar.
- Testphase: nur sichtbar für MNr 0495018, 0493993, 049635; Freigabe für alle mit aktiv > 11 per `PB_FREIGABE_ALLE`.
- Einstellungen (`PB_RUNDE`, `PB_STICHTAG`, `PB_FREIGABE_ALLE` ...) stehen in `projektbewertung_helper.php`; der Verwaltungsblock verweist kurz darauf.
- Neu: Am Ende der Liste „Weitere Vorschläge hinzufügen“ (Überschrift + Beschreibung, ein Eingabefeld; weitere Vorschläge nacheinander). Gespeicherte Vorschläge erhalten die ID W-1, W-2 ... in der Gruppe „Weitere Vorschläge", erscheinen für alle Teilnehmer in der Liste und können bewertet werden; sie gehen in Ergebnistabelle und CSV ein und werden durch einen erneuten Excel-Import nicht überschrieben.
- Fix: Sortieren der Ergebnisansicht funktionierte nach der Umstellung auf das gemeinsame Sortier-Skript nicht mehr (Kommentarzeichen im erzeugten JavaScript verschluckte die nächste Zeile).
- Smartphone-Ansicht (Bildschirmbreite bis 700 px): Eingabemaske, Ergebnistabelle und Einzeldaten werden als Karten untereinander dargestellt (Spaltenname vor dem Wert, Aufwand/Nutzen nebeneinander, Eingabefelder volle Breite); statt der Spaltenköpfe gibt es die Auswahl „Sortieren nach“ mit Umkehr-Schaltfläche.
- Eingabemaske (Desktop): Die blauen Gruppen-Zwischenüberschriften wiederholen über den Spalten „Aufwand“, „Nutzen“ und „Kommentar“ die Spaltennamen, damit sie beim Scrollen sichtbar bleiben; auf dem Smartphone werden sie ausgeblendet.
- Eingabemaske: Ausgefüllte Felder werden farbig markiert (Aufwand rot, Nutzen grün, 1 hell bis 7 dunkel; sofort beim Auswählen, leere Felder bleiben neutral). Abschaltbar über `PB_FARBEN` in `projektbewertung_helper.php`.
- Eingabemaske: Der Button „Bewertung speichern“ ist jetzt vollbreit und größer. Neu: automatisches Speichern beim Ändern von Aufwand, Nutzen und Kommentar (Ajax je Projekt, Anzeige „✓ gespeichert“ beim Projekt, bei Fehlern Hinweis auf den Button); Vorschläge (neu/ändern/löschen) weiterhin über den Button. Abschaltbar über `PB_AUTOSAVE` in `projektbewertung_helper.php`.
- Neu: „Kommentar zur gesamten Umfrage“ ganz unten in der Eingabemaske (ein Kommentar je Person und Runde, Tabelle `svprojekt_gesamt`, wird automatisch angelegt; Speichern automatisch beim Verlassen des Feldes und über den Button). Die Verantwortlichen sehen die Gesamtkommentare unter der Einzeldaten-Liste, mit Bewerter-Kürzel statt Namen.
- Einzeldaten-Liste per Klick auf die Spaltenüberschriften sortierbar. Bewerter-Kürzel (P01, P02 ...) werden jetzt dauerhaft je Runde gespeichert (Tabelle `svprojekt_pseudo`): ein Kürzel bleibt für dieselbe Person gleich, auch wenn weitere Personen hinzukommen (vorher änderte sich die Zuordnung mit jedem neuen Bewerter).
- Vorschläge nennen den Verfasser („Vorschlag von Vorname Nachname“, auch in der Ergebnistabelle). Der Verfasser kann Überschrift/Beschreibung bis zum Stichtag ändern oder den Vorschlag (samt Bewertungen) löschen; die Verantwortlichen können das jederzeit bei allen Vorschlägen. Neue Spalte `svprojekt_items.erstellt_von` wird automatisch ergänzt; ältere Vorschläge ohne Verfasser sind nur durch die Verantwortlichen änderbar.
- Fix: `fantreffen/public/admin/export-csv.php` mit explizitem `$escape`-Parameter bei `fputcsv()` (PHP-8.4-Deprecated).
- Fix: `fputcsv()`/`fgetcsv()` mit explizitem `$escape`-Parameter (PHP 8.4 meldete Deprecated-Hinweise, die den CSV-Download zerstörten). Ergebnistabelle ist per Klick auf die Spaltenüberschriften sortierbar.
- Ergebnistabelle nach dem Stichtag für alle mit aktiv > 11 sichtbar (auch ohne `PB_FREIGABE_ALLE`). Auswertung: Einzeldaten-Liste mit Kommentaren (Bewerter als Kürzel) und CSV mit den Voten aller Teilnehmer nebeneinander (je Bewerter Aufwand/Nutzen, ohne Kommentare).

#### Teilnehmerliste nach Sitzungsende (2026-11-19)

- Fix: Die Auswahl „Nicht eingeladene Teilnehmer hinzufügen“ (Status ended) filtert nicht mehr nach `aktiv`/Funktion: neue Methode `getAllMembersUnfiltered()` im `BerechtigteAdapter`, Hilfsfunktion `get_all_members_unfiltered()`. Datenbankfehler beim Hinzufügen werden jetzt als Meldung angezeigt statt nur ins Log geschrieben.
- Der Protokollführer kann in den Status `ended`/`protocol_ready` jetzt auch nicht eingeladene Teilnehmer nachträglich hinzufügen (neuer Block unter der Teilnehmerverwaltung, Handler `add_uninvited_participant` in `process_agenda.php` entsprechend erweitert). Die Anwesenheit ließ sich dort bereits ändern.

#### Teilnehmerauswahl im Adapter-Betrieb (2026-11-18)

- Fix: `adapters/MemberAdapter.php` nimmt jetzt alle Personen mit `aktiv > 13` (statt `> 17`) auf; vorher fehlten sie in Teilnehmer- und Auswahllisten. Rechte-Prüfungen (z. B. Vorstand `aktiv > 17`) bleiben unverändert.

#### Wiederherstellung gelöschter TOPs (2026-11-18)

- Erweitert: `tools/top_wiederherstellen.php` nutzt zusätzlich die Tabelle `protokoll`: Protokolltext wird aus den Einträgen „Protokoll-Speichern“ nachgebaut (dort nicht auf 300 Zeichen gekürzt), alle zum TOP gehörenden Einträge (Bearbeiten, Kommentare, Protokoll) werden zum Nachlesen aufgelistet, und Titel/Beschreibung lassen sich aus „TOP-Neu“-Einträgen übernehmen.
- Neu: `tools/top_wiederherstellen.php` (Passwortschutz wie die übrigen Systemwerkzeuge): stellt versehentlich gelöschte TOPs samt Kommentaren wieder her – entweder aus der Sicherung `TOP-Loeschen-Sicherung` (Tabelle `protokoll`, exakt) oder durch Rekonstruktion aus dem Datenbank-Protokoll `svaudit_log` (Anlege- und Änderungseinträge). Felder sind vor dem Wiederherstellen editierbar; vom Audit-Log auf 300 Zeichen gekürzte Texte werden rot markiert. Es werden nur INSERTs ausgeführt.
- Neu: `tools/audit_parser.php` (Hilfsfunktionen zum Auslesen der SQL-Texte im Audit-Log).

#### Dokumentensammlung in MTool einbinden (2026-10-30)

- Neu: `dokumente_mtool.php` für Seiten, die nur `$MNr` kennen (z. B. `MTool/mtool.php`): lädt `functions.php`, ermittelt das Mitglied aus `$MNr` und bindet `tab_dokumente_allgemein.php` ein. Die alte include-Zeile wird einfach durch `include '../Sitzungsverwaltung/dokumente_mtool.php';` ersetzt.
- Fix: Felder mit NULL in der Tabelle `dokumente` (älteres System) lösten `htmlspecialchars(): Passing null`-Meldungen aus; bei Formularfeldern standen diese Meldungen im `value`-Attribut und wurden beim Speichern als Text in die Datenbank geschrieben („Data too long for column kurzurl“). NULL wird jetzt beim Laden als leerer Wert behandelt.
- Speichern prüft Titel, Kurz-URL, Version und Admin-Bemerkung gegen die tatsächlichen Spaltenlängen der Tabelle `dokumente` (stammt teils aus dem älteren System) und meldet „... ist zu lang (N Zeichen, erlaubt: M)“; Datenbankfehler in den Aktionen werden als Meldung statt als Fatal Error angezeigt.
- Der Bereich „Sammler“ wird nur gezeigt, wenn Einträge vorhanden sind; leer sehen ihn nur Admins in der Sitzungsverwaltung (zum Anlegen). Der Link „alle“ bei den Kategorien ist ein Button.
- Layout: Die Dokumentensammlung ist jetzt in `<div class="dok-root">` gekapselt und linksbündig, auch wenn die einbindende Seite (MTool) Tabellenzellen zentriert. Beschreibungen mit `<br>` als Text aus dem älteren System werden als Zeilenumbruch dargestellt.
- `dokumente_mtool.php` setzt beim Einbinden den `include_path` auf das Verzeichnis der Sitzungsverwaltung (sonst lädt `functions.php` mit relativen Pfaden die `config.php` des aufrufenden Verzeichnisses, z. B. des MTool) und stellt `$pdo`/`$current_user` der aufrufenden Seite danach wieder her. Funktioniert auch mit `include_once("../vorstand/Sitzungsverwaltung/dokumente_mtool.php")`.
- Über `dokumente_mtool.php` ist die Sammlung standardmäßig **schreibgeschützt** (`$DOK_READONLY = true`, auch für Admins): keine Bearbeiten-/Upload-/Einstellungsformulare, Änderungen werden serverseitig abgewiesen. Wer in `mtool.php` vor dem include `$DOK_READONLY = false;` setzt, erhält die Bearbeitung.
- `tab_dokumente_allgemein.php` erhält Parameter der aufrufenden URL (z. B. `?steuer=…`) bei Suche, Filter, Reset und „alle“; das Einstellungsformular (Verzeichnis/Basis-URL) zeigt außerhalb von `index.php` auf den Admin-Bereich der Sitzungsverwaltung.

#### Dokumentensammlung (tab_dokumente_allgemein.php): Dateiname ändern (2026-10-29)

- Im Bearbeiten-Bereich der Dokumentensammlung (Tabelle `dokumente`) gibt es das Feld „Dateiname“. Beim Speichern wird die Datei im Upload-Verzeichnis umbenannt und `name` aktualisiert; der Name erscheint in der Liste unter dem Titel („📎 Name“). Endung und die Präfixe `xxx` (verborgen) / `vvv` (überholt) bleiben erhalten; Namen werden bereinigt (Umlaute umschrieben, nur A-Z a-z 0-9 . _ -, max. 100 Zeichen); bei vorhandenem Namen oder fehlender Datei wird nichts geändert. Links sind ausgenommen. Weitergegebene Links auf den alten Dateinamen funktionieren danach nicht mehr (Kurz-URL nutzen).
- Die Datei wird auch gefunden, wenn der gespeicherte Name von der Datei auf dem Server abweicht (URL- oder HTML-kodierte Umlaute/Leerzeichen, ISO-8859-1 statt UTF-8, zerlegte Umlaute); beim Umbenennen wird der Name in der Datenbank dann bereinigt. Relative Verzeichnisse (z. B. `../docs/`) stammen oft aus dem älteren System und beziehen sich dort auf ein anderes Arbeitsverzeichnis; deshalb werden mehrere Basisverzeichnisse probiert (aktuelles Verzeichnis, Verzeichnis des Skripts, dessen Eltern, DOCUMENT_ROOT). Bei Nichtfinden nennt die Meldung die durchsuchten Verzeichnisse.
- Die Dateisuche liegt jetzt in `file_helpers.php` (`sv_find_file()`, `sv_locate_file()`, `sv_clean_filename()`) und wird auch von „Verbergen", „Als überholt" und „Löschen" genutzt. Findet eine Aktion die Datei nicht, meldet sie das und nennt die durchsuchten Verzeichnisse (vorher wurde nur die Datenbank geändert, die Datei blieb unter dem alten Namen abrufbar). Zusätzlich erkannt: doppelt kodierte Umlaute (UTF-8 als Latin-1/cp1252 gespeichert). Beim Verbergen/Überholt-Markieren wird der Datenbankname dem tatsächlichen Dateinamen angeglichen.

- KRITISCH: Beendete Sitzung - „TOP löschen“ löschte den falschen (letzten) TOP, weil alle TOPs in einem Formular stehen und das versteckte Feld item_id mehrfach vorkam; der Knopf trägt jetzt die ID des TOP selbst, die Rückfrage nennt Nummer und Titel; vor jedem Löschen wird der komplette TOP samt Kommentaren als „TOP-Loeschen-Sicherung“ im Protokoll (Tabelle protokoll) gesichert (2026-11-18)
- „Verbindlich einstellen“: Weiterleitung zur Antrag-Ansicht mit Bestätigung statt auf die Bearbeiten-Seite, die für Nicht-Admins nur „kann nicht mehr bearbeitet werden“ zeigte (2026-11-17)
- Antragsnummern: laufende Nummer pro Tag zählt jetzt über alle Präfixe (A/B/X/Z/VS, antragsnummer_helper.php); behebt „Duplicate entry B26102501“ beim verbindlichen Einstellen. Ist eine B-Nummer im Altbestand schon belegt, wird beim Einstellen automatisch eine freie Nummer desselben Tages verwendet (2026-11-17)
- Antrag bearbeiten: Fatal Error „float + string“ bei leerem/nicht numerischem Betrag (fin) nach dem Duplizieren behoben (2026-11-16)
- Grundkonfiguration/Initialisierung zusätzlich durch das System-Admin-Passwort (SYSTEM_ADMIN_PASSWORD, 30 Minuten) geschützt, auch alle zugehörigen Speicher-Aktionen; Externe Zugriffs-Logs, System- & Demo-Funktionen, Produktions-System-Verwaltung, Datenbank-Wartung und Datenbank-Protokoll aus dem Admin-Bereich dorthin verlegt (admin_kritische_bereiche.php) (2026-11-12)
- Anträge: Knopf „Neuer Antrag“ nutzt bei fehlendem Eintrag in berechtigte den aktiv-Wert des Mitglieder-Adapters (wie antrag_neu.php) (2026-11-12)
- Anträge, Verfügung: optional zweite Person (jedes Vorstandsmitglied); bleibt das Feld leer, gilt die Verfügung wie bisher sofort nach „Verbindlich einstellen“, mit Angabe müssen beide zustimmen (Abstimmung wie beim Ressortbeschluss) (2026-11-11)
- ToDos: „ToDos der Kollegen“ steht (eingeklappt, gelbe Überschrift) direkt unter den eigenen offenen ToDos, darunter die eigenen erledigten (2026-11-11)
- TOP-Kategorie „Sonstiges“: statt Antragstext erscheint der Hinweis „Themen bitte unter Kommentare eintragen.“ (neuer TOP und Bearbeiten); beim Bearbeiten wurde der Antragstext außerdem fälschlich immer angezeigt (doppeltes style-Attribut, falsche Element-ID) (2026-11-11)
- Protokollant: unter den Protokollnotizen (laufende und beendete Sitzung) werden die Dateianhänge des TOP angeboten; per Knopf „Link ins Protokoll“ übernimmt er den absoluten Link nur, wenn er ihn für relevant hält (2026-11-06)
- Dateianhänge der TOPs: in beendeten Sitzungen, bei „Protokoll bereit“ und archivierten Sitzungen wieder abrufbar (neue schreibgeschützte Liste, agenda_attachments_view.php); Warnung „$is_admin“ in der laufenden Sitzung behoben (2026-11-04)
- dokumente_mtool.php: normale Mitglieder ohne Eintrag in berechtigte sehen die Dokumentensammlung (nur lesen) statt der Fehlermeldung „Mitglied nicht gefunden“ (2026-11-03)
- Prioritätsfelder (TOP anlegen/bearbeiten, Bewertung): Bereich „1-9“ (bis 9,9 akzeptiert) statt „1-10“ (2026-11-03)
- TOP anlegen mit Priorität 10 schlug fehl (SQL 1264: priority ist DECIMAL(3,2), max. 9,99): Prioritäten/Bewertungen werden jetzt serverseitig auf 9,99 begrenzt (2026-11-03)
- Neuer TOP schlägt fehl: Fehlermeldung zeigt jetzt den tatsächlichen Text statt „Ein Fehler ist aufgetreten“ (Tagesordnung und Sitzungen); die eingegebenen Texte werden einmalig zum Kopieren angezeigt; Protokolleintrag „TOP-Neu“ nicht mehr auf 80/120 Zeichen gekürzt (2026-11-03)
- Layout der Hauptseite (index.php): Inhaltsbereich und Reiter gleich breit wie der Header-Inhalt (1024 px), nur in index.php gesetzt – style.css und Standalone-Seiten unverändert (2026-10-28); Ursache der schmalen Darstellung: Flex-Body ließ Container/Reiter auf Inhaltsbreite schrumpfen – jetzt feste Breite (width: 100% bis 1024 px)
- Demo-Startseite (welcome.php): Kacheln so breit wie der Header (1024 px statt 1200 px) (2026-10-28)
- TOP-Antragsteller: Auswahl bietet jetzt auch nicht eingeladene Mitglieder an (bisher nur Sitzungsteilnehmer) (2026-10-26)
- TOP-Dateiupload: verständliche Fehlertexte (Server-Limit upload_max_filesize/post_max_size, nicht beschreibbares Verzeichnis); PHP-Meldungen können die Antwort nicht mehr verderben (2026-10-26)
- TOP-Dateiupload im Adapter-Betrieb: Fehler 1452 (Fremdschlüssel auf svmembers) abgefangen; `tools/migrate_attachments_fk.php` entfernt den Fremdschlüssel dauerhaft (2026-10-26)
#### TOP 0: Titel um Beschlussfähigkeit, Zeitplan, Termine und Regularien erweitert (2026-10-31)
  - Texte der automatischen TOPs (0 und 99) an einer Stelle (`agenda_defaults.php`), gemeinsam genutzt von Anwendung und Demo-Generator – die Demo-Sitzungen entstehen damit von vornherein mit dem richtigen TOP 0

- Der automatisch angelegte TOP 0 heißt jetzt „Wahl der Sitzungsleitung und Protokollführung, Beschlussfähigkeit, Zeitplan heute, Termine, Regularien“ (`process_meetings.php`, `functions.php`). Das Protokollfeld von TOP 0 wird beim Sitzungsstart unverändert nur mit Sitzungsleitung, Protokollführung und Gästen vorbelegt: die neuen Stichworte werden nur bei Bedarf protokolliert. Bereits angelegte Sitzungen behalten ihren bisherigen TOP 0. In den Demo-Daten gibt es keine Doppelung mehr (TOP 1 heißt dort z. B. „Genehmigung der Tagesordnung“).

#### Dokumente: Dateiname ändern (2026-10-28)

- Admins können beim Bearbeiten eines Dokuments den Dateinamen ändern (`rename_document_file()`, Feld „Dateiname“ in der Bearbeitungsansicht). Die Datei wird auf dem Server umbenannt; `filename`, `filepath` und `original_filename` erhalten den neuen Namen, der auch in der Liste („📎 Name“ unter dem Titel), in der Detailansicht und als Name beim Herunterladen erscheint. Endung bleibt unverändert; Umlaute werden umschrieben, Leerzeichen zu „_“, erlaubt sind A-Z a-z 0-9 . _ - (max. 100 Zeichen). Existiert der Name schon, wird abgelehnt; bei Datenbankfehlern wird die Datei zurückbenannt. Externe Links sind ausgenommen.

#### Fix: Link zur individuellen Terminabfrage / zum Meinungsbild (2026-10-27)

- `generate_external_access_link()`: Ohne konfigurierte öffentliche URL (`svconfig.terminplanung_standalone_url` bzw. `opinion_standalone_url`) wurde der Link auf das **Wurzelverzeichnis der Domain** geraten (`https://domain/terminplanung_standalone.php`), das bei Installation in einem Unterverzeichnis auf eine falsche Seite führt. Jetzt gilt: Liegt im Wurzelverzeichnis der Domain eine gleichnamige Datei (öffentlicher Wrapper), zeigt der Link dorthin (wie zuvor); sonst auf das Verzeichnis der Sitzungsverwaltung (funktioniert für eingeloggte Mitglieder). Ein erster Zwischenstand zeigte immer auf den geschützten Bereich, wodurch Besucher als Mitglieder erkannt wurden und kein Registrierungsformular (Name, E-Mail) erhielten.
- `terminplanung_standalone.php` im öffentlichen Wrapper-Modus (`$TERMINPLANUNG_PUBLIC_MODE`): Die eigene URL (Formular-Ziele, Weitergabe-Links) stammt jetzt aus der aufgerufenen Wrapper-URL statt aus dem echten Dateipfad im geschützten Bereich; der Wrapper muss `$TERMINPLANUNG_PUBLIC_URL` nicht mehr setzen. Zuvor führten Links auf der öffentlichen Seite in den SSO-geschützten Bereich.
- `opinion_standalone.php`: im öffentlichen Wrapper-Modus (`$OPINION_PUBLIC_MODE`) wird `$OPINION_PUBLIC_URL` ebenfalls aus der aufgerufenen Wrapper-URL abgeleitet, falls der Wrapper sie nicht setzt.
- **Mitglieder auf der öffentlichen Seite:** Wer über den öffentlichen Wrapper (ohne SSO) kommt, wurde als Externer behandelt und sah das Registrierungsformular. Die Registrierungsseite bietet jetzt „Du bist Mitglied? Melde dich hier an“ mit Link auf dieselbe Seite im geschützten Bereich (SSO erkennt das Mitglied). In der Terminabfrage steht bei individuellen Umfragen zusätzlich ein Link „Für Mitglieder“.
- **Token-Link zeigte die falsche Seite:** `terminplanung_standalone.php?token=…` löste die Umfrage zwar auf, setzte aber weder `poll_id` noch `view`; Dashboard und `tab_termine.php` lesen beides aus `$_GET` und zeigten deshalb die Umfrage-Übersicht statt der gemeinten Umfrage. Der Token setzt jetzt `poll_id` und `view=poll`. Entsprechend setzt `opinion_standalone.php` `poll_id` für `tab_opinion.php`.
- Terminabfrage: Hinweis unter dem Link, wenn keine öffentliche URL hinterlegt ist (Externe brauchen die öffentliche URL des Wrappers, siehe `terminplanung_public.EXAMPLE.php`).

#### welcome.php: Funktionsliste nach Menü-Reihenfolge und Modulschaltern (2026-10-26)

- Die Funktionsliste der Demo-Startseite folgt der Reihenfolge der Tabs; eingeschaltete Bereiche stehen zuerst, per Modulschalter ausgeschaltete danach ausgegraut mit Fußnote. Neu in der Liste: MV-Beschlüsse und Hinweiskasten.

#### Drei Demo-Versionen; Antrags-TOPs ohne Modul „Anträge" (2026-10-25)

- **Demo-Versionen:** „Vollausstattung" und „Einfachausstattung" sind vorgegeben (aus `demo_data.json`, von `demo_build.php`); „aktuell" ist der zuletzt selbst gespeicherte Stand (`demo_data_aktuell.json`, geschrieben von `demo_export.php`, nicht im Repository). `demo_import.php?profil=voll|einfach|aktuell` lädt die gewählte Version und überschreibt den aktuellen Stand; im Admin-Bereich (System & Demo-Funktionen) stehen dafür drei Knöpfe. Beim Laden von „aktuell" gelten die mitgespeicherten Modulschalter.
- **TOPs ohne Modul „Anträge/Beschlüsse":** Die Kategorie „Antrag/Beschluss" wird bei neuen TOPs nicht mehr angeboten (bestehende bleiben als „Beschluss" erhalten), die Antrags-Verknüpfung und der Hinweis „Eintrag ins Beschlussbuch" werden ausgeblendet, es werden keine Anträge angelegt und keine Beschlussbuch-Einträge geschrieben. Der TOP wird wie jeder andere behandelt; Ergebnis steht im Protokoll.

#### Modulschalter und zwei Demo-Ausstattungen (2026-10-24)

- **Modulschalter** (`module_config.php`, Admin → Datenbank-Initialisierung → „Module"): Anträge/Beschlüsse, Meinungsbild, Kalender, MV-Beschlüsse, Textbearbeitung, Abwesenheiten und der Hinweiskasten am Seitenanfang sind einzeln ein- und ausschaltbar; dazu die Profile „Einfachausstattung" und „Vollausstattung". Fest enthalten bleiben Sitzungen/Tagesordnung, Protokolle, Termin finden, ToDo, Dokumente, Nachrichten und Admin.
- Ausgeschaltete Bereiche verschwinden aus dem Menü, ein direkter Aufruf (`?tab=…`, `abstimmungen.php`, `beschlussbuch.php`, `antrag_*.php`, `opinion_standalone.php`, `process_kalender.php`) wird abgewiesen. Daten bleiben erhalten. Abstimmungs- und Abwesenheitshinweise im Hinweiskasten entfallen mit ihren Bereichen.
- Gespeichert in `svconfig` (`module_<name>`, Kategorie `modules`). Fehlt ein Schlüssel, ist der Bereich eingeschaltet: bestehende Installationen (auch die Adapter-Version) ändern sich nicht.
- **Demo:** `tools/demo_import.php` fragt nach der Ausstattung (Voll oder Einfach, auch vorwählbar per `?profil=einfach`) und setzt die Modulschalter entsprechend.

#### Beschlussart im Editiermodus änderbar (2026-10-23)

- „Antrag bearbeiten": Im Editiermodus (A) ist die Beschlussart jetzt wählbar (Verfügung / Ressortbeschluss / Vorstandsbeschluss, soweit aktiviert). Vorher war das Feld schreibgeschützt, obwohl die Fehlermeldung bei Überschreiten des Betragslimits „Bitte wähle einen anderen Typ" empfahl. Die Betragsprüfung gilt für die neu gewählte Art; nach dem Speichern erscheinen die passenden Felder (z. B. 2. Abstimmende bei Ressortbeschluss).
- Die Prüfung der monatlichen Verfügungsgrenze gilt nur noch für Verfügungen; ein Wechsel zum Ressortbeschluss („sonst Ressortbeschluss") ist damit nicht mehr blockiert.

#### Fix: Antragsliste zeigt Bedenkzeit als „noch offen" (2026-10-22)

- `tab_proposals.php`: Wer Bedenkzeit gewählt hat (Votum 5), gilt in „noch offen: …" als offen (mit „Bedenkzeit bis TT.MM."), nicht mehr als abgestimmt. Zuvor stand „alle abgestimmt", obwohl die Auswertung (`auswerten_abstimmung()`) auf die Bedenkzeit wartet.

#### Fix: Abschluss-Hinweis bei Verfügungen (2026-10-21)

- `antrag_ansehen.php`: Beschlossene Anträge (VS-Nummer) zeigen oben „✓ Abgeschlossen" (bei Verfügungen: „Diese Verfügung ist beschlossen (ohne Abstimmung) und im Beschlussbuch eingetragen"). Das Beschlussdatum („Verfügt am"/„Beschlossen am") kommt bei fehlenden Stimmen aus der VS-Nummer; vorher fehlte es bei Verfügungen ganz, weil es nur aus dem letzten Votum bestimmt wurde.
- `tab_proposals.php`: Erkennung der Nummern `VS…` im Status-Hinweis korrigiert.

#### Schutz vor zu früher Auswertung von Abstimmungen (2026-10-20)

- `auswerten_abstimmung()` führt eine erzwungene Auswertung (Fristablauf) nur noch aus, wenn `b_date` gesetzt und die Abstimmungszeit tatsächlich abgelaufen ist (`b_date < heute - Abstimmungsdauer`). Jeder Aufrufer ist damit abgesichert; andernfalls wird nichts geändert und ein Hinweis ins Fehlerprotokoll geschrieben.
- `b_date` wird beim Einstellen aus dem PHP-Datum gesetzt (statt `CURDATE()` der Datenbank), damit Einstellung und Fristvergleich dieselbe Zeitzone nutzen.

#### Fix: Verfügung ohne Abstimmung, Ressortbeschluss mit den angegebenen Personen (2026-10-19)

- **Verfügung (Typ V):** „Verbindlich einstellen" (auch die automatische Einstellung) beschließt die Verfügung sofort: Der Antrag erhält eine VS-Nummer und wird ins Beschlussbuch eingetragen („Verfügung von <Name>"), es gibt keine Abstimmung mehr. Vorher wurden bis zu sechs Mitglieder mit aktiv ≥ 14 als Abstimmende eingetragen. Mail „Verfügung beschlossen"; Weiterleitung auf die Ansicht des Beschlusses.
- **Ressortbeschluss (Typ R):** Die Abstimmung wird für die beiden im Antrag angegebenen Personen (`verf1`, `verf2`) angelegt. Vorher wurden Antragsteller und FVo/FVv eingetragen, ohne Rücksicht auf die Auswahl im Antrag.
- Oberfläche: Beschriftung „Verfügung durch", angepasste Hinweise und Sicherheitsabfrage bei Verfügungen.
- Bereits laufende Abstimmungen zu Verfügungen werden unverändert wie bisher ausgewertet.
- Demo: Verfügungen sind ohne Abstimmung beschlossen (Beschlussbuch „Verfügung von …"), das frühere V-Beispiel in Abstimmung ist ein Vorstandsbeschluss.

#### Automatisch zur Abstimmung stellen nach Ablauf der Wartezeit (2026-10-18)

- **Option am Antrag:** In „Antrag bearbeiten" (Abschnitt „Nächste Schritte") gibt es für Anträge im Editiermodus (A) den Haken „Nach Ablauf der Wartezeit automatisch zur Abstimmung stellen". Die Wartezeit ist die je Antragstyp konfigurierte (Admin: `bart_*_wartezeit_tage`); eine Wartezeitverkürzung (zwei Zustimmungen) zählt ebenfalls.
- **Nur für Typen mit konfigurierter Wartezeit:** Der Haken erscheint nur, wenn für den Antragstyp eine Wartezeit eingestellt ist; der Cron ignoriert Anträge von Typen ohne Wartezeit.
- **Cron:** `auto_abstimmung_pruefen()` (neu: `antrag_auto_abstimmung.php`, aufgerufen im Pseudo-Cron und in `cron_notifications.php`) stellt solche Anträge ein, sobald Wartezeit und Pflichtangaben (Ressort, Verantwortliche/r, bei V/R die Verfügungsberechtigten) vorliegen; sonst bleibt der Antrag unverändert. Es gelten dieselben Regeln, Abstimmende und Mails wie bei „Verbindlich einstellen" (gemeinsame Funktion `antrag_zur_abstimmung_stellen()`); der Vorgang wird protokolliert (`Antrag-Auto-Finalisieren`). Schlägt eine Einstellung fehl, wird der Haken entfernt und der Fehler geloggt.
- **Demo:** Beispiel-Antrag (laufende Nummer `77`) mit gesetztem Haken. Der Kreislauf (A wartet, wird vom Cron zu B, nach 2 Tagen zurück auf A mit neuer Nummer) wird von `update_demo_dates.php` aufrechterhalten und ist nur aktiv, wenn für Typ B eine Wartezeit konfiguriert ist.
- **Datenbank:** neue Spalte `auto_abstimmung TINYINT(1) NOT NULL DEFAULT 0` in der Anträge-Tabelle. Neuinstallation/`init-db.php` legt sie an; für laufende Installationen `tools/migrate_auto_abstimmung.php` (`?dry=1` = Trockenlauf). Ohne die Spalte ist das Feature inaktiv (kein Haken sichtbar, Cron ohne Wirkung).

#### Sicherheit für laufende Installationen (2026-10-17)

- **Fix `audit_pdo.php`:** `lastInsertId()` lieferte nach jedem Schreibzugriff die ID des Audit-Eintrags statt des eigentlichen Datensatzes; die ID wird jetzt vor dem Log-Eintrag gesichert.
- `audit_loader.php`: lädt das Audit-Logging nur ab PHP 8.0 und fällt sonst auf normales PDO zurück (`sv_new_pdo()`); fehlt `svaudit_log`, schaltet sich das Logging still ab.
- `tools/migrate_neue_tabellen.php`: legt ausschließlich die neuen Tabellen an (`svaudit_log`, `svevents`, `svevents_participants`, `svvote_reminders`); `?dry=1` zeigt nur an. Für laufende Installationen statt `init-db.php`.
- Audit-Log: auch `antrag_neu.php`, `ajax_feedback.php`, `mark_notification_read.php`, `mark_all_notifications_read.php` und `meine_benachrichtigungen.php` nutzen jetzt `sv_new_pdo()` (Anlegen von Anträgen, Feedback, Benachrichtigungs-Einstellungen werden protokolliert).
- Audit-Log: Einträge älter als 180 Tage werden vom Pseudo-Cron gelöscht.
- Abstimmungs-Erinnerung: kein Versand und keine Markierung bei `MAIL_ENABLED=false` oder ohne absolute `meeting_system_url`; fehlgeschlagene Mails werden nicht im Minutentakt wiederholt; Datenbankfehler führen nie zu Seitenfehlern.
- Demo-Werkzeuge (`demo_import.php`, `update_demo_dates.php`) sind bei `MEMBER_SOURCE='berechtigte'` gesperrt und verändern nie echte Daten.
- Hinweise im Kalender und Admin-Tab verweisen auf `tools/migrate_neue_tabellen.php`.

#### Fix: init-db.php vollständig, Beschlussbuch zwei Jahre (2026-10-16)

- `tools/init-db.php`: Fehlende Spalten werden nachgezogen (`svpolls.target_type/access_token` inkl. Token-Trigger, `svdocuments.external_url`, `svagenda_items.referent_member_id`, `external_participant_id` in `svpoll_responses`/`svopinion_responses` mit NULL-fähiger `member_id`). Idempotent.
- `tools/init-db.php`: System-Konfiguration (Aktiv-Level, `bart_*`, Abstimmungsregeln u. a.) wird jetzt pro Schlüssel ergänzt statt nur bei leerer Tabelle; vorhandene Werte bleiben unverändert.
- `beschlussbuch.php`: Standard-Zeitraum umfasst das Vorjahr und das laufende Jahr.

#### Demo-Daten-Generator, Datenschutz und tägliche Datumsfortschreibung (2026-10-16)

- `tools/demo_build.php`: Neuer deterministischer Generator (CLI und Browser), der `tools/demo_data.json` aus frei erfundenen Daten erzeugt – Mitglieder aller Rollen (Passwort `test123`, nur `@example.com`), Sitzungen in allen Status, TOPs, Protokolle, ToDos, Abwesenheiten mit Vertretung, Terminumfragen, Meinungsbilder, Dokumente, Texte, Anträge in allen Phasen (A/B/VS/X/Z), Kalender, Benachrichtigungen und alle Admin-Einstellungen (`svconfig`, Ressorts); `demo.php` ruft den Builder auf (ersetzt den alten Mini-Generator)
- `tools/demo_common.php`: Gemeinsame Liste (`DEMO_EXCLUDED_TABLES`) der Tabellen, die nie exportiert/importiert und beim Import geleert werden: `svmail_queue`, `svmail_notifications`, `svpush_subscriptions`, `svexternal_access_log`, `svaudit_log`, `svadmin_log`, `svdocument_downloads`, `svvote_reminders`, `svcollab_text_locks`, `protokoll`
- `tools/demo_export.php`: nutzt die gemeinsame Ausschlussliste, bereinigt Token-Spalten, exportiert `feedback`, schreibt `demo_anchor_date` und warnt bei Mailadressen außerhalb von example.com/.org/.net
- `tools/demo_import.php`: ignoriert Datenschutz-Tabellen, verwirft unbekannte Spalten (Schema-Abweichungen), bildet `TABLE_*` ab und leitet `berechtigte` aus `svmembers` ab (nur Standalone), damit Anträge, Terminplanung und Meinungsbild im Demo funktionieren
- `tools/demo_analyze.php`: Feature-Matrix, Datenschutz-Prüfung, Erinnerungs-Antrag und Rollen-Zuordnung (auch per CLI: `php tools/demo_analyze.php`)
- `tools/update_demo_dates.php`: Tagesaktualisierung über `svconfig.demo_anchor_date` (einmal pro Tag, atomar) – verschiebt Sitzungen, ToDos (Fälligkeit), Abwesenheiten, Benachrichtigungen u. a. relativ zu heute; der Erinnerungs-Antrag `B26010101` steht immer auf `b_date = heute − Abstimmungsdauer` (24h-Erinnerung, mindestens eine Stimme fehlt, `svvote_reminders` wird geleert), alle anderen B-Anträge behalten jüngere `b_date`-Werte
- Rollen-Mapping `svmembers` ↔ `berechtigte` (aktiv/Funktion) in `docs/PERMISSIONS.md` dokumentiert
- `index.php`: Datumsaktualisierung im Demo-Modus läuft jetzt vor dem Pseudo-Cron; `welcome.php`/`login.php`: Demo-Benutzerliste und Login-Hinweis an den neuen Demo-Stand angepasst
- `tab_vertretung.php`: Undefinierte Variable `$available_members` im Bearbeiten-Dialog korrigiert (PHP-Warnung)

#### Generelles Audit-Log aller DB-Schreibzugriffe (2026-10-15)

- `audit_pdo.php`: `AuditPDO` (erweitert `PDO`) und `AuditStatement` (über `PDO::ATTR_STATEMENT_CLASS`) protokollieren transparent jedes `INSERT`, `UPDATE`, `DELETE` und `REPLACE` (auch direkte `exec()`-Aufrufe) in der Tabelle `svaudit_log`
  - Gespeichert werden Zeitpunkt, Mitglied (`$_SESSION['member_id']`, `NULL` bei Cron/extern), IP, aufrufendes Skript, Aktion, Tabelle, betroffene Zeilen und die SQL-Abfrage mit eingesetzten Parameterwerten (max. 2000 Zeichen, lange Werte werden auf 300 Zeichen gekürzt)
  - Fehler beim Schreiben des Audit-Logs unterbrechen nie die eigentliche Aktion
- `config.example.php`: Lädt `audit_pdo.php` (falls vorhanden) und erzeugt `$pdo` als `AuditPDO`, sonst als normales `PDO`
- `tools/init-db.php`: Legt die Tabelle `svaudit_log` an
- `tab_admin.php`: Neuer Abschnitt "Datenbank-Protokoll (Audit-Log)" im Admin-Tab mit Filtern und SQL-Anzeige per Modal-Dialog; Hinweis, falls die Tabelle noch fehlt
- `docs/audit-logging.md`: Neuer Abschnitt zum Datenbank-Audit-Log (`svaudit_log`), klare Abgrenzung zum Aktions-Protokoll (`protokoll`)

#### Kalender-Modul (2026-10-15)

- Neuer Tab "Kalender" (`tab_kalender.php`, `process_kalender.php`), für alle eingeloggten Mitglieder sichtbar
- Terminliste für die nächsten 90 Tage, gruppiert nach Monat; Sitzungen aus `svmeetings` erscheinen automatisch
- Wiederkehrende Termine (wöchentlich, 14-tägig, monatlich, jährlich) werden dynamisch expandiert
- Ereignistypen: Sitzung, Treffen, Abwesenheit, Frist, Sonstiges
- Sichtbarkeit (`target_type`): alle, Rollen (nur Admins; vorstand/gf/assistenz) oder Auswahlliste (Häkchen, Teilnehmer nachträglich änderbar). Der Ersteller ist nicht automatisch Teilnehmer, sieht seine eigenen Termine aber immer
- Rolle `mitglied` darf nur lesen; alle anderen Rollen dürfen Termine anlegen. Bearbeiten/Löschen nur Ersteller oder Admin (Soft-Delete: `status = 'deleted'`)
- Offene Abstimmungen erscheinen für jedes Mitglied, das noch nicht abgestimmt hat, dynamisch als "Frist" (Link zu `abstimmungen.php`); diese Einträge werden nicht gespeichert
- Neue Tabellen `svevents` und `svevents_participants` in `tools/init-db.php`; fehlen sie, zeigt der Tab einen Hinweis auf `tools/init-db.php`
- Siehe `docs/KALENDER.md`

#### Abstimmungs-Erinnerung (2026-10-15)

- `voting_reminder.php`: `send_voting_deadline_reminders()` verschickt ca. 24 Stunden vor Ende der Abstimmung eine Erinnerungs-E-Mail an alle Abstimmberechtigten, die noch nicht abgestimmt haben (Antrag, Link zu `abstimmungen.php`, Hinweis auf "kein Votum" im Beschlussbuch)
  - Nicht abschaltbar; je Antrag und Mitglied nur einmal (Tabelle `svvote_reminders`, wird automatisch angelegt)
  - Aufruf aus `pseudo_cron.php` und `cron_notifications.php`
- `get_open_votings()` liefert offene Abstimmungen mit Frist und fehlenden Stimmen (auch für die Kalender-Fristen)

#### Benachrichtigungskachel: Begrüßung und VTool-Freigaben (2026-10-15)

- `module_notifications.php`: Kachel (sobald Meldungen vorliegen) beginnt mit "Hallo <Vorname>!"
- Abschnitt "offene Zahlungsfreigaben im VTool" (Anzahl der Datensätze, in denen das Mitglied in f1-f6 steht und das zugehörige vf1-vf6 noch nicht F/X/N ist) mit Link zu `https://aktive.mensa.de/vorstand/vtool.php?steuer=9`; wird nur angezeigt, wenn die Tabelle `freigabe` existiert

### Changed (Geändert)

#### Abstimmungsdauer und Auswertung (2026-10-15)

- Die Abstimmung läuft die vollen N Tage (`svconfig`-Schlüssel `bart_B_abstimmung_tage`, Standard 7): Letzter Abstimmungstag ist `b_date` + N Tage (bis 24:00 Uhr). Die automatische Auswertung (`auswerten_abstimmung()` mit `force`) erfolgt erst am Tag danach (Bedingung `b_date < heute - N`) in `pseudo_cron.php` bzw. `cron_notifications.php`
- Berichtigung zum Eintrag vom 2026-09-16: Anträge ohne `b_date` werden nicht mehr anhand des Datums in `antrnr` ausgewertet, sondern von der automatischen Auswertung übersprungen
- Abstimmungs-Mail (`nm_event_antrag_abstimmung`) nennt jetzt den letzten Abstimmungstag

#### Mail "Neuer Antrag" und "Antrag geändert" (2026-10-15)

- "Neuer Antrag" wird nicht mehr beim Anlegen (`antrag_neu.php`) verschickt, sondern beim ersten Speichern mit Titel in `antrag_bearbeiten.php`; jedes weitere Speichern löst "Antrag geändert" aus
- "Antrag geändert"-Mail führt Abstimmberechtigte eines B-Antrags direkt zu `abstimmungen.php`

#### Antragsverwaltung (2026-10-15)

- `tab_proposals.php`: "In Abstimmung seit" zeigt `b_date` (nicht mehr das Datum der Antragstellung)
- Abstimmberechtigte (VName1-6) sehen bei B-Anträgen den Button "Ansehen und Abstimmen" mit Link zu `abstimmungen.php`; abgegebene Voten können angesehen, aber nicht mehr geändert werden

### Fixed (Behoben)

#### Diverse Korrekturen (2026-10-15)

- MTool-Modus: `process_opinion.php` verwendet das per `mtool_mnr` übergebene Mitglied als Ersteller des Meinungsbilds statt des angemeldeten Admins
- `berechtigte_editor.php`: Listenansicht hat einen Zurück-Link zu `index.php?tab=admin`
- Session-Handling in eigenständigen Prozessoren (z.B. `process_kalender.php`): `session_config.php` muss vor `session_start()` geladen werden

### Fixed (Behoben)

#### Antrag-Finalisierung erzeugte X- statt B-Präfix (2026-09-16)

**Ursache:** `pseudo_cron.php` verwendete das Erstellungsdatum aus dem `antrnr`-String (YYMMDD) als Startpunkt für die Abstimmungsfrist. Ein Antrag, der 7 Tage nach Erstellung finalisiert wurde, galt bei der nächsten Cron-Ausführung sofort als abgelaufen (0 Stimmen → X-Präfix).

**Behoben in:**
- Neue Spalte `b_date DATE NULL` in der `antraege`-Tabelle: Wird beim A→B-Umbenennen (Finalisierung) auf `CURDATE()` gesetzt
- `antrag_bearbeiten.php` (`finalisiereAntrag()`): Setzt `b_date = CURDATE()` beim Umbenennen
- `pseudo_cron.php`: Nutzt jetzt `b_date` als Fristbeginn; Anträge ohne `b_date` (Altdaten) verwenden weiterhin das Datum aus `antrnr`
- `tools/init-db.php`: Migration für `b_date`-Spalte (wird beim Aufruf automatisch ergänzt)

#### Finalize-Button: Aktion fehlte nach Deaktivierung (2026-09-16)

- `antrag_bearbeiten.php`: "Verbindlich einstellen"-Button von `type="submit"` auf `type="button"` umgestellt
- Hintergrund: Browser senden den `name/value` von deaktivierten Submit-Buttons nicht mit — der `action=finalize`-Wert fehlte im POST, wenn der Button nach Klick gesperrt wurde
- Lösung: JavaScript erzeugt ein verstecktes `<input name="action" value="finalize">` und ruft `form.submit()` auf; der Button wird dann optisch deaktiviert

#### Server-seitige Prüfung in verwerfenAntrag() (2026-09-16)

- `antrag_bearbeiten.php`: `verwerfenAntrag()` prüft nun serverseitig, dass der Antrag das A-Präfix hat
- Verhindert das versehentliche Zurückziehen von B-Anträgen (zur Abstimmung stehend) durch direkte POST-Anfragen

#### fin-Betrag fehlte in beschluesse.fintext (2026-09-16)

- `voting_helper.php` (`beschluss_annehmen()`): Kombiniert jetzt `fin` und `fintext` aus der `antraege`-Tabelle:
  - Betrag + Text: `"1.234,56 Euro – Beschreibung"`
  - Nur Betrag: `"1.234,56 Euro"`
  - Nur Text / kein Betrag: unverändert wie bisher
- Vorher wurde `fin` (Geldwert) ignoriert, wenn `fintext` leer war

### Changed (Geändert)

#### Löschbereich in Antrag-Bearbeitungsseite (2026-09-16)

- `antrag_bearbeiten.php`: "Gefahrenbereich"-Box von rot auf bernsteinfarben/gelb umgestaltet (weniger alarmierend)
- Doppelter gelber Hinweis-Kasten über der Löschzone entfernt

### Added (Neu)

#### SCANS_DIR-Konstante für Upload-Verzeichnis (2026-09-16)

- `config.example.php`: Neue Konstante `SCANS_DIR` definiert das Verzeichnis für Antragsunterlagen
  - Neuinstallation: `__DIR__ . '/Scans/'` (Scans/ innerhalb Sitzungsverwaltung)
  - Altsystem/Legacy: `__DIR__ . '/../Scans/'` (eine Ebene höher, für Kompatibilität)
- `antrag_bearbeiten.php`, `process_agenda.php`: Nutzen jetzt `SCANS_DIR` statt hartkodierter Pfade
- `download_scan.php`: Lädt `SCANS_DIR` aus `config.php`

### Changed (Geändert)

#### Verzeichnisstruktur bereinigt (2026-09-17)

Produktivskripte liegen jetzt ausschließlich im Root. Wartungs- und Diagnose-Skripte sind in `tools/` zentralisiert.

**Verschoben: `includes/` → Root**
- `includes/antragstypen_helper.php` → `antragstypen_helper.php`
- `includes/voting_helper.php` → `voting_helper.php`
- `includes/`-Verzeichnis gelöscht

**Gelöscht: `deprecated/`**
- `ajax_get_protocol.php`, `ajax_meeting_actions.php` nicht mehr referenziert

**In `tools/` zentralisiert (waren im Root):**
- `init-db.php`, `fix_missing_beschluesse.php`, `diagnose_antraege.php`
- `apply_meeting_decisions_migration.php`, `install_documents.php`, `debug_post_comments.php`
- `run_init_demo_config.php`, `check_documents.php`
- `test_http_auth.php`, `test_mail_system.php`, `test_session_info.php`, `test_sso.php`

**`migrations/` → `tools/`** (alle SQL- und PHP-Migrationsdateien)

**Gelöscht: `sql/`** (veraltete SQL-Dateien: `add_verfuegung_monatslimit.sql`, `create_feedback_table.sql`, `create_members_view.sql.DEPRECATED`)

**require_once-Pfade** in allen verschobenen Skripten aktualisiert (`require_once 'config.php'` → `require_once __DIR__ . '/../config.php'`).

---

### Added (Neu)

#### E-Mail-Benachrichtigungssystem – Erweiterungen (2026-09-13)

**Datei `notification_mailer.php`:**
- **Vertraulichkeitsfilter**: Nachrichten zu vertraulichen TOPs (`svagenda_items.is_confidential = 1`) und internen Anträgen (`int_ext = 'i'`) werden nur an Mitglieder mit `is_confidential = 1` zugestellt. Alle `nm_event_*`-Funktionen haben dafür den optionalen Parameter `$is_confidential = false` erhalten. Im Callback: `if ($is_confidential && !($m['is_confidential'] ?? 0)) return null;`
- **Neue Hilfsfunktion `nm_deep_url($pdo, $path)`**: Erzeugt Deep-Links für E-Mails als `login.php?redirect=<Ziel>`. Nicht eingeloggte Empfänger landen nach dem Login direkt auf dem referenzierten Vorgang. Bereits eingeloggte User werden von `login.php` sofort weitergeleitet. Betrifft alle 7 Event-Funktionen: `antrag_neu`, `antrag_geaendert`, `antrag_hinweis`, `antrag_abstimmung`, `antrag_beschlossen`, `top_neu`, `top_kommentar`, `todo_zugewiesen`.
- **Abbestell-Link**: Footer-Link führt nun via `login.php?redirect=meine_benachrichtigungen.php` zu den Benachrichtigungseinstellungen statt zur Startseite.

**Datei `process_agenda.php`:**
- `add_comment_preparation`-Handler löst nun `nm_event_top_kommentar` aus (war bisher nicht implementiert; die anderen drei Kommentar-Handler hatten die Benachrichtigung bereits).

#### Abwesenheiten-Verwaltung – Admin-Erweiterungen (2026-09-13)

- **Admin: Liste neueste zuerst** (`process_admin.php`): `get_absences_with_names()` wird mit `array_reverse()` umgekehrt, sodass die neueste Abwesenheit oben erscheint.
- **Admin: "Alle vergangenen löschen"-Button** (`tab_admin.php`, `process_absences.php`): Schaltfläche mit Bestätigungsdialog über der Abwesenheitsliste; löscht alle `svabsences`-Einträge mit `end_date < CURDATE()`. Nur für Admins (`is_admin`). Erfolgs-/Fehlermeldung via `?msg=past_absences_deleted`.
- **Admin: `process_absences.php` auch für `tab=admin`** (`index.php`): Die Abwesenheitsverarbeitung wird nun auch geladen, wenn die aktive Seite `admin` ist (vorher: nur `meetings` und `vertretung`).

### Fixed (Behoben)

#### Doppelte Abwesenheitsanzeige in Übersichtskachel (2026-09-13)

**Ursache**: PHP-Referenzfehler nach `foreach ($array as &$var)`. Nach der Schleife zeigt `$var` noch auf das letzte Array-Element. Wenn anschließend `array_slice()` eine Kopie anfertigt und ein zweites `foreach` denselben Variablennamen verwendet, werden die referenzierten Slots bei jeder Iteration überschrieben, sodass das letzte Element in der Kachel doppelt erscheint.

**Behoben in:**
- `module_notifications.php`: `unset($abs)` nach dem `foreach ($all_absences as &$abs)` für das `is_current`-Flag
- `functions.php` (`get_absences_with_names`): `unset($absence)` nach dem Namens-Auflösungs-Foreach

#### `render_user_notifications()` unterdrückte alle Benachrichtigungen bei `hide_absences` (2026-09-13)

- `module_notifications.php`: Das frühe `return` bei `hide_absences = true` brach die Funktion ab, bevor die gesammelten Benachrichtigungen (Todos, Termine, Abstimmungen …) ausgegeben wurden. Ersetzt durch einen konditionalen Block `if (empty($options['hide_absences'])) { ... }` um nur den Abwesenheiten-Abschnitt zu überspringen.

#### Admin konnte Abwesenheit einer anderen Person nicht speichern (2026-09-09)

- `index.php`: `process_absences.php` wurde nur bei `tab=meetings` und `tab=vertretung` geladen, nicht bei `tab=admin`. Daher wurden Admin-Speicherungen auf der Admin-Seite ohne Verarbeitung weitergeleitet. Behoben durch Ergänzung von `|| $active_tab === 'admin'` in der Routing-Bedingung.

#### Antrag bearbeiten: Seitentitel ohne Antragstitel (2026-09-13)

- `antrag_bearbeiten.php`: `<h1>`-Überschrift zeigt nun den Antragstitel: „Antrag bearbeiten: [Titel]".

#### MTool-Integration & Listenbereinigung für Meinungsbilder und Terminplanung (2026-08-28)

**Meinungsbilder – MTool-Integration:**
- `opinion_standalone.php` als `require_once` aus MTool aufrufbar: erkennt `$MNr`, baut HTML-Wrapper und lädt `tab_opinion.php`
- Fix: Früher `exit()` in Public-Polls-Listing übersprang den MTool-Block wenn keine `poll_id`/`token` in der URL war (`!isset($MNr)` Guard)
- `$OPINION_PUBLIC_URL` wird nur gesetzt wenn nicht bereits vom Aufrufer definiert; explizit in `$GLOBALS` geschrieben für Funktions-Scope-Kompatibilität
- Session-Fallback `$_SESSION['opinion_mtool_share_url']` in `process_opinion.php` für korrekte Redirects
- `_opinion_url()` für externen Teilnehmer-Pfad (standalone ohne `tab_opinion.php`) definiert

**Für mich ausblenden – Meinungsbilder:**
- Jeder eingeloggte Nutzer kann Umfragen individuell ausblenden ("👁 Für mich ausblenden")
- Ausgeblendete Umfragen erscheinen in zugeklapptem Bereich "Für mich ausgeblendet (n)" mit Ergebnis-Link
- "↩ Wieder einblenden" macht die Ausblendung rückgängig
- Neue Tabelle `svopinion_user_hidden` (wird automatisch angelegt, auch in `init-db.php`)
- Neue POST-Aktionen `hide_poll` und `unhide_poll` in `process_opinion.php`

**Für mich ausblenden – Terminplanung:**
- Identische Funktion für Terminumfragen
- Neue Tabelle `svtermine_user_hidden` (wird automatisch angelegt, auch in `init-db.php`)
- Neue POST-Aktionen `hide_poll` und `unhide_poll` in `process_termine.php`

**Pflicht-Löschdatum beim Erstellen (Meinungsbilder):**
- Datumsfeld "Automatisch löschen am" ersetzt die Tages-Eingabe (Pflichtfeld, Default: heute +90 Tage, min: morgen)
- Lazy-Deletion: `get_all_opinion_polls()` setzt abgelaufene Umfragen automatisch auf `deleted`
- `ends_at` wird beim Erstellen jetzt korrekt gesetzt

#### Aktions-Protokollierung / Audit-Log (2026-08-13)

Vollständige Aktions-Protokollierung aller user-verursachten Datenbankänderungen.

- **Neue Datei `protokoll_helper.php`** mit zwei Funktionen:
  - `get_protokoll_user($current_user)` → `[$mnr, $kurz]` – ermittelt Mitgliedsnummer und Kurzname des eingeloggten Users (SSO-Session oder DB)
  - `protokoll($pdo, $mnr, $kurz, $was, $string, $filter=3)` – schreibt einen Eintrag in die Tabelle `protokoll`; `$filter`-Wert steuert Deduplizierung (0=tägl., 1=tägl., 2=stündl., 3=immer)
- **Neue Tabelle `protokoll`** in `init-db.php` (Schema: `MNr`, `KurzN`, `zeit`, `was`, `string` – kompatibel mit Altformat)
- **Monatsarchivierung** in `pseudo_cron.php`: Beim ersten Seitenaufruf eines neuen Monats wird `protokoll` → `YYYYMMprotokoll` kopiert und anschließend truncated; svconfig-Schlüssel `protokoll_last_archive` speichert den zuletzt archivierten Monat
- **~55 `protokoll()`-Aufrufe** in 8 Dateien instrumentiert:
  - `antrag_neu.php`: Antrag-Neu
  - `antrag_bearbeiten.php`: Antrag-Speichern, Antrag-Finalisieren, Antrag-Verwerfen, WZV-beantragt, WZV-Zustimmung
  - `abstimmungen.php`: Votum-Speichern, Votum-Bemerkungen, Abstimmung-Hinweis, Antrag-Zurueckziehen, Antrag-Kopie-Neu
  - `process_meetings.php`: Sitzung-Erstellen, -Bearbeiten, -Loeschen, -Starten, -Duplizieren
  - `process_agenda.php`: ~38 Labels (TOP-Neu, TOP-Bearbeiten, TOP-Loeschen, TOP-Verschieben, TOP-Wiedervorlage, Kommentar-*, Protokoll-*, Sitzung-*, Abstimmung-*, Stimme, TODO-*, Anwesenheit u. a.)
  - `process_todos.php`: TODO-Erstellen, TODO-Status, TODO-Zurueckziehen
  - `process_protocol.php`: Protokoll-Speichern

**Neue Dokumentation:** `docs/audit-logging.md`

### Changed (Geändert)

#### Monatssumme-Limit konfigurierbar (2026-08-13)

- `berechneMonatssumme()` in `antrag_bearbeiten.php` erhält `$v_limit` jetzt aus der svconfig-Tabelle statt als hartkodierte Konstante
- Konfigurationsschlüssel: `bart_V_betrag_limit` (Typ: number, Gruppe: antragstypen, Standardwert: 500)

#### Textformatierung in Antragsansicht (2026-08-13)

- **Neue Hilfsfunktion `format_antrag_text()`** in `includes/voting_helper.php`: normiert Zeilenenden, wandelt Doppelleerzeilen in `<p>`-Tags und Einzelzeilenumbrüche in `<br>`-Tags um
- **`render_hinweis_text()` überarbeitet**: unterstützt gemischtes DB-Format (altes `<br>`-Trenner und neues `\n---\n`-Trenner), strippt führende `<br>`, erkennt beide Datumsformate
- **CSS**: `white-space: pre-wrap` aus `.acc-content` entfernt (erzeugte doppelte Zeilenumbrüche)
- Betroffen: `antrag_ansehen.php`, `includes/voting_helper.php`

#### SSO-Fixes für opinion_standalone.php (2026-08-13)

- SSO-Auto-Login nach Session-Start eingebaut (lädt `config_adapter.php`, ruft `get_sso_membership_number()`)
- Standalone-URL jetzt über svconfig konfigurierbar: Schlüssel `opinion_standalone_url`

#### Konfigurierbare externe URLs für Standalone-Seiten (2026-08-13)

- **Neue svconfig-Schlüssel** `opinion_standalone_url` und `terminplanung_standalone_url` für konfigurierbare öffentliche URLs der Standalone-Seiten
- `generate_external_access_link()` in `external_participants_functions.php` prüft zuerst die svconfig-Einträge, fällt auf `BASE_URL` zurück
- Admin-UI (`tab_admin_init.php`): korrekter Placeholder-Text für URL-Felder
- Initialisierung in `init-db.php` und `tab_admin_init.php`

#### Upload-Verzeichnis für Antragsunterlagen (2026-08-13)

- Upload-Verzeichnis in `antrag_bearbeiten.php` und `process_agenda.php` von `uploads/antraege/` auf `Scans/` geändert
- DB-Format der Dateipfade (`Scans/filename`) kompatibel mit Altprogramm-Dateien

#### SSO Session-Timeout UX-Verbesserungen (2026-08-13)

- `index.php`: Fehlermeldung bei abgelaufenem SSO-Token jetzt "Anmeldung abgelaufen" statt "Bitte Zugriff verifizieren"
- VTool-Button erhält `target="_top"` für korrekte Navigation in iframe-Umgebungen
- `login.php`: Leitet im SSO-Modus automatisch zu `index.php` weiter (mit SSO-Auto-Login-Versuch)

#### external_participant_register.php im SSO-Modus (2026-08-13)

- Mitgliedsnummer-Sektion wird im SSO-Modus ausgeblendet (kein separates Login-Formular im SSO-Kontext sinnvoll)

---

### Changed (Geändert)

#### Migration zu reiner Adapter-Architektur (2026-05-27)
- **VIEW-System vollständig entfernt** - Keine "magischen" VIEWs mehr
- **Alle Member-Zugriffe über Adapter-Funktionen** - Expliziter, nachvollziehbarer Code
- **7 verbleibende SQL-JOINs gefixed** - Konvertiert zu Adapter-Calls
- **Gründe:** Bessere Wartbarkeit, Klarheit für künftige Admins, kein verstecktes VIEW-System

**Betroffene Dateien:**
- process_meetings.php - Name-Lookups über `get_member_by_id()`
- tab_agenda_display_protocol_ready.php - Kommentare ohne JOINs
- tab_agenda_display_ended.php - Kommentare ohne JOINs  
- functions_collab_text.php - Leadership-Members über `get_all_members()`
- tab_admin.php - Poll-Creator über Adapter
- external_participant_register.php - Vereinfachte Membership-Check
- debug_post_comments.php - Debug-Queries über Adapter
- member_functions.php - `ensure_svmembers_view()` entfernt
- functions.php - VIEW-Call entfernt
- sql/create_members_view.sql - Als DEPRECATED markiert

**Vorteile:**
- ✅ Kein verstecktes VIEW-System mehr
- ✅ Explizite Adapter-Calls statt "Magie"
- ✅ Einfacher zu debuggen für künftige Admins
- ✅ Konsistent: Überall gleiche Adapter-Funktionen

### Added (Neu)

#### 📋 Vollständiges Antrags- und Beschluss-System (2026-05-20 bis 2026-05-22)
**Ein komplettes Workflow-System für Anträge und Vorstandsbeschlüsse mit VTool-Integration**

##### Kernfunktionen:
- **Automatische Antragsnummern-Vergabe**: 
  - Format: `A + YYMMDD + lfd. Nr.` (z.B. A26051401)
  - Bis zu 99 Anträge pro Tag
  - Verschiedene Präfixe: A (Antrag), B (Vorstandsbeschluss), VS (Beschlossen)
  
- **Antragsverwaltung** (`tab_proposals.php`):
  - Übersicht aller offenen Anträge
  - Filter nach Status, Präfix, Antragstyp
  - Volltextsuche (Nummer, Titel, Beschluss)
  - Mobile-responsive Design
  
- **Beschlussbuch** (`beschlussbuch.php`):
  - Alle beschlossenen Anträge (VS-Präfix)
  - Suchfunktion mit Highlighting
  - URL-Erkennung in Texten
  - Dark Mode Support
  
- **Vollständiges Antragsformular**:
  - **Stammdaten**: Ressort, Verantwortlicher, Verein/Stiftung, Sichtbarkeit
  - **Antrag**: Titel, Beschlusstext, Begründung, Betrag
  - **Auswirkungen**: Finanziell, Personell, Sachlich
  - **Angebote/Unterlagen**: Bis zu 4 Datei-Uploads mit Beschreibung
  - **Vereinfachte Freigabe**: Sofort-Überweisung, Vorprüfung
  - **Bemerkungen**: Hinweise mit Zeitstempel
  
- **Konfigurierbare Antragstypen**:
  - V (Vorlage), R (Ressort), B (Vorstandsbeschluss)
  - Individuelle Voting-Regeln pro Typ
  - Betragsgrenzwerte konfigurierbar
  - Verwaltung über Admin-Bereich
  
- **Berechtigungssystem**:
  - Basierend auf `aktiv`-Level aus VTool berechtigte-Tabelle
  - Level 18+: Interne Anträge sichtbar
  - Level 19+: Admin-Funktionen (permanentes Löschen)
  - Funktionsbasiert: VA (Vorstandsassistenz) hat erweiterte Rechte
  
- **Integration mit Meetings**:
  - Anträge direkt aus TOPs erstellen
  - Kategorie "Antrag/Beschluss" beim TOP-Anlegen
  - Vollständiges Formular in der Sitzungsvorbereitung
  - Automatische Verknüpfung mit Tagesordnung
  - Meeting-ID wird im Antrag gespeichert
  
- **Voting/Abstimmungs-Integration**:
  - Direkte Abstimmung über Anträge in Sitzungen
  - Integration mit `beschluesse`-Tabelle
  - ANGENOMMEN/ABGELEHNT-Status
  - Automatische Überführung in Beschlussbuch bei Annahme
  - Protokoll-Formatierung für Abstimmungsergebnisse
  
- **Workflow-Features**:
  - Antrag duplizieren (mit allen Daten)
  - Wiedervorlage zu anderen Sitzungen
  - Wartezeit-Anzeige (Expedite-Verfahren)
  - Originalantrag-Referenz bei Duplikaten
  - Permanentes Löschen nur für X/Z-Präfixe

##### Technische Details:
- **Neue Tabellen**: `svantraege`, `svbeschluesse` (optional), `svressorts`, `svconfig`, `antragstypen_config`, `aktiv_level_config`
- **VTool-Integration**: Nutzt optional existierende VTool-Tabellen (`antraege`, `beschluesse`)
- **Konstanten**: `TABLE_ANTRAEGE`, `TABLE_BESCHLUESSE` für flexible Tabellenzuordnung
- **Helper**: `antragstypen_helper.php` für Konfigurationsverwaltung

##### Neue Dateien:
- `antrag_neu.php` - Neuen Antrag erstellen
- `antrag_bearbeiten.php` - Antrag bearbeiten (63KB)
- `antrag_ansehen.php` - Antrag ansehen
- `tab_proposals.php` - Antragsverwaltung-Tab
- `beschlussbuch.php` - Beschlussbuch (VS-Anträge)
- `includes/antragstypen_helper.php` - Konfigurationsfunktionen
- `apply_meeting_decisions_migration.php` - Migrations-Tool

##### UI-Features:
- **Dark Mode**: Vollständige Unterstützung auf allen Antragsseiten
- **Mobile-optimiert**: Responsive Design für Smartphones/Tablets
- **URL-Erkennung**: Automatisch klickbare Links in Texten
- **Syntax-Highlighting**: Suchbegriffe werden hervorgehoben
- **Accordion-Views**: Platzsparende Darstellung langer Inhalte

#### Wiedervorlage-System für TOPs (2026-05-26)
- **TOP-Verschiebung mit Antragsverfolgung**: TOPs können zu künftigen Sitzungen verschoben werden
- Automatische Übertragung verknüpfter Anträge (antrnr) beim Verschieben
- Meeting-Zuweisung wird in der Antrags-Datenbank aktualisiert
- Dokumentation in beiden Sitzungen (Quell- und Ziel-Meeting)
- Nur für Einladende, Protokollant und Sitzungsleiter verfügbar
- Nicht verfügbar für System-TOPs (0, 99)

#### Optimierte Abwesenheiten-Anzeige (2026-05-26)
- **Intelligente Limitierung**: Zeigt die nächsten 4 Abwesenheiten statt alle
- **Kollapsible "weitere..." Sektion**: Bei mehr als 4 Einträgen wird Rest ausklappbar angezeigt
- **Dynamischer Link-Text**: 
  - "Details" bei 4 oder weniger Einträgen
  - "weitere..." bei mehr als 4 Einträgen
- **Responsive Layout**: Optimierte Darstellung auf mobilen Geräten
- **Farbkodierung**: Aktuelle Abwesenheiten in Rot hervorgehoben
- Anwendung in:
  - Benachrichtigungsbox (gelbe Infobox)
  - Sitzungsvorbereitung
  - Teilnehmerverwaltung

#### Verbessertes Voting-System (2026-05-25/26)
- **Frage-Feld für Abstimmungen**: Neue Spalte `voting_question` für Abstimmungen ohne Antrags-Bezug
- **Meinungsbild vs. Beschlussabstimmung**: 
  - ANGENOMMEN/ABGELEHNT nur bei Antrags-Abstimmungen
  - Meinungsbilder zeigen nur Voting-Frage und Ergebnisse
- **Kompaktere Darstellung**: 
  - Geschlossene Abstimmungen nehmen weniger Platz ein
  - Optimierte Protokoll-Formatierung
- **Checkbox-Integration**: "Als Antrag/Beschluss anlegen" direkt im Voting-Dialog
- **Protokoll-Verbesserungen**: Strukturierte Darstellung in Meeting-Protokollen

#### VTool-Integration (2026-05-25)
- **Vollständige Tabellennamen-Abstraktion**: 
  - Konstanten `TABLE_ANTRAEGE` und `TABLE_BESCHLUESSE`
  - Flexibel zwischen VTool- und eigenständigen Tabellen wechselbar
- **Nutzung existierender VTool-Tabellen**:
  - `beschluesse` statt `svbeschluesse`
  - `antraege` bleibt unverändert (bereits VTool-kompatibel)
- Keine Daten-Duplikation mehr zwischen Systemen
- Nahtlose Integration in bestehende VTool-Infrastruktur

### Changed (Geändert)

#### Benachrichtigungs-Optimierungen (2026-05-26)
- **Termine limitiert**: Maximal 3 kommende Termine in gelber Infobox
- **Fokus auf Relevantes**: Wichtigste/nächste Termine werden priorisiert
- Volle Termin-Liste weiterhin über Tab-Navigation erreichbar

#### UI-Verbesserungen (2026-05-26)
- **Pflichtfeld-Hinweise**: Konsistente Markierung mit rotem Stern (*)
- **Antragsteller-Anzeige**: Nur Vor- und Nachname in Edit-Formularen (kompakter)
- **Voting-Navigation**: Verbesserte Benutzerführung bei Abstimmungen
- **Responsive Optimierungen**: Bessere Darstellung auf Tablets und Smartphones

### Fixed (Behoben)

#### Voting-System Bugfixes (2026-05-25/26)
- HTML-Struktur-Fehler in geschlossenen Abstimmungen behoben
- Parse-Error in `tab_agenda_display_preparation.php` korrigiert (fehlender PHP-Schlusstag)
- Voting-Ergebnis-Anzeige bei Meinungsbildern ohne Antrag korrigiert

---

#### Externe Teilnehmer für Meinungsbilder (2025-12-23)
- **Externe Teilnehmer ohne Login**: Meinungsbilder können nun mit externen Personen geteilt werden
- Neue Tabelle `svexternal_participants` für Gast-Teilnehmer
- Token-basierter Zugriff via URL (z.B. `opinion_standalone.php?token=abc123`)
- Frontend: "🔗 Link für Externe" Button zum Generieren von Zugangslinks
- Backend-API: `api/external_participant_create.php` und `api/external_participant_revoke.php`
- Admin-Ansicht für Token-Verwaltung
- Dokumentation: `EXTERNE_TEILNEHMER_README.md`

#### Externe Links für Dokumente (2025-12-23)
- **Dokumentenverwaltung**: Dokumente können nun als externe Links statt Uploads verwaltet werden
- Neue Spalte `external_url` in `svdocuments` Tabelle
- Radio-Button-Auswahl im Upload-/Edit-Formular: "📁 Datei hochladen" oder "🔗 Externer Link"
- Vermeidet doppelte Datenhaltung bei Cloud-Dokumenten (SharePoint, Google Drive, etc.)
- Anzeige unterscheidet zwischen lokalem Download und externem Link
- Dokumentation: `DOCUMENTS_README.md` (aktualisiert)

#### Meeting-Duplikation (2025-12-23)
- **"📋 Duplizieren"** Button für regelmäßige Sitzungen
- Kopiert alle Einstellungen, Teilnehmer, Sichtbarkeit
- Datum wird automatisch +7 Tage gesetzt
- Nur für Sitzungs-Ersteller und Admins verfügbar

#### Weitere Features
- **Video-Link-Feld** in Sitzungsverwaltung vergrößert (min-width: 400px)
- **KurzURL** für Dokumente (optional, erzeugt zusätzlichen "🔗 Kurzlink" Button)

### Changed (Geändert)

#### Dokumentenverwaltung UI-Refactoring (2025-12-23)
- Dokumentenverwaltung aus Admin-Bereich in eigenen **"📁 Dokumente"** Tab verschoben
- Button "➕ Dokument hinzufügen" unter der Liste statt oben
- Nur für User mit `is_admin=1` Flag sichtbar (nicht mehr rollenbasiert)
- Bearbeiten- und Löschen-Buttons direkt bei jedem Dokument
  - ✏️ Bearbeiten (Orange)
  - 🗑️ Löschen (Rot mit Bestätigung)

#### Access-Level vereinfacht (2025-12-23)
Dokumenten-Zugriffslevel auf 3 Kategorien reduziert:
- **0**: Alle Mitglieder
- **15**: Führungsrollen (Vorstand, GF, Assistenz, Führungsteam)
- **18**: Vorstand + GF + Assistenz

Alte feingranulare Levels (Projektleitung, Ressortleitung) entfernt.

#### Production Reset Tool verbessert (2025-12-23)
- Vereinfacht: Statt Passwort-Eingabe nur noch "RESET" als Bestätigung
- 2-Stufen-Prozess: RESET-Wort → Zwei Checkboxen
- Keine Session-basierten Authentifizierungs-Probleme mehr

### Fixed (Behoben)

#### SSO-Integration nach DB-Reset (2025-12-23)
- **Critical Fix**: Adapter-Auswahl nach Datenbank-Reset korrigiert
- Problem: Nach Reset wurde falsche Datenquelle (svmembers statt berechtigte) verwendet
- Lösung: `config_adapter.php` prüft nun `REQUIRE_LOGIN` **vor** Session-Check
- Alle direkten SQL-Zugriffe auf `svmembers` durch Adapter-Calls ersetzt:
  - `functions.php`: `get_visible_meetings()`, `can_user_access_meeting()`
  - `functions_collab_text.php`: `hasCollabTextAccess()`
  - `module_notifications.php`: `render_user_notifications()`
  - `process_mail_queue.php`: Admin-Check

#### Weitere Bugfixes
- Meeting-Anzeige nach Erstellung fehlte (Adapter-Problem)
- SQL Parameter Count Mismatch beim Meeting duplizieren
- Spaltennamen in svdocuments korrigiert (filename statt file_name)

### Security (Sicherheit)
- Token-basierter Zugriff für externe Teilnehmer (kein Login erforderlich)
- Token-Widerruf-Mechanismus für Admins
- Externe Teilnehmer haben nur Zugriff auf zugewiesene Meinungsbilder

---

## Upgrade-Hinweise

### Von vorheriger Version

**Datenbank-Migration erforderlich:**

0. **Aktions-Protokollierung** (2026-08-13):
```sql
-- Wird automatisch durch init-db.php ausgeführt
CREATE TABLE IF NOT EXISTS protokoll (
    MNr    VARCHAR(12) DEFAULT NULL,
    KurzN  VARCHAR(12) DEFAULT NULL,
    zeit   VARCHAR(20) DEFAULT NULL,
    was    TEXT        DEFAULT NULL,
    string TEXT        DEFAULT NULL,
    INDEX idx_mnr  (MNr),
    INDEX idx_zeit (zeit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Neue svconfig-Schlüssel (ebenfalls automatisch via init-db.php):
INSERT IGNORE INTO svconfig (config_key, config_value, config_type, description, config_group)
VALUES
  ('opinion_standalone_url',       '', 'text', '...', 'notifications'),
  ('terminplanung_standalone_url', '', 'text', '...', 'notifications'),
  ('protokoll_last_archive',       '', 'text', '...', 'system');
```

1. **Antrags- und Beschluss-System** (2026-05-20 bis 2026-05-22):
```sql
-- Wird automatisch durch init-db.php ausgeführt
-- Neue Tabellen:
CREATE TABLE svantraege (...);  -- Optional (nutzt ggf. VTool antraege)
CREATE TABLE svbeschluesse (...);  -- Optional (nutzt ggf. VTool beschluesse)
CREATE TABLE svressorts (...);
CREATE TABLE svconfig (...);
CREATE TABLE antragstypen_config (...);
CREATE TABLE aktiv_level_config (...);

-- Neue Spalten in svmeetings:
ALTER TABLE svmeetings ADD COLUMN allow_decisions TINYINT(1) DEFAULT 1;

-- Siehe auch: apply_meeting_decisions_migration.php
```

2. **Voting-Question Spalte** (2026-05-25):
```sql
-- Wird automatisch durch init-db.php ausgeführt
ALTER TABLE svvotings 
ADD COLUMN voting_question VARCHAR(500) DEFAULT NULL 
COMMENT 'Frage bei Stimmungsbild (wenn kein Antrag)' 
AFTER initiated_by_member_id;
```

3. **Externe Teilnehmer** (2025-12-23):
```sql
-- Siehe: migrations/add_external_participants.sql
CREATE TABLE svexternal_participants (...);
ALTER TABLE svopinion_responses ADD COLUMN external_participant_id INT DEFAULT NULL;
-- ...
```

3. **Externe Dokument-Links** (2025-12-23):
```sql
-- Siehe: migrations/add_external_url_to_documents.sql
ALTER TABLE svdocuments ADD COLUMN external_url VARCHAR(1000) DEFAULT NULL;
ALTER TABLE svdocuments MODIFY COLUMN filepath VARCHAR(500) NULL;
-- ...
```

**Manuelle Anpassungen:**

- **VTool-Integration**: Prüfen Sie `config.php` - Konstanten `TABLE_ANTRAEGE` und `TABLE_BESCHLUESSE` 
  - Standard: `antraege` und `beschluesse` (VTool-Tabellen)
  - Eigenständig: `antraege` und `svbeschluesse`
- `config_adapter.php`: Falls individuell angepasst, siehe Commit für `!REQUIRE_LOGIN` Check
- Dokumenten-Zugriffslevel ggf. von alten Werten (12, 19) auf neue migrieren (0, 15, 18)

---

## Dokumentation

- **Neue Dokumentationen**:
  - `EXTERNE_TEILNEHMER_README.md` - Externes Meinungsbild-System
  - `CHANGELOG.md` - Diese Datei

- **Aktualisierte Dokumentationen**:
  - `DOCUMENTS_README.md` - Externe Links Feature
  - `README.md` - Allgemeine Projektbeschreibung

---

## Technische Details

### Datenbankschema-Änderungen

**Neue Tabellen (Antrags-System)** (2026-05-20 bis 2026-05-22):
- `svantraege` - Antragsverwaltung (optional, nutzt ggf. VTool `antraege`)
- `svbeschluesse` - Beschlussverwaltung (optional, nutzt ggf. VTool `beschluesse`)
- `svressorts` - Ressort-/Abteilungsverwaltung
- `svconfig` - Systemkonfiguration (Betragsgrenzwerte, etc.)
- `antragstypen_config` - Konfiguration der Antragstypen (V, R, B)
- `aktiv_level_config` - Konfiguration der Berechtigungslevel

**Neue Tabellen (Sonstige)**:
- `svexternal_participants` - Externe Teilnehmer für Meinungsbilder (2025-12-23)
- `protokoll` - Aktions-Protokoll aller User-Datenbankänderungen (2026-08-13)
- `YYYYMMprotokoll` (dynamisch) - Monatliche Archivtabellen, automatisch angelegt (2026-08-13)

**Neue Spalten**:
- `svmeetings.allow_decisions` (TINYINT 1, DEFAULT 1) - Beschlüsse in Meeting erlauben (2026-05-20)
- `svagenda_items.antrnr` (VARCHAR 20, NULL) - Verknüpfung mit Antrag (2026-05-20)
- `svvotings.voting_question` (VARCHAR 500, NULL) - Frage bei Stimmungsbild ohne Antrag (2026-05-25)
- `svdocuments.external_url` (VARCHAR 1000, NULL) - Externe Dokument-Links (2025-12-23)
- `svopinion_responses.external_participant_id` (INT, NULL) - Zuordnung zu externen Teilnehmern (2025-12-23)

**Modified Constraints**:
- `svdocuments.filepath` - Jetzt NULL erlaubt (bei externen Links)
- `svdocuments.filename` - Jetzt NULL erlaubt (bei externen Links)
- `svdocuments.filesize` - Jetzt NULL erlaubt (bei externen Links)

**Konstanten für Tabellennamen** (2026-05-25):
- `TABLE_ANTRAEGE` - Konfigurierbar: `antraege` (Standard/VTool) oder `antraege` (eigenständig)
- `TABLE_BESCHLUESSE` - Konfigurierbar: `beschluesse` (VTool) oder `svbeschluesse` (eigenständig)

### Neue Dateien (Antrags-System) (2026-05-20 bis 2026-05-22)

**Hauptdateien**:
- `antrag_neu.php` - Neuen Antrag erstellen (automatische Nummernvergabe)
- `antrag_bearbeiten.php` - Antrag bearbeiten (vollständiges Formular, 63KB)
- `antrag_ansehen.php` - Antrag ansehen (Detailansicht)
- `tab_proposals.php` - Antragsverwaltung-Tab (Filter, Suche, Verwaltung)
- `beschlussbuch.php` - Beschlussbuch (alle VS-Beschlüsse)

**Helper & Tools**:
- `includes/antragstypen_helper.php` - Konfigurationsfunktionen für Antragstypen
- `apply_meeting_decisions_migration.php` - Migrations-Tool für Datenbankschema
- `protokoll_helper.php` - Aktions-Protokollierung: `get_protokoll_user()`, `protokoll()` (2026-08-13)

**Styles**:
- `css/antrag-styles.css` - Styling für Antragsseiten (inkl. Dark Mode)

### API-Endpunkte (neu)

- `POST api/external_participant_create.php` - Token für externen Zugang erstellen
- `POST api/external_participant_revoke.php` - Token widerrufen

### Standalone-Tools (erweitert)

- `opinion_standalone.php?token=...` - Token-basierter Zugriff für Externe
- `tools/production_reset.php` - Vereinfachter Reset-Prozess

---

## Mitwirkende

**Aktuelle Session:**
- Session: claude/continue-session-management-01NbwbYdHVMH7hEM5HwQmFji
- Datum: 2026-08-13
- Features: Aktions-Protokollierung, Konfigurierbare URLs, Monatssumme-Limit, Textformatierung, SSO-Fixes, Upload-Verzeichnis

**Vorherige Sessions:**
- Session: claude/continue-session-management-01NbwbYdHVMH7hEM5HwQmFji
- Datum: 2026-05-25 bis 2026-05-26
- Features: Wiedervorlage, Voting-System, Abwesenheiten-Optimierung, VTool-Integration

- Session: claude/fix-sso-integration-01NbwbYdHVMH7hEM5HwQmFji
- Datum: 2025-12-23
- Features: Externe Teilnehmer, Externe Links, Meeting-Duplikation
