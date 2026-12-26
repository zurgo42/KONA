<?php
/**
 * config.php - Nutzerspezifische Konfiguration
 * Hier stehen alle individuellen Einstellungen
 *
 * WICHTIG - nur für NEUE Installationen: diese Datei als config.php kopieren und ausfüllen.
 * Eine bestehende config.php (insbesondere auf dem Produktivserver mit eigener Datenbank-Konfiguration,
 * z. B. MYSQL_*-Konstanten der alten VTool-Konfiguration) NICHT durch diese Datei ersetzen und keine
 * Blöcke 1:1 übernehmen. Stattdessen nur neu hinzugekommene Einstellungen (z. B. MAIL_KI_*,
 * SYSTEM_ADMIN_PASSWORD) in die vorhandene Datei übertragen. Die config.php gehört nicht ins Repository.
 */

// Guard: verhindert Doppel-Ausführung wenn aus zwei verschiedenen Pfaden geladen.
// Nur übernehmen, wenn die Datei tatsächlich von mehreren Stellen nachgeladen wird: bei einem zweiten Laden
// wird alles darunter übersprungen (auch Konstanten, die eine bestehende Konfiguration an dieser Stelle definiert).
if (defined('SV_CONFIG_LOADED')) return;
define('SV_CONFIG_LOADED', true);

// ============= UMGEBUNGS-ERKENNUNG =============
/**
 * Erkennt automatisch, ob die Anwendung lokal (XAMPP) oder auf dem Produktivserver läuft
 *
 * @return bool true wenn lokal (XAMPP), false wenn Produktivserver
 */
if (!function_exists('is_local_environment')) {
    function is_local_environment() {
        // Prüfe verschiedene Indikatoren für lokale Entwicklung
        $local_indicators = [
            // Prüfe Server-Name (localhost, 127.0.0.1, ::1)
            isset($_SERVER['SERVER_NAME']) && in_array($_SERVER['SERVER_NAME'], ['localhost', '127.0.0.1', '::1']),

            // Prüfe HTTP-Host
            isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'localhost') !== false,

            // Prüfe Server-Adresse
            isset($_SERVER['SERVER_ADDR']) && in_array($_SERVER['SERVER_ADDR'], ['127.0.0.1', '::1']),

            // Prüfe ob im XAMPP-Pfad
            stripos(__FILE__, 'xampp') !== false
        ];

        return in_array(true, $local_indicators, true);
    }
}

// Umgebung setzen
if (!defined('IS_LOCAL')) define('IS_LOCAL', is_local_environment());

// ============= DATENBANK-ZUGANGSDATEN =============
// BACKWARD COMPATIBILITY: Falls alte VTool config.php mit MYSQL_* Konstanten existiert
// (z.B. auf Produktivserver), diese bevorzugen
if (defined('MYSQL_HOST')) {
    // Alte VTool-Konfiguration gefunden - verwende diese
    if (!defined('DB_HOST')) define('DB_HOST', MYSQL_HOST);
    if (!defined('DB_USER')) define('DB_USER', MYSQL_USER);
    if (!defined('DB_PASS')) define('DB_PASS', MYSQL_PASS);
    if (!defined('DB_NAME')) define('DB_NAME', MYSQL_DATABASE);
} elseif (!defined('DB_HOST')) {
    // Neue Konfiguration - definiere DB_* Konstanten
    if (IS_LOCAL) {
        // XAMPP / Lokale Entwicklungsumgebung
        define('DB_HOST', 'localhost');
        define('DB_USER', 'root');
        define('DB_PASS', '');  // XAMPP Standard: kein Passwort
        define('DB_NAME', 'k126904_go');  // Lokale Datenbank (gemeinsame GO-Datenbank)
    } else {
        // Produktivserver
        define('DB_HOST', '...');
        define('DB_USER', '...');
        define('DB_PASS', '...');
        define('DB_NAME', '...');
    }
}

// ============= SYSTEM-EINSTELLUNGEN =============
define('TIMEZONE', 'Europe/Berlin');
define('SESSION_TIMEOUT', 3600);  // in Sekunden (1 Stunde)

