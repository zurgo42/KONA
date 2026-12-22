<?php
/**
 * ldap_functions.php – LDAP-Abfragen an den Mitglieder-LDAP
 *
 * Verbindungslogik entspricht ldapsuche_neu() im VTool.
 * Konfiguration über LDAP_* Konstanten in config.php.
 */

/** Verbindung aufbauen und binden. Gibt LDAP-Handle zurück oder ['error' => '...']. */
function _ldap_open(): mixed {
    if (!function_exists('ldap_connect')) {
        return ['error' => 'PHP-Extension php-ldap fehlt (apt install php-ldap)'];
    }
    $ldap = @ldap_connect(LDAP_HOST, LDAP_PORT);
    if (!$ldap) {
        return ['error' => 'Keine Verbindung zu ' . LDAP_HOST];
    }
    ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);
    if (!@ldap_bind($ldap, LDAP_BIND_DN, LDAP_BIND_PW)) {
        $err  = ldap_error($ldap);
        $code = ldap_errno($ldap);
        ldap_close($ldap);
        // DN für Diagnose teilweise anzeigen (kein Passwort)
        $dn_hint = strlen(LDAP_BIND_DN) > 4
            ? substr(LDAP_BIND_DN, 0, 6) . '…' . substr(LDAP_BIND_DN, -10)
            : '(leer)';
        $hint = match($code) {
            34 => ' – LDAP_BIND_DN hat ungültiges Format (aktuell: „' . $dn_hint . '"). Prüfen in config.php.',
            49 => ' – Falsches Passwort (LDAP_BIND_PW).',
            default => ' (Code ' . $code . ')',
        };
        return ['error' => 'LDAP-Bind: ' . $err . $hint];
    }
    return $ldap;
}

const LDAP_DN      = 'ou=members,dc=mensa,dc=de';
/** Gruppe „auch ohne ANB: MinD-MIGS“ = ALLE Mitglieder, auch die ohne ANB-Zustimmung (Obermenge von LDAP_GROUP_A) – nur für berechtigte Nutzer in „M suchen“ */
const LDAP_GROUP_OHNE_ANB = '(memberof=cn=auch ohne ANB: MinD-MIGS,ou=auch_ohne_anb,ou=login,ou=groups,dc=mensa,dc=de)';
const LDAP_GROUP_A = '(memberof=cn=MinD-MIGS,ou=login,ou=groups,dc=mensa,dc=de)';
const LDAP_ATTRS   = ['uid', 'givenname', 'sn', 'mail'];

/**
 * Sucht per Mitgliedsnummer (exakt).
 * Mensa-Konvention: UIDs beginnen mit "049"; fehlt das Präfix, wird es ergänzt.
 *
 * @return array  ['vorname', 'name', 'email'] oder ['error' => '...']
 */
function ldap_lookup_by_mnr(string $mnr): array {
    $ldap = _ldap_open();
    if (is_array($ldap)) return $ldap;

    $uid    = ($mnr !== '' && $mnr[0] !== '0') ? '049' . $mnr : $mnr;
    $filter = '(&(uid=' . ldap_escape($uid, '', LDAP_ESCAPE_FILTER) . ')' . LDAP_GROUP_A . ')';
    $sr     = @ldap_search($ldap, LDAP_DN, $filter, LDAP_ATTRS);

    if (!$sr || ldap_count_entries($ldap, $sr) === 0) {
        ldap_close($ldap);
        return ['error' => 'MNr ' . $mnr . ' nicht gefunden (UID ' . $uid . ')'];
    }

    $row = ldap_get_entries($ldap, $sr)[0];
    ldap_close($ldap);
    return [
        'vorname' => $row['givenname'][0] ?? '',
        'name'    => $row['sn'][0]        ?? '',
        'email'   => $row['mail'][0]      ?? '',
    ];
}

/**
 * Sucht per Name (Vor- oder Nachname, unscharf).
 * Gibt bis zu $limit Treffer zurück.
 *
 * @return array  Liste von ['mnr', 'vorname', 'name', 'email']
 *                oder ['error' => '...'] bei Verbindungsfehler
 */
function ldap_search_by_name(string $query, int $limit = 30): array {
    if (strlen($query) < 2) {
        return ['error' => 'Bitte mindestens 2 Zeichen eingeben.'];
    }

    $ldap = _ldap_open();
    if (is_array($ldap)) return $ldap;

    // Teilstring-Suche (Groß-/Klein egal, kein Soundex) – findet Namen, die $query enthalten
    $q      = ldap_escape($query, '', LDAP_ESCAPE_FILTER);
    $filter = '(&(|(sn=*' . $q . '*)(givenname=*' . $q . '*))' . LDAP_GROUP_A . ')';
    $sr     = @ldap_search($ldap, LDAP_DN, $filter, LDAP_ATTRS, 0, $limit);

    if (!$sr) {
        ldap_close($ldap);
        return ['error' => 'LDAP-Suche fehlgeschlagen: ' . ldap_error($ldap)];
    }

    $entries = ldap_get_entries($ldap, $sr);
    ldap_close($ldap);

    $results = [];
    for ($i = 0; $i < $entries['count']; $i++) {
        $e = $entries[$i];
        $results[] = [
            'mnr'     => $e['uid'][0] ?? '',   // voller UID inkl. "049"-Präfix
            'vorname' => $e['givenname'][0] ?? '',
            'name'    => $e['sn'][0]        ?? '',
            'email'   => $e['mail'][0]      ?? '',
        ];
    }

    // Nach Nachname sortieren
    usort($results, fn($a, $b) => strcmp($a['name'] . $a['vorname'], $b['name'] . $b['vorname']));

    return $results;
}


