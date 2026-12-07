[CmdletBinding()]
param([Parameter(Mandatory)][string]$ApplicationStage, [Parameter(Mandatory)][string]$MySqlRuntime)
$ErrorActionPreference='Stop'
. (Join-Path $PSScriptRoot 'Configuration.ps1')
Add-Type -AssemblyName System.IO.Compression.FileSystem
$repo=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$cache=Join-Path $repo 'deliverables/desktop/runtime-cache'
$root=Join-Path $repo ('deliverables/desktop/bundle-test-'+[guid]::NewGuid().ToString('N'))
foreach ($dir in @('runtime','certs','wrong-cert','data','logs','tmp','recovery','services')) { New-Item -ItemType Directory -Path (Join-Path $root $dir) -Force | Out-Null }
Write-Output "Portable test directory: $root"
[IO.Compression.ZipFile]::ExtractToDirectory((Join-Path $cache 'php.zip'),(Join-Path $root 'runtime/php'))
[IO.Compression.ZipFile]::ExtractToDirectory((Join-Path $cache 'caddy.zip'),(Join-Path $root 'runtime/caddy'))
New-Item -ItemType Directory -Path (Join-Path $root 'app') | Out-Null
Get-ChildItem -LiteralPath $ApplicationStage -Force | Where-Object { $_.Name -ne 'vendor' } | Copy-Item -Destination (Join-Path $root 'app') -Recurse
. (Join-Path $PSScriptRoot '../Copy-ProductionVendor.ps1')
Copy-ProductionVendor (Join-Path $ApplicationStage 'vendor') (Join-Path $root 'app/vendor')
Write-RuntimeConfiguration $root 'office.test' 33370 8444 19091
$ini=Join-Path $root 'mysql.ini'
Write-Utf8 $ini ((Get-Content $ini -Raw).Replace(($root.Replace('\','/')+'/runtime/mysql'),$MySqlRuntime.Replace('\','/')))
$caddyfile=Join-Path $root 'Caddyfile'
Write-Utf8 $caddyfile ((Get-Content $caddyfile -Raw).Replace('https://office.test:8444','https://127.0.0.1:8444'))
$php=Join-Path $root 'runtime/php/php.exe'
$mysqld=Join-Path $MySqlRuntime 'bin/mysqld.exe'
$processes=New-Object 'System.Collections.Generic.List[System.Diagnostics.Process]'
function Run([string]$Exe,[string[]]$Arguments) {
    $ErrorActionPreference='Continue'
    $result=& $Exe @Arguments 2>&1
    if ($LASTEXITCODE -ne 0) { throw "Command failed: $Exe $($Arguments[0])`n$($result -join [Environment]::NewLine)" }
    if ($result) { Write-Output ($result -join [Environment]::NewLine) }
}
function Start-TestProcess([string]$Exe,[string[]]$Arguments,[string]$Label) {
    $p=Start-Process -FilePath $Exe -ArgumentList $Arguments -PassThru -WindowStyle Hidden -RedirectStandardOutput (Join-Path $root "logs/$Label.out.log") -RedirectStandardError (Join-Path $root "logs/$Label.err.log")
    $processes.Add($p)
}
try {
    Run $php @((Join-Path $PSScriptRoot '../check-runtime.php'))
    Run $mysqld @("--defaults-file=$ini",'--initialize-insecure')
    $secret=New-Secret
    $init=Join-Path $root 'recovery/initialize.sql'
    Write-Utf8 $init "ALTER USER 'root'@'localhost' IDENTIFIED BY '$secret';`nCREATE DATABASE cure_compliance;`nCREATE USER 'cure_app'@'127.0.0.1' IDENTIFIED BY '$secret';`nGRANT ALL ON cure_compliance.* TO 'cure_app'@'127.0.0.1';"
    $client=Join-Path $root 'recovery/mysql-root.ini'
    Write-Utf8 $client "[client]`nuser=root`npassword=$secret`nport=33370`nhost=127.0.0.1`n"
    Start-TestProcess $mysqld @("--defaults-file=`"$ini`"","--init-file=`"$init`"",'--console') 'mysql'
    Run $php @((Join-Path $PSScriptRoot 'wait-database.php'),$client)
    Remove-Item -LiteralPath $init
    $envText=Get-Content (Join-Path $PSScriptRoot '../office.env.example') -Raw
    Write-Utf8 (Join-Path $root 'app/.env') ($envText.Replace('APP_URL=https://compliance.company.internal','APP_URL=https://127.0.0.1:8444').Replace('DB_PORT=3306','DB_PORT=33370').Replace('DB_PASSWORD=',"DB_PASSWORD=$secret"))
    Push-Location (Join-Path $root 'app')
    try {
        foreach ($argsList in @(@('package:discover'),@('key:generate','--force'),@('migrate','--force'),@('config:cache'),@('view:cache'))) { Run $php (@('artisan')+$argsList+@('--no-interaction')) }
        $admin=@{name='Bundle Test Administrator';email='bundle-test@example.test';password='Bundled-test-password-2026!';password_confirmation='Bundled-test-password-2026!'} | ConvertTo-Json -Compress
        $OutputEncoding=New-Object Text.UTF8Encoding($false)
        $admin | & $php (Join-Path $PSScriptRoot 'bootstrap-admin.php') (Join-Path $root 'app')
        if ($LASTEXITCODE -ne 0) { throw 'Automatic admin creation failed.' }
        $ErrorActionPreference='Continue'
        $admin | & $php (Join-Path $PSScriptRoot 'bootstrap-admin.php') (Join-Path $root 'app') 2>&1 | Out-String | Write-Output
        $repeatExit=$LASTEXITCODE
        $ErrorActionPreference='Stop'
        if ($repeatExit -eq 0) { throw 'Existing administrator was overwritten.' }
    } finally { Pop-Location }
    foreach ($certDir in @('certs','wrong-cert')) { Run $php @((Join-Path $PSScriptRoot 'create-certificate.php'),'127.0.0.1',(Join-Path $root $certDir),'https://127.0.0.1:8444') }
    for ($i=0;$i -lt 4;$i++) { Start-TestProcess (Join-Path $root 'runtime/php/php-cgi.exe') @('-c',('"'+$root+'\runtime\php\php.ini"'),'-b',('127.0.0.1:'+(19091+$i))) "php$i" }
    Run (Join-Path $root 'runtime/caddy/caddy.exe') @('validate','--config',$caddyfile,'--adapter','caddyfile')
    Start-TestProcess (Join-Path $root 'runtime/caddy/caddy.exe') @('run','--config',('"'+$caddyfile+'"'),'--adapter','caddyfile') 'caddy'
    Run $php @((Join-Path $PSScriptRoot 'verify-server.php'),'https://127.0.0.1:8444',(Join-Path $root 'certs/server.crt'))
    Run 'node' @((Join-Path $repo 'desktop/test/bundled-tls-smoke.cjs'),$root)
    Write-Output 'PASS: portable bundled stack, fresh database, automatic administrator, repeat-init refusal, TLS, and Electron integration.'
} finally {
    if (Test-Path (Join-Path $root 'recovery/mysql-root.ini')) {
        $ErrorActionPreference='Continue'
        & (Join-Path $MySqlRuntime 'bin/mysqladmin.exe') "--defaults-file=$root\recovery\mysql-root.ini" shutdown 2>&1 | Out-Null
    }
    foreach ($p in $processes) { if (-not $p.HasExited) { Stop-Process -Id $p.Id -Force -ErrorAction SilentlyContinue } }
}
