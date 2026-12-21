#requires -Version 7.3

# Gesamttest fuer deploy-world4you.ps1 gegen einen nachgebauten Webspace in Docker.
# Beruehrt weder den echten Server noch .env.deployment. Benoetigt die laufende
# lokale Docker-Umgebung; die Testdatenbank museum_test wird neu aufgebaut.

$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $false
$repoRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$work = Join-Path ([IO.Path]::GetTempPath()) ('museum-deploy-' + [Guid]::NewGuid().ToString('N').Substring(0, 8))
$container = 'museum-deploy-test-' + [Guid]::NewGuid().ToString('N').Substring(0, 8)
$web = '/srv/web/archiv'
# Das Skript muss unter Windows PowerShell 5.1 und PowerShell 7 laufen, deshalb abwechselnd.
$shells = @('pwsh') + @(if (Get-Command powershell -ErrorAction SilentlyContinue) { 'powershell' })
$script:runs = 0

function Invoke-Tool([string]$Command, [string[]]$Arguments) {
    $output = @(& $Command @Arguments 2>&1 | ForEach-Object { $_.ToString() })
    if ($LASTEXITCODE -ne 0) { throw "$Command fehlgeschlagen:`n$($output -join "`n")" }
    return $output
}

function Get-EnvValue([string]$Name) {
    $line = Get-Content -LiteralPath (Join-Path $repoRoot '.env') | Where-Object { $_ -match "^$Name=" } | Select-Object -First 1
    if (-not $line) { throw "$Name fehlt in .env" }
    return ($line -split '=', 2)[1]
}

function Invoke-Server([string]$Command) {
    return (Invoke-Tool 'docker' @('exec', '-u', 'deploy', $container, 'sh', '-c', "cd $web && $Command")) -join "`n"
}

function Start-Deployment([string]$Script, [string[]]$Arguments) {
    $script:runs++
    $log = Join-Path $work "lauf-$($script:runs)"
    $process = Start-Process -FilePath $shells[$script:runs % $shells.Count] -PassThru -NoNewWindow `
        -ArgumentList (@('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$(Join-Path $work "src/scripts/$Script")`"") + $Arguments) `
        -RedirectStandardOutput "$log.out" -RedirectStandardError "$log.err"
    $null = $process.Handle
    return [pscustomobject]@{ Process = $process; Log = $log }
}

function Wait-Deployment($Run) {
    if (-not $Run.Process.WaitForExit(180000)) { $Run.Process.Kill($true); throw 'Deployment haengt.' }
    $Run.Process.WaitForExit()
    $text = (Get-Content -LiteralPath "$($Run.Log).out", "$($Run.Log).err") -join "`n"
    return [pscustomobject]@{ Ok = $Run.Process.ExitCode -eq 0; Text = $text -replace '\x1b\[[0-9;]*m', '' }
}

function Assert-Deployment([string]$Name, [bool]$Success, [string]$Expected, [string[]]$Arguments, [string]$Script = 'ok.ps1') {
    $result = Wait-Deployment (Start-Deployment $Script $Arguments)
    Assert-That $Name ($result.Ok -eq $Success -and $result.Text.Contains($Expected)) $result.Text
}

function Assert-That([string]$Name, [bool]$Condition, [string]$Details = '') {
    if (-not $Condition) { throw "FAIL  $Name`n$Details" }
    Write-Host "PASS  $Name"
}

function Get-ActiveRelease { return Invoke-Server 'cat .deploy/aktuell' }

