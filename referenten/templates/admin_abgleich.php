<?php $navAktiv = 'abgleich'; include __DIR__ . '/header.php'; ?>

<div class="form-main admin-mail">
    <h2>Mitgliederabgleich (Admin)</h2>
    <p class="list-description">Vergleicht alle Referenten mit dem Mitglieder-LDAP (Gruppenmitgliedschaft wie in KONA) und zeigt, wer dort nicht (mehr) gefunden wird.</p>

    <?php if ($abgleichFehler !== ''): ?>
        <p class="plz-warning"><?= Security::escape($abgleichFehler) ?></p>
    <?php else: ?>
        <p class="list-description"><strong><?= count($nichtMitglieder) ?></strong> von <?= (int)$personenGesamt ?> Referenten sind im LDAP nicht als Mitglied zu finden.</p>

        <?php if ($nichtMitglieder): ?>
        <form method="post" action="referenten.php" id="abgleichForm">
            <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
            <input type="hidden" name="steuer" value="41">
            <div class="mail-liste">
                <table class="referenten-table kompakt">
                    <thead>
                        <tr>
                            <th class="chk"><input type="checkbox" id="alleWaehlen" title="Alle an-/abwählen"></th>
                            <th>MNr</th><th>Name</th><th>PLZ Ort</th><th>E-Mail</th><th>Angebote (aktiv)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($nichtMitglieder as $p): ?>
                            <tr>
                                <td class="chk"><input type="checkbox" name="empf[]" value="<?= Security::escape($p['MNr']) ?>" class="empf"></td>
                                <td><?= Security::escape($p['MNr']) ?></td>
                                <td><?= Security::escape(trim($p['Titel'] . ' ' . $p['Vorname'] . ' ' . $p['Name'])) ?></td>
                                <td><?= Security::escape(trim($p['PLZ'] . ' ' . $p['Ort'])) ?></td>
                                <td><?= Security::escape($p['eMail']) ?></td>
                                <td><?= (int)$p['n_angebote'] ?> (<?= (int)$p['n_aktiv'] ?>)</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-actions">
                <button type="submit" name="aktion" value="deaktivieren" class="btn btn-secondary"
                    data-confirm="Alle Angebote der ausgewählten Personen deaktivieren?">Angebote der Ausgewählten deaktivieren</button>
                <button type="submit" name="aktion" value="loeschen" class="btn btn-danger"
                    data-confirm="Die ausgewählten Personen samt ALLEN Angeboten endgültig löschen?">Ausgewählte samt Angeboten löschen</button>
                <span class="help-text" id="mailGewaehlt"></span>
            </div>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/footer.php'; ?>
