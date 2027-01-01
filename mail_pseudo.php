<?php
/**
 * mail_pseudo.php - Pseudonymisierung vor dem Aufruf des KI-Dienstes (Mail-Überblick)
 *
 * Namen und Mailadressen werden vor der Übermittlung durch Platzhalter ersetzt ([P1], [P2] … für Personen, [M1] … für Adressen)
 * und in der Antwort der KI wieder zurückgesetzt. Die Zuordnung gilt nur für einen Aufruf, liegt nur im Arbeitsspeicher und wird nicht gespeichert.
 *
 * Ersetzt werden: Mailadressen (überall), die Namen aus den Kopfzeilen (Von/An: Vor- und Nachname, einzeln und zusammen),
 * der eigene Name sowie vollständige Namen („Vorname Nachname“ / „Nachname, Vorname“) und mehrteilige Nachnamen aller KONA-Mitglieder;
 * außerdem alle Vornamen und Nachnamen der Mitglieder auch einzeln ([V1], [N1]; Schreibweise exakt oder in Großbuchstaben, Endung „s“ wird mitgenommen).
 * NICHT erkannt werden Namen anderer Personen, Firmen oder Orte im freien Text. Es ist daher eine Pseudonymisierung, keine Anonymisierung.
 */
class MailPseudo {
    private array $personen = [];   // token => ['voll' => Klartext-Anzeigename, 'formen' => [...]]
    private array $adressen = [];   // token => Mailadresse
    private array $muster = [];     // [regex, token] (nach Länge sortiert)
    private bool $bereit = false;
    private array $namen_bekannt = [];   // [vorname, nachname] aller Mitglieder + eigener Name
    private array $einzel = [];          // 'V|Anna' / 'N|Berger' => Platzhalter ([V1], [N1]): Vor- und Nachnamen aller Mitglieder, auch allein im Text
    private array $einzel_tok = [];      // Platzhalter => Klartext
    private ?string $einzel_re = null;   // gesammelter Suchausdruck (wird mit den Personen neu gebaut)
    private array $einzel_map = [];      // gefundene Schreibweise (normal und GROSSBUCHSTABEN) => Platzhalter

    public function __construct(array $user = [], ?PDO $pdo = null) {
        $this->namen_bekannt = self::mitgliedernamen($pdo);
        if (!empty($user['first_name']) || !empty($user['last_name'])) {
            $this->person_anlegen(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')), $user['first_name'] ?? '', $user['last_name'] ?? '');
        }
        if (!empty($user['email'])) $this->adresse((string)$user['email']);
    }

    /** [vorname, nachname] aller Mitglieder (einmal je Anfrage gemerkt) */
    private static function mitgliedernamen(?PDO $pdo): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = [];
        try {
            if ($pdo && function_exists('get_all_members')) {
                foreach (get_all_members($pdo) as $m) {
                    $v = trim((string)($m['first_name'] ?? '')); $n = trim((string)($m['last_name'] ?? ''));
                    if ($v !== '' && $n !== '') $cache[] = [$v, $n];
                }
            }
        } catch (Throwable $e) { $cache = []; }
        return $cache;
    }

    private function adresse(string $a): string {
        $a = strtolower(trim($a));
        foreach ($this->adressen as $t => $x) if ($x === $a) return $t;
        $t = '[M' . (count($this->adressen) + 1) . ']';
        $this->adressen[$t] = $a;
        return $t;
    }

    /** legt eine Person an (oder findet sie wieder); $voll = Anzeigename */
    private function person_anlegen(string $voll, string $vorname, string $nachname): ?string {
        $voll = trim($voll);
        if ($voll === '' && $vorname === '' && $nachname === '') return null;
        $schluessel = mb_strtolower($voll !== '' ? $voll : trim($vorname . ' ' . $nachname));
        foreach ($this->personen as $t => $p) if (mb_strtolower($p['voll']) === $schluessel) return $t;
        $t = '[P' . (count($this->personen) + 1) . ']';
        $formen = [];
        foreach ([$voll, trim($vorname . ' ' . $nachname), trim($nachname . ', ' . $vorname), trim($nachname . ' ' . $vorname)] as $f) if (mb_strlen($f) >= 4) $formen[] = $f;
        $einzeln = [];   // Vor- und Nachname allein: eigener Platzhalter ([P1v], [P1n]), damit die Rückübersetzung genau diesen Namen einsetzt
        if (mb_strlen(trim($vorname)) >= 3) $einzeln['v'] = trim($vorname);
        if (mb_strlen(trim($nachname)) >= 3) $einzeln['n'] = trim($nachname);
        $this->personen[$t] = ['voll' => $voll !== '' ? $voll : trim($vorname . ' ' . $nachname), 'formen' => array_values(array_unique($formen)), 'einzeln' => $einzeln];
        $this->bereit = false;
        return $t;
    }

    /** Kopfzeile "Name <adresse>, Name2 <adresse2>" lesen: Personen und Adressen merken */
    public function kopfzeile(string $zeile): void {
        foreach (preg_split('/\s*,\s*(?=(?:[^"]*"[^"]*")*[^"]*$)/', $zeile) as $teil) {
            $teil = trim($teil);
            if ($teil === '') continue;
            $name = trim(preg_replace('/<[^>]*>/', '', $teil), " \t\"'");
            if (preg_match('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/i', $teil, $m)) $this->adresse($m[0]);
            if ($name === '' || strpos($name, '@') !== false) continue;
            if (strpos($name, ',') !== false) { [$n, $v] = array_map('trim', explode(',', $name, 2)); }
            else { $w = preg_split('/\s+/', $name); $n = count($w) > 1 ? array_pop($w) : ''; $v = implode(' ', $w); if ($n === '') { $n = $v; $v = ''; } }
            $this->person_anlegen(trim($v . ' ' . $n), $v, $n);
        }
    }

