<?php
/**
 * tab_meetings.php - Sitzungs-Verwaltung (Präsentation)
 * Bereinigt: 29.10.2025 02:00 MEZ
 * 
 * Zeigt Sitzungs-Liste und Erstellungs-Formular
 * Nur Darstellung - alle Verarbeitungen in process_meetings.php
 */

// Standard-Empfänger für Agenda-Erinnerungsmail aus svconfig laden
$_reminder_default_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'agenda_reminder_default_emails' LIMIT 1");
$default_reminder_emails = $_reminder_default_stmt ? ($_reminder_default_stmt->fetchColumn() ?: '') : '';

// Nur sichtbare Meetings laden (basierend auf Sichtbarkeitstyp)
$all_meetings = get_visible_meetings($pdo, $current_user['member_id']);
$all_members = get_all_members($pdo);

// Abwesenheiten für alle Mitglieder laden (zukünftig und aktuell)
// Nutzt Adapter-kompatible Funktion statt direktem JOIN auf svmembers
$all_absences_raw = get_absences_with_names($pdo, "a.end_date >= CURDATE()");

// Abwesenheiten nach member_id gruppieren
$member_absences = [];
foreach ($all_absences_raw as $abs) {
    if (!isset($member_absences[$abs['member_id']])) {
        $member_absences[$abs['member_id']] = [];
    }
    $member_absences[$abs['member_id']][] = $abs;
}

// Benachrichtigungsmodul laden
require_once 'module_notifications.php';
?>

<style>
/* Kompaktere Sitzungs-Cards */
.meeting-card {
    padding: 12px !important;
    margin-bottom: 15px !important;
}
.meeting-card-header {
    padding: 0 !important;
}
.meeting-card-content {
    padding: 0 !important;
    margin-bottom: 8px !important;
}
.agenda-title {
    margin-bottom: 8px !important;
}
.agenda-meta {
    margin-top: 4px !important;
    line-height: 1.4 !important;
}
.meeting-card-actions {
    margin-top: 10px !important;
    gap: 8px !important;
}
.meeting-edit-section,
.meeting-start-section {
    padding: 12px !important;
    margin-top: 12px !important;
}
</style>

<!-- BENACHRICHTIGUNGEN -->
<?php render_user_notifications($pdo, $current_user['member_id'], ['abw_label' => 'Abwesend (nächste 14 Tage)', 'abw_tage' => 14]); ?>

<h2>🤝 Sitzungen verwalten</h2>

<?php if (isset($_GET['success'])): ?>
    <div class="message">
        <?php 
        switch($_GET['success']) {
            case 'created': echo '✅ Sitzung erfolgreich erstellt!'; break;
            case 'deleted': echo '✅ Sitzung erfolgreich gelöscht!'; break;
            case 'updated': echo '✅ Sitzung erfolgreich aktualisiert!'; break;
            case 'duplicated': echo '✅ Sitzung erfolgreich dupliziert! Termin wurde 7 Tage später gesetzt.'; break;
            case 'agenda_reminder_sent':
                $n = (int)($_GET['sent'] ?? 0);
                echo '✅ Erinnerungsmail versendet – ' . $n . ' Empfänger.';
                break;
            default: echo '✅ Aktion erfolgreich durchgeführt!';
        }
        ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['error'])): ?>
    <div class="error-message">
        <?php 
        switch($_GET['error']) {
            case 'permission': echo '❌ Keine Berechtigung für diese Aktion.'; break;
            case 'delete_failed': echo '❌ Fehler beim Löschen der Sitzung.'; break;
            case 'update_failed': echo '❌ Fehler beim Aktualisieren der Sitzung.'; break;
            case 'start_failed': echo '❌ Fehler beim Starten der Sitzung.'; break;
            case 'create_failed': echo '❌ Fehler beim Erstellen der Sitzung.'; break;
            case 'duplicate_failed': echo '❌ Fehler beim Duplizieren der Sitzung.'; break;
            case 'missing_data': echo '❌ Pflichtfelder fehlen.'; break;
            case 'invalid_id': echo '❌ Ungültige Sitzungs-ID.'; break;
            case 'agenda_reminder_no_recipients':
                echo '⚠️ Keine Erinnerungsmail versendet: Keine Empfänger gefunden.'
                   . ' Bitte Teilnehmer zur Sitzung hinzufügen oder zusätzliche Empfänger-Adressen eintragen.';
                break;
            case 'agenda_reminder_mail_failed':
                echo '❌ Erinnerungsmail konnte nicht gesendet werden: Der Mail-Server hat die Zustellung abgelehnt.'
                   . ' Bitte im Apache Error-Log nach "mail() debug" suchen und den Server-Administrator kontaktieren.';
                break;
            default:
                $err_text = trim((string)$_GET['error']);
                echo $err_text !== '' ? '❌ Fehler: ' . htmlspecialchars(mb_substr($err_text, 0, 500)) : '❌ Ein Fehler ist aufgetreten.';
        }
        ?>
    </div>
<?php endif; ?>

