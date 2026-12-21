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
    # Leeres Ziel: Profile, Zugriffssperre, Datenbankschema, Kataloge und Admin anlegen.
    [switch]$InitialInstall,
    # Nur solange unter DEPLOY_URL noch nichts erreichbar ist.
    [switch]$SkipHttpCheck,
    # Release-ID des aktiven Deployments: Vorversion pruefen und wiederherstellen.
    [ValidatePattern('^[0-9]{8}-[0-9]{6}-[0-9a-f]{8}$')][string]$Rollback,
    # Release-ID eines abgebrochenen Deployments: Sperre und Reste entfernen.
    [ValidatePattern('^[0-9]{8}-[0-9]{6}-[0-9a-f]{8}$')][string]$Unlock
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$distRoot = Join-Path $projectRoot 'dist'

if ($CheckOnly -and $InitialInstall) { throw '-CheckOnly und -InitialInstall schliessen sich aus.' }
if (($Rollback -or $Unlock) -and ($CheckOnly -or $InitialInstall -or ($Rollback -and $Unlock))) {
    throw '-Rollback und -Unlock sind weder miteinander noch mit -CheckOnly oder -InitialInstall kombinierbar.'
}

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

$steps = if ($Unlock) { @('unlock') } elseif ($Rollback) {
    @('check_previous', 'rollback')
    if (-not $SkipHttpCheck) { 'http_check' }
    'finish'
} else {
    @('prepare', 'upload')
    if ($InitialInstall) { 'create_missing_config', 'validate_admin', 'initialize_empty_database' }
    'check_release'
    if ($CheckOnly) { 'discard' } else {
        'activate'
        'check_live'
        if (-not $SkipHttpCheck) { 'http_check' }
        if ($InitialInstall) { 'create_admin' }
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
        build = -not ($SkipBuild -or $Rollback -or $Unlock)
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
$releaseId = if ($Rollback) { $Rollback } elseif ($Unlock) { $Unlock } else {
    (Get-Date).ToString('yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
}
$stage = "$RemoteRoot/.deploy/$releaseId"
# Gehoert zu genau diesem Aufruf. Zwei Rollbacks desselben Releases duerfen sich
# weder die Sperre teilen noch gegenseitig das laufende Skript ueberschreiben.
$operationId = [Guid]::NewGuid().ToString('N')
$remoteScript = "$RemoteRoot/.deploy/release-$operationId.sh"

function Invoke-Remote([string]$Command) {
    Invoke-Checked 'ssh' ($sshOptions + @($sshTarget, $Command))
}

function Invoke-Release([string]$Action, [string]$Extra = '') {
    Invoke-Remote ("sh '$remoteScript' $Action '$RemoteRoot' $releaseId $operationId $Extra".TrimEnd())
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
    if ($SkipBuild) {
        & node (Join-Path $PSScriptRoot 'quellstand.mjs')
        if ($LASTEXITCODE -ne 0) { throw 'Das Paket ist veraltet, bitte ohne -SkipBuild neu bauen.' }
    }
    $manifest = Join-Path $distRoot 'release.sha256'
    if (-not (Test-Path -LiteralPath $manifest -PathType Leaf)) {
        throw 'dist/release.sha256 fehlt. Das Paket ist veraltet oder unvollstaendig, bitte ohne -SkipBuild neu bauen.'
    }
    # VITE_BASE steckt fest im Paket und muss zur Zieladresse passen.
    $basePath = ([Uri]$config.Url).AbsolutePath.TrimEnd('/')
    if (-not [IO.File]::ReadAllText((Join-Path $distRoot 'index.html')).Contains("src=`"$basePath/assets/")) {
        throw "Das Paket wurde fuer einen anderen Pfad gebaut als DEPLOY_URL ($basePath/). VITE_BASE pruefen."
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
    foreach ($part in 'assets', 'api', 'database', 'dino', 'config', 'uploads') {
        foreach ($file in Get-ChildItem -LiteralPath (Join-Path $distRoot $part) -Recurse -File -Force) {
            $name = $file.FullName.Substring($distRoot.Length + 1).Replace('\', '/')
            if (-not $listed.ContainsKey($name)) { throw "Unerwartete Datei im Deployment-Paket: $name" }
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

# Vollstaendig lesbares JSON mit der Struktur des Katalogs. Auch eine angehaengte PHP-Warnung faellt auf.
function Test-CatalogJson([string]$Body) {
    if ($Body -notmatch '^\s*\[') { return $false }
    try { $parsed = ConvertFrom-Json -InputObject $Body -ErrorAction Stop } catch { return $false }
    $entries = @($parsed | ForEach-Object { $_ })
    return $entries.Count -gt 0 -and -not ($entries | Where-Object { -not $_.id -or -not $_.code })
}

# WarnOnOpenPaths gilt beim Rollback: Aeltere Releases kennen die zentrale Sperre nicht.
# Daran darf die Rueckkehr zu einer funktionierenden Version nicht scheitern.
function Test-LiveApplication([string]$IndexHtml, [switch]$WarnOnOpenPaths) {
    $baseUrl = $config.Url.TrimEnd('/')
    $expected = [regex]::Match($IndexHtml, 'assets/[A-Za-z0-9._-]+\.js').Value
    if (-not $expected) { throw 'Einstiegsskript in index.html nicht gefunden.' }
    $problem = ''
    foreach ($attempt in 1..3) {
        if ($attempt -gt 1) { Start-Sleep -Seconds 3 }
        $page = Get-HttpResponse "$baseUrl/"
        $script = Get-HttpResponse "$baseUrl/$expected"
        $api = Get-HttpResponse "$baseUrl/api/v1/kataloge/index.php?_path=zuordnungen"
        $problem = if ($page.Status -ne '200' -or -not $page.Body.Contains($expected)) {
            "Startseite liefert nicht das erwartete Release (HTTP $($page.Status))."
        } elseif ($script.Status -ne '200') {
            "Einstiegsskript nicht abrufbar (HTTP $($script.Status))."
        } elseif ($api.Status -ne '200') {
            "API oder Datenbank antwortet nicht (HTTP $($api.Status))."
        } elseif (-not (Test-CatalogJson $api.Body)) {
            'Katalog-API liefert kein gueltiges JSON.'
        } else { '' }
        if (-not $problem) { break }
    }
    if ($problem) { throw $problem }
    # Gemessen wird der Status: Eine ausgefuehrte PHP-Datei antwortet mit 200 und leerem Inhalt.
    $open = @(foreach ($path in '.deploy/aktuell', 'config/db.profile.php', 'database/v2/01_ddl.sql', 'uploads/deployment-probe.txt') {
        $status = (Get-HttpResponse "$baseUrl/$path").Status
        if ($status -ne '403') { "$path (HTTP $status)" }
    })
    if ($open) {
        $message = "Interne Dateien sind nicht mit 403 gesperrt: $($open -join ', ')."
        if (-not $WarnOnOpenPaths) { throw $message }
        Write-Warning $message
    }
}

Write-Host "Ziel: $($config.Environment) / $($config.Url)"

if ($Unlock) {
    Send-ReleaseScript
    Invoke-Release 'freigeben'
    Write-Host "Sperre von $Unlock ist aufgehoben."
    exit 0
}

if ($Rollback) {
    Send-ReleaseScript
    Invoke-Release 'rollback-vorbereiten'
    $switched = $false
    try {
        Write-Host 'Pruefe die Vorversion gegen Konfiguration und Datenbank ...'
        Invoke-Release 'vorversion-pruefen' "'$PhpExecutable' $($config.Environment)"
        Write-Host 'Schalte zurueck ...'
        $switched = $true
        Invoke-Release 'zurueck'
        if (-not $SkipHttpCheck) {
            Write-Host 'Pruefe Startseite, API und Zugriffssperren ueber HTTPS ...'
            $index = @(& ssh @sshOptions $sshTarget "cat '$RemoteRoot/index.html'") -join "`n"
            if ($LASTEXITCODE -ne 0) { throw 'index.html der Vorversion ist nicht lesbar.' }
            Test-LiveApplication $index -WarnOnOpenPaths
        }
    } catch {
        $cause = $_.Exception.Message
        try {
            if ($switched) {
                Write-Host 'Die Vorversion funktioniert nicht. Aktiviere wieder das bisherige Release ...'
                Invoke-Release 'aktivieren'
            }
            Invoke-Release 'freigeben'
        } catch {
            throw "$cause Auch das Wiederherstellen ist fehlgeschlagen. Zuerst -Unlock $Rollback, danach den Stand pruefen."
        }
        throw "Rollback abgebrochen, der bisherige Stand ist aktiv. $cause"
    }
    Invoke-Release 'verwerfen'
    Write-Host "Vorversion von $Rollback ist wieder aktiv. Datenbankmigrationen wurden nicht zurueckgenommen."
    exit 0
}

$adminFile = Join-Path $projectRoot 'src\config\admin.remote.php'
if ($InitialInstall -and -not (Test-Path -LiteralPath $adminFile -PathType Leaf)) {
    throw 'src/config/admin.remote.php fehlt. admin.remote.example.php kopieren und das Admin-Konto eintragen.'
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
        # Enthaelt das Passwort: nur fuer das eigene Konto lesbar und gleich nach dem Anlegen geloescht.
        Invoke-Remote "mkdir -m 700 '$stage/zugang'"
        Send-Files @($adminFile) "$stage/zugang/admin.php"
        Invoke-Remote "'$PhpExecutable' '$stage/neu/api/bin/create-admin.php' --konfiguration='$stage/zugang/admin.php' --pruefen"
    }

    Write-Host 'Pruefe Paket, Betriebsart, Konfiguration, Medienablage und Datenbank ...'
    Invoke-Release 'pruefen' "'$PhpExecutable' $($config.Environment) $(if ($InitialInstall) { 'leer' } else { 'erreichbar' })"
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
        Write-Host 'Pruefe Startseite, API und Zugriffssperren ueber HTTPS ...'
        Test-LiveApplication ([IO.File]::ReadAllText((Join-Path $distRoot 'index.html')))
    }
    if ($InitialInstall) {
        Write-Host 'Lege das Admin-Konto an ...'
        Invoke-Remote "cd '$RemoteRoot' && '$PhpExecutable' api/bin/create-admin.php --nur-neu --konfiguration='$stage/zugang/admin.php' && rm -rf '$stage/zugang'"
    }
} catch {
    $cause = $_.Exception.Message
    if ($activated) {
        Write-Host 'Fehler nach dem Umschalten. Stelle die Vorversion wieder her ...'
        try {
            Invoke-Release 'zurueck'
        } catch {
            throw "$cause Auch der Rollback ist fehlgeschlagen. Eine vorhandene Vorversion liegt unter $stage/alt. Zuerst -Unlock $releaseId, ist danach noch das neue Release aktiv: -Rollback $releaseId"
        }
    }
    if ($prepared) {
        try { Invoke-Release 'verwerfen' } catch { Write-Warning "Release-Ordner $stage und Sperre konnten nicht entfernt werden. Danach: -Unlock $releaseId" }
    }
    if ($InitialInstall) { throw "Erstinstallation abgebrochen. Datenbank und Konfiguration werden nicht zurueckgesetzt. $cause" }
    throw "Deployment abgebrochen, der bisherige Stand ist aktiv. $cause"
}

try { Invoke-Release 'abschliessen' } catch { Write-Warning "Alte Release-Ordner oder die Sperre konnten nicht entfernt werden. Danach: -Unlock $releaseId" }
Write-Host 'Deployment erfolgreich abgeschlossen.'
if (-not $InitialInstall) { Write-Host "Zurueck zur Vorversion: -Rollback $releaseId" }
