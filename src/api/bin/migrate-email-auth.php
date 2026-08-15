<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/validation.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$migrationRoot = $root . '/database/v2/migrations';
$known = [
    '20260815_01_email_auth_expand',
    '20260815_02_email_auth_enforce',
];
$apply = null;
$backfillFile = null;
$mode = 'status';
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--plan') {
        $mode = 'plan';
    } elseif (str_starts_with($argument, '--apply=')) {
        $mode = 'apply';
        $apply = substr($argument, strlen('--apply='));
    } elseif (str_starts_with($argument, '--backfill=')) {
        $mode = 'backfill';
        $backfillFile = substr($argument, strlen('--backfill='));
    } elseif ($argument !== '--status') {
        fwrite(STDERR, "Unbekanntes Argument: {$argument}\n");
        exit(1);
    }
}

$config = museum_database_config();
$pdo = museum_create_pdo($config);
$tableExists = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'benutzer'"
)->fetchColumn() === 1;
if (!$tableExists) {
    fwrite(STDERR, "Tabelle benutzer fehlt; Migration verweigert.\n");
    exit(1);
}

$columnExists = static function (PDO $pdo, string $column): bool {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns '
        . 'WHERE table_schema = DATABASE() AND table_name = :table AND column_name = :column'
    );
    $stmt->execute(['table' => 'benutzer', 'column' => $column]);
    return (int) $stmt->fetchColumn() === 1;
};

$summary = static function (PDO $pdo, bool $hasEmail): array {
    $users = (int) $pdo->query('SELECT COUNT(*) FROM benutzer')->fetchColumn();
    if (!$hasEmail) {
        return ['users' => $users, 'missing_email' => $users, 'duplicate_email' => 0];
    }
    return [
        'users' => $users,
        'missing_email' => (int) $pdo->query("SELECT COUNT(*) FROM benutzer WHERE email IS NULL OR TRIM(email) = ''")->fetchColumn(),
        'duplicate_email' => (int) $pdo->query(
            "SELECT COUNT(*) FROM (SELECT LOWER(email) FROM benutzer WHERE email IS NOT NULL "
            . "GROUP BY LOWER(email) HAVING COUNT(*) > 1) d"
        )->fetchColumn(),
    ];
};

if ($mode === 'backfill') {
    if (!$columnExists($pdo, 'email')) {
        fwrite(STDERR, "Zuerst Expansion-Migration ausfuehren.\n");
        exit(1);
    }
    if ($backfillFile === null || !is_file($backfillFile)) {
        fwrite(STDERR, "--backfill erwartet eine lesbare JSON-Datei.\n");
        exit(1);
    }
    $payload = json_decode((string) file_get_contents($backfillFile), true);
    $username = is_array($payload) ? trim((string) ($payload['username'] ?? '')) : '';
    $email = is_array($payload) ? museum_normalize_email((string) ($payload['email'] ?? '')) : '';
    if ($username !== 'admin' || museum_email_validation_error($email, true) !== null) {
        fwrite(STDERR, "Backfill-Datei muss genau username=admin und eine gueltige E-Mail enthalten.\n");
        exit(1);
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM benutzer')->fetchColumn();
    if ($count !== 1) {
        fwrite(STDERR, "Backfill erwartet exakt einen Bestandsbenutzer; gefunden: {$count}.\n");
        exit(1);
    }
    $stmt = $pdo->prepare(
        'UPDATE benutzer SET email = :email, email_verified_at = CURRENT_TIMESTAMP '
        . "WHERE benutzername = 'admin' AND deleted_at IS NULL"
    );
    $stmt->execute(['email' => $email]);
    if ($stmt->rowCount() !== 1) {
        fwrite(STDERR, "Admin-Backfill hat nicht genau eine Zeile aktualisiert.\n");
        exit(1);
    }
    fwrite(STDOUT, json_encode(['status' => 'ok', 'database' => $config['name'], 'updated_users' => 1]) . PHP_EOL);
    exit(0);
}

if ($mode === 'apply') {
    if ($apply === null || !in_array($apply, $known, true)) {
        fwrite(STDERR, "Unbekannte oder fehlende Migration.\n");
        exit(1);
    }
    $journalExists = (int) $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() "
        . "AND table_name = 'schema_migration'"
    )->fetchColumn() === 1;
    if ($journalExists) {
        $already = $pdo->prepare('SELECT COUNT(*) FROM schema_migration WHERE migration = :migration');
        $already->execute(['migration' => $apply]);
        if ((int) $already->fetchColumn() === 1) {
            fwrite(STDOUT, json_encode([
                'status' => 'ok',
                'database' => $config['name'],
                'migration' => $apply,
                'skipped' => true,
                'summary' => $summary($pdo, $columnExists($pdo, 'email')),
            ]) . PHP_EOL);
            exit(0);
        }
    }
    if ($apply === '20260815_02_email_auth_enforce') {
        $check = $summary($pdo, $columnExists($pdo, 'email'));
        if ($check['missing_email'] !== 0 || $check['duplicate_email'] !== 0) {
            fwrite(STDERR, 'Enforcement verweigert: ' . json_encode($check) . PHP_EOL);
            exit(1);
        }
    }
    $file = $migrationRoot . '/' . $apply . '.sql';
    if (!is_file($file)) {
        fwrite(STDERR, "Migrationsdatei fehlt.\n");
        exit(1);
    }
    $pdo->exec((string) file_get_contents($file));
    fwrite(STDOUT, json_encode([
        'status' => 'ok',
        'database' => $config['name'],
        'migration' => $apply,
        'summary' => $summary($pdo, $columnExists($pdo, 'email')),
    ]) . PHP_EOL);
    exit(0);
}

