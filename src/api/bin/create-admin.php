<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/pdo.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/validation.php';

// Wartungsskript: ausschliesslich ueber die Kommandozeile. Im Deployment
// liegt api/bin/ unterhalb des Webverzeichnisses - ohne diese Sperre liesse
// sich das Skript per URL ausloesen. STDERR gibt es im Webkontext nicht,
// deshalb hier dieselbe stille 404 wie in den anderen Wartungsskripten.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// --konfiguration=<Datei> liest die Angaben aus einer Datei nach dem Muster von
// config/admin.remote.example.php, sonst gelten die Umgebungsvariablen.
$konfiguration = [];
foreach ($argv as $argument) {
    if (!str_starts_with($argument, '--konfiguration=')) { continue; }
    $datei = substr($argument, strlen('--konfiguration='));
    $konfiguration = is_file($datei) ? require $datei : null;
    if (!is_array($konfiguration)) {
        fwrite(STDERR, "Die Datei mit dem Admin-Konto fehlt oder ist ungueltig.\n");
        exit(1);
    }
}
$angabe = static fn (string $schluessel, string $vorgabe = ''): string => (string) ($konfiguration === []
    ? (getenv('MUSEUM_ADMIN_' . strtoupper($schluessel)) ?: $vorgabe)
    : ($konfiguration[$schluessel] ?? $vorgabe));

$username = trim($angabe('username', 'admin'));
$displayName = trim($angabe('display_name', 'Administrator'));
$password = $angabe('password');
$email = museum_normalize_email($angabe('email'));

if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    fwrite(STDERR, "MUSEUM_ADMIN_USERNAME ist ungueltig.\n");
    exit(1);
}
if (museum_utf8_length($displayName) > 120) {
    fwrite(STDERR, "MUSEUM_ADMIN_DISPLAY_NAME ist zu lang.\n");
    exit(1);
}
if (museum_password_validation_error($password, true) !== null) {
    fwrite(STDERR, "MUSEUM_ADMIN_PASSWORD muss mindestens 8 Zeichen sowie Buchstaben und Zahlen enthalten.\n");
    exit(1);
}
if (museum_email_validation_error($email, true) !== null) {
    fwrite(STDERR, "MUSEUM_ADMIN_EMAIL muss eine gueltige E-Mail-Adresse enthalten.\n");
    exit(1);
}

// --pruefen kontrolliert nur die Angaben, ohne Datenbankverbindung.
if (in_array('--pruefen', $argv, true)) { exit(0); }

$hash = museum_auth_hash_password($password);

// --sql gibt nur die Anweisung aus, ohne Datenbankverbindung. Fuer Webspace
// ohne SSH-Zugang: lokal ausfuehren und die Ausgabe in phpMyAdmin einfuegen.
// Das Passwort verlaesst dabei nie den eigenen Rechner - uebertragen wird
// ausschliesslich der Hash.
if (in_array('--sql', $argv, true)) {
    fwrite(STDOUT, sprintf(
        "INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle, aktiv, deleted_at)\n"
        . "VALUES ('%s', '%s', '%s', CURRENT_TIMESTAMP, '%s', 'admin', 1, NULL)\n"
        . "ON DUPLICATE KEY UPDATE passwort_hash = VALUES(passwort_hash),\n"
        . "  email = VALUES(email), email_verified_at = CURRENT_TIMESTAMP, auth_version = auth_version + 1,\n"
        . "  anzeigename = VALUES(anzeigename), rolle = 'admin', aktiv = 1, deleted_at = NULL;\n",
        addslashes($username),
        addslashes($hash),
        addslashes($email),
        addslashes($displayName)
    ));
    exit(0);
}

$config = museum_database_config();
$pdo = museum_create_pdo($config);

// Frueher wurde auf den Datenbanknamen museum_v2 geprueft. Das war beim
// Provider unbrauchbar, wo die Datenbank anders heisst. Geprueft wird jetzt
// das Schema selbst: nur eine v2-Datenbank hat benutzer UND katalog_detailtyp.
$vorhandeneTabellen = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() "
    . "AND table_name IN ('benutzer', 'katalog_detailtyp')"
)->fetchColumn();
if ($vorhandeneTabellen !== 2) {
    fwrite(STDERR, 'Admin-Bootstrap verweigert die Datenbank ' . $config['name']
        . ": dort fehlt das v2-Schema (erwartet werden die Tabellen benutzer und katalog_detailtyp).\n");
    exit(1);
}
$sql =
    'INSERT INTO benutzer (benutzername, passwort_hash, email, email_verified_at, anzeigename, rolle, aktiv, deleted_at) '
    . "VALUES (:username, :password_hash, :email, CURRENT_TIMESTAMP, :display_name, 'admin', 1, NULL) ";
if (in_array('--nur-neu', $argv, true)) {
    if ($pdo->query('SELECT 1 FROM benutzer LIMIT 1')->fetchColumn() !== false) {
        fwrite(STDERR, "Die Tabelle benutzer enthaelt bereits Daten. Kein Konto geaendert.\n");
        exit(1);
    }
} else {
    $sql .= "ON DUPLICATE KEY UPDATE passwort_hash = VALUES(passwort_hash), email = VALUES(email), "
    . "email_verified_at = CURRENT_TIMESTAMP, auth_version = auth_version + 1, "
    . "anzeigename = VALUES(anzeigename), rolle = 'admin', aktiv = 1, deleted_at = NULL";
}
$stmt = $pdo->prepare($sql);
$stmt->execute([
    'username' => $username,
    'password_hash' => $hash,
    'email' => $email,
    'display_name' => $displayName === '' ? null : $displayName,
]);

fwrite(STDOUT, 'Admin-Konto bereit: ' . $username . "\n");
