<?php $navAktiv = 'mail'; include __DIR__ . '/header.php'; ?>

<div class="form-main admin-mail">
    <h2>Rundmail an Referenten (Admin)</h2>

    <form method="get" action="referenten.php" class="mail-filter">
        <input type="hidden" name="steuer" value="30">
        <strong>Referenten mit:</strong>
        <label class="inline-check"><input type="checkbox" name="f[]" value="aktiv" <?= in_array('aktiv', $mailFilter, true) ? 'checked' : '' ?>> aktiven</label>
        <label class="inline-check"><input type="checkbox" name="f[]" value="deaktiviert" <?= in_array('deaktiviert', $mailFilter, true) ? 'checked' : '' ?>> deaktivierten</label>
        <label class="inline-check"><input type="checkbox" name="f[]" value="ohne" <?= in_array('ohne', $mailFilter, true) ? 'checked' : '' ?>> ohne</label>
        Vorträgen
        <button type="submit" class="btn btn-small btn-secondary">Anzeigen</button>
    </form>

    <form method="post" action="referenten.php" id="mailForm">
        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
        <input type="hidden" name="steuer" value="31">
        <?php foreach ($mailFilter as $f): ?><input type="hidden" name="f[]" value="<?= Security::escape($f) ?>"><?php endforeach; ?>

        <p class="list-description"><strong id="mailAnzahl"><?= count($mailReferenten) ?></strong> Referenten in der Auswahl.</p>

        <div class="mail-liste">
            <table class="referenten-table kompakt">
                <thead>
                    <tr>
                        <th class="chk"><input type="checkbox" id="alleWaehlen" title="Alle an-/abwählen"></th>
                        <th>Name</th>
                        <th>PLZ Ort</th>
                        <th>E-Mail</th>
                        <th>Angebote</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mailReferenten as $r): ?>
                        <tr>
                            <td class="chk"><input type="checkbox" name="empf[]" value="<?= Security::escape($r['MNr']) ?>" class="empf" <?= $r['eMail'] ? '' : 'disabled' ?>></td>
                            <td><?= Security::escape(trim($r['Titel'] . ' ' . $r['Vorname'] . ' ' . $r['Name'])) ?></td>
                            <td><?= Security::escape(trim($r['PLZ'] . ' ' . $r['Ort'])) ?></td>
                            <td><?= $r['eMail'] ? Security::escape($r['eMail']) : '<em>fehlt</em>' ?></td>
                            <td>
                                <?php foreach ($r['themen'] as $t): ?>
                                    <span class="<?= $t['aktiv'] ? '' : 'inaktiv-text' ?>"><?= Security::escape($t['Thema']) ?></span><br>
                                <?php endforeach; ?>
                                <?php if (!$r['themen']): ?><em>keine</em><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$mailReferenten): ?><tr><td colspan="5">Keine Referenten in dieser Auswahl.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <h3>Nachricht</h3>
        <p class="hinweis-box"><strong>Hinweis:</strong> Betreff und Text sind der <strong>Standardtext aus der Datei <code>config.php</code></strong>
            (<code>REF_MAIL_BETREFF</code> und <code>REF_MAIL_TEXT</code>) und können dort dauerhaft angepasst werden.
            Änderungen hier im Formular gelten nur für diesen einen Versand.</p>
        <div class="form-group full-width">
            <label for="betreff">Betreff</label>
            <input type="text" id="betreff" name="betreff" value="<?= Security::escape($mailBetreff) ?>" required>
        </div>
        <div class="form-group full-width">
            <label for="text">Text <span class="help-text">Platzhalter: {VORNAME}, {NAME}, {THEMEN} (Liste der Angebote), {URL}</span></label>
            <textarea id="text" name="text" rows="14" required><?= Security::escape($mailText) ?></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary" id="mailSenden">Mail an die Ausgewählten senden</button>
            <?php if (in_array('ohne', $mailFilter, true)): ?>
                <button type="submit" name="aktion" value="loeschen" class="btn btn-danger" id="personLoeschen">Ausgewählte Referenten ohne Vorträge löschen</button>
            <?php endif; ?>
            <span class="help-text" id="mailGewaehlt"></span>
        </div>
        <?php if (REF_MAIL_FROM === ''): ?>
            <p class="plz-warning">Absender fehlt: REF_MAIL_FROM in config.php eintragen, sonst ist kein Versand möglich.</p>
        <?php endif; ?>
    </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
