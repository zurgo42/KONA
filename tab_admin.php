<?php

// Benachrichtigungsmodul laden
require_once 'module_notifications.php';
/**
 * tab_admin.php - Admin-Verwaltung (Präsentation)
 * Bereinigt: 29.10.2025 02:45 MEZ
 *
 * Zeigt Admin-Verwaltung an (nur für Admins)
 * Nur Darstellung - alle Verarbeitungen in process_admin.php
 */

// Logik einbinden
?>

<style>
/* Hellere, besser lesbare Überschriften */
.admin-section-header {
    color: #333 !important;
    background: #ffc107 !important;
    padding: 8px 15px !important;
    border-radius: 6px !important;
    margin-bottom: 10px !important;
    cursor: pointer !important;
    user-select: none !important;
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    font-size: 15px !important;
    font-weight: 600 !important;
}

.admin-section-header:hover {
    background: #ffb300 !important;
}

.admin-section-header::after {
    content: '▼';
    transition: transform 0.3s;
    font-size: 12px;
}

.admin-section-header.collapsed::after {
    transform: rotate(-90deg);
}

.admin-section-content {
    max-height: 9999px;
    overflow: hidden;
    transition: max-height 0.4s ease-out;
    font-size: 13px;
}
.admin-section-content.expanded {
    overflow: visible;
}

.admin-section-content.collapsed {
    max-height: 0;
}

.admin-section-content table {
    font-size: 13px;
}

.admin-section-content h3,
.admin-section-content h4 {
    font-size: 16px;
}

/* Kompaktere Logfile-Darstellung */
.compact-log-table {
    font-size: 12px !important;
}

.compact-log-table td {
    padding: 6px 8px !important;
}

/* End Meeting Modal */
#end-meeting-modal {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.5);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

#end-meeting-modal .modal-content {
    background: white;
    padding: 30px;
    border-radius: 8px;
    max-width: 500px;
    width: 90%;
    box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}

.btn-warning {
    background: #ff9800;
    color: white;
    border: none;
    padding: 6px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-weight: 600;
}

.btn-warning:hover {
    background: #f57c00;
}
</style>

<script>
// Akkordion-Funktionalität für Admin-Sektionen
function toggleSection(header) {
    header.classList.toggle('collapsed');
    const content = header.nextElementSibling;
    const isCollapsing = !content.classList.contains('collapsed');
    if (isCollapsing) {
        content.classList.remove('expanded');
    }
    content.classList.toggle('collapsed');
    if (!isCollapsing) {
        content.addEventListener('transitionend', function handler() {
            content.classList.add('expanded');
            content.removeEventListener('transitionend', handler);
        });
    }
}

// Initialize: Start with all sections collapsed
document.addEventListener('DOMContentLoaded', function() {
    // Alle Sektionen initial eingeklappt
    const allHeaders = document.querySelectorAll('.admin-section-header');
    allHeaders.forEach(header => {
        if (!header.classList.contains('collapsed')) {
            toggleSection(header);
        }
    });
});
</script>

<!-- BENACHRICHTIGUNGEN -->
<?php render_user_notifications($pdo, $current_user['member_id']); ?>

<h2>⚙️ Admin-Verwaltung</h2>


<?php if ($success_message): ?>

    <div class="message"><?php echo htmlspecialchars($success_message); ?></div>
<?php endif; ?>


<?php if ($error_message): ?>

    <div class="error-message"><?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>


<!-- Mobile Warnung -->
<div class="alert alert-warning mobile-only" style="margin-bottom: 20px; padding: 15px; background: #fff3cd; border: 1px solid #ffc107; border-radius: 6px;">
    <strong>⚠️ Hinweis:</strong> Diese Seite ist für den PC optimiert, und daher für das Smartphone nur bedingt geeignet!
</div>

<!-- Statistik-Übersicht -->
<div class="info-box" style="margin-bottom: 30px;">
    <strong>📊 Übersicht:</strong> 
    <?php echo $stats['total']; ?> Meetings gesamt 
    (<?php echo $stats['preparation']; ?> in Vorbereitung, 
    <?php echo $stats['active']; ?> aktiv, 
    <?php echo $stats['ended']; ?> beendet, 
    <?php echo $stats['archived']; ?> archiviert) • 
    <?php echo count($members); ?> Mitglieder •
    <?php echo count($open_todos); ?> offene ToDos
</div>

<!-- Hinweis auf Grundkonfiguration -->
<div style="margin-bottom: 30px; padding: 15px 20px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 6px; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <strong style="color: #856404;">⚙️ Grundkonfiguration:</strong>
        <span style="color: #856404;"> Ressorts, Antragstypen, Zugriffs-Logs, Datenbank-Wartung, Datenbank-Protokoll und weitere kritische Bereiche (Passwortschutz)</span>
    </div>
    <a href="?tab=admin_init" style="padding: 8px 20px; background: #dc3545; color: white; text-decoration: none; border-radius: 4px; font-weight: 600; white-space: nowrap;">
        Zur Initialisierung →
    </a>
</div>

<!-- Schnellnavigation -->
<div style="margin-bottom:18px;padding:10px 14px;background:var(--bg-secondary,#f5f5f5);border:1px solid var(--border-color,#ddd);border-radius:6px;font-size:12px;display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;">
    <strong style="font-size:11px;color:#888;white-space:nowrap;">Springe zu:</strong>
    <a href="#admin-meetings"     onclick="openSection('admin-meetings')"     style="text-decoration:none;color:var(--link-color,#1565c0);">📅 Meetings</a>
    <a href="#admin-todos"        onclick="openSection('admin-todos')"        style="text-decoration:none;color:var(--link-color,#1565c0);">✅ ToDos</a>
    <?php if (defined('MEMBER_SOURCE') && MEMBER_SOURCE === 'berechtigte'): ?>
    <a href="<?= htmlspecialchars(defined('MEMBER_MGMT_URL') ? MEMBER_MGMT_URL : 'berechtigte_editor.php') ?>" style="text-decoration:none;color:var(--link-color,#1565c0);">👥 Mitglieder (extern)</a>
    <?php else: ?>
    <a href="#admin-members"      onclick="openSection('admin-members')"      style="text-decoration:none;color:var(--link-color,#1565c0);">👥 Mitglieder</a>
    <?php endif; ?>
    <a href="#admin-polls"        onclick="openSection('admin-polls')"        style="text-decoration:none;color:var(--link-color,#1565c0);">📊 Umfragen</a>
    <a href="#admin-absences"     onclick="openSection('admin-absences')"     style="text-decoration:none;color:var(--link-color,#1565c0);">🏖️ Abwesenheiten</a>
    <a href="#admin-texts"        onclick="openSection('admin-texts')"        style="text-decoration:none;color:var(--link-color,#1565c0);">📝 Texte</a>
    <a href="#admin-log"          onclick="openSection('admin-log')"          style="text-decoration:none;color:var(--link-color,#1565c0);">📋 Admin-Protokoll</a>
    <a href="#antrags-protokoll"  onclick="openSection('antrags-protokoll')"  style="text-decoration:none;color:var(--link-color,#1565c0);">📜 Antrags-Protokoll</a>
    <a href="?tab=admin_init" style="text-decoration:none;color:var(--link-color,#1565c0);">🔒 Grundkonfiguration &amp; Systembereiche</a>
</div>
<script>
function openSection(id) {
    const el = document.getElementById(id);
    if (!el) return;
    const header = el.querySelector('.admin-section-header');
    const content = el.querySelector('.admin-section-content');
    if (header && content && content.classList.contains('collapsed')) {
        toggleSection(header);
    }
}
</script>

