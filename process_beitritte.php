<?php
/**
 * process_beitritte.php - Verarbeitet Formulare der Funktion "Beitritte spezieller Mitglieder"
 * Wird von index.php vor der HTML-Ausgabe bei POST auf ?tab=beitritte geladen.
 */
require_once __DIR__ . '/beitritte_helper.php';

$bt_flash = ['ok', ''];
try {
    beitritte_tabellen_sicherstellen($pdo);
    $aktion = $_POST['beitritte_aktion'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($aktion === 'eintragen') {
        beitritte_eintragen($pdo, $current_user, $_POST);
        $bt_flash = ['ok', 'Der Beitrittswunsch wurde eingetragen. Die Reaktionsfrist läuft.'];
    } elseif ($aktion === 'einspruch') {
        $antrnr = beitritte_einspruch($pdo, $current_user, $id);
        $bt_flash = ['ok', 'Einspruch erfasst. Die Verwaltung wurde informiert, der interne Vorstandsantrag ' . $antrnr . ' wurde angelegt. Der GF oder ein Admin stellt ihn zur Abstimmung ein.'];
        if (beitritte_ressort_id($pdo) === null) {
            $bt_flash[1] .= ' Hinweis: Das Ressort „' . BEITRITTE_RESSORT . '“ gibt es nicht; es muss im Antrag noch gewählt werden.';
        }
    } elseif ($aktion === 'aufnahme') {
        beitritte_aufnahme_erfolgt($pdo, $current_user, $id);
        $bt_flash = ['ok', 'Die Aufnahme wurde bestätigt und in die Liste der erfolgten Aufnahmen übernommen.'];
    } elseif ($aktion === 'aendern') {
        beitritte_aendern($pdo, $current_user, $id, $_POST);
        $bt_flash = ['ok', 'Der Eintrag wurde geändert.'];
    } elseif ($aktion === 'ergebnis') {
        beitritte_ergebnis($pdo, $current_user, $id, $_POST['ergebnis'] ?? '', $_POST['beschluss'] ?? '');
        $bt_flash = ['ok', 'Das Ergebnis wurde eingetragen.'];
    } elseif ($aktion === 'loeschen') {
        beitritte_loeschen($pdo, $current_user, $id);
        $bt_flash = ['ok', 'Der Eintrag wurde gelöscht.'];
    }
} catch (\Throwable $e) {
    $bt_flash = ['fehler', $e->getMessage()];
}

$_SESSION['beitritte_flash'] = $bt_flash;
header('Location: index.php?tab=beitritte');
exit;
