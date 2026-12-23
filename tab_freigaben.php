<?php
/**
 * tab_freigaben.php - Zahlungsfreigaben (Modul 'freigaben')
 * Eingebunden von index.php (?tab=freigaben). Formulare werden von process_freigaben.php verarbeitet.
 * Ansichten (?ansicht=): meine (Vorgabe) | liste | import | offene | edit&belegnr=...  (die letzten vier nur Kasse)
 */
require_once __DIR__ . '/freigaben_helper.php';
require_once __DIR__ . '/module_notifications.php';
freigaben_tabellen_sicherstellen($pdo);

$fg_user = $current_user;
$fg_kasse = freigaben_ist_kasse($fg_user);
$fg_ansicht = $_GET['ansicht'] ?? 'meine';
if (!in_array($fg_ansicht, ['meine', 'liste', 'import', 'offene', 'edit'], true)) $fg_ansicht = 'meine';
if (in_array($fg_ansicht, ['offene', 'edit'], true) && !$fg_kasse) $fg_ansicht = 'meine';
$fg_import = freigaben_import_aktiv($pdo);   // Datenimport ist vereinsspezifisch und per Admin-Schalter zu aktivieren
if ($fg_ansicht === 'import' && (!$fg_import || !freigaben_darf_import($fg_user))) $fg_ansicht = 'meine';
$fg_ehemalig = freigaben_ist_ehemalig($fg_user);   // nur eigene frühere Freigaben, nur lesen
if ($fg_ehemalig) $fg_ansicht = 'meine';
elseif ($fg_ansicht === 'meine' && !freigaben_darf_freigeben($fg_user)) $fg_ansicht = 'liste';

$fg_mit_beleg = (($_COOKIE['fg_beleganzeige'] ?? '1') !== '0');   // Anzeige der Belege in "Meine Freigaben" (Vorgabe: mit)
$fg_flash = $_SESSION['freigaben_flash'] ?? null;
unset($_SESSION['freigaben_flash']);
// Eingaben nach einer Fehlermeldung wieder einsetzen
$fg_alt = $_SESSION['freigaben_eingabe'] ?? null;
unset($_SESSION['freigaben_eingabe']);
if ($fg_alt && !$fg_flash) $fg_alt = null;
$fg_alt_d = ($fg_alt && $fg_alt['aktion'] === 'voten' && $fg_ansicht === 'meine') || ($fg_alt && $fg_alt['aktion'] === 'offene' && $fg_ansicht === 'offene') ? (array)$fg_alt['daten'] : [];
$fg_alt_e = ($fg_alt && $fg_alt['aktion'] === 'edit_speichern' && $fg_ansicht === 'edit' && $fg_alt['belegnr'] === (string)($_GET['belegnr'] ?? '')) ? (array)$fg_alt['daten'] : null;
$fg_ev = function ($k, $default) use ($fg_alt_e) { return ($fg_alt_e !== null && array_key_exists($k, $fg_alt_e)) ? $fg_alt_e[$k] : $default; };

$fg_th = 'padding:6px;text-align:left;border-bottom:2px solid #ddd;font-size:13px;position:sticky;top:0;z-index:3;background:#f3f5f7;';   // Überschriftzeile bleibt beim Scrollen stehen
$fg_td = 'padding:6px;border-bottom:1px solid #eee;vertical-align:top;font-size:13px;';
$fg_farben = ['F' => '#2e7d32', 'X' => '#c62828', 'P' => '#ef6c00', 'o' => '#757575', 'N' => '#757575'];

