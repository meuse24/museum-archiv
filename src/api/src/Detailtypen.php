<?php
declare(strict_types=1);

final class UnbekannterDetailtypException extends InvalidArgumentException
{
    public function __construct(string $code)
    {
        parent::__construct('Unbekannter Detailtyp: ' . $code);
    }
}

final class Detailtypen
{
    /** @var array<string, string|null> */
    private const TABELLEN = [
        'dt_abzeichen' => 'exponat_abzeichen',
        'dt_uniform' => 'exponat_uniform',
        'dt_kopfbedeckung' => 'exponat_uniform',
        'dt_dienstgradabzeichen' => 'exponat_dienstgradabzeichen',
        'dt_uniformzubehoer' => 'exponat_uniform',
        'dt_ausruestung' => 'exponat_ausruestung',
        'dt_bewaffnung' => 'exponat_bewaffnung',
        'dt_inventar' => 'exponat_inventar',
        'dt_fahrzeug' => null,
        'dt_buch' => 'exponat_druckwerk',
        'dt_chronik' => 'exponat_chronik',
        'dt_akte' => 'exponat_akte',
        'dt_foto' => 'exponat_bildmedium',
        'dt_karte' => 'exponat_bildmedium',
        'dt_zeitung' => 'exponat_druckwerk',
        'dt_datentraeger' => 'exponat_datentraeger',
        'dt_papier_sonstiges' => null,
        'dt_sonstiges' => null,
    ];

    private function __construct()
    {
    }

    /** @return array<string, string|null> */
    public static function alle(): array
    {
        return self::TABELLEN;
    }

    public static function istBekannt(string $code): bool
    {
        return array_key_exists($code, self::TABELLEN);
    }

    public static function tabelle(string $code): ?string
    {
        if (!self::istBekannt($code)) {
            throw new UnbekannterDetailtypException($code);
        }

        return self::TABELLEN[$code];
    }

    public static function hatDetailtabelle(string $code): bool
    {
        return self::tabelle($code) !== null;
    }
}
