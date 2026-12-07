#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$InstallRoot,
    [Parameter(Mandatory)][string]$PhpExe,
    [Parameter(Mandatory)][string]$ServerUrl,
    [string]$Database = 'cure_compliance',
    [string]$DatabaseUser = 'cure_app',
    [int]$DatabasePort = 3306,
    [string]$Timezone = 'Africa/Johannesburg'
)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$url = [Uri]$ServerUrl
if (-not $url.IsAbsoluteUri -or $url.Scheme -ne 'https' -or $url.AbsolutePath -ne '/' -or $url.Query -or $url.Fragment -or $url.UserInfo) { throw 'Use an HTTPS origin, e.g. https://compliance.company.internal' }
if ($url.Host -notmatch '^[a-zA-Z0-9.-]+$') { throw 'Use an internal DNS hostname or IPv4 address.' }
if ($Database -notmatch '^[a-zA-Z0-9_]+$' -or $DatabaseUser -notmatch '^[a-zA-Z0-9_]+$') { throw 'Database/account names may contain letters, numbers, and underscores only.' }
if ($DatabasePort -lt 1 -or $DatabasePort -gt 65535) { throw 'Invalid database port.' }
$PhpExe = (Resolve-Path -LiteralPath $PhpExe).Path
$InstallRoot = [IO.Path]::GetFullPath($InstallRoot).TrimEnd('\')
if ($InstallRoot -eq [IO.Path]::GetPathRoot($InstallRoot).TrimEnd('\') -or $InstallRoot -match '["\r\n]') { throw 'Use a dedicated installation directory.' }
if ((Test-Path -LiteralPath $InstallRoot) -and (Get-ChildItem -LiteralPath $InstallRoot -Force | Select-Object -First 1)) { throw 'The installation directory must be empty. Existing installations are never overwritten.' }
$source = (Resolve-Path (Join-Path $PSScriptRoot '../app')).Path
& $PhpExe (Join-Path $PSScriptRoot 'check-runtime.php')
if ($LASTEXITCODE -ne 0) { throw 'PHP runtime checks failed.' }
$releaseFile = Join-Path $PSScriptRoot '../release.json'
$release = Get-Content -LiteralPath $releaseFile -Raw | ConvertFrom-Json
$packageRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$packageEntries = @(Get-ChildItem -LiteralPath $packageRoot -Recurse -Force)
if ($packageEntries | Where-Object { $_.Attributes -band [IO.FileAttributes]::ReparsePoint }) { throw 'Release packages must not contain symbolic links or junctions.' }
$expectedPaths = @($release.files | ForEach-Object { $_.path.Replace('\','/').ToLowerInvariant() }) + @('release.json')
foreach ($file in $packageEntries | Where-Object { -not $_.PSIsContainer }) {
    $relative = $file.FullName.Substring($packageRoot.Length + 1).Replace('\','/').ToLowerInvariant()
    if ($relative -notin $expectedPaths) { throw "Unexpected file in release package: $relative" }
}
foreach ($entry in $release.files) {
    $file = [IO.Path]::GetFullPath((Join-Path $packageRoot $entry.path))
    if (-not $file.StartsWith($packageRoot + '\', [StringComparison]::OrdinalIgnoreCase)) { throw 'Invalid manifest path.' }
    if ((Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -ne $entry.sha256) { throw "Package integrity check failed: $($entry.path)" }
}
New-Item -ItemType Directory -Path $InstallRoot -Force | Out-Null
# Restrict the installation before any credential file is created. Apache is configured for LocalService below.
& icacls $InstallRoot /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' '*S-1-5-19:(OI)(CI)RX' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Cannot restrict installation directory permissions.' }
Get-ChildItem -LiteralPath $source -Force | Copy-Item -Destination $InstallRoot -Recurse
$password = Read-Host 'Password for the dedicated MySQL application account' -AsSecureString
$credential = New-Object System.Management.Automation.PSCredential($DatabaseUser, $password)
$plainPassword = $credential.GetNetworkCredential().Password
if ([string]::IsNullOrWhiteSpace($plainPassword)) { throw 'A non-empty database password is required.' }
function EnvValue([string]$Value) {
    if ($Value -match '[\r\n]') { throw 'Configuration values cannot contain newlines.' }
    return '"' + $Value.Replace('\','\\').Replace('"','\"').Replace('$','\$') + '"'
}
$envText = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'office.env.example') -Raw
$settings = @{ APP_URL = $url.GetLeftPart([UriPartial]::Authority); APP_TIMEZONE = $Timezone; DB_DATABASE = $Database; DB_USERNAME = $DatabaseUser; DB_PASSWORD = $plainPassword; DB_PORT = "$DatabasePort" }
foreach ($key in $settings.Keys) {
    $line = "$key=$(EnvValue $settings[$key])"
    $envText = [regex]::Replace($envText, "(?m)^$key=.*$", [System.Text.RegularExpressions.MatchEvaluator]{ param($match) $line })
}
[IO.File]::WriteAllText((Join-Path $InstallRoot '.env'), $envText, (New-Object Text.UTF8Encoding($false)))
$plainPassword = $null; $settings.Clear(); $envText = $null; $credential = $null
foreach ($directory in @('storage', 'bootstrap/cache')) {
    & icacls (Join-Path $InstallRoot $directory) /grant '*S-1-5-19:(OI)(CI)M' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Cannot grant application runtime write access.' }
}
& $PhpExe (Join-Path $PSScriptRoot 'check-empty-database.php') $InstallRoot
if ($LASTEXITCODE -ne 0) { throw 'Database preflight failed. The database has not been migrated; review .env before retrying the remaining steps manually.' }
Push-Location $InstallRoot
try {
    foreach ($arguments in @(@('package:discover','--ansi'), @('key:generate','--force'), @('migrate','--force'), @('storage:link'), @('config:cache'), @('view:cache'))) {
        & $PhpExe artisan @arguments
        if ($LASTEXITCODE -ne 0) { throw "Artisan failed: $($arguments[0]). Installation stopped; inspect before resuming." }
    }
    & $PhpExe artisan office:initialize
    if ($LASTEXITCODE -ne 0) { throw 'Administrator initialization failed; rerun office:initialize after resolving the input.' }
} finally { Pop-Location }
$apachePath = $InstallRoot.Replace('\','/')
$vhost = @"
# Include from Apache AFTER enabling PHP, mod_rewrite and mod_ssl.
# Configure Listen $($url.Port) once in the main Apache configuration.
# Replace the two certificate paths with the office-issued certificate and key.
<VirtualHost *:$($url.Port)>
    ServerName $($url.Host)
    DocumentRoot "$apachePath/public"
    SSLEngine on
    SSLCertificateFile "C:/CureCompliance/certs/server.crt"
    SSLCertificateKeyFile "C:/CureCompliance/certs/server.key"
    <Directory "$apachePath/public">
        AllowOverride All
        Options -Indexes +FollowSymLinks
        Require all granted
    </Directory>
</VirtualHost>
"@
[IO.File]::WriteAllText((Join-Path $InstallRoot 'office-apache.conf'), $vhost, (New-Object Text.UTF8Encoding($false)))
Copy-Item -LiteralPath $releaseFile -Destination (Join-Path $InstallRoot 'office-release.json')
Write-Output 'Application installed. Complete Apache HTTPS/service configuration using README.md, then register the scheduler.'
Write-Output 'Configure SMTP before using email invitations or password-reset emails.'
