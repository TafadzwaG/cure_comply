#Requires -RunAsAdministrator
[CmdletBinding()]
param([string]$Address)
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Configuration.ps1')
$root=Split-Path $PSScriptRoot
$settings=Get-Content (Join-Path $root 'installed.json') -Raw | ConvertFrom-Json
if (-not $Address) { $Address=([uri]$settings.serverUrl).Host }
Assert-OfficeAddress $Address
$url="https://${Address}:8443"
$php=Join-Path $root 'runtime/php/php.exe'
$staging=Join-Path $root ('certs/renewal-'+[guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $staging | Out-Null
& $php (Join-Path $PSScriptRoot 'create-certificate.php') $Address $staging $url
if ($LASTEXITCODE -ne 0) { throw 'Certificate generation failed. The existing server certificate is unchanged.' }
Stop-Service CureComplianceWeb
try {
    foreach ($file in @('server.crt','server.key')) {
        Copy-Item (Join-Path $root "certs/$file") (Join-Path $staging "$file.previous")
        Copy-Item (Join-Path $staging $file) (Join-Path $root "certs/$file") -Force
    }
    Write-RuntimeConfiguration $root $Address
    $envPath=Join-Path $root 'app/.env'
    Write-Utf8 $envPath ([regex]::Replace((Get-Content $envPath -Raw),'(?m)^APP_URL=.*$',"APP_URL=$url"))
    Push-Location (Join-Path $root 'app')
    try { & $php artisan config:cache; if ($LASTEXITCODE -ne 0) { throw 'Configuration cache failed.' } } finally { Pop-Location }
    Copy-Item (Join-Path $staging 'Office-Connection.cure-office') (Join-Path $root 'connection') -Force
    Copy-Item (Join-Path $staging 'Office-Connection.cure-office') (Join-Path $env:PUBLIC 'Desktop/Cure Compliance Office Connection') -Force
    $settings.serverUrl=$url; $settings.certificateRenewalDue=[DateTime]::UtcNow.AddDays(700).ToString('yyyy-MM-dd')
    Write-Utf8 (Join-Path $root 'installed.json') ($settings | ConvertTo-Json)
} finally { Start-Service CureComplianceWeb }
& $php (Join-Path $PSScriptRoot 'verify-server.php') $url (Join-Path $root 'certs/server.crt')
if ($LASTEXITCODE -ne 0) { throw 'Certificate updated, but the server check failed. Review logs before distributing the connection file.' }
Write-Output 'Certificate renewed. Give every staff PC the updated Office-Connection.cure-office file and import it again.'
