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

    $fg = ['belegnr:v16', 'ereignr:v32', 'feld2:v16', 'stichwort:v64', 'betrag:v16', 'bemerkung:t', 'skonto:v8', 'termin:v16', 'bezahlt:v16', 'feld1:v16'];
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
    $done = true;
}

// ---------------------------------------------------------------- Einstellungen

function freigaben_config($pdo) {
    $c = ['schwelle' => FG_SCHWELLE_VORGABE, 'import_mail' => '', 'letzter_import' => ''];
    try {
        $st = $pdo->query("SELECT config_key, config_value FROM svconfig WHERE config_key LIKE 'freigaben\\_%'");
        foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
            $k = substr($r['config_key'], 10);
            if (isset($c[$k]) && trim((string)$r['config_value']) !== '') $c[$k] = trim($r['config_value']);
        }
    } catch (\Throwable $e) { /* Vorgaben */ }
    $c['schwelle'] = max(0, (float)$c['schwelle']);
    return $c;
}

function freigaben_config_setzen($pdo, $key, $wert, $beschr) {
    $pdo->prepare("INSERT INTO svconfig (config_key, config_value, config_type, description, category)
                   VALUES (?, ?, 'text', ?, 'freigaben') ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)")
        ->execute(['freigaben_' . $key, (string)$wert, $beschr]);
}

function freigaben_config_speichern($pdo, $schwelle, $mail) {
    $mail = trim($mail);
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Die Mailadresse für den Importbericht ist ungültig.');
    $schwelle = (float)str_replace(',', '.', (string)$schwelle);
    if ($schwelle < 0) throw new InvalidArgumentException('Die Betragsgrenze darf nicht negativ sein.');
    freigaben_config_setzen($pdo, 'schwelle', $schwelle, 'Freigaben: ab diesem Betrag zusätzlich Finanzvorstand');
    freigaben_config_setzen($pdo, 'import_mail', $mail, 'Freigaben: Empfänger des Importberichts');
}

// ---------------------------------------------------------------- Rechte (aktiv: 2=Kasse, 3=Finanzprüfer, 8=Spezialfreigaben, 11+=Projekt-/Ressortleitung, 17=FinKo, 18=GF, 19=Vorstand)

function fg_aktiv($u) { return (int)($u['aktiv'] ?? 0); }

