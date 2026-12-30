# Datenschutz-Folgenabschätzung (DSFA): KONA „Mail-Überblick mit KI“

**Status: Entwurf, kein Rechtsrat.** Aufbau nach Art. 35 Abs. 7 DSGVO. Die technischen Angaben beschreiben den Stand des Codes (`mail_ki.php`, `mail_pseudo.php`, `mail_imap.php`, `mail_schreiben.php`). Alles in `[eckigen Klammern]` ist vom Verein auszufüllen, zu bewerten oder zu bestätigen. Die Bewertungen der Risiken sind Vorschläge und von der oder dem Datenschutzbeauftragten zu prüfen. Ergänzend: `docs/DATENSCHUTZ_MAIL_KI.md` (Interessenabwägung).

Verantwortlicher: `[Verein, Anschrift]` · Datenschutzbeauftragte/r: `[Name]` · Version/Datum: `[ ]` · Verfahrensverantwortlich: `[ ]`

---

## 0. Schwellenwertprüfung: ist eine DSFA nötig?
Eine DSFA ist nötig, wenn eine Verarbeitung voraussichtlich ein hohes Risiko für die Rechte und Freiheiten natürlicher Personen hat (Art. 35 Abs. 1). Anhaltspunkte (Kriterien der Leitlinien der Artikel-29-Gruppe/EDSA, die auch die Aufsichtsbehörden in ihren Muss-Listen nutzen):

| Kriterium | Hier? | Anmerkung |
|---|---|---|
| Einsatz neuer Technologien (KI) | ja | Große Sprachmodelle eines externen Anbieters |
| Daten besonders schutzwürdiger Personen / Art. 9 | möglich | Mails können Gesundheit, Weltanschauung u. a. enthalten; nicht gezielt verarbeitet, aber nicht auszuschließen |
| Bewertung/Einstufung (Scoring, Profiling) | teilweise | Einordnung „Handlungsbedarf/Info“ und Reihenfolge nach Bedeutung betreffen die **Mail**, nicht die Person; keine Personenprofile |
| Automatisierte Entscheidung mit Rechtswirkung | nein | Reine Vorsortierung für die/den Postfachinhaber, die Mails bleiben im Postfach |
| Umfangreiche Verarbeitung | nein/begrenzt | Je Aufruf höchstens 15 Mails, nur auf Klick; Zahl der Nutzer: `[…]` |
| Daten Dritter ohne deren Kenntnis | ja | Absender wissen nicht von der Auswertung |
| Übermittlung in Drittländer | ja | Anbieter in den USA, falls Anthropic gewählt ist `[bestätigen]` |

**Ergebnis (Vorschlag):** Mehrere Kriterien treffen zu (neue Technologie, Daten Dritter, möglicher Art.-9-Bezug, Drittland). Zur Absicherung wird eine DSFA durchgeführt, auch wenn das Risiko durch die technischen Maßnahmen als gering bis mittel eingeschätzt wird. `[Prüfung der Muss-Liste der zuständigen Landesaufsicht: …]`

---

## 1. Systematische Beschreibung der Verarbeitung (Art. 35 Abs. 7 lit. a)

### 1.1 Zweck
Ehrenamtliche Aktive sollen ihre Vereinspost im Mensa-Postfach zuverlässig bearbeiten können: ungelesene und noch unbeantwortete Mails werden nach „erwartete Reaktion“ (Handlungsbedarf) und „Info“ vorsortiert, mit einer neutralen Kurzfassung und auf Wunsch einer Reihenfolge nach Bedeutung.

