param([Parameter(Mandatory = $true)][string]$SessionId)
$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..'))
$sessionPath = Join-Path $root 'environment\runtime\launcher-session.json'
while (Test-Path -LiteralPath $sessionPath) {
    try { $session = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json } catch { exit 0 }
    if ($session.id -ne $SessionId) { exit 0 }
    $ownerProcess = Get-Process -Id $session.owner_pid -ErrorAction SilentlyContinue
    if (-not $ownerProcess -or $ownerProcess.StartTime.ToUniversalTime().Ticks.ToString() -ne $session.owner_started_ticks) {
        $lock = $null
        try { $lock = [IO.File]::Open((Join-Path $root 'environment\runtime\launcher.lock'), 'OpenOrCreate', 'ReadWrite', 'None') }
        catch [IO.IOException] { Start-Sleep -Milliseconds 200; continue }
        try {
            if (-not (Test-Path -LiteralPath $sessionPath)) { exit 0 }
            $latest = Get-Content -LiteralPath $sessionPath -Raw | ConvertFrom-Json
            if ($latest.id -ne $SessionId) { exit 0 }
            $latestOwner = Get-Process -Id $latest.owner_pid -ErrorAction SilentlyContinue
            if ($latestOwner -and $latestOwner.StartTime.ToUniversalTime().Ticks.ToString() -eq $latest.owner_started_ticks) { continue }
            if (Test-Path -LiteralPath (Join-Path $root 'environment\runtime\private\local-settings.json')) {
                & (Join-Path $root 'environment\Local.ps1') -Action Stop -WebOnly:([bool]$latest.keep_database)
            }
            Remove-Item -LiteralPath $sessionPath
        } finally {
            if ($lock) { $lock.Dispose() }
        }
        exit 0
    }
    Start-Sleep -Seconds 1
}
