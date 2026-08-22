param(
    [string]$HostName = 'www48.world4you.com',
    [string]$UserName = 'meuse24',
    [string]$RemoteRoot = '/home/.sites/128/site639/web/archiv',
    [string]$KeyPath = "$env:USERPROFILE\.ssh\museum_world4you_rsa",
    [switch]$SkipBuild
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$distRoot = Join-Path $projectRoot 'dist'

if ($HostName -notmatch '^[A-Za-z0-9.-]+$' -or $UserName -notmatch '^[A-Za-z0-9._-]+$') {
    throw 'Ungueltiger SSH-Host oder Benutzername.'
}
if ($RemoteRoot -notmatch '^/[A-Za-z0-9._/-]+$') {
    throw 'Ungueltiger Remote-Pfad.'
}
$resolvedKey = (Resolve-Path -LiteralPath $KeyPath).Path

function Invoke-Checked([string]$Command, [string[]]$Arguments) {
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Command ist mit Exitcode $LASTEXITCODE fehlgeschlagen."
    }
}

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
$sshOptions = @('-p', '22', '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$scpOptions = @('-P', '22', '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$schemaCommand = "cd $RemoteRoot && php83 api/bin/migrate-email-auth.php --status"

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