<!-- Meeting-Verwaltung -->
<div id="admin-meetings" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">📅 Meeting-Verwaltung</h3>

    <div class="admin-section-content">
    <table class="admin-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Meeting</th>
                <th>Datum</th>
                <th>Status</th>
                <th>Sichtbarkeit</th>
                <th>Eingeladen von</th>
                <th>Teilnehmer</th>
                <th>TOPs</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($meetings as $meeting): ?>
                <tr>
                    <td><?php echo $meeting['meeting_id']; ?></td>
                    <td><?php echo htmlspecialchars($meeting['meeting_name'] ?? ''); ?></td>
                    <td><?php echo date('d.m.Y H:i', strtotime($meeting['meeting_date'])); ?></td>
                    <td>
                        <span class="status-badge status-<?php echo $meeting['status']; ?>">
                            <?php
                            $status_labels = [
                                'preparation' => '📝 Vorbereitung',
                                'active' => '🟢 Läuft',
                                'ended' => '⏸️ Beendet',
                                'archived' => '📦 Archiviert'
                            ];
                            echo $status_labels[$meeting['status']] ?? $meeting['status'];
                            ?>
                        </span>
                    </td>
                    <td>
                        <?php
                        $visibility_labels = [
                            'public' => '🌐 Öffentlich',
                            'authenticated' => '🔓 Angemeldet',
                            'invited_only' => '🔒 Nur Eingeladene'
                        ];
                        echo $visibility_labels[$meeting['visibility_type'] ?? 'invited_only'] ?? $meeting['visibility_type'];
                        ?>
                    </td>
                    <td><?php echo htmlspecialchars($meeting['inviter_first_name'] . ' ' . $meeting['inviter_last_name']); ?></td>
                    <td><?php echo $meeting['participant_count']; ?></td>
                    <td><?php echo $meeting['agenda_count']; ?></td>
                    <td class="action-buttons">
                        <button class="btn-view" onclick="editMeeting(<?php echo $meeting['meeting_id']; ?>)">✏️</button>
                        <?php if ($meeting['status'] === 'active'): ?>
                            <button class="btn-warning"
                                    onclick="showEndMeetingModal(<?php echo $meeting['meeting_id']; ?>, '<?php echo htmlspecialchars($meeting['meeting_name'], ENT_QUOTES); ?>')"
                                    title="Sitzung manuell beenden">
                                ⏹️
                            </button>
                        <?php endif; ?>
                        <form method="POST" onsubmit="return confirm('Meeting wirklich löschen? Alle TOPs und Kommentare gehen verloren!');">
                            <input type="hidden" name="meeting_id" value="<?php echo $meeting['meeting_id']; ?>">
                            <button type="submit" name="delete_meeting" class="btn-delete">🗑️</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <!-- Edit Meeting Modal -->
    <div id="edit-meeting-modal" class="modal">
        <div class="modal-content">
            <h3>Meeting bearbeiten</h3>
            <form method="POST" id="edit-meeting-form">
                <input type="hidden" name="meeting_id" id="edit_meeting_id">
                <div class="form-group">
                    <label>Meeting-Name:</label>
                    <input type="text" name="meeting_name" id="edit_meeting_name" required>
                </div>
                <div class="form-group">
                    <label>Datum & Uhrzeit:</label>
                    <input type="datetime-local" name="meeting_date" id="edit_meeting_date" required>
                </div>
                <div class="form-group">
                    <label>Voraussichtliches Ende:</label>
                    <input type="datetime-local" name="expected_end_date" id="edit_expected_end_date">
                </div>
                <div class="form-group">
                    <label>Antragsschluss:</label>
                    <input type="datetime-local" name="submission_deadline" id="edit_submission_deadline">
                    <small style="display: block; margin-top: 5px; color: #666;">
                        Bis zu diesem Zeitpunkt dürfen Teilnehmer neue Tagesordnungspunkte hinzufügen.<br>
                        Standard: 24 Stunden vor Sitzungsbeginn. Danach können nur noch Protokollant und Admins TOPs hinzufügen.
                    </small>
                </div>
                <div class="form-group">
                    <label>Ort:</label>
                    <input type="text" name="location" id="edit_location">
                </div>
                <div class="form-group">
                    <label>Videokonferenz-Link:</label>
                    <input type="url" name="video_link" id="edit_video_link">
                </div>
                <div class="form-group">
                    <label>Status:</label>
                    <select name="status" id="edit_status" required>
                        <option value="preparation">Vorbereitung</option>
                        <option value="active">Aktiv</option>
                        <option value="ended">Beendet</option>
                        <option value="protocol_ready">Protokoll zur Genehmigung</option>
                        <option value="archived">Archiviert</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Sichtbarkeit:</label>
                    <select name="visibility_type" id="edit_visibility_type" required>
                        <option value="invited_only">🔒 Nur Eingeladene</option>
                        <option value="authenticated">🔓 Alle Angemeldeten</option>
                        <option value="public">🌐 Öffentlich</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Eingeladen von:</label>
                    <select name="invited_by_member_id" id="edit_invited_by_member_id" required>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo $m['member_id']; ?>">
                                <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Sitzungsleitung:</label>
                        <select name="chairman_id" id="edit_chairman_id">
                            <option value="">Noch nicht gewählt</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?php echo $m['member_id']; ?>">
                                    <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Protokollführung:</label>
                        <select name="secretary_id" id="edit_secretary_id">
                            <option value="">Noch nicht gewählt</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?php echo $m['member_id']; ?>">
                                    <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label>Teilnehmer:</label>
                    <div style="max-height: 200px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; border-radius: 4px;">
                        <?php foreach ($members as $m): ?>
                            <label style="display: block; margin-bottom: 5px;">
                                <input type="checkbox" name="participant_ids[]" value="<?php echo $m['member_id']; ?>" class="edit-participant-checkbox">
                                <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="submit" name="edit_meeting" class="btn-primary">Speichern</button>
                <button type="button" onclick="closeEditMeetingModal()" class="btn-secondary">Abbrechen</button>
            </form>
        </div>
    </div>

    <!-- End Meeting Modal (für Admins) -->
    <div id="end-meeting-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <h3>⏹️ Sitzung manuell beenden</h3>
            <p style="color: #dc3545; margin-bottom: 15px;">
                <strong>⚠️ Hinweis:</strong> Diese Funktion sollte nur verwendet werden, wenn der Protokollant
                vergessen hat, die Sitzung zu beenden.
            </p>
            <form method="POST" id="end-meeting-form">
                <input type="hidden" name="admin_end_meeting" value="1">
                <input type="hidden" name="meeting_id" id="end_meeting_id">

                <div class="form-group">
                    <label>Meeting:</label>
                    <input type="text" id="end_meeting_name" readonly style="background: #f5f5f5;">
                </div>

                <div class="form-group">
                    <label>Endzeitpunkt:</label>
                    <input type="datetime-local" name="end_time" id="end_meeting_time" required>
                    <small style="display: block; margin-top: 5px; color: #666;">
                        Trage hier den tatsächlichen Endzeitpunkt der Sitzung ein
                    </small>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="submit" class="btn-danger">Sitzung beenden</button>
                    <button type="button" onclick="closeEndMeetingModal()" class="btn-secondary">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    </div> <!-- End admin-section-content -->
</div>

