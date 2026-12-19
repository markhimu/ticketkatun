# Builds upload packages into release/.
#
#   .\deploy\build-release.ps1 -Launch     First live install on cPanel (recommended):
#        cpanel-api.zip          Laravel API with production vendor/, a ready .env (fresh keys) and demo event images
#        cpanel-website.zip      Nuxt website for cPanel "Setup Node.js App" (app.js + .output/)
#        cpanel-database.sql     Import with phpMyAdmin: catalog, pages, 25 demo events, one super admin, bKash on
#        website-env.txt         Environment variables for the Node.js app (matching secret)
#        FIRST-LOGIN.txt         Super admin e-mail + password (keep private, change after first login)
#        server-check.php        Optional pre-install check (upload only if something fails, then delete)
#        cloudflare-website\     Website for Cloudflare Workers (double-click DEPLOY.cmd)
#        CPANEL-GUIDE-BN.md      Step-by-step upload guide (Bangla)
#
#   .\deploy\build-release.ps1             Code-only update (no .env, no database): api + website zips
#
# Options: -SkipBuild (reuse web builds)  -Domain example.com  -AdminEmail you@example.com
# Nothing here touches your local .env or local database.
param([switch]$Launch, [switch]$SkipBuild, [string]$Domain = 'ticketkatun.com', [string]$AdminEmail = 'info@ticketkatun.com')
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$tools = Join-Path $root '.tools'
$php = Join-Path $tools 'php\php.exe'
$composer = Join-Path $tools 'composer.phar'
$mysql = Join-Path $tools 'mysql\bin\mysql.exe'
$mysqldump = Join-Path $tools 'mysql\bin\mysqldump.exe'
$tar = Join-Path $env:SystemRoot 'System32\tar.exe'   # Windows bsdtar (Git's GNU tar cannot write zip)
$release = Join-Path $root 'release'
$stage = Join-Path $release 'stage'
$apiDomain = "api.$Domain"
$utf8 = [System.Text.UTF8Encoding]::new($false)

if (Test-Path $release) { Remove-Item $release -Recurse -Force }
New-Item -ItemType Directory -Force $stage | Out-Null

function New-Secret([int]$bytes) { $b = New-Object byte[] $bytes; [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b); return $b }

# ---- 1. Website builds (with the production domain baked in, into separate folders) ---------------
$webRoot = Join-Path $root 'web'
$relNode = Join-Path $webRoot '.output-release'
$relCf = Join-Path $webRoot '.output-release-cloudflare'
if (-not $SkipBuild -or -not (Test-Path $relNode)) {
  Push-Location $webRoot
  $buildEnv = @{ NUXT_PUBLIC_SITE_URL = "https://$Domain"; NUXT_PUBLIC_API_BASE = "https://$apiDomain"; NUXT_API_INTERNAL = "https://$apiDomain"; NUXT_BFF_SECRET = ''; NUXT_TRUST_IP_HEADER = '' }
  $savedBuild = @{}
  foreach ($k in $buildEnv.Keys) { $savedBuild[$k] = [Environment]::GetEnvironmentVariable($k); [Environment]::SetEnvironmentVariable($k, $buildEnv[$k]) }
  try {
    Write-Host 'Building website (Cloudflare Workers)...'
    $env:NITRO_PRESET = 'cloudflare_module'; $env:NUXT_OUTPUT_DIR = '.output-release-cloudflare'
    npx nuxi build | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Cloudflare build failed' }
    Remove-Item Env:NITRO_PRESET
    Write-Host 'Building website (Node.js / cPanel)...'
    $env:NUXT_OUTPUT_DIR = '.output-release'
    npx nuxi build | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Node build failed' }
  } finally {
    Remove-Item Env:NITRO_PRESET, Env:NUXT_OUTPUT_DIR -ErrorAction SilentlyContinue
    foreach ($k in $savedBuild.Keys) { [Environment]::SetEnvironmentVariable($k, $savedBuild[$k]) }
    Pop-Location
  }
}

