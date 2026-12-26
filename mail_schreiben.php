<?php
/**
 * mail_schreiben.php - Mails aus KONA löschen (Papierkorb) und beantworten
 *
 * Bis hierhin las KONA das Postfach nur. Diese Funktionen verändern etwas und sind deshalb an die ausdrückliche
 * Zustimmung der Person gebunden (Tabelle svmail_schreiben). Senden ist zusätzlich ein eigenes Recht (mail.senden).
 * Absender ist immer ausschließlich die in KONA hinterlegte Mailadresse mit Vorname Name.
 *
 * config.php (alles optional): MAIL_PAPIERKORB ('Trash'), MAIL_GESENDET ('Sent'), MAIL_SMTP_HOST (Vorgabe: IMAP-Host),
 * MAIL_SMTP_PORT (587), MAIL_SMTP_SICHERHEIT ('starttls' | 'ssl' | 'keine' – 'keine' nur für localhost), MAIL_SENDE_LIMIT (50 je Stunde)
 */

const MAIL_SCHREIB_TEXT_VERSION = 1;

// ------------------------------------------------------------------ Einwilligung

function mail_schreib_tabelle($pdo): void {
    static $ok = false;
    if ($ok) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS svmail_schreiben (
        member_id INT NOT NULL PRIMARY KEY,
        text_version INT NOT NULL DEFAULT 1,
        zugestimmt_am DATETIME NOT NULL,
        widerrufen_am DATETIME NULL
    ) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS svmail_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        member_id INT NOT NULL,
        zeit DATETIME NOT NULL,
        aktion VARCHAR(10) NOT NULL,
        details VARCHAR(300) NOT NULL DEFAULT '',
        KEY k_mem (member_id, aktion, zeit)
    ) DEFAULT CHARSET=utf8mb4");
    $ok = true;
}

