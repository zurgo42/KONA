<?php
/**
 * MinD-Referentenliste - Modernisierte Version
 * Hauptdatei für die Referentenverwaltung
 */

// Session starten
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Includes
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/Security.php';
require_once __DIR__ . '/includes/Mailer.php';
require_once __DIR__ . '/includes/Ldap.php';

/** Einfache Fehlerseite (ohne Datenbank) */
function refFehlerseite(int $status, string $titel, string $text): void {
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
       . '<title>' . Security::escape($titel) . '</title><link rel="stylesheet" href="css/referenten.css"></head><body><div class="container">'
       . '<main class="main-content"><div class="alert alert-error"><h2>' . Security::escape($titel) . '</h2><p>' . Security::escape($text) . '</p></div></main></div></body></html>';
    exit;
}

if (!REF_CONFIG_VORHANDEN) {
    refFehlerseite(500, 'Konfiguration fehlt', 'Die Datei config.php fehlt im Ordner referenten. Bitte config.php.example nach config.php kopieren und ausfüllen (siehe setup.php).');
}

// Benutzer-Authentifizierung: Mitgliedsnummer vom Webserver (REMOTE_USER) oder, nur zum Testen, fest aus der Konfiguration
$mNr = null;
if (REF_AUTH_MODE === 'test' && REF_TEST_MNR !== '') {
    $mNr = REF_TEST_MNR;
} else {
    $mNr = $_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? null;
}
$mNr = is_string($mNr) ? trim($mNr) : null;
if (!$mNr) {
    refFehlerseite(403, 'Nicht angemeldet', 'Die Mitgliedsnummer konnte nicht ermittelt werden. Bitte über die geschützte Mitgliederseite anmelden.');
}

// Initialisierung (Datenbank)
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/ReferentenModel.php';
try {
    $model = new ReferentenModel();
    $model->countActiveVortraege();   // prüft Verbindung und Tabellen
} catch (Throwable $e) {
    error_log('Referenten Datenbankfehler: ' . $e->getMessage());
    refFehlerseite(500, 'Datenbankfehler', 'Die Datenbank ist nicht erreichbar oder die Tabellen fehlen. Bitte setup.php aufrufen bzw. die Zugangsdaten in config.php prüfen.');
}
$errors = [];
$messages = [];
$istAdmin = refIstAdmin($mNr);

// Logging
if ($mNr) {
    Security::logAccess($mNr, 'referenten_access');
}

// Konstanten
$kategorien = [
    "", "Naturwissenschaft", "Psycho-/Soziologie", "Pädagogik/Erziehung",
    "Philosophisches", "Intelligenz, Hochbegabung", "Medizin, Gesundheit",
    "Berufsleben", "Recht", "Musik", "Kunst, Kreatives", "Hobby, Fertigkeiten",
    "Lebenshilfe, Praktisches", "Reisen, Bildung", "Sonstiges"
];

$wasOptionen = [
    "Vortrag", "Kurzvortrag mit Diskussion", "Moderierte Diskussion",
    "Workshop", "Seminar", "Performance", "Sonstiges - siehe Inhalt"
];

$regionOptionen = [
    "bundesweit", "eher im Norden", "eher im Westen", "eher im Osten",
    "in der Mitte Deutschlands", "eher im Süden",
    "in meinem LocSec-Gebiet und ggf. angrenzend",
    "nur in der Nähe zu meinem Wohnort", "auf Anfrage"
];

// Steuerung
// 0 Formular, 4 Liste, 11 neu speichern, 15 Angebot ändern, 16 nur persönliche Daten, 17 Details (AJAX)
// Administrator: 20 Angebot bearbeiten, 21 speichern, 23 (de)aktivieren, 24 löschen, 30 Rundmail, 31 Rundmail senden
$steuer = $_GET['steuer'] ?? $_POST['steuer'] ?? 0;
$steuer = (int)$steuer;

// AJAX-Request für Vortragsdetails
if ($steuer === 17) {
    $id = (int)($_GET['ID'] ?? 0);
    $requestMNr = $_GET['MNr'] ?? '';

    if ($id > 0) {
        $vortrag = $model->getVortrag($id);
        $person = $model->getPersonData($requestMNr);
        if ($vortrag && !$person) {
            // Angebot ohne Eintrag in Refname: Detail trotzdem anzeigen
            $person = ['MNr' => $vortrag['MNr'], 'Titel' => '', 'Vorname' => '', 'Name' => '(keine Personendaten)', 'PLZ' => '', 'Ort' => '', 'Beruf' => '', 'Telefon' => '', 'eMail' => ''];
        }

        if ($vortrag && $person) {
            include __DIR__ . '/templates/vortrag_detail.php';
        }
    }
    exit;
}

