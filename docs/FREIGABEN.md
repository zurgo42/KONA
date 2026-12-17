# Zahlungsfreigaben (Modul „freigaben“)

Übernahme der Zahlungsfreigabe aus dem alten Vorstandstool (VTool): Die Kasse holt Abrechnungen aus der externen
Mitgliederdatenbank, stellt sie zur Freigabe ein, die Freigebenden geben frei, die Kasse markiert den Vorgang als bezahlt.
Nicht übernommen: SEPA-Export, Datev-Export und Kontierung (werden nicht genutzt).

Einschalten: Grundkonfiguration → Module → „Zahlungsfreigaben“ (Vorgabe: aus). Einstellungen: Grundkonfiguration →
„Zahlungsfreigaben (Einstellungen)“.

## Tabellen (wie im VTool, Altdaten bleiben erhalten)
`freigabe`, `fatkopf`, `fatposi`, `freigabezuord`. Bestehende Tabellen werden nicht verändert; fehlende werden angelegt
(beim ersten Aufruf der Seite oder durch `tools/init-db.php`). In `freigabe` gilt: `f1..f6` = member_id der Freigebenden,
`vf1..vf6` = Votum (`o` offen, `F` Freigabe, `P` Prüfungsbedarf, `X` keine Freigabe, `N` nicht zuständig), `df1..df6` = Datum,
`bezahlt` = leer (offen), Datum (bezahlt) oder `X` (storniert). Datumsfelder haben das Format `JJJJ.MM.TT`.
Altdaten enthalten Texte teils als HTML-Entities (`&auml;`); die Anzeige entschlüsselt und escaped sie.
Die Altspalten des früheren Freigabetools (`v1`…, `gf1`… usw.) werden von KONA nicht gebraucht und bei Neuinstallation nicht angelegt.

## Datenimport (vereinsspezifisch, eigene Admin-Option)

Der Abruf der Abrechnungsdaten steckt vollständig in der Datei `freigaben_import.php`. Er ist eine eigene Option: Admin-Bereich →
„Zahlungsfreigaben (Einstellungen)“ → „Datenimport … einschalten“ (Vorgabe: aus). Ohne Schalter oder ohne die Datei läuft das Modul
ohne Import; die Kasse legt Freigaben dann von Hand an („Neue Freigabe“). Andere Vereine passen `freigaben_import.php` an oder
ersetzen sie; die Schnittstelle zum Modul steht im Kopfkommentar der Datei.

## Zugang zur Mitgliederdatenbank (nur für den Import)
In die **lokale** `config.php` (nicht ins Repository):

```php
define('IQPLUS_BENUTZER', '…');
define('IQPLUS_PASSWORT', '…');
define('IQPLUS_ZIP_PASSWORT', '…');
// optional: define('IQPLUS_URL', 'https://db.mensa.de/buchhaltungsdaten');
```
PHP-Erweiterungen `curl` und `zip` werden gebraucht. Der Abruf läuft täglich ab 4 Uhr über den Pseudo-Cron (`pseudo_cron.php`),
außerdem per Knopf „Daten jetzt abrufen“ (Kasse). Geholt werden die letzten 14 Tage; schon vorhandene Vorgänge
(gleiche `ereignr` und `lrefnr`) werden übersprungen. Ein Bericht geht an die in den Einstellungen genannte Mailadresse.

## Rechte (Rechtekatalog `freigabe.*`, Flags Kasse und Prüfung; im Admin-Bereich unter „Rechte“ einstellbar)
| Funktion | Wer |
|---|---|
| Kasse (Importdaten sichten, Freigaben anlegen/bearbeiten, bezahlt/stornieren) – `freigabe.kasse` | Flag Kasse (abgeleitet: aktiv 2 oder Funktion „Ka“), Admin; GF nur, wenn ihm das Flag gegeben wird |
| Eigene Freigaben bearbeiten – `freigabe.freigeben` | Flag Prüfung (abgeleitet: aktiv 3 oder 17, Funktion FP), aktiv 8, ab 11, Kasse |
| Liste „Zahlungen zeigen“, Menüpunkt – `freigabe.liste` | aktiv ab 8, Kasse, Prüfung |
| Alle Vorgänge in der Liste – `freigabe.alle_sehen` | aktiv ab 18, Funktion FVo/FVv, Kasse, Prüfung |
| Weitere Freigebende eintragen | jeder, der im Vorgang selbst als Freigebender steht |

Belege liegen im Verzeichnis `SCANS_DIR` (in der `config.php` definieren, Verzeichnis anlegen und für den Webserver beschreibbar machen;
Dateigröße begrenzen `upload_max_filesize` und `post_max_size` der PHP-Konfiguration). `download_scan.php` liefert Belege der Freigaben nur an Berechtigte aus.

## Ablauf
1. **Importierte Daten** (Kasse): Vorgänge zur Freigabe einstellen oder als erledigt markieren (Dublettenwarnung bei gleichem Betrag
   und Namensende). Beim Einstellen entsteht ein Eigenbeleg (PDF) und eine Belegnummer `BNr<Jahr><Nr>`. Die Freigebenden kommen
   aus `freigabezuord` (Feld/Inhalt → member_id, Platz); liegt der Betrag über der eingestellten Grenze (Vorgabe 600 €),
   kommt zusätzlich der Finanzvorstand (Funktion `FVo`, sonst der Vertreter `FVv`) dazu.
2. **Meine Freigaben**: Votum wählen, Bemerkung schreiben, bei Bedarf weitere Freigebende eintragen (Vorstand/GF/FinKo).
3. **Offene Vorgänge** (Kasse): Sind alle Freigaben da (`N` zählt nicht), kann der Vorgang als bezahlt markiert werden. Stornieren
   geht bei vollständiger Freigabe oder bei einer Ablehnung (`X`).
4. **Zahlungen zeigen**: Liste nach Zeitraum und Stichwort, einschließlich aller Altdaten.

## Freigebende

Eine Person kann pro Vorgang nur einmal als Freigebender eingetragen sein (Bearbeiten, „Zusätzlich soll freigeben“ und automatische Zuordnung prüfen das).
