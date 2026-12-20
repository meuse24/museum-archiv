<?php
declare(strict_types=1);

require_once __DIR__ . '/KatalogVerwaltungService.php';

require_once __DIR__ . '/KatalogReferenzen.php';

final class KatalogZusammenfuehrenService extends MuseumRepository
{
    /** @return array{source_id: int, target_id: int, references_moved: int} */
    public function zusammenfuehren(string $rolle, string $ressource, int $sourceId, int $targetId): array
    {
        if ($rolle !== 'admin') {
            throw new KatalogBerechtigungException('Zusammenfuehren erfordert die Rolle admin');
        }
        if ($sourceId < 1 || $targetId < 1 || $sourceId === $targetId) {
            throw new KatalogValidierungException('Quell- und Zielwert sind ungueltig');
        }
        $definition = KatalogReferenzen::DEFINITIONEN[$ressource]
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

            // Vor dem Umhaengen auch Detail- und Mehrfachreferenzen erfassen.
            $referenzen = $definition['scalar'];
            foreach ($definition['junction'] as $junction) {
                $referenzen[] = [$junction['table'], $junction['foreign']];
            }
            foreach ($referenzen as [$table, $column]) {
                if ($table === 'exponat') {
                    $sql = "UPDATE exponat SET version = version + 1 WHERE $column = ?";
                } elseif (str_starts_with($table, 'exponat_')) {
                    $sql = "UPDATE exponat e JOIN $table r ON r.exponat_id = e.id "
                        . "SET e.version = e.version + 1 WHERE r.$column = ?";
                } else {
                    continue;
                }
                $pdo->prepare($sql)->execute([$sourceId]);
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
