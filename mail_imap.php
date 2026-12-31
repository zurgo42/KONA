<?php
/**
 * mail_imap.php - Minimaler IMAP-Client (ohne PHP-Erweiterung) und Mail-Parser für das Modul "Mails" (tab_mail.php)
 *
 * Das Passwort des Postfachs wird NICHT dauerhaft gespeichert: Es liegt nur für die Dauer der Sitzung
 * verschlüsselt in der Session (Schlüssel in einem eigenen Cookie, der nie auf dem Server liegt).
 */

/** Verbindungsdaten: Konstanten MAIL_IMAP_HOST / MAIL_IMAP_PORT in config.php, sonst mail.mensa.de:993 */
function mail_imap_ziel(): array {
    return [defined('MAIL_IMAP_HOST') ? MAIL_IMAP_HOST : 'mail.mensa.de', defined('MAIL_IMAP_PORT') ? (int)MAIL_IMAP_PORT : 993];
}

require_once __DIR__ . '/mail_schreiben.php';

// ---------- Passwort nur für die Sitzung ----------

/** Laufzeit des Schlüssel-Cookies: wie die Anmeldesitzung (Vorgabe 15 Tage); über MAIL_COOKIE_TAGE in config.php änderbar. */
function mail_pw_cookie_dauer(): int {
    if (defined('MAIL_COOKIE_TAGE') && (int)MAIL_COOKIE_TAGE > 0) return (int)MAIL_COOKIE_TAGE * 86400;
    $c = (int)ini_get('session.cookie_lifetime');
    return $c > 0 ? $c : 15 * 86400;
}

/** Verschlüsselte Ablage serverseitig: die Sitzung (PHP-Session) wird nach kurzer Inaktivität serverseitig aufgeräumt, das Cookie bleibt. Die Datenbank enthält nur den verschlüsselten Wert, der Schlüssel liegt nur im Cookie. */
function mail_pw_tabelle(): ?PDO {
    $pdo = $GLOBALS['pdo'] ?? null;
    if (!($pdo instanceof PDO)) return null;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS svmail_pw (id_hash CHAR(64) NOT NULL PRIMARY KEY, enc TEXT NOT NULL, gueltig_bis INT NOT NULL) DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { return null; }
    return $pdo;
}

