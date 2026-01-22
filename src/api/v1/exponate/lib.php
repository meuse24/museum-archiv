<?php
declare(strict_types=1);

function museum_allowed_objekt_typ(): array
{
    return ['uniform', 'bewaffnung', 'ausruestung', 'fahrzeug', 'inventar', 'abzeichen', 'sonstiges'];
}

function museum_allowed_epoche(): array
{
    return ['1848-1918', '1918-1938', '1938-1945', '1945-2005', 'ab 2006'];
}

function museum_allowed_zustand(): array
{
    return ['sehr gut', 'gut', 'mittel', 'schlecht'];
}

function museum_parse_exponat_detail_fields(string $objektTyp, array $detail): array
{
    $errors = [];
    $values = [];

    $readStringOrNull = static function ($value): ?string {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);
        return $text === '' ? null : $text;
    };

    $readBoolOrNull = static function ($value): ?bool {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value === 1 ? true : ($value === 0 ? false : null);
        }
        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'yes', 'ja'], true)) {
                return true;
            }
            if (in_array($normalized, ['0', 'false', 'no', 'nein'], true)) {
                return false;
            }
        }
        return null;
    };

    if ($objektTyp === 'uniform') {
        $values = [
            'art' => $readStringOrNull($detail['art'] ?? null),
            'rang' => $readStringOrNull($detail['rang'] ?? null),
            'mannschaft' => $readBoolOrNull($detail['mannschaft'] ?? null),
            'modell' => $readStringOrNull($detail['modell'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];

        if (array_key_exists('mannschaft', $detail) && $detail['mannschaft'] !== null && $detail['mannschaft'] !== '' && $values['mannschaft'] === null) {
            $errors['mannschaft'] = 'invalid';
        }
    } elseif ($objektTyp === 'bewaffnung') {
        $values = [
            'art' => $readStringOrNull($detail['art'] ?? null),
            'modell' => $readStringOrNull($detail['modell'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];
    } elseif ($objektTyp === 'ausruestung') {
        $values = [
            'tasche' => $readBoolOrNull($detail['tasche'] ?? null),
            'beleuchtung' => $readBoolOrNull($detail['beleuchtung'] ?? null),
            'fesselung' => $readBoolOrNull($detail['fesselung'] ?? null),
            'kommunikation' => $readBoolOrNull($detail['kommunikation'] ?? null),
            'schutzausruestung' => $readBoolOrNull($detail['schutzausruestung'] ?? null),
            'sonstiges' => $readBoolOrNull($detail['sonstiges'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];

        $boolKeys = ['tasche', 'beleuchtung', 'fesselung', 'kommunikation', 'schutzausruestung', 'sonstiges'];
        foreach ($boolKeys as $key) {
            if (array_key_exists($key, $detail) && $detail[$key] !== null && $detail[$key] !== '' && $values[$key] === null) {
                $errors[$key] = 'invalid';
            }
        }
    } elseif ($objektTyp === 'fahrzeug') {
        $values = [
            'modell' => $readStringOrNull($detail['modell'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];
    } elseif ($objektTyp === 'inventar') {
        $values = [
            'art' => $readStringOrNull($detail['art'] ?? null),
            'modell' => $readStringOrNull($detail['modell'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];
    } elseif ($objektTyp === 'abzeichen') {
        $values = [
            'art' => $readStringOrNull($detail['art'] ?? null),
            'material' => $readStringOrNull($detail['material'] ?? null),
            'etui' => $readBoolOrNull($detail['etui'] ?? null),
            'urkunde' => $readBoolOrNull($detail['urkunde'] ?? null),
            'anmerkung' => $readStringOrNull($detail['anmerkung'] ?? null),
        ];

        if (array_key_exists('etui', $detail) && $detail['etui'] !== null && $detail['etui'] !== '' && $values['etui'] === null) {
            $errors['etui'] = 'invalid';
        }
        if (array_key_exists('urkunde', $detail) && $detail['urkunde'] !== null && $detail['urkunde'] !== '' && $values['urkunde'] === null) {
            $errors['urkunde'] = 'invalid';
        }
    } elseif ($objektTyp === 'sonstiges') {
        $values = [
            'beschreibung' => $readStringOrNull($detail['beschreibung'] ?? null),
        ];
    }

    return ['values' => $values, 'errors' => $errors];
}

function museum_format_exponat_detail(string $objektTyp, ?array $detailRow): ?array
{
    if (!is_array($detailRow)) {
        return null;
    }

    $detail = null;

    if ($objektTyp === 'uniform') {
        $detail = [
            'art' => $detailRow['art'] ?? null,
            'rang' => $detailRow['rang'] ?? null,
            'mannschaft' => array_key_exists('mannschaft', $detailRow) && $detailRow['mannschaft'] !== null ? (bool) $detailRow['mannschaft'] : null,
            'modell' => $detailRow['modell'] ?? null,
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'bewaffnung') {
        $detail = [
            'art' => $detailRow['art'] ?? null,
            'modell' => $detailRow['modell'] ?? null,
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'ausruestung') {
        $readBool = static function (array $row, string $key): ?bool {
            if (!array_key_exists($key, $row) || $row[$key] === null) {
                return null;
            }
            return (bool) $row[$key];
        };

        $detail = [
            'tasche' => $readBool($detailRow, 'tasche'),
            'beleuchtung' => $readBool($detailRow, 'beleuchtung'),
            'fesselung' => $readBool($detailRow, 'fesselung'),
            'kommunikation' => $readBool($detailRow, 'kommunikation'),
            'schutzausruestung' => $readBool($detailRow, 'schutzausruestung'),
            'sonstiges' => $readBool($detailRow, 'sonstiges'),
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'fahrzeug') {
        $detail = [
            'modell' => $detailRow['modell'] ?? null,
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'inventar') {
        $detail = [
            'art' => $detailRow['art'] ?? null,
            'modell' => $detailRow['modell'] ?? null,
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'abzeichen') {
        $detail = [
            'art' => $detailRow['art'] ?? null,
            'material' => $detailRow['material'] ?? null,
            'etui' => array_key_exists('etui', $detailRow) && $detailRow['etui'] !== null ? (bool) $detailRow['etui'] : null,
            'urkunde' => array_key_exists('urkunde', $detailRow) && $detailRow['urkunde'] !== null ? (bool) $detailRow['urkunde'] : null,
            'anmerkung' => $detailRow['anmerkung'] ?? null,
        ];
    } elseif ($objektTyp === 'sonstiges') {
        $detail = [
            'beschreibung' => $detailRow['beschreibung'] ?? null,
        ];
    }

    if (!is_array($detail)) {
        return null;
    }

    foreach ($detail as $value) {
        if ($value !== null) {
            return $detail;
        }
    }

    return null;
}

function museum_fetch_exponat(PDO $pdo, int $id): ?array
{
    $sql = <<<SQL
SELECT
  e.id,
  e.inventarnummer,
  e.titel,
  e.beschreibung,
  e.objekt_typ,
  e.kategorie_id,
  k.name AS kategorie_name,
  e.aktenzahl,
  e.epoche,
  e.herkunft,
  e.herkunft_jahr,
  e.herkunft_notiz,
  e.standort,
  e.raum,
  e.raum_detail,
  e.zustand,
  e.zustand_notiz,
  e.wert,
  e.wert_jahr,
  e.wert_schaetzer,
  e.wert_notiz,
  e.wert_versicherung,
  e.erstellt_am,
  e.aktualisiert_am,

  u.art        AS u_art,
  u.rang       AS u_rang,
  u.mannschaft AS u_mannschaft,
  u.modell     AS u_modell,
  u.anmerkung  AS u_anmerkung,

  b.art       AS b_art,
  b.modell    AS b_modell,
  b.anmerkung AS b_anmerkung,

  a.tasche            AS a_tasche,
  a.beleuchtung       AS a_beleuchtung,
  a.fesselung         AS a_fesselung,
  a.kommunikation     AS a_kommunikation,
  a.schutzausruestung AS a_schutzausruestung,
  a.sonstiges         AS a_sonstiges,
  a.anmerkung         AS a_anmerkung,

  f.modell    AS f_modell,
  f.anmerkung AS f_anmerkung,

  i.art       AS i_art,
  i.modell    AS i_modell,
  i.anmerkung AS i_anmerkung,

  ab.art       AS ab_art,
  ab.material  AS ab_material,
  ab.etui      AS ab_etui,
  ab.urkunde   AS ab_urkunde,
  ab.anmerkung AS ab_anmerkung,

  s.beschreibung AS s_beschreibung
FROM exponat e
LEFT JOIN kategorie k ON k.id = e.kategorie_id
LEFT JOIN exponat_uniform u ON u.exponat_id = e.id
LEFT JOIN exponat_bewaffnung b ON b.exponat_id = e.id
LEFT JOIN exponat_ausruestung a ON a.exponat_id = e.id
LEFT JOIN exponat_fahrzeug f ON f.exponat_id = e.id
LEFT JOIN exponat_inventar i ON i.exponat_id = e.id
LEFT JOIN exponat_abzeichen ab ON ab.exponat_id = e.id
LEFT JOIN exponat_sonstiges s ON s.exponat_id = e.id
WHERE e.id = :id
SQL;

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        return null;
    }

    return museum_format_exponat_row($row);
}

function museum_format_exponat_row(array $row): array
{
    $objektTyp = (string) ($row['objekt_typ'] ?? '');
    $detail = null;

    if ($objektTyp === 'uniform') {
        $detail = [
            'art' => $row['u_art'],
            'rang' => $row['u_rang'],
            'mannschaft' => $row['u_mannschaft'] === null ? null : (bool) $row['u_mannschaft'],
            'modell' => $row['u_modell'],
            'anmerkung' => $row['u_anmerkung'],
        ];
    } elseif ($objektTyp === 'bewaffnung') {
        $detail = [
            'art' => $row['b_art'],
            'modell' => $row['b_modell'],
            'anmerkung' => $row['b_anmerkung'],
        ];
    } elseif ($objektTyp === 'ausruestung') {
        $detail = [
            'tasche' => $row['a_tasche'] === null ? null : (bool) $row['a_tasche'],
            'beleuchtung' => $row['a_beleuchtung'] === null ? null : (bool) $row['a_beleuchtung'],
            'fesselung' => $row['a_fesselung'] === null ? null : (bool) $row['a_fesselung'],
            'kommunikation' => $row['a_kommunikation'] === null ? null : (bool) $row['a_kommunikation'],
            'schutzausruestung' => $row['a_schutzausruestung'] === null ? null : (bool) $row['a_schutzausruestung'],
            'sonstiges' => $row['a_sonstiges'] === null ? null : (bool) $row['a_sonstiges'],
            'anmerkung' => $row['a_anmerkung'],
        ];
    } elseif ($objektTyp === 'fahrzeug') {
        $detail = [
            'modell' => $row['f_modell'],
            'anmerkung' => $row['f_anmerkung'],
        ];
    } elseif ($objektTyp === 'inventar') {
        $detail = [
            'art' => $row['i_art'],
            'modell' => $row['i_modell'],
            'anmerkung' => $row['i_anmerkung'],
        ];
    } elseif ($objektTyp === 'abzeichen') {
        $detail = [
            'art' => $row['ab_art'],
            'material' => $row['ab_material'],
            'etui' => $row['ab_etui'] === null ? null : (bool) $row['ab_etui'],
            'urkunde' => $row['ab_urkunde'] === null ? null : (bool) $row['ab_urkunde'],
            'anmerkung' => $row['ab_anmerkung'],
        ];
    } elseif ($objektTyp === 'sonstiges') {
        $detail = [
            'beschreibung' => $row['s_beschreibung'],
        ];
    }

    if (is_array($detail)) {
        $allNull = true;
        foreach ($detail as $value) {
            if ($value !== null) {
                $allNull = false;
                break;
            }
        }
        if ($allNull) {
            $detail = null;
        }
    }

    $row['detail'] = $detail;

    unset(
        $row['u_art'],
        $row['u_rang'],
        $row['u_mannschaft'],
        $row['u_modell'],
        $row['u_anmerkung'],
        $row['b_art'],
        $row['b_modell'],
        $row['b_anmerkung'],
        $row['a_tasche'],
        $row['a_beleuchtung'],
        $row['a_fesselung'],
        $row['a_kommunikation'],
        $row['a_schutzausruestung'],
        $row['a_sonstiges'],
        $row['a_anmerkung'],
        $row['f_modell'],
        $row['f_anmerkung'],
        $row['i_art'],
        $row['i_modell'],
        $row['i_anmerkung'],
        $row['ab_art'],
        $row['ab_material'],
        $row['ab_etui'],
        $row['ab_urkunde'],
        $row['ab_anmerkung'],
        $row['s_beschreibung']
    );

    return $row;
}
