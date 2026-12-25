<?php
/**
 * tab_dokumente_allgemein.php – Allgemeine Dokumentensammlung
 *
 * Ersatz für das alte dokumente.php im neuen Look & Feel.
 * Kann als "PHP-Skript einbinden" im Admin-Steuerungsbereich konfiguriert werden.
 *
 * Benötigt: $pdo, $current_user (aus dem einbindenden index.php-Kontext).
 * Aus anderen Seiten (z. B. MTool, das nur $MNr kennt): dokumente_mtool.php einbinden.
 */

// Sicherstellen, dass Kontext vorhanden ist
if (!isset($pdo) || !isset($current_user)) {
    echo '<p style="color:#c00;padding:1em;">Fehler: Dieser Tab muss über index.php aufgerufen werden.</p>';
    return;
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/file_helpers.php';

// ── Zugriffsebene des aktuellen Nutzers ──────────────────────────────────────
$user_aktiv   = (int)($current_user['aktiv'] ?? get_member_access_level($current_user));
// $DOK_READONLY (z. B. von dokumente_mtool.php gesetzt): nur Ansicht, keine Bearbeitung/Uploads/Einstellungen -
// auch nicht für Admins; serverseitig wird jede Änderung abgewiesen.
$user_is_admin = (is_admin_user($current_user) || $user_aktiv >= 18) && empty($DOK_READONLY);

// Kategorien (identisch mit altem System)
$kat = ['', 'Satzung', 'Ordnungen', 'Richtlinien', 'Formulare',
        'MV-Unterlagen', 'Dokumentationen', 'Urteile etc.', 'Medien', 'Sonstige'];

// Tabelle auf Existenz prüfen
$table_ok = false;
try {
    $chk = $pdo->query("SHOW TABLES LIKE 'dokumente'");
    $table_ok = $chk && $chk->rowCount() > 0;
} catch (Exception $e) {}

if (!$table_ok) {
    echo '<div class="info-box" style="background:#fff3cd;border-left:4px solid #ffc107;">';
    echo '⚠️ Die Tabelle <code>dokumente</code> existiert noch nicht. ';
    echo '<a href="tools/install_dokumente.php">→ Jetzt anlegen</a></div>';
    return;
}

// ── Einbindung aus anderer Seite (z. B. MTool): Parameter der aufrufenden URL (steuer=…) erhalten ──
$dok_filter_keys = ['stichwort', 'sort', 'nuroeff', 'vorver', 'kalle'];
$dok_keep = [];
foreach ($_GET as $k => $v) {
    if (in_array($k, $dok_filter_keys, true) || preg_match('/^kaus\d+$/', $k) || is_array($v)) continue;
    $dok_keep[$k] = $v;
}
if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'index.php') {
    $dok_admin_url = '?tab=admin_init';
} else {
    // Einstellungsformular gehört zum Admin-Bereich der Sitzungsverwaltung: absolute URL dorthin
    $dok_docroot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    $dok_rel     = (strpos(str_replace('\\', '/', __DIR__), $dok_docroot) === 0) ? substr(str_replace('\\', '/', __DIR__), strlen($dok_docroot)) : '';
    $dok_admin_url = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '')
        . $dok_rel . '/index.php?tab=admin_init';
}

// ── Upload-Verzeichnis (Server-Pfad) und Basis-URL aus svconfig ──────────────
$updir_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'dokumente_upload_dir' LIMIT 1");
$upload_dir = $updir_stmt ? ($updir_stmt->fetchColumn() ?: '../docs/') : '../docs/';
if (substr($upload_dir, -1) !== '/') $upload_dir .= '/';

$baseurl_stmt = @$pdo->query("SELECT config_value FROM svconfig WHERE config_key = 'dokumente_base_url' LIMIT 1");
$dok_base_url = $baseurl_stmt ? ($baseurl_stmt->fetchColumn() ?: '') : '';
if ($dok_base_url !== '' && substr($dok_base_url, -1) !== '/') $dok_base_url .= '/';

