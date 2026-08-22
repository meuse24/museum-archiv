<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/PausengameHighscore.php';

/**
 * Der gemeinsame Bestwert des Pausengames lebt in einer Datei unter uploads/.
 * Geprueft werden Erstanlage, Monotonie, Wertebereich und die Bestaendigkeit
 * ueber Prozessgrenzen hinweg - denn genau das ist der Zweck des Features.
 */
function assertHighscore(bool $bedingung, string $meldung): void
{
    if (!$bedingung) {
        throw new RuntimeException($meldung);
    }
}

$wurzel = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum-pausengame-' . bin2hex(random_bytes(6));
assertHighscore(mkdir($wurzel, 0775, true), 'Temporaere Projektwurzel konnte nicht angelegt werden');

try {
    $highscore = new PausengameHighscore($wurzel);
    $datei = $highscore->path();

    assertHighscore(!is_file($datei), 'Die Datei darf erst beim ersten Lauf entstehen');
    assertHighscore($highscore->load() === ['high_score' => 0, 'updated_at' => null], 'Ohne Datei gilt der Bestwert 0');

    $ergebnis = $highscore->submit(120);
    assertHighscore($ergebnis['high_score'] === 120, 'Der erste Lauf muss uebernommen werden');
    assertHighscore(is_string($ergebnis['updated_at']), 'Ein uebernommener Lauf braucht einen Zeitstempel');
    assertHighscore(is_file($datei), 'Der Bestwert muss als Datei liegen');

    $niedriger = $highscore->submit(30);
    assertHighscore($niedriger['high_score'] === 120, 'Ein schwaecherer Lauf darf den Bestwert nicht senken');
    assertHighscore($niedriger['updated_at'] === $ergebnis['updated_at'], 'Ein schwaecherer Lauf darf den Zeitstempel nicht aendern');

    $hoeher = $highscore->submit(121);
    assertHighscore($hoeher['high_score'] === 121, 'Ein besserer Lauf muss uebernommen werden');

    // Ein zweiter Prozess sieht denselben Stand: Genau daran scheiterte der
    // rein lokale Highscore bisher.
    $script = sprintf(
        <<<'PHP'
<?php
declare(strict_types=1);
require %s;
$store = new PausengameHighscore(%s);
$state = $store->load();
echo json_encode($state);
PHP,
        var_export(realpath(__DIR__ . '/../../src/PausengameHighscore.php'), true),
        var_export($wurzel, true)
    );
    $scriptDatei = $wurzel . DIRECTORY_SEPARATOR . 'lesen.php';
    assertHighscore(file_put_contents($scriptDatei, $script) !== false, 'Kindprozess-Skript konnte nicht geschrieben werden');

    $ausgabe = [];
    $status = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($scriptDatei), $ausgabe, $status);
    assertHighscore($status === 0, 'Der Kindprozess ist fehlgeschlagen');
    $gelesen = json_decode(implode('', $ausgabe), true);
    assertHighscore(is_array($gelesen) && ($gelesen['high_score'] ?? null) === 121, 'Ein zweiter Prozess muss denselben Bestwert lesen');

    $abgelehnt = 0;
    foreach ([-1, PausengameHighscore::MAX_SCORE + 1] as $ungueltig) {
        try {
            $highscore->submit($ungueltig);
        } catch (InvalidArgumentException $fehler) {
            $abgelehnt++;
        }
    }
    assertHighscore($abgelehnt === 2, 'Werte ausserhalb des Bereichs muessen abgelehnt werden');
    assertHighscore($highscore->load()['high_score'] === 121, 'Abgelehnte Werte duerfen den Bestand nicht veraendern');

    // Eine zerstoerte Datei darf das Spiel nicht blockieren: Der Bestwert
    // beginnt dann sichtbar bei 0 statt in einem Fehler zu enden.
    assertHighscore(file_put_contents($datei, '{kaputt') !== false, 'Testdatei konnte nicht beschaedigt werden');
    assertHighscore($highscore->load() === ['high_score' => 0, 'updated_at' => null], 'Eine defekte Datei muss als 0 gelesen werden');
    assertHighscore($highscore->submit(7)['high_score'] === 7, 'Nach einer defekten Datei muss das Schreiben wieder greifen');

    assertHighscore(glob($wurzel . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . '*.tmp') === [], 'Es darf keine temporaere Datei zurueckbleiben');
} finally {
    foreach (glob($wurzel . DIRECTORY_SEPARATOR . '{,uploads/}{,.}*', GLOB_BRACE) ?: [] as $pfad) {
        if (is_file($pfad)) {
            @unlink($pfad);
        }
    }
    @rmdir($wurzel . DIRECTORY_SEPARATOR . 'uploads');
    @rmdir($wurzel);
}

echo "pausengame_highscore: ok" . PHP_EOL;