    private function bauen(): void {
        // Namen aller Mitglieder: nur vollständige Namen (Vor- und Nachname zusammen); sie gelten als Person, sobald sie im Text vorkommen
        $alle = [];
        foreach ($this->personen as $t => $p) {
            foreach ($p['formen'] as $f) $alle[] = [$f, $t];
            foreach ($p['einzeln'] as $k => $f) $alle[] = [$f, substr($t, 0, -1) . $k . ']'];
        }
        usort($alle, fn($a, $b) => mb_strlen($b[0]) <=> mb_strlen($a[0]));
        $this->muster = [];
        foreach ($alle as [$f, $t]) $this->muster[] = ['/(?<![\p{L}\p{N}])' . preg_quote($f, '/') . '(?![\p{L}\p{N}])/iu', $t];
        // Vor- und Nachnamen aller Mitglieder auch einzeln ersetzen ([V1], [N1]) – im Alltag steht oft nur der Vorname. Schreibweise exakt (Groß-/Kleinschreibung beachten,
        // damit „klein“ oder „lang“ als normale Wörter bleiben) oder in GROSSBUCHSTABEN; Endungen wie „Annas“ werden mitgenommen.
        $belegt = [];
        foreach ($alle as [$f]) $belegt[mb_strtolower($f)] = true;
        $this->einzel_map = [];
        foreach ($this->namen_bekannt as [$v, $n]) {
            foreach ([['V', trim($v)], ['N', trim($n)]] as [$art, $name]) {
                if (mb_strlen($name) < 3 || isset($belegt[mb_strtolower($name)])) continue;
                $k = $art . '|' . $name;
                if (!isset($this->einzel[$k])) {
                    $tok = '[' . $art . (count(array_filter(array_keys($this->einzel), fn($x) => $x[0] === $art)) + 1) . ']';
                    $this->einzel[$k] = $tok; $this->einzel_tok[$tok] = $name;
                }
                $this->einzel_map[$name] = $this->einzel[$k];
                $this->einzel_map[mb_strtoupper($name)] = $this->einzel[$k];
            }
        }
        $this->einzel_re = null;
        if ($this->einzel_map) {
            $formen = array_keys($this->einzel_map);
            usort($formen, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            $this->einzel_re = '/(?<![\p{L}\p{N}])(' . implode('|', array_map(fn($x) => preg_quote($x, '/'), $formen)) . ')(s?)(?![\p{L}\p{N}])/u';
        }
        $this->bereit = true;
    }

    /** Text pseudonymisieren */
    public function hin(string $text): string {
        if ($text === '') return $text;
        // Mailadressen
        $text = preg_replace_callback('/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', fn($m) => $this->adresse($m[0]), $text);
        // vollständige Mitgliedernamen im Text neu entdecken (nur Vor- UND Nachname zusammen, damit normale Wörter unberührt bleiben)
        foreach ($this->namen_bekannt as [$v, $n]) {
            if (stripos($text, $n) === false) continue;
            if (preg_match('/(?<![\p{L}\p{N}])(?:' . preg_quote($v . ' ' . $n, '/') . '|' . preg_quote($n . ', ' . $v, '/') . ')(?![\p{L}\p{N}])/iu', $text)) {
                $this->person_anlegen($v . ' ' . $n, $v, $n);
            }
        }
        if (!$this->bereit) $this->bauen();
        foreach ($this->muster as [$re, $t]) $text = preg_replace($re, $t, $text);
        if ($this->einzel_re !== null) $text = preg_replace_callback($this->einzel_re, fn($m) => ($this->einzel_map[$m[1]] ?? $m[1]) . $m[2], $text);
        return $text;
    }

    /** Platzhalter in Text der KI wieder durch die Klartexte ersetzen */
    public function zurueck(string $text): string {
        if ($text === '' || strpos($text, '[') === false) return $text;
        $karte = [];
        foreach ($this->personen as $t => $p) { $karte[$t] = $p['voll']; foreach ($p['einzeln'] as $k => $f) $karte[substr($t, 0, -1) . $k . ']'] = $f; }
        foreach ($this->adressen as $t => $a) $karte[$t] = $a;
        foreach ($this->einzel_tok as $t => $a) $karte[$t] = $a;
        // [P1] ebenso in Schreibweisen wie "P1" oder "[p1]" erkennen
        return preg_replace_callback('/\[?\b([PMVN])(\d{1,3})([vn])?\b\]?/i', function ($m) use ($karte) {
            $t = '[' . strtoupper($m[1]) . $m[2] . strtolower($m[3] ?? '') . ']';
            return $karte[$t] ?? $m[0];
        }, $text);
    }

    public const HINWEIS = ' Platzhalter wie [P1], [P1v], [P1n] (Person bzw. Vor-/Nachname), [V1] (Vorname), [N1] (Nachname) oder [M1] (Mailadresse) ersetzen echte Namen und Adressen. Übernimm sie unverändert, wenn du jemanden nennst, und rate keine Namen.';
}
