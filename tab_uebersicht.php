<?php
/**
 * tab_uebersicht.php - Übersicht (Landingpage): was ist für mich zu tun, was steht an, meine Links
 * Eingebunden von index.php (?tab=uebersicht, Standardseite). Formulare der Linkliste: uebersicht_post_verarbeiten() in index.php.
 */
require_once __DIR__ . '/uebersicht_helper.php';

$ue_mid = (int)$current_user['member_id'];
$ue_fehler = $ue_post_fehler ?? '';
$ue_csrf = uebersicht_csrf();
$ue_edit = !empty($_GET['edit']);
$ue_aufgaben = uebersicht_aufgaben($pdo, $current_user);
$ue_sitzungen = uebersicht_termine($pdo, $current_user, 3, 'meeting');
$ue_weitere = uebersicht_termine($pdo, $current_user, 5, 'poll');
$ue_abw = uebersicht_abwesenheiten($pdo);
$ue_links = uebersicht_links_holen($pdo, $ue_mid);
$ue_box = 'background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);margin-bottom:18px;';
function ue_ziel($u) { return preg_match('~^https?://~i', $u) ? ' target="kona_link" rel="noopener noreferrer"' : ' target="kona_link"'; }
?>
<h2>🏠 Übersicht</h2>
<?php if ($ue_fehler): ?><p style="color:#c62828;"><?= htmlspecialchars($ue_fehler) ?></p><?php endif; ?>

<div style="<?= $ue_box ?>">
    <?php $ue_mail_an = sv_module_enabled($pdo, 'mail') && sv_tab_erlaubt($pdo, $current_user, 'mail') && darf($current_user, 'mail.lesen') && !empty($current_user['membership_number']); ?>
    <p style="margin:0;line-height:1.6;"><?= uebersicht_satz($ue_aufgaben, (string)($current_user['first_name'] ?? '')) ?></p>
    <?php if ($ue_mail_an): ?><p style="margin:10px 0 0;color:#555;">Schau gern noch kurz unten in deinen Posteingang, ob da noch etwas für dich wichtig sein könnte.</p><?php endif; ?>
</div>

<?php
// ---- Mails (nur wenn Modul an, Recht vorhanden; Filter wie zuletzt im Mail-Tab) ----
$ue_mail_an = sv_module_enabled($pdo, 'mail') && sv_tab_erlaubt($pdo, $current_user, 'mail') && darf($current_user, 'mail.lesen') && !empty($current_user['membership_number']);
if ($ue_mail_an):
    require_once __DIR__ . '/mail_imap.php';
    $ue_mx = max(10, min(100, (int)($_GET['mx'] ?? 10)));
    $ue_mf = $_SESSION['mail_filter'] ?? ['f' => mail_standardfilter($pdo), 'fm' => 'aus', 'u' => false];
    $ue_mliste = null; $ue_mfehler = ''; $ue_ki = null;
    require_once __DIR__ . '/mail_ki.php';
    if (!isset($_SESSION['mail_filter']) && ($ue_g = mail_filter_laden($pdo, (int)$current_user['member_id']))) $ue_mf = ['f' => $ue_g['f'], 'fm' => $ue_g['fm'], 'u' => (bool)$ue_g['u'], 'b' => (bool)$ue_g['b']];   // persönlich gespeicherter Filter
    $ue_ki_modus = mail_ki_modus($pdo, $current_user);
    $ue_ki_ok = $ue_ki_modus !== '' && mail_ki_einwilligung_ok($pdo, (int)$current_user['member_id']);
    $ue_lesen = mail_lesen_ok($pdo, (int)$current_user['member_id']);
    $ue_mpw = !$ue_lesen ? null : (mail_demo_aktiv($pdo) ? (mail_demo_offen() ? 'demo' : null) : mail_pw_holen());
    if ($ue_mpw !== null) {
        [$mh, $mp] = mail_imap_ziel();
        $mc = mail_client($pdo);
        if ($mc->verbinden($mh, $mp) && $mc->anmelden((string)$current_user['membership_number'], $ue_mpw)) {
            if (($ue_mf['fm'] ?? '') === 'nur') $ue_mf['fm'] = 'off';   // „nur diese zeigen“ gibt es nicht mehr
            $mw = $ue_mf['fm'] === 'off' ? [] : array_values(array_filter(array_map('trim', explode(',', (string)$ue_mf['f'])), 'strlen'));
            $ue_gesamt = $mc->inbox_oeffnen();
            if ($ue_ki_ok) $ue_ki = mail_ki_cache_sicht($pdo, $mc, $ue_gesamt, $current_user, $mw, true);   // nur Zwischenspeicher, kein KI-Aufruf
            else $ue_mliste = $mc->letzte($ue_gesamt, $ue_mx, $mw, true, !empty($ue_mf['u']), !empty($ue_mf['b']));
            $mc->schliessen();
        } else { $ue_mfehler = $mc->fehler ?: 'Postfach nicht erreichbar.'; }
    }
