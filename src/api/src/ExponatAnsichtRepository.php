<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

/**
 * Vollstaendig aufgeloeste Lesesicht auf ein Exponat (D4).
 *
 * Anders als ExponatListeRepository liefert diese Klasse keine IDs, sondern
 * die Bezeichnungen dahinter - Druckblatt und CSV-Export brauchen Text, keine
 * Fremdschluessel. Sie schreibt nichts und wird ausschliesslich lesend
 * verwendet.
 */
final class ExponatAnsichtRepository extends MuseumRepository
{
    /**
     * Fachfelder je Detailtabelle in Anzeigereihenfolge.
     * kind: text | zahl | ja_nein | katalog
     *
     * @var array<string, list<array{spalte: string, label: string, kind: string, katalog?: string, schluessel?: string}>>
     */
    private const DETAILFELDER = [
        'exponat_abzeichen' => [
            ['spalte' => 'abzeichenart_id', 'label' => 'Art', 'kind' => 'katalog', 'katalog' => 'katalog_abzeichenart'],
            ['spalte' => 'material_id', 'label' => 'Material', 'kind' => 'katalog', 'katalog' => 'katalog_abzeichenmaterial'],
            ['spalte' => 'hat_etui', 'label' => 'Etui', 'kind' => 'ja_nein'],
            ['spalte' => 'hat_urkunde', 'label' => 'Urkunde', 'kind' => 'ja_nein'],
        ],
        'exponat_uniform' => [
            ['spalte' => 'uniformart_id', 'label' => 'Art', 'kind' => 'katalog', 'katalog' => 'katalog_uniformart'],
        ],
        'exponat_dienstgradabzeichen' => [
            ['spalte' => 'traeger_id', 'label' => 'Träger', 'kind' => 'katalog', 'katalog' => 'katalog_abzeichentraeger'],
            ['spalte' => 'ist_paar', 'label' => 'Paar', 'kind' => 'ja_nein'],
            ['spalte' => 'seite', 'label' => 'Seite', 'kind' => 'text'],
        ],
        'exponat_ausruestung' => [
            ['spalte' => 'taschenart_id', 'label' => 'Taschenart', 'kind' => 'katalog', 'katalog' => 'katalog_taschenart'],
        ],
        'exponat_bewaffnung' => [
            ['spalte' => 'waffenart_id', 'label' => 'Art der Waffe', 'kind' => 'katalog', 'katalog' => 'katalog_waffenart'],
        ],
        'exponat_inventar' => [
            ['spalte' => 'inventarart_id', 'label' => 'Art des Inventars', 'kind' => 'katalog', 'katalog' => 'katalog_inventarart'],
        ],
        'exponat_druckwerk' => [
            ['spalte' => 'werktitel', 'label' => 'Werktitel', 'kind' => 'text'],
            ['spalte' => 'autor', 'label' => 'Autor', 'kind' => 'text'],
            ['spalte' => 'erscheinungsjahr', 'label' => 'Erscheinungsjahr', 'kind' => 'zahl'],
            ['spalte' => 'auflage', 'label' => 'Auflage', 'kind' => 'text'],
            ['spalte' => 'ausgabe_nr_monat', 'label' => 'Ausgabe/Monat', 'kind' => 'text'],
            ['spalte' => 'ist_gebunden', 'label' => 'Gebunden', 'kind' => 'ja_nein'],
            ['spalte' => 'sachzuordnung_id', 'label' => 'Sachzuordnung', 'kind' => 'katalog', 'katalog' => 'katalog_sachzuordnung'],
        ],
        'exponat_chronik' => [
            ['spalte' => 'dienststelle_id', 'label' => 'Dienststelle', 'kind' => 'katalog', 'katalog' => 'katalog_dienststelle'],
            ['spalte' => 'band', 'label' => 'Band', 'kind' => 'text'],
            ['spalte' => 'enthaltene_beilagen', 'label' => 'Enthaltene Beilagen', 'kind' => 'text'],
            ['spalte' => 'ist_original', 'label' => 'Original', 'kind' => 'ja_nein'],
        ],
        'exponat_akte' => [
            ['spalte' => 'aktenzahl', 'label' => 'Aktenzahl', 'kind' => 'katalog', 'katalog' => 'aktenplan', 'schluessel' => 'aktenzahl'],
            ['spalte' => 'aktennummer', 'label' => 'Aktennummer', 'kind' => 'text'],
        ],
        'exponat_bildmedium' => [
            ['spalte' => 'ist_farbe', 'label' => 'Farbe', 'kind' => 'ja_nein'],
        ],
        'exponat_datentraeger' => [
            ['spalte' => 'datentraegerart_id', 'label' => 'Art des Datenträgers', 'kind' => 'katalog', 'katalog' => 'katalog_datentraegerart'],
        ],
    ];

