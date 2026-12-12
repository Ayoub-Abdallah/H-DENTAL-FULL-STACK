<#
  H Dental POS — prepares desktop/bundle for the Windows installer (run on a Windows build machine).

    bundle/php      PHP 8.4 (NTS x64) + CA certificates          windows.php.net, curl.se
                    + Visual C++ runtime DLLs (app-local)         Visual Studio redist on the build machine
    bundle/vcredist Visual C++ 2015-2022 redistributable (x64)    aka.ms/vs/17/release
    bundle/mariadb  MariaDB 11.8 server and tools                 mariadb.org
    bundle/nginx    nginx web server                              nginx.org
    bundle/pos      the POS (Laravel) with its production dependencies
    bundle/seed     data shipped with the installer: database dump, uploaded files, configuration

  Usage: ./prepare-bundle.ps1 -PosDir <POS source> -Out <desktop/bundle> [-DataPack <pos-data.zip>]
#>
param(
  [Parameter(Mandatory = $true)][string]$PosDir,
  [Parameter(Mandatory = $true)][string]$Out,
  [string]$DataPack = '',
  [string]$MariaDbSeries = '11.8',
  [string]$NginxVersion = '1.28.0'
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$PosDir = (Resolve-Path $PosDir).Path
New-Item -ItemType Directory -Force -Path $Out | Out-Null
$Out = (Resolve-Path $Out).Path
$work = Join-Path $env:RUNNER_TEMP 'hdental-bundle'
if (-not $env:RUNNER_TEMP) { $work = Join-Path $env:TEMP 'hdental-bundle' }
New-Item -ItemType Directory -Force -Path $work | Out-Null

function Get-File($url, $file) {
  Write-Host "Downloading $url"
  Invoke-WebRequest -Uri $url -OutFile $file -UseBasicParsing -Headers @{ 'User-Agent' = 'hdental-pos-build' }
}

# ---------- PHP ----------
$phpZip = Join-Path $work 'php.zip'
Get-File 'https://windows.php.net/downloads/releases/latest/php-8.4-nts-Win32-vs17-x64-latest.zip' $phpZip
$php = Join-Path $Out 'php'
if (Test-Path $php) { Remove-Item $php -Recurse -Force }
Expand-Archive $phpZip -DestinationPath $php
New-Item -ItemType Directory -Force -Path (Join-Path $php 'extras\ssl') | Out-Null
Get-File 'https://curl.se/ca/cacert.pem' (Join-Path $php 'extras\ssl\cacert.pem')

# Microsoft Visual C++ runtime. The vs17 PHP build refuses to start with an older VCRUNTIME140.dll
# ("'C:\Windows\SYSTEM32\VCRUNTIME140.dll' 14.0 is not compatible with this PHP build linked with 14.44"),
# and many client PCs only have the 2015 runtime. Two safeguards:
#   1. the runtime DLLs next to php.exe / php-cgi.exe (Windows loads the program folder first);
#   2. the official redistributable, installed by the setup (installer.nsh) and by the app if needed.
function Get-DllVersion($file) {
  $info = (Get-Item $file).VersionInfo
  [version]::new($info.FileMajorPart, $info.FileMinorPart, $info.FileBuildPart, $info.FilePrivatePart)
}
$crt = $null
$vswhere = Join-Path ${env:ProgramFiles(x86)} 'Microsoft Visual Studio\Installer\vswhere.exe'
if (Test-Path $vswhere) {
  $crt = & $vswhere -all -products * -property installationPath |
    ForEach-Object { Get-ChildItem (Join-Path $_ 'VC\Redist\MSVC\*\x64\Microsoft.VC14*.CRT\vcruntime140.dll') -ErrorAction SilentlyContinue } |
    Sort-Object { Get-DllVersion $_.FullName } -Descending |
    Select-Object -First 1 |
    ForEach-Object { $_.DirectoryName }
}
if ($crt) {
  Copy-Item (Join-Path $crt '*.dll') $php -Force
} else {
  foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll', 'msvcp140_1.dll', 'msvcp140_2.dll') {
    $source = Join-Path $env:WINDIR "System32\$dll"
    if (Test-Path $source) { Copy-Item $source $php -Force }
  }
}
Write-Host "Visual C++ runtime next to PHP: $(Get-DllVersion (Join-Path $php 'vcruntime140.dll')) (from $(if ($crt) { $crt } else { 'System32' }))"
$vcredist = Join-Path $Out 'vcredist'
New-Item -ItemType Directory -Force -Path $vcredist | Out-Null
Get-File 'https://aka.ms/vs/17/release/vc_redist.x64.exe' (Join-Path $vcredist 'vc_redist.x64.exe')

# PHP must start with the runtime shipped next to it, without any warning.
$phpVersion = (& (Join-Path $php 'php.exe') -n -v 2>&1 | Out-String)
Write-Host $phpVersion
if ($LASTEXITCODE -ne 0 -or $phpVersion -match 'not compatible') { throw "PHP does not start with the bundled Visual C++ runtime: $phpVersion" }

