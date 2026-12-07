[CmdletBinding()]
param([Parameter(Mandatory)][string]$ApplicationStage, [string]$Version='0.2.0', [string]$NsisExe)
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Configuration.ps1')
Add-Type -AssemblyName System.IO.Compression.FileSystem
$repo=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$output=Join-Path $repo 'deliverables/desktop'
$cache=Join-Path $output 'runtime-cache'
$stage=Join-Path $output ('bundle-stage-'+[guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $stage | Out-Null
foreach ($runtime in (Get-Content (Join-Path $PSScriptRoot 'runtime-sources.json') -Raw | ConvertFrom-Json)) {
    $file=Join-Path $cache $runtime.name
    if (-not (Test-Path $file)) { & curl.exe -fL --retry 3 -o $file $runtime.url; if ($LASTEXITCODE -ne 0) { throw "Download failed: $($runtime.name)" } }
    if ((Get-FileHash $file -Algorithm SHA256).Hash -ne $runtime.sha) { throw "Runtime checksum mismatch: $($runtime.name)" }
    Copy-Item $file $stage
}
foreach ($file in @('Configuration.ps1','Install-BundledServer.ps1','Renew-OfficeCertificate.ps1','Remove-OfficeServices.ps1','bootstrap-admin.php','create-certificate.php','wait-database.php','verify-server.php','QUICKSTART.md','VALIDATION.md','runtime-sources.json','THIRD-PARTY-NOTICES.md','WinSW-LICENSE.txt')) {
    Copy-Item (Join-Path $PSScriptRoot $file) $stage
}
foreach ($file in @('office.env.example','check-runtime.php','Register-OfficeScheduler.ps1')) { Copy-Item (Join-Path $PSScriptRoot "../$file") $stage }
if (-not (Test-Path (Join-Path $ApplicationStage 'artisan')) -or (Test-Path (Join-Path $ApplicationStage '.env'))) { throw 'Use a clean production application staging directory.' }
Get-ChildItem -LiteralPath $ApplicationStage -Recurse -Force | ForEach-Object {
    if ($_.Attributes -band [IO.FileAttributes]::ReparsePoint) { throw 'No symlinks may enter the application package.' }
    if (-not $_.PSIsContainer -and ($_.Name -in @('.env','auth.json') -or $_.Extension -eq '.sqlite')) { throw 'Private file found in application stage.' }
}
[IO.Compression.ZipFile]::CreateFromDirectory($ApplicationStage,(Join-Path $stage 'application.zip'))
$hashes=@(Get-ChildItem $stage -File | ForEach-Object { @{path=$_.Name;sha256=(Get-FileHash $_.FullName -Algorithm SHA256).Hash} })
Write-Utf8 (Join-Path $stage 'payload-hashes.json') ($hashes | ConvertTo-Json)
if (-not $NsisExe) { $NsisExe=(Get-ChildItem (Join-Path $env:LOCALAPPDATA 'electron-builder/Cache') -Filter makensis.exe -Recurse | Where-Object { $_.Directory.Name -eq 'Bin' } | Select-Object -First 1).FullName }
$exe=Join-Path $output "CureCompliance-Server-$Version-x64-Setup.exe"
$compileSource=Join-Path $output ('server-compile-'+[guid]::NewGuid().ToString('N')+'.nsi')
Copy-Item (Join-Path $PSScriptRoot 'ServerInstaller.nsi') $compileSource
& $NsisExe '/V2' "/DPAYLOAD=$stage" "/DOUTPUT=$exe" $compileSource
if ($LASTEXITCODE -ne 0) { throw 'Server installer compilation failed.' }
(Get-FileHash $exe -Algorithm SHA256).Hash | Set-Content "$exe.sha256" -Encoding ASCII
Copy-Item (Join-Path $PSScriptRoot 'QUICKSTART.md') (Join-Path $output 'QUICKSTART-0.2.0.md') -Force
Write-Output "Server installer: $exe"
Write-Output "Retained payload: $stage"
