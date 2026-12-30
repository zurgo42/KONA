<?php
/**
 * datenauskunft_helper.php - Datenauskunft nach Art. 15 DSGVO
 *
 * Sammelt alle Daten, die KONA zu der angemeldeten Person gespeichert hat. Die Tabellen werden nicht von Hand
 * aufgelistet, sondern aus dem Datenbankschema ermittelt: jede KONA-Tabelle ("sv…" plus protokoll, feedback, berechtigte)
 * mit einer Spalte, die auf das Mitglied zeigt (…member_id, MNr, membership_number). So erscheinen neue Module automatisch.
 * Nur die eigenen Zeilen werden ausgegeben; Passwörter, Schlüssel und Ähnliches bleiben draußen.
 */

/** Verständliche Namen für bekannte Tabellen (alle anderen erscheinen unter ihrem Tabellennamen) */
function da_tabellenname(string $t): string {
    static $n = [
        'svmembers' => 'Stammdaten (Mitglied in KONA)', 'berechtigte' => 'Stammdaten (Berechtigtenliste)',
        'svtodos' => 'ToDos / Aufgaben', 'svabsences' => 'Abwesenheiten', 'svnotifications' => 'Benachrichtigungen',
        'svnotification_prefs' => 'Einstellungen zu Benachrichtigungen', 'svmail_ki_woerter' => 'Eigene Stichwortliste für die Mail-KI', 'svmail_notifications' => 'Benachrichtigungen per Mail',
        'svagenda_comments' => 'Kommentare zu Tagesordnungspunkten', 'svagenda_live_comments' => 'Live-Kommentare in Sitzungen',
        'svagenda_post_comments' => 'Nachträgliche Kommentare zu Tagesordnungspunkten', 'svagenda_personal_notes' => 'Persönliche Notizen',
        'svagenda_items' => 'Tagesordnungspunkte (erstellt / als Referent)', 'svagenda_attachments' => 'Hochgeladene Anhänge',
        'svmeetings' => 'Sitzungen (Leitung, Protokoll, Einladung)', 'svmeeting_participants' => 'Teilnahme an Sitzungen',
        'svvotes' => 'Abstimmungen / Stimmabgaben', 'svvotings' => 'Abstimmungsvorgänge', 'svvote_reminders' => 'Erinnerungen zu Abstimmungen',
        'svpolls' => 'Terminumfragen (erstellt)', 'svpoll_participants' => 'Terminumfragen: Teilnahme', 'svpoll_responses' => 'Terminumfragen: Antworten',
        'svopinion_polls' => 'Meinungsbilder (erstellt)', 'svopinion_poll_participants' => 'Meinungsbilder: Teilnahme',
        'svopinion_responses' => 'Meinungsbilder: Antworten', 'svopinion_user_hidden' => 'Meinungsbilder: ausgeblendet',
        'svdocuments' => 'Hochgeladene Dokumente', 'svdocument_downloads' => 'Dokumenten-Downloads (Protokoll)',
        'svprotocol_change_requests' => 'Änderungswünsche zu Protokollen', 'svcollab_texts' => 'Gemeinsame Texte (initiiert)',
        'svcollab_text_participants' => 'Gemeinsame Texte: Teilnahme', 'svcollab_text_versions' => 'Gemeinsame Texte: Versionen',
        'svevents' => 'Termine (erstellt)', 'svevents_participants' => 'Termine: Teilnahme', 'svlinks' => 'Links',
        'svmail_filter' => 'Mail-Tab: gespeicherter Filter', 'svmail_ki' => 'Mail-Überblick: Absender, Betreff und KI-Kurzfassung',
        'svmail_ki_einwilligung' => 'Mail-Überblick: Einwilligung KI', 'svmail_zustimmung' => 'Mail: Einwilligungen (Abruf, Löschen, Senden)',
        'svmail_log' => 'Mail: Protokoll (Löschen, Senden; ohne Inhalte)', 'svrechte_person' => 'Persönliche Rechte',
        'svprojekt_ratings' => 'Projektbewertung', 'svprojekt_gesamt' => 'Projektbewertung (Gesamt)', 'svprojekt_pseudo' => 'Projektbewertung (Pseudonym)',
        'svpush_subscriptions' => 'Push-Benachrichtigungen (Geräte)', 'svaudit_log' => 'Änderungsprotokoll (Audit)', 'svadmin_log' => 'Admin-Protokoll',
        'svexternal_access_log' => 'Zugriffe als externe Person', 'svexternal_participants' => 'Externe Teilnahme', 'protokoll' => 'Aktions-Protokoll',
        'feedback' => 'Feedback', 'svtermine_user_hidden' => 'Termine: ausgeblendet',
    ];
    return $n[$t] ?? $t;
}

