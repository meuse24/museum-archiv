<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/pdo.php';
require_once __DIR__ . '/../../src/repository.php';

final class DatabaseProbeRepository extends MuseumRepository
{
    public function catalogCount(): int
    {
        $stmt = $this->connection()->query('SELECT COUNT(*) FROM katalog_detailtyp');
        return (int) $stmt->fetchColumn();
    }

    public function insertAndRollback(int $aktenzahl): void
    {
        try {
            $this->transaction(function (PDO $pdo) use ($aktenzahl): void {
                $stmt = $pdo->prepare(
                    'INSERT INTO aktenplan (aktenzahl, titel, bemerkung) '
                    . 'VALUES (:aktenzahl, :titel, :bemerkung)'
                );
                $stmt->execute([
                    'aktenzahl' => $aktenzahl,
                    'titel' => 'A2 Integrationstest',
                    'bemerkung' => 'Wird durch den Test zurueckgerollt',
                ]);

                if (!$this->exists($aktenzahl)) {
                    throw new RuntimeException('Inserted row is not visible inside the transaction');
                }

                throw new DatabaseRollbackProbe();
            });
        } catch (DatabaseRollbackProbe) {
            // Erwarteter Abbruch: museum_transaction() muss zurueckrollen.
        }
    }

    public function exists(int $aktenzahl): bool
    {
        $stmt = $this->connection()->prepare(
            'SELECT 1 FROM aktenplan WHERE aktenzahl = :aktenzahl'
        );
        $stmt->execute(['aktenzahl' => $aktenzahl]);
        return $stmt->fetchColumn() !== false;
    }
}

final class DatabaseRollbackProbe extends RuntimeException
{
}

function assertIntegration(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = museum_database_config();
assertIntegration(
    $config['name'] === 'museum_test',
    'Integration test refused database ' . $config['name'] . '; expected museum_test'
);

$pdo = museum_create_pdo($config);
$repository = new DatabaseProbeRepository($pdo);
$probeAktenzahl = random_int(900000000, 999999999);

assertIntegration($repository->catalogCount() === 18, 'Expected 18 detail types');
assertIntegration(!$repository->exists($probeAktenzahl), 'Probe row already exists');
$repository->insertAndRollback($probeAktenzahl);
assertIntegration(!$pdo->inTransaction(), 'Transaction remained open after rollback');
assertIntegration(!$repository->exists($probeAktenzahl), 'Rollback left probe data behind');

fwrite(STDOUT, "Database integration OK: read, write and rollback against museum_test\n");
