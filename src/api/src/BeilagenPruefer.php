<?php
declare(strict_types=1);

final class BeilagenPruefer
{
    public function __construct(
        private PDO $pdo,
        private MuseumStorage $storage,
        private string $projectRoot,
    ) {}

    /** @return list<array<string, mixed>> */
    public function pruefen(bool $apply = false, ?int $now = null): array
    {
        $now ??= time();
        $stmt = $this->pdo->query('SELECT id, exponat_id, relativer_pfad, dateiname, pruefsumme, deleted_at, datei_fehlt FROM exponat_beilage ORDER BY id');
        $rows = $stmt->fetchAll();
        $byPath = [];
        $missingByChecksum = [];
        $findings = [];

        foreach ($rows as $row) {
            $path = (string) $row['relativer_pfad'] . (string) $row['dateiname'];
            $byPath[$path] = $row;
            if ($row['deleted_at'] !== null) {
                $deletedAt = strtotime((string) $row['deleted_at']);
                if ($deletedAt !== false && $deletedAt <= $now - 30 * 86400 && $this->storage->exists($path)) {
                    $findings[] = ['typ' => 'aufbewahrung_abgelaufen', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                    if ($apply) {
                        museum_beilage_journal($this->projectRoot, 'delete-expired-soft-delete', ['path' => $path, 'beilage_id' => (int) $row['id']]);
                        $this->storage->delete($path);
                    }
                }
                continue;
            }
            $actual = $this->storage->checksum($path);
            if ($actual === null) {
                $findings[] = ['typ' => 'datei_fehlt', 'beilage_id' => (int) $row['id'], 'path' => $path, 'aktion' => $apply ? 'markiert' : 'markieren'];
                if (is_string($row['pruefsumme']) && $row['pruefsumme'] !== '') {
                    $missingByChecksum[$row['pruefsumme']][] = $row;
                }
                if ($apply && !(bool) $row['datei_fehlt']) {
                    $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 1 WHERE id = :id')->execute(['id' => $row['id']]);
                }
                continue;
            }
            if ((bool) $row['datei_fehlt'] && $apply) {
                $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $row['id']]);
            }
            if (is_string($row['pruefsumme']) && $row['pruefsumme'] !== '' && !hash_equals($row['pruefsumme'], $actual)) {
                $findings[] = ['typ' => 'pruefsummenabweichung', 'beilage_id' => (int) $row['id'], 'path' => $path, 'erwartet' => $row['pruefsumme'], 'tatsaechlich' => $actual, 'aktion' => 'melden'];
            }
        }

        foreach ($this->storage->listFiles('beilagen') as $file) {
            $path = $file['path'];
            if (isset($byPath[$path])) {
                continue;
            }
            if (str_ends_with($path, '.tmp')) {
                if ($file['modified_at'] <= $now - 86400) {
                    $findings[] = ['typ' => 'alte_tempdatei', 'path' => $path, 'aktion' => $apply ? 'geloescht' : 'loeschen'];
                    if ($apply) {
                        museum_beilage_journal($this->projectRoot, 'delete-old-temp', ['path' => $path]);
                        $this->storage->delete($path);
                    }
                }
                continue;
            }
            $checksum = $this->storage->checksum($path);
            $match = $checksum !== null && !empty($missingByChecksum[$checksum]) ? array_shift($missingByChecksum[$checksum]) : null;
            if (is_array($match)) {
                $target = (string) $match['relativer_pfad'] . (string) $match['dateiname'];
                $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'checksum_treffer' => (int) $match['id'], 'aktion' => $apply ? 'wiederhergestellt' : 'wiederherstellen'];
                if ($apply) {
                    museum_beilage_journal($this->projectRoot, 'restore-by-checksum', ['from' => $path, 'to' => $target, 'beilage_id' => (int) $match['id']]);
                    $this->storage->move($path, $target);
                    $this->pdo->prepare('UPDATE exponat_beilage SET datei_fehlt = 0 WHERE id = :id')->execute(['id' => $match['id']]);
                }
                continue;
            }
            $target = '.verwaist/' . date('Ymd', $now) . '/' . museum_uuid_v4() . '.' . (pathinfo($path, PATHINFO_EXTENSION) ?: 'bin');
            $findings[] = ['typ' => 'verwaiste_datei', 'path' => $path, 'aktion' => $apply ? 'verschoben' : 'verschieben', 'ziel' => $target];
            if ($apply) {
                museum_beilage_journal($this->projectRoot, 'quarantine-orphan', ['from' => $path, 'to' => $target]);
                $this->storage->move($path, $target);
            }
        }

        return $findings;
    }
}
