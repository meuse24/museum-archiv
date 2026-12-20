#requires -Version 7.0

[CmdletBinding()]
param(
    [ValidateSet('auto', 'weekly', 'monthly')]
    [string]$Mode = 'auto',
    [ValidateRange(1, 3650)]
    [int]$RetentionDays = 90,
    [string]$SshHost,
    [string]$SshUser,
    [ValidateRange(1, 65535)]
    [int]$SshPort,
    [string]$IdentityFile,
    [string]$RemoteAppRoot,
    [string]$RemoteBackupRoot,
    [string]$PhpExecutable,
    [string]$SshExecutable = 'ssh',
    [string]$ScpExecutable = 'scp',
    [switch]$PlanOnly
)

$ErrorActionPreference = 'Stop'
$repoRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$backupRoot = Join-Path $repoRoot 'backups'
$logRoot = Join-Path $backupRoot 'betrieb'
$downloadRoot = Join-Path $backupRoot 'world4you'
$effectiveMode = if ($Mode -eq 'auto') {
    if ((Get-Date).Day -le 7) { 'monthly' } else { 'weekly' }
} else {
    $Mode
}

. (Join-Path $PSScriptRoot 'world4you-config.ps1')
$config = Get-World4YouConfig
if (-not $PSBoundParameters.ContainsKey('SshHost')) { $SshHost = $config.HostName }
if (-not $PSBoundParameters.ContainsKey('SshUser')) { $SshUser = $config.UserName }
if (-not $PSBoundParameters.ContainsKey('IdentityFile')) { $IdentityFile = $config.KeyPath }
if (-not $PSBoundParameters.ContainsKey('SshPort')) { $SshPort = $config.Port }
if (-not $PSBoundParameters.ContainsKey('RemoteAppRoot')) { $RemoteAppRoot = $config.RemoteRoot }
if (-not $PSBoundParameters.ContainsKey('RemoteBackupRoot')) { $RemoteBackupRoot = $config.BackupRoot }
if (-not $PSBoundParameters.ContainsKey('PhpExecutable')) { $PhpExecutable = $config.Php }
Assert-World4YouTarget -Server $SshHost -Account $SshUser -Php $PhpExecutable -Paths @($RemoteAppRoot, $RemoteBackupRoot)

$sshTarget = "$SshUser@$SshHost"
# World4You und das Windows-OpenSSH in der Betriebsumgebung handeln in der
# Voreinstellung eine instabile MAC-Kombination aus. Diese explizite Auswahl
# ist dort live geprüft und verhindert sporadische "Corrupted MAC"-Abbrüche.
$transportArgs = @(
    '-p', [string]$SshPort,
    '-i', $IdentityFile,
    '-c', 'aes256-ctr',
    '-o', 'MACs=hmac-sha2-256',
    '-o', 'BatchMode=yes'
)
$snapshotCommand = "cd '$RemoteAppRoot' && $PhpExecutable api/bin/speicher-snapshot.php --ziel='$RemoteBackupRoot' --aufbewahrung=$RetentionDays"
$fullCheckCommand = "cd '$RemoteAppRoot' && $PhpExecutable api/bin/beilagen-pruefen.php --vollpruefung"
$steps = @(
    [ordered]@{ name = 'snapshot'; command = @($SshExecutable) + $transportArgs + @($sshTarget, $snapshotCommand) },
    [ordered]@{ name = 'download_and_verify'; command = @($ScpExecutable) + @('<snapshot>', '<protocol>', $downloadRoot) }
)
if ($effectiveMode -eq 'monthly') {
    $steps += [ordered]@{ name = 'full_check'; command = @($SshExecutable) + $transportArgs + @($sshTarget, $fullCheckCommand) }
}

if ($PlanOnly) {
    [ordered]@{
        environment = $config.Environment
        requested_mode = $Mode
        mode = $effectiveMode
        retention_days = $RetentionDays
        remote = $sshTarget
        remote_app_root = $RemoteAppRoot
        remote_backup_root = $RemoteBackupRoot
        local_download_root = $downloadRoot
        log_directory = $logRoot
        steps = $steps
    } | ConvertTo-Json -Depth 6
    exit 0
}

foreach ($executable in @($SshExecutable, $ScpExecutable)) {
    if (-not (Get-Command $executable -ErrorAction SilentlyContinue)) {
        throw "${executable}_not_found"
    }
}
if (-not (Test-Path -LiteralPath $IdentityFile -PathType Leaf)) {
    throw 'ssh_identity_file_not_found'
}

New-Item -ItemType Directory -Path $logRoot -Force | Out-Null
New-Item -ItemType Directory -Path $downloadRoot -Force | Out-Null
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
    transport = 'ssh'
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

function Invoke-JsonStep {
    param([string]$Name, [string]$Command, [string[]]$Arguments)
    $stepStarted = Get-Date
    $lines = @(& $Command @Arguments 2>&1 | ForEach-Object { $_.ToString() })
    $exitCode = $LASTEXITCODE
    $output = $lines -join "`n"
    $step = [ordered]@{
        name = $Name
        started_at = $stepStarted.ToString('o')
        completed_at = (Get-Date).ToString('o')
        exit_code = $exitCode
        output = $output
    }
    try {
        $jsonStart = $output.IndexOf('{')
        $jsonEnd = $output.LastIndexOf('}')
        if ($jsonStart -lt 0 -or $jsonEnd -lt $jsonStart) {
            throw 'json_block_missing'
        }
        $payload = $output.Substring($jsonStart, $jsonEnd - $jsonStart + 1) |
            ConvertFrom-Json -ErrorAction Stop
    } catch {
        $result.steps += $step
        Save-RunLog -State $result -Path $logPath
        throw "${Name}_invalid_json"
    }
    if ($exitCode -ne 0) {
        $result.steps += $step
        Save-RunLog -State $result -Path $logPath
        throw "${Name}_failed_$exitCode"
    }
    if (($payload.status -and $payload.status -ne 'ok') -or $payload.error) {
        $result.steps += $step
        Save-RunLog -State $result -Path $logPath
        throw "${Name}_reported_error"
    }
    if ($Name -eq 'full_check') {
        $step['findings'] = [int]$payload.count
        if ($step['findings'] -gt 0) {
            $result.attention_required = $true
        }
    }
    $result.steps += $step
    Save-RunLog -State $result -Path $logPath
    return $payload
}

