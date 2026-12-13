<#
  NY0 PANEL (PHP edition) - Windows installer.
  Installs and configures everything: Chocolatey, Visual C++ runtime, Apache 2.4,
  PHP 8 (thread-safe, with the needed extensions), Java 21, NSSM, the Apache site,
  the Apache + NY0 supervisor Windows services, firewall rule, then restarts and
  verifies all of it. Safe to re-run (keeps data\).

  Run in an elevated PowerShell from the unpacked folder:
    Set-ExecutionPolicy Bypass -Scope Process -Force
    .\install.ps1 [-Dir C:\ny0-panel] [-Port 80] [-NoJava] [-Rebuild | -Keep]

  Supported: Windows 10/11, Windows Server 2019+ (x64).
#>
param(
  [string]$Dir = 'C:\ny0-panel',
  [int]$Port = 80,
  [switch]$NoJava,
  [switch]$Rebuild,   # wipe an existing install (data, servers, database) without asking
  [switch]$Keep      # update only, without asking
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

function Step($t) { Write-Host "`n==> $t" -ForegroundColor Magenta }
function Ok($t)   { Write-Host "    [ok] $t" -ForegroundColor Green }
function Warn($t) { Write-Host "    [!]  $t" -ForegroundColor Yellow }
function Fail($t) { Write-Host "`nERROR: $t" -ForegroundColor Red; exit 1 }
# Native tools (httpd, nssm) write normal output to stderr; don't let PowerShell 5.1 treat that as fatal.
function Native([scriptblock]$b) { $old = $ErrorActionPreference; $ErrorActionPreference = 'Continue'; try { & $b } finally { $ErrorActionPreference = $old } }

$Src = $PSScriptRoot
$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $isAdmin) { Fail 'Run PowerShell as Administrator' }
if (-not (Test-Path "$Src\public\index.php") -or -not (Test-Path "$Src\bin\ny0d.php")) { Fail 'Run this from the unpacked ny0-panel-php folder' }
if (-not [Environment]::Is64BitOperatingSystem) { Fail '64-bit Windows is required' }


# ---------------------------------------------------------------------------
# Existing install: update it (keep everything) or wipe it and rebuild from scratch?
$DataDir = Join-Path $Dir 'data'
if ((Test-Path "$DataDir\config.json") -or (Test-Path "$DataDir\panel.sqlite")) {
  $nsrv = @(Get-ChildItem "$DataDir\servers" -Directory -ErrorAction SilentlyContinue).Count
  $doRebuild = $false
  if ($Rebuild) { $doRebuild = $true }
  elseif (-not $Keep) {
    Write-Host "`n    NY0 Panel is already installed in $Dir." -ForegroundColor Cyan
    Write-Host '      n = update only: new code and services, everything you have is kept'
    Write-Host "      y = completely rebuild: DELETE all users, settings, the database and the $nsrv game server(s) with their files, then install from scratch`n"
    $a = Read-Host '    Completely rebuild and delete everything? [y/N]'
    $doRebuild = ($a -match '^[Yy]')
  }
  if ($doRebuild) {
    Step 'Rebuilding from scratch'
    Native { & sc.exe stop NY0Daemon 2>&1 | Out-Null }
    Start-Sleep 2
    # Game servers outlive the supervisor: end every process started from data\servers
    Get-CimInstance Win32_Process | Where-Object { $_.ExecutablePath -and $_.ExecutablePath.StartsWith("$DataDir\servers", [StringComparison]::OrdinalIgnoreCase) } |
      ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    Get-ChildItem $DataDir -Force -ErrorAction SilentlyContinue | Where-Object { $_.Name -ne '.htaccess' } | Remove-Item -Recurse -Force -ErrorAction Stop
    Ok "Removed all previous data from $DataDir"
  } else { Ok 'Updating only - your data is kept' }
}

# ---------------------------------------------------------------------------
Step '1/10 Chocolatey package manager'
if (-not (Get-Command choco -ErrorAction SilentlyContinue)) {
  Invoke-Expression ((New-Object Net.WebClient).DownloadString('https://community.chocolatey.org/install.ps1'))
  $env:Path += ";$env:ProgramData\chocolatey\bin"
}
Ok "choco $(choco --version)"

