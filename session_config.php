<?php
/**
 * session_config.php - Zentrale Session-Konfiguration
 *
 * MUSS VOR session_start() geladen werden!
 * Wird von allen Dateien included, die session_start() aufrufen.
 */

// Session-Konfiguration (identisch zu VTool für Cookie-Sharing!)
ini_set('session.cookie_path', '/');              // Cookie für gesamte Domain
ini_set('session.cookie_httponly', 1);            // Schutz vor XSS
ini_set('session.cookie_samesite', 'Lax');        // CSRF-Schutz
ini_set('session.use_only_cookies', 1);           // Nur Cookies, keine URL-Parameter

// HTTPS-Sicherheit (nur wenn HTTPS aktiv)
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);          // Cookie nur über HTTPS
}

// Session-Laufzeit: 15 Tage (für Jour Fixe mit möglichem übersprungenen Termin)
ini_set('session.gc_maxlifetime', 15 * 24 * 60 * 60);    // 15 Tage Server-seitig
ini_set('session.cookie_lifetime', 15 * 24 * 60 * 60);   // 15 Tage Client-seitig

// Testhilfe SSO_MNR_UMSETZUNG (config.php): Läuft die Testumgebung auf derselben Domain wie die echte Seite, teilt sie deren Sitzung.
// Damit die echte Sitzung unverändert bleibt, wird sie hier nur GELESEN (MNr), danach arbeitet die Testumgebung in einer eigenen Sitzung.
if (session_status() === PHP_SESSION_NONE && is_file(__DIR__ . '/config.php')) {
    if (!defined('SV_CONFIG_LOADED')) require_once __DIR__ . '/config.php';
    if (defined('SSO_MNR_UMSETZUNG') && is_array(SSO_MNR_UMSETZUNG)) {
        session_start();
        $GLOBALS['sv_sso_mnr_echt'] = isset($_SESSION['MNr']) ? (string)$_SESSION['MNr'] : '';
        $GLOBALS['sv_sso_echt_keys'] = array_keys($_SESSION);
        session_write_close();
        session_name('KONA_TEST');
        session_id(!empty($_COOKIE['KONA_TEST']) && preg_match('/^[A-Za-z0-9,-]{16,128}$/', $_COOKIE['KONA_TEST']) ? $_COOKIE['KONA_TEST'] : session_create_id());
    }
}