$journalExists = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() "
    . "AND table_name = 'schema_migration'"
)->fetchColumn() === 1;
$appliedMigrations = [];
if ($journalExists) {
    $placeholders = implode(',', array_fill(0, count($known), '?'));
    $stmt = $pdo->prepare("SELECT migration FROM schema_migration WHERE migration IN ({$placeholders})");
    $stmt->execute($known);
    $appliedMigrations = $stmt->fetchAll(PDO::FETCH_COLUMN);
}
$columns = [];
$columnStatement = $pdo->query(
    "SELECT column_name, column_type, is_nullable, column_default FROM information_schema.columns "
    . "WHERE table_schema = DATABASE() AND table_name = 'benutzer'"
);
foreach ($columnStatement->fetchAll() as $column) {
    $columns[(string) $column['column_name']] = $column;
}
$tokenTableExists = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() "
    . "AND table_name = 'benutzer_token' AND table_type = 'BASE TABLE'"
)->fetchColumn() === 1;
$uniqueEmailIndexExists = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() "
    . "AND table_name = 'benutzer' AND index_name = 'uq_benutzer_email' "
    . "AND column_name = 'email' AND non_unique = 0"
)->fetchColumn() === 1;
$databaseSummary = $summary($pdo, isset($columns['email']));
$schemaChecks = [
    'email_varchar_254_not_null' => isset($columns['email'])
        && strtolower((string) $columns['email']['column_type']) === 'varchar(254)'
        && (string) $columns['email']['is_nullable'] === 'NO',
    'email_verified_at_present' => isset($columns['email_verified_at']),
    'auth_version_present' => isset($columns['auth_version'])
        && (string) $columns['auth_version']['is_nullable'] === 'NO',
    'password_hash_nullable' => isset($columns['passwort_hash'])
        && (string) $columns['passwort_hash']['is_nullable'] === 'YES',
    'unique_email_index' => $uniqueEmailIndexExists,
    'benutzer_token_table' => $tokenTableExists,
    'migration_journal_complete' => array_diff($known, $appliedMigrations) === [],
    'all_users_have_unique_email' => $databaseSummary['missing_email'] === 0
        && $databaseSummary['duplicate_email'] === 0,
];
$schemaReady = !in_array(false, $schemaChecks, true);
$output = [
    'status' => $schemaReady ? 'ok' : 'incomplete',
    'mode' => $mode,
    'target' => [
        'host' => (string) $config['host'],
        'port' => (int) $config['port'],
        'database' => (string) $config['name'],
    ],
    'database' => $config['name'],
    'available_migrations' => $known,
    'applied_migrations' => $appliedMigrations,
    'schema_ready' => $schemaReady,
    'schema_checks' => $schemaChecks,
    'summary' => $databaseSummary,
];
if ($mode === 'plan') {
    $output['planned_changes'] = [
        [
            'migration' => '20260815_01_email_auth_expand',
            'applied' => in_array('20260815_01_email_auth_expand', $appliedMigrations, true),
            'changes' => ['benutzer.email/email_verified_at/auth_version', 'nullable password hash', 'benutzer_token', 'schema_migration'],
        ],
        [
            'step' => 'admin_backfill',
            'required' => $summary($pdo, $columnExists($pdo, 'email'))['missing_email'] > 0,
            'changes' => ['set verified admin email from protected JSON file'],
        ],
        [
            'migration' => '20260815_02_email_auth_enforce',
            'applied' => in_array('20260815_02_email_auth_enforce', $appliedMigrations, true),
            'changes' => ['email NOT NULL', 'unique email index'],
        ],
    ];
}
fwrite(STDOUT, json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
if ($mode === 'status' && !$schemaReady) {
    exit(2);
}