### 1.2 Ablauf
1. Das Mitglied hat in KONA dem Abruf seines Postfachs zugestimmt (Einwilligung „lesen“) und separat der KI-Nutzung.
2. KONA liest Kopfzeilen per IMAP (verschlüsselte Verbindung) mit den Zugangsdaten des Mitglieds (das Passwort liegt nur verschlüsselt, der Schlüssel im Browser-Cookie des Mitglieds).
3. Auf Klick („Jetzt einordnen“) werden **neue** Mails (höchstens 15 je Klick) ausgewertet.
3a. **Stichwortliste:** Vorher prüft KONA jede Mail gegen eine Liste sensibler Stichwörter, die der Admin pflegt (Admin → Mails → KI-Stichwortliste) und die jedes Mitglied für sich ändern oder per Klick auf die Standardliste zurücksetzen kann (Admin-Schalter: Ändern erlaubt oder nur Ergänzen). Geprüft wird **alles, was übermittelt würde**: Absender, Betreff, Empfängerzeile und der gesamte übermittelte Textauszug. Einträge können Wörter (Wortanfang, Groß-/Kleinschreibung egal), Absenderadressen oder Domains (`@firma.de`, mit Subdomains) sein; `Betreff:wort` gilt nur im Betreff. Fest vorgesehen sind „vertraulich“, „intern“ und „persönlich“ im Betreff. Die Standardliste ist bewusst knapp (Gesundheit, Personal, Finanzen/Identität; Vorschläge und Schreibweise in `docs/MAIL_KI_STICHWOERTER.md`). Trifft ein Eintrag zu, wird die Mail **nicht** an die KI übermittelt, sondern im Überblick mit dem auslösenden Eintrag und dem Hinweis „bitte selbst ansehen“ gezeigt; sie wird auch beim Sortieren nach Bedeutung nicht an die KI gegeben.
4. KONA ersetzt Namen und Mailadressen durch Platzhalter (`[P1]`, `[M1]` …) und sendet je Mail Absender, Betreff, Empfängerzeile und die ersten 1200 Zeichen des Textes per HTTPS an den KI-Anbieter.
5. Die Antwort (Klasse, Kurzfassung) wird zurückübersetzt und in KONA gespeichert: Absender, Betreff, Datum, Kurzfassung (Tabelle `svmail_ki`). Der Mailtext wird nicht gespeichert.
6. Löschung: nach 45 Tagen bzw. wenn die Mail aus der Liste verschwindet (ausgenommen Mails mit angelegtem ToDo, solange es offen ist); sofort bei Widerruf der Einwilligung.

### 1.3 Daten und Betroffene
- **Postfachinhaber (Mitglieder):** Zugangsdaten (verschlüsselt, nicht an den KI-Anbieter), Inhalte der eigenen Mails.
- **Dritte** (Absender, Cc-Empfänger, in Mails genannte Personen): Name, Mailadresse (pseudonymisiert), Inhalt der Textanfänge; je nach Mail ggf. besondere Kategorien.
- **Nicht** übermittelt: Anhänge, vollständige Texte, Passwörter, KONA-Stammdaten außer Namen für die Pseudonymisierung (bleiben auf dem Server), außerdem alle Mails, auf die die Stichwortliste zutrifft (sensible Stichwörter, gesperrte Absender).

### 1.4 Beteiligte und Empfänger
- Verein (Verantwortlicher), Betreiber des KONA-Servers `[Hoster, Standort, AVV]`.
- KI-Anbieter als Auftragsverarbeiter: `[Name, Standort; AVV vom …]`. Zusage: keine Verwendung der Eingaben zum Training `[Quelle: Vertragsbedingungen, Stand …]`; Aufbewahrung der Eingaben beim Anbieter `[Frist laut Vertrag]`.

### 1.5 Rechtsgrundlagen
- Postfachinhaber: Einwilligung (Art. 6 Abs. 1 lit. a); jederzeit widerrufbar in „Meine Einwilligungen“.
- Dritte: berechtigtes Interesse (Art. 6 Abs. 1 lit. f), dokumentiert in der Interessenabwägung; Widerspruch nach Art. 21 möglich.
- Drittlandübermittlung: `[Angemessenheitsbeschluss/Zertifizierung des Anbieters oder Standardvertragsklauseln, Art. 44 ff.]`
- Art. 9: keine gezielte Verarbeitung; Ausnahme-Grundlage für zufällig enthaltene Daten: `[Bewertung: Einwilligung des Postfachinhabers erfasst nicht die Dritten; Risiko durch Hinweistext und Filter gemindert]`

### 1.6 Technische Umgebung
Webanwendung KONA (PHP/MySQL) auf `[Server]`. KI-Zugang über `MAIL_KI_*` in der `config.php`, Schlüssel nur dort. Zugriff auf die Funktion nur für angemeldete Mitglieder mit dem Recht `mail.ki` (Vorgabe: aktiv > 14). Demo-Modus ohne KI-Aufruf.

---

## 2. Notwendigkeit und Verhältnismäßigkeit (lit. b)