// ============= DATEI-UPLOAD-PFADE =============
// Verzeichnis für Antragsunterlagen (Scans/Anhänge zu Anträgen)
// Neuinstallation:  __DIR__ . '/Scans/'          → Scans/ liegt im Sitzungsverwaltung-Verzeichnis
// Altsystem/Legacy: __DIR__ . '/../Scans/'       → Scans/ liegt eine Ebene höher (Kompatibilität)
define('SCANS_DIR', __DIR__ . '/Scans/');

// ============= ZAHLUNGSFREIGABEN: ZUGANG ZUR EXTERNEN MITGLIEDERDATENBANK =============
// Nur nötig, wenn das Modul "Zahlungsfreigaben" die Abrechnungsdaten automatisch abrufen soll.
// Diese Werte gehören NUR in die lokale config.php (nicht ins Repository!).
// define('IQPLUS_BENUTZER', '');
// define('IQPLUS_PASSWORT', '');
// define('IQPLUS_ZIP_PASSWORT', '');
// define('IQPLUS_URL', 'https://db.mensa.de/buchhaltungsdaten');  // optional

// ============= TESTHILFE: ALS ANDERE MITGLIEDSNUMMER EINLOGGEN =============
// Liefert das SSO die links genannte MNr, wird stattdessen die rechts genannte eingeloggt (nur in dieser config.php wirksam).
// Zum Testen von Rollen (z. B. Kasse). Nach dem Testen wieder auskommentieren! Danach neu einloggen (Session beenden/Browser schließen).
// define('SSO_MNR_UMSETZUNG', ['12345' => '67890']);   // ['eigene MNr' => 'MNr, als die getestet wird']

// Tabs aktivieren/deaktivieren
define('ENABLE_DOCUMENTS_TAB', true);  // Dokumenten-Verwaltung aktivieren/deaktivieren

// ============= FEEDBACK-SYSTEM (für Testphase) =============
// Zeigt ein Akkordeon auf allen Seiten, in dem Benutzer Fehlermeldungen/Anmerkungen eintragen können
// Admins sehen alle Einträge, normale User nur ihre eigenen
define('ENABLE_FEEDBACK_SYSTEM', false);  // Auf true setzen während der Testphase

// ============= TABELLENNAMEN-KONFIGURATION =============
// Für Systeme MIT vorhandenem VTool: 'antraege', 'beschluesse', 'mvbeschluesse' (empfohlen)
// Für Clean-Installationen OHNE VTool: 'svantraege', 'svbeschluesse', 'svmvbeschluesse'
// Dies ermöglicht nahtlose Migration und Kompatibilität mit bestehenden Systemen
define('TABLE_ANTRAEGE', 'antraege');         // Tabelle für Anträge
define('TABLE_BESCHLUESSE', 'beschluesse');   // Tabelle für Beschlüsse
define('TABLE_MVBESCHLUESSE', 'mvbeschluesse'); // Tabelle für MV-Beschlüsse
define('TABLE_RESSORTS', 'ressortliste');     // Tabelle für Ressorts (VTool: 'ressortliste', Login-System: 'svressorts')
define('TABLE_RESSORTS_KEY', 'ID');           // Primärschlüssel der Ressort-Tabelle (VTool: 'ID' Rnn-String, Login-System: 'ID' Auto-Increment)
define('TABLE_RESSORTS_AKTIV', false);        // Hat die Ressort-Tabelle eine aktiv-Spalte? (VTool: false, Login-System: true)
define('TABLE_ANTRAEGE_HAS_ABSTIMMREGEL', false); // Hat die Anträge-Tabelle abstimmregel-Spalte? (VTool: false, Login-System: true)

