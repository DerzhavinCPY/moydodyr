[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$projectRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$runtimeRoot = Join-Path $projectRoot 'environment\runtime'
$settingsPath = Join-Path $runtimeRoot 'private\local-settings.json'
$pendingPath = Join-Path $runtimeRoot 'private\preparation-pending.json'
$initializedPath = Join-Path $runtimeRoot 'private\initialized.json'
$databasePath = Join-Path $runtimeRoot 'database'
$phpPath = Join-Path $runtimeRoot 'php\php.exe'
$databaseRoot = Join-Path $runtimeRoot 'mariadb-11.4.14-winx64'
$localScript = Join-Path $projectRoot 'environment\Local.ps1'
$script:privateSettings = $null

# Подготовка использует только файлы полного локального комплекта.
$required = @(
    'environment\runtime\php\php.exe',
    'environment\runtime\mariadb-11.4.14-winx64\bin\mariadbd.exe',
    'environment\runtime\mariadb-11.4.14-winx64\bin\mariadb-admin.exe',
    'environment\runtime\mariadb-11.4.14-winx64\bin\mariadb-install-db.exe',
    'environment\Local.ps1', 'environment\php\php.ini.template',
    'environment\wordpress\wp-config.template.php',
    'environment\wordpress\Bootstrap.php', 'environment\wordpress\Initialize.php',
    'environment\wordpress\Import-Content.php', 'environment\wordpress\Import-Editorial.php',
    'environment\wordpress\Configure-Contact.php', 'environment\wordpress\Configure-Seo.php',
    'environment\wordpress\Configure-Seo-Archives.php', 'environment\dependencies.json',
    'environment\launcher\Prepare.php', 'source\wp-settings.php',
    'source\wp-content\themes\moydodyr\functions.php',
    'source\wp-content\plugins\moydodyr-benefits\moydodyr-benefits.php',
    'source\wp-content\plugins\moydodyr-staff\moydodyr-staff.php',
    'source\wp-content\plugins\moydodyr-messages\moydodyr-messages.php',
    'source\wp-content\plugins\contact-form-7\wp-contact-form-7.php',
    'source\wp-content\plugins\all-in-one-seo-pack\all_in_one_seo_pack.php',
    'content\imports\pages.json', 'content\imports\gallery.json',
    'content\imports\staff.json', 'content\imports\benefits.json',
    'content\imports\news.json', 'content\imports\contact-form.json'
)
foreach ($relative in $required) {
    if (-not (Test-Path -LiteralPath (Join-Path $projectRoot $relative) -PathType Leaf)) {
        throw ('В комплекте отсутствует файл: ' + $relative)
    }
}

function Get-RandomHex([int]$byteCount = 32) {
    $bytes = New-Object byte[] $byteCount
    $generator = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $generator.GetBytes($bytes) } finally { $generator.Dispose() }
    return ([BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
}

function Write-LocalJson([string]$path, $value) {
    [IO.File]::WriteAllText($path, ($value | ConvertTo-Json -Depth 8), (New-Object Text.UTF8Encoding($false)))
}

function Get-FreeDatabasePort {
    $listener = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback, 13307)
    try { $listener.Start(); return 13307 } catch { } finally { $listener.Stop() }
    $listener = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Loopback, 0)
    try { $listener.Start(); return ([Net.IPEndPoint]$listener.LocalEndpoint).Port } finally { $listener.Stop() }
}

function Protect-LogText([string]$text) {
    if ($script:privateSettings) {
        $values = @($script:privateSettings.root_password, $script:privateSettings.database_password, $script:privateSettings.admin_password)
        if ($script:privateSettings.salts -is [Collections.IDictionary]) {
            $values += @($script:privateSettings.salts.Values)
        } else {
            foreach ($property in $script:privateSettings.salts.PSObject.Properties) { $values += [string]$property.Value }
        }
        foreach ($value in $values) { if ($value) { $text = $text.Replace([string]$value, '[скрыто]') } }
    }
    return $text
}