// ── POST-Verarbeitung ─────────────────────────────────────────────────────────
$flash_ok  = '';
$flash_err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dok_action'])) {
    if (!$user_is_admin) {
        $flash_err = 'Keine Berechtigung.';
    } else {
        $action = $_POST['dok_action'];

        try {
        if ($action === 'save_meta') {
            // Metadaten eines vorhandenen Eintrags speichern
            $id = (int)($_POST['dok_id'] ?? 0);
            $zu_lang = '';
            if ($id > 0) {
                // Eingaben gegen die Spaltenlängen der Tabelle prüfen (die Tabelle stammt teils aus dem älteren System)
                $col_len = [];
                foreach ($pdo->query("SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dokumente'")->fetchAll(PDO::FETCH_NUM) as $c) {
                    $col_len[strtolower($c[0])] = $c[1] !== null ? (int)$c[1] : null;
                }
                foreach (['titel' => 'Titel', 'kurzurl' => 'Kurz-URL', 'version' => 'Version', 'adminbem' => 'Admin-Bemerkung'] as $f => $label) {
                    $len = mb_strlen(trim($_POST[$f] ?? ''));
                    if (!empty($col_len[$f]) && $len > $col_len[$f]) {
                        $zu_lang = $label . ' ist zu lang (' . $len . ' Zeichen, in dieser Datenbank erlaubt: ' . $col_len[$f] . '). Gesendet wurde: "'
                            . mb_substr(trim($_POST[$f] ?? ''), 0, 60) . (mb_strlen(trim($_POST[$f] ?? '')) > 60 ? '…' : '') . '"';
                        break;
                    }
                }
            }
            if ($zu_lang !== '') {
                $flash_err = 'Nicht gespeichert: ' . $zu_lang;
            } elseif ($id > 0) {
                $stmt = $pdo->prepare("UPDATE dokumente SET
                    titel=?, beschreibung=?, stichworte=?, version=?,
                    kurzurl=?, zugriff=?, k1=?, adminbem=?, datum=?
                    WHERE id=?");
                $stmt->execute([
                    trim($_POST['titel']     ?? ''),
                    trim($_POST['beschreibung'] ?? ''),
                    trim($_POST['stichworte'] ?? ''),
                    trim($_POST['version']   ?? ''),
                    trim($_POST['kurzurl']   ?? ''),
                    (int)($_POST['zugriff']  ?? 0),
                    (int)($_POST['k1']       ?? 0),
                    trim($_POST['adminbem']  ?? ''),
                    trim($_POST['datum']     ?? date('Y-m-d')),
                    $id,
                ]);
                $flash_ok = 'Eintrag gespeichert.';

                // Dateiname ändern (nur Dateien, keine Links): Datei auf dem Server und Name in der Liste
                if (isset($_POST['new_name']) && trim($_POST['new_name']) !== '') {
                    $row = $pdo->query("SELECT verz, name FROM dokumente WHERE id=$id")->fetch();
                    if ($row && $row['verz'] !== '' && strpos($row['name'], '://') === false) {
                        $prefix = in_array(substr($row['name'], 0, 3), ['xxx', 'vvv'], true) ? substr($row['name'], 0, 3) : '';
                        $cur    = substr($row['name'], strlen($prefix));
                        $ext    = pathinfo($cur, PATHINFO_EXTENSION);
                        $clean  = sv_clean_filename($_POST['new_name'], $ext);
                        if ($clean === '') {
                            $flash_ok = '';
                            $flash_err = 'Der neue Dateiname enthält keine verwendbaren Zeichen.';
                        } else {
                            $new_name = $prefix . $clean . ($ext !== '' ? '.' . $ext : '');
                            if ($new_name !== $row['name']) {
                                $loc      = sv_locate_file($row['verz'], $row['name']);
                                $old_path = $loc['pfad'];
                                $new_path = ($old_path !== null) ? dirname($old_path) . '/' . $new_name : '';
                                if ($old_path === null) {
                                    $flash_ok = '';
                                    $flash_err = 'Dateiname nicht geändert: Die Datei "' . $row['name'] . '" wurde auf dem Server nicht gefunden. Durchsucht: '
                                        . implode(' | ', $loc['versucht']);
                                } elseif (file_exists($new_path)) {
                                    $flash_ok = '';
                                    $flash_err = 'Dateiname nicht geändert: Eine Datei mit diesem Namen existiert bereits.';
                                } elseif (!@rename($old_path, $new_path)) {
                                    $flash_ok = '';
                                    $flash_err = 'Dateiname nicht geändert: Umbenennen auf dem Server nicht möglich (Rechte prüfen).';
                                } else {
                                    try {
                                        $pdo->prepare("UPDATE dokumente SET name=? WHERE id=?")->execute([$new_name, $id]);
                                        $flash_ok = 'Eintrag gespeichert. Dateiname geändert in ' . $new_name . '.';
                                    } catch (Throwable $e) {
                                        @rename($new_path, $old_path);
                                        $flash_ok = '';
                                        $flash_err = 'Dateiname nicht geändert: Datenbankfehler.';
                                    }
                                }
                            }
                        }
                    }
                }
            }

        } elseif ($action === 'new_link') {
            // Neuer Eintrag als externer Link
            $titel = trim($_POST['titel'] ?? '');
            $link  = trim($_POST['linkneu'] ?? '');
            if ($titel && $link) {
                $stmt = $pdo->prepare("INSERT INTO dokumente
                    (name, verz, datum, groesse, titel, kurzurl, version, zugriff, beschreibung, stichworte, k1, adminbem)
                    VALUES (?, '', ?, 0, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $link,
                    date('Y-m-d'),
                    $titel,
                    trim($_POST['kurzurl'] ?? ''),
                    trim($_POST['version'] ?? ''),
                    (int)($_POST['zugriff'] ?? 0),
                    trim($_POST['beschreibung'] ?? ''),
                    trim($_POST['stichworte']   ?? ''),
                    (int)($_POST['k1'] ?? 0),
                    trim($_POST['adminbem'] ?? ''),
                ]);
                $flash_ok = 'Link gespeichert.';
            } else {
                $flash_err = 'Titel und Link sind Pflichtfelder.';
            }

        } elseif ($action === 'upload') {
            // Datei hochladen
            $titel = trim($_POST['titel'] ?? '');
            if (!$titel) {
                $flash_err = 'Bitte einen Titel eingeben.';
            } elseif (empty($_FILES['datei']['name'])) {
                $flash_err = 'Keine Datei ausgewählt.';
            } else {
                $filename = basename($_FILES['datei']['name']);
                $target   = $upload_dir . $filename;
                if (file_exists($target)) {
                    $flash_err = "Datei \"{$filename}\" existiert bereits im Upload-Verzeichnis.";
                } elseif (!is_dir($upload_dir)) {
                    $flash_err = "Upload-Verzeichnis \"{$upload_dir}\" nicht gefunden.";
                } elseif (move_uploaded_file($_FILES['datei']['tmp_name'], $target)) {
                    $size = filesize($target) ?: 0;
                    $stmt = $pdo->prepare("INSERT INTO dokumente
                        (name, verz, datum, groesse, titel, kurzurl, version, zugriff, beschreibung, stichworte, k1, adminbem)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $filename,
                        $upload_dir,
                        date('Y-m-d'),
                        $size,
                        $titel,
                        trim($_POST['kurzurl']     ?? ''),
                        trim($_POST['version']     ?? ''),
                        (int)($_POST['zugriff']    ?? 0),
                        trim($_POST['beschreibung'] ?? ''),
                        trim($_POST['stichworte']   ?? ''),
                        (int)($_POST['k1']          ?? 0),
                        trim($_POST['adminbem']     ?? ''),
                    ]);
                    $flash_ok = "Datei \"{$filename}\" hochgeladen.";
                } else {
                    $flash_err = 'Hochladen fehlgeschlagen (Serverrechte prüfen).';
                }
            }

        } elseif ($action === 'replace_file') {
            // Datei eines Eintrags austauschen (Titel, Kurz-URL, Zugriff usw. bleiben erhalten)
            $id  = (int)($_POST['dok_id'] ?? 0);
            $row = $id > 0 ? $pdo->query("SELECT verz, name FROM dokumente WHERE id=$id")->fetch() : false;
            $up  = $_FILES['datei_neu'] ?? null;
            if (!$row || $row['verz'] === '' || strpos($row['name'], '://') !== false) {
                $flash_err = 'Austauschen ist nur bei Einträgen mit Datei möglich.';
            } elseif (!$up || empty($up['name']) || ($up['error'] ?? 0) !== UPLOAD_ERR_OK) {
                $flash_err = 'Keine Datei ausgewählt oder Hochladen fehlgeschlagen (Fehlercode ' . (int)($up['error'] ?? -1) . ').';
            } else {
                $loc     = sv_locate_file($row['verz'], $row['name']);
                $old     = $loc['pfad'];
                $up_name = basename($up['name']);
                $up_ext  = pathinfo($up_name, PATHINFO_EXTENSION);
                $prefix  = in_array(substr($row['name'], 0, 3), ['xxx', 'vvv'], true) ? substr($row['name'], 0, 3) : '';
                $cur     = substr($row['name'], strlen($prefix));
                if (($_POST['namensmodus'] ?? 'alt') === 'neu') {
                    $clean = sv_clean_filename(pathinfo($up_name, PATHINFO_FILENAME), $up_ext);
                } else {
                    $cur_ext = pathinfo($cur, PATHINFO_EXTENSION);
                    $clean   = sv_clean_filename($cur_ext !== '' ? substr($cur, 0, -strlen($cur_ext) - 1) : $cur, '');
                }
                $new_name = $prefix . $clean . ($up_ext !== '' ? '.' . $up_ext : '');
                // Gleicher Name wie bisher (bzw. gleiche Endung bei beibehaltenem Namen): den gespeicherten Namen unverändert lassen
                if ($up_name === $cur || (($_POST['namensmodus'] ?? 'alt') !== 'neu' && strcasecmp($up_ext, pathinfo($cur, PATHINFO_EXTENSION)) === 0)) {
                    $new_name = $row['name'];
                }
                if ($old === null) {
                    $flash_err = 'Nicht ausgetauscht: Die bisherige Datei "' . $row['name'] . '" wurde auf dem Server nicht gefunden.';
                } elseif ($clean === '' || preg_match('/\.(php\d?|phtml|phar|pl|cgi|sh|exe|htaccess)$/i', $new_name)) {
                    $flash_err = 'Nicht ausgetauscht: Dateiname oder Dateityp nicht zulässig.';
                } else {
                    $new_path = dirname($old) . '/' . $new_name;
                    if ($new_path !== $old && file_exists($new_path)) {
                        $flash_err = 'Nicht ausgetauscht: Eine andere Datei mit dem Namen "' . $new_name . '" existiert bereits.';
                    } elseif (!@move_uploaded_file($up['tmp_name'], $new_path . '.neu')) {
                        $flash_err = 'Nicht ausgetauscht: Hochladen auf den Server nicht möglich (Rechte prüfen).';
                    } else {
                        $tmp = $new_path . '.neu';
                        $bak = $old . '.alt';
                        // alte Datei sichern, neue an den Platz, erst dann Datenbank, zuletzt Sicherung löschen
                        if (!@rename($old, $bak)) {
                            @unlink($tmp);
                            $flash_err = 'Nicht ausgetauscht: Die bisherige Datei lässt sich nicht ersetzen (Rechte prüfen).';
                        } elseif (!@rename($tmp, $new_path)) {
                            @rename($bak, $old); @unlink($tmp);
                            $flash_err = 'Nicht ausgetauscht: Die neue Datei lässt sich nicht ablegen.';
                        } else {
                            try {
                                $pdo->prepare("UPDATE dokumente SET name=?, groesse=?, datum=? WHERE id=?")
                                    ->execute([$new_name, filesize($new_path) ?: 0, date('Y-m-d'), $id]);
                                @unlink($bak);
                                $flash_ok = 'Datei ausgetauscht' . ($new_name !== $row['name'] ? ' (neuer Dateiname: ' . $new_name . ')' : '') . '.';
                            } catch (Throwable $e) {
                                @unlink($new_path); @rename($bak, $old);
                                $flash_err = 'Nicht ausgetauscht: Datenbankfehler, die alte Datei ist unverändert.';
                            }
                        }
                    }
                }
            }

        } elseif ($action === 'hide') {
            $id = (int)($_POST['dok_id'] ?? 0);
            if ($id > 0) {
                // Datei umbenennen: Präfix xxx
                $row = $pdo->query("SELECT verz, name FROM dokumente WHERE id=$id")->fetch();
                $flash_ok = 'Eintrag verborgen.';
                if ($row && $row['verz'] && $row['name'] && substr($row['name'], 0, 3) !== 'xxx') {
                    $loc = sv_locate_file($row['verz'], $row['name']);
                    if ($loc['pfad'] !== null) {
                        $real = basename($loc['pfad']);   // tatsächlicher Dateiname auf dem Server (Datenbank wird daran angeglichen)
                        $new = dirname($loc['pfad']) . '/xxx' . $real;
                        if (@rename($loc['pfad'], $new)) {
                            $pdo->prepare("UPDATE dokumente SET name=?, zugriff=99 WHERE id=?")
                                ->execute(['xxx' . $real, $id]);
                        } else {
                            $flash_ok = '';
                            $flash_err = 'Nicht verborgen: Die Datei konnte nicht umbenannt werden (Rechte prüfen).';
                        }
                    } else {
                        // Datei nicht auffindbar: Eintrag trotzdem verbergen, aber warnen (Datei bleibt unter dem alten Namen abrufbar)
                        $pdo->prepare("UPDATE dokumente SET zugriff=99 WHERE id=?")->execute([$id]);
                        $flash_err = 'Eintrag verborgen, aber die Datei wurde auf dem Server nicht gefunden und konnte nicht umbenannt werden. Durchsucht: '
                            . implode(' | ', $loc['versucht']);
                    }
                } else {
                    $pdo->prepare("UPDATE dokumente SET zugriff=99 WHERE id=?")->execute([$id]);
                }
            }

        } elseif ($action === 'mark_old') {
            $id = (int)($_POST['dok_id'] ?? 0);
            if ($id > 0) {
                $row = $pdo->query("SELECT verz, name FROM dokumente WHERE id=$id")->fetch();
                $flash_ok = 'Als überholt markiert.';
                if ($row && $row['verz'] && $row['name']
                    && substr($row['name'], 0, 3) !== 'vvv' && substr($row['name'], 0, 3) !== 'xxx') {
                    $loc = sv_locate_file($row['verz'], $row['name']);
                    if ($loc['pfad'] !== null) {
                        $real = basename($loc['pfad']);   // tatsächlicher Dateiname auf dem Server (Datenbank wird daran angeglichen)
                        $new = dirname($loc['pfad']) . '/vvv' . $real;
                        if (@rename($loc['pfad'], $new)) {
                            $pdo->prepare("UPDATE dokumente SET name=? WHERE id=?")->execute(['vvv' . $real, $id]);
                        } else {
                            $flash_ok = '';
                            $flash_err = 'Nicht markiert: Die Datei konnte nicht umbenannt werden (Rechte prüfen).';
                        }
                    } else {
                        $flash_ok = '';
                        $flash_err = 'Nicht markiert: Die Datei wurde auf dem Server nicht gefunden. Durchsucht: ' . implode(' | ', $loc['versucht']);
                    }
                }
            }

        } elseif ($action === 'delete') {
            $id = (int)($_POST['dok_id'] ?? 0);
            if ($id > 0) {
                $row = $pdo->query("SELECT verz, name FROM dokumente WHERE id=$id")->fetch();
                $flash_ok = 'Eintrag gelöscht.';
                if ($row && $row['verz'] && $row['name'] && strpos($row['name'], '://') === false) {
                    $loc = sv_locate_file($row['verz'], $row['name']);
                    if ($loc['pfad'] !== null) {
                        @unlink($loc['pfad']);
                    } else {
                        $flash_ok = 'Eintrag gelöscht. Hinweis: Die Datei wurde auf dem Server nicht gefunden und ist ggf. noch vorhanden. Durchsucht: '
                            . implode(' | ', $loc['versucht']);
                    }
                }
                $pdo->prepare("DELETE FROM dokumente WHERE id=?")->execute([$id]);
            }

        } elseif ($action === 'save_sammler') {
            // Link-Sammlung speichern
            $sid   = (int)($_POST['sid'] ?? 0);
            $titel = trim($_POST['s_titel'] ?? '');
            $descr = trim($_POST['s_beschreibung'] ?? '');
            $url   = trim($_POST['s_url'] ?? '');
            if ($titel && $url) {
                $_tbl = @$pdo->query("SHOW TABLES LIKE 'doksammler'");
                if ($_tbl && $_tbl->rowCount() > 0) {
                    if ($sid > 0) {
                        $pdo->prepare("UPDATE doksammler SET titel=?, beschreibung=?, url=? WHERE id=?")
                            ->execute([$titel, $descr, $url, $sid]);
                    } else {
                        $pdo->prepare("INSERT INTO doksammler (titel, beschreibung, url) VALUES (?,?,?)")
                            ->execute([$titel, $descr, $url]);
                    }
                    $flash_ok = 'Link-Sammlung gespeichert.';
                }
            }

        } elseif ($action === 'delete_sammler') {
            $sid = (int)($_POST['sid'] ?? 0);
            if ($sid > 0) {
                $pdo->prepare("DELETE FROM doksammler WHERE id=?")->execute([$sid]);
                $flash_ok = 'Link-Sammlung gelöscht.';
            }
        }
        } catch (PDOException $e) {
            // Datenbankfehler (z. B. Wert zu lang für die Spalte) als Meldung statt als Fatal Error anzeigen
            error_log('Dokumentensammlung: ' . $e->getMessage());
            $flash_ok  = '';
            $flash_err = 'Nicht gespeichert (Datenbankfehler): ' . $e->getMessage();
        }
    }
}

