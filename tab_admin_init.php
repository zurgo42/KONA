<?php
/**
 * tab_admin_init.php - Initialisierungs- und Grundkonfiguration
 * Hochsensibel: Nur für initiale Einrichtung und seltene Grundkonfiguration
 *
 * ZUGRIFF: Zusätzlich gesichert - erfordert Bestätigung
 */

// Prüfen ob direkter Zugriff (nicht erlaubt)
if (!isset($current_user) || !isset($pdo)) {
    die('Direkter Zugriff nicht erlaubt');
}

// Admin-Check
if (empty($current_user['is_admin'])) {
    echo '<div class="error-message">❌ Zugriff verweigert. Du hast keine Admin-Rechte.</div>';
    exit;
}

// Bestätigungs-Check für Initialisierung
$init_confirmed = isset($_SESSION['init_confirmed']) && $_SESSION['init_confirmed'] === true;

// Diese Verarbeitung erfolgt jetzt in process_admin.php VOR HTML-Output
// Hier nur noch Status prüfen

// Processing einbinden

?>

<style>
.init-warning-box {
    background: #fff3cd;
    border: 2px solid #ffc107;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
}

.init-warning-box h3 {
    color: #856404;
    margin-top: 0;
}

.init-confirm-box {
    background: white;
    border: 2px solid #dc3545;
    border-radius: 8px;
    padding: 30px;
    max-width: 600px;
    margin: 50px auto;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.init-confirm-box h2 {
    color: #dc3545;
    margin-top: 0;
}

.init-danger-list {
    background: #f8d7da;
    border-left: 4px solid #dc3545;
    padding: 15px;
    margin: 20px 0;
    font-size: 14px;
}

.init-danger-list ul {
    margin: 10px 0;
    padding-left: 20px;
}

.init-section-header {
    background: #dc3545 !important;
    color: white !important;
}

.init-section-header:hover {
    background: #c82333 !important;
}

body.dark-mode .init-warning-box {
    background: #3a2f1a;
    border-color: #ffc107;
    color: #ffc107;
}

body.dark-mode .init-confirm-box {
    background: #2d2d2d;
    border-color: #dc3545;
}

body.dark-mode .init-danger-list {
    background: #3a1f1f;
    border-color: #dc3545;
    color: #e0e0e0;
}
</style>

<h2>⚠️ Grundkonfiguration / Initialisierung</h2>

<?php if (!sv_init_passwort_ok()): ?>
    <!-- System-Admin-Passwort -->
    <div class="init-confirm-box">
        <h2>🔒 System-Admin-Passwort erforderlich</h2>
        <p style="color:#666;">Die Grundkonfiguration und die kritischen Systembereiche (Zugriffs-Logs, Datenbank-Wartung, Datenbank-Protokoll, Produktions-System- und Demo-Funktionen) sind zusätzlich durch das System-Admin-Passwort geschützt. Die Freigabe gilt 30 Minuten.</p>
        <?php if (!empty($init_pw_fehler)): ?>
            <div class="error-message" style="margin-bottom:12px;">❌ <?php echo htmlspecialchars($init_pw_fehler); ?></div>
        <?php endif; ?>
        <?php if (!empty($_SESSION['error'])): ?>
            <div class="error-message" style="margin-bottom:12px;">❌ <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
        <?php endif; ?>
        <form method="POST" action="?tab=admin_init" autocomplete="off">
            <input type="password" name="init_system_password" placeholder="System-Admin-Passwort" required autofocus
                   style="width:100%;padding:10px;border:1px solid #ccc;border-radius:4px;font-size:15px;box-sizing:border-box;">
            <div style="display:flex;gap:15px;justify-content:center;margin-top:20px;">
                <button type="submit" class="btn-danger" style="padding:12px 30px;font-size:16px;">🔓 Freischalten</button>
                <a href="?tab=admin" class="btn-secondary" style="padding:12px 30px;font-size:16px;display:inline-block;text-decoration:none;">← Zurück</a>
            </div>
        </form>
    </div>

<?php elseif (!$init_confirmed): ?>
    <!-- Bestätigungs-Dialog -->
    <div class="init-confirm-box">
        <h2>⚠️ Sicherheitsbestätigung erforderlich</h2>

        <div class="init-danger-list">
            <strong>🚨 ACHTUNG:</strong> Dieser Bereich enthält kritische Grundeinstellungen!
            <ul>
                <li>Änderungen hier wirken sich auf das gesamte System aus</li>
                <li>Falsche Einstellungen können das System funktionsunfähig machen</li>
                <li>Löschen von Ressorts kann Anträge unbenutzbar machen</li>
                <li>Diese Einstellungen sollten nur bei Ersteinrichtung geändert werden</li>
            </ul>
        </div>

        <p style="margin: 20px 0; font-weight: 600; color: #666;">
            Bitte bestätige, dass du die kritischen Grundeinstellungen bearbeiten möchtest.
            Der Zugriff ist für 30 Minuten gültig.
        </p>

        <form method="POST" action="?tab=admin_init">
            <input type="hidden" name="confirm_init_access" value="1">
            <div style="display: flex; gap: 15px; justify-content: center; margin-top: 30px;">
                <button type="submit" class="btn-danger" style="padding: 12px 30px; font-size: 16px;">
                    ✓ Ich verstehe, Zugriff erlauben
                </button>
                <a href="?tab=admin" class="btn-secondary" style="padding: 12px 30px; font-size: 16px; display: inline-block; text-decoration: none;">
                    ← Zurück zum Admin-Bereich
                </a>
            </div>
        </form>
    </div>

<?php else: ?>
    <!-- Initialisierungs-Bereich -->
    <div class="init-warning-box">
        <h3>⚠️ Grundkonfigurations-Modus aktiv</h3>
        <p style="margin: 10px 0 0 0;">
            Du kannst jetzt kritische Systemeinstellungen bearbeiten.
            Der Zugriff läuft automatisch nach 30 Minuten ab.
            <a href="?tab=admin_init&reset_init=1" style="color: #dc3545; font-weight: 600; margin-left: 20px;">
                Zugriff jetzt beenden →
            </a>
        </p>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <?php if ($_GET['msg'] === 'ressort_added'): ?>
            <div class="message">✅ Ressort erfolgreich hinzugefügt!</div>
        <?php elseif ($_GET['msg'] === 'ressort_updated'): ?>
            <div class="message">✅ Ressort erfolgreich aktualisiert!</div>
        <?php elseif ($_GET['msg'] === 'ressort_deleted'): ?>
            <div class="message">✅ Ressort erfolgreich gelöscht!</div>
        <?php elseif ($_GET['msg'] === 'terminology_saved'): ?>
            <div class="message">✅ Terminologie erfolgreich gespeichert!</div>
        <?php elseif ($_GET['msg'] === 'levels_saved'): ?>
            <div class="message">✅ aktiv-Level erfolgreich gespeichert!</div>
        <?php elseif ($_GET['msg'] === 'antragstypen_saved'): ?>
            <div class="message">✅ Antragstypen erfolgreich gespeichert!</div>
        <?php elseif ($_GET['msg'] === 'voting_rules_saved'): ?>
            <div class="message">✅ Abstimmungsregeln erfolgreich gespeichert!</div>
        <?php endif; ?>
    <?php endif; ?>

    <!-- 1. RESSORT-KONFIGURATION -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            📁 Ressorts / Bereiche
        </h3>

        <div class="admin-section-content">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Ressorts/Bereiche für das Antragssystem definieren.
                Diese Zuordnung wird in Anträgen verwendet und sollte nach Einrichtung nicht mehr geändert werden.
            </p>

            <!-- Neue Ressort hinzufügen -->
            <details style="margin-bottom: 20px; border: 1px solid #ddd; border-radius: 4px; padding: 10px;">
                <summary style="cursor: pointer; font-weight: 600; color: #2196f3;">➕ Neues Ressort hinzufügen</summary>
                <form method="POST" action="?tab=admin_init" style="margin-top: 15px;">
                    <input type="hidden" name="add_ressort" value="1">

                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Ressort-Name:</label>
                        <input type="text" name="ressort_name" required
                               placeholder="z.B. Finanzen, Marketing, IT"
                               style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">Reihenfolge:</label>
                        <input type="number" name="reihenfolge" value="100" min="1" max="999"
                               style="width: 150px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <small style="color: #666; display: block; margin-top: 5px;">
                            Kleinere Zahlen erscheinen weiter oben
                        </small>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">
                            <input type="checkbox" name="aktiv" value="1" checked> Aktiv
                        </label>
                        <small style="color: #666; display: block; margin-top: 5px;">
                            Inaktive Ressorts werden nicht mehr angezeigt
                        </small>
                    </div>

                    <button type="submit" class="btn-primary">Ressort hinzufügen</button>
                </form>
            </details>

            <!-- Ressort-Liste -->
            <table>
                <thead>
                    <tr>
                        <th style="width: 60px;">ID</th>
                        <th style="width: 80px;">Reihenf.</th>
                        <th>Ressort-Name</th>
                        <th style="width: 100px;">Verwendung</th>
                        <th style="width: 80px;">Status</th>
                        <th style="width: 150px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Ressorts laden mit Verwendungszähler
                    $ressorts_stmt = $pdo->query("
                        SELECT r.*,
                               (SELECT COUNT(*) FROM " . TABLE_ANTRAEGE . " WHERE ressort1 = r." . TABLE_RESSORTS_KEY . " OR ressort2 = r." . TABLE_RESSORTS_KEY . ") as verwendung
                        FROM " . TABLE_RESSORTS . " r
                        ORDER BY r.Reihenfolge, r.ID
                    ");
                    $all_ressorts = $ressorts_stmt->fetchAll();

                    if (empty($all_ressorts)):
                    ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px; color: #999;">
                                Noch keine Ressorts konfiguriert
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($all_ressorts as $ressort): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($ressort['ID']); ?></td>
                                <td><?php echo htmlspecialchars($ressort['Reihenfolge']); ?></td>
                                <td style="font-weight: 600;">
                                    <?php echo htmlspecialchars($ressort['Ressort']); ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($ressort['verwendung'] > 0): ?>
                                        <span style="color: #dc3545; font-weight: 600;">
                                            <?php echo $ressort['verwendung']; ?> ×
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($ressort['aktiv'] ?? 1) == 1): ?>
                                        <span style="color: #28a745; font-weight: 600;">✓ Aktiv</span>
                                    <?php else: ?>
                                        <span style="color: #999;">⊗ Inaktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button type="button"
                                            onclick="openEditRessortModal(<?php echo htmlspecialchars(json_encode($ressort)); ?>)"
                                            class="btn-secondary"
                                            style="padding: 4px 10px; font-size: 12px; margin-right: 5px;">
                                        ✏️ Bearbeiten
                                    </button>
                                    <?php if ($ressort['verwendung'] == 0): ?>
                                        <form method="POST" action="?tab=admin_init" style="display: inline-block;"
                                              onsubmit="return confirm('Ressort wirklich löschen?');">
                                            <input type="hidden" name="delete_ressort" value="1">
                                            <input type="hidden" name="ressort_id" value="<?php echo $ressort['ID']; ?>">
                                            <button type="submit" class="btn-danger"
                                                    style="padding: 4px 10px; font-size: 12px; background: #dc3545;">
                                                🗑️ Löschen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color: #999; font-size: 11px;">
                                            (in Verwendung)
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bearbeitungs-Modal für Ressorts -->
    <div id="editRessortModal" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center;">
        <div style="background: white; border-radius: 8px; padding: 30px; width: 90%; max-width: 600px; max-height: 90vh; overflow-y: auto;">
            <h3 style="margin-top: 0;">✏️ Ressort bearbeiten</h3>
            <form method="POST" action="?tab=admin_init" id="editRessortForm">
                <input type="hidden" name="edit_ressort" value="1">
                <input type="hidden" name="ressort_id" id="edit_ressort_id">

                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Ressort-Name:</label>
                    <input type="text" name="ressort_name" id="edit_ressort_name" required
                           style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </div>

                <div style="margin-bottom: 15px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">Reihenfolge:</label>
                    <input type="number" name="reihenfolge" id="edit_reihenfolge" min="1" max="999"
                           style="width: 150px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600;">
                        <input type="checkbox" name="aktiv" id="edit_aktiv" value="1"> Aktiv
                    </label>
                </div>

                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn-primary">Speichern</button>
                    <button type="button" onclick="closeEditRessortModal()" class="btn-secondary">Abbrechen</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    function openEditRessortModal(ressort) {
        document.getElementById('edit_ressort_id').value = ressort.ID;
        document.getElementById('edit_ressort_name').value = ressort.Ressort;
        document.getElementById('edit_reihenfolge').value = ressort.Reihenfolge;
        document.getElementById('edit_aktiv').checked = (ressort.aktiv == 1);
        document.getElementById('editRessortModal').style.display = 'flex';
    }

    function closeEditRessortModal() {
        document.getElementById('editRessortModal').style.display = 'none';
    }
    </script>

    <!-- 2. TERMINOLOGIE-KONFIGURATION -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            📝 Terminologie / Begriffe
        </h3>

        <div class="admin-section-content collapsed">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Passe die verwendeten Begriffe an deine Organisation an.
                Diese Begriffe erscheinen im gesamten Antragssystem.
            </p>

            <?php
            // Config laden
            $config_stmt = $pdo->query("SELECT * FROM svconfig WHERE category = 'terminology' ORDER BY config_key");
            $configs = $config_stmt->fetchAll();
            ?>

            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_terminology" value="1">

                <table style="width: 100%; max-width: 800px;">
                    <thead>
                        <tr>
                            <th style="text-align: left; width: 40%;">Begriff</th>
                            <th style="text-align: left; width: 40%;">Aktuelle Bezeichnung</th>
                            <th style="text-align: left; width: 20%;">Beschreibung</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $terminology_labels = [
                            'second_entity_name'       => ['Zweite Einheit (Name)', 'Optionaler Name einer zweiten Organisationseinheit neben "Verein" (z.B. "GmbH"). Leer = kein Dropdown.'],
                            'term_ressort_singular'    => ['Ressort (Einzahl)', 'Einzahl-Bezeichnung für Ressort/Abteilung/Bereich'],
                            'term_ressort_plural'      => ['Ressort (Mehrzahl)', 'Mehrzahl-Bezeichnung für Ressort/Abteilung/Bereich'],
                            'term_antrag_singular'     => ['Antrag (Einzahl)', 'Einzahl-Bezeichnung für Antrag/Beschlussvorlage'],
                            'term_antrag_plural'       => ['Anträge (Mehrzahl)', 'Mehrzahl-Bezeichnung für Antrag/Beschlussvorlage'],
                            'term_beschluss_singular'  => ['Beschluss (Einzahl)', 'Einzahl-Bezeichnung für Beschluss'],
                            'term_beschluss_plural'    => ['Beschlüsse (Mehrzahl)', 'Mehrzahl-Bezeichnung für Beschluss'],
                            'term_vorstand'            => ['Vorstand', 'Bezeichnung für Vorstand/Führungsgremium'],
                            'term_geschaeftsfuehrer'   => ['Geschäftsführer', 'Bezeichnung für Geschäftsführer'],
                            'term_ressortleiter'       => ['Ressortleiter', 'Bezeichnung für Ressortleiter/Abteilungsleiter'],
                        ];
                        foreach ($configs as $cfg):
                            $key = $cfg['config_key'];
                            [$label, $hint] = $terminology_labels[$key] ?? [ucfirst(str_replace(['term_', '_'], ['', ' '], $key)), $cfg['description']];
                        ?>
                            <tr <?= $key === 'second_entity_name' ? 'style="background: rgba(33,150,243,0.05); border-top: 2px solid #e3f2fd;"' : '' ?>>
                                <td style="padding: 10px 5px; font-weight: 600;">
                                    <?= htmlspecialchars($label) ?>
                                </td>
                                <td style="padding: 10px 5px;">
                                    <input type="text"
                                           name="config[<?= $key ?>]"
                                           value="<?= htmlspecialchars($cfg['config_value']) ?>"
                                           placeholder="<?= $key === 'second_entity_name' ? 'z.B. GmbH (leer = kein Dropdown)' : '' ?>"
                                           style="width: 100%; padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px;">
                                </td>
                                <td style="padding: 10px 5px; font-size: 11px; color: #666;">
                                    <?= htmlspecialchars($hint) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn-primary">Terminologie speichern</button>
                    <span style="margin-left: 15px; color: #dc3545; font-size: 12px;">
                        ⚠️ Änderungen wirken sich auf das gesamte System aus
                    </span>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. BERECHTIGUNGSSTUFEN / AKTIV-LEVEL -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🔐 Berechtigungsstufen (aktiv-Level)
        </h3>

        <div class="admin-section-content collapsed">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Definition der Berechtigungsstufen (aktiv = 0-19) für das Antragssystem.
                Diese Stufen steuern, wer welche Aktionen durchführen darf.
            </p>

            <?php
            // aktiv-Level Konfiguration laden
            $level_config_stmt = $pdo->query("
                SELECT * FROM svconfig
                WHERE category = 'aktiv_levels'
                ORDER BY config_key
            ");
            $level_configs = $level_config_stmt->fetchAll();

            // Level-Array erstellen (0-19)
            $levels = [];
            foreach ($level_configs as $cfg) {
                $level_num = (int)str_replace('aktiv_level_', '', $cfg['config_key']);
                $levels[$level_num] = $cfg['config_value'];
            }
            ?>

            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_aktiv_levels" value="1">

                <div style="background: #f8f9fa; padding: 15px; border-radius: 6px; margin-bottom: 20px;">
                    <h4 style="margin: 0 0 10px 0; font-size: 14px;">Standard-Level (in Anlehnung an einen großen Verein):</h4>
                    <p style="margin: 0 0 15px 0; font-size: 12px; color: #666;">
                        'aktiv' steht für Antrags-, Freigabe- und Zugriffsrechte
                    </p>
                    <table style="width: 100%; font-size: 13px;">
                        <thead>
                            <tr>
                                <th style="text-align: left; width: 80px; padding: 5px;">Level</th>
                                <th style="text-align: left; padding: 5px;">Bezeichnung / Berechtigung</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($i = 0; $i <= 19; $i++):
                                // Highlight-Klassen für wichtige Level
                                $bg_color = '';
                                if ($i == 10) $bg_color = 'background: #e8f5e9;';
                                elseif ($i >= 14 && $i <= 15) $bg_color = 'background: #fff3e0;';
                                elseif ($i == 18) $bg_color = 'background: #e3f2fd;';
                                elseif ($i == 19) $bg_color = 'background: #fce4ec;';
                            ?>
                                <tr style="<?php echo $bg_color; ?>">
                                    <td style="padding: 5px; font-weight: 600;"><?php echo $i; ?></td>
                                    <td style="padding: 5px;">
                                        <input type="text"
                                               name="level[<?php echo $i; ?>]"
                                               value="<?php echo htmlspecialchars($levels[$i] ?? ''); ?>"
                                               style="width: 100%; padding: 4px 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 13px;">
                                    </td>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>

                    <p style="margin: 15px 0 0 0; font-size: 12px; color: #666;">
                        💡 Diese Stufen können in svmembers bei jedem Mitglied individuell gesetzt werden.
                    </p>
                </div>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn-primary">aktiv-Level speichern</button>
                    <span style="margin-left: 15px; color: #dc3545; font-size: 12px;">
                        ⚠️ Änderungen wirken sich auf die Darstellung im gesamten System aus
                    </span>
                </div>
            </form>
        </div>
    </div>

    <!-- 4. SPEZIALFUNKTIONEN -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            👥 Spezialfunktionen
        </h3>

        <div class="admin-section-content collapsed">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Spezielle Funktionen für die Antragssteuerung.
                Einige Kürzel sind fest vorgegeben, da sie interne Logik steuern.
            </p>

            <div style="background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin-bottom: 20px;">
                <h4 style="margin: 0 0 10px 0; font-size: 14px; color: #856404;">Vordefinierte Funktionen (nicht änderbar):</h4>
                <table style="width: 100%; font-size: 13px;">
                    <tr>
                        <td style="padding: 5px; width: 80px; font-weight: 600; color: #856404;">VA</td>
                        <td style="padding: 5px; color: #856404;">Vorstandsassistenz (Rechte wie Vorstand, außer abstimmen)</td>
                    </tr>
                    <tr>
                        <td style="padding: 5px; font-weight: 600; color: #856404;">Vo</td>
                        <td style="padding: 5px; color: #856404;">Vorstand - Vorstandsrechte, Abstimmung als Vorstand</td>
                    </tr>
                    <tr>
                        <td style="padding: 5px; font-weight: 600; color: #856404;">FVo</td>
                        <td style="padding: 5px; color: #856404;">Finanzvorstand - wie Vo, hat spezielle Freigabe-Rechte</td>
                    </tr>
                    <tr>
                        <td style="padding: 5px; font-weight: 600; color: #856404;">FVv</td>
                        <td style="padding: 5px; color: #856404;">Stellvertreter des Finanzvorstands - Rechte wie FVo</td>
                    </tr>
                </table>
            </div>

            <div style="background: #e8f5e9; border-left: 4px solid #28a745; padding: 15px;">
                <h4 style="margin: 0 0 10px 0; font-size: 14px;">Weitere Funktionen (frei definierbar):</h4>
                <p style="margin: 0; font-size: 13px;">
                    Zusätzliche Funktionen können frei in svmembers eingetragen werden.
                    Beispiele: "RL" (Ressortleiter), "Ass" (Assistenz), "StV" (Stellvertreter), etc.
                </p>
                <p style="margin: 10px 0 0 0; font-size: 12px; color: #666;">
                    Diese haben (noch) keine automatische Steuerungsfunktion,
                    dienen aber der Dokumentation und können später für Rechteprüfungen verwendet werden.
                </p>
            </div>

            <p style="margin-top: 20px; font-size: 12px; color: #999;">
                Die Funktionen werden direkt in der Mitgliederverwaltung (svmembers) zugewiesen.
            </p>
        </div>
    </div>

    <!-- 5. ANTRAGSTYPEN / BESCHLUSSARTEN -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            📋 Antragstypen / Beschlussarten
        </h3>

        <div class="admin-section-content collapsed">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Konfiguration der drei Antragstypen: <strong>V</strong> (Verfügung), <strong>R</strong> (Ressortbeschluss), <strong>B</strong> (Vorstandsbeschluss).<br>
                Nicht benötigte Typen können deaktiviert werden. Kleine Vereine können z.B. nur Vorstandsbeschlüsse nutzen.
            </p>

            <?php
            // Antragstypen-Konfiguration laden
            $bart_config_stmt = $pdo->query("
                SELECT * FROM svconfig
                WHERE category = 'antragstypen'
                ORDER BY config_key
            ");
            $bart_configs = $bart_config_stmt->fetchAll();

            // Configs in Array organisieren
            $bart = [];
            foreach ($bart_configs as $cfg) {
                $bart[$cfg['config_key']] = $cfg['config_value'];
            }
            ?>

            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_antragstypen" value="1">

                <?php
                $typen = [
                    'V' => ['name' => 'Verfügung', 'color' => '#e3f2fd', 'border' => '#2196f3'],
                    'R' => ['name' => 'Ressortbeschluss', 'color' => '#fff3e0', 'border' => '#ff9800'],
                    'B' => ['name' => 'Vorstandsbeschluss', 'color' => '#fce4ec', 'border' => '#e91e63']
                ];

                foreach ($typen as $typ => $typ_info):
                    $aktiv = ($bart["bart_{$typ}_aktiv"] ?? '1') == '1';
                ?>

                <!-- TYP <?php echo $typ; ?> -->
                <div style="background: <?php echo $typ_info['color']; ?>; border-left: 4px solid <?php echo $typ_info['border']; ?>; padding: 20px; margin-bottom: 20px; border-radius: 4px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px;">
                        <h4 style="margin: 0; font-size: 16px;">
                            Typ <?php echo $typ; ?>: <?php echo $typ_info['name']; ?>
                        </h4>
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 600;">
                            <input type="checkbox" name="bart[<?php echo $typ; ?>][aktiv]" value="1"
                                   <?php echo $aktiv ? 'checked' : ''; ?>
                                   onchange="toggleTypSection('<?php echo $typ; ?>', this.checked)">
                            <span style="color: <?php echo $aktiv ? '#28a745' : '#999'; ?>;">
                                <?php echo $aktiv ? '✓ Aktiviert' : '⊗ Deaktiviert'; ?>
                            </span>
                        </label>
                    </div>

                    <div id="typ_<?php echo $typ; ?>_details" style="<?php echo !$aktiv ? 'opacity: 0.5; pointer-events: none;' : ''; ?>">
                        <!-- Bezeichnung -->
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Bezeichnung:</label>
                            <input type="text" name="bart[<?php echo $typ; ?>][bezeichnung]"
                                   value="<?php echo htmlspecialchars($bart["bart_{$typ}_bezeichnung"] ?? $typ_info['name']); ?>"
                                   style="width: 100%; max-width: 400px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        </div>

                        <!-- Beschreibung -->
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Beschreibung:</label>
                            <input type="text" name="bart[<?php echo $typ; ?>][beschreibung]"
                                   value="<?php echo htmlspecialchars($bart["bart_{$typ}_beschreibung"] ?? ''); ?>"
                                   placeholder="Kurze Erklärung dieses Typs"
                                   style="width: 100%; max-width: 600px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        </div>

                        <!-- Betragsgrenze -->
                        <div style="background: white; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; margin-bottom: 10px;">
                                <input type="checkbox" name="bart[<?php echo $typ; ?>][betrag_aktiv]" value="1"
                                       <?php echo ($bart["bart_{$typ}_betrag_aktiv"] ?? '0') == '1' ? 'checked' : ''; ?>
                                       onchange="toggleSubOption('betrag_<?php echo $typ; ?>', this.checked)">
                                <strong>Betragsgrenze aktiv</strong>
                            </label>
                            <div id="betrag_<?php echo $typ; ?>_details" style="margin-left: 30px; <?php echo ($bart["bart_{$typ}_betrag_aktiv"] ?? '0') != '1' ? 'opacity: 0.5; pointer-events: none;' : ''; ?>">
                                <label style="display: block; margin-bottom: 5px;">Maximaler Betrag (€):</label>
                                <input type="number" name="bart[<?php echo $typ; ?>][betrag_limit]"
                                       value="<?php echo htmlspecialchars($bart["bart_{$typ}_betrag_limit"] ?? '0'); ?>"
                                       min="0" step="1"
                                       style="width: 150px; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                                <small style="display: block; margin-top: 5px; color: #666;">
                                    Anträge dieses Typs dürfen diesen Betrag nicht überschreiten (0 = keine Grenze)
                                </small>
                            </div>
                        </div>

                        <!-- Wartezeit -->
                        <div style="background: white; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer; margin-bottom: 10px;">
                                <input type="checkbox" name="bart[<?php echo $typ; ?>][wartezeit_aktiv]" value="1"
                                       <?php echo ($bart["bart_{$typ}_wartezeit_aktiv"] ?? '0') == '1' ? 'checked' : ''; ?>
                                       onchange="toggleSubOption('wartezeit_<?php echo $typ; ?>', this.checked)">
                                <strong>Wartezeit aktiv</strong>
                            </label>
                            <div id="wartezeit_<?php echo $typ; ?>_details" style="margin-left: 30px; <?php echo ($bart["bart_{$typ}_wartezeit_aktiv"] ?? '0') != '1' ? 'opacity: 0.5; pointer-events: none;' : ''; ?>">
                                <label style="display: block; margin-bottom: 5px;">Wartezeit (Tage):</label>
                                <input type="number" name="bart[<?php echo $typ; ?>][wartezeit_tage]"
                                       value="<?php echo htmlspecialchars($bart["bart_{$typ}_wartezeit_tage"] ?? '0'); ?>"
                                       min="0" max="365" step="1"
                                       style="width: 150px; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                                <small style="display: block; margin-top: 5px; color: #666;">
                                    Anträge müssen diese Zeit zur Prüfung ausliegen, bevor sie beschlossen werden können
                                </small>
                            </div>
                        </div>

                        <?php if ($typ === 'B'): ?>
                        <!-- Abstimmungsdauer (nur für Vorstandsbeschluss) -->
                        <div style="background: white; padding: 12px; border-radius: 4px; margin-bottom: 15px;">
                            <label style="display: block; margin-bottom: 5px; font-weight: 600;">Abstimmungsdauer (Tage):</label>
                            <input type="number" name="bart[<?php echo $typ; ?>][abstimmung_tage]"
                                   value="<?php echo htmlspecialchars($bart["bart_{$typ}_abstimmung_tage"] ?? '7'); ?>"
                                   min="1" max="90" step="1"
                                   style="width: 150px; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                            <small style="display: block; margin-top: 5px; color: #666;">
                                Nach Ablauf dieser Frist wertet der Cron-Job die Abstimmung automatisch aus (sofern keine aktive Bedenkzeit/Abwesenheit vorliegt).
                            </small>
                        </div>
                        <?php endif; ?>

                        <!-- Freigabe-Vereinfachung -->
                        <div style="background: white; padding: 12px; border-radius: 4px;">
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                <input type="checkbox" name="bart[<?php echo $typ; ?>][freigabe_vereinfacht]" value="1"
                                       <?php echo ($bart["bart_{$typ}_freigabe_vereinfacht"] ?? '0') == '1' ? 'checked' : ''; ?>>
                                <strong>Vereinfachte Freigabe</strong>
                            </label>
                            <small style="display: block; margin-top: 5px; margin-left: 30px; color: #666;">
                                Ermöglicht automatische oder vereinfachte Freigabe-Regeln für diesen Typ
                            </small>
                        </div>
                    </div>
                </div>

                <?php endforeach; ?>

                <!-- Globale Einstellungen -->
                <div style="background: #f8f9fa; padding: 20px; border-radius: 4px; margin-bottom: 20px;">
                    <h4 style="margin: 0 0 15px 0; font-size: 14px;">Globale Einstellungen</h4>

                    <div style="margin-bottom: 15px;">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="bart[global][show_betrag_in_liste]" value="1"
                                   <?php echo ($bart['bart_show_betrag_in_liste'] ?? '1') == '1' ? 'checked' : ''; ?>>
                            <strong>Beträge in Antragsliste anzeigen</strong>
                        </label>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">
                            Betragsangabe ist Pflicht ab (€):
                        </label>
                        <input type="number" name="bart[global][pflicht_bei_betrag]"
                               value="<?php echo htmlspecialchars($bart['bart_pflicht_bei_betrag'] ?? '100'); ?>"
                               min="0" step="1"
                               style="width: 150px; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                        <small style="display: block; margin-top: 5px; color: #666;">
                            Ab diesem Betrag muss eine Betragsangabe im Antrag gemacht werden
                        </small>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label style="display: block; margin-bottom: 5px; font-weight: 600;">
                            Monatliches Verfügungslimit (€):
                        </label>
                        <input type="number" name="bart[global][verfuegung_monatslimit]"
                               value="<?php echo htmlspecialchars($bart['bart_verfuegung_monatslimit'] ?? '2000'); ?>"
                               min="0" step="1"
                               style="width: 150px; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                        <small style="display: block; margin-top: 5px; color: #666;">
                            Maximale Summe aller Verfügungen pro Monat. Bei Überschreitung ist ein Ressortbeschluss erforderlich.
                        </small>
                    </div>
                </div>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn-primary">Antragstypen speichern</button>
                    <span style="margin-left: 15px; color: #dc3545; font-size: 12px;">
                        ⚠️ Änderungen wirken sich auf das Antragsverhalten aus
                    </span>
                </div>
            </form>

            <script>
            function toggleTypSection(typ, enabled) {
                const details = document.getElementById('typ_' + typ + '_details');
                if (details) {
                    details.style.opacity = enabled ? '1' : '0.5';
                    details.style.pointerEvents = enabled ? 'auto' : 'none';
                }
            }

            function toggleSubOption(prefix, enabled) {
                const details = document.getElementById(prefix + '_details');
                if (details) {
                    details.style.opacity = enabled ? '1' : '0.5';
                    details.style.pointerEvents = enabled ? 'auto' : 'none';
                }
            }
            </script>
        </div>
    </div>

    <!-- 6. ABSTIMMUNGSREGELN -->
    <?php if (TABLE_ANTRAEGE_HAS_ABSTIMMREGEL): ?>
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🗳️ Abstimmungsregeln
        </h3>

        <div class="admin-section-content collapsed">
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Konfiguration der verfügbaren Abstimmungsregeln für Anträge.<br>
                Jeder Antrag kann individuell eine Regel zugewiesen bekommen (nur durch Admins).
            </p>

            <?php
            // Voting-Config laden
            $voting_stmt = $pdo->query("
                SELECT * FROM svconfig
                WHERE category = 'voting'
                ORDER BY config_key
            ");
            $voting_cfgs = $voting_stmt->fetchAll();

            $voting_data = [];
            foreach ($voting_cfgs as $cfg) {
                $voting_data[$cfg['config_key']] = $cfg['config_value'];
            }
            ?>

            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_voting_rules" value="1">

                <div style="background: #f8f9fa; padding: 20px; border-radius: 4px; margin-bottom: 20px;">
                    <h4 style="margin: 0 0 15px 0; font-size: 14px;">Standard-Regel</h4>
                    <select name="voting[default_rule]" style="width: 100%; max-width: 400px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                        <?php
                        $current_default = $voting_data['voting_default_rule'] ?? 'einfach';
                        $rule_keys = ['einfach', 'absolut', 'mehrheit_stimmber', 'zweidrittel', 'einstimmig'];
                        foreach ($rule_keys as $key):
                            $label = $voting_data["voting_rule_{$key}_label"] ?? $key;
                        ?>
                            <option value="<?= $key ?>" <?= $current_default === $key ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small style="display: block; margin-top: 5px; color: #666;">
                        Diese Regel wird für neue Anträge vorausgewählt
                    </small>
                </div>

                <h4 style="margin: 20px 0 10px 0; font-size: 14px;">Verfügbare Regeln</h4>
                <p style="font-size: 12px; color: #666; margin-bottom: 15px;">
                    Nur aktivierte Regeln stehen zur Auswahl. Bezeichnungen und Beschreibungen können angepasst werden.
                </p>

                <?php
                $rules = [
                    'einfach' => ['name' => 'Einfache Mehrheit', 'default_desc' => 'Mehr Ja als Nein (Enthaltungen zählen nicht)'],
                    'absolut' => ['name' => 'Absolute Mehrheit', 'default_desc' => 'Mehr Ja als Nein+Enthaltung'],
                    'mehrheit_stimmber' => ['name' => 'Mehrheit der Stimmberechtigten', 'default_desc' => 'Mehr als 50% aller Stimmberechtigten stimmen Ja'],
                    'zweidrittel' => ['name' => '2/3-Mehrheit', 'default_desc' => 'Ja-Stimmen >= 2 × Nein-Stimmen'],
                    'einstimmig' => ['name' => 'Einstimmigkeit', 'default_desc' => 'Alle Abstimmenden müssen Ja stimmen']
                ];

                foreach ($rules as $key => $rule):
                    $enabled = ($voting_data["voting_enable_{$key}"] ?? '1') == '1';
                    $label = $voting_data["voting_rule_{$key}_label"] ?? $rule['name'];
                    $desc = $voting_data["voting_rule_{$key}_desc"] ?? $rule['default_desc'];
                ?>
                    <div style="background: white; border: 1px solid #ddd; border-radius: 4px; padding: 15px; margin-bottom: 15px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                            <h5 style="margin: 0; font-size: 14px;"><?= htmlspecialchars($rule['name']) ?></h5>
                            <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                <input type="checkbox" name="voting[enable_<?= $key ?>]" value="1"
                                       <?= $enabled ? 'checked' : '' ?>>
                                <span style="font-weight: 600; color: <?= $enabled ? '#28a745' : '#999' ?>;">
                                    <?= $enabled ? '✓ Aktiviert' : '⊗ Deaktiviert' ?>
                                </span>
                            </label>
                        </div>

                        <div style="margin-bottom: 10px;">
                            <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600;">Bezeichnung:</label>
                            <input type="text" name="voting[rule_<?= $key ?>_label]"
                                   value="<?= htmlspecialchars($label) ?>"
                                   style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                        </div>

                        <div>
                            <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600;">Beschreibung:</label>
                            <input type="text" name="voting[rule_<?= $key ?>_desc]"
                                   value="<?= htmlspecialchars($desc) ?>"
                                   style="width: 100%; padding: 6px; border: 1px solid #ddd; border-radius: 4px;">
                        </div>
                    </div>
                <?php endforeach; ?>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn-primary">Abstimmungsregeln speichern</button>
                    <span style="margin-left: 15px; color: #dc3545; font-size: 12px;">
                        ⚠️ Änderungen wirken sich auf zukünftige Abstimmungen aus
                    </span>
                </div>
            </form>

            <div style="background: #e8f5e9; border-left: 4px solid #28a745; padding: 15px; margin-top: 20px;">
                <h4 style="margin: 0 0 10px 0; font-size: 14px;">Hinweise</h4>
                <ul style="margin: 0; padding-left: 20px; font-size: 13px;">
                    <li>Die Abstimmungsregel wird pro Antrag festgelegt (nur durch Admins)</li>
                    <li>Bestehende Anträge behalten ihre Regel</li>
                    <li>Die Auswertung erfolgt automatisch nach der gewählten Regel</li>
                    <li>Bei alten Anträgen ohne Regel wird die Legacy-Logik verwendet</li>
                </ul>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- E-MAIL BENACHRICHTIGUNGEN -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            📧 E-Mail Benachrichtigungen
        </h3>
        <div class="admin-section-content collapsed">

            <!-- Aktueller Mail-Status -->
            <?php
            $mail_enabled = defined('MAIL_ENABLED') && MAIL_ENABLED;
            $mail_backend = defined('MAIL_BACKEND') ? MAIL_BACKEND : 'mail';
            $mail_from    = defined('MAIL_FROM') ? MAIL_FROM : '(nicht gesetzt)';
            ?>
            <div style="background: <?= $mail_enabled ? '#e8f5e9' : '#fff3cd' ?>; border-left: 4px solid <?= $mail_enabled ? '#28a745' : '#ffc107' ?>; padding: 15px; margin-bottom: 20px; border-radius: 0 4px 4px 0;">
                <strong><?= $mail_enabled ? '✅ E-Mail-Versand aktiv' : '⚠️ E-Mail-Versand deaktiviert (MAIL_ENABLED = false)' ?></strong><br>
                <small style="color: #555;">
                    Backend: <code><?= htmlspecialchars($mail_backend) ?></code> &nbsp;|&nbsp;
                    Absender: <code><?= htmlspecialchars($mail_from) ?></code>
                    <?php if (!$mail_enabled): ?>
                        <br><strong>→ Setze in deiner <code>config.php</code> den Wert <code>MAIL_ENABLED</code> auf <code>true</code>, um den Versand zu aktivieren.</strong>
                    <?php endif; ?>
                </small>
            </div>

            <!-- Test-Mail -->
            <form method="POST" action="?tab=admin_init" style="margin-bottom: 30px;">
                <input type="hidden" name="send_test_mail_form" value="1">
                <div style="display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: 600; font-size: 13px;">Test-Mail senden:</label>
                        <input type="email" name="test_mail_to"
                               value="<?= htmlspecialchars($current_user['email'] ?? '') ?>"
                               placeholder="empfaenger@beispiel.de"
                               required
                               style="padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; width: 280px;">
                    </div>
                    <button type="submit" class="btn-primary" style="padding: 8px 20px;">📨 Test-Mail senden</button>
                </div>
                <small style="display: block; margin-top: 6px; color: #666;">
                    Sendet eine einfache Test-Mail. So kannst du prüfen ob Mails grundsätzlich zugestellt werden.
                </small>
            </form>
            <p style="margin-bottom: 20px; color: #666; font-size: 13px;">
                Standard-Empfänger für die automatische Tagesordnungs-Erinnerungsmail.
                Diese Adressen werden beim Anlegen neuer Sitzungen als Voreinstellung eingetragen und können pro Sitzung individuell angepasst werden.
            </p>

            <?php
            $notif_cfg_stmt = @$pdo->query("SELECT config_key, config_value, description FROM svconfig WHERE category = 'notifications' ORDER BY config_key");
            $notif_configs = $notif_cfg_stmt ? $notif_cfg_stmt->fetchAll() : [];
            ?>

            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_notifications" value="1">

                <?php if (!empty($notif_configs)): ?>
                <table style="width: 100%; max-width: 800px;">
                    <thead>
                        <tr>
                            <th style="text-align: left; width: 35%;">Einstellung</th>
                            <th style="text-align: left; width: 45%;">Wert</th>
                            <th style="text-align: left; width: 20%;">Beschreibung</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notif_configs as $cfg): ?>
                        <tr>
                            <td style="padding: 10px 5px; font-weight: 600; font-size: 13px;">
                                <?php
                                $label_map = [
                                    'agenda_reminder_default_emails'  => 'Standard-Empfänger Tagesordnungsmail',
                                    'meeting_system_url'              => 'Basis-URL Sitzungssystem (für Mail-Links)',
                                    'opinion_standalone_url'          => 'Öffentliche URL Meinungsbild (für Token-Links)',
                                    'terminplanung_standalone_url'    => 'Öffentliche URL Terminplanung (für Token-Links)',
                                    'mail_from_name'                  => 'Absender-Name für Benachrichtigungs-Mails',
                                ];
                                $placeholder_map = [
                                    'agenda_reminder_default_emails'  => 'mail@beispiel.de, mail2@beispiel.de',
                                    'meeting_system_url'              => 'https://example.com/vorstand/Sitzungsverwaltung',
                                    'opinion_standalone_url'          => 'https://example.com/meinungsbild.php',
                                    'terminplanung_standalone_url'    => 'https://example.com/termine.php',
                                    'mail_from_name'                  => 'Sitzungstool',
                                ];
                                echo htmlspecialchars($label_map[$cfg['config_key']] ?? $cfg['config_key']);
                                ?>
                            </td>
                            <td style="padding: 10px 5px;">
                                <input type="text"
                                       name="config[<?= $cfg['config_key'] ?>]"
                                       value="<?= htmlspecialchars($cfg['config_value']) ?>"
                                       placeholder="<?= htmlspecialchars($placeholder_map[$cfg['config_key']] ?? '') ?>"
                                       style="width: 100%; padding: 6px 10px; border: 1px solid #ddd; border-radius: 4px;">
                            </td>
                            <td style="padding: 10px 5px; font-size: 11px; color: #666;">
                                <?= htmlspecialchars($cfg['description']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color: #999; font-style: italic;">Keine Benachrichtigungs-Einstellungen in svconfig gefunden. Bitte tools/init-db.php ausführen.</p>
                <?php endif; ?>

                <div style="margin-top: 20px;">
                    <button type="submit" class="btn-primary">Einstellungen speichern</button>
                </div>
            </form>
        </div>
    </div>

    <!-- BENACHRICHTIGUNGS-DIAGNOSE -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🔍 Diagnose: Benachrichtigungs-Queue
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            try {
                $diag_pending = $pdo->query("SELECT COUNT(*) FROM svmail_notifications WHERE sent_at IS NULL")->fetchColumn();
                $diag_total   = $pdo->query("SELECT COUNT(*) FROM svmail_notifications")->fetchColumn();
                $diag_rows    = $pdo->query("
                    SELECT member_id, event_type, subject, is_digest, created_at, sent_at
                    FROM svmail_notifications
                    ORDER BY created_at DESC LIMIT 10
                ")->fetchAll(PDO::FETCH_ASSOC);

                // Empfängerdaten über Adapter-Funktion (kein direkter Tabellenzugriff)
                if (!function_exists('get_member_by_id') && file_exists(__DIR__ . '/member_functions.php')) {
                    require_once __DIR__ . '/member_functions.php';
                }
                $diag_recent = [];
                foreach ($diag_rows as $row) {
                    $mbr = function_exists('get_member_by_id') ? get_member_by_id($pdo, (int)$row['member_id']) : null;
                    $row['member_name']  = $mbr ? trim(($mbr['first_name'] ?? '') . ' ' . ($mbr['last_name'] ?? '')) : '';
                    $row['member_email'] = $mbr['email'] ?? '';
                    $diag_recent[] = $row;
                }
                ?>
                <p>Ausstehend (nicht gesendet): <strong><?= (int)$diag_pending ?></strong> &nbsp;|&nbsp; Gesamt: <strong><?= (int)$diag_total ?></strong></p>
                <?php if (!empty($diag_recent)): ?>
                <table style="width:100%;font-size:12px;border-collapse:collapse;">
                    <thead><tr style="background:#f0f0f0;">
                        <th style="padding:4px 8px;text-align:left;">Zeitpunkt</th>
                        <th style="padding:4px 8px;text-align:left;">Empfänger</th>
                        <th style="padding:4px 8px;text-align:left;">Typ</th>
                        <th style="padding:4px 8px;text-align:left;">Betreff</th>
                        <th style="padding:4px 8px;text-align:left;">Gesendet</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($diag_recent as $r): ?>
                    <tr style="border-top:1px solid #eee;">
                        <td style="padding:4px 8px;"><?= $r['created_at'] ? date('d.m.Y H:i', strtotime($r['created_at'])) : '—' ?></td>
                        <td style="padding:4px 8px;"><?= htmlspecialchars(trim($r['member_name'] ?? '') . ' <' . ($r['member_email'] ?? '') . '>') ?></td>
                        <td style="padding:4px 8px;"><?= htmlspecialchars($r['event_type']) ?></td>
                        <td style="padding:4px 8px;"><?= htmlspecialchars(mb_substr($r['subject'], 0, 50)) ?></td>
                        <td style="padding:4px 8px;"><?= $r['sent_at'] ? '✅ ' . date('d.m.Y H:i', strtotime($r['sent_at'])) : '<span style="color:#c00;">⏳ ausstehend</span>' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p style="color:#999;">Noch keine Einträge in svmail_notifications.</p>
                <?php endif; ?>
            <?php } catch (Exception $e) { ?>
                <div style="background:#fff3cd;padding:10px;border-radius:4px;">
                    ⚠️ Tabelle <code>svmail_notifications</code> fehlt – bitte <a href="tools/init-db.php">tools/init-db.php</a> ausführen.
                </div>
            <?php } ?>

            <?php
            // --- Opt-in-Analyse: Wer hat top_kommentar aktiviert?
            try {
                if (!function_exists('get_all_members') && file_exists(__DIR__ . '/member_functions.php')) {
                    require_once __DIR__ . '/member_functions.php';
                }
                $optin_rows = $pdo->query(
                    "SELECT member_id, email FROM svnotification_prefs WHERE event_type = 'top_kommentar'"
                )->fetchAll(PDO::FETCH_ASSOC);
                $all_mem = function_exists('get_all_members') ? get_all_members($pdo) : [];
                $mmap_diag = [];
                foreach ($all_mem as $mm) $mmap_diag[(int)$mm['member_id']] = $mm;
                ?>
                <hr style="margin:14px 0;">
                <p style="font-weight:600;margin-bottom:6px;">Opt-in für <code>top_kommentar</code></p>
                <?php if (empty($optin_rows)): ?>
                    <p style="color:#c00;">Kein Mitglied hat <em>top_kommentar</em> in <code>svnotification_prefs</code> gespeichert.
                    → In <a href="meine_benachrichtigungen.php">Benachrichtigungseinstellungen</a> aktivieren und speichern.</p>
                <?php else: ?>
                <table style="width:100%;font-size:12px;border-collapse:collapse;margin-bottom:8px;">
                    <thead><tr style="background:#f0f0f0;">
                        <th style="padding:4px 8px;text-align:left;">member_id</th>
                        <th style="padding:4px 8px;text-align:left;">Aktiviert</th>
                        <th style="padding:4px 8px;text-align:left;">In get_all_members()</th>
                        <th style="padding:4px 8px;text-align:left;">E-Mail</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($optin_rows as $op):
                        $mid  = (int)$op['member_id'];
                        $on   = (bool)$op['email'];
                        $mem  = $mmap_diag[$mid] ?? null;
                        $found = $mem !== null;
                        $em   = $mem['email'] ?? '';
                    ?>
                    <tr style="border-top:1px solid #eee;">
                        <td style="padding:4px 8px;"><?= $mid ?></td>
                        <td style="padding:4px 8px;"><?= $on ? '<span style="color:green;">✅ AN</span>' : '<span style="color:#999;">AUS</span>' ?></td>
                        <td style="padding:4px 8px;"><?= $found ? '<span style="color:green;">✅ gefunden</span>' : '<span style="color:#c00;">❌ NICHT gefunden – member_id stimmt nicht überein!</span>' ?></td>
                        <td style="padding:4px 8px;"><?= $em ? htmlspecialchars($em) : '<span style="color:#c00;">leer!</span>' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
                <p style="font-size:11px;color:#888;">get_all_members() liefert <?= count($all_mem) ?> Mitglied(er).</p>
            <?php } catch (Exception $e) {
                echo '<p style="color:#c00;">Fehler bei Opt-in-Analyse: ' . htmlspecialchars($e->getMessage()) . '</p>';
            } ?>

            <?php
            // --- Test-Trigger für top_kommentar
            $nm_test_result = '';
            if (isset($_POST['nm_test_kommentar'])) {
                try {
                    if (!function_exists('nm_event_top_kommentar') && file_exists(__DIR__ . '/notification_mailer.php')) {
                        require_once __DIR__ . '/notification_mailer.php';
                    }
                    if (function_exists('nm_event_top_kommentar')) {
                        nm_event_top_kommentar(
                            $pdo,
                            0,
                            '[TEST-TOP] Admin-Diagnose',
                            date('Y-m-d'),
                            '[TEST-Sitzung]',
                            'Dies ist ein Test-Kommentar aus der Admin-Diagnose.',
                            'Admin'
                        );
                        $nm_test_result = '<span style="color:green;">✅ nm_event_top_kommentar aufgerufen. Prüfe oben die Queue und pseudo_cron.log.</span>';
                    } else {
                        $nm_test_result = '<span style="color:#c00;">❌ nm_event_top_kommentar nicht gefunden (notification_mailer.php fehlt?)</span>';
                    }
                } catch (\Throwable $e) {
                    $nm_test_result = '<span style="color:#c00;">❌ Fehler: ' . htmlspecialchars($e->getMessage()) . '</span>';
                }
            }
            ?>
            <hr style="margin:14px 0;">
            <form method="POST" style="margin-bottom:8px;">
                <?php if (!empty($nm_test_result)) echo '<p style="margin-bottom:8px;">' . $nm_test_result . '</p>'; ?>
                <button type="submit" name="nm_test_kommentar" value="1"
                        style="background:#0055aa;color:#fff;border:none;padding:7px 16px;border-radius:4px;cursor:pointer;font-size:13px;">
                    🧪 Test: top_kommentar jetzt einreihen
                </button>
                <span style="font-size:11px;color:#888;margin-left:8px;">Trägt einen Test-Eintrag in svmail_notifications ein (Queue-Test, kein echter TOP).</span>
            </form>
        </div>
    </div>

    <!-- MODULSCHALTER -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🧩 Module (Bereiche ein-/ausschalten)
        </h3>
        <div class="admin-section-content collapsed">
            <?php require_once __DIR__ . '/module_config.php'; ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Fest enthalten sind Sitzungen/Tagesordnung, Protokolle, Termin finden, ToDo, Dokumente, Nachrichten und Admin.
                Alle anderen Bereiche lassen sich hier ein- und ausschalten. Ausgeschaltete Bereiche verschwinden aus dem Menü und sind nicht aufrufbar; die Daten bleiben erhalten.
            </p>
            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_modules" value="1">
                <div style="display:flex;flex-direction:column;gap:10px;max-width:640px;">
                    <?php foreach (sv_modul_definitionen() as $mkey => $mdef): ?>
                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                            <input type="checkbox" name="module[<?= $mkey ?>]" value="1" style="margin-top:3px;"
                                   <?= sv_module_enabled($pdo, $mkey) ? 'checked' : '' ?>>
                            <span><strong><?= htmlspecialchars($mdef[0]) ?></strong>
                                <br><small style="color:#888;"><?= htmlspecialchars($mdef[1]) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap;">
                    <button type="submit" class="btn-primary">Auswahl speichern</button>
                    <button type="submit" name="profil" value="einfach" class="btn-secondary"
                            onclick="return confirm('Einfachausstattung anwenden? Alle optionalen Bereiche werden ausgeschaltet.');">Einfachausstattung</button>
                    <button type="submit" name="profil" value="voll" class="btn-secondary">Vollausstattung</button>
                </div>
            </form>
        </div>
    </div>

    <!-- BEITRITTE SPEZIELLER MITGLIEDER: Einstellungen (Ein-/Ausschalten oben bei den Modulen) -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🤝 Beitritte spezieller Mitglieder (Einstellungen)
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            require_once __DIR__ . '/beitritte_helper.php';
            $bt_cfg = beitritte_config($pdo);
            ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Ein- und ausgeschaltet wird die Funktion oben bei den Modulen („Beitritte spezieller Mitglieder“).
                Hier stehen die Einstellungen dazu.
            </p>
            <form method="POST" action="?tab=admin_init" style="display:flex;flex-direction:column;gap:12px;max-width:560px;">
                <input type="hidden" name="save_beitritte_config" value="1">
                <label>MNr der Verwaltung (mehrere kommagetrennt)<br>
                    <input type="text" name="beitritte_verwaltung_mnr" value="<?= htmlspecialchars($bt_cfg['verwaltung_mnr']) ?>" style="width:100%;padding:6px;">
                    <small style="color:#888;">Vorgabe: <?= htmlspecialchars(BEITRITTE_VORGABE_MNR) ?></small></label>
                <label>Mailadresse der Verwaltung<br>
                    <input type="email" name="beitritte_verwaltung_mail" value="<?= htmlspecialchars($bt_cfg['verwaltung_mail']) ?>" style="width:100%;padding:6px;">
                    <small style="color:#888;">Vorgabe: <?= htmlspecialchars(BEITRITTE_VORGABE_MAIL) ?></small></label>
                <label>Reaktionsfrist (Tage)<br>
                    <input type="number" name="beitritte_frist_tage" min="1" max="60" value="<?= (int)$bt_cfg['frist_tage'] ?>" style="width:120px;padding:6px;">
                    <small style="color:#888;">Vorgabe: <?= (int)BEITRITTE_VORGABE_FRIST ?></small></label>
                <div><button type="submit" class="btn-primary">Speichern</button></div>
            </form>
        </div>
    </div>

    <!-- TAB-RECHTE: wer sieht welchen Tab (nach aktiv) -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🔒 Tab-Rechte nach „aktiv“
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            require_once __DIR__ . '/tabrechte_helper.php';
            $tr_specs = sv_tabrechte_specs($pdo);
            ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Je Tab: Welche aktiv-Werte (0–19) dürfen ihn sehen und aufrufen? Einzelwerte und Bereiche mit Komma getrennt, z. B. <code>2,3,8-99</code>; <code>*</code> = alle.
                Nur „Erlauben“: Was nicht genannt ist, ist gesperrt. Leer lassen = Vorgabe. Admins sehen immer alles; der Admin-Bereich selbst ist an das Admin-Flag gebunden.
                Die Modulschalter oben und die Sonderregeln einzelner Bereiche (Freigaben, Beitritte) gelten zusätzlich.
            </p>
            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_tabrechte" value="1">
                <table style="border-collapse:collapse;">
                    <tr><th style="text-align:left;padding:4px 10px;">Tab</th><th style="text-align:left;padding:4px 10px;">Erlaubte aktiv-Werte</th><th style="text-align:left;padding:4px 10px;">Vorgabe</th></tr>
                    <?php foreach (sv_tabrechte_tabs() as $tr_t => $tr_d): ?>
                    <tr>
                        <td style="padding:4px 10px;"><?= htmlspecialchars($tr_d[0]) ?></td>
                        <td style="padding:4px 10px;"><input type="text" name="tabrechte[<?= htmlspecialchars($tr_t) ?>]" value="<?= htmlspecialchars($tr_specs[$tr_t] === $tr_d[1] ? '' : $tr_specs[$tr_t]) ?>" placeholder="<?= htmlspecialchars($tr_d[1]) ?>" style="width:160px;padding:5px;"></td>
                        <td style="padding:4px 10px;color:#888;font-size:12px;"><?= htmlspecialchars($tr_d[1]) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <div style="margin-top:12px;"><button type="submit" class="btn-primary">Speichern</button></div>
            </form>
        </div>
    </div>

    <!-- RECHTE: Rechtekatalog und persönliche Flags -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🔑 Rechte (Katalog und persönliche Flags)
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            require_once __DIR__ . '/rechte_helper.php';
            $rc_specs = sv_rechte_specs($pdo);
            $rc_flags = sv_flag_katalog();
            $rc_alle = function_exists('get_all_members_unfiltered') ? get_all_members_unfiltered($pdo) : get_all_members($pdo);
            $rc_mit = array_filter($rc_alle, function ($m) use ($rc_flags) {
                foreach (array_keys($rc_flags) as $f) if (!empty($m['is_' . $f])) return true;
                return false;
            });
            ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Je Recht: wer darf es? Angaben mit Komma getrennt, nur „Erlauben“: Stufen wie <code>19</code> oder <code>8-99</code>, <code>*</code> = alle,
                Funktionen als <code>fn:FVo</code>, persönliche Flags <code>assistenz</code>, <code>kasse</code>, <code>pruefung</code>, <code>vertraulich</code>.
                Leer lassen = Vorgabe. Das Admin-Flag darf bei den meisten Rechten immer (nicht bei den Entscheidungsrechten).
            </p>
            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_rechte" value="1">
                <table style="border-collapse:collapse;">
                    <tr><th style="text-align:left;padding:4px 10px;">Recht</th><th style="text-align:left;padding:4px 10px;">Wer darf</th><th style="text-align:left;padding:4px 10px;">Vorgabe</th></tr>
                    <?php foreach (sv_rechte_katalog() as $rc_k => $rc_d): ?>
                    <tr>
                        <td style="padding:4px 10px;"><?= htmlspecialchars($rc_d[0]) ?><br><code style="font-size:11px;color:#888;"><?= htmlspecialchars($rc_k) ?></code></td>
                        <td style="padding:4px 10px;"><input type="text" name="rechte[<?= htmlspecialchars($rc_k) ?>]" value="<?= htmlspecialchars($rc_specs[$rc_k] === $rc_d[1] ? '' : $rc_specs[$rc_k]) ?>" placeholder="<?= htmlspecialchars($rc_d[1]) ?>" style="width:240px;padding:5px;"></td>
                        <td style="padding:4px 10px;color:#888;font-size:12px;"><?= htmlspecialchars($rc_d[1]) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <div style="margin-top:12px;"><button type="submit" class="btn-primary">Rechte speichern</button></div>
            </form>

            <h4 style="margin:22px 0 6px;">Persönliche Flags</h4>
            <p style="color:#555;font-size:13px;margin-bottom:10px;">
                Gelten nur für die Person, unabhängig von Stufe und Funktion. Solange nichts eingetragen ist, werden sie aus Funktion und Stufe abgeleitet
                (Assistenz: VA, SV, MB, Ka, Orga; Kasse: aktiv 2 oder Funktion Ka; Prüfung: aktiv 3 oder 17, Funktion FP). Admin- und Vertraulich-Flag stehen weiter in der Mitgliederverwaltung.
            </p>
            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_flags" value="1">
                <table style="border-collapse:collapse;">
                    <tr>
                        <th style="text-align:left;padding:4px 10px;">Person</th>
                        <?php foreach ($rc_flags as $rc_f => $rc_fd): ?><th style="padding:4px 10px;" title="<?= htmlspecialchars($rc_fd[1]) ?>"><?= htmlspecialchars($rc_fd[0]) ?></th><?php endforeach; ?>
                    </tr>
                    <?php foreach ($rc_mit as $rc_m): ?>
                    <tr>
                        <td style="padding:4px 10px;"><?= htmlspecialchars($rc_m['first_name'] . ' ' . $rc_m['last_name']) ?> <span style="color:#888;font-size:12px;">(<?= htmlspecialchars((string)($rc_m['membership_number'] ?? $rc_m['member_id'])) ?>, aktiv <?= (int)$rc_m['aktiv'] ?><?= !empty($rc_m['funktion']) ? ', ' . htmlspecialchars($rc_m['funktion']) : '' ?>)</span>
                            <input type="hidden" name="flag_person[]" value="<?= (int)$rc_m['member_id'] ?>"></td>
                        <?php foreach ($rc_flags as $rc_f => $rc_fd): ?>
                        <td style="text-align:center;padding:4px 10px;"><input type="checkbox" name="flag[<?= (int)$rc_m['member_id'] ?>][<?= $rc_f ?>]" value="1" <?= !empty($rc_m['is_' . $rc_f]) ? 'checked' : '' ?> style="width:auto;"></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <div style="margin-top:10px;">
                    <span style="font-size:13px;">Person hinzufügen (Name oder Mitgliedsnr.):</span>
                    <input type="text" name="flag_neu_person" style="width:200px;padding:5px;display:inline-block;">
                    <select name="flag_neu_flag" style="width:auto;display:inline-block;padding:5px;">
                        <?php foreach ($rc_flags as $rc_f => $rc_fd): ?><option value="<?= $rc_f ?>"><?= htmlspecialchars($rc_fd[0]) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div style="margin-top:12px;"><button type="submit" class="btn-primary">Flags speichern</button></div>
            </form>
        </div>
    </div>

    <!-- ÜBERSICHT: Vorgabe der Linkliste -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            🏠 Übersicht: Vorgabe der Linkliste
        </h3>
        <div class="admin-section-content collapsed">
            <?php require_once __DIR__ . '/uebersicht_helper.php'; ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Diese Links bekommt jeder User beim ersten Öffnen der Übersicht in seine eigene Linkliste kopiert. Danach kann er sie selbst ändern, löschen und ergänzen;
                spätere Änderungen hier betreffen nur User, die die Übersicht noch nie geöffnet haben. Eine Zeile je Link: <code>Titel | Adresse</code>; eine Zeile <code># Gruppenname</code> beginnt eine Gruppe (z. B. Dokumente, Webseiten)
                (Adresse: https://… oder eine interne Seite wie <code>?tab=dokumente</code>).
            </p>
            <form method="POST" action="?tab=admin_init" style="display:flex;flex-direction:column;gap:12px;max-width:700px;">
                <input type="hidden" name="save_link_vorgaben" value="1">
                <textarea name="link_vorgaben" rows="8" style="width:100%;padding:6px;font-family:monospace;"><?= htmlspecialchars(uebersicht_vorgaben_text($pdo)) ?></textarea>
                <div><button type="submit" class="btn-primary">Speichern</button></div>
            </form>
        </div>
    </div>

    <!-- MAILS: Standardfilter (Ein-/Ausschalten oben bei den Modulen) -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            ✉️ Mails (Einstellungen)
        </h3>
        <div class="admin-section-content collapsed">
            <?php require_once __DIR__ . '/mail_imap.php'; ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Ein- und ausgeschaltet wird die Funktion oben bei den Modulen („Mails“). Der Postfachserver steht in der config.php (MAIL_IMAP_HOST / MAIL_IMAP_PORT).
                Der Standardfilter blendet beim ersten Öffnen des Mail-Tabs und auf der Übersichtsseite Mails aus, in deren Absender oder Betreff einer der Begriffe vorkommt.
            </p>
            <form method="POST" action="?tab=admin_init" style="display:flex;flex-direction:column;gap:12px;max-width:560px;">
                <input type="hidden" name="save_mail_config" value="1">
                <label>Standardfilter (Begriffe mit Komma trennen; leer = kein Filter)<br>
                    <input type="text" name="mail_standardfilter" value="<?= htmlspecialchars(mail_standardfilter($pdo)) ?>" style="width:100%;padding:6px;">
                </label>
                <label style="display:flex;gap:8px;align-items:flex-start;">
                    <input type="checkbox" name="mail_demo" value="1"<?= mail_demo_aktiv($pdo) ? ' checked' : '' ?>>
                    <span>Demo-Postfach: zeigt Beispielmails statt eines echten Postfachs (für Vorführungen ohne Mailserver; kein Passwort nötig)</span>
                </label>
                <div><button type="submit" class="btn-primary">Speichern</button></div>
            </form>
        </div>
    </div>

    <!-- ZAHLUNGSFREIGABEN: Einstellungen (Ein-/Ausschalten oben bei den Modulen) -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            💶 Zahlungsfreigaben (Einstellungen)
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            require_once __DIR__ . '/freigaben_helper.php';
            $fg_cfg = freigaben_config($pdo);
            ?>
            <p style="color:#555;font-size:13px;margin-bottom:14px;">
                Ein- und ausgeschaltet wird die Funktion oben bei den Modulen („Zahlungsfreigaben“). Der automatische Datenimport ist eine eigene, vereinsspezifische Option (Datei freigaben_import.php, siehe docs/FREIGABEN.md). Die Zugangsdaten stehen in der config.php: <?= !function_exists('freigaben_import_moeglich') ? '<strong style="color:#c62828;">Importdatei fehlt</strong>' : (freigaben_import_moeglich() ? '<strong style="color:#2e7d32;">Schnittstelle eingerichtet</strong>' : '<strong style="color:#c62828;">Schnittstelle nicht eingerichtet</strong>') ?>.
            </p>
            <form method="POST" action="?tab=admin_init" style="display:flex;flex-direction:column;gap:12px;max-width:560px;">
                <input type="hidden" name="save_freigaben_config" value="1">
                <label>Betragsgrenze in Euro: darüber kommt zusätzlich der Finanzvorstand (Funktion FVo, sonst Vertreter FVv) als Freigebender dazu<br>
                    <input type="text" name="freigaben_schwelle" value="<?= htmlspecialchars((string)$fg_cfg['schwelle']) ?>" style="width:140px;padding:6px;">
                    <small style="color:#888;">Vorgabe: <?= (int)FG_SCHWELLE_VORGABE ?></small></label>
                <label><input type="checkbox" name="freigaben_import_aktiv" value="1"<?= $fg_cfg['import_aktiv'] === '1' ? ' checked' : '' ?><?= function_exists('freigaben_import_lauf') ? '' : ' disabled' ?>> Datenimport aus der externen Mitgliederdatenbank einschalten (täglich ab 4 Uhr; vereinsspezifisch)</label>
                <label>Offene Vorgänge: Vorgänge der letzten wie vieler Jahre zeigen (0 = auch den gesamten Altbestand)<br>
                    <input type="number" min="0" name="freigaben_offene_jahre" value="<?= (int)$fg_cfg['offene_jahre'] ?>" style="width:100px;padding:6px;">
                    <small style="color:#888;">Vorgabe: 2</small></label>
                <label>Verzeichnis der Belege (leer = SCANS_DIR aus der config.php: <code><?= htmlspecialchars(defined('SCANS_DIR') ? SCANS_DIR : 'nicht definiert') ?></code>). Absoluter Pfad oder relativ zum Programmverzeichnis, z. B. <code>../Scans</code> für das Altsystem<br>
                    <input type="text" name="freigaben_beleg_verzeichnis" value="<?= htmlspecialchars((string)$fg_cfg['beleg_verzeichnis']) ?>" style="width:100%;padding:6px;">
                    <?php $fg_bd = freigaben_beleg_dir($pdo); ?><small style="color:<?= ($fg_bd !== '' && is_dir($fg_bd) && is_writable($fg_bd)) ? '#2e7d32' : '#c62828' ?>;">Aktuell wirksam: <?= htmlspecialchars($fg_bd) ?> – <?= $fg_bd === '' ? 'nicht festgelegt' : (!is_dir($fg_bd) ? 'Verzeichnis existiert nicht' : (is_writable($fg_bd) ? 'vorhanden und beschreibbar' : 'vorhanden, aber nicht beschreibbar')) ?></small></label>
                <label>Mailadresse für den Bericht nach jedem Datenabruf (leer = kein Bericht)<br>
                    <input type="email" name="freigaben_import_mail" value="<?= htmlspecialchars($fg_cfg['import_mail']) ?>" style="width:100%;padding:6px;"></label>
                <div><button type="submit" class="btn-primary">Speichern</button></div>
            </form>
        </div>
    </div>

    <!-- DOKUMENTEN-TAB-KONFIGURATION -->
    <div class="admin-section">
        <h3 class="admin-section-header init-section-header" onclick="toggleSection(this)">
            📁 Dokumenten-Tab
        </h3>
        <div class="admin-section-content collapsed">
            <?php
            $dm_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_mode' LIMIT 1");
            $dm_current = $dm_stmt ? ($dm_stmt->fetchColumn() ?: 'internal') : 'internal';
            $du_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_external_url' LIMIT 1");
            $du_current = $du_stmt ? ($du_stmt->fetchColumn() ?: '') : '';
            $di_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_include_path' LIMIT 1");
            $di_current = $di_stmt ? ($di_stmt->fetchColumn() ?: '') : '';
            ?>
            <p style="color:#555;font-size:13px;margin-bottom:18px;">
                Der Dokumenten-Tab kann die interne Dateiverwaltung zeigen, als Link auf eine externe
                Dokumentensammlung dienen oder ein vereinsspezifisches PHP-Skript einbinden.
            </p>
            <form method="POST" action="?tab=admin_init">
                <input type="hidden" name="save_documents_config" value="1">

                <div style="display:flex;flex-direction:column;gap:14px;max-width:640px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                        <input type="radio" name="documents_mode" value="internal" style="margin-top:3px;"
                               <?= $dm_current === 'internal' ? 'checked' : '' ?>>
                        <span><strong>Interne Verwaltung</strong> – normaler Dokumenten-Tab
                            <br><small style="color:#888;">(erfordert <code>ENABLE_DOCUMENTS_TAB = true</code> in config.php)</small></span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                        <input type="radio" name="documents_mode" value="external" style="margin-top:3px;"
                               <?= $dm_current === 'external' ? 'checked' : '' ?>>
                        <span><strong>Externer Link (neues Fenster)</strong> – Tab öffnet direkt die eingetragene URL
                            <br><small style="color:#888;">z.&thinsp;B. Nextcloud, SharePoint, eigene Website</small></span>
                    </label>
                    <div style="margin-left:28px;">
                        <input type="url" name="documents_external_url"
                               value="<?= htmlspecialchars($du_current) ?>"
                               placeholder="https://cloud.example.com/Dokumente"
                               style="width:100%;padding:7px 11px;border:1px solid #ddd;border-radius:4px;font-size:13px;">
                    </div>

                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;">
                        <input type="radio" name="documents_mode" value="include" style="margin-top:3px;"
                               <?= $dm_current === 'include' ? 'checked' : '' ?>>
                        <span><strong>PHP-Skript einbinden</strong> – Tab führt ein eigenes PHP-Skript aus
                            <br><small style="color:#888;">Relativer Pfad zum Sitzungsverwaltungs-Verzeichnis oder absoluter Pfad</small></span>
                    </label>
                    <div style="margin-left:28px;">
                        <input type="text" name="documents_include_path"
                               value="<?= htmlspecialchars($di_current) ?>"
                               placeholder="tab_documents_custom.php"
                               style="width:100%;padding:7px 11px;border:1px solid #ddd;border-radius:4px;font-size:13px;font-family:monospace;">
                    </div>
                </div>

                <div style="margin-top:20px;">
                    <button type="submit" class="btn-primary">Einstellung speichern</button>
                </div>
            </form>
        </div>
    </div>

    <?php require __DIR__ . '/admin_kritische_bereiche.php'; ?>

    <!-- PLATZHALTER FÜR WEITERE BEREICHE -->
    <!-- Hier werden später weitere Konfigurationsbereiche hinzugefügt:
         - Workflow-Status (A, B, VS, X, Z) - NICHT konfigurierbar
         - etc.
    -->

<?php endif; ?>
