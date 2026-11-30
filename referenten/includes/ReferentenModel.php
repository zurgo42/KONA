<?php
/**
 * Referenten-Modell
 * Verwaltet alle Datenbankoperationen für Referenten und deren Vorträge
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Database.php';

class ReferentenModel {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Lädt persönliche Daten eines Referenten
     */
    public function getPersonData($mNr) {
        $stmt = $this->db->prepare("SELECT * FROM " . refTabelle('Refname') . " WHERE MNr = ?");
        $stmt->execute([$mNr]);
        return $stmt->fetch();
    }

    /**
     * Speichert oder aktualisiert persönliche Daten
     */
    public function savePersonData($data) {
        $existing = $this->getPersonData($data['MNr']);

        if ($existing) {
            $stmt = $this->db->prepare("
                UPDATE " . refTabelle('Refname') . " SET
                    Vorname = ?, Name = ?, Titel = ?, PLZ = ?, Ort = ?,
                    Gebj = ?, Beruf = ?, Telefon = ?, eMail = ?, datum = NOW()
                WHERE MNr = ?
            ");
            return $stmt->execute([
                $data['Vorname'], $data['Name'], $data['Titel'],
                $data['PLZ'], $data['Ort'], $data['Gebj'],
                $data['Beruf'], $data['Telefon'], $data['eMail'], $data['MNr']
            ]);
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO " . refTabelle('Refname') . "
                (MNr, Vorname, Name, Titel, PLZ, Ort, Gebj, Beruf, Telefon, eMail, datum)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            return $stmt->execute([
                $data['MNr'], $data['Vorname'], $data['Name'], $data['Titel'],
                $data['PLZ'], $data['Ort'], $data['Gebj'], $data['Beruf'],
                $data['Telefon'], $data['eMail']
            ]);
        }
    }

    /**
     * Lädt einen Vortrag anhand der ID
     */
    public function getVortrag($id, $mNr = null) {
        if ($mNr) {
            $stmt = $this->db->prepare("SELECT * FROM " . refTabelle('Refpool') . " WHERE ID = ? AND MNr = ?");
            $stmt->execute([$id, $mNr]);
        } else {
            $stmt = $this->db->prepare("SELECT * FROM " . refTabelle('Refpool') . " WHERE ID = ?");
            $stmt->execute([$id]);
        }
        return $stmt->fetch();
    }

    /**
     * Lädt alle Vorträge eines Referenten
     */
    public function getVortraegeByMNr($mNr) {
        $stmt = $this->db->prepare("
            SELECT * FROM " . refTabelle('Refpool') . "
            WHERE MNr = ?
            ORDER BY aktiv DESC, Thema ASC, ID ASC
        ");
        $stmt->execute([$mNr]);
        return $stmt->fetchAll();
    }

    /**
     * Lädt Vorträge mit Referenten-Informationen (Sortierung und Suche erfolgen im Browser).
     * $modus: 'aktiv' (Standard), 'inaktiv' (nur deaktivierte, Admin) oder 'alle' (Admin).
     * LEFT JOIN: Angebote ohne passenden Eintrag in Refname bleiben sichtbar (Name leer).
     */
    public function getAllActiveVortraege($modus = 'aktiv') {
        $where = $modus === 'alle' ? '' : ($modus === 'inaktiv' ? 'WHERE Refpool.aktiv = 0' : 'WHERE Refpool.aktiv = 1');
        $stmt = $this->db->prepare("
            SELECT
                Refpool.Kategorie AS Kategorie,
                Refname.Name AS Name,
                Refname.Vorname AS Vorname,
                Refname.Titel AS Titel,
                Refname.PLZ AS PLZ,
                Refpool.Thema AS Thema,
                Refpool.Inhalt AS Inhalt,
                Refpool.Wo AS Wo,
                Refpool.Entf AS Entf,
                Refpool.Was AS Was,
                Refpool.ID AS ID,
                Refpool.aktiv AS aktiv,
                Refpool.MNr AS PoolMNR,
                Refpool.MNr AS PersMNr,
                Refname.eMail AS eMail,
                Refname.Ort AS Ort
            FROM " . refTabelle('Refname') . " AS Refname
            RIGHT JOIN " . refTabelle('Refpool') . " AS Refpool ON Refpool.MNr = Refname.MNr
            $where
            ORDER BY Refpool.Kategorie, Refname.Name, Refpool.Thema ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Speichert einen neuen Vortrag
     */
    public function saveVortrag($data) {
        $stmt = $this->db->prepare("
            INSERT INTO " . refTabelle('Refpool') . "
            (MNr, Was, Wo, Entf, Thema, Inhalt, Kategorie, Equipment,
             Dauer, Kompetenz, Bemerkung, aktiv, IP, datum)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        return $stmt->execute([
            $data['MNr'], $data['Was'], $data['Wo'], $data['Entf'],
            $data['Thema'], $data['Inhalt'], $data['Kategorie'],
            $data['Equipment'], $data['Dauer'], $data['Kompetenz'],
            $data['Bemerkung'], $data['aktiv'], $data['IP']
        ]);
    }

    /**
     * Aktualisiert einen bestehenden Vortrag
     */
    public function updateVortrag($id, $mNr, $data) {
        $stmt = $this->db->prepare("
            UPDATE " . refTabelle('Refpool') . " SET
                Was = ?, Wo = ?, Entf = ?, Thema = ?, Inhalt = ?,
                Kategorie = ?, Equipment = ?, Dauer = ?, Kompetenz = ?,
                Bemerkung = ?, aktiv = ?, IP = ?, datum = NOW()
            WHERE ID = ? AND MNr = ?
        ");

        return $stmt->execute([
            $data['Was'], $data['Wo'], $data['Entf'], $data['Thema'],
            $data['Inhalt'], $data['Kategorie'], $data['Equipment'],
            $data['Dauer'], $data['Kompetenz'], $data['Bemerkung'],
            $data['aktiv'], $data['IP'], $id, $mNr
        ]);
    }

    /** Administrator: Angebot ohne Prüfung der Mitgliedsnummer ändern */
    public function updateVortragAdmin($id, $data) {
        $stmt = $this->db->prepare("
            UPDATE " . refTabelle('Refpool') . " SET
                Was = ?, Wo = ?, Entf = ?, Thema = ?, Inhalt = ?,
                Kategorie = ?, Equipment = ?, Dauer = ?, Kompetenz = ?,
                Bemerkung = ?, aktiv = ?, IP = ?, datum = NOW()
            WHERE ID = ?
        ");
        return $stmt->execute([
            $data['Was'], $data['Wo'], $data['Entf'], $data['Thema'],
            $data['Inhalt'], $data['Kategorie'], $data['Equipment'],
            $data['Dauer'], $data['Kompetenz'], $data['Bemerkung'],
            $data['aktiv'], $data['IP'], $id
        ]);
    }

    /** Administrator: Angebot (de)aktivieren */
    public function setAktiv($id, $aktiv) {
        $stmt = $this->db->prepare("UPDATE " . refTabelle('Refpool') . " SET aktiv = ? WHERE ID = ?");
        return $stmt->execute([$aktiv ? 1 : 0, $id]);
    }

    /** Administrator: Person nur löschen, wenn sie kein Angebot (mehr) hat. Liefert true, wenn gelöscht. */
    public function deletePersonOhneAngebote($mNr) {
        $stmt = $this->db->prepare("
            DELETE FROM " . refTabelle('Refname') . "
            WHERE MNr = ? AND NOT EXISTS (SELECT 1 FROM " . refTabelle('Refpool') . " p WHERE p.MNr = ?)
        ");
        $stmt->execute([$mNr, $mNr]);
        return $stmt->rowCount() > 0;
    }

    /** Alle Personen mit Anzahl ihrer Angebote (Mitgliederabgleich) */
    public function getAllePersonen() {
        return $this->db->query("
            SELECT n.MNr, n.Vorname, n.Name, n.Titel, n.PLZ, n.Ort, n.eMail,
                (SELECT COUNT(*) FROM " . refTabelle('Refpool') . " p WHERE p.MNr = n.MNr) AS n_angebote,
                (SELECT COUNT(*) FROM " . refTabelle('Refpool') . " p WHERE p.MNr = n.MNr AND p.aktiv = 1) AS n_aktiv
            FROM " . refTabelle('Refname') . " n ORDER BY n.Name, n.Vorname
        ")->fetchAll();
    }

    /** Administrator: alle Angebote einer Person deaktivieren. Liefert die Anzahl. */
    public function deaktiviereAngeboteVon($mNr) {
        $stmt = $this->db->prepare("UPDATE " . refTabelle('Refpool') . " SET aktiv = 0 WHERE MNr = ? AND aktiv = 1");
        $stmt->execute([$mNr]);
        return $stmt->rowCount();
    }

    /** Administrator: Person samt allen Angeboten löschen */
    public function deletePersonMitAngeboten($mNr) {
        $this->db->prepare("DELETE FROM " . refTabelle('Refpool') . " WHERE MNr = ?")->execute([$mNr]);
        $stmt = $this->db->prepare("DELETE FROM " . refTabelle('Refname') . " WHERE MNr = ?");
        $stmt->execute([$mNr]);
        return $stmt->rowCount() > 0;
    }

    /** Administrator: Angebot endgültig löschen */
    public function deleteVortrag($id) {
        $stmt = $this->db->prepare("DELETE FROM " . refTabelle('Refpool') . " WHERE ID = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Referenten für die Rundmail.
     * $filter: Teilmenge von
     *  'aktiv'       = mindestens ein aktives Angebot (aktiv = 1)
     *  'deaktiviert' = mindestens ein deaktiviertes Angebot (aktiv = 0)
     *  'ohne'        = kein Angebot
     * Ein Referent erscheint einmal, auch wenn er mehrere Kriterien erfüllt.
     * 'themen' = alle Angebote (Anzeige), 'mail_themen' = die zum Filter passenden Angebote (für den Mailtext).
     */
    public function getReferentenFuerMail(array $filter) {
        $personen = $this->db->query("
            SELECT MNr, Vorname, Name, Titel, PLZ, Ort, eMail, datum
            FROM " . refTabelle('Refname') . " ORDER BY Name, Vorname
        ")->fetchAll();

        $themen = [];
        $rows = $this->db->query("SELECT MNr, Thema, aktiv FROM " . refTabelle('Refpool') . " ORDER BY aktiv DESC, Thema ASC, ID ASC")->fetchAll();
        foreach ($rows as $r) {
            $themen[$r['MNr']][] = $r;
        }

        $ergebnis = [];
        foreach ($personen as $p) {
            $liste = $themen[$p['MNr']] ?? [];
            $mailThemen = [];
            foreach ($liste as $t) {
                if (($t['aktiv'] && in_array('aktiv', $filter, true)) || (!$t['aktiv'] && in_array('deaktiviert', $filter, true))) {
                    $mailThemen[] = $t;
                }
            }
            $ohne = !$liste && in_array('ohne', $filter, true);
            if (!$mailThemen && !$ohne) continue;
            $p['themen'] = $liste;
            $p['mail_themen'] = $mailThemen;
            $ergebnis[] = $p;
        }
        return $ergebnis;
    }

    /**
     * Zählt aktive Vorträge
     */
    public function countActiveVortraege() {
        $stmt = $this->db->query("SELECT COUNT(*) FROM " . refTabelle('Refpool') . " WHERE aktiv = 1");
        return $stmt->fetchColumn();
    }

    private $koordCache = [];

    /**
     * Berechnet Koordinaten einer PLZ
     */
    public function getKoordinaten($plz) {
        if (!array_key_exists($plz, $this->koordCache)) {
            try {
                $stmt = $this->db->prepare("SELECT lon, lat, Ort FROM " . refTabelle('PLZ') . " WHERE plz LIKE ?");
                $stmt->execute([$plz . '%']);
                $this->koordCache[$plz] = $stmt->fetch();
            } catch (Throwable $e) {
                $this->koordCache[$plz] = false;
            }
        }
        return $this->koordCache[$plz];
    }

    /**
     * Berechnet Entfernung zwischen zwei PLZ (null, wenn nicht ermittelbar)
     */
    public function calculateDistance($plz1, $plz2) {
        $coords1 = $this->getKoordinatenRecursive((string)$plz1);
        $coords2 = $this->getKoordinatenRecursive((string)$plz2);

        if (!$coords1 || !$coords2) {
            return null;
        }

        $lat1 = deg2rad($coords1['lat']);
        $lon1 = deg2rad($coords1['lon']);
        $lat2 = deg2rad($coords2['lat']);
        $lon2 = deg2rad($coords2['lon']);

        $x = sin($lat2) * sin($lat1) + cos($lat2) * cos($lat1) * cos($lon2 - $lon1);
        $distance = acos(max(-1, min(1, $x))) * 6380;
        return (int)round($distance, 0);
    }

    /**
     * Rekursive Koordinatensuche (kürzt PLZ ab wenn nicht gefunden)
     */
    private function getKoordinatenRecursive($plz) {
        if (strlen($plz) < 1) {
            return null;
        }

        $coords = $this->getKoordinaten($plz);
        if ($coords) {
            return $coords;
        }

        return $this->getKoordinatenRecursive(substr($plz, 0, -1));
    }
}
