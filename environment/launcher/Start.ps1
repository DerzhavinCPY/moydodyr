[CmdletBinding()]
param(
    [ValidateSet('Start', 'Stop', 'Status')][string]$Action = 'Start',
    [switch]$NoBrowser
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = New-Object Text.UTF8Encoding($false)
$OutputEncoding = [Console]::OutputEncoding
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$local = Join-Path $root 'environment\Local.ps1'
$runtime = Join-Path $root 'environment\runtime'
$settingsPath = Join-Path $runtime 'private\local-settings.json'
$sessionPath = Join-Path $runtime 'launcher-session.json'
$stopPath = Join-Path $runtime 'launcher-stop.json'
$utf8 = New-Object Text.UTF8Encoding($false)

function Get-LocalStatus {
    if (-not (Test-Path -LiteralPath $settingsPath)) {
        return [pscustomobject]@{ DatabaseRunning = $false; WebServerRunning = $false; URL = $null }
    }
    & $local -Action Status
}
function Find-FreePort([int]$preferred) {
    for ($offset = 0; $offset -lt 100; $offset++) {
        $listener = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback, ($preferred + $offset))
        try { $listener.Start(); return ($preferred + $offset) } catch { } finally { $listener.Stop() }
    }
    throw 'Не удалось выбрать свободный локальный порт.'
}
function Open-Site([string]$url) {
    if (-not $NoBrowser -and $env:OPEN_BROWSER -ne '0') { Start-Process -FilePath $url | Out-Null }
}
function Wait-ForSite([string]$url) {
    for ($attempt = 0; $attempt -lt 3; $attempt++) {
        try {
            $response = Invoke-WebRequest -UseBasicParsing -Uri $url -TimeoutSec 60
            if ($response.StatusCode -eq 200 -and $response.Content -match 'МойДодыр') { return }
        } catch { }
        Start-Sleep -Milliseconds 250
    }
    throw 'Страница сайта не подтвердила готовность. Подробности находятся в environment\runtime\logs.'
}
function Test-SessionOwner($session) {
    if (-not $session) { return $false }
    $process = Get-Process -Id $session.owner_pid -ErrorAction SilentlyContinue
    return ($process -and $process.StartTime.ToUniversalTime().Ticks.ToString() -eq $session.owner_started_ticks)
}

if ($Action -eq 'Status') { Get-LocalStatus | ConvertTo-Json -Compress; exit 0 }
if ($Action -eq 'Stop') {
    if (Test-Path -LiteralPath $sessionPath) {
        $stopping = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json
        [IO.File]::WriteAllText($stopPath, (@{ id = $stopping.id } | ConvertTo-Json), $utf8)
        $deadline = [DateTime]::UtcNow.AddSeconds(25)
        $sameSession = $true
        while ($sameSession -and [DateTime]::UtcNow -lt $deadline) {
            if (-not (Test-Path -LiteralPath $sessionPath)) { $sameSession = $false; break }
            $currentSession = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json
            $sameSession = $currentSession.id -eq $stopping.id
            if ($sameSession) { Start-Sleep -Milliseconds 100 }
        }
        if ($sameSession) { throw 'Завершение запуска ещё не подтверждено.' }
    } elseif (Test-Path -LiteralPath $settingsPath) { & $local -Action Stop }
    exit 0
}