/** Beleg-Links (Eigenbeleg wird nur als Link "Beleg" gezeigt) */
if (!function_exists('fg_beleg_links')) {
    function fg_beleg_links($z) {
        $h = '';
        for ($i = 1; $i <= 4; $i++) {
            $d = (string)($z["scan$i"] ?? '');
            if (strlen($d) < 4) continue;
            $anz = fg_ist_eigenbeleg($d) ? 'Beleg (System)' : (mb_strlen($d) > 22 ? mb_substr($d, 0, 22) . '…' : $d);
            $h .= '<br><a href="' . fg_h(fg_scan_link($d)) . '" target="_blank" rel="noopener">' . fg_h($anz) . '</a>';
        }
        return $h;
    }
    /** Belege direkt anzeigen: links eine schmale Vorschauleiste (Anzahl und Auswahl der Dokumente), rechts das gewählte Dokument groß
     *  (PDF/Bilder eingebettet, andere Dateitypen als Link); der vom System erzeugte Eigenbeleg bleibt ein Link */
    function fg_beleg_inline($z) {
        static $js = false;
        $docs = []; $andere = '';
        for ($i = 1; $i <= 4; $i++) {
            $d = (string)($z["scan$i"] ?? '');
            if (strlen($d) < 4 || fg_ist_eigenbeleg($d)) continue;
            $ext = strtolower(pathinfo($d, PATHINFO_EXTENSION));
            if (in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif'], true)) $docs[] = [$d, $ext];
            else $andere .= '<div style="margin-top:4px;"><a href="' . fg_h(fg_scan_link($d)) . '" target="_blank" rel="noopener">📄 ' . fg_h($d) . '</a> <small style="color:#888;">(Dateityp wird nicht eingebettet)</small></div>';
        }
        if (!$docs) return $andere !== '' ? $andere : '<em style="color:#888;">Keine Belege vorhanden.</em>';
        $id = 'fgdoc' . substr(md5((string)$z['belegnr']), 0, 8);
        $h = '';
        if (!$js) {
            $js = true;
            $h .= '<script>function fgBild(u){return "<!DOCTYPE html><body style=margin:0;background:#e3e3e3;height:100vh;display:flex;align-items:center;justify-content:center><img src="+u+" style=max-width:100%;max-height:100vh;object-fit:contain;display:block>";}function fgDoc(id,url,el,bild){var f=document.getElementById(id);if(f){if(bild){f.removeAttribute("src");f.srcdoc=fgBild(url);}else{f.removeAttribute("srcdoc");f.src=url;}}var l=document.querySelectorAll("#"+id+"-leiste .fgtile");for(var i=0;i<l.length;i++){l[i].style.outline="";}el.style.outline="3px solid #1976d2";}</script>';
        }
        $url = function ($d, $ext) { $u = fg_scan_link($d); return $ext === 'pdf' ? $u . '#view=FitH&navpanes=0' : $u; };
        $h .= '<div class="fgdocwrap" style="display:flex;gap:10px;align-items:flex-start;">';
        // schmale Vorschauleiste
        $h .= '<div id="' . $id . '-leiste" class="fgleiste" style="flex:0 0 96px;display:flex;flex-direction:column;gap:6px;">'
            . '<div style="font-size:11px;color:#666;">' . count($docs) . ' ' . (count($docs) === 1 ? 'Dokument' : 'Dokumente') . '</div>';
        foreach ($docs as $n => $dd) {
            $u = fg_h($url($dd[0], $dd[1]));
            $inh = in_array($dd[1], ['jpg', 'jpeg', 'png', 'gif'], true)
                ? '<img src="' . fg_h(fg_scan_link($dd[0])) . '" alt="" style="width:100%;height:64px;object-fit:cover;display:block;">'
                : '<div style="height:64px;display:flex;align-items:center;justify-content:center;font-size:28px;background:#fff;">📄</div>';
            $h .= '<div class="fgtile" role="button" tabindex="0" onclick="fgDoc(\'' . $id . '\',\'' . $u . '\',this,' . (in_array($dd[1], ['jpg', 'jpeg', 'png', 'gif'], true) ? 'true' : 'false') . ')" title="' . fg_h($dd[0]) . '" style="cursor:pointer;border:1px solid #bbb;border-radius:4px;overflow:hidden;background:#fff;' . ($n === 0 ? 'outline:3px solid #1976d2;' : '') . '">'
                . $inh . '<div style="font-size:10px;padding:2px 3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#333;">' . fg_h($dd[0]) . '</div></div>';
        }
        $h .= '</div>';
        // große Anzeige rechts
        $h .= '<div style="flex:1;min-width:0;background:#e3e3e3;padding:6px;border-radius:4px;">'
            . '<iframe id="' . $id . '" ' . (in_array($docs[0][1], ['jpg', 'jpeg', 'png', 'gif'], true)
                ? 'srcdoc="' . fg_h('<!DOCTYPE html><body style="margin:0;background:#e3e3e3;height:100vh;display:flex;align-items:center;justify-content:center"><img src="' . fg_scan_link($docs[0][0]) . '" style="max-width:100%;max-height:100vh;object-fit:contain;display:block">') . '"'
                : 'src="' . fg_h($url($docs[0][0], $docs[0][1])) . '"') . ' title="Beleg" style="width:100%;height:85vh;min-height:560px;border:1px solid #bbb;background:#e3e3e3;display:block;"></iframe>'
            . '<div style="font-size:11px;margin-top:4px;"><a href="' . fg_h(fg_scan_link($docs[0][0])) . '" target="_blank" rel="noopener">in neuem Fenster öffnen</a></div></div>';
        $h .= '</div>' . $andere;
        return $h;
    }
    function fg_stimmen($pdo, $z, $ausser = 0, $ich = 0) {
        global $fg_farben;
        $h = '';
        for ($i = 1; $i <= 6; $i++) {
            if ((string)$z["f$i"] === '' || (int)$z["f$i"] === 0) continue;
            if ($ausser && (int)$z["f$i"] === $ausser) continue;
            $v = (string)$z["vf$i"];
            $h .= '<div style="color:' . ($fg_farben[$v] ?? '#333') . ';font-size:12px;">' . fg_h(fg_name($pdo, $z["f$i"])) . ((int)$ich > 0 && (int)$z["f$i"] === (int)$ich ? ' <em>(ich)</em>' : '') . ': <strong>' . fg_h($v) . '</strong>'
                . ($v !== 'o' && $v !== '' ? ' ' . fg_h(fg_dw(substr((string)$z["df$i"], 0, 10))) : '') . '</div>';
        }
        return $h;
    }
    /** Kompakte Listenzeile (Zahlungen zeigen): eine Zeile pro Vorgang, Belege als Symbole, Bemerkung gekürzt (voller Text als Tooltip) */
    function fg_zeile_kompakt($pdo, $z, $td, $kasse) {
        $b = '<td style="' . $td . 'white-space:nowrap;"><strong>' . fg_h($z['belegnr']) . '</strong>';
        for ($i = 1; $i <= 4; $i++) {
            $d = (string)($z["scan$i"] ?? '');
            if (strlen($d) < 4) continue;
            $b .= ' <a href="' . fg_h(fg_scan_link($d)) . '" target="_blank" rel="noopener" title="' . fg_h(fg_ist_eigenbeleg($d) ? 'Beleg (System)' : $d) . '" style="text-decoration:none;">📎</a>';
        }
        if ($kasse && (string)$z['belegnr'] !== '') $b .= ' <a href="?tab=freigaben&amp;ansicht=edit&amp;belegnr=' . rawurlencode((string)$z['belegnr']) . '" style="font-size:11px;text-decoration:none;" title="Datensatz bearbeiten">✏️ bearbeiten</a>';
        $b .= '</td>';
        $st = '<span title="' . fg_h($z['stichwort']) . '">' . fg_h($z['stichwort']) . '</span>';
        if ((string)$z['termin'] !== '') $st .= ' <span style="color:#c62828;" title="Termin">⏰' . fg_h(fg_dw($z['termin'])) . '</span>';
        if ((string)$z['skonto'] !== '') $st .= ' <strong style="color:#c62828;">Skonto!</strong>';
        $b .= '<td style="' . $td . '">' . $st . '</td>';
        $b .= '<td style="' . $td . 'text-align:right;white-space:nowrap;">' . fg_euro($z['betrag']) . '</td>';
        $voll = trim(html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' | ', (string)$z['bemerkung'])), ENT_QUOTES, 'UTF-8'));
        $b .= '<td style="' . $td . 'color:#555;">' . fg_h($voll) . '</td>';
        $bz = trim((string)$z['bezahlt']);
        if ($bz === '') $zv = '<em style="color:#c62828;">offen</em>';
        elseif ($bz === 'X') $zv = '<span style="color:#757575;">storniert</span>';
        elseif ($bz === 'V') $zv = '<span style="color:#2e7d32;">✓ bezahlt</span>';
        else $zv = '<span style="color:#2e7d32;">✓ bezahlt ' . fg_h(fg_dw(substr($bz, 0, 10))) . '</span>';
        $b .= '<td style="' . $td . 'white-space:nowrap;">' . $zv . '</td>';
        return $b;
    }
    function fg_kopfzeile($th, $mit_gezahlt = false) {
        return '<thead><tr><th style="' . $th . '">Beleg</th><th style="' . $th . '">Empfänger / Stichwort</th><th style="' . $th . 'text-align:right;">Betrag €</th>'
            . '<th style="' . $th . '">Bemerkungen</th><th style="' . $th . '">Freigaben</th>' . ($mit_gezahlt ? '<th style="' . $th . '">gezahlt</th>' : '') . '</tr></thead>';
    }
    /** Die ersten Spalten einer Zeile: Beleg, Empfänger/Stichwort, Betrag, Bemerkungen */
    function fg_zeile_start($pdo, $z, $td, $kasse, $iq = true, $mit_bem = true) {
        $h = '<td style="' . $td . '"><strong>' . fg_h($z['belegnr']) . '</strong>';
        if ($kasse && (string)$z['belegnr'] !== '') $h .= ' <a href="?tab=freigaben&amp;ansicht=edit&amp;belegnr=' . rawurlencode((string)$z['belegnr']) . '" style="font-size:11px;text-decoration:none;" title="Datensatz bearbeiten">✏️ bearbeiten</a>';
        $h .= fg_beleg_links($z) . '</td>';
        $h .= '<td style="' . $td . '">';
        if ($iq && function_exists('freigaben_iq_html') && (string)$z['ereignr'] !== '' && strlen((string)$z['ereignr']) > 3) $h .= freigaben_iq_html($pdo, $z['ereignr']);
        else $h .= fg_h($z['stichwort']);
        if ((string)$z['termin'] !== '') $h .= '<br><span style="color:#c62828;">Termin: ' . fg_h(fg_dw($z['termin'])) . '</span>';
        if ((string)$z['skonto'] !== '') $h .= '<br><span style="color:#c62828;"><strong>Skonto!</strong></span>';
        $h .= '</td><td style="' . $td . 'text-align:right;white-space:nowrap;">' . fg_euro($z['betrag']) . '</td>';
        if ($mit_bem) $h .= '<td style="' . $td . 'max-width:320px;">' . fg_text($z['bemerkung']) . '</td>';
        return $h;
    }
}

