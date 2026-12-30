<?php
/**
 * tab_mail.php - "Mails": die letzten Mails des persönlichen Mensa-Postfachs (Modul 'mail')
 * Eingebunden von index.php (?tab=mail). IMAP über mail_imap.php. Das Postfach-Passwort wird einmal pro Sitzung
 * abgefragt. Das Passwort liegt nur verschlüsselt (AES-256-GCM) in Session und Datenbank; der Schlüssel steht allein im Cookie kona_mk.
 */
require_once __DIR__ . '/mail_imap.php';
require_once __DIR__ . '/mail_ki.php';

$ml_mnr = (string)($current_user['membership_number'] ?? '');
$ml_csrf = mail_csrf();
$ml_fehler = $mail_post_fehler ?? '';   // aus index.php (Formulare werden vor der Ausgabe verarbeitet)
$ml_ok = $ml_mnr !== '' && darf($current_user, 'mail.lesen');

$ml_demo = mail_demo_aktiv($pdo);
$ml_lesen_ok = $ml_ok && mail_lesen_ok($pdo, (int)($current_user['member_id'] ?? 0));   // ohne Zustimmung zum Abruf wird nichts abgerufen
$ml_pw = $ml_lesen_ok ? ($ml_demo ? (mail_demo_offen() ? 'demo' : null) : mail_pw_holen()) : null;
$ml_fmid = (int)($current_user['member_id'] ?? 0);
if (!empty($_GET['fr'])) mail_filter_loeschen($pdo, $ml_fmid);   // "Standardfilter": persönlichen Filter verwerfen
elseif (!isset($_GET['f']) && ($ml_gesp = mail_filter_laden($pdo, $ml_fmid))) {   // ohne Angabe in der Adresse: zuletzt mit "Filtern" gespeicherten Filter verwenden
    $_GET['f'] = $ml_gesp['f']; $_GET['fm'] = $ml_gesp['fm'];
    if ($ml_gesp['u']) $_GET['u'] = '1';
    if ($ml_gesp['b']) $_GET['b'] = '1';
    if (!isset($_GET['x'])) $_GET['x'] = $ml_gesp['x'];
}
$ml_x = max(5, min(100, (int)($_GET['x'] ?? 20)));
$ml_uid = (int)($_GET['uid'] ?? 0);
// Filter nach Absender und Betreff: Vorgabe blendet Mailinglisten und Fehlermeldungen aus (leeres Feld = kein Filter)
$ml_filter = isset($_GET['f']) ? trim(preg_replace('/\s*[\r\n]+\s*/', ', ', (string)$_GET['f'])) : mail_standardfilter($pdo);
$ml_fm = (string)($_GET['fm'] ?? 'aus'); if ($ml_fm === 'nur') $ml_fm = 'off';   // frühere Einstellung „nur diese zeigen“ gibt es nicht mehr
if (!in_array($ml_fm, ['aus', 'off'], true)) $ml_fm = 'aus';   // aus = ausblenden (Vorgabe), off = Filter aus
$ml_ausblenden = true;
$ml_ungelesen = !empty($_GET['u']);
$ml_unbeantwortet = !empty($_GET['b']);
if (!empty($_GET['fs'])) mail_filter_speichern($pdo, $ml_fmid, $ml_filter, $ml_fm, $ml_ungelesen, $ml_unbeantwortet, $ml_x);   // Klick auf "Filtern": dauerhaft merken
$ml_woerter = $ml_fm === 'off' ? [] : array_values(array_filter(array_map('trim', explode(',', $ml_filter)), 'strlen'));
$_SESSION['mail_filter'] = ['f' => $ml_filter, 'fm' => $ml_fm, 'u' => $ml_ungelesen, 'b' => $ml_unbeantwortet];   // Filter der Mails auf der Übersichtsseite übernehmen
$ml_fq = '&f=' . rawurlencode($ml_filter) . '&fm=' . $ml_fm . ($ml_ungelesen ? '&u=1' : '') . ($ml_unbeantwortet ? '&b=1' : '');   // Filter in Links mitführen
$ml_flash = $_SESSION['mail_flash'] ?? null; unset($_SESSION['mail_flash']);
$ml_entwurf = $_SESSION['mail_entwurf'] ?? null; unset($_SESSION['mail_entwurf']);
$ml_schreib_ok = mail_schreib_ok($pdo, $ml_fmid);
$ml_loeschen = mail_darf_loeschen($pdo, $current_user);
$ml_senden = mail_darf_senden($pdo, $current_user);
$ml_antwort = !empty($_GET['antwort']) && $ml_senden;
$ml_zurueck = '?tab=mail&x=' . $ml_x . $ml_fq;   // Rücksprung nach Aktionen (Filter bleibt)
$ml_liste = null; $ml_mail = null; $ml_ki = null; $ml_ki_meldung = ''; $ml_ki_sort = false;
$ml_ki_modus = mail_ki_modus($pdo, $current_user);
$ml_ki_einw = false;   // true: Einwilligungsseite zeigen
$ml_akt = (string)($_POST['aktion'] ?? ''); $ml_woerter_akt = false;
if ($ml_ki_modus !== '' && ($ml_akt === 'ki_woerter' || $ml_akt === 'ki_woerter_std') && hash_equals($ml_csrf, (string)($_POST['csrf'] ?? ''))) {   // Stichwörter ändern: auch ohne Postfach-Passwort und ohne Einwilligung
    $ml_mid = (int)$current_user['member_id'];
    if ($ml_akt === 'ki_woerter') { mail_ki_sperre_eigen_speichern($pdo, $ml_mid, (string)($_POST['woerter'] ?? '')); $ml_ki_meldung = 'Deine Stichwörter sind gespeichert; bereits gesperrte Mails werden neu geprüft.'; }
    else { mail_ki_sperre_eigen_loeschen($pdo, $ml_mid); $ml_ki_meldung = 'Es gilt wieder die Standardliste.'; }
    $ml_woerter_akt = true;
}
if ($ml_pw !== null) {
    [$h, $p] = mail_imap_ziel();
    $c = mail_client($pdo);
    $ml_verbunden = $c->verbinden($h, $p);
    if ($ml_verbunden && $c->anmelden($ml_mnr, $ml_pw)) {
        $n = $c->inbox_oeffnen();
        if ($ml_uid > 0) {
            $roh = $c->roh($ml_uid);
            if ($roh !== null) $ml_mail = mail_lesen($roh); else $ml_fehler = 'Mail nicht gefunden.';
        } else {
            $ml_liste = $c->letzte($n, $ml_x, $ml_woerter, $ml_ausblenden, $ml_ungelesen, $ml_unbeantwortet);
            // KI-Überblick (nur auf Klick, POST mit CSRF-Token): Haken übernehmen und/oder Überblick (neu) erstellen
            if ($ml_woerter_akt) $ml_akt = (isset($ml_mid) && mail_ki_einwilligung_ok($pdo, $ml_mid)) ? 'ki_ueberblick' : '';   // nach Änderung der Stichwörter den Überblick neu zeigen
            if ($ml_ki_modus !== '' && hash_equals($ml_csrf, (string)($_POST['csrf'] ?? ''))) {
                $ml_mid = (int)$current_user['member_id'];
                if ($ml_akt === 'ki_zustimmen' && !empty($_POST['einwilligung'])) { mail_ki_woerter_uebernehmen($pdo, $ml_mid, (string)($_POST['woerter'] ?? '')); mail_ki_einwilligung_geben($pdo, $ml_mid, $ml_ki_modus); $ml_akt = 'ki_ueberblick'; }
                if ($ml_akt === 'ki_widerruf') {
                    mail_ki_einwilligung_widerrufen($pdo, $ml_mid, !empty($_POST['loeschen']));
                    $ml_ki_meldung = 'Die Einwilligung ist widerrufen' . (!empty($_POST['loeschen']) ? ' und die gespeicherten Kurzfassungen sind gelöscht.' : '.');
                } elseif (in_array($ml_akt, ['ki_ueberblick', 'ki_uebernehmen', 'ki_zustimmen'], true)) {
                    if (!mail_ki_einwilligung_ok($pdo, $ml_mid)) {
                        $ml_ki_einw = true;
                    } else {
                        if ($ml_akt === 'ki_uebernehmen') $ml_ki_meldung = mail_ki_aktion($pdo, $current_user, $_POST);
                        $ml_ki_sort = !empty($_POST['sortieren']);
                        $ml_ki = mail_ki_ueberblick($pdo, $c, $current_user, $ml_woerter, $ml_ausblenden, $ml_ki_modus, $ml_ki_sort);
                    }
                }
            }
        }
        $c->schliessen();
    } else {
        $ml_fehler = $c->fehler ?: 'Postfach nicht erreichbar.';
        if ($ml_verbunden) { mail_pw_vergessen(); $ml_pw = null; }   // nur wenn der Server das Passwort ablehnt (z.B. geändert): neu abfragen; bei Verbindungsproblemen bleibt es erhalten
    }
}
?>
<h2>✉️ Mails</h2>
<?php if (!$ml_ok): ?>
    <p style="color:#c62828;">Für dich ist kein Postfachzugriff freigeschaltet.</p>
