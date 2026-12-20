<?php
declare(strict_types=1);

require_once __DIR__ . '/ExponatService.php';
require_once __DIR__ . '/storage.php';

/** Feste, portable Importfelder. Keine Datenbank-IDs oder Dateipfade aus JSON. */
final class Initialdaten
{
    private const FELDER = ['bezeichnung', 'detailtyp', 'modell', 'beschreibung', 'anmerkung',
        'standort', 'epoche', 'zustand', 'herkunft', 'versichert', 'betrag_eur', 'bewertungsjahr'];

    private array $codes = [];
    private ExponatService $service;

    public function __construct(private PDO $pdo, private int $admin)
    {
        $this->service = new ExponatService($pdo);
    }

    private function id(string $katalog, string $code): int
    {
        // Katalognamen kommen nur aus den unten festgelegten Zuordnungen.
        $this->codes[$katalog] ??= $this->pdo->query(
            "SELECT code, id FROM katalog_$katalog WHERE aktiv = 1 AND deleted_at IS NULL"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        return (int) ($this->codes[$katalog][$code] ?? throw new DomainException("Unbekannter oder inaktiver Code für $katalog."));
    }

    /** Prüft Felder und Katalogcodes ohne Schreibzugriff, damit Fehler vor der Sicherung auffallen. */
    public function pruefen(mixed $liste): void
    {
        $this->jedeZeile($liste, function (mixed $item): void { $this->zeile($item); });
    }

    public function import(mixed $liste): void
    {
        $this->jedeZeile($liste, function (mixed $item): void {
            $this->service->anlegen($this->admin, $this->zeile($item));
        });
    }

    private function jedeZeile(mixed $liste, callable $verarbeiten): void
    {
        if (!is_array($liste) || !array_is_list($liste) || !$liste || count($liste) > 500) {
            throw new DomainException('Bitte eine JSON-Liste mit 1 bis 500 Exponaten angeben.');
        }
        foreach ($liste as $i => $item) {
            try {
                $verarbeiten($item);
            } catch (DomainException|ExponatValidierungException $e) {
                throw new DomainException('Eintrag ' . ($i + 1) . ' – ' . $e->getMessage());
            }
        }
    }

    /** @return array<string, mixed> Daten für ExponatService::anlegen */
    private function zeile(mixed $item): array
    {
        if (!is_array($item) || array_diff(array_keys($item), self::FELDER)
            || !is_string($item['bezeichnung'] ?? null) || trim($item['bezeichnung']) === '') {
            throw new DomainException('Bezeichnung fehlt oder unbekannte Felder vorhanden.');
        }
        foreach ($item as $feld => $wert) {
            $ok = match ($feld) {
                'versichert' => is_bool($wert),
                'bewertungsjahr' => is_int($wert) && $wert >= 1900 && $wert <= 2200,
                'betrag_eur' => (is_int($wert) || is_float($wert)) && $wert >= 0 && $wert < 1e10 && round($wert, 2) == $wert,
                default => is_string($wert) && mb_strlen($wert) <= 255,
            };
            if (!$ok) {
                throw new DomainException("Ungültiger Wert für $feld.");
            }
        }
        $daten = [
            'bezeichnung' => trim($item['bezeichnung']),
            'detailtyp_id' => $this->id('detailtyp', $item['detailtyp'] ?? 'dt_sonstiges'),
            'modell' => $item['modell'] ?? null,
            'besonderheit' => $item['beschreibung'] ?? null,
            'anmerkung' => $item['anmerkung'] ?? null,
            'ist_versichert' => $item['versichert'] ?? false,
            'erfassungs_status' => 'entwurf',
        ];
        foreach (['standort' => 'standort', 'zustand' => 'zustand', 'herkunft' => 'herkunftsart'] as $feld => $katalog) {
            if (isset($item[$feld])) {
                $daten[$katalog . '_id'] = $this->id($katalog, $item[$feld]);
            }
        }
        if (isset($item['epoche'])) {
            $daten['epoche_ids'] = [$this->id('epoche', $item['epoche'])];
        }
        if (isset($item['betrag_eur']) !== isset($item['bewertungsjahr'])) {
            throw new DomainException('Betrag und Bewertungsjahr bitte gemeinsam angeben.');
        }
        if (isset($item['betrag_eur'])) {
            $daten['wert'] = ['betrag_eur' => $item['betrag_eur'], 'bewertungsjahr' => $item['bewertungsjahr']];
        }
        return $daten;
    }

    public function demo(MuseumStorage $storage, array &$dateien): void
    {
        $typen = [
            ['Dienstabzeichen', 'dt_abzeichen', ['abzeichenart_id' => $this->id('abzeichenart', 'ab_funktionsabzeichen')]],
            ['Uniformrock', 'dt_uniform', ['uniformart_id' => $this->id('uniformart', 'ua_waffenrock')]],
            ['Handfessel', 'dt_ausruestung', []],
            ['Dienstsäbel', 'dt_bewaffnung', ['waffenart_id' => $this->id('waffenart', 'wa_saebel')]],
            ['Dienststellenschild', 'dt_inventar', ['inventarart_id' => $this->id('inventarart', 'iv_schilder')]],
            ['Streifenwagenmodell', 'dt_fahrzeug', []],
            ['Einsatzaufnahme', 'dt_foto', []],
            ['Bezirkskarte', 'dt_karte', []],
            ['Dienstvorschrift', 'dt_buch', []],
            ['Erinnerungsplakette', 'dt_sonstiges', []],
        ];
        $orte = ['Bregenz', 'Feldkirch', 'Nenzing', 'Frastanz'];
        foreach ($typen as $t => [$name, $typ, $detail]) {
            for ($n = 0; $n < 10; $n++) {
                $i = 10 * $t + $n;
                $jahr = 1950 + 5 * $n;
                $ort = $orte[$i % 4];
                $titel = "$name · $ort, $jahr";
                $betrag = 50 + ($i * 73) % 3200;
                $daten = [
                    'bezeichnung' => $titel, 'detailtyp_id' => $this->id('detailtyp', $typ),
                    'standort_id' => $this->id('standort', 'st_' . strtolower($ort)),
                    'zustand_id' => $this->id('zustand', 'zu_' . (1 + $i % 4)),
                    'epoche_ids' => [$this->id('epoche', 'ep_1945_2005')],
                    'herkunftsart_id' => $this->id('herkunftsart', $n % 2 ? 'hk_schenkung' : 'hk_bestand'),
                    'herkunft_jahr' => $jahr, 'ist_versichert' => $betrag >= 1000,
                    'besonderheit' => "Beispiel aus der Sammlung zum Polizeidienst in $ort im Jahr $jahr.",
                    'anmerkung' => 'Fiktives Exponat für Schulungszwecke.',
                    'detail' => match ($typ) {
                        'dt_buch' => ['werktitel' => $titel, 'erscheinungsjahr' => $jahr],
                        'dt_foto', 'dt_karte' => ['ist_farbe' => $jahr >= 1970],
                        default => $detail,
                    },
                    'wert' => ['betrag_eur' => $betrag, 'bewertungsjahr' => 2020],
                ];
                if ($typ === 'dt_ausruestung') {
                    $daten['ausruestungsart_ids'] = [$this->id('ausruestungsart', 'ar_fesselung')];
                }
                if ($n === 9) {
                    unset($daten['zustand_id'], $daten['wert']);
                } else {
                    $daten['erfassungs_status'] = 'abgeschlossen';
                }
                $row = $this->service->anlegen($this->admin, $daten);
                $id = (int) $row['id'];
                if ($n < 5) {
                    WertRepository::schreiben($this->pdo, $id, $this->admin, ['betrag_eur' => $betrag + 25, 'bewertungsjahr' => 2025]);
                }
                if ($i === 0) {
                    $this->beilage($storage, $dateien, $id, 'Uebergabeprotokoll.pdf', 'application/pdf',
                        static fn (string $tmp): bool => copy(__DIR__ . '/../../database/v2/demo-uebergabe.pdf', $tmp), [
                            'beschriftung' => 'Übergabeprotokoll zur Aufnahme in die Sammlung (fiktiv)',
                            'urheber' => 'Museumsverwaltung (Demo)',
                            'aufnahmedatum' => '2024-11-15',
                            'sortierung' => 20,
                        ]);
                }
                // Jedes Demo-Exponat erhält ein Titelbild, damit die Prüfliste nichts empfiehlt.
                $this->beispielkarte($storage, $dateien, $id, $row['objektnummer'], $name, "$ort, $jahr", $t, [
                    'beschriftung' => "$name aus $ort, $jahr – Beispielaufnahme",
                    'urheber' => 'Museumsfotografie (Demo)',
                    // Fiktive Dokumentationsaufnahmen, über das Jahr 2025 verteilt.
                    'aufnahmedatum' => sprintf('2025-%02d-%02d', 1 + $t, 1 + $n),
                    'sortierung' => 10,
                ]);
            }
        }
    }

    /** Kürzel und Hintergrundfarbe je Objektart, in derselben Reihenfolge wie die Demo-Typen. */
    private const KARTENKUERZEL = ['AB', 'UN', 'AU', 'BW', 'IN', 'FZ', 'FO', 'KA', 'BU', 'SO'];
    private const KARTENFARBEN = [
        [26, 55, 74], [33, 64, 49], [74, 52, 30], [78, 36, 42], [48, 46, 86],
        [24, 72, 78], [70, 62, 28], [58, 38, 76], [36, 54, 66], [76, 50, 50],
    ];

    /** Erzeugt ein Titelbild ohne Schriftdateien, damit es auch beim Hoster funktioniert. */
    private function beispielkarte(
        MuseumStorage $storage, array &$dateien, int $id, string $nummer, string $name, string $herkunft, int $typ, array $meta,
    ): void {
        $latin = static fn (string $text): string => mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8');
        [$r, $g, $b] = self::KARTENFARBEN[$typ % count(self::KARTENFARBEN)];
        $karte = imagecreatetruecolor(640, 480);
        imagefill($karte, 0, 0, imagecolorallocate($karte, $r, $g, $b));
        $weiss = imagecolorallocate($karte, 246, 245, 240);
        $gold = imagecolorallocate($karte, 252, 193, 103);
        $kreis = [min(255, $r + 40), min(255, $g + 40), min(255, $b + 40)];
        $hell = imagecolorallocate($karte, ...$kreis);

        // Großes Kennzeichen: Kürzel in der eingebauten Schrift, hochskaliert.
        imagefilledellipse($karte, 320, 190, 220, 220, $hell);
        $buchstabe = imagecreatetruecolor(18, 15);
        imagefill($buchstabe, 0, 0, imagecolorallocate($buchstabe, ...$kreis));
        imagestring($buchstabe, 5, 0, 0, self::KARTENKUERZEL[$typ % count(self::KARTENKUERZEL)], imagecolorallocate($buchstabe, 246, 245, 240));
        imagecopyresized($karte, $buchstabe, 320 - 63, 190 - 52, 0, 0, 126, 105, 18, 15);

        imagestring($karte, 4, 32, 28, 'POLIZEIMUSEUM VORARLBERG  /  DEMO', $gold);
        imageline($karte, 32, 56, 608, 56, $gold);
        $zeile = static function (int $font, int $y, string $text, int $farbe) use ($karte, $latin): void {
            $text = $latin($text);
            imagestring($karte, $font, (int) ((640 - strlen($text) * imagefontwidth($font)) / 2), $y, $text, $farbe);
        };
        $zeile(5, 330, $name, $weiss);
        $zeile(4, 360, $herkunft, $weiss);
        imageline($karte, 32, 410, 608, 410, $gold);
        $zeile(5, 426, $nummer, $gold);
        imagedestroy($buchstabe);
        $this->beilage($storage, $dateien, $id, "$nummer.png", 'image/png',
            static fn (string $tmp): bool => imagepng($karte, $tmp), $meta);
    }

    /** @param array{beschriftung: string, urheber: string, aufnahmedatum: string, sortierung: int} $meta */
    private function beilage(
        MuseumStorage $storage, array &$dateien, int $id, string $original, string $mime, callable $erstellen, array $meta,
    ): void {
        $tmp = tempnam(sys_get_temp_dir(), 'demo-');
        try {
            if (!$tmp || !$erstellen($tmp)) {
                throw new RuntimeException('demo_attachment_failed');
            }
            $name = museum_uuid_v4() . '.' . pathinfo($original, PATHINFO_EXTENSION);
            $pfad = museum_beilage_storage_path($id, $name);
            $sha = hash_file('sha256', $tmp);
            $bytes = filesize($tmp);
            $dateien[] = $pfad;
            $storage->putFile($pfad, $tmp, $mime);
            if (!$bytes || !$sha || $storage->checksum($pfad) !== $sha) {
                throw new RuntimeException('demo_attachment_incomplete');
            }
            $this->pdo->prepare('INSERT INTO exponat_beilage
                (exponat_id, relativer_pfad, dateiname, originalname, mime_typ, dateigroesse, pruefsumme,
                 beschriftung, urheber, aufnahmedatum, sortierung, ist_titelbild, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
                    $id, museum_beilage_directory($id) . '/', $name, $original, $mime, $bytes, $sha,
                    $meta['beschriftung'], $meta['urheber'], $meta['aufnahmedatum'], $meta['sortierung'],
                    (int) ($mime === 'image/png'), $this->admin,
                ]);
        } finally {
            if ($tmp && is_file($tmp)) { unlink($tmp); }
        }
    }
}
