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
    $pdo->exec("CREATE TABLE IF NOT EXISTS svlinks (
        id INT AUTO_INCREMENT PRIMARY KEY, member_id INT NOT NULL, gruppe VARCHAR(60) NOT NULL DEFAULT '', titel VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, sort INT NOT NULL DEFAULT 0,
        INDEX idx_member (member_id)
    ) DEFAULT CHARSET=utf8mb4");
    if (!$pdo->query("SHOW COLUMNS FROM svlinks LIKE 'gruppe'")->fetch()) $pdo->exec("ALTER TABLE svlinks ADD COLUMN gruppe VARCHAR(60) NOT NULL DEFAULT '' AFTER member_id");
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

/**
 * Vorgabe als Text: je Zeile "Titel | Adresse"; eine Zeile "# Gruppenname" beginnt eine Gruppe.
 * Gibt [Zeilen [gruppe, titel, url], Fehlerzeilen] zurück.
 */
function uebersicht_vorgaben_parsen(string $text): array {
    $rows = []; $fehler = []; $gruppe = '';
    foreach (preg_split('/\r?\n/', $text) as $i => $z) {
        $z = trim($z);
        if ($z === '') continue;
        if ($z[0] === '#') { $gruppe = mb_substr(trim(ltrim($z, '# ')), 0, 60); continue; }
        $p = array_map('trim', explode('|', $z, 2));
        if (count($p) !== 2 || $p[0] === '' || !uebersicht_url_ok($p[1])) { $fehler[] = 'Zeile ' . ($i + 1) . ': ' . $z; continue; }
        $rows[] = [$gruppe, mb_substr($p[0], 0, 120), $p[1]];
    }
    return [$rows, $fehler];
}

function uebersicht_vorgaben_text($pdo): string {
    try { $s = $pdo->prepare("SELECT config_value FROM svconfig WHERE config_key = 'uebersicht_links_vorgabe'"); $s->execute(); return (string)$s->fetchColumn(); }
    catch (Throwable $e) { return ''; }
}

/** Speichert die Vorgabe; gibt ungültige Zeilen zurück (dann wird nichts gespeichert) */
function uebersicht_vorgaben_speichern($pdo, string $text): array {
    [, $fehler] = uebersicht_vorgaben_parsen($text);
    if ($fehler) return $fehler;
    $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                   VALUES ('uebersicht_links_vorgabe', ?, 'text', 'Übersicht: Vorgabe der Linkliste (Zeilen: Titel | Adresse; # Gruppe)', 'uebersicht')
                   ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)")->execute([trim($text)]);
    return [];
}

