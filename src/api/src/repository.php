<?php
declare(strict_types=1);

require_once __DIR__ . '/pdo.php';

abstract class MuseumRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    final protected function connection(): PDO
    {
        return $this->pdo;
    }

    /**
     * @template T
     * @param callable(PDO): T $operation
     * @return T
     */
    final protected function transaction(callable $operation): mixed
    {
        return museum_transaction($this->pdo, $operation);
    }
}