/** Angebotsfelder aus dem Formular */
function refVortragAusPost(int $steuer): array {
    return [
        'Was' => Security::cleanInput($_POST['Was'] ?? ''),
        'Wo' => Security::cleanInput($_POST['Wo'] ?? ''),
        'Entf' => (int)($_POST['Entf'] ?? 0),
        'Thema' => Security::cleanInput($_POST['Thema'] ?? ''),
        'Inhalt' => Security::cleanInput($_POST['Inhalt'] ?? ''),
        'Kategorie' => Security::cleanInput($_POST['Kategorie'] ?? ''),
        'Equipment' => Security::cleanInput($_POST['Equipment'] ?? ''),
        'Dauer' => Security::cleanInput($_POST['Dauer'] ?? ''),
        'Kompetenz' => Security::cleanInput($_POST['Kompetenz'] ?? ''),
        'Bemerkung' => Security::cleanInput($_POST['Bemerkung'] ?? ''),
        // Neue Angebote sind sofort aktiv (das Häkchen gibt es nur beim Bearbeiten)
        'aktiv' => ($steuer === 11 || isset($_POST['aktiv'])) ? 1 : 0,
        'IP' => Security::getClientIP()
    ];
}

$offeneId = 0;          // Angebot, das im Formular aufgeklappt bleibt
$offenerBereich = '';   // 'daten' oder 'neu'
$vortragToEdit = null;
$mailFilter = [];
$mailBetreff = '';
$mailText = '';

