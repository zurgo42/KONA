<?php
/**
 * index.php - Hauptdatei von KONA (Sitzungsverwaltung)
 *
 * Diese Datei ist der zentrale Einstiegspunkt der Anwendung und koordiniert:
 * - Login/Logout-Verwaltung
 * - Session-Handling
 * - Routing zwischen verschiedenen Tabs
 * - Einbindung der Processing- und Presentation-Dateien
 *
 * Letzte Aktualisierung: 28.10.2025 MEZ
 */

// Fehleranzeige aktivieren (Debug-Modus)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Session-Konfiguration laden (VOR session_start!)
require_once 'session_config.php';

// Session starten
// Prüfen ob Session bereits gestartet wurde (z.B. durch sso_direct.php)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Konfiguration laden
require_once 'config.php';                    // Datenbankverbindung und Konstanten

// Testhilfe SSO_MNR_UMSETZUNG (config.php): vom SSO übergebene MNr durch eine andere ersetzen (z. B. um die Kasse zu testen).
// Die echte MNr wurde in session_config.php aus der echten Sitzung gelesen; hier arbeitet eine eigene Test-Sitzung.
// Muss VOR config_adapter.php geschehen, weil der Adapter den User schon anhand der MNr einloggen kann.
if (defined('SSO_MNR_UMSETZUNG') && is_array(SSO_MNR_UMSETZUNG)) {
    $sv_echt = (string)($GLOBALS['sv_sso_mnr_echt'] ?? '');
    if ($sv_echt === '') $sv_echt = (string)($_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? '');   // SSO über HTTP-Authentifizierung
    if ($sv_echt !== '' && isset(SSO_MNR_UMSETZUNG[$sv_echt])) {
        $sv_ziel = (string)SSO_MNR_UMSETZUNG[$sv_echt];
        if (($_SESSION['sso_mnr_ziel'] ?? null) !== $sv_ziel) {   // neues oder geändertes Ziel: neu einloggen
            unset($_SESSION['member_id'], $_SESSION['role'], $_SESSION['current_user']);
        }
        $_SESSION['sso_mnr_ziel'] = $sv_ziel;
        $_SESSION['MNr'] = $sv_ziel;
        if (isset($MNr)) $MNr = $sv_ziel;
        // SSO über HTTP-Authentifizierung: auch dort die Ziel-MNr liefern
        foreach (['REMOTE_USER', 'PHP_AUTH_USER', 'REDIRECT_REMOTE_USER'] as $sv_k) if (isset($_SERVER[$sv_k])) $_SERVER[$sv_k] = $sv_ziel;
    } elseif ($sv_echt === '') {   // keine echte Anmeldung vorhanden: Test-Sitzung leeren
        unset($_SESSION['member_id'], $_SESSION['role'], $_SESSION['current_user'], $_SESSION['MNr'], $_SESSION['sso_mnr_ziel']);
    }
}
// Diagnose der Umsetzung: index.php?sso_debug=1 bzw. sso_direct.php?sso_debug=1 (nur wenn SSO_MNR_UMSETZUNG gesetzt ist)
if (defined('SSO_MNR_UMSETZUNG') && isset($_GET['sso_debug']) && $_GET['sso_debug'] !== '2') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "Aufgerufene Datei: " . basename($_SERVER['SCRIPT_NAME']) . "\n";
    echo "Sitzungsname hier: " . session_name() . "\n";
    echo "Schlüssel der echten Sitzung: " . implode(', ', $GLOBALS['sv_sso_echt_keys'] ?? ['(nicht gelesen)']) . "\n";
    echo "Echte MNr (\$_SESSION['MNr'] der echten Sitzung): " . var_export($GLOBALS['sv_sso_mnr_echt'] ?? null, true) . "\n";
    echo "Umsetzungstabelle (nur Schlüssel): " . implode(', ', array_keys(SSO_MNR_UMSETZUNG)) . "\n";
    echo "Ziel-MNr in der Test-Sitzung: " . var_export($_SESSION['sso_mnr_ziel'] ?? null, true) . "\n";
    echo "MNr in der Test-Sitzung: " . var_export($_SESSION['MNr'] ?? null, true) . "\n";
    echo "member_id in der Test-Sitzung: " . var_export($_SESSION['member_id'] ?? null, true) . "\n";
    echo "REMOTE_USER/PHP_AUTH_USER: " . var_export($_SERVER['REMOTE_USER'] ?? $_SERVER['PHP_AUTH_USER'] ?? null, true) . "\n";
    exit;
}
require_once 'branding.php';                  // Anwendungsname (KONA)
require_once 'config_adapter.php';            // Konfiguration für Mitgliederquelle
require_once 'member_functions.php';          // Prozedurale Wrapper-Funktionen für Mitglieder
require_once 'functions.php';                 // Wiederverwendbare Funktionen
if (defined('SSO_MNR_UMSETZUNG') && ($_GET['sso_debug'] ?? '') === '2') {   // Diagnose 2: wer ist tatsächlich eingeloggt?
    header('Content-Type: text/plain; charset=utf-8');
    $sv_u = isset($_SESSION['member_id']) ? get_member_by_id($pdo, $_SESSION['member_id']) : null;
    echo "member_id: " . var_export($_SESSION['member_id'] ?? null, true) . "\n";
    echo "Eingeloggt als: " . ($sv_u ? ($sv_u['first_name'] ?? '') . ' ' . ($sv_u['last_name'] ?? '') . ', MNr ' . ($sv_u['membership_number'] ?? '?') . ', aktiv ' . ($sv_u['aktiv'] ?? '?') . ', Funktion ' . var_export($sv_u['funktion'] ?? null, true) : '(niemand)') . "\n";
    echo "get_sso_membership_number(): " . var_export(function_exists('get_sso_membership_number') ? get_sso_membership_number() : 'fehlt', true) . "\n";
    exit;
}
require_once 'module_config.php';             // Modulschalter (Bereiche ein-/ausschalten)
require_once 'antragstypen_helper.php'; // Antragstypen-Konfiguration
require_once 'voting_helper.php';    // Abstimmungsregeln
require_once 'protokoll_helper.php';          // Aktions-Protokollierung

// ============================================
// GLOBALES MEMBERS-ARRAY (für SSO und Standard-Modus)
// ============================================
// Alle Mitglieder EINMAL laden und als assoziatives Array bereitstellen
// Verhindert wiederholte DB-Queries und ermöglicht schnellen Zugriff nach member_id
$GLOBALS['all_members'] = get_all_members($pdo);
$GLOBALS['members_by_id'] = [];
foreach ($GLOBALS['all_members'] as $member) {
    $GLOBALS['members_by_id'][$member['member_id']] = $member;
}

// ============================================
// ANTRAGSTYPEN-KONFIGURATION
// ============================================
// Einmal laden und global verfügbar machen
$GLOBALS['bart_config'] = lade_antragstypen_config($pdo);

// ============================================
// ABSTIMMUNGSREGELN-KONFIGURATION
// ============================================
$GLOBALS['voting_config'] = lade_voting_config($pdo);

/**
 * Hilfsfunktion: Holt Member-Daten nach ID aus dem globalen Array
 * @param int $member_id
 * @return array|null Member-Daten oder null wenn nicht gefunden
 *
 * HINWEIS: Diese Funktion existiert nur in index.php Kontext!
 * In anderen Kontexten (process_*, module_*) wird get_member_name($pdo, $id) aus module_helpers.php verwendet.
 */
function get_member_from_cache($member_id) {
    if (!$member_id) return null;
    return $GLOBALS['members_by_id'][$member_id] ?? null;
}

// ============================================
// LOGOUT-VERARBEITUNG
// ============================================
// Wenn der Logout-Link geklickt wurde (?logout=1), wird die Sitzung vollständig beendet: Sitzungsdaten, Sitzungs-Cookie,
// gespeicherte Postfach-Zugangsdaten (verschlüsselt, mit Cookie) – damit der Browser danach keine Anmeldung mehr mitbringt.
if (isset($_GET['logout'])) {
    try {   // verschlüsselte Postfach-Zugangsdaten in der Datenbank löschen, Schlüssel-Cookie entfernen
        if (is_file(__DIR__ . '/mail_imap.php') && isset($pdo)) { $GLOBALS['pdo'] = $pdo; require_once __DIR__ . '/mail_imap.php'; mail_pw_vergessen(); }
    } catch (Throwable $e) { /* Logout trotzdem durchführen */ }
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $sp = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 86400, 'path' => $sp['path'] ?: '/', 'domain' => $sp['domain'], 'secure' => !empty($sp['secure']), 'httponly' => true, 'samesite' => 'Lax']);
        }
        session_destroy();
    }
    foreach (['kona_mk', 'KONA_TEST'] as $ck) if (isset($_COOKIE[$ck])) setcookie($ck, '', ['expires' => 1, 'path' => '/']);
    header('Cache-Control: no-store, no-cache, must-revalidate');
    // Wohin danach? Optional KONA_LOGOUT_URL (config.php), sonst im SSO-Betrieb eine "Abgemeldet"-Seite, sonst die Anmeldeseite
    if (defined('KONA_LOGOUT_URL') && trim((string)KONA_LOGOUT_URL) !== '') header('Location: ' . trim((string)KONA_LOGOUT_URL));
    elseif (defined('REQUIRE_LOGIN') && !REQUIRE_LOGIN) header('Location: index.php?abgemeldet=1');
    else header('Location: index.php');
    exit;
}