- **Zweckbindung:** Auswertung ausschließlich zur Postfachbearbeitung der/des Mitglieds; keine Weitergabe an andere Mitglieder, keine Auswertung durch den Verein (der Verein sieht nur Zählungen, keine Mailinhalte).
- **Datenminimierung:** Auswahl auf Kopfzeilen und Textanfang (1200 Zeichen), höchstens 15 Mails je Klick, Pseudonymisierung, kein Speichern der Inhalte, Filter und die **Stichwortliste (Wörter, Absender, Betreff-Regel; Admin pflegt die Standardliste, Mitglieder können sie anpassen)** schließen Mails von der Übermittlung aus, bereits Ausgewertetes wird nicht erneut übermittelt. Die Stichwort-Sperre mindert insbesondere das Risiko, dass Gesundheits-, Rechts-, Personal- oder Finanzmails (Art. 9 und vergleichbar sensible Inhalte) beim Anbieter landen; Dritte können über die Absender-Sperre einzeln ausgenommen werden.
- **Speicherbegrenzung:** 45 Tage, Löschung bei Widerruf.
- **Transparenz:** Einwilligungstext nennt Anbieter, Modell, Standort, Pseudonymisierung samt Grenzen und die Rolle der Dritten. `[Datenschutzerklärung ergänzt: ja/nein]`
- **Betroffenenrechte:** Auskunft über die gespeicherten Kurzfassungen über die KONA-Datenauskunft (Art. 15); Löschung/Widerruf selbst auslösbar; Widerspruch Dritter über `[Kontaktstelle]`.
- **Alternativen geprüft:** Auswertung ohne KI (Stichwortregeln, in der Demo vorhanden, deutlich ungenauer); Anbieter in der EU oder lokales Modell (über die OpenAI-kompatible Schnittstelle möglich); Verzicht auf Textauszüge (nur Betreff/Absender, geringere Qualität). `[Begründung der Wahl]`

---

## 3. Risikobewertung (lit. c)

Skala: Eintrittswahrscheinlichkeit (gering/mittel/hoch) × Schwere (gering/mittel/hoch). Bewertungen sind Vorschläge.

| Nr. | Risiko für Betroffene | Wahrsch. | Schwere | Vorhandene Maßnahmen | Restrisiko |
|---|---|---|---|---|---|
| R1 | Unbefugter Zugriff auf Mailinhalte bei der Übermittlung | gering | hoch | HTTPS mit Zertifikatsprüfung; direkte Verbindung Server–Anbieter | gering |
| R2 | Verwendung der Inhalte durch den Anbieter für eigene Zwecke/Training | gering `[vertraglich]` | mittel | AVV, Nicht-Training-Zusage, Pseudonymisierung | gering–mittel `[AVV prüfen]` |
| R3 | Re-Identifizierung trotz Pseudonymisierung (Namen im Freitext, Signaturen, Kontext) | mittel | mittel | Platzhalter für Kopfzeilen, Mitglieder, Adressen; Kürzung auf 1200 Zeichen | mittel (nicht beseitigt) |
| R4 | Verarbeitung besonderer Kategorien (Gesundheit u. Ä.) ohne Grundlage | gering–mittel | hoch | Hinweistext, Filter, Stichwortliste (Gesundheit, Personal, Finanzen; Betreff „vertraulich/intern/persönlich“), keine gezielte Verarbeitung, nur Textanfang | gering–mittel `[bewerten]` |
| R5 | Drittlandübermittlung (Zugriff US-Behörden) | gering–mittel | mittel | `[DPF/SCC]`, Pseudonymisierung; EU-Anbieter möglich | `[bewerten]` |
| R6 | Fehleinordnung (wichtige Mail als „Info“) → Nachteile für Absender/Mitglied | mittel | gering–mittel | Hinweis „kann Fehler enthalten“; Mails bleiben im Postfach; „Info“-Gruppe einsehbar | gering |
| R7 | Missbrauch der Funktion durch Dritte mit Zugang zum Mitgliedskonto | gering | hoch | Einwilligung, Rechtevergabe, Mailpasswort nur verschlüsselt, Abmeldung löscht Schlüssel, Sendebegrenzung | gering |
| R8 | Intransparenz gegenüber Dritten (kein Wissen über Verarbeitung) | hoch | gering–mittel | Datenschutzerklärung, Widerspruchsstelle `[prüfen]` | gering–mittel |
| R9 | Speicherung von Kurzfassungen länger als nötig / Zweckänderung | gering | gering | 45-Tage-Löschung, keine Auswertung durch den Verein | gering |
| R10 | Unrichtige Rückübersetzung (falscher Name in der Kurzfassung) | gering | gering | Platzhalter eindeutig, Rückübersetzung nur bei bekanntem Platzhalter | gering |

