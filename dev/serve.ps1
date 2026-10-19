# Local development server for sam_v3.
#   powershell -ExecutionPolicy Bypass -File dev\serve.ps1
# Starts the local MariaDB (127.0.0.1:3307) if it is not running, then PHP's built-in server on http://localhost:8080
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

$php = (Get-Command php -ErrorAction Stop).Source
$ext = Join-Path (Split-Path -Parent $php) 'ext'

$db = "$env:LOCALAPPDATA\sam_v3_dev\data\my.ini"
$mariadbd = Get-ChildItem 'C:\Program Files' -Directory -Filter 'MariaDB*' | Sort-Object Name -Descending |
    ForEach-Object { Join-Path $_.FullName 'bin\mariadbd.exe' } | Where-Object { Test-Path $_ } | Select-Object -First 1
if ((Test-Path $db) -and $mariadbd -and -not (Test-NetConnection 127.0.0.1 -Port 3307 -InformationLevel Quiet -WarningAction SilentlyContinue)) {
    Write-Host "Starting local MariaDB on 127.0.0.1:3307..."
    Start-Process -FilePath $mariadbd -ArgumentList "--defaults-file=`"$db`"" -WindowStyle Hidden
    Start-Sleep -Seconds 3
}

$phpArgs = @(
    "-d", "extension_dir=$ext",
    "-d", "extension=mysqli",
    "-d", "extension=mbstring",
    "-d", "extension=openssl",
    "-d", "extension=curl",
    "-d", "extension=gd",
    "-d", "extension=fileinfo",
    "-d", "upload_max_filesize=3M",
    "-d", "post_max_size=4M",
    "-d", "display_errors=0",
    "-S", "localhost:8080",
    "-t", (Join-Path $root 'public'),
    (Join-Path $root 'public\router.php')
)
Write-Host "sam_v3: http://localhost:8080  (Ctrl+C to stop)"
& $php @phpArgs
