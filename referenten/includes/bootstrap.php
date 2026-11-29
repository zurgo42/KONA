<?php
/**
 * Lädt die eigene Konfiguration (config.php im Ordner referenten) und setzt Standardwerte.
 * Die Anwendung ist eigenständig und greift auf keine Konfiguration außerhalb dieses Ordners zurück.
 */
if (!defined('REF_CONFIG_GELADEN')) {
    define('REF_CONFIG_GELADEN', true);
    $refConfig = __DIR__ . '/../config.php';
    define('REF_CONFIG_VORHANDEN', is_file($refConfig));
    if (REF_CONFIG_VORHANDEN) {
        require_once $refConfig;
    }
    foreach ([
        'REF_DB_HOST' => 'localhost', 'REF_DB_PORT' => '', 'REF_DB_NAME' => '', 'REF_DB_USER' => '', 'REF_DB_PASS' => '',
        'REF_TABLE_PREFIX' => 'sv', 'REF_AUTH_MODE' => 'remote_user', 'REF_TEST_MNR' => '', 'REF_SETUP_PASSWORD' => '',
    ] as $name => $wert) {
        if (!defined($name)) define($name, $wert);
    }
}

/** Tabellenname mit Präfix: refTabelle('Refname') => svRefname */
function refTabelle(string $name): string {
    return preg_replace('/[^A-Za-z0-9_]/', '', REF_TABLE_PREFIX . $name);
}
