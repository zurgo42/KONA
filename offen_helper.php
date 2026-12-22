<?php
/**
 * offen_helper.php - Was ist für den User offen? (gelbe Buttons im Menü, später auch die Übersichtsseite)
 *
 * sv_offen_zaehlen() liefert je Tab die Anzahl der offenen Dinge; > 0 heißt: Button gelb einfärben.
 * Die Abfragen entsprechen denen des Hinweiskastens (module_notifications.php).
 */

/** Anzahl offener Punkte je Tab für den User: proposals, meetings, todos, termine, opinion, notifications */
function sv_offen_zaehlen($pdo, array $user): array {
    static $cache = [];
    $mid = (int)($user['member_id'] ?? 0);
    if ($mid <= 0) return [];
    if (isset($cache[$mid])) return $cache[$mid];
    $r = ['proposals' => 0, 'meetings' => 0, 'todos' => 0, 'termine' => 0, 'opinion' => 0, 'notifications' => 0];
    $q = function ($sql, array $p) use ($pdo) {
        try { $s = $pdo->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); } catch (Throwable $e) { return 0; }
    };

    // Anträge/Beschlüsse: Abstimmungen, bei denen der User noch nicht abgestimmt hat (Votum 0 oder 5 = Bedenkzeit)
    try {
        foreach ($pdo->query("SELECT * FROM " . TABLE_ANTRAEGE . " WHERE antrnr LIKE 'B%'")->fetchAll() as $a) {
            for ($i = 1; $i <= 6; $i++) {
                if (($a["VName$i"] ?? null) == $mid && in_array((int)($a["Votum$i"] ?? 0), [0, 5], true)) { $r['proposals']++; break; }
            }
        }
    } catch (Throwable $e) {}

    // Sitzungen: am Tag vor der Sitzung und am Sitzungstag (eingeladene, nicht abgesagte Teilnahme)
    $r['meetings'] = $q("SELECT COUNT(*) FROM svmeetings m
            INNER JOIN svmeeting_participants mp ON mp.meeting_id = m.meeting_id AND mp.member_id = ?
            WHERE m.status IN ('planned','ongoing') AND mp.participation_status <> 'declined'
              AND DATE(m.meeting_date) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY)", [$mid]);

    $r['todos'] = $q("SELECT COUNT(*) FROM svtodos WHERE assigned_to_member_id = ? AND status IN ('open', 'in progress')", [$mid]);

    $r['termine'] = $q("SELECT COUNT(DISTINCT p.poll_id) FROM svpolls p
            INNER JOIN svpoll_participants pp ON p.poll_id = pp.poll_id
            LEFT JOIN svpoll_responses pr ON p.poll_id = pr.poll_id AND pr.member_id = ?
            WHERE p.status = 'open' AND p.final_date_id IS NULL AND pp.member_id = ? AND pr.response_id IS NULL", [$mid, $mid]);

    $r['opinion'] = $q("SELECT COUNT(DISTINCT o.poll_id) FROM svopinion_polls o
            LEFT JOIN svopinion_responses opr ON o.poll_id = opr.poll_id AND opr.member_id = ?
            WHERE o.status = 'active' AND o.ends_at >= NOW() AND opr.response_id IS NULL
              AND (o.creator_member_id = ? OR o.target_type IN ('public', 'authenticated')
                   OR EXISTS (SELECT 1 FROM svopinion_poll_participants opp WHERE opp.poll_id = o.poll_id AND opp.member_id = ?))", [$mid, $mid, $mid]);

    $r['notifications'] = $q("SELECT COUNT(*) FROM svnotifications WHERE member_id = ? AND is_read = 0", [$mid]);
    return $cache[$mid] = $r;
}

/** Zusatz-Attribute für einen Menü-Link: gelb, wenn $n > 0 (Format wie bei Freigaben/Beitritte) */
function sv_gelb_attr(int $n, string $titel): string {
    return $n > 0 ? ' style="background:#f9c01e;color:#000;" title="' . htmlspecialchars($titel . ' (' . $n . ')') . '"' : '';
}
