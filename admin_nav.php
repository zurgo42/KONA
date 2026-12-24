<?php
/**
 * admin_nav.php - Struktur und Navigation des Admin-Bereichs
 *
 * Der Admin-Bereich besteht aus Gruppen mit je mehreren Seiten ("Bereichen"). Aufruf: ?tab=admin&bereich=<seite>
 * (die Seiten der Grundkonfiguration liegen technisch unter ?tab=admin_init, sehen aber gleich aus).
 *
 * Passwortschutz je Gruppe: Eine Seite mit 'schutz' => <schlüssel> verlangt das System-Admin-Passwort für diesen Schlüssel
 * (30 Minuten gültig, je Schlüssel einzeln). Seiten ohne 'schutz' sind für jeden Admin offen.
 *
 * Neue Seiten: hier eintragen (und den Abschnitt mit der angegebenen id versehen) - mehr ist nicht nötig.
 */

/** Gruppen: Schlüssel => [Titel, [Seiten]]; Seite: Schlüssel => [Titel, Quelle ('admin'|'init'), id des Abschnitts, Schutz-Schlüssel|null] */
function sv_admin_struktur() {
    $extern = defined('MEMBER_SOURCE') && MEMBER_SOURCE === 'berechtigte';
    $g = [
        'tages' => ['📅 Tagesgeschäft', [
            'start'    => ['Übersicht', 'admin', 'adm-start', null],
            'meetings' => ['Meetings', 'admin', 'admin-meetings', null],
            'todos'    => ['ToDos', 'admin', 'admin-todos', null],
            'polls'    => ['Terminumfragen', 'admin', 'admin-polls', null],
            'absences' => ['Abwesenheiten', 'admin', 'admin-absences', null],
            'texts'    => ['Texte', 'admin', 'admin-texts', null],
        ]],
        'mitglieder' => ['👥 Mitglieder und Rechte', [
            'members'   => ['Mitglieder', 'admin', 'admin-members', null],
            'stufen'    => ['Berechtigungsstufen', 'init', 'adm-stufen', 'rechte'],
            'funktionen'=> ['Spezialfunktionen', 'init', 'adm-funktionen', 'rechte'],
            'rechte'    => ['Rechte und Flags', 'init', 'adm-rechte', 'rechte'],
            'tabrechte' => ['Tab-Rechte', 'init', 'adm-tabrechte', 'rechte'],
        ]],
        'aufbau' => ['🏛️ Aufbau des Vereins', [
            'ressorts'   => ['Ressorts', 'init', 'adm-ressorts', 'aufbau'],
            'terminologie' => ['Terminologie', 'init', 'adm-terminologie', 'aufbau'],
            'antragstypen' => ['Antragstypen', 'init', 'adm-antragstypen', 'aufbau'],
            'abstimmungsregeln' => ['Abstimmungsregeln', 'init', 'adm-abstimmungsregeln', 'aufbau'],
        ]],
        'module' => ['🧩 Module und Einstellungen', [
            'module'       => ['Module ein/aus', 'init', 'adm-module', 'module'],
            'uebersicht'   => ['Übersicht und Links', 'init', 'adm-uebersicht', 'module'],
            'mail'         => ['Mails', 'init', 'adm-mail', 'module'],
            'freigaben'    => ['Zahlungsfreigaben', 'init', 'adm-freigaben', 'module'],
            'beitritte'    => ['Beitritte', 'init', 'adm-beitritte', 'module'],
            'dokumente'    => ['Dokumente', 'init', 'adm-dokumente', 'module'],
            'benachrichtigungen' => ['E-Mail-Benachrichtigungen', 'init', 'adm-benachrichtigungen', 'module'],
        ]],
        'protokolle' => ['📋 Protokolle', [
            'adminlog'  => ['Admin-Protokoll', 'admin', 'admin-log', null],
            'antragslog'=> ['Antrags-Protokoll', 'admin', 'antrags-protokoll', null],
            'queue'     => ['Benachrichtigungs-Queue', 'init', 'adm-queue', 'system'],
            'zugriff'   => ['Externe Zugriffe', 'init', 'external-access-log', 'system'],
            'audit'     => ['Datenbank-Protokoll', 'init', 'admin-auditlog', 'system'],
        ]],
        'system' => ['🔒 System', [
            'datenbank'  => ['Datenbank-Wartung', 'init', 'admin-database', 'system'],
            'produktion' => ['Produktions-System', 'init', 'admin-production', 'system'],
        ]],
    ];
    if (defined('DEMO_MODE_ENABLED') && DEMO_MODE_ENABLED) {
        $g['system'][1]['demo'] = ['System und Demo', 'init', 'admin-demo', 'system'];
    }
    return $g;
}

