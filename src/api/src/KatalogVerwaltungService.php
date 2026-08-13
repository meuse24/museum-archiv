<?php
declare(strict_types=1);

require_once __DIR__ . '/KatalogRepository.php';
require_once __DIR__ . '/validation.php';

final class KatalogBerechtigungException extends RuntimeException
{
}

final class KatalogValidierungException extends InvalidArgumentException
{
}

final class KatalogVerwaltungService extends MuseumRepository
{
    /** @var array<string, array{table: string, parent: string|null, parent_table: string|null}> */
    private const RESSOURCEN = [
        'zuordnungen' => ['table' => 'katalog_zuordnung', 'parent' => null, 'parent_table' => null],
        'epochen' => ['table' => 'katalog_epoche', 'parent' => 'parent_id', 'parent_table' => 'katalog_epoche'],
        'standorte' => ['table' => 'katalog_standort', 'parent' => null, 'parent_table' => null],
        'raeume' => ['table' => 'katalog_raum', 'parent' => 'standort_id', 'parent_table' => 'katalog_standort'],
        'ablagen' => ['table' => 'katalog_ablage', 'parent' => 'raum_id', 'parent_table' => 'katalog_raum'],
        'verfuegbarkeiten' => ['table' => 'katalog_verfuegbarkeit', 'parent' => null, 'parent_table' => null],
        'herkunftsarten' => ['table' => 'katalog_herkunftsart', 'parent' => null, 'parent_table' => null],
        'zustaende' => ['table' => 'katalog_zustand', 'parent' => null, 'parent_table' => null],
        'zustandsanmerkungen' => ['table' => 'katalog_zustandsanmerkung', 'parent' => null, 'parent_table' => null],
        'schaetzer' => ['table' => 'katalog_schaetzer', 'parent' => null, 'parent_table' => null],
        'verwendungsgruppen' => ['table' => 'katalog_verwendungsgruppe', 'parent' => null, 'parent_table' => null],
        'dienstgrade' => ['table' => 'katalog_dienstgrad', 'parent' => null, 'parent_table' => null],
        'abzeichenarten' => ['table' => 'katalog_abzeichenart', 'parent' => null, 'parent_table' => null],
        'abzeichenmaterialien' => ['table' => 'katalog_abzeichenmaterial', 'parent' => null, 'parent_table' => null],
        'uniformarten' => ['table' => 'katalog_uniformart', 'parent' => 'detailtyp_id', 'parent_table' => 'katalog_detailtyp'],
        'abzeichentraeger' => ['table' => 'katalog_abzeichentraeger', 'parent' => null, 'parent_table' => null],
        'ausruestungsarten' => ['table' => 'katalog_ausruestungsart', 'parent' => null, 'parent_table' => null],
        'taschenarten' => ['table' => 'katalog_taschenart', 'parent' => null, 'parent_table' => null],
        'waffenarten' => ['table' => 'katalog_waffenart', 'parent' => null, 'parent_table' => null],
        'inventararten' => ['table' => 'katalog_inventarart', 'parent' => null, 'parent_table' => null],
        'sachzuordnungen' => ['table' => 'katalog_sachzuordnung', 'parent' => null, 'parent_table' => null],
        'dienststellen' => ['table' => 'katalog_dienststelle', 'parent' => null, 'parent_table' => null],
        'darstellungen' => ['table' => 'katalog_darstellung', 'parent' => null, 'parent_table' => null],
        'datentraegerarten' => ['table' => 'katalog_datentraegerart', 'parent' => null, 'parent_table' => null],
    ];

    /** @return list<array<string, mixed>> */
    public function auflisten(string $rolle, string $ressource): array
    {
        $this->adminPruefen($rolle);
        $definition = $this->definition($ressource);
        $parentSelect = $definition['parent'] === null ? '' : ', ' . $definition['parent'] . ' AS parent_id';
        $stmt = $this->connection()->query(
            'SELECT id, code, bezeichnung, sortierung, aktiv AS active' . $parentSelect
            . ' FROM ' . $definition['table'] . ' WHERE deleted_at IS NULL'
            . ' ORDER BY aktiv DESC, sortierung ASC, bezeichnung ASC'
        );
        return $stmt->fetchAll();
    }

    /** @param array{code: string, bezeichnung: string, sortierung?: int, parent_id?: int|null} $daten */
    public function anlegen(string $rolle, string $ressource, array $daten): array
    {
        $this->adminPruefen($rolle);
        $definition = $this->definition($ressource);
        $code = $this->codePruefen($daten['code'] ?? '');
        $bezeichnung = $this->bezeichnungPruefen($daten['bezeichnung'] ?? '');
        $sortierung = $this->sortierungPruefen($daten['sortierung'] ?? 100);

        $spalten = ['code', 'bezeichnung', 'sortierung'];
        $werte = [':code', ':bezeichnung', ':sortierung'];
        $parameter = compact('code', 'bezeichnung', 'sortierung');

        if ($definition['parent'] !== null) {
            $parentId = $daten['parent_id'] ?? null;
            if ($ressource !== 'epochen' && (!is_int($parentId) || $parentId < 1)) {
                throw new KatalogValidierungException('parent_id ist erforderlich');
            }
            if ($parentId !== null && (!is_int($parentId) || $parentId < 1)) {
                throw new KatalogValidierungException('parent_id ist ungueltig');
            }
            $spalten[] = $definition['parent'];
            $werte[] = ':parent_id';
            $parameter['parent_id'] = $parentId;
        }

        return $this->transaction(function (PDO $pdo) use ($definition, $spalten, $werte, $parameter): array {
            if ($definition['parent_table'] !== null && ($parameter['parent_id'] ?? null) !== null) {
                $parent = $pdo->prepare(
                    'SELECT id FROM ' . $definition['parent_table']
                    . ' WHERE id = :parent_id AND aktiv = 1 AND deleted_at IS NULL FOR UPDATE'
                );
                $parent->execute(['parent_id' => $parameter['parent_id']]);
                if ($parent->fetchColumn() === false) {
                    throw new KatalogValidierungException('parent_id ist nicht aktiv oder existiert nicht');
                }
            }

            $stmt = $pdo->prepare(
                'INSERT INTO ' . $definition['table'] . ' (' . implode(', ', $spalten) . ') '
                . 'VALUES (' . implode(', ', $werte) . ')'
            );
            $stmt->execute($parameter);
            return $this->finden($definition['table'], (int) $pdo->lastInsertId());
        });
    }