// ============= VOREINSTELLUNGEN FÜR MEETINGS =============
// Kopfzeile: Vereinsname und Logo (unabhängig von MISS und von der Betriebsart, also auch im Adapterbetrieb).
// Ohne ORG_NAME steht dort "Sitzungsverwaltung", ohne ORG_LOGO das Standardzeichen (logo.php, Wappen mit dem Anfangsbuchstaben).
define('ORG_NAME', '');            // z. B. 'Musterverein e. V.'
define('ORG_LOGO', '');            // URL oder Pfad zum Logo, z. B. 'logo.png'

define('DEFAULT_MEETING_NAME', 'Vorstandssitzung');
define('DEFAULT_LOCATION', 'Online per Jitsi');
define('DEFAULT_VIDEO_LINK', 'https://meet.zurgo.de/');

// Zeitspanne in Stunden, wie lange nach Sitzungsende Änderungswünsche möglich sind
define('PROTOCOL_FEEDBACK_HOURS', 48); // 48 Stunden = 2 Tage

// ============= AGENDA-ERINNERUNGSMAIL =============
// Betreff der automatischen Tagesordnungsmail nach Antragsschluss
// Platzhalter: {meeting_name}, {meeting_date}, {meeting_time}
define('AGENDA_REMINDER_SUBJECT', 'Tagesordnung Jour Fixe Vorstand');
// Einleitungstext vor der Themenliste (überschreibbar pro Sitzung im Bearbeiten-Dialog)
// Platzhalter: {meeting_name}, {meeting_date}, {meeting_time}, {now_time}, {day} (= Heute / Morgen / Am TT.MM.JJJJ, je nach Sitzungstag)
define('AGENDA_REMINDER_INTRO', '{day} um {meeting_time} Uhr ist {meeting_name}. Die Tagesordnung ist - Stand heute {now_time} Uhr:');

// ============= E-MAIL-EINSTELLUNGEN (optional) =============
define('MAIL_ENABLED', false);  // E-Mail-Versand aktivieren/deaktivieren
define('MAIL_FROM', 'meetings@example.com');
define('MAIL_FROM_NAME', 'Sitzungstool');

// Mail-Backend auswählen:
// - 'mail':      Standard PHP mail() - funktioniert überall (empfohlen als Fallback)
// - 'phpmailer': PHPMailer library - besser für SMTP (siehe SMTP-Einstellungen unten)
// - 'queue':     Speichert Mails in Datenbank, Versand via Cronjob (siehe Queue-Einstellungen)
define('MAIL_BACKEND', 'mail');

// ============= KI-ZUSAMMENFASSUNG DER UNGELESENEN MAILS (optional) =============
// Leer = aus (in der Demo gibt es eine regelbasierte Beispiel-Zusammenfassung ohne externen Dienst).
// Mit Schluessel gehen Mailtexte auf Klick an die Claude API: vorher Auftragsverarbeitungsvertrag und Datenschutzhinweis klaeren!
define('MAIL_KI_API_KEY', '');
// Wer den Ueberblick nutzen darf, steht im Rechtekatalog (Recht mail.ki, Vorgabe: Stufe ueber 14, im Admin einstellbar).
// Optional zusaetzliche Einschraenkung zur Erprobung: nur diese E-Mail-Adressen (mehrere mit Komma). Leer = keine Einschraenkung.
define('MAIL_KI_NUTZER', '');

