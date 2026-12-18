<?php
/**
 * beitritte_helper.php - Funktion "Beitritte spezieller Mitglieder"
 *
 * Wiederaufnahmen, Transfers und Gastmitgliedschaften werden von der Verwaltung (oder der Assistenz) eingetragen.
 * Vorstand und GF (aktiv >= 18) können bis zum Ende der Reaktionsfrist Einspruch erheben. Ein Einspruch löst eine
 * Vorstandsentscheidung aus (interner Antrag) und informiert die Verwaltung. Ohne Einspruch ist die Aufnahme nach
 * Fristablauf frei, die Verwaltung bestätigt sie mit "Aufnahme erfolgt".
 *
 * Ein-/ausschalten: Modulschalter 'beitritte' (module_config.php, Vorgabe: aus). Einstellungen in svconfig
 * (Kategorie 'beitritte'): Verwaltungs-MNr, Mailadresse der Verwaltung, Reaktionsfrist in Tagen.
 * Bleibt PHP-7.4-kompatibel.
 */

const BEITRITTE_VORGABE_MNR  = '0491';
const BEITRITTE_VORGABE_MAIL = 'office@verein.de';
const BEITRITTE_VORGABE_FRIST = 7;
const BEITRITTE_RESSORT = 'Mitgliederverwaltung';   // Ressort des Vorstandsantrags nach Einspruch (Name in der Ressortliste)
const BEITRITTE_VERANTWORTLICH = 'Office';          // Verantwortlich für die Umsetzung

/** Typen: Schlüssel => [Bezeichnung, Bezeichnung im Antragstitel, Beschlusstext-Anfang] */
function beitritte_typen() {
    return [
        'wiederaufnahme' => ['Wiederaufnahme', 'Wiederaufnahme', 'Der Wiederaufnahme'],
        'transfer'       => ['Transfer', 'Transfer', 'Dem Transfer'],
        'gast'           => ['Gastmitgliedschaft', 'Gastmitgliedschaft', 'Der Gastmitgliedschaft'],
    ];
}

