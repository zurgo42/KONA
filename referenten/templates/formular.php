<?php $navAktiv = 'eingabe'; include __DIR__ . '/header.php'; ?>

<div class="form-container">
    <div class="form-sidebar">
        <h2>Vorträge und Diskussionen ...</h2>
        <p>... sind eine Bereicherung des regionalen/lokalen Mensa-Lebens.</p>

        <div class="info-box">
            <p>Die Referentenliste (derzeit <strong><?= (int)$anzaktive ?></strong> Einträge):</p>
            <a href="referenten.php?steuer=4" class="btn btn-primary">Zur Referentenliste</a>
        </div>

        <div class="info-text">
            <p>Es gibt viele Mensa-Mitglieder mit hochinteressanten Berufen, Hobbys und speziellen Fertigkeiten und Kenntnissen. Gehörst du auch dazu und hättest Lust, andere Ms daran teilhaben zu lassen?</p>

            <p>Mit dem Formular kannst du dich als Referent eintragen und später jederzeit deine Angebote verändern, erweitern oder auch deaktivieren.</p>

            <p>Die Liste ist vereinsintern - nur Mensa-Mitglieder können sie abrufen und dich hier als Referenten finden.</p>

            <p><strong>Hinweis:</strong> Kommerzielle Angebote, Versuche zur Akquisition von Neukunden und dergleichen gehören bitte nicht in diese Liste.</p>

            <p>Für M2M-Vorträge sind übrigens keine Honorare vorgesehen. Wenn du eine längere Anreise hast, kannst du mit dem Einladenden sprechen, ob es für einen Zuschuss zu den Reisekosten ein Budget gibt.</p>
        </div>
    </div>

    <div class="form-main">
        <?php if (!$hatDaten): ?>
            <!-- Erstes Mal: persönliche Daten und erstes Angebot in einem Formular -->
            <h2>Referentenformular</h2>
            <form action="referenten.php" method="post" class="referenten-form">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="steuer" value="11">

                <fieldset class="form-section">
                    <legend>Deine Daten</legend>
                    <?php $idp = 'n_'; include __DIR__ . '/_felder_person.php'; ?>
                </fieldset>

                <fieldset class="form-section">
                    <legend>Neues Angebot</legend>
                    <?php $idp = 'n_'; $a = []; $aktivBox = false; include __DIR__ . '/_felder_angebot.php'; ?>
                </fieldset>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">In die Liste eintragen</button>
                </div>
            </form>
        <?php else: ?>
            <h2>Deine Angebote</h2>

            <?php foreach ($meineVortraege as $vortrag):
                $vid = (int)$vortrag['ID']; ?>
                <details class="akkordeon" <?= $offeneId === $vid ? 'open' : '' ?>>
                    <summary>
                        <span class="akk-titel"><?= Security::escape($vortrag['Thema']) ?></span>
                        <?php if (!$vortrag['aktiv']): ?><span class="badge badge-inactive">deaktiviert</span><?php endif; ?>
                        <a href="#" class="info-link" data-id="<?= $vid ?>" data-mnr="<?= Security::escape($mNr) ?>">Details</a>
                    </summary>
                    <form action="referenten.php" method="post" class="referenten-form akk-body">
                        <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                        <input type="hidden" name="steuer" value="15">
                        <input type="hidden" name="ID" value="<?= $vid ?>">
                        <?php $idp = 'a' . $vid . '_'; $a = $vortrag; $aktivBox = true; include __DIR__ . '/_felder_angebot.php'; ?>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Änderungen speichern</button>
                        </div>
                    </form>
                </details>
            <?php endforeach; ?>

            <details class="akkordeon" <?= empty($meineVortraege) ? 'open' : '' ?>>
                <summary><span class="akk-titel">+ Neues Angebot hinzufügen</span></summary>
                <form action="referenten.php" method="post" class="referenten-form akk-body">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <input type="hidden" name="steuer" value="11">
                    <?php $idp = 'neu_'; $a = []; $aktivBox = false; include __DIR__ . '/_felder_angebot.php'; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">In die Liste eintragen</button>
                    </div>
                </form>
            </details>

            <details class="akkordeon" <?= $offenerBereich === 'daten' ? 'open' : '' ?>>
                <summary><span class="akk-titel">Deine Daten</span></summary>
                <form action="referenten.php" method="post" class="referenten-form akk-body">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <input type="hidden" name="steuer" value="16">
                    <?php $idp = 'p_'; include __DIR__ . '/_felder_person.php'; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Daten speichern</button>
                    </div>
                </form>
            </details>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