?>
<div style="<?= $ue_box ?>">
    <h3 style="margin-top:0;">✉️ Mails <a href="?tab=mail" style="font-size:13px;font-weight:normal;margin-left:10px;">zum Postfach →</a></h3>
    <?php if ($ue_mpw === null): ?>
        <p style="margin:0;color:#555;"><?php if (!$ue_lesen): ?>Damit hier deine Mails erscheinen, musst du im <a href="?tab=mail">Tab Mails</a> einmal dem Abruf zustimmen.<?php else: ?>Das Postfach ist noch nicht geöffnet. <a href="?tab=mail">Passwort eingeben</a>, dann erscheinen hier deine neuesten Mails.<?php endif; ?></p>
    <?php elseif ($ue_mfehler): ?>
        <p style="margin:0;color:#c62828;"><?= htmlspecialchars($ue_mfehler) ?> <a href="?tab=mail">Zum Mail-Tab</a></p>
    <?php elseif ($ue_ki !== null): ?>
        <?php if ($ue_ki['gruppe1']): ?>
        <p style="margin:0 0 6px;color:#555;">Bei diesen Mails wartet vielleicht jemand auf eine Rückmeldung:</p>
        <table style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:13px;overflow-wrap:anywhere;word-break:break-word;"><colgroup><col style="width:28%"><col><col style="width:20%"></colgroup>
        <?php foreach (array_slice($ue_ki['gruppe1'], 0, 10) as $m): ?>
            <tr style="border-top:1px solid #eee;<?= $m['neu'] ? 'font-weight:bold;' : '' ?>">
                <td style="padding:5px;"><?= htmlspecialchars($m['absender']) ?></td>
                <td style="padding:5px;"><?php if (!empty($m['uid'])): ?><a href="?tab=mail&amp;uid=<?= (int)$m['uid'] ?>"><?= htmlspecialchars($m['betreff'] ?: '(ohne Betreff)') ?></a><?php else: ?><?= htmlspecialchars($m['betreff'] ?: '(ohne Betreff)') ?><?php endif; ?><?php if (!empty($m['todo'])): ?> <span style="background:#fff3cd;border:1px solid #f9c01e;border-radius:3px;padding:0 5px;font-size:11px;font-weight:bold;">ToDo</span><?php endif; ?><?php if ($m['kurz'] !== ''): ?><div style="font-weight:normal;color:#666;font-size:12px;"><?= htmlspecialchars($m['kurz']) ?></div><?php endif; ?></td>
                <td style="padding:5px;font-size:12px;font-weight:normal;"><?= htmlspecialchars($m['mail_datum'] ? date('d.m. H:i', strtotime($m['mail_datum'])) : '') ?></td>
            </tr>
        <?php endforeach; ?>
        </table>
        <?php if (count($ue_ki['gruppe1']) > 10): ?><p style="margin:6px 0 0;font-size:13px;color:#555;">und <?= count($ue_ki['gruppe1']) - 10 ?> weitere im Tab Mails.</p><?php endif; ?>
        <?php elseif ($ue_ki['neu'] === 0): ?>
        <p style="margin:0;color:#555;">Im Moment wartet laut Einordnung keine Mail auf eine Rückmeldung.</p>
        <?php endif; ?>
        <?php if ($ue_ki['neu'] > 0): ?>
        <form method="post" action="?tab=mail" style="margin:8px 0 0;"><input type="hidden" name="csrf" value="<?= htmlspecialchars(mail_csrf()) ?>"><input type="hidden" name="aktion" value="ki_ueberblick">
            <span style="font-size:13px;color:#555;"><?= (int)$ue_ki['neu'] ?> neue Mail<?= $ue_ki['neu'] === 1 ? '' : 's' ?> noch nicht eingeordnet.</span>
            <button type="submit" class="btn" style="padding:3px 10px;font-size:13px;margin-left:6px;">Jetzt einordnen</button></form>
        <?php endif; ?>
        <p style="margin:8px 0 0;font-size:12px;color:#777;"><?php if ($ue_ki['info'] > 0): ?><?= (int)$ue_ki['info'] ?> weitere offene Mail<?= $ue_ki['info'] === 1 ? '' : 's' ?> ohne erwartete Reaktion. <?php endif; ?>Die ausführliche Liste steht im <a href="?tab=mail">Tab Mails</a>.<?= $ue_ki_modus === 'demo' ? ' (Demo: Einordnung simuliert.)' : ' Einordnung durch eine KI – bei Wichtigem bitte im Original nachlesen.' ?></p>
    <?php elseif (!$ue_mliste): ?>
        <p style="margin:0;color:#777;">Keine Mails (mit dem aktuellen Filter).</p>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse;table-layout:fixed;font-size:13px;overflow-wrap:anywhere;word-break:break-word;"><colgroup><col style="width:30%"><col><col style="width:22%"></colgroup>
        <?php foreach ($ue_mliste as $m): ?>
            <tr style="border-top:1px solid #eee;<?= $m['gelesen'] ? '' : 'font-weight:bold;' ?>">
                <td title="<?= htmlspecialchars($m['from']) ?>" style="padding:5px;"><?= htmlspecialchars(trim(preg_replace('/\s*<[^>]*>/', '', $m['from'])) ?: $m['from']) ?></td>
                <td style="padding:5px;"><a href="?tab=mail&amp;uid=<?= (int)$m['uid'] ?>"><?= htmlspecialchars($m['subject'] ?: '(ohne Betreff)') ?></a></td>
                <td style="padding:5px;font-size:12px;"><?= htmlspecialchars($m['date'] ? date('d.m. H:i', strtotime($m['date']) ?: 0) : '') ?></td>
            </tr>
        <?php endforeach; ?>
        </table>
        <?php if (count($ue_mliste) >= $ue_mx): ?><p style="margin:8px 0 0;"><a href="?tab=uebersicht&amp;mx=<?= $ue_mx + 10 ?>">10 weitere Mails anzeigen</a></p><?php endif; ?>
        <p style="margin:8px 0 0;font-size:12px;color:#777;">Filter wie im Mail-Tab eingestellt (dort änderbar).<?= $ue_ki_modus !== '' ? ' Im <a href="?tab=mail">Tab Mails</a> lässt sich der KI-Überblick einschalten: dann erscheinen hier nur noch die Mails, bei denen eine Reaktion erwartet wird.' : '' ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>