$fg_menue = [['meine', '✅ Meine Freigaben', freigaben_darf_freigeben($fg_user) || $fg_ehemalig], ['liste', '📋 Zahlungen zeigen', freigaben_darf_liste($fg_user)],
             ['import', '⬇️ Importierte Daten', freigaben_darf_import($fg_user) && $fg_import], ['offene', '💶 Offene Vorgänge', $fg_kasse], ['edit', '➕ Neue Freigabe', $fg_kasse]];
?>
<h2>💶 Zahlungsfreigaben</h2>
<?php render_user_notifications($pdo, $current_user['member_id'], ['nur_kompakt' => true, 'abw_label' => 'Abwesend (Freigebende)', 'abw_nur_freigebende' => true, 'abw_tage' => 28]); ?>
<?php if ($fg_ehemalig) echo sv_ehemalig_hinweis_html(); ?>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
<?php foreach ($fg_menue as $m): if (!$m[2]) continue;
    $aktiv_m = ($m[0] === $fg_ansicht && !($m[0] === 'edit' && !empty($_GET['belegnr'])));
    if ($m[0] === 'edit'): ?>
    <form method="POST" action="?tab=freigaben" style="margin:0;"><input type="hidden" name="freigaben_aktion" value="neu">
        <button type="submit" class="btn btn-secondary" style="font-size:13px;padding:6px 12px;"><?= $m[1] ?></button></form>
<?php else: ?>
    <a href="?tab=freigaben&amp;ansicht=<?= $m[0] ?>" class="btn <?= $aktiv_m ? 'btn-primary' : 'btn-secondary' ?>" style="font-size:13px;padding:6px 12px;text-decoration:none;"><?= $m[1] ?></a>
<?php endif; endforeach; ?>
    <?php if (!$fg_ehemalig): ?><div style="margin-left:auto;display:flex;gap:8px;align-items:center;flex-wrap:wrap;justify-content:flex-end;">
    <a href="beschlussbuch.php?fg=1" target="vs_beschlussbuch" class="btn btn-secondary" style="font-size:13px;padding:6px 12px;text-decoration:none;"
       onclick="var w = window.open(this.href, 'vs_beschlussbuch', 'popup=yes,width=1100,height=900,scrollbars=yes,resizable=yes'); if (w) { w.focus(); return false; } return true;"
       title="Öffnet das Vorstands-Beschlussbuch immer im selben separaten Fenster">📚 Vorstands-Beschlussbuch</a>
    </div><?php endif; ?>
</div>

<?php if ($fg_flash && $fg_flash[1] !== ''): ?>
    <div class="<?= $fg_flash[0] === 'ok' ? 'message' : 'error-message' ?>" style="white-space:pre-line;"><?= $fg_flash[0] === 'ok' ? '✅ ' : '⚠️ ' ?><?= fg_h($fg_flash[1]) ?></div>
<?php endif; ?>

<style>
@media (max-width: 760px) {
  .fg-page { padding: 10px !important; }
  .fg-page table, .fg-page tbody, .fg-page tr, .fg-page td { display: block; width: 100% !important; max-width: none !important; box-sizing: border-box; }
  .fg-page thead { display: none; }
  .fg-page tr { border: 1px solid #ddd; border-radius: 6px; margin: 0 0 10px; padding: 4px 8px; background: #fff; }
  .fg-page td { border: 0 !important; padding: 3px 0 !important; text-align: left !important; font-size: 13px; white-space: normal !important; overflow-wrap: anywhere; }
  .fg-page td[data-label]::before { content: attr(data-label) ": "; font-weight: 600; color: #777; font-size: 12px; }
  .fg-page td[data-label=""]::before { content: none; }
  .fg-page .fgtile { max-width: 100%; }
  .fg-page .fgdocwrap { flex-direction: column !important; }
  .fg-page .fgleiste { flex: none !important; flex-direction: row !important; flex-wrap: wrap; gap: 6px; width: 100%; }
  .fg-page .fgleiste > div:first-child { width: 100%; }
  .fg-page .fgleiste .fgtile { width: 84px; flex: 0 0 84px; }
  .fg-page .fgdocwrap iframe { height: 70vh !important; min-height: 380px !important; }
  /* Positionstabelle eines Importvorgangs: Beschriftung vor dem Wert, keine Kopfzeile, Werte nebeneinander */
  .fg-page table.fg-pos tr:first-child { display: none; }
  .fg-page table.fg-pos tr { padding: 4px 6px; margin: 0 0 6px; background: #fafafa; }
  .fg-page table.fg-pos td { display: inline-block !important; width: auto !important; margin-right: 12px; padding: 1px 0 !important; }
  .fg-page table.fg-pos tr.fg-pos-sum td { display: inline-block !important; }
}
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.fg-page table').forEach(function (t) {
    var th = t.querySelectorAll('thead th'); if (!th.length) return;
    var labels = []; th.forEach(function (h) { if (!h.hasAttribute('colspan')) labels.push(h.textContent.trim()); });
    t.querySelectorAll('tbody tr').forEach(function (tr) {
      var tds = tr.children; if (tds.length !== labels.length) return;
      for (var i = 0; i < tds.length; i++) if (tds[i].tagName === 'TD' && !tds[i].hasAttribute('colspan')) tds[i].setAttribute('data-label', labels[i]);
    });
  });
});
</script>
<div class="fg-page" style="background:white;padding:20px;border-radius:8px;margin-bottom:30px;box-shadow:0 2px 4px rgba(0,0,0,0.1);">
<?php
// =====================================================================================================
if ($fg_ansicht === 'meine'):
    $offen = $fg_ehemalig ? [] : freigaben_meine_offenen($pdo, $fg_user);
    $me = (int)$fg_user['member_id'];
    $kandidaten = [];
    if (freigaben_darf_zusaetzliche($fg_user)) {
        foreach (get_all_members($pdo) as $m) { if (freigaben_darf_freigeben($m)) $kandidaten[] = $m; }
        usort($kandidaten, function ($x, $y) { return strcasecmp($x['last_name'] . $x['first_name'], $y['last_name'] . $y['first_name']); });
    }
