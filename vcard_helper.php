<?php
/** vcard_helper.php - gespeicherte Angaben der Visitenkarte (?tab=vcard) */

function vcard_tabelle(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS svvcard_daten (
        member_id INT NOT NULL PRIMARY KEY,
        daten TEXT NOT NULL,
        geaendert_am DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Eigene Angaben für die Visitenkarte (vCard)'");
}

const VCARD_FELDER = ['first', 'last', 'org', 'title', 'email', 'tel', 'mobil', 'adr', 'url'];

function vcard_laden(PDO $pdo, int $mid): array {
    try {
        vcard_tabelle($pdo);
        $st = $pdo->prepare("SELECT daten FROM svvcard_daten WHERE member_id = ?");
        $st->execute([$mid]);
        $j = json_decode((string)$st->fetchColumn(), true);
        return is_array($j) ? $j : [];
    } catch (Throwable $e) { return []; }
}

/** Klartext der Funktion bzw. Rolle (wie in der Demo-Auswahl und auf der MISS-Startseite) */
function vcard_funktion_klartext(array $user): string {
    $fkt = ['Vo' => 'Vorstand', 'FVo' => 'Finanzvorstand', 'FVv' => 'Vorstand Finanzverwaltung', 'GF' => 'Geschäftsführung',
        'VA' => 'Vorstandsassistenz', 'SV' => 'Assistenz Sitzungsverwaltung', 'RL' => 'Ressortleitung', 'PL' => 'Projektleitung', 'FP' => 'Finanzprüfung',
        'AD' => 'Technik-Admin', 'Ka' => 'Kasse', 'Vx' => 'ehemaliger Vorstand', 'Rx' => 'ehemalige Ressortleitung', 'Xx' => 'ehemaliges Mitglied'];
    $rol = ['vorstand' => 'Vorstand', 'gf' => 'Geschäftsführung', 'assistenz' => 'Assistenz', 'fuehrungsteam' => 'Führungsteam', 'aktive' => 'Aktives Mitglied', 'mitglied' => 'Mitglied'];
    $f = (string)($user['funktion'] ?? '');
    if ($f !== '' && isset($fkt[$f])) return $fkt[$f];
    $r = (string)($user['role_display'] ?? '');
    return $r !== '' ? $r : ($rol[strtolower((string)($user['role'] ?? ''))] ?? '');
}

/** POST-Verarbeitung (vor jeder Ausgabe): speichern oder auf die Vorgabe zurücksetzen */
function vcard_post(PDO $pdo, array $user): void {
    if (($_GET['tab'] ?? '') !== 'vcard' || $_SERVER['REQUEST_METHOD'] !== 'POST') return;
    require_once __DIR__ . '/mail_imap.php';   // mail_csrf()
    if (!hash_equals(mail_csrf(), (string)($_POST['csrf'] ?? ''))) { $_SESSION['vcard_flash'] = ['fehler', 'Sitzung abgelaufen, bitte noch einmal speichern.']; header('Location: index.php?tab=vcard'); exit; }
    $mid = (int)($user['member_id'] ?? 0);
    vcard_tabelle($pdo);
    if (isset($_POST['zuruecksetzen'])) {
        $pdo->prepare("DELETE FROM svvcard_daten WHERE member_id = ?")->execute([$mid]);
        $_SESSION['vcard_flash'] = ['ok', 'Die gespeicherten Angaben wurden gelöscht; es gelten wieder die Vorgaben aus KONA.'];
    } else {
        $d = [];
        foreach (VCARD_FELDER as $k) $d[$k] = mb_substr(trim(str_replace(["\r", "\n"], ' ', (string)($_POST[$k] ?? ''))), 0, 200);
        $pdo->prepare("INSERT INTO svvcard_daten (member_id, daten, geaendert_am) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE daten = VALUES(daten), geaendert_am = NOW()")
            ->execute([$mid, json_encode($d, JSON_UNESCAPED_UNICODE)]);
        $_SESSION['vcard_flash'] = ['ok', 'Deine Angaben sind gespeichert.'];
    }
    header('Location: index.php?tab=vcard');
    exit;
}
