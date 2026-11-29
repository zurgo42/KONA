<?php $navAktiv = 'liste'; include __DIR__ . '/header.php'; ?>
<?php
$zeigeEntf = !empty($entfernungen);
$csrf = Security::escape($csrfToken);
?>

<?php include __DIR__ . '/_intro.php'; ?>

<div class="list-container">
    <div class="list-header">
        <h2>MinD-Referentenliste</h2>
        <p class="list-description">
            <strong><?= count($vortraege) ?></strong> Vortragsthemen von Mitgliedern, die für Vorträge/Referate/Workshops etc. zur Verfügung stehen.
            Die Liste ist vereinsintern - nur Mensa-Mitglieder können sie abrufen und dich hier als Referenten finden.
            <span class="hint-pc">Klick auf eine Spaltenüberschrift sortiert auf-/abwärts, "Details" zeigt das ganze Angebot.</span>
        </p>
        <?php if (!$meinePLZ): ?>
            <p class="plz-warning">
                Trage deine PLZ unter <a href="referenten.php">Meine Angebote</a> ("Deine Daten") ein,
                um Entfernungen angezeigt zu bekommen.
            </p>
        <?php endif; ?>
    </div>

    <div class="table-controls">
        <input type="search" id="listeSuche" class="suche" placeholder="Stichwortsuche (Thema, Inhalt, Name, Kategorie ...)" autocomplete="off">
        <span class="such-zaehler" id="suchZaehler"></span>
        <label class="sort-mobil">Sortieren:
            <select id="sortMobil">
                <option value="0">Kategorie</option>
                <option value="1">Referent/in</option>
                <option value="2">PLZ</option>
                <option value="3">Thema</option>
                <option value="4">Region</option>
                <?php if ($zeigeEntf): ?><option value="6">Entfernung</option><?php endif; ?>
            </select>
            <button type="button" id="sortMobilRichtung" class="btn btn-small btn-secondary" title="Auf-/absteigend">▲</button>
        </label>
        <?php if ($istAdmin): ?>
            <span class="zeige-filter">Anzeigen:
                <a class="btn btn-small <?= $zeige === 'aktiv' ? 'btn-primary' : 'btn-secondary' ?>" href="referenten.php?steuer=4">Aktive</a>
                <a class="btn btn-small <?= $zeige === 'inaktiv' ? 'btn-primary' : 'btn-secondary' ?>" href="referenten.php?steuer=4&amp;zeige=inaktiv">Deaktivierte</a>
                <a class="btn btn-small <?= $zeige === 'alle' ? 'btn-primary' : 'btn-secondary' ?>" href="referenten.php?steuer=4&amp;zeige=alle">Alle</a>
            </span>
        <?php endif; ?>
    </div>

    <table class="referenten-table" id="refTabelle">
        <thead>
            <tr>
                <th data-sort="text">Kategorie</th>
                <th data-sort="text">Referent/in</th>
                <th data-sort="num">PLZ</th>
                <th data-sort="text">Thema</th>
                <th data-sort="text">Region</th>
                <th data-sort="text">Art</th>
                <?php if ($zeigeEntf): ?><th data-sort="num" class="num">Entf.</th><?php endif; ?>
                <th class="nosort"></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($vortraege as $vortrag):
                $vid = (int)$vortrag['ID'];
                $refName = trim($vortrag['Titel'] . ' ' . $vortrag['Vorname'] . ' ' . $vortrag['Name']);
                if ($refName === '') { $refName = 'MNr ' . $vortrag['PersMNr'] . ' (keine Personendaten)'; }
                $ent = $entfernungen[$vid] ?? null;
                $distanceClass = $ent === null ? '' : ($ent < 100 ? 'distance-near' : ($ent < 300 ? 'distance-medium' : 'distance-far'));
                $suchtext = (function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower')(implode(' ', [$vortrag['Kategorie'], $refName, $vortrag['PLZ'], $vortrag['Ort'], $vortrag['Thema'], $vortrag['Inhalt'], $vortrag['Wo'], $vortrag['Was']]));
                ?>
                <tr class="<?= $vortrag['aktiv'] ? '' : 'inaktiv' ?>" data-suche="<?= Security::escape($suchtext) ?>">
                    <td class="c-kat" data-label="Kategorie"><?= Security::escape($vortrag['Kategorie']) ?></td>
                    <td class="c-ref" data-label="Referent/in"><?= Security::escape($refName) ?></td>
                    <td class="c-plz" data-label="PLZ"><?= Security::escape($vortrag['PLZ']) ?></td>
                    <td class="c-thema thema-cell" data-label="Thema">
                        <strong><?= Security::escape($vortrag['Thema']) ?></strong>
                        <?php if (!$vortrag['aktiv']): ?><span class="badge badge-inactive">deaktiviert</span><?php endif; ?>
                    </td>
                    <td class="c-region" data-label="Region"><?= Security::escape($vortrag['Wo']) ?></td>
                    <td class="c-art" data-label="Art"><?= Security::escape($vortrag['Was']) ?></td>
                    <?php if ($zeigeEntf): ?>
                        <td class="c-entf num <?= $distanceClass ?>" data-label="Entf." data-wert="<?= $ent === null ? '' : (int)$ent ?>">
                            <?= $ent === null ? '–' : (int)$ent . ' km' ?>
                        </td>
                    <?php endif; ?>
                    <td class="c-act action-cell">
                        <button type="button" class="btn btn-small btn-info details-btn"
                            data-id="<?= $vid ?>" data-mnr="<?= Security::escape($vortrag['PersMNr']) ?>">Details</button>
                        <?php if ($istAdmin): ?>
                            <span class="admin-aktionen">
                                <a class="btn btn-small btn-secondary" href="referenten.php?steuer=20&amp;ID=<?= $vid ?>">Bearbeiten</a>
                                <form method="post" action="referenten.php" class="inline-form">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="steuer" value="23">
                                    <input type="hidden" name="ID" value="<?= $vid ?>">
                                    <input type="hidden" name="zeige" value="<?= Security::escape($zeige) ?>">
                                    <button type="submit" class="btn btn-small btn-secondary"><?= $vortrag['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button>
                                </form>
                                <form method="post" action="referenten.php" class="inline-form"
                                    onsubmit="return confirm('Angebot wirklich endgültig löschen?');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="steuer" value="24">
                                    <input type="hidden" name="ID" value="<?= $vid ?>">
                                    <input type="hidden" name="zeige" value="<?= Security::escape($zeige) ?>">
                                    <button type="submit" class="btn btn-small btn-danger">Löschen</button>
                                </form>
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <p class="keine-treffer" id="keineTreffer" hidden>Keine Treffer.</p>
</div>

<?php include __DIR__ . '/footer.php'; ?>
