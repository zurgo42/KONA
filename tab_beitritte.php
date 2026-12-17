<?php
/**
 * tab_beitritte.php - Beitritte spezieller Mitglieder (Wiederaufnahme, Transfer, Gastmitgliedschaft)
 * Eingebunden von index.php (?tab=beitritte). Formulare werden von process_beitritte.php verarbeitet.
 */
require_once __DIR__ . '/beitritte_helper.php';
beitritte_tabellen_sicherstellen($pdo);

$bt_typen = beitritte_typen();
$bt_sieht_laufende = beitritte_darf_laufende_sehen($pdo, $current_user);
$bt_darf_eintragen = beitritte_darf_eintragen($pdo, $current_user);
$bt_ist_verwaltung = beitritte_ist_verwaltung($pdo, $current_user);
$bt_keine = beitritte_kein_beitritt($pdo, $current_user);
$bt_darf_einspruch = beitritte_darf_einspruch($current_user);
$bt_config = beitritte_config($pdo);

$bt_flash = $_SESSION['beitritte_flash'] ?? null;
unset($_SESSION['beitritte_flash']);

if (!function_exists('bt_h')) {
    function bt_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
    function bt_datum($d) { return $d ? date('d.m.Y', strtotime($d)) : ''; }
}
$bt_th = 'padding:8px;text-align:left;border-bottom:2px solid #ddd;';
$bt_td = 'padding:8px;border-bottom:1px solid #eee;vertical-align:top;';
?>
<h2>🤝 Beitritte spezieller Mitglieder</h2>

<?php if ($bt_flash && $bt_flash[1] !== ''): ?>
    <div class="<?= $bt_flash[0] === 'ok' ? 'message' : 'error-message' ?>"><?= $bt_flash[0] === 'ok' ? '✅ ' : '⚠️ ' ?><?= bt_h($bt_flash[1]) ?></div>
<?php endif; ?>