// POST-Verarbeitung
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF-Schutz
    if (!isset($_POST['csrf_token']) || !Security::verifyCSRFToken($_POST['csrf_token'])) {
        $errors[] = "Sicherheitsfehler. Bitte laden Sie die Seite neu.";
        $steuer = 0;
    } else {
        // Speichern von Daten (11 = neu, 15 = Angebot ändern, 16 = nur persönliche Daten)
        if ($steuer === 11 || $steuer === 15 || $steuer === 16) {
            try {
                // Persönliche Daten
                if (!empty($_POST['Name'])) {
                    $personData = [
                        'MNr' => $mNr,
                        'Vorname' => Security::cleanInput($_POST['Vorname'] ?? ''),
                        'Name' => Security::cleanInput($_POST['Name'] ?? ''),
                        'Titel' => Security::cleanInput($_POST['Titel'] ?? ''),
                        'PLZ' => Security::cleanInput($_POST['PLZ'] ?? ''),
                        'Ort' => Security::cleanInput($_POST['Ort'] ?? ''),
                        'Gebj' => Security::cleanInput($_POST['Gebj'] ?? ''),
                        'Beruf' => Security::cleanInput($_POST['Beruf'] ?? ''),
                        'Telefon' => Security::cleanInput($_POST['Telefon'] ?? ''),
                        'eMail' => Security::cleanInput($_POST['eMail'] ?? '')
                    ];

                    if (!empty($personData['eMail']) && !Security::isValidEmail($personData['eMail'])) {
                        $errors[] = "Ungültige E-Mail-Adresse";
                    }

                    if (empty($errors)) {
                        $model->savePersonData($personData);
                        if ($steuer === 16) {
                            $messages[] = "Deine Daten wurden gespeichert.";
                        }
                    }
                }

                // Vortragsdaten
                if (!empty($_POST['Thema']) && empty($errors)) {
                    $vortragData = refVortragAusPost($steuer);
                    $vortragData['MNr'] = $mNr;

                    if ($steuer === 11) {
                        if ($model->saveVortrag($vortragData)) {
                            $messages[] = "Vortrag wurde erfolgreich gespeichert.";
                        }
                    } elseif ($steuer === 15) {
                        $id = (int)($_POST['ID'] ?? 0);
                        if ($id > 0 && $model->updateVortrag($id, $mNr, $vortragData)) {
                            $messages[] = "Vortrag wurde erfolgreich aktualisiert.";
                            $offeneId = $id;
                        }
                    }
                }
                if ($steuer === 16) {
                    $offenerBereich = 'daten';
                }
            } catch (Exception $e) {
                $errors[] = "Fehler beim Speichern: " . $e->getMessage();
                error_log("Referenten Save Error: " . $e->getMessage());
            }
            if ($steuer !== 4) {
                $steuer = 0;
            }
        }

        // Administrator-Aktionen
        if (in_array($steuer, [21, 23, 24, 31, 41], true) && !$istAdmin) {
            $errors[] = "Keine Berechtigung.";
            $steuer = 0;
        } elseif ($steuer === 21) {
            $id = (int)($_POST['ID'] ?? 0);
            $alt = $id > 0 ? $model->getVortrag($id) : null;
            if ($alt && !empty($_POST['Thema'])) {
                $data = refVortragAusPost(15);
                try {
                    $model->updateVortragAdmin($id, $data);
                    $messages[] = "Angebot \"" . $data['Thema'] . "\" wurde gespeichert.";
                    Security::logAccess($mNr, 'referenten_admin_edit_' . $id);
                } catch (Exception $e) {
                    $errors[] = "Fehler beim Speichern: " . $e->getMessage();
                }
            } else {
                $errors[] = "Angebot nicht gefunden oder Thema leer.";
            }
            $steuer = 4;
        } elseif ($steuer === 23) {
            $id = (int)($_POST['ID'] ?? 0);
            $alt = $id > 0 ? $model->getVortrag($id) : null;
            if ($alt) {
                $neu = $alt['aktiv'] ? 0 : 1;
                $model->setAktiv($id, $neu);
                $messages[] = "Angebot \"" . $alt['Thema'] . "\" ist jetzt " . ($neu ? 'aktiv' : 'deaktiviert') . ".";
                Security::logAccess($mNr, 'referenten_admin_aktiv_' . $id . '_' . $neu);
            }
            $steuer = 4;
        } elseif ($steuer === 24) {
            $id = (int)($_POST['ID'] ?? 0);
            $alt = $id > 0 ? $model->getVortrag($id) : null;
            if ($alt) {
                $model->deleteVortrag($id);
                $messages[] = "Angebot \"" . $alt['Thema'] . "\" wurde gelöscht.";
                Security::logAccess($mNr, 'referenten_admin_delete_' . $id);
            }
            $steuer = 4;
        } elseif ($steuer === 41) {
            // Mitgliederabgleich: Aktion für die gewählten Personen, die laut LDAP nicht (mehr) Mitglied sind
            $gewaehlt = array_values(array_unique(array_map('strval', (array)($_POST['empf'] ?? []))));
            $aktion = (string)($_POST['aktion'] ?? '');
            if (!$gewaehlt || !in_array($aktion, ['deaktivieren', 'loeschen'], true)) {
                $errors[] = "Bitte Personen und eine Aktion wählen.";
            } else {
                // Sicherheitsnetz: nur wirklich nicht gefundene Personen bearbeiten (Prüfung jetzt erneut)
                $alle = array_column($model->getAllePersonen(), 'MNr');
                $pr = RefLdap::pruefen($alle);
                if (isset($pr['error'])) {
                    $errors[] = $pr['error'];
                } else {
                    $n = 0; $abgelehnt = 0;
                    foreach ($gewaehlt as $m) {
                        if (!array_key_exists($m, $pr['mitglieder']) || $pr['mitglieder'][$m] === true) { $abgelehnt++; continue; }
                        if ($aktion === 'deaktivieren') { $model->deaktiviereAngeboteVon($m); $n++; }
                        else { if ($model->deletePersonMitAngeboten($m)) $n++; }
                        Security::logAccess($mNr, 'referenten_admin_abgleich_' . $aktion . '_' . $m);
                    }
                    $messages[] = $n . ($aktion === 'deaktivieren' ? " Person(en): Angebote deaktiviert." : " Person(en) samt Angeboten gelöscht.");
                    if ($abgelehnt) $errors[] = $abgelehnt . " Auswahl(en) nicht bearbeitet (laut LDAP Mitglied oder nicht mehr vorhanden).";
                }
            }
            $steuer = 40;
        } elseif ($steuer === 31) {
            // Rundmail senden
            $mailFilter = array_values(array_intersect((array)($_POST['f'] ?? []), ['aktiv', 'deaktiviert', 'ohne']));
            $mailBetreff = Security::cleanInput($_POST['betreff'] ?? '');
            $mailText = trim(str_replace("\r", '', (string)($_POST['text'] ?? '')));
            $gewaehlt = array_map('strval', (array)($_POST['empf'] ?? []));
            if (($_POST['aktion'] ?? '') === 'loeschen') {
                // Referenten ohne Angebot löschen (Personen mit Angebot werden nie gelöscht)
                $geloescht = 0;
                foreach ($gewaehlt as $m) {
                    if ($model->deletePersonOhneAngebote($m)) {
                        $geloescht++;
                        Security::logAccess($mNr, 'referenten_admin_delete_person_' . $m);
                    }
                }
                $messages[] = $geloescht . " Referent(en) ohne Angebot gelöscht.";
                if ($geloescht < count($gewaehlt)) {
                    $errors[] = (count($gewaehlt) - $geloescht) . " Auswahl(en) nicht gelöscht (Person hat noch Angebote oder existiert nicht mehr).";
                }
            } elseif (REF_MAIL_FROM === '') {
                $errors[] = "Kein Absender: REF_MAIL_FROM in config.php eintragen.";
            } elseif ($mailBetreff === '' || $mailText === '' || !$gewaehlt) {
                $errors[] = "Bitte Betreff, Text und mindestens einen Empfänger angeben.";
            } else {
                $ok = 0; $fehl = [];
                foreach ($model->getReferentenFuerMail($mailFilter) as $r) {
                    if (!in_array((string)$r['MNr'], $gewaehlt, true)) continue;
                    $liste = '';
                    foreach ($r['mail_themen'] as $t) { $liste .= '- ' . $t['Thema'] . "\n"; }
                    if ($liste === '') { $liste = "- (derzeit kein Angebot eingetragen)\n"; }
                    $text = strtr($mailText, [
                        '{THEMEN}' => rtrim($liste),
                        '{VORNAME}' => $r['Vorname'],
                        '{NAME}' => trim($r['Vorname'] . ' ' . $r['Name']),
                        '{URL}' => REF_URL,
                    ]);
                    if (RefMailer::senden((string)$r['eMail'], $mailBetreff, $text)) { $ok++; }
                    else { $fehl[] = trim($r['Vorname'] . ' ' . $r['Name']); }
                }
                $messages[] = $ok . " Mail(s) versendet.";
                if ($fehl) { $errors[] = "Nicht versendet (keine/ungültige E-Mail-Adresse oder Mailserver-Fehler): " . implode(', ', $fehl); }
                Security::logAccess($mNr, 'referenten_rundmail_' . $ok);
            }
            $steuer = 30;
        }
    }
}

