<?php
/**
 * process_projektbewertung.php - Verarbeitung (Speichern, Import, CSV-Export) - wird VOR der HTML-Ausgabe geladen
 */
require_once __DIR__ . '/projektbewertung_helper.php';
// Fehlen neuere Einstellungen in einer älteren projektbewertung_helper.php, gelten diese Standardwerte
if (!defined('PB_FARBEN'))    define('PB_FARBEN', true);
if (!defined('PB_AUTOSAVE'))  define('PB_AUTOSAVE', true);
pb_tabellen_sicherstellen($pdo);
$pb_zugriff = pb_zugriff($current_user);
$pb_redirect = 'index.php?tab=projekte';

if (!$pb_zugriff['sehen']) return;

// CSV-Export der Einzeldaten (nur Testpersonen/Verantwortliche)
if (isset($_GET['csv']) && $pb_zugriff['admin']) {
    $csv = pb_csv($pdo);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="projektbewertung_runde' . PB_RUNDE . '_' . date('Ymd') . '.csv"');
    echo $csv;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

// Automatisches Speichern eines einzelnen Projekts (Ajax, Antwort als JSON)
if (isset($_POST['pb_auto'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!PB_AUTOSAVE || !pb_eingabe_offen()) { echo json_encode(['ok' => false, 'fehler' => 'Eingabe nicht möglich']); exit; }
    try {
        if (isset($_POST['gesamt'])) {   // Gesamtkommentar zur Umfrage
            pb_gesamt_speichern($pdo, (int)$current_user['member_id'], $_POST['gesamt']);
            echo json_encode(['ok' => true, 'status' => 'gespeichert']);
            exit;
        }
        $r = pb_einzel_speichern($pdo, (int)$current_user['member_id'], (string)($_POST['item'] ?? ''), $_POST['aufwand'] ?? '', $_POST['nutzen'] ?? '', $_POST['kommentar'] ?? '');
        echo json_encode(['ok' => $r !== 'unbekannt', 'status' => $r]);
    } catch (Throwable $e) {
        error_log('Projektbewertung Autosave: ' . $e->getMessage());
        echo json_encode(['ok' => false, 'fehler' => 'Speichern fehlgeschlagen']);
    }
    exit;
}

// Bewertungen speichern
if (isset($_POST['pb_speichern'])) {
    if (!pb_eingabe_offen()) {
        header('Location: ' . $pb_redirect . '&msg=pb_geschlossen');
        exit;
    }
    try {
        if (isset($_POST['gesamt_kommentar'])) pb_gesamt_speichern($pdo, (int)$current_user['member_id'], $_POST['gesamt_kommentar']);
        [$ae, $lo] = pb_vorschlaege_aendern($pdo, $_POST, $current_user);
        $v = pb_vorschlaege_speichern($pdo, $_POST, (int)$current_user['member_id']);
        [$n, $d] = pb_bewertungen_speichern($pdo, (int)$current_user['member_id'], $_POST);
        header('Location: ' . $pb_redirect . '&msg=pb_gespeichert&n=' . $n . '&v=' . $v . '&ae=' . $ae . '&lo=' . $lo);
    } catch (Throwable $e) {
        error_log('Projektbewertung speichern: ' . $e->getMessage());
        header('Location: ' . $pb_redirect . '&msg=pb_fehler');
    }
    exit;
}

// Import der Projektliste (Excel/CSV)
if (isset($_POST['pb_import']) && $pb_zugriff['admin']) {
    try {
        if (empty($_FILES['pb_datei']['tmp_name']) || $_FILES['pb_datei']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Keine Datei hochgeladen.');
        }
        $name = strtolower($_FILES['pb_datei']['name']);
        $rows = preg_match('/\.xlsx$/', $name) ? pb_xlsx_lesen($_FILES['pb_datei']['tmp_name']) : pb_csv_lesen($_FILES['pb_datei']['tmp_name']);
        $projekte = pb_zeilen_zu_projekten($rows);
        [$neu, $akt] = pb_projekte_importieren($pdo, $projekte);
        header('Location: ' . $pb_redirect . '&msg=pb_import&neu=' . $neu . '&akt=' . $akt);
    } catch (Throwable $e) {
        header('Location: ' . $pb_redirect . '&msg=pb_importfehler&t=' . urlencode($e->getMessage()));
    }
    exit;
}