<?php if ($bt_sieht_laufende): ?>
<?php $laufende = beitritte_laufende($pdo); ?>
<div style="background:white;padding:20px;border-radius:8px;margin-bottom:30px;box-shadow:0 2px 4px rgba(0,0,0,0.1);overflow-x:auto;">
    <h3>Laufende Vorgänge</h3>
    <p style="color:#555;font-size:13px;">
        Wiederaufnahmen, Transfers und Gastmitgliedschaften brauchen eine gesonderte Entscheidung des Vorstands.
        Vorstand und GF können bis zum Ende der Reaktionsfrist (<?= (int)$bt_config['frist_tage'] ?> Tage) Einspruch erheben.
        Ein Einspruch löst eine Vorstandsentscheidung aus. Ohne Einspruch ist die Aufnahme nach Fristablauf frei.
    </p>

    <?php if (!$laufende): ?>
        <p style="color:#666;">Keine laufenden Vorgänge.</p>
    <?php else: ?>
    <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <thead>
            <tr>
                <th style="<?= $bt_th ?>">Vorname, Name, PLZ, Ort</th>
                <th style="<?= $bt_th ?>">MNr / nationaler Verein</th>
                <th style="<?= $bt_th ?>">war Mitglied von–bis</th>
                <th style="<?= $bt_th ?>">begehrt zum</th>
                <th style="<?= $bt_th ?>">Erkenntnisse, die der Aufnahme entgegenstehen könnten</th>
                <th style="<?= $bt_th ?>">Zahlungsrückstände</th>
                <th style="<?= $bt_th ?>">Einspruch bis / Aufnahme</th>
            </tr>
        </thead>
        <tbody>
        <?php $letzter_typ = null; foreach ($laufende as $r):
            $status = beitritte_status($r);
            if ($r['typ'] !== $letzter_typ): $letzter_typ = $r['typ']; ?>
            <tr><td colspan="7" style="padding:10px 8px 4px;font-weight:bold;background:#f4f6f8;"><?= bt_h($bt_typen[$r['typ']][0] ?? $r['typ']) ?></td></tr>
            <?php endif;
            if ($status === 'einspruch')      { $stil = 'background:#8b0000;color:#fff;'; $text = 'Einspruch durch ' . $r['einspruch_name']; }
            elseif ($status === 'beschluss')  { $stil = 'background:#ffeb3b;color:#333;'; $text = 'Beitritt gemäß Beschluss ' . $r['ergebnis_text'] . ' – Aufnahme möglich'; }
            elseif ($status === 'frei')       { $stil = 'background:#ffeb3b;color:#333;'; $text = 'Aufnahme möglich'; }
            else                              { $stil = 'background:#ffb74d;color:#333;'; $text = 'Einspruch bis ' . bt_datum($r['einspruch_bis']); }
        ?>
            <tr>
                <td style="<?= $bt_td ?>"><strong><?= bt_h($r['vorname'] . ' ' . $r['name']) ?></strong><br><small><?= bt_h(trim($r['plz'] . ' ' . $r['ort'])) ?></small></td>
                <td style="<?= $bt_td ?>"><?= bt_h($r['mnr_verein']) ?></td>
                <td style="<?= $bt_td ?>"><?= bt_h(trim(($r['mitglied_von'] ?: '') . ' – ' . ($r['mitglied_bis'] ?: ''), ' –')) ?></td>
                <td style="<?= $bt_td ?>"><?= bt_h(bt_datum($r['gewuenscht_zum'])) ?></td>
                <td style="<?= $bt_td ?>"><?= nl2br(bt_h($r['erkenntnisse'])) ?></td>
                <td style="<?= $bt_td ?>"><?= nl2br(bt_h($r['rueckstaende'])) ?></td>
                <td style="<?= $bt_td ?><?= $stil ?>">
                    <strong><?= bt_h($text) ?></strong>
                    <?php if ($status === 'einspruch' && !empty($r['antrnr'])): ?>
                        <br><small>Antrag <?= bt_h($r['antrnr']) ?></small>
                    <?php endif; ?>
                    <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;">
                    <?php if ($status === 'offen' && $bt_darf_einspruch): ?>
                        <form method="POST" action="?tab=beitritte" style="margin:0;"
                              onsubmit="return confirm('Einspruch gegen die Aufnahme von <?= bt_h(addslashes($r['vorname'] . ' ' . $r['name'])) ?> erheben? Das löst eine Vorstandsentscheidung aus.');">
                            <input type="hidden" name="beitritte_aktion" value="einspruch">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="btn btn-danger" style="font-size:12px;padding:4px 10px;">Einspruch</button>
                        </form>
                    <?php endif; ?>
                    <?php if (in_array($status, ['frei', 'beschluss'], true) && $bt_darf_eintragen): ?>
                        <form method="POST" action="?tab=beitritte" style="margin:0;">
                            <input type="hidden" name="beitritte_aktion" value="aufnahme">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="btn btn-primary" style="font-size:12px;padding:4px 10px;">Aufnahme erfolgt</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($bt_darf_eintragen && in_array($status, ['offen', 'frei'], true)): ?>
                        <form method="POST" action="?tab=beitritte" style="margin:0;"
                              onsubmit="return confirm('Eintrag wirklich löschen?');">
                            <input type="hidden" name="beitritte_aktion" value="loeschen">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button type="submit" class="btn btn-secondary" style="font-size:12px;padding:4px 10px;">Löschen</button>
                        </form>
                    <?php endif; ?>
                    </div>
                    <?php if ($status === 'einspruch' && $bt_darf_eintragen): ?>
                    <details style="margin-top:6px;">
                        <summary style="cursor:pointer;font-size:12px;">Ergebnis eintragen</summary>
                        <form method="POST" action="?tab=beitritte" style="margin-top:8px;display:grid;gap:6px;min-width:260px;background:#fff;color:#333;padding:8px;border-radius:4px;"
                              onsubmit="return confirm('Ergebnis eintragen? Das lässt sich hier nicht mehr ändern.');">
                            <input type="hidden" name="beitritte_aktion" value="ergebnis">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <select name="ergebnis" required>
                                <option value="">bitte wählen</option>
                                <option value="kein_beitritt">Kein Beitritt</option>
                                <option value="beitritt">Beitritt gemäß Beschluss</option>
                            </select>
                            <input type="text" name="beschluss" maxlength="60" placeholder="Beschlussnummer, z. B. VS26120101 (bei Beitritt)">
                            <button type="submit" class="btn btn-primary" style="font-size:12px;padding:4px 10px;">Eintragen</button>
                        </form>
                    </details>
                    <?php endif; ?>
                    <?php if ($bt_darf_eintragen && in_array($status, ['offen', 'frei'], true)): ?>
                    <details style="margin-top:6px;">
                        <summary style="cursor:pointer;font-size:12px;">Bearbeiten</summary>
                        <form method="POST" action="?tab=beitritte" style="margin-top:8px;display:grid;gap:6px;min-width:260px;background:#fff;color:#333;padding:8px;border-radius:4px;">
                            <input type="hidden" name="beitritte_aktion" value="aendern">
                            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <select name="typ" required>
                                <?php foreach ($bt_typen as $tk => $tv): ?><option value="<?= bt_h($tk) ?>"<?= $tk === $r['typ'] ? ' selected' : '' ?>><?= bt_h($tv[0]) ?></option><?php endforeach; ?>
                            </select>
                            <input type="text" name="vorname" required maxlength="100" placeholder="Vorname" value="<?= bt_h($r['vorname']) ?>">
                            <input type="text" name="name" required maxlength="100" placeholder="Name" value="<?= bt_h($r['name']) ?>">
                            <input type="text" name="plz" maxlength="10" placeholder="PLZ" value="<?= bt_h($r['plz']) ?>">
                            <input type="text" name="ort" maxlength="100" placeholder="Ort" value="<?= bt_h($r['ort']) ?>">
                            <input type="text" name="mnr_verein" maxlength="100" placeholder="MNr / Verein" value="<?= bt_h($r['mnr_verein']) ?>">
                            <input type="number" name="mitglied_von" min="1900" max="2200" placeholder="Mitglied von" value="<?= bt_h($r['mitglied_von']) ?>">
                            <input type="number" name="mitglied_bis" min="1900" max="2200" placeholder="Mitglied bis" value="<?= bt_h($r['mitglied_bis']) ?>">
                            <input type="date" name="gewuenscht_zum" required value="<?= bt_h($r['gewuenscht_zum']) ?>">
                            <textarea name="erkenntnisse" rows="3" placeholder="Erkenntnisse"><?= bt_h($r['erkenntnisse']) ?></textarea>
                            <textarea name="rueckstaende" rows="2" placeholder="Zahlungsrückstände"><?= bt_h($r['rueckstaende']) ?></textarea>
                            <button type="submit" class="btn btn-primary" style="font-size:12px;padding:4px 10px;">Speichern</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <?php if ($bt_darf_eintragen): ?>
    <details style="margin-top:20px;">
        <summary style="cursor:pointer;color:#0066cc;font-weight:600;">➕ Beitrittswunsch eintragen</summary>
        <form method="POST" action="?tab=beitritte" style="margin-top:12px;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;max-width:900px;">
            <input type="hidden" name="beitritte_aktion" value="eintragen">
            <label>Art<br>
                <select name="typ" required style="width:100%;padding:6px;">
                    <option value="">bitte wählen</option>
                    <?php foreach ($bt_typen as $tk => $tv): ?><option value="<?= bt_h($tk) ?>"><?= bt_h($tv[0]) ?></option><?php endforeach; ?>
                </select></label>
            <label>Vorname<br><input type="text" name="vorname" required maxlength="100" style="width:100%;padding:6px;"></label>
            <label>Name<br><input type="text" name="name" required maxlength="100" style="width:100%;padding:6px;"></label>
            <label>PLZ<br><input type="text" name="plz" maxlength="10" style="width:100%;padding:6px;"></label>
            <label>Ort<br><input type="text" name="ort" maxlength="100" style="width:100%;padding:6px;"></label>
            <label>MNr bzw. nationaler Verein<br><input type="text" name="mnr_verein" maxlength="100" style="width:100%;padding:6px;"></label>
            <label>war Mitglied von (Jahr)<br><input type="number" name="mitglied_von" min="1900" max="2200" style="width:100%;padding:6px;"></label>
            <label>war Mitglied bis (Jahr)<br><input type="number" name="mitglied_bis" min="1900" max="2200" style="width:100%;padding:6px;"></label>
            <label>begehrt zum<br><input type="date" name="gewuenscht_zum" required style="width:100%;padding:6px;"></label>
            <label style="grid-column:1/-1;">Erkenntnisse, die der Aufnahme entgegenstehen könnten<br>
                <textarea name="erkenntnisse" rows="3" style="width:100%;padding:6px;"></textarea></label>
            <label style="grid-column:1/-1;">Zahlungsrückstände<br>
                <textarea name="rueckstaende" rows="2" style="width:100%;padding:6px;"></textarea></label>
            <div style="grid-column:1/-1;">
                <button type="submit" class="btn btn-primary">Eintragen (Frist <?= (int)$bt_config['frist_tage'] ?> Tage)</button>
            </div>
        </form>
    </details>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (beitritte_darf_tab_sehen($current_user, $pdo)): $erfolgte = beitritte_erfolgte($pdo); ?>