<!-- Neue Sitzung erstellen (nicht für Mitglied-Rolle) -->
<?php if (darf($current_user, 'sitzung.erstellen')): ?>
<div style="margin-bottom: 30px;">
    <button class="accordion-button create-meeting-button" onclick="toggleAccordion(this)">➕ Neue Sitzung erstellen</button>
    <div class="accordion-content">
        <form method="POST" action="process_meetings.php">
            <input type="hidden" name="create_meeting" value="1">
            
            <div class="form-group">
                <label>Sitzungs-Name:</label>
                <input type="text" name="meeting_name" value="<?php echo htmlspecialchars(DEFAULT_MEETING_NAME); ?>" required>
            </div>
            
            <div class="meeting-form-grid-2">
                <div class="form-group">
                    <label>Datum:</label>
                    <input type="date" name="meeting_date_only" id="meeting_date_only" required onchange="combineDateTime()">
                </div>
                <div class="form-group">
                    <label>Uhrzeit:</label>
                    <input type="time" name="meeting_time_only" id="meeting_time_only" required onchange="combineDateTime()">
                </div>
            </div>
            <input type="hidden" name="meeting_date" id="meeting_date">
            
            <div class="form-group">
                <label>Voraussichtliches Ende:</label>
                <input type="datetime-local" name="expected_end_date" id="expected_end_date">
            </div>

            <div class="form-group">
                <label>Antragsschluss:</label>
                <input type="datetime-local" name="submission_deadline" id="submission_deadline">
                <small style="display: block; margin-top: 5px; color: #666;">
                    Bis zu diesem Zeitpunkt dürfen Teilnehmer neue Tagesordnungspunkte hinzufügen.<br>
                    Standard: 24 Stunden vor Sitzungsbeginn. Danach können nur noch Protokollant und Admins TOPs hinzufügen.
                </small>
            </div>

            <div class="form-group">
                <label>Ort:</label>
                <input type="text" name="location" value="<?php echo htmlspecialchars(DEFAULT_LOCATION); ?>">
            </div>
            
            <div class="form-group">
                <label>Videokonferenz-Link:</label>
                <input type="url" name="video_link" value="<?php echo htmlspecialchars(DEFAULT_VIDEO_LINK); ?>" style="width: 100%; min-width: 400px;">
            </div>
            
            <div class="meeting-form-grid-equal">
                <div class="form-group">
                    <label>Vorläufiger Vorschlag Sitzungsleitung:</label>
                    <select name="chairman_member_id">
                        <option value="">- Optional -</option>
                        <?php foreach ($all_members as $member): ?>
                            <option value="<?php echo $member['member_id']; ?>">
                                <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Vorläufiger Vorschlag Protokollführung:</label>
                    <select name="secretary_member_id">
                        <option value="">- Optional -</option>
                        <?php foreach ($all_members as $member): ?>
                            <option value="<?php echo $member['member_id']; ?>">
                                <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>Sichtbarkeit:</label>
                <select name="visibility_type">
                    <option value="invited_only">Nur Eingeladene</option>
                    <option value="authenticated">Alle angemeldeten Mitglieder</option>
                    <option value="public">Öffentlich</option>
                </select>
                <small style="display: block; margin-top: 5px; color: #666;">
                    • <strong>Nur Eingeladene:</strong> Nur die bei Anlegen der Sitzung (oder später hinzugefügte) ausgewählten Teilnehmer sehen die Sitzung, können kommentieren und sehen später das Protokoll<br>
                    • <strong>Alle angemeldeten:</strong> Das Führungsteam einschl. Vorstand, GF und Assistenz sehen die Sitzung, können kommentieren und sehen später das Protokoll<br>
                    • <strong>Öffentlich:</strong> Alle im System eingeloggten User sehen die Tagesordnung (read only) und das Protokoll
                </small>
            </div>

            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                    <input type="checkbox" name="allow_decisions" value="1" checked style="width: auto;">
                    <span>Beschlüsse in dieser Sitzung ermöglichen</span>
                </label>
                <small style="display: block; margin-top: 5px; color: #666;">
                    Wenn aktiviert, können bei Tagesordnungspunkten Anträge erstellt und direkt in der Sitzung abgestimmt werden.
                </small>
            </div>

            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                    <input type="checkbox" name="send_agenda_reminder" value="1" checked style="width: auto;" id="create_send_reminder">
                    <span>Nach Ablauf der Antragsschlussfrist Erinnerungsmail versenden</span>
                </label>
                <small style="display: block; margin-top: 5px; color: #666;">
                    Sendet nach dem Antragsschluss automatisch eine Mail mit der finalen Tagesordnung an die Teilnehmer und die unten angegebenen Adressen.
                </small>
            </div>

            <div class="form-group" id="create_reminder_emails_group">
                <label>Zusätzliche Empfänger-Adressen:</label>
                <input type="text" name="agenda_reminder_emails"
                       value="<?php echo htmlspecialchars($default_reminder_emails); ?>"
                       placeholder="mail@beispiel.de, mail2@beispiel.de">
                <small style="display: block; margin-top: 5px; color: #666;">
                    Kommagetrennte Mailadressen. Sitzungs-Teilnehmer werden immer benachrichtigt (sofern E-Mail hinterlegt). Leer = nur Teilnehmer.
                </small>
            </div>

            <div class="form-group" id="create_reminder_intro_group">
                <label>Einleitungstext der Erinnerungsmail:</label>
                <textarea name="agenda_reminder_intro" rows="3"
                          placeholder="Leer = automatisch: &quot;Heute/Morgen um HH:MM Uhr ist [Sitzungsname]. Die Tagesordnung ist - Stand heute HH:MM Uhr:&quot;"
                          style="width: 100%; font-size: 14px; padding: 6px 8px; resize: vertical;"></textarea>
                <small style="display: block; margin-top: 5px; color: #666;">
                    Erscheint vor der Themenliste. Leer lassen für den automatisch generierten Standardtext.
                </small>
            </div>

            <script>
            document.getElementById('create_send_reminder').addEventListener('change', function() {
                var show = this.checked ? '' : 'none';
                document.getElementById('create_reminder_emails_group').style.display = show;
                document.getElementById('create_reminder_intro_group').style.display = show;
            });
            </script>

            <div class="form-group">
                <label>Teilnehmer auswählen:</label>
                <div class="participant-buttons">
                    <button type="button" onclick="toggleAllParticipants(true)" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">✓ Alle auswählen</button>
                    <button type="button" onclick="toggleAllParticipants(false)" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">✗ Alle abwählen</button>
                    <button type="button" onclick="toggleLeadershipRoles()" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">👔 Führungsrollen</button>
                    <button type="button" onclick="toggleTopManagement()" class="btn-secondary" style="padding: 5px 10px;">⭐ Vorstand+GF+Ass</button>
                </div>
                <div class="participants-selector">
                    <?php foreach ($all_members as $member):
                        $has_absence = isset($member_absences[$member['member_id']]);
                    ?>
                        <label class="participant-label" style="<?php echo $has_absence ? 'background: #fff3cd; border-left: 3px solid #ffc107;' : ''; ?>">
                            <input type="checkbox"
                                   name="participant_ids[]"
                                   value="<?php echo $member['member_id']; ?>"
                                   class="participant-checkbox"
                                   data-role="<?php echo htmlspecialchars($member['role']); ?>" data-fuehrung="<?php echo darf($member, 'fuehrung.mitglied') ? 1 : 0; ?>" data-top="<?php echo darf($member, 'sitzung.einladungsliste_wie_gf') ? 1 : 0; ?>">
                            <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name'] . ' (' . get_role_display_name($member['role']) . ')'); ?>
                            <?php if ($has_absence): ?>
                                <br><small style="color: #856404;">
                                    <?php foreach ($member_absences[$member['member_id']] as $abs): ?>
                                        🏖️ <?php echo date('d.m.', strtotime($abs['start_date'])); ?> - <?php echo date('d.m.', strtotime($abs['end_date'])); ?>
                                        <?php if ($abs['substitute_member_id']): ?>
                                            (Vertr.: <?php echo htmlspecialchars($abs['sub_first_name'] . ' ' . $abs['sub_last_name']); ?>)
                                        <?php endif; ?>
                                        <br>
                                    <?php endforeach; ?>
                                </small>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="submit">Meeting erstellen</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Sitzungs-Liste -->
