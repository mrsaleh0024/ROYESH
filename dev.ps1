param(
    [ValidateSet('start', 'watch', 'db')]
    [string]$Mode = 'start'
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

if ($Mode -ne 'db') {
    # Keep the lock for the lifetime of this PowerShell process, including startup.
    $newDevInstance = $false
    $devInstance = [Threading.Mutex]::new($true, 'Local\ROYESH.Dev.8000', [ref]$newDevInstance)
    if (-not $newDevInstance) {
        Write-Error 'ROYESH is already starting or running. Use the existing dev window.'
    }

    $listeners = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
    if ($listeners.Port -contains 8000) {
        Write-Error 'Port 8000 is already in use. Close the existing server before starting GreenhouseHub.'
    }
}

function Invoke-Checked {
    param([string]$Program, [Parameter(ValueFromRemainingArguments = $true)][string[]]$Arguments)

    & $Program @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Program exited with code $LASTEXITCODE."
    }
}

$standalonePhp = Join-Path $env:LOCALAPPDATA 'Programs\PHP'
if (Test-Path -LiteralPath (Join-Path $standalonePhp 'php.exe')) {
    $env:Path = "$standalonePhp;$env:Path"
}
Get-Command php.exe -ErrorAction Stop | Out-Null

$runtime = Join-Path $PSScriptRoot 'storage\app\local-postgres'
$pgData = Join-Path $runtime 'data'
$pgBin = Join-Path $runtime 'package\native\bin'
$pgCtl = Join-Path $pgBin 'pg_ctl.exe'
$initialized = Test-Path -LiteralPath (Join-Path $pgData 'PG_VERSION')
New-Item -ItemType Directory -Path $runtime -Force | Out-Null

if (-not (Test-Path -LiteralPath '.env')) {
    if ($initialized) {
        throw 'Restore the local .env file to reconnect to the existing PostgreSQL cluster.'
    }
    Copy-Item -LiteralPath '.env.example' -Destination '.env'
}

$settings = Get-Content -LiteralPath '.env' -Raw -Encoding UTF8
foreach ($setting in @('APP_ENV=local', 'DB_CONNECTION=pgsql', 'DB_HOST=127.0.0.1', 'DB_PORT=5432')) {
    if ($settings -notmatch ('(?m)^' + [regex]::Escape($setting) + '\r?$')) {
        throw "The local launcher requires $setting in .env."
    }
}
if ($settings -notmatch '(?m)^DB_USERNAME=([a-z][a-z0-9_]{0,62})\r?$') {
    throw 'DB_USERNAME must be a lowercase PostgreSQL identifier.'
}
$databaseUser = $Matches[1]
if ($settings -notmatch '(?m)^DB_DATABASE=(?!postgres\r?$|template[01]\r?$)[a-z][a-z0-9_]{0,62}\r?$') {
    throw 'DB_DATABASE must identify a separate local PostgreSQL database.'
}
if ($settings -match '(?m)^DB_URL=\S') {
    throw 'Remove DB_URL from .env to use the project PostgreSQL cluster.'
}

