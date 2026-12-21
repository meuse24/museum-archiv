<?php
declare(strict_types=1);

/** Zerlegt ein SQL-Skript wie der mariadb-Client, inklusive DELIMITER-Bloecken. */
function museum_sql_anweisungen(string $sql): array
{
    $anweisungen = [];
    $delimiter = ';';
    $puffer = '';
    $laenge = strlen($sql);
    $zeilenanfang = true;
    for ($i = 0; $i < $laenge;) {
        if ($zeilenanfang && preg_match('/\G[ \t]*DELIMITER[ \t]+(\S+)[ \t]*(?:\r?\n|$)/Ai', $sql, $m, 0, $i)) {
            $delimiter = $m[1];
            $i += strlen($m[0]);
            continue;
        }
        $zeichen = $sql[$i];
        $naechstes = $sql[$i + 1] ?? '';
        if (($zeichen === '-' && $naechstes === '-' && preg_match('/\G--(?:\s|$)/A', $sql, $m, 0, $i)) || $zeichen === '#') {
            $ende = strpos($sql, "\n", $i);
            $i = $ende === false ? $laenge : $ende;
            continue;
        }
        if ($zeichen === '/' && $naechstes === '*') {
            $ende = strpos($sql, '*/', $i + 2);
            $i = $ende === false ? $laenge : $ende + 2;
            continue;
        }
        if ($zeichen === "'" || $zeichen === '"' || $zeichen === '`') {
            $start = $i++;
            while ($i < $laenge) {
                if ($sql[$i] === '\\' && $zeichen !== '`') { $i += 2; continue; }
                if ($sql[$i] === $zeichen) {
                    if (($sql[$i + 1] ?? '') === $zeichen) { $i += 2; continue; }
                    $i++;
                    break;
                }
                $i++;
            }
            $puffer .= substr($sql, $start, $i - $start);
            $zeilenanfang = false;
            continue;
        }
        if (substr_compare($sql, $delimiter, $i, strlen($delimiter)) === 0) {
            if (trim($puffer) !== '') { $anweisungen[] = trim($puffer); }
            $puffer = '';
            $i += strlen($delimiter);
            continue;
        }
        $puffer .= $zeichen;
        $zeilenanfang = $zeichen === "\n";
        $i++;
    }
    if (trim($puffer) !== '') { $anweisungen[] = trim($puffer); }
    return $anweisungen;
}

function museum_sql_ausfuehren(PDO $pdo, string $sql, bool $ohneLoeschen = false): void
{
    $anweisungen = museum_sql_anweisungen($sql);
    foreach ($anweisungen as $i => $anweisung) {
        // Auch bei gleichzeitigem Aufbau aus einem zweiten Webroot keine Tabellen ersetzen.
        if ($ohneLoeschen && preg_match('/^DROP\s+(TABLE|VIEW)\b/i', $anweisung)) { continue; }
        try {
            $stmt = $pdo->query($anweisung);
            // CALL kann mehrere Ergebnismengen liefern.
            do {
                if ($stmt->columnCount() > 0) { $stmt->fetchAll(); }
            } while ($stmt->nextRowset());
            $stmt->closeCursor();
        } catch (PDOException $e) {
            // Bei SIGNAL wird der folgende DROP sonst nie erreicht. Nur die
            // unmittelbar zuvor selbst angelegte Hilfsprozedur entfernen.
            if (preg_match('/^CALL (\w+)\(\)$/iD', $anweisung, $m)
                && str_starts_with($anweisungen[$i - 1] ?? '', "CREATE PROCEDURE $m[1]()")
                && ($anweisungen[$i + 1] ?? '') === "DROP PROCEDURE $m[1]") {
                $pdo->exec($anweisungen[$i + 1]);
            }
            throw $e;
        }
    }
}
