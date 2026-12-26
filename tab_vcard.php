<?php
/**
 * tab_vcard.php - Visitenkarte (vCard) mit QR-Code (?tab=vcard), erreichbar über Klick auf den eigenen Namen im Kopf.
 * Alles passiert im Browser: Die Felder sind mit den Daten aus KONA vorbelegt, bleiben änderbar, und nichts davon wird gespeichert
 * oder an einen Dienst geschickt (QR-Code über qrcode.js, MIT-Lizenz, liegt im KONA-Verzeichnis).
 */
$vc_org = isset($sv_org_name) && $sv_org_name !== '' ? $sv_org_name : '';
// Telefon und Anschrift: aus der berechtigte-Tabelle (MEMBER_SOURCE) bzw. aus svmembers; Spaltennamen werden tolerant gesucht
$vc_extra = [];
try {
    if (defined('MEMBER_SOURCE') && MEMBER_SOURCE === 'berechtigte') {
        $st = $pdo->prepare("SELECT * FROM berechtigte WHERE MNr = ? LIMIT 1");
        $st->execute([(string)($current_user['membership_number'] ?? '')]);
    } else {
        foreach (['phone' => 'VARCHAR(50)', 'mobile' => 'VARCHAR(50)', 'street' => 'VARCHAR(150)', 'postal_code' => 'VARCHAR(10)', 'city' => 'VARCHAR(100)'] as $c => $t) {
            if (!$pdo->query("SHOW COLUMNS FROM svmembers LIKE '$c'")->fetch()) $pdo->exec("ALTER TABLE svmembers ADD COLUMN `$c` $t DEFAULT NULL");
        }
        $st = $pdo->prepare("SELECT * FROM svmembers WHERE member_id = ? LIMIT 1");
        $st->execute([(int)($current_user['member_id'] ?? 0)]);
    }
    $vc_extra = $st->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $vc_extra = []; }
$vc_suche = function (array $namen) use ($vc_extra) {
    $klein = array_change_key_case($vc_extra, CASE_LOWER);
    foreach ($namen as $n) if (isset($klein[$n]) && trim((string)$klein[$n]) !== '') return trim((string)$klein[$n]);
    return '';
};
$vc_strasse = $vc_suche(['strasse', 'straße', 'street', 'adresse', 'anschrift']);
$vc_plz = $vc_suche(['plz', 'postal_code', 'zip']);
$vc_ort = $vc_suche(['ort', 'city', 'wohnort', 'stadt']);
require_once __DIR__ . '/vcard_helper.php';
require_once __DIR__ . '/mail_imap.php';   // mail_csrf()
$vc_gespeichert = vcard_laden($pdo, (int)($current_user['member_id'] ?? 0));
$vc_flash = $_SESSION['vcard_flash'] ?? null; unset($_SESSION['vcard_flash']);
$vc = [
    'first' => (string)($current_user['first_name'] ?? ''), 'last' => (string)($current_user['last_name'] ?? ''),
    'org' => $vc_org, 'title' => vcard_funktion_klartext($current_user),
    'email' => (string)($current_user['email'] ?? ''),
    'tel' => $vc_suche(['telefon', 'tel', 'telefon1', 'phone', 'festnetz', 'telefon_privat']),
    'mobil' => $vc_suche(['mobil', 'handy', 'mobile', 'mobiltelefon', 'telefon2']),
    'adr' => trim($vc_strasse . ', ' . trim($vc_plz . ' ' . $vc_ort), ' ,'), 'url' => '',
];
foreach ($vc_gespeichert as $k => $v) if (array_key_exists($k, $vc)) $vc[$k] = (string)$v;   // gespeicherte Angaben haben Vorrang
$vc_h = fn($s) => htmlspecialchars((string)$s);
$vc_felder = [
    'first' => 'Vorname', 'last' => 'Nachname', 'org' => 'Organisation', 'title' => 'Funktion', 'email' => 'E-Mail',
    'tel' => 'Telefon', 'mobil' => 'Mobil', 'adr' => 'Anschrift (Straße, PLZ Ort)', 'url' => 'Webseite',
];
?>
<h2>📇 Meine Visitenkarte</h2>
<div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;">
    <form method="post" action="?tab=vcard" style="background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);flex:1;min-width:280px;max-width:520px;margin:0;">
        <input type="hidden" name="csrf" value="<?= $vc_h(mail_csrf()) ?>">
        <?php if ($vc_flash): ?><div class="<?= $vc_flash[0] === 'ok' ? 'message' : 'error-message' ?>"><?= $vc_h($vc_flash[1]) ?></div><?php endif; ?>
        <p style="margin:0 0 10px;font-size:13px;color:#555;">Die Felder sind mit deinen Daten aus KONA vorbelegt. Ändere oder leere sie, wie du magst: leere Felder kommen nicht in die Visitenkarte.
            Der QR-Code entsteht im Browser. Mit „Speichern“ merkt sich KONA deine Angaben für den nächsten Besuch (nur für dich sichtbar).</p>
        <?php foreach ($vc_felder as $k => $label): ?>
        <label style="display:block;font-size:13px;margin:0 0 6px;"><?= $vc_h($label) ?>
            <input type="text" id="vc_<?= $k ?>" name="<?= $k ?>" value="<?= $vc_h($vc[$k]) ?>" autocomplete="off" style="width:100%;margin:2px 0 0;padding:6px;"></label>
        <?php endforeach; ?>
        <p style="margin:10px 0 0;display:flex;gap:8px;flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary" style="padding:7px 18px;width:auto;">💾 Speichern</button>
            <?php if ($vc_gespeichert): ?><button type="submit" name="zuruecksetzen" value="1" class="btn" style="padding:7px 14px;width:auto;" formnovalidate onclick="return confirm('Gespeicherte Angaben löschen und wieder die Vorgaben aus KONA verwenden?');">Zurücksetzen</button><?php endif; ?>
        </p>
    </form>
    <div style="background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);text-align:center;">
        <div id="vc_qr" style="width:260px;height:260px;margin:0 auto 10px;"></div>
        <p id="vc_fehler" style="color:#c62828;font-size:13px;margin:0 0 8px;display:none;"></p>
        <p style="font-size:12px;color:#777;margin:0 0 10px;">Mit der Kamera-App scannen, um den Kontakt zu speichern.</p>
        <a id="vc_dl" class="btn btn-primary" style="padding:7px 16px;text-decoration:none;display:inline-block;" href="#" download="visitenkarte.vcf">⬇ Als Datei speichern (.vcf)</a>
    </div>
