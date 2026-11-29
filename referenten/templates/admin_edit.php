<?php $navAktiv = 'liste'; include __DIR__ . '/header.php'; ?>

<div class="form-main admin-edit">
    <h2>Angebot bearbeiten (Admin)</h2>
    <p class="list-description">
        Referent/in: <strong><?= Security::escape(trim(($referentToEdit['Titel'] ?? '') . ' ' . ($referentToEdit['Vorname'] ?? '') . ' ' . ($referentToEdit['Name'] ?? ''))) ?></strong>
        (MNr <?= Security::escape($vortragToEdit['MNr']) ?>, <?= Security::escape($referentToEdit['eMail'] ?? '') ?>)
    </p>

    <form action="referenten.php" method="post" class="referenten-form">
        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
        <input type="hidden" name="steuer" value="21">
        <input type="hidden" name="ID" value="<?= (int)$vortragToEdit['ID'] ?>">
        <?php $idp = 'ad_'; $a = $vortragToEdit; $aktivBox = true; include __DIR__ . '/_felder_angebot.php'; ?>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            <a href="referenten.php?steuer=4" class="btn btn-secondary">Abbrechen</a>
        </div>
    </form>

    <form action="referenten.php" method="post" class="loeschen-form"
        onsubmit="return confirm('Angebot wirklich endgültig löschen?');">
        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
        <input type="hidden" name="steuer" value="24">
        <input type="hidden" name="ID" value="<?= (int)$vortragToEdit['ID'] ?>">
        <button type="submit" class="btn btn-danger">Angebot löschen</button>
    </form>
</div>

<?php include __DIR__ . '/footer.php'; ?>
