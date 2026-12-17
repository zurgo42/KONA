<?php
/**
 * MemberAdapter.php - Abstrakte Schnittstelle für Mitgliederdaten
 *
 * Diese Klasse definiert die Schnittstelle, die alle Member-Adapter implementieren müssen.
 * Ermöglicht flexible Anbindung verschiedener Datenquellen.
 */

require_once __DIR__ . '/../rechte_helper.php';

interface MemberAdapterInterface {
    public function getMemberById($id);
    public function getAllMembers();
    public function getMemberByEmail($email);
    public function getMemberByMembershipNumber($mnr);  // NEU für SSO
    public function createMember($data);
    public function updateMember($id, $data);
    public function deleteMember($id);
    public function authenticate($email, $password);
}

/**
 * StandardMemberAdapter - Adapter für die "members" Tabelle
 */
class StandardMemberAdapter implements MemberAdapterInterface {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Normalisiert svmembers Daten
     * - role wird lowercase normalisiert
     * - role_display wird hinzugefügt
     */
    private function normalizeRow($row) {
        if (!$row) return null;

        // Role normalisieren (lowercase)
        $role_code = strtolower($row['role'] ?? 'mitglied');

        // Display-Name generieren
        $displayNames = [
            'vorstand' => 'Vorstand',
            'gf' => 'Geschäftsführung',
            'assistenz' => 'Assistenz',
            'fuehrungsteam' => 'Führungsteam',
            'aktive' => 'Aktive',
            'mitglied' => 'Mitglied'
        ];

        $row['role'] = $role_code;
        $row['role_display'] = $displayNames[$role_code] ?? 'Mitglied';

        return sv_flags_anreichern($this->pdo, $row);
    }

    public function getMemberById($id) {
        $stmt = $this->pdo->prepare("SELECT * FROM svmembers WHERE member_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $this->normalizeRow($row);
    }

    public function getAllMembers() {
        $rows = $this->pdo->query("SELECT * FROM svmembers ORDER BY last_name, first_name")->fetchAll(PDO::FETCH_ASSOC);
        return array_map([$this, 'normalizeRow'], $rows);
    }

    public function getMemberByEmail($email) {
        $stmt = $this->pdo->prepare("SELECT * FROM svmembers WHERE email = ?");
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $this->normalizeRow($row);
    }

    public function getMemberByMembershipNumber($mnr) {
        $stmt = $this->pdo->prepare("SELECT * FROM svmembers WHERE membership_number = ?");
        $stmt->execute([$mnr]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $this->normalizeRow($row);
    }

    public function createMember($data) {
        // membership_number ist optional
        if (isset($data['membership_number']) && $data['membership_number'] !== '') {
            $stmt = $this->pdo->prepare("
                INSERT INTO svmembers (first_name, last_name, email, membership_number, password_hash, role, aktiv, funktion, is_admin, is_confidential)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $data['first_name'],
                $data['last_name'],
                $data['email'],
                $data['membership_number'],
                $data['password_hash'],
                $data['role'],
                $data['aktiv'] ?? 1,
                $data['funktion'] ?? null,
                $data['is_admin'] ?? 0,
                $data['is_confidential'] ?? 0
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO svmembers (first_name, last_name, email, password_hash, role, aktiv, funktion, is_admin, is_confidential)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $data['first_name'],
                $data['last_name'],
                $data['email'],
                $data['password_hash'],
                $data['role'],
                $data['aktiv'] ?? 1,
                $data['funktion'] ?? null,
                $data['is_admin'] ?? 0,
                $data['is_confidential'] ?? 0
            ]);
        }
        return $this->pdo->lastInsertId();
    }

    public function updateMember($id, $data) {
        $stmt = $this->pdo->prepare("
            UPDATE svmembers
            SET first_name = ?, last_name = ?, email = ?, membership_number = ?, role = ?, aktiv = ?, funktion = ?, is_admin = ?, is_confidential = ?
            WHERE member_id = ?
        ");
        return $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['email'],
            $data['membership_number'] ?? null,
            $data['role'],
            $data['aktiv'] ?? 1,
            $data['funktion'] ?? null,
            $data['is_admin'] ?? 0,
            $data['is_confidential'] ?? 0,
            $id
        ]);
    }

    public function deleteMember($id) {
        $stmt = $this->pdo->prepare("DELETE FROM svmembers WHERE member_id = ?");
        return $stmt->execute([$id]);
    }

    public function authenticate($email, $password) {
        $member = $this->getMemberByEmail($email);
        if ($member && password_verify($password, $member['password_hash'])) {
            return $member;
        }
        return false;
    }
}

/**
 * BerechtigteAdapter - Adapter für Ihre "berechtigte" Tabelle
 *
 * Mappt die Felder der "berechtigte" Tabelle auf die Standard-Struktur
 */
