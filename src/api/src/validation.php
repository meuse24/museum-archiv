<?php
declare(strict_types=1);

/**
 * Common validation helpers.
 */

/**
 * Validates password rules.
 *
 * @return string|null Returns error code ('required' | 'invalid') or null on success.
 */
function museum_password_validation_error(string $password, bool $required): ?string
{
    $value = $password;
    if ($value === '') {
        return $required ? 'required' : null;
    }

    $hasLetter = preg_match('/[A-Za-z]/', $value) === 1;
    $hasDigit = preg_match('/\d/', $value) === 1;
    if (museum_utf8_length($value) < 8 || !$hasLetter || !$hasDigit) {
        return 'invalid';
    }

    return null;
}

function museum_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function museum_email_validation_error(string $email, bool $required): ?string
{
    $value = museum_normalize_email($email);
    if ($value === '') {
        return $required ? 'required' : null;
    }
    if (museum_utf8_length($value) > 254 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        return 'invalid';
    }
    return null;
}

function museum_utf8_length(string $value): int
{
    $result = preg_match_all('/./us', $value, $matches);
    return $result === false ? strlen($value) : $result;
}
