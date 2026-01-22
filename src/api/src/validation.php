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
    if (strlen($value) < 8 || !$hasLetter || !$hasDigit) {
        return 'invalid';
    }

    return null;
}
