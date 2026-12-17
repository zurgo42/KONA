<?php
/**
 * freigaben_helper.php - Modul "Zahlungsfreigaben" (Übernahme aus dem alten VTool)
 *
 * Ablauf: Die Kasse holt Abrechnungen aus der externen Mitgliederdatenbank (IQPlus-Schnittstelle, täglich per
 * Pseudo-Cron oder per Knopf) in die Tabellen fatkopf/fatposi, stellt ausgewählte Vorgänge als Freigabe ein
 * (Tabelle freigabe), bis zu 6 Freigebende geben frei (f1..f6 = member_id, Votum vf1..vf6, Datum df1..df6) und die
 * Kasse markiert den Vorgang als bezahlt oder storniert ihn.
 *
 * Die Tabellen heißen und sind aufgebaut wie im alten VTool, damit die Altdaten unverändert weiterverwendet
 * werden können (Neuinstallationen legen sie gleich an). Altdaten enthalten Texte teils als HTML-Entities
 * (&auml; usw.); fg_h()/fg_text() zeigen beide Formen korrekt an. SEPA-/Datev-Export und Kontierung sind bewusst
 * nicht übernommen.
 *
 * Modulschalter: 'freigaben' (module_config.php, Vorgabe aus). Zugangsdaten der Schnittstelle gehören in die
 * config.php (nicht ins Repo): IQPLUS_BENUTZER, IQPLUS_PASSWORT, IQPLUS_ZIP_PASSWORT, optional IQPLUS_URL.
 * Bleibt PHP-7.4-kompatibel.
 */

const FG_SCHWELLE_VORGABE = 600;   // Ab diesem Betrag (Euro) kommt zusätzlich der Finanzvorstand dazu
const FG_VOTEN = ['o' => 'o - offen', 'F' => 'F - Freigabe', 'P' => 'P - Prüfungsbedarf', 'X' => 'X - keine Freigabe', 'N' => 'N - nicht zuständig'];

// ---------------------------------------------------------------- Tabellen

/** Spaltenliste "name:typ" -> SQL (v<n>=varchar, d=double, t=text, b=blob) */
function fg_spalten_sql($spec) {
    $out = [];
    foreach (explode(',', $spec) as $s) {
        list($n, $t) = explode(':', trim($s));
        if ($t === 'd') $typ = 'DOUBLE'; elseif ($t === 't') $typ = 'TEXT'; elseif ($t === 'b') $typ = 'BLOB';
        else $typ = 'VARCHAR(' . (int)substr($t, 1) . ')';
        $out[] = "`$n` $typ DEFAULT NULL";
    }
    return $out;
}

