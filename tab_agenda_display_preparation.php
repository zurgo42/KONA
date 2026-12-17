<?php
/**
 * tab_agenda_display_preparation.php - Anzeige im Status "preparation"
 * Version 3.0 - 12.11.2025
 *
 * ÄNDERUNGEN:
 * - Priorität/Dauer wurden in die Übersicht verschoben
 * - Einzelne Speichern-Buttons pro TOP für Kommentare
 * - Kein globaler "Alle Eingaben speichern" Button mehr
 * - Übersicht nur noch einmal (am Anfang)
 *
 * GitHub-Übung: Lerne den Git-Workflow
 */

// Module laden
require_once 'module_agenda_overview.php';
require_once 'module_comments.php';

// Alle aktuellen und zukünftigen Abwesenheiten laden
// Nutzt Adapter-kompatible Funktion statt direktem JOIN auf svmembers
$all_absences = get_absences_with_names($pdo, "a.end_date >= CURDATE()");

// is_current Flag hinzufügen und sortieren nach start_date
foreach ($all_absences as &$abs) {
    $abs['is_current'] = (strtotime('today') >= strtotime($abs['start_date']) &&
                          strtotime('today') <= strtotime($abs['end_date'])) ? 1 : 0;
}
unset($abs); // Referenz aufheben, sonst überschreibt die nächste foreach das letzte Element

// Nach Startdatum sortieren
usort($all_absences, function($a, $b) {
    return strtotime($a['start_date']) - strtotime($b['start_date']);
});

// Nur die nächsten 4 Termine anzeigen
// Abwesenheitsanzeige (nur wenn Abwesenheiten vorhanden)
if (!empty($all_absences)) {
    $total_count = count($all_absences);
    $display_absences = array_slice($all_absences, 0, 4);
    $remaining_absences = array_slice($all_absences, 4);

    $absence_items = [];
    foreach ($display_absences as $abs) {
        $name = $abs['first_name'] . ' ' . $abs['last_name'];
        $dates = date('d.m.', strtotime($abs['start_date'])) . '-' . date('d.m.', strtotime($abs['end_date']));
        $vertr = $abs['sub_first_name'] ? ' Vertr.: ' . $abs['sub_first_name'] . ' ' . $abs['sub_last_name'] : '';

        // Aktuelle Abwesenheiten in rot
        $text = $name . ' (' . $dates . ')' . $vertr;
        if ($abs['is_current']) {
            $absence_items[] = '<span style="color: #d32f2f; font-weight: 600;">' . $text . '</span>';
        } else {
            $absence_items[] = $text;
        }
    }

    // Weitere Abwesenheiten (wenn mehr als 3)
    $remaining_items = [];
    foreach ($remaining_absences as $abs) {
        $name = $abs['first_name'] . ' ' . $abs['last_name'];
        $dates = date('d.m.', strtotime($abs['start_date'])) . '-' . date('d.m.', strtotime($abs['end_date']));
        $vertr = $abs['sub_first_name'] ? ' Vertr.: ' . $abs['sub_first_name'] . ' ' . $abs['sub_last_name'] : '';

        $text = $name . ' (' . $dates . ')' . $vertr;
        if ($abs['is_current']) {
            $remaining_items[] = '<span style="color: #d32f2f; font-weight: 600;">' . $text . '</span>';
        } else {
            $remaining_items[] = $text;
        }
    }
    ?>
    <div style="background: #f9f9f9; padding: 8px 12px; margin-bottom: 15px; border-radius: 4px; font-size: 13px; color: #666;">
        <strong style="color: #333;">🏖️ Abwesenheiten (<?php echo $total_count; ?>):</strong>
        <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 5px;">
            <?php foreach ($absence_items as $item): ?>
                <div style="flex: 1; min-width: 200px;"><?php echo $item; ?></div>
            <?php endforeach; ?>
        </div>

        <?php if (count($remaining_absences) > 0): ?>
            <details style="margin-top: 8px;">
                <summary style="cursor: pointer; color: #2196f3; font-size: 12px; list-style: none; user-select: none;">
                    <span style="display: inline-block; transition: transform 0.2s;">▶</span> weitere (<?php echo count($remaining_absences); ?>)...
                </summary>
                <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; padding-left: 10px;">
                    <?php foreach ($remaining_items as $item): ?>
                        <div style="flex: 1; min-width: 200px;"><?php echo $item; ?></div>
                    <?php endforeach; ?>
                </div>
            </details>
            <style>
                details[open] summary span { transform: rotate(90deg); }
            </style>
        <?php endif; ?>

        <a href="?tab=vertretung" style="margin-left: 0; margin-top: 5px; display: inline-block; color: #2196f3; text-decoration: none; font-size: 12px;">→ Alle Details</a>
    </div>
    <?php
}
?>

<!-- Direktlink zur Sitzung -->
<?php
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$path = dirname($_SERVER['PHP_SELF']);

// Im SSO-Modus: sso_direct.php Link, sonst: normaler index.php Link
if (defined('DISPLAY_MODE_OVERRIDE') && DISPLAY_MODE_OVERRIDE === 'SSOdirekt') {
    $direct_link = $protocol . '://' . $host . $path . '/sso_direct.php?meeting_id=' . $current_meeting_id;
    $link_description = 'Direktlink zur Sitzung (SSO):';
} else {
    $direct_link = $protocol . '://' . $host . $path . '/index.php?tab=agenda&meeting_id=' . $current_meeting_id;
    $link_description = 'Link zur Sitzung:';
}
?>
<div style="margin: 15px 0; padding: 12px; background: #e3f2fd; border-left: 4px solid #2196f3; border-radius: 4px;">
    <strong style="color: #1976d2;">🔗 <?php echo $link_description; ?></strong>
    <div style="margin-top: 8px; display: flex; gap: 10px; align-items: center;">
        <input type="text" id="directLinkInput" readonly value="<?php echo htmlspecialchars($direct_link); ?>"
               style="flex: 1; padding: 6px 10px; border: 1px solid #2196f3; border-radius: 4px; font-family: monospace; font-size: 13px;">
        <button onclick="copyDirectLink()"
                style="padding: 6px 16px; background: #2196f3; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; white-space: nowrap;">
            📋 Kopieren
        </button>
    </div>
    <div style="margin-top: 6px; font-size: 12px; color: #666;">
        Teile diesen Link mit Teilnehmern für direkten Zugriff auf diese Sitzung.
    </div>
</div>
<script>
function copyDirectLink() {
    const input = document.getElementById('directLinkInput');
    input.select();
    input.setSelectionRange(0, 99999); // Für Mobile

    try {
        document.execCommand('copy');
        alert('✅ Link wurde in die Zwischenablage kopiert!');
    } catch (err) {
        // Fallback für moderne Browser
        navigator.clipboard.writeText(input.value).then(() => {
            alert('✅ Link wurde in die Zwischenablage kopiert!');
        }).catch(() => {
            alert('❌ Kopieren fehlgeschlagen. Bitte manuell kopieren.');
        });
    }
}
</script>

