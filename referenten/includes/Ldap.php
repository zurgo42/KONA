<?php
/**
 * LDAP-Abfrage für den Mitgliederabgleich (eigenständig, Einstellungen REF_LDAP_* in config.php).
 * Verfahren wie in KONA (ldap_functions.php): Mitgliedsnummer = uid, Mitglied = Treffer mit Gruppenfilter.
 */
class RefLdap {
    /** uid zur Mitgliedsnummer: fehlt die führende 0, wird das Präfix 049 ergänzt (Mensa-Konvention) */
    public static function uid(string $mnr): string {
        $mnr = trim($mnr);
        return ($mnr !== '' && $mnr[0] !== '0') ? '049' . $mnr : $mnr;
    }

    /**
     * Prüft Mitgliedsnummern. Liefert ['mitglieder' => [mnr => true|false]] oder ['error' => '...'].
     */
    public static function pruefen(array $mnrs): array {
        if (!REF_LDAP_ENABLED) {
            return ['error' => 'LDAP ist nicht aktiviert (REF_LDAP_ENABLED in config.php).'];
        }
        if (!function_exists('ldap_connect')) {
            return ['error' => 'Die PHP-Erweiterung ldap fehlt auf dem Server.'];
        }
        $ldap = @ldap_connect(REF_LDAP_HOST, (int)REF_LDAP_PORT);
        if (!$ldap) {
            return ['error' => 'Keine Verbindung zu ' . REF_LDAP_HOST];
        }
        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($ldap, LDAP_OPT_NETWORK_TIMEOUT, 10);
        if (!@ldap_bind($ldap, REF_LDAP_BIND_DN, REF_LDAP_BIND_PW)) {
            $fehler = 'LDAP-Anmeldung fehlgeschlagen: ' . ldap_error($ldap) . ' (Code ' . ldap_errno($ldap) . ')';
            ldap_close($ldap);
            return ['error' => $fehler];
        }

        $ergebnis = [];
        foreach ($mnrs as $mnr) {
            $mnr = (string)$mnr;
            $uid = self::uid($mnr);
            if ($uid === '') { $ergebnis[$mnr] = false; continue; }
            $filter = '(&(uid=' . ldap_escape($uid, '', LDAP_ESCAPE_FILTER) . ')' . REF_LDAP_FILTER . ')';
            $sr = @ldap_search($ldap, REF_LDAP_BASE, $filter, ['uid'], 0, 1);
            if ($sr === false) {
                $fehler = 'LDAP-Suche fehlgeschlagen: ' . ldap_error($ldap);
                ldap_close($ldap);
                return ['error' => $fehler];
            }
            $ergebnis[$mnr] = ldap_count_entries($ldap, $sr) > 0;
        }
        ldap_close($ldap);

        // Plausibilität: findet die Abfrage niemanden, ist sehr wahrscheinlich die Konfiguration falsch
        if ($ergebnis && !in_array(true, $ergebnis, true)) {
            return ['error' => 'Kein einziger Referent wurde im LDAP gefunden – vermutlich stimmen REF_LDAP_BASE oder REF_LDAP_FILTER nicht. Es wird nichts angezeigt.'];
        }
        return ['mitglieder' => $ergebnis];
    }
}