function mail_schreib_ok($pdo, int $mid): bool {
    try {
        mail_schreib_tabelle($pdo);
        $st = $pdo->prepare("SELECT 1 FROM svmail_schreiben WHERE member_id = ? AND widerrufen_am IS NULL AND text_version >= ?");
        $st->execute([$mid, MAIL_SCHREIB_TEXT_VERSION]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) { return false; }
}

function mail_schreib_geben($pdo, int $mid): void {
    mail_schreib_tabelle($pdo);
    $pdo->prepare("REPLACE INTO svmail_schreiben (member_id, text_version, zugestimmt_am, widerrufen_am) VALUES (?, ?, NOW(), NULL)")->execute([$mid, MAIL_SCHREIB_TEXT_VERSION]);
}

function mail_schreib_widerruf($pdo, int $mid): void {
    mail_schreib_tabelle($pdo);
    $pdo->prepare("UPDATE svmail_schreiben SET widerrufen_am = NOW() WHERE member_id = ?")->execute([$mid]);
}

/** Alle mit Postfachzugriff dürfen die Funktionen anbieten bekommen (Löschen); Senden nur mit Recht mail.senden */
function mail_schreib_angebot(array $user): bool {
    return function_exists('darf') && darf($user, 'mail.lesen');
}

function mail_darf_loeschen($pdo, array $user): bool {
    return mail_schreib_angebot($user) && mail_schreib_ok($pdo, (int)($user['member_id'] ?? 0));
}

function mail_absender_adresse(array $user): string {
    $a = trim((string)($user['email'] ?? ''));
    return filter_var($a, FILTER_VALIDATE_EMAIL) ? $a : '';
}

function mail_absender_name(array $user): string {
    return trim(trim((string)($user['first_name'] ?? '')) . ' ' . trim((string)($user['last_name'] ?? '')));
}

function mail_darf_senden($pdo, array $user): bool {
    return mail_schreib_angebot($user) && darf($user, 'mail.senden') && mail_absender_adresse($user) !== ''
        && mail_schreib_ok($pdo, (int)($user['member_id'] ?? 0));
}

function mail_schreib_einwilligung_html(string $csrf, string $zurueck, bool $mit_senden): string {
    $h = fn($s) => htmlspecialchars((string)$s);
    return '<div style="background:white;border-left:4px solid #f9a825;padding:10px 14px;border-radius:6px;box-shadow:0 2px 4px rgba(0,0,0,0.1);margin-bottom:12px;font-size:13px;">'
        . '<strong>Mails direkt in KONA löschen' . ($mit_senden ? ' und beantworten' : '') . '?</strong>'
        . '<p style="margin:4px 0;">Bisher liest KONA dein Postfach nur und verändert nichts. Wenn du zustimmst, darf KONA in deinem Namen'
        . '<br>• Mails, die du auswählst, in den Papierkorb deines Postfachs verschieben (dort kannst du sie wiederherstellen)'
        . ($mit_senden ? '<br>• Antworten senden, die du hier schreibst und abschickst. Absender ist immer deine in KONA hinterlegte Mailadresse mit Vor- und Nachname; die Antwort wird auch im Ordner „Gesendet“ abgelegt, die beantwortete Mail wird als „beantwortet“ markiert' : '')
        . '<br>Dazu meldet sich KONA mit deinem Postfach-Passwort am Mailserver an. KONA tut das nur auf deinen Klick, nie von sich aus. Die Zustimmung kannst du jederzeit unten im Mail-Tab widerrufen.</p>'
        . '<form method="post" action="?tab=mail"><input type="hidden" name="csrf" value="' . $h($csrf) . '"><input type="hidden" name="aktion" value="schreib_zustimmen"><input type="hidden" name="zurueck" value="' . $h($zurueck) . '">'
        . '<label style="font-weight:normal;"><input type="checkbox" name="einwilligung" value="1" required> Ich stimme zu</label> '
        . '<button type="submit" class="btn" style="padding:3px 12px;font-size:13px;margin-left:8px;">Zustimmen</button></form></div>';
}

// ------------------------------------------------------------------ Adressen und Nachricht

/** Gültige Mailadressen aus einem Text ("Name <a@b.de>, c@d.de") */
function mail_adressen(string $s): array {
    preg_match_all('/[^\s<>,;"\']+@[^\s<>,;"\']+/', $s, $m);
    $out = [];
    foreach ($m[0] as $a) {
        $a = trim($a, '.');
        if (filter_var($a, FILTER_VALIDATE_EMAIL) && !in_array(strtolower($a), array_map('strtolower', $out), true)) $out[] = $a;
    }
    return $out;
}

function mail_hdr_wert(string $s): string {
    return trim(preg_replace('/[\r\n]+/', ' ', $s));   // Header-Injection verhindern
}

/** Kopfzeilenwert mit Nicht-ASCII-Zeichen als MIME-Wörter (RFC 2047) */
function mail_hdr_kodieren(string $s): string {
    $s = mail_hdr_wert($s);
    if (preg_match('/^[\x20-\x7E]*$/', $s)) return $s;
    $teile = [];
    $i = 0; $n = strlen($s);
    while ($i < $n) {
        $stk = mb_strcut($s, $i, 42, 'UTF-8');
        if ($stk === '') break;
        $teile[] = '=?UTF-8?B?' . base64_encode($stk) . '?=';
        $i += strlen($stk);
    }
    return implode("\r\n ", $teile);
}

/** Baut die Nachricht (CRLF). $p: von_name, von_adresse, an[], cc[], betreff, text, in_reply_to, references. Gibt [Rohtext, Message-ID] zurück */
function mail_nachricht_bauen(array $p): array {
    $dom = substr(strrchr($p['von_adresse'], '@'), 1) ?: 'localhost';
    $mid = '<' . bin2hex(random_bytes(12)) . '@' . $dom . '>';
    $name = mail_hdr_wert((string)$p['von_name']);
    $name = str_replace(['"', '\\'], '', $name);
    $von = ($name !== '' ? (preg_match('/^[\x20-\x7E]*$/', $name) ? '"' . $name . '"' : mail_hdr_kodieren($name)) . ' ' : '') . '<' . $p['von_adresse'] . '>';
    $h = [
        'Date: ' . date('r'),
        'From: ' . $von,
        'To: ' . implode(', ', $p['an']),
    ];
    if (!empty($p['cc'])) $h[] = 'Cc: ' . implode(', ', $p['cc']);
    $h[] = 'Subject: ' . mail_hdr_kodieren((string)$p['betreff']);
    $h[] = 'Message-ID: ' . $mid;
    if (!empty($p['in_reply_to'])) $h[] = 'In-Reply-To: ' . mail_hdr_wert($p['in_reply_to']);
    if (!empty($p['references'])) $h[] = 'References: ' . mail_hdr_wert($p['references']);
    $h[] = 'MIME-Version: 1.0';
    $h[] = 'Content-Type: text/plain; charset=UTF-8';
    $h[] = 'Content-Transfer-Encoding: quoted-printable';
    $text = str_replace(["\r\n", "\r"], "\n", (string)$p['text']);
    $text = str_replace("\n", "\r\n", $text);
    return [implode("\r\n", $h) . "\r\n\r\n" . quoted_printable_encode($text) . "\r\n", $mid];
}

/** Zitat der Originalmail für die Antwort */
function mail_zitat(array $m): string {
    $z = preg_split("/\r?\n/", mb_substr((string)$m['text'], 0, 4000));
    $z = array_slice($z, 0, 60);
    $q = 'Am ' . ($m['date'] !== '' ? date('d.m.Y H:i', strtotime($m['date']) ?: 0) : '') . ' schrieb ' . trim(preg_replace('/\s*<[^>]*>/', '', $m['from'])) . ":\n";
    foreach ($z as $l) $q .= '> ' . $l . "\n";
    return $q;
}

// ------------------------------------------------------------------ SMTP

/** Ohne MAIL_SMTP_PORT werden nacheinander 587 (STARTTLS), 465 (SSL) und 25 (STARTTLS) versucht */
function mail_smtp_ziele(): array {
    if (defined('MAIL_SMTP_PORT')) return [mail_smtp_ziel()];
    $host = defined('MAIL_SMTP_HOST') && MAIL_SMTP_HOST !== '' ? MAIL_SMTP_HOST : mail_imap_ziel()[0];
    $z = [[$host, 587, 'starttls'], [$host, 465, 'ssl'], [$host, 25, 'starttls']];
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) $z[] = [$host, 25, 'keine'];
    return $z;
}