# ---------------------------------------------------------------------------
Step '2/10 Installing Visual C++ runtime, Apache, PHP, NSSM'
function ChocoInstall($pkgArgs) {
  & choco install -y --no-progress @pkgArgs
  if ($LASTEXITCODE -notin 0, 1641, 3010) { Fail "choco install $($pkgArgs -join ' ') failed ($LASTEXITCODE)" }
}
ChocoInstall @('vcredist140')
ChocoInstall @('apache-httpd', '--params', "`"/installLocation:C:\ /port:$Port /noService`"")
ChocoInstall @('php', '--params', '"/ThreadSafe"')
ChocoInstall @('nssm')
if (-not $NoJava) { ChocoInstall @('temurin21jre') } else { Warn 'Skipping Java (-NoJava) - Minecraft will not start' }

# Locate what was installed (paths vary by package version)
$httpd = @('C:\Apache24\bin\httpd.exe', "$env:APPDATA\Apache24\bin\httpd.exe", 'C:\tools\Apache24\bin\httpd.exe') |
  Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $httpd) { $httpd = (Get-ChildItem -Path C:\, $env:APPDATA, C:\tools -Filter httpd.exe -Recurse -ErrorAction SilentlyContinue -Depth 3 | Select-Object -First 1).FullName }
if (-not $httpd) { Fail 'httpd.exe not found after installing apache-httpd' }
$apacheRoot = Split-Path (Split-Path $httpd)

$phpDll = Get-ChildItem C:\tools -Filter 'php8apache2_4.dll' -Recurse -Depth 2 -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
if (-not $phpDll) { Fail 'php8apache2_4.dll not found - the thread-safe PHP build is required (choco install php --params "/ThreadSafe" --force)' }
$phpDir = $phpDll.DirectoryName
$phpExe = Join-Path $phpDir 'php.exe'
$nssm = (Get-Command nssm -ErrorAction SilentlyContinue).Source
if (-not $nssm) { $nssm = "$env:ProgramData\chocolatey\bin\nssm.exe" }
$javaBin = (Get-ChildItem 'C:\Program Files\Eclipse Adoptium' -Filter java.exe -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1).DirectoryName
Ok "Apache: $apacheRoot"
Ok "PHP:    $phpDir"
if ($javaBin) { Ok "Java:   $javaBin" } elseif (-not $NoJava) { Warn 'java.exe not found - Minecraft will not start' }

# ---------------------------------------------------------------------------
Step '3/10 Configuring PHP (php.ini + extensions)'
$ini = Join-Path $phpDir 'php.ini'
if (-not (Test-Path $ini)) { Copy-Item (Join-Path $phpDir 'php.ini-production') $ini }
$text = Get-Content $ini -Raw
$extDir = (Join-Path $phpDir 'ext') -replace '\\', '/'
$text = $text -replace '(?m)^\s*;?\s*extension_dir\s*=\s*"ext"\s*$', "extension_dir = `"$extDir`""
foreach ($e in 'pdo_sqlite', 'pdo_mysql', 'mysqli', 'sqlite3', 'mbstring', 'openssl', 'curl', 'fileinfo') {
  if ($text -match "(?m)^\s*;\s*extension\s*=\s*$e\s*$") { $text = $text -replace "(?m)^\s*;\s*extension\s*=\s*$e\s*$", "extension=$e" }
  elseif ($text -notmatch "(?m)^\s*extension\s*=\s*$e\s*$") { $text += "`r`nextension=$e" }
}
if ($text -notmatch "(?m)^\s*extension_dir\s*=\s*`"$([regex]::Escape($extDir))`"") { $text += "`r`nextension_dir = `"$extDir`"" }
Set-Content -Path $ini -Value $text -Encoding ASCII
$mods = & $phpExe -m
foreach ($e in 'pdo_sqlite', 'mbstring', 'openssl') { if ($mods -notcontains $e) { Fail "PHP extension $e did not load - check $ini" } }
$phpVer = & $phpExe -r 'echo PHP_VERSION;'
& $phpExe -r 'exit(version_compare(PHP_VERSION, "8.1", ">=") ? 0 : 1);'
if ($LASTEXITCODE -ne 0) { Fail "PHP $phpVer is too old - 8.1+ required" }
Ok "PHP $phpVer with pdo_sqlite, mbstring, openssl"

# ---------------------------------------------------------------------------
Step "4/10 Copying panel to $Dir"
New-Item -ItemType Directory -Force -Path $Dir | Out-Null
if ((Resolve-Path $Src).Path -ne (Resolve-Path $Dir).Path) {
  robocopy $Src $Dir /E /XD "$Src\data" /NFL /NDL /NJH /NJS /NP | Out-Null
  if ($LASTEXITCODE -ge 8) { Fail "robocopy failed ($LASTEXITCODE)" }
  if (-not (Test-Path "$Dir\data")) { Copy-Item "$Src\data" "$Dir\data" -Recurse }
}
foreach ($d in 'servers', 'console', 'tools', 'home') { New-Item -ItemType Directory -Force -Path "$Dir\data\$d" | Out-Null }
Ok "Panel files in $Dir"
# One-time token for the setup wizard, so nobody else can claim a fresh panel before you do.
$token = ''
if (-not (Test-Path "$Dir\data\config.json") -and -not ((Test-Path "$Dir\data\panel.sqlite") -and (Get-Item "$Dir\data\panel.sqlite").Length -gt 0)) {
  if (-not (Test-Path "$Dir\data\setup.token")) { -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 16 | ForEach-Object { [char]$_ }) | Set-Content -NoNewline "$Dir\data\setup.token" }
  $token = (Get-Content "$Dir\data\setup.token" -Raw).Trim()
}

# ---------------------------------------------------------------------------
Step "5/10 Configuring Apache site (port $Port)"
$fw = { param($p) $p -replace '\\', '/' }
$conf = @"
# NY0 PANEL - generated by install.ps1
<IfModule !php_module>
  LoadModule php_module "$(& $fw $phpDll.FullName)"
</IfModule>
<IfModule !rewrite_module>
  LoadModule rewrite_module modules/mod_rewrite.so
</IfModule>
PHPIniDir "$(& $fw $phpDir)"
AddHandler application/x-httpd-php .php
DirectoryIndex index.php index.html
$(if ($Port -ne 80) { "Listen $Port" })
<VirtualHost *:$Port>
  DocumentRoot "$(& $fw "$Dir\public")"
  <Directory "$(& $fw "$Dir\public")">
    AllowOverride All
    Require all granted
  </Directory>
  <Directory "$(& $fw "$Dir\data")">
    Require all denied
  </Directory>
  ErrorLog "logs/ny0-panel-error.log"
  CustomLog "logs/ny0-panel-access.log" combined
</VirtualHost>
"@
Set-Content -Path "$apacheRoot\conf\extra\ny0-panel.conf" -Value $conf -Encoding ASCII
$hc = "$apacheRoot\conf\httpd.conf"
$h = Get-Content $hc -Raw
$h = $h -replace '(?m)^\s*Define\s+SRVROOT\s+.*$', "Define SRVROOT `"$(& $fw $apacheRoot)`""
if ($h -notmatch '(?m)^\s*ServerName\s') { $h += "`r`nServerName localhost:$Port" }
if ($h -notmatch 'ny0-panel\.conf') { $h += "`r`nInclude conf/extra/ny0-panel.conf" }
Set-Content -Path $hc -Value $h -Encoding ASCII
Native { & $httpd -t 2>&1 | ForEach-Object { Write-Host "    $_" } }
if ($LASTEXITCODE -ne 0) { Fail "Apache config test failed - see $hc and conf\extra\ny0-panel.conf" }
Ok 'Apache config valid'

# ---------------------------------------------------------------------------
Step '6/10 Apache Windows service'
$apacheSvc = Get-CimInstance Win32_Service | Where-Object { $_.PathName -like "*$httpd*" } | Select-Object -First 1
if (-not $apacheSvc) {
  Native { & $httpd -k install -n 'NY0Apache' 2>&1 | Out-Null }
  $apacheName = 'NY0Apache'
} else { $apacheName = $apacheSvc.Name }
Set-Service -Name $apacheName -StartupType Automatic
Ok "Service '$apacheName' set to start automatically"

# ---------------------------------------------------------------------------
Step '7/10 NY0 supervisor service (NY0Daemon)'
$svc = 'NY0Daemon'
if (Get-Service $svc -ErrorAction SilentlyContinue) { Native { & $nssm stop $svc 2>&1 | Out-Null } }
else { Native { & $nssm install $svc $phpExe "`"$Dir\bin\ny0d.php`"" 2>&1 | Out-Null } }
$machinePath = [Environment]::GetEnvironmentVariable('Path', 'Machine')
$svcPath = (@($javaBin, $phpDir) | Where-Object { $_ }) -join ';'
& $nssm set $svc Application $phpExe | Out-Null
& $nssm set $svc AppParameters "`"$Dir\bin\ny0d.php`"" | Out-Null
& $nssm set $svc AppDirectory $Dir | Out-Null
& $nssm set $svc AppEnvironmentExtra "HOME=$Dir\data\home" "PATH=$svcPath;$machinePath" | Out-Null
& $nssm set $svc AppStdout "$Dir\data\ny0d.log" | Out-Null
& $nssm set $svc AppStderr "$Dir\data\ny0d.log" | Out-Null
& $nssm set $svc AppRotateFiles 1 | Out-Null
& $nssm set $svc AppRotateBytes 5000000 | Out-Null
& $nssm set $svc AppExit Default Restart | Out-Null
& $nssm set $svc AppRestartDelay 3000 | Out-Null
& $nssm set $svc DisplayName 'NY0 Panel supervisor' | Out-Null
& $nssm set $svc Description 'Runs and monitors game servers for NY0 PANEL' | Out-Null
& $nssm set $svc Start SERVICE_AUTO_START | Out-Null
Ok "Service '$svc' configured (log: $Dir\data\ny0d.log)"

# ---------------------------------------------------------------------------
Step '8/10 Firewall'
$rule = "NY0 Panel HTTP $Port"
if (-not (Get-NetFirewallRule -DisplayName $rule -ErrorAction SilentlyContinue)) {
  New-NetFirewallRule -DisplayName $rule -Direction Inbound -Protocol TCP -LocalPort $Port -Action Allow | Out-Null
}
Ok "Inbound TCP $Port allowed"
Warn 'Open game ports when you create servers, e.g.: New-NetFirewallRule -DisplayName MC -Direction Inbound -Protocol TCP -LocalPort 25565 -Action Allow'

# ---------------------------------------------------------------------------
Step '9/10 Restarting services'
Restart-Service -Name $apacheName -Force
Restart-Service -Name $svc -Force
Start-Sleep -Seconds 3
Ok 'Apache and NY0Daemon restarted'

# ---------------------------------------------------------------------------
Step '10/10 Status checks'
foreach ($n in $apacheName, $svc) {
  $s = Get-Service $n
  if ($s.Status -ne 'Running') { Fail "$n is $($s.Status) - check Event Viewer and $Dir\data\ny0d.log" }
  Ok "$n : $($s.Status), $($s.StartType)"
}
try {
  $r = Invoke-WebRequest "http://127.0.0.1:$Port/setup" -UseBasicParsing -MaximumRedirection 0 -ErrorAction SilentlyContinue
  $code = $r.StatusCode
} catch { $code = $_.Exception.Response.StatusCode.value__ }
if ($code -in 200, 302) { Ok "Panel answers on port $Port (HTTP $code)" }
else { Get-Content "$apacheRoot\logs\ny0-panel-error.log" -Tail 20 -ErrorAction SilentlyContinue; Fail "Panel returned HTTP $code" }

$ip = (Get-NetIPAddress -AddressFamily IPv4 | Where-Object { $_.InterfaceAlias -notmatch 'Loopback' -and $_.IPAddress -notlike '169.*' } | Select-Object -First 1).IPAddress
$suffix = if ($Port -ne 80) { ":$Port" } else { '' }
Write-Host @"

  NY0 PANEL is installed.
  Open:     http://$ip$suffix/   (first visit opens the setup wizard)`n$(if ($token) { "  Setup token: $token   (asked for in step 1; also in $Dir\data\setup.token)" })
  Status:   Get-Service $apacheName, $svc
  Logs:     $Dir\data\ny0d.log  -  $apacheRoot\logs\ny0-panel-error.log
  Restart:  Restart-Service $apacheName, $svc
  Update:   unpack the new version and run this script again (data\ is kept)

"@ -ForegroundColor Cyan