Push-Location $repoRoot
try {
    & node (Join-Path $PSScriptRoot 'quellstand.mjs') 2>$null
    if ($LASTEXITCODE -ne 0) {
        Write-Host 'Baue das Paket ...'
        $null = Invoke-Tool 'docker' @('compose', 'exec', '-T', 'frontend', 'npm', 'run', 'build')
    }
    Write-Host 'Baue Testdatenbank und Test-Webspace ...'
    $env:MUSEUM_TEST_DB_ROOT_PASS = Get-EnvValue 'MUSEUM_DB_ROOT_PASSWORD'
    try {
        $null = Invoke-Tool 'docker' @('compose', 'exec', '-T', '-u', 'www-data', '-e', 'MUSEUM_TEST_DB_ROOT_PASS',
            'backend', 'php', '/var/www/html/src/api/tests/run.php', '--filter=deployment')
    } finally {
        Remove-Item Env:MUSEUM_TEST_DB_ROOT_PASS
    }
    $null = Invoke-Tool 'docker' @('build', '-q', '-t', 'museum-deploy-test', 'docker/deploy-test')

    # Arbeitskopie ohne Zugangsdaten des echten Servers
    $null = New-Item -ItemType Directory -Path $work
    # Das tar aus Git Bash haelt C: fuer einen Hostnamen.
    $tar = if ($IsWindows) { "$env:SystemRoot\System32\tar.exe" } else { 'tar' }
    $null = Invoke-Tool $tar @('-cf', "$work/paket.tar", '--exclude=node_modules', '--exclude=test-results',
        '--exclude=playwright-report', '--exclude=src/config/*.remote.php', '--exclude=src/config/*.local.php', 'src', 'dist')
    $null = Invoke-Tool $tar @('-xf', "$work/paket.tar", '-C', $work)
    $null = Invoke-Tool 'ssh-keygen' @('-q', '-t', 'ed25519', '-N', '', '-f', "$work/key")

    $networks = @(Invoke-Tool 'docker' @('inspect', '-f', '{{range $name, $_ := .NetworkSettings.Networks}}{{$name}}{{end}}',
        (Invoke-Tool 'docker' @('compose', 'ps', '-q', 'backend') | Select-Object -Last 1)))
    $null = Invoke-Tool 'docker' @('run', '-d', '--name', $container, '--network', $networks[-1],
        '-p', '127.0.0.1::22', '-p', '127.0.0.1::443',
        '-e', "DEPLOY_TEST_KEY=$((Get-Content -LiteralPath "$work/key.pub" -Raw).Trim())", 'museum-deploy-test')
    $sshPort = (@(Invoke-Tool 'docker' @('port', $container, '22'))[0] -split ':')[-1]
    $httpsPort = (@(Invoke-Tool 'docker' @('port', $container, '443'))[0] -split ':')[-1]
    $deadline = (Get-Date).AddSeconds(60)
    do {
        & docker exec $container sh -c 'pidof sshd >/dev/null && curl -sk -o /dev/null https://localhost/' 2>$null
        if ($LASTEXITCODE -eq 0) { break }
        if ((Get-Date) -gt $deadline) { throw 'Test-Webspace startet nicht.' }
        Start-Sleep -Milliseconds 200
    } while ($true)

    Set-Content -LiteralPath "$work/.env.deployment" -Value @(
        'DEPLOY_HOST=127.0.0.1', "DEPLOY_PORT=$sshPort", 'DEPLOY_USER=deploy', "DEPLOY_SSH_KEY=$work/key",
        "DEPLOY_REMOTE_ROOT=$web", 'DEPLOY_BACKUP_ROOT=/srv/backup', 'DEPLOY_PHP=/usr/local/bin/php',
        "DEPLOY_URL=https://localhost:$httpsPort/archiv", 'DEPLOY_ENVIRONMENT=production')

    # Nur in der Kopie: eigene known_hosts. ok.ps1 akzeptiert zusaetzlich das selbstsignierte
    # Zertifikat, im Original scheitert daran die HTTPS-Pruefung. Das loest gezielt Rollbacks aus.
    $source = [IO.File]::ReadAllText("$work/src/scripts/deploy-world4you.ps1")
    $mac = "'MACs=hmac-sha2-256')"
    if (-not $source.Contains($mac) -or -not $source.Contains('--silent')) { throw 'Testkopie passt nicht mehr zum Skript.' }
    $source = $source.Replace($mac, "'MACs=hmac-sha2-256', '-o', 'StrictHostKeyChecking=no', '-o', 'LogLevel=ERROR', '-o', 'UserKnownHostsFile=$($work.Replace('\', '/'))/known_hosts')")
    [IO.File]::WriteAllText("$work/src/scripts/zertifikat.ps1", $source)
    [IO.File]::WriteAllText("$work/src/scripts/ok.ps1", $source.Replace('--silent', '--silent --insecure'))
    # Meldet eine offene Datei, als fehlte die Zugriffssperre.
    if (-not $source.Contains("'database/v2/01_ddl.sql'")) { throw 'Testkopie passt nicht mehr zum Skript.' }
    [IO.File]::WriteAllText("$work/src/scripts/offen.ps1", $source.Replace('--silent', '--silent --insecure').Replace("'database/v2/01_ddl.sql'", "'favicon.png'"))

    Assert-Deployment 'Aktualisierung ohne Installation abgelehnt' $false '-InitialInstall verwenden' @('-SkipBuild')
    Assert-Deployment 'Erstinstallation ohne Admin-Konto abgelehnt' $false 'admin.remote.php fehlt' @('-SkipBuild', '-InitialInstall')
    Copy-Item -LiteralPath "$work/src/config/admin.remote.example.php" -Destination "$work/src/config/admin.remote.php"
    Assert-Deployment 'Unausgefuelltes Admin-Konto abgelehnt' $false 'MUSEUM_ADMIN_PASSWORD' @('-SkipBuild', '-InitialInstall')
    Set-Content -LiteralPath "$work/src/config/admin.remote.php" -Value "<?php return ['username' => 'deploytest', 'email' => 'deploytest@example.com', 'password' => 'deploy-test-1'];"
    Assert-Deployment 'Erstinstallation ohne Datenbankzugang abgelehnt' $false 'db.remote.php fehlt' @('-SkipBuild', '-InitialInstall')
    $database = "<?php return ['host' => 'mariadb', 'port' => '3306', 'name' => 'museum_test', 'user' => '$(Get-EnvValue 'MUSEUM_DB_USER')', 'pass' => '$(Get-EnvValue 'MUSEUM_DB_PASSWORD')'];"
    $database | & docker exec -i -u deploy $container sh -c "cat > $web/config/db.remote.php"
    # Nur die reservierte Testdatenbank leeren. Die Rechte des Testbenutzers bleiben erhalten.
    $null = Invoke-Tool 'docker' @('compose', 'exec', '-T', 'mariadb', 'sh', '-c',
        'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE museum_test; CREATE DATABASE museum_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"')
    $null = Invoke-Server 'mkdir -p uploads/beilagen && touch uploads/beilagen/probe'
    Assert-Deployment 'Belegte Ablage vor Datenbankaufbau abgelehnt' $false 'liegen bereits Dateien' @('-SkipBuild', '-InitialInstall')
    $null = Invoke-Server 'rm uploads/beilagen/probe'
    Assert-Deployment 'Aufbau aus leerer Datenbank vor HTTPS-Fehler' $false 'Datenbank mit Grundkatalogen aufgebaut' @('-SkipBuild', '-InitialInstall') 'zertifikat.ps1'
    Assert-Deployment 'Erstinstallation nach Abbruch' $true 'Vorhandene Datenbank geprueft' @('-SkipBuild', '-InitialInstall')
    $login = Invoke-Server 'curl -sk -o /dev/null -w "%{http_code}" -H "Content-Type: application/json" -d "{\"username\":\"deploytest\",\"password\":\"deploy-test-1\"}" "https://localhost/archiv/api/v1/auth/index.php?_path=login"; find .deploy -name zugang'
    Assert-That 'Admin-Konto ist angelegt, seine Datei ist geloescht' ($login -eq '200') $login
    Assert-Deployment 'Rollback nach Erstinstallation abgelehnt' $false 'Keine Vorversion' @('-Rollback', (Get-ActiveRelease))
    $codes = Invoke-Server 'for p in .deploy/aktuell config/db.remote.php CONFIG/db.remote.php database/v2/01_ddl.sql database uploads/x.pdf api/src/pdo.php api/bin/create-admin.php api/vendor/autoload.php; do curl -sk -o /dev/null -w "%{http_code} " https://localhost/archiv/$p; done'
    Assert-That 'Interne Verzeichnisse antworten mit 403' ($codes.Trim() -eq ((@('403') * 9) -join ' ')) $codes
    $null = Invoke-Server 'test -f index.html && echo alt > api/altdatei.php'
    Assert-Deployment 'CheckOnly' $true 'nicht veraendert' @('-SkipBuild', '-CheckOnly')

    $first = Get-ActiveRelease
    Assert-Deployment 'Gescheiterte HTTPS-Pruefung stellt die Vorversion her' $false 'bisherige Stand ist aktiv' @('-SkipBuild') 'zertifikat.ps1'
    Assert-That 'Vorversion ist aktiv, Sperre ist frei' ((Get-ActiveRelease) -eq $first -and
        (Invoke-Server 'test -f api/altdatei.php && test ! -e .deploy/sperre && echo ok') -eq 'ok')

    Assert-Deployment 'Offene interne Datei stellt die Vorversion her' $false 'nicht mit 403 gesperrt: favicon.png' @('-SkipBuild') 'offen.ps1'
    # Wie beim Provider: PHP haengt eine Warnung an die Antwort an.
    $null = Invoke-Server 'echo "<?php register_shutdown_function(fn() => print(chr(10) . chr(87) . chr(97) . chr(114)));" > /srv/web/warnung.php && echo "php_value auto_prepend_file /srv/web/warnung.php" > /srv/web/.htaccess'
    Assert-Deployment 'Angehaengte PHP-Ausgabe stellt die Vorversion her' $false 'kein gueltiges JSON' @('-SkipBuild')
    $null = Invoke-Server 'rm /srv/web/.htaccess /srv/web/warnung.php'
    Assert-That 'Vorversion ist weiterhin aktiv' ((Get-ActiveRelease) -eq $first)

    # Rollback desselben Releases, waehrend dessen HTTPS-Pruefung noch wiederholt wird
    $pending = Start-Deployment 'zertifikat.ps1' @('-SkipBuild')
    $deadline = (Get-Date).AddSeconds(90)
    while (($active = Get-ActiveRelease) -eq $first) {
        if ($pending.Process.HasExited -or (Get-Date) -gt $deadline) { throw 'Release wurde nie aktiviert.' }
        Start-Sleep -Milliseconds 100
    }
    Assert-Deployment 'Rollback waehrend der Abnahme abgelehnt' $false 'anderes Deployment laeuft' @('-Rollback', $active)
    Assert-That 'Laufendes Deployment endet geordnet' ((Wait-Deployment $pending).Text.Contains('bisherige Stand ist aktiv'))

    $pair = @(1, 2 | ForEach-Object { Start-Deployment 'ok.ps1' @('-SkipBuild') }) | ForEach-Object { Wait-Deployment $_ }
    Assert-That 'Von zwei Deployments gewinnt genau eines' (@($pair | Where-Object Ok).Count -eq 1) ($pair.Text -join "`n---`n")
    Assert-That 'Altdatei ist entfernt' ((Invoke-Server 'test ! -e api/altdatei.php && echo ok') -eq 'ok')
    $second = Get-ActiveRelease
    Assert-Deployment 'Untaugliche Vorversion wird zurueckgenommen' $false 'Rollback abgebrochen' @('-Rollback', $second) 'zertifikat.ps1'
    Assert-That 'Bisheriges Release bleibt aktiv' ((Get-ActiveRelease) -eq $second)
    $pair = @(1, 2 | ForEach-Object { Start-Deployment 'offen.ps1' @('-Rollback', $second) }) | ForEach-Object { Wait-Deployment $_ }
    Assert-That 'Von zwei gleichen Rollbacks gewinnt genau einer' (@($pair | Where-Object Ok).Count -eq 1) ($pair.Text -join "`n---`n")
    Assert-That 'Offene Datei ist beim Rollback nur eine Warnung' (($pair.Text -join '').Contains('nicht mit 403 gesperrt')) ($pair.Text -join "`n---`n")
    Assert-That 'Vorversion ist vollstaendig zurueck' ((Get-ActiveRelease) -eq $first -and
        (Invoke-Server 'test -f index.html && test -f api/altdatei.php && test ! -e .deploy/sperre && echo ok') -eq 'ok')

    $stale = '20260101-000000-aaaaaaaa'
    $null = Invoke-Server "echo '$stale beef' > .deploy/sperre"
    Assert-Deployment 'Haengende Sperre blockiert' $false "-Unlock $stale" @('-SkipBuild', '-CheckOnly')
    Assert-Deployment 'Unlock' $true 'aufgehoben' @('-Unlock', $stale)

    $settings = Get-Content -LiteralPath "$work/.env.deployment" -Raw
    Set-Content -LiteralPath "$work/.env.deployment" -Value $settings.Replace('=production', '=staging')
    Assert-Deployment 'Falsche Betriebsart abgelehnt' $false 'Betriebsart passt nicht' @('-SkipBuild')
    Set-Content -LiteralPath "$work/.env.deployment" -Value $settings.Replace('/archiv' + [Environment]::NewLine + 'DEPLOY_ENV', '/museum' + [Environment]::NewLine + 'DEPLOY_ENV')
    Assert-Deployment 'Falscher Anwendungspfad abgelehnt' $false 'VITE_BASE' @('-SkipBuild')
    Set-Content -LiteralPath "$work/.env.deployment" -Value $settings

    Set-Content -LiteralPath "$work/dist/uploads/beilage.pdf" -Value 'privat'
    Assert-Deployment 'Lokale Beilage im Paket abgelehnt' $false 'uploads/beilage.pdf' @('-SkipBuild', '-InitialInstall')
    Remove-Item -LiteralPath "$work/dist/uploads/beilage.pdf"
    Add-Content -LiteralPath "$work/dist/config/db.profile.php" -Value 'x'
    Assert-Deployment 'Veraenderte Vorgabe abgelehnt' $false 'config/db.profile.php' @('-SkipBuild')
    Add-Content -LiteralPath "$work/src/api/v1/auth/index.php" -Value 'x'
    Assert-Deployment 'Veraltetes Paket abgelehnt' $false 'Paket ist veraltet' @('-SkipBuild')
    Write-Host 'Alle Deployment-Tests bestanden.'
} finally {
    Pop-Location
    & docker rm -f $container *> $null
    if (Test-Path -LiteralPath $work) { Remove-Item -LiteralPath $work -Recurse -Force }
}