<div style="display:flex;flex-wrap:wrap;gap:18px;">
    <div style="<?= $ue_box ?>flex:1;min-width:280px;">
        <h3 style="margin-top:0;">In Kürze</h3>
        <?php if (!$ue_sitzungen): ?><p style="color:#777;margin:0;">Keine Sitzung in Sicht.</p><?php endif; ?>
        <?php foreach ($ue_sitzungen as $t): ?>
            <p style="margin:4px 0;">📅 <strong><?= date('d.m. H:i', strtotime($t['zeit'])) ?></strong> <a href="?tab=agenda&amp;meeting_id=<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['titel']) ?></a></p>
        <?php endforeach; ?>
        <?php if ($ue_weitere): ?>
            <h4 style="margin:14px 0 4px;color:#555;">Weitere Termine</h4>
            <?php foreach ($ue_weitere as $t): ?>
                <p style="margin:4px 0;">📆 <strong><?= date('d.m. H:i', strtotime($t['zeit'])) ?></strong> <a href="?tab=termine"><?= htmlspecialchars($t['titel']) ?></a></p>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <?php if (sv_module_enabled($pdo, 'vertretung')): ?>
    <div style="<?= $ue_box ?>flex:1;min-width:280px;">
        <h3 style="margin-top:0;">Abwesenheiten</h3>
        <?php if (!$ue_abw): ?><p style="color:#777;margin:0;">Keine eingetragen.</p><?php endif; ?>
        <?php foreach ($ue_abw as $a):
            $aktuell = strtotime('today') >= strtotime($a['start_date']) && strtotime('today') <= strtotime($a['end_date']); ?>
            <p style="margin:4px 0;<?= $aktuell ? 'color:#d32f2f;' : '' ?>">🏖️ <strong><?= date('d.m.', strtotime($a['start_date'])) ?>–<?= date('d.m.', strtotime($a['end_date'])) ?></strong>
                <?= htmlspecialchars(($a['first_name'] ?? '') . ' ' . mb_substr((string)($a['last_name'] ?? ''), 0, 1) . '.') ?>
                <?php if (!empty($a['substitute_member_id'])): ?> · Vertr.: <?= htmlspecialchars(($a['sub_first_name'] ?? '') . ' ' . mb_substr((string)($a['sub_last_name'] ?? ''), 0, 1) . '.') ?><?php endif; ?></p>
        <?php endforeach; ?>
        <p style="margin:8px 0 0;font-size:13px;"><a href="?tab=vertretung">alle Abwesenheiten →</a></p>
    </div>
    <?php endif; ?>
