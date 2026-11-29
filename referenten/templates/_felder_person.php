<?php /* Felder "Deine Daten"; erwartet $personDaten und $idp (Präfix für eindeutige IDs) */ ?>
<div class="form-row">
    <div class="form-group">
        <label for="<?= $idp ?>Vorname">Vorname *</label>
        <input type="text" id="<?= $idp ?>Vorname" name="Vorname" required
            value="<?= Security::escape($personDaten['Vorname'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $idp ?>Name">Name *</label>
        <input type="text" id="<?= $idp ?>Name" name="Name" required
            value="<?= Security::escape($personDaten['Name'] ?? '') ?>">
    </div>
    <div class="form-group form-group-narrow">
        <label for="<?= $idp ?>Titel">Titel</label>
        <input type="text" id="<?= $idp ?>Titel" name="Titel"
            value="<?= Security::escape($personDaten['Titel'] ?? '') ?>">
    </div>
</div>
<div class="form-row">
    <div class="form-group form-group-narrow">
        <label for="<?= $idp ?>PLZ">PLZ *</label>
        <input type="text" id="<?= $idp ?>PLZ" name="PLZ" pattern="\d{5}" required
            value="<?= Security::escape($personDaten['PLZ'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $idp ?>Ort">Ort *</label>
        <input type="text" id="<?= $idp ?>Ort" name="Ort" required
            value="<?= Security::escape($personDaten['Ort'] ?? '') ?>">
    </div>
    <div class="form-group form-group-narrow">
        <label for="<?= $idp ?>Gebj">Geburtsjahr (optional)</label>
        <input type="text" id="<?= $idp ?>Gebj" name="Gebj" pattern="\d{4}"
            value="<?= Security::escape($personDaten['Gebj'] ?? '') ?>">
    </div>
</div>
<div class="form-row">
    <div class="form-group">
        <label for="<?= $idp ?>Beruf">Beruf</label>
        <input type="text" id="<?= $idp ?>Beruf" name="Beruf"
            value="<?= Security::escape($personDaten['Beruf'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $idp ?>Telefon">Telefon</label>
        <input type="tel" id="<?= $idp ?>Telefon" name="Telefon"
            value="<?= Security::escape($personDaten['Telefon'] ?? '') ?>">
    </div>
    <div class="form-group">
        <label for="<?= $idp ?>eMail">E-Mail *</label>
        <input type="email" id="<?= $idp ?>eMail" name="eMail" required
            value="<?= Security::escape($personDaten['eMail'] ?? '') ?>">
    </div>
</div>
