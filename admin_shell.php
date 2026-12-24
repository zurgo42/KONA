<?php
/**
 * admin_shell.php - Rahmen des Admin-Bereichs: Navigation links, gewählte Seite rechts.
 * Eingebunden für ?tab=admin und ?tab=admin_init (siehe admin_nav.php).
 */
if (!isset($current_user) || !isset($pdo) || empty($current_user['is_admin'])) {
    echo '<div class="error-message">❌ Zugriff verweigert. Du hast keine Admin-Rechte.</div>';
    return;
}
require_once __DIR__ . '/admin_nav.php';
$adm_key = sv_admin_aktuelle_seite();
$adm_s = sv_admin_seite($adm_key);   // [Gruppe, Titel, Quelle, id, Schutz]
?>
<h2>⚙️ Admin-Verwaltung</h2>
<?= sv_admin_css($adm_s[3]) ?>
<div class="adm-wrap">
    <?= sv_admin_nav_html($adm_key) ?>
    <div class="adm-inhalt">
    <?php if (!sv_admin_schutz_ok($adm_s[4])): ?>
        <?= sv_admin_passwort_html($adm_s[4], $adm_key, $init_pw_fehler ?? '') ?>
    <?php else: ?>
        <?php if ($adm_s[4]): ?>
            <p style="font-size:12px;color:#888;margin:0 0 10px;">🔓 „<?= htmlspecialchars(sv_admin_schutz_titel($adm_s[4])) ?>“ ist freigeschaltet (30 Minuten).
                <a href="?tab=admin&amp;reset_init=1">Jetzt sperren</a></p>
        <?php endif; ?>
        <?php include __DIR__ . ($adm_s[2] === 'init' ? '/tab_admin_init.php' : '/tab_admin.php'); ?>
    <?php endif; ?>
    </div>
</div>