<?php
// Übersicht mit Bewertungs-Tabelle anzeigen (EINMALIG am Anfang)
render_agenda_overview($agenda_items, $current_user, $current_meeting_id, $pdo);

// Prüfen ob User Admin ist
$is_admin = $current_user['is_admin'] == 1;

// Abwesenheiten für alle Mitglieder laden (für Teilnehmerverwaltung)
// Nutzt Adapter-kompatible Funktion statt direktem JOIN auf svmembers
$all_absences_raw = get_absences_with_names($pdo, "a.end_date >= CURDATE()");

// Nach member_id gruppieren
$member_absences = [];
foreach ($all_absences_raw as $abs) {
    if (!isset($member_absences[$abs['member_id']])) {
        $member_absences[$abs['member_id']] = [];
    }
    $member_absences[$abs['member_id']][] = $abs;
}

// Prüfen ob Antragsschluss überschritten ist
$submission_deadline_passed = false;
$submission_deadline_date = null;
if (!empty($meeting['submission_deadline'])) {
    $submission_deadline_date = $meeting['submission_deadline'];
    $submission_deadline_passed = (strtotime($submission_deadline_date) < time());
}

// Berechtigung zum Hinzufügen neuer TOPs prüfen
// Vor Antragsschluss: Alle Teilnehmer
// Nach Antragsschluss: Nur Protokollant und Admins (während status=preparation)
// Während der Sitzung (status=active): Nur Protokollant
$can_add_tops = false;
if (!$submission_deadline_passed) {
    // Vor Antragsschluss: Alle Teilnehmer dürfen TOPs hinzufügen
    $can_add_tops = true;
} else {
    // Nach Antragsschluss: Nur Protokollant und Admins
    $can_add_tops = ($is_secretary || $is_admin);
}

// Künftige Sitzungen für TOP-Verschiebung laden
// Nur für Einladende, Protokollant und Sitzungsleiter
$is_inviter = ($meeting['invited_by_member_id'] == $current_user['member_id']);
$can_move_tops = ($is_inviter || $is_secretary || $is_chairman);