// ── Filter-Parameter aus GET/POST ────────────────────────────────────────────
$sort       = (int)($_GET['sort']      ?? $_POST['sort']      ?? 0);
$stichwort  = trim($_GET['stichwort'] ?? $_POST['stichwort'] ?? '');
$nuroeff    = (int)($_GET['nuroeff']  ?? $_POST['nuroeff']  ?? 0);
$vorver     = (int)($_GET['vorver']   ?? $_POST['vorver']   ?? 0);
// Kategorie-Auswahl
$kauswahl = [];
$q_kat = 0;
for ($i = 1; $i < count($kat); $i++) {
    $kauswahl[$i] = (int)($_GET["kaus$i"] ?? $_POST["kaus$i"] ?? 0);
    if ($kauswahl[$i]) $q_kat++;
}
if ($q_kat === 0) {
    // Standard: erste 4 Kategorien
    for ($i = 1; $i <= 4; $i++) $kauswahl[$i] = 1;
}
if (isset($_GET['kalle']) || isset($_POST['kalle'])) {
    for ($i = 1; $i < count($kat); $i++) $kauswahl[$i] = 1;
}

// ── Dokumente abfragen ────────────────────────────────────────────────────────
$where_parts = [];
$params_q    = [];

// Zugriffsfilter
if ($user_is_admin) {
    // Admin sieht alles inkl. xxx-Dateien
} else {
    $where_parts[] = 'zugriff <= ?';
    $params_q[]    = $user_aktiv;
    $where_parts[] = 'name NOT LIKE "xxx%"';
}