// Anzahl aktiver Vorträge
$anzaktive = $model->countActiveVortraege();

// Daten für Formular vorbereiten
$personDaten = $model->getPersonData($mNr) ?: ['MNr' => $mNr];
$meineVortraege = $model->getVortraegeByMNr($mNr);
$hatDaten = !empty($personDaten['Name']);

// View-Variablen
$csrfToken = Security::generateCSRFToken();
$pageTitle = "MinD-Referentenliste";

// Template einbinden
if ($steuer === 4) {
    // Liste anzeigen
    $zeige = (string)($_GET['zeige'] ?? $_POST['zeige'] ?? 'aktiv');
    if (!$istAdmin || !in_array($zeige, ['inaktiv', 'alle'], true)) {
        $zeige = 'aktiv';
    }
    $vortraege = $model->getAllActiveVortraege($zeige);
    $meinePLZ = $personDaten['PLZ'] ?? '';
    $entfernungen = [];
    if ($meinePLZ !== '') {
        foreach ($vortraege as $v) {
            $entfernungen[$v['ID']] = $model->calculateDistance($meinePLZ, $v['PLZ']);
        }
        if (!array_filter($entfernungen, function ($e) { return $e !== null; })) {
            $entfernungen = [];   // keine Entfernungen berechenbar (PLZ-Tabelle leer)
        }
    }
    include __DIR__ . '/templates/liste.php';
} elseif ($istAdmin && $steuer === 20) {
    $vortragToEdit = $model->getVortrag((int)($_GET['ID'] ?? $_POST['ID'] ?? 0));
    if ($vortragToEdit) {
        $referentToEdit = $model->getPersonData($vortragToEdit['MNr']) ?: [];
        include __DIR__ . '/templates/admin_edit.php';
    } else {
        $errors[] = "Angebot nicht gefunden.";
        $vortraege = $model->getAllActiveVortraege('aktiv');
        $meinePLZ = ''; $entfernungen = []; $zeige = 'aktiv';
        include __DIR__ . '/templates/liste.php';
    }
} elseif ($istAdmin && $steuer === 40) {
    $abgleichFehler = '';
    $nichtMitglieder = [];
    $personenGesamt = 0;
    if (!REF_LDAP_ENABLED) {
        $abgleichFehler = 'Der Mitgliederabgleich ist nicht aktiviert: REF_LDAP_ENABLED und die REF_LDAP_*-Einstellungen in config.php eintragen.';
    } else {
        $personen = $model->getAllePersonen();
        $personenGesamt = count($personen);
        $pr = RefLdap::pruefen(array_column($personen, 'MNr'));
        if (isset($pr['error'])) {
            $abgleichFehler = $pr['error'];
        } else {
            foreach ($personen as $p) {
                if (($pr['mitglieder'][$p['MNr']] ?? false) !== true) $nichtMitglieder[] = $p;
            }
        }
    }
    include __DIR__ . '/templates/admin_abgleich.php';
} elseif ($istAdmin && $steuer === 30) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $mailFilter = array_values(array_intersect((array)($_GET['f'] ?? ['deaktiviert']), ['aktiv', 'deaktiviert', 'ohne']));
    }
    $mailReferenten = $model->getReferentenFuerMail($mailFilter);
    if ($mailBetreff === '') {
        $mailBetreff = REF_MAIL_BETREFF;
    }
    if ($mailText === '') {
        $mailText = REF_MAIL_TEXT;
    }
    include __DIR__ . '/templates/admin_mail.php';
} else {
    include __DIR__ . '/templates/formular.php';
}
