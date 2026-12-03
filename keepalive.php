<?php
/**
 * keepalive.php - Hält die Session offen und meldet, ob sie noch gültig ist.
 * Wird von keepalive.js auf Bearbeitungsseiten regelmäßig aufgerufen.
 * Antwort: 200 {"ok":true} (angemeldet) bzw. 401 {"ok":false} (Session abgelaufen)
 */
require_once 'session_config.php';
session_start();   // aktualisiert die Zugriffszeit der Session-Datei -> kein Verfall durch Garbage Collection
$angemeldet = isset($_SESSION['member_id']);
session_write_close();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
http_response_code($angemeldet ? 200 : 401);
echo json_encode(['ok' => $angemeldet]);