$lock = $null
$watch = $null
$sessionId = [Guid]::NewGuid().ToString('N')
$ownsStartedServices = $false
$keepDatabase = $false
try {
    if (-not [Environment]::Is64BitOperatingSystem) { throw 'Для этого комплекта требуется Windows x64.' }
    foreach ($required in @('php\php.exe', 'mariadb-11.4.14-winx64\bin\mariadbd.exe')) {
        if (-not (Test-Path -LiteralPath (Join-Path $runtime $required) -PathType Leaf)) {
            throw ('В комплекте отсутствует ' + $required + '. Нужна вся папка проекта с вложенными компонентами.')
        }
    }
    New-Item -ItemType Directory -Path $runtime -Force | Out-Null
    try { $lock = [IO.File]::Open((Join-Path $runtime 'launcher.lock'), 'OpenOrCreate', 'ReadWrite', 'None') }
    catch [IO.IOException] {
        $running = Get-LocalStatus
        $activeSession = if (Test-Path -LiteralPath $sessionPath) { Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json } else { $null }
        if ($running.WebServerRunning -and $activeSession.ready -and (Test-SessionOwner $activeSession)) { Wait-ForSite $running.URL; Open-Site $running.URL; Write-Host ('Сайт уже запущен: ' + $running.URL); exit 0 }
        throw 'Подготовка или запуск уже выполняются в другом окне.'
    }
    if (Test-Path -LiteralPath $sessionPath) {
        $previousSession = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json
        if (Test-SessionOwner $previousSession) { throw 'Другой управляющий процесс ещё работает.' }
        if (Test-Path -LiteralPath $settingsPath) { & $local -Action Stop -WebOnly:([bool]$previousSession.keep_database) }
        Remove-Item -LiteralPath $sessionPath
    }
    $before = Get-LocalStatus
    if ($before.WebServerRunning) {
        Wait-ForSite $before.URL
        Open-Site $before.URL
        Write-Host ('Сайт уже запущен: ' + $before.URL)
        exit 0
    }
    $keepDatabase = [bool]$before.DatabaseRunning
    $owner = Get-Process -Id $PID
    $session = @{ id = $sessionId; owner_pid = $PID; owner_started_ticks = $owner.StartTime.ToUniversalTime().Ticks.ToString(); keep_database = $keepDatabase }
    [IO.File]::WriteAllText($sessionPath, ($session | ConvertTo-Json), $utf8)
    $watchScript = Join-Path $PSScriptRoot 'Watch.ps1'
    $watchArgs = '-NoLogo -NoProfile -ExecutionPolicy Bypass -File "' + $watchScript + '" -SessionId ' + $sessionId
    $watch = Start-Process -FilePath (Join-Path $PSHOME 'powershell.exe') -ArgumentList $watchArgs -WindowStyle Hidden -PassThru
    $ownsStartedServices = $true
    & (Join-Path $PSScriptRoot 'Prepare.ps1')
    $settings = Get-Content -LiteralPath $settingsPath -Raw -Encoding UTF8 | ConvertFrom-Json
    $settings.http_port = Find-FreePort ([int]$settings.http_port)
    if (-not $keepDatabase) { $settings.database_port = Find-FreePort ([int]$settings.database_port) }
    $settings.php_path = Join-Path $runtime 'php\php.exe'
    [IO.File]::WriteAllText($settingsPath, ($settings | ConvertTo-Json -Depth 8), $utf8)
    & $local -Action Start
    $url = 'http://127.0.0.1:' + $settings.http_port + '/'
    Wait-ForSite $url
    $session.ready = $true
    $session.url = $url
    [IO.File]::WriteAllText($sessionPath, ($session | ConvertTo-Json), $utf8)
    Write-Host ('МойДодыр запущен: ' + $url)
    Open-Site $url
    Write-Host 'Оставьте это окно открытым. Для завершения работы нажмите Enter.'
    $reader = New-Object IO.StreamReader([Console]::OpenStandardInput())
    $inputTask = $reader.ReadLineAsync()
    while (-not $inputTask.IsCompleted) {
        if (Test-Path -LiteralPath $stopPath) {
            $request = Get-Content -LiteralPath $stopPath -Raw | ConvertFrom-Json
            if ($request.id -eq $sessionId) { break }
        }
        Start-Sleep -Milliseconds 100
    }
} catch {
    Write-Host ('Ошибка запуска: ' + $_.Exception.Message) -ForegroundColor Red
    $script:launchFailed = $true
} finally {
    if ($ownsStartedServices -and (Test-Path -LiteralPath $settingsPath)) {
        try { & $local -Action Stop -WebOnly:$keepDatabase }
        catch { Write-Host ('Не удалось завершить локальные процессы: ' + $_.Exception.Message) -ForegroundColor Red; $script:launchFailed = $true }
    }
    if ($watch) {
        $currentWatch = Get-Process -Id $watch.Id -ErrorAction SilentlyContinue
        if ($currentWatch -and $currentWatch.StartTime.ToUniversalTime().Ticks -eq $watch.StartTime.ToUniversalTime().Ticks) { Stop-Process -Id $watch.Id -ErrorAction SilentlyContinue }
    }
    if (Test-Path -LiteralPath $sessionPath) {
        $savedSession = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json
        if ($savedSession.id -eq $sessionId) { Remove-Item -LiteralPath $sessionPath }
    }
    if (Test-Path -LiteralPath $stopPath) {
        $savedStop = Get-Content -LiteralPath $stopPath -Raw | ConvertFrom-Json
        if ($savedStop.id -eq $sessionId) { Remove-Item -LiteralPath $stopPath }
    }
    if ($lock) { $lock.Dispose() }
}
if ($script:launchFailed) { exit 1 }
exit 0
