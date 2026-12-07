Set-StrictMode -Version Latest
function Write-Utf8([string]$Path, [string]$Text) {
    [IO.File]::WriteAllText($Path, $Text, (New-Object Text.UTF8Encoding($false)))
}
function New-Secret {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    return ([BitConverter]::ToString($bytes)).Replace('-','').ToLowerInvariant()
}
function Assert-OfficeAddress([string]$Address) {
    if ($Address.Length -gt 253 -or $Address -notmatch '^[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$' -or $Address.Contains('..') -or $Address -in @('localhost','0.0.0.0','127.0.0.1')) {
        throw 'Enter this server computer''s office IPv4 address or internal DNS name, without https:// or a port.'
    }
    if ($Address -match '^(127\.|169\.254\.)') { throw 'Use the office network address, not a loopback or automatic fallback address.' }
}
function Write-RuntimeConfiguration([string]$Root, [string]$Address, [int]$DatabasePort = 33369, [int]$WebPort = 8443, [int]$PhpPort = 9091) {
    Assert-OfficeAddress $Address
    $p = $Root.Replace('\','/')
    $ini = @"
[PHP]
extension_dir="$p/runtime/php/ext"
memory_limit=512M
max_execution_time=120
upload_max_filesize=50M
post_max_size=55M
date.timezone=Africa/Johannesburg
display_errors=Off
log_errors=On
error_log="$p/logs/php-errors.log"
expose_php=Off
cgi.fix_pathinfo=1
session.save_path="$p/tmp"
sys_temp_dir="$p/tmp"
upload_tmp_dir="$p/tmp"
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=zip
zend_extension=opcache
opcache.enable=1
opcache.validate_timestamps=1
"@
    Write-Utf8 (Join-Path $Root 'runtime/php/php.ini') $ini
    Write-Utf8 (Join-Path $Root 'mysql.ini') @"
[mysqld]
basedir="$p/runtime/mysql"
datadir="$p/data"
tmpdir="$p/tmp"
port=$DatabasePort
bind-address=127.0.0.1
mysqlx=OFF
local-infile=OFF
log-error="$p/logs/mysql.log"
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
max_connections=100
"@
    $upstreams = (0..3 | ForEach-Object { '127.0.0.1:' + ($PhpPort + $_) }) -join ' '
    Write-Utf8 (Join-Path $Root 'Caddyfile') @"
{
    admin off
    auto_https off
}
https://${Address}:$WebPort {
    tls "$p/certs/server.crt" "$p/certs/server.key"
    root * "$p/app/public"
    php_fastcgi $upstreams
    file_server
    log {
        output file "$p/logs/access.log" {
            roll_size 10MiB
            roll_keep 5
        }
    }
}
"@
}
function Write-ServiceConfiguration([string]$Root, [string]$Name, [string]$Executable, [string]$Arguments, [string]$Dependency = '') {
    $escape = { param($s) [Security.SecurityElement]::Escape($s) }
    $depend = if ($Dependency) { '<depend>' + (& $escape $Dependency) + '</depend>' } else { '' }
    Write-Utf8 (Join-Path $Root "services/$Name.xml") @"
<service>
  <id>$Name</id><name>$Name</name><description>Cure Compliance office server component</description>
  <executable>$(& $escape $Executable)</executable><arguments>$(& $escape $Arguments)</arguments>
  <workingdirectory>$(& $escape (Join-Path $Root 'app'))</workingdirectory>
  <env name="TEMP" value="$(& $escape (Join-Path $Root 'tmp'))" />
  <env name="TMP" value="$(& $escape (Join-Path $Root 'tmp'))" />
  <env name="PHP_FCGI_MAX_REQUESTS" value="0" />
  <startmode>Automatic</startmode><onfailure action="restart" delay="5 sec" />
  <stoptimeout>30 sec</stoptimeout>$depend
  <serviceaccount><username>NT AUTHORITY\LocalService</username></serviceaccount>
  <logpath>$(& $escape (Join-Path $Root 'logs'))</logpath><log mode="roll" />
</service>
"@
}
