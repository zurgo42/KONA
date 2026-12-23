<?php
/**
 * tab_msuchen.php - "M suchen": Mitgliedersuche im LDAP (Modul 'msuchen')
 * Eingebunden von index.php (?tab=msuchen). Suche nach Name, Vorname, E-Mail-Adresse oder Mitgliedsnummer,
 * genau oder als Teilstring; jeder Treffer verlinkt auf die Mitgliederverwaltung (LDAP-Attribut x-de-mensa-url).
 */
require_once __DIR__ . '/ldap_functions.php';

$ms_ok = defined('LDAP_ENABLED') && LDAP_ENABLED && darf($current_user, 'mitglied.suchen');
$ms_q = trim((string)($_GET['q'] ?? ''));
$ms_modus = (($_GET['modus'] ?? 'genau') === 'teil') ? 'teil' : 'genau';
$ms_admin = $ms_ok && darf($current_user, 'mitglied.suchen_ohne_anb');   // Admin und Assistenz
$ms_wer = (string)($_GET['wer'] ?? 'mitglieder');
if (!in_array($ms_wer, ['mitglieder', 'alle', 'ohne_anb'], true) || ($ms_wer === 'ohne_anb' && !$ms_admin)) $ms_wer = 'mitglieder';   // Gruppe „auch ohne ANB“ nur mit Recht
$ms_nur = ($ms_wer !== 'alle');   // Vorgabe: nur Mitglieder
// Admin/Assistenz: „Mitglieder“ = alle Mitglieder (auch ohne ANB-Zustimmung), Sonderliste = nur die ohne ANB-Zustimmung;
// alle anderen sehen nur Mitglieder mit ANB-Zustimmung
$ms_bereich = $ms_wer === 'ohne_anb' ? 'ohne_anb' : ($ms_admin ? 'alle' : 'anb');
$ms_erg = null;
if ($ms_ok && $ms_q !== '') {
    $ms_erg = ldap_member_search($ms_q, $ms_modus, 50, $ms_nur, $ms_bereich);
}

/** Nur http(s)-Adressen werden verlinkt */
function ms_url_ok($u) { return (bool)preg_match('~^https?://~i', (string)$u); }
?>
<h2>🔎 M suchen</h2>
<?php if (!$ms_ok): ?>
    <p style="color:#c62828;">Die Mitgliedersuche ist nicht eingerichtet (LDAP) oder für dich nicht freigeschaltet.</p>
<?php else: ?>
<div style="background:white;padding:20px;border-radius:8px;margin-bottom:30px;box-shadow:0 2px 4px rgba(0,0,0,0.1);">
    <form method="GET" action="" style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
        <input type="hidden" name="tab" value="msuchen">
        <label style="margin:0;font-weight:normal;flex:1;min-width:260px;"><strong>Name, Vorname, E-Mail-Adresse oder Mitgliedsnummer</strong><br>
            <input type="text" name="q" value="<?= htmlspecialchars($ms_q, ENT_QUOTES, 'UTF-8') ?>" minlength="2" required autofocus style="width:100%;padding:8px;"
                   placeholder="z. B. Meier, Hans Meier, hans@example.com oder 0495018"></label>
        <fieldset style="border:0;margin:0;padding:0;font-size:14px;">
            <label style="display:block;margin:0;font-weight:normal;"><input type="radio" name="modus" value="genau"<?= $ms_modus === 'genau' ? ' checked' : '' ?>> genau (ganzes Feld)</label>
            <label style="display:block;margin:0;font-weight:normal;"><input type="radio" name="modus" value="teil"<?= $ms_modus === 'teil' ? ' checked' : '' ?>> enthält (Teilstring)</label>
        </fieldset>
        <fieldset style="border:0;margin:0;padding:0;font-size:14px;">
            <label style="display:block;margin:0;font-weight:normal;"><input type="radio" name="wer" value="mitglieder"<?= $ms_wer === 'mitglieder' ? ' checked' : '' ?>> <?= $ms_admin ? 'alle Mitglieder (auch ohne ANB-Zustimmung)' : 'nur Mitglieder' ?></label>
            <label style="display:block;margin:0;font-weight:normal;"><input type="radio" name="wer" value="alle"<?= $ms_wer === 'alle' ? ' checked' : '' ?>> alle Einträge</label>
            <?php if ($ms_admin): ?><label style="display:block;margin:0;font-weight:normal;"><input type="radio" name="wer" value="ohne_anb"<?= $ms_wer === 'ohne_anb' ? ' checked' : '' ?>> nur Mitglieder ohne ANB-Zustimmung</label><?php endif; ?>
        </fieldset>
        <button type="submit" class="btn btn-primary" style="padding:8px 18px;">Suchen</button>
    </form>
    <p style="color:#666;font-size:13px;margin:10px 0 0;">Mehrere Wörter („Hans Meier“) müssen alle zutreffen, jeweils in Name, Vorname, E-Mail-Adresse oder Mitgliedsnummer.</p>