class BerechtigteAdapter implements MemberAdapterInterface {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Konvertiert ein berechtigte-Array in das Standard-Format
     */
    private function mapToStandard($row) {
        if (!$row) return null;

        $funktion = $row['Funktion'] ?? '';
        $aktiv = $row['aktiv'] ?? 0;
        $role_code = $this->mapRole($funktion, $aktiv);

        return sv_flags_anreichern($this->pdo, [
            'member_id' => $row['ID'],
            'membership_number' => $row['MNr'],
            'first_name' => $row['Vorname'],
            'last_name' => $row['Name'],
            'email' => $row['eMail'],
            'role' => $role_code,  // Interner Code (lowercase): 'gf', 'vorstand', etc.
            'role_display' => $this->getRoleDisplayName($role_code),  // Display-Name: 'Geschäftsführung', etc.
            'aktiv' => $aktiv,  // Berechtigungslevel 0-19 (direkt aus berechtigte)
            'funktion' => $funktion,  // Funktionscode (GF, SV, VA, RL, AD, FP)
            'is_admin' => isset($row['sv_admin']) ? (int)$row['sv_admin'] : $this->isAdmin($funktion, $row['MNr']),
            'is_confidential' => isset($row['sv_confidential']) ? (int)$row['sv_confidential'] : $this->isConfidential($funktion, $aktiv),
            'sv_admin' => (int)($row['sv_admin'] ?? 0),
            'is_active' => $this->shouldInclude($row) ? 1 : 0,
            'password_hash' => '', // Kein Passwort bei SSO
            'created_at' => $row['angelegt'] ?? null,
            'role_priority' => $this->getRolePriority($funktion, $aktiv) // Für Sortierung
        ]);
    }

    /**
     * Mappt Funktion und aktiv auf Rollenbeschreibung
     *
     * WICHTIG: Gibt die gleichen Werte wie svmembers zurück (lowercase, Kurzformen)
     * damit JavaScript-Funktionen für Teilnehmerauswahl konsistent funktionieren
     *
     * Regeln (Priorität von oben nach unten):
     * 1. aktiv=19 → vorstand (Vorstandsmitglied)
     * 2. aktiv=18 → gf (Geschäftsführung/Admin)
     * 3. Funktion bestimmt Rolle:
     *    - Vo, FVo, FVv → vorstand
     *    - GF → gf
     *    - VA → assistenz (Vorstandsassistenz mit Vorstandsrechten außer Abstimmung)
     *    - RL, PL, JT, TM → fuehrungsteam (Leitungsfunktionen)
     *    - SV, MB, Orga → assistenz (Support-Funktionen)
     *    (Die Rolle dient nur der Anzeige; Rechte steuern aktiv, Funktion und die Flags is_assistenz/is_kasse/is_pruefung.)
     *    - AD, FP → mitglied (Admin/Prüfer)
     *    - Rx, Vx, Xx → mitglied (ehemalige, Aufbewahrungsfrist)
     */
    private function mapRole($funktion, $aktiv) {
        // Vorstand hat höchste Priorität (aktiv=19)
        if ($aktiv == 19) {
            return 'vorstand';
        }

        // Geschäftsführung/Admin (aktiv=18)
        if ($aktiv == 18) {
            return 'gf';
        }

        // Dann Funktions-basierte Rollen (lowercase, Kurzformen wie in svmembers)
        $roleMapping = [
            // Vorstand
            'Vo' => 'vorstand',
            'FVo' => 'vorstand',
            'FVv' => 'vorstand',
            // Geschäftsführung
            'GF' => 'gf',
            // Assistenz/Support
            'VA' => 'assistenz',  // Vorstandsassistenz
            'SV' => 'assistenz',  // Sekretariat Vorstand
            'MB' => 'assistenz',  // Mitgliederbetreuung
            'Ka' => 'mitglied',  // Kassenführung (Rechte über Flag is_kasse, nicht über die Rolle)
            'Orga' => 'assistenz',  // Hilfsfunktion Antragstellung
            // Leitungsfunktionen
            'RL' => 'fuehrungsteam',  // Ressortleiter
            'PL' => 'fuehrungsteam',  // Projektleiter
            'JT' => 'fuehrungsteam',  // Organisator Jahrestreffen
            'TM' => 'fuehrungsteam',  // Teamleiter
            // Admin/Prüfer
            'AD' => 'mitglied',  // Technischer Admin
            'FP' => 'mitglied',  // Finanzprüfer/Kassenprüfer
            // Ehemalige (Aufbewahrungsfrist)
            'Rx' => 'mitglied',  // ehemalige Ressortleitung
            'Vx' => 'mitglied',  // ehemaliges Vorstandsmitglied
            'Xx' => 'mitglied'   // früher berechtigtes sonstiges Mitglied
        ];

        $r = $roleMapping[$funktion] ?? 'mitglied';
        // Rolle "Aktive": alle mit aktiv 1..12, die keine Leitungs-/Assistenzrolle haben
        if ($r === 'mitglied' && (int)$aktiv >= 1 && (int)$aktiv <= 12) return 'aktive';
        return $r;
    }

