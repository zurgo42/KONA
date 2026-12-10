<?php
/**
 * keepalive.php - Hält die Session offen und meldet, ob sie noch gültig ist.
 * Wird von keepalive.js auf Bearbeitungsseiten regelmäßig aufgerufen.
 * Antwort: 200 {"ok":true} (angemeldet) bzw. 401 {"ok":false} (Session abgelaufen)
 */
require_once 'session_config.php';
session_start();   // aktualisiert die Zugriffszeit der Session-Datei -> kein Verfall durch Garbage Collection
$angemeldet = isset($_SESSION['member_id']);
$member_id = $_SESSION['member_id'] ?? null;
session_write_close();

// Offenen Antrag (Entwurf, Präfix A) des Nutzers als "in Bearbeitung" markieren:
// Sonst löscht die Stub-Bereinigung (pseudo_cron / cron_notifications) einen noch leeren Antrag,
// an dem gerade geschrieben wird, und das Speichern endet mit "Antrag nicht gefunden".
$antrnr = $_GET['antrnr'] ?? '';
if ($angemeldet && $antrnr !== '' && preg_match('/^A[0-9A-Za-z_-]{1,30}$/', $antrnr)) {
    try {
        require_once 'config.php';
        if (defined('TABLE_ANTRAEGE')) {
            $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->prepare("UPDATE " . TABLE_ANTRAEGE . " SET lzugriff = NOW() WHERE antrnr = ? AND antrst = ?")
                ->execute([$antrnr, $member_id]);
        }
    } catch (Throwable $e) {
        error_log('keepalive: lzugriff nicht aktualisiert: ' . $e->getMessage());
    }
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
http_response_code($angemeldet ? 200 : 401);
echo json_encode(['ok' => $angemeldet]);