/**
 * Baut den LDAP-Filter für die Mitgliedersuche ("M suchen").
 * Die Eingabe wird in Wörter zerlegt; jedes Wort muss in Nachname, Vorname, Anzeigename, E-Mail oder MNr (uid) vorkommen
 * ("Hans Meier" findet also Vorname Hans + Name Meier). $modus 'genau' = ganzes Feld muss übereinstimmen,
 * 'teil' = Teilstring (Groß-/Kleinschreibung egal). $nur_mitglieder = false: alle Einträge unter ou=members, nicht nur die Gruppe der Mitglieder. Bei genauer Suche wird einer reinen Zahl auch das Präfix 049 vorangestellt.
 */
/** Gruppenteil des Suchfilters (siehe ldap_member_filter) */
function ldap_member_gruppenfilter(bool $nur_mitglieder, string $bereich): string {
    if (!$nur_mitglieder) return '';
    if ($bereich === 'alle') return LDAP_GROUP_OHNE_ANB;
    if ($bereich === 'ohne_anb') return '(&' . LDAP_GROUP_OHNE_ANB . '(!' . LDAP_GROUP_A . '))';
    return LDAP_GROUP_A;
}

function ldap_member_filter(string $query, string $modus = 'genau', bool $nur_mitglieder = true, string $bereich = 'anb'): string {
    $woerter = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
    $teile = '';
    foreach ($woerter as $w) {
        $q = ldap_escape($w, '', LDAP_ESCAPE_FILTER);
        if ($modus === 'teil') {
            $oder = '(uid=*' . $q . '*)(sn=*' . $q . '*)(givenName=*' . $q . '*)(displayName=*' . $q . '*)(mail=*' . $q . '*)';
        } else {
            $oder = '(uid=' . $q . ')(sn=' . $q . ')(givenName=' . $q . ')(displayName=' . $q . ')(mail=' . $q . ')';
            if (ctype_digit($w) && $w[0] !== '0') $oder .= '(uid=049' . $q . ')';
        }
        $teile .= '(|' . $oder . ')';
    }
    return '(&' . $teile . ldap_member_gruppenfilter($nur_mitglieder, $bereich) . ')';
}

/**
 * Mitgliedersuche im LDAP für "M suchen": Name, Vorname, E-Mail-Adresse oder Mitgliedsnummer.
 *
 * @param string $modus  'genau' (Feld muss exakt übereinstimmen) oder 'teil' (Teilstring)
 * @param bool $nur_mitglieder  true = nur Mitglieder (Gruppe MinD-MIGS), false = alle Einträge
 * @param string $bereich  bei $nur_mitglieder: 'anb' = Mitglieder mit ANB-Zustimmung (Vorgabe), 'alle' = alle Mitglieder (auch ohne ANB), 'ohne_anb' = nur Mitglieder OHNE ANB-Zustimmung
 * @return array  ['treffer' => [ ['mnr','vorname','name','email','url','kid'], ... ], 'mehr' => bool]
 *                oder ['error' => '...']
 */
function ldap_member_search(string $query, string $modus = 'genau', int $limit = 50, bool $nur_mitglieder = true, string $bereich = 'anb'): array {
    $query = trim($query);
    if (mb_strlen($query) < 2) {
        return ['error' => 'Bitte mindestens 2 Zeichen eingeben.'];
    }
    $ldap = _ldap_open();
    if (is_array($ldap)) return $ldap;

    $filter = ldap_member_filter($query, $modus === 'teil' ? 'teil' : 'genau', $nur_mitglieder, $bereich);
    $attrs  = ['uid', 'givenname', 'sn', 'mail', 'displayname', 'x-de-mensa-url', 'x-de-mensa-kid'];
    // Eines mehr anfordern, um zu erkennen, ob es weitere Treffer gibt
    $sr = @ldap_search($ldap, LDAP_DN, $filter, $attrs, 0, $limit + 1);
    if (!$sr) {
        $err = ldap_error($ldap);
        ldap_close($ldap);
        return ['error' => 'LDAP-Suche fehlgeschlagen: ' . $err];
    }
    $entries = ldap_get_entries($ldap, $sr);
    ldap_close($ldap);

    $treffer = [];
    for ($i = 0; $i < $entries['count']; $i++) {
        $e = $entries[$i];
        $treffer[] = [
            'mnr'     => $e['uid'][0] ?? '',
            'vorname' => $e['givenname'][0] ?? '',
            'name'    => $e['sn'][0] ?? '',
            'email'   => $e['mail'][0] ?? '',
            'url'     => $e['x-de-mensa-url'][0] ?? '',
            'kid'     => $e['x-de-mensa-kid'][0] ?? '',
        ];
    }
    usort($treffer, function ($a, $b) { return strcasecmp($a['name'] . ' ' . $a['vorname'], $b['name'] . ' ' . $b['vorname']); });
    $mehr = count($treffer) > $limit;
    if ($mehr) $treffer = array_slice($treffer, 0, $limit);
    return ['treffer' => $treffer, 'mehr' => $mehr];
}