/** Tabelle anlegen (falls noch nicht vorhanden); wird auch von tools/init-db.php aufgerufen */
function beitritte_tabellen_sicherstellen(PDO $pdo) {
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS svbeitritte (
        id INT AUTO_INCREMENT PRIMARY KEY,
        typ VARCHAR(20) NOT NULL,
        vorname VARCHAR(100) NOT NULL,
        name VARCHAR(100) NOT NULL,
        plz VARCHAR(10) DEFAULT NULL,
        ort VARCHAR(100) DEFAULT NULL,
        mnr_verein VARCHAR(100) DEFAULT NULL COMMENT 'MNummer bzw. nationaler Verein',
        mitglied_von SMALLINT DEFAULT NULL,
        mitglied_bis SMALLINT DEFAULT NULL,
        gewuenscht_zum DATE DEFAULT NULL,
        erkenntnisse TEXT DEFAULT NULL COMMENT 'Erkenntnisse, die der Aufnahme entgegenstehen könnten',
        rueckstaende TEXT DEFAULT NULL COMMENT 'Zahlungsrückstände',
        eingestellt_am DATETIME NOT NULL,
        eingestellt_von INT DEFAULT NULL,
        einspruch_bis DATE NOT NULL,
        einspruch_von INT DEFAULT NULL,
        einspruch_name VARCHAR(200) DEFAULT NULL,
        einspruch_am DATETIME DEFAULT NULL,
        antrnr VARCHAR(20) DEFAULT NULL COMMENT 'Interner Vorstandsantrag nach Einspruch',
        aufgenommen_am DATE DEFAULT NULL,
        aufgenommen_von INT DEFAULT NULL,
        ergebnis VARCHAR(20) DEFAULT NULL COMMENT 'Nach Einspruch: kein_beitritt oder beitritt',
        ergebnis_text VARCHAR(100) DEFAULT NULL COMMENT 'Beschlussnummer (VS...) bei beitritt',
        ergebnis_am DATE DEFAULT NULL,
        ergebnis_von INT DEFAULT NULL,
        INDEX idx_typ (typ),
        INDEX idx_aufgenommen (aufgenommen_am)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    COMMENT='Beitritte spezieller Mitglieder (Wiederaufnahme, Transfer, Gastmitgliedschaft)'");
    // Migration älterer Installationen: Spalten für das Ergebnis nach einem Einspruch
    $vorhanden = $pdo->query("SHOW COLUMNS FROM svbeitritte LIKE 'ergebnis'")->fetchAll();
    if (!$vorhanden) {
        $pdo->exec("ALTER TABLE svbeitritte
            ADD COLUMN ergebnis VARCHAR(20) DEFAULT NULL COMMENT 'Nach Einspruch: kein_beitritt oder beitritt' AFTER aufgenommen_von,
            ADD COLUMN ergebnis_text VARCHAR(100) DEFAULT NULL COMMENT 'Beschlussnummer (VS...) bei beitritt' AFTER ergebnis,
            ADD COLUMN ergebnis_am DATE DEFAULT NULL AFTER ergebnis_text,
            ADD COLUMN ergebnis_von INT DEFAULT NULL AFTER ergebnis_am");
    }
    $done = true;
}

// ---------------------------------------------------------------- Einstellungen (svconfig)

function beitritte_config($pdo) {
    $c = ['verwaltung_mnr' => BEITRITTE_VORGABE_MNR, 'verwaltung_mail' => BEITRITTE_VORGABE_MAIL,
          'frist_tage' => BEITRITTE_VORGABE_FRIST];
    try {
        $st = $pdo->query("SELECT config_key, config_value FROM svconfig WHERE config_key LIKE 'beitritte\\_%'");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $k = substr($r['config_key'], 10);
            if (isset($c[$k]) && trim((string)$r['config_value']) !== '') $c[$k] = trim($r['config_value']);
        }
    } catch (\Throwable $e) { /* Vorgaben */ }
    $c['frist_tage'] = max(1, min(60, (int)$c['frist_tage']));
    return $c;
}

function beitritte_config_speichern($pdo, $mnr, $mail, $frist) {
    $mnr = trim(preg_replace('/\s*[,;\s]\s*/', ',', trim($mnr)), ',');
    $mail = trim($mail);
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Die Mailadresse der Verwaltung ist ungültig.');
    }
    $frist = max(1, min(60, (int)$frist));
    $up = $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                         VALUES (?, ?, ?, ?, 'beitritte')
                         ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)");
    $up->execute(['beitritte_verwaltung_mnr', $mnr, 'text', 'Beitritte: MNr der Verwaltung (kommagetrennt)']);
    $up->execute(['beitritte_verwaltung_mail', $mail, 'text', 'Beitritte: Mailadresse der Verwaltung']);
    $up->execute(['beitritte_frist_tage', (string)$frist, 'number', 'Beitritte: Reaktionsfrist in Tagen']);
}

// ---------------------------------------------------------------- Rechte

function beitritte_ist_verwaltung($pdo, $user) {
    $mnrs = array_filter(array_map('trim', explode(',', beitritte_config($pdo)['verwaltung_mnr'])));
    $meine = trim((string)($user['membership_number'] ?? ''));
    return $meine !== '' && in_array($meine, $mnrs, true);
}

function beitritte_ist_assistenz($user) {
    return darf($user, 'beitritt.vorbereiten');
}

/** Vorstandsmitglieder und GF (aktiv >= 18): dürfen Einspruch erheben */
function beitritte_darf_einspruch($user) {
    return darf($user, 'beitritt.entscheiden');
}

/** Eintragen: Verwaltung und Assistenz */
function beitritte_darf_eintragen($pdo, $user) {
    return beitritte_ist_verwaltung($pdo, $user) || beitritte_ist_assistenz($user);
}

/** Obere Tabelle (laufende Vorgänge) sehen: Verwaltung, Assistenz, Vertraulich-Recht, Vorstand/GF */
function beitritte_darf_laufende_sehen($pdo, $user) {
    return beitritte_darf_eintragen($pdo, $user)
        || ($user['is_confidential'] ?? 0) == 1
        || beitritte_darf_einspruch($user)
        || darf($user, 'beitritt.sehen');
}

/** Menüpunkt und untere Tabelle (erfolgte Beitritte): Recht beitritt.sehen, Vorbereitende, Vorstand/GF, Verwaltung */
function beitritte_darf_tab_sehen($user, $pdo = null) {
    return darf($user, 'beitritt.sehen') || darf($user, 'beitritt.vorbereiten') || darf($user, 'beitritt.entscheiden')
        || ($pdo && beitritte_ist_verwaltung($pdo, $user));
}

