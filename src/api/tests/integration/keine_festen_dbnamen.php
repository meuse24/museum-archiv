<?php
declare(strict_types=1);

/**
 * Waechter gegen fest verdrahtete Datenbanknamen.
 *
 * Zweimal hat derselbe Fehler zugeschlagen: `create-admin.php` verweigerte
 * beim Provider den Dienst, und der Berichte-Endpunkt antwortete dort
 * stillschweigend mit 404 - beide, weil sie den Datenbanknamen mit dem
 * Literal 'museum_v2' verglichen. Lokal faellt das nie auf, weil die
 * Datenbank dort genau so heisst.
 *
 * Welche Datenbank die Anwendung spricht, entscheidet ausschliesslich die
 * Konfiguration. Kein Endpunkt und kein Skript darf den Namen prüfen.
 * Wer ein v2-Schema absichern will, prueft dessen Tabellen - siehe
 * create-admin.php.
 *
 * Der Test braucht keine Datenbank und laeuft in jeder Umgebung.
 */

function assertKeineDbNamen(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$wurzel = dirname(__DIR__, 2);
$verzeichnisse = [$wurzel . '/v1', $wurzel . '/src', $wurzel . '/bin'];

/** @var list<string> $befunde */
$befunde = [];
$geprueft = 0;

foreach ($verzeichnisse as $verzeichnis) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($verzeichnis, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $datei) {
        if (!$datei->isFile() || $datei->getExtension() !== 'php') {
            continue;
        }
        $geprueft++;
        $pfad = str_replace('\\', '/', $datei->getPathname());
        $kurz = substr($pfad, strlen(str_replace('\\', '/', $wurzel)) + 1);

        foreach (file($pfad) as $nummer => $zeile) {
            // Kommentare erklaeren den Verzicht und duerfen den Namen nennen.
            $ohneKommentar = trim($zeile);
            if (str_starts_with($ohneKommentar, '//') || str_starts_with($ohneKommentar, '*')
                || str_starts_with($ohneKommentar, '/*') || str_starts_with($ohneKommentar, '#')) {
                continue;
            }
            // Gesucht wird der Datenbankname als Zeichenkette, nicht als
            // Namensbestandteil von Funktionen wie museum_v2_print_escape().
            if (preg_match('/[\'"]museum(_v2)?[\'"]/', $ohneKommentar) === 1) {
                $befunde[] = $kurz . ':' . ($nummer + 1) . '  ' . trim($ohneKommentar);
            }
        }
    }
}

assertKeineDbNamen($geprueft > 30, 'Der Waechter hat kaum Dateien gefunden - stimmt der Suchpfad noch?');
assertKeineDbNamen(
    $befunde === [],
    "Fest verdrahteter Datenbankname gefunden. Beim Provider heisst die Datenbank anders:\n  "
    . implode("\n  ", $befunde)
);

fwrite(STDOUT, 'No hardcoded database names: ' . $geprueft . " PHP files checked\n");
