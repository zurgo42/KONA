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
$ue_termine = uebersicht_termine($pdo, $current_user);
$ue_abw = uebersicht_abwesenheiten($pdo);
$ue_links = uebersicht_links_holen($pdo, $ue_mid);
$ue_box = 'background:white;padding:16px 20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);margin-bottom:18px;';
function ue_ziel($u) { return preg_match('~^https?://~i', $u) ? ' target="kona_link" rel="noopener noreferrer"' : ' target="kona_link"'; }
?>
<h2>🏠 Übersicht</h2>
<?php if ($ue_fehler): ?><p style="color:#c62828;"><?= htmlspecialchars($ue_fehler) ?></p><?php endif; ?>

<div style="<?= $ue_box ?>">
    <h3 style="margin-top:0;">Für dich zu tun</h3>
    <?php if (!$ue_aufgaben): ?>
        <p style="color:#2e7d32;margin:0;">✔ Im Moment ist nichts offen.</p>
    <?php else: ?>
        <ul style="list-style:none;margin:0;padding:0;">
        <?php foreach ($ue_aufgaben as [$icon, $text, $link]): ?>
            <li style="padding:6px 0;border-bottom:1px solid #f0f0f0;">
                <a href="<?= htmlspecialchars($link) ?>" style="display:inline-block;background:#f9c01e;color:#000;padding:5px 12px;border-radius:4px;text-decoration:none;font-weight:600;"><?= $icon ?> <?= htmlspecialchars($text) ?> →</a>
            </li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php /* MAILS_PLATZHALTER */ ?>

<div style="display:flex;flex-wrap:wrap;gap:18px;">
    <div style="<?= $ue_box ?>flex:1;min-width:280px;">
        <h3 style="margin-top:0;">In Kürze</h3>
        <?php if (!$ue_termine): ?><p style="color:#777;margin:0;">Keine Termine in Sicht.</p><?php endif; ?>
        <?php foreach ($ue_termine as $t): ?>
            <p style="margin:4px 0;">
                <?= $t['typ'] === 'meeting' ? '📅' : '📆' ?> <strong><?= date('d.m. H:i', strtotime($t['zeit'])) ?></strong>
                <?php if ($t['typ'] === 'meeting'): ?><a href="?tab=agenda&amp;meeting_id=<?= (int)$t['id'] ?>"><?= htmlspecialchars($t['titel']) ?></a>
                <?php else: ?><a href="?tab=termine"><?= htmlspecialchars($t['titel']) ?></a><?php endif; ?>
            </p>
        <?php endforeach; ?>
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
        <?php foreach ($ue_links as $l): ?>
            <p style="margin:4px 0;">🔗 <a href="<?= htmlspecialchars($l['url']) ?>"<?= ue_ziel($l['url']) ?>><?= htmlspecialchars($l['titel']) ?></a></p>
        <?php endforeach; ?>
        <p style="margin:10px 0 0;font-size:12px;color:#777;">Die Links öffnen sich jeweils im selben, festen Browser-Tab.</p>
    <?php else: ?>
        <?php foreach ($ue_links as $l): ?>
        <form method="post" action="?tab=uebersicht&amp;edit=1" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ue_csrf) ?>"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="edit" value="1">
            <input type="text" name="titel" value="<?= htmlspecialchars($l['titel']) ?>" maxlength="120" style="padding:5px;width:200px;">
            <input type="text" name="url" value="<?= htmlspecialchars($l['url']) ?>" maxlength="500" style="padding:5px;width:340px;">
            <button name="aktion" value="link_speichern" class="btn btn-primary" style="padding:4px 12px;">Speichern</button>
            <button name="aktion" value="link_loeschen" class="btn" style="padding:4px 12px;" onclick="return confirm('Link löschen?')">Löschen</button>
        </form>
        <?php endforeach; ?>
        <form method="post" action="?tab=uebersicht&amp;edit=1" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:14px;padding-top:10px;border-top:1px solid #eee;">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ue_csrf) ?>"><input type="hidden" name="edit" value="1">
            <input type="text" name="titel" placeholder="Titel" maxlength="120" style="padding:5px;width:200px;">
            <input type="text" name="url" placeholder="https://… oder ?tab=…" maxlength="500" style="padding:5px;width:340px;">
            <button name="aktion" value="link_neu" class="btn btn-primary" style="padding:4px 12px;">Hinzufügen</button>
        </form>
    <?php endif; ?>
</div>