<!-- ToDo-Verwaltung -->
<div id="admin-todos" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">✅ ToDo-Verwaltung</h3>

    <div class="admin-section-content">
        <button onclick="showAddTodoForm()" class="btn-primary" style="margin-bottom: 15px;">+ Neues ToDo erstellen</button>

        <!-- Add Todo Form -->
        <div id="add-todo-form" class="form-box" style="display: none; margin-bottom: 20px;">
            <h4>Neues ToDo erstellen</h4>
            <form method="POST">
                <input type="hidden" name="admin_create_todo" value="1">
                <div class="form-group">
                    <label>Titel *</label>
                    <input type="text" name="title" required placeholder="z.B. Präsentation vorbereiten">
                </div>
                <div class="form-group">
                    <label>Beschreibung</label>
                    <textarea name="description" rows="3" placeholder="Details zur Aufgabe..."></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Zuweisen an *</label>
                        <select name="assigned_to_member_id" required>
                            <option value="">-- Bitte wählen --</option>
                            <?php foreach ($members as $m): ?>
                                <option value="<?php echo $m['member_id']; ?>">
                                    <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name'] . ' (' . get_role_display_name($m['role']) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Fälligkeitsdatum</label>
                        <input type="date" name="due_date">
                    </div>
                </div>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="is_private" value="1">
                        Privat (nur für Ersteller und Empfänger sichtbar)
                    </label>
                </div>
                <button type="submit" class="btn-primary">ToDo erstellen</button>
                <button type="button" onclick="hideAddTodoForm()" class="btn-secondary">Abbrechen</button>
            </form>
        </div>

        <!-- Todos Tabelle -->
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Titel</th>
                    <th>Zugewiesen an</th>
                    <th>Erstellt von</th>
                    <th>Status</th>
                    <th>Fällig am</th>
                    <th>Privat</th>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Alle TODOs laden (Admin sieht alle) - Adapter-kompatibel
                try {
                    $all_todos_stmt = $pdo->query("
                        SELECT t.*
                        FROM svtodos t
                        ORDER BY
                            CASE t.status
                                WHEN 'open' THEN 1
                                WHEN 'in progress' THEN 2
                                WHEN 'delayed' THEN 3
                                WHEN 'done' THEN 4
                            END,
                            t.due_date ASC,
                            t.todo_id DESC
                    ");
                    $all_todos = $all_todos_stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Member-Daten über Adapter holen
                    foreach ($all_todos as &$todo) {
                        if ($todo['assigned_to_member_id']) {
                            $assigned = get_member_by_id($pdo, $todo['assigned_to_member_id']);
                            $todo['assigned_first'] = $assigned['first_name'] ?? '';
                            $todo['assigned_last'] = $assigned['last_name'] ?? '';
                        }
                        if ($todo['created_by_member_id']) {
                            $created = get_member_by_id($pdo, $todo['created_by_member_id']);
                            $todo['created_first'] = $created['first_name'] ?? '';
                            $todo['created_last'] = $created['last_name'] ?? '';
                        }
                    }
                    unset($todo);
                } catch (PDOException $e) {
                    error_log("Admin TODO Load Error: " . $e->getMessage());
                    $all_todos = [];
                }

                if (empty($all_todos)):
                ?>
                    <tr>
                        <td colspan="8" style="text-align: center; color: #999;">Keine TODOs vorhanden</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($all_todos as $todo):
                        $status_colors = [
                            'open' => '#ffc107',
                            'in progress' => '#2196f3',
                            'delayed' => '#f44336',
                            'done' => '#4caf50'
                        ];
                        $status_color = $status_colors[$todo['status']] ?? '#999';
                    ?>
                        <tr>
                            <td><?php echo $todo['todo_id']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($todo['title']); ?></strong>
                                <?php if ($todo['description']): ?>
                                    <br><small style="color: #666;"><?php echo htmlspecialchars(mb_substr($todo['description'], 0, 100)); ?><?php echo mb_strlen($todo['description']) > 100 ? '...' : ''; ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars(($todo['assigned_first'] ?? '') . ' ' . ($todo['assigned_last'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(($todo['created_first'] ?? '') . ' ' . ($todo['created_last'] ?? '')); ?></td>
                            <td>
                                <span class="status-badge" style="background: <?php echo $status_color; ?>; color: white; padding: 3px 8px; border-radius: 3px; font-size: 11px;">
                                    <?php echo htmlspecialchars($todo['status']); ?>
                                </span>
                            </td>
                            <td><?php echo $todo['due_date'] && $todo['due_date'] !== '0000-00-00' ? date('d.m.Y', strtotime($todo['due_date'])) : '-'; ?></td>
                            <td><?php echo $todo['is_private'] ? '🔒' : ''; ?></td>
                            <td>
                                <button class="btn-view" onclick="editTodo(<?php echo $todo['todo_id']; ?>)" title="Bearbeiten">✏️</button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('ToDo wirklich löschen?');">
                                    <input type="hidden" name="admin_delete_todo" value="1">
                                    <input type="hidden" name="todo_id" value="<?php echo $todo['todo_id']; ?>">
                                    <button type="submit" class="btn-delete" title="Löschen">🗑️</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Edit Todo Modal -->
        <div id="edit-todo-modal" class="modal">
            <div class="modal-content">
                <h3>ToDo bearbeiten</h3>
                <form method="POST" id="edit-todo-form">
                    <input type="hidden" name="admin_edit_todo" value="1">
                    <input type="hidden" name="todo_id" id="edit_todo_id">
                    <div class="form-group">
                        <label>Titel *</label>
                        <input type="text" name="title" id="edit_todo_title" required>
                    </div>
                    <div class="form-group">
                        <label>Beschreibung</label>
                        <textarea name="description" id="edit_todo_description" rows="3"></textarea>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Zugewiesen an *</label>
                            <select name="assigned_to_member_id" id="edit_todo_assigned_to" required>
                                <?php foreach ($members as $m): ?>
                                    <option value="<?php echo $m['member_id']; ?>">
                                        <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name'] . ' (' . get_role_display_name($m['role']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Status *</label>
                            <select name="status" id="edit_todo_status" required>
                                <option value="open">Open</option>
                                <option value="in progress">In Progress</option>
                                <option value="delayed">Delayed</option>
                                <option value="done">Done</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Fälligkeitsdatum</label>
                            <input type="date" name="due_date" id="edit_todo_due_date">
                        </div>
                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="is_private" id="edit_todo_is_private" value="1">
                                Privat
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="btn-primary">Speichern</button>
                    <button type="button" onclick="closeEditTodoModal()" class="btn-secondary">Abbrechen</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Mitgliederverwaltung -->
<div id="admin-members" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">👥 Mitgliederverwaltung</h3>

    <div class="admin-section-content">

    <?php if (defined('MEMBER_SOURCE') && MEMBER_SOURCE === 'berechtigte'): ?>
        <?php $member_mgmt_url = defined('MEMBER_MGMT_URL') ? MEMBER_MGMT_URL : 'berechtigte_editor.php'; ?>
        <div style="padding: 15px; background: var(--info-bg, #e3f2fd); border-left: 4px solid var(--info, #1565c0); border-radius: 4px; margin-bottom: 15px;">
            <strong>ℹ️ Externe Mitgliederverwaltung aktiv</strong><br>
            Die Mitglieder werden über eine externe Tabelle verwaltet.
            Bitte nutze dafür den <a href="<?= htmlspecialchars($member_mgmt_url) ?>" style="font-weight: 600;">Berechtigten-Editor →</a>
        </div>
    <?php else: ?>

    <button onclick="showAddMemberForm()" class="btn-primary">+ Neues Mitglied</button>
    
    <!-- Add Member Form -->
    <div id="add-member-form" class="form-box">
        <h4>Neues Mitglied hinzufügen</h4>
        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label>Vorname:</label>
                    <input type="text" name="first_name" required>
                </div>
                <div class="form-group">
                    <label>Nachname:</label>
                    <input type="text" name="last_name" required>
                </div>
            </div>
            <div class="form-group">
                <label>E-Mail:</label>
                <input type="email" name="email" required>
            </div>
            <div class="form-group">
                <label>Mitgliedsnummer (optional):</label>
                <input type="text" name="membership_number">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Rolle (nur Anzeige, steuert keine Rechte):</label>
                    <select name="role" required>
                        <option value="Mitglied">Mitglied</option>
                        <option value="Aktive">Aktive (aktiv 1–12)</option>
                        <option value="Fuehrungsteam">Führungsteam</option>
                        <option value="Assistenz">Assistenz</option>
                        <option value="GF">Geschäftsführung</option>
                        <option value="Vorstand">Vorstand</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_admin">
                        <span>Admin-Rechte</span>
                    </label>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Berechtigungslevel (aktiv):</label>
                    <input type="number" name="aktiv" value="1" min="0" max="19" title="0-19: 0=öffentlich, 10=Aktive, 15=Ressortleitung, 18=GF, 19=Vorstand">
                    <small style="color: #666;">0-19 (siehe Dokumentation für Details)</small>
                </div>
                <div class="form-group">
                    <label>Funktion/Ressort:</label>
                    <select name="funktion">
                        <option value="">Keine</option>
                        <optgroup label="Vorstand">
                            <option value="Vo">Vo - Vorstandsmitglied</option>
                            <option value="FVo">FVo - Vorstand Finanzen (Kassenwart)</option>
                            <option value="FVv">FVv - Vorstand + Vertreter Finanzvorstand</option>
                            <option value="GF">GF - Geschäftsführer</option>
                            <option value="VA">VA - Vorstandsassistenz</option>
                        </optgroup>
                        <optgroup label="Leitungsfunktionen">
                            <option value="RL">RL - Ressortleiter</option>
                            <option value="PL">PL - Projektleiter</option>
                            <option value="JT">JT - Organisator Jahrestreffen</option>
                            <option value="TM">TM - Teamleiter</option>
                            <option value="FP">FP - Finanzprüfer/Kassenprüfer</option>
                        </optgroup>
                        <optgroup label="Unterstützung">
                            <option value="SV">SV - Sekretariat Vorstand</option>
                            <option value="MB">MB - Mitgliederbetreuung</option>
                            <option value="Ka">Ka - Kassenführung</option>
                            <option value="Orga">Orga - Hilfsfunktion Antragstellung</option>
                            <option value="AD">AD - Technischer Admin</option>
                        </optgroup>
                        <optgroup label="Ehemalige (Aufbewahrungsfrist)">
                            <option value="Rx">Rx - ehemalige Ressortleitung</option>
                            <option value="Vx">Vx - ehemaliges Vorstandsmitglied</option>
                            <option value="Xx">Xx - früher berechtigtes sonstiges Mitglied</option>
                        </optgroup>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="checkbox-label">
                    <input type="checkbox" name="is_confidential" value="1">
                    <span>Vertraulich-Flag: darf vertrauliche TOPs, Protokolle und interne Anträge sehen</span>
                </label>
            </div>
            <div class="form-group" style="border:1px solid #ddd;border-radius:6px;padding:10px;">
                <strong>Persönliche Flags</strong> <small style="color:#666;">(unabhängig von Rolle und Stufe; ohne Haken gilt die Ableitung aus Funktion/aktiv)</small>
                <label class="checkbox-label"><input type="checkbox" name="flag_assistenz" value="1"><span>Assistenz – unterstützt den Vorstand (Sitzungen, Termine, ToDos, Beitritte verwalten)</span></label>
                <label class="checkbox-label"><input type="checkbox" name="flag_kasse" value="1"><span>Kasse – Freigaben anlegen/bearbeiten, Import</span></label>
                <label class="checkbox-label"><input type="checkbox" name="flag_pruefung" value="1"><span>Prüfung/Finanzen – Kassenprüfung, Finanz-Ressortleitung: sieht alle Freigaben</span></label>
            </div>
            <div class="form-group">
                <label>Passwort:</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" name="add_member" class="btn-primary">Mitglied hinzufügen</button>
            <button type="button" onclick="hideAddMemberForm()" class="btn-secondary">Abbrechen</button>
        </form>
    </div>
    
    <table class="admin-table">
        <thead>
            <tr>
                <th>ID</th>
                <th>Name</th>
                <th>E-Mail</th>
                <th>Rolle</th>
                <th>Berechtigung</th>
                <th>Funktion</th>
                <th>Admin</th>
                <th>Vertraulich</th>
                <th title="Assistenz / Kasse / Prüfung">Assist. / Kasse / Prüf.</th>
                <th>Aktionen</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($members as $member): ?>
                <tr>
                    <td><?php echo $member['member_id']; ?></td>
                    <td><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></td>
                    <td><?php echo htmlspecialchars($member['email']); ?></td>
                    <td><?php echo htmlspecialchars(get_role_display_name($member['role'])); ?></td>
                    <td><?php echo isset($member['aktiv']) ? $member['aktiv'] : '1'; ?></td>
                    <td><?php echo isset($member['funktion']) && $member['funktion'] ? htmlspecialchars($member['funktion']) : '-'; ?></td>
                    <td><?php echo $member['is_admin'] ? '✅' : '❌'; ?></td>
                    <td><?php echo $member['is_confidential'] ? '✅' : '❌'; ?></td>
                    <td style="white-space:nowrap;"><?php echo !empty($member['is_assistenz']) ? '✅' : '–'; ?> / <?php echo !empty($member['is_kasse']) ? '✅' : '–'; ?> / <?php echo !empty($member['is_pruefung']) ? '✅' : '–'; ?></td>
                    <td class="action-buttons">
                        <button class="btn-view" onclick="editMember(<?php echo $member['member_id']; ?>)">✏️</button>
                        <form method="POST" onsubmit="return confirm('Mitglied wirklich löschen?');">
                            <input type="hidden" name="member_id" value="<?php echo $member['member_id']; ?>">
                            <button type="submit" name="delete_member" class="btn-delete">🗑️</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    
    <!-- Edit Member Modal -->
    <div id="edit-member-modal" class="modal">
        <div class="modal-content">
            <h3>Mitglied bearbeiten</h3>
            <form method="POST" id="edit-member-form">
                <input type="hidden" name="member_id" id="edit_member_id">
                <div class="form-row">
                    <div class="form-group">
                        <label>Vorname:</label>
                        <input type="text" name="first_name" id="edit_first_name" required>
                    </div>
                    <div class="form-group">
                        <label>Nachname:</label>
                        <input type="text" name="last_name" id="edit_last_name" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>E-Mail:</label>
                    <input type="email" name="email" id="edit_email" required>
                </div>
                <div class="form-group">
                    <label>Mitgliedsnummer (optional):</label>
                    <input type="text" name="membership_number" id="edit_membership_number">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Rolle (nur Anzeige, steuert keine Rechte):</label>
                        <select name="role" id="edit_role" required>
                            <option value="Mitglied">Mitglied</option>
                        <option value="Aktive">Aktive (aktiv 1–12)</option>
                            <option value="Fuehrungsteam">Führungsteam</option>
                            <option value="Assistenz">Assistenz</option>
                            <option value="GF">Geschäftsführung</option>
                            <option value="Vorstand">Vorstand</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="checkbox-label">
                            <input type="checkbox" name="is_admin" id="edit_is_admin">
                            <span>Admin-Rechte</span>
                        </label>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Berechtigungslevel (aktiv):</label>
                        <input type="number" name="aktiv" id="edit_aktiv" min="0" max="19" title="0-19: 0=öffentlich, 10=Aktive, 15=Ressortleitung, 18=GF, 19=Vorstand">
                        <small style="color: #666;">0-19 (siehe Dokumentation für Details)</small>
                    </div>
                    <div class="form-group">
                        <label>Funktion/Ressort:</label>
                        <select name="funktion" id="edit_funktion">
                            <option value="">Keine</option>
                            <optgroup label="Vorstand">
                                <option value="Vo">Vo - Vorstandsmitglied</option>
                                <option value="FVo">FVo - Vorstand Finanzen (Kassenwart)</option>
                                <option value="FVv">FVv - Vorstand + Vertreter Finanzvorstand</option>
                                <option value="GF">GF - Geschäftsführer</option>
                                <option value="VA">VA - Vorstandsassistenz</option>
                            </optgroup>
                            <optgroup label="Leitungsfunktionen">
                                <option value="RL">RL - Ressortleiter</option>
                                <option value="PL">PL - Projektleiter</option>
                                <option value="JT">JT - Organisator Jahrestreffen</option>
                                <option value="TM">TM - Teamleiter</option>
                                <option value="FP">FP - Finanzprüfer/Kassenprüfer</option>
                            </optgroup>
                            <optgroup label="Unterstützung">
                                <option value="SV">SV - Sekretariat Vorstand</option>
                                <option value="MB">MB - Mitgliederbetreuung</option>
                                <option value="Ka">Ka - Kassenführung</option>
                                <option value="Orga">Orga - Hilfsfunktion Antragstellung</option>
                                <option value="AD">AD - Technischer Admin</option>
                            </optgroup>
                            <optgroup label="Ehemalige (Aufbewahrungsfrist)">
                                <option value="Rx">Rx - ehemalige Ressortleitung</option>
                                <option value="Vx">Vx - ehemaliges Vorstandsmitglied</option>
                                <option value="Xx">Xx - früher berechtigtes sonstiges Mitglied</option>
                            </optgroup>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_confidential" id="edit_is_confidential" value="1">
                        <span>Vertraulich-Flag: darf vertrauliche TOPs, Protokolle und interne Anträge sehen</span>
                    </label>
                </div>
                <div class="form-group" style="border:1px solid #ddd;border-radius:6px;padding:10px;">
                    <strong>Persönliche Flags</strong> <small style="color:#666;">(unabhängig von Rolle und Stufe)</small>
                    <label class="checkbox-label"><input type="checkbox" name="flag_assistenz" id="edit_flag_assistenz" value="1"><span>Assistenz – unterstützt den Vorstand (Sitzungen, Termine, ToDos, Beitritte verwalten)</span></label>
                    <label class="checkbox-label"><input type="checkbox" name="flag_kasse" id="edit_flag_kasse" value="1"><span>Kasse – Freigaben anlegen/bearbeiten, Import</span></label>
                    <label class="checkbox-label"><input type="checkbox" name="flag_pruefung" id="edit_flag_pruefung" value="1"><span>Prüfung/Finanzen – Kassenprüfung, Finanz-Ressortleitung: sieht alle Freigaben</span></label>
                </div>
                <div class="form-group">
                    <label>Neues Passwort (leer lassen um nicht zu ändern):</label>
                    <input type="password" name="password" id="edit_password">
                </div>
                <button type="submit" name="edit_member" class="btn-primary">Speichern</button>
                <button type="button" onclick="closeEditMemberModal()" class="btn-secondary">Abbrechen</button>
            </form>
        </div>
    </div>
    <?php endif; // MEMBER_SOURCE check ?>
    </div> <!-- End admin-section-content -->
</div>

<!-- Terminabfragen-Verwaltung -->
<div id="admin-polls" class="admin-section">
    <h3 class="admin-section-header collapsed" onclick="toggleSection(this)">📅 Terminabfragen-Verwaltung</h3>

    <div class="admin-section-content collapsed">
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'poll_deleted'): ?>
            <div class="message">✅ Terminabfrage erfolgreich gelöscht!</div>
        <?php endif; ?>

        <p style="margin-bottom: 15px; color: #666; font-size: 13px;">
            Als Admin kannst du alle Terminabfragen verwalten und löschen,
            auch wenn User das vergessen haben.
        </p>

        <?php
        // Alle Umfragen laden (Member-Daten über Adapter)
        $polls_stmt = $pdo->query("
            SELECT p.*,
                   (SELECT COUNT(*) FROM svpoll_dates WHERE poll_id = p.poll_id) as option_count,
                   (SELECT COUNT(DISTINCT member_id) FROM svpoll_responses WHERE poll_id = p.poll_id) as response_count
            FROM svpolls p
            ORDER BY p.created_at DESC
        ");
        $polls = $polls_stmt->fetchAll();

        // Member-Namen über Adapter hinzufügen
        foreach ($polls as &$poll) {
            if ($poll['created_by_member_id']) {
                $creator = get_member_by_id($pdo, $poll['created_by_member_id']);
                $poll['first_name'] = $creator ? $creator['first_name'] : 'Unbekannt';
                $poll['last_name'] = $creator ? $creator['last_name'] : '';
            } else {
                $poll['first_name'] = 'System';
                $poll['last_name'] = '';
            }
        }
        unset($poll);
        ?>

        <?php if (empty($polls)): ?>
            <div class="info-box">Keine Terminabfragen vorhanden.</div>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Titel</th>
                        <th>Ersteller</th>
                        <th>Erstellt am</th>
                        <th>Deadline</th>
                        <th>Optionen</th>
                        <th>Antworten</th>
                        <th>Status</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($polls as $poll): ?>
                        <tr>
                            <td><?php echo $poll['poll_id']; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($poll['title']); ?></strong>
                                <?php if ($poll['description']): ?>
                                    <br><small style="color: #666;">
                                        <?php echo htmlspecialchars(substr($poll['description'], 0, 50)); ?>
                                        <?php if (strlen($poll['description']) > 50) echo '...'; ?>
                                    </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($poll['first_name']): ?>
                                    <?php echo htmlspecialchars($poll['first_name'] . ' ' . $poll['last_name']); ?>
                                <?php else: ?>
                                    <span style="color: #999;">Externer Teilnehmer</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('d.m.Y H:i', strtotime($poll['created_at'])); ?></td>
                            <td>
                                <?php if ($poll['finalized_at']): ?>
                                    <span style="color: #999;">
                                        <?php echo date('d.m.Y', strtotime($poll['finalized_at'])); ?>
                                        <small>(finalisiert)</small>
                                    </span>
                                <?php else: ?>
                                    <span style="color: #999;">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;"><?php echo $poll['option_count']; ?></td>
                            <td style="text-align: center;"><?php echo $poll['response_count']; ?></td>
                            <td>
                                <?php
                                $status_icons = [
                                    'open' => ['✓ Aktiv', '#28a745'],
                                    'closed' => ['🔒 Geschlossen', '#999'],
                                    'finalized' => ['✔️ Finalisiert', '#17a2b8']
                                ];
                                $status_info = $status_icons[$poll['status']] ?? ['?', '#666'];
                                ?>
                                <span style="color: <?php echo $status_info[1]; ?>;"><?php echo $status_info[0]; ?></span>
                            </td>
                            <td class="action-buttons">
                                <a href="?tab=termine&poll_id=<?php echo $poll['poll_id']; ?>"
                                   class="btn-view"
                                   title="Ansehen">
                                    👁️
                                </a>
                                <form method="POST" style="display: inline-block;"
                                      onsubmit="return confirm('Terminabfrage wirklich löschen? Alle Antworten gehen verloren!');">
                                    <input type="hidden" name="admin_delete_poll" value="1">
                                    <input type="hidden" name="poll_id" value="<?php echo $poll['poll_id']; ?>">
                                    <button type="submit" class="btn-delete" title="Löschen">🗑️</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Abwesenheiten-Verwaltung -->
<div id="admin-absences" class="admin-section">
    <h3 class="admin-section-header collapsed" onclick="toggleSection(this)">🏖️ Abwesenheiten-Verwaltung</h3>

    <div class="admin-section-content collapsed">

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'absence_added'): ?>
            <div class="message">✅ Abwesenheit erfolgreich eingetragen!</div>
        <?php endif; ?>
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'absence_updated'): ?>
            <div class="message">✅ Abwesenheit erfolgreich aktualisiert!</div>
        <?php endif; ?>
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'absence_deleted'): ?>
            <div class="message">✅ Abwesenheit erfolgreich gelöscht!</div>
        <?php endif; ?>
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'past_absences_deleted'): ?>
            <div class="message">✅ Alle vergangenen Abwesenheiten wurden gelöscht!</div>
        <?php endif; ?>

        <!-- Neue Abwesenheit hinzufügen -->
        <details style="margin-bottom: 20px; border: 1px solid #ddd; border-radius: 4px; padding: 10px;">
            <summary style="cursor: pointer; font-weight: 600; color: #2196f3;">➕ Neue Abwesenheit für ein Mitglied eintragen</summary>
            <form method="POST" action="?tab=admin" style="margin-top: 15px;">
                <input type="hidden" name="add_absence" value="1">

                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Mitglied:</label>
                    <select name="absence_member_id" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <?php foreach ($members as $member): ?>
                            <option value="<?php echo $member['member_id']; ?>">
                                <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name'] . ' (' . get_role_display_name($member['role']) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Von:</label>
                        <input type="date" name="start_date" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Bis:</label>
                        <input type="date" name="end_date" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>
                </div>

                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Vertretung (optional):</label>
                    <select name="substitute_member_id" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <option value="">-- Keine Vertretung --</option>
                        <?php foreach ($members as $member): ?>
                            <option value="<?php echo $member['member_id']; ?>">
                                <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name'] . ' (' . get_role_display_name($member['role']) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Grund (optional):</label>
                    <input type="text" name="reason" placeholder="z.B. Urlaub, Dienstreise, Krankheit..." style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </div>

                <button type="submit" style="background: #2196f3; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600;">
                    Abwesenheit eintragen
                </button>
            </form>
        </details>

        <!-- Liste aller Abwesenheiten -->
        <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 20px; margin-bottom: 10px;">
            <h4 style="margin: 0;">📅 Alle Abwesenheiten</h4>
            <form method="POST" action="?tab=admin" onsubmit="return confirm('Alle vergangenen Abwesenheiten wirklich löschen?');">
                <input type="hidden" name="delete_past_absences" value="1">
                <button type="submit" style="background: #f44336; color: white; border: none; padding: 6px 14px; border-radius: 4px; cursor: pointer; font-size: 13px; font-weight: 600;">
                    🗑️ Alle vergangenen löschen
                </button>
            </form>
        </div>

        <?php if (empty($all_absences)): ?>
            <p style="color: #666;">Keine Abwesenheiten eingetragen.</p>
        <?php else: ?>
            <table style="width: 100%; border-collapse: collapse; margin-top: 10px;">
                <thead>
                    <tr style="border-bottom: 2px solid #ddd; background: #f8f9fa;">
                        <th style="padding: 10px; text-align: left;">Mitglied</th>
                        <th style="padding: 10px; text-align: left;">Zeitraum</th>
                        <th style="padding: 10px; text-align: left;">Vertretung</th>
                        <th style="padding: 10px; text-align: left;">Grund</th>
                        <th style="padding: 10px; text-align: left;">Status</th>
                        <th style="padding: 10px; text-align: left;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($all_absences as $abs):
                        $is_current = (date('Y-m-d') >= $abs['start_date'] && date('Y-m-d') <= $abs['end_date']);
                        $is_past = (strtotime($abs['end_date']) < time());

                        if ($is_past) {
                            $row_bg = '#f5f5f5';
                            $text_color = '#999';
                        } elseif ($is_current) {
                            $row_bg = '#fffbf0';
                            $text_color = '#333';
                        } else {
                            $row_bg = 'white';
                            $text_color = '#333';
                        }
                    ?>
                        <tr style="border-bottom: 1px solid #eee; background: <?php echo $row_bg; ?>; color: <?php echo $text_color; ?>;">
                            <td style="padding: 10px;">
                                <strong><?php echo htmlspecialchars($abs['first_name'] . ' ' . $abs['last_name']); ?></strong>
                                <br>
                                <small style="color: #666;"><?php echo htmlspecialchars(get_role_display_name($abs['role'])); ?></small>
                            </td>
                            <td style="padding: 10px;">
                                <?php echo date('d.m.Y', strtotime($abs['start_date'])); ?>
                                -
                                <?php echo date('d.m.Y', strtotime($abs['end_date'])); ?>
                            </td>
                            <td style="padding: 10px;">
                                <?php if ($abs['substitute_member_id']): ?>
                                    <?php echo htmlspecialchars($abs['sub_first_name'] . ' ' . $abs['sub_last_name']); ?>
                                    <br>
                                    <small style="color: #666;"><?php echo htmlspecialchars($abs['sub_role']); ?></small>
                                <?php else: ?>
                                    <span style="color: #999;">–</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px;">
                                <?php echo $abs['reason'] ? htmlspecialchars($abs['reason']) : '<span style="color: #999;">–</span>'; ?>
                            </td>
                            <td style="padding: 10px;">
                                <?php if ($is_current): ?>
                                    <span style="color: #ff9800; font-weight: 600;">● AKTUELL</span>
                                <?php elseif ($is_past): ?>
                                    <span style="color: #999;">Vergangenheit</span>
                                <?php else: ?>
                                    <span style="color: #4caf50;">Zukünftig</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px;">
                                <button onclick="editAdminAbsence(<?php echo $abs['absence_id']; ?>, <?php echo $abs['member_id']; ?>, '<?php echo $abs['start_date']; ?>', '<?php echo $abs['end_date']; ?>', <?php echo $abs['substitute_member_id'] ?: 'null'; ?>, '<?php echo addslashes($abs['reason'] ?? ''); ?>')"
                                        style="background: #2196f3; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer; font-size: 12px; margin-right: 5px;">
                                    ✏️ Bearbeiten
                                </button>
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Abwesenheit wirklich löschen?');">
                                    <input type="hidden" name="delete_absence" value="1">
                                    <input type="hidden" name="absence_id" value="<?php echo $abs['absence_id']; ?>">
                                    <button type="submit" style="background: #f44336; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer; font-size: 12px;">
                                        🗑️ Löschen
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Edit Absence Modal for Admin -->
<div id="editAdminAbsenceModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; padding: 30px; border-radius: 8px; max-width: 500px; width: 90%;">
        <h3 style="margin-top: 0;">✏️ Abwesenheit bearbeiten</h3>
        <form method="POST" action="?tab=admin">
            <input type="hidden" name="edit_absence" value="1">
            <input type="hidden" name="absence_id" id="edit_admin_absence_id">

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Mitglied:</label>
                <select name="absence_member_id" id="edit_admin_member_id" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    <?php foreach ($members as $member): ?>
                        <option value="<?php echo $member['member_id']; ?>">
                            <?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Von:</label>
                    <input type="date" name="start_date" id="edit_admin_start_date" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </div>
                <div>
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Bis:</label>
                    <input type="date" name="end_date" id="edit_admin_end_date" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </div>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Vertretung:</label>
                <select name="substitute_member_id" id="edit_admin_substitute" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    <option value="">– Keine Vertretung –</option>
                    <?php foreach ($members as $mem): ?>
                        <option value="<?php echo $mem['member_id']; ?>">
                            <?php echo htmlspecialchars($mem['first_name'] . ' ' . $mem['last_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display: block; margin-bottom: 5px; font-weight: 600;">Grund:</label>
                <input type="text" name="reason" id="edit_admin_reason" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" onclick="closeEditAdminModal()" style="background: #999; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">
                    Abbrechen
                </button>
                <button type="submit" style="background: #2196f3; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; font-weight: 600;">
                    Speichern
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function editAdminAbsence(absenceId, memberId, startDate, endDate, substituteId, reason) {
    document.getElementById('edit_admin_absence_id').value = absenceId;
    document.getElementById('edit_admin_member_id').value = memberId;
    document.getElementById('edit_admin_start_date').value = startDate;
    document.getElementById('edit_admin_end_date').value = endDate;
    document.getElementById('edit_admin_substitute').value = substituteId || '';
    document.getElementById('edit_admin_reason').value = reason || '';
    document.getElementById('editAdminAbsenceModal').style.display = 'flex';
}

function closeEditAdminModal() {
    document.getElementById('editAdminAbsenceModal').style.display = 'none';
}

// Close modal on background click
document.getElementById('editAdminAbsenceModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeEditAdminModal();
    }
});
</script>

<!-- Textbearbeitung-Verwaltung -->
<div id="admin-texts" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">✍️ Textbearbeitung-Verwaltung</h3>

    <div class="admin-section-content">

    <?php if (empty($all_collab_texts)): ?>
        <div class="info-box">Keine kollaborativen Texte vorhanden.</div>
    <?php else: ?>
        <table class="admin-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Titel</th>
                    <th>Ersteller</th>
                    <th>Kontext</th>
                    <th>Status</th>
                    <th>Erstellt am</th>
                    <th>Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_collab_texts as $text): ?>
                    <tr>
                        <td><?php echo $text['text_id']; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($text['title']); ?></strong>
                            <?php if ($text['final_name']): ?>
                                <br><small style="color: #666;">Final: <?php echo htmlspecialchars($text['final_name']); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($text['initiator_first_name'] . ' ' . $text['initiator_last_name']); ?></td>
                        <td>
                            <?php if ($text['meeting_id']): ?>
                                <span style="color: #007bff;">📅 <?php echo htmlspecialchars($text['meeting_name'] ?? 'Meeting #' . $text['meeting_id']); ?></span>
                            <?php else: ?>
                                <span style="color: #28a745;">📝 Allgemein</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($text['status'] === 'finalized'): ?>
                                <span style="color: #28a745; font-weight: bold;">✅ Finalisiert</span>
                            <?php else: ?>
                                <span style="color: #ffc107; font-weight: bold;">⏳ Aktiv</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo date('d.m.Y H:i', strtotime($text['created_at'])); ?></td>
                        <td>
                            <?php if ($text['status'] === 'finalized'): ?>
                                <a href="?tab=texte&view=final&text_id=<?php echo $text['text_id']; ?>" class="btn-view" target="_blank">👁️ Ansehen</a>
                            <?php else: ?>
                                <a href="?tab=texte&view=editor&text_id=<?php echo $text['text_id']; ?>" class="btn-view" target="_blank">✏️ Editor</a>
                            <?php endif; ?>
                            <form method="POST" style="display: inline;" onsubmit="return confirm('Text &quot;<?php echo htmlspecialchars($text['title'], ENT_QUOTES); ?>&quot; wirklich löschen? Dieser Vorgang kann nicht rückgängig gemacht werden!');">
                                <input type="hidden" name="delete_collab_text_id" value="<?php echo $text['text_id']; ?>">
                                <button type="submit" name="delete_collab_text" class="btn-delete">🗑️ Löschen</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div class="info-box" style="margin-top: 15px;">
            <strong>ℹ️ Hinweis:</strong> Insgesamt <?php echo count($all_collab_texts); ?> Texte
            (<?php echo count(array_filter($all_collab_texts, fn($t) => $t['status'] === 'active')); ?> aktiv,
            <?php echo count(array_filter($all_collab_texts, fn($t) => $t['status'] === 'finalized')); ?> finalisiert)
        </div>
    <?php endif; ?>
    </div> <!-- End admin-section-content -->
</div>

<!-- Admin-Protokoll -->
<div id="admin-log" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">📋 Admin-Protokoll (letzte 50 Aktionen)</h3>

    <div class="admin-section-content">

    <?php if (empty($admin_logs)): ?>
        <div class="info-box">Keine Admin-Aktionen protokolliert.</div>
    <?php else: ?>
        <table class="admin-table compact-log-table">
            <thead>
                <tr>
                    <th>Zeitpunkt</th>
                    <th>Admin</th>
                    <th>Aktion</th>
                    <th>Beschreibung</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($admin_logs as $log): ?>
                    <tr>
                        <td><?php echo date('d.m.Y H:i:s', strtotime($log['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars($log['first_name'] . ' ' . $log['last_name']); ?></td>
                        <td>
                            <span class="action-badge action-<?php echo str_replace('_', '-', $log['action_type']); ?>">
                                <?php 
                                $action_labels = [
                                    'meeting_create' => '➕ Meeting erstellt',
                                    'meeting_edit' => '✏️ Meeting bearbeitet',
                                    'meeting_delete' => '🗑️ Meeting gelöscht',
                                    'member_create' => '➕ Mitglied erstellt',
                                    'member_edit' => '✏️ Mitglied bearbeitet',
                                    'member_delete' => '🗑️ Mitglied gelöscht',
                                    'todo_close' => '✅ ToDo geschlossen'
                                ];
                                echo $action_labels[$log['action_type']] ?? $log['action_type'];
                                ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($log['action_description']); ?></td>
                        <td>
                            <?php if ($log['old_values'] || $log['new_values']): ?>
                                <button class="btn-view" onclick="showLogDetails(<?php echo $log['log_id']; ?>)">
                                    🔍 Details
                                </button>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div> <!-- End admin-section-content -->
</div>

<!-- Antrags-Protokoll -->
<div id="antrags-protokoll" class="admin-section">
    <h3 class="admin-section-header" onclick="toggleSection(this)">📜 Antrags-Protokoll</h3>
    <div class="admin-section-content">
    <?php
    // Filter-Parameter
    $prot_filter_was  = $_GET['prot_was']  ?? '';
    $prot_filter_mnr  = $_GET['prot_mnr']  ?? '';
    $prot_filter_days = max(1, min(90, (int)($_GET['prot_days'] ?? 7)));

    $prot_sql    = "SELECT MNr, KurzN, zeit, was, string FROM protokoll WHERE zeit >= DATE_SUB(NOW(), INTERVAL ? DAY)";
    $prot_params = [$prot_filter_days];
    if ($prot_filter_was) {
        $prot_sql .= " AND was = ?";
        $prot_params[] = $prot_filter_was;
    }
    if ($prot_filter_mnr) {
        $prot_sql .= " AND MNr = ?";
        $prot_params[] = $prot_filter_mnr;
    }
    $prot_sql .= " ORDER BY zeit DESC LIMIT 200";

    $prot_rows = [];
    try {
        $ps = $pdo->prepare($prot_sql);
        $ps->execute($prot_params);
        $prot_rows = $ps->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}

    // Namen für Einträge mit KurzN='NN' aus berechtigte nachschlagen
    $nn_mnrs = [];
    foreach ($prot_rows as $r) {
        if (($r['KurzN'] === 'NN' || $r['KurzN'] === '') && $r['MNr'] !== '') {
            $nn_mnrs[$r['MNr']] = true;
        }
    }
    $resolved_names = [];
    if ($nn_mnrs) {
        $ph = implode(',', array_fill(0, count($nn_mnrs), '?'));
        try {
            $nq = $pdo->prepare("SELECT MNr, CONCAT(LEFT(Vorname,1),'. ',Name) AS KurzN FROM berechtigte WHERE MNr IN ($ph)");
            $nq->execute(array_keys($nn_mnrs));
            foreach ($nq->fetchAll(PDO::FETCH_ASSOC) as $nr) {
                $resolved_names[$nr['MNr']] = $nr['KurzN'];
            }
        } catch (Exception $e) {}
    }

    // Verfügbare Aktionstypen für Filter
    $prot_types = [];
    try {
        $pt = $pdo->query("SELECT DISTINCT was FROM protokoll ORDER BY was");
        $prot_types = $pt ? $pt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (Exception $e) {}
    ?>
    <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px;align-items:flex-end;">
        <input type="hidden" name="tab" value="admin">
        <label style="font-size:12px;display:flex;flex-direction:column;gap:3px;">
            Zeitraum
            <select name="prot_days" style="font-size:12px;padding:4px 6px;">
                <?php foreach ([1,3,7,14,30,90] as $d): ?>
                    <option value="<?= $d ?>" <?= $prot_filter_days == $d ? 'selected' : '' ?>><?= $d ?> Tage</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label style="font-size:12px;display:flex;flex-direction:column;gap:3px;">
            Aktion
            <select name="prot_was" style="font-size:12px;padding:4px 6px;">
                <option value="">– alle –</option>
                <?php foreach ($prot_types as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= $prot_filter_was === $t ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label style="font-size:12px;display:flex;flex-direction:column;gap:3px;">
            Mitgliedsnr.
            <input type="text" name="prot_mnr" value="<?= htmlspecialchars($prot_filter_mnr) ?>" placeholder="z.B. 04921177" style="font-size:12px;padding:4px 6px;width:120px;">
        </label>
        <button type="submit" style="padding:5px 14px;font-size:12px;">Filtern</button>
    </form>

    <?php if (empty($prot_rows)): ?>
        <div class="info-box">Keine Einträge im gewählten Zeitraum.</div>
    <?php else: ?>
        <p style="font-size:12px;color:#888;margin:0 0 6px;"><?= count($prot_rows) ?> Einträge (max. 200)</p>
        <table class="admin-table" style="font-size:12px;">
            <thead><tr>
                <th>Zeit</th><th>MNr</th><th>Name</th><th>Aktion</th><th>Details</th>
            </tr></thead>
            <tbody>
            <?php foreach ($prot_rows as $pr):
                $disp_name = ($pr['KurzN'] === 'NN' || $pr['KurzN'] === '')
                    ? ($resolved_names[$pr['MNr']] ?? $pr['KurzN'])
                    : $pr['KurzN'];
            ?>
                <tr>
                    <td style="white-space:nowrap;"><?= htmlspecialchars($pr['zeit']) ?></td>
                    <td style="white-space:nowrap;"><?= htmlspecialchars($pr['MNr']) ?></td>
                    <td style="white-space:nowrap;"><?= htmlspecialchars($disp_name) ?></td>
                    <td><strong><?= htmlspecialchars($pr['was']) ?></strong></td>
                    <td><?= htmlspecialchars($pr['string']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>
</div>

<!-- Externe Zugriffs-Logs, System- & Demo-Funktionen, Produktions-System-Verwaltung, Datenbank-Wartung und
     Datenbank-Protokoll liegen jetzt unter Grundkonfiguration/Initialisierung (passwortgeschützt): admin_kritische_bereiche.php -->


<!-- Edit ToDo Modal -->
<div id="edit-todo-modal" class="modal">
    <div class="modal-content">
        <h3>ToDo bearbeiten</h3>
        <form method="POST" id="edit-todo-form">
            <input type="hidden" name="todo_id" id="edit_todo_id">
            <div class="form-group">
                <label>Titel:</label>
                <input type="text" name="title" id="edit_todo_title" required>
            </div>
            <div class="form-group">
                <label>Beschreibung:</label>
                <textarea name="description" id="edit_todo_description" rows="4" required></textarea>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Zugewiesen an:</label>
                    <select name="assigned_to_member_id" id="edit_todo_assigned_to" required>
                        <option value="">Bitte wählen...</option>
                        <?php foreach ($members as $m): ?>
                            <option value="<?php echo $m['member_id']; ?>">
                                <?php echo htmlspecialchars($m['first_name'] . ' ' . $m['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Status:</label>
                    <select name="status" id="edit_todo_status" required>
                        <option value="open">Offen</option>
                        <option value="done">Erledigt</option>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Eintrittsdatum:</label>
                    <input type="date" name="entry_date" id="edit_todo_entry_date">
                </div>
                <div class="form-group">
                    <label>Fälligkeitsdatum:</label>
                    <input type="date" name="due_date" id="edit_todo_due_date">
                </div>
            </div>
            <button type="submit" name="edit_todo" class="btn-primary">Speichern</button>
            <button type="button" onclick="closeEditTodoModal()" class="btn-secondary">Abbrechen</button>
        </form>
    </div>
</div>

<!-- Log-Details Modal -->
<div id="log-details-modal" class="modal">
    <div class="modal-content">
        <h3>Admin-Aktion Details</h3>
        <div id="log-details-content"></div>
        <button type="button" onclick="closeLogDetailsModal()" class="btn-secondary">Schließen</button>
    </div>
</div>

<script>
// Meeting bearbeiten
function editMeeting(meetingId) {
    const meetings = <?php echo json_encode($meetings); ?>;
    const meeting = meetings.find(m => m.meeting_id == meetingId);

    if (meeting) {
        document.getElementById('edit_meeting_id').value = meeting.meeting_id;
        document.getElementById('edit_meeting_name').value = meeting.meeting_name;
        document.getElementById('edit_meeting_date').value = meeting.meeting_date.replace(' ', 'T').substring(0, 16);
        document.getElementById('edit_expected_end_date').value = meeting.expected_end_date ? meeting.expected_end_date.replace(' ', 'T').substring(0, 16) : '';
        document.getElementById('edit_submission_deadline').value = meeting.submission_deadline ? meeting.submission_deadline.replace(' ', 'T').substring(0, 16) : '';
        document.getElementById('edit_location').value = meeting.location || '';
        document.getElementById('edit_video_link').value = meeting.video_link || '';
        document.getElementById('edit_status').value = meeting.status;
        document.getElementById('edit_visibility_type').value = meeting.visibility_type || 'invited_only';
        document.getElementById('edit_invited_by_member_id').value = meeting.invited_by_member_id || '';
        document.getElementById('edit_chairman_id').value = meeting.chairman_member_id || '';
        document.getElementById('edit_secretary_id').value = meeting.secretary_member_id || '';

        // Alle Checkboxen zurücksetzen
        document.querySelectorAll('.edit-participant-checkbox').forEach(cb => cb.checked = false);

        // Teilnehmer markieren
        if (meeting.participant_ids && Array.isArray(meeting.participant_ids)) {
            meeting.participant_ids.forEach(memberId => {
                const checkbox = document.querySelector(`.edit-participant-checkbox[value="${memberId}"]`);
                if (checkbox) checkbox.checked = true;
            });
        }

        document.getElementById('edit-meeting-modal').classList.add('show');
    }
}

function closeEditMeetingModal() {
    document.getElementById('edit-meeting-modal').classList.remove('show');
}

// Sitzung manuell beenden (Admin-Funktion)
function showEndMeetingModal(meetingId, meetingName) {
    document.getElementById('end_meeting_id').value = meetingId;
    document.getElementById('end_meeting_name').value = meetingName;

    // Aktuellen Zeitpunkt als Vorschlag eintragen
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const datetimeLocal = `${year}-${month}-${day}T${hours}:${minutes}`;
    document.getElementById('end_meeting_time').value = datetimeLocal;

    document.getElementById('end-meeting-modal').style.display = 'flex';
}

function closeEndMeetingModal() {
    document.getElementById('end-meeting-modal').style.display = 'none';
}

// Mitglied bearbeiten
function editMember(memberId) {
    const members = <?php echo json_encode($members); ?>;
    const member = members.find(m => m.member_id == memberId);

    if (member) {
        document.getElementById('edit_member_id').value = member.member_id;
        document.getElementById('edit_first_name').value = member.first_name;
        document.getElementById('edit_last_name').value = member.last_name;
        document.getElementById('edit_email').value = member.email;
        document.getElementById('edit_membership_number').value = member.membership_number || '';
        // Rolle unabhängig von Groß-/Kleinschreibung wählen (sonst bleibt das Feld leer und die Rolle geht verloren)
        (function () {
            var sel = document.getElementById('edit_role'), rolle = String(member.role || 'Mitglied').toLowerCase();
            sel.value = 'Mitglied';
            for (var i = 0; i < sel.options.length; i++) if (sel.options[i].value.toLowerCase() === rolle) { sel.selectedIndex = i; break; }
        })();
        // aktiv = 0 ist ein gültiger Wert (nicht durch 1 ersetzen)
        document.getElementById('edit_aktiv').value = (member.aktiv === null || member.aktiv === undefined || member.aktiv === '') ? 1 : member.aktiv;
        document.getElementById('edit_funktion').value = member.funktion || '';
        document.getElementById('edit_is_admin').checked = member.is_admin == 1;
        document.getElementById('edit_is_confidential').checked = member.is_confidential == 1;
        document.getElementById('edit_flag_assistenz').checked = member.is_assistenz == 1;
        document.getElementById('edit_flag_kasse').checked = member.is_kasse == 1;
        document.getElementById('edit_flag_pruefung').checked = member.is_pruefung == 1;
        document.getElementById('edit_password').value = '';
        document.getElementById('edit-member-modal').classList.add('show');
    }
}

function closeEditMemberModal() {
    document.getElementById('edit-member-modal').classList.remove('show');
}

// Mitglied hinzufügen
function showAddMemberForm() {
    document.getElementById('add-member-form').classList.add('show');
}

function hideAddMemberForm() {
    document.getElementById('add-member-form').classList.remove('show');
}

// Log-Details
function showLogDetails(logId) {
    const logs = <?php echo json_encode($admin_logs); ?>;
    const log = logs.find(l => l.log_id == logId);
    
    if (log) {
        let html = '<div class="log-details">';
        
        if (log.old_values) {
            html += '<h4>Vorher:</h4>';
            html += '<pre>' + JSON.stringify(JSON.parse(log.old_values), null, 2) + '</pre>';
        }
        
        if (log.new_values) {
            html += '<h4>Nachher:</h4>';
            html += '<pre>' + JSON.stringify(JSON.parse(log.new_values), null, 2) + '</pre>';
        }
        
        if (log.ip_address) {
            html += '<p><strong>IP-Adresse:</strong> ' + log.ip_address + '</p>';
        }
        if (log.user_agent) {
            html += '<p><strong>Browser:</strong> ' + log.user_agent + '</p>';
        }
        
        html += '</div>';
        document.getElementById('log-details-content').innerHTML = html;
        document.getElementById('log-details-modal').classList.add('show');
    }
}

function closeLogDetailsModal() {
    document.getElementById('log-details-modal').classList.remove('show');
}

// ToDo bearbeiten
function editTodo(todoId) {
    const todos = <?php echo json_encode($all_todos ?? []); ?>;
    const todo = todos.find(t => t.todo_id == todoId);

    if (todo) {
        document.getElementById('edit_todo_id').value = todo.todo_id;
        document.getElementById('edit_todo_title').value = todo.title || '';
        document.getElementById('edit_todo_description').value = todo.description || '';
        document.getElementById('edit_todo_assigned_to').value = todo.assigned_to_member_id || '';
        document.getElementById('edit_todo_status').value = todo.status || 'open';
        document.getElementById('edit_todo_due_date').value = todo.due_date && todo.due_date !== '0000-00-00' ? todo.due_date : '';
        document.getElementById('edit_todo_is_private').checked = todo.is_private == 1;
        document.getElementById('edit-todo-modal').classList.add('show');
    }
}

function closeEditTodoModal() {
    document.getElementById('edit-todo-modal').classList.remove('show');
}

function showAddTodoForm() {
    document.getElementById('add-todo-form').style.display = 'block';
}

function hideAddTodoForm() {
    document.getElementById('add-todo-form').style.display = 'none';
}
</script>
