param(
    [string]$HostName,
    [string]$UserName,
    [string]$RemoteRoot,
    [string]$KeyPath,
    [switch]$SkipBuild,
    [ValidateRange(1, 65535)][int]$SshPort,
    [string]$PhpExecutable,
    # Nur lokale Einstellungen anzeigen, keine Verbindung.
    [switch]$PlanOnly,
    # Release hochladen und gegen Konfiguration und Datenbank des Servers pruefen, aber nicht umschalten.
    [switch]$CheckOnly,
    # Leeres Ziel: fehlende Profile und die Zugriffssperre fuer uploads/ anlegen.
    [switch]$InitialInstall,
    # Nur solange unter DEPLOY_URL noch nichts erreichbar ist.
    [switch]$SkipHttpCheck,
    # Release-ID eines aktiven Deployments: Vorversion wiederherstellen.
    [ValidatePattern('^[0-9]{8}-[0-9]{6}-[0-9a-f]{8}$')][string]$Rollback
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$distRoot = Join-Path $projectRoot 'dist'

if ($CheckOnly -and $InitialInstall) { throw '-CheckOnly und -InitialInstall schliessen sich aus.' }
if ($Rollback -and ($CheckOnly -or $InitialInstall)) { throw '-Rollback ist nicht mit -CheckOnly oder -InitialInstall kombinierbar.' }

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

$steps = if ($Rollback) { @('rollback') } else {
    @('prepare', 'upload')
    if ($InitialInstall) { 'create_missing_config' }
    'check_release'
    if ($CheckOnly) { 'discard' } else {
        'activate'
        'check_live'
        if (-not $SkipHttpCheck) { 'http_check' }
        'finish'
    }
}
if ($PlanOnly) {
    [ordered]@{
        environment = $config.Environment
        url = $config.Url
        host_name = $HostName
        port = $SshPort
        remote_root = $RemoteRoot
        build = -not ($SkipBuild -or $Rollback)
        steps = @($steps)
        note = 'Nur lokale Einstellungen. Den Server prueft -CheckOnly.'
    } | ConvertTo-Json
    exit 0
}

function Invoke-Checked([string]$Command, [string[]]$Arguments) {
    & $Command @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Command ist mit Exitcode $LASTEXITCODE fehlgeschlagen."
    }
}

