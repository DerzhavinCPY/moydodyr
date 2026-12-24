param(
    [ValidateSet('Start', 'Stop', 'Status')][string]$Action = 'Start',
    [switch]$DatabaseOnly,
    [switch]$WebOnly
)
$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$runtimeRoot = Join-Path $PSScriptRoot 'runtime'
$settings = Get-Content -LiteralPath (Join-Path $runtimeRoot 'private\local-settings.json') -Raw | ConvertFrom-Json
$statePath = Join-Path $runtimeRoot 'processes.json'
$state = [pscustomobject]@{ database = $null; php = $null }
if (Test-Path -LiteralPath $statePath) { $state = Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json }
$bundledPhp = Join-Path $runtimeRoot 'php\php.exe'
$phpPath = if (Test-Path -LiteralPath $bundledPhp -PathType Leaf) { $bundledPhp } else { $settings.php_path }
$dbRoot = Join-Path $runtimeRoot 'mariadb-11.4.14-winx64'
$dbExe = Join-Path $dbRoot 'bin\mariadbd.exe'
$dbAdmin = Join-Path $dbRoot 'bin\mariadb-admin.exe'
$clientIni = Join-Path $runtimeRoot 'private\root-client.ini'

function Find-OwnedProcess($record, [string]$expectedPath) {
    if (-not $record) { return $null }
    $process = Get-Process -Id $record.id -ErrorAction SilentlyContinue
    if (-not $process) { return $null }
    if ($process.Path -ine $expectedPath -or $process.StartTime.ToUniversalTime().Ticks.ToString() -ne $record.started_ticks) { return $null }
    return $process
}
function Save-ProcessState {
    [IO.File]::WriteAllText($statePath, ($state | ConvertTo-Json), [Text.UTF8Encoding]::new($false))
}
function Record-Process($process) {
    return @{ id = $process.Id; started_ticks = $process.StartTime.ToUniversalTime().Ticks.ToString() }
}
function Test-LocalPort([int]$portNumber) {
    $client = [Net.Sockets.TcpClient]::new()
    try { return $client.ConnectAsync('127.0.0.1', $portNumber).Wait(200) -and $client.Connected } catch { return $false } finally { $client.Dispose() }
}

$dbProcess = Find-OwnedProcess $state.database $dbExe
$phpProcess = Find-OwnedProcess $state.php $phpPath
if ($Action -eq 'Status') {
    [pscustomobject]@{ DatabaseRunning = [bool]$dbProcess; WebServerRunning = [bool]$phpProcess; URL = "http://127.0.0.1:$($settings.http_port)" }
    return
}
if ($Action -eq 'Stop') {
    if ($phpProcess) { Stop-Process -Id $phpProcess.Id; $phpProcess.WaitForExit(10000) | Out-Null; $state.php = $null; Save-ProcessState }
    if ($dbProcess -and -not $WebOnly) {
        & $dbAdmin "--defaults-extra-file=$clientIni" shutdown
        if ($LASTEXITCODE -ne 0 -or -not $dbProcess.WaitForExit(15000)) { throw 'MariaDB не завершилась штатно; процесс принудительно не остановлен.' }
        $state.database = $null; Save-ProcessState
    }
    'Локальные серверы остановлены.'
    return
}