# Keep the local .env authoritative when launched from a configured shell.
foreach ($name in @('APP_ENV', 'DB_URL', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD')) {
    [Environment]::SetEnvironmentVariable($name, $null, 'Process')
}

$uploadIni = Join-Path $runtime 'upload-conf.d'
New-Item -ItemType Directory -Path $uploadIni -Force | Out-Null
Set-Content -LiteralPath (Join-Path $uploadIni 'visit-uploads.ini') -Encoding ASCII -Value @(
    'upload_max_filesize=8M',
    'post_max_size=48M'
)
if ((php.exe -m) -notcontains 'pdo_pgsql') {
    $phpIni = Join-Path $runtime 'php-conf.d'
    New-Item -ItemType Directory -Path $phpIni -Force | Out-Null
    Set-Content -LiteralPath (Join-Path $phpIni 'postgres.ini') -Encoding ASCII -Value 'extension=pdo_pgsql'
    $env:PHP_INI_SCAN_DIR = "$env:PHP_INI_SCAN_DIR;$phpIni"
}
$env:PHP_INI_SCAN_DIR = "$env:PHP_INI_SCAN_DIR;$uploadIni"
if ((php.exe -m) -notcontains 'pdo_pgsql') {
    throw 'The PHP pdo_pgsql extension could not be loaded.'
}
if (-not (Test-Path -LiteralPath 'vendor\autoload.php')) {
    Invoke-Checked composer 'install' '--no-interaction'
}
if ($Mode -ne 'db' -and -not (Test-Path -LiteralPath 'node_modules\.bin\vite.cmd')) {
    Invoke-Checked npm.cmd 'ci'
}

if (-not (Test-Path -LiteralPath $pgCtl)) {
    $archive = Join-Path $runtime 'postgresql.tgz'
    $checksum = '03045EAE5880E08196C96E63581BC7B79BE27555120744105BD4EDDB2ED27279A27E709BFDAC1FC59AF80640524EFFA036DF038DC75DAACFB1485E59EBF0A44E'
    if (-not (Test-Path -LiteralPath $archive) -or (Get-FileHash -LiteralPath $archive -Algorithm SHA512).Hash -ne $checksum) {
        Write-Host 'Downloading PostgreSQL for Windows x64...'
        Invoke-Checked curl.exe '--fail' '--location' '--retry' '2' '--output' $archive 'https://registry.npmjs.org/@embedded-postgres/windows-x64/-/windows-x64-18.4.0-beta.17.tgz'
    }
    if ((Get-FileHash -LiteralPath $archive -Algorithm SHA512).Hash -ne $checksum) {
        throw 'The PostgreSQL package checksum did not match.'
    }
    Invoke-Checked tar.exe '-xf' $archive '-C' $runtime
}

if (-not $initialized) {
    if ($settings -match '(?m)^DB_PASSWORD=\r?$') {
        $password = [guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N')
        $settings = $settings -replace '(?m)^DB_PASSWORD=(?=\r?$)', "DB_PASSWORD=$password"
        [IO.File]::WriteAllText((Join-Path $PSScriptRoot '.env'), $settings)
    } elseif ($settings -match '(?m)^DB_PASSWORD=([a-f0-9]{64})\r?$') {
        $password = $Matches[1]
    } else {
        throw 'Leave DB_PASSWORD empty in .env for the initial local PostgreSQL setup.'
    }

    $passwordFile = Join-Path $runtime 'init-password.txt'
    Set-Content -LiteralPath $passwordFile -Encoding ASCII -Value $password
    try {
        Invoke-Checked (Join-Path $pgBin 'initdb.exe') '-D' $pgData '-U' $databaseUser '--encoding=UTF8' '--locale=C' '--auth-host=scram-sha-256' '--auth-local=scram-sha-256' "--pwfile=$passwordFile"
    } finally {
        Remove-Item -LiteralPath $passwordFile -ErrorAction SilentlyContinue
    }
}

& $pgCtl '-D' $pgData 'status' *> $null
if ($LASTEXITCODE -ne 0) {
    Invoke-Checked $pgCtl '-D' $pgData '-l' (Join-Path $runtime 'server.log') '-o' '-h 127.0.0.1 -p 5432' '-w' 'start'
}

@'
<?php
require 'vendor/autoload.php';
$settings = Dotenv\Dotenv::createArrayBacked(getcwd())->load();
$server = new PDO(
    'pgsql:host=127.0.0.1;port=5432;dbname=postgres',
    $settings['DB_USERNAME'],
    $settings['DB_PASSWORD'],
);
$database = $settings['DB_DATABASE'];
if (! preg_match('/\A[a-z][a-z0-9_]{0,62}\z/', $database) || in_array($database, ['postgres', 'template0', 'template1'], true)) {
    throw new RuntimeException('Invalid local PostgreSQL database name.');
}
$lookup = $server->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
$lookup->execute([$database]);
if (! $lookup->fetchColumn()) {
    $server->exec('CREATE DATABASE "'.$database.'"');
}
'@ | php.exe
if ($LASTEXITCODE -ne 0) {
    throw 'Could not connect to or create the local PostgreSQL database.'
}

Invoke-Checked php.exe 'artisan' 'config:clear' '--no-interaction'
if ($settings -match '(?m)^APP_KEY=\r?$') {
    Invoke-Checked php.exe 'artisan' 'key:generate' '--no-interaction'
}
Invoke-Checked php.exe 'artisan' 'migrate' '--force' '--no-interaction'

if ($Mode -eq 'db') {
    Invoke-Checked php.exe 'artisan' 'db:show' '--counts' '--no-interaction'
} else {
    if ($Mode -eq 'start') {
        Invoke-Checked npm.cmd 'run' 'build'
        $env:GREENHOUSE_COMPILED_ASSETS = 'true'

        $phpModules = php.exe -m
        $opcacheDll = Join-Path (Split-Path (Get-Command php.exe).Source) 'ext\php_opcache.dll'
        if ($phpModules -contains 'Zend OPcache' -or (Test-Path -LiteralPath $opcacheDll)) {
            $performanceIni = Join-Path $runtime 'performance-conf.d'
            New-Item -ItemType Directory -Path $performanceIni -Force | Out-Null
            $opcacheSettings = @('opcache.enable_cli=1', 'opcache.validate_timestamps=1', 'opcache.revalidate_freq=0')
            if ($phpModules -notcontains 'Zend OPcache') {
                $opcacheSettings += "zend_extension=`"$opcacheDll`""
            }
            Set-Content -LiteralPath (Join-Path $performanceIni 'opcache.ini') -Encoding ASCII -Value $opcacheSettings
            $env:PHP_INI_SCAN_DIR = "$env:PHP_INI_SCAN_DIR;$performanceIni"
        }
    }
    php.exe artisan dev --no-interaction
    exit $LASTEXITCODE
}