    /**
     * Gibt Display-Namen für role-Code zurück
     *
     * @param string $role_code Interner Code (lowercase): 'gf', 'vorstand', etc.
     * @return string Display-Name für UI: 'Geschäftsführung', 'Vorstand', etc.
     */
    private function getRoleDisplayName($role_code) {
        $displayNames = [
            'vorstand' => 'Vorstand',
            'gf' => 'Geschäftsführung',
            'assistenz' => 'Assistenz',
            'fuehrungsteam' => 'Führungsteam',
            'mitglied' => 'Mitglied'
        ];

        return $displayNames[$role_code] ?? 'Mitglied';
    }

    /**
     * Gibt Sortier-Priorität für Rollen zurück
     * Niedriger = höhere Priorität (oben)
     */
    private function getRolePriority($funktion, $aktiv) {
        if ($aktiv == 19) return 1; // Vorstand

        $priorityMapping = [
            'GF' => 2, // Geschäftsführung
            'SV' => 3, // Assistenz
            'VA' => 3, // Vorstandsassistenz (gleiche Priorität wie SV)
            'RL' => 4, // Führungsteam
            'AD' => 5, // Mitglied
            'FP' => 5  // Mitglied
        ];

        return $priorityMapping[$funktion] ?? 6;
    }

    /**
     * Prüft Admin-Rechte (nur Voreinstellung; die Spalte berechtigte.sv_admin hat Vorrang)
     * Admin wenn: Funktion=AD (Technischer Admin) ODER MNr='0495018'.
     * GF, SV und VA sind nicht mehr automatisch Admin; ihre Assistenz-Rechte kommen über das Flag is_assistenz.
     */
    private function isAdmin($funktion, $mnr) {
        return (strtoupper(trim((string)$funktion)) === 'AD' || $mnr == '0495018') ? 1 : 0;
    }

    /**
     * Prüft vertraulichen Zugriff
     * Vertraulich wenn: aktiv=19 ODER Funktion=GF ODER Funktion=SV ODER Funktion=VA
     */
    private function isConfidential($funktion, $aktiv) {
        return ($aktiv == 19 || in_array($funktion, ['GF', 'SV', 'VA'])) ? 1 : 0;
    }

    /**
     * Prüft ob ein Datensatz inkludiert werden soll
     * Filter: aktiv > 13 ODER Funktion IN ('RL', 'SV', 'VA', 'AD', 'FP', 'GF') ODER spezielle Admin-MNr
     */
    private function shouldInclude($row) {
        $aktiv = $row['aktiv'] ?? 0;
        $funktion = $row['Funktion'] ?? '';
        $mnr = $row['MNr'] ?? '';

        // Spezielle Admin-MNr immer inkludieren (z.B. Test-User oder Super-Admin)
        // Prüft sowohl TEST_MEMBERSHIP_NUMBER als auch hartcodierte Admin-MNr
        $special_admin_mnrs = ['0495018'];
        if (defined('TEST_MEMBERSHIP_NUMBER') && TEST_MEMBERSHIP_NUMBER) {
            $special_admin_mnrs[] = TEST_MEMBERSHIP_NUMBER;
        }
        if (in_array($mnr, $special_admin_mnrs)) {
            return true;
        }

        if (($aktiv > 13) || in_array($funktion, ['Vo', 'FVo', 'FVv', 'GF', 'VA', 'SV', 'MB', 'Orga', 'Ka', 'RL', 'PL', 'JT', 'TM', 'AD', 'FP'])) {
            return true;
        }
        // Wer ein persönliches Flag (Assistenz/Kasse/Prüfung) ausdrücklich erhalten hat, gehört ebenfalls dazu
        $expl = sv_flags_explizit($this->pdo);
        foreach ($expl[(int)($row['ID'] ?? 0)] ?? [] as $wert) {
            if ((int)$wert === 1) return true;
        }
        return false;
    }

