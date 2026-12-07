#Requires -RunAsAdministrator
[CmdletBinding()]
param([Parameter(Mandatory)][string]$AppPath, [Parameter(Mandatory)][string]$PhpExe)
$ErrorActionPreference = 'Stop'
$AppPath = (Resolve-Path -LiteralPath $AppPath).Path
$PhpExe = (Resolve-Path -LiteralPath $PhpExe).Path
if (-not (Test-Path -LiteralPath (Join-Path $AppPath 'artisan'))) { throw 'Invalid Laravel application directory.' }
$name = 'CureCompliance-Scheduler'
if (Get-ScheduledTask -TaskName $name -ErrorAction SilentlyContinue) { throw 'Task already exists. Inspect it before replacing it.' }
$action = New-ScheduledTaskAction -Execute $PhpExe -Argument '-d memory_limit=512M artisan schedule:run --no-interaction' -WorkingDirectory $AppPath
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
$principal = New-ScheduledTaskPrincipal -UserId 'S-1-5-19' -LogonType ServiceAccount -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings | Out-Null
Write-Output 'Scheduler registered as LocalService. It runs the existing queue and reminder schedules every minute.'
