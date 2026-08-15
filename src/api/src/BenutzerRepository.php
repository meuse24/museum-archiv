<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

final class BenutzerDuplikatException extends RuntimeException
{
    public function __construct(string $value, public readonly string $field = 'username')
    {
        parent::__construct('Benutzerwert bereits vergeben: ' . $value);
    }
}

final class BenutzerRepository extends MuseumRepository
{
    private const ADMIN_COLUMNS = 'id, benutzername AS username, email, anzeigename AS display_name, '
        . 'rolle AS role, aktiv AS active, (email_verified_at IS NOT NULL) AS email_verified, '
        . '(passwort_hash IS NOT NULL) AS password_set, created_at, updated_at';

    /** @return list<array<string, mixed>> */
    public function alle(): array
    {
        $stmt = $this->connection()->query(
            'SELECT ' . self::ADMIN_COLUMNS . ' FROM benutzer '
            . 'WHERE deleted_at IS NULL ORDER BY benutzername ASC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function nachId(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT ' . self::ADMIN_COLUMNS . ' FROM benutzer '
            . 'WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function aktiverNachId(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT id, benutzername AS username, anzeigename AS display_name, rolle AS role, auth_version '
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
            . 'anzeigename AS display_name, rolle AS role, auth_version FROM benutzer '
            . 'WHERE benutzername = :username AND aktiv = 1 AND deleted_at IS NULL '
            . 'AND email_verified_at IS NOT NULL AND passwort_hash IS NOT NULL'
        );
        $stmt->execute(['username' => $benutzername]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function nachKennung(string $kennung): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT ' . self::ADMIN_COLUMNS . ' FROM benutzer '
            . 'WHERE (benutzername = :username_identifier OR email = :email_identifier) '
            . 'AND aktiv = 1 AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute(['username_identifier' => $kennung, 'email_identifier' => $kennung]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function anlegen(string $benutzername, string $email, ?string $anzeigename, string $rolle): int
    {
        return $this->transaction(function (PDO $pdo) use ($benutzername, $email, $anzeigename, $rolle): int {
            $vorhanden = $pdo->prepare(
                'SELECT id, deleted_at FROM benutzer WHERE benutzername = :username FOR UPDATE'
            );
            $vorhanden->execute(['username' => $benutzername]);
            $row = $vorhanden->fetch();

            if (is_array($row)) {
                if ($row['deleted_at'] === null) {
                    throw new BenutzerDuplikatException($benutzername, 'username');
                }
                $pdo->prepare(
                    'UPDATE benutzer SET passwort_hash = NULL, email = :email, email_verified_at = NULL, '
                    . 'auth_version = auth_version + 1, anzeigename = :display_name, rolle = :role, '
                    . 'aktiv = 1, deleted_at = NULL WHERE id = :id'
                )->execute([
                    'email' => $email,
                    'display_name' => $anzeigename,
                    'role' => $rolle,
                    'id' => $row['id'],
                ]);
                return (int) $row['id'];
            }

            $pdo->prepare(
                'INSERT INTO benutzer (benutzername, email, passwort_hash, anzeigename, rolle) '
                . 'VALUES (:username, :email, NULL, :display_name, :role)'
            )->execute([
                'username' => $benutzername,
                'email' => $email,
                'display_name' => $anzeigename,
                'role' => $rolle,
            ]);
            return (int) $pdo->lastInsertId();
        });
    }

    /** @param array{email?: string, display_name?: string|null, role?: string, active?: bool} $werte */
    public function aktualisieren(int $id, array $werte): bool
    {
        $spalten = [
            'display_name' => 'anzeigename',
            'role' => 'rolle',
            'active' => 'aktiv',
        ];
        $set = [];
        $parameter = ['id' => $id];
        foreach ($spalten as $schluessel => $spalte) {
            if (array_key_exists($schluessel, $werte)) {
                $set[] = $spalte . ' = :' . $schluessel;
                $parameter[$schluessel] = $schluessel === 'active' ? (int) $werte[$schluessel] : $werte[$schluessel];
            }
        }
        if (array_key_exists('active', $werte) && $werte['active'] === false) {
            $set[] = 'auth_version = auth_version + 1';
        }
        if (array_key_exists('email', $werte)) {
            $set[] = 'email = :email';
            $set[] = 'email_verified_at = NULL';
            $parameter['email'] = $werte['email'];
        }
        if ($set === []) {
            return false;
        }
        $stmt = $this->connection()->prepare(
            'UPDATE benutzer SET ' . implode(', ', $set) . ' WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute($parameter);
        return $stmt->rowCount() > 0 || $this->nachId($id) !== null;
    }

    public function softLoeschen(int $id): bool
    {
        $stmt = $this->connection()->prepare(
            "UPDATE benutzer SET aktiv = 0, passwort_hash = NULL, "
            . "email = CONCAT('geloescht+', id, '@invalid'), email_verified_at = NULL, "
            . 'auth_version = auth_version + 1, deleted_at = CURRENT_TIMESTAMP '
            . 'WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function passwortHash(int $id): ?string
    {
        $stmt = $this->connection()->prepare(
            'SELECT passwort_hash FROM benutzer WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) ? $hash : null;
    }

    public function passwortSetzen(int $id, string $hash, bool $verifyEmail = false): bool
    {
        $sql = 'UPDATE benutzer SET passwort_hash = :hash, auth_version = auth_version + 1';
        if ($verifyEmail) {
            $sql .= ', email_verified_at = CURRENT_TIMESTAMP';
        }
        $sql .= ' WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL';
        $stmt = $this->connection()->prepare($sql);
        $stmt->execute(['hash' => $hash, 'id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function emailBestaetigen(int $id): bool
    {
        $stmt = $this->connection()->prepare(
            'UPDATE benutzer SET email_verified_at = CURRENT_TIMESTAMP '
            . 'WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }
}