</div>
<script src="qrcode.js"></script>
<script>
(function () {
    var ids = ['first','last','org','title','email','tel','mobil','adr','url'];
    function v(id) { return (document.getElementById('vc_' + id).value || '').trim(); }
    function esc(s) { return s.replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n'); }
    function karte() {
        var z = ['BEGIN:VCARD', 'VERSION:3.0'];
        z.push('N:' + esc(v('last')) + ';' + esc(v('first')) + ';;;');
        z.push('FN:' + esc((v('first') + ' ' + v('last')).trim()));
        if (v('org')) z.push('ORG:' + esc(v('org')));
        if (v('title')) z.push('TITLE:' + esc(v('title')));
        if (v('email')) z.push('EMAIL;TYPE=INTERNET:' + esc(v('email')));
        if (v('tel')) z.push('TEL;TYPE=WORK,VOICE:' + esc(v('tel')));
        if (v('mobil')) z.push('TEL;TYPE=CELL:' + esc(v('mobil')));
        if (v('adr')) z.push('ADR;TYPE=HOME:;;' + esc(v('adr')) + ';;;;');
        if (v('url')) z.push('URL:' + v('url').replace(/[\r\n]/g, ''));
        z.push('END:VCARD');
        return z.join('\r\n') + '\r\n';
    }
    function zeichnen() {
        var text = karte(), fe = document.getElementById('vc_fehler'), box = document.getElementById('vc_qr');
        document.getElementById('vc_dl').href = 'data:text/vcard;charset=utf-8,' + encodeURIComponent(text);
        document.getElementById('vc_dl').setAttribute('download', (v('first') + '_' + v('last')).replace(/[^A-Za-z0-9_-]+/g, '') + '.vcf' || 'visitenkarte.vcf');
        var ausweich = function (grund) {   // Ausweichlösung: QR-Bild vom Server (phpqrcode)
            var img = new Image();
            img.width = 260; img.height = 260; img.alt = 'QR-Code';
            img.onload = function () { box.innerHTML = ''; box.appendChild(img); fe.style.display = 'none'; };
            img.onerror = function () { box.innerHTML = ''; fe.textContent = grund; fe.style.display = 'block'; };
            img.src = '?tab=vcard&qr=' + encodeURIComponent(text) + '&t=' + Date.now();
        };
        if (typeof qrcode === 'undefined') { ausweich('QR-Code nicht verfügbar: qrcode.js fehlt auf dem Server und phpqrcode wurde nicht gefunden. Die Datei lässt sich trotzdem speichern.'); return; }
        try {
            qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
            var qr = qrcode(0, 'M'); qr.addData(text); qr.make();
            box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
            var s = box.querySelector('svg'); if (s) { s.style.width = '260px'; s.style.height = '260px'; }
            fe.style.display = 'none';
        } catch (e) {
            var msg = String((e && e.message) || e);
            ausweich(/overflow/i.test(msg) ? 'Zu viele Angaben für einen QR-Code. Bitte einzelne Felder kürzen oder leeren; die Datei lässt sich trotzdem speichern.'
                : 'QR-Code konnte nicht erzeugt werden (' + msg + '). Die Datei lässt sich trotzdem speichern.');
        }
    }
    ids.forEach(function (id) { document.getElementById('vc_' + id).addEventListener('input', zeichnen); });
    zeichnen();
})();
</script>