# ---- 2. Stage the API ----------------------------------------------------------------------------
Write-Host 'Staging API...'
$api = Join-Path $stage 'api'
robocopy (Join-Path $root 'api') $api /E /NFL /NDL /NJH /NJS /NP `
  /XD tests node_modules .phpunit.cache (Join-Path $root 'api\database\seeders\media') (Join-Path $root 'api\storage') (Join-Path $root 'api\public\storage') `
  /XF .env .env.backup .phpunit.result.cache phpstan.neon phpunit.xml | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# Fresh, empty runtime folders (Laravel needs them to exist and be writable).
foreach ($d in 'storage\app\private', 'storage\app\public', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache', 'public\storage') {
  New-Item -ItemType Directory -Force (Join-Path $api $d) | Out-Null
}
Get-ChildItem (Join-Path $api 'bootstrap\cache') -File | Where-Object { $_.Name -ne '.gitignore' } | Remove-Item -Force
foreach ($d in 'storage\logs', 'storage\framework\views', 'storage\framework\sessions', 'storage\framework\cache\data', 'storage\app\private', 'storage\app\public', 'public\storage') {
  Set-Content -Path (Join-Path $api "$d\.gitkeep") -Value '' -NoNewline   # zip tools drop empty folders
}

Write-Host 'Installing production PHP packages only...'
Push-Location $api
& $php $composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --quiet
if ($LASTEXITCODE -ne 0) { Pop-Location; throw 'composer install --no-dev failed' }
& $php $composer dump-autoload --optimize --no-dev --no-interaction --quiet
Pop-Location
# Ticket PDFs use NotoSans + Hind Siliguri (resources/fonts) and DejaVu Sans Mono; mPDF's other fonts (~85 MB) are unused.
Get-ChildItem (Join-Path $api 'vendor\mpdf\mpdf\ttfonts') -File | Where-Object { $_.Name -notlike 'DejaVuSans*' } | Remove-Item -Force

# ---- 3. Launch data: fresh keys, database dump, demo images, ready .env ---------------------------
if ($Launch) {
  Write-Host 'Creating launch database, keys and .env...'
  $appKey = 'base64:' + [Convert]::ToBase64String((New-Secret 32))
  $pepper = [Convert]::ToBase64String((New-Secret 32))
  $bff = -join ((New-Secret 24) | ForEach-Object { $_.ToString('x2') })
  $signing = (& $php -r 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));').Trim()
  if (-not $signing) { throw 'Could not create the ticket signing key (PHP sodium)' }
  $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
  $adminPassword = -join ((New-Secret 16) | ForEach-Object { $alphabet[$_ % $alphabet.Length] }) + '#7'

  $db = 'ticketkatun_launch'
  & $mysql -h 127.0.0.1 -P 3307 -u root -e "DROP DATABASE IF EXISTS $db; CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  if ($LASTEXITCODE -ne 0) { throw 'Could not create the launch database (is local MySQL running? start-local.ps1)' }

  # Environment for the seeding process only (process env wins over api/.env; the file is not touched).
  $seedEnv = @{
    APP_ENV = 'production'; APP_DEBUG = 'false'; APP_KEY = $appKey; APP_URL = "https://$apiDomain"; HASH_DRIVER = 'bcrypt'
    DB_DATABASE = $db; TK_PEPPER = $pepper; TICKET_SIGNING_SECRET = $signing; PAYMENT_FAKE = 'false'
    PUBLIC_DISK_ROOT = (Join-Path $api 'public\storage'); LAUNCH_ADMIN_EMAIL = $AdminEmail; LAUNCH_ADMIN_PASSWORD = $adminPassword
    CACHE_STORE = 'array'; QUEUE_CONNECTION = 'sync'; MAIL_MAILER = 'log'; SMS_DRIVER = 'log'
  }
  $saved = @{}
  foreach ($k in $seedEnv.Keys) { $saved[$k] = [Environment]::GetEnvironmentVariable($k); [Environment]::SetEnvironmentVariable($k, $seedEnv[$k]) }
  try {
    Push-Location (Join-Path $root 'api')
    & $php artisan migrate:fresh --seed --seeder=LaunchSeeder --force
    if ($LASTEXITCODE -ne 0) { throw 'Seeding the launch database failed' }
    Pop-Location
  } finally { foreach ($k in $saved.Keys) { [Environment]::SetEnvironmentVariable($k, $saved[$k]) } }

  $sql = Join-Path $release 'cpanel-database.sql'
  & $mysqldump -h 127.0.0.1 -P 3307 -u root --single-transaction --no-tablespaces --skip-triggers --set-gtid-purged=OFF `
    --default-character-set=utf8mb4 --skip-comments --result-file=$sql $db
  if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed' }
  # MariaDB on many cPanel hosts does not know MySQL 8 collations.
  $dump = [System.IO.File]::ReadAllText($sql, $utf8) -replace 'utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci'
  [System.IO.File]::WriteAllText($sql, "-- TicketKatun launch database. Import into an EMPTY database with phpMyAdmin.`n" + $dump, $utf8)
  & $mysql -h 127.0.0.1 -P 3307 -u root -e "DROP DATABASE $db;"

  $apiEnv = [System.IO.File]::ReadAllText((Join-Path $root 'deploy\cpanel\api.env.template'), $utf8)
  $apiEnv = $apiEnv.Replace('{{APP_KEY}}', $appKey).Replace('{{PEPPER}}', $pepper).Replace('{{SIGNING}}', $signing).Replace('{{BFF}}', $bff)
  $apiEnv = $apiEnv.Replace('{{DOMAIN}}', $Domain).Replace('{{API_DOMAIN}}', $apiDomain)
  [System.IO.File]::WriteAllText((Join-Path $api '.env'), $apiEnv, $utf8)

  $web = [System.IO.File]::ReadAllText((Join-Path $root 'deploy\cpanel\website-env.template'), $utf8)
  $web = $web.Replace('{{BFF}}', $bff).Replace('{{DOMAIN}}', $Domain).Replace('{{API_DOMAIN}}', $apiDomain)
  [System.IO.File]::WriteAllText((Join-Path $release 'website-env.txt'), $web, $utf8)

  [System.IO.File]::WriteAllText((Join-Path $release 'FIRST-LOGIN.txt'), @"
TicketKatun super admin (keep this file private)

Login page : https://$Domain/admin/login
E-mail     : $AdminEmail
Password   : $adminPassword

On the first login the admin panel asks you to set up an authenticator app (Google Authenticator,
Microsoft Authenticator or Authy). After that, change the password in Admin > Security.
"@, $utf8)
}

