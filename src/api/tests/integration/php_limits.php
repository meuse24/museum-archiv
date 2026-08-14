<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/php_umgebung.php';

function assertPhpLimits(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

assertPhpLimits(museum_php_ini_bytes('25M') === 25 * 1024 * 1024, 'Megabyte INI value was parsed incorrectly');
assertPhpLimits(museum_php_ini_bytes('1GB') === 1024 * 1024 * 1024, 'Gigabyte INI value was parsed incorrectly');
assertPhpLimits(museum_php_ini_bytes('-1') === null, 'Unlimited INI value must be null');
assertPhpLimits(museum_php_ini_bytes('broken') === null, 'Invalid INI value must be null');
assertPhpLimits(museum_php_smallest_positive_limit([null, 0, 30, 20]) === 20, 'Effective limit is incorrect');
assertPhpLimits(museum_php_post_exceeds_limit('2049', 2048), 'Oversized POST body was not detected');
assertPhpLimits(!museum_php_post_exceeds_limit('2048', 2048), 'POST body at the limit must be allowed');
assertPhpLimits(!museum_php_post_exceeds_limit('invalid', 2048), 'Invalid content length must not be treated as oversized');

$originalApplicationLimit = getenv('MUSEUM_MAX_UPLOAD_BYTES');
putenv('MUSEUM_MAX_UPLOAD_BYTES=invalid');
assertPhpLimits(museum_php_application_upload_limit() === 25 * 1024 * 1024, 'Invalid application limit must use the default');
putenv('MUSEUM_MAX_UPLOAD_BYTES=0');
assertPhpLimits(museum_php_application_upload_limit() === 0, 'Zero must disable the application upload limit');
$originalApplicationLimit === false
    ? putenv('MUSEUM_MAX_UPLOAD_BYTES')
    : putenv('MUSEUM_MAX_UPLOAD_BYTES=' . $originalApplicationLimit);

$limits = [
    'effective_upload_max_bytes' => 8 * 1024 * 1024,
];
$iniFailure = museum_php_upload_error(UPLOAD_ERR_INI_SIZE, $limits);
assertPhpLimits(
    $iniFailure['error'] === 'request_too_large'
    && $iniFailure['status'] === 413
    && $iniFailure['details']['max_bytes'] === 8 * 1024 * 1024,
    'UPLOAD_ERR_INI_SIZE is not translated to a useful 413 response'
);
$formFailure = museum_php_upload_error(UPLOAD_ERR_FORM_SIZE, $limits, 1024);
assertPhpLimits($formFailure['details']['max_bytes'] === 1024, 'Form upload limit was not reported');
$wideFormFailure = museum_php_upload_error(UPLOAD_ERR_FORM_SIZE, $limits, 16 * 1024 * 1024);
assertPhpLimits($wideFormFailure['details']['max_bytes'] === 8 * 1024 * 1024, 'Effective limit must cap the form limit');
assertPhpLimits(museum_php_upload_error(UPLOAD_ERR_PARTIAL, $limits)['error'] === 'upload_incomplete', 'Partial upload is not explicit');
assertPhpLimits(museum_php_upload_error(UPLOAD_ERR_NO_TMP_DIR, $limits)['status'] === 503, 'Missing temp directory status is incorrect');

$runtime = museum_php_runtime_limits();
foreach (['upload_max_filesize', 'post_max_size', 'memory_limit', 'max_execution_time_seconds', 'effective_upload_max_bytes'] as $key) {
    assertPhpLimits(array_key_exists($key, $runtime), 'Runtime limits are missing ' . $key);
}

fwrite(STDOUT, "PHP limit integration checks passed\n");
