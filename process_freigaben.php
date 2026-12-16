<?php
/**
 * process_freigaben.php - Verarbeitet Formulare des Moduls "Zahlungsfreigaben"
 * Wird von index.php vor der HTML-Ausgabe bei POST auf ?tab=freigaben geladen; leitet danach um (PRG).
 */
require_once __DIR__ . '/freigaben_helper.php';

$fg_flash = ['ok', ''];
$fg_ziel = 'index.php?tab=freigaben';
$fg_aktion0 = (string)($_POST['freigaben_aktion'] ?? '');
if (in_array($fg_aktion0, ['loeschen', 'leere_loeschen'], true)) $fg_ziel .= '&ansicht=offene';   // auch bei Fehlern zurück zu den offenen Vorgängen
elseif (in_array($fg_aktion0, ['import_holen', 'import_einstellen'], true)) $fg_ziel .= '&ansicht=import';
try {
    freigaben_tabellen_sicherstellen($pdo);
    $aktion = $_POST['freigaben_aktion'] ?? '';
    $u = $current_user;

    if ($aktion === 'voten') {
        if (!freigaben_darf_freigeben($u)) throw new RuntimeException('Keine Berechtigung.');
        $n = freigaben_speichern($pdo, $u, (array)($_POST['vote'] ?? []), (array)($_POST['bem'] ?? []), (array)($_POST['zus'] ?? []));
        $fg_flash = ['ok', $n > 0 ? 'Deine Eingaben wurden gespeichert (' . $n . ($n > 1 ? ' Vorgänge' : ' Vorgang') . ').' : 'Es gab nichts zu speichern.'];
    } elseif (in_array($aktion, ['import_holen', 'import_einstellen'], true) && !freigaben_import_aktiv($pdo)) {
        throw new RuntimeException('Der Datenimport ist nicht eingeschaltet.');
    } elseif (in_array($aktion, ['import_holen', 'import_einstellen'], true) && !freigaben_darf_import($u)) {
        throw new RuntimeException('Keine Berechtigung.');
    } elseif ($aktion === 'beleganzeige') {
        // Persönliche Vorgabe: Belege in "Meine Freigaben" direkt zeigen oder nur als Tabelle (Cookie, 1 Jahr)
        $mit = (($_POST['mit'] ?? '1') === '0') ? '0' : '1';
        setcookie('fg_beleganzeige', $mit, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax']);
        $fg_flash = ['ok', ''];
        $fg_ziel .= '&ansicht=meine';
    } elseif ($aktion === 'import_holen') {
        if (!freigaben_ist_kasse($u)) throw new RuntimeException('Keine Berechtigung.');
        $b = freigaben_import_lauf($pdo);
        $fg_flash = ['ok', "Import abgeschlossen:\n" . $b];
    } elseif ($aktion === 'import_einstellen') {
        $ein = array_keys((array)($_POST['ein'] ?? []));
        $weg = array_keys((array)($_POST['weg'] ?? []));
        $r = freigaben_import_einstellen($pdo, $u, $ein, $weg);
        $fg_flash = ['ok', count($r['neu']) . ' Vorgang/Vorgänge als Freigabe eingestellt' . ($r['neu'] ? ' (' . implode(', ', $r['neu']) . ')' : '') . ', ' . $r['weg'] . ' als erledigt markiert.'];
        if ($r['neu']) $fg_ziel = 'index.php?tab=freigaben&ansicht=offene';
    } elseif ($aktion === 'offene') {
        if (!freigaben_ist_kasse($u)) throw new RuntimeException('Keine Berechtigung.');
        $erledigt = 0; $fehler = [];
        foreach ((array)($_POST['bem'] ?? []) as $b => $text) {
            if ($text !== '') freigaben_bemerkung_anhaengen($pdo, $u, (string)$b, $text);
        }
        foreach ((array)($_POST['kasse'] ?? []) as $b => $a) {
            if ($a === '') continue;
            try { freigaben_kasse_aktion($pdo, $u, (string)$b, $a); $erledigt++; }
            catch (RuntimeException $e) { $fehler[] = $e->getMessage(); }
        }
        $fg_flash = [$fehler ? 'fehler' : 'ok', $erledigt . ' Vorgang/Vorgänge erledigt.' . ($fehler ? ' ' . implode(' ', $fehler) : '')];
        $fg_ziel .= '&ansicht=offene';
    } elseif ($aktion === 'loeschen') {
        $b = (string)($_POST['belegnr'] ?? '');
        freigaben_loeschen($pdo, $u, $b);
        $fg_flash = ['ok', 'Der leere Datensatz ' . ($b !== '' ? $b : 'ohne Belegnummer') . ' wurde gelöscht.'];
    } elseif ($aktion === 'leere_loeschen') {
        $r = freigaben_leere_loeschen($pdo, $u);
        $anz = count($r['weg']) + $r['ohne'];
        $txt = $anz ? $anz . ' leere ' . ($anz > 1 ? 'Datensätze' : 'Datensatz') . ' gelöscht' . ($r['weg'] ? ' (' . implode(', ', $r['weg']) . ')' : '') . '.' : 'Es gab keine leeren Datensätze.';
        if ($r['fehler']) $txt .= "\nNicht gelöscht: " . implode('; ', $r['fehler']);
        $fg_flash = [$r['fehler'] ? 'fehler' : 'ok', $txt];
    } elseif ($aktion === 'neu') {
        $b = freigaben_neu_anlegen($pdo, $u);
        $fg_ziel .= '&ansicht=edit&belegnr=' . rawurlencode($b);
        $fg_flash = ['ok', 'Neuer Datensatz ' . $b . ' angelegt.'];
    } elseif ($aktion === 'edit_speichern') {
        $b = (string)($_POST['belegnr'] ?? '');
        freigaben_bearbeiten($pdo, $u, $b, $_POST, $_FILES);
        $fg_flash = ['ok', 'Datensatz ' . $b . ' gespeichert.'];
        $fg_ziel .= '&ansicht=edit&belegnr=' . rawurlencode($b);
    }
} catch (\Throwable $e) {
    $fg_flash = ['fehler', $e->getMessage()];
    // Eingaben nicht verlieren: zurück ins Formular (Dateien können nicht erhalten bleiben)
    $fg_art = (string)($_POST['freigaben_aktion'] ?? '');
    if (in_array($fg_art, ['voten', 'offene', 'edit_speichern'], true)) {
        $_SESSION['freigaben_eingabe'] = ['aktion' => $fg_art, 'belegnr' => (string)($_POST['belegnr'] ?? ''), 'daten' => $_POST];
        if ($fg_art === 'voten') $fg_ziel .= '&ansicht=meine';
        if ($fg_art === 'offene') $fg_ziel .= '&ansicht=offene';
        foreach ((array)($_FILES ?? []) as $fd) if (!empty($fd['name'])) { $fg_flash[1] .= "\nHinweis: Ausgewählte Beleg-Dateien müssen erneut gewählt werden."; break; }
    }
    if (($_POST['freigaben_aktion'] ?? '') === 'edit_speichern') $fg_ziel .= '&ansicht=edit&belegnr=' . rawurlencode((string)($_POST['belegnr'] ?? ''));
}

$_SESSION['freigaben_flash'] = $fg_flash;
header('Location: ' . $fg_ziel);
exit;
