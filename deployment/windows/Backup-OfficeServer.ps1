#Requires -RunAsAdministrator
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$AppPath,
    [Parameter(Mandatory)][string]$BackupDirectory,
    [Parameter(Mandatory)][string]$MySqlDumpExe,
    [string]$Database = 'cure_compliance',
    [string]$LoginPath = 'cure-backup'
)
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$AppPath = (Resolve-Path -LiteralPath $AppPath).Path
$MySqlDumpExe = (Resolve-Path -LiteralPath $MySqlDumpExe).Path
$BackupDirectory = [IO.Path]::GetFullPath($BackupDirectory).TrimEnd('\')
if ($BackupDirectory.Equals($AppPath, [StringComparison]::OrdinalIgnoreCase) -or $BackupDirectory.StartsWith($AppPath + '\', [StringComparison]::OrdinalIgnoreCase)) { throw 'Backups must be stored outside the application directory.' }
if ($Database -notmatch '^[a-zA-Z0-9_]+$' -or $LoginPath -notmatch '^[a-zA-Z0-9_-]+$') { throw 'Invalid database or login-path name.' }
if (-not (Test-Path (Join-Path $AppPath 'storage/framework/down'))) { throw 'Put Laravel into maintenance mode first (php artisan down).' }
$task = Get-ScheduledTask -TaskName 'CureCompliance-Scheduler' -ErrorAction SilentlyContinue
if ($task -and $task.State -ne 'Disabled') { throw 'Disable the scheduler and let any running queue work finish before taking a coordinated backup.' }
$destination = Join-Path $BackupDirectory ('CureCompliance-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [guid]::NewGuid().ToString('N').Substring(0,8))
New-Item -ItemType Directory -Path $destination -Force | Out-Null
& icacls $destination /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Cannot restrict backup permissions.' }
$dump = Join-Path $destination 'database.sql'
# Login-path credentials are configured once by mysql_config_editor for the account running this script.
& $MySqlDumpExe "--login-path=$LoginPath" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --hex-blob --default-character-set=utf8mb4 "--result-file=$dump" $Database
if ($LASTEXITCODE -ne 0) { throw 'Database backup failed. This incomplete backup must not be used for recovery.' }
Copy-Item -LiteralPath (Join-Path $AppPath 'storage/app') -Destination (Join-Path $destination 'documents') -Recurse
Copy-Item -LiteralPath (Join-Path $AppPath '.env') -Destination $destination
Copy-Item -LiteralPath (Join-Path $AppPath 'office-release.json') -Destination $destination
$checksums = Get-ChildItem -LiteralPath $destination -Recurse -Force -File | ForEach-Object {
    @{ path = $_.FullName.Substring($destination.Length + 1); sha256 = (Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash }
}
$checksums | ConvertTo-Json -Depth 3 | Set-Content -LiteralPath (Join-Path $destination 'checksums.json') -Encoding UTF8
Write-Output "Coordinated backup completed: $destination"
Write-Output 'Keep this on encrypted, separate storage. Resume the application and scheduler after verification.'
