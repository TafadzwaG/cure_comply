#Requires -RunAsAdministrator
[CmdletBinding(SupportsShouldProcess,ConfirmImpact='High')]
param([switch]$Force)
$ErrorActionPreference='Stop'
if ($Force) { $ConfirmPreference='None' }
$root=Split-Path $PSScriptRoot
if (-not (Test-Path (Join-Path $root 'installed.json'))) { throw 'No completed office installation was found beside this tool.' }
if ($PSCmdlet.ShouldProcess($root,'Stop and remove Cure Compliance services, scheduler and firewall rule; preserve all files')) {
    Unregister-ScheduledTask -TaskName 'CureCompliance-Scheduler' -Confirm:$false -ErrorAction SilentlyContinue
    foreach ($name in @('CureComplianceWeb','CureCompliancePHP4','CureCompliancePHP3','CureCompliancePHP2','CureCompliancePHP1','CureComplianceMySQL')) {
        Stop-Service $name -Force -ErrorAction SilentlyContinue
        & sc.exe delete $name
    }
    Remove-NetFirewallRule -Name 'CureCompliance-HTTPS' -ErrorAction SilentlyContinue
    Write-Output "Services removed. All application and database files remain at $root."
}
