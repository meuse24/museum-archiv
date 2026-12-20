# Read literal UTF-8 values. Never evaluate shell expressions or export secrets to child processes.
function Get-World4YouConfig {
    param([string]$Path = (Join-Path $PSScriptRoot '..\..\.env.deployment'))

    if (-not (Test-Path -LiteralPath $Path -PathType Leaf)) {
        throw 'Lokale .env.deployment fehlt. .env.deployment.example kopieren und ausfuellen.'
    }
    $values = @{}
    $lineNumber = 0
    foreach ($line in [IO.File]::ReadLines((Resolve-Path -LiteralPath $Path).Path, [Text.Encoding]::UTF8)) {
        $lineNumber++
        if ($line -match '^\s*(#|$)') { continue }
        if ($line -cnotmatch '^([A-Z][A-Z0-9_]*)=(.*)$' -or $values.ContainsKey($Matches[1])) {
            throw "Ungueltige oder doppelte Einstellung in Zeile $lineNumber."
        }
        $values[$Matches[1]] = $Matches[2]
    }
    foreach ($name in 'HOST','PORT','USER','SSH_KEY','REMOTE_ROOT','BACKUP_ROOT','PHP','URL','ENVIRONMENT') {
        if ([string]::IsNullOrWhiteSpace($values["DEPLOY_$name"])) { throw "DEPLOY_$name fehlt." }
    }
    if ($values.DEPLOY_PORT -notmatch '^[0-9]{1,5}$' -or [int]$values.DEPLOY_PORT -lt 1 -or [int]$values.DEPLOY_PORT -gt 65535) {
        throw 'DEPLOY_PORT ist ungueltig.'
    }
    if ($values.DEPLOY_ENVIRONMENT -cnotin 'staging','production') { throw 'DEPLOY_ENVIRONMENT ist ungueltig.' }
    if ($values.DEPLOY_URL -notmatch '^https://[a-z0-9.-]+(:[0-9]+)?(/[a-z0-9._/-]*)?$') {
        throw 'DEPLOY_URL muss eine HTTPS-Basisadresse sein.'
    }
    # SSH-Skripte brauchen keine FTPS-Zugangsdaten.
    return [pscustomobject]@{
        HostName = $values.DEPLOY_HOST
        Port = [int]$values.DEPLOY_PORT
        UserName = $values.DEPLOY_USER
        KeyPath = $values.DEPLOY_SSH_KEY
        RemoteRoot = $values.DEPLOY_REMOTE_ROOT
        BackupRoot = $values.DEPLOY_BACKUP_ROOT
        Php = $values.DEPLOY_PHP
        Url = $values.DEPLOY_URL
        Environment = $values.DEPLOY_ENVIRONMENT
    }
}

function Assert-World4YouTarget {
    param([string]$Server, [string]$Account, [string]$Php, [string[]]$Paths)
    if ($Server -notmatch '^[A-Za-z0-9][A-Za-z0-9.-]*$' -or $Account -notmatch '^[A-Za-z0-9_][A-Za-z0-9._-]*$' -or
        $Php -notmatch '^(?:/(?:[A-Za-z0-9_-]+/)*)?[A-Za-z0-9][A-Za-z0-9._-]*$') {
        throw 'Ungueltiger Host, Benutzer oder PHP-Befehl.'
    }
    foreach ($path in $Paths) {
        if ($path -notmatch '^(/[A-Za-z0-9._-]+)+$' -or $path -match '(^|/)\.{1,2}(/|$)') {
            throw 'Ungueltiger Remote-Pfad.'
        }
    }
}