    /** @param array{bezeichnung?: string, sortierung?: int, active?: bool} $daten */
    public function aktualisieren(string $rolle, string $ressource, int $id, array $daten): ?array
    {
        $this->adminPruefen($rolle);
        $definition = $this->definition($ressource);
        if ($id < 1) {
            throw new KatalogValidierungException('id ist ungueltig');
        }

        $set = [];
        $parameter = ['id' => $id];
        if (array_key_exists('bezeichnung', $daten)) {
            $set[] = 'bezeichnung = :bezeichnung';
            $parameter['bezeichnung'] = $this->bezeichnungPruefen($daten['bezeichnung']);
        }
        if (array_key_exists('sortierung', $daten)) {
            $set[] = 'sortierung = :sortierung';
            $parameter['sortierung'] = $this->sortierungPruefen($daten['sortierung']);
        }
        if (array_key_exists('active', $daten)) {
            if (!is_bool($daten['active'])) {
                throw new KatalogValidierungException('active ist ungueltig');
            }
            $set[] = 'aktiv = :active';
            $parameter['active'] = (int) $daten['active'];
        }
        if ($set === []) {
            throw new KatalogValidierungException('Keine Aenderung angegeben');
        }

        return $this->transaction(function (PDO $pdo) use ($definition, $daten, $set, $parameter, $id): ?array {
            if (($daten['active'] ?? false) === true && $definition['parent'] !== null) {
                $current = $pdo->prepare(
                    'SELECT ' . $definition['parent'] . ' AS parent_id FROM ' . $definition['table']
                    . ' WHERE id = :id AND deleted_at IS NULL FOR UPDATE'
                );
                $current->execute(['id' => $id]);
                $parentId = $current->fetchColumn();
                if ($parentId !== false && $parentId !== null) {
                    $parent = $pdo->prepare(
                        'SELECT id FROM ' . $definition['parent_table']
                        . ' WHERE id = :parent_id AND aktiv = 1 AND deleted_at IS NULL FOR UPDATE'
                    );
                    $parent->execute(['parent_id' => $parentId]);
                    if ($parent->fetchColumn() === false) {
                        throw new KatalogValidierungException('parent_id ist nicht aktiv oder existiert nicht');
                    }
                }
            }

            $stmt = $pdo->prepare(
                'UPDATE ' . $definition['table'] . ' SET ' . implode(', ', $set)
                . ' WHERE id = :id AND deleted_at IS NULL'
            );
            $stmt->execute($parameter);
            return $this->findenOderNull($definition['table'], $id);
        });
    }

    public function stilllegen(string $rolle, string $ressource, int $id): bool
    {
        $this->adminPruefen($rolle);
        $definition = $this->definition($ressource);
        $stmt = $this->connection()->prepare(
            'UPDATE ' . $definition['table'] . ' SET aktiv = 0 '
            . 'WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }

    /** @return array{table: string, parent: string|null, parent_table: string|null} */
    private function definition(string $ressource): array
    {
        return self::RESSOURCEN[$ressource]
            ?? throw new UnbekannterKatalogException('Nicht schreibbarer Katalog: ' . $ressource);
    }

    private function adminPruefen(string $rolle): void
    {
        if ($rolle !== 'admin') {
            throw new KatalogBerechtigungException('Katalogpflege erfordert die Rolle admin');
        }
    }

    private function codePruefen(mixed $code): string
    {
        $code = trim((string) $code);
        if (!preg_match('/^[a-z0-9][a-z0-9_]{1,59}$/', $code)) {
            throw new KatalogValidierungException('code ist ungueltig');
        }
        return $code;
    }

    private function bezeichnungPruefen(mixed $bezeichnung): string
    {
        $bezeichnung = trim((string) $bezeichnung);
        if ($bezeichnung === '' || museum_utf8_length($bezeichnung) > 150) {
            throw new KatalogValidierungException('bezeichnung ist ungueltig');
        }
        return $bezeichnung;
    }

    private function sortierungPruefen(mixed $sortierung): int
    {
        if (filter_var($sortierung, FILTER_VALIDATE_INT) === false) {
            throw new KatalogValidierungException('sortierung ist ungueltig');
        }
        $wert = (int) $sortierung;
        if ($wert < -32768 || $wert > 32767) {
            throw new KatalogValidierungException('sortierung ist ausserhalb des Wertebereichs');
        }
        return $wert;
    }

    /** @return array<string, mixed> */
    private function finden(string $tabelle, int $id): array
    {
        return $this->findenOderNull($tabelle, $id)
            ?? throw new RuntimeException('Katalogwert konnte nach dem Anlegen nicht gelesen werden');
    }

    /** @return array<string, mixed>|null */
    private function findenOderNull(string $tabelle, int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, code, bezeichnung, sortierung, aktiv AS active '
            . 'FROM ' . $tabelle . ' WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }
}