function mail_smtp_ziel(): array {
    $host = defined('MAIL_SMTP_HOST') && MAIL_SMTP_HOST !== '' ? MAIL_SMTP_HOST : mail_imap_ziel()[0];
    $port = defined('MAIL_SMTP_PORT') ? (int)MAIL_SMTP_PORT : 587;
    $sich = defined('MAIL_SMTP_SICHERHEIT') ? strtolower((string)MAIL_SMTP_SICHERHEIT) : ($port === 465 ? 'ssl' : 'starttls');
    if (!in_array($sich, ['ssl', 'starttls', 'keine'], true)) $sich = 'starttls';
    if ($sich === 'keine' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) $sich = 'starttls';   // ohne Verschlüsselung nur lokal
    return [$host, $port, $sich];
}

class MailSmtp {
    private $fp = null;
    public string $fehler = '';

    private function lesen(): array {
        $text = ''; $code = 0;
        while (($l = fgets($this->fp, 4096)) !== false) {
            $text .= $l;
            $code = (int)substr($l, 0, 3);
            if (strlen($l) < 4 || $l[3] !== '-') break;
        }
        return [$code, trim($text)];
    }

    private function befehl(string $c, array $ok, bool $geheim = false): bool {
        fwrite($this->fp, $c . "\r\n");
        [$code, $t] = $this->lesen();
        if (!in_array($code, $ok, true)) {
            $this->fehler = 'Mailserver: ' . ($t !== '' ? mb_substr(preg_replace('/\s+/', ' ', $t), 0, 200) : 'keine Antwort');
            return false;
        }
        return true;
    }