    /** @var array<string, array{table: string, column: string, label: string}> */
    private const MEHRFACHFELDER = [
        'epochen' => ['table' => 'exponat_epoche', 'column' => 'epoche_id', 'label' => 'Epochen'],
        'zustandsanmerkungen' => ['table' => 'exponat_zustandsanmerkung', 'column' => 'zustandsanmerkung_id', 'label' => 'Mängel'],
        'verwendungsgruppen' => ['table' => 'exponat_verwendungsgruppe', 'column' => 'verwendungsgruppe_id', 'label' => 'Verwendungsgruppen'],
        'ausruestungsarten' => ['table' => 'exponat_ausruestungsart', 'column' => 'ausruestungsart_id', 'label' => 'Ausrüstungsarten'],
        'darstellungen' => ['table' => 'exponat_darstellung', 'column' => 'darstellung_id', 'label' => 'Darstellungen'],
        'dienstgrade' => ['table' => 'exponat_dienstgrad', 'column' => 'dienstgrad_id', 'label' => 'Dienstgrade'],
    ];

    /** @var array<string, string> Katalogtabelle je Mehrfachfeld */
    private const MEHRFACH_KATALOG = [
        'epochen' => 'katalog_epoche',
        'zustandsanmerkungen' => 'katalog_zustandsanmerkung',
        'verwendungsgruppen' => 'katalog_verwendungsgruppe',
        'ausruestungsarten' => 'katalog_ausruestungsart',
        'darstellungen' => 'katalog_darstellung',
        'dienstgrade' => 'katalog_dienstgrad',
    ];

    /** @return array<string, mixed>|null */
    public function finden(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT e.id, e.objektnummer, e.bezeichnung, e.ablage_fach, e.herkunft_name, e.herkunft_jahr, '
            . 'e.herkunft_akte, e.ist_versichert, e.modell, e.besonderheit, e.anmerkung, e.erfassungs_status, '
            . 'e.version, e.created_at, e.updated_at, '
            . 'kz.bezeichnung AS zuordnung, dt.code AS detailtyp_code, dt.bezeichnung AS detailtyp, '
            . 'dt.detail_tabelle, s.bezeichnung AS standort, r.bezeichnung AS raum, a.bezeichnung AS ablage, '
            . 'vf.bezeichnung AS verfuegbarkeit, ha.bezeichnung AS herkunftsart, zu.bezeichnung AS zustand, '
            . 'eb.anzeigename AS erfasst_von, ub.anzeigename AS geaendert_von '
            . 'FROM exponat e '
            . 'JOIN katalog_zuordnung kz ON kz.id = e.zuordnung_id '
            . 'JOIN katalog_detailtyp dt ON dt.id = e.detailtyp_id '
            . 'LEFT JOIN katalog_standort s ON s.id = e.standort_id '
            . 'LEFT JOIN katalog_raum r ON r.id = e.raum_id '
            . 'LEFT JOIN katalog_ablage a ON a.id = e.ablage_id '
            . 'LEFT JOIN katalog_verfuegbarkeit vf ON vf.id = e.verfuegbarkeit_id '
            . 'LEFT JOIN katalog_herkunftsart ha ON ha.id = e.herkunftsart_id '
            . 'LEFT JOIN katalog_zustand zu ON zu.id = e.zustand_id '
            . 'LEFT JOIN benutzer eb ON eb.id = e.created_by '
            . 'LEFT JOIN benutzer ub ON ub.id = e.updated_by '
            . 'WHERE e.id = :id AND e.deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        $tabelle = $row['detail_tabelle'];
        unset($row['detail_tabelle']);
        $row['ist_versichert'] = $row['ist_versichert'] === null ? null : (bool) $row['ist_versichert'];
        $row['herkunft_jahr'] = $row['herkunft_jahr'] === null ? null : (int) $row['herkunft_jahr'];
        $row['detailfelder'] = is_string($tabelle) ? $this->detailfelder($tabelle, $id) : [];
        $row['mehrfachfelder'] = $this->mehrfachfelder($id);
        $row['wert'] = $this->aktuellerWert($id);
        $row['beilagen'] = $this->beilagen($id);

        return $row;
    }

