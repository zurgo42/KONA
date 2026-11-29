<?php
/**
 * tab_projektbewertung.php - Projektbewertung nach Aufwand und Nutzen (temporäres Feature)
 */
require_once __DIR__ . '/projektbewertung_helper.php';
// Fehlen neuere Einstellungen in einer älteren projektbewertung_helper.php, gelten diese Standardwerte
if (!defined('PB_FARBEN'))    define('PB_FARBEN', true);
if (!defined('PB_AUTOSAVE'))  define('PB_AUTOSAVE', true);
pb_tabellen_sicherstellen($pdo);
$pb_zugriff = pb_zugriff($current_user);

if (!$pb_zugriff['sehen']) {
    echo '<div style="max-width:600px;margin:40px auto;padding:30px;background:#fff3cd;border-left:4px solid #ffc107;border-radius:8px;">'
       . '<h3 style="color:#856404;margin:0 0 12px 0;">🔒 Zugriff nicht möglich</h3>'
       . '<p style="color:#856404;margin:0;">Diese Seite ist für dich derzeit nicht freigeschaltet.</p>'
       . '<p style="color:#a08040;margin:8px 0 0 0;font-size:12px;">Hinweis für die Fehlersuche: dein Zugriffslevel (aktiv) = ' . (int)($current_user['aktiv'] ?? 0)
       . ', benötigt wird mehr als ' . (int)PB_MIN_AKTIV . '; Freigabe für alle: ' . (PB_FREIGABE_ALLE ? 'ja' : 'nein') . '.</p></div>';
    return;
}

$pb_h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
$pb_offen = pb_eingabe_offen();
// Testpersonen können die Ergebnisansicht vorab mit ?ansicht=ergebnis prüfen
$pb_ergebnis = !$pb_offen || (($_GET['ansicht'] ?? '') === 'ergebnis' && $pb_zugriff['admin']);
$pb_msg = $_GET['msg'] ?? '';
$pb_items = pb_items($pdo);
?>
<?php
$pb_sortjs = function (string $id, ?int $startCol) {
?>
    <script>
    (function () {
        var tab = document.getElementById('<?php echo $id; ?>');
        if (!tab) return;
        var ths = tab.querySelectorAll('th'), tb = tab.tBodies[0];
        var richtung = {};
        <?php if ($startCol !== null) { echo 'richtung[' . (int)$startCol . '] = -1;'; } ?>

        // Auswahl "Sortieren nach" für Smartphones (dort sind die Spaltenköpfe ausgeblendet)
        var wahl = document.getElementById('<?php echo $id; ?>-sort'), umkehr = document.getElementById('<?php echo $id; ?>-dir');
        if (wahl) wahl.addEventListener('change', function () { if (wahl.value !== '') ths[parseInt(wahl.value, 10)].click(); });
        if (umkehr) umkehr.addEventListener('click', function () { if (wahl && wahl.value !== '') ths[parseInt(wahl.value, 10)].click(); });
        ths.forEach(function (th) {
            th.addEventListener('click', function () {
                var col = parseInt(th.getAttribute('data-col'), 10), num = th.getAttribute('data-typ') === 'num';
                var dir = (richtung[col] === 1) ? -1 : 1;
                if (num && richtung[col] === undefined) dir = -1;   // Zahlen zuerst absteigend
                richtung = {}; richtung[col] = dir;
                var rows = Array.prototype.slice.call(tb.rows);
                rows.sort(function (a, b) {
                    var x = a.cells[col].getAttribute('data-v'), y = b.cells[col].getAttribute('data-v');
                    if (num) {   // leere Werte immer ans Ende
                        if (x === '' && y === '') return 0;
                        if (x === '') return 1;
                        if (y === '') return -1;
                        return (parseFloat(x) - parseFloat(y)) * dir;
                    }
                    return x.localeCompare(y, 'de', {numeric: true, sensitivity: 'base'}) * dir;
                });
                rows.forEach(function (r) { tb.appendChild(r); });
                ths.forEach(function (h) { h.querySelector('.pb-pfeil').textContent = ''; });
                th.querySelector('.pb-pfeil').textContent = dir === 1 ? '▲' : '▼';
            });
        });
    })();
    </script>
<?php
};
$pb_gruppenzeile = function (string $name) use ($pb_h) {
    $td = 'padding:8px;background:#667eea;color:#fff;font-weight:600;border:1px solid #667eea;';
    echo '<tr class="pb-gruppe"><td colspan="2" style="' . $td . '">' . $pb_h($name) . '</td>'
       . '<td class="pb-gh" style="' . $td . '">Aufwand</td><td class="pb-gh" style="' . $td . '">Nutzen</td><td class="pb-gh" style="' . $td . '">Kommentar</td></tr>';
};
$pb_sortbar = function (string $id, array $titel, ?int $sel) use ($pb_h) {
?>
<div class="pb-sortbar">
    <label for="<?php echo $id; ?>-sort">Sortieren nach</label>
    <select id="<?php echo $id; ?>-sort">
        <option value="">– wählen –</option>
        <?php foreach ($titel as $i => $t): ?><option value="<?php echo (int)$i; ?>"<?php echo $sel === $i ? ' selected' : ''; ?>><?php echo $pb_h($t); ?></option><?php endforeach; ?>
    </select>
    <button type="button" id="<?php echo $id; ?>-dir" title="Reihenfolge umkehren">⇅</button>
</div>
<?php
};
?>

