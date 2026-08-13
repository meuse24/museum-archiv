<?php
declare(strict_types=1);

/**
 * CSRF-Schutz Helper
 *
 * Um CSRF-Schutz in bestehende Endpoints einzubauen:
 *
 * 1. Include hinzufügen:
 *    require __DIR__ . '/../src/csrf.php';
 *
 * 2. Bei POST/PUT/PATCH/DELETE vor der Business-Logik:
 *    museum_csrf_verify();
 *
 * Beispiel:
 *
 *   if ($method === 'POST' && $route === 'collection') {
 *       museum_csrf_verify();  // <-- HIER EINFÜGEN
 *       // ... Business Logic
 *   }
 *
 * WICHTIG: Login-Endpoint NICHT schützen (kein Token vorhanden)
 */

// Liste aller Endpoints, die CSRF-Schutz benötigen
return [
    'api/v1/exponate/index.php' => [
        'POST' => true,   // Exponat erstellen
        'PUT' => true,    // Exponat aktualisieren
        'PATCH' => true,  // Exponat aktualisieren
        'DELETE' => true, // Exponat löschen
    ],
    'api/v1/users/index.php' => [
        'POST' => true,   // User erstellen
        'PATCH' => true,  // User aktualisieren
        'DELETE' => true, // User löschen
    ],
    'api/v1/kataloge/index.php' => [
        'POST' => true,   // Katalogwert anlegen oder zusammenfuehren
        'PATCH' => true,  // Katalogwert aendern
        'DELETE' => true, // Katalogwert stilllegen
    ],
    'api/v1/aktenplan/index.php' => [
        'POST' => true,   // Aktenplan erstellen
    ],
    'api/v1/admin/index.php' => [
        // GET-only, kein CSRF nötig
    ],
    'api/v1/auth/index.php' => [
        'POST' => false,  // login - KEIN CSRF (kein Token vorhanden)
        'logout' => true, // logout - MIT CSRF
        'password' => true, // password - MIT CSRF
    ],
];