/** Seite suchen: [Gruppe, Titel, Quelle, id, Schutz] oder null */
function sv_admin_seite($key) {
    foreach (sv_admin_struktur() as $gk => $g) {
        if (isset($g[1][$key])) { $s = $g[1][$key]; return [$gk, $s[0], $s[1], $s[2], $s[3]]; }
    }
    return null;
}

/** Bezeichnung der Schutz-Schlüssel (für das Passwortfenster) */
function sv_admin_schutz_titel($schutz) {
    return ['rechte' => 'Mitglieder und Rechte', 'aufbau' => 'Aufbau des Vereins', 'module' => 'Module und Einstellungen', 'system' => 'System'][$schutz] ?? 'Systembereich';
}

/** Ist der Schutz-Schlüssel freigeschaltet (Passwort eingegeben, 30 Minuten)? null = ungeschützt */
function sv_admin_schutz_ok($schutz) {
    if ($schutz === null || $schutz === '') return true;
    $t = $_SESSION['admin_schutz'][$schutz] ?? 0;
    return $t && (time() - (int)$t) <= 1800;
}

/** Aktuelle Seite bestimmen; merkt sich die letzte Seite, damit Weiterleitungen nach dem Speichern wieder dort landen */
function sv_admin_aktuelle_seite() {
    static $k = null;
    if ($k !== null) return $k;
    $g = $_GET['bereich'] ?? '';
    if ($g !== '' && sv_admin_seite($g)) {
        $_SESSION['admin_bereich'] = $g;
        return $k = $g;
    }
    // nach dem Speichern (POST + Weiterleitung ohne Angabe): zurück zur zuletzt angezeigten Seite
    if (!empty($_SESSION['admin_bereich_post']) && sv_admin_seite($_SESSION['admin_bereich_post'])) {
        $k = $_SESSION['admin_bereich_post'];
        unset($_SESSION['admin_bereich_post']);
        return $k;
    }
    return $k = 'start';
}

/** Vor der Verarbeitung von POST-Formularen aufrufen: merkt die Seite für die Weiterleitung */
function sv_admin_post_merken() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['admin_bereich'])) {
        $_SESSION['admin_bereich_post'] = $_SESSION['admin_bereich'];
    }
}

function sv_admin_url($key) {
    $s = sv_admin_seite($key);
    return '?tab=' . ($s && $s[2] === 'init' ? 'admin_init' : 'admin') . '&bereich=' . urlencode($key);
}

/** Navigation: Seitenleiste am PC, Auswahlliste am Smartphone */
function sv_admin_nav_html($aktuell) {
    $h = '<nav class="adm-nav" aria-label="Admin-Bereiche">';
    // Smartphone: Auswahlliste
    $h .= '<select class="adm-nav-select" onchange="if(this.value){location.href=this.value;}">';
    foreach (sv_admin_struktur() as $gk => $g) {
        $h .= '<optgroup label="' . htmlspecialchars($g[0]) . '">';
        foreach ($g[1] as $k => $s) {
            $h .= '<option value="' . htmlspecialchars(sv_admin_url($k)) . '"' . ($k === $aktuell ? ' selected' : '') . '>' . htmlspecialchars($s[0]) . ($s[3] ? ' 🔒' : '') . '</option>';
        }
        $h .= '</optgroup>';
    }
    $h .= '</select>';
    // PC: Seitenleiste
    $h .= '<div class="adm-nav-liste">';
    foreach (sv_admin_struktur() as $gk => $g) {
        $h .= '<div class="adm-nav-gruppe">' . htmlspecialchars($g[0]) . '</div>';
        foreach ($g[1] as $k => $s) {
            $h .= '<a href="' . htmlspecialchars(sv_admin_url($k)) . '" class="adm-nav-link' . ($k === $aktuell ? ' aktiv' : '') . '">' . htmlspecialchars($s[0]) . ($s[3] ? ' <span title="Passwortgeschützt" style="opacity:.6;">🔒</span>' : '') . '</a>';
        }
    }
    if (defined('MEMBER_SOURCE') && MEMBER_SOURCE === 'berechtigte') {
        $h .= '<a href="' . htmlspecialchars(defined('MEMBER_MGMT_URL') ? MEMBER_MGMT_URL : 'berechtigte_editor.php') . '" class="adm-nav-link">👥 Mitglieder (extern) ↗</a>';
    }
    $h .= '</div></nav>';
    return $h;
}