<h2>📊 Projekte bewerten: Aufwand und Nutzen</h2>
<style>
.pb-sortbar { display: none; }
@media (max-width: 700px) {
    /* Tabellen als Karten: je Zeile ein Block, Spaltennamen vor den Werten */
    table.pb-resp, table.pb-resp tbody, table.pb-resp tr, table.pb-resp td { display: block; width: 100%; box-sizing: border-box; }
    table.pb-resp thead { display: none; }
    table.pb-resp tr { margin-bottom: 10px; border: 1px solid #ddd; border-radius: 6px; overflow: hidden; background: #fff; }
    table.pb-resp td { border: 0 !important; border-bottom: 1px solid #eee !important; text-align: left !important; white-space: normal !important; }
    table.pb-resp td[data-label]::before { content: attr(data-label) ": "; font-weight: 600; color: #555; }
    table.pb-resp tr { display: flex; flex-wrap: wrap; }
    table.pb-resp td.pb-half { flex: 0 0 50%; width: 50%; }
    table.pb-resp td.pb-full[data-label]::before { display: block; }
    table.pb-resp textarea, table.pb-resp input[type=text] { width: 100% !important; min-width: 0 !important; box-sizing: border-box; font-size: 16px; }
    table.pb-resp select { font-size: 16px; min-width: 70px; padding: 4px; }
    table.pb-resp tr.pb-gruppe { border: 0; margin: 14px 0 6px 0; }
    table.pb-resp tr.pb-gruppe td.pb-gh { display: none; }
    table.pb-resp tr.pb-gruppe td:first-child { border: 0 !important; }
    .pb-neu { flex-direction: column; }
    .pb-neu > * { flex: none !important; width: 100% !important; min-width: 0 !important; }
    .pb-sortbar { display: flex; gap: 8px; align-items: center; margin: 0 0 10px 0; flex-wrap: wrap; }
    .pb-sortbar select { flex: 1; min-width: 140px; padding: 6px; font-size: 16px; }
    .pb-sortbar button { padding: 6px 12px; font-size: 16px; }
}
</style>
<?php if (PB_FARBEN): ?>
<style>
.pb-fa1 { background: #ffe3df !important; color: #222; }
.pb-fn1 { background: #e0f4dd !important; color: #222; }
.pb-fa2 { background: #f0c1bd !important; color: #222; }
.pb-fn2 { background: #bfddbf !important; color: #222; }
.pb-fa3 { background: #e09e9c !important; color: #222; }
.pb-fn3 { background: #9ec6a1 !important; color: #222; }
.pb-fa4 { background: #d17c7a !important; color: #222; }
.pb-fn4 { background: #7eb084 !important; color: #222; }
.pb-fa5 { background: #c25a58 !important; color: #fff; }
.pb-fn5 { background: #5d9966 !important; color: #fff; }
.pb-fa6 { background: #b23737 !important; color: #fff; }
.pb-fn6 { background: #3c8248 !important; color: #fff; }
.pb-fa7 { background: #a31515 !important; color: #fff; }
.pb-fn7 { background: #1b6b2a !important; color: #fff; }
</style>
<?php endif; ?>

<?php if ($pb_msg === 'pb_gespeichert'): ?>
    <div class="message">✅ Deine Bewertung wurde gespeichert (<?php echo (int)($_GET['n'] ?? 0); ?> Projekte bewertet<?php echo (int)($_GET['v'] ?? 0) > 0 ? ', ' . (int)$_GET['v'] . ' neue(r) Vorschlag/Vorschläge angelegt' : ''; ?><?php echo (int)($_GET['ae'] ?? 0) > 0 ? ', ' . (int)$_GET['ae'] . ' Vorschlag/Vorschläge geändert' : ''; ?><?php echo (int)($_GET['lo'] ?? 0) > 0 ? ', ' . (int)$_GET['lo'] . ' Vorschlag/Vorschläge gelöscht' : ''; ?>). Du kannst sie bis zum <?php echo $pb_h(pb_stichtag_text()); ?> jederzeit ändern.</div>
<?php elseif ($pb_msg === 'pb_geschlossen'): ?>
    <div class="error">Die Eingabephase ist beendet, es können keine Bewertungen mehr gespeichert werden.</div>
<?php elseif ($pb_msg === 'pb_fehler'): ?>
    <div class="error">Die Bewertung konnte nicht gespeichert werden.</div>
<?php elseif ($pb_msg === 'pb_import'): ?>
    <div class="message">✅ Projektliste importiert: <?php echo (int)($_GET['neu'] ?? 0); ?> neu, <?php echo (int)($_GET['akt'] ?? 0); ?> aktualisiert.</div>
<?php elseif ($pb_msg === 'pb_importfehler'): ?>
    <div class="error">Import fehlgeschlagen: <?php echo $pb_h($_GET['t'] ?? ''); ?></div>
<?php endif; ?>

<?php if ($pb_zugriff['admin']): ?>
<details style="margin:0 0 20px 0;padding:12px 15px;background:#f0f7ff;border:1px solid #2196f3;border-radius:8px;">
    <summary style="cursor:pointer;font-weight:600;color:#1976d2;">🛠️ Verwaltung (Import, Export, Vorschau) – nur für Verantwortliche</summary>
    <form method="POST" action="?tab=projekte" enctype="multipart/form-data" style="margin:12px 0;">
        <p style="margin:0 0 8px 0;">Projektliste aus Excel (.xlsx) oder CSV einlesen. Spalten: <strong>ID, Gruppe, Stichwort, Beschreibung</strong> (mit Kopfzeile). Vorhandene IDs werden aktualisiert, Bewertungen bleiben erhalten.</p>
        <input type="file" name="pb_datei" accept=".xlsx,.csv" required>
        <button type="submit" name="pb_import" value="1" style="padding:6px 14px;background:#2196f3;color:#fff;border:0;border-radius:4px;cursor:pointer;">Einlesen</button>
        <span style="color:#666;font-size:13px;">(derzeit <?php echo count($pb_items); ?> Projekte)</span>
    </form>
    <p style="margin:8px 0 0 0;">
        <a href="?tab=projekte&csv=1">⬇️ CSV: Voten der Teilnehmer nebeneinander (ohne Kommentare)</a> &nbsp;·&nbsp;
        <a href="?tab=projekte&ansicht=daten">Einzeldaten mit Kommentaren (Liste)</a> &nbsp;·&nbsp;
        <a href="?tab=projekte&ansicht=ergebnis">Ergebnisansicht ansehen</a> &nbsp;·&nbsp;
        <a href="?tab=projekte">Eingabemaske</a>
        &nbsp;·&nbsp; <span style="color:#666;">Runde <?php echo (int)PB_RUNDE; ?>, Eingabe bis <?php echo $pb_h(pb_stichtag_text()); ?>
        <?php echo PB_FREIGABE_ALLE ? '(für alle mit aktiv &gt; ' . (int)PB_MIN_AKTIV . ' freigeschaltet)' : '(Testphase: nur Testpersonen)'; ?></span>
    </p>
    <p style="margin:6px 0 0 0;color:#666;font-size:13px;">Einstellungen (Runde, Stichtag, Freigabe): in <code>projektbewertung_helper.php</code></p>
</details>
<?php endif; ?>

<?php if (!$pb_items): ?>
    <p style="color:#666;">Es sind noch keine Projekte eingelesen.</p>
<?php elseif (($_GET['ansicht'] ?? '') === 'daten' && $pb_zugriff['admin']): ?>
    <?php $pb_daten = pb_einzeldaten($pdo); ?>
    <p style="color:#555;">Alle Einzelbewertungen der Runde <?php echo (int)PB_RUNDE; ?> (<?php echo count($pb_daten); ?> Einträge), ohne Namen: Die Bewerter sind durch Kürzel (P01, P02 ...) ersetzt, dieselben wie in der CSV-Datei. Zum Sortieren auf eine Spaltenüberschrift klicken bzw. oben „Sortieren nach“ wählen (⇅ kehrt die Reihenfolge um).</p>
    <?php $pb_sortbar('pb-einzeldaten', ['ID', 'Gruppe', 'Stichwort', 'Bewerter', 'Aufwand', 'Nutzen', 'Kommentar'], null); ?>
    <div style="overflow-x:auto;">
    <table id="pb-einzeldaten" class="pb-resp" style="border-collapse:collapse;width:100%;background:#fff;font-size:14px;">
        <thead><tr style="background:#f0f0f0;text-align:left;">
            <?php foreach ([['ID', 'text'], ['Gruppe', 'text'], ['Stichwort', 'text'], ['Bewerter', 'text'], ['Aufwand', 'num'], ['Nutzen', 'num'], ['Kommentar', 'text']] as $i => [$tit, $typ]): ?>
                <th data-typ="<?php echo $typ; ?>" data-col="<?php echo $i; ?>" style="padding:6px;border:1px solid #ddd;cursor:pointer;user-select:none;" title="Nach dieser Spalte sortieren"><?php echo $pb_h($tit); ?> <span class="pb-pfeil" style="color:#888;"></span></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($pb_daten as $r): ?>
            <tr>
                <td data-label="ID" data-v="<?php echo $pb_h($r['item_id']); ?>" style="padding:5px 6px;border:1px solid #ddd;"><?php echo $pb_h($r['item_id']); ?></td>
                <td data-label="Gruppe" data-v="<?php echo $pb_h($r['gruppe']); ?>" style="padding:5px 6px;border:1px solid #ddd;"><?php echo $pb_h($r['gruppe']); ?></td>
                <td data-label="Stichwort" data-v="<?php echo $pb_h($r['stichwort']); ?>" style="padding:5px 6px;border:1px solid #ddd;"><?php echo $pb_h($r['stichwort']); ?></td>
                <td data-label="Bewerter" data-v="<?php echo $pb_h($r['bewerter']); ?>" style="padding:5px 6px;border:1px solid #ddd;"><?php echo $pb_h($r['bewerter']); ?></td>
                <td data-label="Aufwand" data-v="<?php echo $pb_h($r['aufwand']); ?>" style="padding:5px 6px;border:1px solid #ddd;text-align:center;"><?php echo $pb_h($r['aufwand']); ?></td>
                <td data-label="Nutzen" data-v="<?php echo $pb_h($r['nutzen']); ?>" style="padding:5px 6px;border:1px solid #ddd;text-align:center;"><?php echo $pb_h($r['nutzen']); ?></td>
                <td data-label="Kommentar" data-v="<?php echo $pb_h($r['kommentar']); ?>" style="padding:5px 6px;border:1px solid #ddd;"><?php echo nl2br($pb_h($r['kommentar'])); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php $pb_sortjs('pb-einzeldaten', null); ?>
    <?php $pb_gk = pb_gesamtkommentare($pdo); ?>
    <h3 style="margin:24px 0 8px 0;">💬 Kommentare zur gesamten Umfrage (<?php echo count($pb_gk); ?>)</h3>
    <?php if (!$pb_gk): ?><p style="color:#666;">Keine Gesamtkommentare vorhanden.</p><?php else: ?>
        <?php foreach ($pb_gk as $g): ?>
            <div style="background:#fff;border:1px solid #ddd;border-radius:6px;padding:8px 10px;margin-bottom:8px;"><strong><?php echo $pb_h($g['bewerter']); ?>:</strong> <?php echo nl2br($pb_h($g['kommentar'])); ?></div>
        <?php endforeach; ?>
    <?php endif; ?>
<?php elseif ($pb_ergebnis): ?>
    <?php $pb_erg = pb_auswertung($pdo); ?>
    <p style="color:#555;">Ergebnis der Runde <?php echo (int)PB_RUNDE; ?>: Mittelwerte der Einschätzungen (Skala 1 bis 7), sortiert nach <strong>Nutzen minus Aufwand</strong> (höchster Wert zuerst).</p>
    <p style="color:#666;font-size:13px;margin:0 0 6px 0;">Zum Sortieren auf eine Spaltenüberschrift klicken bzw. oben „Sortieren nach“ wählen (⇅ kehrt die Reihenfolge um).</p>
    <?php $pb_sortbar('pb-ergebnis', ['ID', 'Gruppe', 'Stichwort', 'Aufwand Ø', 'Nutzen Ø', 'Nutzen − Aufwand', 'Anzahl'], 5); ?>
    <div style="overflow-x:auto;">
    <table id="pb-ergebnis" class="pb-resp" style="border-collapse:collapse;width:100%;background:#fff;">
        <thead><tr style="background:#f0f0f0;text-align:left;">
            <?php foreach ([['ID', 'text', ''], ['Gruppe', 'text', ''], ['Stichwort', 'text', ''], ['Aufwand Ø', 'num', 'right'], ['Nutzen Ø', 'num', 'right'], ['Nutzen − Aufwand', 'num', 'right'], ['Anzahl', 'num', 'right']] as $i => [$tit, $typ, $al]): ?>
                <th data-typ="<?php echo $typ; ?>" data-col="<?php echo $i; ?>" style="padding:8px;border:1px solid #ddd;cursor:pointer;user-select:none;<?php echo $al ? 'text-align:right;' : ''; ?>" title="Nach dieser Spalte sortieren"><?php echo $pb_h($tit); ?> <span class="pb-pfeil" style="color:#888;"><?php echo $i === 5 ? '▼' : ''; ?></span></th>
            <?php endforeach; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($pb_erg as $r): ?>
            <tr>
                <td data-label="ID" data-v="<?php echo $pb_h($r['item_id']); ?>" style="padding:6px 8px;border:1px solid #ddd;"><?php echo $pb_h($r['item_id']); ?></td>
                <td data-label="Gruppe" data-v="<?php echo $pb_h($r['gruppe']); ?>" style="padding:6px 8px;border:1px solid #ddd;"><?php echo $pb_h($r['gruppe']); ?></td>
                <td data-label="Stichwort" data-v="<?php echo $pb_h($r['stichwort']); ?>" style="padding:6px 8px;border:1px solid #ddd;" title="<?php echo $pb_h($r['beschreibung']); ?>"><?php echo $pb_h($r['stichwort']); ?><?php if ($r['gruppe'] === PB_GRUPPE_VORSCHLAG): ?> <span style="color:#888;font-size:12px;">(Vorschlag von <?php echo $pb_h($r['verfasser'] !== '' ? $r['verfasser'] : 'unbekannt'); ?>)</span><?php endif; ?></td>
                <td data-label="Aufwand Ø" data-v="<?php echo $r['aufwand'] === null ? '' : $r['aufwand']; ?>" style="padding:6px 8px;border:1px solid #ddd;text-align:right;"><?php echo $r['aufwand'] === null ? '–' : number_format($r['aufwand'], 2, ',', ''); ?></td>
                <td data-label="Nutzen Ø" data-v="<?php echo $r['nutzen'] === null ? '' : $r['nutzen']; ?>" style="padding:6px 8px;border:1px solid #ddd;text-align:right;"><?php echo $r['nutzen'] === null ? '–' : number_format($r['nutzen'], 2, ',', ''); ?></td>
                <td data-label="Nutzen − Aufwand" data-v="<?php echo $r['diff'] === null ? '' : $r['diff']; ?>" style="padding:6px 8px;border:1px solid #ddd;text-align:right;font-weight:600;"><?php echo $r['diff'] === null ? '–' : number_format($r['diff'], 2, ',', ''); ?></td>
                <td data-label="Anzahl" data-v="<?php echo max($r['anzahl_a'], $r['anzahl_n']); ?>" style="padding:6px 8px;border:1px solid #ddd;text-align:right;color:#666;"><?php echo max($r['anzahl_a'], $r['anzahl_n']); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php $pb_sortjs('pb-ergebnis', 5); ?>
<?php else: ?>
    <?php
    $pb_meine = pb_meine_bewertungen($pdo, (int)$current_user['member_id']);
    $pb_gruppe = null;
    ?>
    <div style="background:#e8f4fd;border-left:4px solid #2196f3;padding:12px 15px;border-radius:4px;margin-bottom:15px;line-height:1.5;">
        <?php echo $pb_h(PB_EINFUEHRUNG); ?>
        <br><small style="color:#555;">Skala 1 bis 7: Aufwand 1 = sehr gering … 7 = sehr hoch; Nutzen 1 = sehr gering … 7 = sehr hoch. Felder, die du leer lässt, werden nicht gewertet. Du kannst deine Eingaben bis zum <?php echo $pb_h(pb_stichtag_text()); ?> beliebig oft ändern.</small>
    </div>
    <form method="POST" action="?tab=projekte" onsubmit="if (document.querySelector('.pb-loeschen:checked') && !confirm('Die markierten Vorschläge werden samt allen Bewertungen endgültig gelöscht. Fortfahren?')) return false;">
        <?php
        $pb_opt = function ($sel) {
            $o = '<option value="">–</option>';
            for ($i = 1; $i <= 7; $i++) $o .= '<option value="' . $i . '"' . ((string)$sel === (string)$i ? ' selected' : '') . '>' . $i . '</option>';
            return $o;
        };
        ?>
        <div style="overflow-x:auto;">
        <table class="pb-resp" style="border-collapse:collapse;width:100%;background:#fff;">
            <thead><tr style="background:#f0f0f0;text-align:left;position:sticky;top:0;">
                <th style="padding:8px;border:1px solid #ddd;">ID</th>
                <th style="padding:8px;border:1px solid #ddd;">Projekt</th>
                <th style="padding:8px;border:1px solid #ddd;">Aufwand</th>
                <th style="padding:8px;border:1px solid #ddd;">Nutzen</th>
                <th style="padding:8px;border:1px solid #ddd;min-width:220px;">Kommentar</th>
            </tr></thead>
            <tbody>
            <?php foreach ($pb_items as $it):
                $m = $pb_meine[$it['item_id']] ?? ['aufwand' => null, 'nutzen' => null, 'kommentar' => ''];
                if ($it['gruppe'] !== $pb_gruppe): $pb_gruppe = $it['gruppe']; ?>
                    <?php $pb_gruppenzeile($pb_h($pb_gruppe !== '' ? $pb_gruppe : 'Ohne Gruppe')); ?>
                <?php endif; ?>
                <tr class="pb-zeile" data-item="<?php echo $pb_h($it['item_id']); ?>">
                    <td data-label="ID" style="padding:6px 8px;border:1px solid #ddd;vertical-align:top;white-space:nowrap;"><?php echo $pb_h($it['item_id']); ?></td>
                    <td style="padding:6px 8px;border:1px solid #ddd;vertical-align:top;">
                        <?php if (pb_darf_vorschlag_aendern($it, $current_user)): ?>
                            <input type="text" name="edit_titel[<?php echo $pb_h($it['item_id']); ?>]" value="<?php echo $pb_h($it['stichwort']); ?>" maxlength="300" style="width:100%;font-weight:600;padding:4px;border:1px solid #ccc;border-radius:4px;">
                            <textarea name="edit_beschr[<?php echo $pb_h($it['item_id']); ?>]" rows="2" style="width:100%;margin-top:4px;padding:4px;border:1px solid #ccc;border-radius:4px;"><?php echo $pb_h($it['beschreibung']); ?></textarea>
                            <label style="font-size:13px;color:#b71c1c;cursor:pointer;"><input type="checkbox" class="pb-loeschen" name="loeschen[<?php echo $pb_h($it['item_id']); ?>]" value="1"> Vorschlag löschen (mit allen Bewertungen dazu)</label>
                        <?php else: ?>
                            <strong><?php echo $pb_h($it['stichwort']); ?></strong>
                            <?php if ($it['beschreibung'] !== ''): ?><div style="color:#555;font-size:13px;"><?php echo nl2br($pb_h($it['beschreibung'])); ?></div><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($it['gruppe'] === PB_GRUPPE_VORSCHLAG): ?><div style="color:#888;font-size:12px;margin-top:2px;">Vorschlag von <?php echo $pb_h($it['verfasser'] !== '' ? $it['verfasser'] : 'unbekannt'); ?></div><?php endif; ?>
                    </td>
                    <td class="pb-half" data-label="Aufwand" style="padding:6px 8px;border:1px solid #ddd;vertical-align:top;"><select name="aufwand[<?php echo $pb_h($it['item_id']); ?>]"<?php echo PB_FARBEN ? ' data-f="fa" class="' . ($m['aufwand'] ? 'pb-fa' . (int)$m['aufwand'] : '') . '" onchange="pbFarbe(this)"' : ''; ?>><?php echo $pb_opt($m['aufwand']); ?></select></td>
                    <td class="pb-half" data-label="Nutzen" style="padding:6px 8px;border:1px solid #ddd;vertical-align:top;"><select name="nutzen[<?php echo $pb_h($it['item_id']); ?>]"<?php echo PB_FARBEN ? ' data-f="fn" class="' . ($m['nutzen'] ? 'pb-fn' . (int)$m['nutzen'] : '') . '" onchange="pbFarbe(this)"' : ''; ?>><?php echo $pb_opt($m['nutzen']); ?></select></td>
                    <td class="pb-full" data-label="Kommentar" style="padding:6px 8px;border:1px solid #ddd;vertical-align:top;"><textarea name="kommentar[<?php echo $pb_h($it['item_id']); ?>]" rows="2" style="width:100%;min-width:200px;"><?php echo $pb_h($m['kommentar']); ?></textarea><?php if (PB_AUTOSAVE): ?><div class="pb-status" style="font-size:12px;min-height:16px;margin-top:2px;color:#2e7d32;"></div><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($pb_gruppe !== PB_GRUPPE_VORSCHLAG): ?>
                <?php $pb_gruppenzeile($pb_h(PB_GRUPPE_VORSCHLAG)); ?>
            <?php endif; ?>
                <tr><td colspan="5" style="padding:10px;background:#f4f6ff;border:1px solid #ddd;">
                    <strong>➕ Weitere Vorschläge hinzufügen</strong>
                    <div style="color:#555;font-size:13px;margin:2px 0 8px 0;">Fehlt ein Projekt? Überschrift und Beschreibung eintragen und unten speichern. Der Vorschlag erscheint danach für alle in dieser Liste und kann bewertet werden. Weitere Vorschläge können nacheinander eingetragen werden: nach dem Speichern steht das Feld wieder leer bereit.</div>
                    <div class="pb-neu" style="display:flex;gap:10px;flex-wrap:wrap;">
                        <input type="text" name="neu_titel[]" maxlength="300" placeholder="Überschrift" style="flex:1;min-width:200px;padding:6px;border:1px solid #ccc;border-radius:4px;">
                        <textarea name="neu_beschr[]" rows="2" placeholder="Beschreibung" style="flex:2;min-width:240px;padding:6px;border:1px solid #ccc;border-radius:4px;"></textarea>
                    </div>
                </td></tr>
            </tbody>
        </table>
        </div>
        <div style="margin:16px 0 4px 0;padding:12px;background:#f4f6ff;border:1px solid #ddd;border-radius:6px;">
            <label for="pb-gesamt" style="display:block;font-weight:600;margin-bottom:4px;">💬 Kommentar zur gesamten Umfrage</label>
            <div style="color:#555;font-size:13px;margin-bottom:6px;">Allgemeine Anmerkungen, die zu keinem einzelnen Projekt passen (optional).</div>
            <textarea id="pb-gesamt" name="gesamt_kommentar" rows="4" style="width:100%;box-sizing:border-box;padding:6px;border:1px solid #ccc;border-radius:4px;font-size:16px;"><?php echo $pb_h(pb_gesamt_laden($pdo, (int)$current_user['member_id'])); ?></textarea>
            <?php if (PB_AUTOSAVE): ?><div id="pb-gesamt-status" style="font-size:12px;min-height:16px;margin-top:2px;color:#2e7d32;"></div><?php endif; ?>
        </div>
        <?php if (PB_FARBEN): ?>
        <script>
        function pbFarbe(el) { el.className = el.value ? 'pb-' + el.getAttribute('data-f') + el.value : ''; }
        </script>
        <?php endif; ?>
        <div style="position:sticky;bottom:0;background:#fff;padding:10px 0 12px 0;border-top:2px solid #667eea;margin-top:10px;">
            <button type="submit" name="pb_speichern" value="1" style="display:block;width:100%;padding:18px 24px;font-size:20px;background:#4caf50;color:#fff;border:0;border-radius:6px;font-weight:700;cursor:pointer;box-shadow:0 2px 4px rgba(0,0,0,.25);">💾 Bewertung speichern</button>
            <div style="color:#555;font-size:13px;margin-top:6px;text-align:center;">
                <?php if (PB_AUTOSAVE): ?>Aufwand, Nutzen und Kommentar werden beim Ändern automatisch gespeichert („✓ gespeichert“ beim Projekt). Neue und geänderte Vorschläge erst mit diesem Button. <?php else: ?>Die Farben zeigen nur deine Auswahl – gespeichert wird erst mit diesem Button. <?php endif; ?>Eingabe möglich bis <?php echo $pb_h(pb_stichtag_text()); ?>.
            </div>
        </div>
    <?php if (PB_AUTOSAVE): ?>
    <script>
    (function () {
        var zeilen = document.querySelectorAll('tr.pb-zeile');
        var zaehler = 0;
        function senden(tr) {
            var id = tr.getAttribute('data-item');
            var st = tr.querySelector('.pb-status');
            var fd = new FormData();
            fd.append('pb_auto', '1');
            fd.append('item', id);
            fd.append('aufwand', tr.querySelector('select[name^="aufwand["]').value);
            fd.append('nutzen', tr.querySelector('select[name^="nutzen["]').value);
            fd.append('kommentar', tr.querySelector('textarea[name^="kommentar["]').value);
            var nr = ++zaehler; tr.setAttribute('data-nr', nr);
            if (st) { st.style.color = '#666'; st.textContent = 'speichert …'; }
            fetch('?tab=projekte', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (tr.getAttribute('data-nr') != nr || !st) return;   // inzwischen neuere Änderung
                    if (j && j.ok) { st.style.color = '#2e7d32'; st.textContent = j.status === 'gespeichert' ? '✓ gespeichert' : '✓ (leer, nicht gewertet)'; }
                    else { st.style.color = '#c62828'; st.textContent = '⚠ nicht gespeichert – bitte „Bewertung speichern“ drücken'; }
                })
                .catch(function () { if (st) { st.style.color = '#c62828'; st.textContent = '⚠ nicht gespeichert – bitte „Bewertung speichern“ drücken'; } });
        }
        var gesamt = document.getElementById('pb-gesamt'), gst = document.getElementById('pb-gesamt-status');
        if (gesamt && gst) gesamt.addEventListener('change', function () {
            var fd = new FormData(); fd.append('pb_auto', '1'); fd.append('gesamt', gesamt.value);
            gst.style.color = '#666'; gst.textContent = 'speichert …';
            fetch('?tab=projekte', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (j && j.ok) { gst.style.color = '#2e7d32'; gst.textContent = '✓ gespeichert'; } else { gst.style.color = '#c62828'; gst.textContent = '⚠ nicht gespeichert – bitte „Bewertung speichern“ drücken'; } })
                .catch(function () { gst.style.color = '#c62828'; gst.textContent = '⚠ nicht gespeichert – bitte „Bewertung speichern“ drücken'; });
        });
        zeilen.forEach(function (tr) {
            tr.querySelectorAll('select').forEach(function (el) { el.addEventListener('change', function () { senden(tr); }); });
            var ta = tr.querySelector('textarea[name^="kommentar["]');
            if (ta) ta.addEventListener('change', function () { senden(tr); });   // change = beim Verlassen des Feldes
        });
    })();
    </script>
    <?php endif; ?>
    </form>
<?php endif; ?>
