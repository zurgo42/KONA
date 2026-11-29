<?php
/* Felder eines Angebots; erwartet $a (Angebot oder []), $idp (Präfix), $kategorien, $wasOptionen, $regionOptionen,
   optional $aktivBox (true = Häkchen "Angebot ist aktiv") */
$a = $a ?? [];
$aktivBox = $aktivBox ?? false;
$sel = function ($feld, $wert) use ($a) { return isset($a[$feld]) && $a[$feld] === $wert ? 'selected' : ''; };
?>
<?php if ($aktivBox): ?>
    <div class="form-group checkbox-group">
        <label>
            <input type="checkbox" name="aktiv" value="1" <?= ($a['aktiv'] ?? 1) ? 'checked' : '' ?>>
            Angebot ist aktiv
            <span class="help-text">Zeitweise aus der Liste nehmen: Haken entfernen.</span>
        </label>
    </div>
<?php endif; ?>

<div class="form-row">
    <div class="form-group">
        <label for="<?= $idp ?>Was">Was genau bietest du an? *</label>
        <select id="<?= $idp ?>Was" name="Was" required>
            <?php foreach ($wasOptionen as $option): ?>
                <option value="<?= Security::escape($option) ?>" <?= $sel('Was', $option) ?>><?= Security::escape($option) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="<?= $idp ?>Kategorie">Kategorie *</label>
        <select id="<?= $idp ?>Kategorie" name="Kategorie" required>
            <?php foreach ($kategorien as $kategorie): if ($kategorie === '') continue; ?>
                <option value="<?= Security::escape($kategorie) ?>" <?= $sel('Kategorie', $kategorie) ?>><?= Security::escape($kategorie) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
</div>

<div class="form-group full-width">
    <label for="<?= $idp ?>Thema">Thema/Überschrift * <span class="char-counter" data-for="<?= $idp ?>Thema"></span></label>
    <input type="text" id="<?= $idp ?>Thema" name="Thema" maxlength="60" required
        value="<?= Security::escape($a['Thema'] ?? '') ?>"
        placeholder="Bitte eine kurze, aussagekräftige Überschrift">
</div>

<div class="form-group full-width">
    <label for="<?= $idp ?>Inhalt">Inhalt *</label>
    <textarea id="<?= $idp ?>Inhalt" name="Inhalt" rows="4" required
        placeholder="Etwas ausführlichere Beschreibung des Inhalts"><?= Security::escape($a['Inhalt'] ?? '') ?></textarea>
</div>

<div class="form-row">
    <div class="form-group">
        <label for="<?= $idp ?>Wo">In welcher Region? *</label>
        <select id="<?= $idp ?>Wo" name="Wo" required>
            <?php foreach ($regionOptionen as $option): ?>
                <option value="<?= Security::escape($option) ?>" <?= $sel('Wo', $option) ?>><?= Security::escape($option) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group form-group-narrow">
        <label for="<?= $idp ?>Entf">Max. Entfernung (km)</label>
        <input type="number" id="<?= $idp ?>Entf" name="Entf" min="0" max="9999"
            value="<?= Security::escape($a['Entf'] ?? '') ?>" placeholder="z.B. 100" title="Luftlinie in km">
    </div>
</div>

<div class="form-row">
    <div class="form-group">
        <label for="<?= $idp ?>Equipment">Benötigte Vortragstechnik</label>
        <input type="text" id="<?= $idp ?>Equipment" name="Equipment"
            value="<?= Security::escape($a['Equipment'] ?? '') ?>" placeholder="z.B. Beamer, Flipchart">
    </div>
    <div class="form-group form-group-narrow">
        <label for="<?= $idp ?>Dauer">Dauer (Minuten)</label>
        <input type="number" id="<?= $idp ?>Dauer" name="Dauer" min="0" max="999"
            value="<?= Security::escape($a['Dauer'] ?? '') ?>" placeholder="ohne Diskussion">
    </div>
</div>

<div class="form-group full-width">
    <label for="<?= $idp ?>Kompetenz">Meine Kompetenz</label>
    <textarea id="<?= $idp ?>Kompetenz" name="Kompetenz" rows="2"
        placeholder="Warum gerade du dieses Thema kompetent behandeln kannst"><?= Security::escape($a['Kompetenz'] ?? '') ?></textarea>
</div>

<div class="form-group full-width">
    <label for="<?= $idp ?>Bemerkung">Bemerkung</label>
    <textarea id="<?= $idp ?>Bemerkung" name="Bemerkung" rows="2"
        placeholder="Weiterführende Informationen zu diesem Angebot"><?= Security::escape($a['Bemerkung'] ?? '') ?></textarea>
</div>
