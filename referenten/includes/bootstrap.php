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
        'REF_ADMINS' => '', 'REF_MAIL_FROM' => '', 'REF_MAIL_FROM_NAME' => 'MinD-Referentenliste',
        'REF_URL' => 'https://aktive.mensa.de/referenten', 'REF_LOGO' => 'img/logo.svg',
        'REF_LDAP_ENABLED' => false, 'REF_LDAP_HOST' => 'localhost', 'REF_LDAP_PORT' => 389,
        'REF_LDAP_BIND_DN' => 'cn=aktive,ou=applications,dc=mensa,dc=de', 'REF_LDAP_BIND_PW' => '',
        'REF_LDAP_BASE' => 'ou=members,dc=mensa,dc=de',
        'REF_LDAP_FILTER' => '(memberof=cn=MinD-MIGS,ou=login,ou=groups,dc=mensa,dc=de)',
        'REF_FOOTER_HTML' => '<p style="margin: 0;">© 2025 Mensa in Deutschland e.V. | <a href="/impressum" style="color: inherit;">Impressum</a> | <a href="/datenschutz" style="color: inherit;">Datenschutz</a></p>',
    ] as $name => $wert) {
        if (!defined($name)) define($name, $wert);
    }
    if (!defined('REF_MAIL_BETREFF')) define('REF_MAIL_BETREFF', 'Dein Eintrag in die MinD Referentenliste');
    if (!defined('REF_MAIL_TEXT')) define('REF_MAIL_TEXT', <<<'TXT'
Hallo {VORNAME},

In der Referentenliste bist du als Referent gelistet mit:
{THEMEN}

Dein Eintrag ist nun schon eine Weile her, er ist deaktiviert - erscheint also nicht in der Gesamtliste. Wir wollen die Liste nun aktualisieren und bitten dich daher nachzuschauen, ob du das (oder etwas Anderes) noch/wieder anbieten und in einer bundesweiten (nur für Ms sichtbaren) Referentenliste erscheinen möchtest.
Alle deine Angaben findest du unter {URL}

Schau dort gern mal rein - vielleicht gelingt es uns gemeinsam, den MitMs wieder etwas mehr "geistige Kost" anzubieten.
TXT
    );
}

/** Tabellenname mit Präfix: refTabelle('Refname') => svRefname */
function refTabelle(string $name): string {
    return preg_replace('/[^A-Za-z0-9_]/', '', REF_TABLE_PREFIX . $name);
}

/** Ist die Mitgliedsnummer als Administrator der Referentenliste eingetragen (REF_ADMINS in config.php, kommagetrennt)? */
function refIstAdmin($mNr): bool {
    $norm = function ($v) { $v = ltrim(trim((string)$v), '0'); return $v; };
    $mNr = $norm($mNr);
    if ($mNr === '') return false;
    foreach (preg_split('/[\s,;]+/', (string)REF_ADMINS, -1, PREG_SPLIT_NO_EMPTY) as $a) {
        if ($norm($a) === $mNr) return true;
    }
    return false;
}