<h3>Bestehende Sitzungen</h3>
<?php if (empty($all_meetings)): ?>
    <div class="info-box">Noch keine Sitzungen vorhanden.</div>
<?php else: ?>
    <?php
    // ID der nächsten Sitzung bestimmen (erste zukünftige Vorbereitung)
    $next_meeting_id = null;
    foreach ($all_meetings as $_m) {
        if ($_m['status'] === 'preparation' && strtotime($_m['meeting_date']) >= time()) {
            $next_meeting_id = $_m['meeting_id'];
            break;
        }
    }

    // TOP-Counts für alle Meetings laden
    $meeting_ids = array_column($all_meetings, 'meeting_id');
    $top_counts = [];
    if (!empty($meeting_ids)) {
        $placeholders = str_repeat('?,', count($meeting_ids) - 1) . '?';
        $stmt_tops = $pdo->prepare("
            SELECT meeting_id, COUNT(*) as top_count
            FROM svagenda_items
            WHERE meeting_id IN ($placeholders)
            GROUP BY meeting_id
        ");
        $stmt_tops->execute($meeting_ids);
        foreach ($stmt_tops->fetchAll() as $row) {
            $top_counts[$row['meeting_id']] = $row['top_count'];
        }
    }
    ?>
    <?php foreach ($all_meetings as $m):
        $status_class = 'meeting-card status-' . $m['status'];
        $is_creator = ($m['invited_by_member_id'] == $current_user['member_id']);
        $is_admin = darf($current_user, 'sitzung.fremde_verwalten');
        $can_edit = ($is_creator || $is_admin) && $m['status'] === 'preparation';

        // Rote Umrandung für ausstehende Aufgaben
        $is_secretary = ($m['secretary_member_id'] == $current_user['member_id']);
        $is_chairman = ($m['chairman_member_id'] == $current_user['member_id']);
        $needs_protocol_completion = ($m['status'] === 'ended' && $is_secretary);
        $needs_protocol_approval = ($m['status'] === 'protocol_ready' && $is_chairman);
        $red_border_style = ($needs_protocol_completion || $needs_protocol_approval) ? ' style="border: 3px solid #f44336;"' : '';
    ?>

        <?php if ($next_meeting_id && $m['meeting_id'] === $next_meeting_id): ?>
        <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;
                    color: #1565c0; background: #e3f2fd; border-left: 4px solid #1565c0;
                    padding: 4px 12px; margin-bottom: -1px; border-radius: 4px 4px 0 0; display: inline-block;">
            ▶ Nächste Sitzung
        </div>
        <?php endif; ?>
        <div class="<?php echo $status_class; ?>"<?php echo $red_border_style; ?>
             <?php if ($next_meeting_id && $m['meeting_id'] === $next_meeting_id): ?>style="border: 2px solid #1565c0;"<?php endif; ?>>
            <div class="meeting-card-header">
                <div class="meeting-card-content">
                    <div class="agenda-title">
                        <?php if (!empty($m['meeting_name'])): ?>
                            <strong><?php echo htmlspecialchars($m['meeting_name']); ?></strong><br>
                        <?php endif; ?>
                        Termin am <?php echo date('d.m.Y H:i', strtotime($m['meeting_date'])); ?>
                        <?php if (in_array($m['status'], ['ended', 'protocol_ready', 'archived']) && !empty($m['meeting_end_date'])): ?>
                            <br><small>Ende der Sitzung: <?php echo date('d.m.Y H:i', strtotime($m['meeting_end_date'])); ?></small>
                        <?php endif; ?>
                        <?php if ($m['status'] === 'preparation' && !empty($m['submission_deadline'])): ?>
                            <?php
                            $deadline_passed = (strtotime($m['submission_deadline']) < time());
                            if ($deadline_passed) {
                                // Antragsschluss überschritten - kleinerer, dezenterer Text
                                echo '<br><small style="color: #999; font-size: 0.85em;">(Antragsschluss war ' . date('d.m.Y H:i', strtotime($m['submission_deadline'])) . ' Uhr)</small>';
                            } else {
                                // Antragsschluss noch offen - prominent
                                echo '<br><small style="color: #2196f3; font-weight: 600;">⏰ Antragsschluss: ' . date('d.m.Y H:i', strtotime($m['submission_deadline'])) . ' Uhr</small>';
                            }
                            ?>
                        <?php endif; ?>
                    </div>
                    <div class="agenda-meta">
                        <?php
                        if (!empty($m['location'])) {
                            echo '📍 Ort: ' . htmlspecialchars($m['location']);
                        }
                        if (!empty($m['video_link']) && in_array($m['status'], ['preparation', 'active'])) {
                            echo '<br>🎥 <a href="' . htmlspecialchars($m['video_link']) . '" target="_blank" class="video-link">' . htmlspecialchars($m['video_link']) . '</a>';
                        }
                        // TOP-Anzahl anzeigen
                        $top_count = $top_counts[$m['meeting_id']] ?? 0;
                        echo '<br>📋 TOPs: ' . $top_count;

                        if (in_array($m['status'], ['preparation', 'active'])) {
                            echo '<br>Eingeladen von: ' . htmlspecialchars($m['first_name'] . ' ' . $m['last_name']);
                        }
                        ?>
                        <br><strong>Status:</strong>
                        <span class="meeting-status-badge <?php echo $m['status']; ?>" <?php echo (in_array($m['status'], ['ended', 'protocol_ready'])) ? 'style="color: #f44336; font-weight: bold;"' : ''; ?>>
                            <?php
                            switch($m['status']) {
                                case 'preparation': echo '📝 In Vorbereitung'; break;
                                case 'active': echo '🟢 Sitzung läuft'; break;
                                case 'ended': echo '✅ Sitzung geschlossen'; break;
                                case 'protocol_ready': echo '⏳ Protokoll wartet auf Genehmigung'; break;
                                case 'archived': echo '📦 Archiviert'; break;
                                default: echo htmlspecialchars($m['status']);
                            }
                            ?>
                        </span>
                        <br><strong>Sichtbarkeit:</strong>
                        <span style="font-size: 0.9em;">
                            <?php
                            $visibility = $m['visibility_type'] ?? 'invited_only';
                            switch($visibility) {
                                case 'invited_only': echo '🔒 Nur Eingeladene'; break;
                                case 'authenticated': echo '👔 Führungsteam'; break;
                                case 'public': echo '🌐 Öffentlich'; break;
                                default: echo htmlspecialchars($visibility);
                            }
                            ?>
                        </span>
                        <?php if ($needs_protocol_completion): ?>
                            <br><strong style="color: #f44336;">⚠️ Fertigstellung des Protokolls steht aus</strong>
                        <?php elseif ($needs_protocol_approval): ?>
                            <br><strong style="color: #f44336;">⚠️ Genehmigung des Protokolls steht aus</strong>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="meeting-card-actions">
                    <?php if ($can_edit): ?>
                        <button type="button" onclick="toggleEditMeeting(<?php echo $m['meeting_id']; ?>)" class="btn-view">✏️ Bearbeiten</button>
                        <button type="button" onclick="duplicateMeeting(<?php echo $m['meeting_id']; ?>)" class="btn-secondary" style="background: #2196F3; color: white;">📋 Duplizieren</button>
                        <button type="button" onclick="if(confirm('Meeting wirklich löschen?')) deleteMeeting(<?php echo $m['meeting_id']; ?>)" class="btn-delete">🗑️ Löschen</button>
                        <button type="button" onclick="toggleStartMeeting(<?php echo $m['meeting_id']; ?>)" style="background: #4caf50; color: white;">▶️ Starten</button>
                    <?php endif; ?>
                    <a href="?tab=agenda&meeting_id=<?php echo $m['meeting_id']; ?>">
                        <button>
                            <?php echo in_array($m['status'], ['active', 'preparation']) ? 'Tagesordnung öffnen →' : 'Zum Sitzungsverlauf →'; ?>
                        </button>
                    </a>
                </div>
            </div>
            
            <?php if ($can_edit): ?>
                <!-- Meeting bearbeiten -->
                <div id="edit-meeting-<?php echo $m['meeting_id']; ?>" class="meeting-edit-section">
                    <h4>✏️ Meeting bearbeiten</h4>
                    <form method="POST" action="process_meetings.php">
                        <input type="hidden" name="edit_meeting" value="1">
                        <input type="hidden" name="meeting_id" value="<?php echo $m['meeting_id']; ?>">
                        
                        <div class="form-group">
                            <label>Sitzungs-Name:</label>
                            <input type="text" name="meeting_name" value="<?php echo htmlspecialchars($m['meeting_name']); ?>" required>
                        </div>
                        
                        <div class="meeting-form-grid-2">
                            <div class="form-group">
                                <label>Datum:</label>
                                <input type="date" name="meeting_date_only" id="meeting_date_only_<?php echo $m['meeting_id']; ?>" value="<?php echo date('Y-m-d', strtotime($m['meeting_date'])); ?>" required onchange="combineDateTimeEdit(<?php echo $m['meeting_id']; ?>)">
                            </div>
                            <div class="form-group">
                                <label>Uhrzeit:</label>
                                <input type="time" name="meeting_time_only" id="meeting_time_only_<?php echo $m['meeting_id']; ?>" value="<?php echo date('H:i', strtotime($m['meeting_date'])); ?>" required onchange="combineDateTimeEdit(<?php echo $m['meeting_id']; ?>)">
                            </div>
                        </div>
                        <input type="hidden" name="meeting_date" id="meeting_date_<?php echo $m['meeting_id']; ?>" value="<?php echo date('Y-m-d\TH:i', strtotime($m['meeting_date'])); ?>">
                        
                        <div class="form-group">
                            <label>Voraussichtliches Ende:</label>
                            <input type="datetime-local" name="expected_end_date" value="<?php echo $m['expected_end_date'] ? date('Y-m-d\TH:i', strtotime($m['expected_end_date'])) : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label>Antragsschluss:</label>
                            <input type="datetime-local" name="submission_deadline" value="<?php echo $m['submission_deadline'] ? date('Y-m-d\TH:i', strtotime($m['submission_deadline'])) : ''; ?>">
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Bis zu diesem Zeitpunkt dürfen Teilnehmer neue Tagesordnungspunkte hinzufügen.<br>
                                Standard: 24 Stunden vor Sitzungsbeginn. Danach können nur noch Protokollant und Admins TOPs hinzufügen.
                            </small>
                        </div>

                        <div class="form-group">
                            <label>Ort:</label>
                            <input type="text" name="location" value="<?php echo htmlspecialchars($m['location']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label>Videokonferenz-Link:</label>
                            <input type="url" name="video_link" value="<?php echo htmlspecialchars($m['video_link']); ?>" style="width: 100%; min-width: 400px;">
                        </div>
                        
                        <div class="meeting-form-grid-equal">
                            <div class="form-group">
                                <label>Vorschlag Sitzungsleitung:</label>
                                <select name="chairman_member_id">
                                    <option value="">- Optional -</option>
                                    <?php foreach ($all_members as $member): ?>
                                        <option value="<?php echo $member['member_id']; ?>" <?php echo ($m['chairman_member_id'] == $member['member_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Vorschlag Protokollführung:</label>
                                <select name="secretary_member_id">
                                    <option value="">- Optional -</option>
                                    <?php foreach ($all_members as $member): ?>
                                        <option value="<?php echo $member['member_id']; ?>" <?php echo ($m['secretary_member_id'] == $member['member_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Sichtbarkeit:</label>
                            <select name="visibility_type">
                                <option value="invited_only" <?php echo ($m['visibility_type'] ?? 'invited_only') === 'invited_only' ? 'selected' : ''; ?>>Nur Eingeladene</option>
                                <option value="authenticated" <?php echo ($m['visibility_type'] ?? 'invited_only') === 'authenticated' ? 'selected' : ''; ?>>Alle angemeldeten Mitglieder</option>
                                <option value="public" <?php echo ($m['visibility_type'] ?? 'invited_only') === 'public' ? 'selected' : ''; ?>>Öffentlich</option>
                            </select>
                            <small style="display: block; margin-top: 5px; color: #666;">
                                • <strong>Nur Eingeladene:</strong> Nur die bei Anlegen der Sitzung (oder später hinzugefügte) ausgewählten Teilnehmer sehen die Sitzung, können kommentieren und sehen später das Protokoll<br>
                                • <strong>Alle angemeldeten:</strong> Das Führungsteam einschl. Vorstand, GF und Assistenz sehen die Sitzung, können kommentieren und sehen später das Protokoll<br>
                                • <strong>Öffentlich:</strong> Alle im System eingeloggten User sehen die Tagesordnung (read only) und das Protokoll
                            </small>
                        </div>

                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                <input type="checkbox" name="allow_decisions" value="1" <?php echo ($m['allow_decisions'] ?? 1) ? 'checked' : ''; ?> style="width: auto;">
                                <span>Beschlüsse in dieser Sitzung ermöglichen</span>
                            </label>
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Wenn aktiviert, können bei Tagesordnungspunkten Anträge erstellt und direkt in der Sitzung abgestimmt werden.
                            </small>
                        </div>

                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                <input type="checkbox" name="send_agenda_reminder" value="1"
                                       <?php echo ($m['send_agenda_reminder'] ?? 1) ? 'checked' : ''; ?>
                                       style="width: auto;"
                                       id="edit_send_reminder_<?php echo $m['meeting_id']; ?>"
                                       onchange="var s=this.checked?'':'none'; document.getElementById('edit_reminder_emails_<?php echo $m['meeting_id']; ?>').style.display=s; document.getElementById('edit_reminder_intro_<?php echo $m['meeting_id']; ?>').style.display=s;">
                                <span>Nach Ablauf der Antragsschlussfrist Erinnerungsmail versenden</span>
                            </label>
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Sendet nach dem Antragsschluss automatisch eine Mail mit der finalen Tagesordnung.
                                <?php if (!empty($m['agenda_reminder_sent'])): ?>
                                    <strong style="color: #28a745;">✓ Erinnerungsmail wurde bereits versendet.</strong>
                                    Wenn Sie die Sitzung ändern, wird sie erneut versendet.
                                <?php endif; ?>
                            </small>
                        </div>

                        <div class="form-group" id="edit_reminder_emails_<?php echo $m['meeting_id']; ?>"
                             <?php echo ($m['send_agenda_reminder'] ?? 1) ? '' : 'style="display:none"'; ?>>
                            <label>Zusätzliche Empfänger-Adressen:</label>
                            <input type="text" name="agenda_reminder_emails"
                                   value="<?php echo htmlspecialchars($m['agenda_reminder_emails'] ?? $default_reminder_emails); ?>"
                                   placeholder="mail@beispiel.de, mail2@beispiel.de">
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Kommagetrennte Mailadressen. Sitzungs-Teilnehmer werden immer benachrichtigt. Leer = nur Teilnehmer.
                            </small>
                        </div>

                        <div class="form-group" id="edit_reminder_intro_<?php echo $m['meeting_id']; ?>"
                             <?php echo ($m['send_agenda_reminder'] ?? 1) ? '' : 'style="display:none"'; ?>>
                            <label>Einleitungstext der Erinnerungsmail:</label>
                            <?php
                                $meeting_time_default = date('H:i', strtotime($m['meeting_date']));
                                $meeting_name_esc = htmlspecialchars($m['meeting_name'] ?: 'Sitzung');
                                $now_hhmm = date('H:i');
                                $auto_placeholder = "Leer = automatisch: &quot;Heute/Morgen um {$meeting_time_default} Uhr ist {$meeting_name_esc}. Die Tagesordnung ist - Stand heute {$now_hhmm} Uhr:&quot;";
                            ?>
                            <textarea name="agenda_reminder_intro" rows="3"
                                      placeholder="<?php echo $auto_placeholder; ?>"
                                      style="width: 100%; font-size: 14px; padding: 6px 8px; resize: vertical;"><?php echo htmlspecialchars($m['agenda_reminder_intro'] ?? ''); ?></textarea>
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Erscheint vor der Themenliste. Leer lassen für den automatisch generierten Standardtext.
                            </small>
                        </div>

                        <div class="form-group">
                            <label>Teilnehmer auswählen:</label>
                            <div class="participant-buttons">
                                <button type="button" onclick="toggleAllParticipantsEdit(<?php echo $m['meeting_id']; ?>, true)" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">✓ Alle auswählen</button>
                                <button type="button" onclick="toggleAllParticipantsEdit(<?php echo $m['meeting_id']; ?>, false)" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">✗ Alle abwählen</button>
                                <button type="button" onclick="toggleLeadershipRolesEdit(<?php echo $m['meeting_id']; ?>)" class="btn-secondary" style="padding: 5px 10px; margin-right: 5px;">👔 Führungsrollen</button>
                                <button type="button" onclick="toggleTopManagementEdit(<?php echo $m['meeting_id']; ?>)" class="btn-secondary" style="padding: 5px 10px;">⭐ Vorstand+GF+Ass</button>
                            </div>
                            <input type="hidden" name="participants_submitted" value="1">
                            <div class="participants-selector">
                                <?php
                                $stmt_current_participants = $pdo->prepare("SELECT member_id FROM svmeeting_participants WHERE meeting_id = ?");
                                $stmt_current_participants->execute([$m['meeting_id']]);
                                $current_participant_ids = $stmt_current_participants->fetchAll(PDO::FETCH_COLUMN);

                                foreach ($all_members as $member):
                                    $is_participant = in_array($member['member_id'], $current_participant_ids);
                                    $has_absence = isset($member_absences[$member['member_id']]);
                                ?>
                                    <label class="participant-label" style="<?php echo $has_absence ? 'background: #fff3cd; border-left: 3px solid #ffc107;' : ''; ?>">
                                        <input type="checkbox"
                                               name="participant_ids[]"
                                               value="<?php echo $member['member_id']; ?>"
                                               class="participant-checkbox-<?php echo $m['meeting_id']; ?>"
                                               data-role="<?php echo htmlspecialchars($member['role']); ?>" data-fuehrung="<?php echo darf($member, 'fuehrung.mitglied') ? 1 : 0; ?>" data-top="<?php echo darf($member, 'sitzung.einladungsliste_wie_gf') ? 1 : 0; ?>"
                                               <?php echo $is_participant ? 'checked' : ''; ?>>
                                        <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name'] . ' (' . get_role_display_name($member['role']) . ')'); ?>
                                        <?php if ($has_absence): ?>
                                            <br><small style="color: #856404;">
                                                <?php foreach ($member_absences[$member['member_id']] as $abs): ?>
                                                    🏖️ <?php echo date('d.m.', strtotime($abs['start_date'])); ?> - <?php echo date('d.m.', strtotime($abs['end_date'])); ?>
                                                    <?php if ($abs['substitute_member_id']): ?>
                                                        (Vertr.: <?php echo htmlspecialchars($abs['sub_first_name'] . ' ' . $abs['sub_last_name']); ?>)
                                                    <?php endif; ?>
                                                    <br>
                                                <?php endforeach; ?>
                                            </small>
                                        <?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <button type="submit">Änderungen speichern</button>
                        <button type="button" onclick="toggleEditMeeting(<?php echo $m['meeting_id']; ?>)" class="btn-secondary" style="margin-left: 10px;">Abbrechen</button>
                    </form>
                    <?php if (!empty($m['send_agenda_reminder']) && !empty($m['submission_deadline']) && strtotime($m['submission_deadline']) <= time()): ?>
                    <form method="post" action="process_meetings.php" style="margin-top: 10px;"
                          onsubmit="return confirm('Erinnerungsmail jetzt senden?')">
                        <input type="hidden" name="action" value="send_agenda_reminder">
                        <input type="hidden" name="meeting_id" value="<?php echo $m['meeting_id']; ?>">
                        <button type="submit" class="btn-secondary" style="font-size: 13px; padding: 5px 12px;">
                            📧 Erinnerungsmail jetzt senden<?php echo !empty($m['agenda_reminder_sent']) ? ' (erneut)' : ''; ?>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($can_edit): ?>
                <!-- Sitzung starten -->
                <div id="start-meeting-<?php echo $m['meeting_id']; ?>" class="meeting-start-section">
                    <h4>🚀 Sitzung starten</h4>
                    <form method="POST" action="process_meetings.php">
                        <input type="hidden" name="start_meeting" value="1">
                        <input type="hidden" name="meeting_id" value="<?php echo $m['meeting_id']; ?>">
                        
                        <?php
                        $stmt_participants = $pdo->prepare("
                            SELECT mp.member_id
                            FROM svmeeting_participants mp
                            WHERE mp.meeting_id = ?
                        ");
                        $stmt_participants->execute([$m['meeting_id']]);
                        $participant_ids = $stmt_participants->fetchAll(PDO::FETCH_COLUMN);

                        // Mitgliederdaten über Adapter laden
                        $participants = [];
                        foreach ($participant_ids as $member_id) {
                            $member = get_member_by_id($pdo, $member_id);
                            if ($member) {
                                $participants[] = $member;
                            }
                        }

                        // Sortieren nach Nachname, Vorname
                        usort($participants, function($a, $b) {
                            $cmp = strcmp($a['last_name'], $b['last_name']);
                            if ($cmp === 0) {
                                return strcmp($a['first_name'], $b['first_name']);
                            }
                            return $cmp;
                        });
                        ?>
                        
                        <div class="meeting-form-grid-equal">
                            <div class="form-group">
                                <label>Sitzungsleitung:</label>
                                <select name="chairman_member_id" required>
                                    <option value="">Bitte wählen...</option>
                                    <?php foreach ($participants as $p): ?>
                                        <option value="<?php echo $p['member_id']; ?>" <?php echo ($m['chairman_member_id'] == $p['member_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Protokollführung:</label>
                                <select name="secretary_member_id" required>
                                    <option value="">Bitte wählen...</option>
                                    <?php foreach ($participants as $p): ?>
                                        <option value="<?php echo $p['member_id']; ?>" <?php echo ($m['secretary_member_id'] == $p['member_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-start-meeting">▶️ Sitzung jetzt starten</button>
                        <button type="button" onclick="toggleStartMeeting(<?php echo $m['meeting_id']; ?>)" class="btn-secondary" style="width: 100%; margin-top: 10px;">Abbrechen</button>
                    </form>
                </div>
            <?php endif; ?>
            
        </div><!-- Ende meeting-card -->
        
    <?php endforeach; ?>
<?php endif; ?>

<script>
function toggleAllParticipants(checked) {
    const checkboxes = document.querySelectorAll('.participant-checkbox');
    checkboxes.forEach(cb => cb.checked = checked);
}

function toggleAllParticipantsEdit(meetingId, checked) {
    const checkboxes = document.querySelectorAll('.participant-checkbox-' + meetingId);
    checkboxes.forEach(cb => cb.checked = checked);
}

// Wählt nur Führungsrollen aus (Vorstand, GF, Assistenz, Führungsteam)
function toggleLeadershipRoles() {
    const checkboxes = document.querySelectorAll('.participant-checkbox');
    const leadershipRoles = ['vorstand', 'gf', 'assistenz', 'fuehrungsteam'];
    checkboxes.forEach(cb => {
        const role = cb.getAttribute('data-role')?.toLowerCase();
        if (cb.getAttribute('data-fuehrung') === '1') {
            cb.checked = !cb.checked;
        }
    });
}

function toggleLeadershipRolesEdit(meetingId) {
    const checkboxes = document.querySelectorAll('.participant-checkbox-' + meetingId);
    const leadershipRoles = ['vorstand', 'gf', 'assistenz', 'fuehrungsteam'];
    checkboxes.forEach(cb => {
        const role = cb.getAttribute('data-role')?.toLowerCase();
        if (cb.getAttribute('data-fuehrung') === '1') {
            cb.checked = !cb.checked;
        }
    });
}

// Wählt nur Vorstand, Geschäftsführung und Assistenz aus
function toggleTopManagement() {
    const checkboxes = document.querySelectorAll('.participant-checkbox');
    const topRoles = ['vorstand', 'gf', 'assistenz'];
    checkboxes.forEach(cb => {
        const role = cb.getAttribute('data-role')?.toLowerCase();
        if (cb.getAttribute('data-top') === '1') {
            cb.checked = !cb.checked;
        }
    });
}

function toggleTopManagementEdit(meetingId) {
    const checkboxes = document.querySelectorAll('.participant-checkbox-' + meetingId);
    const topRoles = ['vorstand', 'gf', 'assistenz'];
    checkboxes.forEach(cb => {
        const role = cb.getAttribute('data-role')?.toLowerCase();
        if (cb.getAttribute('data-top') === '1') {
            cb.checked = !cb.checked;
        }
    });
}

function combineDateTime() {
    const dateInput = document.getElementById('meeting_date_only');
    const timeInput = document.getElementById('meeting_time_only');
    const hiddenInput = document.getElementById('meeting_date');
    
    if (dateInput.value && timeInput.value) {
        hiddenInput.value = dateInput.value + 'T' + timeInput.value;
        updateEndDateTime();
    }
}

function combineDateTimeEdit(meetingId) {
    const dateInput = document.getElementById('meeting_date_only_' + meetingId);
    const timeInput = document.getElementById('meeting_time_only_' + meetingId);
    const hiddenInput = document.getElementById('meeting_date_' + meetingId);
    
    if (dateInput.value && timeInput.value) {
        hiddenInput.value = dateInput.value + 'T' + timeInput.value;
    }
}

function updateEndDateTime() {
    const hiddenInput = document.getElementById('meeting_date');
    const endInput = document.getElementById('expected_end_date');
    const submissionInput = document.getElementById('submission_deadline');

    if (hiddenInput.value) {
        const startDate = new Date(hiddenInput.value);

        // Voraussichtliches Ende: +2 Stunden
        const endDate = new Date(startDate);
        endDate.setHours(endDate.getHours() + 2);

        const year = endDate.getFullYear();
        const month = String(endDate.getMonth() + 1).padStart(2, '0');
        const day = String(endDate.getDate()).padStart(2, '0');
        const hours = String(endDate.getHours()).padStart(2, '0');
        const minutes = String(endDate.getMinutes()).padStart(2, '0');

        endInput.value = `${year}-${month}-${day}T${hours}:${minutes}`;

        // Antragsschluss: -24 Stunden vor Start
        const submissionDate = new Date(startDate);
        submissionDate.setHours(submissionDate.getHours() - 24);

        const subYear = submissionDate.getFullYear();
        const subMonth = String(submissionDate.getMonth() + 1).padStart(2, '0');
        const subDay = String(submissionDate.getDate()).padStart(2, '0');
        const subHours = String(submissionDate.getHours()).padStart(2, '0');
        const subMinutes = String(submissionDate.getMinutes()).padStart(2, '0');

        submissionInput.value = `${subYear}-${subMonth}-${subDay}T${subHours}:${subMinutes}`;
    }
}

function duplicateMeeting(meetingId) {
    if (confirm('Diese Sitzung duplizieren? Alle Einstellungen und Teilnehmer werden übernommen, der Termin wird 7 Tage später gesetzt.')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'process_meetings.php';

        const input1 = document.createElement('input');
        input1.type = 'hidden';
        input1.name = 'duplicate_meeting';
        input1.value = '1';

        const input2 = document.createElement('input');
        input2.type = 'hidden';
        input2.name = 'meeting_id';
        input2.value = meetingId;

        form.appendChild(input1);
        form.appendChild(input2);
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteMeeting(meetingId) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'process_meetings.php';

    const input1 = document.createElement('input');
    input1.type = 'hidden';
    input1.name = 'delete_meeting';
    input1.value = '1';

    const input2 = document.createElement('input');
    input2.type = 'hidden';
    input2.name = 'meeting_id';
    input2.value = meetingId;

    form.appendChild(input1);
    form.appendChild(input2);
    document.body.appendChild(form);
    form.submit();
}

function toggleEditMeeting(meetingId) {
    const editDiv = document.getElementById('edit-meeting-' + meetingId);
    const startDiv = document.getElementById('start-meeting-' + meetingId);
    
    if (startDiv && startDiv.style.display === 'block') {
        startDiv.style.display = 'none';
    }
    
    if (editDiv.style.display === 'none' || editDiv.style.display === '') {
        editDiv.style.display = 'block';
    } else {
        editDiv.style.display = 'none';
    }
}

function toggleStartMeeting(meetingId) {
    const editDiv = document.getElementById('edit-meeting-' + meetingId);
    const startDiv = document.getElementById('start-meeting-' + meetingId);
    
    if (editDiv && editDiv.style.display === 'block') {
        editDiv.style.display = 'none';
    }
    
    if (startDiv.style.display === 'none' || startDiv.style.display === '') {
        startDiv.style.display = 'block';
    } else {
        startDiv.style.display = 'none';
    }
}
</script>