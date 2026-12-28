<?php
/**
 * Einmal-Import: Tabelle "wiedereintritt" (altes Tool) -> svbeitritte (KONA, Tab "Beitritte")
 *
 * Aufruf:
 *   Browser (als Admin angemeldet):  tools/import_wiedereintritt.php            (Probelauf, schreibt nichts)
 *                                    tools/import_wiedereintritt.php?ausfuehren=1
 *   Kommandozeile:                   php tools/import_wiedereintritt.php          (Probelauf)
 *                                    php tools/import_wiedereintritt.php --ausfuehren
 *   Aufräumen:  ?bereinigen=1 (bzw. --bereinigen) löscht vorher importierte Einträge, die VOR dem Stichjahr eingestellt wurden (nur solche, die der Import angelegt hat:
 *               eingestellt_von leer, aufgenommen_von leer, Name steht in wiedereintritt). Zuerst im Probelauf ansehen, dann zusammen mit ausfuehren=1.
 *   Altfälle:   Das alte Tool zeigte nur die letzten 8 Wochen. Einträge OHNE Wiederaufnahme-Datum, deren Einspruchsfrist länger als 8 Wochen zurückliegt
 *               (wochen=N änderbar), gelten als überholt: sie werden nicht übernommen (und von der Bereinigung entfernt), damit sie nicht als "Aufnahme möglich" in KONA hängen.
 *   Mehrfacheinträge (dieselbe Person: Vorname, Name, MNr) sind versehentlich und werden auf EINEN Eintrag reduziert: behalten wird der mit Wiederaufnahme-Datum,
 *               sonst der zuletzt eingestellte. Gilt für den Import und für die Bereinigung.
 *   Optionen:  ab=JJJJ / --ab=JJJJ   nur Einträge, die seit diesem Jahr eingestellt wurden (Vorgabe: 2026)
 *
 * Zuordnung (alt -> neu):
 *   vorname, name -> vorname, name            ort ("40210 Düsseldorf") -> plz + ort
 *   mnummer -> mnr_verein                     von, bis -> mitglied_von, mitglied_bis (Jahr)
 *   zum -> gewuenscht_zum                     iqplus -> erkenntnisse      rueck -> rueckstaende
 *   termin -> einspruch_bis (sonst eingestellt + Frist)       eingestellt -> eingestellt_am
 *   erledigt (aufgenommen_am) ist ein Eintrag nur, wenn wiederaufnahme ein Datum enthält; ohne Datum bleibt er offen (laufender Vorgang).
 *   Einträge ohne erkennbares Eingestellt-Datum werden weggelassen.
 *   weisung: wird den Erkenntnissen als "Weisung: …" angehängt (damit nichts verloren geht)
 *   typ: immer "wiederaufnahme". Mehrfachlauf ist ungefährlich: schon vorhandene Personen (gleicher Vorname, Name, MNr) werden nicht noch einmal angelegt.
 * Die alte Tabelle bleibt unverändert.
 */
$cli = PHP_SAPI === 'cli';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../config_adapter.php';
require_once __DIR__ . '/../member_functions.php';
require_once __DIR__ . '/../beitritte_helper.php';

$ausf = false; $ab = 2026; $bereinigen = false; $wochen = 8;
if ($cli) {
    foreach (array_slice($argv, 1) as $a) { if ($a === '--ausfuehren') $ausf = true; if ($a === '--bereinigen') $bereinigen = true; if (preg_match('/^--wochen=(\d{1,3})$/', $a, $m)) $wochen = (int)$m[1]; if (preg_match('/^--ab=(\d{4})$/', $a, $m)) $ab = (int)$m[1]; }
} else {
    session_start();
    $pdo0 = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $u = !empty($_SESSION['member_id']) ? get_member_by_id($pdo0, (int)$_SESSION['member_id']) : null;
    if (!$u || empty($u['is_admin'])) { http_response_code(403); exit('Nur für angemeldete Admins.'); }
    $ausf = !empty($_GET['ausfuehren']); $bereinigen = !empty($_GET['bereinigen']); if (!empty($_GET['ab'])) $ab = (int)$_GET['ab']; if (isset($_GET['wochen'])) $wochen = max(1, (int)$_GET['wochen']);   // Vorgabe 2026
    header('Content-Type: text/plain; charset=utf-8');
}
$pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