$sshTarget = "$UserName@$HostName"
$sshOptions = @('-p', [string]$SshPort, '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$scpOptions = @('-P', [string]$SshPort, '-i', $resolvedKey, '-c', 'aes256-ctr', '-o', 'MACs=hmac-sha2-256')
$releaseId = if ($Rollback) { $Rollback } else {
    (Get-Date).ToString('yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
}
$stage = "$RemoteRoot/.deploy/$releaseId"
$remoteScript = "$RemoteRoot/.deploy/release.sh"

function Invoke-Remote([string]$Command) {
    Invoke-Checked 'ssh' ($sshOptions + @($sshTarget, $Command))
}

function Invoke-Release([string]$Action, [string]$Extra = '') {
    Invoke-Remote ("sh '$remoteScript' $Action '$RemoteRoot' $releaseId $Extra".TrimEnd())
}

function Send-ReleaseScript {
    Invoke-Remote "test -d '$RemoteRoot' && mkdir -p '$RemoteRoot/.deploy'"
    Send-Files @((Join-Path $PSScriptRoot 'world4you-release.sh')) $remoteScript
}

function Send-Files([string[]]$Sources, [string]$Target) {
    Invoke-Checked 'scp' ($scpOptions + @('-r') + $Sources + @("${sshTarget}:$Target"))
}

# Get-FileHash fehlt, wenn PowerShell 5.1 aus einer PowerShell-7-Sitzung startet.
function Get-Sha256([string]$Path) {
    $sha = [Security.Cryptography.SHA256]::Create()
    $stream = [IO.File]::OpenRead($Path)
    try {
        return [BitConverter]::ToString($sha.ComputeHash($stream)).Replace('-', '').ToLowerInvariant()
    } finally {
        $stream.Dispose()
        $sha.Dispose()
    }
}

# Aendert nichts am Server. Ein veraltetes oder halb gebautes dist/ faellt hier auf.
function Assert-Package {
    $manifest = Join-Path $distRoot 'release.sha256'
    if (-not (Test-Path -LiteralPath $manifest -PathType Leaf)) {
        throw 'dist/release.sha256 fehlt. Das Paket ist veraltet oder unvollstaendig, bitte ohne -SkipBuild neu bauen.'
    }
    $listed = @{}
    foreach ($line in [IO.File]::ReadLines($manifest)) {
        $hash, $name = $line -split '  ', 2
        $listed[$name] = $true
        $file = Join-Path $distRoot $name
        if (-not (Test-Path -LiteralPath $file -PathType Leaf) -or
            (Get-Sha256 $file) -ne $hash) {
            throw "Deployment-Paket unvollstaendig oder veraendert: $name"
        }
    }
    # Zusaetzliche Dateien wuerden sonst ungeprueft mit hochgeladen.
    foreach ($part in 'assets', 'api', 'database', 'dino') {
        foreach ($file in Get-ChildItem -LiteralPath (Join-Path $distRoot $part) -Recurse -File -Force) {
            $name = $file.FullName.Substring($distRoot.Length + 1).Replace('\', '/')
            if (-not $listed.ContainsKey($name)) { throw "Unerwartete Datei im Deployment-Paket: $name" }
        }
    }
    foreach ($name in 'config\db.profile.php', 'config\storage.profile.php', 'config\debug.php', 'uploads\.htaccess') {
        if (-not (Test-Path -LiteralPath (Join-Path $distRoot $name) -PathType Leaf)) {
            throw "Deployment-Paket unvollstaendig: $name fehlt."
        }
    }
}

function Get-HttpResponse([string]$Url) {
    # curl statt Invoke-WebRequest: gleiches Verhalten in PowerShell 5.1 und 7.
    $curl = if ($env:OS -eq 'Windows_NT') { 'curl.exe' } else { 'curl' }
    $lines = @(& $curl --silent --max-time 30 --write-out '\n%{http_code}' $Url)
    return [pscustomobject]@{
        Status = [string]$lines[-1]
        Body = ($lines | Select-Object -SkipLast 1) -join "`n"
    }
}

function Test-LiveApplication {
    $baseUrl = $config.Url.TrimEnd('/')
    $expected = [regex]::Match([IO.File]::ReadAllText((Join-Path $distRoot 'index.html')), 'assets/[A-Za-z0-9._-]+\.js').Value
    if (-not $expected) { throw 'Einstiegsskript in dist/index.html nicht gefunden.' }
    $problem = ''
    foreach ($attempt in 1..3) {
        if ($attempt -gt 1) { Start-Sleep -Seconds 3 }
        $page = Get-HttpResponse "$baseUrl/"
        $script = Get-HttpResponse "$baseUrl/$expected"
        $api = Get-HttpResponse "$baseUrl/api/v1/kataloge/index.php?_path=zuordnungen"
        $problem = if ($page.Status -ne '200' -or -not $page.Body.Contains($expected)) {
            "Startseite liefert nicht das neue Release (HTTP $($page.Status))."
        } elseif ($script.Status -ne '200') {
            "Einstiegsskript nicht abrufbar (HTTP $($script.Status))."
        } elseif ($api.Status -ne '200' -or $api.Body -notmatch '^\s*[\[{]') {
            "API oder Datenbank antwortet nicht (HTTP $($api.Status))."
        } else { '' }
        if (-not $problem) { break }
    }
    if ($problem) { throw $problem }
    # Kein Rollback: Die Sperre haengt am Server, nicht am Release.
    $uploads = Get-HttpResponse "$baseUrl/uploads/deployment-probe.txt"
    if ($uploads.Status -ne '403') {
        Write-Warning "uploads/ antwortet mit HTTP $($uploads.Status) statt 403. Zugriffssperre in uploads/.htaccess pruefen."
    }
}

Write-Host "Ziel: $($config.Environment) / $($config.Url)"

if ($Rollback) {
    Send-ReleaseScript
    Invoke-Release 'zurueck'
    Invoke-Release 'verwerfen'
    Write-Host "Vorversion von $Rollback ist wieder aktiv. Datenbankmigrationen wurden nicht zurueckgenommen."
    exit 0
}

if (-not $SkipBuild) {
    Push-Location (Join-Path $projectRoot 'src\client')
    try {
        Invoke-Checked 'npm' @('run', 'build')
    } finally {
        Pop-Location
    }
}
Assert-Package

$activated = $false
$prepared = $false
try {
    Write-Host "Bereite Release $releaseId vor ..."
    Send-ReleaseScript
    Invoke-Release 'vorbereiten' $(if ($InitialInstall) { 'erstinstallation' } else { 'aktualisierung' })
    $prepared = $true

    Write-Host 'Uebertrage das Release neben die laufende Anwendung ...'
    $parts = 'index.html', '.htaccess', 'favicon.png', 'logo.png', 'assets', 'api', 'database', 'dino'
    Send-Files @($parts | ForEach-Object { Join-Path $distRoot $_ }) "$stage/neu/"
    Send-Files @(Join-Path $distRoot 'release.sha256') "$stage/release.sha256"
    if ($InitialInstall) {
        Write-Host 'Lege fehlende Profile und die Zugriffssperre an ...'
        Invoke-Remote "mkdir '$stage/vorgaben'"
        Send-Files @((Join-Path $distRoot 'config'), (Join-Path $distRoot 'uploads')) "$stage/vorgaben/"
        Invoke-Release 'grundkonfiguration'
    }

    Write-Host 'Pruefe Paket, Betriebsart, Konfiguration und Datenbank ...'
    Invoke-Release 'pruefen' "'$PhpExecutable' $($config.Environment)"
    if ($CheckOnly) {
        Invoke-Release 'verwerfen'
        Write-Host 'Pruefung erfolgreich. Die laufende Anwendung wurde nicht veraendert.'
        exit 0
    }

    Write-Host 'Schalte um ...'
    # Vor dem Aufruf setzen: Reisst die Verbindung ab, ist der Stand unbekannt.
    $activated = $true
    Invoke-Release 'aktivieren'
    Invoke-Remote "cd '$RemoteRoot' && '$PhpExecutable' api/bin/deployment-check.php --umgebung=$($config.Environment)"
    if (-not $SkipHttpCheck) {
        Write-Host 'Pruefe Startseite, API und Beilagensperre ueber HTTPS ...'
        Test-LiveApplication
    }
} catch {
    $cause = $_.Exception.Message
    if ($activated) {
        Write-Host 'Fehler nach dem Umschalten. Stelle die Vorversion wieder her ...'
        try {
            Invoke-Release 'zurueck'
        } catch {
            throw "$cause Auch der Rollback ist fehlgeschlagen. Die Vorversion liegt unter $stage/alt. Erneut versuchen: -Rollback $releaseId"
        }
    }
    if ($prepared) {
        try { Invoke-Release 'verwerfen' } catch { Write-Warning "Release-Ordner $stage konnte nicht entfernt werden." }
    }
    throw "Deployment abgebrochen, der bisherige Stand ist aktiv. $cause"
}

try { Invoke-Release 'abschliessen' } catch { Write-Warning 'Alte Release-Ordner konnten nicht entfernt werden.' }
Write-Host "Deployment erfolgreich abgeschlossen. Zurueck zur Vorversion: -Rollback $releaseId"