function Invoke-BundledProgram([string]$file, [string[]]$arguments, [string]$logName) {
    $info = New-Object Diagnostics.ProcessStartInfo
    $info.FileName = $file
    $info.WorkingDirectory = $projectRoot
    $info.Arguments = (($arguments | ForEach-Object { '"' + $_.Replace('"', '\"') + '"' }) -join ' ')
    $info.UseShellExecute = $false
    $info.CreateNoWindow = $true
    $info.RedirectStandardOutput = $true
    $info.RedirectStandardError = $true
    $info.StandardOutputEncoding = New-Object Text.UTF8Encoding($false)
    $info.StandardErrorEncoding = New-Object Text.UTF8Encoding($false)
    $process = New-Object Diagnostics.Process
    $process.StartInfo = $info
    try {
        if (-not $process.Start()) { throw 'Не удалось запустить компонент локальной среды.' }
        $stdout = $process.StandardOutput.ReadToEndAsync()
        $stderr = $process.StandardError.ReadToEndAsync()
        if (-not $process.WaitForExit(180000)) {
            $process.Kill()
            $process.WaitForExit()
            throw 'Превышено время подготовки компонента локальной среды.'
        }
        $output = Protect-LogText ($stdout.Result + [Environment]::NewLine + $stderr.Result)
        [IO.File]::WriteAllText((Join-Path $runtimeRoot ('logs\' + $logName)), $output, (New-Object Text.UTF8Encoding($false)))
        if ($process.ExitCode -ne 0) { throw ('Подготовка не завершена. Подробности: environment/runtime/logs/' + $logName) }
    } finally { $process.Dispose() }
}

if (Test-Path -LiteralPath $settingsPath -PathType Leaf) {
    $existing = Get-Content -LiteralPath $settingsPath -Raw -Encoding UTF8 | ConvertFrom-Json
    foreach ($key in @('php_path', 'database_port', 'http_port', 'database_name', 'database_user', 'database_password', 'root_password', 'admin_login', 'admin_password', 'admin_email', 'table_prefix', 'salts')) {
        if (-not $existing.PSObject.Properties[$key]) { throw ('В локальных настройках отсутствует параметр: ' + $key) }
    }
    if (Test-Path -LiteralPath $pendingPath) { throw 'Предыдущая первоначальная подготовка не завершена. База и настройки сохранены; проверьте environment/runtime/logs/.' }
    if ($existing.database_name -notmatch '^[a-z0-9_]+$') { throw 'Недопустимое имя локальной базы.' }
    if (-not (Test-Path -LiteralPath (Join-Path $databasePath 'mysql') -PathType Container) -or
        -not (Test-Path -LiteralPath (Join-Path $databasePath $existing.database_name) -PathType Container) -or
        -not (Test-Path -LiteralPath (Join-Path $projectRoot 'source\wp-config.php') -PathType Leaf)) {
        throw 'Локальные настройки найдены, но комплект базы или конфигурация WordPress неполны. Существующие данные не заменены.'
    }
    return
}

if ((Test-Path -LiteralPath $databasePath) -and @(Get-ChildItem -LiteralPath $databasePath -Force).Count -gt 0) {
    throw 'В папке базы уже есть данные, но локальных настроек нет. Для их сохранности новая база не создавалась.'
}
if ((Test-Path -LiteralPath $pendingPath) -or (Test-Path -LiteralPath $initializedPath)) {
    throw 'Обнаружены сведения прежней подготовки без локальных настроек. Существующие файлы сохранены.'
}
$templatePath = Join-Path $projectRoot 'environment\wordpress\wp-config.template.php'
$configPath = Join-Path $projectRoot 'source\wp-config.php'
if ((Test-Path -LiteralPath $configPath) -and
    [IO.File]::ReadAllText($configPath) -cne [IO.File]::ReadAllText($templatePath)) {
    throw 'Существующая конфигурация WordPress отличается от локального шаблона; замена не выполнена.'
}

foreach ($relative in @('environment\runtime\private', 'environment\runtime\logs', 'temp\uploads', 'temp\php', 'temp\sessions', 'temp\wordpress', 'temp\packages')) {
    [IO.Directory]::CreateDirectory((Join-Path $projectRoot $relative)) | Out-Null
}
$salts = [ordered]@{}
foreach ($name in @('AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT')) { $salts[$name] = Get-RandomHex }
$script:privateSettings = [pscustomobject][ordered]@{
    php_path = $phpPath
    database_port = Get-FreeDatabasePort
    http_port = 18080
    database_name = 'moydodyr_course'
    database_user = 'moydodyr_local'
    database_password = Get-RandomHex
    root_password = Get-RandomHex
    admin_login = 'administrator'
    admin_password = Get-RandomHex
    admin_email = 'administrator@localhost.invalid'
    table_prefix = 'mdcourse_'
    salts = $salts
}
Write-LocalJson $pendingPath ([ordered]@{ version = 1; started_utc = [DateTime]::UtcNow.ToString('o') })
Write-LocalJson $settingsPath $script:privateSettings
if (-not (Test-Path -LiteralPath $configPath)) { [IO.File]::Copy($templatePath, $configPath, $false) }

$startedDatabase = $false
$failure = $null
try {
    Write-Output 'Подготавливается локальная база данных...'
    Invoke-BundledProgram (Join-Path $databaseRoot 'bin\mariadb-install-db.exe') @(
        ('--datadir=' + $databasePath), ('--password=' + $script:privateSettings.root_password),
        ('--port=' + $script:privateSettings.database_port), '--silent'
    ) 'prepare-database.log'
    $startedDatabase = $true
    & $localScript -Action Start -DatabaseOnly | Out-Null
    $phpIni = Join-Path $projectRoot 'environment\php\php.ini'
    if (-not (Test-Path -LiteralPath $phpIni)) { throw 'Локальная конфигурация PHP не создана.' }
    foreach ($phase in @('initialize', 'activate-seo', 'content', 'editorial', 'contact', 'seo', 'verify')) {
        Write-Output ('Подготовка сайта: ' + $phase)
        Invoke-BundledProgram $phpPath @('-c', $phpIni, (Join-Path $PSScriptRoot 'Prepare.php'), $phase) ('prepare-' + $phase + '.log')
    }
} catch { $failure = $_ } finally {
    if ($startedDatabase) {
        try { & $localScript -Action Stop | Out-Null } catch { if (-not $failure) { $failure = $_ } }
    }
}
if ($failure) { throw $failure }
Write-LocalJson $initializedPath ([ordered]@{ version = 1; completed_utc = [DateTime]::UtcNow.ToString('o') })
Remove-Item -LiteralPath $pendingPath -Force
Write-Output 'Первоначальная подготовка завершена. Данные входа сохранены в environment/runtime/private/local-settings.json.'
