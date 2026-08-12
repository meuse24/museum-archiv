<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

final class BenutzerRepository extends MuseumRepository
{
    /** @return list<array<string, mixed>> */
    public function alle(): array
    {
        $stmt = $this->connection()->query(
            'SELECT id, benutzername AS username, anzeigename AS display_name, '
            . 'rolle AS role, aktiv AS active, created_at, updated_at '
            . 'FROM benutzer WHERE deleted_at IS NULL ORDER BY benutzername ASC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function nachId(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, benutzername AS username, anzeigename AS display_name, '
            . 'rolle AS role, aktiv AS active, created_at, updated_at '
            . 'FROM benutzer WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function aktiverNachId(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, benutzername AS username, anzeigename AS display_name, rolle AS role '
            . 'FROM benutzer WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function anmeldedaten(string $benutzername): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, benutzername AS username, passwort_hash AS password_hash, '
            . 'anzeigename AS display_name, rolle AS role '
            . 'FROM benutzer '
            . 'WHERE benutzername = :username AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['username' => $benutzername]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function anlegen(
        string $benutzername,
        string $passwortHash,
        ?string $anzeigename,
        string $rolle
    ): int {
        $stmt = $this->connection()->prepare(
            'INSERT INTO benutzer (benutzername, passwort_hash, anzeigename, rolle) '
            . 'VALUES (:username, :password_hash, :display_name, :role)'
        );
        $stmt->execute([
            'username' => $benutzername,
            'password_hash' => $passwortHash,
            'display_name' => $anzeigename,
            'role' => $rolle,
        ]);
        return (int) $this->connection()->lastInsertId();
    }

    /** @param array{display_name?: string|null, role?: string, active?: bool, password_hash?: string} $werte */
    public function aktualisieren(int $id, array $werte): bool
    {
        $spalten = [
            'display_name' => 'anzeigename',
            'role' => 'rolle',
            'active' => 'aktiv',
            'password_hash' => 'passwort_hash',
        ];
        $set = [];
        $parameter = ['id' => $id];
        foreach ($spalten as $schluessel => $spalte) {
            if (array_key_exists($schluessel, $werte)) {
                $set[] = $spalte . ' = :' . $schluessel;
                $parameter[$schluessel] = $schluessel === 'active'
                    ? (int) $werte[$schluessel]
                    : $werte[$schluessel];
            }
        }
        if ($set === []) {
            return false;
        }

        $stmt = $this->connection()->prepare(
            'UPDATE benutzer SET ' . implode(', ', $set) . ' '
            . 'WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute($parameter);
        return $stmt->rowCount() > 0 || $this->nachId($id) !== null;
    }

    public function softLoeschen(int $id): bool
    {
        $stmt = $this->connection()->prepare(
            'UPDATE benutzer SET aktiv = 0, deleted_at = CURRENT_TIMESTAMP '
            . 'WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function passwortHash(int $id): ?string
    {
        $stmt = $this->connection()->prepare(
            'SELECT passwort_hash FROM benutzer '
            . 'WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }
}