---

## 4. Abhilfemaßnahmen (lit. d)

**Bereits umgesetzt:** Einwilligung je Zweck (lesen/KI) mit Widerruf; Auswertung nur auf Klick; Kürzung und Minimierung; Pseudonymisierung; HTTPS; verschlüsselte Zugangsdaten; Löschfristen; Rechtevergabe; Hinweistexte; Datenauskunft; Filter vor Übermittlung; Stichwortliste (Admin pflegt die Standardliste, Mitglieder passen sie an).

**Empfohlen / offen:**
- [ ] AVV mit dem Anbieter abschließen/bestätigen (Art. 28), Nicht-Training und Aufbewahrungsfrist schriftlich festhalten
- [ ] Grundlage für die Drittlandübermittlung dokumentieren; Alternative EU-Anbieter oder lokales Modell prüfen
- [ ] Datenschutzerklärung und Verarbeitungsverzeichnis (Art. 30) ergänzen
- [ ] Widerspruchsstelle benennen; Einträge Dritter, die nicht ausgewertet werden wollen, in die Stichwortliste aufnehmen (Adresse oder `@domain`)
- [x] **Stichwortliste** (Admin → Mails → KI-Stichwortliste; Wörter, Absenderadressen/Domains, `Betreff:`-Regel; Standardliste vom Admin gepflegt, per Klick wiederherstellbar): Treffer in Absender, Betreff, Empfängerzeile oder übermitteltem Text verhindern die Übermittlung `[Liste fachlich prüfen und ergänzen]`
- [ ] **Entscheidung:** Dürfen Mitglieder die Standardliste verkürzen (Vorgabe) oder nur ergänzen? Wenn die Stichwortliste als Schutz Dritter tragend sein soll, „nur ergänzen“ wählen (Admin → Mails). Entscheidung und Begründung dokumentieren: `[…]`
- [ ] Optional: Pseudonymisierung erweitern (weitere Namenslisten, Signaturen)
- [ ] Nutzerinformation: Hinweis, die Funktion nicht für vertrauliche Mails zu nutzen (im Einwilligungstext enthalten)
- [ ] Prüfung Fernmeldegeheimnis/TDDDG, falls der Verein Anbieter des Postfachs ist
- [ ] Protokollierung der Aufrufe (nur Zahlen, keine Inhalte) und jährliche Überprüfung dieser DSFA

---

## 5. Ergebnis und Freigabe

- Restrisiko insgesamt: `[gering / mittel / hoch]`. Vorschlag: **mittel**, wegen R3/R4 (Freitext-Namen und mögliche Art.-9-Inhalte).
- Reicht das Restrisiko nach den Maßnahmen für eine Konsultation der Aufsichtsbehörde (Art. 36)? `[ja/nein; Vorschlag: nein, wenn AVV, Drittlandgrundlage und Widerspruchsverfahren stehen und das Restrisiko nicht „hoch“ bleibt]`
- Stellungnahme des/der Datenschutzbeauftragten (Art. 35 Abs. 2): `[ ]`
- Freigabe durch den Vorstand: `[Datum, Beschluss]`
- Nächste Überprüfung: `[Datum; spätestens bei Anbieter-, Modell- oder Funktionswechsel]`

## 6. Quellen
- Art. 35, 36, 28, 44 ff. DSGVO
- DSK, Orientierungshilfe „Künstliche Intelligenz und Datenschutz“ (6. Mai 2024)
- EDSA, Stellungnahme 28/2024 zu KI-Modellen (17. Dezember 2024)
- Leitlinien zur DSFA (WP 248 rev. 01 der Artikel-29-Datenschutzgruppe, vom EDSA bestätigt); Muss-Listen der Landesdatenschutzbehörden `[Link zur zuständigen Behörde]`
