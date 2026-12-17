<?php
/**
 * download_scan.php - Geschützter Download für Antragsunterlagen aus Scans/
 *
 * Pfad zum Scans-Verzeichnis wird über SCANS_DIR aus config.php gesteuert.
 * Nur eingeloggte User dürfen herunterladen.
 */

require_once 'session_config.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!defined('SCANS_DIR')) require_once __DIR__ . '/config.php';

if (!isset($_SESSION['member_id'])) {
    header('HTTP/1.1 403 Forbidden');
    exit('Zugriff verweigert – bitte einloggen.');
}

$raw = $_GET['f'] ?? '';

$fg_dir = '';
// Belege der Zahlungsfreigaben: nur für Berechtigte des Moduls (Freigebende, Kasse, Vorstand, Finanzprüfer ...)
if (isset($pdo) && is_file(__DIR__ . '/freigaben_helper.php')) {
    try {
        $fg_st = $pdo->prepare("SELECT 1 FROM freigabe WHERE scan1 = ? OR scan2 = ? OR scan3 = ? OR scan4 = ? LIMIT 1");
        $fg_name = basename($raw);
        $fg_st->execute([$fg_name, $fg_name, $fg_name, $fg_name]);
        if ($fg_st->fetchColumn()) {
            require_once __DIR__ . '/member_functions.php';
            require_once __DIR__ . '/freigaben_helper.php';
            $fg_u = get_member_by_id($pdo, $_SESSION['member_id']);
            $fg_eigen = false;
            if ($fg_u && freigaben_ist_ehemalig($fg_u)) {   // Ehemalige: nur Belege der eigenen Vorgänge
                $fg_st2 = $pdo->prepare("SELECT 1 FROM freigabe WHERE (scan1 = ? OR scan2 = ? OR scan3 = ? OR scan4 = ?) AND ? IN (f1, f2, f3, f4, f5, f6) LIMIT 1");
                $fg_st2->execute([$fg_name, $fg_name, $fg_name, $fg_name, (int)$fg_u['member_id']]);
                $fg_eigen = (bool)$fg_st2->fetchColumn();
            }
            if (!$fg_u || (!freigaben_darf_liste($fg_u) && !$fg_eigen)) {
                header('HTTP/1.1 403 Forbidden');
                exit('Zugriff verweigert.');
            }
            $fg_dir = freigaben_beleg_dir($pdo);   // eigenes Belegverzeichnis (Admin-Einstellung)
        }
    } catch (\Throwable $e) {
        // Tabelle freigabe existiert nicht (Modul nicht genutzt): normale Prüfung
    }
}

// Sicherheit: Nur Dateien aus Scans/ erlaubt, keine Pfad-Traversal
$filename = basename($raw); // Entfernt jedes Verzeichnis
if ($filename === '' || $filename === '.' || $filename === '..') {
    header('HTTP/1.1 400 Bad Request');
    exit('Ungültiger Dateiname.');
}

$scans_dir = false; $realpath = false;
foreach (array_unique(array_filter([$fg_dir, rtrim(SCANS_DIR, '/\\')])) as $cand) {
    $rp = realpath($cand . DIRECTORY_SEPARATOR . $filename);
    if ($rp !== false && is_file($rp)) { $realpath = $rp; $scans_dir = realpath($cand); break; }
}

// Sicherstellen, dass die Datei wirklich im Scans-Verzeichnis liegt
if ($realpath === false || $scans_dir === false || strpos($realpath, $scans_dir . DIRECTORY_SEPARATOR) !== 0) {
    header('HTTP/1.1 404 Not Found');
    exit('Datei nicht gefunden.');
}

if (!is_file($realpath) || !is_readable($realpath)) {
    header('HTTP/1.1 404 Not Found');
    exit('Datei nicht gefunden.');
}

// MIME-Typ ermitteln
$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mime_types = [
    'pdf'  => 'application/pdf',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xls'  => 'application/vnd.ms-excel',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'doc'  => 'application/msword',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'txt'  => 'text/plain',
    'csv'  => 'text/csv',
    'zip'  => 'application/zip',
];
$mime = $mime_types[$ext] ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . addslashes($filename) . '"');
header('Content-Length: ' . filesize($realpath));
header('Cache-Control: private, max-age=3600');
readfile($realpath);
exit;