/** Beim ersten Aufruf die Vorgabe in die eigene Liste kopieren */
function uebersicht_links_holen($pdo, int $mid): array {
    uebersicht_tabellen($pdo);
    $st = $pdo->prepare("INSERT IGNORE INTO svlinks_init (member_id) VALUES (?)");
    $st->execute([$mid]);
    if ($st->rowCount() > 0) {   // erster Aufruf
        [$rows] = uebersicht_vorgaben_parsen(uebersicht_vorgaben_text($pdo));
        $ins = $pdo->prepare("INSERT INTO svlinks (member_id, gruppe, titel, url, sort) VALUES (?, ?, ?, ?, ?)");
        foreach ($rows as $n => [$g, $ti, $u]) $ins->execute([$mid, $g, $ti, $u, $n]);
    }
    $st = $pdo->prepare("SELECT id, gruppe, titel, url FROM svlinks WHERE member_id = ? ORDER BY sort, id");
    $st->execute([$mid]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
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
    $gruppe = mb_substr(trim((string)($_POST['gruppe'] ?? '')), 0, 60);
    if ($a === 'link_neu' || $a === 'link_speichern') {
        if ($titel === '' || !uebersicht_url_ok($url)) return 'Bitte Titel und eine gültige Adresse (https://… oder interne Seite) angeben.';
        $titel = mb_substr($titel, 0, 120);
        if ($a === 'link_neu') {
            $max = $pdo->prepare("SELECT COALESCE(MAX(sort), 0) + 1 FROM svlinks WHERE member_id = ?"); $max->execute([$mid]);
            $pdo->prepare("INSERT INTO svlinks (member_id, gruppe, titel, url, sort) VALUES (?, ?, ?, ?, ?)")->execute([$mid, $gruppe, $titel, $url, (int)$max->fetchColumn()]);
        } else {
            $pdo->prepare("UPDATE svlinks SET gruppe = ?, titel = ?, url = ? WHERE id = ? AND member_id = ?")->execute([$gruppe, $titel, $url, (int)($_POST['id'] ?? 0), $mid]);
        }
    } elseif ($a === 'link_loeschen') {
        $pdo->prepare("DELETE FROM svlinks WHERE id = ? AND member_id = ?")->execute([(int)($_POST['id'] ?? 0), $mid]);
    } else {
        return '';
    }
    header('Location: index.php?tab=uebersicht' . (!empty($_POST['edit']) ? '&edit=1' : ''));
    exit;
}

/** Offene Aufgaben, je Art EINE Zeile: ['text' (HTML), 'knopf', 'link'] */
function uebersicht_aufgaben($pdo, array $user): array {
    $o = sv_offen_zaehlen($pdo, $user);
    $mid = (int)$user['member_id'];
    $r = [];
    $mod = function ($k) use ($pdo) { return sv_module_enabled($pdo, $k); };
    $zeile = function ($n, $einzahl, $mehrzahl, $knopf, $link) use (&$r) {
        if ($n > 0) $r[] = ['text' => (int)$n . ' ' . ($n == 1 ? $einzahl : $mehrzahl), 'knopf' => $knopf, 'link' => $link];
    };

    $darf = function ($tab) use ($pdo, $user) { return sv_tab_erlaubt($pdo, $user, $tab); };   // nur Zeilen für Bereiche, die der User auch öffnen darf
    if ($mod('proposals') && $darf('proposals')) {
        $zeile($o['proposals'], '<strong>Abstimmung</strong> wartet auf dein Votum', '<strong>Abstimmungen</strong> warten auf dein Votum', 'Abstimmen', '?tab=proposals&view=voting');
        try {
            // b_date enthält nur das Datum: die letzten fünf Tage
            $n = (int)$pdo->query("SELECT COUNT(*) FROM " . TABLE_ANTRAEGE . " WHERE b_date >= DATE_SUB(CURDATE(), INTERVAL 5 DAY)")->fetchColumn();
            $zeile($n, 'neuer <strong>Antrag</strong> in den letzten fünf Tagen', 'neue <strong>Anträge</strong> in den letzten fünf Tagen', 'Anschauen/Editieren', '?tab=proposals&view=list');
        } catch (Throwable $e) {}
    }
    if ($darf('meetings')) $zeile($o['meetings'], '<strong>Sitzung</strong> steht heute oder morgen an', '<strong>Sitzungen</strong> stehen heute oder morgen an', 'Sitzungen aufrufen', '?tab=meetings');
    if ($darf('todos')) $zeile($o['todos'], '<strong>Aufgabe</strong> ist offen', '<strong>Aufgaben</strong> sind offen', 'Erledigen', '?tab=todos');
    if ($darf('termine')) $zeile($o['termine'], '<strong>Terminanfrage</strong> wartet auf deine Antwort', '<strong>Terminanfragen</strong> warten auf deine Antwort', 'Termine', '?tab=termine');
    if ($mod('opinion') && $darf('opinion')) $zeile($o['opinion'], '<strong>Meinungsbild</strong> wartet auf deine Teilnahme', '<strong>Meinungsbilder</strong> warten auf deine Teilnahme', 'Meinungsbild', '?tab=opinion');
    if ($mod('beitritte')) {
        require_once __DIR__ . '/beitritte_helper.php';
        if (beitritte_darf_tab_sehen($user, $pdo) && beitritte_menue_rot($pdo, $user)) $r[] = ['text' => 'Bei den <strong>Beitritten</strong> stehen Entscheidungen an', 'knopf' => 'Beitritte', 'link' => '?tab=beitritte'];
    }
    if ($mod('freigaben')) {
        require_once __DIR__ . '/freigaben_helper.php';
        if (freigaben_darf_tab_sehen($user) && freigaben_darf_freigeben($user)) $zeile(freigaben_anzahl_offen($pdo, $user), '<strong>Zahlung</strong> wartet auf deine Freigabe', '<strong>Zahlungen</strong> warten auf deine Freigabe', 'Freigeben', '?tab=freigaben');
    }
    $zeile($o['notifications'], 'ungelesene <strong>Nachricht</strong>', 'ungelesene <strong>Nachrichten</strong>', 'Nachrichten', 'meine_benachrichtigungen.php');
    return $r;
}

/**
 * Freundliche Zusammenfassung als fortlaufender Satz (Tool und Infomail): Anrede, Themen, Stichwörter als Links.
 * $linkfn macht aus der internen Adresse die Zieladresse (Mail: absolute Adresse mit Login); $html=false liefert Klartext ("Stichwort (Adresse)").
 */
function uebersicht_satz(array $aufgaben, string $vorname, ?callable $linkfn = null, bool $html = true): string {
    $anrede = trim($vorname) !== '' ? 'Hallo ' . trim($vorname) . ',' : 'Hallo,';
    $esc = function ($t) use ($html) { return $html ? htmlspecialchars($t) : $t; };
    $anr = $html ? '<strong>' . htmlspecialchars($anrede) . '</strong>' : $anrede;   // Anrede fett
    if (!$aufgaben) return $anr . $esc(' aktuell gibt es für dich in diesem Tool nichts zu erledigen.');
    $teile = [];
    foreach (array_values($aufgaben) as $i => $z) {
        if ($i > 0 && strpos($z['text'], 'Bei ') === 0) $z['text'] = 'bei ' . substr($z['text'], 4);   // mitten im Satz klein
        $url = $linkfn ? $linkfn($z['link']) : $z['link'];
        $teile[] = preg_replace_callback('#<strong>(.*?)</strong>#', function ($m) use ($url, $html) {
            return $html ? '<a href="' . htmlspecialchars($url) . '" style="font-weight:600;">' . $m[1] . '</a>' : $m[1] . ' (' . $url . ')';
        }, $z['text']);
    }
    $letzte = array_pop($teile);
    $liste = $teile ? implode(', ', $teile) . ' und ' . $letzte : $letzte;
    return $anr . $esc(' ein paar Themen warten auf deine Aufmerksamkeit:') . ($html ? ' ' : "\n") . $liste . '.';
}

/** Anstehende Termine: nächste Sitzungen und feststehende Termine (max. $max) */
function uebersicht_termine($pdo, array $user, int $max = 6, string $nur = ''): array {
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
             WHERE pp.member_id = ? AND p.status = 'finalized' AND p.meeting_id IS NULL AND pd.suggested_date >= NOW()
               AND NOT EXISTS (SELECT 1 FROM svmeetings sm WHERE sm.meeting_date = pd.suggested_date AND sm.status IN ('preparation','active')))
            ORDER BY zeit ASC");
        $st->execute([$mid, $mid]);
        $seen = []; $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $k = $t['typ'] . $t['id'];
            if (isset($seen[$k])) continue;
            if ($nur !== '' && $t['typ'] !== $nur) continue;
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
