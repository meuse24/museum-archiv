<?php
declare(strict_types=1);

// Admin-Konto, das jede Erstinstallation anlegt (deploy-world4you.ps1 -InitialInstall).
// Als admin.remote.php kopieren und ausfuellen. Sie wird nie versioniert.
return [
    'username' => 'admin',
    'display_name' => 'Administrator',
    'email' => 'HIER-DIE-E-MAIL-ADRESSE-EINTRAGEN',
    // Mindestens 8 Zeichen mit Buchstaben und Ziffern.
    'password' => 'HIER-DAS-PASSWORT-EINTRAGEN',
];
