# Mail-Überblick mit KI: Vorlage Interessenabwägung (Art. 6 Abs. 1 lit. f DSGVO)

**Status: Entwurf, kein Rechtsrat.** Die Vorlage beschreibt, was KONA technisch tut, und ordnet es in das übliche Prüfschema ein. Bitte von der oder dem Datenschutzbeauftragten des Vereins bzw. einer Kanzlei prüfen, ergänzen und unterschreiben lassen. Stellen in `[eckigen Klammern]` sind vom Verein auszufüllen.

## 1. Zweck und Verfahren
- Mitglieder können ihr Mensa-Postfach in KONA lesen. Optional (nur nach Einwilligung, nur auf Klick) ordnet eine KI neue, ungelesene oder unbeantwortete Mails: „Handlungsbedarf“ oder „Info“, dazu eine Kurzfassung von höchstens 30 Wörtern (etwa zwei Zeilen) und auf Wunsch eine Reihenfolge nach Bedeutung.
- Übermittelt werden je Mail: Absender, Betreff, Empfängerzeile und die ersten 1200 Zeichen des Textes. Keine Anhänge, kein weiterer Verlauf.
- **Pseudonymisierung vor der Übermittlung** (`mail_pseudo.php`): Mailadressen, die Namen aus den Kopfzeilen, der eigene Name und die vollständigen Namen aller KONA-Mitglieder werden durch Platzhalter ersetzt. Die Zuordnung liegt nur im Arbeitsspeicher eines Aufrufs. Nicht erkannt werden fremde Namen im Freitext; der Inhalt bleibt personenbezogen.
- Gespeichert werden in KONA je Mail nur Absender, Betreff, Datum und die Kurzfassung (Tabelle `svmail_ki`), nicht der Text. Löschung nach 45 Tagen bzw. bei Widerruf der Einwilligung.
- **Stichwortliste (Standard vom Admin gepflegt, Admin → Mails → KI-Stichwortliste; von Mitgliedern für sich anpassbar):** Trifft ein Eintrag auf Absender, Betreff, Empfängerzeile oder den übermittelten Text zu, wird die Mail gar nicht an die KI übermittelt und im Überblick als „bitte selbst ansehen“ gezeigt. Einträge sind Wörter, Absenderadressen oder Domains; im Betreff sperren „vertraulich“, „intern“ und „persönlich“ immer. Die Standardliste deckt Gesundheit, Personal, Finanzen/Identität ab (siehe `docs/MAIL_KI_STICHWOERTER.md`). Auch beim Sortieren nach Bedeutung bleiben gesperrte Mails außen vor. Dritte, die nicht ausgewertet werden wollen, können so einzeln ausgenommen werden.
- Die Verbindung zum Anbieter ist HTTPS-verschlüsselt. Anbieter: `[Name, Sitz; laut config.php]`, Dienst `[…]`, Modell `[…]`.

## 2. Betroffene und Daten
- Mitglied (Postfachinhaber): Einwilligung (Art. 6 Abs. 1 lit. a) für die eigenen Daten, jederzeit widerrufbar.
- Absender und weitere Personen in den Mails (Dritte): Namen, Mailadressen (pseudonymisiert), Inhalte der Textanfänge. Je nach Mail können besondere Kategorien (Art. 9) enthalten sein, auch wenn die Funktion nicht darauf ausgelegt ist.

## 3. Prüfung des berechtigten Interesses (Dreistufentest, vgl. EDSA-Stellungnahme 28/2024)
**a) Berechtigtes Interesse.** `[Verein]` hat ein Interesse daran, dass ehrenamtlich Aktive ihre Vereinspost zuverlässig und zeitnah bearbeiten und nichts Wichtiges übersehen. Das Interesse ist legitim und konkret.

**b) Erforderlichkeit.** Das Ziel lässt sich nicht gleich gut ohne die Auswertung erreichen, weil die Zahl der Mails groß ist. Milderes Mittel ist vorhanden und eingesetzt: Beschränkung auf Kopfzeilen und 1200 Zeichen, Pseudonymisierung, Auswertung nur auf Klick, kein dauerhaftes Speichern der Inhalte, Filter sowie die Stichwortliste (Wörter, Absender, Betreff-Regel) schließen Mails von der Übermittlung aus.

**c) Abwägung.**
- Für die Betroffenen sprechen: sie wissen nicht von der Auswertung; Daten gehen an einen Dienstleister, ggf. in ein Drittland; Fehleinordnungen sind möglich.
- Dagegen sprechen: die Mail ist bereits beim Empfänger zugestellt und ihre Weiterverarbeitung zur Bearbeitung ist erwartbar; Eingriffstiefe gering (keine Profilbildung, keine Entscheidung mit Rechtswirkung, keine Speicherung der Inhalte, kein Training des Anbieters `[vertraglich bestätigt: …]`); Pseudonymisierung; sensible Mails und einzelne Dritte werden über die Stichwortliste ausgenommen; Widerspruch jederzeit möglich.
- Ergebnis: `[Die Interessen des Vereins überwiegen / überwiegen nicht. Begründung: …]`. Bei erkennbar vertraulichen Mails (Gesundheit, Rechtsstreit, Personal) rät der Hinweistext in der Einwilligung von der Nutzung ab.

## 4. Weitere Pflichten (Checkliste)
- [ ] Auftragsverarbeitungsvertrag mit dem KI-Anbieter (Art. 28), Weisungsbindung, Zusage zum Nicht-Training mit Eingaben
- [ ] Übermittlung in ein Drittland: Grundlage `[Angemessenheitsbeschluss / Zertifizierung / Standardvertragsklauseln]`, ggf. Transfer Impact Assessment
- [ ] Verzeichnis der Verarbeitungstätigkeiten (Art. 30) ergänzt
- [ ] Datenschutzerklärung / Information nach Art. 13/14 (Dritte: Veröffentlichung auf der Vereinsseite genügt ggf. nach Art. 14 Abs. 5 lit. b) um „Mail-Überblick mit KI“ ergänzt
- [ ] Schwellenwertprüfung Datenschutz-Folgenabschätzung (Art. 35, Muss-Listen der Aufsichtsbehörden; DSK-Orientierungshilfe KI)
- [ ] Ansprechstelle für Widersprüche Dritter benannt: `[Adresse]`; Verfahren: Adresse oder `@domain` in die Stichwortliste (Admin → Mails → KI-Stichwortliste) eintragen; Mails dieses Absenders gehen dann nicht mehr an die KI
- [ ] Klärung, ob der Verein als Anbieter des Postfachs Pflichten nach dem TDDDG (Fernmeldegeheimnis) trifft
- [ ] Regelmäßige Überprüfung (z. B. jährlich) und bei Änderung des Anbieters

## 5. Quellen
- DSK, Orientierungshilfe „Künstliche Intelligenz und Datenschutz“ (6. Mai 2024)
- EDSA, Stellungnahme 28/2024 zu KI-Modellen (17. Dezember 2024)
- Aufsichtsbehörden zum Datenschutz im Verein (z. B. BayLDA, LfDI Bremen)

Datum / Unterschrift: `[ ]`