foreach ($temporaryFolder in @('uploads','php','sessions','wordpress','packages')) {
    New-Item -ItemType Directory -Path (Join-Path $projectRoot ('temp\' + $temporaryFolder)) -Force | Out-Null
}
New-Item -ItemType Directory -Path (Join-Path $runtimeRoot 'logs') -Force | Out-Null
$iniPath = Join-Path $PSScriptRoot 'php\php.ini'
$iniTemplate = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'php\php.ini.template') -Raw
$extensionBase = if (Test-Path -LiteralPath $bundledPhp -PathType Leaf) { 'environment/runtime/php' } else { ([IO.Path]::GetDirectoryName($phpPath)).Replace('\','/') }
$iniText = $iniTemplate.Replace('__PROJECT_ROOT__', $projectRoot.Replace('\','/')).Replace('__PHP_DIR__', $extensionBase)
[IO.File]::WriteAllText($iniPath, $iniText, [Text.UTF8Encoding]::new($false))

if (-not $dbProcess) {
    if (Test-LocalPort $settings.database_port) { throw 'Порт БД занят другим процессом.' }
    $basePath = $dbRoot.Replace('\','/')
    $dataPath = (Join-Path $runtimeRoot 'database').Replace('\','/')
    $logPath = (Join-Path $runtimeRoot 'logs\mariadb.log').Replace('\','/')
    $dbIni = Join-Path $runtimeRoot 'mariadb.ini'
    $dbConfig = @"
[mysqld]
basedir="$basePath"
datadir="$dataPath"
bind-address=127.0.0.1
port=$($settings.database_port)
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
innodb-buffer-pool-size=64M
innodb-log-file-size=16M
max-connections=20
log-error="$logPath"
"@
    [IO.File]::WriteAllText($dbIni, $dbConfig, [Text.UTF8Encoding]::new($false))
    $clientConfig = "[client]`nuser=root`npassword=$($settings.root_password)`nhost=127.0.0.1`nport=$($settings.database_port)`nprotocol=tcp`n"
    [IO.File]::WriteAllText($clientIni, $clientConfig, [Text.UTF8Encoding]::new($false))
    $dbProcess = Start-Process -FilePath $dbExe -ArgumentList @('"--defaults-file=' + $dbIni + '"') -WorkingDirectory $dbRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtimeRoot 'logs\database-stdout.log') -RedirectStandardError (Join-Path $runtimeRoot 'logs\database-stderr.log') -PassThru
    $state.database = Record-Process $dbProcess; Save-ProcessState
}
$ready = $false
for ($attempt = 0; $attempt -lt 30; $attempt++) {
    $previousPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        & $dbAdmin "--defaults-extra-file=$clientIni" '--connect-timeout=1' ping 2>&1 | Out-Null
        $pingExitCode = $LASTEXITCODE
    } finally { $ErrorActionPreference = $previousPreference }
    if ($pingExitCode -eq 0) { $ready = $true; break }
    if ($dbProcess.HasExited) { break }
    Start-Sleep -Milliseconds 250
}
if (-not $ready) { throw 'MariaDB не готова; проверьте environment/runtime/logs/.' }
if ($DatabaseOnly) { 'MariaDB доступна на 127.0.0.1:' + $settings.database_port; return }

if (-not $phpProcess) {
    if (Test-LocalPort $settings.http_port) { throw 'Порт сайта занят другим процессом.' }
    $sourcePath = Join-Path $projectRoot 'source'
    $routerPath = Join-Path $PSScriptRoot 'server\router.php'
    $arguments = @('-c', ('"' + $iniPath + '"'), '-S', "127.0.0.1:$($settings.http_port)", '-t', ('"' + $sourcePath + '"'), ('"' + $routerPath + '"'))
    $phpProcess = Start-Process -FilePath $phpPath -ArgumentList $arguments -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtimeRoot 'logs\server-stdout.log') -RedirectStandardError (Join-Path $runtimeRoot 'logs\server-stderr.log') -PassThru
    $state.php = Record-Process $phpProcess; Save-ProcessState
}
for ($attempt = 0; $attempt -lt 30 -and -not (Test-LocalPort $settings.http_port); $attempt++) { Start-Sleep -Milliseconds 100 }
if (-not (Test-LocalPort $settings.http_port)) { throw 'Сервер PHP не запустился; проверьте environment/runtime/logs/.' }
$phpProcess.Refresh()
if ($phpProcess.HasExited) { throw 'Процесс PHP завершился до подтверждения запуска сайта.' }
'Сайт: http://127.0.0.1:' + $settings.http_port
