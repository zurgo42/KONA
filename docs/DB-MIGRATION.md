# Datenbank anlegen und migrieren

`tools/init-db.php` ist der einzige Weg, die Datenbank anzulegen **und** auf den aktuellen Stand zu bringen.
Das Skript ist idempotent: beliebig oft ausführbar, auch gegen eine bestehende Datenbank (lokal, Test, Produktion).

## Ausführen
- Browser: `https://<host>/<pfad>/tools/init-db.php`
- oder Kommandozeile: `php tools/init-db.php`

Voraussetzung: `config.php` mit `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`. Die Datenbank wird bei Bedarf angelegt.

## Tabellennamen
Anträge, Beschlüsse, MV-Beschlüsse und Ressorts werden unter den Namen angelegt, die in `config.php` stehen
(`TABLE_ANTRAEGE`, `TABLE_BESCHLUESSE`, `TABLE_MVBESCHLUESSE`, `TABLE_RESSORTS`).
- VTool-Betrieb / lokale Entwicklung mit den Standardwerten: `antraege`, `beschluesse`, `mvbeschluesse`, `ressortliste`
- Clean-Installation: in `config.php` die `sv…`-Namen eintragen
Bestehende Tabellen werden nicht überschrieben, fehlende Spalten werden per Migration ergänzt.

## Neue Spalte oder Tabelle einführen (Migrationsregel)
1. Neue Tabelle: `CREATE TABLE IF NOT EXISTS …` in die Liste `$tables[]` von `tools/init-db.php`.
2. Neue Spalte/Index an einer bestehenden Tabelle: einen Block im Bereich „Migration“ ergänzen, der zuerst mit
   `SHOW COLUMNS … LIKE` bzw. `information_schema` prüft und nur dann `ALTER TABLE` ausführt.
3. Nach jedem Deploy `tools/init-db.php` einmal aufrufen. Am Ende steht eine Schema-Prüfung
   („alle n Tabellen vorhanden“ bzw. die Liste fehlender Tabellen).
4. Keine einmaligen `tools/migrate_*.php`-Skripte mehr anlegen, sondern die Migration in `init-db.php` aufnehmen.

## Lokale Entwicklung (XAMPP)
`config.example.php` → `config.php`, `config_adapter.EXAMPLE.php` → `config_adapter.php` kopieren und anpassen,
dann `tools/init-db.php` ausführen. Zugangsdaten für den Default-Admin stehen am Ende der Ausgabe.
