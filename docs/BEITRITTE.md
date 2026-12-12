# Beitritte spezieller Mitglieder

Wiederaufnahmen, Transfers und Gastmitgliedschaften brauchen eine gesonderte Entscheidung des Vorstands.

## Einschalten und einstellen
- Ein-/Ausschalten: Admin > Grundkonfiguration > Module > „Beitritte spezieller Mitglieder“ (Vorgabe: aus)
- Einstellungen: Grundkonfiguration > „Beitritte spezieller Mitglieder (Einstellungen)“
  - MNr der Verwaltung (Vorgabe 0491, mehrere kommagetrennt)
  - Mailadresse der Verwaltung (Vorgabe office@verein.de)
  - Reaktionsfrist in Tagen (Vorgabe 7)
- Tabelle `svbeitritte` wird von `tools/init-db.php` angelegt (und bei Bedarf beim ersten Aufruf).

## Ablauf
1. Verwaltung oder Assistenz (Rolle assistenz oder Funktion VA) tragen den Wunsch ein. Das System setzt „Einspruch bis“ (heute + Frist, orange).
2. Vorstand und GF (aktiv >= 18) sehen die Liste und können bis zum Fristende „Einspruch“ erheben.
   Sind bei „Erkenntnisse“ Einträge vorhanden, ist der Menüpunkt für sie rot.
3. Einspruch: Feld dunkelrot „Einspruch durch Vorname Name“, Mail an die Verwaltung („Keine Aufnahme des …, das bedarf einer Vorstandsentscheidung“)
   und interner Vorstandsantrag (Entwurf, Antragsteller GF, Ressort Mitgliederverwaltung, Verantwortlich Office) mit dem Beschlusstext
   „Der Wiederaufnahme/Dem Transfer/Der Gastmitgliedschaft … wird zugestimmt“. Der GF oder ein Admin stellt ihn zur Abstimmung ein
   („Verbindlich einstellen“). Das Ressort muss in der Ressortliste „Mitgliederverwaltung“ heißen (sonst im Antrag nachtragen).
4. Kein Einspruch bis Fristende: Feld gelb „Aufnahme möglich“, die Verwaltung sieht „Aufnahme erfolgt“.
5. Nach „Aufnahme erfolgt“ erscheint die Person in der Liste der erfolgten Aufnahmen der letzten 10 Wochen, „ab“ ist der Tag des Klicks.

## Sichtbarkeit
- Laufende Vorgänge: Verwaltung, Assistenz, Mitglieder mit Vertraulich-Recht, Vorstand/GF (aktiv >= 18)
- Liste der erfolgten Aufnahmen: alle mit aktiv > 0
- Die Regeln stehen gebündelt in `beitritte_helper.php` (Funktionen `beitritte_darf_*`).

## Bearbeiten
Verwaltung und Assistenz können laufende Einträge über „Bearbeiten“ korrigieren, solange weder Einspruch noch Aufnahme vorliegen. Die Reaktionsfrist bleibt dabei unverändert. Löschen dürfen ebenfalls beide.

## Ergebnis nach einem Einspruch
Verwaltung und Assistenz tragen nach der Vorstandsentscheidung über „Ergebnis eintragen“ ein (nicht mehr änderbar):
- **Kein Beitritt:** Der Vorgang verschwindet aus den laufenden Vorgängen. In der unteren Liste (10 Wochen) erscheint die Person mit dem Vermerk „Kein Beitritt“ für User mit aktiv > 13 sowie Verwaltung und Assistenz.
- **Beitritt gemäß Beschluss VS…:** Beschlussnummer (beginnt mit VS) ist Pflicht. Der Vorgang steht gelb als „Beitritt gemäß Beschluss … – Aufnahme möglich“, die Verwaltung bestätigt wie sonst mit „Aufnahme erfolgt“.

Die Tabelle `svbeitritte` erhält dafür die Spalten `ergebnis`, `ergebnis_text`, `ergebnis_am`, `ergebnis_von`; sie werden beim ersten Aufruf der Seite (oder durch `tools/init-db.php`) automatisch ergänzt.

## Rechte Verwaltung und Assistenz
Zur Vertretung haben Verwaltung und Assistenz in diesem Feature dieselben Rechte: eintragen, bearbeiten, löschen, Ergebnis nach Einspruch eintragen und „Aufnahme erfolgt“ bestätigen.

## Sortierung der unteren Tabelle
Wie oben: erst Wiederaufnahmen, dann Transfers, dann Gastmitgliedschaften, jeweils mit eigener Kopfzeile. Innerhalb der Art nach PLZ (dann Name). „Kein Beitritt“-Einträge stehen in ihrer Art, ebenfalls nach PLZ einsortiert.
