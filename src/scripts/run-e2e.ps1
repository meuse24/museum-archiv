#requires -Version 7.0

[CmdletBinding()]
param(
    [string]$DockerExecutable = 'docker'
)

$ErrorActionPreference = 'Stop'
$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$prepared = $false
$backendOverrideAttempted = $false
$e2eComposeArgs = @('compose', '-f', 'docker-compose.yml', '-f', 'docker-compose.e2e.yml')

if (-not (Get-Command $DockerExecutable -ErrorAction SilentlyContinue)) {
    throw 'docker_not_found'
}

Push-Location $repoRoot
try {
    # Die Fixture baut die eigene Datenbank museum_e2e neu auf und braucht dafuer
    # Root-Zugang. Der Wert geht nur per Prozessumgebung an docker, nie als Argument.
    $rootLine = Get-Content -LiteralPath (Join-Path $repoRoot '.env') -Encoding utf8 |
        Where-Object { $_ -match '^MUSEUM_DB_ROOT_PASSWORD=' } | Select-Object -First 1
    if (-not $rootLine) {
        throw 'e2e_root_password_missing: MUSEUM_DB_ROOT_PASSWORD fehlt in .env'
    }
    $env:MUSEUM_TEST_DB_ROOT_PASS = ($rootLine -split '=', 2)[1]

    # Die Browser-Suite teilt sich ueber den Frontend-Proxy eine Quell-IP und
    # braucht deshalb ein hoeheres allgemeines Limit. Die Standardkonfiguration
    # wird im finally-Block auch nach einem fehlgeschlagenen Lauf wiederhergestellt.
    $backendOverrideAttempted = $true
    & $DockerExecutable @e2eComposeArgs up -d --force-recreate backend
    if ($LASTEXITCODE -ne 0) {
        throw 'e2e_backend_start_failed'
    }

    # Datenbank und Ablage kommen aus docker-compose.e2e.yml (museum_e2e).
    $fixtureOutput = @(& $DockerExecutable compose exec -T -u www-data `
        -e MUSEUM_TEST_DB_ROOT_PASS backend php `
        /var/www/html/src/api/tests/e2e/fixture.php prepare 2>&1)
    if ($LASTEXITCODE -ne 0) {
        throw "e2e_fixture_prepare_failed: $($fixtureOutput -join "`n")"
    }
    Remove-Item Env:MUSEUM_TEST_DB_ROOT_PASS -ErrorAction SilentlyContinue
    $credentials = ($fixtureOutput -join "`n") | ConvertFrom-Json -ErrorAction Stop
    $prepared = $true

    $env:MUSEUM_E2E_USERNAME = [string] $credentials.username
    $env:MUSEUM_E2E_PASSWORD = [string] $credentials.password
    & $DockerExecutable @e2eComposeArgs --profile test build e2e
    if ($LASTEXITCODE -ne 0) {
        throw 'playwright_e2e_build_failed'
    }
    & $DockerExecutable @e2eComposeArgs --profile test run --rm --no-deps -T `
        -e MUSEUM_E2E_USERNAME -e MUSEUM_E2E_PASSWORD e2e
    $testExitCode = $LASTEXITCODE
    if ($testExitCode -ne 0) {
        throw "playwright_e2e_failed_$testExitCode"
    }
} finally {
    $finalizationErrors = [System.Collections.Generic.List[string]]::new()
    Remove-Item Env:MUSEUM_E2E_USERNAME -ErrorAction SilentlyContinue
    Remove-Item Env:MUSEUM_E2E_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:MUSEUM_TEST_DB_ROOT_PASS -ErrorAction SilentlyContinue
    if ($prepared) {
        # Laeuft noch gegen das umgelenkte E2E-Backend, erst danach wird es zurueckgesetzt.
        & $DockerExecutable compose exec -T -u www-data backend php `
            /var/www/html/src/api/tests/e2e/fixture.php cleanup
        if ($LASTEXITCODE -ne 0) {
            $finalizationErrors.Add('e2e_fixture_cleanup_failed')
        }
    }
    if ($backendOverrideAttempted) {
        & $DockerExecutable compose up -d --force-recreate backend
        if ($LASTEXITCODE -ne 0) {
            $finalizationErrors.Add('e2e_backend_restore_failed')
        }
    }
    Pop-Location
    if ($finalizationErrors.Count -gt 0) {
        throw ($finalizationErrors -join ', ')
    }
}
