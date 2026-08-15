<?php
declare(strict_types=1);

/**
 * Gemeinsame Vorbereitung fuer die Integrationstests, die sich anmelden.
 *
 * Die Anmeldung ist auf fuenf Versuche je Minute und IP begrenzt
 * (museum_apply_rate_limit('auth_login', 5, 60)). Das ist als Schutz gegen
 * Durchprobieren richtig - fuer eine Testreihe aber toedlich: alle Tests
 * kommen von 127.0.0.1, und ab dem sechsten Login innerhalb einer Minute
 * antwortet die API mit 429. Welcher Test es trifft, haengt daran, wie schnell
 * die Maschine ist. Genau solche Laeufe sagen nichts mehr aus.
 *
 * Der Zaehler wird deshalb vor dem Test zurueckgesetzt. Der Schutz selbst
 * bleibt unangetastet - er wird hier nur nicht mitgeprueft. Wer ihn pruefen
 * will, braucht einen eigenen Test, der die Grenze absichtlich reisst.
 */

/**
 * Setzt die Zaehler der Anfragebremse fuer die lokale Adresse zurueck.
 *
 * @param list<string> $scopes Bereiche, die der Test benutzt
 */
function museum_test_bremse_zuruecksetzen(array $scopes = ['auth', 'auth_login', 'auth_mail', 'auth_token', 'invitation_link']): void
{
    foreach ($scopes as $scope) {
        foreach (['127.0.0.1', '::1'] as $ip) {
            $datei = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'museum_rl_' . sha1($scope . '|' . $ip) . '.json';
            if (is_file($datei)) {
                @unlink($datei);
            }
        }
    }
}