<div style="background:white;padding:20px;border-radius:8px;margin-bottom:30px;box-shadow:0 2px 4px rgba(0,0,0,0.1);overflow-x:auto;">
    <h3>Erfolgte Aufnahmen der letzten 10 Wochen</h3>
    <?php if (!$erfolgte && !$bt_keine): ?>
        <p style="color:#666;">Keine Aufnahmen in den letzten 10 Wochen.</p>
    <?php else: ?>
    <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <thead>
            <tr>
                <th style="<?= $bt_th ?>">Vorname, Name, PLZ, Ort</th>
                <th style="<?= $bt_th ?>">MNr / nationaler Verein</th>
                <th style="<?= $bt_th ?>">Art, ab</th>
            </tr>
        </thead>
        <tbody>
        <?php
        // Aufnahmen und "Kein Beitritt" gemeinsam: erst nach Art (Wiederaufnahme, Transfer, Gast), innerhalb der Art nach PLZ
        $bt_unten = [];
        foreach ($erfolgte as $r) { $r['_kein'] = false; $bt_unten[] = $r; }
        foreach ($bt_keine as $r)  { $r['_kein'] = true;  $bt_unten[] = $r; }
        $bt_ord = array_flip(array_keys($bt_typen));
        usort($bt_unten, function ($x, $y) use ($bt_ord) {
            $c = ($bt_ord[$x['typ']] ?? 99) <=> ($bt_ord[$y['typ']] ?? 99);
            if ($c) return $c;
            $c = strcmp((string)$x['plz'], (string)$y['plz']);
            return $c ?: strcmp($x['name'] . $x['vorname'], $y['name'] . $y['vorname']);
        });
        $letzter_typ = null;
        foreach ($bt_unten as $r):
            if ($r['typ'] !== $letzter_typ): $letzter_typ = $r['typ']; ?>
            <tr><td colspan="3" style="padding:10px 8px 4px;font-weight:bold;background:#f4f6f8;"><?= bt_h($bt_typen[$r['typ']][0] ?? $r['typ']) ?></td></tr>
            <?php endif; ?>
            <tr>
                <td style="<?= $bt_td ?>"><strong><?= bt_h($r['vorname'] . ' ' . $r['name']) ?></strong><br><small><?= bt_h(trim($r['plz'] . ' ' . $r['ort'])) ?></small></td>
                <td style="<?= $bt_td ?>"><?= bt_h($r['mnr_verein']) ?></td>
                <?php if ($r['_kein']): ?>
                <td style="<?= $bt_td ?>"><strong>Kein Beitritt</strong> (<?= bt_h(bt_datum($r['ergebnis_am'])) ?>)</td>
                <?php else: ?>
                <td style="<?= $bt_td ?>"><?= bt_h(($bt_typen[$r['typ']][0] ?? $r['typ']) . ' ab ' . bt_datum($r['aufgenommen_am'])) ?></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
<?php endif; ?>