// Vorversionen
if (!$vorver) $where_parts[] = 'name NOT LIKE "vvv%"';

// Nur öffentlich (zugriff < 2) wenn nicht aktiver Funktionsträger
if ($user_aktiv < 2 && !$user_is_admin && !$nuroeff) {
    // nichts – durch Zugriffsfilter oben bereits erledigt
}

// Kategorie-Filter
$kat_or = [];
for ($i = 1; $i < count($kat); $i++) {
    if ($kauswahl[$i]) { $kat_or[] = "k1 = ?"; $params_q[] = $i; }
}
if ($kat_or) $where_parts[] = '(' . implode(' OR ', $kat_or) . ')';

// Stichwort-Filter
if (strlen($stichwort) >= 2) {
    $where_parts[] = '(titel LIKE ? OR beschreibung LIKE ? OR stichworte LIKE ?)';
    $sw = '%' . $stichwort . '%';
    array_push($params_q, $sw, $sw, $sw);
}

$where_sql = $where_parts ? 'WHERE ' . implode(' AND ', $where_parts) : '';

$order_sql = match($sort) {
    1 => 'ORDER BY datum DESC, k1 ASC',
    2 => 'ORDER BY titel ASC',
    4 => 'ORDER BY zugriff DESC, datum DESC',
    default => 'ORDER BY k1 ASC, zugriff ASC, datum DESC',
};

$stmt_docs = $pdo->prepare("SELECT id, verz, name, datum, groesse, kurzurl, titel, zugriff, k1, version, beschreibung, stichworte, adminbem FROM dokumente $where_sql $order_sql");
$stmt_docs->execute($params_q);
$docs = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);
// Tabellen aus dem älteren System enthalten NULL statt leerer Werte: als '' behandeln (sonst PHP-8.1+-Deprecated-Meldungen
// im Text, bei Formularfeldern sogar im value-Attribut -> beim Speichern landet die Meldung als Wert in der Datenbank)
$dok_null_zu_leer = function (array $rows): array {
    foreach ($rows as &$r) {
        foreach ($r as $k => $v) { if ($v === null) $r[$k] = ''; }
    }
    return $rows;
};
$docs = $dok_null_zu_leer($docs);

// ── Sammler laden ─────────────────────────────────────────────────────────────
$sammler = [];
$sammler_tbl = @$pdo->query("SHOW TABLES LIKE 'doksammler'");
$has_sammler_tbl = $sammler_tbl && $sammler_tbl->rowCount() > 0;
if ($has_sammler_tbl) {
    $sammler = $pdo->query("SELECT * FROM doksammler ORDER BY sort_nr ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $sammler = $dok_null_zu_leer($sammler);
}

// ── Hilfsfunktionen ──────────────────────────────────────────────────────────
/** Beschreibungen aus dem älteren System enthalten teils <br> als Text: als Zeilenumbruch behandeln (Rest bleibt escaped) */
function dok_text(string $s): string {
    return preg_replace('#<br\s*/?>#i', "\n", $s);
}
function dok_ext(string $name): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return $ext ?: '–';
}
function dok_size(int $bytes): string {
    if ($bytes <= 0) return '';
    if ($bytes < 1024) return $bytes . ' B';
    return round($bytes / 1024) . ' kB';
}
function dok_is_link(array $doc): bool {
    return $doc['verz'] === '' && strpos($doc['name'], '://') !== false;
}
function dok_href(array $doc): string {
    global $dok_base_url;
    if (dok_is_link($doc)) return htmlspecialchars($doc['name']);
    if ($doc['kurzurl'])   return htmlspecialchars($doc['kurzurl']);
    // Basis-URL konfiguriert → immer verwenden
    if ($dok_base_url !== '') return htmlspecialchars($dok_base_url . basename($doc['name']));
    // Fallback: Pfad aus verz+name (funktioniert nur wenn verz eine gültige URL ist)
    return htmlspecialchars($doc['verz'] . $doc['name']);
}

