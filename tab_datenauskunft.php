<?php
/**
 * tab_datenauskunft.php - Datenauskunft nach Art. 15 DSGVO (?tab=datenauskunft)
 * Zeigt, welche Daten KONA zur angemeldeten Person gespeichert hat; Download als JSON über ?tab=datenauskunft&download=1
 * (wird in index.php vor der Ausgabe behandelt).
 */
require_once __DIR__ . '/datenauskunft_helper.php';
$da_daten = da_sammeln($pdo, $current_user, true, 100);
$da_h = fn($s) => htmlspecialchars((string)$s);
$da_summe = array_sum(array_column($da_daten, 'anzahl'));
$da_datenschutz = defined('FOOTER_DATENSCHUTZ_URL') ? (string)FOOTER_DATENSCHUTZ_URL : '';
?>
<h2>🔍 Datenauskunft (DSGVO)</h2>
<div style="background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);max-width:900px;margin-bottom:16px;">
    <p style="margin:0 0 8px;">Hier siehst du, welche Daten KONA zu dir gespeichert hat (Auskunft nach Art. 15 DSGVO). Angezeigt werden nur <strong>deine</strong> Daten:
        Angaben, die du selbst gemacht hast, und Einträge, die dir zugeordnet sind. Passwörter, Schlüssel und technische Kennungen bleiben aus Sicherheitsgründen weg.</p>
    <p style="margin:0 0 8px;font-size:14px;color:#555;">Insgesamt <strong><?= (int)$da_summe ?></strong> Datensätze in <strong><?= count($da_daten) ?></strong> Bereichen.
        Pro Bereich werden hier höchstens 100 Zeilen gezeigt, die Datei enthält alles.</p>
    <p style="margin:0;"><a class="btn btn-primary" style="padding:7px 16px;text-decoration:none;display:inline-block;" href="?tab=datenauskunft&amp;download=1">⬇ Alle Daten als Datei herunterladen (JSON)</a></p>
</div>

<?php foreach ($da_daten as $t => $d): ?>
<details style="background:white;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);max-width:900px;margin-bottom:8px;padding:8px 14px;"<?= $t === 'svmembers' || $t === 'berechtigte' ? ' open' : '' ?>>
    <summary style="cursor:pointer;font-weight:bold;"><?= $da_h($d['name']) ?> <span style="font-weight:normal;color:#777;">(<?= (int)$d['anzahl'] ?>)</span></summary>
    <div style="overflow-x:auto;margin-top:8px;">
    <?php if ($t === 'svmembers' || $t === 'berechtigte'): /* Stammdaten: Feld unter Feld */ foreach ($d['zeilen'] as $z): ?>
        <table style="border-collapse:collapse;font-size:13px;margin-bottom:6px;">
        <?php foreach ($z as $k => $v): if ($v === null || $v === '') continue; ?>
            <tr><td style="padding:2px 12px 2px 0;color:#777;vertical-align:top;"><?= $da_h($k) ?></td><td style="padding:2px 0;"><?= $da_h($v) ?></td></tr>
        <?php endforeach; ?>
        </table>
    <?php endforeach; else: ?>
        <table style="border-collapse:collapse;font-size:12px;width:100%;">
            <tr style="background:#f4f4f4;text-align:left;"><?php foreach ($d['spalten'] as $c): ?><th style="padding:4px 6px;white-space:nowrap;"><?= $da_h($c) ?></th><?php endforeach; ?></tr>
            <?php foreach ($d['zeilen'] as $z): ?>
            <tr style="border-top:1px solid #eee;vertical-align:top;"><?php foreach ($d['spalten'] as $c): $v = (string)($z[$c] ?? ''); ?><td style="padding:3px 6px;"><?= $da_h(mb_strlen($v) > 200 ? mb_substr($v, 0, 200) . '…' : $v) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
        </table>
        <?php if ($d['anzahl'] > count($d['zeilen'])): ?><p style="font-size:12px;color:#777;margin:4px 0 0;">… und <?= (int)($d['anzahl'] - count($d['zeilen'])) ?> weitere Zeilen (in der Datei enthalten).</p><?php endif; ?>
    <?php endif; ?>
    </div>
</details>
<?php endforeach; ?>

<div style="max-width:900px;font-size:13px;color:#555;margin-top:14px;">
    <p><strong>Nicht enthalten:</strong> Daten, die außerhalb von KONA liegen, etwa in der Mitgliederverwaltung des Vereins, im Mailserver (dein Postfach) oder bei Diensten, die du über KONA nutzt.
        KONA speichert den Inhalt deiner Mails nicht; zum Mail-Tab siehst du oben nur Einwilligungen, Filter und ggf. Kurzfassungen.</p>
    <p><strong>Weitere Rechte:</strong> Berichtigung, Löschung, Einschränkung der Verarbeitung und Widerspruch kannst du beim Verein beantragen<?= $da_datenschutz !== '' ? ' (<a href="' . $da_h($da_datenschutz) . '" target="_blank" rel="noopener">Datenschutzerklärung</a>)' : '' ?>.
        Einwilligungen zum Postfach änderst du jederzeit im Tab „Mails“ unter „Meine Einwilligungen“.</p>
</div>
