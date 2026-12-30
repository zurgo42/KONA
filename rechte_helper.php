<?php
/**
 * rechte_helper.php - Einheitliches Rechtemodell (Teil 1: Grundlage)
 *
 * Drei Bausteine pro Person:
 *  - Stufe "aktiv" (0-19): reine Treppe, "wie weit sieht man in die Anwendung hinein"
 *  - Funktion (Kürzel, z. B. FVo, FVv, VA): Sonderrechte, die nicht aus der Stufe folgen
 *  - Persönliche Flags: is_admin, is_confidential (Spalten des Mitglieds) sowie
 *    is_assistenz, is_kasse, is_pruefung (Tabelle svrechte_person; solange für eine Person kein
 *    eigener Eintrag besteht, werden sie aus Funktion/aktiv abgeleitet, damit niemand Zugang verliert)
 * Die Rolle (Vorstand, GF ...) ist nur noch Anzeige.
 *
 * Rechtekatalog: sv_rechte_katalog() nennt je Recht die Vorgabe, wer es hat. Im Admin-Bereich lässt sich die Angabe je Recht
 * überschreiben (svconfig, Schlüssel recht_<name>). Prüfung im Code: sv_darf($pdo, $user, 'sitzung.fremde_verwalten').
 * Angabe: kommagetrennt, nur "Erlauben" (ODER-Verknüpfung): Stufen "19" oder "8-99", "*" = alle,
 * Funktion "fn:FVo", Flag "assistenz", "kasse", "pruefung", "vertraulich".
 * Das Admin-Flag darf bei den meisten Rechten immer (damit sich niemand aussperrt), nicht bei Entscheidungsrechten.
 * Diese Datei bleibt PHP-7.4-kompatibel.
 */

/** Persönliche Flags in der Tabelle: Schlüssel => [Bezeichnung, Beschreibung] */
function sv_flag_katalog() {
    return [
        'assistenz' => ['Assistenz', 'unterstützt den Vorstand: Vorbereiten und Korrigieren (Sitzungen, Termine, ToDos, Anträge, Beitritte)'],
        'kasse'     => ['Kasse', 'Kassenführung: Freigaben bearbeiten, Import'],
        'pruefung'  => ['Prüfung/Finanzen', 'Kassenprüfung und Finanz-Ressortleitung: sieht alle Freigaben'],
    ];
}

/** Flags, die aus den Mitgliedsdaten abgeleitet werden, solange kein eigener Eintrag besteht */
function sv_flag_abgeleitet(array $m, $flag) {
    $fn = strtoupper(trim((string)($m['funktion'] ?? '')));
    $a = (int)($m['aktiv'] ?? 0);
    switch ($flag) {
        case 'assistenz': return in_array($fn, ['VA', 'SV', 'MB', 'ORGA'], true) || strtolower((string)($m['role'] ?? '')) === 'assistenz';
        case 'kasse':     return $a === 2 || $fn === 'KA';
        case 'pruefung':  return $a === 3 || $a === 17 || $fn === 'FP';
    }
    return false;
}

/** Tabelle für persönliche Flags anlegen (einmal je Anfrage geprüft) */
function sv_rechte_tabelle_sicherstellen($pdo) {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS svrechte_person (
            member_id INT NOT NULL,
            flag VARCHAR(32) NOT NULL,
            wert TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (member_id, flag)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (\Throwable $e) { error_log('svrechte_person: ' . $e->getMessage()); }
}

/** Eigene Flag-Einträge aller Personen: [member_id => [flag => 0|1]]; $neu = true lädt neu */
function sv_flags_explizit($pdo, $neu = false) {
    static $cache = null;
    if ($cache !== null && !$neu) return $cache;
    $cache = [];
    sv_rechte_tabelle_sicherstellen($pdo);
    try {
        $st = $pdo->query("SELECT member_id, flag, wert FROM svrechte_person");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) $cache[(int)$r['member_id']][$r['flag']] = (int)$r['wert'];
    } catch (\Throwable $e) { /* nur Ableitung */ }
    return $cache;
}