// ---- Mails direkt in KONA löschen und beantworten (nur mit Zustimmung der Person; Senden zusätzlich Recht "mail.senden", Vorgabe nur Admins) ----
// Alles optional; die Vorgaben passen zum Mensa-Mailserver. Absender ist immer die in KONA hinterlegte Mailadresse.
// define('MAIL_PAPIERKORB', 'Trash');       // Ordner für gelöschte Mails
// define('MAIL_GESENDET', 'Sent');          // Ordner für Kopien gesendeter Antworten
// define('MAIL_SMTP_HOST', '');             // leer = wie IMAP-Server
// define('MAIL_SMTP_PORT', 465);            // Vorgabe 465 (SSL/TLS); 587 = STARTTLS
// define('MAIL_SMTP_SICHERHEIT', 'ssl');      // 'ssl' | 'starttls' ('keine' nur für localhost)
// define('MAIL_SENDE_LIMIT', 50);           // höchstens so viele Mails je Person und Stunde
// define('MAIL_KI_MODEL', 'claude-haiku-5-5');
// Anderer Anbieter ueber eine Schnittstelle im OpenAI-Format (auch viele weitere Anbieter und lokale Server bieten sie an).
// Vorgabe ist 'anthropic'. Bei 'openai' sind MAIL_KI_URL und MAIL_KI_MODEL Pflicht, der Schluessel ist optional (z. B. lokaler Server).
// define('MAIL_KI_ANBIETER', 'openai');
// define('MAIL_KI_URL', 'https://api.openai.com/v1');        // Basisadresse oder volle Adresse bis /chat/completions
// define('MAIL_KI_MODEL', 'gpt-4o-mini');
// define('MAIL_KI_ANBIETER_NAME', 'OpenAI, L.L.C. (USA)');   // erscheint im Einwilligungstext
// define('MAIL_KI_ANBIETER_ORT', 'USA');                     // Standort der Verarbeitung, erscheint im Einwilligungstext

// ============= SMTP-EINSTELLUNGEN (nur für MAIL_BACKEND='phpmailer') =============
// Nur relevant wenn PHPMailer installiert ist (composer require phpmailer/phpmailer)
define('SMTP_HOST', '');           // z.B. 'smtp.example.com'
define('SMTP_PORT', 587);          // 587 (TLS) oder 465 (SSL) oder 25
define('SMTP_SECURE', 'tls');      // 'tls', 'ssl' oder '' (kein SSL)
define('SMTP_AUTH', false);        // true wenn SMTP-Authentifizierung erforderlich
define('SMTP_USER', '');           // SMTP-Benutzername
define('SMTP_PASS', '');           // SMTP-Passwort

// ============= LDAP-MITGLIEDERDATENBANK (optional) =============
// Wird im berechtigte_editor.php genutzt, um Vorname/Name/E-Mail per MNr
// aus dem LDAP-Verzeichnis vorzubefüllen.
// Verbindungslogik entspricht ldapsuche_neu() im VTool.
define('LDAP_ENABLED',      false);
define('LDAP_HOST',         'localhost');
define('LDAP_PORT',         389);
define('LDAP_BASE_DN',      'cn=aktive,ou=applications,dc=mensa,dc=de');
define('LDAP_BIND_DN',      'cn=aktive,ou=applications,dc=mensa,dc=de'); // Benutzername (Bind-DN)
define('LDAP_BIND_PW',      '');                                            // Passwort eintragen
define('LDAP_MNR_ATTR',     'uid');             // Attribut, das die MNr enthält
define('LDAP_VORNAME_ATTR', 'givenname');       // lowercase – so liefert ldap_get_entries()
define('LDAP_NAME_ATTR',    'sn');
define('LDAP_EMAIL_ATTR',   'mail');

// ============= QUEUE-EINSTELLUNGEN (nur für MAIL_BACKEND='queue') =============
// Mails werden in mail_queue Tabelle gespeichert und via Cronjob versendet
// Cronjob Setup: */5 * * * * /usr/bin/php /pfad/zu/process_mail_queue.php >> /var/log/mail_queue.log 2>&1
define('MAIL_QUEUE_BATCH_SIZE', 10);    // Anzahl Mails pro Cronjob-Durchlauf
define('MAIL_QUEUE_DELAY', 1);          // Sekunden Pause zwischen einzelnen Mails
define('MAIL_QUEUE_MAX_ATTEMPTS', 3);   // Max. Zustellversuche pro Mail

// ============= WEITERE EINSTELLUNGEN =============
define('TOP_CONFIDENTIAL_START', 101);  // Ab welcher TOP-Nummer ist es vertraulich
define('DEBUG_MODE', IS_LOCAL);  // Automatisch aktiviert in lokaler Umgebung