?>
<style>
/* ── Dokumentensammlung ─────────────────────────────────────── */
.dok-toolbar { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; margin-bottom:18px; }
.dok-toolbar input[type=text],
.dok-toolbar select { padding:6px 10px; border:1px solid #ddd; border-radius:5px; font-size:13px; }
.dok-kat-pills { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:16px; }
.dok-kat-pill {
    display:inline-flex; align-items:center; gap:5px; cursor:pointer;
    padding:4px 10px; border-radius:20px; font-size:12px; font-weight:600;
    border:2px solid transparent; user-select:none; transition:.15s;
}
.dok-kat-pill input { display:none; }
.dok-kat-pill.on  { background:#667eea; color:#fff; border-color:#667eea; }
.dok-kat-pill.off { background:#f0f0f0; color:#555; border-color:#ddd; }
.dok-kat-pill.off:hover { border-color:#999; }
.dok-root, .dok-root .dok-toolbar, .dok-root .dok-toolbar > div, .dok-root .dok-kat-pills, .dok-root .dok-edit-form,
.dok-root .dok-table th, .dok-root .dok-table td, .dok-root .dok-cat-head, .dok-root summary, .dok-root p { text-align:left; }
.dok-table { width:100%; border-collapse:collapse; font-size:13px; }
.dok-table th { background:#667eea; color:#fff; padding:8px 10px; text-align:left; font-weight:600; }
.dok-table td { padding:8px 10px; border-bottom:1px solid #eee; vertical-align:top; }
.dok-table tr:hover td { background:#f8f8ff; }
.dok-cat-head { background:#f0f0f8; font-weight:700; font-size:13px; color:#555; }
.dok-title-link { font-weight:600; color:#333; text-decoration:none; }
.dok-title-link:hover { color:#667eea; text-decoration:underline; }
.dok-badge-ext { display:inline-block; padding:1px 6px; border-radius:3px; font-size:11px; font-weight:700; background:#e8eaf6; color:#3949ab; margin-right:4px; text-transform:uppercase; }
.dok-badge-intern { background:#fff3e0; color:#e65100; font-size:11px; padding:1px 5px; border-radius:3px; }
.dok-badge-old { background:#f5f5f5; color:#999; font-size:11px; padding:1px 5px; border-radius:3px; }
.dok-badge-hidden { background:#fce4ec; color:#c62828; font-size:11px; padding:1px 5px; border-radius:3px; }
.dok-desc { color:#555; font-size:12px; margin-top:2px; }
.dok-edit-row td { background:#fffde7; border-bottom:2px solid #fff9c4; padding:12px 10px; }
.dok-edit-form { display:grid; grid-template-columns:repeat(auto-fill,minmax(200px,1fr)); gap:8px; }
.dok-edit-form label { font-size:11px; font-weight:600; color:#666; display:block; margin-bottom:2px; }
.dok-edit-form input,.dok-edit-form textarea,.dok-edit-form select {
    width:100%; padding:5px 8px; border:1px solid #ccc; border-radius:4px; font-size:12px; box-sizing:border-box; }
.dok-edit-form textarea { resize:vertical; min-height:48px; }
.dok-act-btn { font-size:11px; padding:3px 8px; border:none; border-radius:4px; cursor:pointer; }
.dok-act-save   { background:#4caf50; color:#fff; }
.dok-act-hide   { background:#ff9800; color:#fff; }
.dok-act-old    { background:#9e9e9e; color:#fff; }
.dok-act-delete { background:#f44336; color:#fff; }
.dok-act-btn:hover { opacity:.85; }
.dok-section-head { font-size:16px; font-weight:700; margin:24px 0 10px; color:#333; border-left:4px solid #667eea; padding-left:10px; }
.sammler-table { width:100%; border-collapse:collapse; font-size:13px; }
.sammler-table td { padding:8px 10px; border-bottom:1px solid #eee; vertical-align:top; }
.sammler-table th { background:#667eea; color:#fff; padding:8px 10px; text-align:left; }
.flash-ok  { background:#e8f5e9; border-left:4px solid #4caf50; padding:10px 14px; border-radius:4px; margin-bottom:14px; color:#2e7d32; }
.flash-err { background:#fce4ec; border-left:4px solid #f44336; padding:10px 14px; border-radius:4px; margin-bottom:14px; color:#c62828; }
/* Explizites Dark-Mode-Fix für Konfigurationsbereich */
html.dark-mode .dok-config-box,
body.dark-mode .dok-config-box {
    background: var(--bg-secondary, #2d2d2d) !important;
    color: var(--text-primary, #e0e0e0) !important;
    border-color: var(--border-color, #444) !important;
}
html.dark-mode .dok-config-box label,
body.dark-mode .dok-config-box label,
html.dark-mode .dok-config-box small,
body.dark-mode .dok-config-box small {
    color: var(--text-secondary, #ccc) !important;
}
html.dark-mode .dok-config-box code,
body.dark-mode .dok-config-box code {
    background: #1a1a1a !important;
    color: #aaddff !important;
}
@media(max-width:640px) {
    .dok-table,.dok-table tbody,.dok-table tr,.dok-table td { display:block; }
    .dok-table th { display:none; }
    .dok-table td { border-bottom:none; padding:4px 8px; }
    .dok-table tr { border:1px solid #e0e0e0; border-radius:6px; margin-bottom:8px; padding:6px; }
}
</style>

<div class="dok-root">
<h2>📁 Dokumentensammlung</h2>

<?php if ($flash_ok):  ?><div class="flash-ok">✅ <?= htmlspecialchars($flash_ok) ?></div><?php endif; ?>
<?php if ($flash_err): ?><div class="flash-err">❌ <?= htmlspecialchars($flash_err) ?></div><?php endif; ?>

<p style="color:#555;font-size:13px;margin-bottom:16px;">
    Hier findest du zentrale Dokumente für das Vereinsleben – in der jeweils aktuellen Version.
</p>

<!-- ── Admin: Neues Dokument / Link hinzufügen ── -->
<?php if ($user_is_admin): ?>
<button class="accordion-button" onclick="toggleAccordion(this)" style="margin-bottom:12px;">
    ➕ Neues Dokument / Link hinzufügen
</button>
<div class="accordion-content" style="padding:16px;border:1px solid #ddd;border-radius:0 0 6px 6px;margin-bottom:18px;">
    <div style="display:flex;gap:30px;flex-wrap:wrap;">

        <!-- Datei hochladen -->
        <form method="POST" enctype="multipart/form-data" style="flex:1;min-width:280px;">
            <input type="hidden" name="dok_action" value="upload">
            <h4 style="margin:0 0 10px;">Datei hochladen</h4>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Datei</label>
                    <input type="file" name="datei" style="font-size:13px;">
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Titel *</label>
                    <input type="text" name="titel" placeholder="Kurzer, einprägsamer Titel" required>
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Version</label>
                    <input type="text" name="version" placeholder="z.B. 2024">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Kategorie</label>
                    <select name="k1">
                        <?php for ($i=1;$i<count($kat);$i++) echo "<option value=\"$i\">{$kat[$i]}</option>"; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Zugriff (0–19)</label>
                    <input type="number" name="zugriff" value="0" min="0" max="19">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Kurz-URL</label>
                    <input type="text" name="kurzurl" placeholder="link.example.de/xyz">
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Beschreibung</label>
                    <input type="text" name="beschreibung" placeholder="Was ist dieses Dokument?">
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Stichworte</label>
                    <input type="text" name="stichworte" placeholder="z.B. Satzung, Satzungsänderung, 2023">
                </div>
            </div>
            <small style="color:#888;">Upload-Verzeichnis: <code><?= htmlspecialchars($upload_dir) ?></code></small><br>
            <button type="submit" class="btn-primary" style="margin-top:8px;">⬆️ Hochladen</button>
        </form>

        <div style="width:1px;background:#ddd;"></div>

        <!-- Externen Link eintragen -->
        <form method="POST" style="flex:1;min-width:280px;">
            <input type="hidden" name="dok_action" value="new_link">
            <h4 style="margin:0 0 10px;">Externen Link eintragen</h4>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">URL *</label>
                    <input type="text" name="linkneu" placeholder="https://..." required>
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Titel *</label>
                    <input type="text" name="titel" placeholder="Kurzer, einprägsamer Titel" required>
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Version</label>
                    <input type="text" name="version" placeholder="z.B. 2024">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Kategorie</label>
                    <select name="k1">
                        <?php for ($i=1;$i<count($kat);$i++) echo "<option value=\"$i\">{$kat[$i]}</option>"; ?>
                    </select>
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Zugriff (0–19)</label>
                    <input type="number" name="zugriff" value="0" min="0" max="19">
                </div>
                <div>
                    <label style="font-size:12px;font-weight:600;">Kurz-URL</label>
                    <input type="text" name="kurzurl" placeholder="Alias/Shortlink">
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Beschreibung</label>
                    <input type="text" name="beschreibung" placeholder="Worum geht es?">
                </div>
                <div style="grid-column:span 2;">
                    <label style="font-size:12px;font-weight:600;">Stichworte</label>
                    <input type="text" name="stichworte">
                </div>
            </div>
            <button type="submit" class="btn-primary" style="margin-top:8px;">🔗 Link speichern</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ── Filter-Toolbar ── -->
<form method="GET" action="" id="dok-filter-form" style="margin-bottom:12px;">
    <?php foreach ($dok_keep as $k => $v): ?>
    <input type="hidden" name="<?= htmlspecialchars($k) ?>" value="<?= htmlspecialchars($v) ?>">
    <?php endforeach; ?>
    <div class="dok-toolbar">
        <div>
            <label style="font-size:12px;font-weight:600;display:block;margin-bottom:3px;">Suche</label>
            <input type="text" name="stichwort" value="<?= htmlspecialchars($stichwort) ?>" placeholder="Stichwort …" style="width:180px;">
        </div>
        <div>
            <label style="font-size:12px;font-weight:600;display:block;margin-bottom:3px;">Sortierung</label>
            <select name="sort">
                <option value="0" <?= $sort===0?'selected':'' ?>>Nach Kategorie</option>
                <option value="1" <?= $sort===1?'selected':'' ?>>Aktuellste zuerst</option>
                <option value="2" <?= $sort===2?'selected':'' ?>>Alphabetisch</option>
                <?php if ($user_is_admin): ?>
                <option value="4" <?= $sort===4?'selected':'' ?>>Nach Zugriffsziffer</option>
                <?php endif; ?>
            </select>
        </div>
        <?php if ($user_aktiv >= 2 || $user_is_admin): ?>
        <div style="align-self:flex-end;">
            <label style="font-size:12px;cursor:pointer;">
                <input type="checkbox" name="nuroeff" value="1" <?= $nuroeff?'checked':'' ?> onchange="this.form.submit()">
                Interne Dokumente zeigen
            </label>
        </div>
        <div style="align-self:flex-end;">
            <label style="font-size:12px;cursor:pointer;">
                <input type="checkbox" name="vorver" value="1" <?= $vorver?'checked':'' ?> onchange="this.form.submit()">
                Vorversionen zeigen
            </label>
        </div>
        <?php endif; ?>
        <button type="submit" class="btn-primary" style="padding:7px 18px;align-self:flex-end;">🔍 Filtern</button>
        <a href="?<?= htmlspecialchars(http_build_query($dok_keep)) ?>" class="btn-primary" style="padding:7px 14px;align-self:flex-end;background:#999;display:inline-block;border-radius:4px;color:#fff;text-decoration:none;font-size:13px;">↺ Reset</a>
    </div>

    <!-- Kategorie-Pills -->
    <div class="dok-kat-pills">
        <span style="font-size:12px;font-weight:600;align-self:center;margin-right:4px;">Kategorien:</span>
        <?php for ($i = 1; $i < count($kat); $i++): ?>
        <label class="dok-kat-pill <?= $kauswahl[$i] ? 'on' : 'off' ?>" id="pill-<?= $i ?>">
            <input type="checkbox" name="kaus<?= $i ?>" value="1" <?= $kauswahl[$i]?'checked':'' ?>
                   onchange="updatePill(this,<?= $i ?>)">
            <?= htmlspecialchars($kat[$i]) ?>
        </label>
        <?php endfor; ?>
        <a href="?<?= htmlspecialchars(http_build_query($dok_keep + ['kalle' => 1] + ($sort ? ['sort' => $sort] : []))) ?>" class="dok-kat-pill" style="text-decoration:none;background:#fff;color:#667eea;border-color:#667eea;">alle</a>
    </div>
</form>

<!-- ── Dokumentenliste ── -->
<?php if (empty($docs)): ?>
<div class="info-box">Keine Dokumente für die gewählten Filter gefunden.</div>
<?php else: ?>
<table class="dok-table">
    <thead>
        <tr>
            <th style="width:35%;">Dokument</th>
            <th style="width:35%;">Beschreibung</th>
            <th style="width:10%;">Typ / Größe</th>
            <th style="width:10%;">Datum</th>
            <?php if ($user_is_admin): ?><th style="width:10%;">Admin</th><?php endif; ?>
        </tr>
    </thead>
    <tbody>
    <?php
    $last_kat = -1;
    foreach ($docs as $doc):
        $is_link   = dok_is_link($doc);
        $is_hidden = substr($doc['name'], 0, 3) === 'xxx';
        $is_old    = substr($doc['name'], 0, 3) === 'vvv';
        $href      = dok_href($doc);
        $ext       = $is_link ? 'URL' : dok_ext($doc['name']);
        $size_str  = dok_size((int)$doc['groesse']);

        // Kategorietrennzeile
        if ($sort === 0 && $doc['k1'] !== $last_kat):
            $last_kat = $doc['k1'];
    ?>
    <tr><td colspan="<?= $user_is_admin ? 5 : 4 ?>" class="dok-cat-head">
        📂 <?= htmlspecialchars($kat[$doc['k1']] ?? 'Sonstige') ?>
    </td></tr>
    <?php endif; ?>
    <tr <?= $is_hidden ? 'style="opacity:.5;"' : '' ?>>
        <td>
            <a href="<?= $href ?>" target="doku" class="dok-title-link" rel="noopener">
                <?= htmlspecialchars($doc['titel'] ?: $doc['name']) ?>
            </a>
            <?php if (!$is_link && $doc['titel']): ?>
                <br><small style="color:#999;">📎 <?= htmlspecialchars($doc['name']) ?></small>
            <?php endif; ?>
            <?php if ($doc['version']): ?>
                <span class="dok-badge-ext"><?= htmlspecialchars($doc['version']) ?></span>
            <?php endif; ?>
            <?php if ($is_hidden): ?><span class="dok-badge-hidden">verborgen</span><?php endif; ?>
            <?php if ($is_old):    ?><span class="dok-badge-old">Vorversion</span><?php endif; ?>
            <?php if ($doc['zugriff'] > 1 && !$user_is_admin): ?>
                <span class="dok-badge-intern">intern</span>
            <?php endif; ?>
        </td>
        <td>
            <?php if ($doc['beschreibung']): ?>
            <details>
                <summary class="dok-desc" style="cursor:pointer;"><?= htmlspecialchars(mb_strimwidth(str_replace("\n", ' ', dok_text($doc['beschreibung'])), 0, 100, '…')) ?></summary>
                <p style="font-size:12px;margin:4px 0;"><?= nl2br(htmlspecialchars(dok_text($doc['beschreibung']))) ?></p>
                <?php if (!$is_link && !in_array(strtolower(dok_ext($doc['name'])), ['pdf'])):
                    // Kein Embed für Nicht-PDF-Dateien
                elseif (!$is_link):
                    $preview_src = $dok_base_url !== ''
                        ? $dok_base_url . basename($doc['name'])
                        : $doc['verz'] . $doc['name'];
                ?>
                    <br><embed src="<?= htmlspecialchars($preview_src) ?>" width="100%" height="200px" type="application/pdf">
                <?php endif; ?>
            </details>
            <?php else: ?>
                <span class="dok-desc">–</span>
            <?php endif; ?>
        </td>
        <td>
            <span class="dok-badge-ext"><?= $ext ?></span>
            <?php if ($size_str): ?><br><small style="color:#999;"><?= $size_str ?></small><?php endif; ?>
        </td>
        <td style="font-size:12px;color:#666;">
            <?= $doc['datum'] ? date('d.m.Y', strtotime($doc['datum'])) : '–' ?>
        </td>
        <?php if ($user_is_admin): ?>
        <td>
            <button class="dok-act-btn" onclick="toggleDokEdit(<?= $doc['id'] ?>)" style="background:#667eea;color:#fff;">✏️ Edit</button>
        </td>
        <?php endif; ?>
    </tr>
    <?php if ($user_is_admin): ?>
    <tr id="dok-edit-<?= $doc['id'] ?>" class="dok-edit-row" style="display:none;">
        <td colspan="5">
            <form method="POST">
                <input type="hidden" name="dok_action" value="save_meta">
                <input type="hidden" name="dok_id" value="<?= $doc['id'] ?>">
                <div class="dok-edit-form">
                    <div>
                        <label>Titel</label>
                        <input type="text" name="titel" value="<?= htmlspecialchars($doc['titel']) ?>">
                    </div>
                    <?php if (!$is_link && $doc['verz'] !== ''):
                        $edit_prefix = in_array(substr($doc['name'], 0, 3), ['xxx', 'vvv'], true) ? substr($doc['name'], 0, 3) : '';
                        $edit_cur    = substr($doc['name'], strlen($edit_prefix));
                        $edit_ext    = pathinfo($edit_cur, PATHINFO_EXTENSION);
                        $edit_base   = ($edit_ext !== '') ? substr($edit_cur, 0, -strlen($edit_ext) - 1) : $edit_cur;
                    ?>
                    <div style="grid-column:span 2;">
                        <label>Dateiname<?= $edit_prefix ? ' (Präfix „' . $edit_prefix . '“ bleibt)' : '' ?></label>
                        <input type="text" name="new_name" maxlength="100" value="<?= htmlspecialchars($edit_base) ?>">
                        <small style="color:#888;font-size:11px;">Endung <?= $edit_ext !== '' ? '.' . htmlspecialchars($edit_ext) : '' ?> bleibt. Die Datei wird auf dem Server umbenannt;
                            bereits weitergegebene Links auf den alten Dateinamen funktionieren danach nicht mehr (dafür ggf. Kurz-URL nutzen).</small>
                    </div>
                    <?php endif; ?>
                    <div>
                        <label>Kurz-URL</label>
                        <input type="text" name="kurzurl" value="<?= htmlspecialchars($doc['kurzurl']) ?>">
                    </div>
                    <div>
                        <label>Version</label>
                        <input type="text" name="version" value="<?= htmlspecialchars($doc['version']) ?>">
                    </div>
                    <div>
                        <label>Datum</label>
                        <input type="date" name="datum" value="<?= htmlspecialchars($doc['datum']) ?>">
                    </div>
                    <div>
                        <label>Zugriff (0–19)</label>
                        <input type="number" name="zugriff" value="<?= (int)$doc['zugriff'] ?>" min="0" max="99">
                    </div>
                    <div>
                        <label>Kategorie</label>
                        <select name="k1">
                            <?php for ($i=0;$i<count($kat);$i++) echo "<option value=\"$i\"".($doc['k1']==$i?' selected':'').">".htmlspecialchars($kat[$i]?:'–keine–')."</option>"; ?>
                        </select>
                    </div>
                    <div style="grid-column:span 2;">
                        <label>Beschreibung</label>
                        <textarea name="beschreibung" rows="2"><?= htmlspecialchars($doc['beschreibung']) ?></textarea>
                    </div>
                    <div style="grid-column:span 2;">
                        <label>Stichworte</label>
                        <input type="text" name="stichworte" value="<?= htmlspecialchars($doc['stichworte']) ?>">
                    </div>
                    <div style="grid-column:span 2;">
                        <label>Admin-Bemerkung</label>
                        <input type="text" name="adminbem" value="<?= htmlspecialchars($doc['adminbem']) ?>">
                    </div>
                </div>
                <div style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;">
                    <button type="submit" class="dok-act-btn dok-act-save">💾 Speichern</button>
                </div>
            </form>
            <?php if (!$is_link && $doc['verz'] !== ''): ?>
            <form method="POST" enctype="multipart/form-data" style="margin-top:8px;padding:8px;border:1px dashed #bbb;border-radius:6px;font-size:13px;" onsubmit="return confirm('Die vorhandene Datei wird durch die neue ersetzt. Fortfahren?');">
                <input type="hidden" name="dok_action" value="replace_file">
                <input type="hidden" name="dok_id" value="<?= $doc['id'] ?>">
                <b>Datei austauschen</b> <span style="color:#777;">(Titel, Kurz-URL, Zugriff und Beschreibung bleiben, Datum und Größe werden aktualisiert)</span><br>
                <input type="file" name="datei_neu" required style="font-size:13px;margin-top:4px;">
                <select name="namensmodus" style="font-size:13px;">
                    <option value="alt">Dateiname beibehalten (Endung der neuen Datei)</option>
                    <option value="neu">Dateiname der neuen Datei übernehmen</option>
                </select>
                <button type="submit" class="dok-act-btn" style="background:#667eea;color:#fff;">🔁 Austauschen</button>
            </form>
            <?php endif; ?>
            <!-- Separate Aktionsformulare (Statusänderungen) -->
            <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;">
                <?php if (!$is_hidden): ?>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Eintrag verbergen?');">
                    <input type="hidden" name="dok_action" value="hide">
                    <input type="hidden" name="dok_id" value="<?= $doc['id'] ?>">
                    <button type="submit" class="dok-act-btn dok-act-hide">🙈 Verbergen</button>
                </form>
                <?php endif; ?>
                <?php if (!$is_old && !$is_hidden): ?>
                <form method="POST" style="display:inline;">
                    <input type="hidden" name="dok_action" value="mark_old">
                    <input type="hidden" name="dok_id" value="<?= $doc['id'] ?>">
                    <button type="submit" class="dok-act-btn dok-act-old">🗂 Als überholt</button>
                </form>
                <?php endif; ?>
                <form method="POST" style="display:inline;" onsubmit="return confirm('Eintrag endgültig löschen?');">
                    <input type="hidden" name="dok_action" value="delete">
                    <input type="hidden" name="dok_id" value="<?= $doc['id'] ?>">
                    <button type="submit" class="dok-act-btn dok-act-delete">🗑 Löschen</button>
                </form>
                <small style="color:#999;font-size:11px;align-self:center;">
                    <?= htmlspecialchars($doc['verz'] . $doc['name']) ?>
                    <?php if ($user_is_admin && $doc['adminbem']): ?>
                        | <em><?= htmlspecialchars($doc['adminbem']) ?></em>
                    <?php endif; ?>
                </small>
            </div>
        </td>
    </tr>
    <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<?php
// Sammler nur zeigen, wenn Einträge vorhanden sind. Leer: ausschließlich für Admins in der Sitzungsverwaltung (zum Anlegen);
// im schreibgeschützten MTool-Modus ist $user_is_admin false, dort bleibt ein leerer Sammler unsichtbar.
$show_sammler = !empty($sammler) || $user_is_admin;
if ($show_sammler):
?>
<!-- ── Sammler (Link-Kollektionen) ── -->
<div class="dok-section-head">🗂 Sammler – externe Dokumentenkollektionen</div>

<?php if (empty($sammler) && !$user_is_admin): ?>
<p style="color:#999;font-size:13px;">Noch keine Link-Kollektionen gepflegt.</p>
<?php else: ?>
<table class="sammler-table">
    <thead><tr>
        <th style="width:25%;">Titel</th>
        <th>Beschreibung / Link</th>
        <?php if ($user_is_admin): ?><th style="width:15%;">Admin</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($sammler as $sl): ?>
    <tr>
        <td><strong><?= htmlspecialchars($sl['titel']) ?></strong></td>
        <td>
            <?= htmlspecialchars($sl['beschreibung']) ?>
            <?php if ($sl['url']): ?>
            <br><a href="<?= htmlspecialchars($sl['url']) ?>" target="docs" rel="noopener" style="color:#667eea;font-size:12px;"><?= htmlspecialchars($sl['url']) ?></a>
            <?php endif; ?>
        </td>
        <?php if ($user_is_admin): ?>
        <td>
            <button class="dok-act-btn" onclick="toggleSammlerEdit(<?= $sl['id'] ?>)" style="background:#667eea;color:#fff;">✏️</button>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Sammler löschen?');">
                <input type="hidden" name="dok_action" value="delete_sammler">
                <input type="hidden" name="sid" value="<?= $sl['id'] ?>">
                <button type="submit" class="dok-act-btn dok-act-delete">🗑</button>
            </form>
        </td>
        <?php endif; ?>
    </tr>
    <?php if ($user_is_admin): ?>
    <tr id="sammler-edit-<?= $sl['id'] ?>" style="display:none;background:#fffde7;">
        <td colspan="3">
            <form method="POST" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;">
                <input type="hidden" name="dok_action" value="save_sammler">
                <input type="hidden" name="sid" value="<?= $sl['id'] ?>">
                <div><label style="font-size:11px;font-weight:600;">Titel</label>
                    <input type="text" name="s_titel" value="<?= htmlspecialchars($sl['titel']) ?>" style="padding:5px;border:1px solid #ccc;border-radius:4px;"></div>
                <div style="flex:1;min-width:200px;"><label style="font-size:11px;font-weight:600;">Beschreibung</label>
                    <input type="text" name="s_beschreibung" value="<?= htmlspecialchars($sl['beschreibung']) ?>" style="width:100%;padding:5px;border:1px solid #ccc;border-radius:4px;"></div>
                <div style="flex:1;min-width:200px;"><label style="font-size:11px;font-weight:600;">URL</label>
                    <input type="text" name="s_url" value="<?= htmlspecialchars($sl['url']) ?>" style="width:100%;padding:5px;border:1px solid #ccc;border-radius:4px;"></div>
                <button type="submit" class="dok-act-btn dok-act-save">💾</button>
            </form>
        </td>
    </tr>
    <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<!-- Admin: Neuer Sammler -->
<?php if ($user_is_admin): ?>
<button class="accordion-button" onclick="toggleAccordion(this)" style="margin-top:14px;">
    ➕ Neue Link-Kollektion hinzufügen
</button>
<div class="accordion-content" style="padding:14px;border:1px solid #ddd;border-radius:0 0 6px 6px;margin-bottom:18px;">
    <?php if (!$has_sammler_tbl): ?>
    <p style="color:#c00;">Tabelle <code>doksammler</code> fehlt. <a href="tools/install_dokumente.php">→ Anlegen</a></p>
    <?php else: ?>
    <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
        <input type="hidden" name="dok_action" value="save_sammler">
        <input type="hidden" name="sid" value="0">
        <div><label style="font-size:12px;font-weight:600;display:block;">Titel *</label>
            <input type="text" name="s_titel" required style="padding:7px;border:1px solid #ccc;border-radius:4px;"></div>
        <div style="flex:1;min-width:220px;"><label style="font-size:12px;font-weight:600;display:block;">Beschreibung</label>
            <input type="text" name="s_beschreibung" style="width:100%;padding:7px;border:1px solid #ccc;border-radius:4px;"></div>
        <div style="flex:1;min-width:220px;"><label style="font-size:12px;font-weight:600;display:block;">URL *</label>
            <input type="text" name="s_url" required placeholder="https://…" style="width:100%;padding:7px;border:1px solid #ccc;border-radius:4px;"></div>
        <button type="submit" class="btn-primary">Speichern</button>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Admin: Upload-Verzeichnis konfigurieren -->
<?php if ($user_is_admin): ?>
<button class="accordion-button" onclick="toggleAccordion(this)" style="margin-top:8px;background:#555;color:#fff;">
    ⚙️ Verzeichnis &amp; URL konfigurieren
</button>
<div class="accordion-content dok-config-box" style="padding:14px;border:1px solid #ddd;border-radius:0 0 6px 6px;margin-bottom:18px;">
    <form method="POST" action="<?= htmlspecialchars($dok_admin_url) ?>" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;max-width:780px;">
        <input type="hidden" name="save_notifications" value="1">
        <div>
            <label style="font-size:12px;font-weight:600;display:block;margin-bottom:3px;">Server-Pfad (Upload-Verzeichnis)</label>
            <input type="text" name="config[dokumente_upload_dir]" value="<?= htmlspecialchars($upload_dir) ?>"
                   placeholder="../docs/" style="width:100%;padding:7px;border:1px solid #ccc;border-radius:4px;font-family:monospace;box-sizing:border-box;color:inherit;background:inherit;">
            <small style="color:#888;">Wo Dateien gespeichert werden (relativer oder absoluter Serverpfad).<br>Beispiel: <code>../docs/</code></small>
        </div>
        <div>
            <label style="font-size:12px;font-weight:600;display:block;margin-bottom:3px;">Basis-URL (Browser-Zugriff)</label>
            <input type="text" name="config[dokumente_base_url]" value="<?= htmlspecialchars($dok_base_url) ?>"
                   placeholder="https://aktive.mensa.de/docs/" style="width:100%;padding:7px;border:1px solid #ccc;border-radius:4px;font-family:monospace;box-sizing:border-box;color:inherit;background:inherit;">
            <small style="color:#888;">URL, unter der die Dateien im Browser erreichbar sind.<br>Beispiel: <code>https://aktive.mensa.de/docs/</code></small>
        </div>
        <div style="grid-column:span 2;">
            <button type="submit" class="btn-primary">Speichern</button>
        </div>
    </form>
</div>
<?php endif; ?>

<script>
function toggleDokEdit(id) {
    const row = document.getElementById('dok-edit-' + id);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}
function toggleSammlerEdit(id) {
    const row = document.getElementById('sammler-edit-' + id);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}
function updatePill(cb, i) {
    const pill = document.getElementById('pill-' + i);
    if (pill) pill.className = 'dok-kat-pill ' + (cb.checked ? 'on' : 'off');
}
</script>
</div>
