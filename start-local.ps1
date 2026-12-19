# Starts the local TicketKatun stack: MySQL (3307), Laravel API (8000), scheduler/queue, Nuxt production build (3001).
# Works from any folder name: MySQL paths are regenerated from this script's location every time.
# Usage (PowerShell):  .\start-local.ps1            → start everything and open the site
#                      .\start-local.ps1 -Stop      → stop everything started from this folder
param([switch]$Stop)

$root  = $PSScriptRoot
$tools = Join-Path $root '.tools'
$php   = Join-Path $tools 'php\php.exe'

function Stop-Stack {
  Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like "*$root*" -or $_.ExecutablePath -like "$root*" } |
    Where-Object { $_.ProcessId -ne $PID } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
  foreach ($port in 3001, 8000) {
    Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue | ForEach-Object {
      $p = Get-CimInstance Win32_Process -Filter "ProcessId=$($_.OwningProcess)"
      if ($p.CommandLine -like "*$root*" -or $p.CommandLine -like '*.output*server*index.mjs*') { Stop-Process -Id $_.OwningProcess -Force -ErrorAction SilentlyContinue }
    }
  }
  Write-Host 'Stopped.'
}
if ($Stop) { Stop-Stack; return }

# 1. MySQL with paths for the current folder
$fwd = $tools -replace '\\', '/'
@"
[mysqld]
basedir=$fwd/mysql
datadir=$fwd/mysql-data
port=3307
bind-address=127.0.0.1
character-set-server=utf8mb4
collation-server=utf8mb4_unicode_ci
max_connections=800
innodb_lock_wait_timeout=20
mysqlx=OFF
[client]
port=3307
host=127.0.0.1
"@ | Set-Content -Encoding ascii (Join-Path $tools 'my.ini')
Start-Process -WindowStyle Hidden -FilePath (Join-Path $tools 'mysql\bin\mysqld.exe') -ArgumentList "--defaults-file=`"$tools\my.ini`"" -RedirectStandardError (Join-Path $tools 'mysql.log')
Start-Sleep -Seconds 4

# 2. Public storage link (absolute junction; must point into this folder)
$link = Join-Path $root 'api\public\storage'
if (Test-Path $link) { cmd /c rmdir "$link" | Out-Null }
& $php (Join-Path $root 'api\artisan') storage:link | Out-Null

# 3. API, scheduler (runs the queue every minute), web
$env:PHP_CLI_SERVER_WORKERS = '4'
Start-Process -WindowStyle Hidden -WorkingDirectory (Join-Path $root 'api') -FilePath $php -ArgumentList 'artisan serve --host=127.0.0.1 --port=8000' -RedirectStandardOutput (Join-Path $tools 'api-serve.log')
Start-Process -WindowStyle Hidden -WorkingDirectory (Join-Path $root 'api') -FilePath $php -ArgumentList 'artisan schedule:work' -RedirectStandardOutput (Join-Path $tools 'scheduler.log')
$env:PORT = '3001'
$env:NUXT_API_INTERNAL = 'http://127.0.0.1:8000'
$env:NUXT_PUBLIC_API_BASE = 'http://localhost:8000'
$env:NUXT_PUBLIC_SITE_URL = 'http://localhost:3001'
Start-Process -WindowStyle Hidden -WorkingDirectory (Join-Path $root 'web') -FilePath 'node' -ArgumentList '.output/server/index.mjs' -RedirectStandardOutput (Join-Path $tools 'nuxt-prod.log')
Start-Sleep -Seconds 3
Start-Process 'http://localhost:3001/'
Write-Host 'TicketKatun is running: site http://localhost:3001  (API http://localhost:8000, MySQL 127.0.0.1:3307)'