// ============= STANDALONE-SKRIPTE =============
// Pfad zu standalone-Skripten (für externe Teilnehmer ohne Login)
// Kann sein: '/' (root), '/Sitzungsverwaltung', '/public' etc.
// Der Verzeichnisname ist frei wählbar und gehört nur in diese Datei: z. B. '/Sitzungsverwaltung' im Adapterbetrieb (Mensa),
// '/KONA' bei einer eigenständigen Installation. Im Programm selbst steht der Name nirgends fest.
// Wichtig: Dieses Verzeichnis darf NICHT durch .htaccess passwortgeschützt sein!
define('STANDALONE_PATH', '/Sitzungsverwaltung');

// ============= RÜCKWEG ZUM EINSTIEG =============
// Adresse von MISS oder der Landingpage des Vereins: in der Navigation erscheint ein Knopf "← MISS". Leer lassen, wenn es keinen Einstieg gibt.
// define('PORTAL_URL', '/MISS/');

// Wohin nach dem Abmelden? Leer lassen: im SSO-Betrieb erscheint eine "Abgemeldet"-Seite, sonst die Anmeldeseite.
// define('KONA_LOGOUT_URL', 'https://example.org/');
// define('PORTAL_NAME', 'MISS');

// ============= DEMO-MODUS =============
// WICHTIG: Auf dem echten Produktivserver auf false setzen!
// true  = Demo-Funktionen sind verfügbar (Datenbank-Reset-Button, Demo-Daten-Import)
// false = Produktivbetrieb, keine Demo-Funktionen
define('DEMO_MODE_ENABLED', true);  // ÄNDERN SIE DIES AUF false FÜR PRODUKTIVBETRIEB!

// ============= SYSTEM-ADMIN-PASSWORT =============
// Passwort für sensible Systemfunktionen (Admin-Bereiche Rechte/Aufbau/Module/System, Import/Export/Backup/Restore)
// Leer = diese Bereiche und Werkzeuge sind gesperrt (in der Demo: Änderungen nie möglich).
// Für den Betrieb hier in der echten config.php (nie im Repository) ein eigenes, sicheres Passwort eintragen.
define('SYSTEM_ADMIN_PASSWORD', '');

// Rollen-Definitionen
define('ROLES_CONFIDENTIAL_ACCESS', ['vorstand', 'gf', 'assistenz']); // Rollen mit Zugriff auf vertrauliche TOPs

// ============= ZEITZONE SETZEN =============
date_default_timezone_set(TIMEZONE);

// ============= DEBUG MODE =============
// TEMPORÄR: Error Reporting IMMER aktiviert für Debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// ============= SESSION-KONFIGURATION =============
// Session-Konfiguration wird zentral aus session_config.php geladen
// (Diese Datei wird VOR session_start() in index.php und allen anderen Dateien included)
// Die Konfiguration ist in session_config.php definiert (15 Tage Laufzeit)

// ============= FOOTER-KONFIGURATION =============
define('FOOTER_COPYRIGHT', '&copy; Dr. Hermann Meier, Horstmannsmühle 1a, 42781 Haan Tel. 02129 379 2870 eMail meier@zurgo.de');
define('FOOTER_IMPRESSUM_URL', 'https://geschäftsordnung.com/?page_id=53');
define('FOOTER_DATENSCHUTZ_URL', 'https://geschäftsordnung.com/?page_id=54');

// ============= PDO-DATENBANKVERBINDUNG =============
// Zentrale PDO-Verbindung für alle Skripte
// Vermeidet redundante Definitionen in einzelnen Dateien
if (file_exists(__DIR__ . '/audit_loader.php')) {
    require_once __DIR__ . '/audit_loader.php';
}
try {
    $pdo = class_exists('AuditPDO')
        ? new AuditPDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        )
        : new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
} catch (PDOException $e) {
    // Fehlerbehandlung: Im Produktivbetrieb generische Meldung
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        die("Datenbankverbindung fehlgeschlagen: " . $e->getMessage());
    } else {
        die("Datenbankverbindung fehlgeschlagen. Bitte kontaktieren Sie den Administrator.");
    }
}

?>