function mail_pw_setzen(string $pw): bool {
    if (!function_exists('openssl_encrypt')) return false;
    $key = random_bytes(32);
    $id = random_bytes(16);
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($pw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($c === false) return false;
    $enc = base64_encode($iv . $tag . $c);
    $bis = time() + mail_pw_cookie_dauer();
    $cv = base64_encode($id . $key);
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie('kona_mk', $cv, ['expires' => $bis, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE['kona_mk'] = $cv;
    $_SESSION['mail_pw_enc'] = $enc;
    if ($pdo = mail_pw_tabelle()) {
        try {
            $pdo->prepare("DELETE FROM svmail_pw WHERE gueltig_bis < ?")->execute([time()]);
            $pdo->prepare("REPLACE INTO svmail_pw (id_hash, enc, gueltig_bis) VALUES (?, ?, ?)")->execute([hash('sha256', $id), $enc, $bis]);
        } catch (Throwable $e) { error_log('mail_pw_setzen: ' . $e->getMessage()); }
    }
    return true;
}

function mail_pw_holen(): ?string {
    if (empty($_COOKIE['kona_mk'])) return null;
    $ck = base64_decode((string)$_COOKIE['kona_mk'], true);
    if ($ck === false || (strlen($ck) !== 48 && strlen($ck) !== 32)) return null;
    $key = substr($ck, -32);
    $enc = $_SESSION['mail_pw_enc'] ?? '';
    if ($enc === '' && strlen($ck) === 48 && ($pdo = mail_pw_tabelle())) {   // Sitzung abgelaufen, Cookie noch da: aus der Datenbank wiederherstellen
        try {
            $st = $pdo->prepare("SELECT enc FROM svmail_pw WHERE id_hash = ? AND gueltig_bis >= ?");
            $st->execute([hash('sha256', substr($ck, 0, 16)), time()]);
            $enc = (string)$st->fetchColumn();
            if ($enc !== '') $_SESSION['mail_pw_enc'] = $enc;
        } catch (Throwable $e) {}
    }
    if ($enc === '') return null;
    $raw = base64_decode((string)$enc, true);
    if ($raw === false || strlen($raw) < 29) return null;
    $pw = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $pw === false ? null : $pw;
}

function mail_pw_vergessen(): void {
    unset($_SESSION['mail_pw_enc'], $_SESSION['mail_demo_offen']);
    if (isset($_COOKIE['kona_mk'])) {
        $ck = base64_decode((string)$_COOKIE['kona_mk'], true);
        if ($ck !== false && strlen($ck) === 48 && ($pdo = mail_pw_tabelle())) {
            try { $pdo->prepare("DELETE FROM svmail_pw WHERE id_hash = ?")->execute([hash('sha256', substr($ck, 0, 16))]); } catch (Throwable $e) {}
        }
        setcookie('kona_mk', '', ['expires' => 1, 'path' => '/']); unset($_COOKIE['kona_mk']);
    }
}

// ---------- IMAP ----------

class MailImap {
    private $fp = null;
    private int $n = 0;
    public string $fehler = '';

    public function verbinden(string $host, int $port): bool {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $this->fp = @stream_socket_client(($port === 993 ? 'ssl://' : 'tcp://') . "$host:$port", $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->fp) { $this->fehler = 'Mailserver nicht erreichbar'; return false; }
        stream_set_timeout($this->fp, 20);
        if (trim((string)fgets($this->fp, 4096)) === '') { $this->fehler = 'Mailserver antwortet nicht'; return false; }
        if ($port !== 993 && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {   // Port 143: STARTTLS (nur lokal ohne)
            [$ok] = $this->cmd('STARTTLS');
            if (!$ok || !stream_socket_enable_crypto($this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { $this->fehler = 'TLS nicht möglich'; return false; }
        }
        return true;
    }

    /** Liest eine VOLLSTÄNDIGE Zeile (auch sehr lange, z.B. SEARCH-Ergebnisse mit zehntausenden Nummern) */
    private function zeile() {
        $l = '';
        while (($t = fgets($this->fp, 8192)) !== false) {
            $l .= $t;
            if (substr($t, -1) === "\n") break;
        }
        return $l === '' ? false : $l;
    }

    /** Sendet einen Befehl. Gibt [ok, untagged] zurück; untagged = Liste von ['zeile'=>…, 'lit'=>[Literale]] */
    public function cmd(string $c): array {
        $tag = 'k' . (++$this->n);
        fwrite($this->fp, "$tag $c\r\n");
        $res = [];
        while (($l = $this->zeile()) !== false) {
            $l = rtrim($l, "\r\n");
            if (strpos($l, "$tag ") === 0) return [stripos($l, "$tag OK") === 0, $res];
            $e = ['zeile' => $l, 'erste' => $l, 'lit' => []];
            while (preg_match('/\{(\d+)\}$/', $e['zeile'], $m)) {
                $len = (int)$m[1];
                if ($len > 8 * 1024 * 1024) { $this->fehler = 'Mail zu groß'; return [false, []]; }
                $buf = '';
                while (strlen($buf) < $len && ($d = fread($this->fp, $len - strlen($buf))) !== false && $d !== '') $buf .= $d;
                $e['lit'][] = $buf;
                $e['zeile'] = rtrim((string)$this->zeile(), "\r\n");   // Rest nach dem Literal
            }
            $res[] = $e;
        }
        return [false, $res];
    }

    private static function q(string $s): string { return '"' . addcslashes($s, '"\\') . '"'; }

    public function anmelden(string $user, string $pw): bool {
        [$ok] = $this->cmd('AUTHENTICATE PLAIN ' . base64_encode("\0$user\0$pw"));
        if (!$ok) [$ok] = $this->cmd('LOGIN ' . self::q($user) . ' ' . self::q($pw));
        if (!$ok) $this->fehler = 'Anmeldung am Postfach fehlgeschlagen';
        return $ok;
    }

    public int $uidvalidity = 0;   // gehört zur UID: zusammen ergeben sie einen dauerhaften Schlüssel je Mail

    /** $schreibend = false: EXAMINE (nur lesen, Standard); true: SELECT (nur für Löschen/Beantworten) */
    public function inbox_oeffnen(bool $schreibend = false): int {
        [$ok, $z] = $this->cmd(($schreibend ? 'SELECT' : 'EXAMINE') . ' INBOX');
        $n = 0;
        foreach ($z as $e) {
            if (preg_match('/^\* (\d+) EXISTS/', $e['zeile'], $m)) $n = (int)$m[1];
            if (preg_match('/UIDVALIDITY (\d+)/', $e['zeile'], $m)) $this->uidvalidity = (int)$m[1];
        }
        return $ok ? $n : 0;
    }

    /**
     * Die letzten $x Mails (neueste zuerst): [['uid','gelesen','from','subject','date'], …]
     * $nur_ungelesen: nur Mails ohne Gelesen-Markierung. $absender: Suchbegriffe für Absender und Betreff (Teilstring, ODER-verknüpft); $ausblenden: true = diese Mails weglassen, false = nur diese zeigen
     */
    public function letzte(int $gesamt, int $x, array $absender = [], bool $ausblenden = true, bool $nur_ungelesen = false, bool $nur_unbeantwortet = false, bool $offen = false): array {
        if ($gesamt < 1) return [];
        $teile = [];
        foreach ($absender as $w) { $w = trim($w); if ($w !== '') $teile[] = self::q($w); }
        if ($teile || $nur_ungelesen || $nur_unbeantwortet || $offen) {
            // $offen = noch nicht beantwortet (ungelesen oder gelesen), nur die letzten MAIL_OFFEN_TAGE Tage; Beantwortetes ist erledigt, auch wenn es ungelesen blieb
            $kriterium = $offen ? 'UNANSWERED SINCE ' . date('j-M-Y', strtotime('-' . MAIL_OFFEN_TAGE . ' days'))
                : trim(($nur_ungelesen ? 'UNSEEN ' : '') . ($nur_unbeantwortet ? 'UNANSWERED' : ''));
            if ($teile) {
                // Treffer = Begriff im Absender ODER im Betreff
                if ($ausblenden) { $kriterium .= ' ' . implode(' ', array_map(fn($t) => "NOT FROM $t NOT SUBJECT $t", $teile)); }
                else {
                    $paare = array_map(fn($t) => "OR FROM $t SUBJECT $t", $teile);
                    $kriterium .= ' ' . str_repeat('OR ', count($paare) - 1) . implode(' ', $paare);
                }
            }
            $kriterium = trim($kriterium);
            [$ok, $z] = $this->cmd("SEARCH $kriterium");
            $nummern = [];
            foreach ($z as $e) if (preg_match('/^\* SEARCH ?(.*)$/', $e['zeile'], $m)) $nummern = array_map('intval', preg_split('/\s+/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY));
            if (!$ok || !$nummern) return [];
            $menge = implode(',', array_slice($nummern, -$x));
        } else {
            $menge = max(1, $gesamt - $x + 1) . ":$gesamt";
        }
        [$ok, $z] = $this->cmd("FETCH $menge (UID FLAGS BODY.PEEK[HEADER.FIELDS (FROM SUBJECT DATE)])");
        $liste = [];
        foreach ($z as $e) {
            if (!preg_match('/^\* (\d+) FETCH/', $e['erste']) || !preg_match('/\bUID (\d+)/', $e['erste'], $mu)) continue;
            $h = mail_header_parsen($e['lit'][0] ?? '');
            $liste[] = [
                'uid' => (int)$mu[1],
                'gelesen' => (bool)preg_match('/FLAGS \([^)]*\\\\Seen/i', $e['erste']),
                'beantwortet' => (bool)preg_match('/FLAGS \([^)]*\\\\Answered/i', $e['erste']),
                'from' => mail_header_dekodieren($h['from'] ?? ''),
                'subject' => mail_header_dekodieren($h['subject'] ?? ''),
                'date' => $h['date'] ?? '',
            ];
        }
        // Neueste zuerst nach Datum der Mail (die Reihenfolge im Postfach entspricht nicht immer dem Datum)
        usort($liste, function ($a, $b) {
            $d = (strtotime($b['date']) ?: 0) <=> (strtotime($a['date']) ?: 0);
            return $d !== 0 ? $d : $b['uid'] <=> $a['uid'];
        });
        return $liste;
    }

    /** Eine ganze Mail (Rohtext) per UID, ohne sie als gelesen zu markieren; null wenn nicht vorhanden */
    public function roh(int $uid): ?string {
        [$ok, $z] = $this->cmd("UID FETCH $uid (BODY.PEEK[])");
        foreach ($z as $e) if (!empty($e['lit'][0])) return $e['lit'][0];
        return null;
    }

    private ?array $caps = null;

    private function faehigkeiten(): array {
        if ($this->caps === null) {
            $this->caps = [];
            [$ok, $z] = $this->cmd('CAPABILITY');
            foreach ($z as $e) if (preg_match('/^\* CAPABILITY (.*)$/i', $e['zeile'], $m)) $this->caps = array_map('strtoupper', preg_split('/\s+/', trim($m[1])));
        }
        return $this->caps;
    }

    /** Verschiebt Mails (UIDs) in den Papierkorb-Ordner; legt ihn bei Bedarf an. Voraussetzung: inbox_oeffnen(true) */
    public function in_papierkorb(array $uids, string $ordner): bool {
        $uids = array_values(array_filter(array_map('intval', $uids), fn($u) => $u > 0));
        if (!$uids) return false;
        $set = implode(',', $uids);
        $o = self::q($ordner);
        $caps = $this->faehigkeiten();
        $verb = in_array('MOVE', $caps, true) ? 'UID MOVE' : 'UID COPY';
        [$ok] = $this->cmd("$verb $set $o");
        if (!$ok) {
            $this->cmd("CREATE $o"); $this->cmd("SUBSCRIBE $o");   // Ordner fehlte vielleicht
            [$ok] = $this->cmd("$verb $set $o");
        }
        if (!$ok) { $this->fehler = 'Der Mailserver hat das Verschieben abgelehnt'; return false; }
        if ($verb === 'UID COPY') {
            $this->cmd("UID STORE $set +FLAGS.SILENT (\\Deleted)");
            if (in_array('UIDPLUS', $caps, true)) $this->cmd("UID EXPUNGE $set");   // nur diese Mails, nie fremd markierte
        }
        return true;
    }

    public function als_beantwortet(int $uid): bool {
        if ($uid < 1) return true;
        [$ok] = $this->cmd("UID STORE $uid +FLAGS.SILENT (\\Answered \\Seen)");
        return $ok;
    }

    /** Legt eine Nachricht (Rohtext, CRLF) in einem Ordner ab (z. B. "Sent"); legt den Ordner bei Bedarf an */
    public function ablegen(string $ordner, string $nachricht): bool {
        for ($versuch = 0; $versuch < 2; $versuch++) {
            $tag = 'k' . (++$this->n);
            fwrite($this->fp, "$tag APPEND " . self::q($ordner) . " (\\Seen) {" . strlen($nachricht) . "}\r\n");
            $l = $this->zeile();
            if ($l !== false && $l[0] === '+') {
                fwrite($this->fp, $nachricht . "\r\n");
                while (($l = $this->zeile()) !== false) if (strpos($l, "$tag ") === 0) return stripos($l, "$tag OK") === 0;
                return false;
            }
            // abgelehnt (die tagged-Antwort ist schon gelesen, falls sie mit dem Tag beginnt): Ordner anlegen und noch einmal
            if ($l !== false && strpos($l, "$tag ") !== 0) { while (($l = $this->zeile()) !== false) if (strpos($l, "$tag ") === 0) break; }
            $this->cmd('CREATE ' . self::q($ordner)); $this->cmd('SUBSCRIBE ' . self::q($ordner));
        }
        return false;
    }

    public function schliessen(): void { if ($this->fp) { @$this->cmd('LOGOUT'); @fclose($this->fp); $this->fp = null; } }
}

// ---------- Mail-Parser ----------

function mail_header_parsen(string $kopf): array {
    $kopf = preg_replace("/\r?\n[ \t]+/", ' ', $kopf);   // gefaltete Zeilen zusammenfügen
    $h = [];
    foreach (preg_split("/\r?\n/", $kopf) as $l) {
        if (preg_match('/^([A-Za-z0-9\-]+):\s*(.*)$/', $l, $m)) { $k = strtolower($m[1]); if (!isset($h[$k])) $h[$k] = trim($m[2]); }
    }
    return $h;
}

function mail_header_dekodieren(string $s): string {
    if ($s === '' || strpos($s, '=?') === false) return $s;   // nicht kodiert (z. B. rohes UTF-8): unverändert, sonst gehen Umlaute verloren
    $d = function_exists('iconv_mime_decode') ? @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : false;
    if ($d === false && function_exists('mb_decode_mimeheader')) $d = mb_decode_mimeheader($s);
    return $d === false ? $s : $d;
}

function mail_zeichensatz(string $text, string $cs): string {
    $cs = strtoupper(trim($cs, "\"' ")) ?: 'UTF-8';
    if ($cs === 'UTF-8' || $cs === 'US-ASCII') return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
    $r = @mb_convert_encoding($text, 'UTF-8', $cs);
    return $r === false ? $text : $r;
}

/** Header-Parameter wie charset=…, boundary=…, name=… aus einer Content-Type-Zeile */
function mail_params(string $wert): array {
    $p = [];
    if (preg_match_all('/;\s*([A-Za-z0-9\-*]+)=(?:"([^"]*)"|([^;\s]*))/', $wert, $m, PREG_SET_ORDER))
        foreach ($m as $x) $p[strtolower($x[1])] = $x[2] !== '' ? $x[2] : ($x[3] ?? '');
    return $p;
}

/** Zerlegt eine Mail rekursiv; sammelt text/plain, text/html und Anhangnamen */
function mail_teile(string $roh, array &$aus, int $tiefe = 0): void {
    if ($tiefe > 8) return;
    $t = preg_split("/\r?\n\r?\n/", $roh, 2);
    $h = mail_header_parsen($t[0]);
    $body = $t[1] ?? '';
    $ct = $h['content-type'] ?? 'text/plain';
    $typ = strtolower(trim(explode(';', $ct)[0]));
    $par = mail_params($ct);
    if (strpos($typ, 'multipart/') === 0 && !empty($par['boundary'])) {
        $b = preg_quote($par['boundary'], '/');
        foreach (preg_split('/\r?\n?--' . $b . '(?:--)?[ \t]*\r?\n?/', $body) as $i => $teil) {
            if ($i === 0 || trim($teil) === '') continue;
            mail_teile($teil, $aus, $tiefe + 1);
        }
        return;
    }
    $disp = $h['content-disposition'] ?? '';
    $name = mail_params($disp)['filename'] ?? ($par['name'] ?? '');
    if ($name !== '' || stripos($disp, 'attachment') === 0) { $aus['anhang'][] = mail_header_dekodieren($name !== '' ? $name : $typ); return; }
    $enc = strtolower($h['content-transfer-encoding'] ?? '7bit');
    if ($enc === 'base64') $body = base64_decode($body);
    elseif ($enc === 'quoted-printable') $body = quoted_printable_decode($body);
    if ($typ === 'text/plain') $aus['text'][] = mail_zeichensatz($body, $par['charset'] ?? 'UTF-8');
    elseif ($typ === 'text/html') $aus['html'][] = mail_zeichensatz($body, $par['charset'] ?? 'UTF-8');
    elseif (strpos($typ, 'message/rfc822') === 0) $aus['text'][] = '[angehängte Mail]';
    else $aus['anhang'][] = $typ;
}

/** Gibt ['from','to','subject','date','text','anhang'] zurück; HTML wird nur als reiner Text angezeigt (kein Skript, keine Bilder) */
function mail_lesen(string $roh): array {
    $t = preg_split("/\r?\n\r?\n/", $roh, 2);
    $h = mail_header_parsen($t[0]);
    $aus = ['text' => [], 'html' => [], 'anhang' => []];
    mail_teile($roh, $aus);
    $text = trim(implode("\n\n", $aus['text']));
    if ($text === '' && $aus['html']) {
        $x = implode("\n", $aus['html']);
        $x = preg_replace('~<(script|style|head)\b.*?</\1>~is', '', $x);
        $x = preg_replace('~<br\s*/?>|</p>|</div>|</tr>|</li>~i', "\n", $x);
        $text = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
    return [
        'from' => mail_header_dekodieren($h['from'] ?? ''), 'to' => mail_header_dekodieren($h['to'] ?? ''),
        'subject' => mail_header_dekodieren($h['subject'] ?? ''), 'date' => $h['date'] ?? '',
        'cc' => mail_header_dekodieren($h['cc'] ?? ''), 'replyto' => mail_header_dekodieren($h['reply-to'] ?? ''),
        'messageid' => trim((string)($h['message-id'] ?? '')), 'references' => trim((string)($h['references'] ?? '')),
        'text' => $text, 'anhang' => $aus['anhang'],
    ];
}

/** CSRF-Token für die Formulare des Mail-Tabs */
function mail_csrf(): string {
    if (empty($_SESSION['mail_csrf'])) $_SESSION['mail_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['mail_csrf'];
}

/**
 * Verarbeitet die Formulare des Mail-Tabs (Passwort eingeben / sperren). MUSS vor jeder Ausgabe aufgerufen werden
 * (Cookie). Bei Erfolg Weiterleitung; sonst Rückgabe der Fehlermeldung ('' = kein Fehler).
 */
function mail_post_verarbeiten(array $user, $pdo): string {
    $mnr = (string)($user['membership_number'] ?? '');
    if ($mnr === '' || !darf($user, 'mail.lesen')) return '';
    if (!hash_equals(mail_csrf(), (string)($_POST['csrf'] ?? ''))) return 'Ungültige Anfrage.';
    $aktion = $_POST['aktion'] ?? '';
    if ($aktion === 'sperren') { mail_pw_vergessen(); header('Location: index.php?tab=mail'); exit; }
    if (in_array($aktion, ['zust_speichern', 'loeschen', 'senden'], true)) {   // verändernde Aktionen: erst nach Zustimmung (mail_schreiben.php), mit Weiterleitung
        [$ok, $text] = mail_schreib_aktion($pdo, $user, $aktion, $_POST);
        if ($aktion === 'zust_speichern' && $ok) {   // Abruf zugestimmt, aber Postfach noch nicht geöffnet: auf das Passwort hinweisen
            $offen = function_exists('mail_demo_aktiv') && mail_demo_aktiv($pdo) ? mail_demo_offen() : (mail_pw_holen() !== null);
            if (!$offen) $text .= ' Bitte gib jetzt weiter unten dein Postfach-Passwort ein.';
        }
        $_SESSION['mail_flash'] = [$ok, $text];
        $zur = (string)($_POST['zurueck'] ?? '');
        if (!preg_match('/^\?tab=mail(&[a-z]+=[^&\s]*)*$/', $zur)) $zur = '?tab=mail';
        if ($aktion === 'senden' && !$ok) {   // Entwurf behalten und zurück zum Antwortformular
            $_SESSION['mail_entwurf'] = ['uid' => (int)($_POST['uid'] ?? 0), 'an' => (string)($_POST['an'] ?? ''), 'cc' => (string)($_POST['cc'] ?? ''), 'betreff' => (string)($_POST['betreff'] ?? ''), 'text' => (string)($_POST['text'] ?? '')];
            $zur = '?tab=mail&uid=' . (int)($_POST['uid'] ?? 0) . '&antwort=1';
        }
        session_write_close();
        header('Location: index.php' . $zur);
        exit;
    }
    if ($aktion === 'anmelden' && !mail_lesen_ok($pdo, (int)($user['member_id'] ?? 0))) return 'Bitte zuerst der Nutzung des Postfachs zustimmen.';
    if ($aktion === 'anmelden' && mail_demo_aktiv($pdo)) {   // Demo-Postfach: Passwortfeld ist vorbelegt, ein Klick genügt
        $_SESSION['mail_demo_offen'] = 1;
        session_write_close();
        header('Location: index.php?tab=mail');
        exit;
    }
    if ($aktion === 'anmelden') {
        $pw = (string)($_POST['mailpw'] ?? '');
        [$h, $p] = mail_imap_ziel();
        $c = new MailImap();
        if ($pw === '' || !$c->verbinden($h, $p) || !$c->anmelden($mnr, $pw)) return $c->fehler ?: 'Anmeldung fehlgeschlagen.';
        $c->schliessen();
        if (!mail_pw_setzen($pw)) return 'Das Passwort kann auf diesem Server nicht sicher gehalten werden (openssl fehlt).';
        session_write_close();
        header('Location: index.php?tab=mail');
        exit;
    }
    return '';
}

const MAIL_OFFEN_TAGE = 30;   // "offen" (ungelesen oder unbeantwortet) bezieht sich auf die letzten 30 Tage

/** Vorgabe des Absender-/Betreff-Filters (Admin → Mails); Vorgabe ab Werk siehe MAIL_STANDARDFILTER */
const MAIL_STANDARDFILTER = 'M2M, Infomail, Abwesenheitsnotiz, Confluence, Sitzungstool, failure';
/** Persönlich gespeicherter Filter (wird beim Klick auf "Filtern" gesetzt, "Standardfilter" löscht ihn) */
function mail_filter_tabelle($pdo): void {
    static $ok = false;
    if ($ok) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS svmail_filter (
        member_id INT NOT NULL PRIMARY KEY,
        f VARCHAR(500) NOT NULL DEFAULT '',
        fm VARCHAR(4) NOT NULL DEFAULT 'aus',
        u TINYINT(1) NOT NULL DEFAULT 0,
        b TINYINT(1) NOT NULL DEFAULT 0,
        x SMALLINT NOT NULL DEFAULT 20,
        gespeichert TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");
    $ok = true;
}

function mail_filter_laden($pdo, int $mid): ?array {
    try {
        mail_filter_tabelle($pdo);
        $st = $pdo->prepare("SELECT f, fm, u, b, x FROM svmail_filter WHERE member_id = ?");
        $st->execute([$mid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (Throwable $e) { return null; }
}

function mail_filter_speichern($pdo, int $mid, string $f, string $fm, bool $u, bool $b, int $x): void {
    try {
        mail_filter_tabelle($pdo);
        $pdo->prepare("REPLACE INTO svmail_filter (member_id, f, fm, u, b, x) VALUES (?, ?, ?, ?, ?, ?)")->execute([$mid, mb_substr($f, 0, 500), $fm, (int)$u, (int)$b, $x]);
    } catch (Throwable $e) { error_log('mail_filter_speichern: ' . $e->getMessage()); }
}

function mail_filter_loeschen($pdo, int $mid): void {
    try { mail_filter_tabelle($pdo); $pdo->prepare("DELETE FROM svmail_filter WHERE member_id = ?")->execute([$mid]); } catch (Throwable $e) {}
}

function mail_standardfilter($pdo): string {
    try {
        $s = $pdo->prepare("SELECT config_value FROM svconfig WHERE config_key = 'mail_standardfilter'");
        $s->execute();
        $v = $s->fetchColumn();
        if ($v !== false) return trim((string)$v);   // auch leer = bewusst kein Standardfilter
    } catch (Throwable $e) {}
    return MAIL_STANDARDFILTER;
}

// ---------- Demo-Postfach (Beispielmails ohne Serverzugriff) ----------

/** Demo-Postfach eingeschaltet? (Admin → Mails oder Demo-Import setzt svconfig mail_demo = 1) */
function mail_demo_aktiv($pdo): bool {
    try {
        $s = $pdo->prepare("SELECT config_value FROM svconfig WHERE config_key = 'mail_demo'");
        $s->execute();
        return (string)$s->fetchColumn() === '1';
    } catch (Throwable $e) { return false; }
}

/** Demo-Postfach: wurde „Postfach öffnen“ in dieser Sitzung geklickt? */
function mail_demo_offen(): bool { return !empty($_SESSION['mail_demo_offen']); }

/** Liefert den Mail-Client: Demo-Postfach oder echtes IMAP – beide haben dieselben Methoden */
function mail_client($pdo) { return mail_demo_aktiv($pdo) ? new MailDemo() : new MailImap(); }

class MailDemo {
    public string $fehler = '';
    public function verbinden(string $h = '', int $p = 0): bool { return true; }
    public function anmelden(string $u = '', string $pw = ''): bool { return true; }
    public function schliessen(): void {}

    /** Beispielmails; Zeitangaben relativ zu jetzt, damit sie immer aktuell wirken */
    private static function mails(): array {
        $m = [
            [1, 'Dr. Eva Marquardt <eva.marquardt@example.com>', 'Unterlagen für die Vorstandssitzung', 3, 0, "Hallo,\n\nanbei die Unterlagen für die Sitzung morgen. Bitte vorab den Haushaltsentwurf durchsehen.\n\nViele Grüße\nEva"],
            [2, 'Kurt Kassen <kasse@example.com>', 'Rückfrage zur Reisekostenabrechnung', 7, 0, "Hallo,\n\nzur Abrechnung vom November fehlt noch ein Beleg. Kannst du ihn bitte nachreichen?\n\nDanke, Kurt"],
            [3, 'M2M <m2m@example.com>', '[M2M] Wohnungssanierung – wer hat Erfahrung?', 9, 0, "Liebe Mitglieder,\n\nwer hat Erfahrung mit der energetischen Sanierung einer Eigentumswohnung?\n\n(Mail über die Mailingliste M2M)"],
            [4, 'Hans Lehmann <hans.lehmann@example.com>', 'Entwurf Einladung Mitgliederversammlung', 22, 1, "Hallo,\n\nim Anhang der Entwurf der Einladung zur Mitgliederversammlung. Bitte um Rückmeldung bis Freitag.\n\nHans"],
            [5, 'Infomail Redaktion <infomail@example.com>', 'Infomail 12/2026', 30, 1, "Die aktuelle Infomail ist erschienen. Themen: Jahresrückblick, Termine, neue Regionalgruppen."],
            [6, 'M2M <m2m@example.com>', '[M2M] Neue Nachricht im Kanal Allgemein', 34, 0, "Es gibt neue Nachrichten im Kanal Allgemein."],
            [7, 'Julia Sommer <julia.sommer@example.com>', 'Abwesenheitsnotiz: Julia Sommer', 47, 1, "Automatische Antwort: Ich bin bis zum 2. Januar nicht erreichbar."],
            [8, 'Confluence <confluence@example.com>', '[Confluence] Seite „Protokoll Vorstandssitzung“ wurde aktualisiert', 52, 0, "Die Seite wurde von Thomas Server aktualisiert."],
            [9, 'Sitzungstool <sitzungstool@example.com>', 'Sitzungstool: Neue Tagesordnung veröffentlicht', 55, 0, "Für die nächste Sitzung wurde eine Tagesordnung veröffentlicht."],
            [10, 'Petra Prüfer <petra.pruefer@example.com>', 'Prüfbericht 2026 – Termin', 75, 1, "Hallo,\n\nhast du am 15. Januar Zeit für die Besprechung des Prüfberichts?\n\nGrüße, Petra"],
            [11, 'MAILER-DAEMON@example.com', 'failure notice', 80, 1, "Die Nachricht konnte nicht zugestellt werden."],
            [12, 'Rolf Ehemals <rolf.ehemals@example.com>', 'Kleine Frage zur Wiederaufnahme', 100, 1, "Hallo,\n\nwie ist der Stand meiner Wiederaufnahme?\n\nViele Grüße, Rolf"],
        ];
        $out = [];
        $weg = (array)($_SESSION['mail_demo_weg'] ?? []); $beantw = (array)($_SESSION['mail_demo_beantw'] ?? []);
        foreach ($m as [$uid, $from, $subj, $h, $gel, $text]) {
            if (in_array($uid, $weg, true)) continue;   // in der Demo "gelöscht" (nur in dieser Sitzung)
            $out[] = ['uid' => $uid, 'gelesen' => (bool)$gel, 'from' => $from, 'subject' => $subj, 'ts' => time() - $h * 3600, 'text' => $text, 'beantwortet' => in_array($uid, [4, 12], true) || in_array($uid, $beantw, true)];   // Demo: zwei Mails sind schon beantwortet
        }
        return $out;
    }

    public int $uidvalidity = 1;
    public function inbox_oeffnen(bool $schreibend = false): int { return count(self::mails()); }
    public function in_papierkorb(array $uids, string $ordner): bool { foreach ($uids as $u) $_SESSION['mail_demo_weg'][] = (int)$u; return true; }
    public function als_beantwortet(int $uid): bool { if ($uid > 0) $_SESSION['mail_demo_beantw'][] = $uid; return true; }
    public function ablegen(string $ordner, string $nachricht): bool { return true; }

    public function letzte(int $gesamt, int $x, array $absender = [], bool $ausblenden = true, bool $nur_ungelesen = false, bool $nur_unbeantwortet = false, bool $offen = false): array {
        $liste = [];
        foreach (self::mails() as $m) {
            if ($nur_ungelesen && $m['gelesen']) continue;
            if ($nur_unbeantwortet && $m['beantwortet']) continue;
            if ($offen && $m['beantwortet']) continue;
            if ($absender) {
                $treffer = false;
                foreach ($absender as $w) if ($w !== '' && (stripos($m['from'], $w) !== false || stripos($m['subject'], $w) !== false)) { $treffer = true; break; }
                if ($ausblenden ? $treffer : !$treffer) continue;
            }
            $liste[] = ['uid' => $m['uid'], 'gelesen' => $m['gelesen'], 'beantwortet' => $m['beantwortet'], 'from' => $m['from'], 'subject' => $m['subject'], 'date' => date('r', $m['ts'])];
        }
        usort($liste, fn($a, $b) => strtotime($b['date']) <=> strtotime($a['date']));
        return array_slice($liste, 0, $x);
    }

    public function roh(int $uid): ?string {
        foreach (self::mails() as $m) if ($m['uid'] === $uid)
            return "From: {$m['from']}\r\nTo: Demo-User\r\nSubject: {$m['subject']}\r\nDate: " . date('r', $m['ts']) . "\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $m['text'] . "\r\n\r\n[Demo-Postfach: Beispielmail, kein echter Mailserver]\r\n";
        return null;
    }
}
