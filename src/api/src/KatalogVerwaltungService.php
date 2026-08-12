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
    /** @var array<string, array{table: string, parent: string|null}> */
    private const RESSOURCEN = [
        'zuordnungen' => ['table' => 'katalog_zuordnung', 'parent' => null],
        'epochen' => ['table' => 'katalog_epoche', 'parent' => 'parent_id'],
        'standorte' => ['table' => 'katalog_standort', 'parent' => null],
        'raeume' => ['table' => 'katalog_raum', 'parent' => 'standort_id'],
        'ablagen' => ['table' => 'katalog_ablage', 'parent' => 'raum_id'],
        'verfuegbarkeiten' => ['table' => 'katalog_verfuegbarkeit', 'parent' => null],
        'herkunftsarten' => ['table' => 'katalog_herkunftsart', 'parent' => null],
        'zustaende' => ['table' => 'katalog_zustand', 'parent' => null],
        'zustandsanmerkungen' => ['table' => 'katalog_zustandsanmerkung', 'parent' => null],
        'schaetzer' => ['table' => 'katalog_schaetzer', 'parent' => null],
        'verwendungsgruppen' => ['table' => 'katalog_verwendungsgruppe', 'parent' => null],
        'dienstgrade' => ['table' => 'katalog_dienstgrad', 'parent' => null],
        'abzeichenarten' => ['table' => 'katalog_abzeichenart', 'parent' => null],
        'abzeichenmaterialien' => ['table' => 'katalog_abzeichenmaterial', 'parent' => null],
        'uniformarten' => ['table' => 'katalog_uniformart', 'parent' => 'detailtyp_id'],
        'abzeichentraeger' => ['table' => 'katalog_abzeichentraeger', 'parent' => null],
        'ausruestungsarten' => ['table' => 'katalog_ausruestungsart', 'parent' => null],
        'taschenarten' => ['table' => 'katalog_taschenart', 'parent' => null],
        'waffenarten' => ['table' => 'katalog_waffenart', 'parent' => null],
        'inventararten' => ['table' => 'katalog_inventarart', 'parent' => null],
        'sachzuordnungen' => ['table' => 'katalog_sachzuordnung', 'parent' => null],
        'dienststellen' => ['table' => 'katalog_dienststelle', 'parent' => null],
        'darstellungen' => ['table' => 'katalog_darstellung', 'parent' => null],
        'datentraegerarten' => ['table' => 'katalog_datentraegerart', 'parent' => null],
    ];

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

        $stmt = $this->connection()->prepare(
            'UPDATE ' . $definition['table'] . ' SET ' . implode(', ', $set)
            . ' WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute($parameter);
        return $this->findenOderNull($definition['table'], $id);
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

    /** @return array{table: string, parent: string|null} */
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