<?php else: ?>
<?php if ($ml_fehler): ?><p style="color:#c62828;"><?= htmlspecialchars($ml_fehler) ?></p><?php endif; ?>
<?php if ($ml_flash): ?><p style="background:<?= $ml_flash[0] ? '#e8f5e9;border-left:4px solid #2e7d32' : '#ffebee;border-left:4px solid #c62828' ?>;padding:8px 12px;font-size:13px;"><?= htmlspecialchars($ml_flash[1]) ?></p><?php endif; ?>

<?php ob_start(); ?>
<div style="max-width:760px;">
        <details style="margin:0 0 12px;font-size:14px;">
            <summary style="cursor:pointer;color:#1565c0;font-weight:bold;">Filter: Mails ausblenden</summary>
            <form method="get" style="margin:6px 0 0;font-size:13px;">
                <input type="hidden" name="tab" value="mail"><input type="hidden" name="fs" value="1">
                <div style="margin-bottom:4px;">Mails <u>ausblenden</u>, deren Absender oder Betreff eines dieser Wörter enthält (z. B. Rundmails, Newsletter, Ankündigungen; mehrere mit Komma). Das betrifft nur die Mailliste und den Überblick, nicht die Stichwörter für die KI.</div>
                <textarea name="f" rows="2" style="width:100%;box-sizing:border-box;padding:4px 6px;font:inherit;"><?= htmlspecialchars($ml_filter) ?></textarea>
                <select name="fm" style="width:auto;padding:3px;"><option value="aus"<?= $ml_fm === 'aus' ? ' selected' : '' ?>>→ ausblenden</option><option value="off"<?= $ml_fm === 'off' ? ' selected' : '' ?>>→ Filter aus</option></select>
                <button type="submit" class="btn" style="padding:4px 12px;width:auto;">Speichern</button>
            </form>
        </details>
        <?php if ($ml_ki_modus !== '') {
            echo mail_ki_woerter_html($ml_csrf, $ml_fq, false);
            if ($ml_ki_meldung !== '') echo '<p style="background:#e8f5e9;border-left:4px solid #2e7d32;padding:8px 12px;font-size:13px;">' . htmlspecialchars($ml_ki_meldung) . '</p>';
        } ?>