    /**
     * Aufgeloeste Fachfelder als Label/Wert-Paare in Anzeigereihenfolge.
     * Leere Felder entfallen - ein Druckblatt voller Striche hilft niemandem.
     *
     * @return list<array{label: string, wert: string}>
     */
    private function detailfelder(string $tabelle, int $id): array
    {
        $definition = self::DETAILFELDER[$tabelle] ?? null;
        if ($definition === null) {
            return [];
        }
        $stmt = $this->connection()->prepare('SELECT * FROM ' . $tabelle . ' WHERE exponat_id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return [];
        }

        $felder = [];
        foreach ($definition as $feld) {
            $wert = $row[$feld['spalte']] ?? null;
            if ($wert === null || $wert === '') {
                continue;
            }
            $text = match ($feld['kind']) {
                'ja_nein' => ((int) $wert) === 1 ? 'ja' : 'nein',
                'katalog' => $this->katalogBezeichnung($feld['katalog'], $feld['schluessel'] ?? 'id', (int) $wert),
                default => (string) $wert,
            };
            if ($text === null || $text === '') {
                continue;
            }
            $felder[] = ['label' => $feld['label'], 'wert' => $text];
        }
        return $felder;
    }

    private function katalogBezeichnung(string $tabelle, string $schluessel, int $wert): ?string
    {
        // Der Aktenplan traegt seinen fachlichen Schluessel selbst und heisst
        // "titel" statt "bezeichnung".
        $spalte = $tabelle === 'aktenplan' ? 'titel' : 'bezeichnung';
        $stmt = $this->connection()->prepare(
            'SELECT ' . $spalte . ' FROM ' . $tabelle . ' WHERE ' . $schluessel . ' = :wert'
        );
        $stmt->execute(['wert' => $wert]);
        $bezeichnung = $stmt->fetchColumn();
        if (!is_string($bezeichnung)) {
            return (string) $wert;
        }
        return $tabelle === 'aktenplan' ? $wert . ' ' . $bezeichnung : $bezeichnung;
    }

    /** @return list<array{label: string, werte: list<string>}> */
    private function mehrfachfelder(int $id): array
    {
        $ergebnis = [];
        foreach (self::MEHRFACHFELDER as $name => $definition) {
            $katalog = self::MEHRFACH_KATALOG[$name];
            $stmt = $this->connection()->prepare(
                'SELECT k.bezeichnung FROM ' . $definition['table'] . ' v '
                . 'JOIN ' . $katalog . ' k ON k.id = v.' . $definition['column'] . ' '
                . 'WHERE v.exponat_id = :id ORDER BY k.sortierung, k.bezeichnung'
            );
            $stmt->execute(['id' => $id]);
            $werte = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            if ($werte === []) {
                continue;
            }
            $ergebnis[] = ['label' => $definition['label'], 'werte' => $werte];
        }
        return $ergebnis;
    }

    /** @return array<string, mixed>|null */
    private function aktuellerWert(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT w.betrag_eur, w.bewertungsjahr, w.anmerkung, s.bezeichnung AS schaetzer '
            . 'FROM v_exponat_aktueller_wert w '
            . 'LEFT JOIN katalog_schaetzer s ON s.id = w.schaetzer_id '
            . 'WHERE w.exponat_id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        return [
            'betrag_eur' => round((float) $row['betrag_eur'], 2),
            'bewertungsjahr' => (int) $row['bewertungsjahr'],
            'schaetzer' => $row['schaetzer'],
            'anmerkung' => $row['anmerkung'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function beilagen(int $id): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, originalname, mime_typ, beschriftung, urheber, aufnahmedatum, ist_titelbild, datei_fehlt '
            . 'FROM exponat_beilage WHERE exponat_id = :id AND deleted_at IS NULL '
            . 'ORDER BY ist_titelbild DESC, sortierung, id'
        );
        $stmt->execute(['id' => $id]);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'originalname' => $row['originalname'],
            'mime_typ' => $row['mime_typ'],
            'beschriftung' => $row['beschriftung'],
            'urheber' => $row['urheber'],
            'aufnahmedatum' => $row['aufnahmedatum'],
            'ist_titelbild' => (bool) $row['ist_titelbild'],
            'datei_fehlt' => (bool) $row['datei_fehlt'],
        ], $stmt->fetchAll());
    }
}