/** Ergänzt ein Mitglied um is_assistenz, is_kasse, is_pruefung (eigener Eintrag, sonst abgeleitet) */
function sv_flags_anreichern($pdo, $m) {
    if (!is_array($m)) return $m;
    $expl = sv_flags_explizit($pdo);
    $id = (int)($m['member_id'] ?? 0);
    foreach (array_keys(sv_flag_katalog()) as $f) {
        $m['is_' . $f] = isset($expl[$id][$f]) ? $expl[$id][$f] : (sv_flag_abgeleitet($m, $f) ? 1 : 0);
    }
    return $m;
}

/** Flag einer Person setzen; entspricht der Wert der Ableitung, wird der eigene Eintrag entfernt */
function sv_flag_setzen($pdo, array $member, $flag, $wert) {
    if (!isset(sv_flag_katalog()[$flag])) return false;
    sv_rechte_tabelle_sicherstellen($pdo);
    $id = (int)$member['member_id'];
    if ((int)(bool)$wert === (int)sv_flag_abgeleitet($member, $flag)) {
        $pdo->prepare("DELETE FROM svrechte_person WHERE member_id = ? AND flag = ?")->execute([$id, $flag]);
    } else {
        $pdo->prepare("INSERT INTO svrechte_person (member_id, flag, wert) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE wert = VALUES(wert)")
            ->execute([$id, $flag, $wert ? 1 : 0]);
    }
    sv_flags_explizit($pdo, true);
    return true;
}

/**
 * Rechtekatalog: Schlüssel => [Bezeichnung, Vorgabe, Admin darf immer]
 * Hier stehen nur die beschlossenen Rechte; weitere kommen mit der Umstellung der jeweiligen Seiten dazu.
 */
