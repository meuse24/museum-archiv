param(
    [string]$HostName,
    [string]$UserName,
    [string]$RemoteRoot,
    [string]$KeyPath,
    [switch]$SkipBuild,
    [ValidateRange(1, 65535)][int]$SshPort,
    [string]$PhpExecutable,
    [switch]$PlanOnly
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$distRoot = Join-Path $projectRoot 'dist'

. (Join-Path $PSScriptRoot 'world4you-config.ps1')
$config = Get-World4YouConfig
if (-not $PSBoundParameters.ContainsKey('HostName')) { $HostName = $config.HostName }
if (-not $PSBoundParameters.ContainsKey('UserName')) { $UserName = $config.UserName }
if (-not $PSBoundParameters.ContainsKey('RemoteRoot')) { $RemoteRoot = $config.RemoteRoot }
if (-not $PSBoundParameters.ContainsKey('KeyPath')) { $KeyPath = $config.KeyPath }
if (-not $PSBoundParameters.ContainsKey('SshPort')) { $SshPort = $config.Port }
if (-not $PSBoundParameters.ContainsKey('PhpExecutable')) { $PhpExecutable = $config.Php }
Assert-World4YouTarget -Server $HostName -Account $UserName -Php $PhpExecutable -Paths @($RemoteRoot)
$resolvedKey = (Resolve-Path -LiteralPath $KeyPath).Path

function Invoke-Checked([string]$Command, [string[]]$Arguments) {
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Command ist mit Exitcode $LASTEXITCODE fehlgeschlagen."
    }
}

if ($PlanOnly) {
    [ordered]@{
        environment = $config.Environment
        url = $config.Url
        host_name = $HostName
        port = $SshPort
        remote_root = $RemoteRoot
        build = -not $SkipBuild
        steps = @('schema_check', 'upload', 'replace_dino', 'schema_check')
    } | ConvertTo-Json
    exit 0
}

Write-Host "Deployment: $($config.Environment) / $($config.Url)"
if (-not $SkipBuild) {
    Push-Location (Join-Path $projectRoot 'src\client')
    try {
        Invoke-Checked 'npm' @('run', 'build')
    } finally {
        Pop-Location
    }
}

$required = @(
    'index.html',
    'assets',
    'api',
    'dino\index.html',
    'database\v2\01_ddl.sql',
    'database\v2\03_verify.sql',
    'database\v2\migrations\20260815_01_email_auth_expand.sql',
    'database\v2\migrations\20260815_02_email_auth_enforce.sql'
)
foreach ($relativePath in $required) {
    if (-not (Test-Path -LiteralPath (Join-Path $distRoot $relativePath))) {
        throw "Deployment-Paket unvollstaendig: $relativePath fehlt."
    }
}

$sshTarget = "$UserName@$HostName"
$sshOptions = @('-p', [string]$SshPort, '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$scpOptions = @('-P', [string]$SshPort, '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$schemaCommand = "cd $RemoteRoot && $PhpExecutable api/bin/migrate-email-auth.php --status"

Write-Host 'Pruefe produktives Datenbankschema vor dem Upload ...'
Invoke-Checked 'ssh' ($sshOptions + @($sshTarget, $schemaCommand))

Write-Host 'Uebertrage Anwendung ohne config/ und uploads/ ...'
foreach ($file in @('index.html', '.htaccess', 'favicon.png', 'logo.png')) {
    $source = Join-Path $distRoot $file
    if (Test-Path -LiteralPath $source) {
        Invoke-Checked 'scp' ($scpOptions + @($source, "${sshTarget}:$RemoteRoot/$file"))
    }
}
# scp ergaenzt nur und loescht nie. Ohne diesen Schritt bleiben Altdateien
# frueherer Spielstaende dauerhaft oeffentlich erreichbar und koennen von
# zwischengespeicherten Dokumenten weiter geladen werden. Der Guard stellt
# sicher, dass wirklich das Anwendungsverzeichnis getroffen wird, bevor
# rekursiv geloescht wird; das Verzeichnis wird unmittelbar danach neu
# hochgeladen.
Write-Host 'Ersetze das Spielverzeichnis dino/ vollstaendig ...'
$dinoReset = "test -f '$RemoteRoot/index.html' || { echo 'Kein Anwendungsverzeichnis unter $RemoteRoot' >&2; exit 1; }; rm -rf -- '$RemoteRoot/dino'"
Invoke-Checked 'ssh' ($sshOptions + @($sshTarget, $dinoReset))

foreach ($directory in @('assets', 'api', 'database', 'dino')) {
    $source = Join-Path $distRoot $directory
    if (Test-Path -LiteralPath $source) {
        Invoke-Checked 'scp' ($scpOptions + @('-r', $source, "${sshTarget}:$RemoteRoot/"))
    }
}

Write-Host 'Pruefe produktives Datenbankschema nach dem Upload ...'
Invoke-Checked 'ssh' ($sshOptions + @($sshTarget, $schemaCommand))
Write-Host 'Deployment erfolgreich abgeschlossen.'
