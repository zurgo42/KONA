<?php
/**
 * opinion_functions.php - Hilfsfunktionen für Meinungsbild-Tool
 * Erstellt: 2025-11-18
 */

// Member-Functions mit Adapter-Support laden
require_once __DIR__ . '/member_functions.php';

/**
 * Lädt alle aktiven Meinungsbilder
 */
function get_all_opinion_polls($pdo, $member_id = null, $include_public = true) {
    // Tabelle für nutzer-individuelle Ausblendungen anlegen (einmalig, falls nicht vorhanden)
    static $hidden_table_ready = false;
    if (!$hidden_table_ready) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS svopinion_user_hidden (
            poll_id   INT NOT NULL,
            member_id INT NOT NULL,
            hidden_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (poll_id, member_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $hidden_table_ready = true;
    }

    // Abgelaufene Umfragen automatisch löschen (lazy deletion anhand delete_after_days)
    $pdo->exec("
        UPDATE svopinion_polls
        SET status = 'deleted'
        WHERE status NOT IN ('deleted')
          AND delete_after_days > 0
          AND DATE_ADD(created_at, INTERVAL delete_after_days DAY) < NOW()
    ");

    $hidden_join  = $member_id ? "LEFT JOIN svopinion_user_hidden uh ON uh.poll_id = op.poll_id AND uh.member_id = " . intval($member_id) : "";
    $hidden_field = $member_id ? ", (uh.poll_id IS NOT NULL) AS is_hidden_for_user" : ", 0 AS is_hidden_for_user";

    $sql = "
        SELECT op.*,
               (SELECT COUNT(*) FROM svopinion_responses WHERE poll_id = op.poll_id) as response_count,
               (SELECT COUNT(*) FROM svopinion_poll_participants WHERE poll_id = op.poll_id) as participant_count
               {$hidden_field}
        FROM svopinion_polls op
        {$hidden_join}
        WHERE op.status != 'deleted'
    ";

    $params = [];

    if ($member_id) {
        $sql .= " AND (
            op.creator_member_id = ?
            OR op.target_type = 'public'
            OR op.target_type = 'authenticated'
            OR EXISTS (
                SELECT 1 FROM svopinion_poll_participants opp
                WHERE opp.poll_id = op.poll_id AND opp.member_id = ?
            )
            OR EXISTS (
                SELECT 1 FROM svopinion_responses r
                WHERE r.poll_id = op.poll_id AND r.member_id = ?
            )
        )";
        $params = [$member_id, $member_id, $member_id];
    } elseif (!$include_public) {
        return [];
    }

    $sql .= " ORDER BY op.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $polls = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Creator-Namen über Adapter nachladen
    foreach ($polls as &$poll) {
        if ($poll['creator_member_id']) {
            $creator = get_member_by_id($pdo, $poll['creator_member_id']);
            if ($creator) {
                $poll['first_name'] = $creator['first_name'];
                $poll['last_name'] = $creator['last_name'];
            }
        }
    }

    return $polls;
}

/**
 * Lädt Details einer Umfrage mit Optionen
 */
function get_opinion_poll_with_options($pdo, $poll_id) {
    $stmt = $pdo->prepare("
        SELECT op.*
        FROM svopinion_polls op
        WHERE op.poll_id = ? AND op.status != 'deleted'
    ");
    $stmt->execute([$poll_id]);
    $poll = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$poll) {
        return null;
    }

    // Creator-Daten über Adapter laden
    if ($poll['creator_member_id']) {
        $creator = get_member_by_id($pdo, $poll['creator_member_id']);
        if ($creator) {
            $poll['first_name'] = $creator['first_name'];
            $poll['last_name'] = $creator['last_name'];
            $poll['email'] = $creator['email'];
        }
    }

    // Optionen laden
    $stmt = $pdo->prepare("
        SELECT * FROM svopinion_poll_options
        WHERE poll_id = ?
        ORDER BY sort_order ASC
    ");
    $stmt->execute([$poll_id]);
    $poll['options'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return $poll;
}

/**
 * Prüft ob User an einer Umfrage teilnehmen darf
 * @param array $poll Umfrage-Daten
 * @param int|null $member_id Member-ID (NULL für externe Teilnehmer)
 * @param bool $via_link Wurde via direktem Link/Token zugegriffen?
 */
function can_participate($poll, $member_id = null, $via_link = false) {
    // Ersteller darf IMMER teilnehmen
    if ($member_id && isset($poll['creator_member_id']) && $poll['creator_member_id'] == $member_id) {
        return true;
    }

    if ($poll['target_type'] === 'public') {
        return true;
    }

    if ($poll['target_type'] === 'individual') {
        // Jeder mit dem Link darf teilnehmen
        return true;
    }

    if ($poll['target_type'] === 'list') {
        // Bei Link-Zugriff: Auch externe Teilnehmer dürfen teilnehmen
        if ($via_link) {
            return true;
        }

        // Sonst: Nur eingeladene Members
        if ($member_id) {
            global $pdo;
            $stmt = $pdo->prepare("
                SELECT 1 FROM svopinion_poll_participants
                WHERE poll_id = ? AND member_id = ?
            ");
            $stmt->execute([$poll['poll_id'], $member_id]);
            return $stmt->fetch() !== false;
        }
    }

    return false;
}

/**
 * Prüft ob User bereits geantwortet hat
 */
function has_responded($pdo, $poll_id, $member_id = null, $session_token = null) {
    // Spezielle Behandlung für NULL-Werte in der WHERE-Klausel
    if ($member_id !== null) {
        // Logged-in User: Nur nach member_id suchen
        $stmt = $pdo->prepare("
            SELECT response_id FROM svopinion_responses
            WHERE poll_id = ? AND member_id = ?
        ");
        $stmt->execute([$poll_id, $member_id]);
    } else if ($session_token !== null) {
        // Anonymous User: Nur nach session_token suchen
        $stmt = $pdo->prepare("
            SELECT response_id FROM svopinion_responses
            WHERE poll_id = ? AND session_token = ?
        ");
        $stmt->execute([$poll_id, $session_token]);
    } else {
        // Weder member_id noch session_token: Nicht geantwortet
        return false;
    }

    return $stmt->fetch() !== false;
}

/**
 * Lädt die Antwort eines Users
 */
function get_user_response($pdo, $poll_id, $member_id = null, $session_token = null, $external_participant_id = null) {
    // Spezielle Behandlung für NULL-Werte in der WHERE-Klausel
    if ($member_id !== null) {
        // Logged-in User: Nur nach member_id suchen
        $stmt = $pdo->prepare("
            SELECT r.*,
                   GROUP_CONCAT(oro.option_id ORDER BY opo.sort_order) as selected_option_ids,
                   GROUP_CONCAT(opo.option_text ORDER BY opo.sort_order SEPARATOR ', ') as selected_options_text
            FROM svopinion_responses r
            LEFT JOIN svopinion_response_options oro ON r.response_id = oro.response_id
            LEFT JOIN svopinion_poll_options opo ON oro.option_id = opo.option_id
            WHERE r.poll_id = ? AND r.member_id = ?
            GROUP BY r.response_id
        ");
        $stmt->execute([$poll_id, $member_id]);
    } else if ($external_participant_id !== null) {
        // Externer Teilnehmer: Nur nach external_participant_id suchen
        $stmt = $pdo->prepare("
            SELECT r.*,
                   GROUP_CONCAT(oro.option_id ORDER BY opo.sort_order) as selected_option_ids,
                   GROUP_CONCAT(opo.option_text ORDER BY opo.sort_order SEPARATOR ', ') as selected_options_text
            FROM svopinion_responses r
            LEFT JOIN svopinion_response_options oro ON r.response_id = oro.response_id
            LEFT JOIN svopinion_poll_options opo ON oro.option_id = opo.option_id
            WHERE r.poll_id = ? AND r.external_participant_id = ?
            GROUP BY r.response_id
        ");
        $stmt->execute([$poll_id, $external_participant_id]);
    } else if ($session_token !== null) {
        // Anonymous User (alt): Nur nach session_token suchen
        $stmt = $pdo->prepare("
            SELECT r.*,
                   GROUP_CONCAT(oro.option_id ORDER BY opo.sort_order) as selected_option_ids,
                   GROUP_CONCAT(opo.option_text ORDER BY opo.sort_order SEPARATOR ', ') as selected_options_text
            FROM svopinion_responses r
            LEFT JOIN svopinion_response_options oro ON r.response_id = oro.response_id
            LEFT JOIN svopinion_poll_options opo ON oro.option_id = opo.option_id
            WHERE r.poll_id = ? AND r.session_token = ?
            GROUP BY r.response_id
        ");
        $stmt->execute([$poll_id, $session_token]);
    } else {
        // Keine Identifikation: Keine Antwort möglich
        return null;
    }

    $response = $stmt->fetch(PDO::FETCH_ASSOC);

    // Keine Antwort gefunden
    if (!$response) {
        return null;
    }

    // selected_options Array aufbauen
    if (!empty($response['selected_option_ids'])) {
        $response['selected_options'] = explode(',', $response['selected_option_ids']);
    } else {
        $response['selected_options'] = [];
    }

    return $response;
}

/**
 * Berechnet Umfrage-Statistiken
 */
function get_opinion_results($pdo, $poll_id) {
    // Gesamtzahl Antworten
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM svopinion_responses WHERE poll_id = ?");
    $stmt->execute([$poll_id]);
    $total_responses = $stmt->fetch()['total'];

    // Pro Option
    $stmt = $pdo->prepare("
        SELECT
            opo.option_id,
            opo.option_text,
            opo.sort_order,
            COUNT(oro.response_option_id) as vote_count,
            ROUND(COUNT(oro.response_option_id) * 100.0 / NULLIF(?, 0), 1) as percentage
        FROM svopinion_poll_options opo
        LEFT JOIN svopinion_response_options oro ON opo.option_id = oro.option_id
        WHERE opo.poll_id = ?
        GROUP BY opo.option_id
        ORDER BY opo.sort_order ASC
    ");
    $stmt->execute([$total_responses, $poll_id]);
    $option_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'total_responses' => $total_responses,
        'option_stats' => $option_stats
    ];
}

/**
 * Lädt alle Antworten (für Admins/Ersteller)
 */
function get_all_responses($pdo, $poll_id, $show_names = false) {
    $stmt = $pdo->prepare("
        SELECT
            r.*,
            GROUP_CONCAT(opo.option_text ORDER BY opo.sort_order SEPARATOR ', ') as selected_options_text
        FROM svopinion_responses r
        LEFT JOIN svopinion_response_options oro ON r.response_id = oro.response_id
        LEFT JOIN svopinion_poll_options opo ON oro.option_id = opo.option_id
        WHERE r.poll_id = ?
        GROUP BY r.response_id
        ORDER BY r.responded_at DESC
    ");
    $stmt->execute([$poll_id]);
    $responses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Member-Daten und externe Teilnehmer-Daten nachladen
    require_once __DIR__ . '/external_participants_functions.php';

    foreach ($responses as &$response) {
        // Namen immer laden, wenn member_id vorhanden
        if ($response['member_id']) {
            $member = get_member_by_id($pdo, $response['member_id']);
            if ($member) {
                $response['first_name'] = $member['first_name'];
                $response['last_name'] = $member['last_name'];
            } else {
                // Member nicht gefunden - auf Anonym setzen
                $response['first_name'] = 'Anonym';
                $response['last_name'] = '';
            }
        }
        // Wenn kein member_id, aber external_participant_id: Externe Teilnehmer laden
        elseif ($response['external_participant_id']) {
            $external = get_external_participant_by_id($pdo, $response['external_participant_id']);
            if ($external) {
                $response['first_name'] = $external['first_name'];
                $response['last_name'] = $external['last_name'];
            } else {
                // Externer Teilnehmer nicht gefunden
                $response['first_name'] = 'Anonym';
                $response['last_name'] = '';
            }
        }

        // Namen anonymisieren falls nötig:
        // - Wenn Umfrage anonym ist UND User nicht Ersteller/Admin ($show_names=false)
        // - Oder wenn User explizit anonym bleiben will (force_anonymous)
        // - Oder wenn weder member_id noch external_participant_id (session-basierte Teilnehmer)
        if (!$show_names) {
            if ($response['force_anonymous'] || (!$response['member_id'] && !$response['external_participant_id'])) {
                $response['first_name'] = 'Anonym';
                $response['last_name'] = '';
            }
        } elseif ($response['force_anonymous']) {
            // Auch bei nicht-anonymen Umfragen: User will anonym bleiben
            $response['first_name'] = 'Anonym';
            $response['last_name'] = '';
        } elseif (!$response['member_id'] && !$response['external_participant_id'] && empty($response['first_name'])) {
            // Weder Member noch externer Teilnehmer und keine Namen geladen
            $response['first_name'] = 'Anonym';
            $response['last_name'] = '';
        }
    }

    return $responses;
}

/**
 * Prüft ob Zwischenergebnisse gezeigt werden dürfen
 */
function can_show_intermediate_results($poll) {
    $created = strtotime($poll['created_at']);
    $show_after = $created + ($poll['show_intermediate_after_days'] * 86400);
    return time() >= $show_after;
}

/**
 * Prüft ob Endergebnisse gezeigt werden dürfen
 */
function can_show_final_results($poll, $user = null, $has_responded = false) {
    // Ersteller und Admins dürfen immer sehen
    if ($user) {
        if ($poll['creator_member_id'] == $user['member_id']) {
            return true;
        }
        if (darf($user, 'meinungsbild.alle_verwalten')) {
            return true;
        }
    }

    // Teilnehmer dürfen nach Ablauf sehen (wenn sie geantwortet haben)
    if ($has_responded) {
        if ($poll['status'] === 'ended' || strtotime($poll['ends_at']) < time()) {
            return true;
        }

        // Oder wenn Zwischenergebnisse erlaubt
        return can_show_intermediate_results($poll);
    }

    return false;
}

/**
 * Lädt alle Templates
 */
function get_answer_templates($pdo) {
    $stmt = $pdo->query("SELECT * FROM svopinion_answer_templates ORDER BY template_id ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Generiert Zugriffs-Link für Meinungsbilder
 * - individual: Token-basierter Link
 * - public:     poll_id-basierter Link
 * - list:       kein externer Link (Teilnehmer werden direkt eingeladen)
 */
function get_poll_access_link($poll, $base_url = null) {
    require_once __DIR__ . '/external_participants_functions.php';

    if (!empty($poll['access_token'])) {
        return generate_external_access_link('meinungsbild', $poll['access_token'], true);
    }
    if (($poll['target_type'] ?? '') === 'public') {
        return generate_external_access_link('meinungsbild', $poll['poll_id'], false);
    }
    return null;
}

/**
 * Lädt Umfrage per Access-Token
 */
function get_poll_by_token($pdo, $token) {
    $stmt = $pdo->prepare("
        SELECT * FROM svopinion_polls
        WHERE access_token = ? AND status = 'active'
    ");
    $stmt->execute([$token]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Lädt Voter-Namen für jede Option (für Tooltips)
 *
 * @param PDO $pdo
 * @param int $poll_id
 * @param bool $show_names Ob Namen angezeigt werden dürfen
 * @return array ['option_id' => ['names' => array, 'count' => int]]
 */
function get_voters_per_option($pdo, $poll_id, $show_names = false) {
    require_once __DIR__ . '/external_participants_functions.php';

    $stmt = $pdo->prepare("
        SELECT
            oro.option_id,
            r.member_id,
            r.external_participant_id,
            r.force_anonymous
        FROM svopinion_response_options oro
        JOIN svopinion_responses r ON oro.response_id = r.response_id
        WHERE r.poll_id = ?
        ORDER BY oro.option_id, r.responded_at ASC
    ");
    $stmt->execute([$poll_id]);
    $votes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $result = [];

    foreach ($votes as $vote) {
        $option_id = $vote['option_id'];

        if (!isset($result[$option_id])) {
            $result[$option_id] = [
                'names' => [],
                'count' => 0
            ];
        }

        $result[$option_id]['count']++;

        // Namen laden wenn erlaubt
        if ($show_names) {
            if ($vote['force_anonymous']) {
                // User will explizit anonym bleiben
                $result[$option_id]['names'][] = 'Anonym';
            } elseif ($vote['member_id']) {
                // Interner Member
                $member = get_member_by_id($pdo, $vote['member_id']);
                if ($member) {
                    $result[$option_id]['names'][] = $member['first_name'] . ' ' . $member['last_name'];
                } else {
                    $result[$option_id]['names'][] = 'Anonym';
                }
            } elseif ($vote['external_participant_id']) {
                // Externer Teilnehmer
                $external = get_external_participant_by_id($pdo, $vote['external_participant_id']);
                if ($external) {
                    $result[$option_id]['names'][] = $external['first_name'] . ' ' . $external['last_name'];
                } else {
                    $result[$option_id]['names'][] = 'Anonym';
                }
            } else {
                // Session-basiert (alt) - anonym
                $result[$option_id]['names'][] = 'Anonym';
            }
        }
    }

    return $result;
}
