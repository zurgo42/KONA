<?php
/**
 * sso_direct.php - Entry-Point für SSOdirekt-Modus
 *
 * Eigenständige Seite mit:
 * - SSO-Integration via Session
 * - Custom Styling (anpassbar an Vereins-Design)
 * - Abmelden beendet die Sitzung vollständig (KONA ersetzt das VTool, es gibt keinen Rückweg dorthin mehr)
 * - Konfigurierbarer Footer
 *
 * ARCHITEKTUR:
 * - Setzt nur DISPLAY_MODE_OVERRIDE und startet Session
 * - Delegiert ALLES andere an index.php
 * - index.php übernimmt: Configs, Auth, Members-Array, UI
 */

// Session-Konfiguration laden (zentral aus session_config.php)
require_once 'session_config.php';

// Session starten
session_start();

// DISPLAY_MODE auf SSOdirekt setzen (MUSS VOR include index.php definiert werden)
// Wird von index.php beim Rendern der UI verwendet
define('DISPLAY_MODE_OVERRIDE', 'SSOdirekt');

// Direktlink-Support: meeting_id aus URL übernehmen
// Wenn meeting_id als GET-Parameter übergeben wird, direkt zu dieser Sitzung navigieren
if (isset($_GET['meeting_id']) && is_numeric($_GET['meeting_id'])) {
    $_GET['tab'] = 'agenda';  // Zur Agenda-Ansicht wechseln
}

// vtool-Kompatibilität: URL-Format "sso_direct.php?index.php?tab=X" normalisieren
// vtool baut manchmal sso_direct.php?index.php?tab=X statt sso_direct.php?index.php&tab=X
// PHP parst dann "index.php?tab=X" als einzelnen Key – wir extrahieren die Params manuell.
foreach (array_keys($_GET) as $raw_key) {
    $q = strpos($raw_key, '?');
    if ($q !== false) {
        parse_str(substr($raw_key, $q + 1), $extra_params);
        foreach ($extra_params as $k => $v) {
            if (!isset($_GET[$k])) {
                $_GET[$k] = $v;
            }
        }
        unset($_GET[$raw_key]);
    }
}

// Das war's! index.php übernimmt jetzt:
// 1. Laden aller Configs (config.php, config_adapter.php, etc.)
// 2. Initialisierung des globalen Members-Arrays
// 3. SSO-Authentifizierung via get_sso_membership_number()
// 4. Laden des $current_user
// 5. HTML-Ausgabe mit SSOdirekt-Styling

include __DIR__ . '/index.php';
?>
