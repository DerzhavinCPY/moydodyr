[CmdletBinding()]
param([Parameter(Mandatory = $true)][string]$Destination)
$ErrorActionPreference = 'Stop'
$root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..')).TrimEnd('\')
$target = [IO.Path]::GetFullPath($Destination).TrimEnd('\')
if (-not $target.StartsWith($root + '\', [StringComparison]::OrdinalIgnoreCase)) { throw 'Папка подготовки должна находиться внутри проекта.' }
if (Test-Path -LiteralPath $target) { throw 'Папка подготовки уже существует; автоматическая перезапись запрещена.' }

$files = New-Object 'System.Collections.Generic.List[object]'
function Add-File([string]$relative) {
    $path = Join-Path $root $relative
    if (-not (Test-Path -LiteralPath $path -PathType Leaf)) { throw ('В проекте отсутствует ' + $relative) }
    $files.Add([pscustomobject]@{ Source = $path; Relative = $relative })
}
function Add-Tree([string]$relative, [string]$exclude = '^$') {
    $directory = Join-Path $root $relative
    if (-not (Test-Path -LiteralPath $directory -PathType Container)) { throw ('В проекте отсутствует каталог ' + $relative) }
    foreach ($file in Get-ChildItem -LiteralPath $directory -Recurse -File -Force) {
        $name = $file.FullName.Substring($root.Length + 1).Replace('\', '/')
        if ($name -match $exclude) { continue }
        if ($file.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw ('Ссылка вместо файла: ' + $name) }
        $files.Add([pscustomobject]@{ Source = $file.FullName; Relative = $name })
    }
}

Add-File 'автономный.cmd'
Add-File 'environment/Local.ps1'
Add-File 'environment/dependencies.json'
Add-File 'environment/php/php.ini.template'
Add-File 'environment/server/router.php'
Add-Tree 'environment/launcher'
Add-Tree 'environment/wordpress' '\.ps1$'
Add-Tree 'content/imports'
Add-Tree 'content/media'
Add-Tree 'source' '^source/(wp-config\.php$|wp-content/uploads/|wp-content/cache/|\.git/)|(^|/)(AGENTS\.md|\.DS_Store)$'
Add-Tree 'environment/runtime/php' '/php\.ini$'
Add-Tree 'environment/runtime/mariadb-11.4.14-winx64' '\.(pdb|lib)$|/data/'

New-Item -ItemType Directory -Path $target | Out-Null
$bytes = [long]0
foreach ($file in $files) {
    $destinationPath = Join-Path $target $file.Relative
    $parent = Split-Path -Parent $destinationPath
    if (-not (Test-Path -LiteralPath $parent)) { New-Item -ItemType Directory -Path $parent -Force | Out-Null }
    Copy-Item -LiteralPath $file.Source -Destination $destinationPath
    $bytes += (Get-Item -LiteralPath $destinationPath).Length
}
$ignore = @'
/environment/runtime/private/
/environment/runtime/database/
/environment/runtime/logs/
/environment/runtime/*.json
/environment/runtime/*.ini
/environment/runtime/*.lock
/environment/php/php.ini
/source/wp-config.php
/source/wp-content/uploads/
/source/wp-content/cache/
/temp/
'@
[IO.File]::WriteAllText((Join-Path $target '.gitignore'), ($ignore + "`n"), (New-Object Text.UTF8Encoding($false)))
$attributes = @'
* -text
/environment/runtime/** -whitespace
/source/wp-admin/** -whitespace
/source/wp-includes/** -whitespace
/source/*.php -whitespace
/source/*.html -whitespace
/source/wp-content/plugins/contact-form-7/** -whitespace
/source/wp-content/plugins/all-in-one-seo-pack/** -whitespace
/source/wp-content/themes/twenty*/** -whitespace
'@
[IO.File]::WriteAllText((Join-Path $target '.gitattributes'), ($attributes + "`n"), (New-Object Text.UTF8Encoding($false)))
[pscustomobject]@{ PackageRoot = $target; Files = $files.Count + 2; Bytes = $bytes + (Get-Item -LiteralPath (Join-Path $target '.gitignore')).Length + (Get-Item -LiteralPath (Join-Path $target '.gitattributes')).Length }
