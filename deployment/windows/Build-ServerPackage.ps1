#Requires -Version 7
[CmdletBinding()]
param([string]$Version = '0.1.0', [string]$ProductionVendorFromApp)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
if ($Version -notmatch '^\d+\.\d+\.\d+(-[a-zA-Z0-9.-]+)?$') { throw 'Invalid release version.' }
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$output = Join-Path $repo 'deliverables/desktop'
$stage = Join-Path $output ('server-stage-' + [guid]::NewGuid().ToString('N'))
$appPath = Join-Path $stage 'app'
New-Item -ItemType Directory -Path $appPath -Force | Out-Null
if (-not (Test-Path (Join-Path $repo 'public/build/manifest.json'))) { throw 'Run npm run build first.' }
# Explicit allowlist: no .env, database files, uploads, logs, git history, or developer artifacts.
foreach ($directory in @('app','config','routes','resources')) {
    Copy-Item -LiteralPath (Join-Path $repo $directory) -Destination $appPath -Recurse
}
foreach ($directory in @('bootstrap/cache','database/migrations','database/seeders','database/factories','public','storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs')) {
    New-Item -ItemType Directory -Path (Join-Path $appPath $directory) -Force | Out-Null
}
Get-ChildItem (Join-Path $repo 'bootstrap') -File | Copy-Item -Destination (Join-Path $appPath 'bootstrap')
foreach ($directory in @('database/migrations','database/seeders','database/factories')) {
    Get-ChildItem (Join-Path $repo $directory) -Force | Copy-Item -Destination (Join-Path $appPath $directory) -Recurse
}
# Only tracked public assets, plus the freshly built frontend. Never follow public/storage.
$publicFiles = & git -C $repo ls-files public
if ($LASTEXITCODE -ne 0) { throw 'Cannot enumerate public assets.' }
foreach ($relative in $publicFiles) {
    $target = Join-Path $appPath $relative
    New-Item -ItemType Directory -Path (Split-Path $target) -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path $repo $relative) -Destination $target
}
Copy-Item -LiteralPath (Join-Path $repo 'public/build') -Destination (Join-Path $appPath 'public') -Recurse
foreach ($file in @('artisan','composer.json','composer.lock')) {
    Copy-Item -LiteralPath (Join-Path $repo $file) -Destination $appPath
}
New-Item -ItemType Directory -Path (Join-Path $stage 'tools') -Force | Out-Null
foreach ($file in @('Install-OfficeServer.ps1','Register-OfficeScheduler.ps1','Backup-OfficeServer.ps1','check-runtime.php','check-empty-database.php','office.env.example','README.md','VALIDATION.md')) {
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination (Join-Path $stage 'tools')
}
Push-Location $appPath
try {
    if ($ProductionVendorFromApp) {
        if ((Get-FileHash (Join-Path $ProductionVendorFromApp 'composer.lock')).Hash -ne (Get-FileHash (Join-Path $appPath 'composer.lock')).Hash) { throw 'Cached production dependencies use a different composer.lock.' }
        $installed=Get-Content (Join-Path $ProductionVendorFromApp 'vendor/composer/installed.json') -Raw | ConvertFrom-Json -AsHashtable
        if ($installed.dev -ne $false) { throw 'Cached dependencies contain development packages.' }
        . (Join-Path $PSScriptRoot 'Copy-ProductionVendor.ps1')
        Copy-ProductionVendor (Join-Path $ProductionVendorFromApp 'vendor') (Join-Path $appPath 'vendor')
    } else {
        & composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader
        if ($LASTEXITCODE -ne 0) { throw 'Production dependency installation failed.' }
    }
} finally { Pop-Location }
$manifest = [ordered]@{ version = $Version; builtAtUtc = [DateTime]::UtcNow.ToString('o'); gitCommit = (& git -C $repo rev-parse HEAD); includesWorkingTreeChanges = $true; files = @() }
foreach ($file in Get-ChildItem -LiteralPath $stage -Recurse -Force -File) {
    if ($file.Name -eq '.env' -or $file.Extension -eq '.sqlite' -or $file.Name -eq 'auth.json') { throw 'Private runtime file found in package.' }
    $manifest.files += @{ path = $file.FullName.Substring($stage.Length + 1).Replace('\','/'); sha256 = (Get-FileHash -LiteralPath $file.FullName -Algorithm SHA256).Hash }
}
$manifest | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath (Join-Path $stage 'release.json') -Encoding UTF8
$archive = Join-Path $output "CureCompliance-Server-$Version.zip"
if (Test-Path -LiteralPath $archive) { throw "Release archive already exists: $archive. Use another version or move it aside." }
Add-Type -AssemblyName System.IO.Compression.FileSystem
[IO.Compression.ZipFile]::CreateFromDirectory($stage, $archive)
(Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash | Set-Content -LiteralPath "$archive.sha256" -Encoding ASCII
Write-Output "Server package: $archive"
Write-Output "Staging directory retained for verification: $stage"