</div>
<?php $ml_akk_html = ob_get_clean(); ?>
<?php if ($ml_lesen_ok): ?>
    <details<?= $ml_pw === null ? ' open' : '' ?> style="margin:0 0 10px;font-size:14px;">
        <summary style="cursor:pointer;color:#1565c0;font-weight:bold;">Meine Einwilligungen zum Postfach</summary>
        <div style="background:white;padding:10px 16px;border-radius:6px;max-width:760px;margin-top:6px;box-shadow:0 2px 4px rgba(0,0,0,0.1);"><?= mail_zust_html($pdo, $current_user, $ml_csrf, $ml_zurueck, false) ?></div>
    </details>
<?php endif; ?>
<?php if (!$ml_lesen_ok): ?>
    <div style="background:white;border-left:4px solid #f9a825;padding:16px 20px;border-radius:8px;max-width:760px;box-shadow:0 2px 4px rgba(0,0,0,0.1);">
        <strong>Bevor du dein Postfach in KONA nutzt</strong>
        <p style="font-size:14px;margin:6px 0;">Bitte entscheide, was KONA mit deinem Postfach tun darf. Ohne die erste Zustimmung bleibt das Postfach gesperrt.</p>
        <?= mail_zust_html($pdo, $current_user, $ml_csrf, '?tab=mail', true) ?>
    </div>
    <div style="margin-top:12px;"><?= $ml_akk_html ?></div>
