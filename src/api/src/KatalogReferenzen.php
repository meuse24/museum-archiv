<?php
declare(strict_types=1);

final class KatalogReferenzen
{
    /**
     * scalar: einfache Fremdschluessel, junction: m:n-Tabellen mit potenziellen Dubletten.
     * @var array<string, array{table: string, parent: string|null, scalar: list<array{0: string, 1: string}>, junction: list<array{table: string, foreign: string, other: list<string>, extra: list<string>}>}>
     */
    public const DEFINITIONEN = [
        'zuordnungen' => ['table' => 'katalog_zuordnung', 'parent' => null, 'scalar' => [['katalog_detailtyp', 'zuordnung_id'], ['exponat', 'zuordnung_id']], 'junction' => []],
        'epochen' => ['table' => 'katalog_epoche', 'parent' => 'parent_id', 'scalar' => [['katalog_epoche', 'parent_id']], 'junction' => [['table' => 'exponat_epoche', 'foreign' => 'epoche_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'standorte' => ['table' => 'katalog_standort', 'parent' => null, 'scalar' => [['katalog_raum', 'standort_id'], ['exponat', 'standort_id']], 'junction' => []],
        'raeume' => ['table' => 'katalog_raum', 'parent' => 'standort_id', 'scalar' => [['katalog_ablage', 'raum_id'], ['exponat', 'raum_id']], 'junction' => []],
        'ablagen' => ['table' => 'katalog_ablage', 'parent' => 'raum_id', 'scalar' => [['exponat', 'ablage_id']], 'junction' => []],
        'verfuegbarkeiten' => ['table' => 'katalog_verfuegbarkeit', 'parent' => null, 'scalar' => [['exponat', 'verfuegbarkeit_id']], 'junction' => []],
        'herkunftsarten' => ['table' => 'katalog_herkunftsart', 'parent' => null, 'scalar' => [['exponat', 'herkunftsart_id']], 'junction' => []],
        'zustaende' => ['table' => 'katalog_zustand', 'parent' => null, 'scalar' => [['exponat', 'zustand_id']], 'junction' => []],
        'zustandsanmerkungen' => ['table' => 'katalog_zustandsanmerkung', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_zustandsanmerkung', 'foreign' => 'zustandsanmerkung_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'schaetzer' => ['table' => 'katalog_schaetzer', 'parent' => null, 'scalar' => [['exponat_wert_historie', 'schaetzer_id']], 'junction' => []],
        'verwendungsgruppen' => ['table' => 'katalog_verwendungsgruppe', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'katalog_dienstgrad_gruppe', 'foreign' => 'verwendungsgruppe_id', 'other' => ['dienstgrad_id'], 'extra' => ['sortierung']], ['table' => 'exponat_verwendungsgruppe', 'foreign' => 'verwendungsgruppe_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'dienstgrade' => ['table' => 'katalog_dienstgrad', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'katalog_dienstgrad_gruppe', 'foreign' => 'dienstgrad_id', 'other' => ['verwendungsgruppe_id'], 'extra' => ['sortierung']], ['table' => 'exponat_dienstgrad', 'foreign' => 'dienstgrad_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'abzeichenarten' => ['table' => 'katalog_abzeichenart', 'parent' => null, 'scalar' => [['exponat_abzeichen', 'abzeichenart_id']], 'junction' => []],
        'abzeichenmaterialien' => ['table' => 'katalog_abzeichenmaterial', 'parent' => null, 'scalar' => [['exponat_abzeichen', 'material_id']], 'junction' => []],
        'uniformarten' => ['table' => 'katalog_uniformart', 'parent' => 'detailtyp_id', 'scalar' => [['exponat_uniform', 'uniformart_id']], 'junction' => []],
        'abzeichentraeger' => ['table' => 'katalog_abzeichentraeger', 'parent' => null, 'scalar' => [['exponat_dienstgradabzeichen', 'traeger_id']], 'junction' => []],
        'ausruestungsarten' => ['table' => 'katalog_ausruestungsart', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_ausruestungsart', 'foreign' => 'ausruestungsart_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'taschenarten' => ['table' => 'katalog_taschenart', 'parent' => null, 'scalar' => [['exponat_ausruestung', 'taschenart_id']], 'junction' => []],
        'waffenarten' => ['table' => 'katalog_waffenart', 'parent' => null, 'scalar' => [['exponat_bewaffnung', 'waffenart_id']], 'junction' => []],
        'inventararten' => ['table' => 'katalog_inventarart', 'parent' => null, 'scalar' => [['exponat_inventar', 'inventarart_id']], 'junction' => []],
        'sachzuordnungen' => ['table' => 'katalog_sachzuordnung', 'parent' => null, 'scalar' => [['exponat_druckwerk', 'sachzuordnung_id']], 'junction' => []],
        'dienststellen' => ['table' => 'katalog_dienststelle', 'parent' => null, 'scalar' => [['exponat_chronik', 'dienststelle_id']], 'junction' => []],
        'darstellungen' => ['table' => 'katalog_darstellung', 'parent' => null, 'scalar' => [], 'junction' => [['table' => 'exponat_darstellung', 'foreign' => 'darstellung_id', 'other' => ['exponat_id'], 'extra' => []]]],
        'datentraegerarten' => ['table' => 'katalog_datentraegerart', 'parent' => null, 'scalar' => [['exponat_datentraeger', 'datentraegerart_id']], 'junction' => []],
    ];

    /** Nur Tabellen aus der festen Referenzliste verwenden. */
    public static function aktiv(PDO $pdo, string $spalte, int $id): bool
    {
        foreach (self::DEFINITIONEN as $definition) {
            $spalten = array_merge(array_column($definition['scalar'], 1), array_column($definition['junction'], 'foreign'));
            if (in_array($spalte, $spalten, true)) {
                // Bis zum Commit darf der Katalogwert nicht zusammengefuehrt werden.
                $stmt = $pdo->prepare('SELECT id FROM ' . $definition['table']
                    . ' WHERE id = ? AND aktiv = 1 AND deleted_at IS NULL LOCK IN SHARE MODE');
                $stmt->execute([$id]);
                return $stmt->fetchColumn() !== false;
            }
        }
        throw new LogicException('Unbekannte Katalogreferenz: ' . $spalte);
    }
}
