<?php
/**
 * IMAP-Diagnose im Browser – zum Hochladen auf den Mensa-Server und anschließenden LÖSCHEN.
 *
 * Prüft, welche Anmeldeverfahren der Mailserver anbietet (OAuth2, PLAIN, Master-User) und ob ein
 * Abruf der letzten Mails möglich ist. Es wird nichts gespeichert oder protokolliert.
 *
 * Sicherheit:
 *  - Läuft nur über HTTPS und nur, wenn unten ein Zugangsschlüssel gesetzt ist (ohne Schlüssel: gesperrt).
 *  - Der Schlüssel muss bei jedem Aufruf eingegeben werden; Passwörter werden nur per POST übertragen.
 *  - Nach dem Test die Datei vom Server löschen.
 */
$ZUGANGSSCHLUESSEL = '';            // <- hier ein langes Zufallswort eintragen (nur für die Testzeit)
$STANDARD_HOST     = 'localhost';   // Mailserver, meist 'localhost' oder z.B. 'mail.mensa.de'

header('X-Robots-Tag: noindex'); header('Cache-Control: no-store');
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if ($ZUGANGSSCHLUESSEL === '' || strlen($ZUGANGSSCHLUESSEL) < 12) { http_response_code(403); exit('Gesperrt: In der Datei zuerst einen Zugangsschluessel (mind. 12 Zeichen) eintragen.'); }
if (!$https) { http_response_code(403); exit('Nur ueber HTTPS.'); }

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function imap_cmd($fp, string $tag, string $c): array {
    fwrite($fp, "$tag $c\r\n");
    $z = [];
    while (($l = fgets($fp, 8192)) !== false) {
        $l = rtrim($l, "\r\n");
        if (strpos($l, "$tag ") === 0) return [stripos($l, "$tag OK") === 0, $z, $l];
        $z[] = $l;
    }
    return [false, $z, 'Verbindung beendet'];
}
function imap_caps(array $z): array {
    foreach ($z as $l) if (stripos($l, '* CAPABILITY') === 0) return preg_split('/\s+/', trim(substr($l, 12)));
    return [];
}
function imap_open_conn(string $host, int $port, array &$log) {
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $ziel = ($port === 993 ? 'ssl://' : 'tcp://') . "$host:$port";
    $fp = @stream_socket_client($ziel, $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) { $log[] = "FEHLER: Verbindung zu $ziel nicht möglich: $es ($en)"; return [null, []]; }
    stream_set_timeout($fp, 15);
    $gruss = rtrim((string)fgets($fp, 4096));
    $log[] = 'Begrüßung: ' . $gruss;
    if ($gruss === '') { $log[] = 'FEHLER: keine Begrüßung (falscher Port/TLS-Modus?)'; return [null, []]; }
    [, $z] = imap_cmd($fp, 'a1', 'CAPABILITY'); $c = imap_caps($z);
    if ($port !== 993 && in_array('STARTTLS', $c, true)) {
        [$ok] = imap_cmd($fp, 'a2', 'STARTTLS');
        if ($ok && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { [, $z] = imap_cmd($fp, 'a3', 'CAPABILITY'); $c = imap_caps($z); $log[] = '(STARTTLS aktiviert)'; }
        else { $log[] = 'FEHLER: STARTTLS fehlgeschlagen'; return [null, []]; }
    }
    return [$fp, $c];
}

$log = []; $lauf = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lauf = true;
    if (!hash_equals($ZUGANGSSCHLUESSEL, (string)($_POST['key'] ?? ''))) { http_response_code(403); exit('Falscher Schluessel.'); }
    $host = trim((string)($_POST['host'] ?? $STANDARD_HOST));
    $port = (int)($_POST['port'] ?? 993);
    $user = (string)($_POST['user'] ?? '');
    $pw   = (string)($_POST['pw'] ?? '');
    $master = (string)($_POST['master'] ?? ''); $masterpw = (string)($_POST['masterpw'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.\-]+$/', $host) || $port < 1 || $port > 65535) { $log[] = 'Ungültiger Host/Port.'; }
    else {
        $log[] = "== Verbindung zu $host:$port (PHP " . PHP_VERSION . ', openssl: ' . (extension_loaded('openssl') ? 'ja' : 'NEIN') . ')';
        [$fp, $c] = imap_open_conn($host, $port, $log);
        if ($fp) {
            $log[] = '== Fähigkeiten: ' . implode(' ', $c);
            $sasl = array_values(array_filter($c, fn($x) => stripos($x, 'AUTH=') === 0));
            $oauth = array_intersect(['AUTH=XOAUTH2', 'AUTH=OAUTHBEARER'], array_map('strtoupper', $c));
            $log[] = 'Anmeldeverfahren: ' . ($sasl ? implode(', ', $sasl) : 'keine genannt');
            $log[] = 'OAuth2/Token-Anmeldung: ' . ($oauth ? 'JA (' . implode(', ', $oauth) . ')' : 'nein');
            $log[] = 'Klartext-Login gesperrt (LOGINDISABLED): ' . (in_array('LOGINDISABLED', $c, true) ? 'ja' : 'nein');
            if ($user !== '' && $pw !== '') {
                $log[] = "== Login als $user";
                [$ok, , $letzte] = imap_cmd($fp, 'b1', 'AUTHENTICATE PLAIN ' . base64_encode("\0$user\0$pw"));
                if (!$ok) [$ok, , $letzte] = imap_cmd($fp, 'b2', 'LOGIN "' . addcslashes($user, '"\\') . '" "' . addcslashes($pw, '"\\') . '"');
                $log[] = $ok ? 'Login: OK' : "Login: FEHLGESCHLAGEN ($letzte)";
                if ($ok) {
                    [, $z] = imap_cmd($fp, 'c1', 'EXAMINE INBOX');
                    $n = 0; foreach ($z as $l) if (preg_match('/^\* (\d+) EXISTS/', $l, $m)) $n = (int)$m[1];
                    $log[] = "INBOX: $n Mails";
                    if ($n > 0) {
                        [, $z] = imap_cmd($fp, 'c2', 'FETCH ' . max(1, $n - 2) . ":$n (BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)])");
                        $log[] = 'Letzte Kopfzeilen (Beweis, dass der Abruf geht):';
                        foreach ($z as $l) if (preg_match('/^(From|Subject|Date):/i', $l)) $log[] = '  ' . (function_exists('mb_decode_mimeheader') ? mb_decode_mimeheader($l) : $l);
                    }
                    imap_cmd($fp, 'c9', 'LOGOUT');
                }
            }
            if ($master !== '' && $user !== '') {
                $log[] = "== Master-User-Test: $user über Master-Konto $master";
                [$fp2] = imap_open_conn($host, $port, $log);
                if ($fp2) {
                    [$ok] = imap_cmd($fp2, 'd1', 'AUTHENTICATE PLAIN ' . base64_encode("$user\0$master\0$masterpw"));
                    $log[] = $ok ? 'Master-Login: OK -> Anmeldung ohne Passwort des Users möglich' : 'Master-Login: nicht möglich';
                    imap_cmd($fp2, 'd9', 'LOGOUT');
                }
            }
            $log[] = '';
            $log[] = '== Einschätzung';
            $log[] = $oauth ? 'Token-Anmeldung wird angeboten: möglich ohne eigene Passwortverwaltung, sofern ein OAuth-Anbieter eingerichtet ist.'
                            : 'Kein OAuth2: ohne eigene Passwortverwaltung bleibt nur Weiterreichen des Login-Passworts (falls identisch) oder ein Master-User.';
        }
    }
}
?><!DOCTYPE html>
<html lang="de"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>IMAP-Test</title>
<style>body{font:15px system-ui;max-width:760px;margin:30px auto;padding:0 12px}label{display:block;margin:8px 0}input{padding:5px;width:260px}pre{background:#f4f4f4;padding:12px;white-space:pre-wrap}</style></head><body>
<h1>IMAP-Test</h1>
<p>Nach dem Test diese Datei vom Server löschen. Es wird nichts gespeichert.</p>
<form method="post" autocomplete="off">
<label>Zugangsschlüssel <input type="password" name="key" required></label>
<label>Mailserver <input name="host" value="<?= h($_POST['host'] ?? $STANDARD_HOST) ?>"></label>
<label>Port (993 = TLS, 143 = STARTTLS) <input name="port" value="<?= h($_POST['port'] ?? '993') ?>"></label>
<label>Mail-Benutzername (optional) <input name="user" value="<?= h($_POST['user'] ?? '') ?>"></label>
<label>Passwort (optional) <input type="password" name="pw"></label>
<details><summary>Master-User-Test (optional)</summary>
<label>Master-Konto <input name="master"></label><label>Master-Passwort <input type="password" name="masterpw"></label></details>
<p><button>Prüfen</button></p></form>
<?php if ($lauf): ?><pre><?= h(implode("\n", $log)) ?></pre><?php endif; ?>
</body></html>
