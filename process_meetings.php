<?php
/**
 * process_meetings.php - Meeting-Verwaltung (Business Logic)
 * Bereinigt: 29.10.2025 01:00 MEZ
 * 
 * Verarbeitet alle POST-Anfragen für Meeting-Verwaltung
 * Trennung von Business-Logik und Präsentation (MVC-Prinzip)
 * 
 * WICHTIG: Diese Datei wird direkt aufgerufen und benötigt eigene Session
 * Voraussetzungen: config.php, functions.php
 */

// Nur POST-Requests erlauben
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die('Nur POST-Requests erlaubt');
}

require_once 'config.php';
require_once 'functions.php';
require_once 'protokoll_helper.php';

// Session starten (falls noch nicht gestartet)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// AUTHENTIFIZIERUNG
// ============================================

// Prüfen ob User eingeloggt ist
if (!isset($_SESSION['member_id'])) {
    header('Location: index.php');
    exit;
}

// User-Daten laden (über Wrapper-Funktion)
$current_user = get_member_by_id($pdo, $_SESSION['member_id']);

// Session ist ungültig (z.B. nach DB-Reset oder gelöschter User)
if (!$current_user) {
    session_destroy();
    session_start();
    $_SESSION['error'] = 'Deine Session ist abgelaufen. Bitte melde dich erneut an.';
    header('Location: index.php');
    exit;
}

// ============================================
// HILFSFUNKTIONEN
// ============================================

/**
 * Prüft ob User berechtigt ist, ein Meeting zu bearbeiten/starten
 *
 * @param array $meeting Meeting-Daten
 * @param array $current_user User-Daten
 * @param array $allowed_statuses Erlaubte Meeting-Status
 * @return bool
 */
function is_authorized_for_meeting($meeting, $current_user, $allowed_statuses = ['preparation']) {
    if (!$meeting) {
        return false;
    }

    // Berechtigung: Ersteller ODER Assistenz/GF ODER is_admin-Flag
    $is_creator = ($meeting['invited_by_member_id'] == $current_user['member_id']);
    $is_admin = darf($current_user, 'sitzung.fremde_verwalten');

    // Status muss erlaubt sein
    $status_ok = in_array($meeting['status'], $allowed_statuses);

    return ($is_creator || $is_admin) && $status_ok;
}

/**
 * Prüft ob User berechtigt ist, ein Meeting zu löschen
 *
 * @param array $meeting Meeting-Daten
 * @param array $current_user User-Daten
 * @return bool
 */
function can_delete_meeting($meeting, $current_user) {
    if (!$meeting) {
        return false;
    }

    $is_creator = ($meeting['invited_by_member_id'] == $current_user['member_id']);
    $is_admin = darf($current_user, 'sitzung.fremde_verwalten');

    // Im preparation-Status: Ersteller ODER Admin
    if ($meeting['status'] === 'preparation') {
        return $is_creator || $is_admin;
    }

    // In anderen Status: Nur Admin
    return $is_admin;
}

require_once __DIR__ . '/agenda_defaults.php';

/**
 * Erstellt automatisch TOP 0 und TOP 99
 * 
 * @param PDO $pdo
 * @param int $meeting_id
 * @param int $creator_member_id
 */