<?php elseif ($ml_pw === null): ?>
    <?= $ml_akk_html ?>
    <div style="background:white;padding:20px;border-radius:8px;max-width:520px;box-shadow:0 2px 4px rgba(0,0,0,0.1);">
        <p>Gib einmal pro Sitzung das Passwort deines Mensa-Postfachs (<?= htmlspecialchars($ml_mnr) ?>) ein. Es wird nirgends im Klartext gespeichert: verschlüsselt in deiner Anmeldesitzung, der Schlüssel nur in deinem Browser (bis zu <?= (int)round(mail_pw_cookie_dauer() / 86400) ?> Tage; „Postfach sperren“ löscht beides sofort).<?= $ml_demo ? ' <strong>Demo:</strong> Das Passwort ist vorbelegt – ein Klick auf „Postfach öffnen“ genügt.' : '' ?></p>
        <form method="post" action="?tab=mail" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>">
            <input type="hidden" name="aktion" value="anmelden">
            <input type="password" name="mailpw" required placeholder="Passwort" value="<?= $ml_demo ? 'demo-passwort' : '' ?>" style="padding:8px;width:240px;">
            <button type="submit" class="btn btn-primary" style="padding:8px 18px;">Postfach öffnen</button>
        </form>
    </div>
<?php elseif ($ml_mail !== null): ?>
    <p><a href="?tab=mail&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>">← zurück zur Liste</a></p>
    <div style="background:white;padding:20px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.1);">
        <h3 style="margin-top:0;"><?= htmlspecialchars($ml_mail['subject'] ?: '(ohne Betreff)') ?></h3>
        <p style="color:#555;font-size:14px;">Von: <?= htmlspecialchars($ml_mail['from']) ?><br>An: <?= htmlspecialchars($ml_mail['to']) ?><br>Datum: <?= htmlspecialchars($ml_mail['date']) ?></p>
        <?php if ($ml_mail['anhang']): ?><p style="font-size:13px;">📎 Anhänge: <?= htmlspecialchars(implode(', ', $ml_mail['anhang'])) ?> (nicht abrufbar, bitte im Mailprogramm öffnen)</p><?php endif; ?>
        <div style="white-space:pre-wrap;word-wrap:break-word;border-top:1px solid #eee;padding-top:12px;"><?= htmlspecialchars($ml_mail['text'] !== '' ? $ml_mail['text'] : '(kein Textinhalt)') ?></div>
        <?php if ($ml_senden || $ml_loeschen): ?>
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;border-top:1px solid #eee;padding-top:10px;">
            <?php if ($ml_senden && !$ml_antwort): ?><a class="btn" style="padding:6px 14px;text-decoration:none;" href="?tab=mail&amp;uid=<?= $ml_uid ?>&amp;antwort=1&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>">↩ Antworten</a><?php endif; ?>
            <?php if ($ml_loeschen): ?>
            <form method="post" action="?tab=mail" style="margin:0;" onsubmit="return confirm('Diese Mail in den Papierkorb verschieben?');">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>"><input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="uid" value="<?= $ml_uid ?>"><input type="hidden" name="zurueck" value="<?= htmlspecialchars($ml_zurueck) ?>">
                <button type="submit" class="btn secondary" style="padding:6px 14px;">🗑 In den Papierkorb</button></form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($ml_antwort):
            $ml_eigene = strtolower(mail_absender_adresse($current_user));
            $ml_an_vor = mail_adressen($ml_mail['replyto'] !== '' ? $ml_mail['replyto'] : $ml_mail['from']);
            $ml_cc_vor = [];
            // Cc der Originalmail wird immer übernommen; "allen antworten" nimmt zusätzlich die weiteren Empfänger (An)
            foreach (mail_adressen(($_GET['antwort'] ?? '') === 'alle' ? $ml_mail['to'] . ', ' . $ml_mail['cc'] : $ml_mail['cc']) as $a) if (strtolower($a) !== $ml_eigene && !in_array($a, $ml_an_vor, true)) $ml_cc_vor[] = $a;
            $ml_betr = preg_match('/^(re|aw)\s*:/i', $ml_mail['subject']) ? $ml_mail['subject'] : 'Re: ' . $ml_mail['subject'];
            $ml_text_vor = "\n\n" . mail_zitat($ml_mail);
            if ($ml_entwurf && (int)$ml_entwurf['uid'] === $ml_uid) { $ml_an_vor = [$ml_entwurf['an']]; $ml_cc_vor = [$ml_entwurf['cc']]; $ml_betr = $ml_entwurf['betreff']; $ml_text_vor = $ml_entwurf['text']; }
        ?>
        <form method="post" action="?tab=mail" style="margin-top:14px;border-top:1px solid #eee;padding-top:10px;" onsubmit="return confirm('Antwort jetzt senden?');">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>"><input type="hidden" name="aktion" value="senden"><input type="hidden" name="uid" value="<?= $ml_uid ?>"><input type="hidden" name="zurueck" value="<?= htmlspecialchars($ml_zurueck) ?>">
            <strong>↩ Antwort schreiben</strong>
            <p style="font-size:12px;color:#777;margin:2px 0 8px;">Absender: <?= htmlspecialchars(mail_absender_name($current_user)) ?> &lt;<?= htmlspecialchars(mail_absender_adresse($current_user)) ?>&gt; (die in KONA hinterlegte Adresse, nicht änderbar) ·
                <a href="?tab=mail&amp;uid=<?= $ml_uid ?>&amp;antwort=alle&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>">allen antworten</a> (Cc der Mail wird immer übernommen)</p>
            <label style="font-weight:normal;font-size:13px;">An <input type="text" name="an" value="<?= htmlspecialchars(implode(', ', $ml_an_vor)) ?>" required style="width:100%;"></label>
            <label style="font-weight:normal;font-size:13px;">Kopie (Cc) <input type="text" name="cc" value="<?= htmlspecialchars(implode(', ', $ml_cc_vor)) ?>" style="width:100%;"></label>
            <label style="font-weight:normal;font-size:13px;">Betreff <input type="text" name="betreff" value="<?= htmlspecialchars($ml_betr) ?>" style="width:100%;"></label>
            <textarea name="text" rows="14" required style="width:100%;font-family:inherit;font-size:14px;"><?= htmlspecialchars($ml_text_vor) ?></textarea>
            <p style="margin:6px 0 0;"><button type="submit" class="btn btn-primary" style="padding:6px 16px;">Senden</button>
                <a href="?tab=mail&amp;uid=<?= $ml_uid ?>&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>" style="margin-left:10px;">abbrechen</a></p>
        </form>
        <?php endif; ?>
    </div>
