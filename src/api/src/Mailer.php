<?php
declare(strict_types=1);

interface MuseumMailer
{
    public function senden(string $empfaenger, string $betreff, string $text, string $html): void;
}

final class NullMuseumMailer implements MuseumMailer
{
    public function senden(string $empfaenger, string $betreff, string $text, string $html): void
    {
        // Ausschliesslich fuer automatisierte Tests; keine Nachricht verlaesst den Prozess.
    }
}

final class SmtpMuseumMailer implements MuseumMailer
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config)
    {
    }

    public function senden(string $empfaenger, string $betreff, string $text, string $html): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('mail_dependency_missing');
        }
        require_once $autoload;
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $this->config['host'];
        $mail->Port = (int) $this->config['port'];
        $mail->SMTPAuth = true;
        $mail->Username = (string) $this->config['username'];
        $mail->Password = (string) $this->config['password'];
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Timeout = (int) ($this->config['timeout'] ?? 15);
        $mail->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
        $mail->setFrom((string) $this->config['from_email'], (string) ($this->config['from_name'] ?? 'Museum-Archiv'));
        $mail->addAddress($empfaenger);
        $mail->Subject = $betreff;
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->isHTML(true);
        $mail->send();
    }
}

/** @return array<string, mixed> */
function museum_mail_config(): array
{
    $root = dirname(__DIR__, 2);
    $file = $root . '/config/mail.remote.php';
    if (!is_file($file)) {
        throw new RuntimeException('mail_configuration_missing');
    }
    $config = require $file;
    if (!is_array($config)) {
        throw new RuntimeException('mail_configuration_invalid');
    }
    foreach (['host', 'port', 'username', 'password', 'from_email', 'app_url'] as $key) {
        if (!isset($config[$key]) || trim((string) $config[$key]) === '') {
            throw new RuntimeException('mail_configuration_invalid');
        }
    }
    if (strtolower((string) ($config['encryption'] ?? '')) !== 'starttls') {
        throw new RuntimeException('mail_encryption_invalid');
    }
    return $config;
}

function museum_mailer(): MuseumMailer
{
    if (strtolower(trim((string) (getenv('MUSEUM_MAIL_TRANSPORT') ?: ''))) === 'null') {
        return new NullMuseumMailer();
    }
    return new SmtpMuseumMailer(museum_mail_config());
}

function museum_token_url(string $zweck, string $token, ?string $benutzername = null): string
{
    $routes = [
        'initial_password' => 'passwort-setzen',
        'email_verification' => 'email-bestaetigen',
        'password_reset' => 'passwort-zuruecksetzen',
    ];
    if (!isset($routes[$zweck])) {
        throw new InvalidArgumentException('invalid_token_purpose');
    }
    $base = getenv('MUSEUM_APP_URL');
    $base = $base === false ? '' : trim((string) $base);
    if ($base === '') {
        $root = dirname(__DIR__, 2);
        $file = $root . '/config/mail.remote.php';
        $config = is_file($file) ? require $file : [];
        $base = is_array($config) ? trim((string) ($config['app_url'] ?? '')) : '';
    }
    if ($base === '') {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $base = ($https ? 'https://' : 'http://') . $host . museum_base_path();
    }
    $base = rtrim($base, '/');
    $fragment = 'token=' . rawurlencode($token);
    if ($benutzername !== null && trim($benutzername) !== '') {
        $fragment .= '&username=' . rawurlencode(trim($benutzername));
    }
    return $base . '/' . $routes[$zweck] . '#' . $fragment;
}

function museum_token_mail_senden(
    MuseumMailer $mailer,
    string $email,
    string $zweck,
    string $url,
    ?string $benutzername = null
): void
{
    $labels = [
        'initial_password' => ['Einladung zum Museum-Archiv', 'Konto einrichten', '7 Tagen'],
        'email_verification' => ['E-Mail-Adresse bestätigen', 'E-Mail-Adresse bestätigen', '24 Stunden'],
        'password_reset' => ['Passwort für das Museum-Archiv zurücksetzen', 'Neues Passwort setzen', '30 Minuten'],
    ];
    if (!isset($labels[$zweck])) {
        throw new InvalidArgumentException('invalid_token_purpose');
    }
    [$subject, $action, $validity] = $labels[$zweck];
    $zugangText = '';
    $zugangHtml = '';
    if ($benutzername !== null && trim($benutzername) !== '') {
        $benutzername = trim($benutzername);
        $loginHinweis = match ($zweck) {
            'initial_password' => 'Mit diesem Benutzernamen und Ihrem selbst gewählten Passwort können Sie sich anschließend anmelden.',
            'password_reset' => 'Mit diesem Benutzernamen und dem neu festgelegten Passwort können Sie sich anschließend anmelden.',
            'email_verification' => 'Mit diesem Benutzernamen und Ihrem bestehenden Passwort können Sie sich nach der Bestätigung anmelden.',
        };
        $zugangText = "\n\nIhr Benutzername: {$benutzername}\n"
            . $loginHinweis . ' '
            . "Bewahren Sie Ihre Zugangsdaten sicher auf und geben Sie sie nicht weiter.";
        $zugangHtml = '<p>Ihr Benutzername: <strong>'
            . htmlspecialchars($benutzername, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</strong></p><p>' . htmlspecialchars($loginHinweis, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . ' Bewahren Sie Ihre Zugangsdaten sicher auf und geben Sie sie nicht weiter.</p>';
    }
    $text = "{$subject}{$zugangText}\n\n{$action}: {$url}\n\nDer Link ist einmalig und {$validity} gültig. "
        . "Falls Sie diese Nachricht nicht erwartet haben, ignorieren Sie sie.";
    $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<p>' . htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
        . $zugangHtml
        . '<p><a href="' . $safeUrl . '">' . htmlspecialchars($action, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a></p>'
        . '<p>Der Link ist einmalig und ' . htmlspecialchars($validity, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . ' gültig. Falls Sie diese Nachricht nicht erwartet haben, ignorieren Sie sie.</p>';
    $mailer->senden($email, $subject, $text, $html);
}