function create_default_tops($pdo, $meeting_id, $creator_member_id, $chairman_member_id = null, $secretary_member_id = null) {
    // Namen für Vorschlag laden (via Adapter)
    $chairman_name = '';
    $secretary_name = '';

    if ($chairman_member_id) {
        $chairman = get_member_by_id($pdo, $chairman_member_id);
        if ($chairman) {
            $chairman_name = $chairman['first_name'] . ' ' . $chairman['last_name'];
        }
    }

    if ($secretary_member_id) {
        $secretary = get_member_by_id($pdo, $secretary_member_id);
        if ($secretary) {
            $secretary_name = $secretary['first_name'] . ' ' . $secretary['last_name'];
        }
    }

    // Vorschlag-Text erstellen
    $vorschlag_comment = '';
    if ($chairman_name || $secretary_name) {
        $vorschlag_comment = "Vorschlag:\n";
        if ($chairman_name) {
            $vorschlag_comment .= "Sitzungsleitung: " . $chairman_name . "\n";
        }
        if ($secretary_name) {
            $vorschlag_comment .= "Protokollführer: " . $secretary_name;
        }

        // Als Kommentar von creator hinzufügen
        $stmt = $pdo->prepare("
            INSERT INTO svagenda_comments (item_id, member_id, comment_text, created_at)
            SELECT item_id, ?, ?, NOW()
            FROM svagenda_items
            WHERE meeting_id = ? AND top_number = 0
        ");
    }

    // TOP 0: Wahl der Sitzungsleitung und Protokollführung, Beschlussfähigkeit, Zeitplan heute, Termine, Regularien - Kategorie: wahl
    // Priorität: 9.9, Dauer: 5 Min
    $stmt = $pdo->prepare("
        INSERT INTO svagenda_items
        (meeting_id, top_number, title, description, category, priority, estimated_duration,
         is_confidential, is_active, created_by_member_id, created_at)
        VALUES (?, 0, ?, ?, 'wahl', 9.9, 5, 0, 0, ?, NOW())
    ");
    $stmt->execute([
        $meeting_id,
        SV_TOP0_TITLE,
        SV_TOP0_DESC,
        $creator_member_id
    ]);

    // Kommentar für TOP 0 hinzufügen (falls Vorschlag vorhanden)
    if ($vorschlag_comment) {
        $stmt = $pdo->prepare("
            INSERT INTO svagenda_comments (item_id, member_id, comment_text, created_at)
            SELECT item_id, ?, ?, NOW()
            FROM svagenda_items
            WHERE meeting_id = ? AND top_number = 0
        ");
        $stmt->execute([$creator_member_id, $vorschlag_comment, $meeting_id]);
    }

    // TOP 99: Verschiedenes - Kategorie: sonstiges
    // Priorität: 0.1, Dauer: 0 Min
    $stmt = $pdo->prepare("
        INSERT INTO svagenda_items
        (meeting_id, top_number, title, description, category, priority, estimated_duration,
         is_confidential, is_active, created_by_member_id, created_at)
        VALUES (?, 99, ?, ?, 'sonstiges', 0.1, 0, 0, 0, ?, NOW())
    ");
    $stmt->execute([
        $meeting_id,
        SV_TOP99_TITLE,
        SV_TOP99_DESC,
        $creator_member_id
    ]);
}

/**
 * Fügt Teilnehmer zu einem Meeting hinzu
 * 
 * @param PDO $pdo
 * @param int $meeting_id
 * @param array $participant_ids
 */
function add_participants($pdo, $meeting_id, $participant_ids) {
    if (empty($participant_ids)) {
        return;
    }
    
    $stmt = $pdo->prepare("
        INSERT INTO svmeeting_participants (meeting_id, member_id, attendance_status) 
        VALUES (?, ?, 'absent')
    ");
    
    foreach ($participant_ids as $member_id) {
        $stmt->execute([$meeting_id, intval($member_id)]);
    }
}

// ============================================
// 1. MEETING ERSTELLEN
// ============================================

/**
 * Neues Meeting erstellen
 * 
 * POST-Parameter:
 * - create_meeting: 1
 * - meeting_name: String (required)
 * - meeting_date: DateTime (required)
 * - expected_end_date: DateTime (optional)
 * - location: String (optional)
 * - video_link: URL (optional)
 * - chairman_member_id: Int (optional)
 * - secretary_member_id: Int (optional)
 * - participant_ids[]: Array of Int (optional)
 * 
 * Aktion:
 * 1. Meeting in DB erstellen (Status: preparation)
 * 2. TOP 0 und TOP 99 automatisch erstellen
 * 3. Teilnehmer hinzufügen
 * 
 * Redirect: index.php?tab=meetings&success=created&meeting_id=X
 */
if (isset($_POST['create_meeting'])) {
    // Input-Validierung
    $meeting_name = trim($_POST['meeting_name'] ?? '');
    $meeting_date = $_POST['meeting_date'] ?? '';
    $expected_end_date = !empty($_POST['expected_end_date']) ? $_POST['expected_end_date'] : null;
    $submission_deadline = !empty($_POST['submission_deadline']) ? $_POST['submission_deadline'] : null;
    $location = trim($_POST['location'] ?? '');
    $video_link = trim($_POST['video_link'] ?? '');
    $chairman_member_id = !empty($_POST['chairman_member_id']) ? intval($_POST['chairman_member_id']) : null;
    $secretary_member_id = !empty($_POST['secretary_member_id']) ? intval($_POST['secretary_member_id']) : null;
    $participant_ids = $_POST['participant_ids'] ?? [];
    $visibility_type = $_POST['visibility_type'] ?? 'invited_only';
    $allow_decisions = isset($_POST['allow_decisions']) ? 1 : 0;
    $send_agenda_reminder = isset($_POST['send_agenda_reminder']) ? 1 : 0;
    $agenda_reminder_emails = trim($_POST['agenda_reminder_emails'] ?? '');
    $agenda_reminder_intro = trim($_POST['agenda_reminder_intro'] ?? '');

    // Validierung
    if (empty($meeting_name) || empty($meeting_date)) {
        header("Location: index.php?tab=meetings&error=missing_data");
        exit;
    }

    // Wenn kein Antragsschluss gesetzt wurde, automatisch 24 Stunden vor Start setzen
    if (empty($submission_deadline) && !empty($meeting_date)) {
        $submission_deadline = date('Y-m-d H:i:s', strtotime($meeting_date . ' -24 hours'));
    }

    // Sichtbarkeitstyp validieren
    if (!in_array($visibility_type, ['public', 'authenticated', 'invited_only'])) {
        $visibility_type = 'invited_only';
    }

    [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
    protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Sitzung-Erstellen', $meeting_name);

    try {
        $pdo->beginTransaction();

        // 1. Meeting erstellen
        $stmt = $pdo->prepare("
            INSERT INTO svmeetings
            (meeting_name, meeting_date, expected_end_date, submission_deadline, location, video_link,
             chairman_member_id, secretary_member_id, invited_by_member_id, visibility_type, allow_decisions,
             send_agenda_reminder, agenda_reminder_emails, agenda_reminder_intro, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'preparation', NOW())
        ");
        $stmt->execute([
            $meeting_name,
            $meeting_date,
            $expected_end_date,
            $submission_deadline,
            $location,
            $video_link,
            $chairman_member_id,
            $secretary_member_id,
            $current_user['member_id'],
            $visibility_type,
            $allow_decisions,
            $send_agenda_reminder,
            $agenda_reminder_emails ?: null,
            $agenda_reminder_intro ?: null,
        ]);
        
        $meeting_id = $pdo->lastInsertId();

        // 2. Standard-TOPs erstellen
        create_default_tops($pdo, $meeting_id, $current_user['member_id'], $chairman_member_id, $secretary_member_id);

        // 3. Teilnehmer hinzufügen
        add_participants($pdo, $meeting_id, $participant_ids);
        
        $pdo->commit();

        header("Location: index.php?tab=meetings&success=created&meeting_id=$meeting_id");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Fehler beim Meeting-Erstellen: " . $e->getMessage());

        // Im Debug-Modus detaillierte Fehlermeldung anzeigen
        if (defined('DEBUG_MODE') && DEBUG_MODE) {
            die("Fehler beim Meeting-Erstellen: " . $e->getMessage() . "<br><br>Trace:<br>" . nl2br($e->getTraceAsString()));
        }

        header("Location: index.php?tab=meetings&error=create_failed");
        exit;
    }
}

// ============================================
// 2. MEETING BEARBEITEN
// ============================================

/**
 * Meeting bearbeiten
 * 
 * POST-Parameter:
 * - edit_meeting: 1
 * - meeting_id: Int (required)
 * - [alle Parameter wie bei create_meeting]
 * 
 * Berechtigung: Ersteller ODER Assistenz/GF
 * Status: Nur 'preparation'
 * 
 * Aktion:
 * 1. Meeting-Daten aktualisieren
 * 2. Teilnehmer-Liste neu setzen
 * 
 * Redirect: index.php?tab=meetings&success=updated&meeting_id=X
 */
if (isset($_POST['edit_meeting'])) {

    $meeting_id = intval($_POST['meeting_id'] ?? 0);


    if (!$meeting_id) {
        header("Location: index.php?tab=meetings&error=invalid_id");
        exit;
    }

    // Meeting laden und Berechtigung prüfen
    $stmt = $pdo->prepare("SELECT * FROM svmeetings WHERE meeting_id = ?");
    $stmt->execute([$meeting_id]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);


    if (!is_authorized_for_meeting($meeting, $current_user, ['preparation'])) {
        header("Location: index.php?tab=meetings&error=permission");
        exit;
    }

    // Input-Validierung
    $meeting_name = trim($_POST['meeting_name'] ?? '');
    $meeting_date = $_POST['meeting_date'] ?? '';
    $expected_end_date = !empty($_POST['expected_end_date']) ? $_POST['expected_end_date'] : null;
    $submission_deadline = !empty($_POST['submission_deadline']) ? $_POST['submission_deadline'] : null;
    $location = trim($_POST['location'] ?? '');
    $video_link = trim($_POST['video_link'] ?? '');
    $chairman_member_id = !empty($_POST['chairman_member_id']) ? intval($_POST['chairman_member_id']) : null;
    $secretary_member_id = !empty($_POST['secretary_member_id']) ? intval($_POST['secretary_member_id']) : null;
    $participant_ids = $_POST['participant_ids'] ?? [];
    $visibility_type = $_POST['visibility_type'] ?? 'invited_only';
    $allow_decisions = isset($_POST['allow_decisions']) ? 1 : 0;
    $send_agenda_reminder = isset($_POST['send_agenda_reminder']) ? 1 : 0;
    $agenda_reminder_emails = trim($_POST['agenda_reminder_emails'] ?? '');
    $agenda_reminder_intro = trim($_POST['agenda_reminder_intro'] ?? '');

    error_log("edit_meeting POST: send_reminder=$send_agenda_reminder | emails='" . ($_POST['agenda_reminder_emails'] ?? 'MISSING') . "' | intro='" . substr($_POST['agenda_reminder_intro'] ?? 'MISSING', 0, 80) . "'");

    // Datetime-Format konvertieren: 2026-05-01T17:00 -> 2026-05-01 17:00:00
    if (!empty($meeting_date)) {
        $meeting_date = str_replace('T', ' ', $meeting_date) . ':00';
    }
    if (!empty($expected_end_date)) {
        $expected_end_date = str_replace('T', ' ', $expected_end_date) . ':00';
    }
    if (!empty($submission_deadline)) {
        $submission_deadline = str_replace('T', ' ', $submission_deadline) . ':00';
    }


    if (empty($meeting_name) || empty($meeting_date)) {
        header("Location: index.php?tab=meetings&error=missing_data&meeting_id=$meeting_id");
        exit;
    }

    // Wenn kein Antragsschluss gesetzt wurde, automatisch 24 Stunden vor Start setzen
    if (empty($submission_deadline) && !empty($meeting_date)) {
        $submission_deadline = date('Y-m-d H:i:s', strtotime($meeting_date . ' -24 hours'));
    }

    // Sichtbarkeitstyp validieren
    if (!in_array($visibility_type, ['public', 'authenticated', 'invited_only'])) {
        $visibility_type = 'invited_only';
    }


    // DEBUG: Zeige den exakten SQL-Befehl mit Werten
    $debug_sql = "UPDATE svmeetings SET " .
                 "meeting_name='$meeting_name', " .
                 "meeting_date='$meeting_date', " .
                 "expected_end_date='$expected_end_date', " .
                 "submission_deadline='$submission_deadline', " .
                 "location='$location', " .
                 "video_link='$video_link', " .
                 "chairman_member_id=" . ($chairman_member_id ?: 'NULL') . ", " .
                 "secretary_member_id=" . ($secretary_member_id ?: 'NULL') . ", " .
                 "visibility_type='$visibility_type' " .
                 "WHERE meeting_id=$meeting_id";

    [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
    $diff_parts = [];
    foreach ([
        'Sitzungsname'      => [(string)($meeting['meeting_name'] ?? ''),           $meeting_name],
        'Datum'             => [(string)($meeting['meeting_date'] ?? ''),            $meeting_date],
        'Ende'              => [(string)($meeting['expected_end_date'] ?? ''),       $expected_end_date ?? ''],
        'Antragsschluss'    => [(string)($meeting['submission_deadline'] ?? ''),     $submission_deadline ?? ''],
        'Ort'               => [(string)($meeting['location'] ?? ''),                $location],
        'Video-Link'        => [(string)($meeting['video_link'] ?? ''),              $video_link],
        'Sichtbarkeit'      => [(string)($meeting['visibility_type'] ?? ''),         $visibility_type],
        'Beschluesse'       => [(string)($meeting['allow_decisions'] ?? 0),          (string)$allow_decisions],
        'Erinnerungsmail'   => [(string)($meeting['send_agenda_reminder'] ?? 0),     (string)$send_agenda_reminder],
        'Erinnerung-Emails' => [(string)($meeting['agenda_reminder_emails'] ?? ''),  $agenda_reminder_emails],
        'Erinnerung-Intro'  => [(string)($meeting['agenda_reminder_intro'] ?? ''),   $agenda_reminder_intro],
    ] as $feld => [$alt, $neu]) {
        $part = protokoll_feld_diff($feld, $alt, $neu);
        if ($part !== null) $diff_parts[] = $part;
    }
    protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Sitzung-Bearbeiten',
        $meeting_name . ' (ID:' . $meeting_id . '): ' . ($diff_parts ? implode('; ', $diff_parts) : '(unverändert)'));

    try {
        $pdo->beginTransaction();

        // 1. Meeting aktualisieren
        $stmt = $pdo->prepare("
            UPDATE svmeetings
            SET meeting_name = ?, meeting_date = ?, expected_end_date = ?, submission_deadline = ?,
                location = ?, video_link = ?, chairman_member_id = ?, secretary_member_id = ?,
                visibility_type = ?, allow_decisions = ?,
                send_agenda_reminder = ?, agenda_reminder_emails = ?, agenda_reminder_intro = ?,
                agenda_reminder_sent = 0
            WHERE meeting_id = ?
        ");
        $stmt->execute([
            $meeting_name,
            $meeting_date,
            $expected_end_date,
            $submission_deadline,
            $location,
            $video_link,
            $chairman_member_id,
            $secretary_member_id,
            $visibility_type,
            $allow_decisions,
            $send_agenda_reminder,
            $agenda_reminder_emails ?: null,
            $agenda_reminder_intro ?: null,
            $meeting_id
        ]);

        $rows_affected = $stmt->rowCount();

        // VERIFY: Lese die gespeicherten Werte direkt aus DB zurück
        $verify_stmt = $pdo->prepare("SELECT meeting_name, meeting_date, expected_end_date, submission_deadline FROM svmeetings WHERE meeting_id = ?");
        $verify_stmt->execute([$meeting_id]);
        $saved_data = $verify_stmt->fetch(PDO::FETCH_ASSOC);

        // 2. Teilnehmer neu setzen – nur wenn das Teilnehmer-Formularfeld übermittelt wurde
        // (verhindert versehentliches Löschen bei Submits ohne Participant-Sektion)
        if (isset($_POST['participants_submitted'])) {
            $stmt = $pdo->prepare("DELETE FROM svmeeting_participants WHERE meeting_id = ?");
            $stmt->execute([$meeting_id]);
            add_participants($pdo, $meeting_id, $participant_ids);
        }


        $pdo->commit();

        header("Location: index.php?tab=meetings&success=updated&meeting_id=$meeting_id");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Fehler beim Meeting-Aktualisieren: " . $e->getMessage());
        header("Location: index.php?tab=meetings&error=update_failed&meeting_id=$meeting_id");
        exit;
    }
}

// ============================================
// 3. MEETING LÖSCHEN
// ============================================

/**
 * Meeting löschen (mit allen abhängigen Daten)
 * 
 * POST-Parameter:
 * - delete_meeting: 1
 * - meeting_id: Int (required)
 * 
 * Berechtigung: Ersteller ODER Assistenz/GF
 * Status: Nur 'preparation'
 * 
 * Aktion (in dieser Reihenfolge):
 * 1. ToDos löschen
 * 2. Kommentare löschen
 * 3. Agenda Items löschen
 * 4. Teilnehmer löschen
 * 5. Meeting löschen
 * 
 * Redirect: index.php?tab=meetings&success=deleted
 */
if (isset($_POST['delete_meeting'])) {
    $meeting_id = intval($_POST['meeting_id'] ?? 0);
    
    if (!$meeting_id) {
        header("Location: index.php?tab=meetings&error=invalid_id");
        exit;
    }
    
    // Meeting laden und Berechtigung prüfen
    $stmt = $pdo->prepare("SELECT * FROM svmeetings WHERE meeting_id = ?");
    $stmt->execute([$meeting_id]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!can_delete_meeting($meeting, $current_user)) {
        header("Location: index.php?tab=meetings&error=permission");
        exit;
    }

    [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
    protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Sitzung-Loeschen', ($meeting['meeting_name'] ?? '') . ' (ID:' . $meeting_id . ')');

    try {
        $pdo->beginTransaction();

        // Reihenfolge wichtig wegen Foreign Keys!
        
        // 1. ToDos löschen
        $stmt = $pdo->prepare("DELETE FROM svtodos WHERE meeting_id = ?");
        $stmt->execute([$meeting_id]);
        
        // 2. Kommentare löschen (über Agenda Items)
        $stmt = $pdo->prepare("
            DELETE FROM svagenda_comments
            WHERE item_id IN (SELECT item_id FROM svagenda_items WHERE meeting_id = ?)
        ");
        $stmt->execute([$meeting_id]);

        // 2b. Post-Kommentare löschen (über Agenda Items)
        $stmt = $pdo->prepare("
            DELETE FROM svagenda_post_comments
            WHERE item_id IN (SELECT item_id FROM svagenda_items WHERE meeting_id = ?)
        ");
        $stmt->execute([$meeting_id]);

        // 3. Agenda Items löschen
        $stmt = $pdo->prepare("DELETE FROM svagenda_items WHERE meeting_id = ?");
        $stmt->execute([$meeting_id]);
        
        // 4. Teilnehmer löschen
        $stmt = $pdo->prepare("DELETE FROM svmeeting_participants WHERE meeting_id = ?");
        $stmt->execute([$meeting_id]);
        
        // 5. Meeting löschen
        $stmt = $pdo->prepare("DELETE FROM svmeetings WHERE meeting_id = ?");
        $stmt->execute([$meeting_id]);
        
        $pdo->commit();

        header("Location: index.php?tab=meetings&success=deleted");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Fehler beim Meeting-Löschen: " . $e->getMessage());
        header("Location: index.php?tab=meetings&error=delete_failed&meeting_id=$meeting_id");
        exit;
    }
}

// ============================================
// 4. MEETING STARTEN
// ============================================

/**
 * Meeting starten (Sitzung beginnen)
 * 
 * POST-Parameter:
 * - start_meeting: 1
 * - meeting_id: Int (required)
 * - chairman_member_id: Int (required)
 * - secretary_member_id: Int (required)
 * 
 * Berechtigung: Ersteller ODER Assistenz/GF
 * Status: Nur 'preparation'
 * 
 * Aktion:
 * 1. Meeting-Status → 'active'
 * 2. Sitzungsleitung und Protokollführung setzen
 * 3. TOP 0 als aktiv markieren
 * 4. TOP 0 Protokoll mit Namen initialisieren
 * 
 * Redirect: index.php?tab=agenda&meeting_id=X
 */
if (isset($_POST['start_meeting'])) {
    $meeting_id = intval($_POST['meeting_id'] ?? 0);
    $chairman_member_id = intval($_POST['chairman_member_id'] ?? 0);
    $secretary_member_id = intval($_POST['secretary_member_id'] ?? 0);
    
    // Validierung
    if (!$meeting_id || !$chairman_member_id || !$secretary_member_id) {
        header("Location: index.php?tab=meetings&error=missing_data&meeting_id=$meeting_id");
        exit;
    }
    
    // Meeting laden und Berechtigung prüfen
    $stmt = $pdo->prepare("SELECT * FROM svmeetings WHERE meeting_id = ?");
    $stmt->execute([$meeting_id]);
    $meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!is_authorized_for_meeting($meeting, $current_user, ['preparation'])) {
        header("Location: index.php?tab=meetings&error=permission");
        exit;
    }

    [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
    protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Sitzung-Starten', ($meeting['meeting_name'] ?? '') . ' (ID:' . $meeting_id . ')');

    try {
        $pdo->beginTransaction();

        // 1. Meeting-Status auf 'active' setzen und Rollen speichern
        $stmt = $pdo->prepare("
            UPDATE svmeetings 
            SET status = 'active', 
                chairman_member_id = ?, 
                secretary_member_id = ?,
                started_at = NOW()
            WHERE meeting_id = ?
        ");
        $stmt->execute([$chairman_member_id, $secretary_member_id, $meeting_id]);
        
        // 2. TOP 0 als aktiv markieren
        $stmt = $pdo->prepare("
            UPDATE svagenda_items 
            SET is_active = 1 
            WHERE meeting_id = ? AND top_number = 0
        ");
        $stmt->execute([$meeting_id]);
        
        // 3. TOP 0 Protokoll initialisieren
        // Namen der Rollen laden (über Wrapper-Funktion)
        $chairman_data = get_member_by_id($pdo, $chairman_member_id);
        $chairman_name = $chairman_data ?
            $chairman_data['first_name'] . ' ' . $chairman_data['last_name'] :
            'Unbekannt';

        $secretary_data = get_member_by_id($pdo, $secretary_member_id);
        $secretary_name = $secretary_data ?
            $secretary_data['first_name'] . ' ' . $secretary_data['last_name'] :
            'Unbekannt';
        
        // Protokolltext erstellen
        $protocol_text = "Sitzungsleitung: {$chairman_name}\nProtokollführung: {$secretary_name}";
        
        // In TOP 0 speichern
        $stmt = $pdo->prepare("
            UPDATE svagenda_items 
            SET protocol_notes = ? 
            WHERE meeting_id = ? AND top_number = 0
        ");
        $stmt->execute([$protocol_text, $meeting_id]);
        
        $pdo->commit();

        // Zur Tagesordnung weiterleiten
        header("Location: index.php?tab=agenda&meeting_id=$meeting_id");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Fehler beim Meeting-Starten: " . $e->getMessage());
        header("Location: index.php?tab=meetings&error=start_failed&meeting_id=$meeting_id");
        exit;
    }
}

// ============================================
// 5. MEETING DUPLIZIEREN
// ============================================

/**
 * Meeting duplizieren (für regelmäßige Sitzungen)
 *
 * POST-Parameter:
 * - duplicate_meeting: 1
 * - meeting_id: Int (required)
 *
 * Berechtigung: Ersteller ODER Assistenz/GF
 *
 * Aktion:
 * 1. Original-Meeting laden
 * 2. Neues Meeting mit allen Einstellungen erstellen (ohne Datum)
 * 3. Teilnehmer kopieren
 * 4. TOP 0 und TOP 99 automatisch erstellen
 *
 * Redirect: index.php?tab=meetings&success=duplicated&meeting_id=X
 */
if (isset($_POST['duplicate_meeting'])) {
    $original_meeting_id = intval($_POST['meeting_id'] ?? 0);

    if (!$original_meeting_id) {
        header("Location: index.php?tab=meetings&error=invalid_id");
        exit;
    }

    // Original-Meeting laden
    $stmt = $pdo->prepare("SELECT * FROM svmeetings WHERE meeting_id = ?");
    $stmt->execute([$original_meeting_id]);
    $original_meeting = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$original_meeting) {
        header("Location: index.php?tab=meetings&error=invalid_id");
        exit;
    }

    // Berechtigung prüfen: Ersteller ODER Admin
    $is_creator = ($original_meeting['invited_by_member_id'] == $current_user['member_id']);
    $is_admin = darf($current_user, 'sitzung.fremde_verwalten');

    if (!$is_creator && !$is_admin) {
        header("Location: index.php?tab=meetings&error=permission");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Neues Meeting mit kopierten Einstellungen erstellen
        // Name: Exakt gleicher Name (nicht "Kopie von")
        $new_meeting_name = $original_meeting['meeting_name'];

        // Datum: Exakt 7 Tage später, gleiche Uhrzeit
        $new_meeting_date = date('Y-m-d H:i:s', strtotime($original_meeting['meeting_date'] . ' +7 days'));

        // Expected end date: Exakt 7 Tage später wenn vorhanden
        $new_expected_end_date = null;
        if ($original_meeting['expected_end_date']) {
            $new_expected_end_date = date('Y-m-d H:i:s', strtotime($original_meeting['expected_end_date'] . ' +7 days'));
        }

        // Submission deadline: Exakt 7 Tage später wenn vorhanden
        $new_submission_deadline = null;
        if ($original_meeting['submission_deadline']) {
            $new_submission_deadline = date('Y-m-d H:i:s', strtotime($original_meeting['submission_deadline'] . ' +7 days'));
        }

        $stmt = $pdo->prepare("
            INSERT INTO svmeetings (
                meeting_name,
                meeting_date,
                expected_end_date,
                submission_deadline,
                location,
                video_link,
                chairman_member_id,
                secretary_member_id,
                visibility_type,
                invited_by_member_id,
                status,
                created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $stmt->execute([
            $new_meeting_name,
            $new_meeting_date,
            $new_expected_end_date,
            $new_submission_deadline,
            $original_meeting['location'],
            $original_meeting['video_link'],
            $original_meeting['chairman_member_id'],
            $original_meeting['secretary_member_id'],
            $original_meeting['visibility_type'] ?? 'invited_only',
            $current_user['member_id'], // Ersteller ist der aktuelle User
            'preparation'
        ]);

        $new_meeting_id = $pdo->lastInsertId();

        [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
        protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Sitzung-Duplizieren', 'ID:' . $new_meeting_id . ' von ' . $original_meeting_id);

        // Teilnehmer kopieren
        $stmt_participants = $pdo->prepare("
            SELECT member_id
            FROM svmeeting_participants
            WHERE meeting_id = ?
        ");
        $stmt_participants->execute([$original_meeting_id]);
        $original_participants = $stmt_participants->fetchAll(PDO::FETCH_COLUMN);

        add_participants($pdo, $new_meeting_id, $original_participants);

        // TOP 0 und TOP 99 erstellen
        create_default_tops($pdo, $new_meeting_id, $current_user['member_id']);

        $pdo->commit();

        header("Location: index.php?tab=meetings&success=duplicated&meeting_id=$new_meeting_id");
        exit;

    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("Fehler beim Meeting-Duplizieren: " . $e->getMessage());
        header("Location: index.php?tab=meetings&error=duplicate_failed&meeting_id=$original_meeting_id");
        exit;
    }
}

// ============================================
// ERINNERUNGSMAIL MANUELL SENDEN
// ============================================

if (isset($_POST['action']) && $_POST['action'] === 'send_agenda_reminder') {
    $meeting_id = intval($_POST['meeting_id'] ?? 0);
    if (!$meeting_id) {
        header("Location: index.php?tab=meetings&error=missing_data");
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM svmeetings WHERE meeting_id = ?");
    $stmt->execute([$meeting_id]);
    $meeting = $stmt->fetch();
    if (!$meeting) {
        header("Location: index.php?tab=meetings&error=not_found");
        exit;
    }

    $is_creator = ($meeting['invited_by_member_id'] == $current_user['member_id']);
    $is_admin   = darf($current_user, 'sitzung.fremde_verwalten');
    if (!$is_creator && !$is_admin) {
        header("Location: index.php?tab=meetings&error=permission_denied");
        exit;
    }

    // Vor dem Senden: sent-Flag zurücksetzen damit die Funktion nicht abbricht
    $pdo->prepare("UPDATE svmeetings SET agenda_reminder_sent = 0 WHERE meeting_id = ?")->execute([$meeting_id]);

    require_once __DIR__ . '/mail_functions.php';
    $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $base_url = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? '') . (defined('STANDALONE_PATH') ? STANDALONE_PATH : '');
    $sent = send_agenda_reminder_mail($pdo, $meeting_id, $base_url);

    [$_prot_mnr, $_prot_kurz] = get_protokoll_user($current_user);
    protokoll($pdo, $_prot_mnr, $_prot_kurz, 'Agenda-Erinnerung-Manuell',
        $meeting['meeting_name'] . ' (ID:' . $meeting_id . ') → ' . $sent . ' Mail(s)');

    if ($sent > 0) {
        header("Location: index.php?tab=meetings&success=agenda_reminder_sent&sent=" . $sent);
    } elseif ($sent === -1) {
        header("Location: index.php?tab=meetings&error=agenda_reminder_mail_failed&meeting_id=" . $meeting_id);
    } else {
        header("Location: index.php?tab=meetings&error=agenda_reminder_no_recipients&meeting_id=" . $meeting_id);
    }
    exit;
}

// ============================================
// UNBEKANNTE AKTION
// ============================================

// Wenn keine Aktion erkannt wurde, zurück zur Meeting-Liste
header("Location: index.php?tab=meetings&error=unknown_action");
exit;

?>