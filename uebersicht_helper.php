<?php
/**
 * uebersicht_helper.php - Übersichtsseite (Landingpage): offene Aufgaben, Termine, Abwesenheiten, persönliche Linkliste
 *
 * Die Linkliste gibt es als Vorgabe (Tabelle svlinks_vorgabe, im Admin gepflegt). Beim ersten Aufruf eines Users wird sie in
 * seine eigene Liste (svlinks) kopiert; ab dann ändert er sie selbst.
 */
require_once __DIR__ . '/offen_helper.php';

function uebersicht_tabellen($pdo): void {
    static $ok = false;
    if ($ok) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS svlinks_vorgabe (
        id INT AUTO_INCREMENT PRIMARY KEY, titel VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, sort INT NOT NULL DEFAULT 0
    ) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS svlinks (
        id INT AUTO_INCREMENT PRIMARY KEY, member_id INT NOT NULL, titel VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, sort INT NOT NULL DEFAULT 0,
        INDEX idx_member (member_id)
    ) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS svlinks_init (
        member_id INT PRIMARY KEY, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");
    $ok = true;
}

/** Nur http(s)-Adressen und interne Pfade (index.php…, ?tab=…, /…) sind erlaubt – nie javascript: o.ä. */
function uebersicht_url_ok(string $u): bool {
    $u = trim($u);
    return $u !== '' && strlen($u) <= 500 && (bool)preg_match('~^(https?://[^\s]+|\?[^\s]*|/[^\s]*|[A-Za-z0-9_\-]+\.php[^\s]*)$~i', $u);
}

/** Beim ersten Aufruf die Vorgaben in die eigene Liste kopieren */
function uebersicht_links_holen($pdo, int $mid): array {
    uebersicht_tabellen($pdo);
    $st = $pdo->prepare("INSERT IGNORE INTO svlinks_init (member_id) VALUES (?)");
    $st->execute([$mid]);
    if ($st->rowCount() > 0) {   // erster Aufruf
        $pdo->prepare("INSERT INTO svlinks (member_id, titel, url, sort) SELECT ?, titel, url, sort FROM svlinks_vorgabe")->execute([$mid]);
    }
    $st = $pdo->prepare("SELECT id, titel, url FROM svlinks WHERE member_id = ? ORDER BY sort, id");
    $st->execute([$mid]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Vorgaben als Text "Titel | URL" je Zeile (Admin) */
function uebersicht_vorgaben_text($pdo): string {
    uebersicht_tabellen($pdo);
    $z = [];
    foreach ($pdo->query("SELECT titel, url FROM svlinks_vorgabe ORDER BY sort, id")->fetchAll(PDO::FETCH_ASSOC) as $r) $z[] = $r['titel'] . ' | ' . $r['url'];
    return implode("\n", $z);
}

/** Speichert die Vorgaben (ersetzt alle); gibt Liste ungültiger Zeilen zurück */
function uebersicht_vorgaben_speichern($pdo, string $text): array {
    uebersicht_tabellen($pdo);
    $fehler = []; $zeilen = [];
    foreach (preg_split('/\r?\n/', $text) as $i => $z) {
        $z = trim($z);
        if ($z === '') continue;
        $p = array_map('trim', explode('|', $z, 2));
        if (count($p) !== 2 || $p[0] === '' || !uebersicht_url_ok($p[1])) { $fehler[] = 'Zeile ' . ($i + 1) . ': ' . $z; continue; }
        $zeilen[] = [mb_substr($p[0], 0, 120), $p[1]];
    }
    if ($fehler) return $fehler;
    $pdo->beginTransaction();
    $pdo->exec("DELETE FROM svlinks_vorgabe");
    $ins = $pdo->prepare("INSERT INTO svlinks_vorgabe (titel, url, sort) VALUES (?, ?, ?)");
    foreach ($zeilen as $n => $r) $ins->execute([$r[0], $r[1], $n]);
    $pdo->commit();
    return [];
}

function uebersicht_csrf(): string {
    if (empty($_SESSION['ue_csrf'])) $_SESSION['ue_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['ue_csrf'];
}

/** Formulare der Linkliste (vor jeder Ausgabe aufrufen); leitet bei Erfolg um, sonst Fehlertext */
function uebersicht_post_verarbeiten($pdo, array $user): string {
    $mid = (int)($user['member_id'] ?? 0);
    if ($mid <= 0) return '';
    if (!hash_equals(uebersicht_csrf(), (string)($_POST['csrf'] ?? ''))) return 'Ungültige Anfrage.';
    uebersicht_links_holen($pdo, $mid);   // sorgt dafür, dass die Vorgaben vorher kopiert sind
    $a = $_POST['aktion'] ?? '';
    $titel = trim((string)($_POST['titel'] ?? ''));
    $url = trim((string)($_POST['url'] ?? ''));
    if ($a === 'link_neu' || $a === 'link_speichern') {
        if ($titel === '' || !uebersicht_url_ok($url)) return 'Bitte Titel und eine gültige Adresse (https://… oder interne Seite) angeben.';
        $titel = mb_substr($titel, 0, 120);
        if ($a === 'link_neu') {
            $max = $pdo->prepare("SELECT COALESCE(MAX(sort), 0) + 1 FROM svlinks WHERE member_id = ?"); $max->execute([$mid]);
            $pdo->prepare("INSERT INTO svlinks (member_id, titel, url, sort) VALUES (?, ?, ?, ?)")->execute([$mid, $titel, $url, (int)$max->fetchColumn()]);
        } else {
            $pdo->prepare("UPDATE svlinks SET titel = ?, url = ? WHERE id = ? AND member_id = ?")->execute([$titel, $url, (int)($_POST['id'] ?? 0), $mid]);
        }
    } elseif ($a === 'link_loeschen') {
        $pdo->prepare("DELETE FROM svlinks WHERE id = ? AND member_id = ?")->execute([(int)($_POST['id'] ?? 0), $mid]);
    } else {
        return '';
    }
    header('Location: index.php?tab=uebersicht' . (!empty($_POST['edit']) ? '&edit=1' : ''));
    exit;
}

/** Offene Aufgaben: Liste von ['icon','text','link'] mit direktem Sprung */
function uebersicht_aufgaben($pdo, array $user): array {
    $o = sv_offen_zaehlen($pdo, $user);
    $mid = (int)$user['member_id'];
    $r = [];
    $mod = function ($k) use ($pdo) { return sv_module_enabled($pdo, $k); };

    if ($mod('proposals')) {
        try {
            foreach ($pdo->query("SELECT * FROM " . TABLE_ANTRAEGE . " WHERE antrnr LIKE 'B%'")->fetchAll() as $a) {
                for ($i = 1; $i <= 6; $i++) {
                    if (($a["VName$i"] ?? null) == $mid && in_array((int)($a["Votum$i"] ?? 0), [0, 5], true)) {
                        $r[] = ['🗳️', 'Abstimmung offen: ' . $a['antrnr'] . ' – ' . mb_substr((string)$a['titel'], 0, 60), 'abstimmungen.php?antrnr=' . urlencode($a['antrnr'])];
                        break;
                    }
                }
            }
            // in den letzten 24 Stunden gestellte Anträge (b_date hat nur das Datum: heute und gestern)
            $st = $pdo->query("SELECT antrnr, titel FROM " . TABLE_ANTRAEGE . " WHERE b_date >= DATE_SUB(CURDATE(), INTERVAL 1 DAY) ORDER BY b_date DESC, antrnr DESC LIMIT 5");
            foreach ($st->fetchAll() as $a) $r[] = ['🆕', 'Neuer Antrag: ' . $a['antrnr'] . ' – ' . mb_substr((string)$a['titel'], 0, 60), 'antrag_ansehen.php?antrnr=' . urlencode($a['antrnr'])];
        } catch (Throwable $e) {}
    }
    if ($o['meetings'] > 0) {
        try {
            $st = $pdo->prepare("SELECT m.meeting_id, m.meeting_name, m.meeting_date FROM svmeetings m
                INNER JOIN svmeeting_participants mp ON mp.meeting_id = m.meeting_id AND mp.member_id = ?
                WHERE m.status IN ('preparation','active') AND DATE(m.meeting_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY) ORDER BY m.meeting_date");
            $st->execute([$mid]);
            foreach ($st->fetchAll() as $m) {
                $heute = date('Y-m-d', strtotime($m['meeting_date'])) === date('Y-m-d');
                $r[] = ['📅', ($heute ? 'Heute' : 'Morgen') . ' Sitzung: ' . $m['meeting_name'] . ' (' . date('H:i', strtotime($m['meeting_date'])) . ' Uhr)', '?tab=agenda&meeting_id=' . (int)$m['meeting_id']];
            }
        } catch (Throwable $e) {}
    }
    if ($o['todos'] > 0) $r[] = ['✅', $o['todos'] . ($o['todos'] == 1 ? ' Aufgabe' : ' Aufgaben') . ' offen unter Erledigen', '?tab=todos'];
    if ($o['termine'] > 0 && sv_tab_erlaubt($pdo, $user, 'termine')) $r[] = ['📆', $o['termine'] . ($o['termine'] == 1 ? ' offene Terminanfrage' : ' offene Terminanfragen'), '?tab=termine'];
    if ($o['opinion'] > 0 && $mod('opinion')) $r[] = ['📊', $o['opinion'] . ($o['opinion'] == 1 ? ' Meinungsbild wartet' : ' Meinungsbilder warten') . ' auf deine Teilnahme', '?tab=opinion'];
    if ($mod('beitritte')) {
        require_once __DIR__ . '/beitritte_helper.php';
        if (beitritte_darf_tab_sehen($user, $pdo) && beitritte_menue_rot($pdo, $user)) $r[] = ['🤝', 'Bei den Beitritten stehen Entscheidungen an', '?tab=beitritte'];
    }
    if ($mod('freigaben')) {
        require_once __DIR__ . '/freigaben_helper.php';
        if (freigaben_darf_tab_sehen($user) && freigaben_darf_freigeben($user)) {
            $n = freigaben_anzahl_offen($pdo, $user);
            if ($n > 0) $r[] = ['💶', $n . ($n == 1 ? ' Zahlung wartet' : ' Zahlungen warten') . ' auf deine Freigabe', '?tab=freigaben'];
        }
    }
    if ($o['notifications'] > 0) $r[] = ['🔔', $o['notifications'] . ' ungelesene Nachricht' . ($o['notifications'] == 1 ? '' : 'en'), 'meine_benachrichtigungen.php'];
    return $r;
}

/** Anstehende Termine: nächste Sitzungen und feststehende Termine (max. $max) */
function uebersicht_termine($pdo, array $user, int $max = 6): array {
    $mid = (int)$user['member_id'];
    try {
        $st = $pdo->prepare("
            (SELECT 'meeting' AS typ, m.meeting_id AS id, m.meeting_name AS titel, m.meeting_date AS zeit
             FROM svmeetings m INNER JOIN svmeeting_participants mp ON m.meeting_id = mp.meeting_id
             WHERE mp.member_id = ? AND m.meeting_date >= NOW() AND m.status IN ('preparation','active'))
            UNION ALL
            (SELECT 'poll', p.poll_id, p.title, pd.suggested_date
             FROM svpolls p INNER JOIN svpoll_participants pp ON p.poll_id = pp.poll_id
             INNER JOIN svpoll_dates pd ON p.final_date_id = pd.date_id
             WHERE pp.member_id = ? AND p.status = 'finalized' AND p.meeting_id IS NULL AND pd.suggested_date >= NOW())
            ORDER BY zeit ASC");
        $st->execute([$mid, $mid]);
        $seen = []; $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $k = $t['typ'] . $t['id'];
            if (isset($seen[$k])) continue;
            $seen[$k] = 1; $out[] = $t;
            if (count($out) >= $max) break;
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

/** Aktuelle und kommende Abwesenheiten (max. $max) */
function uebersicht_abwesenheiten($pdo, int $max = 8): array {
    if (!sv_module_enabled($pdo, 'vertretung') || !function_exists('get_absences_with_names')) return [];
    try { return array_slice(get_absences_with_names($pdo, "a.end_date >= CURDATE()"), 0, $max); } catch (Throwable $e) { return []; }
}