$future_meetings = [];
if ($can_move_tops) {
    $stmt = $pdo->prepare("
        SELECT meeting_id, meeting_name, meeting_date
        FROM svmeetings
        WHERE meeting_date > NOW() AND meeting_id != ?
        ORDER BY meeting_date ASC
        LIMIT 20
    ");
    $stmt->execute([$current_meeting_id]);
    $future_meetings = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!-- Teilnehmer hinzufügen (nur für Admins) -->
<?php if ($is_admin): ?>
    <details style="margin: 20px 0; border: 2px solid #2196f3; border-radius: 8px; overflow: hidden;">
        <summary style="padding: 15px; background: #2196f3; color: white; font-size: 16px; font-weight: 600; cursor: pointer; list-style: none;">
            <span style="display: inline-block; width: 20px;">▶</span> 👥 Teilnehmerverwaltung (nur für Admins)
        </summary>

        <div style="padding: 15px; background: #f0f7ff;">
            <!-- Bestehende Teilnehmer -->
            <h4 style="margin: 0 0 10px 0; color: #1976d2;">Eingeladene Teilnehmer</h4>
            <div style="margin-bottom: 20px; padding: 10px; background: white; border-radius: 4px;">
                <?php
                // Teilnehmer aus DB laden (ohne JOIN svmembers)
                $stmt_participants = $pdo->prepare("
                    SELECT member_id
                    FROM svmeeting_participants
                    WHERE meeting_id = ?
                ");
                $stmt_participants->execute([$current_meeting_id]);
                $participant_ids = $stmt_participants->fetchAll(PDO::FETCH_COLUMN);

                // Member-Daten aus globalem Array holen und sortieren
                $current_participants = [];
                foreach ($participant_ids as $pid) {
                    // Verwende get_member_from_cache wenn verfügbar (index.php Kontext), sonst get_member_by_id
                    if (function_exists('get_member_from_cache')) {
                        $member = get_member_from_cache($pid);
                    } else {
                        $member = get_member_by_id($pdo, $pid);
                    }
                    if ($member) {
                        $current_participants[] = $member;
                    }
                }
                // Nach Nachname sortieren
                usort($current_participants, function($a, $b) {
                    return strcmp($a['last_name'], $b['last_name']);
                });
                ?>

                <?php if (count($current_participants) > 0): ?>
                    <ul style="margin: 0; padding-left: 20px;">
                        <?php foreach ($current_participants as $cp):
                            $has_absence = isset($member_absences[$cp['member_id']]);
                            $style = $has_absence ? 'background: #fff3cd; padding: 5px; border-left: 3px solid #ffc107; margin-bottom: 5px;' : '';
                        ?>
                            <li style="<?php echo $style; ?>">
                                <?php echo htmlspecialchars($cp['first_name'] . ' ' . $cp['last_name'] . ' (' . get_role_display_name($cp['role']) . ')'); ?>
                                <?php if ($has_absence): ?>
                                    <br><small style="color: #856404;">
                                        <?php foreach ($member_absences[$cp['member_id']] as $abs): ?>
                                            🏖️ <?php echo date('d.m.', strtotime($abs['start_date'])); ?> - <?php echo date('d.m.', strtotime($abs['end_date'])); ?>
                                            <?php if ($abs['substitute_member_id']): ?>
                                                (Vertr.: <?php echo htmlspecialchars($abs['sub_first_name'] . ' ' . $abs['sub_last_name']); ?>)
                                            <?php endif; ?>
                                            <br>
                                        <?php endforeach; ?>
                                    </small>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p style="margin: 0; color: #666; font-style: italic;">Noch keine Teilnehmer eingeladen.</p>
                <?php endif; ?>
            </div>

            <!-- Nicht eingeladene Teilnehmer hinzufügen -->
            <h4 style="margin: 0 0 10px 0; color: #1976d2;">➕ Nicht eingeladene Teilnehmer hinzufügen</h4>
            <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>">
                <input type="hidden" name="add_uninvited_participant" value="1">

                <?php
                // Alle Members laden, die NICHT eingeladen sind
                // Eingeladene IDs holen
                $stmt_invited = $pdo->prepare("SELECT member_id FROM svmeeting_participants WHERE meeting_id = ?");
                $stmt_invited->execute([$current_meeting_id]);
                $invited_ids = $stmt_invited->fetchAll(PDO::FETCH_COLUMN);

                // Aus Members-Array filtern (verwendet $all_members aus tab_agenda.php)
                $uninvited_members = [];
                if (isset($all_members) && is_array($all_members)) {
                    foreach ($all_members as $member) {
                        if (!in_array($member['member_id'], $invited_ids) && $member['is_active']) {
                            $uninvited_members[] = $member;
                        }
                    }
                } else {
                    // Fallback: Direkt aus DB laden
                    $uninvited_members = get_all_members($pdo);
                    $uninvited_members = array_filter($uninvited_members, function($m) use ($invited_ids) {
                        return !in_array($m['member_id'], $invited_ids) && $m['is_active'];
                    });
                }
                // Nach Nachname sortieren
                usort($uninvited_members, function($a, $b) {
                    return strcmp($a['last_name'], $b['last_name']);
                });
                ?>

                <?php if (count($uninvited_members) > 0): ?>
                    <style>
                        .add-participant-container {
                            display: flex;
                            gap: 10px;
                            align-items: flex-end;
                        }
                        @media (max-width: 768px) {
                            .add-participant-container {
                                flex-direction: column;
                                align-items: stretch;
                                gap: 8px;
                            }
                            .add-participant-select {
                                width: 100% !important;
                            }
                            .add-participant-button {
                                width: 100%;
                                padding: 10px !important;
                            }
                        }
                    </style>
                    <div class="add-participant-container">
                        <div style="flex: 3;">
                            <select name="new_participant_id" required class="add-participant-select" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                                <option value="">-- Teilnehmer auswählen --</option>
                                <?php foreach ($uninvited_members as $um):
                                    $has_absence_um = isset($member_absences[$um['member_id']]);
                                    $absence_info = '';
                                    if ($has_absence_um) {
                                        foreach ($member_absences[$um['member_id']] as $abs) {
                                            $absence_info .= ' [Abwesend: ' . date('d.m.', strtotime($abs['start_date'])) . '-' . date('d.m.', strtotime($abs['end_date'])) . ']';
                                        }
                                    }
                                    // Display-Name verwenden wenn vorhanden, sonst konvertieren
                                    $display_role = isset($um['role_display']) ? $um['role_display'] : get_role_display_name($um['role']);
                                ?>
                                    <option value="<?php echo $um['member_id']; ?>">
                                        <?php echo htmlspecialchars($um['first_name'] . ' ' . $um['last_name'] . ' (' . $display_role . ')' . $absence_info); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button type="submit" class="add-participant-button" style="background: #4caf50; color: white; padding: 8px 12px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600; white-space: nowrap;">
                            ➕ Hinzufügen
                        </button>
                    </div>
                    <small style="display: block; margin-top: 5px; color: #666;">
                        Hinzugefügte Teilnehmer erhalten automatisch den Status "invited" und "present".
                    </small>
                <?php else: ?>
                    <p style="margin: 0; color: #666; font-style: italic;">Alle Mitglieder sind bereits eingeladen.</p>
                <?php endif; ?>
            </form>
        </div>
    </details>

    <style>
    details[open] summary span {
        transform: rotate(90deg);
        display: inline-block;
    }
    </style>
<?php endif; ?>

<!-- Formular zum Hinzufügen neuer TOPs -->
<?php if ($can_add_tops): ?>
    <details style="margin: 20px 0; border: 2px solid #4caf50; border-radius: 8px; overflow: hidden;">
        <summary style="padding: 15px; background: #4caf50; color: white; font-size: 16px; font-weight: 600; cursor: pointer; list-style: none;">
            <span style="display: inline-block; width: 20px;">▶</span> ➕ Neuen Tagesordnungspunkt anlegen
            <?php if ($submission_deadline_date): ?>
                (Antragsschluss: <?php echo date('d.m.Y H:i', strtotime($submission_deadline_date)); ?> Uhr)
            <?php endif; ?>
        </summary>
    
    <div style="padding: 15px; background: #f1f8e9;">
        <style>
            .top-form-group {
                margin-bottom: 15px;
            }
            .top-form-group label {
                display: block;
                margin-bottom: 5px;
            }
            .priority-duration-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 15px;
            }
            .top-submit-button {
                width: 100%;
                background: #4caf50;
                color: white;
                padding: 12px 20px;
                border: none;
                border-radius: 4px;
                cursor: pointer;
                font-weight: 600;
                font-size: 16px;
            }
            @media (max-width: 768px) {
                .priority-duration-grid {
                    grid-template-columns: 1fr;
                    gap: 0;
                }
                .top-submit-button {
                    padding: 14px 20px;
                    font-size: 15px;
                }
            }
        </style>
        <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>" enctype="multipart/form-data">
            <input type="hidden" name="add_agenda_item" value="1">

            <div class="form-group top-form-group">
                <label style="font-weight: 600;">Titel:</label>
                <input type="text" name="title" required>
            </div>
            
            <div class="form-group">
                <label style="font-weight: 600;">Beschreibung:</label>
                <textarea name="description" rows="3"></textarea>
            </div>

            <div class="form-group">
                <label style="font-weight: 600;">Kategorie:</label>
                <?php render_category_select('category', 'new_top_category', '', 'toggleProposalField(\'new_top\')', ($meeting['allow_decisions'] ?? 1) == 1); ?>
                <div id="new_top_sonstiges_hint" style="display:none; margin-top:6px; padding:8px; background:#f5f5f5; border-left:4px solid #9e9e9e; color:#555; font-size:13px;">Themen bitte unter Kommentare eintragen.</div>
            </div>

            <?php if (($meeting['allow_decisions'] ?? 1) == 1): ?>
            <!-- Vollständiges Antragsformular (nur sichtbar wenn Kategorie "Antrag/Beschluss" gewählt) -->
            <div id="new_top_proposal" style="display: none; border: 2px solid #4caf50; border-radius: 8px; padding: 20px; margin: 15px 0; background: #f9fff9;">
                <h4 style="margin-top: 0; color: #4caf50; border-bottom: 2px solid #4caf50; padding-bottom: 10px;">📋 Vollständiger Antrag (Vorstandsbeschluss)</h4>
                <small style="display: block; margin-bottom: 20px; color: #666;">
                    Der Antrag wird direkt als Vorstandsbeschluss angelegt und kann in der Sitzung abgestimmt werden.
                </small>

                <?php
                // Ressorts laden
                $ressorts = [];
                try {
                    $ressorts_where = TABLE_RESSORTS_AKTIV ? "WHERE aktiv = 1" : "";
                    $ressorts_stmt = $pdo->query("SELECT " . TABLE_RESSORTS_KEY . " as Code, Ressort FROM " . TABLE_RESSORTS . " $ressorts_where ORDER BY Reihenfolge, Ressort");
                    $ressorts = $ressorts_stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $e) {
                    error_log("Fehler beim Laden der Ressorts: " . $e->getMessage());
                    echo '<div style="color: red; padding: 10px; background: #ffe0e0; margin: 10px 0;">Fehler: ' . htmlspecialchars($e->getMessage()) . '</div>';
                }
                ?>

                <!-- ========== SEKTION 1: STAMMDATEN ========== -->
                <div style="background: #f8f9fa; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
                    <h5 style="margin-top: 0; color: #333; font-size: 14px; font-weight: 600; margin-bottom: 15px;">Stammdaten</h5>

                    <!-- Ressorts -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px;">
                        <div class="form-group">
                            <label style="font-weight: 600;">Ressort <span style="color: red;">*</span></label>
                            <select name="proposal_ressort1" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="">-- Bitte wählen --</option>
                                <?php foreach ($ressorts as $r): ?>
                                    <option value="<?= htmlspecialchars($r['Code']) ?>"><?= htmlspecialchars($r['Ressort']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="font-weight: 600;">Mitwirkendes Ressort</label>
                            <select name="proposal_ressort2" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="">-- Optional --</option>
                                <?php foreach ($ressorts as $r): ?>
                                    <option value="<?= htmlspecialchars($r['Code']) ?>"><?= htmlspecialchars($r['Ressort']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Verantwortlich -->
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="font-weight: 600;">Verantwortlich für die Umsetzung <span style="color: red;">*</span></label>
                        <input type="text" name="proposal_verant" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Name des Verantwortlichen">
                    </div>

                    <!-- Verein und Sichtbarkeit -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div class="form-group">
                            <label style="font-weight: 600;">Verein/Stiftung</label>
                            <select name="proposal_verein" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="V">Verein</option>
                                <option value="S">Stiftung</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="font-weight: 600;">Sichtbarkeit</label>
                            <select name="proposal_int_ext" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                <option value="e" selected>Extern (alle Mitglieder)</option>
                                <option value="n">Nicht öffentlich (Führung)</option>
                                <option value="i">Intern (nur Vorstand)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- ========== SEKTION 2: ANTRAG ========== -->
                <div style="background: #ffffff; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #dee2e6;">
                    <h5 style="margin-top: 0; color: #333; font-size: 14px; font-weight: 600; margin-bottom: 15px;">Antrag</h5>

                    <!-- Titel -->
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="font-weight: 600;">Titel <span style="color: red;">*</span></label>
                        <input type="text" name="proposal_titel" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Titel des Antrags (kann vom TOP-Titel abweichen)">
                    </div>

                    <!-- Beschlusstext -->
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="font-weight: 600;">Beschlusstext <span style="color: red;">*</span></label>
                        <textarea name="proposal_beschluss" rows="3" style="width: 100%; padding: 8px; border: 1px solid #4caf50; border-radius: 4px; resize: vertical; min-height: 50px;" placeholder="Der konkrete Beschluss, über den abgestimmt wird"></textarea>
                    </div>

                    <!-- Begründung -->
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="font-weight: 600;">Begründung</label>
                        <textarea name="proposal_begr" rows="4" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Ausführliche Begründung des Antrags"></textarea>
                    </div>

                    <!-- Betrag -->
                    <div class="form-group" style="margin-bottom: 15px;">
                        <label style="font-weight: 600;">Betrag (volle Euro)</label>
                        <input type="number" name="proposal_fin" step="1" min="0" value="0" style="width: 150px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>

                    <!-- Auswirkungen in einer Reihe -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px;">
                        <div class="form-group">
                            <label style="font-weight: 600;">Finanzielle Auswirkungen</label>
                            <textarea name="proposal_fintext" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></textarea>
                        </div>
                        <div class="form-group">
                            <label style="font-weight: 600;">Personelle Auswirkungen</label>
                            <textarea name="proposal_pers" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></textarea>
                        </div>
                        <div class="form-group">
                            <label style="font-weight: 600;">Sachliche Auswirkungen</label>
                            <textarea name="proposal_sach" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;"></textarea>
                        </div>
                    </div>
                </div>

                <!-- ========== SEKTION 3: ANGEBOTE/UNTERLAGEN ========== -->
                <div style="background: #f8f9fa; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
                    <h5 style="margin-top: 0; color: #333; font-size: 14px; font-weight: 600; margin-bottom: 15px;">Angebote / Unterlagen</h5>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <?php for ($i = 1; $i <= 4; $i++): ?>
                            <div>
                                <label style="font-weight: 600; display: block; margin-bottom: 5px;">Datei <?= $i ?></label>
                                <input type="file" name="proposal_file<?= $i ?>" style="font-size: 12px; padding: 4px; width: 100%; margin-bottom: 5px;">
                                <input type="text" name="proposal_filetext<?= $i ?>" placeholder="Beschreibung (z.B. 'Angebot')" style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 4px; font-size: 12px;">
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <!-- ========== SEKTION 4: VEREINFACHTE FREIGABE ========== -->
                <div style="background: #fff8dc; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #ffa500;">
                    <h5 style="margin-top: 0; color: #333; font-size: 14px; font-weight: 600; margin-bottom: 15px;">Vereinfachte Freigabe</h5>

                    <div style="margin-bottom: 10px;">
                        <label style="display: inline-flex; align-items: center; margin-right: 20px;">
                            <input type="checkbox" name="proposal_sofort_1" value="1" style="margin-right: 8px;">
                            <span style="font-size: 12px;">Wenn Rechnungsbetrag = Angebot, sofort überweisen</span>
                        </label>

                        <span style="margin: 0 10px;">ODER</span>

                        <label style="display: inline-flex; align-items: center;">
                            <input type="checkbox" name="proposal_sofort_2" value="2" style="margin-right: 8px;">
                            <span style="font-size: 12px;">Nach Vorprüfung durch:</span>
                        </label>
                        <input type="text" name="proposal_durch" placeholder="Name" style="width: 120px; margin-left: 8px; padding: 4px; font-size: 12px; border: 1px solid #ddd; border-radius: 4px;">
                        <span style="margin-left: 4px; font-size: 12px;">überweisen</span>
                    </div>

                    <div style="margin-top: 10px;">
                        <label style="display: inline-flex; align-items: center;">
                            <input type="checkbox" name="proposal_zufin" value="1" style="margin-right: 8px;">
                            <span style="font-size: 12px;">Freigabe durch GF zusätzlich erforderlich</span>
                        </label>
                    </div>
                </div>

                <!-- ========== SEKTION 5: BEMERKUNGEN/HINWEISE ========== -->
                <div style="background: #ffffff; padding: 15px; border-radius: 6px; margin-bottom: 20px; border: 1px solid #dee2e6;">
                    <h5 style="margin-top: 0; color: #333; font-size: 14px; font-weight: 600; margin-bottom: 15px;">Bemerkungen / Hinweise</h5>

                    <div class="form-group">
                        <label style="font-weight: 600;">Hinweis (wird mit Zeitstempel gespeichert)</label>
                        <textarea name="proposal_hinweis" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Optionale Bemerkungen oder Hinweise zum Antrag"></textarea>
                    </div>
                </div>

                <small style="display: block; margin-top: 15px; padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107; color: #856404;">
                    <strong>Hinweis:</strong> Der Antrag wird als <strong>Vorstandsbeschluss (B)</strong> mit praesenz=1 erstellt und erscheint in der Antragsliste. Felder mit <span style="color: red;">*</span> sind Pflichtfelder.
                </small>
            </div>
            <?php else: ?>
            <!-- Einfaches Antragstext-Feld wenn Beschlüsse deaktiviert -->
            <div class="form-group" id="new_top_proposal" style="display:none;">
                <label style="font-weight: 600;">📄 Antragstext:</label>
                <textarea name="proposal_text" rows="4" style="width: 100%; padding: 8px; border: 1px solid #4caf50; border-radius: 4px;"></textarea>
            </div>
            <?php endif; ?>


            <?php
            // Priorität/Dauer nur für Führungsteam
            $is_leadership = in_array(strtolower($current_user['role'] ?? ''), ['vorstand', 'gf', 'assistenz', 'fuehrungsteam']);
            if ($is_leadership):
            ?>
            <div class="priority-duration-grid">
                <div class="form-group top-form-group">
                    <label style="font-weight: 600;">Priorität (1-9):</label>
                    <input type="number" name="priority" min="1" max="9.9" step="0.1" value="5" required>
                </div>

                <div class="form-group top-form-group">
                    <label style="font-weight: 600;">Geschätzte Dauer (Min.):</label>
                    <input type="number" name="duration" min="1" value="10" required>
                </div>
            </div>
            <?php else: ?>
            <!-- Hidden fields mit Standardwerten für nicht-Führungsteam -->
            <input type="hidden" name="priority" value="5">
            <input type="hidden" name="duration" value="10">
            <?php endif; ?>
            
            <div class="form-group top-form-group">
                <label style="display: flex; align-items: center; cursor: pointer;">
                    <input type="checkbox" name="is_confidential" value="1" style="margin-right: 8px;">
                    🔒 Vertraulich (nur für berechtigte Teilnehmer)
                </label>
            </div>

            <?php if ($is_admin): ?>
            <div class="form-group top-form-group">
                <label style="font-weight: 600;">👤 Antragsteller:</label>
                <select name="referent_member_id" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="">— kein Antragsteller (nur Ersteller wird angezeigt) —</option>
                    <?php
                    // Eingeladene Mitglieder für Dropdown laden
                    $ref_ids_stmt = $pdo->prepare("SELECT member_id FROM svmeeting_participants WHERE meeting_id = ?");
                    $ref_ids_stmt->execute([$current_meeting_id]);
                    $ref_participant_ids = $ref_ids_stmt->fetchAll(PDO::FETCH_COLUMN);
                    $ref_members = [];
                    foreach ($ref_participant_ids as $rpid) {
                        $rm = get_member_by_id($pdo, $rpid);
                        if ($rm) $ref_members[] = $rm;
                    }
                    usort($ref_members, fn($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
                    foreach ($ref_members as $rm):
                        $sel = ($rm['member_id'] == $current_user['member_id']) ? 'selected' : '';
                    ?>
                        <option value="<?= (int)$rm['member_id'] ?>" <?= $sel ?>>
                            <?= htmlspecialchars($rm['first_name'] . ' ' . $rm['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php
                    // Auch nicht eingeladene Mitglieder anbieten (z. B. wer den Antrag stellt, aber nicht teilnimmt)
                    $ref_other = array_filter(get_all_members($pdo), fn($m) => !in_array($m['member_id'], $ref_participant_ids));
                    usort($ref_other, fn($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
                    if ($ref_other): ?>
                        <optgroup label="Weitere Mitglieder (nicht eingeladen)">
                        <?php foreach ($ref_other as $rm): ?>
                            <option value="<?= (int)$rm['member_id'] ?>"><?= htmlspecialchars($rm['first_name'] . ' ' . $rm['last_name']) ?></option>
                        <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group top-form-group">
                <button type="submit" class="top-submit-button">
                    ✅ TOP hinzufügen
                </button>
            </div>
        </form>
    </div>
</details>
<?php else: ?>
    <!-- Hinweis: Antragsschluss überschritten (dezent mit hellrosa Hintergrund) -->
    <p style="margin: 20px 0; padding: 10px 15px; background: #ffe8ec; border-radius: 4px; color: #666; font-size: 14px;">
        Antragsschluss war am <?php echo date('d.m.Y', strtotime($submission_deadline_date)); ?> um <?php echo date('H:i', strtotime($submission_deadline_date)); ?> Uhr
    </p>
<?php endif; ?>

<style>
details[open] summary span {
    transform: rotate(90deg);
    display: inline-block;
}
</style>

<!-- TOPs anzeigen -->
<?php 
// Berechtigung für vertrauliche TOPs prüfen
$can_see_confidential = (
    $current_user['is_admin'] == 1 ||
    $current_user['is_confidential'] == 1 ||
    in_array($current_user['role'], ['vorstand', 'gf']) ||
    $is_secretary ||
    $is_chairman
);

foreach ($agenda_items as $item):
    // Vertrauliche TOPs nur für berechtigte User
    if ($item['is_confidential'] && !$can_see_confidential) {
        continue;
    }

    // TOP 999 nicht anzeigen (nur Steuerungselement)
    if ($item['top_number'] == 999) {
        continue;
    }

    // TOP-Nummer formatieren
    $top_display = '';
    if ($item['top_number'] == 0) {
        $top_display = ''; // Leer lassen für TOP 0
    } elseif ($item['top_number'] == 99) {
        $top_display = ''; // Leer lassen für TOP 99
    } else {
        $top_display = 'TOP ' . $item['top_number'];
    }
    
    // Kategorie-Daten aus globaler Definition holen
    $cat_data = get_category_data($item['category']);
    $category_display = $cat_data['icon'] . ' ' . $cat_data['label'];
    
    // Eigener Kommentar des Users
    $stmt = $pdo->prepare("
        SELECT comment_text, priority_rating, duration_estimate, created_at
        FROM svagenda_comments 
        WHERE item_id = ? AND member_id = ?
    ");
    $stmt->execute([$item['item_id'], $current_user['member_id']]);
    $own_comment = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Alle Kommentare laden (ohne JOIN auf svmembers)
    $stmt = $pdo->prepare("
        SELECT ac.*
        FROM svagenda_comments ac
        WHERE ac.item_id = ? AND ac.comment_text != ''
        ORDER BY ac.created_at ASC
    ");
    $stmt->execute([$item['item_id']]);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Member-Namen aus Array hinzufügen
    foreach ($comments as &$comment) {
        $member = get_member_from_array($comment['member_id']);
        $comment['first_name'] = $member['first_name'] ?? 'Unbekannt';
        $comment['last_name'] = $member['last_name'] ?? '';
    }
    unset($comment);
    
    // Prüfen ob User der Ersteller ist
    $is_creator = ($item['created_by_member_id'] == $current_user['member_id'] || $is_admin);
    ?>
    
    <div id="top-<?php echo $item['item_id']; ?>" style="margin: 20px 0; padding: 15px; border: 2px solid #2c5aa0; border-radius: 8px; background: white;">
        
        <!-- TOP Header -->
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 15px; border-bottom: 2px solid #2c5aa0; padding-bottom: 10px;">
            <div style="flex: 1;">
                <h3 style="margin: 0 0 5px 0; color: #2c5aa0;">
                    <?php echo htmlspecialchars($top_display); ?>
                    <?php if ($item['is_confidential']): ?>
                        <span style="color: #d32f2f; font-size: 0.9em;">🔒 Vertraulich</span>
                    <?php endif; ?>
                </h3>
                <div style="color: #666; font-size: 0.9em;">
                    <?php echo $category_display; ?>
                    <?php if (!empty($item['referent_first']) || !empty($item['referent_last'])): ?>
                        | Antragsteller: <?php echo htmlspecialchars(trim($item['referent_first'] . ' ' . $item['referent_last'])); ?>
                    <?php elseif ($item['creator_first'] && $item['creator_last']): ?>
                        | Erstellt von: <?php echo htmlspecialchars($item['creator_first'] . ' ' . $item['creator_last']); ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <div style="display: flex; gap: 10px; align-items: center;">
                <!-- Durchschnittswerte -->
                <div style="text-align: center; background: #e3f2fd; padding: 8px 12px; border-radius: 5px;">
                    <div style="font-size: 0.8em; color: #666;">Ø Priorität</div>
                    <div style="font-weight: bold; color: #2c5aa0; font-size: 1.2em;">
                        <?php echo $item['priority'] ? number_format($item['priority'], 1) : '-'; ?>
                    </div>
                </div>
                <div style="text-align: center; background: #e3f2fd; padding: 8px 12px; border-radius: 5px;">
                    <div style="font-size: 0.8em; color: #666;">Ø Dauer</div>
                    <div style="font-weight: bold; color: #2c5aa0; font-size: 1.2em;">
                        <?php echo $item['estimated_duration'] ? $item['estimated_duration'] . ' min' : '-'; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Titel -->
        <div style="margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px; color: #333;">Titel:</strong>
            <div style="padding: 8px; background: #f5f5f5; border-radius: 4px;">
                <?php echo nl2br(htmlspecialchars($item['title'])); ?>
            </div>
        </div>
        
        <!-- Beschreibung -->
        <?php if ($item['description']): ?>
        <div style="margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px; color: #333;">Beschreibung:</strong>
            <div style="padding: 8px; background: #f5f5f5; border-radius: 4px;">
                <?php echo nl2br(htmlspecialchars($item['description'])); ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Antragstext bei Kategorie "Antrag" -->
        <?php if ($item['category'] === 'antrag_beschluss' && $item['proposal_text']): ?>
        <div style="margin-bottom: 15px;">
            <strong style="display: block; margin-bottom: 5px; color: #333;">📜 Antragstext:</strong>
            <div style="padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 4px;">
                <?php echo nl2br(htmlspecialchars($item['proposal_text'])); ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Vollständiger Antrag bei verlinktem Antrag -->
        <?php if ($item['antrnr'] && sv_module_enabled($pdo, 'proposals')): ?>
            <?php
            // Antragsdaten laden
            $antrag_stmt = $pdo->prepare("SELECT titel, beschluss FROM " . TABLE_ANTRAEGE . " WHERE antrnr = ?");
            $antrag_stmt->execute([$item['antrnr']]);
            $antrag_data = $antrag_stmt->fetch(PDO::FETCH_ASSOC);
            ?>
            <?php if ($antrag_data): ?>
            <div style="margin-bottom: 15px; border: 2px solid #4caf50; border-radius: 8px; padding: 15px; background: #f0f8f0;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <strong style="color: #4caf50; font-size: 16px;">📋 Antrag <?php echo htmlspecialchars($item['antrnr']); ?></strong>
                    <a href="antrag_ansehen.php?antrnr=<?php echo urlencode($item['antrnr']); ?>"
                       target="_blank"
                       style="background: #4caf50; color: white; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 13px;">
                        🔗 Vollständigen Antrag öffnen
                    </a>
                </div>

                <div style="margin-bottom: 10px;">
                    <strong style="display: block; margin-bottom: 5px; color: #333;">Titel:</strong>
                    <div style="padding: 8px; background: white; border-radius: 4px; border: 1px solid #ddd;">
                        <?php echo nl2br(htmlspecialchars($antrag_data['titel'])); ?>
                    </div>
                </div>

                <div>
                    <strong style="display: block; margin-bottom: 5px; color: #333;">Beschlusstext:</strong>
                    <div style="padding: 8px; background: white; border-radius: 4px; border: 1px solid #ddd;">
                        <?php echo nl2br(htmlspecialchars($antrag_data['beschluss'])); ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Bearbeiten-Button (nur für Ersteller) -->
        <?php if ($is_creator): ?>
        <details style="margin-bottom: 15px; border: 1px solid #ccc; border-radius: 5px; padding: 10px; background: #fafafa;">
            <summary style="cursor: pointer; font-weight: bold; color: #555;">
                ✏️ TOP bearbeiten
            </summary>
            <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>" style="margin-top: 10px;">
                <input type="hidden" name="edit_agenda_item" value="1">
                <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                
                <div style="margin-bottom: 10px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">Titel:</label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($item['title']); ?>" 
                           required style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                </div>
                
                <div style="margin-bottom: 10px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">Beschreibung:</label>
                    <textarea name="description" rows="3" 
                              style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"><?php echo htmlspecialchars($item['description']); ?></textarea>
                </div>
                
                <div style="margin-bottom: 10px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">Kategorie:</label>
                    <?php render_category_select('category', 'edit_' . $item['item_id'] . '_category', $item['category'], 'toggleProposalField("edit_' . $item['item_id'] . '")', ($meeting['allow_decisions'] ?? 1) == 1); ?>
                    <div id="edit_<?php echo $item['item_id']; ?>_sonstiges_hint" style="display:<?php echo $item['category'] === 'sonstiges' ? 'block' : 'none'; ?>; margin-top:6px; padding:8px; background:#f5f5f5; border-left:4px solid #9e9e9e; color:#555; font-size:13px;">Themen bitte unter Kommentare eintragen.</div>
                </div>

                <div id="edit_<?php echo $item['item_id']; ?>_proposal" style="margin-bottom: 10px; display: <?php echo $item['category'] === 'antrag_beschluss' ? 'block' : 'none'; ?>;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">📄 Antragstext:</label>
                    <textarea name="proposal_text" rows="3"
                              style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"><?php echo htmlspecialchars($item['proposal_text'] ?? ''); ?></textarea>
                </div>
                
                <?php if ($item['is_confidential']): ?>
                <div style="margin-bottom: 10px; padding: 8px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px;">
                    🔒 <strong>Vertraulich</strong> - Dieser Status kann nach Erstellung nicht mehr geändert werden
                </div>
                <?php endif; ?>

                <?php if ($is_admin): ?>
                <div style="margin-bottom: 10px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">👤 Antragsteller:</label>
                    <select name="referent_member_id" style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                        <option value="">— kein Antragsteller —</option>
                        <?php
                        $ref_ids_stmt2 = $pdo->prepare("SELECT member_id FROM svmeeting_participants WHERE meeting_id = ?");
                        $ref_ids_stmt2->execute([$current_meeting_id]);
                        $ref_ids2 = $ref_ids_stmt2->fetchAll(PDO::FETCH_COLUMN);
                        $ref_members2 = [];
                        foreach ($ref_ids2 as $rpid2) {
                            $rm2 = get_member_by_id($pdo, $rpid2);
                            if ($rm2) $ref_members2[] = $rm2;
                        }
                        usort($ref_members2, fn($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
                        $cur_referent = $item['referent_member_id'] ?? null;
                        foreach ($ref_members2 as $rm2):
                            $sel2 = ($rm2['member_id'] == $cur_referent) ? 'selected' : '';
                        ?>
                            <option value="<?= (int)$rm2['member_id'] ?>" <?= $sel2 ?>>
                                <?= htmlspecialchars($rm2['first_name'] . ' ' . $rm2['last_name']) ?>
                            </option>
                        <?php endforeach; ?>
                        <?php
                        $ref_other2 = array_filter(get_all_members($pdo), fn($m) => !in_array($m['member_id'], $ref_ids2));
                        usort($ref_other2, fn($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
                        if ($ref_other2): ?>
                            <optgroup label="Weitere Mitglieder (nicht eingeladen)">
                            <?php foreach ($ref_other2 as $rm2): ?>
                                <option value="<?= (int)$rm2['member_id'] ?>" <?= ($rm2['member_id'] == $cur_referent) ? 'selected' : '' ?>><?= htmlspecialchars($rm2['first_name'] . ' ' . $rm2['last_name']) ?></option>
                            <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div style="display: flex; gap: 10px;">
                    <button type="submit" style="background: #4CAF50; color: white; padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer;">
                        💾 Speichern
                    </button>
                    <button type="submit" name="delete_agenda_item" value="1" 
                            onclick="return confirm('TOP wirklich löschen?')"
                            style="background: #f44336; color: white; padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer;">
                        🗑️ Löschen
                    </button>
                </div>
            </form>
        </details>
        <?php endif; ?>

        <!-- TOP verschieben (nur für Einladende, Protokollant, Sitzungsleiter; nicht für TOP 0 und 99) -->
        <?php if ($can_move_tops && !empty($future_meetings) && !in_array($item['top_number'], [0, 99])): ?>
        <details style="margin-bottom: 15px; border: 1px solid #ff9800; border-radius: 5px; padding: 10px; background: #fff8f0;">
            <summary style="cursor: pointer; font-weight: bold; color: #e65100;">
                📤 TOP zu künftiger Sitzung verschieben
            </summary>
            <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>" style="margin-top: 10px;" onsubmit="return confirm('TOP wirklich zur ausgewählten Sitzung verschieben?');">
                <input type="hidden" name="move_agenda_item" value="1">
                <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">

                <div style="margin-bottom: 10px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: bold;">Zielsitzung:</label>
                    <select name="target_meeting_id" required style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;">
                        <option value="">-- Bitte wählen --</option>
                        <?php foreach ($future_meetings as $fm): ?>
                            <option value="<?php echo $fm['meeting_id']; ?>">
                                <?php echo htmlspecialchars($fm['meeting_name']); ?>
                                (<?php echo date('d.m.Y H:i', strtotime($fm['meeting_date'])); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small style="display: block; margin-top: 5px; color: #666;">
                        Der TOP wird aus dieser Sitzung entfernt und zur ausgewählten Sitzung verschoben.
                    </small>
                </div>

                <button type="submit" style="background: #ff9800; color: white; padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer;">
                    📤 Verschieben
                </button>
            </form>
        </details>
        <?php endif; ?>

        <!-- Kommentare & Diskussion -->
        <div style="margin: 15px 0; padding: 12px; background: #fff; border: 1px solid #ddd; border-radius: 5px;">
            <strong style="display: block; margin-bottom: 10px; color: #333;">💬 Kommentare & Diskussion</strong>

            <!-- Bestehende Kommentare anzeigen (nur wenn vorhanden) -->
            <?php if (!empty($comments)): ?>
            <div style="margin-bottom: 10px; padding: 8px; background: #f9f9f9; border-radius: 4px;">
                <?php foreach ($comments as $comment): ?>
                    <?php render_comment_line($comment, 'full'); ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Kommentar hinzufügen (immer anzeigen) -->
            <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>">
                <input type="hidden" name="add_comment_preparation" value="1">
                <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">

                <textarea name="comment" rows="2" placeholder="Dein Kommentar zu diesem TOP..."
                          style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; margin-bottom: 8px; font-size: 14px;"></textarea>

                <button type="submit" style="background: #2c5aa0; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 13px;">
                    💬 Kommentar hinzufügen
                </button>
            </form>
        </div>

        <!-- Dateianhänge (kompakt) -->
        <details style="margin-bottom: 10px;">
            <summary style="cursor: pointer; padding: 8px; background: #f5f5f5; border: 1px solid #ddd; border-radius: 4px; font-size: 13px;">
                📎 Dateianhänge (<?php
                // Anzahl vorhandener Attachments
                $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM svagenda_attachments WHERE item_id = ?");
                $stmt_count->execute([$item['item_id']]);
                echo $stmt_count->fetchColumn();
                ?>)
            </summary>
            <div style="margin-top: 10px; padding: 10px; background: #fafafa; border: 1px solid #e0e0e0; border-radius: 4px;">
                <?php
                // Vorhandene Attachments laden
                $stmt_attachments = $pdo->prepare("
                    SELECT aa.*
                    FROM svagenda_attachments aa
                    WHERE aa.item_id = ?
                    ORDER BY aa.uploaded_at DESC
                ");
                $stmt_attachments->execute([$item['item_id']]);
                $attachments = $stmt_attachments->fetchAll(PDO::FETCH_ASSOC);

                // Mitgliederdaten über Adapter laden
                foreach ($attachments as &$att) {
                    if ($att['uploaded_by_member_id']) {
                        $member = get_member_by_id($pdo, $att['uploaded_by_member_id']);
                        if ($member) {
                            $att['first_name'] = $member['first_name'];
                            $att['last_name'] = $member['last_name'];
                        } else {
                            $att['first_name'] = 'Unbekannt';
                            $att['last_name'] = '';
                        }
                    } else {
                        $att['first_name'] = '';
                        $att['last_name'] = '';
                    }
                }
                unset($att);
                ?>

                <!-- Vorhandene Dateien -->
                <div id="attachments-list-<?php echo $item['item_id']; ?>">
                    <?php if (!empty($attachments)): ?>
                        <div style="margin-bottom: 10px;">
                            <?php foreach ($attachments as $att): ?>
                                <div style="padding: 6px; background: white; border: 1px solid #ddd; border-radius: 3px; margin-bottom: 4px; display: flex; justify-content: space-between; align-items: center; font-size: 13px;">
                                    <div>
                                        📄 <strong><?php echo htmlspecialchars($att['original_filename']); ?></strong>
                                        <small style="color: #666;">(<?php echo number_format($att['filesize'] / 1024, 1); ?> KB)</small>
                                    </div>
                                    <div>
                                        <a href="<?php echo htmlspecialchars($att['filepath']); ?>" download style="margin-right: 5px; font-size: 12px;">⬇️</a>
                                        <?php if ($att['uploaded_by_member_id'] == $current_user['member_id'] || $is_admin): ?>
                                            <button onclick="deleteAttachment(<?php echo $att['attachment_id']; ?>, <?php echo $item['item_id']; ?>)" style="background: none; border: none; cursor: pointer; font-size: 12px;">🗑️</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Drag & Drop Zone (kompakt) -->
                <div class="drop-zone" id="drop-zone-<?php echo $item['item_id']; ?>"
                     ondrop="handleDrop(event, <?php echo $item['item_id']; ?>)"
                     ondragover="allowDrop(event)"
                     ondragleave="dragLeave(event)"
                     style="border: 1px dashed #999; border-radius: 4px; padding: 15px; text-align: center; background: #fefefe; cursor: pointer; font-size: 12px;">

                    <input type="file" id="file-input-<?php echo $item['item_id']; ?>"
                           multiple
                           style="display: none;"
                           onchange="handleFileSelect(event, <?php echo $item['item_id']; ?>)">

                    <div onclick="document.getElementById('file-input-<?php echo $item['item_id']; ?>').click()">
                        <span style="font-size: 20px;">📎</span>
                        <span style="color: #666;">Dateien hier ablegen oder klicken</span>
                        <small style="display: block; color: #999; margin-top: 3px;">Max. 10 MB pro Datei</small>
                    </div>
                </div>

                <!-- Upload Progress -->
                <div id="upload-progress-<?php echo $item['item_id']; ?>" style="display: none; margin-top: 8px;">
                    <div style="background: #e3f2fd; padding: 8px; border-radius: 3px; font-size: 12px;">
                        <strong>⏳ Uploading...</strong>
                        <div id="upload-status-<?php echo $item['item_id']; ?>"></div>
                    </div>
                </div>
            </div>
        </details>
        
    </div>
<?php endforeach; ?>

<!-- Sitzung starten Button -->
<?php if ($can_edit_meeting): ?>
    <div style="margin: 30px 0; padding: 20px; background: #4CAF50; border-radius: 8px; text-align: center;">
        <form method="POST" action="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>" onsubmit="return confirm('Sitzung jetzt starten? Danach kann nur der Protokollführer neue TOPs hinzufügen.');">
            <input type="hidden" name="start_meeting" value="1">
            <button type="submit" style="background: white; color: #4CAF50; padding: 15px 30px; border: none; border-radius: 5px; cursor: pointer; font-size: 1.2em; font-weight: bold;">
                ▶️ Sitzung starten
            </button>
        </form>
    </div>
<?php endif; ?>

<script>
// ============================================
// Drag & Drop File Upload
// ============================================

function allowDrop(e) {
    e.preventDefault();
    e.currentTarget.style.background = '#e3f2fd';
    e.currentTarget.style.borderColor = '#1976d2';
}

function dragLeave(e) {
    e.currentTarget.style.background = '#f5f5f5';
    e.currentTarget.style.borderColor = '#2196f3';
}

function handleDrop(e, itemId) {
    e.preventDefault();
    e.currentTarget.style.background = '#f5f5f5';
    e.currentTarget.style.borderColor = '#2196f3';

    const files = e.dataTransfer.files;
    uploadFiles(files, itemId);
}

function handleFileSelect(e, itemId) {
    const files = e.target.files;
    uploadFiles(files, itemId);
}

function uploadFiles(files, itemId) {
    if (files.length === 0) return;

    const formData = new FormData();
    for (let file of files) {
        formData.append('files[]', file);
    }
    formData.append('item_id', itemId);

    // Progress anzeigen
    const progressDiv = document.getElementById('upload-progress-' + itemId);
    const statusDiv = document.getElementById('upload-status-' + itemId);
    progressDiv.style.display = 'block';
    statusDiv.innerHTML = 'Uploading ' + files.length + ' Datei(en)...';

    fetch('upload_agenda_attachment.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            statusDiv.innerHTML = '✅ ' + data.uploaded.length + ' Datei(en) erfolgreich hochgeladen!';

            // Seite neu laden um Attachments anzuzeigen
            setTimeout(() => {
                location.reload();
            }, 1000);
        } else {
            statusDiv.innerHTML = '❌ Fehler: ' + (data.error || 'Unbekannter Fehler');
        }

        if (data.errors && data.errors.length > 0) {
            statusDiv.innerHTML += '<br><small>' + data.errors.join('<br>') + '</small>';
        }

        // Progress nach 3 Sekunden ausblenden
        setTimeout(() => {
            progressDiv.style.display = 'none';
        }, 3000);
    })
    .catch(error => {
        statusDiv.innerHTML = '❌ Upload-Fehler: ' + error.message;
        console.error('Upload error:', error);
    });
}

function deleteAttachment(attachmentId, itemId) {
    if (!confirm('Datei wirklich löschen?')) return;

    fetch('delete_agenda_attachment.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'attachment_id=' + attachmentId
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Fehler: ' + (data.error || 'Löschen fehlgeschlagen'));
        }
    })
    .catch(error => {
        alert('Fehler beim Löschen: ' + error.message);
        console.error('Delete error:', error);
    });
}

// Drag & Drop Styling
document.addEventListener('DOMContentLoaded', function() {
    const dropZones = document.querySelectorAll('.drop-zone');
    dropZones.forEach(zone => {
        zone.addEventListener('dragover', function(e) {
            this.style.transform = 'scale(1.02)';
        });
        zone.addEventListener('dragleave', function(e) {
            this.style.transform = 'scale(1)';
        });
        zone.addEventListener('drop', function(e) {
            this.style.transform = 'scale(1)';
        });
    });
});
</script>
