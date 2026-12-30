# Mail-KI: Stichwortliste (Vorschlag und Ersatzliste)

Die **Stichwortliste** bestimmt, welche Mails **nicht** an den KI-Dienst übermittelt werden (keine Zusammenfassung, Hinweis „bitte selbst ansehen“).
Geprüft wird alles, was übermittelt würde: Absender, Betreff, Empfängerzeile und der gesamte übermittelte Textauszug.

**Die Liste steht vor der Freigabe:** Auf der Einwilligungsseite sieht und ändert jedes Mitglied die Stichwörter, bevor es zustimmt; sie gilt ab der Zustimmung, es geht also keine Mail unkontrolliert an die KI.

Der Admin pflegt die **Standardliste** (Admin → Mails → KI-Stichwortliste). Jedes Mitglied sieht sie im Mail-Tab unter *Überblick → Stichwörter*, kann sie
für sich ändern und mit **„Standardliste wiederherstellen“** per Klick zurückholen. Mit dem Haken *„Mitglieder dürfen die Liste für sich ändern“* (Admin) lässt sich einstellen,
ob eigene Listen die Standardliste ersetzen (Vorgabe) oder sie nur ergänzen. Der **Filter** über der Mailliste („Mails ausblenden, deren Absender oder Betreff … enthält“, z. B. Rundmails und Ankündigungen) ist davon getrennt: Er blendet Mails nur aus (Optionen „ausblenden“ und „Filter aus“); ausgeblendete Mails werden auch nicht an die KI übermittelt.

## Schreibweise

| Eintrag | Wirkung |
|---|---|
| `Krankmeld` | Wortanfang, Groß-/Kleinschreibung egal: trifft „Krankmeldung“, nicht „Schrankmeldung“ |
| `PIN` (bis 4 Zeichen) | nur als ganzes Wort |
| `anwalt@kanzlei.de` | genau diese Absenderadresse (auch im Text/Empfängerfeld) |
| `@krankenkasse.de` | alle Absender dieser Domain, Subdomains eingeschlossen |
| `Betreff:vertraulich` | nur im Betreff, als ganzes Wort (auch „vertrauliche“, „vertraulichen“ …) |

## Aktuelle Standardliste

```
Betreff:vertraulich, Betreff:intern, Betreff:persönlich,
Krankmeldung, Arbeitsunfähigkeit, Diagnose, Arztbrief, Schwerbehinder, Depression, Todesfall,
Kündigung, Lohnabrechnung, Personalakte,
Kontoauszug, Kreditkarte, Zugangsdaten, Steuernummer, Personalausweis, Geburtsurkunde, Datenschutzvorfall
```

Im Admin-Formular stellt der Haken „Vorgabeliste wiederherstellen“ diese Liste wieder her.

## Weitere Vorschläge (bei Bedarf in die Liste kopieren)

Zu allgemeine Wörter (z. B. „vertraulich“ im Text, „Gehalt“, „PIN“) sperren schnell fast jede Mail, zum Beispiel wegen Mailfußzeilen: lieber wenige, gezielte Begriffe wählen.
Im Überblick steht bei jeder gesperrten Mail der auslösende Eintrag.

**Recht** (in der Standardliste nicht enthalten; früher vorgesehen, wenn Rechtsstreitigkeiten und ähnliche Vorgänge Dritter nicht an die KI gehen sollen):

```
Rechtsanwalt, Abmahnung, Mahnbescheid, Strafanzeige, Staatsanwalt, Unterlassungserklärung, Ausschlussverfahren
```

Eng verwandte, früher ebenfalls vorgesehene Wörter (breiter, deshalb mit mehr Treffern): `Anwalt, Klage, Gericht`

**Gesundheit und Trauer** (breiter): `krank, Attest, Klinik, Krankenhaus, Operation, Therapie, Reha, Trauer, Beerdigung, Testergebnis`

**Personal** (breiter): `Bewerbung, Gehalt, Arbeitszeugnis`

**Finanzen und Zugangsdaten** (breiter): `IBAN, Passwort, PIN, TAN`

**Vertraulichkeit im ganzen Text** (Vorsicht, Mailfußzeilen): `vertraulich, nicht weitergeben`