/** Kasse, GF, Admin */
function freigaben_ist_kasse($u) {
    return fg_aktiv($u) === 2 || fg_aktiv($u) === 18 || ($u['funktion'] ?? '') === 'Ka' || (int)($u['is_admin'] ?? 0) === 1;
}
/** Eigene Freigaben bearbeiten */
function freigaben_darf_freigeben($u) {
    $a = fg_aktiv($u);
    return $a === 3 || $a === 8 || $a > 10 || freigaben_ist_kasse($u);
}
/** Liste "Zahlungen zeigen" */
function freigaben_darf_liste($u) {
    $a = fg_aktiv($u);
    return $a === 2 || $a === 3 || $a === 8 || $a > 10 || freigaben_ist_kasse($u);
}
/** Darf alle Vorgänge sehen (nicht nur die eigenen) */
function freigaben_sieht_alle($u) {
    $a = fg_aktiv($u);
    return $a >= 17 || $a === 2 || $a === 3 || freigaben_ist_kasse($u);
}
/** Vorstände/GF/FinKo dürfen weitere Freigebende eintragen */
function freigaben_darf_zusaetzliche($u) { return fg_aktiv($u) >= 17; }
function freigaben_darf_tab_sehen($u) { return freigaben_darf_liste($u); }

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
    return $pdo->query("SELECT * FROM freigabe WHERE bezahlt IS NULL ORDER BY belegnr DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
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
            $par[] = (string)$z['bemerkung'] . ((string)$z['bemerkung'] !== '' ? '<br>' : '') . fg_dw(fg_heute()) . ' ' . fg_name($pdo, $me) . ': ' . $text;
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

/** Kasse: Vorgang als bezahlt markieren oder stornieren; $aktion 'bezahlt' | 'storno' */
function freigaben_kasse_aktion($pdo, $user, $belegnr, $aktion, $bemerkung = '') {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $st = $pdo->prepare("SELECT * FROM freigabe WHERE belegnr = ?"); $st->execute([$belegnr]);
    $z = $st->fetch(PDO::FETCH_ASSOC);
    if (!$z) throw new RuntimeException('Beleg ' . $belegnr . ' nicht gefunden.');
    if ($z['bezahlt'] !== null && $z['bezahlt'] !== '') throw new RuntimeException($belegnr . ' ist bereits erledigt.');
    $stand = freigaben_stand($z);
    $wer = fg_name($pdo, $user['member_id']);
    if ($aktion === 'bezahlt') {
        if (!$stand['alle_frei']) throw new RuntimeException($belegnr . ': Es liegen noch nicht alle Freigaben vor.');
        $pdo->prepare("UPDATE freigabe SET bezahlt = ? WHERE belegnr = ? AND bezahlt IS NULL")->execute([fg_heute(), $belegnr]);
    } elseif ($aktion === 'storno') {
        if (!$stand['alle_frei'] && !$stand['abgelehnt']) throw new RuntimeException($belegnr . ': Stornieren geht nur bei vollständiger Freigabe oder bei einer Ablehnung.');
        $pdo->prepare("UPDATE freigabe SET bezahlt = 'X', bemerkung = CONCAT(COALESCE(bemerkung,''), '<br>- storniert am ', ?, ' durch ', ?) WHERE belegnr = ? AND bezahlt IS NULL")
            ->execute([fg_dw(fg_heute()), $wer, $belegnr]);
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
        ->execute([fg_dw(fg_heute()) . ' ' . fg_name($pdo, $user['member_id']) . ': ' . $text, $belegnr]);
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
    $pdo->prepare("INSERT INTO freigabe (belegnr, feld2, feld1, wer) VALUES (?, ?, ?, 'V')")->execute([$b, fg_heute(), fg_name($pdo, $user['member_id'])]);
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
    if (defined('SCANS_DIR')) {
        for ($i = 1; $i <= 4; $i++) {
            if (empty($files["scan$i"]['name']) || $files["scan$i"]['error'] !== UPLOAD_ERR_OK) continue;
            $orig = $files["scan$i"]['name'];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!in_array($ext, fg_scan_endungen(), true)) throw new RuntimeException('Dateityp .' . $ext . ' ist nicht erlaubt.');
            $basis = preg_replace('/[^A-Za-z0-9._-]/', '', str_replace(['ä', 'ö', 'ü', 'Ä', 'Ö', 'Ü', 'ß', ' '], ['ae', 'oe', 'ue', 'Ae', 'Oe', 'Ue', 'ss', ''], pathinfo($orig, PATHINFO_FILENAME)));
            $name = $belegnr . '_' . substr($basis !== '' ? $basis : 'beleg', 0, 40) . '.' . $ext;
            if (!is_dir(SCANS_DIR) || !move_uploaded_file($files["scan$i"]['tmp_name'], rtrim(SCANS_DIR, '/\\') . DIRECTORY_SEPARATOR . $name)) {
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
        $par[] = (string)$z['bemerkung'] . ((string)$z['bemerkung'] !== '' ? '<br>' : '') . fg_dw(fg_heute()) . ' ' . fg_name($pdo, $user['member_id']) . ': ' . $bem;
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

// ---------------------------------------------------------------- IQPlus-Daten: Darstellung und Übernahme

function freigaben_iq_kopf($pdo, $ereignr) {
    $st = $pdo->prepare("SELECT * FROM fatkopf WHERE ereignr = ? LIMIT 1"); $st->execute([$ereignr]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
function freigaben_iq_posi($pdo, $ereignr) {
    $st = $pdo->prepare("SELECT * FROM fatposi WHERE ereignr = ? ORDER BY posnr"); $st->execute([$ereignr]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Positionen aufbereiten und Summe bilden (Testleiterpauschale wird aus der Personenzahl berechnet wie im alten Tool) */
function freigaben_iq_auswerten(array $kopf, array $posi) {
    $zeilen = []; $summe = 0.0; $kost = [];
    foreach ($posi as $p) {
        if (strpos((string)$p['name'], 'Testleiterpauschale') === 0) continue;
        if (!(float)$p['epreisincl']) continue;
        $betrag = (float)$p['menge'] * (float)$p['epreisincl'];
        $summe += $betrag;
        $k = (int)$p['kstnr']; $kost[$k] = ($kost[$k] ?? 0) + $betrag;
        $zeilen[] = ['pos' => $p['posnr'], 'menge' => $p['menge'], 'einzel' => (float)$p['epreisincl'], 'betrag' => $betrag,
                     'name' => $p['name'], 'beleg' => $p['belegnr'], 'kst' => $p['kstnr']];
    }
    if ((float)$kopf['persanz'] > 0 && (string)$kopf['funktion'] === 'Testleiter') {
        $tl = (float)$kopf['persanz'] * 3.5; $summe += $tl;
        $zeilen[] = ['pos' => 'x', 'menge' => $kopf['persanz'], 'einzel' => 3.5, 'betrag' => $tl, 'name' => 'Testpauschale', 'beleg' => '', 'kst' => 11];
        $kost[11] = ($kost[11] ?? 0) + $tl;
    }
    if (!$summe) $summe = (float)$kopf['gesamt'];
    $belege = 0; foreach ($posi as $p) if ((string)$p['belegnr'] !== '' && (float)$p['belegnr']) $belege++;
    return ['zeilen' => $zeilen, 'summe' => $summe, 'kost' => $kost, 'belege' => $belege];
}

function freigaben_iq_empfaenger(array $kopf) {
    return trim($kopf['kdname'] . ' M' . substr((string)$kopf['kdnr'], 5));
}

/** HTML-Darstellung eines Importvorgangs (Kopf + Positionen) */
function freigaben_iq_html($pdo, $ereignr) {
    $kopf = freigaben_iq_kopf($pdo, $ereignr);
    if (!$kopf) return '<em>Importdaten nicht mehr vorhanden</em>';
    $a = freigaben_iq_auswerten($kopf, freigaben_iq_posi($pdo, $ereignr));
    $h = '<strong>' . fg_h(freigaben_iq_empfaenger($kopf)) . '</strong><br>' . fg_h($kopf['funktion']) . '<br>' . fg_h($kopf['formtitel']) . '<br>' . fg_h($kopf['zahlung3']);
    $h .= '<table class="fg-pos" style="margin-top:6px;border-collapse:collapse;font-size:12px;"><tr><th>Pos</th><th>Menge</th><th>Einzel</th><th>Gesamt</th><th>Bezeichnung</th><th>Beleg</th><th>KSt</th></tr>';
    foreach ($a['zeilen'] as $z) {
        $h .= '<tr><td>' . fg_h($z['pos']) . '</td><td>' . fg_h($z['menge']) . '</td><td style="text-align:right;">' . fg_euro($z['einzel']) . '</td><td style="text-align:right;">'
            . fg_euro($z['betrag']) . '</td><td>' . fg_h($z['name']) . '</td><td>' . ($z['beleg'] ? fg_h($z['beleg']) : '') . '</td><td>' . fg_h($z['kst']) . '</td></tr>';
    }
    $h .= '<tr><td colspan="3"><strong>Gesamt</strong></td><td style="text-align:right;"><strong>' . fg_euro($kopf['gesamt']) . '</strong></td><td colspan="3"></td></tr></table>';
    return $h;
}

/** Klartext-Zeilen für den Eigenbeleg (PDF) */
function freigaben_iq_zeilen($pdo, $ereignr, $belegnr) {
    $kopf = freigaben_iq_kopf($pdo, $ereignr);
    $z = ['Beleg aus der Datenübernahme Abrechnung aus IQPlus', '', 'Belegnummer: ' . $belegnr, 'ereignr: ' . $ereignr, ''];
    if (!$kopf) return $z;
    $a = freigaben_iq_auswerten($kopf, freigaben_iq_posi($pdo, $ereignr));
    foreach (['auflaufnr', 'anlageam', 'llupdat', 'bezahldat'] as $f) if ((string)$kopf[$f] !== '') $z[] = $f . ': ' . $kopf[$f];
    $z[] = ''; $z[] = freigaben_iq_empfaenger($kopf); $z[] = (string)$kopf['funktion']; $z[] = (string)$kopf['formtitel']; $z[] = (string)$kopf['zahlung3']; $z[] = '';
    foreach ($a['zeilen'] as $p) {
        $z[] = 'Pos ' . $p['pos'] . ': ' . $p['menge'] . ' x ' . fg_euro($p['einzel']) . ' = ' . fg_euro($p['betrag']) . ' ' . $p['name'] . ($p['beleg'] ? ' (Beleg ' . $p['beleg'] . ')' : '') . ' KSt ' . $p['kst'];
    }
    $z[] = ''; $z[] = 'Gesamt: ' . fg_euro($kopf['gesamt']) . ' EUR';
    return $z;
}

/** Einfaches Text-PDF (A4, Helvetica) ohne Fremdbibliothek; Text wird nach Windows-1252 umkodiert */
function freigaben_pdf($zeilen) {
    $wrap = [];
    foreach ($zeilen as $l) {
        $l = (string)$l;
        $l = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', html_entity_decode($l, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($l === false) $l = '';
        $l = preg_replace('/[\x00-\x08\x0B-\x1F]/', ' ', $l);
        do { $wrap[] = substr($l, 0, 95); $l = (string)substr($l, 95); } while ($l !== '');
    }
    $proSeite = 50; $seiten = array_chunk($wrap ?: [''], $proSeite);
    $obj = []; $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $kids = []; $n = 4;
    $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    foreach ($seiten as $zl) {
        $inhalt = "BT /F1 10 Tf 14 TL 50 800 Td\n";
        foreach ($zl as $l) $inhalt .= '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $l) . ") '\n";
        $inhalt .= 'ET';
        $obj[$n] = "<< /Length " . strlen($inhalt) . " >>\nstream\n" . $inhalt . "\nendstream";
        $obj[$n + 1] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents ' . $n . ' 0 R /Resources << /Font << /F1 3 0 R >> >> >>';
        $kids[] = ($n + 1) . ' 0 R'; $n += 2;
    }
    $obj[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
    ksort($obj);
    $pdf = "%PDF-1.4\n"; $off = [];
    foreach ($obj as $i => $o) { $off[$i] = strlen($pdf); $pdf .= $i . " 0 obj\n" . $o . "\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($obj) + 1) . "\n0000000000 65535 f \n";
    foreach ($obj as $i => $o) $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
    $pdf .= "trailer\n<< /Size " . (count($obj) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    return $pdf;
}

/** Offene (noch nicht erledigte) Importvorgänge */
function freigaben_import_offene($pdo) {
    return $pdo->query("SELECT * FROM fatkopf WHERE (erledigt = '0' OR erledigt IS NULL OR erledigt = '') ORDER BY llupdat ASC")->fetchAll(PDO::FETCH_ASSOC);
}
/** Schlüssel für Formularfelder zu einer ereignr */
function fg_ekey($ereignr) { return substr(md5((string)$ereignr), 0, 12); }

/** Mögliche Dubletten in freigabe (gleicher Betrag, gleiches Namensende) */
function freigaben_dubletten($pdo, array $kopf, $summe) {
    $xy = mb_substr((string)$kopf['kdname'], -8);
    if ($xy === '' || !$summe) return [];
    $st = $pdo->prepare("SELECT belegnr, betrag, feld2, stichwort, bemerkung FROM freigabe WHERE ABS(CAST(REPLACE(betrag, ',', '.') AS DECIMAL(12,2)) - ?) < 0.005 AND INSTR(stichwort, ?) > 0 AND feld2 > '2019.07.01' ORDER BY feld2 DESC LIMIT 10");
    $st->execute([round($summe, 2), $xy]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Die automatische Zuordnung der Freigebenden (Tabelle freigabezuord) und ggf. des Finanzvorstands */
function freigaben_zuordnung($pdo, array $kopf, $summe) {
    $f = [];  // platz => member_id
    foreach ($pdo->query("SELECT * FROM freigabezuord ORDER BY ID")->fetchAll(PDO::FETCH_ASSOC) as $zu) {
        $feld = preg_replace('/[^a-z0-9_]/i', '', (string)$zu['feld']);
        if ($feld === '' || !array_key_exists($feld, $kopf)) continue;
        $inh = (string)$zu['inhalt'];
        if ($inh !== '' && strncmp((string)$kopf[$feld], $inh, strlen($inh)) === 0) {
            $platz = max(1, min(6, (int)$zu['platz']));
            if ((int)$zu['freigebender'] > 0) $f[$platz] = (int)$zu['freigebender'];
        }
    }
    $cfg = freigaben_config($pdo);
    if ($summe > $cfg['schwelle']) {
        $vo = $vv = 0;
        foreach (get_all_members($pdo) as $m) {
            if (($m['funktion'] ?? '') === 'FVo') $vo = (int)$m['member_id'];
            if (($m['funktion'] ?? '') === 'FVv') $vv = (int)$m['member_id'];
        }
        $fvo = in_array($vo, $f, true) ? $vv : $vo;   // ist der Finanzvorstand schon dabei, kommt sein Vertreter dazu
        if ($fvo && !in_array($fvo, $f, true)) {
            for ($p = 2; $p <= 6; $p++) if (!isset($f[$p])) { $f[$p] = $fvo; break; }
        }
    }
    return $f;
}

/** Ausgewählte Importvorgänge als Freigaben einstellen; $einstellen/$erledigen: Listen von Formular-Schlüsseln */
function freigaben_import_einstellen($pdo, $user, array $einstellen, array $erledigen) {
    if (!freigaben_ist_kasse($user)) throw new RuntimeException('Keine Berechtigung.');
    $neu = []; $weg = 0;
    foreach (freigaben_import_offene($pdo) as $kopf) {
        $key = fg_ekey($kopf['ereignr']);
        $ein = in_array($key, $einstellen, true);
        if ($ein) {
            $posi = freigaben_iq_posi($pdo, $kopf['ereignr']);
            $a = freigaben_iq_auswerten($kopf, $posi);
            $belegnr = freigaben_belegnr_neu($pdo);
            $datei = $belegnr . '.001.pdf';
            if (defined('SCANS_DIR') && is_dir(SCANS_DIR) && is_writable(SCANS_DIR)) {
                file_put_contents(rtrim(SCANS_DIR, '/\\') . DIRECTORY_SEPARATOR . $datei, freigaben_pdf(freigaben_iq_zeilen($pdo, $kopf['ereignr'], $belegnr)));
            } else { $datei = null; }
            $f = freigaben_zuordnung($pdo, $kopf, $a['summe']);
            $cols = ['belegnr' => $belegnr, 'ereignr' => $kopf['ereignr'], 'feld2' => fg_heute(), 'feld1' => fg_name($pdo, $user['member_id']),
                     'stichwort' => mb_substr(freigaben_iq_empfaenger($kopf), 0, 64), 'betrag' => (string)round($a['summe'], 2),
                     'bemerkung' => 'Import aus IQPlus:<br>' . $kopf['formtitel'] . '<br>' . $kopf['zahlung3'],
                     'ktoinhab' => $kopf['ktoinhab'], 'iban' => substr((string)$kopf['iban'], 0, 30), 'bic' => substr((string)$kopf['bic'], 0, 11),
                     'zweck' => $kopf['zahlung3'], 'scan1' => $datei, 'wer' => (strncmp((string)$kopf['empfname'], 'Mensa', 5) === 0) ? 'V' : 'S'];
            foreach ($f as $platz => $mid) { $cols["f$platz"] = $mid; $cols["vf$platz"] = 'o'; }
            $pdo->prepare("INSERT INTO freigabe (" . implode(',', array_keys($cols)) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute(array_values($cols));
            $neu[] = $belegnr;
            fg_protokoll($pdo, $user, 'Freigabe-Import', $belegnr . ' aus ' . $kopf['ereignr']);
        }
        if ($ein || in_array($key, $erledigen, true)) {
            $pdo->prepare("UPDATE fatkopf SET erledigt = '1' WHERE ereignr = ?")->execute([$kopf['ereignr']]);
            $pdo->prepare("UPDATE fatposi SET erledigt = '1' WHERE ereignr = ?")->execute([$kopf['ereignr']]);
            if (!$ein) $weg++;
        }
    }
    return ['neu' => $neu, 'weg' => $weg];
}

// ---------------------------------------------------------------- Import aus der externen Mitgliederdatenbank

function freigaben_import_moeglich() {
    return defined('IQPLUS_BENUTZER') && defined('IQPLUS_PASSWORT') && defined('IQPLUS_ZIP_PASSWORT')
        && function_exists('curl_init') && class_exists('ZipArchive');
}

/** CSV-Datei in Datensätze (Spaltenname => Wert) einlesen */
function freigaben_csv_lesen($datei) {
    $roh = file_get_contents($datei);
    if ($roh === false || $roh === '') return [];
    if (function_exists('mb_check_encoding') && !mb_check_encoding($roh, 'UTF-8')) $roh = utf8_encode($roh);
    $roh = preg_replace('/^\xEF\xBB\xBF/', '', $roh);
    $h = fopen('php://temp', 'r+'); fwrite($h, $roh); rewind($h);
    $kopf = fgetcsv($h, 0, ',', '"', '\\');
    $rows = [];
    if (!$kopf) { fclose($h); return []; }
    $kopf = array_map('trim', $kopf);
    while (($z = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
        if (count($z) === 1 && $z[0] === null) continue;
        $row = [];
        foreach ($kopf as $i => $name) if ($name !== '') $row[$name] = $z[$i] ?? '';
        $rows[] = $row;
    }
    fclose($h);
    return $rows;
}

/** Eine Tabelle (fatkopf|fatposi) aus den CSV-Zeilen füllen; vorhandene Datensätze (ereignr + lrefnr) bleiben unberührt */
function freigaben_import_tabelle($pdo, $tabelle, array $rows) {
    $typen = [];
    foreach ($pdo->query("SHOW COLUMNS FROM `$tabelle`")->fetchAll(PDO::FETCH_ASSOC) as $c) $typen[$c['Field']] = strtolower($c['Type']);
    $neu = 0; $fehler = 0; $gelesen = 0; $meldungen = [];
    $dup = $pdo->prepare("SELECT 1 FROM `$tabelle` WHERE ereignr = ? AND lrefnr <=> ? LIMIT 1");
    foreach ($rows as $row) {
        $gelesen++;
        $ereignr = trim((string)($row['ereignr'] ?? ''));
        if ($ereignr === '') { $fehler++; continue; }
        $lref = (isset($row['lrefnr']) && $row['lrefnr'] !== '') ? (float)str_replace(',', '.', $row['lrefnr']) : null;
        $dup->execute([$ereignr, $lref]);
        if ($dup->fetchColumn()) continue;
        $cols = []; $vals = [];
        foreach ($row as $name => $wert) {
            if (!isset($typen[$name]) || $wert === '' || $wert === null) continue;
            $t = $typen[$name];
            if (strpos($t, 'double') === 0) {
                $w = str_replace(',', '.', trim($wert));
                $vals[] = is_numeric($w) ? $w : null;
            } else {
                $vals[] = fg_clean($wert);
            }
            $cols[] = '`' . $name . '`';
        }
        $erl = '0';
        if ($tabelle === 'fatkopf' && isset($row['bezahlstat']) && (float)$row['bezahlstat'] > 1) $erl = substr((string)(int)$row['bezahlstat'], 0, 1);
        $cols[] = '`erledigt`'; $vals[] = $erl;
        try {
            $pdo->prepare("INSERT INTO `$tabelle` (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")")->execute($vals);
            $neu++;
        } catch (\Throwable $e) {
            $fehler++;
            if (count($meldungen) < 5) $meldungen[] = $tabelle . ' ' . $ereignr . ': ' . $e->getMessage();
        }
    }
    return ['gelesen' => $gelesen, 'neu' => $neu, 'fehler' => $fehler, 'meldungen' => $meldungen];
}

/** Holt die Daten der letzten $tage Tage, entpackt sie und trägt neue Vorgänge ein. Gibt einen Bericht (Text) zurück. */
function freigaben_import_ausfuehren($pdo, $tage = 14) {
    if (!freigaben_import_moeglich()) throw new RuntimeException('Die Importschnittstelle ist nicht eingerichtet (Konstanten IQPLUS_BENUTZER, IQPLUS_PASSWORT, IQPLUS_ZIP_PASSWORT in config.php, PHP-Erweiterungen curl und zip).');
    freigaben_tabellen_sicherstellen($pdo);
    $basis = defined('IQPLUS_URL') ? IQPLUS_URL : 'https://db.mensa.de/buchhaltungsdaten';
    $url = $basis . '?user=' . rawurlencode(IQPLUS_BENUTZER) . ':' . rawurlencode(IQPLUS_PASSWORT)
         . '&art=abrechnung&von=' . date('d.m.Y', time() - $tage * 86400) . '&bis=' . date('d.m.Y');
    $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'freigaben_' . bin2hex(random_bytes(6));
    if (!mkdir($tmp, 0700)) throw new RuntimeException('Temporäres Verzeichnis konnte nicht angelegt werden.');
    $zipdatei = $tmp . DIRECTORY_SEPARATOR . 'daten.zip';
    $bericht = [];
    try {
        $fp = fopen($zipdatei, 'w');
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_FILE => $fp, CURLOPT_HEADER => 0, CURLOPT_TIMEOUT => 120, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_FAILONERROR => true, CURLOPT_FOLLOWLOCATION => true]);
        $ok = curl_exec($ch); $err = curl_error($ch); curl_close($ch); fclose($fp);
        if (!$ok) throw new RuntimeException('Abruf fehlgeschlagen: ' . ($err !== '' ? $err : 'keine Antwort'));
        $zip = new ZipArchive();
        $s = $zip->open($zipdatei);
        if ($s !== true) throw new RuntimeException('Das Archiv konnte nicht geöffnet werden (Code ' . $s . ').');
        if (!$zip->setPassword(IQPLUS_ZIP_PASSWORT) || !$zip->extractTo($tmp)) { $zip->close(); throw new RuntimeException('Entpacken fehlgeschlagen (Passwort?).'); }
        $zip->close();
        foreach (['fatkopf', 'fatposi'] as $t) {
            $csv = $tmp . DIRECTORY_SEPARATOR . $t . '.csv';
            if (!is_file($csv)) throw new RuntimeException($t . '.csv fehlt im Archiv.');
            $r = freigaben_import_tabelle($pdo, $t, freigaben_csv_lesen($csv));
            $bericht[] = $t . ': ' . $r['gelesen'] . ' Zeilen gelesen, ' . $r['neu'] . ' neu, ' . $r['fehler'] . ' fehlerhaft';
            foreach ($r['meldungen'] as $m) $bericht[] = '  ' . $m;
        }
    } finally {
        foreach (glob($tmp . DIRECTORY_SEPARATOR . '*') ?: [] as $f) @unlink($f);
        @rmdir($tmp);
    }
    return implode("\n", $bericht);
}

/** Import mit Berichtsmail und Vermerk des Laufs (Cron und Knopf) */
function freigaben_import_lauf($pdo) {
    freigaben_config_setzen($pdo, 'letzter_import', date('Y-m-d'), 'Freigaben: Datum des letzten Importlaufs');
    $mail = freigaben_config($pdo)['import_mail'];
    try {
        $b = freigaben_import_ausfuehren($pdo);
        $fehler = (bool)preg_match('/[1-9]\d* fehlerhaft/', $b);
        if ($mail !== '') multipartmail($mail, $fehler ? 'Fehler beim IQPlus-Import!' : 'IQPlus-Import erfolgreich!', $b);
        return $b;
    } catch (\Throwable $e) {
        if ($mail !== '') multipartmail($mail, 'Fehler beim IQPlus-Import!', $e->getMessage());
        throw $e;
    }
}

/** Für den Pseudo-Cron: einmal täglich ab 4 Uhr */
function freigaben_import_faellig($pdo) {
    if ((int)date('G') < 4 || !freigaben_import_moeglich()) return false;
    return freigaben_config($pdo)['letzter_import'] !== date('Y-m-d');
}
