#requires -Version 7.0

[CmdletBinding()]
param(
    [string]$DockerExecutable = 'docker'
)

$ErrorActionPreference = 'Stop'
$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$prepared = $false

if (-not (Get-Command $DockerExecutable -ErrorAction SilentlyContinue)) {
    throw 'docker_not_found'
}

Push-Location $repoRoot
try {
    $fixtureOutput = @(& $DockerExecutable compose exec -T -u www-data `
        -e MUSEUM_DB_NAME=museum_v2 backend php `
        /var/www/html/src/api/tests/e2e/fixture.php prepare 2>&1)
    if ($LASTEXITCODE -ne 0) {
        throw "e2e_fixture_prepare_failed: $($fixtureOutput -join "`n")"
    }
    $credentials = ($fixtureOutput -join "`n") | ConvertFrom-Json -ErrorAction Stop
    $prepared = $true

    $env:MUSEUM_E2E_USERNAME = [string] $credentials.username
    $env:MUSEUM_E2E_PASSWORD = [string] $credentials.password
    & $DockerExecutable compose --profile test build e2e
    if ($LASTEXITCODE -ne 0) {
        throw 'playwright_e2e_build_failed'
    }
    & $DockerExecutable compose --profile test run --rm --no-deps -T `
        -e MUSEUM_E2E_USERNAME -e MUSEUM_E2E_PASSWORD e2e
    $testExitCode = $LASTEXITCODE
    if ($testExitCode -ne 0) {
        throw "playwright_e2e_failed_$testExitCode"
    }
} finally {
    Remove-Item Env:MUSEUM_E2E_USERNAME -ErrorAction SilentlyContinue
    Remove-Item Env:MUSEUM_E2E_PASSWORD -ErrorAction SilentlyContinue
    if ($prepared) {
        & $DockerExecutable compose exec -T -u www-data `
            -e MUSEUM_DB_NAME=museum_v2 backend php `
            /var/www/html/src/api/tests/e2e/fixture.php cleanup
        if ($LASTEXITCODE -ne 0) {
            throw 'e2e_fixture_cleanup_failed'
        }
    }
    Pop-Location
}
