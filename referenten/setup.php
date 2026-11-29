<?php
/**
 * setup.php - Einrichtung der MinD-Referentenliste
 * Prüft die Konfiguration und die Datenbankverbindung und legt fehlende Tabellen an.
 * Geschützt durch REF_SETUP_PASSWORD aus config.php (leer = gesperrt). Nach der Einrichtung bitte REF_SETUP_PASSWORD leeren.
 */
session_start();
require_once __DIR__ . '/includes/bootstrap.php';

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
echo '<!DOCTYPE html><meta charset="utf-8"><title>Referentenliste einrichten</title><body style="font-family:sans-serif;max-width:800px;margin:20px auto;padding:0 12px">';
echo '<h2>🛠️ MinD-Referentenliste: Einrichtung</h2>';

if (!REF_CONFIG_VORHANDEN) {
    echo '<p style="color:#c00"><b>config.php fehlt.</b> Bitte <code>config.php.example</code> nach <code>config.php</code> kopieren, Datenbankzugang eintragen und diese Seite neu laden.</p>';
    exit;
}
if (REF_SETUP_PASSWORD === '') {
    echo '<p>Die Einrichtung ist gesperrt. Zum Freischalten in <code>config.php</code> ein Passwort bei <code>REF_SETUP_PASSWORD</code> eintragen.</p>';
    exit;
}
if (isset($_POST['pw']) && hash_equals(REF_SETUP_PASSWORD, (string)$_POST['pw'])) $_SESSION['ref_setup_ok'] = true;
if (empty($_SESSION['ref_setup_ok'])) {
    echo '<form method="post"><p>Einrichtungspasswort:</p><input type="password" name="pw" autofocus> <button>Weiter</button></form>';
    exit;
}

$t = ['Refname' => refTabelle('Refname'), 'Refpool' => refTabelle('Refpool'), 'PLZ' => refTabelle('PLZ')];
$ddl = [
    $t['Refname'] => "CREATE TABLE IF NOT EXISTS `{$t['Refname']}` (
        `MNr` VARCHAR(10) NOT NULL, `Vorname` VARCHAR(50) DEFAULT NULL, `Name` VARCHAR(50) DEFAULT NULL, `Titel` VARCHAR(20) DEFAULT NULL,
        `PLZ` VARCHAR(5) DEFAULT NULL, `Ort` VARCHAR(50) DEFAULT NULL, `Gebj` VARCHAR(4) DEFAULT NULL, `Beruf` VARCHAR(100) DEFAULT NULL,
        `Telefon` VARCHAR(30) DEFAULT NULL, `eMail` VARCHAR(100) DEFAULT NULL, `datum` DATETIME DEFAULT NULL,
        PRIMARY KEY (`MNr`), KEY `idx_plz` (`PLZ`), KEY `idx_name` (`Name`, `Vorname`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    $t['Refpool'] => "CREATE TABLE IF NOT EXISTS `{$t['Refpool']}` (
        `ID` INT NOT NULL AUTO_INCREMENT, `MNr` VARCHAR(10) NOT NULL, `Was` VARCHAR(50) DEFAULT NULL, `Wo` VARCHAR(100) DEFAULT NULL,
        `Entf` INT DEFAULT 0, `Thema` VARCHAR(100) DEFAULT NULL, `Inhalt` TEXT DEFAULT NULL, `Kategorie` VARCHAR(50) DEFAULT NULL,
        `Equipment` VARCHAR(100) DEFAULT NULL, `Dauer` VARCHAR(10) DEFAULT NULL, `Kompetenz` TEXT DEFAULT NULL, `Bemerkung` TEXT DEFAULT NULL,
        `aktiv` TINYINT(1) DEFAULT 1, `IP` VARCHAR(45) DEFAULT NULL, `datum` DATETIME DEFAULT NULL,
        PRIMARY KEY (`ID`), KEY `idx_mnr` (`MNr`), KEY `idx_aktiv` (`aktiv`), KEY `idx_kategorie` (`Kategorie`), KEY `idx_thema` (`Thema`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    $t['PLZ'] => "CREATE TABLE IF NOT EXISTS `{$t['PLZ']}` (
        `plz` VARCHAR(5) NOT NULL, `Ort` VARCHAR(100) DEFAULT NULL, `lon` DECIMAL(10,7) DEFAULT NULL, `lat` DECIMAL(10,7) DEFAULT NULL,
        PRIMARY KEY (`plz`), KEY `idx_ort` (`Ort`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];

echo '<h3>1. Konfiguration</h3><ul>';
echo '<li>Datenbank: ' . h(REF_DB_NAME) . ' auf ' . h(REF_DB_HOST) . ' (Benutzer ' . h(REF_DB_USER) . ')</li>';
echo '<li>Tabellenpräfix: „' . h(REF_TABLE_PREFIX) . '“ → ' . h(implode(', ', array_keys($ddl))) . '</li>';
echo '<li>Anmeldung: ' . h(REF_AUTH_MODE) . (REF_AUTH_MODE === 'test' ? ' <b style="color:#c00">(nur zum Testen! MNr ' . h(REF_TEST_MNR) . ')</b>' : '') . '</li></ul>';

echo '<h3>2. Datenbankverbindung</h3>';
try {
    $dsn = 'mysql:host=' . REF_DB_HOST . (REF_DB_PORT !== '' ? ';port=' . REF_DB_PORT : '') . ';dbname=' . REF_DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, REF_DB_USER, REF_DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo '<p style="color:green">✅ Verbindung erfolgreich.</p>';
} catch (Throwable $e) {
    echo '<p style="color:#c00">❌ Verbindung fehlgeschlagen: ' . h($e->getMessage()) . '</p>';
    exit;
}

if (isset($_POST['anlegen'])) {
    foreach ($ddl as $name => $sql) {
        try { $pdo->exec($sql); echo '<p style="color:green">✅ Tabelle ' . h($name) . ' angelegt bzw. vorhanden.</p>'; }
        catch (Throwable $e) { echo '<p style="color:#c00">❌ ' . h($name) . ': ' . h($e->getMessage()) . '</p>'; }
    }
}

echo '<h3>3. Tabellen</h3><table border="1" cellpadding="5" style="border-collapse:collapse"><tr><th>Tabelle</th><th>Status</th><th>Zeilen</th></tr>';
$fehlt = false;
foreach ($ddl as $name => $sql) {
    $q = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($name))->fetchColumn();
    if ($q) { $n = $pdo->query("SELECT COUNT(*) FROM `$name`")->fetchColumn(); echo '<tr><td>' . h($name) . '</td><td style="color:green">vorhanden</td><td>' . (int)$n . '</td></tr>'; }
    else { $fehlt = true; echo '<tr><td>' . h($name) . '</td><td style="color:#c00">fehlt</td><td>–</td></tr>'; }
}
echo '</table>';
if ($fehlt) echo '<form method="post" style="margin-top:12px"><button name="anlegen" value="1" style="padding:8px 16px">Fehlende Tabellen anlegen</button></form>';
else echo '<p style="color:green;margin-top:12px">✅ Alles vorhanden. Die Referentenliste ist startklar: <a href="referenten.php">zur Anwendung</a>. Bitte danach <code>REF_SETUP_PASSWORD</code> in config.php leeren.</p>';
echo '<p style="color:#666;font-size:13px">Hinweis: Die Tabelle ' . h($t['PLZ']) . ' (Postleitzahlen mit Koordinaten) ist für die Entfernungsanzeige nötig und muss separat befüllt werden (siehe schema.sql).</p>';