# ---- 4. Zips -------------------------------------------------------------------------------------
Write-Host 'Packing...'
$apiZip = if ($Launch) { 'cpanel-api.zip' } else { 'api-update.zip' }
& $tar -a -c -f (Join-Path $release $apiZip) -C $stage api

$site = Join-Path $stage 'website'
New-Item -ItemType Directory -Force $site | Out-Null
Copy-Item $relNode (Join-Path $site '.output') -Recurse
Copy-Item (Join-Path $root 'deploy\cpanel\app.js') $site
& $tar -a -c -f (Join-Path $release 'cpanel-website.zip') -C $site app.js .output

# Website for Cloudflare Workers: a ready folder; DEPLOY.cmd inside uploads it (reads ..\website-env.txt).
$cf = Join-Path $release 'cloudflare-website'
if (Test-Path $cf) { Remove-Item $cf -Recurse -Force }
New-Item -ItemType Directory -Force $cf | Out-Null
Copy-Item $relCf (Join-Path $cf '.output-cloudflare') -Recurse
Get-ChildItem (Join-Path $cf '.output-cloudflare') -Recurse -Filter '*.map' | Remove-Item -Force
foreach ($f in 'wrangler.toml', 'deploy.ps1', 'DEPLOY.cmd') { Copy-Item (Join-Path $root "deploy\cloudflare\$f") $cf }

Copy-Item (Join-Path $root 'deploy\cpanel\server-check.php') $release
foreach ($g in 'CPANEL-GUIDE-BN.md', 'CLOUDFLARE-GUIDE-BN.md') { Copy-Item (Join-Path $root "docs\$g") $release -ErrorAction SilentlyContinue }
Remove-Item $stage -Recurse -Force

Get-ChildItem $release | ForEach-Object { '{0,-26} {1,8:N1} MB' -f $_.Name, ($_.Length / 1MB) }
Write-Host 'Done. Follow release\CPANEL-GUIDE-BN.md'