# ---------- MariaDB ----------
$releases = Invoke-RestMethod -Uri "https://downloads.mariadb.org/rest-api/mariadb/$MariaDbSeries/" -Headers @{ 'User-Agent' = 'hdental-pos-build' }
$zipUrl = $null
foreach ($id in ($releases.releases.PSObject.Properties.Name | Sort-Object { [version]$_ } -Descending)) {
  $file = $releases.releases.$id.files | Where-Object { $_.file_name -like '*winx64.zip' -and $_.file_name -notlike '*debug*' } | Select-Object -First 1
  if ($file) { $zipUrl = $file.file_download_url; break }
}
if (-not $zipUrl) { throw "No MariaDB $MariaDbSeries Windows zip found" }
$mariaZip = Join-Path $work 'mariadb.zip'
Get-File $zipUrl $mariaZip
$mariaTmp = Join-Path $work 'mariadb'
if (Test-Path $mariaTmp) { Remove-Item $mariaTmp -Recurse -Force }
Expand-Archive $mariaZip -DestinationPath $mariaTmp
$mariaRoot = Get-ChildItem $mariaTmp -Directory | Select-Object -First 1
$maria = Join-Path $Out 'mariadb'
if (Test-Path $maria) { Remove-Item $maria -Recurse -Force }
New-Item -ItemType Directory -Force -Path $maria | Out-Null
Copy-Item (Join-Path $mariaRoot.FullName 'bin') $maria -Recurse
Copy-Item (Join-Path $mariaRoot.FullName 'share') $maria -Recurse
if (Test-Path (Join-Path $mariaRoot.FullName 'lib')) { Copy-Item (Join-Path $mariaRoot.FullName 'lib') $maria -Recurse }
# Debug symbols and test tools are not needed on the client PC.
Get-ChildItem $maria -Recurse -Include *.pdb, *.lib | Remove-Item -Force
Get-ChildItem (Join-Path $maria 'bin') -Filter '*test*' | Remove-Item -Force -ErrorAction SilentlyContinue
& (Join-Path $maria 'bin\mariadbd.exe') --version

# ---------- nginx ----------
$nginxZip = Join-Path $work 'nginx.zip'
Get-File "https://nginx.org/download/nginx-$NginxVersion.zip" $nginxZip
$nginxTmp = Join-Path $work 'nginx'
if (Test-Path $nginxTmp) { Remove-Item $nginxTmp -Recurse -Force }
Expand-Archive $nginxZip -DestinationPath $nginxTmp
$nginxRoot = Get-ChildItem $nginxTmp -Directory | Select-Object -First 1
$nginx = Join-Path $Out 'nginx'
if (Test-Path $nginx) { Remove-Item $nginx -Recurse -Force }
New-Item -ItemType Directory -Force -Path (Join-Path $nginx 'conf') | Out-Null
Copy-Item (Join-Path $nginxRoot.FullName 'nginx.exe') $nginx
Copy-Item (Join-Path $nginxRoot.FullName 'conf\mime.types') (Join-Path $nginx 'conf')
Copy-Item (Join-Path $nginxRoot.FullName 'conf\fastcgi_params') (Join-Path $nginx 'conf')

# ---------- POS ----------
$pos = Join-Path $Out 'pos'
if (Test-Path $pos) { Remove-Item $pos -Recurse -Force }
New-Item -ItemType Directory -Force -Path $pos | Out-Null
$skip = @('.git', '.github', 'node_modules', 'vendor', 'tests', 'ts-tests', 'playwright', 'docs', 'desktop', 'docker', 'storage', 'changelogs')
Get-ChildItem $PosDir -Force | Where-Object { $skip -notcontains $_.Name -and $_.Name -notlike '.env*' -and $_.Name -notlike '*.md' } | ForEach-Object {
  Copy-Item $_.FullName (Join-Path $pos $_.Name) -Recurse -Force
}
# Storage skeleton (the live storage is in ProgramData, see LARAVEL_STORAGE_PATH).
foreach ($dir in 'storage\app\public', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs') {
  New-Item -ItemType Directory -Force -Path (Join-Path $pos $dir) | Out-Null
}
New-Item -ItemType Directory -Force -Path (Join-Path $pos 'bootstrap\cache') | Out-Null
# Translations are a symbolic link on Linux: real files here.
if (Test-Path (Join-Path $pos 'public\lang')) { Remove-Item (Join-Path $pos 'public\lang') -Recurse -Force }
Copy-Item (Join-Path $pos 'lang') (Join-Path $pos 'public\lang') -Recurse
if (Test-Path (Join-Path $pos 'public\storage')) { Remove-Item (Join-Path $pos 'public\storage') -Recurse -Force }

Push-Location $pos
composer install --no-dev --no-scripts --optimize-autoloader --no-interaction --prefer-dist --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix
if ($LASTEXITCODE -ne 0) { throw 'composer install failed' }
Pop-Location

# ---------- Data shipped with the installer ----------
$seed = Join-Path $Out 'seed'
if (Test-Path $seed) { Remove-Item $seed -Recurse -Force }
New-Item -ItemType Directory -Force -Path $seed | Out-Null
if ($DataPack -and (Test-Path $DataPack)) {
  Expand-Archive $DataPack -DestinationPath $seed
  Write-Host "Data pack: $((Get-ChildItem $seed -Recurse -File | Measure-Object).Count) files"
} else {
  Write-Warning 'No data pack: the installer will start with an empty database.'
}

$size = (Get-ChildItem $Out -Recurse -File | Measure-Object -Property Length -Sum).Sum / 1MB
Write-Host ("Bundle ready: {0:N0} MB" -f $size)