/** Legt freigabe, fatkopf, fatposi und freigabezuord an, falls es sie noch nicht gibt (Altdaten bleiben unberührt) */
function freigaben_tabellen_sicherstellen(PDO $pdo) {
    static $done = false;
    if ($done) return;

    $fg = ['belegnr:v16', 'ereignr:v32', 'feld2:v16', 'stichwort:v64', 'betrag:v16', 'bemerkung:t', 'skonto:v8', 'termin:v16', 'bezahlt:v16', 'feld1:v64'];
    // Hinweis: Die Altspalten des früheren Freigabetools (v1..v15, gf1.. usw. je Person) werden hier nicht neu angelegt;
    // in bestehenden Datenbanken bleiben sie unberührt und die Altdaten werden über f1..f6/vf1..vf6 gelesen.
    for ($i = 1; $i <= 6; $i++) $fg[] = "f$i:i";
    for ($i = 1; $i <= 6; $i++) $fg[] = "vf$i:v1";
    for ($i = 1; $i <= 6; $i++) $fg[] = "df$i:v32";
    foreach (['vorab:v32', 'vvorab:v1', 'dvorab:v32', 'wer:v1', 'ktoinhab:t', 'iban:v30', 'bic:v11', 'zweck:t', 'bschl:v8',
              'kto1:v8', 'tb1:v10', 'kto2:v8', 'tb2:v10', 'kto3:v8', 'tb3:v10', 'kto4:v8', 'tb4:v10', 'kto5:v8', 'tb5:v10',
              'gkto:v8', 'kst:v8', 'kst2:t', 'datumscan:v32', 'scan1:v64', 'scan2:v64', 'scan3:v64', 'scan4:v64', 'folge:v8', 'log:v32'] as $c) $fg[] = $c;
    $sql = [];
    foreach ($fg as $s) {
        list($n, $t) = explode(':', $s);
        if ($t === 'i') $sql[] = "`$n` INT DEFAULT NULL"; else $sql = array_merge($sql, fg_spalten_sql($s));
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS freigabe (" . implode(', ', $sql) . ",
        KEY idx_belegnr (belegnr), KEY idx_ereignr (ereignr), KEY idx_bezahlt (bezahlt), KEY idx_feld2 (feld2)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $kopf = 'ereignr:v50,kopfart:v2,auflaufnr:v35,aufdatum:v20,kdnr:v20,kdanrede:v35,kdname:v64,abteilung:v35,kdstrasse:v48,postfach:v10,kdplz:v8,kdort:v30,kdtel:v20,'
        . 'gesamt:d,ausgleich:b,ofbetrag:d,erbetrag:d,institut:v30,bezahldat:v20,liefdat:v20,zahlung3:v100,zahlung4:v100,anfahrt:d,aufttext1:v60,aufttext2:v60,aufttext3:v60,'
        . 'besttel:b,anrede:v40,vermerk:t,mwstsatz:d,kdanfrage:v20,lrefnr:d,lkunde:d,lstandort:d,llupdat:v20,llupdatso:t,llupdatku:d,updatevon:v20,anlageam:v20,anlagevon:v20,'
        . 'dta:b,land:v25,erid:v3,gbereich:d,belegart:v3,gjahr:v4,referenz:v10,waehrung:v10,stkennz:v10,buchdatum:v20,belegnr:v20,bank:v40,kto:v11,blz:v8,ktoinhab:v64,'
        . 'ccinhaber:v40,ccnr:v16,ccablauf:v20,cctyp:d,bezahlart:d,kontgrp:v10,nrwe:v20,nrag:v20,status:v1,fatart:v4,accstatus:v1,nrvertrag:d,sovertrag:d,kuvertrag:d,'
        . 'leistvon:v64,leistbis:v20,faelligam:v20,mahnstufe1:v20,mahnstufe2:v20,rgart:d,empfbank:v40,empfkto:v11,empfblz:v8,empfname:t,empfiban:v34,empfbic:v14,empfpaypal:v35,'
        . 'rgfuss:t,vsprache:v10,gsnr:v30,mahnstufe3:v20,ustidnr:v20,bezahlstat:d,funktion:t,freigabe:b,freigabam:v20,freigabvon:v20,auszahlung:b,formtitel:v127,iban:v34,bic:v14,'
        . 'nrfilt:d,sofilt:d,kufilt:d,nrgs:d,sogs:d,kugs:d,nrgstyp:d,versand:d,vaarnrmea:d,vaarsomea:d,vaarkumea:d,persanz:d,grpebene:v10,mandatsid:v35,gid:v35,onlinevon:v20,'
        . 'onlinebis:v20,einrmax:d,lssequenz:d,bezahlinfo:t,nrvertret:d,sovertret:d,kuvertret:d,erstatverz:v16,preisbasis:v4,verwend1:t,verwend2:t,beitrart:v4,erledigt:v1,faktart:v4,rggrund:t,kdinstitut:t';
    $pdo->exec("CREATE TABLE IF NOT EXISTS fatkopf (" . implode(', ', fg_spalten_sql($kopf)) . ", KEY idx_ereignr (ereignr), KEY idx_erledigt (erledigt)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $posi = 'ereignr:v50,menge:d,name:t,epreisexcl:d,epreisincl:d,rabatt:d,mwst:b,hek:d,liefinfo:t,lrefnr:d,lkunde:d,lstandort:d,llupdat:v20,llupdatso:d,llupdatku:d,updatevon:v20,'
        . 'anlageam:v20,anlagevon:v20,erid:v3,gbereich:d,bestellnr:v20,bestellpos:d,materialnr:v20,sollhaben:v1,mengeneinh:v10,kostenst:v10,sachkto:v10,projektnr:v10,kopfart:v2,'
        . 'nrgs:d,sogs:d,kugs:d,nrgstyp:d,posnr:d,postyp:v4,brelevanz:v1,vbereich:v4,werk:v4,profitcent:v10,vkbuero:v4,status:v1,verwert:d,ergebobj:v10,belegdat:v32,peinheit:d,'
        . 'nrereignis:d,soereignis:d,kuereignis:d,mwstsatz:d,kstnr:d,belegnr:d,optionnr:d,erstattmax:d,nrkstart:d,sokstart:d,kukstart:v1,leistvon:v20,leistbis:v20,erledigt:v1';
    $pdo->exec("CREATE TABLE IF NOT EXISTS fatposi (" . implode(', ', fg_spalten_sql($posi)) . ", KEY idx_ereignr (ereignr)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS freigabezuord (
        ID INT NOT NULL AUTO_INCREMENT PRIMARY KEY COMMENT 'lfdNr',
        feld VARCHAR(16) DEFAULT NULL COMMENT 'wo steht das Stichwort (Spalte in fatkopf)',
        inhalt VARCHAR(16) DEFAULT NULL COMMENT 'Inhalt (Anfang) des Stichworts',
        besch VARCHAR(16) DEFAULT NULL COMMENT 'Beschreibung',
        freigebender INT DEFAULT NULL COMMENT 'member_id des fachlich Freigebenden',
        platz INT DEFAULT NULL COMMENT 'Rang des Freigebenden (1..6)',
        wer VARCHAR(1) DEFAULT NULL COMMENT 'Verein oder Stiftung',
        kto1 VARCHAR(8) DEFAULT NULL, kst VARCHAR(8) DEFAULT NULL, kst2 VARCHAR(8) DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Indizes in bestehenden (Alt-)Tabellen ergänzen: beschleunigt Listen und Suche (einmalig; Fehler sind unkritisch)
    try {
        $have = [];
        foreach ($pdo->query("SHOW INDEX FROM freigabe")->fetchAll(PDO::FETCH_ASSOC) as $ix) $have[$ix['Column_name']] = true;
        foreach (['belegnr', 'bezahlt', 'feld2', 'ereignr'] as $col) if (empty($have[$col])) $pdo->exec("ALTER TABLE freigabe ADD KEY idx_$col ($col)");
        $have = [];
        foreach ($pdo->query("SHOW INDEX FROM fatposi")->fetchAll(PDO::FETCH_ASSOC) as $ix) $have[$ix['Column_name']] = true;
        if (empty($have['ereignr'])) $pdo->exec("ALTER TABLE fatposi ADD KEY idx_ereignr (ereignr)");
    } catch (\Throwable $e) { error_log('freigaben: Index: ' . $e->getMessage()); }
    $done = true;
}

// ---------------------------------------------------------------- Einstellungen

function freigaben_config($pdo) {
    $c = ['schwelle' => FG_SCHWELLE_VORGABE, 'import_mail' => '', 'import_aktiv' => '0', 'letzter_import' => '', 'offene_jahre' => '2', 'beleg_verzeichnis' => ''];
    try {
        $st = $pdo->query("SELECT config_key, config_value FROM svconfig WHERE config_key LIKE 'freigaben\\_%'");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $k = substr($r['config_key'], 10);
            if (isset($c[$k]) && trim((string)$r['config_value']) !== '') $c[$k] = trim($r['config_value']);
        }
    } catch (\Throwable $e) { /* Vorgaben */ }
    $c['schwelle'] = max(0, (float)$c['schwelle']);
    $c['offene_jahre'] = max(0, (int)$c['offene_jahre']);
    return $c;
}

function freigaben_config_setzen($pdo, $key, $wert, $beschr) {
    $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                   VALUES (?, ?, 'text', ?, 'freigaben') ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)")
        ->execute(['freigaben_' . $key, (string)$wert, $beschr]);
}

function freigaben_config_speichern($pdo, $schwelle, $mail, $import_aktiv = false, $offene_jahre = null, $beleg_verzeichnis = null) {
    $mail = trim($mail);
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Die Mailadresse für den Importbericht ist ungültig.');
    $schwelle = (float)str_replace(',', '.', (string)$schwelle);
    if ($schwelle < 0) throw new InvalidArgumentException('Die Betragsgrenze darf nicht negativ sein.');
    freigaben_config_setzen($pdo, 'schwelle', $schwelle, 'Freigaben: ab diesem Betrag zusätzlich Finanzvorstand');
    freigaben_config_setzen($pdo, 'import_aktiv', $import_aktiv ? '1' : '0', 'Freigaben: Datenimport eingeschaltet');
    freigaben_config_setzen($pdo, 'import_mail', $mail, 'Freigaben: Empfänger des Importberichts');
    if ($beleg_verzeichnis !== null) freigaben_config_setzen($pdo, 'beleg_verzeichnis', trim((string)$beleg_verzeichnis), 'Freigaben: Verzeichnis der Belege (leer = SCANS_DIR aus config.php)');
    if ($offene_jahre !== null) freigaben_config_setzen($pdo, 'offene_jahre', max(0, (int)$offene_jahre), 'Freigaben: Offene Vorgänge der letzten n Jahre zeigen (0 = alle)');
}

require_once __DIR__ . '/rechte_helper.php';

// ---------------------------------------------------------------- Rechte (Katalog in rechte_helper.php: freigabe.*; Flags is_kasse, is_pruefung)

function fg_aktiv($u) { return (int)($u['aktiv'] ?? 0); }

/** Kasse (Flag is_kasse, auch Admin); Rechte siehe rechte_helper.php: freigabe.kasse */
function freigaben_ist_kasse($u) {
    return darf($u, 'freigabe.kasse');
}
/** Kasse im engeren Sinn (Flag is_kasse) - ohne Admin */
function freigaben_ist_kasse_streng($u) {
    return !empty($u['is_kasse']);
}
/** Importierte Daten: nur Kasse und User mit Admin-Flag */
function freigaben_darf_import($u) {
    return darf($u, 'freigabe.import');
}
/** Eigene Freigaben bearbeiten */
function freigaben_darf_freigeben($u) {
    return darf($u, 'freigabe.freigeben');
}
/** Liste "Zahlungen zeigen" */
function freigaben_darf_liste($u) {
    return darf($u, 'freigabe.liste');
}
/** Darf alle Vorgänge sehen (nicht nur die eigenen) */
function freigaben_sieht_alle($u) {
    return darf($u, 'freigabe.alle_sehen');
}
/** Weitere Freigebende eintragen: jeder, der in dem Vorgang selbst als Freigebender steht (die Aufrufer arbeiten nur mit den eigenen Vorgängen) */
function freigaben_darf_zusaetzliche($u) { return freigaben_darf_freigeben($u); }
function freigaben_darf_tab_sehen($u) { return freigaben_darf_liste($u) || freigaben_ist_ehemalig($u); }
/** Ehemalige (Vx/Rx/Xx) sehen nur noch ihre früheren eigenen Freigaben (nur lesen) */
function freigaben_ist_ehemalig($u) {
    require_once __DIR__ . '/tabrechte_helper.php';
    return sv_ist_ehemalig($u);
}
/** Menüpunkt "Freigaben" in der Hauptleiste */
function freigaben_menue_sichtbar($u) { return darf($u, 'freigabe.liste') || freigaben_ist_ehemalig($u); }

// ---------------------------------------------------------------- Hilfsfunktionen

/** Text anzeigen: Altdaten mit HTML-Entities und Neudaten einheitlich, immer sicher escaped */
function fg_h($v) {
    return htmlspecialchars(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
}
/** Wie fg_h(), erlaubt aber <br> als Zeilenumbruch (so sind die Bemerkungen aufgebaut) */
function fg_text($v) {
    $t = html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('#<br\s*/?>#i', "\n", $t);
    return str_replace("\n", '<br>', htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
}
/** Eingabe säubern: Steuerzeichen, 4-Byte-Zeichen (Tabellen sind teils utf8mb3) und Überlänge entfernen */
function fg_clean($v, $max = 0) {
    $v = (string)$v;
    if (function_exists('mb_check_encoding') && !mb_check_encoding($v, 'UTF-8')) $v = utf8_encode($v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v);
    $v = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $v);
    $v = trim($v);
    return $max > 0 ? mb_substr($v, 0, $max) : $v;
}
/** Datum im DB-Format des alten Tools: 2026.12.14 - 09:30 ; dw(): 14.12.2026 */
function fg_jetzt() { return date('Y.m.d - H:i'); }
function fg_heute() { return date('Y.m.d'); }
/** Datum und Uhrzeit für Bemerkungen: TT.MM.JJJJ HH:MM (Altbemerkungen behalten ihr reines Datum) */
function fg_dwz() { return date('d.m.Y H:i'); }
function fg_dw($d) {
    $d = trim((string)$d);
    if (strlen($d) < 10 || substr($d, 2, 1) === '.') return $d;
    return substr($d, 8, 2) . '.' . substr($d, 5, 2) . '.' . substr($d, 0, 4);
}
/** Deutsches Datum -> DB-Format (leer, wenn ungültig) */
function fg_dv($d) {
    $d = trim((string)$d);
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $d, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return sprintf('%04d.%02d.%02d', $m[3], $m[2], $m[1]);
    if (preg_match('/^(\d{4})[.\-](\d{2})[.\-](\d{2})/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return $m[1] . '.' . $m[2] . '.' . $m[3];
    return '';
}
function fg_betrag($v) { return (float)str_replace(',', '.', str_replace(' ', '', (string)$v)); }
function fg_euro($v) { return number_format(is_numeric($v) ? (float)$v : fg_betrag($v), 2, ',', '.'); }

/** Text auf die tatsächliche Spaltenlänge kürzen (Alt-Tabellen haben teils kürzere Spalten als neu angelegte) */
function fg_kuerzen($pdo, $spalte, $wert, $tabelle = 'freigabe') {
    static $len = [];
    $k = $tabelle . '.' . $spalte;
    if (!isset($len[$k])) {
        try {
            $st = $pdo->prepare("SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $st->execute([$tabelle, $spalte]);
            $len[$k] = (int)$st->fetchColumn();
        } catch (\Throwable $e) { $len[$k] = 0; }
    }
    $wert = (string)$wert;
    return ($len[$k] > 0 && mb_strlen($wert) > $len[$k]) ? mb_substr($wert, 0, $len[$k]) : $wert;
}

/** Anzeigename einer member_id (mit Cache) */
function fg_name($pdo, $id) {
    static $cache = [];
    $id = (int)$id;
    if ($id <= 0) return '';
    if (!isset($cache[$id])) {
        $m = function_exists('get_member_by_id') ? get_member_by_id($pdo, $id) : null;
        $cache[$id] = $m ? trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? '')) : ('ID ' . $id);
    }
    return $cache[$id];
}

/** Ist der Beleg ein vom System erzeugter Eigenbeleg (....001.pdf)? */
function fg_ist_eigenbeleg($datei) { return (bool)preg_match('/\.001\.pdf$/i', (string)$datei); }

/** Verzeichnis der Belege: Admin-Einstellung (absolut oder relativ zum Programmverzeichnis, z. B. ../Scans), sonst SCANS_DIR; '' wenn nichts bekannt */
function freigaben_beleg_dir($pdo) {
    $v = trim((string)freigaben_config($pdo)['beleg_verzeichnis']);
    if ($v === '') return defined('SCANS_DIR') ? rtrim(SCANS_DIR, '/\\') : '';
    if (!preg_match('~^(/|[A-Za-z]:[\\\\/])~', $v)) $v = __DIR__ . '/' . $v;
    return rtrim($v, '/\\');
}
function fg_scan_link($datei) { return 'download_scan.php?f=' . rawurlencode($datei); }

/** Neue Belegnummer BNr<Jahr><laufende Nummer>; die Nummer läuft über die Jahre weiter wie im alten Tool */
function freigaben_belegnr_neu($pdo) {
    $n = (int)$pdo->query("SELECT MAX(CAST(SUBSTRING(belegnr, 8) AS UNSIGNED)) FROM freigabe WHERE belegnr LIKE 'BNr%'")->fetchColumn();
    return 'BNr' . date('Y') . ($n + 1);
}

function fg_protokoll($pdo, $user, $was, $text) {
    try {
        if (!function_exists('protokoll')) require_once __DIR__ . '/protokoll_helper.php';
        list($pm, $pk) = get_protokoll_user($user);
        protokoll($pdo, $pm, $pk, $was, $text);
    } catch (\Throwable $e) { error_log('freigaben: Protokoll: ' . $e->getMessage()); }
}

// ---------------------------------------------------------------- Abfragen

/** SQL-Bedingung: Person ist bei f1..f6 eingetragen (optional mit Votum aus $voten) */
function fg_bedingung_person($id, array $voten = []) {
    $id = (int)$id; $teile = [];
    for ($i = 1; $i <= 6; $i++) {
        $t = "f$i = $id";
        if ($voten) $t .= " AND vf$i IN ('" . implode("','", array_map(function ($v) { return preg_replace('/[^A-Za-z]/', '', $v); }, $voten)) . "')";
        $teile[] = "($t)";
    }
    return '(' . implode(' OR ', $teile) . ')';
}

function freigaben_meine_offenen($pdo, $user) {
    $st = $pdo->query("SELECT * FROM freigabe WHERE feld2 > '2019.10.01' AND " . fg_bedingung_person($user['member_id'], ['o', 'P']) . " ORDER BY feld2 ASC, belegnr ASC");
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function freigaben_meine_wartenden($pdo, $user) {
    $st = $pdo->query("SELECT * FROM freigabe WHERE " . fg_bedingung_person($user['member_id'], ['F']) . " AND bezahlt IS NULL ORDER BY belegnr DESC LIMIT 100");
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function freigaben_meine_erledigten($pdo, $user) {
    $st = $pdo->query("SELECT * FROM freigabe WHERE " . fg_bedingung_person($user['member_id']) . " AND bezahlt IS NOT NULL AND bezahlt NOT IN ('X','V') ORDER BY belegnr DESC LIMIT 20");
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function freigaben_alle_offenen($pdo) {
    // Nur die letzten n Jahre (Admin-Einstellung, Vorgabe 2); leere Datensätze ohne Datum bleiben sichtbar
    $jahre = freigaben_config($pdo)['offene_jahre'];   // 0 = alles zeigen
    $ab = $jahre > 0 ? date('Y.m.d', strtotime('-' . $jahre . ' years')) : '';
    $st = $pdo->prepare("SELECT * FROM freigabe WHERE bezahlt IS NULL" . ($ab !== '' ? " AND (feld2 IS NULL OR feld2 = '' OR feld2 >= ?)" : "") . " ORDER BY belegnr DESC LIMIT 1000");
    $st->execute($ab !== '' ? [$ab] : []);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (function_exists('freigaben_iq_vorladen')) freigaben_iq_vorladen($pdo, array_column($rows, 'ereignr'));
    return $rows;
}
/** Anzahl der eigenen offenen Freigaben (Menüanzeige) */
function freigaben_anzahl_offen($pdo, $user) {
    try {
        freigaben_tabellen_sicherstellen($pdo);
        return (int)$pdo->query("SELECT COUNT(*) FROM freigabe WHERE feld2 > '2019.10.01' AND bezahlt IS NULL AND " . fg_bedingung_person($user['member_id'], ['o', 'P']))->fetchColumn();
    } catch (\Throwable $e) { return 0; }
}

/** Liste "Zahlungen zeigen": $f = start, ende (DB-Format), stichwort, in (array empf/stichw/bemerk), nur_eigene, auch_offene, auf */
function freigaben_liste($pdo, $user, array $f) {
    $w = ['feld2 >= ?', 'feld2 <= ?']; $p = [$f['start'], $f['ende'] . 'z'];
    $w[] = $f['auch_offene'] ? "(bezahlt IS NULL OR bezahlt <> 'X')" : "(bezahlt IS NOT NULL AND bezahlt <> 'X')";
    $s = trim($f['stichwort']);
    if (mb_strlen($s) >= 3) {
        $or = [];
        $varianten = array_unique([$s, htmlentities($s, ENT_QUOTES, 'UTF-8')]);
        foreach ($varianten as $v) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v) . '%';
            if (in_array('empf', $f['in'], true))    { $or[] = 'scan1 LIKE ?'; $p[] = $like; $or[] = 'ktoinhab LIKE ?'; $p[] = $like; }
            if (in_array('stichw', $f['in'], true))  { $or[] = 'stichwort LIKE ?'; $p[] = $like; }
            if (in_array('bemerk', $f['in'], true))  { $or[] = 'bemerkung LIKE ?'; $p[] = $like; }
        }
        if ($or) $w[] = '(' . implode(' OR ', $or) . ')';
    }
    if ($f['nur_eigene']) $w[] = fg_bedingung_person($user['member_id']);
    $sql = "SELECT * FROM freigabe WHERE " . implode(' AND ', $w) . " ORDER BY feld2 " . ($f['auf'] ? 'ASC' : 'DESC') . ", belegnr " . ($f['auf'] ? 'ASC' : 'DESC') . " LIMIT 2000";
    $st = $pdo->prepare($sql); $st->execute($p);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// ---------------------------------------------------------------- Freigabe-Aktionen

/** Eigene Voten, Bemerkungen und zusätzliche Freigebende speichern. $votes/$bem/$zus: belegnr => Wert */
function freigaben_speichern($pdo, $user, array $votes, array $bem, array $zus) {
    $me = (int)$user['member_id'];
    $n = 0;
    foreach (freigaben_meine_offenen($pdo, $user) as $z) {
        $b = $z['belegnr']; $set = []; $par = [];
        $v = isset($votes[$b]) ? substr((string)$votes[$b], 0, 1) : '';
        for ($i = 1; $i <= 6; $i++) {
            if ((int)$z["f$i"] === $me && $v !== '' && isset(FG_VOTEN[$v]) && $v !== $z["vf$i"]) {
                $set[] = "vf$i = ?"; $par[] = $v;
                if ($v !== 'o') { $set[] = "df$i = ?"; $par[] = fg_jetzt(); }
            }
        }
        if (freigaben_darf_zusaetzliche($user) && !empty($zus[$b]) && (int)$zus[$b] > 0) {
            $zid = (int)$zus[$b]; $schon = false;
            for ($i = 1; $i <= 6; $i++) if ((int)$z["f$i"] === $zid) $schon = true;
            if (!$schon && function_exists('get_member_by_id') && get_member_by_id($pdo, $zid)) {
                for ($i = 1; $i <= 6; $i++) {
                    if ((string)$z["f$i"] === '' || $z["f$i"] === null) { $set[] = "f$i = ?"; $par[] = $zid; $set[] = "vf$i = 'o'"; break; }
                }
            }
        }
        $text = fg_clean($bem[$b] ?? '', 2000);
        if (mb_strlen($text) > 1) {
            $set[] = "bemerkung = ?";
            $par[] = (string)$z['bemerkung'] . ((string)$z['bemerkung'] !== '' ? '<br>' : '') . fg_dwz() . ' ' . fg_name($pdo, $me) . ': ' . $text;
        }
        if ($set) {
            $par[] = $b;
            $pdo->prepare("UPDATE freigabe SET " . implode(', ', $set) . " WHERE belegnr = ?")->execute($par);
            fg_protokoll($pdo, $user, 'Freigabe', $b . ' ' . ($v !== '' ? $v : 'Bemerkung'));
            $n++;
        }
    }
    return $n;
}

/** Alle Freigebenden haben F gesetzt? (und mindestens einer ist eingetragen) / hat jemand X gesetzt? */
function freigaben_stand(array $z) {
    $anz = 0; $alle_f = true; $x = false;
    for ($i = 1; $i <= 6; $i++) {
        if ((string)$z["f$i"] === '' || $z["f$i"] === null || (int)$z["f$i"] === 0) continue;
        $anz++;
        if ($z["vf$i"] === 'X') $x = true;
        // "N" (nicht zuständig) zählt nicht mit
        if ($z["vf$i"] !== 'F' && $z["vf$i"] !== 'N') $alle_f = false;
    }
    return ['anzahl' => $anz, 'alle_frei' => $anz > 0 && $alle_f, 'abgelehnt' => $x];
}

/** Leerer Datensatz: nicht bezahlt, nicht importiert, ohne Stichwort, Betrag, Belege und abgegebene Voten (nur solche dürfen gelöscht werden) */
function freigaben_ist_leer(array $z) {
    if ((string)$z['bezahlt'] !== '' || strlen(trim((string)$z['ereignr'])) > 0) return false;
    if (trim((string)$z['stichwort']) !== '' || fg_betrag($z['betrag']) > 0) return false;
    for ($i = 1; $i <= 4; $i++) if (strlen((string)($z["scan$i"] ?? '')) > 0) return false;
    for ($i = 1; $i <= 6; $i++) if (in_array((string)$z["vf$i"], ['F', 'X', 'P', 'N'], true)) return false;
    return true;
}

/** Kasse: leeren Datensatz löschen */
function freigaben_loeschen($pdo, $user, $belegnr) {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $belegnr = (string)$belegnr;
    if ($belegnr === '') return freigaben_leere_ohne_belegnr_loeschen($pdo, $user);
    $z = freigaben_laden($pdo, $belegnr);
    if (!$z) throw new RuntimeException('Beleg ' . $belegnr . ' nicht gefunden.');
    if (!freigaben_ist_leer($z)) throw new RuntimeException($belegnr . ' ist nicht leer (Angaben, Belege, Voten oder Zahlung vorhanden) und kann nicht gelöscht werden.');
    $pdo->prepare("DELETE FROM freigabe WHERE belegnr = ? AND bezahlt IS NULL")->execute([$belegnr]);
    fg_protokoll($pdo, $user, 'Freigabe-Loeschen', $belegnr);
}

/** Leere Datensätze ohne Belegnummer (Altlast) per Bedingung löschen; liefert die Anzahl */
function freigaben_leere_ohne_belegnr_loeschen($pdo, $user) {
    $n = 0;
    $st = $pdo->query("SELECT * FROM freigabe WHERE bezahlt IS NULL AND (belegnr IS NULL OR belegnr = '') LIMIT 2000");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $z) {
        if (!freigaben_ist_leer($z)) continue;
        $cond = []; $par = [];
        foreach ($z as $k => $v) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $k)) continue;
            if ($v === null) $cond[] = "`$k` IS NULL"; else { $cond[] = "`$k` = ?"; $par[] = $v; }
        }
        $d = $pdo->prepare("DELETE FROM freigabe WHERE " . implode(' AND ', $cond) . " LIMIT 1");
        $d->execute($par);
        $n += $d->rowCount();
    }
    if ($n) fg_protokoll($pdo, $user, 'Freigabe-Loeschen', $n . ' leere Datensätze ohne Belegnummer');
    return $n;
}

/** Kasse: alle leeren Datensätze löschen; liefert ['weg' => gelöschte Belegnummern, 'ohne' => Anzahl ohne Belegnr, 'fehler' => Meldungen] */
function freigaben_leere_loeschen($pdo, $user) {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $r = ['weg' => [], 'ohne' => 0, 'fehler' => []];
    foreach (freigaben_alle_offenen($pdo) as $z) {
        if (!freigaben_ist_leer($z) || (string)$z['belegnr'] === '') continue;
        try { freigaben_loeschen($pdo, $user, $z['belegnr']); $r['weg'][] = $z['belegnr']; }
        catch (\Throwable $e) { $r['fehler'][] = $z['belegnr'] . ': ' . $e->getMessage(); }
    }
    $r['ohne'] = freigaben_leere_ohne_belegnr_loeschen($pdo, $user);
    return $r;
}

/** Kasse: Vorgang als bezahlt markieren oder stornieren; $aktion 'bezahlt' | 'storno' */
function freigaben_kasse_aktion($pdo, $user, $belegnr, $aktion, $bemerkung = '') {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $st = $pdo->prepare("SELECT * FROM freigabe WHERE belegnr = ?"); $st->execute([$belegnr]);
    $z = $st->fetch(PDO::FETCH_ASSOC);
    if (!$z) throw new RuntimeException('Beleg ' . $belegnr . ' nicht gefunden.');
    if ($aktion === 'loeschen') { freigaben_loeschen($pdo, $user, $belegnr); return; }
    if ($z['bezahlt'] !== null && $z['bezahlt'] !== '') throw new RuntimeException($belegnr . ' ist bereits erledigt.');
    $stand = freigaben_stand($z);
    $wer = fg_name($pdo, $user['member_id']);
    if ($aktion === 'bezahlt') {
        if (!$stand['alle_frei']) throw new RuntimeException($belegnr . ': Es liegen noch nicht alle Freigaben vor.');
        $pdo->prepare("UPDATE freigabe SET bezahlt = ? WHERE belegnr = ? AND bezahlt IS NULL")->execute([fg_heute(), $belegnr]);
    } elseif ($aktion === 'storno') {
        if (!$stand['alle_frei'] && !$stand['abgelehnt']) throw new RuntimeException($belegnr . ': Stornieren geht nur bei vollständiger Freigabe oder bei einer Ablehnung.');
        $pdo->prepare("UPDATE freigabe SET bezahlt = 'X', bemerkung = CONCAT(COALESCE(bemerkung,''), '<br>- storniert am ', ?, ' durch ', ?) WHERE belegnr = ? AND bezahlt IS NULL")
            ->execute([fg_dwz(), $wer, $belegnr]);
    } else {
        throw new InvalidArgumentException('Unbekannte Aktion.');
    }
    fg_protokoll($pdo, $user, 'Freigabe-Kasse', $belegnr . ' ' . $aktion);
}

/** Bemerkung der Kasse anhängen */
function freigaben_bemerkung_anhaengen($pdo, $user, $belegnr, $text) {
    $text = fg_clean($text, 2000);
    if (mb_strlen($text) < 2) return false;
    $pdo->prepare("UPDATE freigabe SET bemerkung = CONCAT(COALESCE(bemerkung,''), IF(COALESCE(bemerkung,'')='','','<br>'), ?) WHERE belegnr = ?")
        ->execute([fg_dwz() . ' ' . fg_name($pdo, $user['member_id']) . ': ' . $text, $belegnr]);
    return true;
}

// ---------------------------------------------------------------- Kasse: Bearbeiten / Neu

function freigaben_laden($pdo, $belegnr) {
    $st = $pdo->prepare("SELECT * FROM freigabe WHERE belegnr = ?"); $st->execute([$belegnr]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Leeren Datensatz anlegen und die Belegnummer zurückgeben */
function freigaben_neu_anlegen($pdo, $user) {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $b = freigaben_belegnr_neu($pdo);
    $pdo->prepare("INSERT INTO freigabe (belegnr, feld2, feld1, wer) VALUES (?, ?, ?, 'V')")->execute([$b, fg_heute(), fg_kuerzen($pdo, 'feld1', fg_name($pdo, $user['member_id']))]);
    fg_protokoll($pdo, $user, 'Freigabe-Neu', $b);
    return $b;
}

/** Zulässige Dateiendungen für Belege */
function fg_scan_endungen() { return ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'xlsx', 'xls', 'docx', 'doc', 'txt', 'csv']; }

/** Kasse: Datensatz speichern. $in = POST, $files = $_FILES */
function freigaben_bearbeiten($pdo, $user, $belegnr, array $in, array $files) {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $z = freigaben_laden($pdo, $belegnr);
    if (!$z) throw new RuntimeException('Beleg ' . $belegnr . ' nicht gefunden.');
    $bezahlt = ($z['bezahlt'] !== null && $z['bezahlt'] !== '');
    $set = []; $par = [];

    // Belege hochladen (auch nach Bezahlung möglich)
    for ($i = 1; $i <= 4; $i++) {
        if (empty($files["scan$i"]['name'])) continue;
        $fe = (int)($files["scan$i"]['error'] ?? 0);
        if ($fe === UPLOAD_ERR_INI_SIZE || $fe === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('Der Beleg ' . $files["scan$i"]['name'] . ' ist größer als vom Server erlaubt (upload_max_filesize/post_max_size).');
        if ($fe !== UPLOAD_ERR_OK) throw new RuntimeException('Der Beleg ' . $files["scan$i"]['name'] . ' konnte nicht hochgeladen werden (Fehlercode ' . $fe . ').');
        $bdir = freigaben_beleg_dir($pdo);
        if ($bdir === '') throw new RuntimeException('Belege können nicht gespeichert werden: Das Belegverzeichnis ist weder im Admin-Bereich noch (SCANS_DIR) in der config.php festgelegt.');
        if (!is_dir($bdir) || !is_writable($bdir)) throw new RuntimeException('Belege können nicht gespeichert werden: Das Belegverzeichnis existiert nicht oder ist für den Webserver nicht beschreibbar.');
        {
            $orig = $files["scan$i"]['name'];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!in_array($ext, fg_scan_endungen(), true)) throw new RuntimeException('Dateityp .' . $ext . ' ist nicht erlaubt.');
            $basis = preg_replace('/[^A-Za-z0-9._-]/', '', str_replace(['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß', ' '], ['ae', 'oe', 'ue', 'Ae', 'Oe', 'Ue', 'ss', ''], pathinfo($orig, PATHINFO_FILENAME)));
            $name = $belegnr . '_' . substr($basis !== '' ? $basis : 'beleg', 0, 40) . '.' . $ext;
            if (!move_uploaded_file($files["scan$i"]['tmp_name'], $bdir . DIRECTORY_SEPARATOR . $name)) {
                throw new RuntimeException('Der Beleg ' . $orig . ' konnte nicht gespeichert werden.');
            }
            $set[] = "scan$i = ?"; $par[] = $name;
            $set[] = "datumscan = ?"; $par[] = fg_jetzt();
            $set[] = "folge = '1'";
        }
    }
    if (!$bezahlt) {
        $stich = fg_clean($in['stichwort'] ?? '', 64);
        $set[] = 'stichwort = ?'; $par[] = $stich;
        $set[] = 'betrag = ?';   $par[] = (string)fg_betrag($in['betrag'] ?? '0');
        $set[] = 'skonto = ?';   $par[] = !empty($in['skonto']) ? 'J' : null;
        $term = trim((string)($in['termin'] ?? ''));
        $set[] = 'termin = ?';   $par[] = $term === '' ? null : (fg_dv($term) ?: fg_clean($term, 16));
        $set[] = 'wer = ?';      $par[] = (($in['wer'] ?? 'V') === 'S') ? 'S' : 'V';
        $set[] = 'ktoinhab = ?'; $par[] = fg_clean($in['ktoinhab'] ?? '', 200);
        $iban = strtoupper(preg_replace('/\s+/', '', (string)($in['iban'] ?? '')));
        $set[] = 'iban = ?';     $par[] = substr($iban, 0, 30);
        $set[] = 'bic = ?';      $par[] = substr(strtoupper(preg_replace('/\s+/', '', (string)($in['bic'] ?? ''))), 0, 11);
        $set[] = 'zweck = ?';    $par[] = fg_clean($in['zweck'] ?? '', 300);
        // Freigebende (bis zu 6): neu setzen oder entfernen; neues Feld bekommt Votum "o"
        $endstand = [];
        for ($i = 1; $i <= 6; $i++) {
            if (!empty($in["loeschenf$i"])) continue;
            $id = (int)($in["f$i"] ?? 0) > 0 ? (int)$in["f$i"] : (int)$z["f$i"];
            if ($id > 0 && in_array($id, $endstand, true)) throw new RuntimeException('Jede freigebende Person darf nur einmal eingetragen sein: ' . fg_name($pdo, $id) . '.');
            if ($id > 0) $endstand[] = $id;
        }
        for ($i = 1; $i <= 6; $i++) {
            if (!empty($in["loeschenf$i"])) { $set[] = "f$i = NULL"; $set[] = "vf$i = NULL"; $set[] = "df$i = NULL"; continue; }
            $neu = (int)($in["f$i"] ?? 0);
            if ($neu > 0 && $neu !== (int)$z["f$i"]) {
                if (!get_member_by_id($pdo, $neu)) throw new RuntimeException('Freigebende Person nicht gefunden.');
                $set[] = "f$i = ?"; $par[] = $neu;
                $set[] = "vf$i = 'o'"; $set[] = "df$i = NULL";
            }
        }
    }
    $bem = fg_clean($in['bemerkung'] ?? '', 2000);
    if (mb_strlen($bem) > 2) {
        $set[] = "bemerkung = ?";
        $par[] = (string)$z['bemerkung'] . ((string)$z['bemerkung'] !== '' ? '<br>' : '') . fg_dwz() . ' ' . fg_name($pdo, $user['member_id']) . ': ' . $bem;
    }
    $set[] = 'log = ?'; $par[] = fg_heute();
    $par[] = $belegnr;
    $pdo->prepare("UPDATE freigabe SET " . implode(', ', $set) . " WHERE belegnr = ?")->execute($par);
    fg_protokoll($pdo, $user, 'Freigabe-Edit', $belegnr);
}

/** Nächster noch nicht bearbeiteter Importvorgang (log IS NULL, ereignr gesetzt) */
function freigaben_naechster_unbearbeiteter($pdo, $aktuell) {
    $st = $pdo->prepare("SELECT belegnr, stichwort, betrag FROM freigabe WHERE log IS NULL AND ereignr IS NOT NULL AND ereignr <> '' AND belegnr <> ? ORDER BY belegnr ASC LIMIT 1");
    $st->execute([$aktuell]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

// ---------------------------------------------------------------- Datenimport (vereinsspezifisch, ausgelagert)

/** Import vom Admin eingeschaltet UND die Importdatei vorhanden? */
function freigaben_import_aktiv($pdo) {
    return freigaben_config($pdo)['import_aktiv'] === '1' && function_exists('freigaben_import_lauf');
}
if (file_exists(__DIR__ . '/freigaben_import.php')) require_once __DIR__ . '/freigaben_import.php';
