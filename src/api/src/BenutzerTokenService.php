<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';
require_once __DIR__ . '/BenutzerRepository.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/validation.php';

final class BenutzerTokenException extends RuntimeException
{
}

final class BenutzerTokenService extends MuseumRepository
{
    private const PURPOSES = ['initial_password', 'email_verification', 'password_reset'];
    private const TTL_SECONDS = [
        'initial_password' => 604800,
        'email_verification' => 86400,
        'password_reset' => 1800,
    ];

    public function ausstellen(int $benutzerId, string $zweck, bool $cooldownUmgehen = false): ?string
    {
        $this->assertPurpose($zweck);
        return $this->transaction(function (PDO $pdo) use ($benutzerId, $zweck, $cooldownUmgehen): ?string {
            $user = $pdo->prepare(
                'SELECT id FROM benutzer WHERE id = :id AND aktiv = 1 AND deleted_at IS NULL FOR UPDATE'
            );
            $user->execute(['id' => $benutzerId]);
            if ($user->fetchColumn() === false) {
                throw new BenutzerTokenException('token_invalid');
            }
            if (!$cooldownUmgehen) {
                $recent = $pdo->prepare(
                    'SELECT EXISTS(SELECT 1 FROM benutzer_token '
                    . 'WHERE benutzer_id = :id AND zweck = :purpose '
                    . 'AND created_at > UTC_TIMESTAMP() - INTERVAL 10 MINUTE)'
                );
                $recent->execute(['id' => $benutzerId, 'purpose' => $zweck]);
                if ((bool) $recent->fetchColumn()) {
                    return null;
                }
            }
            $pdo->prepare(
                'UPDATE benutzer_token SET used_at = UTC_TIMESTAMP() '
                . 'WHERE benutzer_id = :id AND zweck = :purpose AND used_at IS NULL'
            )->execute(['id' => $benutzerId, 'purpose' => $zweck]);

            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $hash = hash('sha256', $token, true);
            $expires = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('+' . self::TTL_SECONDS[$zweck] . ' seconds')
                ->format('Y-m-d H:i:s');
            $pdo->prepare(
                'INSERT INTO benutzer_token (benutzer_id, zweck, token_hash, expires_at, created_at) '
                . 'VALUES (:id, :purpose, :hash, :expires, UTC_TIMESTAMP())'
            )->execute(['id' => $benutzerId, 'purpose' => $zweck, 'hash' => $hash, 'expires' => $expires]);
            return $token;
        });
    }

    public function einloesen(string $token, string $zweck, ?string $neuesPasswort = null): void
    {
        $this->assertPurpose($zweck);
        if ($token === '') {
            throw new BenutzerTokenException('token_invalid');
        }
        if (in_array($zweck, ['initial_password', 'password_reset'], true)
            && museum_password_validation_error((string) $neuesPasswort, true) !== null) {
            throw new BenutzerTokenException('password_invalid');
        }
        $this->transaction(function (PDO $pdo) use ($token, $zweck, $neuesPasswort): void {
            $stmt = $pdo->prepare(
                'SELECT id, benutzer_id, token_hash FROM benutzer_token '
                . 'WHERE token_hash = :hash AND zweck = :purpose AND used_at IS NULL '
                . 'AND expires_at >= UTC_TIMESTAMP() FOR UPDATE'
            );
            $hash = hash('sha256', $token, true);
            $stmt->execute(['hash' => $hash, 'purpose' => $zweck]);
            $row = $stmt->fetch();
            if (!is_array($row) || !hash_equals((string) $row['token_hash'], $hash)) {
                throw new BenutzerTokenException('token_invalid');
            }
            $repository = new BenutzerRepository($pdo);
            $ok = match ($zweck) {
                'email_verification' => $repository->emailBestaetigen((int) $row['benutzer_id']),
                'initial_password' => $repository->passwortSetzen(
                    (int) $row['benutzer_id'], museum_auth_hash_password((string) $neuesPasswort), true
                ),
                'password_reset' => $repository->passwortSetzen(
                    (int) $row['benutzer_id'], museum_auth_hash_password((string) $neuesPasswort), false
                ),
                default => false,
            };
            if (!$ok) {
                throw new BenutzerTokenException('token_invalid');
            }
            $pdo->prepare('UPDATE benutzer_token SET used_at = UTC_TIMESTAMP() WHERE id = :id')
                ->execute(['id' => $row['id']]);
            if ($zweck === 'password_reset') {
                $pdo->prepare(
                    "UPDATE benutzer_token SET used_at = UTC_TIMESTAMP() WHERE benutzer_id = :user_id "
                    . "AND zweck = 'password_reset' AND used_at IS NULL"
                )->execute(['user_id' => $row['benutzer_id']]);
            }
        });
    }

    public function widerrufen(int $benutzerId): void
    {
        $stmt = $this->connection()->prepare(
            'UPDATE benutzer_token SET used_at = UTC_TIMESTAMP() '
            . 'WHERE benutzer_id = :id AND used_at IS NULL'
        );
        $stmt->execute(['id' => $benutzerId]);
    }

    public function aufraeumen(): int
    {
        return $this->connection()->exec(
            'DELETE FROM benutzer_token WHERE (used_at IS NOT NULL AND used_at < UTC_TIMESTAMP() - INTERVAL 7 DAY) '
            . 'OR expires_at < UTC_TIMESTAMP() - INTERVAL 7 DAY LIMIT 100'
        );
    }

    private function assertPurpose(string $zweck): void
    {
        if (!in_array($zweck, self::PURPOSES, true)) {
            throw new InvalidArgumentException('invalid_token_purpose');
        }
    }
}