<?php elseif ($ml_liste !== null): ?>
    <?php if ($ml_demo): ?><p style="background:#e3f2fd;border-left:4px solid #1976d2;padding:4px 12px;margin:0 0 6px;font-size:13px;">Demo-Postfach: Beispielmails, kein echter Mailserver.</p><?php endif; ?>
    <details style="margin:0 0 8px;font-size:13px;color:#555;">
        <summary style="cursor:pointer;">Hinweis zur Anzeige (Klartext, Anhänge, „gelesen“)</summary>
        <p style="background:#fff8e1;border-left:4px solid #f9c01e;padding:6px 12px;margin:4px 0 0;">
            Mails werden hier nur als reiner Text angezeigt. HTML-Mails werden vereinfacht (Skripte, Bilder und Formatierungen entfallen, Links sind nicht klickbar),
            Anhänge werden nur genannt und lassen sich hier nicht öffnen – dafür bitte das Mailprogramm nutzen.
            Als gelesen gilt nur, was im Mailprogramm geöffnet wurde – das Öffnen hier in KONA markiert eine Mail nicht als gelesen.
        </p>
    </details>
    <style>@media (min-width:700px){textarea.ml-filter{height:2.2em;min-height:0;resize:none;overflow:hidden;white-space:nowrap}}</style>
    <form method="get" style="margin:0 0 8px;display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;font-size:13px;">
        <input type="hidden" name="tab" value="mail">
        <input type="hidden" name="fs" value="1">
        <label style="display:flex;flex-direction:column;align-items:stretch;gap:3px;margin:0;font-weight:normal;flex:1 1 100%;min-width:0;"><span><strong>Filter:</strong> Mails <u>ausblenden</u>, deren Absender oder Betreff eines dieser Wörter enthält (z. B. Rundmails, Newsletter, Ankündigungen; mehrere mit Komma). Das betrifft nur diese Liste und den Überblick, nicht die Stichwörter für die KI.</span>
            <textarea name="f" class="ml-filter" rows="2" placeholder="mehrere mit Komma" style="width:100%;max-width:100%;box-sizing:border-box;padding:4px 6px;margin:0;resize:vertical;font:inherit;"><?= htmlspecialchars($ml_filter) ?></textarea></label>
        <label style="display:flex;align-items:center;gap:4px;margin:0;font-weight:normal;">Letzte <select name="x" onchange="this.form.submit()" style="width:auto;padding:3px;margin:0;"><?php foreach ([10, 20, 50, 100] as $o): ?><option value="<?= $o ?>"<?= $o === $ml_x ? ' selected' : '' ?>><?= $o ?></option><?php endforeach; ?></select> Mails</label>
        <select name="fm" style="width:auto;padding:3px;margin:0;"><option value="aus"<?= $ml_fm === 'aus' ? ' selected' : '' ?>>→ ausblenden</option><option value="off"<?= $ml_fm === 'off' ? ' selected' : '' ?>>→ Filter aus</option></select>
        <label style="display:flex;align-items:center;gap:4px;margin:0;font-weight:normal;"><input type="checkbox" name="u" value="1" style="width:auto;margin:0;"<?= $ml_ungelesen ? ' checked' : '' ?>> nur ungelesene</label>
        <label style="display:flex;align-items:center;gap:4px;margin:0;font-weight:normal;"><input type="checkbox" name="b" value="1" style="width:auto;margin:0;"<?= $ml_unbeantwortet ? ' checked' : '' ?>> nur unbeantwortete</label>
        <button type="submit" class="btn" style="padding:4px 12px;width:auto;">Filtern</button>
        <a href="?tab=mail&amp;x=<?= $ml_x ?>&amp;fr=1" title="persönlichen Filter verwerfen">Standardfilter</a>
        <a href="?tab=mail&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>">🔄 aktualisieren</a>
    </form>
    <?php if ($ml_ki_modus === '' && !empty($current_user['is_admin'])): ?>
    <p style="font-size:12px;color:#888;margin:0 0 8px;">Nur für Admins sichtbar – KI-Überblick nicht verfügbar: <?= htmlspecialchars(mail_ki_grund($pdo, $current_user)) ?></p>
    <?php endif; ?>
    <?php if ($ml_ki_modus !== ''): ?>
    <form method="post" action="?tab=mail<?= htmlspecialchars($ml_fq) ?>" style="margin-bottom:12px;">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>">
        <input type="hidden" name="aktion" value="ki_ueberblick">
        <button type="submit" class="btn" style="padding:6px 14px;">✨ Überblick: ungelesene und noch nicht beantwortete Mails</button>
        <span style="font-size:12px;color:#666;margin-left:8px;"><?= $ml_ki_modus === 'demo' ? 'Demo: Einordnung simuliert, ohne KI-Dienst' : 'nur auf Klick; bereits Ausgewertetes wird nicht erneut an den KI-Dienst gesendet' ?></span>
    </form>
    <?php if (!$ml_ki_einw) echo mail_ki_woerter_html($ml_csrf, $ml_fq, !mail_ki_einwilligung_ok($pdo, (int)$current_user['member_id']));
          if ($ml_ki_einw) echo mail_ki_einwilligung_html($ml_csrf, $ml_ki_modus, $ml_fq);
          elseif ($ml_ki !== null) echo mail_ki_html($ml_ki, $ml_csrf, $ml_ki_modus, $ml_fq, $ml_ki_sort, $ml_ki_meldung);
          elseif ($ml_ki_meldung !== '') echo '<p style="background:#e8f5e9;border-left:4px solid #2e7d32;padding:8px 12px;font-size:13px;">' . htmlspecialchars($ml_ki_meldung) . '</p>'; ?>
    <?php endif; ?>
    <?php if ($ml_loeschen): ?><form method="post" action="?tab=mail" id="ml-loeschform" onsubmit="return confirm('Die angehakten Mails in den Papierkorb verschieben?');">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>"><input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="zurueck" value="<?= htmlspecialchars($ml_zurueck) ?>"><?php endif; ?>
    <table style="width:100%;border-collapse:collapse;background:white;table-layout:fixed;font-size:13px;overflow-wrap:anywhere;word-break:break-word;"><colgroup><?php if ($ml_loeschen): ?><col style="width:30px"><?php endif; ?><col style="width:30%"><col><col style="width:22%"></colgroup>
        <tr style="text-align:left;background:#f4f4f4;"><?php if ($ml_loeschen): ?><th style="padding:6px;"></th><?php endif; ?><th style="padding:6px;">Von</th><th style="padding:6px;">Betreff</th><th style="padding:6px;">Datum</th></tr>
        <?php foreach ($ml_liste as $m): ?>
        <tr style="border-top:1px solid #eee;<?= $m['gelesen'] ? '' : 'font-weight:bold;' ?>">
            <?php if ($ml_loeschen): ?><td style="padding:6px;"><input type="checkbox" name="uids[]" value="<?= (int)$m['uid'] ?>" style="width:auto;margin:0;" aria-label="Mail auswählen"></td><?php endif; ?>
            <td title="<?= htmlspecialchars($m['from']) ?>" style="padding:6px;"><?= htmlspecialchars(trim(preg_replace('/\s*<[^>]*>/', '', $m['from'])) ?: $m['from']) ?></td>
            <td style="padding:6px;"><a href="?tab=mail&amp;uid=<?= (int)$m['uid'] ?>&amp;x=<?= $ml_x . htmlspecialchars($ml_fq) ?>"><?= htmlspecialchars($m['subject'] ?: '(ohne Betreff)') ?></a><?= !empty($m['beantwortet']) ? ' <span title="beantwortet" style="color:#2e7d32;font-weight:normal;">↩</span>' : '' ?></td>
            <td style="padding:6px;font-size:12px;"><?= htmlspecialchars($m['date'] ? date('d.m.Y H:i', strtotime($m['date']) ?: 0) : '') ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php if ($ml_loeschen): ?><p style="margin:8px 0 0;"><button type="submit" class="btn secondary" style="padding:4px 12px;font-size:13px;">🗑 Angehakte Mails in den Papierkorb</button></p></form><?php endif; ?>
<?php endif; ?>

<?php if ($ml_pw !== null): ?>
    <form method="post" action="?tab=mail" style="margin-top:16px;">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars($ml_csrf) ?>">
        <input type="hidden" name="aktion" value="sperren">
        <button type="submit" class="btn" style="font-size:13px;">🔒 Postfach sperren (Passwort vergessen)</button>
    </form>
<?php endif; ?>
<?php endif; ?>