function da_spalte_sensibel(string $c): bool {
    return (bool)preg_match('/pass|pwd|^pw|hash|token|secret|salt|api_?key|auth_?key|endpoint|p256dh|^auth$/i', $c);
}

/**
 * Liefert [tabelle => ['name'=>…, 'spalten'=>[…], 'zeilen'=>[…]]] für die Person.
 * $mit_zeilen = false: nur zählen (Seitenansicht), true: Zeilen laden (Anzeige/Download)
 */
function da_sammeln(PDO $pdo, array $user, bool $mit_zeilen, int $max_zeilen = 5000): array {
    $mid = (int)($user['member_id'] ?? 0);
    $mnr = (string)($user['membership_number'] ?? '');
    $db = $pdo->query("SELECT DATABASE()")->fetchColumn();
    $st = $pdo->prepare("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION");
    $st->execute([$db]);
    $tabs = [];
    foreach ($st->fetchAll(PDO::FETCH_NUM) as [$t, $c]) $tabs[$t][] = $c;
    $ergebnis = [];
    foreach ($tabs as $t => $cols) {
        if (!(strpos($t, 'sv') === 0 || in_array($t, ['protokoll', 'feedback', 'berechtigte'], true))) continue;
        if (in_array($t, ['svmail_pw', 'svsessions', 'svcollab_text_locks'], true)) continue;   // technische Tabellen ohne eigenen Informationswert
        $bed = []; $par = [];
        foreach ($cols as $c) {
            if (preg_match('/member_id$/i', $c) && $mid > 0) { $bed[] = "`$c` = ?"; $par[] = $mid; }
            elseif (preg_match('/^(MNr|mnr|membership_number)$/', $c) && $mnr !== '') { $bed[] = "`$c` = ?"; $par[] = $mnr; }
        }
        if (!$bed) continue;
        $sel = array_values(array_filter($cols, fn($c) => !da_spalte_sensibel($c)));
        $where = implode(' OR ', $bed);
        try {
            $n = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE $where");
            $n->execute($par);
            $anz = (int)$n->fetchColumn();
            if ($anz === 0) continue;
            $zeilen = [];
            if ($mit_zeilen) {
                $q = $pdo->prepare("SELECT `" . implode('`, `', $sel) . "` FROM `$t` WHERE $where LIMIT " . (int)$max_zeilen);
                $q->execute($par);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $z) {
                    foreach ($z as $k => $v) {
                        if ($v !== null && !is_scalar($v)) $v = (string)$v;
                        if (is_string($v) && !preg_match('//u', $v)) $z[$k] = '[Binärdaten, ' . strlen($v) . ' Bytes]';
                    }
                    $zeilen[] = $z;
                }
            }
            $ergebnis[$t] = ['name' => da_tabellenname($t), 'anzahl' => $anz, 'spalten' => $sel, 'zeilen' => $zeilen];
        } catch (Throwable $e) { /* Tabelle nicht lesbar: überspringen */ }
    }
    return $ergebnis;
}

/** Download aller Daten als JSON-Datei (vor jeder Ausgabe aufrufen) */
function da_download(PDO $pdo, array $user): void {
    $daten = da_sammeln($pdo, $user, true, 100000);
    $out = [
        'hinweis' => 'Auskunft nach Art. 15 DSGVO: alle Daten, die KONA zu dir gespeichert hat (ohne Passwörter, Schlüssel und technische Tokens).',
        'erstellt_am' => date('c'),
        'person' => ['mitgliedsnummer' => $user['membership_number'] ?? '', 'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))],
        'tabellen' => [],
    ];
    foreach ($daten as $t => $d) $out['tabellen'][$t] = ['bezeichnung' => $d['name'], 'anzahl_zeilen' => $d['anzahl'], 'zeilen' => $d['zeilen']];
    $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="datenauskunft_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string)($user['membership_number'] ?? 'kona')) . '_' . date('Ymd') . '.json"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $json;
    exit;
}
