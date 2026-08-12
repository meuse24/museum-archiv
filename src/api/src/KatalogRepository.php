<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

final class UnbekannterKatalogException extends InvalidArgumentException
{
}

final class KatalogRepository extends MuseumRepository
{
    /** @var array<string, array{table: string, extra: string}> */
    private const FLACHE_KATALOGE = [
        'zuordnungen' => ['table' => 'katalog_zuordnung', 'extra' => ''],
        'standorte' => ['table' => 'katalog_standort', 'extra' => ''],
        'verwendungsgruppen' => ['table' => 'katalog_verwendungsgruppe', 'extra' => ''],
        'herkunftsarten' => ['table' => 'katalog_herkunftsart', 'extra' => ''],
        'zustaende' => ['table' => 'katalog_zustand', 'extra' => ''],
        'zustandsanmerkungen' => ['table' => 'katalog_zustandsanmerkung', 'extra' => ''],
        'schaetzer' => ['table' => 'katalog_schaetzer', 'extra' => ''],
        'verfuegbarkeiten' => ['table' => 'katalog_verfuegbarkeit', 'extra' => ''],
        'abzeichenarten' => ['table' => 'katalog_abzeichenart', 'extra' => ''],
        'abzeichenmaterialien' => ['table' => 'katalog_abzeichenmaterial', 'extra' => ''],
        'abzeichentraeger' => ['table' => 'katalog_abzeichentraeger', 'extra' => ''],
        'ausruestungsarten' => ['table' => 'katalog_ausruestungsart', 'extra' => ', hat_unterart'],
        'taschenarten' => ['table' => 'katalog_taschenart', 'extra' => ''],
        'waffenarten' => ['table' => 'katalog_waffenart', 'extra' => ''],
        'inventararten' => ['table' => 'katalog_inventarart', 'extra' => ''],
        'sachzuordnungen' => ['table' => 'katalog_sachzuordnung', 'extra' => ''],
        'dienststellen' => ['table' => 'katalog_dienststelle', 'extra' => ''],
        'darstellungen' => ['table' => 'katalog_darstellung', 'extra' => ''],
        'datentraegerarten' => ['table' => 'katalog_datentraegerart', 'extra' => ''],
    ];

    /** @return list<array<string, mixed>> */
    public function flach(string $name): array
    {
        $definition = self::FLACHE_KATALOGE[$name] ?? null;
        if ($definition === null) {
            throw new UnbekannterKatalogException('Unbekannter Katalog: ' . $name);
        }

        $sql = 'SELECT id, code, bezeichnung, sortierung' . $definition['extra']
            . ' FROM ' . $definition['table']
            . ' WHERE aktiv = 1 AND deleted_at IS NULL'
            . ' ORDER BY sortierung ASC, bezeichnung ASC';
        return $this->connection()->query($sql)->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function detailtypen(int $zuordnungId): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, code, bezeichnung, sortierung FROM katalog_detailtyp '
            . 'WHERE zuordnung_id = :parent_id AND aktiv = 1 AND deleted_at IS NULL '
            . 'ORDER BY sortierung ASC, bezeichnung ASC'
        );
        $stmt->execute(['parent_id' => $zuordnungId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function alleDetailtypen(): array
    {
        return $this->connection()->query(
            'SELECT id, code, bezeichnung, sortierung, aktiv AS active, zuordnung_id AS parent_id '
            . 'FROM katalog_detailtyp WHERE deleted_at IS NULL '
            . 'ORDER BY aktiv DESC, sortierung ASC, bezeichnung ASC'
        )->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function raeume(int $standortId): array
    {
        return $this->kinder('katalog_raum', 'standort_id', $standortId);
    }

    /** @return list<array<string, mixed>> */
    public function ablagen(int $raumId): array
    {
        return $this->kinder('katalog_ablage', 'raum_id', $raumId);
    }

    /** @return list<array<string, mixed>> */
    public function uniformarten(int $detailtypId): array
    {
        return $this->kinder('katalog_uniformart', 'detailtyp_id', $detailtypId);
    }

    /** @return list<array<string, mixed>> */
    private function kinder(string $tabelle, string $fremdschluessel, int $parentId): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, code, bezeichnung, sortierung FROM ' . $tabelle
            . ' WHERE ' . $fremdschluessel . ' = :parent_id'
            . ' AND aktiv = 1 AND deleted_at IS NULL'
            . ' ORDER BY sortierung ASC, bezeichnung ASC'
        );
        $stmt->execute(['parent_id' => $parentId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function dienstgrade(int $verwendungsgruppeId): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT d.id, d.code, d.bezeichnung, d.langtext, g.sortierung '
            . 'FROM katalog_dienstgrad_gruppe g '
            . 'JOIN katalog_dienstgrad d ON d.id = g.dienstgrad_id '
            . 'WHERE g.verwendungsgruppe_id = :parent_id '
            . 'AND d.aktiv = 1 AND d.deleted_at IS NULL '
            . 'ORDER BY g.sortierung ASC, d.bezeichnung ASC'
        );
        $stmt->execute(['parent_id' => $verwendungsgruppeId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function epochen(): array
    {
        $rows = $this->connection()->query(
            'SELECT id, parent_id, code, bezeichnung, sortierung '
            . 'FROM katalog_epoche WHERE aktiv = 1 AND deleted_at IS NULL '
            . 'ORDER BY sortierung ASC, bezeichnung ASC'
        )->fetchAll();

        $children = [];
        foreach ($rows as $row) {
            $parent = $row['parent_id'] === null ? 0 : (int) $row['parent_id'];
            $children[$parent][] = $row;
        }

        $build = function (int $parentId) use (&$build, $children): array {
            $result = [];
            foreach ($children[$parentId] ?? [] as $row) {
                $id = (int) $row['id'];
                $row['children'] = $build($id);
                $result[] = $row;
            }
            return $result;
        };
        return $build(0);
    }
}