// "Abgemeldet"-Seite (SSO-Betrieb): ohne Sitzung wird hier bewusst nicht erneut angemeldet
if (isset($_GET['abgemeldet']) && empty($_SESSION['member_id'])) {
    header('Cache-Control: no-store');
    ?><!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Abgemeldet</title>
    <style>body{font-family:-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:#f5f7fa;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}
    .b{background:#fff;padding:36px 44px;border-radius:12px;box-shadow:0 4px 18px rgba(0,0,0,.12);text-align:center;max-width:460px}h1{margin:0 0 10px;font-size:22px}p{color:#555;line-height:1.5}
    a.btn{display:inline-block;margin-top:10px;padding:9px 22px;background:#1976d2;color:#fff;border-radius:6px;text-decoration:none}</style></head><body><div class="b">
    <div style="font-size:42px;">👋</div><h1>Du bist abgemeldet</h1>
    <p>Deine Sitzung ist beendet. Auch die gespeicherten Postfach-Zugangsdaten wurden gelöscht. Du kannst dieses Fenster jetzt schließen.</p>
    <a class="btn" href="index.php">Erneut anmelden</a></div></body></html><?php
    exit;
}

// ============================================
// LOGIN-VERARBEITUNG
// ============================================
// Prüfen ob Login-Formular abgeschickt wurde
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    // Eingaben bereinigen
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    
    // Authentifizierung über Wrapper-Funktion
    // Funktioniert mit members ODER berechtigte Tabelle (siehe config_adapter.php)
    $user = authenticate_member($pdo, $email, $password);

    // Bei erfolgreichem Login
    if ($user) {
        // Session-Variablen setzen
        $_SESSION['member_id'] = $user['member_id'];
        $_SESSION['role'] = $user['role'];

        // Zur Hauptseite weiterleiten
        header('Location: index.php');
        exit;
    } else {
        $login_error = "Ungültige Anmeldedaten";
    }
}

// ============================================
// HILFSFUNKTION: Zugriffsverweigerungs-Seite
// ============================================
/**
 * Zeigt eine dezente Fehlerseite mit Zurück-Link an
 *
 * @param string $title Hauptüberschrift
 * @param string $message Beschreibung des Problems
 * @param string $details Optionale technische Details
 */
function show_access_denied_page($title, $message, $details = '') {
    global $SSO_DIRECT_CONFIG;

    // Anmelde-Adresse (optional): KONA_LOGOUT_URL aus config.php; ohne Angabe nur ein Neu-laden-Knopf (das VTool gibt es nicht mehr)
    $back_url = defined('KONA_LOGOUT_URL') && trim((string)KONA_LOGOUT_URL) !== '' ? trim((string)KONA_LOGOUT_URL) : 'index.php';
    $back_text = $back_url === 'index.php' ? 'Erneut versuchen' : 'Zur Anmeldung';

    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Zugriff verweigert - KONA</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .error-container {
                background: white;
                border-radius: 12px;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
                max-width: 500px;
                width: 100%;
                padding: 40px;
                text-align: center;
            }
            .error-icon {
                font-size: 64px;
                margin-bottom: 20px;
            }
            h1 {
                color: #333;
                font-size: 24px;
                margin-bottom: 16px;
                font-weight: 600;
            }
            .error-message {
                color: #666;
                font-size: 16px;
                line-height: 1.6;
                margin-bottom: 24px;
            }
            .error-details {
                background: #f5f5f5;
                border-left: 4px solid #ffc107;
                padding: 12px 16px;
                margin-bottom: 32px;
                border-radius: 4px;
                font-size: 13px;
                color: #666;
                text-align: left;
            }
            .back-button {
                display: inline-block;
                background: #667eea;
                color: white;
                padding: 14px 32px;
                border-radius: 8px;
                text-decoration: none;
                font-weight: 600;
                font-size: 16px;
                transition: all 0.3s ease;
                box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
            }
            .back-button:hover {
                background: #5568d3;
                transform: translateY(-2px);
                box-shadow: 0 6px 20px rgba(102, 126, 234, 0.6);
            }
            .footer-note {
                margin-top: 24px;
                font-size: 13px;
                color: #999;
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-icon">🔒</div>
            <h1><?php echo htmlspecialchars($title); ?></h1>
            <div class="error-message">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <?php if ($details): ?>
                <div class="error-details">
                    ℹ️ <?php echo htmlspecialchars($details); ?>
                </div>
            <?php endif; ?>
            <a href="<?php echo htmlspecialchars($back_url); ?>" class="back-button" target="_top">
                ← <?php echo htmlspecialchars($back_text); ?>
            </a>
            <div class="footer-note">
                Bei Problemen wende dich bitte an den Support
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ============================================
// SSO-MODUS (Single Sign-On) - Automatischer Login
// ============================================
// Wenn SSO aktiv ist (REQUIRE_LOGIN = false) und noch keine Session existiert
if (!REQUIRE_LOGIN && !isset($_SESSION['member_id'])) {
    // Mitgliedsnummer aus konfigurierter Quelle holen
    $sso_mnr = get_sso_membership_number();

    if ($sso_mnr) {
        // Mitglied über Mitgliedsnummer laden
        $sso_user = get_member_by_membership_number($pdo, $sso_mnr);

        if ($sso_user) {
            // Automatisch einloggen
            $_SESSION['member_id'] = $sso_user['member_id'];
            $_SESSION['role'] = $sso_user['role'];
            $_SESSION['MNr'] = $sso_mnr;  // Für config_adapter.php - damit API-Calls den richtigen Adapter verwenden

            // Zur ursprünglichen URL weiterleiten (erhält meeting_id und andere Parameter)
            header('Location: ' . $_SERVER['REQUEST_URI']);
            exit;
        } else {
            // Mitglied nicht gefunden - Prüfen ob DB leer ist (nach Reset)
            $stmt = $pdo->query("SELECT COUNT(*) FROM svmembers");
            $member_count = $stmt->fetchColumn();

            if ($member_count == 0) {
                // Datenbank ist leer - Ersten User als Admin anlegen
                // Versuche Daten vom Adapter zu holen
                $member_data = get_member_data_from_adapter($sso_mnr);

                if ($member_data) {
                    // Mit Adapter-Daten anlegen
                    $stmt = $pdo->prepare("
                        INSERT INTO svmembers (
                            membership_number, first_name, last_name, email, phone,
                            role, status, joined_date, created_at
                        ) VALUES (?, ?, ?, ?, ?, 'gf', 'active', NOW(), NOW())
                    ");
                    $stmt->execute([
                        $sso_mnr,
                        $member_data['first_name'] ?? 'Admin',
                        $member_data['last_name'] ?? 'User',
                        $member_data['email'] ?? '',
                        $member_data['phone'] ?? ''
                    ]);
                } else {
                    // Ohne Adapter-Daten - Platzhalter anlegen
                    $stmt = $pdo->prepare("
                        INSERT INTO svmembers (
                            membership_number, first_name, last_name, email,
                            role, status, joined_date, created_at
                        ) VALUES (?, 'Admin', 'User', '', 'gf', 'active', NOW(), NOW())
                    ");
                    $stmt->execute([$sso_mnr]);
                }

                // Neu angelegten User laden und einloggen
                $sso_user = get_member_by_membership_number($pdo, $sso_mnr);
                $_SESSION['member_id'] = $sso_user['member_id'];
                $_SESSION['role'] = $sso_user['role'];
                $_SESSION['MNr'] = $sso_mnr;

                // Zur ursprünglichen URL weiterleiten mit Hinweis (erhält meeting_id und andere Parameter)
                $_SESSION['success'] = 'Erste Anmeldung nach DB-Reset: Admin-Account wurde automatisch angelegt.';
                header('Location: ' . $_SERVER['REQUEST_URI']);
                exit;
            } else {
                // DB ist nicht leer, aber User nicht gefunden
                show_access_denied_page(
                    'Mitgliedsnummer nicht gefunden',
                    'Deine Mitgliedsnummer wurde nicht in der Datenbank gefunden oder ist nicht aktiv.',
                    'MNr: ' . htmlspecialchars($sso_mnr)
                );
            }
        }
    } else {
        // SSO-Session abgelaufen oder keine MNr verfügbar
        show_access_denied_page(
            'Anmeldung abgelaufen',
            'Deine Sitzung ist abgelaufen. Bitte melde dich erneut an.',
            ''
        );
    }
}

// ============================================
// LOGIN-FORMULAR ANZEIGEN (falls nicht eingeloggt)
// ============================================
// Nur wenn normaler Login-Modus aktiv ist
if (REQUIRE_LOGIN && !isset($_SESSION['member_id'])) {
    // Im Demo-Modus: Zur Welcome-Seite umleiten (außer bei Login-Versuchen)
    if (defined('DEMO_MODE_ENABLED') && DEMO_MODE_ENABLED && !isset($login_error)) {
        header('Location: welcome.php');
        exit;
    }

    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - KONA</title>
        <link rel="stylesheet" href="style.css?v=<?php echo @filemtime(__DIR__ . '/style.css') ?: time(); ?>">
    </head>
    <body>
        <div class="login-container">
            <div class="login-box">
                <h1>🏛️ <?php echo SV_APP_NAME; ?></h1>
                <p style="text-align:center;color:#666;margin:-8px 0 16px;"><?php echo SV_APP_TAG; ?></p>

                <?php if (isset($login_error)): ?>
                    <div class="error-message"><?php echo $login_error; ?></div>
                    <p style="text-align: center; margin-top: 15px;">
                        <a href="welcome.php" style="color: #667eea; text-decoration: none;">← Zurück zur Startseite</a>
                    </p>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="form-group">
                        <label>E-Mail:</label>
                        <input type="email" name="email" required autofocus>
                    </div>

                    <div class="form-group">
                        <label>Passwort:</label>
                        <input type="password" name="password" required>
                    </div>

                    <button type="submit" name="login">Anmelden</button>
                </form>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit; // Skript hier beenden - nichts weiteres ausführen
}

// ============================================
// AB HIER: NUR NOCH FÜR EINGELOGGTE BENUTZER
// ============================================

// Aktuellen Benutzer aus Datenbank laden
// Nutzt Wrapper-Funktion (funktioniert mit members ODER berechtigte)
$current_user = get_member_by_id($pdo, $_SESSION['member_id']);

// Sicherheitscheck: Wenn User nicht gefunden wurde, Session beenden
if (!$current_user) {
    // Session ist ungültig (z.B. nach DB-Reset oder gelöschter User)
    session_destroy();

    // Wenn SSO-Modus, neu versuchen
    if (!REQUIRE_LOGIN) {
        header('Location: index.php');
        exit;
    }

    // Sonst zum Login
    session_start();
    $_SESSION['error'] = 'Deine Session ist abgelaufen. Bitte melde dich erneut an.';
    header('Location: login.php');
    exit;
}

// ============================================
// DEMO-MODUS: DYNAMISCHE DATUMSANPASSUNG
// (VOR dem Pseudo-Cron: der Erinnerungs-Antrag steht am Abstimmungs-Stichtag,
// pseudo_cron.php würde ihn nach Mitternacht sonst vor der Tagesaktualisierung auswerten)
// ============================================
if (defined('DEMO_MODE_ENABLED') && DEMO_MODE_ENABLED) {
    require_once 'tools/update_demo_dates.php';
    update_demo_meeting_dates($pdo);
}

// Pseudo-Cron: Meeting-Erinnerungen im Hintergrund prüfen
// Läuft max. 1x pro Minute bei Seitenaufrufen (nur für eingeloggte User)
try {
    @include_once 'pseudo_cron.php';
} catch (Exception $e) {
    // Fehler stillschweigend ignorieren - Pseudo-Cron ist optional
    error_log("Pseudo-Cron Error: " . $e->getMessage());
}

// Aktiven Tab aus URL ermitteln (Standard: 'meetings')
$active_tab = $_GET['tab'] ?? (sv_module_enabled($pdo, 'uebersicht') ? 'uebersicht' : 'meetings');   // Startseite: Übersicht

// Ausgeschaltete Bereiche nicht anzeigen und nicht verarbeiten
$sv_tab_modul = sv_modul_tab_zuordnung();
if (isset($sv_tab_modul[$active_tab]) && !sv_module_enabled($pdo, $sv_tab_modul[$active_tab])) {
    header('Location: index.php');
    exit;
}

// Tab-Rechte nach aktiv (Admin-Bereich: Tab-Rechte): gesperrte Tabs weder anzeigen noch verarbeiten
require_once __DIR__ . '/tabrechte_helper.php';
if (!sv_tab_erlaubt($pdo, $current_user, $active_tab)) {
    $sv_ersatz = sv_tab_erster_erlaubter($pdo, $current_user);
    if ($sv_ersatz !== null && $sv_ersatz !== $active_tab) {
        header('Location: index.php?tab=' . $sv_ersatz);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        if (sv_ist_ehemalig($current_user)) {
            echo '<div style="font-family:sans-serif;max-width:560px;margin:60px auto;">' . sv_ehemalig_hinweis_html() . '<p><a href="index.php?logout=1">Abmelden</a></p></div>';
        } else {
            echo '<p style="font-family:sans-serif;padding:30px;">🔒 Für diesen Bereich liegt keine Berechtigung vor.</p>';
        }
    }
    exit;
}

// Meeting-ID aus URL holen (falls vorhanden)
$current_meeting_id = isset($_GET['meeting_id']) ? intval($_GET['meeting_id']) : null;

// ============================================
// REDIRECT: PROPOSALS TAB
// ============================================
// Anträge & Beschlüsse werden nun direkt in index.php eingebunden (tab_proposals.php)
// Redirect deaktiviert für einheitliche Darstellung
/*
if ($active_tab === 'proposals') {
    header('Location: antragsliste.php');
    exit;
}
*/

// ============================================
// PROCESS-DATEIEN EINBINDEN
// Diese Dateien verarbeiten POST-Requests und führen Datenbankoperationen aus
// Sie werden VOR der HTML-Ausgabe eingebunden
// ============================================

// PROCESS SITZUNGEN
// Wird nur bei POST-Requests auf dem Sitzungen-Tab ausgeführt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $active_tab === 'meetings') {
    require_once 'process_meetings.php';
}

// PROCESS BEITRITTE (Beitritte spezieller Mitglieder): Formulare, danach Weiterleitung
if ($active_tab === 'beitritte' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'process_beitritte.php';
}

// PROCESS FREIGABEN (Zahlungsfreigaben): Formulare, danach Weiterleitung
if ($active_tab === 'freigaben' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'process_freigaben.php';
}

// PROCESS PROJEKTBEWERTUNG (temporäres Feature)
if ($active_tab === 'projekte' && ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['csv']))) {
    require_once 'process_projektbewertung.php';
}

// PROCESS ABSENCES
// Wird bei POST-Requests auf dem Sitzungen-Tab oder Vertretung-Tab für Abwesenheiten ausgeführt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($active_tab === 'meetings' || $active_tab === 'vertretung' || $active_tab === 'admin')) {
    require_once 'process_absences.php';
}

// PROCESS AGENDA
// Wird geladen wenn eine Meeting-ID vorhanden ist und der Agenda-Tab aktiv ist
// WICHTIG: Wird auch bei GET-Requests geladen, da es Status-Updates verarbeitet
if ($current_meeting_id && isset($_GET['tab']) && $_GET['tab'] === 'agenda') {

    // Zuerst Meeting-Details laden
    $meeting = get_meeting_details($pdo, $current_meeting_id);

    // process_agenda.php einbinden (verarbeitet Formular-Aktionen)
    require_once 'module_helpers.php';
	require_once 'process_agenda.php';

    // WICHTIG: Meeting nach process_agenda NEU laden
    // Der Status könnte durch process_agenda.php geändert worden sein
    $meeting = get_meeting_details($pdo, $current_meeting_id);
}

// PROCESS TODOS
// Wird bei POST-Requests auf dem ToDo-Tab ausgeführt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $active_tab === 'todos') {
    require_once 'process_todos.php';
}

// PROCESS ADMIN
// Wird für Admin-Tab und Admin-Init-Tab geladen
// WICHTIG: Muss VOR HTML-Output geladen werden wegen header() Redirects
if ($active_tab === 'admin' || $active_tab === 'admin_init') {
    require_once 'admin_nav.php';
    sv_admin_post_merken();
    require_once 'process_admin.php';
}

// ============================================
// DISPLAY-MODUS ERKENNUNG
// ============================================
// Welcher Display-Modus ist aktiv?
$display_mode = defined('DISPLAY_MODE_OVERRIDE') ? DISPLAY_MODE_OVERRIDE : (defined('DISPLAY_MODE') ? DISPLAY_MODE : 'standalone');

// SSOdirekt-Config laden falls benötigt
if ($display_mode === 'SSOdirekt' && isset($SSO_DIRECT_CONFIG)) {
    $sso_config = $SSO_DIRECT_CONFIG;
} else {
    $sso_config = null;
}

// Modul Mails: Passwort-Formular vor jeder Ausgabe verarbeiten (setzt ein Cookie, leitet danach weiter)
$ue_post_fehler = '';
if (($_GET['tab'] ?? '') === 'uebersicht' && $_SERVER['REQUEST_METHOD'] === 'POST' && sv_module_enabled($pdo, 'uebersicht')) {
    require_once __DIR__ . '/uebersicht_helper.php';
    $ue_post_fehler = uebersicht_post_verarbeiten($pdo, $current_user);
}
if (($_GET['tab'] ?? '') === 'vcard' && isset($_GET['qr'])) {   // QR-Bild serverseitig mit phpqrcode (Ausweichlösung, falls qrcode.js im Browser nicht läuft)
    $qr_text = (string)$_GET['qr'];
    $qr_lib = '';
    foreach (['/../phpqrcode/qrlib.php', '/../phpqrcode.php', '/../qrlib.php', '/../phpqrcode/phpqrcode.php', '/../lib/phpqrcode/qrlib.php', '/../libs/phpqrcode/qrlib.php'] as $qr_c) {
        if (is_file(__DIR__ . $qr_c)) { $qr_lib = __DIR__ . $qr_c; break; }
    }
    if ($qr_lib === '' || $qr_text === '' || strlen($qr_text) > 1500) { http_response_code(404); exit; }
    while (ob_get_level() > 0) ob_end_clean();
    require_once $qr_lib;
    header('Content-Type: image/png');
    header('Cache-Control: no-store');
    QRcode::png($qr_text, false, defined('QR_ECLEVEL_M') ? QR_ECLEVEL_M : 1, 4, 2);
    exit;
}
if (($_GET['tab'] ?? '') === 'vcard' && $_SERVER['REQUEST_METHOD'] === 'POST') {   // Visitenkarte: eigene Angaben speichern
    require_once __DIR__ . '/vcard_helper.php';
    vcard_post($pdo, $current_user);
}
if (($_GET['tab'] ?? '') === 'datenauskunft' && isset($_GET['download'])) {   // Datei-Download der Datenauskunft: vor jeder Ausgabe
    require_once __DIR__ . '/datenauskunft_helper.php';
    da_download($pdo, $current_user);
}
$mail_post_fehler = '';
if (($_GET['tab'] ?? '') === 'mail' && $_SERVER['REQUEST_METHOD'] === 'POST' && sv_module_enabled($pdo, 'mail')) {
    require_once __DIR__ . '/mail_imap.php';
    $mail_post_fehler = mail_post_verarbeiten($current_user, $pdo);
}

// ============================================
// DARK MODE: Serverseitige Erkennung (verhindert Flash)
// ============================================
// Dark Mode Cookie auslesen - Cookie wird von JavaScript gesetzt
// FALLBACK: Wenn kein Cookie existiert, aus localStorage lesen (client-side)
$dark_mode_enabled = isset($_COOKIE['darkMode']) && $_COOKIE['darkMode'] === 'enabled';

// Wenn kein Cookie, aber localStorage vorhanden sein könnte: Client-seitiges Script
$check_localstorage = !isset($_COOKIE['darkMode']);

// ============================================
// HTML-AUSGABE BEGINNT HIER
// ============================================
?>
<!DOCTYPE html>
<html lang="de" <?php echo $dark_mode_enabled ? 'class="dark-mode"' : ''; ?> id="root-html">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $sso_config ? $sso_config['page_title'] : SV_APP_NAME . ' – ' . SV_APP_TAG; ?></title>

    <!-- KRITISCH: Dark Mode Flash Prevention - MUSS VOR allem anderen kommen! -->

    <!-- Schritt 1: Sofortiges inline CSS (greift bevor irgendwas geladen wird) -->
    <script>
        // SEHR WICHTIG: Vor CSS! Setzt dark-mode Klasse auf body wenn nötig
        (function() {
            const hasCookie = document.cookie.split(';').some(c => c.trim().startsWith('darkMode='));
            if (!hasCookie) {
                const savedDarkMode = localStorage.getItem('darkMode');
                if (savedDarkMode === 'enabled') {
                    // Setze auf <body> weil style.css body.dark-mode verwendet!
                    document.documentElement.className = 'dark-mode';
                    document.body.className = 'dark-mode';
                    // Cookie für nächstes Mal
                    document.cookie = 'darkMode=enabled;path=/;max-age=31536000';
                }
            } else if (document.cookie.includes('darkMode=enabled')) {
                // Cookie vorhanden, Klasse auch auf body setzen
                document.body.className = 'dark-mode';
            }
        })();
    </script>
    <style id="dark-mode-flash-prevention">
        /* Inline CSS für SOFORTIGE Dark Mode Anwendung - verhindert Flash */
        html.dark-mode,
        html.dark-mode body,
        body.dark-mode {
            background-color: #1a1a1a !important;
            color: #e0e0e0 !important;
        }

        /* Navigation und Tabs sofort dunkel machen - SPEZIFISCH */
        html.dark-mode nav,
        html.dark-mode .navigation,
        html.dark-mode .navigation a,
        html.dark-mode .nav-tabs,
        html.dark-mode .nav-link,
        html.dark-mode .tab-content,
        body.dark-mode nav,
        body.dark-mode .navigation,
        body.dark-mode .navigation a,
        body.dark-mode .nav-tabs,
        body.dark-mode .nav-link,
        body.dark-mode .tab-content {
            background-color: #1a1a1a !important;
            color: #e0e0e0 !important;
            border-color: #444 !important;
        }

        /* Navigation Links aktiv/hover States */
        html.dark-mode .navigation a.active,
        html.dark-mode .navigation a:hover,
        body.dark-mode .navigation a.active,
        body.dark-mode .navigation a:hover {
            background-color: #2d2d2d !important;
            color: #ffffff !important;
        }

        /* Buttons sofort dunkel machen - ALLE Varianten */
        html.dark-mode button,
        html.dark-mode .btn,
        html.dark-mode .btn-primary,
        html.dark-mode .btn-secondary,
        html.dark-mode .btn-danger,
        html.dark-mode input[type="button"],
        html.dark-mode input[type="submit"],
        html.dark-mode .accordion-button,
        body.dark-mode button,
        body.dark-mode .btn,
        body.dark-mode .btn-primary,
        body.dark-mode .btn-secondary,
        body.dark-mode .btn-danger,
        body.dark-mode input[type="button"],
        body.dark-mode input[type="submit"],
        body.dark-mode .accordion-button {
            background-color: #2d2d2d !important;
            color: #e0e0e0 !important;
            border-color: #444 !important;
        }

        /* Container, Cards und Forms sofort dunkel machen */
        html.dark-mode .container,
        html.dark-mode .card,
        html.dark-mode .form-control,
        html.dark-mode .form-section,
        html.dark-mode .form-group,
        html.dark-mode .accordion-content,
        html.dark-mode select,
        html.dark-mode textarea,
        html.dark-mode input[type="text"],
        html.dark-mode input[type="date"],
        html.dark-mode input[type="time"],
        html.dark-mode input[type="email"],
        body.dark-mode .container,
        body.dark-mode .card,
        body.dark-mode .form-control,
        body.dark-mode .form-section,
        body.dark-mode .form-group,
        body.dark-mode .accordion-content,
        body.dark-mode select,
        body.dark-mode textarea,
        body.dark-mode input[type="text"],
        body.dark-mode input[type="date"],
        body.dark-mode input[type="time"],
        body.dark-mode input[type="email"] {
            background-color: #2d2d2d !important;
            color: #e0e0e0 !important;
            border-color: #444 !important;
        }
    </style>

    <link rel="stylesheet" href="style.css?v=<?php echo @filemtime(__DIR__ . '/style.css') ?: time(); ?>">

    <style>
        /* Hauptseite: Inhalt und Reiter gleich breit wie der Header-Inhalt (1024 px). Der Body ist ein Flex-Container,
           ohne width würden Container/Reiter auf die Inhaltsbreite schrumpfen. Nur hier, damit andere Seiten unberührt bleiben. */
        body > .container { width: 100%; box-sizing: border-box; padding: 20px 0; }
        body > .navigation, body > .tabs { width: 100%; box-sizing: border-box; }
        @media (max-width: 1024px) { body > .container { padding: 20px 10px; } }
    </style>
    <?php if ($sso_config): ?>
    <!-- Custom Styling für SSOdirekt-Modus (Version 2.0 - Light/Dark Mode Support) -->
    <style>
        <?php
        // Prüfen ob neues Format (light/dark) vorhanden ist
        $has_new_format = isset($sso_config['light']) && isset($sso_config['dark']);

        if ($has_new_format):
            // Neues Format: Separate Farben für Light und Dark Mode
            $light = $sso_config['light'];
            $dark = $sso_config['dark'];
        ?>
        /* Light Mode Farben (Standard) */
        :root {
            --sso-header-bg: <?php echo $light['header']['background']; ?>;
            --sso-header-text: <?php echo $light['header']['text']; ?>;
            --sso-header-border: <?php echo $light['header']['border']; ?>;
            --sso-footer-bg: <?php echo $light['footer']['background']; ?>;
            --sso-footer-text: <?php echo $light['footer']['text']; ?>;
            --sso-footer-border: <?php echo $light['footer']['border']; ?>;
            --sso-back-btn-bg: <?php echo $light['back_button']['background']; ?>;
            --sso-back-btn-text: <?php echo $light['back_button']['text']; ?>;
        }

        /* Dark Mode Farben - sowohl html.dark-mode als auch body.dark-mode */
        html.dark-mode,
        body.dark-mode {
            --sso-header-bg: <?php echo $dark['header']['background']; ?>;
            --sso-header-text: <?php echo $dark['header']['text']; ?>;
            --sso-header-border: <?php echo $dark['header']['border']; ?>;
            --sso-footer-bg: <?php echo $dark['footer']['background']; ?>;
            --sso-footer-text: <?php echo $dark['footer']['text']; ?>;
            --sso-footer-border: <?php echo $dark['footer']['border']; ?>;
            --sso-back-btn-bg: <?php echo $dark['back_button']['background']; ?>;
            --sso-back-btn-text: <?php echo $dark['back_button']['text']; ?>;
        }

        /* Header Styling */
        .header {
            background: var(--sso-header-bg) !important;
            border-bottom: 3px solid var(--sso-header-border) !important;
        }
        .header h1,
        .header .user-info,
        .header .user-info span,
        .header .user-info .logout-btn,
        .header .header-left a {
            color: var(--sso-header-text) !important;
        }

        /* Footer Styling */
        .page-footer {
            background: var(--sso-footer-bg) !important;
            border-top: 3px solid var(--sso-footer-border) !important;
            color: var(--sso-footer-text) !important;
        }
        .page-footer a {
            color: var(--sso-footer-text) !important;
        }

        /* Back Button Styling - Höhere Spezifität für Überschreibung */
        .header .user-info .sso-back-button,
        .header .user-info a.sso-back-button {
            background: var(--sso-back-btn-bg) !important;
            color: var(--sso-back-btn-text) !important;
            border: 1px solid var(--sso-back-btn-text) !important;
            /* Überschreibe alle logout-btn Styles */
            background-color: var(--sso-back-btn-bg) !important;
        }
        .header .user-info .sso-back-button:hover,
        .header .user-info a.sso-back-button:hover {
            opacity: 0.85;
            background: var(--sso-back-btn-bg) !important;
            color: var(--sso-back-btn-text) !important;
        }

        <?php else: ?>
        /* Altes Format: Rückwärtskompatibilität */
        :root {
            --primary: <?php echo $sso_config['primary_color'] ?? '#1976d2'; ?>;
            --primary-dark: <?php echo $sso_config['border_color'] ?? '#0d47a1'; ?>;
            --header-text: <?php echo $sso_config['header_text_color'] ?? '#ffffff'; ?>;
            --footer-text: <?php echo $sso_config['footer_text_color'] ?? '#ffffff'; ?>;
        }
        .header {
            background: var(--primary);
            border-bottom: 3px solid var(--primary-dark);
        }
        .header h1,
        .header .user-info,
        .header .user-info span,
        .header .user-info .logout-btn {
            color: var(--header-text);
        }
        .page-footer {
            background: var(--primary);
            color: var(--footer-text);
        }
        .page-footer a {
            color: var(--footer-text);
        }
        <?php endif; ?>
    </style>
    <?php endif; ?>
</head>
<body>
    <!-- HEADER: links Logo, Vereinsname und Anwendungsname, Mitte Bereichsname, rechts Benutzer -->
    <?php
    $sv_org_name = sv_org_name($pdo);
    $sv_org_logo = $sso_config && !empty($sso_config['logo_path']) ? $sso_config['logo_path'] : sv_org_logo($sv_org_name);
    $sv_bereiche = ['proposals' => 'Anträge/Beschlüsse', 'meetings' => 'Sitzungen', 'agenda' => 'Tagesordnung', 'protokolle' => 'Protokolle',
        'termine' => 'Termin finden', 'todos' => 'ToDo/Erledigen', 'opinion' => 'Meinungsbild', 'kalender' => 'Kalender', 'documents' => 'Dokumente',
        'mv_beschluesse' => 'MV-Beschlüsse', 'texte' => 'Texte', 'vcard' => 'Meine Visitenkarte', 'datenauskunft' => 'Datenauskunft', 'vertretung' => 'Vertretung', 'beitritte' => 'Beitritte', 'freigaben' => 'Zahlungsfreigaben', 'msuchen' => 'M suchen', 'mail' => 'Mails', 'uebersicht' => 'Übersicht', 'admin' => 'Administration', 'admin_init' => 'Administration'];
    $sv_bereich = $sv_bereiche[$active_tab] ?? ucfirst((string)$active_tab);
    ?>
    <div class="header">
        <div class="header-inner header-dreiteilig">
            <a href="?" class="header-brand" title="Zur Startseite">
                <?php if ($sv_org_logo !== ''): ?>
                <img src="<?php echo htmlspecialchars($sv_org_logo); ?>" alt="" class="header-logo"<?php echo $sso_config && !empty($sso_config['logo_height']) ? ' style="height:' . htmlspecialchars($sso_config['logo_height']) . ';"' : ''; ?>>
                <?php endif; ?>
                <span class="brand">
                    <span class="orgname"><?php echo htmlspecialchars($sv_org_name !== '' ? $sv_org_name : 'Sitzungsverwaltung'); ?></span>
                    <span class="appname"><b><?php echo SV_APP_NAME; ?></b> · <?php echo SV_APP_TAG; ?></span>
                </span>
            </a>
            <div class="header-mitte"><h1><?php echo htmlspecialchars($sv_bereich); ?></h1></div>

            <div class="user-info">
                <div class="user-name">
                    <span class="user-id">
                        <a href="?tab=vcard" class="user-name-link" title="Meine Visitenkarte (vCard und QR-Code)" style="color:inherit;text-decoration:none;"><span><?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></span></a>
                        <span class="role-badge desktop-only role-<?php echo $current_user['role']; ?>"><?php echo ucfirst($current_user['role']); ?></span>
                    </span>
                </div>

                <!-- Dark Mode Toggle -->
                <button class="dark-mode-toggle" id="darkModeToggle" title="Dunkelmodus umschalten">
                    <span class="icon">🌙</span>
                </button>

                <!-- Hamburger-Menü (nur auf Mobile) -->
                <div class="hamburger-menu mobile-only" id="hamburger-menu">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </div>
        </div>
    </div>
    
    <!--Es wird gerade am Skript gearbeitet - also bitte nicht wundern, wenn was nicht funktioniert!!! -->
    
    <!-- NAVIGATION / TABS -->
    <div class="navigation">
        <!-- 1. ZEILE -->
        <?php require_once 'offen_helper.php'; $sv_offen = sv_offen_zaehlen($pdo, $current_user); ?>

        <!-- Übersicht (Startseite; Modul 'uebersicht') -->
        <?php if (sv_module_enabled($pdo, 'uebersicht') && sv_tab_erlaubt($pdo, $current_user, 'uebersicht')): ?>
        <a href="?tab=uebersicht" class="<?php echo $active_tab === 'uebersicht' ? 'active' : ''; ?>">
            🏠 Übersicht
        </a>
        <?php endif; ?>

        <!-- Anträge & Beschlüsse-Tab (Modul 'proposals') -->
        <?php if (sv_module_enabled($pdo, 'proposals') && sv_tab_erlaubt($pdo, $current_user, 'proposals')): ?>
        <a href="?tab=proposals" class="<?php echo $active_tab === 'proposals' ? 'active' : ''; ?>"<?= sv_gelb_attr($sv_offen['proposals'] ?? 0, 'Offene Abstimmungen') ?>>
            📋 Anträge/Beschlüsse
        </a>
        <?php endif; ?>

        <!-- Sitzungen-Tab (Tab-Rechte) -->
        <?php if (sv_tab_erlaubt($pdo, $current_user, 'meetings')): ?>
        <a href="?tab=meetings" class="<?php echo $active_tab === 'meetings' ? 'active' : ''; ?>"<?= sv_gelb_attr($sv_offen['meetings'] ?? 0, 'Sitzung heute oder morgen') ?>>
            🤝 Sitzungen
        </a>
        <?php endif; ?>

        <!-- Agenda-Tab (nur sichtbar wenn eine Sitzung ausgewählt ist) -->
        <?php if ($current_meeting_id && sv_tab_erlaubt($pdo, $current_user, 'agenda')): ?>
            <a href="?tab=agenda&meeting_id=<?php echo $current_meeting_id; ?>"
               class="<?php echo $active_tab === 'agenda' ? 'active' : ''; ?>">
                📋 Tagesordnung
            </a>
        <?php endif; ?>

        <!-- Protokolle-Tab (immer sichtbar) -->
        <?php if (sv_tab_erlaubt($pdo, $current_user, 'protokolle')): ?>
        <a href="?tab=protokolle" class="<?php echo $active_tab === 'protokolle' ? 'active' : ''; ?>">
            📋 Protokolle
        </a>
        <?php endif; ?>

        <!-- Termin finden-Tab (immer sichtbar) -->
        <?php if (sv_tab_erlaubt($pdo, $current_user, 'termine')): ?>
        <a href="?tab=termine" class="<?php echo $active_tab === 'termine' ? 'active' : ''; ?>"<?= sv_gelb_attr($sv_offen['termine'] ?? 0, 'Offene Terminanfragen') ?>>
            📆 Termin finden
        </a>
        <?php endif; ?>

        <!-- ToDo/Erledigen-Tab (immer sichtbar) -->
        <?php if (sv_tab_erlaubt($pdo, $current_user, 'todos')): ?>
        <a href="?tab=todos" class="<?php echo $active_tab === 'todos' ? 'active' : ''; ?>"<?= sv_gelb_attr($sv_offen['todos'] ?? 0, 'Offene Aufgaben') ?>>
            ✅ ToDo/Erledigen
        </a>
        <?php endif; ?>

        <!-- Meinungsbild-Tab (Modul 'opinion') -->
        <?php if (sv_module_enabled($pdo, 'opinion') && sv_tab_erlaubt($pdo, $current_user, 'opinion')): ?>
        <a href="?tab=opinion" class="<?php echo $active_tab === 'opinion' ? 'active' : ''; ?>"<?= sv_gelb_attr($sv_offen['opinion'] ?? 0, 'Offene Meinungsbilder') ?>>
            📊 Meinungsbild
        </a>
        <?php endif; ?>

        <!-- Kalender-Tab (Modul 'kalender') -->
        <?php if (sv_module_enabled($pdo, 'kalender') && sv_tab_erlaubt($pdo, $current_user, 'kalender')): ?>
        <a href="?tab=kalender" class="<?php echo $active_tab === 'kalender' ? 'active' : ''; ?>">
            📅 Kalender
        </a>
        <?php endif; ?>

        <!-- 2. ZEILE -->

        <!-- Dokumente-Tab (optional, siehe config.php / Admin-Steuerung) -->
        <?php
        $docs_mode_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_mode' LIMIT 1");
        $docs_mode = $docs_mode_stmt ? ($docs_mode_stmt->fetchColumn() ?: 'internal') : 'internal';
        $docs_ext_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_external_url' LIMIT 1");
        $docs_ext_url = $docs_ext_stmt ? ($docs_ext_stmt->fetchColumn() ?: '') : '';
        $docs_inc_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'documents_include_path' LIMIT 1");
        $docs_inc_path = $docs_inc_stmt ? ($docs_inc_stmt->fetchColumn() ?: '') : '';
        $sv_docs_ok = sv_tab_erlaubt($pdo, $current_user, 'documents');
        if (!$sv_docs_ok):
            // Dokumente für diese Rolle gesperrt
        elseif ($docs_mode === 'external' && $docs_ext_url !== ''):
        ?>
        <a href="<?php echo htmlspecialchars($docs_ext_url); ?>" target="_blank" rel="noopener">
            📁 Dokumente ↗
        </a>
        <?php elseif ($docs_mode === 'include' && $docs_inc_path !== ''): ?>
        <a href="?tab=documents" class="<?php echo $active_tab === 'documents' ? 'active' : ''; ?>">
            📁 Dokumente
        </a>
        <?php elseif ($docs_mode === 'internal' && defined('ENABLE_DOCUMENTS_TAB') && ENABLE_DOCUMENTS_TAB): ?>
        <a href="?tab=documents" class="<?php echo $active_tab === 'documents' ? 'active' : ''; ?>">
            📁 Dokumente
        </a>
        <?php endif; ?>

        <!-- MV-Beschlüsse (Modul 'mv_beschluesse') -->
        <?php if (sv_module_enabled($pdo, 'mv_beschluesse') && sv_tab_erlaubt($pdo, $current_user, 'mv_beschluesse')): ?>
        <a href="?tab=mv_beschluesse" class="<?php echo $active_tab === 'mv_beschluesse' ? 'active' : ''; ?>">
            📜 MV-Beschlüsse
        </a>
        <?php endif; ?>

        <!-- Textbearbeitung-Tab (nur für Vorstand/GF/Assistenz/Führungsteam, NICHT für Mitglied) -->
        <?php
        // Prüfen ob User Zugriff hat (Mitglieder niemals)
        $has_texte_access = darf($current_user, 'text.bearbeiten');

        if ($has_texte_access && sv_module_enabled($pdo, 'texte') && sv_tab_erlaubt($pdo, $current_user, 'texte')):
        ?>
        <a href="?tab=texte"
           class="<?php echo $active_tab === 'texte' ? 'active' : ''; ?>">
            ✍️ Textbearbeitung
        </a>
        <?php endif; ?>

        <!-- Abwesenheiten-Tab (nur für Leadership) -->
        <?php if (sv_module_enabled($pdo, 'vertretung') && sv_tab_erlaubt($pdo, $current_user, 'vertretung')): ?>
        <a href="?tab=vertretung" class="<?php echo $active_tab === 'vertretung' ? 'active' : ''; ?>">
            🏖️ Abwesenheiten
        </a>
        <?php endif; ?>

        <!-- Beitritte spezieller Mitglieder (Modul 'beitritte'; gelb für Vorstand/GF, wenn Entscheidungen anstehen (Einspruch oder Erkenntnisse)) -->
        <?php
        require_once 'beitritte_helper.php';
        if (sv_module_enabled($pdo, 'beitritte') && sv_tab_erlaubt($pdo, $current_user, 'beitritte') && beitritte_darf_tab_sehen($current_user, $pdo)):
            $bt_rot = beitritte_menue_rot($pdo, $current_user); ?>
        <a href="?tab=beitritte" class="<?php echo $active_tab === 'beitritte' ? 'active' : ''; ?>"
           <?php if ($bt_rot): ?>style="background:#f9c01e;color:#000;" title="Es stehen Entscheidungen an (Einspruch oder Hinweise auf entgegenstehende Erkenntnisse)"<?php endif; ?>>
            🤝 Beitritte
        </a>
        <?php endif; ?>

        <!-- Zahlungsfreigaben (Modul 'freigaben'; gelb, wenn eigene Freigaben offen sind) -->
        <?php
        require_once 'freigaben_helper.php';
        if (sv_module_enabled($pdo, 'freigaben') && sv_tab_erlaubt($pdo, $current_user, 'freigaben') && freigaben_darf_tab_sehen($current_user) && freigaben_menue_sichtbar($current_user)):
            $fg_offen = freigaben_darf_freigeben($current_user) ? freigaben_anzahl_offen($pdo, $current_user) : 0; ?>
        <a href="?tab=freigaben" class="<?php echo $active_tab === 'freigaben' ? 'active' : ''; ?>"
           <?php if ($fg_offen > 0): ?>style="background:#f9c01e;color:#000;" title="<?php echo (int)$fg_offen; ?> offene Freigabe(n)"<?php endif; ?>>
            💶 Freigaben<?php if ($fg_offen > 0): ?> (<?php echo (int)$fg_offen; ?>)<?php endif; ?>
        </a>
        <?php endif; ?>

        <!-- Mails (Modul 'mail'; eigenes Mensa-Postfach per IMAP) -->
        <?php if (sv_module_enabled($pdo, 'mail') && sv_tab_erlaubt($pdo, $current_user, 'mail') && darf($current_user, 'mail.lesen')): ?>
        <a href="?tab=mail" class="<?php echo $active_tab === 'mail' ? 'active' : ''; ?>">
            ✉️ Mails
        </a>
        <?php endif; ?>

        <!-- M suchen (Modul 'msuchen'; Mitgliedersuche im LDAP) -->
        <?php if (defined('LDAP_ENABLED') && LDAP_ENABLED && sv_module_enabled($pdo, 'msuchen') && sv_tab_erlaubt($pdo, $current_user, 'msuchen') && darf($current_user, 'mitglied.suchen')): ?>
        <a href="?tab=msuchen" class="<?php echo $active_tab === 'msuchen' ? 'active' : ''; ?>">
            🔎 M suchen
        </a>
        <?php endif; ?>

        <!-- Projektbewertung (temporär, nur für freigeschaltete Personen) -->
        <?php
        require_once 'projektbewertung_helper.php';
        if (pb_zugriff($current_user)['sehen'] && sv_tab_erlaubt($pdo, $current_user, 'projekte')): ?>
        <a href="?tab=projekte" class="<?php echo $active_tab === 'projekte' ? 'active' : ''; ?>">
            📊 Projekte bewerten
        </a>
        <?php endif; ?>

        <!-- Benachrichtigungs-Center -->
        <?php if ((int)($current_user['aktiv'] ?? 0) > 7) include 'notification_center.php'; /* Nachrichten erst ab aktiv > 7 */ ?>

        <!-- Admin-Tab (nur für Admins sichtbar) -->
        <?php if ($current_user['is_admin']): ?>
            <a href="?tab=admin" class="<?php echo $active_tab === 'admin' ? 'active' : ''; ?>" style="background:#6b7785;color:#fff;">
                ⚙️ Admin
            </a>
        <?php endif; ?>

        <!-- Rückweg zum Einstieg (MISS oder Landingpage), wenn PORTAL_URL in config.php gesetzt ist -->
        <?php if (defined('PORTAL_URL') && trim((string)PORTAL_URL) !== ''): ?>
            <a href="<?php echo htmlspecialchars(trim((string)PORTAL_URL)); ?>">← <?php echo htmlspecialchars(defined('PORTAL_NAME') && trim((string)PORTAL_NAME) !== '' ? trim((string)PORTAL_NAME) : 'MISS'); ?></a>
        <?php endif; ?>
        <a href="?logout=1" class="nav-logout" title="Abmelden und Sitzung beenden" style="margin-left:auto;">🚪 Abmelden</a>
    </div>

    <!-- HAUPTINHALT / CONTENT -->
    <div class="container">
        <?php if (defined('ENABLE_FEEDBACK_SYSTEM') && ENABLE_FEEDBACK_SYSTEM): ?>
        <!-- FEEDBACK-AKKORDEON für Testphase -->
        <div style="margin-bottom: 20px;">
            <button class="accordion-button" onclick="toggleAccordion(this)" style="background: #003366; color: #FFEB3B; border: none; font-weight: bold;">
                <strong>💬 Meldungen an den Admin</strong>
                <span style="font-size: 0.9em; opacity: 0.9; margin-left: 10px;">(Feedback für Testphase)</span>
            </button>
            <div class="accordion-content" style="display: none;">
                <div style="background: #f9f9f9; padding: 20px; border-radius: 5px;">
                    <!-- User-Feedback -->
                    <div id="user-feedback-section">
                        <p style="margin-bottom: 10px; color: #555;">
                            <strong>Ihre Anmerkungen:</strong><br>
                            <small>Ihre Eingaben werden automatisch gespeichert und sind nur für Sie und Admins sichtbar.</small>
                        </p>
                        <!-- Name und Datum-Anzeige -->
                        <div id="user-feedback-header" style="padding: 8px 10px; background: #e8f4f8; border-left: 3px solid #2196F3; margin-bottom: 10px; border-radius: 3px; font-size: 0.9em; color: #555;">
                            <strong><?php echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']); ?></strong>
                            <span id="user-feedback-date" style="margin-left: 10px; color: #777;"></span>
                        </div>
                        <textarea
                            id="user-feedback-text"
                            placeholder="Fehlermeldungen, Verbesserungsvorschläge, Anmerkungen..."
                            style="width: 100%; min-height: 100px; padding: 10px; border: 1px solid #ddd; border-radius: 4px; font-family: inherit; resize: vertical;"
                        ></textarea>
                        <div style="margin-top: 10px; font-size: 0.85em; color: #666;">
                            <span id="feedback-status">Lädt...</span>
                        </div>
                    </div>

                    <?php if ($current_user['is_admin']): ?>
                    <!-- Admin-Ansicht: Alle Feedbacks -->
                    <div id="admin-feedback-section" style="margin-top: 30px; padding-top: 20px; border-top: 2px solid #ddd;">
                        <h3 style="color: #d9534f; margin-bottom: 15px;">🔐 Admin-Ansicht: Alle Rückmeldungen</h3>
                        <div id="all-feedbacks-container">
                            <p style="text-align: center; color: #999;">Lädt Feedbacks...</p>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php
        /**
         * TAB-ROUTING
         * Je nach aktivem Tab wird die entsprechende Presentation-Datei geladen
         * Diese Dateien enthalten nur die Anzeige-Logik (HTML + PHP für Ausgabe)
         */
        switch ($active_tab) {
            case 'meetings':
                // Sitzungsübersicht anzeigen
                include 'tab_meetings.php';
                break;

            case 'agenda':
                // Tagesordnung einer Sitzung anzeigen
                include 'tab_agenda.php';
                break;
            
            case 'termine':
                // Terminplanung/Umfragen anzeigen
                include 'tab_termine.php';
                break;

            case 'opinion':
                // Meinungsbild-Tool anzeigen
                include 'tab_opinion.php';
                break;

            case 'kalender':
                // Kalender anzeigen
                include 'tab_kalender.php';
                break;

            case 'proposals':
                // Anträge & Beschlüsse - direkt eingebunden für einheitliche Darstellung
                include 'tab_proposals.php';
                break;

            case 'mv_beschluesse':
                // MV-Beschlüsse anzeigen
                include 'tab_mv_beschluesse.php';
                break;

            case 'todos':
                // ToDo-Liste anzeigen
                include 'tab_todos.php';
                break;

            case 'protokolle':
                // Protokoll-Sammlung anzeigen
                include 'tab_protokolle.php';
                break;

            case 'documents':
                if (isset($docs_mode) && $docs_mode === 'external') {
                    echo '<p style="padding:2em;color:#666;">Dokumente werden extern verwaltet.</p>';
                } elseif (isset($docs_mode) && $docs_mode === 'include' && !empty($docs_inc_path)) {
                    $inc_abs = strpos($docs_inc_path, '/') === 0
                        ? $docs_inc_path
                        : __DIR__ . '/' . $docs_inc_path;
                    if (file_exists($inc_abs)) {
                        include $inc_abs;
                    } else {
                        echo '<p style="padding:2em;color:#c00;">Skript nicht gefunden: ' . htmlspecialchars($docs_inc_path) . '</p>';
                    }
                } else {
                    include 'tab_documents.php';
                }
                break;

            case 'vertretung':
                // Vertretungen & Abwesenheiten anzeigen
                include 'tab_vertretung.php';
                break;

            case 'beitritte':
                // Beitritte spezieller Mitglieder (Wiederaufnahme, Transfer, Gastmitgliedschaft)
                include 'tab_beitritte.php';
                break;

            case 'freigaben':
                // Zahlungsfreigaben (Freigabe, Liste, Import, Kasse)
                include 'tab_freigaben.php';
                break;

            case 'uebersicht':
                include 'tab_uebersicht.php';
                break;

            case 'datenauskunft':
                // Datenauskunft nach Art. 15 DSGVO (Link in der Fußzeile)
                include 'tab_datenauskunft.php';
                break;

            case 'vcard':
                // Visitenkarte (vCard) mit QR-Code, Aufruf über den eigenen Namen im Kopf
                include 'tab_vcard.php';
                break;

            case 'mail':
                // Eigenes Mensa-Postfach (IMAP)
                include 'tab_mail.php';
                break;

            case 'msuchen':
                // Mitgliedersuche im LDAP
                include 'tab_msuchen.php';
                break;

            case 'projekte':
                // Projektbewertung nach Aufwand und Nutzen (temporär)
                include 'tab_projektbewertung.php';
                break;

            case 'texte':
                // Textbearbeitung für Sitzungen anzeigen
                include 'tab_texte.php';
                break;

            case 'admin':
                // Admin-Panel anzeigen (nur für berechtigte Benutzer)
                if ($current_user['is_admin']) {
                    // process_admin.php wurde bereits VOR HTML-Output geladen
                    // admin_shell.php: Navigation + gewählte Seite (tab_admin.php bzw. tab_admin_init.php)
                    include 'admin_shell.php';
                } else {
                    // Dezente Fehlermeldung bei unberechtigtem Zugriff
                    echo '<div style="max-width: 600px; margin: 40px auto; padding: 30px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">';
                    echo '<h3 style="color: #856404; margin: 0 0 12px 0; font-size: 18px;">🔒 Zugriff nicht möglich</h3>';
                    echo '<p style="color: #856404; margin: 0; line-height: 1.6;">Dieser Bereich ist nur für Administratoren zugänglich. Falls du Zugriff benötigst, wende dich bitte an einen Administrator.</p>';
                    echo '</div>';
                }
                break;

            case 'admin_init':
                // Grundkonfiguration / Initialisierung (nur für Admins mit Bestätigung)
                if ($current_user['is_admin']) {
                    include 'admin_shell.php';
                } else {
                    echo '<div style="max-width: 600px; margin: 40px auto; padding: 30px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">';
                    echo '<h3 style="color: #856404; margin: 0 0 12px 0; font-size: 18px;">🔒 Zugriff nicht möglich</h3>';
                    echo '<p style="color: #856404; margin: 0; line-height: 1.6;">Dieser Bereich ist nur für Administratoren zugänglich.</p>';
                    echo '</div>';
                }
                break;

            default:
                // Fallback: Bei unbekanntem Tab wird Sitzungen angezeigt
                include 'tab_meetings.php';
        }
        ?>
    </div>
    
    <!-- JAVASCRIPT für Client-seitige Funktionen -->
    <script>
    /**
     * Accordion-Funktion
     * Öffnet/Schließt Accordion-Bereiche (z.B. für TOP-Details)
     *
     * @param {HTMLElement} button - Der geklickte Accordion-Button
     */
    function toggleAccordion(button) {
        // Nächstes Element nach dem Button ist der Content
        const content = button.nextElementSibling;
        const isOpen = content.style.display === 'block';

        // Alle Accordions schließen (nur eines kann gleichzeitig offen sein)
        document.querySelectorAll('.accordion-content').forEach(item => {
            item.style.display = 'none';
        });

        // Aktuelles Accordion öffnen/schließen (Toggle)
        if (!isOpen) {
            content.style.display = 'block';
        }
    }

    /**
     * Auto-Resize für Textareas
     * Passt die Höhe einer Textarea automatisch an den Inhalt an
     *
     * @param {HTMLTextAreaElement} textarea - Das Textarea-Element
     */
    function autoResize(textarea) {
        // Höhe zurücksetzen um Schrumpfen zu ermöglichen
        textarea.style.height = 'auto';
        // Neue Höhe basierend auf scrollHeight setzen
        textarea.style.height = textarea.scrollHeight + 'px';
    }

    /**
     * Initialisiert Auto-Resize für alle Textareas auf der Seite
     */
    function initAutoResize() {
        // Alle Textareas finden
        const textareas = document.querySelectorAll('textarea');

        textareas.forEach(textarea => {
            // Initial-Resize beim Laden
            autoResize(textarea);

            // Event-Listener für Eingaben
            textarea.addEventListener('input', function() {
                autoResize(this);
            });

            // Event-Listener für Paste-Events
            textarea.addEventListener('paste', function() {
                setTimeout(() => autoResize(this), 10);
            });
        });
    }

    // Auto-Resize initialisieren wenn DOM geladen ist
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAutoResize);
    } else {
        // DOM bereits geladen
        initAutoResize();
    }

    /**
     * Hilfsfunktion zum Setzen von Cookies
     */
    function setCookie(name, value, days = 365) {
        const expires = new Date();
        expires.setTime(expires.getTime() + days * 24 * 60 * 60 * 1000);
        document.cookie = name + '=' + value + ';expires=' + expires.toUTCString() + ';path=/';
    }

    /**
     * Dark Mode Toggle
     * Schaltet zwischen hellem und dunklem Modus um
     * Speichert Präferenz in Cookie UND localStorage (Cookie für PHP, localStorage als Fallback)
     */
    function initDarkMode() {
        const darkModeToggle = document.getElementById('darkModeToggle');
        const body = document.body;
        const html = document.documentElement;
        const icon = darkModeToggle?.querySelector('.icon');

        // HTML hat bereits die dark-mode Klasse vom Server (Cookie)
        // Wir müssen nur noch body synchronisieren und Icon setzen
        const isDarkMode = html.classList.contains('dark-mode');

        if (isDarkMode) {
            body.classList.add('dark-mode');
            if (icon) icon.textContent = '☀️';
        }

        // Toggle-Funktion
        if (darkModeToggle) {
            darkModeToggle.addEventListener('click', function() {
                // Toggle auf beiden Elementen
                body.classList.toggle('dark-mode');
                html.classList.toggle('dark-mode');

                // Icon wechseln und Präferenz speichern
                if (body.classList.contains('dark-mode')) {
                    if (icon) icon.textContent = '☀️';
                    setCookie('darkMode', 'enabled');
                    localStorage.setItem('darkMode', 'enabled');
                } else {
                    if (icon) icon.textContent = '🌙';
                    setCookie('darkMode', 'disabled');
                    localStorage.setItem('darkMode', 'disabled');
                }
            });
        }
    }

    // Dark Mode initialisieren
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDarkMode);
    } else {
        initDarkMode();
    }

    <?php if (defined('ENABLE_FEEDBACK_SYSTEM') && ENABLE_FEEDBACK_SYSTEM): ?>
    /**
     * FEEDBACK-SYSTEM
     * Autosave für User-Feedback und Admin-Ansicht
     */
    let feedbackSaveTimeout;
    const feedbackTextarea = document.getElementById('user-feedback-text');
    const feedbackStatus = document.getElementById('feedback-status');

    // Feedback laden beim Seitenaufruf
    function loadUserFeedback() {
        fetch('ajax_feedback.php?action=load')
            .then(response => {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    if (feedbackTextarea) {
                        feedbackTextarea.value = data.feedback || '';
                    }
                    // Datum im Header aktualisieren
                    const dateElement = document.getElementById('user-feedback-date');
                    if (dateElement && data.updated_at) {
                        dateElement.textContent = '(zuletzt geändert: ' + data.updated_at + ')';
                    }
                    if (feedbackStatus) {
                        feedbackStatus.textContent = data.updated_at
                            ? 'Zuletzt gespeichert: ' + data.updated_at
                            : 'Noch keine Eingaben';
                        feedbackStatus.style.color = '#28a745';
                    }
                } else if (feedbackStatus) {
                    feedbackStatus.textContent = '✗ ' + (data.error || 'Fehler beim Laden');
                    feedbackStatus.style.color = '#dc3545';
                    console.error('Feedback-Ladefehler:', data);
                }
            })
            .catch(error => {
                console.error('Fehler beim Laden:', error);
                if (feedbackStatus) {
                    feedbackStatus.textContent = 'Fehler beim Laden: ' + error.message;
                    feedbackStatus.style.color = '#dc3545';
                }
            });
    }

    // Autosave bei Eingabe
    if (feedbackTextarea) {
        feedbackTextarea.addEventListener('input', function() {
            // Status während der Eingabe
            if (feedbackStatus) {
                feedbackStatus.textContent = 'Speichert...';
                feedbackStatus.style.color = '#ffc107';
            }

            // Debounce: 2 Sekunden warten nach letzter Eingabe
            clearTimeout(feedbackSaveTimeout);
            feedbackSaveTimeout = setTimeout(() => {
                saveFeedback();
            }, 2000);
        });
    }

    function saveFeedback() {
        const formData = new FormData();
        formData.append('action', 'save');
        formData.append('feedback', feedbackTextarea.value);

        fetch('ajax_feedback.php', {
            method: 'POST',
            body: formData
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }
            return response.json();
        })
        .then(data => {
            if (data.success && feedbackStatus) {
                feedbackStatus.textContent = '✓ Gespeichert um ' + data.timestamp;
                feedbackStatus.style.color = '#28a745';

                // Datum im Header aktualisieren
                const dateElement = document.getElementById('user-feedback-date');
                if (dateElement) {
                    dateElement.textContent = '(zuletzt geändert: ' + data.timestamp + ')';
                }
            } else if (feedbackStatus) {
                const errorMsg = data.error || 'Fehler beim Speichern';
                const hint = data.hint ? ' (' + data.hint + ')' : '';
                feedbackStatus.textContent = '✗ ' + errorMsg + hint;
                feedbackStatus.style.color = '#dc3545';
                console.error('Feedback-Fehler:', data);
            }
        })
        .catch(error => {
            console.error('Fehler:', error);
            if (feedbackStatus) {
                feedbackStatus.textContent = '✗ Netzwerkfehler: ' + error.message;
                feedbackStatus.style.color = '#dc3545';
            }
        });
    }

    <?php if ($current_user['is_admin']): ?>
    // Admin: Alle Feedbacks laden
    function loadAllFeedbacks() {
        const container = document.getElementById('all-feedbacks-container');
        if (!container) return;

        fetch('ajax_feedback.php?action=load_all')
            .then(response => {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    if (data.feedbacks.length === 0) {
                        container.innerHTML = '<p style="text-align: center; color: #999;">Noch keine Feedbacks vorhanden</p>';
                        return;
                    }

                    let html = '';
                    data.feedbacks.forEach(fb => {
                        html += `
                            <div style="background: white; padding: 15px; margin-bottom: 15px; border-radius: 5px; border-left: 4px solid #2196F3; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                                <div style="background: #f8f9fa; padding: 10px; margin: -15px -15px 15px -15px; border-radius: 5px 5px 0 0; border-bottom: 1px solid #dee2e6;">
                                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                                        <div>
                                            <strong style="color: #333; font-size: 1.05em;">👤 ${fb.member_name}</strong>
                                        </div>
                                        <div style="font-size: 0.85em; color: #666;">
                                            <span style="display: inline-block; margin-right: 15px;">
                                                <strong>📅 Erstellt:</strong> ${fb.created_at}
                                            </span>
                                            <span style="display: inline-block;">
                                                <strong>✏️ Geändert:</strong> ${fb.updated_at}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <textarea
                                    id="admin-feedback-${fb.id}"
                                    style="width: 100%; min-height: 80px; padding: 8px; border: 1px solid #ddd; border-radius: 4px; font-family: inherit; resize: vertical;"
                                >${fb.feedback_text}</textarea>
                                <div style="margin-top: 8px; text-align: right; display: flex; gap: 8px; justify-content: flex-end;">
                                    <button
                                        onclick="updateFeedback(${fb.id})"
                                        style="padding: 6px 15px; background: #28a745; color: white; border: none; border-radius: 3px; cursor: pointer; font-size: 0.85em;"
                                    >💾 Speichern</button>
                                    <button
                                        onclick="deleteFeedback(${fb.id})"
                                        style="padding: 6px 15px; background: #dc3545; color: white; border: none; border-radius: 3px; cursor: pointer; font-size: 0.85em;"
                                    >🗑️ Löschen</button>
                                </div>
                            </div>
                        `;
                    });
                    container.innerHTML = html;
                } else {
                    const errorMsg = data.error || 'Unbekannter Fehler';
                    container.innerHTML = '<p style="color: #dc3545;">Fehler: ' + errorMsg + '</p>';
                    console.error('Admin-Feedback-Fehler:', data);
                }
            })
            .catch(error => {
                console.error('Fehler:', error);
                container.innerHTML = '<p style="color: #dc3545;">Fehler beim Laden: ' + error.message + '</p>';
            });
    }

    function updateFeedback(id) {
        const textarea = document.getElementById('admin-feedback-' + id);
        if (!textarea) return;

        // Visuelles Feedback während des Speicherns
        textarea.style.borderColor = '#ffc107';

        const formData = new FormData();
        formData.append('action', 'update_single');
        formData.append('id', id);
        formData.append('feedback', textarea.value);

        fetch('ajax_feedback.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Erfolgreich: Grüner Border kurz anzeigen
                textarea.style.borderColor = '#28a745';
                textarea.style.backgroundColor = '#f0fff0';
                setTimeout(() => {
                    textarea.style.borderColor = '#ddd';
                    textarea.style.backgroundColor = 'white';
                    loadAllFeedbacks(); // Neu laden um aktualisiertes Datum zu zeigen
                }, 1500);
            } else {
                // Fehler: Roten Border
                textarea.style.borderColor = '#dc3545';
                textarea.style.backgroundColor = '#fff5f5';
                alert('Fehler beim Speichern: ' + (data.error || 'Unbekannter Fehler'));
                setTimeout(() => {
                    textarea.style.borderColor = '#ddd';
                    textarea.style.backgroundColor = 'white';
                }, 2000);
            }
        })
        .catch(error => {
            textarea.style.borderColor = '#dc3545';
            alert('Netzwerkfehler: ' + error.message);
            setTimeout(() => { textarea.style.borderColor = '#ddd'; }, 2000);
        });
    }

    function deleteFeedback(id) {
        if (!confirm('Dieses Feedback wirklich löschen?')) return;

        const formData = new FormData();
        formData.append('action', 'delete_single');
        formData.append('id', id);

        fetch('ajax_feedback.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                loadAllFeedbacks(); // Neu laden
            } else {
                alert('Fehler beim Löschen');
            }
        });
    }

    // Admin-Feedbacks beim Laden initialisieren
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadAllFeedbacks);
    } else {
        loadAllFeedbacks();
    }
    <?php endif; ?>

    // User-Feedback beim Laden initialisieren
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadUserFeedback);
    } else {
        loadUserFeedback();
    }
    <?php endif; ?>
    </script>

    <!-- Externes JavaScript für Hamburger-Menü -->
    <script src="script.js"></script>

    <!-- FOOTER (abhängig vom Display-Modus) -->
    <?php if ($display_mode !== 'iframe'): ?>
    <footer class="page-footer">
        <?php if ($display_mode === 'SSOdirekt' && $sso_config): ?>
            <!-- Custom Footer für SSOdirekt-Modus -->
            <?php echo $sso_config['footer_html']; ?>
            <div style="text-align:center;font-size:12px;margin:2px 0 6px;"><a href="?tab=datenauskunft" style="color:inherit;">Datenauskunft (DSGVO)</a></div>
        <?php else: ?>
            <!-- Standard Footer -->
            <?php echo FOOTER_COPYRIGHT; ?> |
            <a href="<?php echo FOOTER_IMPRESSUM_URL; ?>" target="_blank">Impressum</a> |
            <a href="<?php echo FOOTER_DATENSCHUTZ_URL; ?>" target="_blank">Datenschutz</a> |
            <a href="?tab=datenauskunft">Datenauskunft (DSGVO)</a>
        <?php endif; ?>
    </footer>
    <?php endif; ?>
    <!-- Footer wird im iframe-Modus nicht angezeigt -->
</body>
</html>