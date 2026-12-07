#Requires -RunAsAdministrator
[CmdletBinding()]
param([string]$Payload = $PSScriptRoot)
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'Configuration.ps1')
Add-Type -AssemblyName System.Windows.Forms
Add-Type -AssemblyName System.Drawing
Add-Type -AssemblyName System.IO.Compression.FileSystem
[Windows.Forms.Application]::EnableVisualStyles()
$root = [IO.Path]::GetFullPath((Join-Path ([Environment]::GetFolderPath('CommonApplicationData')) 'CureComplianceServer'))
$form = New-Object Windows.Forms.Form
$form.Text = 'Cure Compliance - Office Server Setup'
$form.Size = New-Object Drawing.Size(610,550)
$form.StartPosition = 'CenterScreen'
$form.FormBorderStyle = 'FixedDialog'; $form.MaximizeBox = $false
$form.Font = New-Object Drawing.Font('Segoe UI',10)
$intro = New-Object Windows.Forms.Label
$intro.SetBounds(24,20,550,65)
$intro.Text = 'Install on the dedicated office server. Setup includes MySQL, the web server, HTTPS and automatic startup. Enter the first administrator''s details below.'
$form.Controls.Add($intro)
$fields = @{}
$labels = @('Office server IP address or DNS name','Administrator name','Administrator email','Password (16 to 72 characters)','Confirm password')
$keys = @('address','name','email','password','confirmation')
for ($i=0; $i -lt $keys.Count; $i++) {
    $label = New-Object Windows.Forms.Label; $label.SetBounds(24,90+($i*61),550,22); $label.Text=$labels[$i]
    $box = New-Object Windows.Forms.TextBox; $box.SetBounds(24,113+($i*61),550,27)
    if ($i -ge 3) { $box.UseSystemPasswordChar=$true }
    $fields[$keys[$i]]=$box; $form.Controls.Add($label); $form.Controls.Add($box)
}
$network = Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway -and $_.IPv4Address } | Select-Object -First 1
if ($network) { $fields.address.Text = $network.IPv4Address.IPAddress | Select-Object -First 1 }
$status = New-Object Windows.Forms.Label; $status.SetBounds(24,405,550,48); $form.Controls.Add($status)
$button = New-Object Windows.Forms.Button; $button.Text='Install office server'; $button.SetBounds(365,460,210,34); $form.Controls.Add($button)
$script:installing=$false; $script:success=$false
$form.Add_FormClosing({ param($sender,$eventArgs) if ($script:installing) { $eventArgs.Cancel=$true } })
function Progress([string]$Message) { $status.Text=$Message; [Windows.Forms.Application]::DoEvents() }
function Run([string]$Exe, [string[]]$Arguments) {
    $ErrorActionPreference = 'Continue'
    $result = & $Exe @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw "A setup command failed ($([IO.Path]::GetFileName($Exe))). $($result -join [Environment]::NewLine)" }
}
function Unzip([string]$Zip,[string]$Destination) { [IO.Compression.ZipFile]::ExtractToDirectory($Zip,$Destination) }
function Port-Free([int]$Port) {
    $listener = New-Object Net.Sockets.TcpListener([Net.IPAddress]::Any,$Port)
    try { $listener.Start() } catch { throw "Port $Port is already in use. Setup has stopped without changing the existing service." } finally { $listener.Stop() }
}
$button.Add_Click({
    if ($script:success) { $form.Close(); return }
    $registered = New-Object 'System.Collections.Generic.List[string]'
    $schedulerCreated=$false; $firewallCreated=$false
    try {
        $address=$fields.address.Text.Trim(); Assert-OfficeAddress $address
        $localAddresses=@(Get-NetIPAddress -AddressFamily IPv4 | Select-Object -ExpandProperty IPAddress)
        $resolved=@([Net.Dns]::GetHostAddresses($address) | ForEach-Object { $_.IPAddressToString })
        if (-not ($resolved | Where-Object { $_ -in $localAddresses })) { throw 'That address does not belong to this server. Use the suggested office network IP address, or a DNS name that points to it.' }
        $adminName=$fields.name.Text.Trim(); $email=$fields.email.Text.Trim(); $password=$fields.password.Text
        if (-not $adminName -or $adminName.Length -gt 255 -or $email -notmatch '^[^\s@]+@[^\s@]+\.[^\s@]+$') { throw 'Enter an administrator name and valid email address.' }
        if ($password.Length -lt 16 -or [Text.Encoding]::UTF8.GetByteCount($password) -gt 72 -or $password -ne $fields.confirmation.Text) { throw 'Passwords must match and contain 16 to 72 characters (maximum 72 UTF-8 bytes).' }
        if (Test-Path -LiteralPath $root) { throw "An installation folder already exists at $root. It has been preserved. Ask your administrator to review it before reinstalling." }
        foreach ($service in @('CureComplianceMySQL','CureCompliancePHP1','CureCompliancePHP2','CureCompliancePHP3','CureCompliancePHP4','CureComplianceWeb')) {
            if (Get-Service -Name $service -ErrorAction SilentlyContinue) { throw "Service $service already exists. Existing installations are not overwritten." }
        }
        if (Get-ScheduledTask -TaskName 'CureCompliance-Scheduler' -ErrorAction SilentlyContinue) { throw 'The office scheduler already exists.' }
        if (Get-NetFirewallRule -Name 'CureCompliance-HTTPS' -ErrorAction SilentlyContinue) { throw 'The office firewall rule already exists.' }
        foreach ($port in @(8443,33369,9091,9092,9093,9094)) { Port-Free $port }
        if ((Get-PSDrive -Name ([IO.Path]::GetPathRoot($root).Substring(0,1))).Free -lt 5GB) { throw 'At least 5 GB free disk space is required.' }
        $script:installing=$true; $button.Enabled=$false
        foreach ($box in $fields.Values) { $box.Enabled=$false }
        Progress 'Checking the bundled files...'
        $manifest = Get-Content (Join-Path $Payload 'payload-hashes.json') -Raw | ConvertFrom-Json
        foreach ($entry in $manifest) {
            $file=[IO.Path]::GetFullPath((Join-Path $Payload $entry.path))
            if (-not $file.StartsWith(([IO.Path]::GetFullPath($Payload).TrimEnd('\')+'\'),[StringComparison]::OrdinalIgnoreCase)) { throw 'Invalid package manifest.' }
            if ((Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -ne $entry.sha256) { throw "The installer is damaged: $($entry.path)." }
        }
        New-Item -ItemType Directory -Path $root | Out-Null
        Run 'icacls.exe' @($root,'/inheritance:r','/grant:r','*S-1-5-32-544:(OI)(CI)F','*S-1-5-18:(OI)(CI)F','*S-1-5-19:(OI)(CI)RX')
        foreach ($dir in @('runtime','services','data','logs','tmp','certs','recovery','connection','tools')) { New-Item -ItemType Directory -Path (Join-Path $root $dir) | Out-Null }
        Run 'icacls.exe' @((Join-Path $root 'recovery'),'/inheritance:r','/grant:r','*S-1-5-32-544:(OI)(CI)F','*S-1-5-18:(OI)(CI)F')
        Progress 'Installing the Microsoft runtime...'
        $vc=Start-Process -FilePath (Join-Path $Payload 'vc_redist.x64.exe') -ArgumentList '/install /quiet /norestart' -PassThru -Wait -WindowStyle Hidden
        if ($vc.ExitCode -notin @(0,1638,3010)) { throw "Microsoft runtime installation failed ($($vc.ExitCode))." }
        Progress 'Unpacking MySQL, PHP and the application. This can take several minutes...'
        Unzip (Join-Path $Payload 'php.zip') (Join-Path $root 'runtime/php')
        Unzip (Join-Path $Payload 'caddy.zip') (Join-Path $root 'runtime/caddy')
        Unzip (Join-Path $Payload 'mysql.zip') (Join-Path $root 'runtime/mysql-unpack')
        $mysqlDirectory=Get-ChildItem (Join-Path $root 'runtime/mysql-unpack') -Directory | Select-Object -First 1
        if (-not $mysqlDirectory.FullName.StartsWith($root+'\',[StringComparison]::OrdinalIgnoreCase)) { throw 'Invalid runtime extraction path.' }
        # Both explicit paths are inside this fresh installation; no existing installation is moved.
        Move-Item -LiteralPath $mysqlDirectory.FullName -Destination (Join-Path $root 'runtime/mysql')
        Unzip (Join-Path $Payload 'application.zip') (Join-Path $root 'app')
        Copy-Item -Path (Join-Path $Payload '*.ps1'),(Join-Path $Payload '*.php'),(Join-Path $Payload '*.md') -Destination (Join-Path $root 'tools')
        Copy-Item (Join-Path $Payload 'office.env.example') (Join-Path $root 'tools')
        Write-RuntimeConfiguration $root $address
        $php=Join-Path $root 'runtime/php/php.exe'; $mysqld=Join-Path $root 'runtime/mysql/bin/mysqld.exe'
        Run $php @((Join-Path $Payload 'check-runtime.php'))
        foreach ($dir in @('data','logs','tmp','app/storage','app/bootstrap/cache')) { Run 'icacls.exe' @((Join-Path $root $dir),'/grant','*S-1-5-19:(OI)(CI)M') }
        Progress 'Creating the private office database...'
        Run $mysqld @("--defaults-file=$root\mysql.ini",'--initialize-insecure')
        $dbPassword=New-Secret; $rootPassword=New-Secret
        $init=Join-Path $root 'recovery/initialize.sql'
        Write-Utf8 $init "ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootPassword';`nCREATE DATABASE cure_compliance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`nCREATE USER 'cure_app'@'127.0.0.1' IDENTIFIED BY '$dbPassword';`nGRANT ALL PRIVILEGES ON cure_compliance.* TO 'cure_app'@'127.0.0.1';"
        Write-Utf8 (Join-Path $root 'recovery/mysql-root.ini') "[client]`nuser=root`npassword=$rootPassword`nhost=127.0.0.1`nport=33369`n"
        $temporary=Start-Process -FilePath $mysqld -ArgumentList @("--defaults-file=`"$root\mysql.ini`"","--init-file=`"$init`"",'--console') -PassThru -WindowStyle Hidden -RedirectStandardOutput (Join-Path $root 'logs/initialize.log') -RedirectStandardError (Join-Path $root 'logs/initialize-error.log')
        try {
            Run $php @((Join-Path $Payload 'wait-database.php'),(Join-Path $root 'recovery/mysql-root.ini'))
            Run (Join-Path $root 'runtime/mysql/bin/mysqladmin.exe') @("--defaults-file=$root\recovery\mysql-root.ini",'shutdown')
            if (-not $temporary.WaitForExit(30000)) { throw 'MySQL initialization shutdown timed out.' }
        } finally {
            if (-not $temporary.HasExited) { Stop-Process -Id $temporary.Id -Force }
            if (Test-Path -LiteralPath $init) { Remove-Item -LiteralPath $init -Force }
        }
        $registered.Add('CureComplianceMySQL')
        Run $mysqld @('--install','CureComplianceMySQL',"--defaults-file=$root\mysql.ini",'--local-service')
        Start-Service CureComplianceMySQL
        Run $php @((Join-Path $Payload 'wait-database.php'),(Join-Path $root 'recovery/mysql-root.ini'))
        Run 'sc.exe' @('failure','CureComplianceMySQL','reset=','86400','actions=','restart/5000/restart/10000/restart/30000')
        $url="https://${address}:8443"
        $envText=Get-Content (Join-Path $Payload 'office.env.example') -Raw
        $envText=$envText.Replace('APP_URL=https://compliance.company.internal',"APP_URL=$url").Replace('DB_PORT=3306','DB_PORT=33369').Replace('DB_PASSWORD=',"DB_PASSWORD=$dbPassword")
        Write-Utf8 (Join-Path $root 'app/.env') $envText
        Progress 'Setting up the application and administrator account...'
        Push-Location (Join-Path $root 'app')
        try {
            foreach ($argsList in @(@('package:discover'),@('key:generate','--force'),@('migrate','--force'),@('storage:link'),@('config:cache'),@('view:cache'))) { Run $php (@('artisan')+$argsList+@('--no-interaction')) }
            $admin=@{name=$adminName;email=$email;password=$password;password_confirmation=$password} | ConvertTo-Json -Compress
            $OutputEncoding=New-Object Text.UTF8Encoding($false)
            $admin | & $php (Join-Path $Payload 'bootstrap-admin.php') (Join-Path $root 'app')
            if ($LASTEXITCODE -ne 0) { throw 'Administrator account setup failed.' }
            $admin=$null; $password=$null
        } finally { Pop-Location }
        Progress 'Configuring secure connections and automatic startup...'
        Run $php @((Join-Path $Payload 'create-certificate.php'),$address,(Join-Path $root 'certs'),$url)
        Copy-Item (Join-Path $root 'certs/Office-Connection.cure-office') (Join-Path $root 'connection')
        for ($i=1;$i -le 4;$i++) {
            $name="CureCompliancePHP$i"
            Copy-Item (Join-Path $Payload 'WinSW.exe') (Join-Path $root "services/$name.exe")
            Write-ServiceConfiguration $root $name (Join-Path $root 'runtime/php/php-cgi.exe') ('-c "'+$root+'\runtime\php\php.ini" -b 127.0.0.1:'+(9090+$i)) 'CureComplianceMySQL'
            $registered.Add($name); Run (Join-Path $root "services/$name.exe") @('install'); Start-Service $name
        }
        $caddy=Join-Path $root 'runtime/caddy/caddy.exe'
        Run $caddy @('validate','--config',(Join-Path $root 'Caddyfile'),'--adapter','caddyfile')
        Copy-Item (Join-Path $Payload 'WinSW.exe') (Join-Path $root 'services/CureComplianceWeb.exe')
        Write-ServiceConfiguration $root 'CureComplianceWeb' $caddy ('run --config "'+$root+'\Caddyfile" --adapter caddyfile') 'CureCompliancePHP1'
        $registered.Add('CureComplianceWeb'); Run (Join-Path $root 'services/CureComplianceWeb.exe') @('install'); Start-Service CureComplianceWeb
        & (Join-Path $Payload 'Register-OfficeScheduler.ps1') -AppPath (Join-Path $root 'app') -PhpExe $php
        $schedulerCreated=$true
        New-NetFirewallRule -Name 'CureCompliance-HTTPS' -DisplayName 'Cure Compliance office HTTPS' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8443 -RemoteAddress LocalSubnet -Profile Domain,Private | Out-Null
        $firewallCreated=$true
        # Verify the real HTTPS endpoint against the exact generated public certificate.
        Run $php @((Join-Path $Payload 'verify-server.php'),$url,(Join-Path $root 'certs/server.crt'))
        Write-Utf8 (Join-Path $root 'installed.json') (@{version='0.2.0';serverUrl=$url;installedUtc=[DateTime]::UtcNow.ToString('o');certificateRenewalDue=[DateTime]::UtcNow.AddDays(700).ToString('yyyy-MM-dd')} | ConvertTo-Json)
        $publicFolder=Join-Path $env:PUBLIC 'Desktop/Cure Compliance Office Connection'
        New-Item -ItemType Directory -Path $publicFolder -Force | Out-Null
        Copy-Item (Join-Path $root 'connection/Office-Connection.cure-office') $publicFolder -Force
        Copy-Item (Join-Path $Payload 'QUICKSTART.md') $publicFolder -Force
        $script:success=$true
        Progress "Installed. Server: $url. The connection file is in the desktop folder 'Cure Compliance Office Connection'."
        $button.Text='Finish'
    } catch {
        # Roll back registrations created in this attempt; retain all data and logs for recovery.
        if ($firewallCreated) { Remove-NetFirewallRule -Name 'CureCompliance-HTTPS' -ErrorAction SilentlyContinue }
        if ($schedulerCreated) { Unregister-ScheduledTask -TaskName 'CureCompliance-Scheduler' -Confirm:$false -ErrorAction SilentlyContinue }
        for ($i=$registered.Count-1;$i -ge 0;$i--) {
            Stop-Service -Name $registered[$i] -Force -ErrorAction SilentlyContinue
            & sc.exe delete $registered[$i] 2>$null | Out-Null
        }
        $status.Text='Setup stopped. Existing data has been preserved.'
        [Windows.Forms.MessageBox]::Show($_.Exception.Message,"Cure Compliance setup",'OK','Error') | Out-Null
    } finally {
        $script:installing=$false; $button.Enabled=$true
        foreach ($box in $fields.Values) { $box.Enabled=$true }
        $fields.password.Clear(); $fields.confirmation.Clear()
    }
})
[void]$form.ShowDialog()
if (-not $script:success) { exit 1 }