function sv_rechte_katalog() {
    return [
        'antrag.entscheiden'            => ['Vorstandsabstimmungen: stimmberechtigt als Vorstand', '19,fn:Vo,fn:FVo,fn:FVv', false],
        'beitritt.entscheiden'          => ['Beitritte: Einspruch erheben / Vorgänge ansehen als Vorstand', '18-99', false],
        'antrag.intern_sehen'           => ['Interne Anträge sehen', 'vertraulich,18-99,fn:VA', false],
        'antrag.stellen'                => ['Anträge: neue Anträge stellen', '11-99', true],
        'antrag.fuehrung_sehen'         => ['Anträge „nicht öffentlich (Führung)“: sehen und bearbeiten (Vorstandsinterne sieht, wer antrag.intern_sehen hat)', '14-99,assistenz', true],
        'antrag.korrigieren'            => ['Anträge: Texte korrigieren (A-Anträge, auch fremde; wie das Führungsteam)', '11-99,assistenz', true],
        'beitritt.sehen'                => ['Beitritte: Beitrittswünsche und erfolgte Beitritte ansehen', '14-99', true],
        'beitritt.vorbereiten'          => ['Beitritte: vorbereiten und eintragen', 'assistenz', true],
        'sitzung.fremde_verwalten'      => ['Sitzungen anderer: bearbeiten, löschen, duplizieren, Erinnerung senden', 'assistenz', true],
        'termin.alle_verwalten'         => ['Terminumfragen: alle sehen, ändern, löschen', 'assistenz', true],
        'todo.alle_verwalten'           => ['ToDos: alle verwalten', 'assistenz', true],
        'benachrichtigung.antrag'       => ['Benachrichtigungs-Mails zu Anträgen empfangen (neu, geändert, Hinweis, Beschluss); ohne dieses Recht kommen keine Mails mehr, auch nicht bei eigener Einstellung', '11-99,assistenz', false],
        'benachrichtigung.abstimmung'   => ['Benachrichtigungs-Mails zu Abstimmungen über Anträge empfangen', '14-99,assistenz', false],
        'benachrichtigung.sitzung'      => ['Benachrichtigungs-Mails zu Sitzungs-TOPs und Kommentaren empfangen', '11-99,assistenz', false],
        'benachrichtigung.todo'         => ['Benachrichtigungs-Mails zu zugewiesenen ToDos empfangen', '11-99,assistenz', false],
        'anhang.loeschen'               => ['Tagesordnungs-Anhänge anderer löschen', 'assistenz', true],
        'meinungsbild.alle_verwalten'   => ['Meinungsbilder: alle sehen, ändern, löschen', 'assistenz', true],
        'mailqueue.verwalten'           => ['Mail-Warteschlange verwalten', 'assistenz', true],
        'protokoll.vertraulich_sehen'   => ['Vertrauliche Protokolle und Sitzungsinhalte sehen (nur Flag is_confidential, auch für Admins)', 'vertraulich', false],
        'fuehrung.mitglied'             => ['Zum Führungsteam gehörig (Auswahlhilfe „Führungsrollen“, Priorität/Dauer bei TOPs, Sitzungen für Angemeldete, Dokumente ab Stufe 15)', '11-99,assistenz,fn:RL,fn:PL,fn:JT,fn:TM', false],
        'text.bearbeiten'               => ['Gemeinsame Texte bearbeiten', '11-99,assistenz,fn:RL,fn:PL,fn:JT,fn:TM', true],
        'sitzung.einladungsliste_wie_gf'=> ['In der Einladungsliste wie die Geschäftsführung geführt (Auswahlhilfe „Vorstand/GF/Assistenz“)', '16-99,assistenz', false],
        'sitzung.alle_sehen'            => ['Sitzungen und Protokolle: alle sehen (Vorstand, GF, Assistenz, Admin)', '18-99,assistenz', true],
        'sitzung.erstellen'             => ['Sitzungen erstellen', '13-99,assistenz,fn:RL,fn:PL,fn:JT,fn:TM', true],
        'kalender.erstellen'            => ['Kalendereinträge erstellen', '13-99,assistenz,fn:RL,fn:PL,fn:JT,fn:TM', true],
        'hinweise.sehen'                => ['Hinweiskasten (Benachrichtigungen auf der Startseite) sehen', '13-99,assistenz,fn:RL,fn:PL,fn:JT,fn:TM', false],
        'nachrichten.sehen'             => ['Nachrichten (Benachrichtigungen) sehen', '8-99', true],
        'freigabe.kasse'                => ['Freigaben: Kasse (Vorgänge anlegen und bearbeiten, nicht per Admin-Flag)', 'kasse', false],
        'freigabe.import'               => ['Freigaben: Import aus dem Altsystem', 'kasse', true],
        'freigabe.alle_sehen'           => ['Freigaben: alle Vorgänge sehen', '18-99,fn:FVo,fn:FVv,kasse,pruefung', true],
        'freigabe.freigeben'            => ['Freigaben: eigene Freigaben bearbeiten', 'pruefung,8,11-99,kasse', false],
        'freigabe.liste'                => ['Freigaben: Liste und Menüpunkt sehen', '8-99,kasse,pruefung', true],
        'mitglied.suchen'               => ['Mitgliedersuche „M suchen“ (LDAP) benutzen', '14-99,assistenz', true],
        'mail.lesen'                    => ['„Mails“: eigenes Mensa-Postfach in KONA anzeigen', '1-99', true],
        'mail.senden'                   => ['„Mails“: Mails aus KONA beantworten und senden (zusätzlich Zustimmung der Person; Absender ist immer die in KONA hinterlegte Mailadresse). Vorgabe: nur Admins; später z. B. 14-99', '', true],
        'mail.ki'                       => ['„Mails“: KI-Überblick der offenen Mails (ungelesen oder unbeantwortet); zusätzlich muss MAIL_KI_API_KEY in der config.php stehen', '15-99', true],
        'mitglied.suchen_ohne_anb'      => ['„M suchen“: auch Mitglieder ohne ANB-Zustimmung sehen', 'assistenz', true],
        'mitglied.ehemalig'             => ['Ehemalige: sehen keinen Bereich mehr, nur ihre früheren eigenen Freigaben (gilt vor allen anderen Rechten, auch für Admins)', 'fn:Vx,fn:Rx,fn:Xx', false],
    ];
}

