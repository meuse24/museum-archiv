<?php
declare(strict_types=1);

require_once __DIR__ . '/KatalogVerwaltungService.php';

final class KatalogZusammenfuehrenService extends MuseumRepository
{
    /**
     * scalar: einfache Fremdschluessel, junction: m:n-Tabellen mit potenziellen Dubletten.
     * @var array<string, array{table: string, parent: string|null, scalar: list<array{0: string, 1: string}>, junction: list<array{table: string, foreign: string, other: list<string>, extra: list<string>}>}>
     */
    private const REFERENZEN = [
        'zuordnungen' => ['table' => 'katalog_zuordnung', 'parent' => null, 'scalar' => [['katalog_detailtyp', 'zuordnung_id'], ['exponat', 'zuordnung_id']], 'junction' => []],
        'epochen' => ['table' => 'katalog_epoche', 'parent' => 'parent_id', 'scalar' => [['katalog_epoche', 'parent_id']], 'junction' => [['table' => 'exponat_epoche', 'foreign' => 'epoche_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'standorte' => ['table' => 'katalog_standort', 'parent' => null, 'scalar' => [['katalog_raum', 'standort_id'], ['exponat', 'standort_id']], 'junction' => []],
        'raeume' => ['table' => 'katalog_raum', 'parent' => 'standort_id', 'scalar' => [['katalog_ablage', 'raum_id'], ['exponat', 'raum_id']], 'junction' => []],
        'ablagen' => ['table' => 'katalog_ablage', 'parent' => 'raum_id', 'scalar' => [['exponat', 'ablage_id']], 'junction' => []],
        'verfuegbarkeiten' => ['table' => 'katalog_verfuegbarkeit', 'parent' => null, 'scalar' => [['exponat', 'verfuegbarkeit_id']], 'junction' => []],
        'herkunftsarten' => ['table' => 'katalog_herkunftsart', 'parent' => null, 'scalar' => [['exponat', 'herkunftsart_id']], 'junction' => []],
        'zustaende' => ['table' => 'katalog_zustand', 'parent' => null, 'scalar' => [['exponat', 'zustand_id']], 'junction' => []],
        'zustandsanmerkungen' => ['table' => 'katalog_zustandsanmerkung', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_zustandsanmerkung', 'foreign' => 'zustandsanmerkung_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'schaetzer' => ['table' => 'katalog_schaetzer', 'parent' => null, 'scalar' => [['exponat_wert_historie', 'schaetzer_id']], 'junction' => []],
        'verwendungsgruppen' => ['table' => 'katalog_verwendungsgruppe', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'katalog_dienstgrad_gruppe', 'foreign' => 'verwendungsgruppe_id', 'other' => ['dienstgrad_id'], 'extra' => ['sortierung']], ['table' => 'exponat_verwendungsgruppe', 'foreign' => 'verwendungsgruppe_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'dienstgrade' => ['table' => 'katalog_dienstgrad', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'katalog_dienstgrad_gruppe', 'foreign' => 'dienstgrad_id', 'other' => ['verwendungsgruppe_id'], 'extra' => ['sortierung']], ['table' => 'exponat_dienstgrad', 'foreign' => 'dienstgrad_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'abzeichenarten' => ['table' => 'katalog_abzeichenart', 'parent' => null, 'scalar' => [['exponat_abzeichen', 'abzeichenart_id']], 'junction' => []],
        'abzeichenmaterialien' => ['table' => 'katalog_abzeichenmaterial', 'parent' => null, 'scalar' => [['exponat_abzeichen', 'material_id']], 'junction' => []],
        'uniformarten' => ['table' => 'katalog_uniformart', 'parent' => 'detailtyp_id', 'scalar' => [['exponat_uniform', 'uniformart_id']], 'junction' => []],
        'abzeichentraeger' => ['table' => 'katalog_abzeichentraeger', 'parent' => null, 'scalar' => [['exponat_dienstgradabzeichen', 'traeger_id']], 'junction' => []],
        'ausruestungsarten' => ['table' => 'katalog_ausruestungsart', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_ausruestungsart', 'foreign' => 'ausruestungsart_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'taschenarten' => ['table' => 'katalog_taschenart', 'parent' => null, 'scalar' => [['exponat_ausruestung', 'taschenart_id']], 'junction' => []],
        'waffenarten' => ['table' => 'katalog_waffenart', 'parent' => null, 'scalar' => [['exponat_bewaffnung', 'waffenart_id']], 'junction' => []],
        'inventararten' => ['table' => 'katalog_inventarart', 'parent' => null, 'scalar' => [['exponat_inventar', 'inventarart_id']], 'junction' => []],
        'sachzuordnungen' => ['table' => 'katalog_sachzuordnung', 'parent' => null, 'scalar' => [['exponat_druckwerk', 'sachzuordnung_id']], 'junction' => []],
        'dienststellen' => ['table' => 'katalog_dienststelle', 'parent' => null, 'scalar' => [['exponat_chronik', 'dienststelle_id']], 'junction' => []],
        'darstellungen' => ['table' => 'katalog_darstellung', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_darstellung', 'foreign' => 'darstellung_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'datentraegerarten' => ['table' => 'katalog_datentraegerart', 'parent' => null, 'scalar' => [['exponat_datentraeger', 'datentraegerart_id']], 'junction' => []],
    ];

    /** @return array{source_id: int, target_id: int, references_moved: int} */
    public function zusammenfuehren(string $rolle, string $ressource, int $sourceId, int $targetId): array
    {
        if ($rolle !== 'admin') {
            throw new KatalogBerechtigungException('Zusammenfuehren erfordert die Rolle admin');
        }
        if ($sourceId < 1 || $targetId < 1 || $sourceId === $targetId) {
            throw new KatalogValidierungException('Quell- und Zielwert sind ungueltig');
        }
        $definition = self::REFERENZEN[$ressource]
            ?? throw new UnbekannterKatalogException('Nicht zusammenfuehrbarer Katalog: ' . $ressource);

        return $this->transaction(function (PDO $pdo) use ($definition, $sourceId, $targetId): array {
            $parentSelect = $definition['parent'] === null ? '' : ', ' . $definition['parent'] . ' AS parent_id';
            $stmt = $pdo->prepare(
                'SELECT id, aktiv' . $parentSelect . ' FROM ' . $definition['table']
                . ' WHERE id IN (:source_id, :target_id) AND deleted_at IS NULL FOR UPDATE'
            );
            $stmt->execute(['source_id' => $sourceId, 'target_id' => $targetId]);
            $rows = [];
            foreach ($stmt->fetchAll() as $row) {
                $rows[(int) $row['id']] = $row;
            }
            if (!isset($rows[$sourceId], $rows[$targetId])) {
                throw new KatalogValidierungException('Quell- oder Zielwert wurde nicht gefunden');
            }
            if ((int) $rows[$sourceId]['aktiv'] !== 1 || (int) $rows[$targetId]['aktiv'] !== 1) {
                throw new KatalogValidierungException('Quell- und Zielwert muessen aktiv sein');
            }
            if ($definition['parent'] !== null
                && $rows[$sourceId]['parent_id'] !== $rows[$targetId]['parent_id']) {
                throw new KatalogValidierungException('Hierarchische Werte muessen denselben Elternwert haben');
            }

            $moved = 0;
            foreach ($definition['scalar'] as [$table, $column]) {
                $update = $pdo->prepare(
                    'UPDATE ' . $table . ' SET ' . $column . ' = :target_id WHERE ' . $column . ' = :source_id'
                );
                $update->execute(['target_id' => $targetId, 'source_id' => $sourceId]);
                $moved += $update->rowCount();
            }
            foreach ($definition['junction'] as $junction) {
                $columns = array_merge($junction['other'], [$junction['foreign']], $junction['extra']);
                $select = array_merge($junction['other'], [':target_id'], $junction['extra']);
                $insert = $pdo->prepare(
                    'INSERT IGNORE INTO ' . $junction['table'] . ' (' . implode(', ', $columns) . ') '
                    . 'SELECT ' . implode(', ', $select) . ' FROM ' . $junction['table']
                    . ' WHERE ' . $junction['foreign'] . ' = :source_id'
                );
                $insert->execute(['target_id' => $targetId, 'source_id' => $sourceId]);

                $delete = $pdo->prepare(
                    'DELETE FROM ' . $junction['table'] . ' WHERE ' . $junction['foreign'] . ' = :source_id'
                );
                $delete->execute(['source_id' => $sourceId]);
                $moved += $delete->rowCount();
            }

            $deactivate = $pdo->prepare(
                'UPDATE ' . $definition['table'] . ' SET aktiv = 0 WHERE id = :source_id'
            );
            $deactivate->execute(['source_id' => $sourceId]);

            return ['source_id' => $sourceId, 'target_id' => $targetId, 'references_moved' => $moved];
        });
    }
}
