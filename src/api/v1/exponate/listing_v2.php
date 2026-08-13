<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/ExponatListeRepository.php';

/**
 * Felder, die die oeffentliche Besucherroute ausliefern darf.
 *
 * Die Listenzeile enthaelt die interne Anmerkung, den Namen des Gebers, die
 * Herkunftsakte, den Versicherungsstatus und den genauen Lagerplatz. Nichts
 * davon geht Besucher etwas an; die Besucherseite braucht nur Name und
 * Besonderheit. Was hier nicht steht, verlaesst den Server nicht.
 */
const MUSEUM_BESUCHER_FELDER = ['id', 'objektnummer', 'bezeichnung', 'titel', 'besonderheit'];

/** @param array<string, mixed> $row @return array<string, mixed> */
function museum_exponat_besucher_sicht(array $row): array
{
    return array_intersect_key($row, array_flip(MUSEUM_BESUCHER_FELDER));
}

function museum_exponat_list_v2(PDO $pdo, string $route, ?int $routeExponatId, bool $oeffentlich = false): void
{
    $repository = new ExponatListeRepository($pdo);
    $id = $route === 'item' ? $routeExponatId : museum_v2_list_optional_id('id');
    if ($id !== null) {
        $row = $repository->finden($id);
        if ($row === null) {
            museum_send_error('not_found', 404);
        }
        museum_send_json($oeffentlich ? museum_exponat_besucher_sicht($row) : $row);
    }

    // Ohne Anmeldung gibt es nur den Einzelabruf ueber den Besuchercode -
    // niemals die Liste. Sonst liesse sich der Bestand abgrasen.
    if ($oeffentlich) {
        museum_send_error('not_found', 404);
    }

    $filter = [];
    foreach (['zuordnung_id', 'detailtyp_id', 'standort_id', 'raum_id', 'ablage_id', 'epoche_id', 'zustand_id'] as $feld) {
        $filter[$feld] = museum_v2_list_optional_id($feld);
    }
    if ($filter['raum_id'] !== null && $filter['standort_id'] === null) {
        museum_send_error('validation_error', 400, ['fields' => ['standort_id' => 'required_for_raum_id']]);
    }
    if ($filter['ablage_id'] !== null && $filter['raum_id'] === null) {
        museum_send_error('validation_error', 400, ['fields' => ['raum_id' => 'required_for_ablage_id']]);
    }

    $status = trim((string) ($_GET['erfassungs_status'] ?? ''));
    if ($status !== '' && !in_array($status, ['entwurf', 'abgeschlossen'], true)) {
        museum_send_error('validation_error', 400, ['fields' => ['erfassungs_status' => 'invalid']]);
    }
    $filter['erfassungs_status'] = $status === '' ? null : $status;
    $query = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($query) > 200) {
        museum_send_error('validation_error', 400, ['fields' => ['q' => 'too_long']]);
    }
    $filter['q'] = $query === '' ? null : $query;

    $page = museum_v2_list_positive_int('page', 1, 1, PHP_INT_MAX);
    $pageSize = museum_v2_list_positive_int('pageSize', 20, 1, 10000);
    $sortierung = trim((string) ($_GET['sort_by'] ?? 'id'));
    $allowedSort = ['id', 'objektnummer', 'bezeichnung', 'detailtyp', 'standort', 'zustand', 'status', 'aktualisiert'];
    if (!in_array($sortierung, $allowedSort, true)) {
        museum_send_error('validation_error', 400, ['fields' => ['sort_by' => 'invalid']]);
    }
    $richtung = strtolower(trim((string) ($_GET['sort_dir'] ?? 'asc')));
    if (!in_array($richtung, ['asc', 'desc'], true)) {
        museum_send_error('validation_error', 400, ['fields' => ['sort_dir' => 'invalid']]);
    }

    $result = $repository->suchen($filter, $pageSize, ($page - 1) * $pageSize, $sortierung, $richtung);
    museum_send_json([
        'items' => $result['items'],
        'currentPage' => $page,
        'pageSize' => $pageSize,
        'totalItems' => $result['totalItems'],
        'totalPages' => $pageSize > 0 ? (int) ceil($result['totalItems'] / $pageSize) : 0,
        'sortBy' => $sortierung,
        'sortDir' => $richtung,
        'searchMode' => $result['searchMode'],
    ]);
}

function museum_v2_list_optional_id(string $name): ?int
{
    $value = $_GET[$name] ?? null;
    if ($value === null || $value === '') {
        return null;
    }
    if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1) {
        museum_send_error('validation_error', 400, ['fields' => [$name => 'invalid']]);
    }
    return (int) $value;
}

function museum_v2_list_positive_int(string $name, int $default, int $minimum, int $maximum): int
{
    $value = $_GET[$name] ?? $default;
    if (filter_var($value, FILTER_VALIDATE_INT) === false) {
        museum_send_error('validation_error', 400, ['fields' => [$name => 'invalid']]);
    }
    return max($minimum, min($maximum, (int) $value));
}