function Assert-SafeRemoteArtifactPath {
    param([string]$Path, [string]$ExpectedRoot, [string]$ExpectedNamePattern)
    if (-not $Path.StartsWith("$ExpectedRoot/", [StringComparison]::Ordinal) -or
        [System.IO.Path]::GetFileName($Path) -notmatch $ExpectedNamePattern) {
        throw 'unsafe_remote_artifact_path'
    }
}

function Test-DownloadedSnapshot {
    param([string]$SnapshotRoot)
    $manifestPath = Join-Path $SnapshotRoot 'manifest.json'
    if (-not (Test-Path -LiteralPath $manifestPath -PathType Leaf)) {
        throw 'downloaded_manifest_missing'
    }
    $manifest = Get-Content -LiteralPath $manifestPath -Raw | ConvertFrom-Json -ErrorAction Stop
    $entries = @([ordered]@{
        path = [string]$manifest.datenbank.datei
        bytes = [long]$manifest.datenbank.bytes
        sha256 = [string]$manifest.datenbank.sha256
    })
    foreach ($attachment in @($manifest.beilagen)) {
        $entries += [ordered]@{
            path = [string]$attachment.path
            bytes = [long]$attachment.bytes
            sha256 = [string]$attachment.sha256
        }
    }
    $resolvedRoot = [System.IO.Path]::GetFullPath($SnapshotRoot) + [System.IO.Path]::DirectorySeparatorChar
    foreach ($entry in $entries) {
        if ([System.IO.Path]::IsPathRooted($entry.path) -or $entry.path -match '(^|[\\/])\.\.([\\/]|$)') {
            throw 'unsafe_manifest_path'
        }
        $filePath = [System.IO.Path]::GetFullPath((Join-Path $SnapshotRoot ($entry.path -replace '/', [System.IO.Path]::DirectorySeparatorChar)))
        if (-not $filePath.StartsWith($resolvedRoot, [StringComparison]::OrdinalIgnoreCase)) {
            throw 'unsafe_manifest_path'
        }
        $file = Get-Item -LiteralPath $filePath -ErrorAction Stop
        if ($file.Length -ne $entry.bytes) {
            throw "downloaded_size_mismatch_$($entry.path)"
        }
        $actualHash = (Get-FileHash -LiteralPath $filePath -Algorithm SHA256).Hash.ToLowerInvariant()
        if ($actualHash -ne $entry.sha256.ToLowerInvariant()) {
            throw "downloaded_checksum_mismatch_$($entry.path)"
        }
    }
    return $entries.Count
}

Push-Location $repoRoot
try {
    Save-RunLog -State $result -Path $logPath
    $snapshotPayload = Invoke-JsonStep -Name 'snapshot' -Command $SshExecutable -Arguments ($transportArgs + @($sshTarget, $snapshotCommand))
    $remoteSnapshot = [string]$snapshotPayload.snapshot
    $remoteProtocol = [string]$snapshotPayload.protokoll
    Assert-SafeRemoteArtifactPath -Path $remoteSnapshot -ExpectedRoot $RemoteBackupRoot -ExpectedNamePattern '^museum-snapshot-[0-9]{8}-[0-9]{6}$'
    Assert-SafeRemoteArtifactPath -Path $remoteProtocol -ExpectedRoot $RemoteBackupRoot -ExpectedNamePattern '^snapshot-lauf-[0-9]{8}-[0-9]{6}-[a-f0-9]{8}\.json$'

    $downloadStarted = Get-Date
    $scpArgs = @('-P', [string]$SshPort, '-i', $IdentityFile, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256', '-o', 'BatchMode=yes')
    $downloadLines = @(& $ScpExecutable @scpArgs -r "${sshTarget}:$remoteSnapshot" "${sshTarget}:$remoteProtocol" $downloadRoot 2>&1 | ForEach-Object { $_.ToString() })
    $downloadExitCode = $LASTEXITCODE
    if ($downloadExitCode -ne 0) {
        throw "snapshot_download_failed_$downloadExitCode"
    }
    $snapshotName = [System.IO.Path]::GetFileName($remoteSnapshot)
    $localSnapshot = Join-Path $downloadRoot $snapshotName
    $verifiedFiles = Test-DownloadedSnapshot -SnapshotRoot $localSnapshot
    $result.steps += [ordered]@{
        name = 'download_and_verify'
        started_at = $downloadStarted.ToString('o')
        completed_at = (Get-Date).ToString('o')
        exit_code = $downloadExitCode
        output = ($downloadLines -join "`n")
        snapshot = $localSnapshot
        verified_files = $verifiedFiles
    }
    Save-RunLog -State $result -Path $logPath

    if ($effectiveMode -eq 'monthly') {
        $null = Invoke-JsonStep -Name 'full_check' -Command $SshExecutable -Arguments ($transportArgs + @($sshTarget, $fullCheckCommand))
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