/** Datum aus "TT.MM.JJJJ", "TT.MM.JJ", "JJJJ-MM-TT" oder "JJJJ.MM.TT" (auch "2020.01.08 - 01:23", mit/ohne Uhrzeit); sonst null */
function wi_datum($s, $mit_zeit = false) {
    $s = trim((string)$s);
    if ($s === '' || $s === '0000-00-00') return null;
    if (preg_match('/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})(?:\D+(\d{1,2}):(\d{2}))?/', $s, $m)) { [$j, $mo, $t] = [(int)$m[1], (int)$m[2], (int)$m[3]]; $h = (int)($m[4] ?? 0); $mi = (int)($m[5] ?? 0); }
    elseif (preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{2,4})(?:\D+(\d{1,2}):(\d{2}))?/', $s, $m)) { $t = (int)$m[1]; $mo = (int)$m[2]; $j = (int)$m[3]; if ($j < 100) $j += $j < 70 ? 2000 : 1900; $h = (int)($m[4] ?? 0); $mi = (int)($m[5] ?? 0); }
    else return null;
    if (!checkdate($mo, $t, $j) || $j < 1990) return null;
    return $mit_zeit ? sprintf('%04d-%02d-%02d %02d:%02d:00', $j, $mo, $t, $h, $mi) : sprintf('%04d-%02d-%02d', $j, $mo, $t);
}
function wi_jahr($s) { $s = trim((string)$s); if (ctype_digit($s) && strlen($s) === 2) $s = ((int)$s < 70 ? '20' : '19') . $s; return (ctype_digit($s) && (int)$s >= 1900 && (int)$s <= 2200) ? (int)$s : null; }

beitritte_tabellen_sicherstellen($pdo);
$stichtag = date('Y-m-d', strtotime("-{$wochen} weeks"));   // ältere, nie als aufgenommen eingetragene Vorgänge gelten als überholt
if ($bereinigen) {
    $grenze = $ab . '-01-01';
    $vom_import = "b.eingestellt_von IS NULL AND b.aufgenommen_von IS NULL
          AND EXISTS (SELECT 1 FROM wiedereintritt w WHERE CONVERT(w.vorname USING utf8mb4) COLLATE utf8mb4_unicode_ci = b.vorname AND CONVERT(w.name USING utf8mb4) COLLATE utf8mb4_unicode_ci = b.name)";
    $ueberholt = "(b.eingestellt_am < ? OR (b.aufgenommen_am IS NULL AND b.einspruch_bis < ?))";
    $n = $pdo->prepare("SELECT COUNT(*) FROM svbeitritte b WHERE $vom_import AND $ueberholt"); $n->execute([$grenze, $stichtag]);
    $anz = (int)$n->fetchColumn();
    // Mehrfacheinträge derselben Person unter den Zeilen, die bleiben: behalten wird die erledigte, sonst die zuletzt eingestellte
    $st = $pdo->prepare("SELECT b.id, b.vorname, b.name, COALESCE(b.mnr_verein,'') AS mnr, b.eingestellt_am, b.aufgenommen_am FROM svbeitritte b WHERE $vom_import AND NOT $ueberholt");
    $st->execute([$grenze, $stichtag]);
    $gruppen = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) $gruppen[mb_strtolower($row['vorname'] . '|' . $row['name'] . '|' . $row['mnr'])][] = $row;
    $weg = [];
    foreach ($gruppen as $g) {
        if (count($g) < 2) continue;
        usort($g, fn($x, $y) => [$y['aufgenommen_am'] !== null, $y['eingestellt_am'], $y['id']] <=> [$x['aufgenommen_am'] !== null, $x['eingestellt_am'], $x['id']]);
        foreach (array_slice($g, 1) as $x) $weg[] = (int)$x['id'];
    }
    if ($ausf) {
        $d = $pdo->prepare("DELETE b FROM svbeitritte b WHERE $vom_import AND $ueberholt"); $d->execute([$grenze, $stichtag]);
        if ($weg) $pdo->exec("DELETE FROM svbeitritte WHERE id IN (" . implode(',', $weg) . ")");
        echo "BEREINIGT: {$d->rowCount()} importierte Einträge gelöscht (vor $ab oder überholt, Fristende vor $stichtag), " . count($weg) . " Mehrfacheinträge auf je einen reduziert.\n\n";
    } else {
        echo "PROBELAUF Bereinigung: $anz importierte Einträge würden gelöscht (eingestellt vor $ab oder ohne Aufnahme mit Fristende vor $stichtag), " . count($weg) . " Mehrfacheinträge würden auf je einen reduziert.\n\n";
    }
}
$frist = beitritte_config($pdo)['frist_tage'];
$quelle = $pdo->query("SELECT * FROM wiedereintritt ORDER BY ID")->fetchAll();
echo ($ausf ? "IMPORT\n" : "PROBELAUF (es wird nichts geschrieben; mit ?ausfuehren=1 bzw. --ausfuehren übernehmen)\n"), count($quelle), " Zeilen in wiedereintritt.\n\n";

