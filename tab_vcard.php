<?php
/**
 * tab_vcard.php - Visitenkarte (vCard) mit QR-Code (?tab=vcard), erreichbar über Klick auf den eigenen Namen im Kopf.
 * Alles passiert im Browser: Die Felder sind mit den Daten aus KONA vorbelegt, bleiben änderbar, und nichts davon wird gespeichert
 * oder an einen Dienst geschickt (QR-Code über qrcode.js, MIT-Lizenz, liegt im KONA-Verzeichnis).
 */
$vc_org = isset($sv_org_name) && $sv_org_name !== '' ? $sv_org_name : '';
$vc = [
    'first' => (string)($current_user['first_name'] ?? ''), 'last' => (string)($current_user['last_name'] ?? ''),
    'org' => $vc_org, 'title' => (string)($current_user['funktion'] ?? ''),
    'email' => (string)($current_user['email'] ?? ''), 'tel' => (string)($current_user['phone'] ?? ($current_user['telefon'] ?? '')),
    'mobil' => '', 'adr' => '', 'url' => '',
];
$vc_h = fn($s) => htmlspecialchars((string)$s);
$vc_felder = [
    'first' => 'Vorname', 'last' => 'Nachname', 'org' => 'Organisation', 'title' => 'Funktion', 'email' => 'E-Mail',
    'tel' => 'Telefon', 'mobil' => 'Mobil', 'adr' => 'Anschrift (Straße, PLZ Ort)', 'url' => 'Webseite',
];
?>
<h2>📇 Meine Visitenkarte</h2>
<div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;">
    <div style="background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);flex:1;min-width:280px;max-width:520px;">
        <p style="margin:0 0 10px;font-size:13px;color:#555;">Die Felder sind mit deinen Daten aus KONA vorbelegt. Ändere oder leere sie, wie du magst: leere Felder kommen nicht in die Visitenkarte.
            Alles geschieht nur in deinem Browser, nichts wird gespeichert oder übertragen.</p>
        <?php foreach ($vc_felder as $k => $label): ?>
        <label style="display:block;font-size:13px;margin:0 0 6px;"><?= $vc_h($label) ?>
            <input type="text" id="vc_<?= $k ?>" value="<?= $vc_h($vc[$k]) ?>" autocomplete="off" style="width:100%;margin:2px 0 0;padding:6px;"></label>
        <?php endforeach; ?>
    </div>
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
        try {
            qrcode.stringToBytes = qrcode.stringToBytesFuncs['UTF-8'];
            var qr = qrcode(0, 'M'); qr.addData(text); qr.make();
            box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
            var s = box.querySelector('svg'); if (s) { s.style.width = '260px'; s.style.height = '260px'; }
            fe.style.display = 'none';
        } catch (e) {
            box.innerHTML = '';
            fe.textContent = 'Zu viele Angaben für einen QR-Code. Bitte einzelne Felder kürzen oder leeren; die Datei lässt sich trotzdem speichern.';
            fe.style.display = 'block';
        }
    }
    ids.forEach(function (id) { document.getElementById('vc_' + id).addEventListener('input', zeichnen); });
    zeichnen();
})();
</script>