    public function getMemberById($id) {
        $stmt = $this->pdo->prepare("SELECT * FROM berechtigte WHERE ID = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        // Kein shouldInclude-Filter: Wenn jemand mit dieser ID authentifiziert ist,
        // muss er immer gefunden werden (unabhängig von Funktion/aktiv-Level).
        return $row ? $this->mapToStandard($row) : null;
    }

    public function getAllMembers() {
        $rows = $this->pdo->query("
            SELECT * FROM berechtigte
            ORDER BY Name, Vorname
        ")->fetchAll(PDO::FETCH_ASSOC);

        // Filter anwenden
        $filtered = array_filter($rows, [$this, 'shouldInclude']);

        // Zu Standard-Format konvertieren
        $members = array_map([$this, 'mapToStandard'], $filtered);

        // Nach role_priority sortieren, dann nach Name
        usort($members, function($a, $b) {
            if ($a['role_priority'] !== $b['role_priority']) {
                return $a['role_priority'] - $b['role_priority'];
            }
            return strcmp($a['last_name'], $b['last_name']);
        });

        return $members;
    }

    /**
     * Alle Datensätze ohne shouldInclude-Filter (z.B. nachträgliches Hinzufügen von Teilnehmern)
     */
    public function getAllMembersUnfiltered() {
        $rows = $this->pdo->query("SELECT * FROM berechtigte ORDER BY Name, Vorname")->fetchAll(PDO::FETCH_ASSOC);
        $members = array_map([$this, 'mapToStandard'], $rows);
        usort($members, function($a, $b) {
            return strcmp($a['last_name'], $b['last_name']) ?: strcmp($a['first_name'], $b['first_name']);
        });
        return $members;
    }

    public function getMemberByEmail($email) {
        $stmt = $this->pdo->prepare("SELECT * FROM berechtigte WHERE eMail = ?");
        $stmt->execute([$email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row && $this->shouldInclude($row)) {
            return $this->mapToStandard($row);
        }
        return null;
    }

    public function getMemberByMembershipNumber($mnr) {
        $stmt = $this->pdo->prepare("SELECT * FROM berechtigte WHERE MNr = ?");
        $stmt->execute([$mnr]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        // Kein shouldInclude-Filter: Jedes Mitglied mit gültiger MNr soll sich
        // bei Meinungsumfragen ausweisen können (unabhängig von Funktion/aktiv).
        return $row ? $this->mapToStandard($row) : null;
    }

    public function createMember($data) {
        // Implementierung für Ihre Tabelle
        $stmt = $this->pdo->prepare("
            INSERT INTO berechtigte (MNr, Vorname, Name, eMail, Funktion, aktiv, angelegt)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $data['membership_number'] ?? null,
            $data['first_name'],
            $data['last_name'],
            $data['email'],
            $this->mapFunktionFromRole($data['role']),
            $this->mapAktivFromConfidential($data['is_confidential'])
        ]);
        return $this->pdo->lastInsertId();
    }

    public function updateMember($id, $data) {
        $stmt = $this->pdo->prepare("
            UPDATE berechtigte
            SET Vorname = ?, Name = ?, eMail = ?, Funktion = ?, aktiv = ?
            WHERE ID = ?
        ");
        return $stmt->execute([
            $data['first_name'],
            $data['last_name'],
            $data['email'],
            $this->mapFunktionFromRole($data['role']),
            $this->mapAktivFromConfidential($data['is_confidential']),
            $id
        ]);
    }

    public function deleteMember($id) {
        // Soft Delete - setzt aktiv auf 0
        $stmt = $this->pdo->prepare("UPDATE berechtigte SET aktiv = 0 WHERE ID = ?");
        return $stmt->execute([$id]);
    }

    public function authenticate($email, $password) {
        // Authentifizierung über Ihre bestehende Logik
        // Falls Passwörter in anderer Tabelle gespeichert sind
        $member = $this->getMemberByEmail($email);

        // ANPASSEN: Ihre Authentifizierungslogik
        // z.B. Abfrage einer separaten Passwort-Tabelle

        return $member; // Temporär - anpassen!
    }

    // Hilfs-Mapping-Funktionen
    private function mapFunktionFromRole($role) {
        $mapping = [
            'vorstand' => 'Vorstand',  // Wird via aktiv=19 gesetzt
            'gf' => 'GF',
            'assistenz' => 'SV',  // Standard-Assistenz
            'vorstandsassistenz' => 'VA',  // Vorstandsassistenz
            'fuehrungsteam' => 'RL',
            'mitglied' => 'AD'
        ];
        return $mapping[$role] ?? 'AD';
    }

    private function mapAktivFromConfidential($is_confidential) {
        // ANPASSEN: Ihre Logik für aktiv-Werte
        return $is_confidential ? 2 : 1;
    }
}

/**
 * MemberAdapterFactory - Erstellt den passenden Adapter
 */
class MemberAdapterFactory {
    public static function create($pdo, $adapterType = 'standard') {
        switch ($adapterType) {
            case 'berechtigte':
                return new BerechtigteAdapter($pdo);
            case 'standard':
            default:
                return new StandardMemberAdapter($pdo);
        }
    }
}
?>