// ---------------------------------------------------------------- Daten

/** Status: offen (Frist läuft), einspruch, beschluss (Beitritt gemäß Beschluss, Aufnahme möglich),
 *  kein_beitritt, frei (Frist abgelaufen, kein Einspruch), aufgenommen */
function beitritte_status(array $r) {
    if (!empty($r['aufgenommen_am'])) return 'aufgenommen';
    if (($r['ergebnis'] ?? '') === 'kein_beitritt') return 'kein_beitritt';
    if (($r['ergebnis'] ?? '') === 'beitritt') return 'beschluss';
    if (!empty($r['einspruch_von']) || !empty($r['einspruch_am'])) return 'einspruch';
    return (date('Y-m-d') > $r['einspruch_bis']) ? 'frei' : 'offen';
}

/** Laufende Vorgänge (nicht aufgenommen), sortiert nach Typ (Wiederaufnahme, Transfer, Gast), dann Frist */
function beitritte_laufende($pdo) {
    $st = $pdo->query("SELECT * FROM svbeitritte WHERE aufgenommen_am IS NULL AND (ergebnis IS NULL OR ergebnis <> 'kein_beitritt')
        ORDER BY FIELD(typ, 'wiederaufnahme', 'transfer', 'gast'), einspruch_bis, id");
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Aufnahmen der letzten 10 Wochen */
function beitritte_erfolgte($pdo) {
    $st = $pdo->prepare("SELECT * FROM svbeitritte WHERE aufgenommen_am IS NOT NULL AND aufgenommen_am >= ?
        ORDER BY FIELD(typ, 'wiederaufnahme', 'transfer', 'gast'), aufgenommen_am DESC, id DESC");
    $st->execute([date('Y-m-d', strtotime('-70 days'))]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Abgelehnte Beitritte (Kein Beitritt) der letzten 10 Wochen; sichtbar für aktiv > 13 sowie Verwaltung und Assistenz */
function beitritte_kein_beitritt($pdo, $user) {
    if ((int)($user['aktiv'] ?? 0) <= 13 && !beitritte_darf_eintragen($pdo, $user)) return [];
    $st = $pdo->prepare("SELECT * FROM svbeitritte WHERE ergebnis = 'kein_beitritt' AND aufgenommen_am IS NULL AND ergebnis_am >= ?
        ORDER BY ergebnis_am DESC, id DESC");
    $st->execute([date('Y-m-d', strtotime('-70 days'))]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Menüpunkt gelb? Nur für Vorstand/GF: Es steht eine Entscheidung an (Einspruch erhoben, Ergebnis noch offen)
 *  oder es gibt einen offenen Vorgang (Frist läuft, noch kein Einspruch) mit Eintrag bei "Erkenntnisse" */
function beitritte_menue_rot($pdo, $user) {
    if (!beitritte_darf_einspruch($user)) return false;
    try {
        beitritte_tabellen_sicherstellen($pdo);
        $st = $pdo->prepare("SELECT COUNT(*) FROM svbeitritte WHERE aufgenommen_am IS NULL AND (
                (einspruch_am IS NOT NULL AND ergebnis IS NULL)
                OR (einspruch_von IS NULL AND einspruch_am IS NULL AND einspruch_bis >= ? AND erkenntnisse IS NOT NULL AND TRIM(erkenntnisse) <> ''))");
        $st->execute([date('Y-m-d')]);
        return (int)$st->fetchColumn() > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Antragsteller des Vorstandsantrags: der Geschäftsführer (Rolle gf, sonst Funktion GF) */
function beitritte_gf_member($pdo) {
    $alle = get_all_members($pdo);
    foreach ($alle as $m) {
        if ((int)($m['aktiv'] ?? 0) === 18) return $m;
    }
    foreach ($alle as $m) {
        if (($m['funktion'] ?? '') === 'GF') return $m;
    }
    return null;
}

/** Schlüssel des Ressorts "Mitgliederverwaltung" in der Ressortliste (null, wenn es nicht existiert) */
function beitritte_ressort_id($pdo) {
    try {
        $st = $pdo->prepare("SELECT CAST(" . TABLE_RESSORTS_KEY . " AS CHAR) FROM " . TABLE_RESSORTS . " WHERE Ressort = ? LIMIT 1");
        $st->execute([BEITRITTE_RESSORT]);
        $id = $st->fetchColumn();
        return ($id === false || $id === '') ? null : $id;
    } catch (\Throwable $e) {
        return null;
    }
}

/** Gehört dieser Antrag zu einem Einspruch bei den Beitritten? */
function beitritte_ist_beitrittsantrag($pdo, $antrnr) {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM svbeitritte WHERE antrnr = ?");
        $st->execute([$antrnr]);
        return (int)$st->fetchColumn() > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

// ---------------------------------------------------------------- Aktionen (werfen Exceptions mit Klartext)

function beitritte_eintragen($pdo, $user, array $in) {
    if (!beitritte_darf_eintragen($pdo, $user)) throw new RuntimeException('Keine Berechtigung zum Eintragen.');
    $typ = $in['typ'] ?? '';
    if (!isset(beitritte_typen()[$typ])) throw new InvalidArgumentException('Bitte eine Art des Beitritts wählen.');
    $vorname = trim($in['vorname'] ?? ''); $name = trim($in['name'] ?? '');
    if ($vorname === '' || $name === '') throw new InvalidArgumentException('Vorname und Name sind erforderlich.');
    $zum = trim($in['gewuenscht_zum'] ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $zum);
    if (!$d || $d->format('Y-m-d') !== $zum) throw new InvalidArgumentException('Bitte das gewünschte Datum angeben.');
    $jahr = function ($v) { $v = trim((string)$v); return ($v !== '' && ctype_digit($v) && (int)$v >= 1900 && (int)$v <= 2200) ? (int)$v : null; };

    $frist = beitritte_config($pdo)['frist_tage'];
    $pdo->prepare("INSERT INTO svbeitritte (typ, vorname, name, plz, ort, mnr_verein, mitglied_von, mitglied_bis,
            gewuenscht_zum, erkenntnisse, rueckstaende, eingestellt_am, eingestellt_von, einspruch_bis)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)")
        ->execute([$typ, $vorname, $name, trim($in['plz'] ?? ''), trim($in['ort'] ?? ''), trim($in['mnr_verein'] ?? ''),
            $jahr($in['mitglied_von'] ?? ''), $jahr($in['mitglied_bis'] ?? ''), $zum,
            trim($in['erkenntnisse'] ?? ''), trim($in['rueckstaende'] ?? ''),
            $user['member_id'] ?? null, date('Y-m-d', strtotime('+' . $frist . ' days'))]);
    return (int)$pdo->lastInsertId();
}

/** Bearbeiten (nur Verwaltung): Stammdaten korrigieren, solange weder Einspruch noch Aufnahme vorliegen. Die Frist bleibt unverändert. */
function beitritte_aendern($pdo, $user, $id, array $in) {
    if (!beitritte_darf_eintragen($pdo, $user)) throw new RuntimeException('Bearbeiten ist nur Verwaltung und Assistenz möglich.');
    $r = beitritte_laden($pdo, $id);
    if (!in_array(beitritte_status($r), ['offen', 'frei'], true)) throw new RuntimeException('Dieser Vorgang kann nicht mehr bearbeitet werden.');
    $typ = $in['typ'] ?? '';
    if (!isset(beitritte_typen()[$typ])) throw new InvalidArgumentException('Bitte eine Art des Beitritts wählen.');
    $vorname = trim($in['vorname'] ?? ''); $name = trim($in['name'] ?? '');
    if ($vorname === '' || $name === '') throw new InvalidArgumentException('Vorname und Name sind erforderlich.');
    $zum = trim($in['gewuenscht_zum'] ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $zum);
    if (!$d || $d->format('Y-m-d') !== $zum) throw new InvalidArgumentException('Bitte das gewünschte Datum angeben.');
    $jahr = function ($v) { $v = trim((string)$v); return ($v !== '' && ctype_digit($v) && (int)$v >= 1900 && (int)$v <= 2200) ? (int)$v : null; };
    $pdo->prepare("UPDATE svbeitritte SET typ=?, vorname=?, name=?, plz=?, ort=?, mnr_verein=?, mitglied_von=?, mitglied_bis=?,
            gewuenscht_zum=?, erkenntnisse=?, rueckstaende=? WHERE id=?")
        ->execute([$typ, $vorname, $name, trim($in['plz'] ?? ''), trim($in['ort'] ?? ''), trim($in['mnr_verein'] ?? ''),
            $jahr($in['mitglied_von'] ?? ''), $jahr($in['mitglied_bis'] ?? ''), $zum,
            trim($in['erkenntnisse'] ?? ''), trim($in['rueckstaende'] ?? ''), (int)$id]);
}

function beitritte_laden($pdo, $id) {
    $st = $pdo->prepare("SELECT * FROM svbeitritte WHERE id = ?");
    $st->execute([(int)$id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) throw new RuntimeException('Eintrag nicht gefunden.');
    return $r;
}

/** Einspruch: markiert den Vorgang, benachrichtigt die Verwaltung und erzeugt den internen Vorstandsantrag */
function beitritte_einspruch($pdo, $user, $id) {
    if (!beitritte_darf_einspruch($user)) throw new RuntimeException('Einspruch ist nur Vorstand und GF möglich.');
    $r = beitritte_laden($pdo, $id);
    if (beitritte_status($r) !== 'offen') throw new RuntimeException('Einspruch ist nicht mehr möglich (Frist abgelaufen, bereits Einspruch oder aufgenommen).');

    $typen = beitritte_typen();
    $t = $typen[$r['typ']] ?? [$r['typ'], $r['typ'], 'Dem Antrag'];
    $wer = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $person = trim($r['vorname'] . ' ' . $r['name']);
    $mnr = trim((string)$r['mnr_verein']);

    // Antragsteller ist der GF (Ersatz: die Person, die Einspruch erhebt); Ressort und Verantwortlicher sind vorgegeben
    $gf = beitritte_gf_member($pdo);
    $antragsteller = $gf ? $gf['member_id'] : $user['member_id'];
    $ressort = beitritte_ressort_id($pdo);

    require_once __DIR__ . '/antragsnummer_helper.php';
    $pdo->beginTransaction();
    try {
        $antrnr = sv_naechste_antragsnummer($pdo, 'A');
        $titel = trim($t[1] . ' ' . $person . ' ' . $mnr);
        $beschluss = trim($t[2] . ' ' . $person . ' ' . $mnr) . ' wird zugestimmt';
        $begr = 'Einspruch von ' . $wer . ' am ' . date('d.m.Y H:i') . ' gegen die ' . $t[0] . '.';
        if (trim((string)$r['erkenntnisse']) !== '') $begr .= "\nErkenntnisse: " . trim($r['erkenntnisse']);
        if (trim((string)$r['rueckstaende']) !== '')  $begr .= "\nZahlungsrückstände: " . trim($r['rueckstaende']);

        // Entwurf (Nummer mit A, intern, Vorstandsabstimmung): GF oder Admin stellen ihn zur Abstimmung ein
        $pdo->prepare("INSERT INTO " . TABLE_ANTRAEGE . " (antrnr, antrst, bart, int_ext, verein, ressort1, verant, titel, beschluss, begr, fin, lzugriff)
                       VALUES (?, ?, 'B', 'i', 'V', ?, ?, ?, ?, ?, '0', NOW())")
            ->execute([$antrnr, $antragsteller, $ressort, BEITRITTE_VERANTWORTLICH, $titel, $beschluss, $begr]);

        $pdo->prepare("UPDATE svbeitritte SET einspruch_von = ?, einspruch_name = ?, einspruch_am = NOW(), antrnr = ? WHERE id = ? AND einspruch_von IS NULL")
            ->execute([$user['member_id'], $wer, $antrnr, (int)$id]);
        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // Protokoll und Mail an die Verwaltung (Fehler dabei stoppen den Einspruch nicht)
    try {
        if (!function_exists('protokoll')) require_once __DIR__ . '/protokoll_helper.php';
        list($pm, $pk) = get_protokoll_user($user);
        protokoll($pdo, $pm, $pk, 'Beitritt-Einspruch', $person . ' (' . $t[0] . ') -> Antrag ' . $antrnr);
    } catch (\Throwable $e) { error_log('beitritte: Protokoll: ' . $e->getMessage()); }
    try {
        if (!function_exists('multipartmail')) require_once __DIR__ . '/mail_functions.php';
        $mail = beitritte_config($pdo)['verwaltung_mail'];
        $text = 'Keine Aufnahme des ' . $r['vorname'] . ', ' . $r['name'] . ', ' . ($mnr !== '' ? $mnr : '(ohne MNr/Verein)')
              . ' - das bedarf einer Vorstandsentscheidung.' . "\n\n"
              . 'Art: ' . $t[0] . "\nEinspruch durch: " . $wer . "\nInterner Antrag: " . $antrnr . "\n";
        multipartmail($mail, 'Beitritte: Einspruch gegen ' . $t[0] . ' ' . $person, $text);
    } catch (\Throwable $e) { error_log('beitritte: Mail: ' . $e->getMessage()); }
    return $antrnr;
}

/** "Aufnahme erfolgt" (nur Verwaltung, nur nach Fristablauf ohne Einspruch) */
function beitritte_aufnahme_erfolgt($pdo, $user, $id) {
    if (!beitritte_darf_eintragen($pdo, $user)) throw new RuntimeException('Nur Verwaltung und Assistenz können die Aufnahme bestätigen.');
    $r = beitritte_laden($pdo, $id);
    if (!in_array(beitritte_status($r), ['frei', 'beschluss'], true)) throw new RuntimeException('Die Aufnahme ist noch nicht freigegeben.');
    $pdo->prepare("UPDATE svbeitritte SET aufgenommen_am = CURDATE(), aufgenommen_von = ? WHERE id = ? AND aufgenommen_am IS NULL")
        ->execute([$user['member_id'], (int)$id]);
}

/** Ergebnis nach einem Einspruch eintragen (Verwaltung/Assistenz): 'kein_beitritt' oder 'beitritt' mit Beschlussnummer (VS...) */
function beitritte_ergebnis($pdo, $user, $id, $ergebnis, $beschluss = '') {
    if (!beitritte_darf_eintragen($pdo, $user)) throw new RuntimeException('Keine Berechtigung.');
    $r = beitritte_laden($pdo, $id);
    if (beitritte_status($r) !== 'einspruch') throw new RuntimeException('Ein Ergebnis kann nur nach einem Einspruch eingetragen werden.');
    $text = '';
    if ($ergebnis === 'beitritt') {
        $text = strtoupper(trim((string)$beschluss));
        if (!preg_match('/^VS\\S{1,97}$/', $text)) throw new InvalidArgumentException('Bitte die Beschlussnummer angeben (beginnt mit VS, z. B. VS26120101).');
    } elseif ($ergebnis !== 'kein_beitritt') {
        throw new InvalidArgumentException('Bitte „Kein Beitritt“ oder „Beitritt gemäß Beschluss“ wählen.');
    }
    $pdo->prepare("UPDATE svbeitritte SET ergebnis = ?, ergebnis_text = ?, ergebnis_am = CURDATE(), ergebnis_von = ? WHERE id = ?")
        ->execute([$ergebnis, $text !== '' ? $text : null, $user['member_id'] ?? null, (int)$id]);
    try {
        if (!function_exists('protokoll')) require_once __DIR__ . '/protokoll_helper.php';
        list($pm, $pk) = get_protokoll_user($user);
        protokoll($pdo, $pm, $pk, 'Beitritt-Ergebnis', trim($r['vorname'] . ' ' . $r['name']) . ': '
            . ($ergebnis === 'beitritt' ? 'Beitritt gemäß Beschluss ' . $text : 'Kein Beitritt'));
    } catch (\Throwable $e) { error_log('beitritte: Protokoll: ' . $e->getMessage()); }
}

/** Versehentlich eingetragenen Vorgang löschen (nur Verwaltung/Assistenz, solange noch kein Einspruch/keine Aufnahme) */
function beitritte_loeschen($pdo, $user, $id) {
    if (!beitritte_darf_eintragen($pdo, $user)) throw new RuntimeException('Keine Berechtigung.');
    $r = beitritte_laden($pdo, $id);
    if (!in_array(beitritte_status($r), ['offen', 'frei'], true)) throw new RuntimeException('Dieser Vorgang kann nicht mehr gelöscht werden.');
    $pdo->prepare("DELETE FROM svbeitritte WHERE id = ?")->execute([(int)$id]);
}