</div>

<div style="<?= $ue_box ?>">
    <h3 style="margin-top:0;">Meine Links
        <a href="?tab=uebersicht<?= $ue_edit ? '' : '&amp;edit=1' ?>" style="font-size:13px;font-weight:normal;margin-left:10px;"><?= $ue_edit ? 'fertig' : '✏️ bearbeiten' ?></a>
    </h3>
    <?php if (!$ue_links && !$ue_edit): ?><p style="color:#777;margin:0;">Noch keine Links – über „bearbeiten“ kannst du welche anlegen.</p><?php endif; ?>
    <?php if (!$ue_edit): ?>
        <?php $ue_g = null; $ue_open = false; foreach ($ue_links as $l): ?>
            <?php if ($l['gruppe'] !== $ue_g): if ($ue_open) echo '</div>'; $ue_g = $l['gruppe']; if ($ue_g !== ''): ?><div style="margin:10px 0 4px;font-size:12px;color:#777;text-transform:uppercase;letter-spacing:.04em;"><?= htmlspecialchars($ue_g) ?></div><?php endif; ?><div style="display:flex;flex-wrap:wrap;gap:6px;"><?php $ue_open = true; endif; ?>
            <a href="<?= htmlspecialchars($l['url']) ?>"<?= ue_ziel($l['url']) ?> style="display:inline-block;padding:6px 12px;border:1px solid #ddd;border-radius:6px;background:#fafafa;color:#333;text-decoration:none;font-size:13px;white-space:nowrap;"><?= htmlspecialchars($l['titel']) ?></a>
        <?php endforeach; if ($ue_open) echo '</div>'; ?>
        <p style="margin:10px 0 0;font-size:12px;color:#777;">Die Links öffnen sich jeweils im selben, festen Browser-Tab.</p>
    <?php else: ?>
        <?php foreach ($ue_links as $l): ?>
        <form method="post" action="?tab=uebersicht&amp;edit=1" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ue_csrf) ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="edit" value="1">
            <input type="text" name="gruppe" value="<?= htmlspecialchars($l['gruppe']) ?>" maxlength="60" placeholder="Gruppe" style="padding:5px;width:120px;">
            <input type="text" name="titel" value="<?= htmlspecialchars($l['titel']) ?>" maxlength="120" style="padding:5px;width:200px;">
            <input type="text" name="url" value="<?= htmlspecialchars($l['url']) ?>" maxlength="500" style="padding:5px;width:340px;">
            <button name="aktion" value="link_speichern" class="btn btn-primary" style="padding:4px 12px;">Speichern</button>
            <button name="aktion" value="link_loeschen" class="btn" style="padding:4px 12px;" onclick="return confirm('Link löschen?')">Löschen</button>
        </form>
        <?php endforeach; ?>
        <form method="post" action="?tab=uebersicht&amp;edit=1" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:14px;padding-top:10px;border-top:1px solid #eee;">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ue_csrf) ?>"><input type="hidden" name="edit" value="1">
            <input type="text" name="gruppe" placeholder="Gruppe (optional)" maxlength="60" style="padding:5px;width:120px;">
            <input type="text" name="titel" placeholder="Titel" maxlength="120" style="padding:5px;width:200px;">
            <input type="text" name="url" placeholder="https://… oder ?tab=…" maxlength="500" style="padding:5px;width:340px;">
            <button name="aktion" value="link_neu" class="btn btn-primary" style="padding:4px 12px;">Hinzufügen</button>
        </form>
    <?php endif; ?>
</div>
