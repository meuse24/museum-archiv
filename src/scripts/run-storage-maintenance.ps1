#requires -Version 7.0

[CmdletBinding()]
param(
    [ValidateSet('auto', 'weekly', 'monthly')]
    [string]$Mode = 'auto',
    [ValidateRange(1, 3650)]
    [int]$RetentionDays = 90,
    [string]$DockerExecutable = 'docker',
    [switch]$PlanOnly
)

$ErrorActionPreference = 'Stop'
$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$backupRoot = Join-Path $repoRoot 'backups'
$logRoot = Join-Path $backupRoot 'betrieb'
$containerBackupRoot = '/var/www/html/backups'
$effectiveMode = if ($Mode -eq 'auto') {
    if ((Get-Date).Day -le 7) { 'monthly' } else { 'weekly' }
} else {
    $Mode
}

# docker-compose.yml setzt fuer den Entwicklungsstack feste lokale
# Verbindungswerte. Diese MUSEUM_DB_*-Variablen haben in pdo.php Vorrang vor
# db.remote.php und muessen fuer einen echten Providerlauf ausdruecklich leer
# sein. Sonst wuerde der Runner trotz Profil "remote" die lokale MariaDB
# sichern und den falschen Stand als erfolgreichen Snapshot protokollieren.
$remoteDatabaseArgs = @(
    '-e', 'MUSEUM_DB_PROFILE=remote',
    '-e', 'MUSEUM_DB_HOST=',
    '-e', 'MUSEUM_DB_PORT=',
    '-e', 'MUSEUM_DB_NAME=',
    '-e', 'MUSEUM_DB_USER=',
    '-e', 'MUSEUM_DB_PASS='
)

$snapshotArgs = @('compose', 'run', '--rm', '-T') + $remoteDatabaseArgs + @(
    '-e', 'MUSEUM_STORAGE_PROFILE=remote',
    'backend', 'php', 'api/bin/speicher-snapshot.php',
    "--ziel=$containerBackupRoot", "--aufbewahrung=$RetentionDays"
)
$fullCheckArgs = @('compose', 'run', '--rm', '-T', '-u', 'www-data') + $remoteDatabaseArgs + @(
    '-e', 'MUSEUM_STORAGE_PROFILE=remote',
    'backend', 'php', 'api/bin/beilagen-pruefen.php', '--vollpruefung'
)

$steps = @(
    [ordered]@{ name = 'snapshot'; command = @($DockerExecutable) + $snapshotArgs }
)
if ($effectiveMode -eq 'monthly') {
    $steps += [ordered]@{ name = 'full_check'; command = @($DockerExecutable) + $fullCheckArgs }
}

if ($PlanOnly) {
    [ordered]@{
        requested_mode = $Mode
        mode = $effectiveMode
        retention_days = $RetentionDays
        working_directory = $repoRoot
        log_directory = $logRoot
        steps = $steps
    } | ConvertTo-Json -Depth 6
    exit 0
}

if (-not (Get-Command $DockerExecutable -ErrorAction SilentlyContinue)) {
    throw 'docker_not_found'
}
New-Item -ItemType Directory -Path $logRoot -Force | Out-Null
$lockPath = Join-Path $logRoot '.speicherbetrieb.lock'
$lockHandle = $null
try {
    $lockHandle = [System.IO.File]::Open(
        $lockPath,
        [System.IO.FileMode]::OpenOrCreate,
        [System.IO.FileAccess]::ReadWrite,
        [System.IO.FileShare]::None
    )
} catch [System.IO.IOException] {
    [Console]::Error.WriteLine((
        [ordered]@{
            status = 'error'
            error = 'storage_maintenance_already_running'
            lock = $lockPath
        } | ConvertTo-Json -Compress
    ))
    exit 1
}

$started = Get-Date
$runId = $started.ToString('yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
$logPath = Join-Path $logRoot "speicherbetrieb-$runId.json"
$result = [ordered]@{
    schema_version = 1
    run_id = $runId
    requested_mode = $Mode
    mode = $effectiveMode
    status = 'running'
    started_at = $started.ToString('o')
    completed_at = $null
    retention_days = $RetentionDays
    attention_required = $false
    steps = @()
    error = $null
}

function Save-RunLog {
    param([System.Collections.IDictionary]$State, [string]$Path)
    $temporary = "$Path.$([Guid]::NewGuid().ToString('N')).tmp"
    try {
        $State | ConvertTo-Json -Depth 8 | Set-Content -LiteralPath $temporary -Encoding utf8
        Move-Item -LiteralPath $temporary -Destination $Path -Force
    } finally {
        if (Test-Path -LiteralPath $temporary) {
            Remove-Item -LiteralPath $temporary -Force
        }
    }
}

function Invoke-LoggedDockerStep {
    param([string]$Name, [string[]]$Arguments)
    $stepStarted = Get-Date
    $lines = @(& $DockerExecutable @Arguments 2>&1 | ForEach-Object { $_.ToString() })
    $exitCode = $LASTEXITCODE
    $step = [ordered]@{
        name = $Name
        started_at = $stepStarted.ToString('o')
        completed_at = (Get-Date).ToString('o')
        exit_code = $exitCode
        output = ($lines -join "`n")
    }
    try {
        # Docker Compose schreibt Statuszeilen teils auf stderr, obwohl das
        # aufgerufene PHP-Kommando korrektes JSON auf stdout liefert. Im Log
        # bleibt die Rohausgabe erhalten; ausgewertet wird ihr JSON-Block.
        $jsonStart = $step.output.IndexOf('{')
        $jsonEnd = $step.output.LastIndexOf('}')
        if ($jsonStart -lt 0 -or $jsonEnd -lt $jsonStart) {
            throw 'json_block_missing'
        }
        $payloadText = $step.output.Substring($jsonStart, $jsonEnd - $jsonStart + 1)
        $payload = $payloadText | ConvertFrom-Json -ErrorAction Stop
    } catch {
        $result.steps += $step
        Save-RunLog -State $result -Path $logPath
        throw "$Name`_invalid_json"
    }
    if (($payload.status -and $payload.status -ne 'ok') -or $payload.error) {
        $result.steps += $step
        Save-RunLog -State $result -Path $logPath
        throw "$Name`_reported_error"
    }
    if ($Name -eq 'full_check') {
        $step['findings'] = [int]$payload.count
        if ($step['findings'] -gt 0) {
            $result.attention_required = $true
        }
    }
    $result.steps += $step
    Save-RunLog -State $result -Path $logPath
    if ($exitCode -ne 0) {
        throw "$Name`_failed_$exitCode"
    }
}

Push-Location $repoRoot
try {
    Save-RunLog -State $result -Path $logPath
    Invoke-LoggedDockerStep -Name 'snapshot' -Arguments $snapshotArgs
    if ($effectiveMode -eq 'monthly') {
        Invoke-LoggedDockerStep -Name 'full_check' -Arguments $fullCheckArgs
    }
    $result.status = $result.attention_required ? 'warning' : 'ok'
    $result.completed_at = (Get-Date).ToString('o')
    Save-RunLog -State $result -Path $logPath
    Write-Output ($result | ConvertTo-Json -Depth 8)
    exit ($result.attention_required ? 2 : 0)
} catch {
    $result.status = 'error'
    $result.completed_at = (Get-Date).ToString('o')
    $result.error = $_.Exception.Message
    Save-RunLog -State $result -Path $logPath
    [Console]::Error.WriteLine(($result | ConvertTo-Json -Depth 8))
    exit 1
} finally {
    Pop-Location
    if ($null -ne $lockHandle) {
        $lockHandle.Dispose()
    }
}