/** Stile für Navigation und für die Anzeige nur der gewählten Seite; $id = id des gezeigten Abschnitts */
function sv_admin_css($id) {
    $css = '<style>
.adm-wrap { display: flex; gap: 22px; align-items: flex-start; }
.adm-nav { flex: 0 0 210px; position: sticky; top: 10px; }
.adm-nav-select { display: none; width: 100%; padding: 10px; font-size: 15px; margin-bottom: 14px; }
.adm-nav-liste { background: #fff; border: 1px solid #ddd; border-radius: 8px; padding: 6px 0 10px; }
.adm-nav-gruppe { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: #888; padding: 10px 14px 3px; }
.adm-nav-link { display: block; padding: 5px 14px 5px 22px; color: #333; text-decoration: none; font-size: 14px; border-left: 3px solid transparent; }
.adm-nav-link:hover { background: #f3f6fa; }
.adm-nav-link.aktiv { background: #e8f0fb; border-left-color: #005596; font-weight: 600; }
.adm-inhalt { flex: 1; min-width: 0; }
.adm-inhalt .admin-section { display: none; }
#' . htmlspecialchars($id) . ' { display: block !important; }
#' . htmlspecialchars($id) . ' .admin-section-content { display: block !important; max-height: none !important; }
#' . htmlspecialchars($id) . ' > .admin-section-header { cursor: default; }
html.dark-mode .adm-nav-liste { background: #2d2d2d; border-color: #444; }
html.dark-mode .adm-nav-link { color: #ddd; }
html.dark-mode .adm-nav-link:hover, html.dark-mode .adm-nav-link.aktiv { background: #3a3f48; }
@media (max-width: 760px) {
  .adm-wrap { display: block; }
  .adm-nav { position: static; }
  .adm-nav-select { display: block; }
  .adm-nav-liste { display: none; }
  .adm-inhalt .admin-section { padding: 10px; }
  /* Tabellen als Karten */
  .adm-inhalt .admin-table, .adm-inhalt .admin-table tbody, .adm-inhalt .admin-table tr, .adm-inhalt .admin-table td { display: block; width: 100% !important; box-sizing: border-box; }
  .adm-inhalt .admin-table thead { display: none; }
  .adm-inhalt .admin-table tr { border: 1px solid #ddd; border-radius: 6px; margin: 0 0 10px; padding: 4px 8px; background: #fff; }
  .adm-inhalt .admin-table td { border: 0 !important; padding: 3px 0 !important; text-align: left !important; font-size: 13px; white-space: normal !important; overflow-wrap: anywhere; }
  .adm-inhalt .admin-table td[data-label]:not([data-label=""])::before { content: attr(data-label) ": "; font-weight: 600; color: #777; font-size: 12px; }
  .adm-inhalt input[type=text], .adm-inhalt input[type=email], .adm-inhalt input[type=date], .adm-inhalt input[type=datetime-local], .adm-inhalt input[type=time], .adm-inhalt input[type=number], .adm-inhalt input[type=password], .adm-inhalt select, .adm-inhalt textarea { max-width: 100%; box-sizing: border-box; }
  .adm-inhalt .form-row { display: block; }
  .adm-inhalt .admin-table td button, .adm-inhalt .admin-table td .btn, .adm-inhalt .admin-table td a.btn-small { width: auto !important; min-width: 44px; margin: 2px 6px 2px 0; }
  .adm-inhalt .modal-content { width: 94% !important; max-width: 94% !important; margin: 4% auto !important; box-sizing: border-box; max-height: 90vh; overflow-y: auto; }
}
</style>
<script>
document.addEventListener("DOMContentLoaded", function () {
  document.querySelectorAll(".adm-inhalt table.admin-table").forEach(function (t) {
    var th = t.querySelectorAll("thead th"); if (!th.length) return;
    var labels = []; th.forEach(function (h) { labels.push(h.textContent.trim()); });
    t.querySelectorAll("tbody tr").forEach(function (tr) {
      if (tr.children.length !== labels.length) return;
      for (var i = 0; i < tr.children.length; i++) if (!tr.children[i].hasAttribute("colspan")) tr.children[i].setAttribute("data-label", labels[i]);
    });
  });
});
</script>';
    return $css;
}

/** Schmale Leiste über einem gesperrten Bereich: Ansicht ist möglich, Ändern erst nach Passworteingabe */
function sv_admin_sperrleiste_html($schutz, $bereich, $fehler = '') {
    $h = '<div style="background:#fff3cd;border:1px solid #ffc107;border-left:4px solid #ffc107;border-radius:6px;padding:10px 14px;margin:0 0 14px;">';
    $h .= '<strong>🔒 Nur Ansicht.</strong> Zum Ändern in „' . htmlspecialchars(sv_admin_schutz_titel($schutz)) . '“ bitte das System-Admin-Passwort eingeben (danach 30 Minuten ohne erneute Eingabe).';
    if ($fehler !== '') $h .= '<div class="error-message" style="margin:8px 0 0;">❌ ' . htmlspecialchars($fehler) . '</div>';
    if (!empty($_SESSION['error'])) { $h .= '<div class="error-message" style="margin:8px 0 0;">❌ ' . htmlspecialchars($_SESSION['error']) . '</div>'; unset($_SESSION['error']); }
    $h .= '<form method="POST" action="?tab=admin_init&amp;bereich=' . urlencode($bereich) . '" autocomplete="off" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">'
        . '<input type="hidden" name="schutz" value="' . htmlspecialchars($schutz) . '"><input type="hidden" name="bereich" value="' . htmlspecialchars($bereich) . '">'
        . '<input type="password" name="init_system_password" placeholder="System-Admin-Passwort" required style="flex:1;min-width:200px;padding:8px;border:1px solid #ccc;border-radius:4px;box-sizing:border-box;">'
        . '<button type="submit" class="btn-danger" style="padding:8px 18px;">🔓 Freischalten</button></form></div>';
    return $h;
}

/** Passwortfenster für einen geschützten Bereich (nicht mehr verwendet: gesperrte Bereiche sind einsehbar) */
function sv_admin_passwort_html($schutz, $bereich, $fehler = '') {
    $h = '<div class="init-confirm-box" style="max-width:520px;margin:30px auto;background:#fff;border:2px solid #dc3545;border-radius:8px;padding:26px;">';
    $h .= '<h2 style="margin-top:0;color:#dc3545;">🔒 System-Admin-Passwort erforderlich</h2>';
    $h .= '<p style="color:#666;">Der Bereich „' . htmlspecialchars(sv_admin_schutz_titel($schutz)) . '“ enthält kritische Einstellungen und ist durch das System-Admin-Passwort (<code>SYSTEM_ADMIN_PASSWORD</code> in der config.php) geschützt. Die Freigabe gilt 30 Minuten und nur für diesen Bereich.</p>';
    if ($fehler !== '') $h .= '<div class="error-message" style="margin-bottom:12px;">❌ ' . htmlspecialchars($fehler) . '</div>';
    if (!empty($_SESSION['error'])) { $h .= '<div class="error-message" style="margin-bottom:12px;">❌ ' . htmlspecialchars($_SESSION['error']) . '</div>'; unset($_SESSION['error']); }
    $h .= '<form method="POST" action="?tab=admin_init&amp;bereich=' . urlencode($bereich) . '" autocomplete="off">'
        . '<input type="hidden" name="schutz" value="' . htmlspecialchars($schutz) . '"><input type="hidden" name="bereich" value="' . htmlspecialchars($bereich) . '">'
        . '<input type="password" name="init_system_password" placeholder="System-Admin-Passwort" required autofocus style="width:100%;padding:10px;border:1px solid #ccc;border-radius:4px;font-size:15px;box-sizing:border-box;">'
        . '<div style="margin-top:16px;"><button type="submit" class="btn-danger" style="padding:10px 24px;font-size:15px;">🔓 Freischalten</button></div></form></div>';
    return $h;
}