    public function verbinden(string $host, int $port, string $sicherheit): bool {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $this->fp = @stream_socket_client(($sicherheit === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $en, $es, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->fp) { $this->fehler = "Mailserver (Versand) $host:$port nicht erreichbar (" . trim(($es ?: 'keine Details') . ($en ? " [$en]" : '')) . ')'; return false; }
        stream_set_timeout($this->fp, 25);
        [$code, $gruss] = $this->lesen();
        if ($code !== 220) { $this->fehler = "Mailserver (Versand) $host:$port antwortet nicht wie erwartet" . ($gruss !== '' ? ': ' . mb_substr($gruss, 0, 120) : ''); return false; }
        $ehlo = 'EHLO ' . (preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost');
        if (!$this->befehl($ehlo, [250])) return false;
        if ($sicherheit === 'starttls') {
            if (!$this->befehl('STARTTLS', [220]) || !stream_socket_enable_crypto($this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { $this->fehler = $this->fehler ?: 'TLS beim Versand nicht möglich'; return false; }
            if (!$this->befehl($ehlo, [250])) return false;
        }
        return true;
    }

    public function anmelden(string $user, string $pw): bool {
        if (!$this->befehl('AUTH PLAIN ' . base64_encode("\0$user\0$pw"), [235])) {
            $this->fehler = 'Anmeldung beim Mailserver (Versand) fehlgeschlagen. ' . $this->fehler;
            return false;
        }
        return true;
    }

    public function senden(string $von, array $empfaenger, string $nachricht): bool {
        if (!$this->befehl('MAIL FROM:<' . $von . '>', [250])) return false;
        foreach ($empfaenger as $a) if (!$this->befehl('RCPT TO:<' . $a . '>', [250, 251])) return false;
        if (!$this->befehl('DATA', [354])) return false;
        $n = preg_replace('/^\./m', '..', $nachricht);   // Dot-Stuffing
        fwrite($this->fp, $n . (substr($n, -2) === "\r\n" ? '' : "\r\n") . ".\r\n");
        [$code, $t] = $this->lesen();
        if ($code !== 250) { $this->fehler = 'Mailserver: ' . mb_substr(preg_replace('/\s+/', ' ', $t), 0, 200); return false; }
        return true;
    }

    public function schliessen(): void { if ($this->fp) { @fwrite($this->fp, "QUIT\r\n"); @fclose($this->fp); $this->fp = null; } }
}

// ------------------------------------------------------------------ Aktionen (aus mail_post_verarbeiten)

function mail_log($pdo, int $mid, string $aktion, string $details = ''): void {
    try {
        mail_schreib_tabelle($pdo);
        $pdo->prepare("DELETE FROM svmail_log WHERE zeit < DATE_SUB(NOW(), INTERVAL 90 DAY)")->execute();
        $pdo->prepare("INSERT INTO svmail_log (member_id, zeit, aktion, details) VALUES (?, NOW(), ?, ?)")->execute([$mid, $aktion, mb_substr($details, 0, 300)]);
    } catch (Throwable $e) {}
}

function mail_limit_erreicht($pdo, int $mid, string $aktion, int $max): bool {
    try {
        mail_schreib_tabelle($pdo);
        $st = $pdo->prepare("SELECT COUNT(*) FROM svmail_log WHERE member_id = ? AND aktion = ? AND zeit > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $st->execute([$mid, $aktion]);
        return (int)$st->fetchColumn() >= $max;
    } catch (Throwable $e) { return false; }
}

/** Öffnet das Postfach schreibend. Gibt [Client|null, Fehlertext] zurück */
function mail_schreib_verbinden($pdo, string $mnr): array {
    $demo = mail_demo_aktiv($pdo);
    $pw = $demo ? 'demo' : mail_pw_holen();
    if ($pw === null) return [null, 'Das Postfach ist gesperrt. Bitte das Passwort neu eingeben.'];
    [$h, $p] = mail_imap_ziel();
    $c = mail_client($pdo);
    if (!$c->verbinden($h, $p) || !$c->anmelden($mnr, $pw)) return [null, $c->fehler ?: 'Postfach nicht erreichbar.'];
    $c->inbox_oeffnen(true);
    return [$c, ''];
}

/** Gibt [ok, Text] zurück */
function mail_schreib_aktion($pdo, array $user, string $aktion, array $post): array {
    $mid = (int)($user['member_id'] ?? 0);
    $mnr = (string)($user['membership_number'] ?? '');
    if ($aktion === 'schreib_zustimmen') {
        if (!mail_schreib_angebot($user) || empty($post['einwilligung'])) return [false, 'Ohne Häkchen kann die Zustimmung nicht gespeichert werden.'];
        mail_schreib_geben($pdo, $mid);
        return [true, 'Danke, die Zustimmung ist gespeichert. Du kannst sie unten im Mail-Tab jederzeit widerrufen.'];
    }
    if ($aktion === 'schreib_widerruf') {
        mail_schreib_widerruf($pdo, $mid);
        return [true, 'Die Zustimmung ist widerrufen. KONA liest dein Postfach wieder nur.'];
    }
    $papierkorb = defined('MAIL_PAPIERKORB') && MAIL_PAPIERKORB !== '' ? (string)MAIL_PAPIERKORB : 'Trash';
    $gesendet = defined('MAIL_GESENDET') && MAIL_GESENDET !== '' ? (string)MAIL_GESENDET : 'Sent';

    if ($aktion === 'loeschen') {
        if (!mail_darf_loeschen($pdo, $user)) return [false, 'Löschen ist für dich nicht freigeschaltet (Zustimmung fehlt).'];
        $uids = array_values(array_unique(array_filter(array_map('intval', array_merge((array)($post['uids'] ?? []), isset($post['uid']) ? [$post['uid']] : [])), fn($u) => $u > 0)));
        if (!$uids) return [false, 'Es wurde keine Mail ausgewählt.'];
        if (count($uids) > 100) return [false, 'Bitte höchstens 100 Mails auf einmal löschen.'];
        if (mail_limit_erreicht($pdo, $mid, 'loeschen', 300)) return [false, 'Zu viele Löschvorgänge in kurzer Zeit.'];
        [$c, $f] = mail_schreib_verbinden($pdo, $mnr);
        if (!$c) return [false, $f];
        $ok = $c->in_papierkorb($uids, $papierkorb);
        $uv = (int)$c->uidvalidity;
        $fehler = $c->fehler;
        $c->schliessen();
        if (!$ok) return [false, 'Nicht gelöscht: ' . ($fehler ?: 'der Mailserver hat den Vorgang abgelehnt') . ' (Papierkorb-Ordner: „' . $papierkorb . '“).'];
        try {   // zugehörige Einträge im Mail-Überblick entfernen
            $d = $pdo->prepare("DELETE FROM svmail_ki WHERE member_id = ? AND msgkey = ?");
            foreach ($uids as $u) $d->execute([$mid, $uv . '-' . $u]);
        } catch (Throwable $e) {}
        mail_log($pdo, $mid, 'loeschen', count($uids) . ' Mail(s)');
        return [true, count($uids) === 1 ? 'Die Mail liegt jetzt im Papierkorb.' : count($uids) . ' Mails liegen jetzt im Papierkorb.'];
    }

    if ($aktion === 'senden') {
        if (!mail_darf_senden($pdo, $user)) return [false, 'Senden ist für dich nicht freigeschaltet.'];
        $uid = (int)($post['uid'] ?? 0);
        $an = mail_adressen((string)($post['an'] ?? ''));
        $cc = array_values(array_diff(mail_adressen((string)($post['cc'] ?? '')), $an));
        $text = trim((string)($post['text'] ?? ''));
        $betreff = mail_hdr_wert((string)($post['betreff'] ?? ''));
        if (!$an) return [false, 'Es fehlt ein gültiger Empfänger.'];
        if (count($an) + count($cc) > 30) return [false, 'Höchstens 30 Empfänger.'];
        if ($text === '') return [false, 'Der Text der Antwort ist leer.'];
        if (mb_strlen($text) > 50000) return [false, 'Der Text ist zu lang.'];
        if (mail_limit_erreicht($pdo, $mid, 'senden', defined('MAIL_SENDE_LIMIT') ? max(1, (int)MAIL_SENDE_LIMIT) : 50)) return [false, 'Zu viele Mails in der letzten Stunde versendet. Bitte später erneut versuchen.'];
        [$c, $f] = mail_schreib_verbinden($pdo, $mnr);
        if (!$c) return [false, $f];
        $orig = null;
        if ($uid > 0) { $roh = $c->roh($uid); if ($roh !== null) $orig = mail_lesen($roh); }
        $adr = mail_absender_adresse($user);
        [$raw, $msgid] = mail_nachricht_bauen([
            'von_name' => mail_absender_name($user), 'von_adresse' => $adr, 'an' => $an, 'cc' => $cc,
            'betreff' => $betreff !== '' ? $betreff : '(ohne Betreff)', 'text' => $text,
            'in_reply_to' => $orig['messageid'] ?? '', 'references' => trim(($orig['references'] ?? '') . ' ' . ($orig['messageid'] ?? '')),
        ]);
        if (mail_demo_aktiv($pdo)) {   // Demo: nichts wird versendet
            $_SESSION['mail_demo_gesendet'][] = ['an' => $an, 'betreff' => $betreff, 'zeit' => time()];
            $c->als_beantwortet($uid);
            $c->schliessen();
            return [true, 'Demo: Die Antwort an ' . implode(', ', $an) . ' wurde nur simuliert, es wurde nichts versendet.'];
        }
        $pw = mail_pw_holen();
        $ok = false; $fehler = ''; $versuche = [];
        foreach (mail_smtp_ziele() as [$sh, $sp, $ss]) {
            $s = new MailSmtp();
            if (!$s->verbinden($sh, $sp, $ss)) { $versuche[] = $s->fehler; $s->schliessen(); continue; }   // nächste Möglichkeit
            $ok = $s->anmelden($mnr, (string)$pw) && $s->senden($adr, array_merge($an, $cc), $raw);
            $fehler = $s->fehler;
            $s->schliessen();
            break;   // verbunden: Ergebnis (auch Fehler) gilt
        }
        if (!$ok && $fehler === '') $fehler = implode(' | ', $versuche);
        if (!$ok) { $c->schliessen(); return [false, 'Nicht gesendet: ' . ($fehler ?: 'unbekannter Fehler')]; }
        mail_log($pdo, $mid, 'senden', 'an ' . implode(', ', array_merge($an, $cc)) . ' | ' . $betreff);
        $hinweis = '';
        if (!$c->ablegen($gesendet, $raw)) $hinweis .= ' Die Kopie konnte nicht im Ordner „' . $gesendet . '“ abgelegt werden.';
        if ($uid > 0 && !$c->als_beantwortet($uid)) $hinweis .= ' Die Mail konnte nicht als „beantwortet“ markiert werden.';
        $c->schliessen();
        return [true, 'Die Antwort wurde an ' . implode(', ', $an) . ' gesendet.' . $hinweis];
    }
    return [false, 'Unbekannte Aktion.'];
}