?>
    <?php if (!$fg_ehemalig): ?>
    <h3>Meine offenen Freigaben</h3>
    <form method="POST" action="?tab=freigaben" style="margin:0 0 10px 0;font-size:13px;">
        <input type="hidden" name="freigaben_aktion" value="beleganzeige"><input type="hidden" name="mit" value="<?= $fg_mit_beleg ? '0' : '1' ?>">
        Darstellung: <strong><?= $fg_mit_beleg ? 'mit Belegen direkt in der Seite' : 'als Tabelle ohne Belegansicht' ?></strong>
        <button type="submit" class="btn btn-secondary" style="font-size:12px;padding:2px 8px;"><?= $fg_mit_beleg ? 'Als Tabelle ohne Belege zeigen' : 'Belege direkt anzeigen' ?></button>
    </form>
    <p style="color:#555;font-size:13px;">Hier stehen die von der Kasse eingestellten Rechnungen, für die du (ggf. mit anderen) freigabeberechtigt bist. Jeder sieht nur seine eigenen Vorgänge. Bitte Rechnung prüfen, Unklarheiten klären und dann freigeben. Danach findest du den Vorgang unter „Warteschlange“, bis er bezahlt ist.</p>
    <?php endif; if ($fg_ehemalig): ?>
    <?php elseif (!$offen): ?>
        <p style="color:#2e7d32;"><strong>Aktuell keine Freigaben offen.</strong></p>
    <?php else: ?>
    <?php if (freigaben_darf_zusaetzliche($fg_user)): ?><p style="font-size:13px;color:#8a5a00;">Falls du selbst nicht zuständig bist, trage zuerst die stattdessen oder zusätzlich Freigebenden ein; wenn du als Erstes „N“ wählst, siehst du den Vorgang danach nicht mehr.</p><?php endif; ?>
    <form method="POST" action="?tab=freigaben">
        <input type="hidden" name="freigaben_aktion" value="voten">
        <table style="width:100%;border-collapse:collapse;">
            <thead><tr><th style="<?= $fg_th ?>">Beleg</th><th style="<?= $fg_th ?>">Empfänger / Stichwort</th><th style="<?= $fg_th ?>text-align:right;">Betrag €</th><th style="<?= $fg_th ?>">Freigebende für diesen Beleg</th></tr></thead>
            <tbody>
            <?php foreach ($offen as $z): $b = $z['belegnr']; $meinvotum = 'o';
                for ($i = 1; $i <= 6; $i++) if ((int)$z["f$i"] === $me) { $meinvotum = (string)$z["vf$i"]; break; }
                $fg_sp = 'padding:6px;font-size:13px;'; ?>
                <tr style="background:#f6f8fa;"><?= fg_zeile_start($pdo, $z, $fg_sp . 'border-top:3px solid #ccc;vertical-align:top;', false, true, false) ?>
                    <td style="<?= $fg_sp ?>border-top:3px solid #ccc;vertical-align:top;min-width:200px;"><?= fg_stimmen($pdo, $z, 0, $me) ?: '<div style="color:#888;font-size:12px;">noch keine eingetragen</div>' ?></td></tr>
                <tr><td colspan="4" style="<?= $fg_sp ?>"><strong style="font-size:12px;color:#555;">Bisherige Bemerkungen</strong>
                    <div style="margin-top:2px;"><?= (string)$z['bemerkung'] !== '' ? fg_text($z['bemerkung']) : '<em style="color:#888;">keine</em>' ?></div></td></tr>
                <?php if ($fg_mit_beleg): ?><tr><td colspan="4" style="<?= $fg_sp ?>background:#ececec;"><strong style="font-size:12px;color:#555;">Dokumente</strong><br><?= fg_beleg_inline($z) ?></td></tr><?php endif; ?>
                <tr><td colspan="4" style="<?= $fg_sp ?>padding-bottom:16px;">
                    <div style="display:flex;gap:14px;flex-wrap:wrap;align-items:flex-start;">
                        <label style="margin:0;font-weight:normal;"><strong>Meine Freigabe</strong><br>
                            <select name="vote[<?= fg_h($b) ?>]" style="width:auto;padding:5px;font-size:13px;">
                                <?php foreach (FG_VOTEN as $k => $txt): ?><option value="<?= $k ?>"<?= (string)($fg_alt_d['vote'][$b] ?? $meinvotum) === $k ? ' selected' : '' ?>><?= fg_h($txt) ?></option><?php endforeach; ?>
                            </select></label>
                        <label style="margin:0;font-weight:normal;flex:1;min-width:300px;"><strong>Meine Bemerkung</strong> <small style="color:#888;">(optional)</small><br>
                            <textarea name="bem[<?= fg_h($b) ?>]" rows="2" style="width:100%;padding:6px;min-height:50px;"><?= fg_h($fg_alt_d['bem'][$b] ?? '') ?></textarea></label>
                        <?php if ($kandidaten): ?>
                        <label style="margin:0;font-weight:normal;"><strong>Zusätzlich freigeben soll</strong><br>
                            <select name="zus[<?= fg_h($b) ?>]" style="width:auto;max-width:260px;padding:5px;font-size:13px;"><option value="0">– niemand –</option>
                                <?php foreach ($kandidaten as $m): ?><option value="<?= (int)$m['member_id'] ?>"<?= (int)($fg_alt_d['zus'][$b] ?? 0) === (int)$m['member_id'] ? ' selected' : '' ?>><?= fg_h($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?>
                            </select>
                            </label>
                        <?php endif; ?>
                    </div></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <p style="text-align:right;"><button type="submit" class="btn btn-primary">Eingabe speichern</button></p>
    </form>
    <?php endif;

    $wart = freigaben_meine_wartenden($pdo, $fg_user); ?>
    <h3 style="margin-top:30px;">Warteschlange</h3>
    <p style="color:#555;font-size:13px;">Von dir bereits freigegeben, aber noch nicht bezahlt – hier warten andere Beteiligte oder die Kasse.</p>
    <?php if (!$wart): ?><p style="color:#666;">Keine Vorgänge in der Warteschlange.</p><?php else: ?>
    <table style="width:100%;border-collapse:collapse;"><?= fg_kopfzeile($fg_th) ?><tbody>
        <?php foreach ($wart as $z): ?><tr><?= fg_zeile_start($pdo, $z, $fg_td, false, false) ?><td style="<?= $fg_td ?>"><?= fg_stimmen($pdo, $z) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif;

    $erl = freigaben_meine_erledigten($pdo, $fg_user); ?>
    <h3 style="margin-top:30px;">Meine letzten Freigaben – Zahlung erfolgt</h3>
    <p style="color:#555;font-size:13px;">Deine letzten 20 Freigaben mit erfolgter Zahlung.<?= $fg_ehemalig ? '' : ' Alle Vorgänge findest du jederzeit unter „Zahlungen zeigen“.' ?></p>
    <?php if (!$erl): ?><p style="color:#666;">Aktuell keine Einträge.</p><?php else: ?>
    <table style="width:100%;border-collapse:collapse;"><?= fg_kopfzeile($fg_th, true) ?><tbody>
        <?php foreach ($erl as $z): ?><tr><?= fg_zeile_start($pdo, $z, $fg_td, false, false) ?><td style="<?= $fg_td ?>"><?= fg_stimmen($pdo, $z) ?></td><td style="<?= $fg_td ?>"><?= fg_h(fg_dw($z['bezahlt'])) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif;

// =====================================================================================================
elseif ($fg_ansicht === 'liste'):
    $start = fg_dv($_GET['start'] ?? '') ?: date('Y.m.d', time() - 100 * 86400);
    $ende  = fg_dv($_GET['ende'] ?? '') ?: fg_heute();
    $in = array_values(array_intersect((array)($_GET['in'] ?? []), ['empf', 'stichw', 'bemerk']));
    if (!isset($_GET['stichwort'])) $in = ['empf', 'bemerk'];
    $alle = freigaben_sieht_alle($fg_user);
    $standard = (!empty($fg_user['is_kasse']) || !empty($fg_user['is_pruefung']) || $fg_kasse) ? 'alle' : 'eigene';   // Kasse/Finanzprüfer starten mit allen
    $nur_eigene = $alle ? (($_GET['filter'] ?? $standard) === 'eigene') : true;
    $f = ['start' => $start, 'ende' => $ende, 'stichwort' => (string)($_GET['stichwort'] ?? ''), 'in' => $in, 'nur_eigene' => $nur_eigene,
          'auch_offene' => !empty($_GET['offene']), 'auf' => (($_GET['order'] ?? '0') === '1')];
    $zeilen = freigaben_liste($pdo, $fg_user, $f);
?>
    <h3 style="margin:0 0 6px 0;">Zahlungen zeigen <small style="font-weight:normal;color:#777;font-size:12px;">(seit 2015, auch Altdaten; ohne Berechtigung „alle“ nur die eigenen Freigaben)</small></h3>
    <form method="GET" action="index.php" style="margin:0 0 4px 0;line-height:1.5;font-size:12px;">
        <input type="hidden" name="tab" value="freigaben"><input type="hidden" name="ansicht" value="liste">
        von <input type="text" name="start" value="<?= fg_h(fg_dw($start)) ?>" size="10" style="width:auto;padding:1px 4px;font-size:12px;"> bis <input type="text" name="ende" value="<?= fg_h(fg_dw($ende)) ?>" size="10" style="width:auto;padding:1px 4px;font-size:12px;">
        – <label style="display:inline;margin:0;font-weight:normal;"><input type="radio" name="order" value="1"<?= $f['auf'] ? ' checked' : '' ?>> aufsteigend</label>
        <label style="display:inline;margin:0;font-weight:normal;"><input type="radio" name="order" value="0"<?= !$f['auf'] ? ' checked' : '' ?>> absteigend</label> &nbsp;|
        Suche: <input type="text" name="stichwort" value="<?= fg_h($f['stichwort']) ?>" size="20" style="width:auto;padding:1px 4px;font-size:12px;"> in
        <label style="display:inline;margin:0;font-weight:normal;"><input type="checkbox" name="in[]" value="empf"<?= in_array('empf', $in, true) ? ' checked' : '' ?>> Empfängern</label>
        <label style="display:inline;margin:0;font-weight:normal;"><input type="checkbox" name="in[]" value="stichw"<?= in_array('stichw', $in, true) ? ' checked' : '' ?>> Stichworten</label>
        <label style="display:inline;margin:0;font-weight:normal;"><input type="checkbox" name="in[]" value="bemerk"<?= in_array('bemerk', $in, true) ? ' checked' : '' ?>> Bemerkungen</label><br>
        <?php if ($alle): ?>Filter: <label style="display:inline;margin:0;font-weight:normal;"><input type="radio" name="filter" value="eigene"<?= $f['nur_eigene'] ? ' checked' : '' ?>> nur meine Freigaben</label>
        <label style="display:inline;margin:0;font-weight:normal;"><input type="radio" name="filter" value="alle"<?= !$f['nur_eigene'] ? ' checked' : '' ?>> alle Freigaben</label> &nbsp;|<?php endif; ?>
        <label style="display:inline;margin:0;font-weight:normal;"><input type="checkbox" name="offene" value="1"<?= $f['auch_offene'] ? ' checked' : '' ?>> auch noch nicht bezahlte Vorgänge</label>
        <button type="submit" class="btn btn-primary" style="font-size:12px;padding:2px 10px;">anzeigen</button>
    </form>
    <?php if (!$zeilen): ?><p style="color:#666;">Keine Datensätze mit diesem Filter gefunden.</p><?php else: ?>
    <p style="font-size:12px;color:#555;margin:2px 0;"><?= count($zeilen) ?> Datensätze<?= count($zeilen) >= 2000 ? ' (Anzeige auf 2000 begrenzt – bitte Zeitraum eingrenzen)' : '' ?></p>
    <?php $kth = 'padding:1px 5px;text-align:left;border-bottom:2px solid #ddd;font-size:12px;position:sticky;top:0;z-index:3;background:#f3f5f7;'; $ktd = 'padding:1px 5px;border-bottom:1px solid #eee;vertical-align:middle;font-size:12px;line-height:1.2;'; ?>
    <table style="width:100%;border-collapse:collapse;"><thead><tr>
        <th style="<?= $kth ?>">Beleg</th><th style="<?= $kth ?>">Empfänger / Stichwort</th><th style="<?= $kth ?>text-align:right;">Betrag €</th>
        <th style="<?= $kth ?>">Bemerkung</th><th style="<?= $kth ?>">Zahlung</th></tr></thead><tbody>
        <?php foreach ($zeilen as $z): ?><tr><?= fg_zeile_kompakt($pdo, $z, $ktd, freigaben_ist_kasse_streng($fg_user)) ?></tr><?php endforeach; ?>
    </tbody></table>
    <?php endif;

// =====================================================================================================
elseif ($fg_ansicht === 'import'):
    $offene = freigaben_import_offene($pdo);
    $cfg = freigaben_config($pdo);
?>
    <h3>Importierte Daten aus der Mitgliederdatenbank</h3>
    <p style="color:#555;font-size:13px;">Die Abrechnungen werden täglich ab 4 Uhr abgerufen (letzter Lauf: <?= $cfg['letzter_import'] !== '' ? fg_h(fg_dw(str_replace('-', '.', $cfg['letzter_import']))) : 'noch nie' ?>).
        Wähle die Vorgänge, die zur Freigabe eingestellt werden sollen. „Erledigt“ markiert doppelte oder bereits bearbeitete Vorgänge, ohne etwas zu löschen.</p>
    <form method="POST" action="?tab=freigaben" style="margin-bottom:16px;" onsubmit="return confirm('Jetzt die Daten der letzten 14 Tage abrufen?');">
        <input type="hidden" name="freigaben_aktion" value="import_holen">
        <button type="submit" class="btn btn-secondary" <?= freigaben_import_moeglich() ? '' : 'disabled title="Schnittstelle nicht eingerichtet (config.php)"' ?>>Daten jetzt abrufen</button>
        <?php if (!freigaben_import_moeglich()): ?><span style="color:#c62828;font-size:13px;">Schnittstelle nicht eingerichtet – siehe docs/FREIGABEN.md.</span><?php endif; ?>
    </form>
    <?php if (!$offene): ?><p style="color:#2e7d32;"><strong>Keine unbearbeiteten Importdaten.</strong></p><?php else: ?>
    <form method="POST" action="?tab=freigaben">
        <input type="hidden" name="freigaben_aktion" value="import_einstellen">
        <table style="width:100%;border-collapse:collapse;"><thead><tr><th style="<?= $fg_th ?>">Vorgang</th><th style="<?= $fg_th ?>">Bankverbindung</th><th style="<?= $fg_th ?>">Aktion</th></tr></thead><tbody>
        <?php foreach ($offene as $k):
            $a = freigaben_iq_auswerten($k, freigaben_iq_posi($pdo, $k['ereignr']));
            $key = fg_ekey($k['ereignr']); $dubl = freigaben_dubletten($pdo, $k, $a['summe']); ?>
            <tr><td style="<?= $fg_td ?>"><small>ENr <?= fg_h($k['ereignr']) ?></small><br><?= freigaben_iq_html($pdo, $k['ereignr']) ?>
                <br><small><?= $a['belege'] === 0 ? 'ohne Belege' : $a['belege'] . ' Beleg' . ($a['belege'] > 1 ? 'e' : '') ?></small></td>
                <td style="<?= $fg_td ?>"><?= fg_h($k['ktoinhab']) ?><br><?= fg_h($k['iban']) ?><br><?= fg_h($k['bic']) ?></td>
                <td style="<?= $fg_td ?>"><label><input type="checkbox" name="ein[<?= $key ?>]" value="1"> zur Freigabe einstellen</label><br>
                    <label><input type="checkbox" name="weg[<?= $key ?>]" value="1"> erledigt (doppelt/bereits bearbeitet)</label></td></tr>
            <?php if ($dubl): ?><tr><td colspan="3" style="<?= $fg_td ?>color:#c62828;">Nachrichtlich: Einen Vorgang mit diesem Betrag (<?= fg_euro($a['summe']) ?> €) und dem Namensende gibt es in letzter Zeit schon – ggf. nur als erledigt markieren:
                <ul style="margin:4px 0;"><?php foreach ($dubl as $d): ?><li><?= fg_h($d['belegnr']) ?> vom <?= fg_h(fg_dw($d['feld2'])) ?>: <?= fg_h($d['betrag']) ?> – <?= fg_h($d['stichwort']) ?></li><?php endforeach; ?></ul></td></tr><?php endif; ?>
        <?php endforeach; ?>
        </tbody></table>
        <p style="text-align:right;"><button type="submit" class="btn btn-primary">fertig</button></p>
    </form>
    <?php endif;

// =====================================================================================================
elseif ($fg_ansicht === 'offene'):
    $offene = freigaben_alle_offenen($pdo);
?>
    <h3>Offene Freigabe-Vorgänge</h3>
    <?php $fg_j = freigaben_config($pdo)['offene_jahre']; ?><p style="color:#888;font-size:12px;margin:0 0 4px;"><?= $fg_j > 0 ? 'Gezeigt werden die Vorgänge der letzten ' . (int)$fg_j . ($fg_j > 1 ? ' Jahre' : ' Jahres') . ' (Einstellung im Admin-Bereich).' : 'Gezeigt werden alle offenen Vorgänge einschließlich Altbestand.' ?></p>
    <p style="color:#555;font-size:13px;">Alle noch nicht bezahlten und nicht stornierten Vorgänge. Liegen alle Freigaben vor, kann die Kasse den Vorgang als bezahlt markieren. Stornieren ist bei vollständiger Freigabe oder bei einer Ablehnung möglich; der Vorgang bleibt in der Datenbank, erscheint aber nicht mehr in den Listen.</p>
    <?php if (!$offene): ?><p style="color:#666;">Keine offenen Vorgänge.</p><?php else: ?>
    <form method="POST" action="?tab=freigaben">
        <input type="hidden" name="freigaben_aktion" value="offene">
        <table style="width:100%;border-collapse:collapse;"><?= fg_kopfzeile($fg_th) ?><thead><tr><th colspan="6" style="<?= $fg_th ?>"></th></tr></thead><tbody>
        <?php foreach ($offene as $z): $s = freigaben_stand($z); $b = $z['belegnr']; ?>
            <tr><?= fg_zeile_start($pdo, $z, $fg_td, true) ?>
                <td style="<?= $fg_td ?>"><?= fg_stimmen($pdo, $z) ?>
                    <?php if ($s['anzahl'] === 0): ?><div style="color:#c62828;font-size:12px;">Noch keine Freigebenden eingetragen.</div><?php endif; ?>
                    <div style="margin-top:6px;font-size:12px;">
                        <label><input type="radio" name="kasse[<?= fg_h($b) ?>]" value=""<?= ($fg_alt_d['kasse'][$b] ?? '') === '' ? ' checked' : '' ?>> keine Aktion</label><br>
                        <?php if ($s['alle_frei']): ?><label><input type="radio" name="kasse[<?= fg_h($b) ?>]" value="bezahlt"<?= ($fg_alt_d['kasse'][$b] ?? '') === 'bezahlt' ? ' checked' : '' ?>> als bezahlt markieren</label><br><?php endif; ?>
                        <?php if (freigaben_ist_leer($z) && (string)$b !== ''): ?><label><input type="radio" name="kasse[<?= fg_h($b) ?>]" value="loeschen"<?= ($fg_alt_d['kasse'][$b] ?? '') === 'loeschen' ? ' checked' : '' ?>> leeren Datensatz löschen</label><br><?php endif; ?>
                        <?php if ($s['alle_frei'] || $s['abgelehnt']): ?><label><input type="radio" name="kasse[<?= fg_h($b) ?>]" value="storno"<?= ($fg_alt_d['kasse'][$b] ?? '') === 'storno' ? ' checked' : '' ?>> Vorgang stornieren</label><br><?php endif; ?>
                        <textarea name="bem[<?= fg_h($b) ?>]" rows="2" cols="28" placeholder="weitere Bemerkung"><?= fg_h($fg_alt_d['bem'][$b] ?? '') ?></textarea></div></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <p style="text-align:right;"><button type="submit" class="btn btn-primary">erledigen</button></p>
    </form>
    <?php if (array_filter($offene, 'freigaben_ist_leer')): ?>
    <form method="POST" action="?tab=freigaben" onsubmit="return confirm('Alle leeren Datensätze (ohne Angaben, Belege und Voten) löschen?');">
        <input type="hidden" name="freigaben_aktion" value="leere_loeschen">
        <button type="submit" class="btn btn-secondary">🗑 Alle leeren Datensätze löschen</button>
    </form>
    <?php endif; ?>
    <?php endif;

// =====================================================================================================
elseif ($fg_ansicht === 'edit'):
    $belegnr = trim((string)($_GET['belegnr'] ?? ''));
    $z = $belegnr !== '' ? freigaben_laden($pdo, $belegnr) : null;
    if (!$z): ?>
        <p>Beleg nicht gefunden. Mit „➕ Neue Freigabe“ legst du einen neuen Datensatz an.</p>
    <?php else:
        $bezahlt = ((string)$z['bezahlt'] !== '');
        $kand = [];
        foreach (get_all_members($pdo) as $m) { if ((int)($m['aktiv'] ?? 0) > 0) $kand[] = $m; }
        usort($kand, function ($x, $y) { return strcasecmp($x['last_name'] . $x['first_name'], $y['last_name'] . $y['first_name']); });
        $nxt = freigaben_naechster_unbearbeiteter($pdo, $belegnr);
        ob_start(); ?>
        <div style="grid-column:1/-1;">
            <?php if ((string)$z['bemerkung'] !== ''): ?><strong>Bisherige Bemerkungen</strong><div style="background:#f6f8fa;padding:8px;border-radius:6px;margin-bottom:6px;"><?= fg_text($z['bemerkung']) ?></div><?php endif; ?>
            <label><strong>Bemerkung</strong> <small style="color:#888;">(optional<?= (string)$z['bemerkung'] !== '' ? ', wird den bisherigen Bemerkungen angehängt' : '' ?>)</small><br>
            <textarea name="bemerkung" rows="3" style="width:100%;max-width:700px;padding:6px;"><?= fg_h($fg_ev('bemerkung', '')) ?></textarea></label>
        </div>
        <?php $fg_bembox = ob_get_clean(); ?>
    <h3>Datensatz <?= fg_h($belegnr) ?> <?= $bezahlt ? '(bezahlt am ' . fg_h(fg_dw($z['bezahlt'])) . ')' : '' ?></h3>
    <?php if ($nxt && freigaben_darf_import($fg_user)): ?><p style="font-size:13px;">Nächster noch nicht bearbeiteter Importvorgang: <a href="?tab=freigaben&amp;ansicht=edit&amp;belegnr=<?= rawurlencode((string)$nxt['belegnr']) ?>"><?= fg_h($nxt['belegnr']) ?> – <?= fg_h($nxt['stichwort']) ?></a></p><?php endif; ?>
    <?php if (function_exists('freigaben_iq_html') && (string)$z['ereignr'] !== '' && strlen((string)$z['ereignr']) > 3): ?><div style="background:#f6f8fa;padding:10px;margin-bottom:12px;border-radius:6px;"><?= freigaben_iq_html($pdo, $z['ereignr']) ?></div><?php endif; ?>
    <form method="POST" action="?tab=freigaben" enctype="multipart/form-data" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:10px;max-width:980px;">
        <input type="hidden" name="freigaben_aktion" value="edit_speichern"><input type="hidden" name="belegnr" value="<?= fg_h($belegnr) ?>">
        <?php if (!$bezahlt): ?>
        <label style="grid-column:1/-1;max-width:700px;">Empfänger / Stichwort<br><input type="text" name="stichwort" maxlength="64" value="<?= fg_h($fg_ev('stichwort', $z['stichwort'])) ?>" style="width:100%;padding:6px;"></label>
        <?= $fg_bembox ?>
        <label>Betrag (Euro)<br><input type="text" name="betrag" value="<?= fg_h($fg_ev('betrag', (string)(fg_betrag($z['betrag']) ?: ''))) ?>" style="width:100%;padding:6px;text-align:right;"></label>
        <label>Termin (TT.MM.JJJJ)<br><input type="text" name="termin" value="<?= fg_h($fg_ev('termin', fg_dw($z['termin']))) ?>" style="width:100%;padding:6px;"></label>
        <label style="align-self:end;"><input type="checkbox" name="skonto" value="J"<?= ($fg_alt_e !== null ? !empty($fg_alt_e['skonto']) : (string)$z['skonto'] !== '') ? ' checked' : '' ?>> Skonto vereinbart</label>
        <div style="grid-column:1/-1;display:flex;gap:16px;align-items:center;flex-wrap:wrap;"><span>Zahlung durch:</span>
            <label style="display:inline-flex;align-items:center;gap:4px;margin:0;font-weight:normal;"><input type="radio" name="wer" value="V"<?= $fg_ev('wer', $z['wer'] ?? 'V') !== 'S' ? ' checked' : '' ?>> Verein</label>
            <label style="display:inline-flex;align-items:center;gap:4px;margin:0;font-weight:normal;"><input type="radio" name="wer" value="S"<?= $fg_ev('wer', $z['wer'] ?? '') === 'S' ? ' checked' : '' ?>> Stiftung</label></div>
        <div style="grid-column:1/-1;max-width:760px;"><strong>Bankdaten</strong> <small style="color:#888;">(optional – für eine spätere SEPA-Überweisung durch das System)</small>
            <label style="display:block;margin:4px 0 0 0;">Zahlungsempfänger<br><input type="text" name="ktoinhab" value="<?= fg_h($fg_ev('ktoinhab', $z['ktoinhab'])) ?>" style="width:100%;padding:6px;"></label>
            <div style="display:flex;gap:10px;margin-top:4px;">
                <label style="flex:2;margin:0;">IBAN<br><input type="text" name="iban" value="<?= fg_h($fg_ev('iban', $z['iban'])) ?>" style="width:100%;padding:6px;"></label>
                <label style="flex:1;margin:0;">BIC (falls nötig)<br><input type="text" name="bic" value="<?= fg_h($fg_ev('bic', $z['bic'])) ?>" style="width:100%;padding:6px;"></label></div>
            <label style="display:block;margin:4px 0 0 0;">Verwendungszweck<br><input type="text" name="zweck" value="<?= fg_h($fg_ev('zweck', $z['zweck'])) ?>" style="width:100%;padding:6px;"></label></div>
        <div style="grid-column:1/-1;"><strong>Freigebende</strong> (bis zu 6)
            <div style="display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:4px;">
            <?php for ($i = 1; $i <= 6; $i++): $fid = (int)$z["f$i"]; ?>
            <div style="min-width:210px;">
                <?php if ($fid > 0): ?><strong><?= fg_h(fg_name($pdo, $fid)) ?></strong> (Votum <?= fg_h($z["vf$i"]) ?>) <label style="display:inline;margin:0;font-weight:normal;"><input type="checkbox" name="loeschenf<?= $i ?>" value="1"<?= !empty($fg_alt_e["loeschenf$i"]) ? ' checked' : '' ?>> entfernen</label>
                <?php else: ?><select name="f<?= $i ?>" style="width:auto;min-width:200px;max-width:260px;padding:4px;font-size:13px;"><option value="0">– keine Person –</option>
                    <?php foreach ($kand as $m): ?><option value="<?= (int)$m['member_id'] ?>"<?= (int)$fg_ev("f$i", 0) === (int)$m['member_id'] ? ' selected' : '' ?>><?= fg_h($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?></select><?php endif; ?>
            </div>
            <?php endfor; ?></div></div>
        <?php else: ?>
        <div style="grid-column:1/-1;"><strong><?= fg_h($z['stichwort']) ?></strong> – <?= fg_euro($z['betrag']) ?> €<br><?= fg_stimmen($pdo, $z) ?><p style="color:#666;font-size:13px;">Bezahlte Vorgänge können nur noch um Belege und Bemerkungen ergänzt werden.</p></div>
        <?= $fg_bembox ?>
        <?php endif; ?>
        <div style="grid-column:1/-1;"><strong>Belege</strong>
            <?php $fg_frei = 0; for ($i = 1; $i <= 4; $i++): $d = (string)$z["scan$i"]; ?>
                <div style="margin:4px 0;"><?php if (strlen($d) > 3): ?><a href="<?= fg_h(fg_scan_link($d)) ?>" target="_blank" rel="noopener"><?= fg_h($d) ?></a>
                    <?php else: $fg_frei++; ?>Beleg hinzufügen: <input type="file" name="scan<?= $i ?>" class="fg-scan"><?php endif; ?></div>
            <?php endfor; ?>
            <?php if ($fg_frei > 0): ?>
            <div id="fg-drop" style="margin:8px 0;padding:16px;max-width:520px;border:2px dashed #9aa5b1;border-radius:8px;background:#f6f8fa;color:#555;text-align:center;font-size:13px;cursor:pointer;"
                 title="Dateien hierher ziehen oder klicken">
                📎 Belege hierher ziehen (oder klicken) – bis zu <?= (int)$fg_frei ?> Datei<?= $fg_frei > 1 ? 'en' : '' ?>
                <div id="fg-drop-liste" style="margin-top:6px;font-size:12px;color:#2e7d32;"></div>
            </div>
            <input type="file" id="fg-drop-wahl" multiple style="display:none;">
            <script>
            (function () {
                var zone = document.getElementById('fg-drop'), wahl = document.getElementById('fg-drop-wahl'), liste = document.getElementById('fg-drop-liste');
                var felder = Array.prototype.slice.call(document.querySelectorAll('input.fg-scan'));
                var erlaubt = <?= json_encode(fg_scan_endungen()) ?>;
                function zeige() {
                    var t = [];
                    felder.forEach(function (f) { if (f.files && f.files.length) t.push('✓ ' + f.files[0].name); });
                    liste.textContent = t.join('   ');
                }
                function schluessel(d) { return d.name + '|' + d.size + '|' + d.lastModified; }
                function verteile(dateien) {
                    var meldung = [], belegt = {};
                    felder.forEach(function (f) { if (f.files && f.files.length) belegt[schluessel(f.files[0])] = true; });
                    Array.prototype.slice.call(dateien).forEach(function (d) {
                        var ext = (d.name.split('.').pop() || '').toLowerCase();
                        if (erlaubt.indexOf(ext) < 0) { meldung.push(d.name + ': Dateityp nicht erlaubt'); return; }
                        if (belegt[schluessel(d)]) return;   // dieselbe Datei nicht doppelt ablegen (z. B. doppelt gemeldetes Drop-Ereignis)
                        var frei = felder.filter(function (f) { return !(f.files && f.files.length); })[0];
                        if (!frei) {
                            var voll = felder.filter(function (f) { return f.files && f.files.length; }).length;
                            meldung.push(d.name + ': nicht abgelegt – alle ' + felder.length + ' freien Belegplätze dieses Vorgangs sind schon belegt (' + voll + ' Datei' + (voll === 1 ? '' : 'en') + ' ausgewählt). Je Vorgang sind höchstens 4 Belege möglich.');
                            return;
                        }
                        var dt = new DataTransfer(); dt.items.add(d); frei.files = dt.files;
                        belegt[schluessel(d)] = true;
                    });
                    zeige();
                    if (meldung.length) alert(meldung.join('\n'));
                }
                ['dragenter', 'dragover'].forEach(function (e) { zone.addEventListener(e, function (ev) { ev.preventDefault(); zone.style.background = '#e3f2fd'; zone.style.borderColor = '#1976d2'; }); });
                ['dragleave', 'drop'].forEach(function (e) { zone.addEventListener(e, function (ev) { ev.preventDefault(); zone.style.background = '#f6f8fa'; zone.style.borderColor = '#9aa5b1'; }); });
                zone.addEventListener('drop', function (ev) { if (ev.dataTransfer && ev.dataTransfer.files.length) verteile(ev.dataTransfer.files); });
                zone.addEventListener('click', function () { wahl.click(); });
                wahl.addEventListener('change', function () { verteile(wahl.files); wahl.value = ''; });
                felder.forEach(function (f) { f.addEventListener('change', zeige); });
            })();
            </script>
            <?php endif; ?>
            <small style="color:#888;">Erlaubt: <?= fg_h(implode(', ', fg_scan_endungen())) ?></small></div>
        <div style="grid-column:1/-1;"><button type="submit" class="btn btn-primary">Speichern</button></div>
    </form>
    <?php if (freigaben_ist_leer($z)): ?>
    <form method="POST" action="?tab=freigaben" style="margin-top:14px;" onsubmit="return confirm('Diesen leeren Datensatz löschen?');">
        <input type="hidden" name="freigaben_aktion" value="loeschen"><input type="hidden" name="belegnr" value="<?= fg_h($belegnr) ?>">
        <button type="submit" class="btn btn-secondary">🗑 Leeren Datensatz löschen</button>
    </form>
    <?php endif; ?>
    <?php endif;
endif; ?>
</div>