/** Angabe zerlegen; null bei ungültiger Angabe */
function sv_recht_parse($spec) {
    $spec = trim((string)$spec);
    $r = ['stufen' => [], 'fn' => [], 'flags' => []];
    if ($spec === '') return $r;
    $flags = array_keys(sv_flag_katalog());
    $flags[] = 'vertraulich';
    foreach (explode(',', $spec) as $t) {
        $t = trim($t);
        if ($t === '*') { $r['stufen'][] = [0, 99]; }
        elseif (preg_match('/^(\d{1,2})$/', $t, $m)) { $r['stufen'][] = [(int)$m[1], (int)$m[1]]; }
        elseif (preg_match('/^(\d{1,2})\s*-\s*(\d{1,2})$/', $t, $m) && (int)$m[1] <= (int)$m[2]) { $r['stufen'][] = [(int)$m[1], (int)$m[2]]; }
        elseif (preg_match('/^fn:([A-Za-z0-9]{1,8})$/', $t, $m)) { $r['fn'][] = strtoupper($m[1]); }
        elseif (in_array($t, $flags, true)) { $r['flags'][] = $t; }
        else return null;
    }
    return $r;
}

/** Wirksame Angabe je Recht: gespeicherte Einstellung, sonst Vorgabe */
function sv_rechte_specs($pdo, $neu = false) {
    static $cache = null;
    if ($cache !== null && !$neu) return $cache;
    $cache = [];
    foreach (sv_rechte_katalog() as $k => $d) $cache[$k] = $d[1];
    try {
        $st = $pdo->query("SELECT config_key, config_value FROM svconfig WHERE config_key LIKE 'recht\\_%'");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $k = substr($r['config_key'], 6);
            if (isset($cache[$k]) && trim((string)$r['config_value']) !== '' && sv_recht_parse($r['config_value']) !== null) $cache[$k] = trim($r['config_value']);
        }
    } catch (\Throwable $e) { /* Vorgaben */ }
    return $cache;
}

/** Hat die Person (Mitglied-Array aus dem Adapter) dieses Recht? */
function sv_darf($pdo, $user, $recht) {
    $kat = sv_rechte_katalog();
    if (!is_array($user) || !isset($kat[$recht])) return false;
    if ($kat[$recht][2] && !empty($user['is_admin'])) return true;
    if ($pdo instanceof PDO) { $specs = sv_rechte_specs($pdo); $spec = $specs[$recht]; } else { $spec = $kat[$recht][1]; }
    $p = sv_recht_parse($spec);
    if ($p === null) return false;
    $a = (int)($user['aktiv'] ?? 0);
    foreach ($p['stufen'] as $b) if ($a >= $b[0] && $a <= $b[1]) return true;
    $fn = strtoupper(trim((string)($user['funktion'] ?? '')));
    if ($fn !== '' && in_array($fn, $p['fn'], true)) return true;
    foreach ($p['flags'] as $f) {
        $feld = $f === 'vertraulich' ? 'is_confidential' : 'is_' . $f;
        if (!empty($user[$feld])) return true;
    }
    return false;
}

/** Kurzform ohne $pdo-Parameter (nutzt die globale Datenbankverbindung) */
if (!function_exists('darf')) {
    function darf($user, $recht) {
        return sv_darf($GLOBALS['pdo'] ?? null, $user, $recht);
    }
}

/** Rechte-Einstellungen aus dem Admin-Formular speichern: $eingabe = [recht => Angabe]; leer = Vorgabe */
function sv_rechte_speichern($pdo, array $eingabe) {
    $fehler = [];
    foreach (sv_rechte_katalog() as $k => $d) {
        if (!array_key_exists($k, $eingabe)) continue;
        $w = trim((string)$eingabe[$k]);
        if ($w !== '' && sv_recht_parse($w) === null) { $fehler[] = $d[0] . ': „' . $w . '“ ist ungültig.'; continue; }
        $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                       VALUES (?, ?, 'text', ?, 'rechte') ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)")
            ->execute(['recht_' . $k, $w, 'Recht: ' . $k]);
    }
    sv_rechte_specs($pdo, true);
    if ($fehler) throw new InvalidArgumentException(implode(' ', $fehler));
}
