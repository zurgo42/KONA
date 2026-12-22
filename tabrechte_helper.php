<?php
/**
 * tabrechte_helper.php - Welche Tabs (Bereiche) sieht wer? Gesteuert über das Feld "aktiv" des Mitglieds.
 *
 * Je Tab gibt es eine Angabe der erlaubten aktiv-Werte, z. B. "2,3,8-99" (Einzelwerte und Bereiche, durch Komma getrennt).
 * "*" = alle. Die Vorgaben stehen unten; im Admin-Bereich lassen sie sich je Tab überschreiben (svconfig, Schlüssel tabrechte_<tab>).
 * Nur "Erlauben": was nicht genannt ist, bleibt gesperrt. Admins (is_admin) sehen immer alles.
 * Die Prüfung gilt zusätzlich zu den Modulschaltern und den Sonderregeln einzelner Bereiche (z. B. Freigaben, Beitritte).
 * Diese Datei bleibt PHP-7.4-kompatibel.
 */

/** Tabs in der Reihenfolge des Menüs: Schlüssel => [Bezeichnung, Vorgabe] */
function sv_tabrechte_tabs() {
    return [
        'proposals'      => ['📋 Anträge/Beschlüsse', '2,3,8-99'],
        'meetings'       => ['🤝 Sitzungen', '13-99'],
        'agenda'         => ['📋 Tagesordnung (gehört zu Sitzungen)', '13-99'],
        'protokolle'     => ['📋 Protokolle', '3,13-99'],
        'termine'        => ['📆 Termin finden', '2-99'],
        'todos'          => ['✅ ToDo/Erledigen', '13-99'],
        'opinion'        => ['📊 Meinungsbild', '3-99'],
        'kalender'       => ['📅 Kalender', '2,8-99'],
        'documents'      => ['📁 Dokumente', '*'],
        'mv_beschluesse' => ['📜 MV-Beschlüsse', '*'],
        'texte'          => ['✍️ Textbearbeitung', '8-99'],
        'vertretung'     => ['🏖️ Abwesenheiten', '1,2,3,8-99'],
        'beitritte'      => ['🤝 Beitritte', '1,13-99'],
        'freigaben'      => ['💶 Freigaben', '2,3,8-99'],
        'uebersicht'     => ['🏠 Übersicht', '*'],
        'mail'           => ['✉️ Mails', '*'],   // maßgeblich ist das Recht mail.lesen im Rechtekatalog
        'msuchen'        => ['🔎 M suchen', '*'],   // maßgeblich ist das Recht mitglied.suchen im Rechtekatalog
        'projekte'       => ['📊 Projekte bewerten', '13-99'],
    ];
}

/** Angabe "2,3,8-99" in Bereiche zerlegen; null bei ungültiger Angabe, [[0,99]] bei "*" */
function sv_tabrechte_parse($spec) {
    $spec = trim((string)$spec);
    if ($spec === '*') return [[0, 99]];
    if ($spec === '') return [];
    $r = [];
    foreach (explode(',', $spec) as $teil) {
        $teil = trim($teil);
        if (preg_match('/^(\d{1,2})$/', $teil, $m)) $r[] = [(int)$m[1], (int)$m[1]];
        elseif (preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})$/', $teil, $m) && (int)$m[1] <= (int)$m[2]) $r[] = [(int)$m[1], (int)$m[2]];
        else return null;
    }
    return $r;
}

/** Wirksame Angabe je Tab (gespeicherte Einstellung, sonst Vorgabe) */
function sv_tabrechte_specs($pdo) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    foreach (sv_tabrechte_tabs() as $t => $d) $cache[$t] = $d[1];
    try {
        $st = $pdo->query("SELECT config_key, config_value FROM svconfig WHERE config_key LIKE 'tabrechte\\_%'");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $t = substr($r['config_key'], 10);
            if (isset($cache[$t]) && trim((string)$r['config_value']) !== '' && sv_tabrechte_parse($r['config_value']) !== null) $cache[$t] = trim($r['config_value']);
        }
    } catch (\Throwable $e) { /* Vorgaben */ }
    return $cache;
}