$pruef = $pdo->prepare("SELECT 1 FROM svbeitritte WHERE vorname = ? AND name = ? AND COALESCE(mnr_verein,'') = ? LIMIT 1");
$ins = $pdo->prepare("INSERT INTO svbeitritte (typ, vorname, name, plz, ort, mnr_verein, mitglied_von, mitglied_bis, gewuenscht_zum, erkenntnisse, rueckstaende,
        eingestellt_am, einspruch_bis, aufgenommen_am) VALUES ('wiederaufnahme', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$z = ['neu' => 0, 'schon' => 0, 'uebersprungen' => 0, 'aufgenommen' => 0, 'ohne_datum' => 0, 'alt' => 0, 'korr' => 0, 'ueberholt' => 0, 'doppelt' => 0, 'korr_noetig' => 0];
// Mehrfacheinträge in der Quelle: je Person (Vorname, Name, MNr) zählt nur einer, bevorzugt mit Wiederaufnahme-Datum, sonst der zuletzt eingestellte
$gewinner = [];
foreach ($quelle as $r) {
    $v = trim((string)$r['vorname']); $n2 = trim((string)$r['name']); $e = wi_datum($r['eingestellt'], true);
    if ($v === '' || $n2 === '' || !$e || ($ab && (int)substr($e, 0, 4) < $ab)) continue;
    $au = wi_datum($r['wiederaufnahme']); $ei = wi_datum($r['termin']) ?: date('Y-m-d', strtotime(substr($e, 0, 10) . ' +' . $frist . ' days'));
    if (!$au && $ei < $stichtag) continue;
    $k = mb_strtolower($v . '|' . $n2 . '|' . trim((string)$r['mnummer']));
    $score = [$au ? 1 : 0, $e, (int)$r['ID']];
    if (!isset($gewinner[$k]) || $score > $gewinner[$k][0]) $gewinner[$k] = [$score, (int)$r['ID']];
}
foreach ($quelle as $r) {
    $vor = trim((string)$r['vorname']); $nam = trim((string)$r['name']);
    if ($vor === '' || $nam === '') { $z['uebersprungen']++; echo "übersprungen (ohne Namen): ID {$r['ID']}\n"; continue; }
    $eing = wi_datum($r['eingestellt'], true);
    if (!$eing) { $z['ohne_datum']++; echo "weggelassen (kein Datum): $vor $nam, ID {$r['ID']}\n"; continue; }
    if ($ab && (int)substr($eing, 0, 4) < $ab) { $z['alt']++; continue; }
    $plz = ''; $ort = trim((string)$r['ort']);
    if (preg_match('/^(\d{4,5})\s+(.*)$/u', $ort, $m)) { $plz = $m[1]; $ort = trim($m[2]); }
    $mnr = trim((string)$r['mnummer']);
    $zum = wi_datum($r['zum']);
    $einsp = wi_datum($r['termin']) ?: date('Y-m-d', strtotime(substr($eing, 0, 10) . ' +' . $frist . ' days'));
    $aufg = wi_datum($r['wiederaufnahme']);   // ohne Datum: noch offen
    $erk = trim((string)$r['iqplus']);
    if (trim((string)$r['weisung']) !== '') $erk = trim($erk . "\n\nWeisung: " . trim((string)$r['weisung']));
    if (!$aufg && $einsp < $stichtag) { $z['ueberholt']++; continue; }   // nie aufgenommen, Frist lange vorbei: wie im alten Tool nicht mehr gezeigt
    if (($gewinner[mb_strtolower($vor . '|' . $nam . '|' . $mnr)][1] ?? 0) !== (int)$r['ID']) { $z['doppelt']++; continue; }   // Mehrfacheintrag
    $pruef->execute([$vor, $nam, $mnr]);   // Person schon in svbeitritte (Import oder von Hand): nicht doppelt anlegen
    if ($pruef->fetchColumn()) {   // früher schon übernommen: Erledigt-Stand nach der alten Tabelle richtigstellen (nur Zeilen, die in KONA nicht von Hand bearbeitet wurden: aufgenommen_von leer)
        $z['schon']++;
        $zaehl = $pdo->prepare("SELECT COUNT(*) FROM svbeitritte WHERE vorname = ? AND name = ? AND COALESCE(mnr_verein,'') = ? AND eingestellt_von IS NULL AND aufgenommen_von IS NULL AND NOT (aufgenommen_am <=> ?)");
        $zaehl->execute([$vor, $nam, $mnr, $aufg]);
        if ((int)$zaehl->fetchColumn() > 0) {
            $z['korr_noetig']++;
            if (!$ausf) echo "würde korrigieren: $vor $nam ($mnr), " . substr($eing, 0, 10) . ($aufg ? ", erledigt $aufg" : ', wieder OFFEN') . "\n";
        }
        $kor = $pdo->prepare("UPDATE svbeitritte SET aufgenommen_am = ? WHERE vorname = ? AND name = ? AND COALESCE(mnr_verein,'') = ? AND eingestellt_von IS NULL AND aufgenommen_von IS NULL AND NOT (aufgenommen_am <=> ?)");
        if ($ausf) { $kor->execute([$aufg, $vor, $nam, $mnr, $aufg]); $z['korr'] += $kor->rowCount(); }
        continue;
    }
    if ($aufg) $z['aufgenommen']++;
    echo ($ausf ? 'übernommen' : 'würde übernehmen'), ": $vor $nam ($mnr), eingestellt " . substr($eing, 0, 10) . ", Einspruch bis $einsp" . ($aufg ? ", erledigt $aufg" : ', OFFEN (laufender Vorgang)') . ($zum ? '' : ' [kein gewünschtes Datum erkennbar]') . "\n";
    $zeigen = function ($label, $v) { $v = trim(preg_replace('/\s+/', ' ', (string)$v)); if ($v !== '') echo "      $label: " . (mb_strlen($v) > 300 ? mb_substr($v, 0, 300) . '…' : $v) . "\n"; };
    $zeigen('PLZ / Ort', trim($plz . ' ' . $ort)); $zeigen('war Mitglied', trim((wi_jahr($r['von']) ?: '?') . '–' . (wi_jahr($r['bis']) ?: '?')));
    $zeigen('gewünscht zum', $zum); $zeigen('Erkenntnisse (iqplus)', $r['iqplus']); $zeigen('Rückstände (rueck)', $r['rueck']); $zeigen('Weisung', $r['weisung']);
    if ($ausf) {
        $ins->execute([$vor, $nam, $plz, $ort, $mnr, wi_jahr($r['von']), wi_jahr($r['bis']), $zum, $erk, trim((string)$r['rueck']), $eing, $einsp, $aufg]);
    }
    $z['neu']++;
}
echo "\nErgebnis: {$z['neu']} " . ($ausf ? 'übernommen' : 'zu übernehmen') . ", {$z['schon']} schon vorhanden, {$z['uebersprungen']} übersprungen, {$z['ohne_datum']} ohne Eingestellt-Datum weggelassen sowie {$z['alt']} Einträge vor $ab nicht berücksichtigt, {$z['ueberholt']} überholte (ohne Aufnahme, Fristende vor $stichtag) nicht übernommen, {$z['doppelt']} Mehrfacheinträge nicht doppelt übernommen. Davon {$z['aufgenommen']} erledigt, die übrigen offen" . ($ausf ? ($z['korr'] ? "; {$z['korr']} früher übernommene Zeilen im Erledigt-Stand korrigiert" : '') : ($z['korr_noetig'] ? "; bei {$z['korr_noetig']} früher übernommenen Zeilen würde der Erledigt-Stand korrigiert" : '; der Erledigt-Stand der schon vorhandenen Zeilen stimmt')) . ".\n";