<?php if ($ms_erg !== null): ?>
    <?php if (isset($ms_erg['error'])): ?>
        <p style="color:#c62828;margin-top:16px;">⚠️ <?= htmlspecialchars($ms_erg['error'], ENT_QUOTES, 'UTF-8') ?></p>
    <?php elseif (!$ms_erg['treffer']): ?>
        <p style="margin-top:16px;color:#555;">Keine Treffer.<?= $ms_modus === 'genau' ? ' Mit „enthält (Teilstring)“ wird breiter gesucht.' : '' ?><?= $ms_wer === 'mitglieder' ? ' Mit „alle Einträge“ werden auch Nicht-Mitglieder durchsucht.' : '' ?></p>
    <?php else: ?>
        <p style="margin-top:16px;color:#555;"><?= count($ms_erg['treffer']) ?> Treffer<?= $ms_erg['mehr'] ? ' (es gibt weitere – bitte die Suche eingrenzen)' : '' ?>:</p>
        <style>
        @media (max-width: 760px) {
            .ms-tab, .ms-tab tbody, .ms-tab tr, .ms-tab td { display: block; width: 100% !important; box-sizing: border-box; }
            .ms-tab thead { display: none; }
            .ms-tab tr { border: 1px solid #ddd; border-radius: 6px; margin: 0 0 10px; padding: 4px 8px; background: #fff; }
            .ms-tab td { border: 0 !important; padding: 3px 0 !important; font-size: 13px; overflow-wrap: anywhere; }
            .ms-tab td::before { content: attr(data-label) ": "; font-weight: 600; color: #777; font-size: 12px; }
            .ms-tab td:first-child { font-weight: 600; font-size: 14px; }
            .ms-tab td:first-child::before { content: none; }
        }
        </style>
        <table class="ms-tab" style="width:100%;border-collapse:collapse;">
            <thead><tr>
                <th style="padding:6px;text-align:left;border-bottom:2px solid #ddd;font-size:13px;">Name</th>
                <th style="padding:6px;text-align:left;border-bottom:2px solid #ddd;font-size:13px;">MNr</th>
                <th style="padding:6px;text-align:left;border-bottom:2px solid #ddd;font-size:13px;">E-Mail</th>
                <th style="padding:6px;text-align:left;border-bottom:2px solid #ddd;font-size:13px;">Mitgliederverwaltung</th>
            </tr></thead>
            <tbody>
            <?php foreach ($ms_erg['treffer'] as $t): $nm = trim($t['vorname'] . ' ' . $t['name']); ?>
                <tr>
                    <td data-label="Name" style="padding:6px;border-bottom:1px solid #eee;"><?= htmlspecialchars($nm, ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="MNr" style="padding:6px;border-bottom:1px solid #eee;"><?= htmlspecialchars($t['mnr'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="E-Mail" style="padding:6px;border-bottom:1px solid #eee;"><?= htmlspecialchars($t['email'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td data-label="Mitgliederverwaltung" style="padding:6px;border-bottom:1px solid #eee;">
                        <?php if (ms_url_ok($t['url'])): ?>
                            <a href="<?= htmlspecialchars($t['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">↗ <?= htmlspecialchars($nm !== '' ? $nm : $t['mnr'], ENT_QUOTES, 'UTF-8') ?> öffnen</a>
                        <?php else: ?><span style="color:#999;">kein Link hinterlegt</span><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php endif; ?>