/** Darf der User diesen Tab sehen/aufrufen? Tabs ohne Eintrag (z. B. admin) sind hier nicht geregelt */
/** Freundlicher Hinweis für Ehemalige */
function sv_ehemalig_hinweis_html() {
    return '<div style="background:#e8f1fb;border-left:4px solid #3b7dd8;padding:12px 16px;margin-bottom:16px;border-radius:4px;">'
         . '<strong>Schön, dass du vorbeischaust!</strong> Du bist derzeit nicht mehr als Mitglied geführt, deshalb sind die Bereiche für dich nicht mehr freigeschaltet. '
         . 'Nur deine früheren eigenen Freigaben kannst du hier weiterhin einsehen.</div>';
}

/** Ehemalige (Rechtekatalog mitglied.ehemalig, Vorgabe Funktion Vx/Rx/Xx: ehem. Vorstand, ehem. Ressortleitung, Sonstige): sie sehen keinen Bereich mehr, nur ihre früheren eigenen Freigaben */
function sv_ist_ehemalig($user) {
    require_once __DIR__ . '/rechte_helper.php';
    if (!is_array($user)) return false;
    if (!isset($user['funktion']) && isset($user['Funktion'])) $user['funktion'] = $user['Funktion'];
    return darf($user, 'mitglied.ehemalig');   // Rechtekatalog (Vorgabe: Funktion Vx, Rx, Xx; im Admin einstellbar)
}

function sv_tab_erlaubt($pdo, $user, $tab) {
    $tabs = sv_tabrechte_tabs();
    if (!isset($tabs[$tab])) return true;
    if (sv_ist_ehemalig($user)) return $tab === 'freigaben';   // nur die früheren eigenen Freigaben bleiben sichtbar
    if (!empty($user['is_admin'])) return true;
    $specs = sv_tabrechte_specs($pdo);
    $bereiche = sv_tabrechte_parse($specs[$tab]);
    $a = (int)($user['aktiv'] ?? 0);
    foreach ((array)$bereiche as $b) if ($a >= $b[0] && $a <= $b[1]) return true;
    return false;
}

/** Erster erlaubter Tab in der Menüreihenfolge (Ersatz, wenn der aufgerufene gesperrt ist); null wenn keiner */
function sv_tab_erster_erlaubter($pdo, $user) {
    foreach (array_keys(sv_tabrechte_tabs()) as $t) {
        if ($t === 'agenda') continue;
        if (sv_tab_erlaubt($pdo, $user, $t) && (!function_exists('sv_modul_tab_zuordnung') || !isset(sv_modul_tab_zuordnung()[$t]) || sv_module_enabled($pdo, sv_modul_tab_zuordnung()[$t]))) return $t;
    }
    return null;
}

/** Einstellungen aus dem Admin-Formular speichern: $eingabe = [tab => Angabe]; leer = Vorgabe */
function sv_tabrechte_speichern($pdo, array $eingabe) {
    $fehler = [];
    foreach (sv_tabrechte_tabs() as $t => $d) {
        if (!array_key_exists($t, $eingabe)) continue;
        $w = trim((string)$eingabe[$t]);
        if ($w !== '' && sv_tabrechte_parse($w) === null) { $fehler[] = $d[0] . ': „' . $w . '“ ist ungültig (erlaubt z. B. 2,3,8-99 oder *).'; continue; }
        $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                       VALUES (?, ?, 'text', ?, 'tabrechte') ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)")
            ->execute(['tabrechte_' . $t, $w, 'Tab-Rechte: erlaubte aktiv-Werte für ' . $t]);
    }
    if ($fehler) throw new InvalidArgumentException(implode(' ', $fehler));
}
