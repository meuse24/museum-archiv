<?php
declare(strict_types=1);

require_once __DIR__ . '/repository.php';

final class NummernkreisService extends MuseumRepository
{
    public function naechsteObjektnummer(): string
    {
        $darfWiederholen = !$this->connection()->inTransaction();

        for ($versuch = 1; $versuch <= 5; $versuch++) {
            try {
                return $this->transaction(fn (PDO $pdo): string => $this->vergeben($pdo));
            } catch (PDOException $e) {
                if (!$darfWiederholen || $versuch === 5 || !$this->istVoruebergehenderSperrfehler($e)) {
                    throw $e;
                }

                usleep(random_int(1_000, 10_000));
            }
        }

        throw new LogicException('Unerreichbarer Zustand bei der Nummernvergabe');
    }

    private function vergeben(PDO $pdo): string
    {
        $jahr = (int) $pdo->query('SELECT YEAR(CURDATE())')->fetchColumn();
        if ($jahr < 1900 || $jahr > 9999) {
            throw new RuntimeException('Ungueltiges Datenbankjahr fuer den Nummernkreis');
        }

        $kreis = 'objekt-' . $jahr;
        $praefix = 'EXP-' . $jahr . '-';

        $insert = $pdo->prepare(
            'INSERT IGNORE INTO nummernkreis (kreis, praefix, letzter_wert, stellen) '
            . 'VALUES (:kreis, :praefix, 0, 4)'
        );
        $insert->execute(['kreis' => $kreis, 'praefix' => $praefix]);

        $select = $pdo->prepare(
            'SELECT praefix, letzter_wert, stellen '
            . 'FROM nummernkreis WHERE kreis = :kreis FOR UPDATE'
        );
        $select->execute(['kreis' => $kreis]);
        $row = $select->fetch();
        if (!is_array($row)) {
            throw new RuntimeException('Nummernkreis konnte nicht gesperrt werden: ' . $kreis);
        }

        $wert = (int) $row['letzter_wert'] + 1;
        $stellen = (int) $row['stellen'];
        if ($stellen < 1) {
            throw new RuntimeException('Ungueltige Stellenzahl im Nummernkreis: ' . $kreis);
        }

        $update = $pdo->prepare(
            'UPDATE nummernkreis SET letzter_wert = :wert WHERE kreis = :kreis'
        );
        $update->execute(['wert' => $wert, 'kreis' => $kreis]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Nummernkreis konnte nicht aktualisiert werden: ' . $kreis);
        }

        return (string) $row['praefix'] . str_pad((string) $wert, $stellen, '0', STR_PAD_LEFT);
    }

    private function istVoruebergehenderSperrfehler(PDOException $e): bool
    {
        $driverCode = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;
        return $driverCode === 1205 || $driverCode === 1213;
    }
}
