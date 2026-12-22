<?php
/**
 * IMAP-Diagnose: Was kann der Mailserver? (Kommandozeile, keine PHP-Erweiterung nötig)
 *
 *   php tools/imap_test.php HOST [PORT] [BENUTZER]
 *
 * Beispiele:
 *   php tools/imap_test.php mail.mensa.de              (nur Server-Fähigkeiten prüfen, kein Login)
 *   php tools/imap_test.php mail.mensa.de 993 hans     (zusätzlich Login mit Passwort-Abfrage)
 *
 * Optional (Master-User / Proxy-Login ohne Passwort des Users):
 *   IMAP_MASTER=masteruser IMAP_MASTER_PW=geheim php tools/imap_test.php mail.mensa.de 993 hans
 *
 * Es wird nichts gespeichert. Passwörter werden nur für diesen Lauf im Speicher gehalten.
 * Port 993 = TLS von Anfang an, Port 143 = STARTTLS.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Nur über die Kommandozeile.\n"); }

$host = $argv[1] ?? '';
$port = (int)($argv[2] ?? 993);
$user = $argv[3] ?? '';
if ($host === '') { fwrite(STDERR, "Aufruf: php tools/imap_test.php HOST [PORT] [BENUTZER]\n"); exit(1); }

function out($s) { echo $s . "\n"; }

/** Sendet einen Befehl und liest bis zur getaggten Antwort. Gibt [ok, zeilen] zurück. */
function cmd($fp, string $tag, string $c, bool $verbergen = false): array {
    fwrite($fp, "$tag $c\r\n");
    $zeilen = [];
    while (($l = fgets($fp, 8192)) !== false) {
        $l = rtrim($l, "\r\n");
        if (strpos($l, "$tag ") === 0) return [stripos($l, "$tag OK") === 0, $zeilen, $l];
        $zeilen[] = $l;
    }
    return [false, $zeilen, 'Verbindung beendet'];
}

function caps(array $zeilen): array {
    foreach ($zeilen as $l) if (stripos($l, '* CAPABILITY') === 0) return preg_split('/\s+/', trim(substr($l, 12)));
    return [];
}

function dekodiere(string $s): string {
    return function_exists('mb_decode_mimeheader') ? mb_decode_mimeheader($s) : $s;
}

$ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
$ziel = ($port === 993 ? 'ssl://' : 'tcp://') . "$host:$port";
out("== Verbindung zu $ziel");
$fp = @stream_socket_client($ziel, $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx);
if (!$fp) { out("FEHLER: $es ($en)"); exit(2); }
stream_set_timeout($fp, 15);
$gruss = rtrim((string)fgets($fp, 4096));
out('Begrüßung: ' . $gruss);
if ($gruss === '') { out('FEHLER: Der Server hat die Verbindung ohne Begrüßung geschlossen (falscher Port/TLS-Modus?).'); exit(2); }

[$ok, $z] = cmd($fp, 'a1', 'CAPABILITY');
$c = caps($z);
if ($port !== 993 && in_array('STARTTLS', $c, true)) {
    out('STARTTLS wird aktiviert ...');
    [$ok2] = cmd($fp, 'a2', 'STARTTLS');
    if ($ok2 && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        [$ok, $z] = cmd($fp, 'a3', 'CAPABILITY'); $c = caps($z);
    } else { out('FEHLER: STARTTLS fehlgeschlagen'); exit(2); }
}
out("== Fähigkeiten: " . implode(' ', $c));

$sasl = array_values(array_filter($c, fn($x) => stripos($x, 'AUTH=') === 0));
out('Anmeldeverfahren: ' . ($sasl ? implode(', ', $sasl) : 'keine genannt'));
$oauth = array_intersect(['AUTH=XOAUTH2', 'AUTH=OAUTHBEARER'], array_map('strtoupper', $c));
out('');
out('OAuth2/Token-Anmeldung (ohne Passwort in KONA): ' . ($oauth ? 'JA (' . implode(', ', $oauth) . ')' : 'nein'));
out('Klartext-Login gesperrt (LOGINDISABLED): ' . (in_array('LOGINDISABLED', $c, true) ? 'ja (nur über TLS/SASL)' : 'nein'));

$passwort = '';
if ($user !== '') {
    $passwort = getenv('IMAP_PW') ?: '';
    if ($passwort === '') { fwrite(STDOUT, "Passwort für $user (wird sichtbar eingegeben, nichts wird gespeichert): "); $passwort = trim((string)fgets(STDIN)); }
    out("== Login als $user");
    $pl = base64_encode("\0$user\0$passwort");
    [$ok, $z, $letzte] = cmd($fp, 'b1', "AUTHENTICATE PLAIN $pl");
    if (!$ok) { // Server ohne SASL-IR
        out('(Direktes PLAIN nicht akzeptiert, versuche LOGIN)');
        [$ok, $z, $letzte] = cmd($fp, 'b2', 'LOGIN "' . addcslashes($user, '"\\') . '" "' . addcslashes($passwort, '"\\') . '"');
    }
    out($ok ? 'Login: OK' : "Login: FEHLGESCHLAGEN ($letzte)");
    if ($ok) {
        [$ok, $z] = cmd($fp, 'c1', 'EXAMINE INBOX');
        foreach ($z as $l) if (preg_match('/^\* (\d+) EXISTS/', $l, $m)) out("INBOX: {$m[1]} Mails");
        $n = 0; foreach ($z as $l) if (preg_match('/^\* (\d+) EXISTS/', $l, $m)) $n = (int)$m[1];
        if ($n > 0) {
            $von = max(1, $n - 2);
            [$ok, $z] = cmd($fp, 'c2', "FETCH $von:$n (UID BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)])");
            out('Die letzten Kopfzeilen (Beweis, dass der Abruf geht):');
            foreach ($z as $l) if (preg_match('/^(From|Subject|Date):/i', $l)) out('  ' . dekodiere($l));
        }
        cmd($fp, 'c9', 'LOGOUT');
    }
}

$master = getenv('IMAP_MASTER') ?: '';
if ($master !== '' && $user !== '') {
    out('');
    out("== Master-User-Test: Login als $user mit Master-Konto $master");
    $fp2 = @stream_socket_client($ziel, $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx);
    if ($fp2) {
        fgets($fp2, 4096);
        if ($port !== 993 && in_array('STARTTLS', $c, true)) { cmd($fp2, 'd0', 'STARTTLS'); stream_socket_enable_crypto($fp2, true, STREAM_CRYPTO_METHOD_TLS_CLIENT); }
        $pl = base64_encode("$user\0$master\0" . (getenv('IMAP_MASTER_PW') ?: ''));
        [$ok] = cmd($fp2, 'd1', "AUTHENTICATE PLAIN $pl");
        out($ok ? 'Master-Login (Proxy-Authorization): OK  -> KONA könnte ohne Passwort der User arbeiten' : 'Master-Login: nicht möglich');
        cmd($fp2, 'd9', 'LOGOUT');
    }
}

out('');
out('== Einschätzung');
if ($oauth) out('Token-Anmeldung wird angeboten: möglich ohne eigene Passwortverwaltung, sofern ein OAuth-Anbieter eingerichtet ist (Frage an den Mailserver-Betreiber).');
else out('Kein OAuth2 beim Server: ohne eigene Passwortverwaltung bleibt nur das Weiterreichen des Login-Passworts (falls identisch) oder ein Master-User.');
