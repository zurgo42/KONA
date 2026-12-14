<?php
/**
 * pseudo_cron.php - Cron-Job-Ersatz für Hosting ohne minütliche Cron-Jobs
 *
 * Wird in index.php eingebunden und läuft bei jedem Seitenaufruf
 * Prüft ob genug Zeit vergangen ist und führt dann Reminder-Check aus
 *
 * Performance: Nur 1x pro Minute, auch bei vielen Seitenaufrufen
 */

// Nur ausführen wenn nicht CLI
if (php_sapi_name() === 'cli') {
    return;
}

// Lock-File-Pfad
$lock_file = __DIR__ . '/pseudo_cron.lock';
$lock_timeout = 60; // Sekunden zwischen Ausführungen

// Prüfen ob genug Zeit vergangen ist
$should_run = false;

if (!file_exists($lock_file)) {
    $should_run = true;
} else {
    $last_run = intval(file_get_contents($lock_file));
    if ($last_run === 0) {
        // Datei existiert aber ist leer oder korrupt
        $should_run = true;
    } else {
        $time_since_last = time() - $last_run;
        if ($time_since_last >= $lock_timeout) {
            $should_run = true;
        }
    }
}

// Nur ausführen wenn Intervall abgelaufen
if ($should_run) {
    // Lock-File SOFORT aktualisieren (verhindert Race Conditions)
    file_put_contents($lock_file, time());

    // Meeting-Erinnerungen im Hintergrund ausführen
    try {
        // Prüfen ob $pdo verfügbar ist (aus index.php)
        if (!isset($pdo)) {
            return; // Kein Fehler - einfach überspringen
        }

        // Prüfen ob notifications_functions.php geladen wurde
        if (!function_exists('send_meeting_reminder')) {
            // Nachladen falls noch nicht vorhanden
            if (file_exists(__DIR__ . '/notifications_functions.php')) {
                require_once __DIR__ . '/notifications_functions.php';
            } else {
                return; // Funktion nicht verfügbar
            }
        }

        // Prüfen ob svnotifications Tabelle existiert
        $table_check = @$pdo->query("SHOW TABLES LIKE 'svnotifications'");
        if (!$table_check || $table_check->rowCount() === 0) {
            // Tabelle existiert noch nicht - Migration wurde nicht ausgeführt
            return; // Kein Fehler - einfach überspringen
        }

        // Meetings in 15-45 Minuten finden (breites Fenster für Pseudo-Cron)
        // Verhindert verpasste Erinnerungen bei seltenen Seitenaufrufen
        $stmt = $pdo->query("
            SELECT meeting_id, meeting_name, meeting_date
            FROM svmeetings
            WHERE status IN ('preparation', 'active')
            AND meeting_date BETWEEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) AND DATE_ADD(NOW(), INTERVAL 45 MINUTE)
            AND meeting_id NOT IN (
                SELECT DISTINCT related_meeting_id
                FROM svnotifications
                WHERE type = 'reminder'
                AND related_meeting_id IS NOT NULL
                AND created_at > DATE_SUB(NOW(), INTERVAL 2 HOUR)
            )
        ");

        $meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Erinnerungen versenden
        foreach ($meetings as $meeting) {
            send_meeting_reminder($pdo, $meeting['meeting_id']);
        }

        // Optional: In Log-Datei schreiben
        if (count($meetings) > 0) {
            $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: " . count($meetings) . " Reminder(s) sent\n";
            @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
        }

        // ---- Audit-Log: Einträge älter als 180 Tage entfernen (Datenschutz, begrenztes Wachstum) ----
        try {
            if ($pdo->query("SHOW TABLES LIKE 'svaudit_log'")->fetchColumn() !== false) {
                $pdo->exec("DELETE FROM svaudit_log WHERE logged_at < DATE_SUB(NOW(), INTERVAL 180 DAY) LIMIT 500");
            }
        } catch (\Throwable $e) {
            error_log('Audit-Log-Bereinigung: ' . $e->getMessage());
        }

        // ---- Zahlungsfreigaben: Abrechnungsdaten täglich ab 4 Uhr aus der Mitgliederdatenbank holen ----
        try {
            if (function_exists('sv_module_enabled') && sv_module_enabled($pdo, 'freigaben') && file_exists(__DIR__ . '/freigaben_helper.php')) {
                require_once __DIR__ . '/freigaben_helper.php';
                if (!function_exists('multipartmail') && file_exists(__DIR__ . '/mail_functions.php')) require_once __DIR__ . '/mail_functions.php';
                freigaben_tabellen_sicherstellen($pdo);
                if (freigaben_import_aktiv($pdo) && freigaben_import_faellig($pdo)) {
                    freigaben_import_lauf($pdo);
                }
            }
        } catch (\Throwable $e) {
            @file_put_contents(__DIR__ . '/pseudo_cron.log', "[" . date('Y-m-d H:i:s') . "] Freigaben-Import: " . $e->getMessage() . "\n", FILE_APPEND);
        }

        // ---- Abstimmungsfrist-Check ----
        // Abstimmungsdauer aus svconfig lesen (Default: 7 Tage)
        $dauer_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'bart_B_abstimmung_tage' LIMIT 1");
        $abstimmung_dauer = $dauer_stmt ? (int)($dauer_stmt->fetchColumn() ?: 7) : 7;

        // Grenz-Datum (= Datum vor $abstimmung_dauer Tagen)
        $grenz_date = date('Y-m-d', strtotime("-{$abstimmung_dauer} days"));
        $grenz_yymmdd = date('ymd', strtotime("-{$abstimmung_dauer} days"));

        // Alle B-Anträge suchen, deren Abstimmungsfrist abgelaufen ist.
        // Nur Anträge mit gesetztem b_date auswerten – b_date enthält das tatsächliche
        // Datum der Einstellung zur Abstimmung (A→B). Das Datum aus der antrnr-Nummer
        // ist das Erstelldatum des A-Antrags und darf NICHT als Fallback verwendet
        // werden, weil zwischen Erstellung und Abstimmungsstart beliebig viel Zeit
        // vergehen kann.
        if (defined('TABLE_ANTRAEGE')) {
            $b_stmt = @$pdo->query("
                SELECT antrnr,
                       VBedenk1, Votum1, VBedenk2, Votum2, VBedenk3, Votum3,
                       VBedenk4, Votum4, VBedenk5, Votum5, VBedenk6, Votum6
                FROM " . TABLE_ANTRAEGE . "
                WHERE antrnr LIKE 'B%'
                  AND LENGTH(antrnr) >= 8
                  AND b_date IS NOT NULL
                  AND b_date < '" . $grenz_date . "' /* volle Abstimmungsdauer: Auswertung erst am Tag nach dem letzten Abstimmungstag */
            ");

            if ($b_stmt) {
                // voting_helper.php laden falls noch nicht geschehen
                if (!function_exists('auswerten_abstimmung')) {
                    $helper = __DIR__ . '/voting_helper.php';
                    if (file_exists($helper)) require_once $helper;
                    // member_functions.php wird von beschluss_annehmen() benötigt
                    if (file_exists(__DIR__ . '/member_functions.php')) {
                        require_once __DIR__ . '/member_functions.php';
                    }
                }

                $ausgewertet = 0;
                foreach ($b_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    // Prüfen ob eine Bedenkzeit noch aktiv ist
                    $bedenkzeit_aktiv = false;
                    for ($i = 1; $i <= 6; $i++) {
                        if ((int)($row["Votum$i"] ?? 0) === 5
                            && !empty($row["VBedenk$i"])
                            && strtotime($row["VBedenk$i"]) > time()) {
                            $bedenkzeit_aktiv = true;
                            break;
                        }
                    }

                    if (!$bedenkzeit_aktiv && function_exists('auswerten_abstimmung')) {
                        auswerten_abstimmung($pdo, $row['antrnr'], true);
                        $ausgewertet++;
                    }
                }

                if ($ausgewertet > 0) {
                    $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$ausgewertet} Abstimmung(en) nach Fristablauf ausgewertet\n";
                    @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
                }
            }
        }

        // ---- Automatische Einstellung zur Abstimmung (Option am Antrag, nach Ablauf der Wartezeit) ----
        if (file_exists(__DIR__ . '/antrag_auto_abstimmung.php')) {
            require_once __DIR__ . '/antrag_auto_abstimmung.php';
            $auto_n = auto_abstimmung_pruefen($pdo);
            if ($auto_n > 0) {
                @file_put_contents(__DIR__ . '/pseudo_cron.log', "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$auto_n} Antrag/Anträge automatisch zur Abstimmung gestellt\n", FILE_APPEND);
            }
        }

        // ---- Abstimmungs-Erinnerung (ca. 24 h vor Fristablauf, nicht abschaltbar) ----
        if (file_exists(__DIR__ . '/voting_reminder.php')) {
            require_once __DIR__ . '/voting_reminder.php';
            $vr_sent = send_voting_deadline_reminders($pdo);
            if ($vr_sent > 0) {
                @file_put_contents(__DIR__ . '/pseudo_cron.log', "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$vr_sent} Abstimmungs-Erinnerung(en) versendet\n", FILE_APPEND);
            }
        }

        // ---- Agenda-Erinnerungsmail-Check ----
        // Sitzungen finden, bei denen der Antragsschluss abgelaufen ist,
        // Erinnerungsmail aktiviert und noch nicht versendet wurde
        $col_check = @$pdo->query("SHOW COLUMNS FROM svmeetings LIKE 'send_agenda_reminder'");
        if ($col_check && $col_check->fetch()) {
            $remind_stmt = @$pdo->query("
                SELECT meeting_id
                FROM svmeetings
                WHERE send_agenda_reminder = 1
                  AND agenda_reminder_sent = 0
                  AND submission_deadline IS NOT NULL
                  AND submission_deadline <= NOW()
                  AND status IN ('preparation', 'active')
            ");

            if ($remind_stmt) {
                // mail_functions.php laden falls noch nicht geschehen
                if (!function_exists('send_agenda_reminder_mail')) {
                    $mail_file = __DIR__ . '/mail_functions.php';
                    if (file_exists($mail_file)) require_once $mail_file;
                }
                // member_functions.php für get_member_by_id() benötigt
                if (!function_exists('get_member_by_id') && file_exists(__DIR__ . '/member_functions.php')) {
                    require_once __DIR__ . '/member_functions.php';
                }

                // Basis-URL ermitteln (für Links in der Mail)
                $base_url = '';
                if (isset($_SERVER['HTTP_HOST'])) {
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $base_url = $scheme . '://' . $_SERVER['HTTP_HOST'] . (defined('STANDALONE_PATH') ? STANDALONE_PATH : '');
                }

                $reminded = 0;
                foreach ($remind_stmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
                    if (function_exists('send_agenda_reminder_mail')) {
                        $sent = send_agenda_reminder_mail($pdo, (int)$mid, $base_url);
                        if ($sent >= 0) $reminded++;
                    }
                }

                if ($reminded > 0) {
                    $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$reminded} Agenda-Erinnerungsmail(s) versendet\n";
                    @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
                }
            }
        }

        // ---- Monatliche Protokoll-Archivierung ----
        // Beim Monatswechsel: protokoll → YYYYMMprotokoll, neue leere Tabelle anlegen
        $aktueller_monat = date('Ym'); // z.B. "202601"
        try {
            $last_arch_stmt = $pdo->query(
                "SELECT config_value FROM svconfig WHERE config_key = 'protokoll_last_archive' LIMIT 1"
            );
            // fetchColumn() returns false (not null/empty) when the row doesn't exist
            $last_archive = $last_arch_stmt ? $last_arch_stmt->fetchColumn() : false;

            // Tabelle protokoll existiert prüfen
            $tbl_check = $pdo->query("SHOW TABLES LIKE 'protokoll'");
            $protokoll_exists = $tbl_check && $tbl_check->rowCount() > 0;

            if ($last_archive === false) {
                // Schlüssel existiert noch nicht → initialisieren, kein Archiv anlegen
                $pdo->prepare(
                    "INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                     VALUES ('protokoll_last_archive', ?, 'text', 'Letzter archivierter Protokoll-Monat (YYYYMM)', 'system')
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)"
                )->execute([$aktueller_monat]);
            } elseif ($protokoll_exists && $last_archive !== $aktueller_monat) {
                $archiv_name = $aktueller_monat . 'protokoll'; // z.B. "202601protokoll"

                // Archivtabelle anlegen und Daten kopieren
                $pdo->exec("CREATE TABLE IF NOT EXISTS `{$archiv_name}` LIKE protokoll");
                $pdo->exec("INSERT INTO `{$archiv_name}` SELECT * FROM protokoll");
                $pdo->exec("TRUNCATE TABLE protokoll");

                // letzten Archivmonat merken (INSERT … ON DUPLICATE KEY damit es auch klappt
                // wenn der Schlüssel zwischenzeitlich gelöscht wurde)
                $pdo->prepare(
                    "INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                     VALUES ('protokoll_last_archive', ?, 'text', 'Letzter archivierter Protokoll-Monat (YYYYMM)', 'system')
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)"
                )->execute([$aktueller_monat]);

                $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: protokoll archiviert als {$archiv_name}\n";
                @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
            }
        } catch (Exception $e) {
            $error_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron Archiv-Fehler: " . $e->getMessage() . "\n";
            @file_put_contents(__DIR__ . '/pseudo_cron.log', $error_msg, FILE_APPEND);
        }

        // ---- Abgelaufene Meeting-Benachrichtigungen automatisch auf gelesen setzen ----
        // Typ 'meeting' oder 'reminder', Sitzung > 1 Stunde vorbei → is_read = 1
        $expired = @$pdo->exec("
            UPDATE svnotifications n
            JOIN svmeetings m ON n.related_meeting_id = m.meeting_id
            SET n.is_read = 1
            WHERE n.is_read = 0
              AND n.related_meeting_id IS NOT NULL
              AND n.type IN ('meeting', 'reminder')
              AND m.meeting_date < DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");
        if ($expired > 0) {
            $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$expired} abgelaufene Meeting-Benachrichtigung(en) auf gelesen gesetzt\n";
            @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
        }

        // ---- Leere Antrags-Stubs bereinigen ----
        // A-Anträge ohne Titel und Beschluss, die älter als 3 Stunden sind (Keep-Alive hält offene Entwürfe aktuell):
        // entstehen wenn der User den Typ wählt aber dann zurücknavigiert.
        if (defined('TABLE_ANTRAEGE')) {
            $deleted_stubs = @$pdo->exec("
                DELETE FROM " . TABLE_ANTRAEGE . "
                WHERE antrnr LIKE 'A%'
                  AND (titel IS NULL OR titel = '')
                  AND (beschluss IS NULL OR beschluss = '')
                  AND lzugriff < DATE_SUB(NOW(), INTERVAL 3 HOUR)
            ");
            if ($deleted_stubs > 0) {
                $log_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron: {$deleted_stubs} leere Antrags-Stub(s) gelöscht\n";
                @file_put_contents(__DIR__ . '/pseudo_cron.log', $log_msg, FILE_APPEND);
            }
        }

        // ---- E-Mail-Benachrichtigungen verarbeiten ----
        try {
        if (!function_exists('nm_process_immediate')) {
            $nm_file = __DIR__ . '/notification_mailer.php';
            if (file_exists($nm_file)) require_once $nm_file;
        }
        if (function_exists('nm_process_immediate')) {
            // Sofort-Nachrichten verarbeiten (jede Minute)
            nm_process_immediate($pdo);

            // Digest einmal täglich nach der konfigurierten Stunde versenden
            $dh_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'notification_digest_hour' LIMIT 1");
            $digest_hour = $dh_stmt ? (int)($dh_stmt->fetchColumn() ?: 18) : 18;

            $ld_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'nm_last_digest_date' LIMIT 1");
            $nm_last_digest_row = $ld_stmt ? $ld_stmt->fetchColumn() : false;
            $nm_last_digest = ($nm_last_digest_row !== false) ? (string)$nm_last_digest_row : '';

            $today_d = date('Y-m-d');
            if ($nm_last_digest !== $today_d && (int)date('H') >= $digest_hour) {
                nm_process_digest($pdo);
                $pdo->prepare(
                    "INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                     VALUES ('nm_last_digest_date', ?, 'text', 'Datum des letzten Digest-Versands', 'notifications')
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)"
                )->execute([$today_d]);
            }
        }
        } catch (\Throwable $e) {
            $error_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron NM-Fehler: " . $e->getMessage() . "\n";
            @file_put_contents(__DIR__ . '/pseudo_cron.log', $error_msg, FILE_APPEND);
        }

    } catch (Exception $e) {
        // Fehler loggen aber nicht ausgeben (um Seite nicht zu stören)
        $error_msg = "[" . date('Y-m-d H:i:s') . "] Pseudo-Cron Error: " . $e->getMessage() . "\n";
        @file_put_contents(__DIR__ . '/pseudo_cron.log', $error_msg, FILE_APPEND);
        // Wichtig: Exception nicht weiterwerfen - Seite soll normal laden
    }
}
