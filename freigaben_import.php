<?php
/**
 * freigaben_import.php - VEREINSSPEZIFISCH: Datenabruf aus der externen Mitgliederdatenbank (IQPlus) und Übernahme in die Freigaben.
 *
 * Diese Datei ist bewusst vom Rest des Moduls getrennt: Jeder Verein handhabt Abrechnungsdaten anders und passt sie an
 * (oder lässt sie weg). Eingeschaltet wird der Import unter Admin > Zahlungsfreigaben (Schalter "Datenimport").
 * Fehlt die Datei oder ist der Schalter aus, läuft das Modul ohne Import: Freigaben werden dann von der Kasse von Hand angelegt.
 * Das Modul erwartet von dieser Datei: freigaben_import_moeglich, freigaben_import_lauf, freigaben_import_faellig,
 * freigaben_import_offene, freigaben_import_einstellen, freigaben_iq_html, freigaben_iq_kopf, freigaben_iq_posi, freigaben_iq_auswerten, fg_ekey, freigaben_dubletten.
 */

// ---------------------------------------------------------------- IQPlus-Daten: Darstellung und Übernahme

/** Köpfe und Positionen mehrerer Vorgänge auf einmal laden (vermeidet 2 Abfragen je Zeile) */
function freigaben_iq_vorladen($pdo, array $ereignrs) {
    $c = &freigaben_iq_cache();
    $ids = [];
    foreach ($ereignrs as $e) { $e = (string)$e; if ($e !== '' && !isset($c['kopf'][$e])) $ids[$e] = true; }
    $ids = array_keys($ids);
    foreach (array_chunk($ids, 300) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        foreach ($chunk as $e) { $c['kopf'][$e] = false; $c['posi'][$e] = []; }
        $st = $pdo->prepare("SELECT * FROM fatkopf WHERE ereignr IN ($in)"); $st->execute($chunk);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) if ($c['kopf'][(string)$r['ereignr']] === false) $c['kopf'][(string)$r['ereignr']] = $r;
        $st = $pdo->prepare("SELECT * FROM fatposi WHERE ereignr IN ($in) ORDER BY posnr"); $st->execute($chunk);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $c['posi'][(string)$r['ereignr']][] = $r;
    }
}
function &freigaben_iq_cache() { static $c = ['kopf' => [], 'posi' => []]; return $c; }
function freigaben_iq_kopf($pdo, $ereignr) {
    $c = &freigaben_iq_cache(); $e = (string)$ereignr;
    if (isset($c['kopf'][$e])) return $c['kopf'][$e] ?: null;
    $st = $pdo->prepare("SELECT * FROM fatkopf WHERE ereignr = ? LIMIT 1"); $st->execute([$ereignr]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
function freigaben_iq_posi($pdo, $ereignr) {
    $c = &freigaben_iq_cache(); $e = (string)$ereignr;
    if (isset($c['posi'][$e])) return $c['posi'][$e];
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
        $h .= '<tr><td data-label="Pos">' . fg_h($z['pos']) . '</td><td data-label="Menge">' . fg_h($z['menge']) . '</td><td data-label="Einzel" style="text-align:right;">' . fg_euro($z['einzel']) . '</td><td data-label="Gesamt" style="text-align:right;">'
            . fg_euro($z['betrag']) . '</td><td data-label="Bezeichnung">' . fg_h($z['name']) . '</td><td data-label="Beleg">' . ($z['beleg'] ? fg_h($z['beleg']) : '') . '</td><td data-label="KSt">' . fg_h($z['kst']) . '</td></tr>';
    }
    $h .= '<tr class="fg-pos-sum"><td colspan="3"><strong>Gesamt</strong></td><td style="text-align:right;"><strong>' . fg_euro($kopf['gesamt']) . '</strong></td><td colspan="3"></td></tr></table>';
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
    ksort($f);
    return array_unique($f);   // dieselbe Person nie doppelt (der niedrigste Platz bleibt)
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
            $bdir = freigaben_beleg_dir($pdo);
            if ($bdir !== '' && is_dir($bdir) && is_writable($bdir)) {
                file_put_contents($bdir . DIRECTORY_SEPARATOR . $datei, freigaben_pdf(freigaben_iq_zeilen($pdo, $kopf['ereignr'], $belegnr)));
            } else { $datei = null; }
            $f = freigaben_zuordnung($pdo, $kopf, $a['summe']);
            $cols = ['belegnr' => $belegnr, 'ereignr' => $kopf['ereignr'], 'feld2' => fg_heute(), 'feld1' => fg_kuerzen($pdo, 'feld1', fg_name($pdo, $user['member_id'])),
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
