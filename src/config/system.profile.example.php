<?php
declare(strict_types=1);

// Pro Installation als system.profile.php ablegen. Nie aus dem Build überschreiben.
// Staging erfordert zusätzlich ein vorhandenes Sicherungsverzeichnis außerhalb des Webroots.
return [
    'environment' => 'production', // development | staging | production
    'allow_system_reset' => false,
    'allow_demo_data' => false,
    'require_backup' => true,
    'backup_root' => null,
];
